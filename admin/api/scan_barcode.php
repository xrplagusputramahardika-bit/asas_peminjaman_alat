<?php
require_once __DIR__ . '/../../config/database.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isPetugas()) {
    http_response_code(isLoggedIn() ? 403 : 401);
    echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki akses.']);
    exit;
}

$rawBarcode = $_GET['code'] ?? $_POST['code'] ?? '';
if (!is_string($rawBarcode)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Format barcode tidak valid.']);
    exit;
}

$barcode = trim($rawBarcode);
if ($barcode === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Barcode tidak boleh kosong.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT u.*, a.nama_alat, a.kode_alat, a.barcode, k.nama_kategori,
        p.id_peminjaman, p.tgl_kembali_rencana, peminjam.nama_lengkap AS nama_peminjam
    FROM alat_unit u
    JOIN alat a ON a.id_alat = u.id_alat
    JOIN kategori k ON k.id_kategori = a.id_kategori
    LEFT JOIN peminjaman_unit pu ON pu.id_unit = u.id_unit AND pu.status = 'dipinjam'
    LEFT JOIN peminjaman p ON p.id_peminjaman = pu.id_peminjaman
    LEFT JOIN users peminjam ON peminjam.id_user = p.id_user
    WHERE u.kode_aset = ? AND u.status <> 'dihapus'
    LIMIT 1
");
$stmt->execute([$barcode]);
$unit = $stmt->fetch();
if ($unit) {
    echo json_encode(['success' => true, 'unit' => $unit]);
    exit;
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM alat WHERE barcode = ? AND diarsipkan = 0');
$stmt->execute([$barcode]);
$barcodeMatches = (int)$stmt->fetchColumn();
if ($barcodeMatches > 1) {
    echo json_encode([
        'success' => false,
        'message' => 'Barcode pabrik ini cocok dengan beberapa jenis/model. Scan kode aset unik pada unit, bukan barcode pabrik.'
    ]);
    exit;
}

$stmt = $pdo->prepare("
    SELECT a.*, k.nama_kategori, v.stok_tersedia AS stok, v.sedang_dipinjam
    FROM alat a
    JOIN kategori k ON k.id_kategori = a.id_kategori
    JOIN v_inventaris_alat v ON v.id_alat = a.id_alat
    WHERE (a.barcode = ? OR a.kode_alat = ?) AND a.diarsipkan = 0
    LIMIT 1
");
$stmt->execute([$barcode, $barcode]);
$alat = $stmt->fetch();
if (!$alat) {
    echo json_encode(['success' => false, 'message' => 'Kode aset atau barcode "' . $barcode . '" tidak ditemukan.']);
    exit;
}

$stmt = $pdo->prepare("
    SELECT p.*, u.nama_lengkap
    FROM peminjaman p
    JOIN users u ON u.id_user = p.id_user
    WHERE p.id_alat = ? AND p.status IN ('menunggu', 'disetujui')
    ORDER BY p.tgl_pengajuan DESC
    LIMIT 5
");
$stmt->execute([$alat['id_alat']]);
echo json_encode(['success' => true, 'alat' => $alat, 'peminjaman_aktif' => $stmt->fetchAll()]);
