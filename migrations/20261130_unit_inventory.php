<?php
require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Migration hanya dapat dijalankan melalui CLI.\n");
}

$migrationName = '20261130_unit_inventory';
$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration = ?');
$check->execute([$migrationName]);
if ($check->fetchColumn()) {
    echo "Migrasi sudah diterapkan.\n";
    exit(0);
}

function columnExists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?
    ");
    $stmt->execute([$table, $column]);
    return (bool)$stmt->fetchColumn();
}

function indexExists(PDO $pdo, string $table, string $index): bool
{
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?
    ");
    $stmt->execute([$table, $index]);
    return (bool)$stmt->fetchColumn();
}

function addColumn(PDO $pdo, string $table, string $column, string $definition): void
{
    if (!columnExists($pdo, $table, $column)) {
        $pdo->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
    }
}

function ensureTable(PDO $pdo, string $name, string $definition): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS `$name` ($definition) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
}

$pdo->exec("
    CREATE TABLE IF NOT EXISTS kode_aset_sequence (
        prefix VARCHAR(3) NOT NULL PRIMARY KEY,
        nomor_terakhir INT UNSIGNED NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
");

addColumn($pdo, 'alat', 'prefix_aset', "VARCHAR(3) NOT NULL DEFAULT 'TLS' AFTER kode_alat");
addColumn($pdo, 'alat', 'metode_pelacakan', "ENUM('unit','jumlah') NOT NULL DEFAULT 'unit' AFTER barcode");
addColumn($pdo, 'alat', 'barcode_lama', 'VARCHAR(30) DEFAULT NULL AFTER barcode');
addColumn($pdo, 'alat', 'gambar', 'VARCHAR(255) DEFAULT NULL AFTER keterangan');

if (indexExists($pdo, 'alat', 'uq_alat_barcode')) {
    $pdo->exec('ALTER TABLE alat DROP INDEX uq_alat_barcode');
}
if (!indexExists($pdo, 'alat', 'idx_alat_barcode')) {
    $pdo->exec('ALTER TABLE alat ADD KEY idx_alat_barcode (barcode)');
}
$pdo->exec('DROP TRIGGER IF EXISTS trg_alat_bi_barcode');

ensureTable($pdo, 'alat_unit', "
    id_unit INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_alat INT NOT NULL,
    kode_aset VARCHAR(20) NOT NULL,
    nomor_urut INT UNSIGNED NOT NULL,
    nomor_seri VARCHAR(100) DEFAULT NULL,
    tahun_perolehan SMALLINT UNSIGNED DEFAULT NULL,
    lokasi VARCHAR(100) DEFAULT NULL,
    kelompok VARCHAR(50) DEFAULT NULL,
    foto_kondisi VARCHAR(255) DEFAULT NULL,
    kondisi ENUM('baik','rusak ringan','rusak berat') NOT NULL DEFAULT 'baik',
    status ENUM('tersedia','dipinjam','rusak','hilang','dihapus') NOT NULL DEFAULT 'tersedia',
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_alat_unit_kode_aset (kode_aset),
    KEY idx_alat_unit_model_status (id_alat, status),
    CONSTRAINT fk_alat_unit_alat FOREIGN KEY (id_alat) REFERENCES alat (id_alat) ON UPDATE CASCADE
");
if (!indexExists($pdo, 'alat_unit', 'uq_alat_unit_nomor_seri')) {
    $pdo->exec('ALTER TABLE alat_unit ADD UNIQUE KEY uq_alat_unit_nomor_seri (nomor_seri)');
}

ensureTable($pdo, 'peminjaman_unit', "
    id_peminjaman_unit INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_peminjaman INT NOT NULL,
    id_unit INT NOT NULL,
    status ENUM('dipinjam','dikembalikan') NOT NULL DEFAULT 'dipinjam',
    dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    dikembalikan_pada DATETIME DEFAULT NULL,
    UNIQUE KEY uq_peminjaman_unit (id_peminjaman, id_unit),
    KEY idx_peminjaman_unit_status (id_peminjaman, status),
    KEY idx_peminjaman_unit_unit (id_unit),
    CONSTRAINT fk_peminjaman_unit_peminjaman FOREIGN KEY (id_peminjaman) REFERENCES peminjaman (id_peminjaman) ON UPDATE CASCADE,
    CONSTRAINT fk_peminjaman_unit_unit FOREIGN KEY (id_unit) REFERENCES alat_unit (id_unit) ON UPDATE CASCADE
");

addColumn($pdo, 'pengembalian', 'id_peminjaman_unit', 'INT DEFAULT NULL AFTER id_peminjaman');
if (!indexExists($pdo, 'pengembalian', 'idx_pengembalian_peminjaman')) {
    $pdo->exec('ALTER TABLE pengembalian ADD KEY idx_pengembalian_peminjaman (id_peminjaman)');
}
if (indexExists($pdo, 'pengembalian', 'uq_pengembalian_peminjaman')) {
    $pdo->exec('ALTER TABLE pengembalian DROP INDEX uq_pengembalian_peminjaman');
}
if (!indexExists($pdo, 'pengembalian', 'uq_pengembalian_unit')) {
    $pdo->exec('ALTER TABLE pengembalian ADD UNIQUE KEY uq_pengembalian_unit (id_peminjaman_unit)');
}

if (!indexExists($pdo, 'pengembalian', 'fk_pengembalian_peminjaman_unit')) {
    $pdo->exec("
        ALTER TABLE pengembalian ADD CONSTRAINT fk_pengembalian_peminjaman_unit
        FOREIGN KEY (id_peminjaman_unit) REFERENCES peminjaman_unit (id_peminjaman_unit) ON UPDATE CASCADE
    ");
}

ensureTable($pdo, 'opname_sesi', "
    id_opname INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nama VARCHAR(100) NOT NULL,
    lokasi VARCHAR(100) DEFAULT NULL,
    status ENUM('aktif','selesai') NOT NULL DEFAULT 'aktif',
    id_petugas INT NOT NULL,
    mulai_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    selesai_pada DATETIME DEFAULT NULL,
    KEY idx_opname_status (status),
    CONSTRAINT fk_opname_petugas FOREIGN KEY (id_petugas) REFERENCES users (id_user) ON UPDATE CASCADE
");

ensureTable($pdo, 'opname_unit', "
    id_opname_unit INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id_opname INT NOT NULL,
    id_unit INT NOT NULL,
    status ENUM('menunggu','ditemukan','tidak_ditemukan') NOT NULL DEFAULT 'menunggu',
    dipindai_pada DATETIME DEFAULT NULL,
    id_petugas_pindai INT DEFAULT NULL,
    UNIQUE KEY uq_opname_sesi_unit (id_opname, id_unit),
    KEY idx_opname_unit_status (id_opname, status),
    CONSTRAINT fk_opname_unit_sesi FOREIGN KEY (id_opname) REFERENCES opname_sesi (id_opname) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_opname_unit_unit FOREIGN KEY (id_unit) REFERENCES alat_unit (id_unit) ON UPDATE CASCADE,
    CONSTRAINT fk_opname_unit_petugas FOREIGN KEY (id_petugas_pindai) REFERENCES users (id_user) ON UPDATE CASCADE
");

$prefixByName = [
    'laptop' => 'LPT',
    'desktop' => 'PC',
    'komputer' => 'PC',
    'cpu' => 'PC',
    'router' => 'RTR',
    'monitor' => 'MON',
    'switch' => 'SWT',
    'keyboard' => 'KBD',
    'proyektor' => 'PRJ',
    'projector' => 'PRJ',
    'mouse' => 'MSE',
    'multimeter' => 'MTR'
];

$pdo->beginTransaction();
try {
    $legacyUnitCount = (int)$pdo->query('SELECT COUNT(*) FROM alat_unit')->fetchColumn();
    if ($legacyUnitCount > 0) {
        throw new RuntimeException('Tabel alat_unit sudah berisi data tetapi migrasi belum tercatat. Migrasi dibatalkan agar kode aset tidak terduplikasi.');
    }

    $models = $pdo->query("
        SELECT a.id_alat, a.kode_alat, a.nama_alat, a.stok, a.kondisi,
            COALESCE(SUM(CASE WHEN p.status = 'disetujui' THEN p.jumlah ELSE 0 END), 0) AS sedang_dipinjam
        FROM alat a
        LEFT JOIN peminjaman p ON p.id_alat = a.id_alat
        GROUP BY a.id_alat
        ORDER BY a.id_alat
    ")->fetchAll();
    $pdo->exec('UPDATE alat SET barcode_lama = barcode, barcode = NULL WHERE barcode = kode_alat AND barcode_lama IS NULL');

    $updatePrefix = $pdo->prepare('UPDATE alat SET prefix_aset = ?, metode_pelacakan = ? WHERE id_alat = ?');
    $insertUnit = $pdo->prepare("
        INSERT INTO alat_unit (id_alat, kode_aset, nomor_urut, kondisi, status)
        VALUES (?, ?, ?, ?, 'tersedia')
    ");
    $updateSequence = $pdo->prepare("
        INSERT INTO kode_aset_sequence (prefix, nomor_terakhir) VALUES (?, ?)
        ON DUPLICATE KEY UPDATE nomor_terakhir = GREATEST(nomor_terakhir, VALUES(nomor_terakhir))
    ");
    $readSequence = $pdo->prepare('SELECT nomor_terakhir FROM kode_aset_sequence WHERE prefix = ?');

    foreach ($models as $model) {
        $name = mb_strtolower($model['nama_alat'], 'UTF-8');
        $prefix = 'TLS';
        foreach ($prefixByName as $keyword => $candidate) {
            if (str_contains($name, $keyword)) {
                $prefix = $candidate;
                break;
            }
        }

        $updatePrefix->execute([$prefix, 'unit', $model['id_alat']]);
        $totalUnits = max(0, (int)$model['stok']) + (int)$model['sedang_dipinjam'];
        $readSequence->execute([$prefix]);
        $lastNumber = (int)($readSequence->fetchColumn() ?: 0);

        for ($index = 0; $index < $totalUnits; $index++) {
            $lastNumber++;
            $code = $prefix . '-' . str_pad((string)$lastNumber, 4, '0', STR_PAD_LEFT);
            $insertUnit->execute([
                $model['id_alat'],
                $code,
                $lastNumber,
                $model['kondisi']
            ]);
        }

        if ($lastNumber > 0) {
            $updateSequence->execute([$prefix, $lastNumber]);
        }
    }

    $activeLoans = $pdo->query("
        SELECT id_peminjaman, id_alat, jumlah
        FROM peminjaman
        WHERE status = 'disetujui'
        ORDER BY id_peminjaman
    ")->fetchAll();
    $selectAvailable = $pdo->prepare("
        SELECT id_unit FROM alat_unit
        WHERE id_alat = ? AND status = 'tersedia'
        ORDER BY id_unit
        LIMIT ? FOR UPDATE
    ");
    $insertAssignment = $pdo->prepare("
        INSERT INTO peminjaman_unit (id_peminjaman, id_unit, status)
        VALUES (?, ?, 'dipinjam')
    ");
    $markBorrowed = $pdo->prepare("UPDATE alat_unit SET status = 'dipinjam' WHERE id_unit = ?");

    foreach ($activeLoans as $loan) {
        $selectAvailable->bindValue(1, (int)$loan['id_alat'], PDO::PARAM_INT);
        $selectAvailable->bindValue(2, (int)$loan['jumlah'], PDO::PARAM_INT);
        $selectAvailable->execute();
        $unitIds = $selectAvailable->fetchAll(PDO::FETCH_COLUMN);
        if (count($unitIds) !== (int)$loan['jumlah']) {
            throw new RuntimeException('Jumlah unit tersedia tidak cukup untuk menghubungkan peminjaman aktif #' . $loan['id_peminjaman'] . '.');
        }
        foreach ($unitIds as $unitId) {
            $insertAssignment->execute([$loan['id_peminjaman'], $unitId]);
            $markBorrowed->execute([$unitId]);
        }
    }

    $pdo->commit();
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Migrasi gagal: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}

$pdo->exec('DROP TRIGGER IF EXISTS trg_pengembalian_ai');
$pdo->exec("
    CREATE TRIGGER trg_pengembalian_ai
    AFTER INSERT ON pengembalian
    FOR EACH ROW
    BEGIN
        DECLARE v_id_alat INT;
        DECLARE v_jumlah INT;
        DECLARE v_id_unit INT;

        IF NEW.id_peminjaman_unit IS NULL THEN
            SELECT id_alat, jumlah INTO v_id_alat, v_jumlah
            FROM peminjaman
            WHERE id_peminjaman = NEW.id_peminjaman;

            UPDATE alat SET stok = stok + v_jumlah WHERE id_alat = v_id_alat;
            UPDATE peminjaman SET status = 'dikembalikan' WHERE id_peminjaman = NEW.id_peminjaman;
        ELSE
            SELECT id_unit INTO v_id_unit
            FROM peminjaman_unit
            WHERE id_peminjaman_unit = NEW.id_peminjaman_unit;

            UPDATE alat_unit
            SET kondisi = NEW.kondisi_kembali,
                status = IF(NEW.kondisi_kembali = 'baik', 'tersedia', 'rusak')
            WHERE id_unit = v_id_unit;

            UPDATE peminjaman_unit
            SET status = 'dikembalikan', dikembalikan_pada = NEW.tgl_kembali
            WHERE id_peminjaman_unit = NEW.id_peminjaman_unit;

            IF NOT EXISTS (
                SELECT 1 FROM peminjaman_unit
                WHERE id_peminjaman = NEW.id_peminjaman AND status = 'dipinjam'
            ) THEN
                UPDATE peminjaman SET status = 'dikembalikan'
                WHERE id_peminjaman = NEW.id_peminjaman;
            END IF;
        END IF;
    END
");

$pdo->exec('DROP TRIGGER IF EXISTS trg_alat_unit_ai_stok');
$pdo->exec("
    CREATE TRIGGER trg_alat_unit_ai_stok
    AFTER INSERT ON alat_unit
    FOR EACH ROW
    BEGIN
        UPDATE alat
        SET stok = stok + 1
        WHERE id_alat = NEW.id_alat
            AND metode_pelacakan = 'unit'
            AND NEW.status = 'tersedia';
    END
");

$pdo->exec('DROP TRIGGER IF EXISTS trg_alat_unit_au_stok');
$pdo->exec("
    CREATE TRIGGER trg_alat_unit_au_stok
    AFTER UPDATE ON alat_unit
    FOR EACH ROW
    BEGIN
        DECLARE v_metode VARCHAR(10);
        SELECT metode_pelacakan INTO v_metode
        FROM alat WHERE id_alat = NEW.id_alat;

        IF v_metode = 'unit' AND OLD.status <> NEW.status THEN
            UPDATE alat
            SET stok = GREATEST(0, stok + (NEW.status = 'tersedia') - (OLD.status = 'tersedia'))
            WHERE id_alat = NEW.id_alat;
        END IF;
    END
");

$pdo->exec('DROP TRIGGER IF EXISTS trg_alat_unit_ad_stok');
$pdo->exec("
    CREATE TRIGGER trg_alat_unit_ad_stok
    AFTER DELETE ON alat_unit
    FOR EACH ROW
    BEGIN
        UPDATE alat
        SET stok = GREATEST(0, stok - 1)
        WHERE id_alat = OLD.id_alat
            AND metode_pelacakan = 'unit'
            AND OLD.status = 'tersedia';
    END
");

$pdo->exec('DROP PROCEDURE IF EXISTS sp_setujui_peminjaman');
$pdo->exec("
    CREATE PROCEDURE sp_setujui_peminjaman (IN p_id_peminjaman INT, IN p_id_petugas INT)
    BEGIN
        DECLARE v_status VARCHAR(20);
        DECLARE v_id_alat INT;
        DECLARE v_jumlah INT;
        DECLARE v_stok INT;
        DECLARE v_metode VARCHAR(10);
        DECLARE v_unit_id INT;
        DECLARE v_jumlah_unit INT DEFAULT 0;
        DECLARE v_selesai TINYINT DEFAULT 0;
        DECLARE cur_units CURSOR FOR
            SELECT id_unit FROM alat_unit
            WHERE id_alat = v_id_alat AND status = 'tersedia'
            ORDER BY id_unit;
        DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_selesai = 1;
        DECLARE EXIT HANDLER FOR SQLEXCEPTION
        BEGIN
            ROLLBACK;
            RESIGNAL;
        END;

        START TRANSACTION;
        SELECT status, id_alat, jumlah
        INTO v_status, v_id_alat, v_jumlah
        FROM peminjaman
        WHERE id_peminjaman = p_id_peminjaman
        FOR UPDATE;

        IF v_status IS NULL THEN
            ROLLBACK;
            SELECT 'GAGAL' AS hasil, 'Peminjaman tidak ditemukan' AS keterangan;
        ELSE
            SELECT metode_pelacakan, stok
            INTO v_metode, v_stok
            FROM alat
            WHERE id_alat = v_id_alat
            FOR UPDATE;

            IF v_status <> 'menunggu' OR v_jumlah < 1 OR v_stok < v_jumlah THEN
                ROLLBACK;
                SELECT 'GAGAL' AS hasil, 'Status bukan menunggu atau stok tidak mencukupi' AS keterangan;
            ELSEIF v_metode = 'unit' THEN
                SELECT COUNT(*) INTO v_jumlah_unit
                FROM alat_unit
                WHERE id_alat = v_id_alat AND status = 'tersedia';

                IF v_jumlah_unit < v_jumlah THEN
                    ROLLBACK;
                    SELECT 'GAGAL' AS hasil, 'Unit tersedia tidak mencukupi' AS keterangan;
                ELSE
                    SET v_selesai = 0;
                    SET v_jumlah_unit = 0;
                    OPEN cur_units;
                    unit_loop: LOOP
                        FETCH cur_units INTO v_unit_id;
                        IF v_selesai = 1 OR v_jumlah_unit >= v_jumlah THEN
                            LEAVE unit_loop;
                        END IF;
                        INSERT INTO peminjaman_unit (id_peminjaman, id_unit, status)
                        VALUES (p_id_peminjaman, v_unit_id, 'dipinjam');
                        UPDATE alat_unit SET status = 'dipinjam' WHERE id_unit = v_unit_id;
                        SET v_jumlah_unit = v_jumlah_unit + 1;
                    END LOOP;
                    CLOSE cur_units;
                    UPDATE peminjaman
                    SET status = 'disetujui', id_petugas = p_id_petugas
                    WHERE id_peminjaman = p_id_peminjaman;
                    COMMIT;
                    SELECT 'BERHASIL' AS hasil;
                END IF;
            ELSE
                UPDATE alat SET stok = stok - v_jumlah WHERE id_alat = v_id_alat;
                UPDATE peminjaman
                SET status = 'disetujui', id_petugas = p_id_petugas
                WHERE id_peminjaman = p_id_peminjaman;
                COMMIT;
                SELECT 'BERHASIL' AS hasil;
            END IF;
        END IF;
    END
");

$pdo->exec('DROP PROCEDURE IF EXISTS sp_proses_pengembalian_unit');
$pdo->exec("
    CREATE PROCEDURE sp_proses_pengembalian_unit (
        IN p_id_peminjaman_unit INT,
        IN p_id_petugas INT,
        IN p_tgl_kembali DATE,
        IN p_kondisi VARCHAR(20)
    )
    BEGIN
        DECLARE v_id_peminjaman INT;
        DECLARE v_status VARCHAR(20);
        DECLARE v_tgl_rencana DATE;
        DECLARE v_hari_terlambat INT;
        DECLARE v_denda DECIMAL(10,2);
        DECLARE EXIT HANDLER FOR SQLEXCEPTION
        BEGIN
            ROLLBACK;
            RESIGNAL;
        END;

        START TRANSACTION;
        SELECT pu.id_peminjaman, p.status, p.tgl_kembali_rencana
        INTO v_id_peminjaman, v_status, v_tgl_rencana
        FROM peminjaman_unit pu
        JOIN peminjaman p ON p.id_peminjaman = pu.id_peminjaman
        WHERE pu.id_peminjaman_unit = p_id_peminjaman_unit
            AND pu.status = 'dipinjam'
        FOR UPDATE;

        IF v_id_peminjaman IS NULL OR v_status <> 'disetujui' THEN
            ROLLBACK;
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Unit tidak sedang dipinjam atau peminjaman tidak aktif';
        ELSE
            SET v_hari_terlambat = GREATEST(0, DATEDIFF(p_tgl_kembali, v_tgl_rencana));
            SET v_denda = fn_hitung_denda(v_tgl_rencana, p_tgl_kembali, 1);
            INSERT INTO pengembalian (
                id_peminjaman, id_peminjaman_unit, id_petugas, tgl_kembali,
                kondisi_kembali, hari_terlambat, denda
            ) VALUES (
                v_id_peminjaman, p_id_peminjaman_unit, p_id_petugas, p_tgl_kembali,
                p_kondisi, v_hari_terlambat, v_denda
            );
            COMMIT;
            SELECT v_hari_terlambat AS hari_terlambat, v_denda AS denda;
        END IF;
    END
");

$pdo->exec("
    CREATE OR REPLACE VIEW v_inventaris_alat AS
    SELECT a.id_alat, a.kode_alat, a.barcode, a.prefix_aset, a.metode_pelacakan,
        a.nama_alat, k.nama_kategori, a.kondisi,
        CASE WHEN a.metode_pelacakan = 'unit' THEN COALESCE(u.tersedia, 0) ELSE a.stok END AS stok_tersedia,
        CASE WHEN a.metode_pelacakan = 'unit' THEN COALESCE(u.dipinjam, 0) ELSE COALESCE(p.dipinjam, 0) END AS sedang_dipinjam,
        CASE WHEN a.metode_pelacakan = 'unit' THEN COALESCE(u.total, 0) ELSE a.stok + COALESCE(p.dipinjam, 0) END AS total_aset
    FROM alat a
    JOIN kategori k ON k.id_kategori = a.id_kategori
    LEFT JOIN (
        SELECT id_alat,
            SUM(status = 'tersedia') AS tersedia,
            SUM(status = 'dipinjam') AS dipinjam,
            SUM(status <> 'dihapus') AS total
        FROM alat_unit
        GROUP BY id_alat
    ) u ON u.id_alat = a.id_alat
    LEFT JOIN (
        SELECT id_alat, SUM(jumlah) AS dipinjam
        FROM peminjaman
        WHERE status = 'disetujui'
        GROUP BY id_alat
    ) p ON p.id_alat = a.id_alat
");

$pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)')->execute([$migrationName]);
echo "Migrasi unit berhasil. Data peminjaman lama tetap tersimpan.\n";
