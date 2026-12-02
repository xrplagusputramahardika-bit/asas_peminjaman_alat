<?php
require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Migrasi hanya dapat dijalankan melalui CLI.\n");
}

$migrationName = '20261202_archived_tools';
$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration = ?');
$check->execute([$migrationName]);
if ($check->fetchColumn()) {
    echo "Fitur arsip alat sudah diterapkan.\n";
    exit(0);
}

try {
    $columnCheck = $pdo->prepare("
        SELECT COUNT(*)
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = 'alat'
            AND COLUMN_NAME = 'diarsipkan'
    ");
    $columnCheck->execute();
    if (!(int)$columnCheck->fetchColumn()) {
        $pdo->exec("ALTER TABLE alat ADD COLUMN diarsipkan TINYINT(1) NOT NULL DEFAULT 0");
    }

    $pdo->exec("
        CREATE OR REPLACE VIEW v_inventaris_alat AS
        SELECT a.id_alat, a.kode_alat, a.barcode, a.prefix_aset, a.metode_pelacakan,
            a.diarsipkan, a.nama_alat, k.nama_kategori, a.kondisi,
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

    $pdo->exec('DROP TRIGGER IF EXISTS trg_peminjaman_bi_alat_arsip');
    $pdo->exec("
        CREATE TRIGGER trg_peminjaman_bi_alat_arsip
        BEFORE INSERT ON peminjaman
        FOR EACH ROW
        BEGIN
            DECLARE v_diarsipkan TINYINT DEFAULT 0;
            SELECT diarsipkan INTO v_diarsipkan
            FROM alat
            WHERE id_alat = NEW.id_alat;

            IF v_diarsipkan = 1 THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Alat sudah diarsipkan dan tidak menerima peminjaman baru';
            END IF;
        END
    ");

    $pdo->exec('DROP TRIGGER IF EXISTS trg_peminjaman_bu_alat_arsip');
    $pdo->exec("
        CREATE TRIGGER trg_peminjaman_bu_alat_arsip
        BEFORE UPDATE ON peminjaman
        FOR EACH ROW
        BEGIN
            DECLARE v_diarsipkan TINYINT DEFAULT 0;

            IF NEW.status = 'disetujui' AND OLD.status <> 'disetujui' THEN
                SELECT diarsipkan INTO v_diarsipkan
                FROM alat
                WHERE id_alat = NEW.id_alat;

                IF v_diarsipkan = 1 THEN
                    SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Alat sudah diarsipkan dan pengajuan tidak dapat disetujui';
                END IF;
            END IF;
        END
    ");

    $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)')->execute([$migrationName]);
    echo "Fitur arsip alat berhasil diterapkan.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Gagal menerapkan fitur arsip alat: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
