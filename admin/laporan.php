<?php
$pageTitle = 'Laporan';
include 'includes/header.php';

$allowedStatuses = ['menunggu', 'disetujui', 'ditolak', 'dikembalikan'];
$filterStatus = $_GET['status'] ?? '';
$filterDari = $_GET['dari'] ?? '';
$filterSampai = $_GET['sampai'] ?? '';

if (!in_array($filterStatus, $allowedStatuses, true)) {
    $filterStatus = '';
}

$where = [];
$params = [];
if ($filterStatus !== '') {
    $where[] = 'status = ?';
    $params[] = $filterStatus;
}
foreach (['dari' => $filterDari, 'sampai' => $filterSampai] as $boundary => $date) {
    if ($date !== '') {
        $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);
        if ($parsedDate && $parsedDate->format('Y-m-d') === $date) {
            $where[] = 'tgl_pinjam' . ($boundary === 'dari' ? ' >= ?' : ' <= ?');
            $params[] = $date;
        } elseif ($boundary === 'dari') {
            $filterDari = '';
        } else {
            $filterSampai = '';
        }
    }
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$stmt = $pdo->prepare("
    SELECT id_peminjaman, peminjam, nama_alat, nama_kategori, jumlah,
        tgl_pinjam, tgl_kembali_rencana, tgl_kembali, denda, status
    FROM v_laporan_peminjaman
    $whereClause
    ORDER BY id_peminjaman DESC, tgl_kembali DESC
");
$stmt->execute($params);
$data = $stmt->fetchAll();
$totalDenda = array_sum(array_map('floatval', array_column($data, 'denda')));
?>

<style>
    @media print {
        .report-controls { display: none !important; }
        .report-title { margin-bottom: 1rem !important; }
        .table-responsive { overflow: visible !important; }
        table { font-size: 10px !important; }
    }
</style>

<div class="d-flex align-items-center justify-content-between mb-4 report-title">
    <p class="text-muted mb-0">Laporan peminjaman berdasarkan view <code>v_laporan_peminjaman</code></p>
    <button class="btn btn-primary-custom report-controls" type="button" onclick="window.print()">
        <i class="bi bi-printer me-2"></i>Cetak Laporan
    </button>
</div>

<div class="card slide-up mb-4 report-controls">
    <div class="card-body">
        <form method="get" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label" for="filterStatus">Status</label>
                <select class="form-select" id="filterStatus" name="status">
                    <option value="">Semua Status</option>
                    <option value="menunggu" <?= $filterStatus === 'menunggu' ? 'selected' : '' ?>>Menunggu</option>
                    <option value="disetujui" <?= $filterStatus === 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                    <option value="ditolak" <?= $filterStatus === 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                    <option value="dikembalikan" <?= $filterStatus === 'dikembalikan' ? 'selected' : '' ?>>Dikembalikan</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="filterDari">Tanggal Pinjam Dari</label>
                <input type="date" class="form-control" id="filterDari" name="dari" value="<?= htmlspecialchars($filterDari) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="filterSampai">Tanggal Pinjam Sampai</label>
                <input type="date" class="form-control" id="filterSampai" name="sampai" value="<?= htmlspecialchars($filterSampai) ?>">
            </div>
            <div class="col-md-3">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary-custom flex-fill"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <a href="laporan.php" class="btn btn-outline-secondary" aria-label="Hapus filter"><i class="bi bi-x-lg"></i></a>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-6">
        <div class="stat-card stat-purple">
            <div class="stat-label mt-0">Total Baris Laporan</div>
            <div class="stat-value mt-2" style="font-size:1.6rem"><?= count($data) ?></div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="stat-card stat-red">
            <div class="stat-label mt-0">Total Denda</div>
            <div class="stat-value mt-2" style="font-size:1.6rem"><?= formatRupiah($totalDenda) ?></div>
        </div>
    </div>
</div>

<div class="card slide-up">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-table me-2 text-primary"></i>Data Laporan Peminjaman</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableLaporan">
                <thead>
                    <tr>
                        <th>No. Peminjaman</th>
                        <th>Peminjam</th>
                        <th>Nama Alat</th>
                        <th>Kategori</th>
                        <th>Jumlah</th>
                        <th>Tanggal Pinjam</th>
                        <th>Rencana Kembali</th>
                        <th>Tanggal Kembali</th>
                        <th>Denda</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data as $row): ?>
                    <tr>
                        <td><?= (int)$row['id_peminjaman'] ?></td>
                        <td><?= htmlspecialchars($row['peminjam']) ?></td>
                        <td><?= htmlspecialchars($row['nama_alat']) ?></td>
                        <td><?= htmlspecialchars($row['nama_kategori']) ?></td>
                        <td><?= (int)$row['jumlah'] ?></td>
                        <td><?= formatTanggal($row['tgl_pinjam']) ?></td>
                        <td><?= formatTanggal($row['tgl_kembali_rencana']) ?></td>
                        <td><?= formatTanggal($row['tgl_kembali']) ?></td>
                        <td><?= (float)$row['denda'] > 0 ? formatRupiah($row['denda']) : '-' ?></td>
                        <td><span class="badge-status badge-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars(ucfirst($row['status'])) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
let laporanTable;
let laporanPageLength = 10;

document.addEventListener('DOMContentLoaded', function() {
    if (window.jQuery && window.jQuery.fn.DataTable) {
        laporanTable = initDataTable('#tableLaporan', { order: [[0, 'desc']] });
    }
});

window.addEventListener('beforeprint', function() {
    if (laporanTable) {
        laporanPageLength = laporanTable.page.len();
        laporanTable.page.len(-1).draw();
    }
});

window.addEventListener('afterprint', function() {
    if (laporanTable) {
        laporanTable.page.len(laporanPageLength).draw();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
