<?php $pageTitle = 'Peminjaman';

if (isset($_GET['action'])) {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();
    $id = (int)($_GET['id'] ?? 0);
    
    if ($_GET['action'] === 'approve' && $id) {
        try {
            $stmt = $pdo->prepare("CALL sp_setujui_peminjaman(?, ?)");
            $stmt->execute([$id, $_SESSION['user_id']]);
            $result = $stmt->fetch();
            if ($result && $result['hasil'] === 'BERHASIL') {
                setFlash('success', 'Peminjaman berhasil disetujui!');
            } else {
                setFlash('error', 'Gagal: ' . ($result['keterangan'] ?? 'Unknown error'));
            }
        } catch (PDOException $e) {
            setFlash('error', 'Gagal: ' . $e->getMessage());
        }
        header('Location: peminjaman.php'); exit;
    }
    
    if ($_GET['action'] === 'reject' && $id) {
        $catatan = $_GET['catatan'] ?? 'Ditolak oleh petugas';
        try {
            $stmt = $pdo->prepare("CALL sp_tolak_peminjaman(?, ?, ?)");
            $stmt->execute([$id, $_SESSION['user_id'], $catatan]);
            setFlash('success', 'Peminjaman berhasil ditolak.');
        } catch (PDOException $e) {
            setFlash('error', 'Gagal: ' . $e->getMessage());
        }
        header('Location: peminjaman.php'); exit;
    }
}

include 'includes/header.php';

$filter = $_GET['filter'] ?? 'semua';
$where = '';
if ($filter !== 'semua') {
    $where = "WHERE p.status = " . $pdo->quote($filter);
}

