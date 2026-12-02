<?php $pageTitle = 'Pengembalian';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();
    $id_peminjaman = (int)$_POST['id_peminjaman'];
    $id_peminjaman_unit = (int)($_POST['id_peminjaman_unit'] ?? 0);
    $tgl_kembali = $_POST['tgl_kembali'];
    $kondisi = $_POST['kondisi_kembali'];
    
    try {
        if ($id_peminjaman_unit > 0) {
            $stmt = $pdo->prepare("CALL sp_proses_pengembalian_unit(?, ?, ?, ?)");
            $stmt->execute([$id_peminjaman_unit, $_SESSION['user_id'], $tgl_kembali, $kondisi]);
        } else {
            $stmt = $pdo->prepare("CALL sp_proses_pengembalian(?, ?, ?, ?)");
            $stmt->execute([$id_peminjaman, $_SESSION['user_id'], $tgl_kembali, $kondisi]);
        }
        $result = $stmt->fetch();
        $msg = 'Pengembalian berhasil diproses!';
        if ($result && $result['denda'] > 0) {
            $msg .= ' Denda: Rp ' . number_format($result['denda'], 0, ',', '.') . ' (' . $result['hari_terlambat'] . ' hari terlambat)';
        }
        setFlash('success', $msg);
    } catch (PDOException $e) {
        setFlash('error', 'Gagal: ' . $e->getMessage());
    }
    header('Location: pengembalian.php'); exit;
}

include 'includes/header.php';

