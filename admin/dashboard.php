<?php $pageTitle = 'Dashboard'; include 'includes/header.php';

// Stats
$totalAlat = $pdo->query("SELECT COALESCE(SUM(total_aset), 0) FROM v_inventaris_alat")->fetchColumn();
$totalUser = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'peminjam'")->fetchColumn();
$totalPeminjaman = $pdo->query("SELECT COUNT(*) FROM peminjaman")->fetchColumn();
$menunggu = $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'menunggu'")->fetchColumn();
$dipinjam = $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui'")->fetchColumn();
$terlambat = $pdo->query("SELECT COUNT(*) FROM peminjaman WHERE status = 'disetujui' AND tgl_kembali_rencana < CURDATE()")->fetchColumn();
$totalDenda = $pdo->query("SELECT COALESCE(SUM(denda), 0) FROM pengembalian")->fetchColumn();

// Recent peminjaman
$recentPeminjaman = $pdo->query("
    SELECT p.*, u.nama_lengkap, a.nama_alat 
    FROM peminjaman p 
    JOIN users u ON p.id_user = u.id_user 
    JOIN alat a ON p.id_alat = a.id_alat 
    ORDER BY p.tgl_pengajuan DESC LIMIT 5
")->fetchAll();

// Chart data: peminjaman per bulan
$chartData = $pdo->query("
    SELECT DATE_FORMAT(tgl_pengajuan, '%Y-%m') as bulan, COUNT(*) as total
    FROM peminjaman
    GROUP BY DATE_FORMAT(tgl_pengajuan, '%Y-%m')
    ORDER BY bulan DESC LIMIT 6
")->fetchAll();
$chartData = array_reverse($chartData);

// Chart data: status distribution
$statusData = $pdo->query("
    SELECT status, COUNT(*) as total FROM peminjaman GROUP BY status
")->fetchAll();

// Alat populer
$alatPopuler = $pdo->query("
    SELECT a.nama_alat, COUNT(p.id_peminjaman) as total_pinjam
    FROM alat a LEFT JOIN peminjaman p ON a.id_alat = p.id_alat
    GROUP BY a.id_alat ORDER BY total_pinjam DESC LIMIT 5
")->fetchAll();
?>

<!-- Stat Cards -->
<div class="row g-4 mb-4">
    <div class="col-xl-3 col-md-6 fade-in">
        <div class="stat-card stat-purple">
            <div class="stat-icon"><i class="bi bi-box-seam-fill"></i></div>
            <div class="stat-value"><?= $totalAlat ?></div>
            <div class="stat-label">Total Unit/Barang</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 fade-in" style="animation-delay:0.1s">
        <div class="stat-card stat-green">
            <div class="stat-icon"><i class="bi bi-people-fill"></i></div>
            <div class="stat-value"><?= $totalUser ?></div>
            <div class="stat-label">Peminjam</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 fade-in" style="animation-delay:0.2s">
        <div class="stat-card stat-orange">
            <div class="stat-icon"><i class="bi bi-clock-fill"></i></div>
            <div class="stat-value"><?= $menunggu ?></div>
            <div class="stat-label">Menunggu Persetujuan</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 fade-in" style="animation-delay:0.3s">
        <div class="stat-card stat-red">
            <div class="stat-icon"><i class="bi bi-exclamation-triangle-fill"></i></div>
            <div class="stat-value"><?= $terlambat ?></div>
            <div class="stat-label">Terlambat Kembali</div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-xl-3 col-md-6 fade-in" style="animation-delay:0.1s">
        <div class="stat-card stat-blue">
            <div class="stat-icon"><i class="bi bi-clipboard2-check-fill"></i></div>
            <div class="stat-value"><?= $totalPeminjaman ?></div>
            <div class="stat-label">Total Peminjaman</div>
        </div>
    </div>
    <div class="col-xl-3 col-md-6 fade-in" style="animation-delay:0.2s">
        <div class="stat-card stat-teal">
            <div class="stat-icon"><i class="bi bi-arrow-left-right"></i></div>
            <div class="stat-value"><?= $dipinjam ?></div>
            <div class="stat-label">Sedang Dipinjam</div>
        </div>
    </div>
    <div class="col-xl-6 col-md-12 fade-in" style="animation-delay:0.3s">
        <div class="stat-card" style="background: linear-gradient(135deg, #1e293b, #334155); color: white;">
            <div class="d-flex align-items-center justify-content-between">
                <div>
                    <div class="stat-label" style="opacity:0.7">Total Denda Terkumpul</div>
                    <div class="stat-value" style="font-size:1.6rem"><?= formatRupiah($totalDenda) ?></div>
                </div>
                <div class="stat-icon" style="background:rgba(255,255,255,0.1)">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Charts Row -->
<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card slide-up">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0"><i class="bi bi-graph-up me-2 text-primary"></i>Statistik Peminjaman</h6>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="chartPeminjaman"></canvas>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card slide-up">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-pie-chart-fill me-2 text-primary"></i>Status Peminjaman</h6>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="chartStatus"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Recent & Popular -->
<div class="row g-4">
    <div class="col-lg-8">
        <div class="card slide-up">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Peminjaman Terbaru</h6>
                <a href="peminjaman.php" class="btn btn-sm btn-primary-custom">Lihat Semua</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>Peminjam</th>
                                <th>Alat</th>
                                <th>Tgl Pinjam</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentPeminjaman as $p): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="user-avatar-sm" style="width:32px;height:32px;font-size:0.7rem"><?= strtoupper(substr($p['nama_lengkap'], 0, 1)) ?></div>
                                        <?= htmlspecialchars($p['nama_lengkap']) ?>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($p['nama_alat']) ?></td>
                                <td><?= formatTanggal($p['tgl_pinjam']) ?></td>
                                <td><span class="badge-status badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card slide-up">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-trophy-fill me-2 text-warning"></i>Alat Terpopuler</h6>
            </div>
            <div class="card-body">
                <?php foreach ($alatPopuler as $i => $ap): ?>
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <span class="badge rounded-pill bg-primary bg-opacity-10 text-primary" style="width:28px;height:28px;display:flex;align-items:center;justify-content:center"><?= $i + 1 ?></span>
                        <span class="fw-medium"><?= htmlspecialchars($ap['nama_alat']) ?></span>
                    </div>
                    <span class="badge bg-primary bg-opacity-10 text-primary"><?= $ap['total_pinjam'] ?>x</span>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Line chart
    const ctx1 = document.getElementById('chartPeminjaman').getContext('2d');
    new Chart(ctx1, {
        type: 'line',
        data: {
            labels: [<?php foreach($chartData as $c) echo "'" . date('M Y', strtotime($c['bulan'].'-01')) . "',"; ?>],
            datasets: [{
                label: 'Peminjaman',
                data: [<?php foreach($chartData as $c) echo $c['total'] . ','; ?>],
                borderColor: '#6366f1',
                backgroundColor: 'rgba(99,102,241,0.1)',
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#6366f1',
                pointBorderColor: '#fff',
                pointBorderWidth: 2,
                pointRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: {
                y: { beginAtZero: true, grid: { color: 'rgba(0,0,0,0.05)' } },
                x: { grid: { display: false } }
            }
        }
    });

    // Doughnut chart
    const ctx2 = document.getElementById('chartStatus').getContext('2d');
    new Chart(ctx2, {
        type: 'doughnut',
        data: {
            labels: [<?php foreach($statusData as $s) echo "'" . ucfirst($s['status']) . "',"; ?>],
            datasets: [{
                data: [<?php foreach($statusData as $s) echo $s['total'] . ','; ?>],
                backgroundColor: ['#f59e0b', '#10b981', '#ef4444', '#6366f1'],
                borderWidth: 0,
                borderRadius: 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '65%',
            plugins: {
                legend: { position: 'bottom', labels: { padding: 16, usePointStyle: true, pointStyle: 'circle' } }
            }
        }
    });
});
</script>

<?php include 'includes/footer.php'; ?>
