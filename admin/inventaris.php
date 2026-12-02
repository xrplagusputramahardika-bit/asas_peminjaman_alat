<?php
$pageTitle = 'Inventaris Alat';
include 'includes/header.php';

$inventaris = $pdo->query("
    SELECT * FROM v_inventaris_alat WHERE diarsipkan = 0 ORDER BY nama_alat
")->fetchAll();

$totalAlat = array_sum(array_column($inventaris, 'stok_tersedia'));
$totalDipinjam = array_sum(array_column($inventaris, 'sedang_dipinjam'));
$totalAset = array_sum(array_column($inventaris, 'total_aset'));
?>

<div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-3">
    <p class="text-muted mb-0">Lihat status ketersediaan semua alat secara realtime</p>
    <div class="d-flex gap-2">
        <a href="barcode.php" class="btn btn-outline-primary">
            <i class="bi bi-qr-code me-1"></i>Cetak QR Unit
        </a>
        <a href="alat.php" class="btn btn-primary-custom">
            <i class="bi bi-plus-lg me-1"></i>Tambah Alat
        </a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card stat-green">
            <div class="stat-icon"><i class="bi bi-box-seam-fill"></i></div>
            <div class="stat-value"><?= $totalAlat ?></div>
            <div class="stat-label">Total Stok Tersedia</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card stat-orange">
            <div class="stat-icon"><i class="bi bi-arrow-left-right"></i></div>
            <div class="stat-value"><?= $totalDipinjam ?></div>
            <div class="stat-label">Sedang Dipinjam</div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card stat-purple">
            <div class="stat-icon"><i class="bi bi-layers-fill"></i></div>
            <div class="stat-value"><?= $totalAset ?></div>
            <div class="stat-label">Total Unit/Barang</div>
        </div>
    </div>
</div>

<div class="card slide-up">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableInventaris">
                <thead>
                    <tr>
                        <th>Kode Jenis</th>
                        <th>Barcode Pabrik</th>
                        <th>Nama Alat</th>
                        <th>Kategori</th>
                        <th>Pelacakan</th>
                        <th>Stok Tersedia</th>
                        <th>Dipinjam</th>
                        <th>Total Aset</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($inventaris as $item):
                        $pct = $item['total_aset'] > 0 ? round(($item['sedang_dipinjam'] / $item['total_aset']) * 100) : 0;
                    ?>
                    <tr>
                        <td><code><?= htmlspecialchars($item['kode_alat']) ?></code></td>
                        <td><?= $item['barcode'] ? '<code>' . htmlspecialchars($item['barcode']) . '</code>' : '-' ?></td>
                        <td class="fw-medium"><?= htmlspecialchars($item['nama_alat']) ?></td>
                        <td><?= htmlspecialchars($item['nama_kategori']) ?></td>
                        <td><span class="badge bg-primary-subtle text-primary"><?= $item['metode_pelacakan'] === 'unit' ? 'Per unit' : 'Massal' ?></span></td>
                        <td>
                            <span class="fw-bold <?= $item['stok_tersedia'] == 0 ? 'text-danger' : ($item['stok_tersedia'] <= 2 ? 'text-warning' : 'text-success') ?>">
                                <?= $item['stok_tersedia'] ?>
                            </span>
                            <?php if ($item['stok_tersedia'] == 0): ?>
                            <span class="badge bg-danger ms-1">Habis</span>
                            <?php elseif ($item['stok_tersedia'] <= 2): ?>
                            <span class="badge bg-warning text-dark ms-1">Rendah</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="text-warning fw-bold"><?= $item['sedang_dipinjam'] ?></span>
                                <?php if ($pct > 0): ?>
                                <div class="progress flex-grow-1" style="height:6px;width:60px">
                                    <div class="progress-bar bg-warning" style="width:<?= $pct ?>%"></div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><strong><?= $item['total_aset'] ?></strong></td>
                        <td>
                            <div class="d-flex gap-1">
                                <?php if ($item['metode_pelacakan'] === 'unit'): ?>
                                <a href="unit.php?id_alat=<?= $item['id_alat'] ?>" class="btn-action btn-view" title="Kelola Unit">
                                    <i class="bi bi-upc-scan"></i>
                                </a>
                                <a href="barcode.php?alat=<?= $item['id_alat'] ?>" class="btn-action btn-view" title="Cetak QR Unit">
                                    <i class="bi bi-qr-code"></i>
                                </a>
                                <?php endif; ?>
                                <a href="alat.php?edit=<?= $item['id_alat'] ?>" class="btn-action btn-edit" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
$(document).ready(function() { initDataTable('#tableInventaris'); });
</script>

<?php include 'includes/footer.php'; ?>