// Get peminjaman yang disetujui (siap dikembalikan)
$peminjamanAktif = $pdo->query("
    SELECT p.*, u.nama_lengkap as peminjam, a.nama_alat, a.kode_alat,
        a.metode_pelacakan, pu.id_peminjaman_unit, au.kode_aset,
        DATEDIFF(CURDATE(), p.tgl_kembali_rencana) as hari_terlambat
    FROM peminjaman p
    JOIN users u ON p.id_user = u.id_user
    JOIN alat a ON p.id_alat = a.id_alat
    LEFT JOIN peminjaman_unit pu ON pu.id_peminjaman = p.id_peminjaman AND pu.status = 'dipinjam'
    LEFT JOIN alat_unit au ON au.id_unit = pu.id_unit
    WHERE p.status = 'disetujui'
    ORDER BY p.tgl_kembali_rencana ASC
")->fetchAll();

// History pengembalian
$history = $pdo->query("
    SELECT pg.*, p.id_peminjaman, u.nama_lengkap as peminjam, a.nama_alat, au.kode_aset,
        pt.nama_lengkap as nama_petugas, p.tgl_pinjam, p.tgl_kembali_rencana
    FROM pengembalian pg
    JOIN peminjaman p ON pg.id_peminjaman = p.id_peminjaman
    JOIN users u ON p.id_user = u.id_user
    JOIN alat a ON p.id_alat = a.id_alat
    LEFT JOIN peminjaman_unit pu ON pu.id_peminjaman_unit = pg.id_peminjaman_unit
    LEFT JOIN alat_unit au ON au.id_unit = pu.id_unit
    JOIN users pt ON pg.id_petugas = pt.id_user
    ORDER BY pg.tgl_kembali DESC
")->fetchAll();

// Pre-fill from query param
$preId = (int)($_GET['id_peminjaman'] ?? 0);
?>

<!-- Peminjaman Aktif -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="card slide-up">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0"><i class="bi bi-arrow-left-right me-2 text-primary"></i>Peminjaman Aktif (Belum Dikembalikan)</h6>
                <span class="badge bg-primary bg-opacity-10 text-primary"><?= count($peminjamanAktif) ?> item</span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($peminjamanAktif)): ?>
                <div class="empty-state">
                    <i class="bi bi-inbox d-block"></i>
                    <p>Tidak ada peminjaman aktif</p>
                </div>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Peminjam</th>
                                <th>Alat</th>
                                <th>Unit / Jumlah</th>
                                <th>Tgl Pinjam</th>
                                <th>Batas Kembali</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($peminjamanAktif as $p): 
                                $late = $p['hari_terlambat'] > 0;
                            ?>
                            <tr class="<?= $late ? 'table-warning' : '' ?>">
                                <td><strong>#<?= $p['id_peminjaman'] ?></strong></td>
                                <td><?= htmlspecialchars($p['peminjam']) ?></td>
                                <td><?= htmlspecialchars($p['nama_alat']) ?> <small class="text-muted">(<?= $p['kode_alat'] ?>)</small></td>
                                <td>
                                    <?php if ($p['metode_pelacakan'] === 'unit'): ?>
                                        <code><?= htmlspecialchars($p['kode_aset'] ?: 'Unit belum terhubung') ?></code>
                                    <?php else: ?>
                                        <?= (int)$p['jumlah'] ?> unit massal
                                    <?php endif; ?>
                                </td>
                                <td><?= formatTanggal($p['tgl_pinjam']) ?></td>
                                <td>
                                    <?= formatTanggal($p['tgl_kembali_rencana']) ?>
                                    <?php if ($late): ?>
                                    <br><span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i><?= $p['hari_terlambat'] ?> hari terlambat</span>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge-status badge-disetujui">Aktif</span></td>
                                <td>
                                    <button class="btn btn-sm btn-primary-custom" onclick="prosesKembali(<?= htmlspecialchars(json_encode($p, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_TAG | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>)" <?= $p['metode_pelacakan'] === 'unit' && !$p['id_peminjaman_unit'] ? 'disabled' : '' ?>>
                                        <i class="bi bi-arrow-return-left me-1"></i>Kembalikan
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- History -->
<div class="card slide-up">
    <div class="card-header">
        <h6 class="mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Pengembalian</h6>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableHistory">
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Peminjam</th>
                        <th>Alat / Unit</th>
                        <th>Tgl Kembali</th>
                        <th>Kondisi</th>
                        <th>Keterlambatan</th>
                        <th>Denda</th>
                        <th>Petugas</th>
                        <th>Struk</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $h): ?>
                    <tr>
                        <td><strong>#<?= $h['id_peminjaman'] ?></strong></td>
                        <td><?= htmlspecialchars($h['peminjam']) ?></td>
                        <td><?= htmlspecialchars($h['nama_alat']) ?><?= $h['kode_aset'] ? ' <code>' . htmlspecialchars($h['kode_aset']) . '</code>' : '' ?></td>
                        <td><?= formatTanggal($h['tgl_kembali']) ?></td>
                        <td>
                            <?php
                            $kClass = match($h['kondisi_kembali']) {
                                'baik' => 'badge-baik',
                                'rusak ringan' => 'badge-rusak-ringan',
                                'rusak berat' => 'badge-rusak-berat',
                                default => ''
                            };
                            ?>
                            <span class="badge-status <?= $kClass ?>"><?= ucfirst($h['kondisi_kembali']) ?></span>
                        </td>
                        <td>
                            <?php if ($h['hari_terlambat'] > 0): ?>
                            <span class="text-danger fw-bold"><?= $h['hari_terlambat'] ?> hari</span>
                            <?php else: ?>
                            <span class="text-success">Tepat waktu</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($h['denda'] > 0): ?>
                            <span class="fw-bold text-danger"><?= formatRupiah($h['denda']) ?></span>
                            <?php else: ?>
                            <span class="text-success">-</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($h['nama_petugas']) ?></td>
                        <td>
                            <a href="struk.php?jenis=pengembalian&id=<?= (int)$h['id_pengembalian'] ?>" class="btn-action btn-view" title="Cetak Struk Pengembalian" target="_blank" rel="noopener">
                                <i class="bi bi-receipt"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Pengembalian -->
