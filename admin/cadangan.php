<?php
require_once __DIR__ . '/../config/database.php';
requireAdmin();

const BACKUP_FORMAT = 'pinjamalat-backup';
const BACKUP_VERSION = 1;
const MAX_BACKUP_ARCHIVE_BYTES = 536870912;
const MAX_BACKUP_CONTENT_BYTES = 1073741824;
const MAX_BACKUP_ROW_BYTES = 16777216;

class BackupInputException extends RuntimeException
{
}

function backupQuoteIdentifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function backupGetSchema(PDO $pdo): array
{
    $rows = $pdo->query("
        SELECT t.TABLE_NAME, t.ENGINE, c.COLUMN_NAME
        FROM information_schema.TABLES t
        JOIN information_schema.COLUMNS c
            ON c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
        WHERE t.TABLE_SCHEMA = DATABASE() AND t.TABLE_TYPE = 'BASE TABLE'
        ORDER BY t.TABLE_NAME, c.ORDINAL_POSITION
    ")->fetchAll();

    $schema = [];
    foreach ($rows as $row) {
        $table = $row['TABLE_NAME'];
        if (!isset($schema[$table])) {
            $schema[$table] = ['engine' => $row['ENGINE'], 'columns' => []];
        }
        $schema[$table]['columns'][] = $row['COLUMN_NAME'];
    }

    return $schema;
}

function backupCreateTempDirectory(string $prefix): string
{
    $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $prefix . bin2hex(random_bytes(12));
    if (!mkdir($directory, 0700)) {
        throw new RuntimeException('Tidak dapat menyiapkan penyimpanan sementara.');
    }
    return $directory;
}

function backupRemoveTempDirectory(?string $directory): void
{
    if (!$directory || !is_dir($directory)) {
        return;
    }
    foreach (scandir($directory) as $entry) {
        if ($entry !== '.' && $entry !== '..') {
            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if (is_file($path) || is_link($path)) {
                unlink($path);
            }
        }
    }
    rmdir($directory);
}

function backupFindSqlExecutable(array $names, ?string $configuredPath): string
{
    $candidates = [];
    if ($configuredPath) {
        $candidates[] = $configuredPath;
    }

    $applicationRoot = dirname(__DIR__);
    $installRoot = dirname(dirname($applicationRoot));
    $phpRoot = dirname(dirname(PHP_BINARY));
    foreach ([$installRoot, $phpRoot, 'C:\\xampp'] as $root) {
        foreach ($names as $name) {
            $candidates[] = $root . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . $name;
        }
    }
    foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $directory) {
        if ($directory !== '') {
            foreach ($names as $name) {
                $candidates[] = $directory . DIRECTORY_SEPARATOR . $name;
            }
        }
    }

    foreach (array_unique($candidates) as $candidate) {
        if (is_file($candidate) && is_executable($candidate)) {
            return $candidate;
        }
    }
    throw new RuntimeException('Executable MySQL tidak ditemukan. Atur path executable melalui environment yang sesuai.');
}

function backupFindSqlDumpBinary(): string
{
    $path = getenv('MYSQLDUMP_PATH');
    return backupFindSqlExecutable(['mysqldump.exe', 'mariadb-dump.exe'], $path ?: null);
}

function backupFindSqlClientBinary(): string
{
    $path = getenv('MYSQL_CLIENT_PATH');
    return backupFindSqlExecutable(['mysql.exe', 'mariadb.exe'], $path ?: null);
}

function backupCreateSqlDump(string $host, string $database, string $username, string $password): string
{
    if (!function_exists('proc_open')) {
        throw new RuntimeException('Fungsi proc_open harus aktif untuk membuat backup SQL.');
    }

    $dumpPath = tempnam(sys_get_temp_dir(), 'pinjamalat-sql-');
    if ($dumpPath === false) {
        throw new RuntimeException('Tidak dapat menyiapkan file backup sementara.');
    }
    chmod($dumpPath, 0600);

    try {
        $environment = getenv();
        if (!is_array($environment)) {
            $environment = [];
        }
        if ($password !== '') {
            $environment['MYSQL_PWD'] = $password;
        } else {
            unset($environment['MYSQL_PWD']);
        }

        $command = [
            backupFindSqlDumpBinary(),
            '--host=' . $host,
            '--user=' . $username,
            '--default-character-set=utf8mb4',
            '--single-transaction',
            '--routines',
            '--triggers',
            '--events',
            '--hex-blob',
            '--databases',
            $database,
        ];
        $process = proc_open($command, [
            0 => ['pipe', 'r'],
            1 => ['file', $dumpPath, 'w'],
            2 => ['pipe', 'w'],
        ], $pipes, null, $environment, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('Proses mysqldump tidak dapat dijalankan.');
        }

        fclose($pipes[0]);
        $errorOutput = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);
        if ($exitCode !== 0) {
            error_log('mysqldump gagal: ' . trim((string)$errorOutput));
            throw new RuntimeException('mysqldump gagal. Periksa konfigurasi database dan log server.');
        }
        if (!is_file($dumpPath) || filesize($dumpPath) === 0) {
            throw new RuntimeException('mysqldump tidak menghasilkan file SQL.');
        }
        return $dumpPath;
    } catch (Throwable $error) {
        if (is_file($dumpPath)) {
            unlink($dumpPath);
        }
        throw $error;
    }
}

