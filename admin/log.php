<?php
$pageTitle = 'Log Aktivitas';
include 'includes/header.php';

$logs = $pdo->query("
    SELECT l.id_log, l.waktu, l.id_user, u.nama_lengkap, u.role,
        l.aktivitas, l.keterangan
    FROM log_aktivitas l
    LEFT JOIN users u ON u.id_user = l.id_user
    ORDER BY l.waktu DESC, l.id_log DESC
")->fetchAll();
?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <p class="text-muted mb-0">Riwayat seluruh aktivitas yang tercatat di sistem</p>
    <span class="badge bg-primary bg-opacity-10 text-primary fs-6"><?= count($logs) ?> aktivitas</span>
</div>

<div class="card slide-up">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Data Log Aktivitas</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableLog">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Waktu</th>
                        <th>User</th>
                        <th>Role</th>
                        <th>Aktivitas</th>
                        <th>Keterangan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= (int)$log['id_log'] ?></td>
                        <td data-order="<?= htmlspecialchars($log['waktu']) ?>"><?= date('d-m-Y H:i:s', strtotime($log['waktu'])) ?></td>
                        <td><?= htmlspecialchars($log['nama_lengkap'] ?? 'User dihapus') ?></td>
                        <td><?= htmlspecialchars(ucfirst($log['role'] ?? '-')) ?></td>
                        <td><?= htmlspecialchars($log['aktivitas']) ?></td>
                        <td><?= htmlspecialchars($log['keterangan'] ?? '-') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (window.jQuery && window.jQuery.fn.DataTable) {
        initDataTable('#tableLog', { order: [[1, 'desc']] });
    }
});
</script>

<?php include 'includes/footer.php'; ?>