<div class="modal fade" id="modalKembali" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-arrow-return-left me-2"></i>Proses Pengembalian</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="id_peminjaman" id="k_id_peminjaman">
                    <input type="hidden" name="id_peminjaman_unit" id="k_id_peminjaman_unit">
                    <div class="alert alert-info d-flex gap-2 align-items-start" id="k_info"></div>
                    <div class="mb-3">
                        <label class="form-label">Tanggal Pengembalian <span class="text-danger">*</span></label>
                        <input type="date" class="form-control" name="tgl_kembali" id="k_tgl_kembali" required value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Kondisi Alat Saat Dikembalikan <span class="text-danger">*</span></label>
                        <select class="form-select" name="kondisi_kembali" id="k_kondisi" required>
                            <option value="baik">Baik</option>
                            <option value="rusak ringan">Rusak Ringan</option>
                            <option value="rusak berat">Rusak Berat</option>
                        </select>
                    </div>
                    <div id="k_denda_info" class="alert alert-warning" style="display:none"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom"><i class="bi bi-check-lg me-1"></i>Proses Pengembalian</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
$(document).ready(function() { initDataTable('#tableHistory'); });

function prosesKembali(data) {
    document.getElementById('k_id_peminjaman').value = data.id_peminjaman;
    document.getElementById('k_id_peminjaman_unit').value = data.id_peminjaman_unit || '';
    const quantity = data.id_peminjaman_unit ? 'Kode aset: ' + data.kode_aset : data.jumlah + ' unit massal';
    document.getElementById('k_info').innerHTML = '<i class="bi bi-info-circle-fill"></i><div><strong>Peminjaman #' + Number(data.id_peminjaman) + '</strong><br>Peminjam: ' + escapeReturnText(data.peminjam) + '<br>Alat: ' + escapeReturnText(data.nama_alat) + ' (' + escapeReturnText(quantity) + ')<br>Batas kembali: ' + escapeReturnText(data.tgl_kembali_rencana) + '</div>';
    
    // Calculate denda preview
    var tglKembali = document.getElementById('k_tgl_kembali');
    var dendaInfo = document.getElementById('k_denda_info');
    
    function updateDenda() {
        var rencana = new Date(data.tgl_kembali_rencana);
        var kembali = new Date(tglKembali.value);
        var diff = Math.floor((kembali - rencana) / (1000*60*60*24));
        if (diff > 0) {
            var denda = diff * (data.id_peminjaman_unit ? 1 : Number(data.jumlah)) * 2000;
            dendaInfo.style.display = 'block';
            dendaInfo.innerHTML = '<i class="bi bi-exclamation-triangle me-2"></i>Terlambat <strong>' + diff + ' hari</strong>. Estimasi denda: <strong>Rp ' + denda.toLocaleString('id-ID') + '</strong>';
        } else {
            dendaInfo.style.display = 'none';
        }
    }
    
    tglKembali.onchange = updateDenda;
    updateDenda();
    
    new bootstrap.Modal(document.getElementById('modalKembali')).show();
}

function escapeReturnText(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[character]);
}

<?php if ($preId): ?>
document.addEventListener('DOMContentLoaded', function() {
    var data = <?php
        $stmt = $pdo->prepare("
            SELECT p.*, u.nama_lengkap as peminjam, a.nama_alat, a.kode_alat,
                pu.id_peminjaman_unit, au.kode_aset
            FROM peminjaman p
            JOIN users u ON p.id_user = u.id_user
            JOIN alat a ON p.id_alat = a.id_alat
            LEFT JOIN peminjaman_unit pu ON pu.id_peminjaman = p.id_peminjaman AND pu.status = 'dipinjam'
            LEFT JOIN alat_unit au ON au.id_unit = pu.id_unit
            WHERE p.id_peminjaman = ? AND p.status = 'disetujui'
            ORDER BY pu.id_peminjaman_unit
            LIMIT 1
        ");
        $stmt->execute([$preId]);
        $preData = $stmt->fetch();
        echo $preData ? json_encode($preData) : 'null';
    ?>;
    if (data) prosesKembali(data);
});
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