function backupRestoreSqlDump(string $path, string $database, string $host, string $username, string $password): void
{
    $fileSize = filesize($path);
    if ($fileSize === false || $fileSize === 0 || $fileSize > MAX_BACKUP_ARCHIVE_BYTES) {
        throw new BackupInputException('File SQL kosong atau melebihi batas ukuran 512 MB.');
    }

    $header = file_get_contents($path, false, null, 0, 65536);
    $hasDumpHeader = is_string($header)
        && (strpos($header, '-- MariaDB dump') !== false || strpos($header, '-- MySQL dump') !== false);
    $expectedDatabase = 'USE `' . str_replace('`', '``', $database) . '`;';
    if (!$hasDumpHeader || stripos((string)$header, $expectedDatabase) === false) {
        throw new BackupInputException('File harus berupa dump MySQL aplikasi untuk database ' . $database . '.');
    }

    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    if ($password !== '') {
        $environment['MYSQL_PWD'] = $password;
    } else {
        unset($environment['MYSQL_PWD']);
    }

    $command = [
        backupFindSqlClientBinary(),
        '--host=' . $host,
        '--user=' . $username,
        '--database=' . $database,
        '--default-character-set=utf8mb4',
        '--binary-mode',
    ];
    $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
    $process = proc_open($command, [
        0 => ['file', $path, 'r'],
        1 => ['file', $nullDevice, 'w'],
        2 => ['pipe', 'w'],
    ], $pipes, null, $environment, ['bypass_shell' => true]);
    if (!is_resource($process)) {
        throw new RuntimeException('Proses restore SQL tidak dapat dijalankan.');
    }

    $errorOutput = stream_get_contents($pipes[2]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    if ($exitCode !== 0) {
        error_log('Restore SQL gagal: ' . trim((string)$errorOutput));
        throw new RuntimeException('Import SQL gagal. Data yang sudah diproses mungkin tidak dapat dibatalkan; periksa log server.');
    }
}

function backupAllowedAssetName(string $name): bool
{
    return preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9._-]*\.(?:jpg|jpeg|png|gif|webp)\z/i', $name) === 1;
}

