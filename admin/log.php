<?php $pageTitle = 'Log Aktivitas'; include 'includes/header.php';

$logs = $pdo->query("
    SELECT l.*, u.nama_lengkap, u.role
    FROM log_aktivitas l
    LEFT JOIN users u ON l.id_user = u.id_user
    ORDER BY l.waktu DESC
")->fetchAll();

// Group by date
$grouped = [];
foreach ($logs as $log) {
    $date = date('Y-m-d', strtotime($log['waktu']));
    $grouped[$date][] = $log;
}
?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <p class="text-muted mb-0">Riwayat seluruh aktivitas dalam sistem</p>
    <span class="badge bg-primary bg-opacity-10 text-primary fs-6"><?= count($logs) ?> aktivitas</span>
</div>

<?php foreach ($grouped as $date => $items): ?>
<div class="mb-4 fade-in">
    <h6 class="fw-bold text-muted mb-3">
        <i class="bi bi-calendar3 me-2"></i><?= formatTanggal($date) ?>
    </h6>
    <div class="card">
        <div class="card-body p-0">
            <?php foreach ($items as $i => $log): 
                $icon = 'bi-activity';
                $color = '#6366f1';
                if (str_contains($log['aktivitas'], 'PENGAJUAN')) { $icon = 'bi-plus-circle-fill'; $color = '#06b6d4'; }
                elseif (str_contains($log['aktivitas'], 'DISETUJUI')) { $icon = 'bi-check-circle-fill'; $color = '#10b981'; }
                elseif (str_contains($log['aktivitas'], 'DITOLAK')) { $icon = 'bi-x-circle-fill'; $color = '#ef4444'; }
                elseif (str_contains($log['aktivitas'], 'DIKEMBALIKAN')) { $icon = 'bi-arrow-return-left'; $color = '#8b5cf6'; }
            ?>
            <div class="d-flex align-items-start gap-3 p-3 <?= $i < count($items)-1 ? 'border-bottom' : '' ?>">
                <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width:40px;height:40px;background:<?= $color ?>15">
                    <i class="bi <?= $icon ?>" style="color:<?= $color ?>"></i>
                </div>
                <div class="flex-grow-1">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <span class="fw-semibold"><?= htmlspecialchars($log['aktivitas']) ?></span>
                            <?php if ($log['nama_lengkap']): ?>
                            <span class="text-muted small ms-2">oleh <?= htmlspecialchars($log['nama_lengkap']) ?></span>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted"><?= date('H:i:s', strtotime($log['waktu'])) ?></small>
                    </div>
                    <?php if ($log['keterangan']): ?>
                    <p class="text-muted small mb-0 mt-1"><?= htmlspecialchars($log['keterangan']) ?></p>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php if (empty($logs)): ?>
<div class="card">
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-clock-history d-block"></i>
            <h5 class="fw-bold text-muted">Belum Ada Aktivitas</h5>
            <p class="text-muted">Log aktivitas akan muncul di sini</p>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include 'includes/footer.php'; ?>
