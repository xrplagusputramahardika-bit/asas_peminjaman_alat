<?php
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json');

if (!isLoggedIn()) { echo json_encode([]); exit; }

$notifications = [];

$stmt = $pdo->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'menunggu'");
$menunggu = $stmt->fetch()['total'];
if ($menunggu > 0) {
    $notifications[] = ['title' => "$menunggu peminjaman menunggu persetujuan", 'icon' => 'bi-clock-fill', 'color' => '#f59e0b', 'time' => 'Perlu tindakan'];
}

$stmt = $pdo->query("SELECT COUNT(*) as total FROM peminjaman WHERE status = 'disetujui' AND tgl_kembali_rencana < CURDATE()");
$terlambat = $stmt->fetch()['total'];
if ($terlambat > 0) {
    $notifications[] = ['title' => "$terlambat peminjaman sudah melewati batas", 'icon' => 'bi-exclamation-triangle-fill', 'color' => '#ef4444', 'time' => 'Segera proses'];
}

$stmt = $pdo->query("SELECT COUNT(*) as total FROM v_inventaris_alat WHERE diarsipkan = 0 AND stok_tersedia <= 2 AND stok_tersedia > 0");
$stokRendah = $stmt->fetch()['total'];
if ($stokRendah > 0) {
    $notifications[] = ['title' => "$stokRendah alat memiliki stok rendah", 'icon' => 'bi-box-seam', 'color' => '#06b6d4', 'time' => 'Perhatikan stok'];
}

echo json_encode($notifications);