function backupCreateArchive(PDO $pdo, bool $holdTransactionForClear = false): array
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('Ekstensi PHP ZipArchive belum aktif.');
    }

    $schema = backupGetSchema($pdo);
    if (!$schema) {
        throw new RuntimeException('Tidak ada tabel database yang dapat dicadangkan.');
    }
    foreach ($schema as $table => $definition) {
        if (strcasecmp((string)$definition['engine'], 'InnoDB') !== 0) {
            throw new RuntimeException('Tabel ' . $table . ' tidak menggunakan InnoDB; backup konsisten tidak dapat dibuat.');
        }
    }

    $workDirectory = backupCreateTempDirectory('pinjamalat-backup-');
    $archivePath = $workDirectory . DIRECTORY_SEPARATOR . 'cadangan.zip';
    $zip = new ZipArchive();
    $zipOpened = false;
    $transactionStarted = false;

    try {
        $manifest = [
            'format' => BACKUP_FORMAT,
            'version' => BACKUP_VERSION,
            'database' => (string)$pdo->query('SELECT DATABASE()')->fetchColumn(),
            'created_at' => date(DATE_ATOM),
            'tables' => [],
            'assets' => [],
        ];

        if ($holdTransactionForClear) {
            $pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
        }
        $pdo->beginTransaction();
        $transactionStarted = true;
        $tableIndex = 0;
        $tableFiles = [];
        foreach ($schema as $table => $definition) {
            $tableIndex++;
            $relativeFile = sprintf('data/table-%03d.jsonl', $tableIndex);
            $jsonlPath = $workDirectory . DIRECTORY_SEPARATOR . sprintf('table-%03d.jsonl', $tableIndex);
            $handle = fopen($jsonlPath, 'wb');
            if ($handle === false) {
                throw new RuntimeException('Tidak dapat menulis data cadangan sementara.');
            }

            $rowCount = 0;
            try {
                $statement = $pdo->query('SELECT * FROM ' . backupQuoteIdentifier($table));
                while ($row = $statement->fetch(PDO::FETCH_ASSOC)) {
                    $line = json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    if (strlen($line) > MAX_BACKUP_ROW_BYTES) {
                        throw new RuntimeException('Satu baris data tabel ' . $table . ' melebihi batas ukuran yang didukung.');
                    }
                    if (fwrite($handle, $line . "\n") === false) {
                        throw new RuntimeException('Gagal menulis data cadangan sementara.');
                    }
                    $rowCount++;
                }
            } finally {
                fclose($handle);
            }

            $manifest['tables'][] = [
                'name' => $table,
                'columns' => $definition['columns'],
                'file' => $relativeFile,
                'rows' => $rowCount,
            ];
            $tableFiles[] = [$jsonlPath, $relativeFile];
        }
        if (!$holdTransactionForClear) {
            $pdo->commit();
            $transactionStarted = false;
        }

        $projectRoot = realpath(dirname(__DIR__));
        $uploadsDirectory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
        $assetDirectory = $uploadsDirectory . DIRECTORY_SEPARATOR . 'alat';
        $expectedAssetDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'alat';
        if (!$projectRoot || is_link($uploadsDirectory) || is_link($assetDirectory)
            || !is_dir($assetDirectory) || realpath($assetDirectory) !== $expectedAssetDirectory) {
            throw new RuntimeException('Folder uploads/alat tidak tersedia atau tidak aman untuk dicadangkan.');
        }
        $assets = [];
        $skippedAssets = 0;
        foreach (new DirectoryIterator($assetDirectory) as $file) {
            if ($file->isDot()) {
                continue;
            }
            if (!$file->isFile() || $file->isLink()) {
                $skippedAssets++;
                continue;
            }
            $name = $file->getFilename();
            if (backupAllowedAssetName($name)) {
                $assets[] = [$file->getPathname(), 'uploads/alat/' . $name];
                $manifest['assets'][] = $name;
            } else {
                $skippedAssets++;
            }
        }

        if ($zip->open($archivePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Tidak dapat membuat file ZIP cadangan.');
        }
        $zipOpened = true;
        foreach ($tableFiles as [$source, $destination]) {
            if (!$zip->addFile($source, $destination)) {
                throw new RuntimeException('Gagal memasukkan data tabel ke dalam ZIP.');
            }
        }
        foreach ($assets as [$source, $destination]) {
            if (!$zip->addFile($source, $destination)) {
                throw new RuntimeException('Gagal memasukkan foto alat ke dalam ZIP.');
            }
        }
        if (!$zip->addFromString(
            'manifest.json',
            json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)
        )) {
            throw new RuntimeException('Gagal menulis informasi cadangan.');
        }
        $zipClosed = $zip->close();
        $zipOpened = false;
        if (!$zipClosed) {
            throw new RuntimeException('Gagal menyelesaikan file ZIP cadangan.');
        }
        if (filesize($archivePath) > MAX_BACKUP_ARCHIVE_BYTES) {
            throw new RuntimeException('File cadangan melebihi batas ukuran pemulihan 512 MB.');
        }

        return [
            $archivePath,
            $workDirectory,
            array_column($assets, 0),
            $skippedAssets,
        ];
    } catch (Throwable $error) {
        if ($transactionStarted && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($zipOpened) {
            $zip->close();
        }
        backupRemoveTempDirectory($workDirectory);
        throw $error;
    }
}

function backupValidateRows(ZipArchive $zip, array $table, ?callable $callback = null): int
{
    $stream = $zip->getStream($table['file']);
    if ($stream === false) {
        throw new BackupInputException('File data tabel tidak ditemukan dalam cadangan.');
    }

    $rowCount = 0;
    try {
        while (($line = fgets($stream, MAX_BACKUP_ROW_BYTES + 2)) !== false) {
            if (strlen($line) > MAX_BACKUP_ROW_BYTES || substr($line, -1) !== "\n") {
                throw new BackupInputException('Ada baris data terlalu besar atau tidak lengkap dalam cadangan.');
            }
            $row = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($row) || array_is_list($row) || array_keys($row) !== $table['columns']) {
                throw new BackupInputException('Format kolom data cadangan tidak sesuai.');
            }
            foreach ($row as $value) {
                if (!is_scalar($value) && $value !== null) {
                    throw new BackupInputException('Format nilai data cadangan tidak didukung.');
                }
            }
            if ($callback) {
                $callback($row);
            }
            $rowCount++;
        }
    } catch (JsonException $error) {
        throw new BackupInputException('Data JSON dalam cadangan rusak.');
    } finally {
        fclose($stream);
    }

    if ($rowCount !== $table['rows']) {
        throw new BackupInputException('Jumlah baris data tidak cocok dengan informasi cadangan.');
    }
    return $rowCount;
}

