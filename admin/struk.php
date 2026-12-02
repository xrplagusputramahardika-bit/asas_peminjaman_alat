<?php
require_once __DIR__ . '/../config/database.php';
requirePetugas();

$jenis = $_GET['jenis'] ?? '';
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$id || $id < 1 || !in_array($jenis, ['peminjaman', 'pengembalian'], true)) {
    http_response_code(404);
    exit('Struk tidak ditemukan.');
}

if ($jenis === 'peminjaman') {
    $stmt = $pdo->prepare("
        SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam,
            p.tgl_kembali_rencana, p.status, p.catatan,
            u.nama_lengkap AS nama_peminjam, u.username, u.no_telp,
            a.kode_alat, a.nama_alat, k.nama_kategori,
            pt.nama_lengkap AS nama_petugas
        FROM peminjaman p
        JOIN users u ON u.id_user = p.id_user
        JOIN alat a ON a.id_alat = p.id_alat
        JOIN kategori k ON k.id_kategori = a.id_kategori
        LEFT JOIN users pt ON pt.id_user = p.id_petugas
        WHERE p.id_peminjaman = ?
    ");
    $stmt->execute([$id]);
    $receipt = $stmt->fetch();
    if (!$receipt || !in_array($receipt['status'], ['disetujui', 'dikembalikan'], true)) {
        http_response_code(404);
        exit('Struk peminjaman hanya tersedia setelah disetujui petugas.');
    }

    $unitStmt = $pdo->prepare("
        SELECT au.kode_aset
        FROM peminjaman_unit pu
        JOIN alat_unit au ON au.id_unit = pu.id_unit
        WHERE pu.id_peminjaman = ?
        ORDER BY au.nomor_urut
    ");
    $unitStmt->execute([$id]);
    $kodeAset = $unitStmt->fetchAll(PDO::FETCH_COLUMN);
    $receiptNumber = 'PJM-' . str_pad((string)$receipt['id_peminjaman'], 6, '0', STR_PAD_LEFT);
    $receiptTitle = 'BUKTI PEMINJAMAN';
    $backLink = 'peminjaman.php';
} else {
    $stmt = $pdo->prepare("
        SELECT pg.id_pengembalian, pg.id_peminjaman, pg.tgl_kembali,
            pg.kondisi_kembali, pg.hari_terlambat, pg.denda, pg.catatan,
            CASE WHEN pg.id_peminjaman_unit IS NOT NULL THEN 1 ELSE p.jumlah END AS jumlah,
            p.tgl_pinjam, p.tgl_kembali_rencana,
            u.nama_lengkap AS nama_peminjam, u.username, u.no_telp,
            a.kode_alat, a.nama_alat, k.nama_kategori,
            au.kode_aset, pt.nama_lengkap AS nama_petugas
        FROM pengembalian pg
        JOIN peminjaman p ON p.id_peminjaman = pg.id_peminjaman
        JOIN users u ON u.id_user = p.id_user
        JOIN alat a ON a.id_alat = p.id_alat
        JOIN kategori k ON k.id_kategori = a.id_kategori
        LEFT JOIN peminjaman_unit pu ON pu.id_peminjaman_unit = pg.id_peminjaman_unit
        LEFT JOIN alat_unit au ON au.id_unit = pu.id_unit
        JOIN users pt ON pt.id_user = pg.id_petugas
        WHERE pg.id_pengembalian = ?
    ");
    $stmt->execute([$id]);
    $receipt = $stmt->fetch();
    if (!$receipt) {
        http_response_code(404);
        exit('Struk pengembalian tidak ditemukan.');
    }

    $receiptNumber = 'KMB-' . str_pad((string)$receipt['id_pengembalian'], 6, '0', STR_PAD_LEFT);
    $receiptTitle = 'BUKTI PENGEMBALIAN';
    $backLink = 'pengembalian.php';
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($receiptTitle) ?> #<?= htmlspecialchars($receiptNumber) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background: #f1f3f8; color: #000; font-family: Arial, Helvetica, sans-serif; }
        .receipt { box-sizing: border-box; width: 80mm; max-width: calc(100vw - 20px); margin: 20px auto; padding: 4mm; background: #fff; border: 1px solid #d5d9e2; font-size: 13px; line-height: 1.45; }
        .receipt-header { display: block; text-align: center; padding-bottom: 3mm; }
        .receipt-brand { color: #4f46e5; }
        .receipt-title { margin-top: 3mm; font-size: 15px; letter-spacing: .04em; }
        .receipt-section { padding-top: 3mm !important; padding-bottom: 3mm !important; }
        .receipt-section-title { margin-bottom: 2mm; font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .receipt-table { width: 100%; margin: 0; font: inherit; font-size: 13px; }
        .receipt-table > :not(caption) > * > * { padding: 1.2mm 0; border: 0; vertical-align: top; }
        .receipt-table th { width: 38%; color: #000; font-weight: 600; text-align: left; }
        .receipt-table td { overflow-wrap: anywhere; text-align: right; }
        .receipt-footer { padding-top: 3mm; text-align: center; font-size: 12px; line-height: 1.5; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .receipt { width: 80mm; max-width: 80mm; margin: 0; padding: 4mm; border: 0; }
            .print-border { border-color: #111 !important; }
        }
        @page { size: 80mm auto; margin: 0; }
    </style>
</head>
<body>
<div class="container no-print py-3 d-flex justify-content-between align-items-center gap-2" style="max-width:80mm">
    <a class="btn btn-outline-secondary" href="<?= htmlspecialchars($backLink) ?>"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
    <div class="text-end">
        <small class="d-block text-secondary">Kertas struk 80 mm</small>
        <button class="btn btn-primary btn-sm mt-1" type="button" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
    </div>
</div>

<main class="receipt">
    <header class="receipt-header border-bottom print-border">
        <div>
            <div class="receipt-brand fw-bold fs-5"><i class="bi bi-tools me-2"></i>PinjamAlat</div>
            <div class="small mt-1">SISTEM PEMINJAMAN ALAT</div>
        </div>
        <div>
            <h1 class="h5 fw-bold receipt-title mb-1"><?= htmlspecialchars($receiptTitle) ?></h1>
            <div class="fw-semibold">No. <?= htmlspecialchars($receiptNumber) ?></div>
            <?php if ($jenis === 'peminjaman'): ?>
            <span class="badge <?= $receipt['status'] === 'disetujui' ? 'text-bg-success' : 'text-bg-secondary' ?> mt-2">
                <?= htmlspecialchars(ucfirst($receipt['status'])) ?>
            </span>
            <?php endif; ?>
        </div>
    </header>

    <section class="receipt-section border-bottom print-border">
        <h2 class="receipt-section-title">Data Peminjam</h2>
        <table class="table table-sm table-borderless receipt-table mb-0">
            <tr><th>Nama</th><td><?= htmlspecialchars($receipt['nama_peminjam']) ?></td></tr>
            <tr><th>Username</th><td><?= htmlspecialchars($receipt['username']) ?></td></tr>
            <tr><th>No. telepon</th><td><?= htmlspecialchars($receipt['no_telp'] ?: '-') ?></td></tr>
        </table>
    </section>

    <section class="receipt-section border-bottom print-border">
        <h2 class="receipt-section-title">Detail Barang</h2>
        <table class="table table-sm table-borderless receipt-table mb-0">
            <tr><th>Nama barang</th><td><?= htmlspecialchars($receipt['nama_alat']) ?></td></tr>
            <tr><th>Kode barang</th><td><?= htmlspecialchars($receipt['kode_alat']) ?></td></tr>
            <tr><th>Kategori</th><td><?= htmlspecialchars($receipt['nama_kategori']) ?></td></tr>
            <tr><th>Jumlah</th><td><?= (int)$receipt['jumlah'] ?> unit</td></tr>
            <?php if ($jenis === 'peminjaman'): ?>
                <?php if ($kodeAset): ?>
                <tr><th>Kode aset</th><td><?= htmlspecialchars(implode(', ', $kodeAset)) ?></td></tr>
                <?php endif; ?>
                <tr><th>Tanggal pinjam</th><td><?= formatTanggal($receipt['tgl_pinjam']) ?></td></tr>
                <tr><th>Rencana kembali</th><td><?= formatTanggal($receipt['tgl_kembali_rencana']) ?></td></tr>
                <tr><th>Disetujui oleh</th><td><?= htmlspecialchars($receipt['nama_petugas'] ?: '-') ?></td></tr>
            <?php else: ?>
                <?php if ($receipt['kode_aset']): ?>
                <tr><th>Kode aset</th><td><?= htmlspecialchars($receipt['kode_aset']) ?></td></tr>
                <?php endif; ?>
                <tr><th>Tanggal pinjam</th><td><?= formatTanggal($receipt['tgl_pinjam']) ?></td></tr>
                <tr><th>Rencana kembali</th><td><?= formatTanggal($receipt['tgl_kembali_rencana']) ?></td></tr>
                <tr><th>Tanggal dikembalikan</th><td><?= formatTanggal($receipt['tgl_kembali']) ?></td></tr>
                <tr><th>Kondisi saat kembali</th><td><?= htmlspecialchars(ucfirst($receipt['kondisi_kembali'])) ?></td></tr>
                <tr><th>Keterlambatan</th><td><?= (int)$receipt['hari_terlambat'] ?> hari</td></tr>
                <tr><th>Denda</th><td><?= formatRupiah($receipt['denda']) ?></td></tr>
                <tr><th>Diterima oleh</th><td><?= htmlspecialchars($receipt['nama_petugas']) ?></td></tr>
                <?php if ($receipt['catatan']): ?>
                <tr><th>Catatan</th><td><?= htmlspecialchars($receipt['catatan']) ?></td></tr>
                <?php endif; ?>
            <?php endif; ?>
        </table>
    </section>

    <section class="receipt-footer">
        <p class="mb-2">
            <?= $jenis === 'peminjaman'
                ? 'Bukti barang diserahkan kepada peminjam. Simpan struk ini sampai barang dikembalikan.'
                : 'Bukti barang telah diterima kembali oleh petugas.' ?>
        </p>
        <div>Petugas: <strong><?= htmlspecialchars($receipt['nama_petugas'] ?: '-') ?></strong></div>
        <div>Peminjam: <strong><?= htmlspecialchars($receipt['nama_peminjam']) ?></strong></div>
        <div class="mt-3 fw-bold">Terima kasih</div>
    </section>
</main>
</body>
</html>
