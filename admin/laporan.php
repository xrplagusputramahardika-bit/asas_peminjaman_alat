<?php $pageTitle = 'Laporan'; include 'includes/header.php';

$filter_status = $_GET['status'] ?? '';
$filter_dari = $_GET['dari'] ?? '';
$filter_sampai = $_GET['sampai'] ?? '';

$where = [];
$params = [];

if ($filter_status) {
    $where[] = "p.status = ?";
    $params[] = $filter_status;
}
if ($filter_dari) {
    $where[] = "p.tgl_pinjam >= ?";
    $params[] = $filter_dari;
}
if ($filter_sampai) {
    $where[] = "p.tgl_pinjam <= ?";
    $params[] = $filter_sampai;
}

$whereClause = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $pdo->prepare("
    SELECT p.id_peminjaman, u.nama_lengkap as peminjam, a.nama_alat, k.nama_kategori,
        p.jumlah, p.tgl_pinjam, p.tgl_kembali_rencana, pg.tgl_kembali, unit_codes.kode_aset,
        COALESCE(pg.denda, 0) as denda, p.status
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN alat a ON p.id_alat = a.id_alat
    JOIN kategori k ON a.id_kategori = k.id_kategori
    LEFT JOIN (
        SELECT id_peminjaman, MAX(tgl_kembali) AS tgl_kembali, SUM(denda) AS denda
        FROM pengembalian
        GROUP BY id_peminjaman
    ) pg ON p.id_peminjaman = pg.id_peminjaman
    LEFT JOIN (
        SELECT pu.id_peminjaman, GROUP_CONCAT(au.kode_aset ORDER BY au.nomor_urut SEPARATOR ', ') AS kode_aset
        FROM peminjaman_unit pu
        JOIN alat_unit au ON au.id_unit = pu.id_unit
        GROUP BY pu.id_peminjaman
    ) unit_codes ON unit_codes.id_peminjaman = p.id_peminjaman
    $whereClause
    ORDER BY p.tgl_pengajuan DESC
");
$stmt->execute($params);
$data = $stmt->fetchAll();

$totalDenda = array_sum(array_column($data, 'denda'));
$totalPeminjaman = count($data);
?>

<div class="card slide-up mb-4">
    <div class="card-body">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label">Status</label>
                <select class="form-select" name="status">
                    <option value="">Semua Status</option>
                    <option value="menunggu" <?= $filter_status==='menunggu'?'selected':'' ?>>Menunggu</option>
                    <option value="disetujui" <?= $filter_status==='disetujui'?'selected':'' ?>>Disetujui</option>
                    <option value="ditolak" <?= $filter_status==='ditolak'?'selected':'' ?>>Ditolak</option>
                    <option value="dikembalikan" <?= $filter_status==='dikembalikan'?'selected':'' ?>>Dikembalikan</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label">Dari Tanggal</label>
                <input type="date" class="form-control" name="dari" value="<?= htmlspecialchars($filter_dari) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Sampai Tanggal</label>
                <input type="date" class="form-control" name="sampai" value="<?= htmlspecialchars($filter_sampai) ?>">
            </div>
            <div class="col-md-3">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary-custom flex-fill"><i class="bi bi-funnel me-1"></i>Filter</button>
                    <a href="laporan.php" class="btn btn-outline-secondary"><i class="bi bi-x-lg"></i></a>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Summary -->
<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card stat-purple">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label" style="opacity:0.8">Total Data</div>
                    <div class="stat-value" style="font-size:1.5rem"><?= $totalPeminjaman ?></div>
                </div>
                <div class="stat-icon"><i class="bi bi-clipboard2-data-fill"></i></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="stat-card stat-red">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label" style="opacity:0.8">Total Denda</div>
                    <div class="stat-value" style="font-size:1.5rem"><?= formatRupiah($totalDenda) ?></div>
                </div>
                <div class="stat-icon"><i class="bi bi-cash-stack"></i></div>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="d-flex gap-2 h-100 align-items-center justify-content-center">
            <button class="btn btn-primary-custom" onclick="window.print()">
                <i class="bi bi-printer me-2"></i>Cetak Laporan
            </button>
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
                        <th>No</th>
                        <th>Peminjam</th>
                        <th>Alat</th>
                        <th>Kode Aset</th>
                        <th>Kategori</th>
                        <th>Jml</th>
                        <th>Tgl Pinjam</th>
                        <th>Tgl Kembali Rencana</th>
                        <th>Tgl Kembali Aktual</th>
                        <th>Denda</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($data as $i => $d): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= htmlspecialchars($d['peminjam']) ?></td>
                        <td><?= htmlspecialchars($d['nama_alat']) ?></td>
                        <td><?= $d['kode_aset'] ? '<code>' . htmlspecialchars($d['kode_aset']) . '</code>' : '-' ?></td>
                        <td><?= htmlspecialchars($d['nama_kategori']) ?></td>
                        <td><?= $d['jumlah'] ?></td>
                        <td><?= formatTanggal($d['tgl_pinjam']) ?></td>
                        <td><?= formatTanggal($d['tgl_kembali_rencana']) ?></td>
                        <td><?= formatTanggal($d['tgl_kembali']) ?></td>
                        <td><?= $d['denda'] > 0 ? formatRupiah($d['denda']) : '-' ?></td>
                        <td><span class="badge-status badge-<?= $d['status'] ?>"><?= ucfirst($d['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    initDataTable('#tableLaporan', {
        dom: '<"row align-items-center mb-3"<"col-sm-6"l><"col-sm-6"f>>rtip<"row mt-3"<"col-12"B>>',
    });
});
</script>

<?php include 'includes/footer.php'; ?>