function backupReadAndValidateArchive(ZipArchive $zip, PDO $pdo): array
{
    $manifestJson = $zip->getFromName('manifest.json');
    if ($manifestJson === false) {
        throw new BackupInputException('File manifest.json tidak ditemukan.');
    }
    try {
        $manifest = json_decode($manifestJson, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new BackupInputException('Informasi cadangan rusak atau tidak terbaca.');
    }

    if (!is_array($manifest)
        || ($manifest['format'] ?? null) !== BACKUP_FORMAT
        || ($manifest['version'] ?? null) !== BACKUP_VERSION
        || !isset($manifest['tables'], $manifest['assets'])
        || !is_array($manifest['tables'])
        || !array_is_list($manifest['tables'])
        || !is_array($manifest['assets'])
        || !array_is_list($manifest['assets'])) {
        throw new BackupInputException('Format atau versi file cadangan tidak didukung.');
    }

    $schema = backupGetSchema($pdo);
    $manifestTables = [];
    $expectedEntries = ['manifest.json' => true];
    foreach ($manifest['tables'] as $index => $table) {
        if (!is_array($table)
            || !isset($table['name'], $table['columns'], $table['file'], $table['rows'])
            || !is_string($table['name'])
            || !is_array($table['columns'])
            || !is_string($table['file'])
            || !is_int($table['rows'])
            || $table['rows'] < 0
            || isset($manifestTables[$table['name']])) {
            throw new BackupInputException('Daftar tabel pada file cadangan tidak valid.');
        }

        $name = $table['name'];
        $expectedFile = sprintf('data/table-%03d.jsonl', $index + 1);
        if (!isset($schema[$name])
            || $schema[$name]['columns'] !== $table['columns']
            || $table['file'] !== $expectedFile) {
            throw new BackupInputException('Struktur database tidak cocok dengan file cadangan. Gunakan versi aplikasi dan database yang sama.');
        }

        $manifestTables[$name] = $table;
        $expectedEntries[$table['file']] = true;
    }
    if (array_keys($manifestTables) !== array_keys($schema)) {
        throw new BackupInputException('Daftar tabel database tidak cocok dengan file cadangan.');
    }

    foreach ($manifest['assets'] as $asset) {
        if (!is_string($asset) || !backupAllowedAssetName($asset)) {
            throw new BackupInputException('Nama foto alat dalam cadangan tidak valid.');
        }
        $expectedEntries['uploads/alat/' . $asset] = true;
    }
    if (count($manifest['assets']) !== count(array_unique($manifest['assets']))) {
        throw new BackupInputException('Daftar foto alat pada cadangan berisi nama ganda.');
    }

    $totalContentBytes = 0;
    $manifestStat = $zip->statName('manifest.json');
    if (!$manifestStat || $manifestStat['size'] > 1048576) {
        throw new BackupInputException('Ukuran informasi cadangan tidak valid.');
    }
    for ($index = 0; $index < $zip->numFiles; $index++) {
        $stat = $zip->statIndex($index);
        if (!$stat || !isset($expectedEntries[$stat['name']])) {
            throw new BackupInputException('ZIP berisi file tambahan yang tidak dikenal.');
        }
        unset($expectedEntries[$stat['name']]);
        $totalContentBytes += (int)$stat['size'];
        if ($totalContentBytes > MAX_BACKUP_CONTENT_BYTES) {
            throw new BackupInputException('Ukuran isi cadangan melebihi batas 1 GB.');
        }
    }
    if ($expectedEntries) {
        throw new BackupInputException('Ada file data yang hilang dari ZIP cadangan.');
    }

    foreach ($manifest['tables'] as $table) {
        backupValidateRows($zip, $table);
    }

    foreach ($schema as $definition) {
        if (strcasecmp((string)$definition['engine'], 'InnoDB') !== 0) {
            throw new BackupInputException('Pemulihan aman hanya mendukung tabel dengan engine InnoDB.');
        }
    }

    return [$manifest, $schema, $manifestTables];
}

function backupRestoreRows(ZipArchive $zip, array $table, callable $callback): void
{
    backupValidateRows($zip, $table, $callback);
}

function backupRestoreDatabase(PDO $pdo, ZipArchive $zip, array $manifest, array $schema, array $tables): void
{
    $insertOrder = [
        'users' => 0,
        'kategori' => 1,
        'alat' => 2,
        'schema_migrations' => 3,
        'kode_aset_sequence' => 4,
        'alat_unit' => 5,
        'peminjaman' => 6,
        'peminjaman_unit' => 7,
        'pengembalian' => 8,
        'opname_sesi' => 9,
        'opname_unit' => 10,
        'log_aktivitas' => 100,
    ];
    $orderedTables = array_values($tables);
    usort($orderedTables, static function (array $left, array $right) use ($insertOrder): int {
        $leftOrder = $insertOrder[$left['name']] ?? 50;
        $rightOrder = $insertOrder[$right['name']] ?? 50;
        return ($leftOrder <=> $rightOrder) ?: strcmp($left['name'], $right['name']);
    });

    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    try {
        $pdo->beginTransaction();
        foreach ($schema as $name => $definition) {
            $pdo->exec('DELETE FROM ' . backupQuoteIdentifier($name));
        }

        foreach ($orderedTables as $table) {
            if ($table['name'] === 'log_aktivitas') {
                continue;
            }
            $columns = array_map('backupQuoteIdentifier', $table['columns']);
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $insert = $pdo->prepare(
                'INSERT INTO ' . backupQuoteIdentifier($table['name'])
                . ' (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')'
            );
            backupRestoreRows($zip, $table, static function (array $row) use ($insert, $table): void {
                $insert->execute(array_map(static function (string $column) use ($row): mixed {
                    return $row[$column];
                }, $table['columns']));
            });
        }

        $repairKeys = [
            'alat_unit' => 'id_unit',
            'peminjaman_unit' => 'id_peminjaman_unit',
            'peminjaman' => 'id_peminjaman',
            'alat' => 'id_alat',
        ];
        foreach ($repairKeys as $tableName => $primaryKey) {
            if (!isset($tables[$tableName])) {
                continue;
            }
            $table = $tables[$tableName];
            if (!in_array($primaryKey, $table['columns'], true)) {
                throw new RuntimeException('Primary key tabel cadangan tidak sesuai.');
            }
            $updatedColumns = array_values(array_filter(
                $table['columns'],
                static fn(string $column): bool => $column !== $primaryKey
            ));
            if (!$updatedColumns) {
                continue;
            }
            $set = implode(', ', array_map(
                static fn(string $column): string => backupQuoteIdentifier($column) . ' = ?',
                $updatedColumns
            ));
            $update = $pdo->prepare(
                'UPDATE ' . backupQuoteIdentifier($tableName)
                . ' SET ' . $set . ' WHERE ' . backupQuoteIdentifier($primaryKey) . ' = ?'
            );
            backupRestoreRows($zip, $table, static function (array $row) use ($update, $updatedColumns, $primaryKey): void {
                $values = array_map(static function (string $column) use ($row): mixed {
                    return $row[$column];
                }, $updatedColumns);
                $values[] = $row[$primaryKey];
                $update->execute($values);
            });
        }

        if (isset($tables['log_aktivitas'])) {
            $pdo->exec('DELETE FROM `log_aktivitas`');
            $table = $tables['log_aktivitas'];
            $columns = array_map('backupQuoteIdentifier', $table['columns']);
            $placeholders = implode(', ', array_fill(0, count($columns), '?'));
            $insert = $pdo->prepare(
                'INSERT INTO `log_aktivitas` (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')'
            );
            backupRestoreRows($zip, $table, static function (array $row) use ($insert, $table): void {
                $insert->execute(array_map(static function (string $column) use ($row): mixed {
                    return $row[$column];
                }, $table['columns']));
            });
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    } finally {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

function backupStageAssets(ZipArchive $zip, array $assets): array
{
    $directory = backupCreateTempDirectory('pinjamalat-restore-');
    try {
        foreach ($assets as $name) {
            $source = $zip->getStream('uploads/alat/' . $name);
            $destination = fopen($directory . DIRECTORY_SEPARATOR . $name, 'wb');
            if ($source === false || $destination === false) {
                if (is_resource($source)) {
                    fclose($source);
                }
                if (is_resource($destination)) {
                    fclose($destination);
                }
                throw new BackupInputException('Gagal menyiapkan foto alat dari file cadangan.');
            }
            $copied = stream_copy_to_stream($source, $destination);
            fclose($source);
            fclose($destination);
            if ($copied === false) {
                throw new BackupInputException('Gagal mengekstrak foto alat dari file cadangan.');
            }
        }
        return [$directory, $assets];
    } catch (Throwable $error) {
        backupRemoveTempDirectory($directory);
        throw $error;
    }
}

function backupRestoreAssets(string $directory, array $assets): void
{
    $projectRoot = realpath(dirname(__DIR__));
    $uploads = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    $destinationDirectory = $uploads . DIRECTORY_SEPARATOR . 'alat';
    if (is_link($uploads) || is_link($destinationDirectory)) {
        throw new RuntimeException('Folder uploads tidak aman untuk pemulihan foto.');
    }
    if (!is_dir($uploads) && !mkdir($uploads, 0755)) {
        throw new RuntimeException('Folder uploads tidak dapat dibuat.');
    }
    if (!is_dir($destinationDirectory) && !mkdir($destinationDirectory, 0755)) {
        throw new RuntimeException('Folder uploads/alat tidak dapat dibuat.');
    }
    $expectedDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'alat';
    if (realpath($destinationDirectory) !== $expectedDirectory) {
        throw new RuntimeException('Lokasi folder foto alat tidak sesuai.');
    }

    foreach ($assets as $name) {
        $destination = $destinationDirectory . DIRECTORY_SEPARATOR . $name;
        if (is_link($destination) || !copy($directory . DIRECTORY_SEPARATOR . $name, $destination)) {
            throw new RuntimeException('Tidak semua foto alat berhasil dipulihkan.');
        }
    }
}

function backupClearOperationalData(PDO $pdo): void
{
    if (!$pdo->inTransaction()) {
        throw new RuntimeException('Pengosongan harus dilakukan dalam transaksi backup.');
    }

    $schema = backupGetSchema($pdo);
    if (!isset($schema['users'])
        || !in_array('role', $schema['users']['columns'], true)
        || !in_array('status', $schema['users']['columns'], true)) {
        throw new RuntimeException('Struktur tabel pengguna tidak sesuai untuk mengosongkan data dengan aman.');
    }

    foreach ($schema as $table => $definition) {
        if (strcasecmp((string)$definition['engine'], 'InnoDB') !== 0) {
            throw new RuntimeException('Tabel ' . $table . ' tidak menggunakan InnoDB; pengosongan data dibatalkan.');
        }
    }

    $activeAdminCount = (int)$pdo->query("
        SELECT COUNT(*) FROM `users`
        WHERE `role` = 'admin' AND `status` = 'aktif'
    ")->fetchColumn();
    if ($activeAdminCount < 1) {
        throw new RuntimeException('Pengosongan dibatalkan karena tidak ada akun admin aktif untuk mengakses restore.');
    }

    $foreignKeyChecksDisabled = false;
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $foreignKeyChecksDisabled = true;
        foreach ($schema as $table => $definition) {
            if (in_array($table, ['users', 'schema_migrations', 'log_aktivitas'], true)) {
                continue;
            }
            $pdo->exec('DELETE FROM ' . backupQuoteIdentifier($table));
        }

        $pdo->exec("DELETE FROM `users` WHERE `role` <> 'admin' OR `role` IS NULL");
        if (isset($schema['log_aktivitas'])) {
            $pdo->exec('DELETE FROM `log_aktivitas`');
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        $foreignKeyChecksDisabled = false;
    } finally {
        if ($foreignKeyChecksDisabled) {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }
}

function backupClearAssets(array $files, string $expectedDirectory): array
{
    $failed = [];
    foreach ($files as $path) {
        if (dirname($path) !== $expectedDirectory
            || realpath(dirname($path)) !== $expectedDirectory
            || is_link($path)
            || (is_file($path) && !unlink($path))) {
            $failed[] = basename($path);
        }
    }
    return $failed;
}

function backupRedirect(string $type, string $message): never
{
    setFlash($type, $message);
    header('Location: cadangan.php');
    exit;
}

if (($_GET['action'] ?? '') === 'download-sql') {
    $dumpPath = null;
    $downloadError = false;
    try {
        $dumpPath = backupCreateSqlDump($host, $dbname, $username, $password);
        $safeDatabaseName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $dbname);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="backup-' . $safeDatabaseName . '-' . date('Ymd-His') . '.sql"');
        header('Content-Length: ' . filesize($dumpPath));
        header('Cache-Control: no-store, private');
        if (readfile($dumpPath) === false) {
            throw new RuntimeException('File backup SQL tidak dapat dibaca.');
        }
    } catch (Throwable $error) {
        error_log('Backup SQL gagal: ' . $error->getMessage());
        $downloadError = true;
    } finally {
        if ($dumpPath && is_file($dumpPath)) {
            unlink($dumpPath);
        }
    }
    if ($downloadError) {
        http_response_code(500);
        exit('Backup database gagal. Periksa konfigurasi mysqldump dan log server.');
    }
    exit;
}

if (($_GET['action'] ?? '') === 'download') {
    $archive = null;
    $workDirectory = null;
    $downloadError = false;
    try {
        [$archive, $workDirectory] = backupCreateArchive($pdo);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="pinjamalat-backup-' . date('Ymd-His') . '.zip"');
        header('Content-Length: ' . filesize($archive));
        header('Cache-Control: no-store, private');
        readfile($archive);
    } catch (Throwable $error) {
        error_log('Backup gagal: ' . $error->getMessage());
        $downloadError = true;
    } finally {
        backupRemoveTempDirectory($workDirectory);
    }
    if ($downloadError) {
        http_response_code(500);
        exit('Pembuatan cadangan gagal. Periksa log server dan pastikan ruang penyimpanan cukup.');
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_SESSION['backup_csrf'])
        || !hash_equals($_SESSION['backup_csrf'], (string)($_POST['csrf_token'] ?? ''))) {
        backupRedirect('error', 'Permintaan tidak valid. Muat ulang halaman lalu coba kembali.');
    }

    if (($_POST['action'] ?? '') === 'clear-data') {
        if (($_POST['confirmation'] ?? '') !== 'KOSONGKAN DATA') {
            backupRedirect('error', 'Ketik KOSONGKAN DATA untuk mengonfirmasi pengosongan.');
        }

        $archivePath = null;
        $workDirectory = null;
        $assetFiles = [];
        $skippedAssets = 0;
        $projectRoot = realpath(dirname(__DIR__));
        if (!$projectRoot) {
            backupRedirect('error', 'Folder aplikasi tidak dapat diverifikasi. Data tidak dikosongkan.');
        }
        $expectedAssetDirectory = $projectRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'alat';
        try {
            set_time_limit(0);
            [$archivePath, $workDirectory, $assetFiles, $skippedAssets] = backupCreateArchive($pdo, true);
        } catch (Throwable $error) {
            error_log('Pengosongan data gagal: ' . $error->getMessage());
            backupRemoveTempDirectory($workDirectory);
            backupRedirect('error', 'Data tidak dikosongkan. Backup otomatis gagal dibuat; periksa log server.');
        }

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="backup-sebelum-pengosongan-' . date('Ymd-His') . '.zip"');
        header('Content-Length: ' . filesize($archivePath));
        header('Cache-Control: no-store, private');
        ignore_user_abort(true);
        $bytesSent = readfile($archivePath);
        flush();
        if ($bytesSent === false || connection_aborted()) {
            error_log('Unduhan backup sebelum pengosongan gagal atau terputus; data tidak dikosongkan.');
            setFlash('error', 'Unduhan backup gagal atau terputus. Data tidak dikosongkan; coba lagi.');
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            backupRemoveTempDirectory($workDirectory);
            exit;
        }

        try {
            backupClearOperationalData($pdo);
            $pdo->commit();
            $assetFailures = backupClearAssets($assetFiles, $expectedAssetDirectory);
            $warning = $assetFailures || $skippedAssets > 0;
            if ($assetFailures) {
                error_log('Tidak semua foto alat berhasil dihapus: ' . implode(', ', $assetFailures));
            }
            setFlash(
                $warning ? 'warning' : 'success',
                $warning
                    ? 'Backup ZIP sudah diunduh dan data tabel dikosongkan. Beberapa file foto tidak dapat dibersihkan seluruhnya.'
                    : 'Backup ZIP sudah diunduh; data tabel dan foto alat berhasil dikosongkan. Gunakan ZIP tersebut untuk restore.'
            );
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Pengosongan data setelah backup gagal: ' . $error->getMessage());
            setFlash('error', 'Backup ZIP berhasil dibuat, tetapi data tidak berhasil dikosongkan. Data tetap tersimpan; periksa log server.');
        }
        backupRemoveTempDirectory($workDirectory);
        exit;
    }

    if (($_POST['confirmation'] ?? '') !== 'GANTI DATA') {
        backupRedirect('error', 'Ketik GANTI DATA untuk mengonfirmasi pemulihan.');
    }
    if (!isset($_FILES['backup_file']) || $_FILES['backup_file']['error'] !== UPLOAD_ERR_OK) {
        backupRedirect('error', 'Pilih file backup ZIP atau SQL yang valid untuk dipulihkan.');
    }

    $uploadedFile = $_FILES['backup_file']['tmp_name'];
    $extension = strtolower(pathinfo($_FILES['backup_file']['name'], PATHINFO_EXTENSION));
    if (!is_uploaded_file($uploadedFile)
        || filesize($uploadedFile) > MAX_BACKUP_ARCHIVE_BYTES
        || !in_array($extension, ['zip', 'sql'], true)) {
        backupRedirect('error', 'File harus berupa ZIP atau SQL dan ukurannya tidak boleh melebihi 512 MB.');
    }

    if ($extension === 'sql') {
        try {
            backupRestoreSqlDump($uploadedFile, $dbname, $host, $username, $password);
        } catch (BackupInputException $error) {
            error_log('File restore SQL ditolak: ' . $error->getMessage());
            backupRedirect('error', $error->getMessage());
        } catch (Throwable $error) {
            error_log('Restore SQL gagal: ' . $error->getMessage());
            backupRedirect('error', $error->getMessage());
        }
        backupRedirect('success', 'Backup database SQL berhasil dipulihkan. File foto alat tidak termasuk dalam SQL.');
    }

    if (!class_exists(ZipArchive::class)) {
        backupRedirect('error', 'Ekstensi PHP ZipArchive belum aktif.');
    }

    $zip = new ZipArchive();
    $zipOpened = false;
    $tempDirectory = null;
    $stagedAssets = [];
    $redirectType = 'error';
    $redirectMessage = 'Pemulihan gagal dan perubahan database dibatalkan. Periksa log server.';
    try {
        if ($zip->open($uploadedFile) !== true) {
            throw new BackupInputException('File ZIP tidak dapat dibuka.');
        }
        $zipOpened = true;
        [$manifest, $schema, $tables] = backupReadAndValidateArchive($zip, $pdo);
        [$tempDirectory, $stagedAssets] = backupStageAssets($zip, $manifest['assets']);
        backupRestoreDatabase($pdo, $zip, $manifest, $schema, $tables);
        $zipClosed = $zip->close();
        $zipOpened = false;
        if (!$zipClosed) {
            throw new RuntimeException('File ZIP tidak dapat ditutup setelah proses restore.');
        }

        try {
            backupRestoreAssets($tempDirectory, $stagedAssets);
            $redirectType = 'success';
            $redirectMessage = 'Data dan foto alat berhasil dipulihkan dari cadangan.';
        } catch (Throwable $error) {
            error_log('Foto cadangan tidak sepenuhnya pulih: ' . $error->getMessage());
            $redirectType = 'warning';
            $redirectMessage = 'Data database berhasil dipulihkan, tetapi foto alat tidak sepenuhnya pulih. Periksa folder uploads/alat.';
        }
    } catch (BackupInputException $error) {
        error_log('File cadangan ditolak: ' . $error->getMessage());
        $redirectMessage = $error->getMessage();
    } catch (Throwable $error) {
        error_log('Pemulihan cadangan gagal: ' . $error->getMessage());
    } finally {
        if ($zipOpened) {
            $zip->close();
        }
        backupRemoveTempDirectory($tempDirectory);
    }
    backupRedirect($redirectType, $redirectMessage);
}

if (!isset($_SESSION['backup_csrf'])) {
    $_SESSION['backup_csrf'] = bin2hex(random_bytes(32));
}

$pageTitle = 'Backup & Restore';
include 'includes/header.php';
?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card slide-up h-100">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-database-down me-2 text-primary"></i>Backup Data</h6>
            </div>
            <div class="card-body">
                <p class="text-muted">Unduh cadangan semua data tabel dan foto alat di folder <code>uploads/alat</code>.</p>
                <a class="btn btn-outline-primary mb-2" href="cadangan.php?action=download-sql">
                    <i class="bi bi-database-down me-2"></i>Backup Database (.sql)
                </a>
                <div class="form-text mb-3">File SQL mencakup tabel, view, routine, trigger, dan event. Untuk foto alat, gunakan ZIP di bawah.</div>
                <a class="btn btn-primary-custom" href="cadangan.php?action=download">
                    <i class="bi bi-download me-2"></i>Unduh File Backup
                </a>
            </div>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card slide-up h-100">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-database-up me-2 text-warning"></i>Restore Data</h6>
            </div>
            <div class="card-body">
                <div class="alert alert-warning">
                    Restore mengembalikan kondisi sesuai isi file backup, bukan mengosongkan database. Data yang tersimpan di dalam backup akan muncul kembali. Unduh backup terbaru sebelum melanjutkan.
                    ZIP memulihkan data dan foto aplikasi; SQL memulihkan database untuk nama database yang sama. Impor SQL tidak transaksional, sehingga kegagalan di tengah proses dapat meninggalkan perubahan sebagian.
                </div>
                <form method="post" enctype="multipart/form-data" onsubmit="return confirm('Seluruh isi database akan diganti sesuai file backup. Lanjutkan?')">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['backup_csrf']) ?>">
                    <div class="mb-3">
                        <label for="backup_file" class="form-label">File backup (.zip atau .sql)</label>
                        <input class="form-control" type="file" id="backup_file" name="backup_file" accept=".zip,.sql,application/zip,application/sql" required>
                        <div class="form-text">ZIP harus dibuat dari aplikasi. SQL harus merupakan hasil backup MySQL aplikasi. Ukuran maksimum 512 MB.</div>
                    </div>
                    <div class="mb-3">
                        <label for="confirmation" class="form-label">Ketik <strong>GANTI DATA</strong> untuk melanjutkan</label>
                        <input class="form-control" type="text" id="confirmation" name="confirmation" autocomplete="off" required>
                    </div>
                    <button class="btn btn-warning" type="submit">
                        <i class="bi bi-arrow-counterclockwise me-2"></i>Pulihkan Backup
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<div class="row g-4 mt-1">
    <div class="col-12">
        <div class="card slide-up border-danger">
            <div class="card-header">
                <h6 class="mb-0 text-danger"><i class="bi bi-exclamation-octagon me-2"></i>Kosongkan Data</h6>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    Sistem mengunduh backup ZIP otomatis terlebih dahulu. Setelah file terkirim, tabel operasional
                    dan foto alat dikosongkan. Akun admin dan catatan migrasi tetap dipertahankan. Simpan ZIP untuk
                    memulihkan data melalui formulir Restore di atas.
                </p>
                <form method="post" onsubmit="return confirm('Aplikasi akan mengunduh backup ZIP terlebih dahulu, lalu mengosongkan seluruh data operasional. Akun admin tetap ada. Lanjutkan?')">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['backup_csrf']) ?>">
                    <input type="hidden" name="action" value="clear-data">
                    <div class="mb-3">
                        <label for="clear_confirmation" class="form-label">Ketik <strong>KOSONGKAN DATA</strong> untuk melanjutkan</label>
                        <input class="form-control" type="text" id="clear_confirmation" name="confirmation" autocomplete="off" required>
                    </div>
                    <button class="btn btn-danger" type="submit">
                        <i class="bi bi-trash3 me-2"></i>Backup lalu Kosongkan Data
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php include 'includes/footer.php'; ?>
