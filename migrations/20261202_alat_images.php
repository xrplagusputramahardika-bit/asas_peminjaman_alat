<?php
require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Migrasi hanya dapat dijalankan melalui CLI.\n");
}

$migrationName = '20261202_alat_images';
$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration = ?');
$check->execute([$migrationName]);
if ($check->fetchColumn()) {
    echo "Migrasi gambar alat sudah diterapkan.\n";
    exit(0);
}

$columnCheck = $pdo->prepare("
    SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'alat' AND COLUMN_NAME = 'gambar'
");
$columnCheck->execute();
if (!(int)$columnCheck->fetchColumn()) {
    $pdo->exec('ALTER TABLE alat ADD COLUMN gambar VARCHAR(255) DEFAULT NULL AFTER keterangan');
}

$images = [
    1 => '1.jpg',
    2 => '2.png',
    3 => '3.jpg',
    4 => '4.jpg',
    5 => '5.jpg',
    6 => '6.jpeg',
    7 => '7.jpg',
    8 => '8.jpg',
];

foreach ($images as $filename) {
    if (!is_file(__DIR__ . '/../uploads/alat/' . $filename)) {
        throw new RuntimeException('File gambar alat tidak ditemukan: uploads/alat/' . $filename);
    }
}

try {
    $pdo->beginTransaction();
    $update = $pdo->prepare('UPDATE alat SET gambar = ? WHERE id_alat = ?');
    foreach ($images as $idAlat => $filename) {
        $update->execute([$filename, $idAlat]);
    }
    $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)')->execute([$migrationName]);
    $pdo->commit();
    echo "Gambar alat berhasil dipetakan dari folder uploads/alat.\n";
} catch (Throwable $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Migrasi gambar alat gagal: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