$list = $pdo->query("
    SELECT p.*, u.nama_lengkap as peminjam, a.nama_alat, a.kode_alat,
        pt.nama_lengkap as nama_petugas, unit_codes.kode_aset
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN alat a ON p.id_alat = a.id_alat
    LEFT JOIN users pt ON p.id_petugas = pt.id_user
    LEFT JOIN (
        SELECT pu.id_peminjaman, GROUP_CONCAT(au.kode_aset ORDER BY au.nomor_urut SEPARATOR ', ') AS kode_aset
        FROM peminjaman_unit pu
        JOIN alat_unit au ON au.id_unit = pu.id_unit
        GROUP BY pu.id_peminjaman
    ) unit_codes ON unit_codes.id_peminjaman = p.id_peminjaman
    $where
    ORDER BY 
        CASE p.status 
            WHEN 'menunggu' THEN 1 
            WHEN 'disetujui' THEN 2 
            WHEN 'ditolak' THEN 3 
            WHEN 'dikembalikan' THEN 4 
        END,
        p.tgl_pengajuan DESC
")->fetchAll();

$counts = $pdo->query("
    SELECT status, COUNT(*) as total FROM peminjaman GROUP BY status
")->fetchAll(PDO::FETCH_KEY_PAIR);
?>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <p class="text-muted mb-0">Kelola pengajuan peminjaman alat</p>
    <div class="btn-group">
        <a href="?filter=semua" class="btn btn-sm <?= $filter==='semua' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
            Semua
        </a>
        <a href="?filter=menunggu" class="btn btn-sm <?= $filter==='menunggu' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
            <i class="bi bi-clock me-1"></i>Menunggu
            <?php if (($counts['menunggu'] ?? 0) > 0): ?>
            <span class="badge bg-warning text-dark ms-1"><?= $counts['menunggu'] ?></span>
            <?php endif; ?>
        </a>
        <a href="?filter=disetujui" class="btn btn-sm <?= $filter==='disetujui' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
            <i class="bi bi-check-circle me-1"></i>Disetujui
        </a>
        <a href="?filter=ditolak" class="btn btn-sm <?= $filter==='ditolak' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
            Ditolak
        </a>
        <a href="?filter=dikembalikan" class="btn btn-sm <?= $filter==='dikembalikan' ? 'btn-primary-custom' : 'btn-outline-secondary' ?>">
            Dikembalikan
        </a>
    </div>
</div>

<div class="card slide-up">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tablePeminjaman">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Alat</th>
                        <th>Unit Aset</th>
                        <th>Jumlah</th>
                        <th>Tgl Pinjam</th>
                        <th>Tgl Kembali</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($list as $p): 
                        $isLate = ($p['status'] === 'disetujui' && strtotime($p['tgl_kembali_rencana']) < time());
                    ?>
                    <tr class="<?= $isLate ? 'table-warning' : '' ?>">
                        <td><strong>#<?= $p['id_peminjaman'] ?></strong></td>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="user-avatar-sm" style="width:32px;height:32px;font-size:0.7rem"><?= strtoupper(substr($p['peminjam'], 0, 1)) ?></div>
                                <?= htmlspecialchars($p['peminjam']) ?>
                            </div>
                        </td>
                        <td>
                            <div>
                                <div class="fw-medium"><?= htmlspecialchars($p['nama_alat']) ?></div>
                                <small class="text-muted"><?= $p['kode_alat'] ?></small>
                            </div>
                        </td>
                        <td><?= $p['kode_aset'] ? '<code>' . htmlspecialchars($p['kode_aset']) . '</code>' : '-' ?></td>
                        <td><span class="badge bg-primary bg-opacity-10 text-primary"><?= $p['jumlah'] ?> unit</span></td>
                        <td><?= formatTanggal($p['tgl_pinjam']) ?></td>
                        <td>
                            <?= formatTanggal($p['tgl_kembali_rencana']) ?>
                            <?php if ($isLate): ?>
                            <br><small class="text-danger fw-bold"><i class="bi bi-exclamation-triangle"></i> Terlambat!</small>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge-status badge-<?= $p['status'] ?>"><?= ucfirst($p['status']) ?></span></td>
                        <td>
                            <div class="d-flex gap-1">
                                <?php if ($p['status'] === 'menunggu'): ?>
                                <button class="btn-action btn-approve" onclick="confirmAction('peminjaman.php?action=approve&id=<?= $p['id_peminjaman'] ?>', 'Setujui Peminjaman?', 'Peminjaman <strong>#<?= $p['id_peminjaman'] ?></strong> oleh <?= addslashes($p['peminjam']) ?> akan disetujui.', 'question', '<i class=\'bi bi-check-lg me-1\'></i>Setujui', '#10b981')" title="Setujui">
                                    <i class="bi bi-check-lg"></i>
                                </button>
                                <button class="btn-action btn-reject" onclick="tolakPeminjaman(<?= $p['id_peminjaman'] ?>)" title="Tolak">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                                <?php endif; ?>
                                <?php if ($p['status'] === 'disetujui'): ?>
                                <a href="pengembalian.php?id_peminjaman=<?= $p['id_peminjaman'] ?>" class="btn-action btn-return" title="Proses Pengembalian">
                                    <i class="bi bi-arrow-return-left"></i>
                                </a>
                                <?php endif; ?>
                                <?php if (in_array($p['status'], ['disetujui', 'dikembalikan'], true)): ?>
                                <a href="struk.php?jenis=peminjaman&id=<?= (int)$p['id_peminjaman'] ?>" class="btn-action btn-view" title="Cetak Struk Peminjaman" target="_blank" rel="noopener">
                                    <i class="bi bi-receipt"></i>
                                </a>
                                <?php endif; ?>
                                <?php if ($p['catatan']): ?>
                                <button class="btn-action btn-view" onclick="Swal.fire({title:'Catatan',text:'<?= addslashes($p['catatan']) ?>',icon:'info',customClass:{popup:'rounded-4'}})" title="Catatan">
                                    <i class="bi bi-chat-dots"></i>
                                </button>
                                <?php endif; ?>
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
$(document).ready(function() { initDataTable('#tablePeminjaman'); });

function tolakPeminjaman(id) {
    Swal.fire({
        title: 'Tolak Peminjaman?',
        input: 'textarea',
        inputLabel: 'Alasan Penolakan',
        inputPlaceholder: 'Masukkan alasan...',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonColor: '#64748b',
        confirmButtonText: '<i class="bi bi-x-lg me-1"></i>Tolak',
        cancelButtonText: 'Batal',
        customClass: { popup: 'rounded-4' },
        inputValidator: (value) => { if (!value) return 'Harap masukkan alasan penolakan!'; }
    }).then((result) => {
        if (result.isConfirmed) {
            window.location.href = 'peminjaman.php?action=reject&id=' + id + '&catatan=' + encodeURIComponent(result.value);
        }
    });
}
</script>

<?php include 'includes/footer.php'; ?>
