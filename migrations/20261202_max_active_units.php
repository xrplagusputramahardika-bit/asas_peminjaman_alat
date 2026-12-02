<?php
require_once __DIR__ . '/../config/database.php';

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Migrasi hanya dapat dijalankan melalui CLI.\n");
}

$migrationName = '20261202_max_active_units';
$pdo->exec("
    CREATE TABLE IF NOT EXISTS schema_migrations (
        migration VARCHAR(100) NOT NULL PRIMARY KEY,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$check = $pdo->prepare('SELECT 1 FROM schema_migrations WHERE migration = ?');
$check->execute([$migrationName]);
if ($check->fetchColumn()) {
    echo "Batas peminjaman aktif sudah diterapkan.\n";
    exit(0);
}

try {
    $pdo->exec('DROP PROCEDURE IF EXISTS sp_ajukan_peminjaman');
    $pdo->exec("
        CREATE PROCEDURE sp_ajukan_peminjaman (
            IN p_id_user INT,
            IN p_id_alat INT,
            IN p_jumlah INT,
            IN p_tgl_pinjam DATE,
            IN p_tgl_kembali DATE
        )
        BEGIN
            DECLARE v_id_user INT DEFAULT NULL;
            DECLARE v_jumlah_aktif INT DEFAULT 0;
            DECLARE v_id_peminjaman INT;
            DECLARE EXIT HANDLER FOR SQLEXCEPTION
            BEGIN
                ROLLBACK;
                RESIGNAL;
            END;
            DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_id_user = NULL;

            IF p_jumlah IS NULL OR p_jumlah < 1 OR p_jumlah > 3 THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Jumlah peminjaman harus antara 1 sampai 3 unit';
            END IF;

            START TRANSACTION;
            SELECT id_user INTO v_id_user
            FROM users
            WHERE id_user = p_id_user AND role = 'peminjam' AND status = 'aktif'
            FOR UPDATE;

            IF v_id_user IS NULL THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Akun peminjam tidak ditemukan atau tidak aktif';
            END IF;

            SELECT COALESCE(SUM(jumlah), 0) INTO v_jumlah_aktif
            FROM peminjaman
            WHERE id_user = p_id_user AND status IN ('menunggu', 'disetujui');

            IF v_jumlah_aktif + p_jumlah > 3 THEN
                SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Batas pinjaman aktif adalah maksimal 3 unit';
            END IF;

            INSERT INTO peminjaman (id_user, id_alat, jumlah, tgl_pinjam, tgl_kembali_rencana)
            VALUES (p_id_user, p_id_alat, p_jumlah, p_tgl_pinjam, p_tgl_kembali);
            SET v_id_peminjaman = LAST_INSERT_ID();
            COMMIT;
            SELECT v_id_peminjaman AS id_peminjaman_baru;
        END
    ");
    $pdo->prepare('INSERT INTO schema_migrations (migration) VALUES (?)')->execute([$migrationName]);
    echo "Batas peminjaman aktif berhasil diatur maksimal 3 unit per peminjam.\n";
} catch (Throwable $error) {
    fwrite(STDERR, 'Gagal menerapkan batas peminjaman: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
