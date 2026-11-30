<?php
$pageTitle = 'Kelola Unit Aset';
require_once __DIR__ . '/../config/database.php';
requirePetugas();

$idAlat = (int)($_GET['id_alat'] ?? $_POST['id_alat'] ?? 0);
$stmt = $pdo->prepare("
    SELECT a.*, k.nama_kategori
    FROM alat a
    JOIN kategori k ON k.id_kategori = a.id_kategori
    WHERE a.id_alat = ? AND a.metode_pelacakan = 'unit'
");
$stmt->execute([$idAlat]);
$alat = $stmt->fetch();
if (!$alat) {
    setFlash('error', 'Jenis alat unit tidak ditemukan.');
    header('Location: alat.php');
    exit;
}

$newPhotoPath = null;
try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'add') {
            $nomorSeri = trim($_POST['nomor_seri'] ?? '') ?: null;
            $tahun = trim($_POST['tahun_perolehan'] ?? '');
            $tahun = $tahun === '' ? null : (int)$tahun;
            $lokasi = trim($_POST['lokasi'] ?? '') ?: null;
            $kelompok = trim($_POST['kelompok'] ?? '') ?: null;
            $kondisi = $_POST['kondisi'] ?? 'baik';
            $allowedConditions = ['baik', 'rusak ringan', 'rusak berat'];
            if (!in_array($kondisi, $allowedConditions, true)) {
                throw new InvalidArgumentException('Kondisi unit tidak valid.');
            }
            if ($tahun !== null && ($tahun < 1900 || $tahun > (int)date('Y') + 1)) {
                throw new InvalidArgumentException('Tahun perolehan tidak valid.');
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("SELECT prefix_aset, metode_pelacakan FROM alat WHERE id_alat = ? FOR UPDATE");
            $stmt->execute([$idAlat]);
            $model = $stmt->fetch();
            if (!$model || $model['metode_pelacakan'] !== 'unit') {
                throw new RuntimeException('Jenis alat ini tidak menggunakan pelacakan per unit.');
            }

            $stmt = $pdo->prepare('INSERT IGNORE INTO kode_aset_sequence (prefix, nomor_terakhir) VALUES (?, 0)');
            $stmt->execute([$model['prefix_aset']]);
            $stmt = $pdo->prepare('SELECT nomor_terakhir FROM kode_aset_sequence WHERE prefix = ? FOR UPDATE');
            $stmt->execute([$model['prefix_aset']]);
            $nomorTerakhir = (int)$stmt->fetchColumn();
            if ($nomorTerakhir >= 4294967295) {
                throw new RuntimeException('Nomor urut untuk prefix ini sudah mencapai batas.');
            }
            $nomorUrut = $nomorTerakhir + 1;
            $kodeAset = $model['prefix_aset'] . '-' . str_pad((string)$nomorUrut, 4, '0', STR_PAD_LEFT);
            $stmt = $pdo->prepare('UPDATE kode_aset_sequence SET nomor_terakhir = ? WHERE prefix = ?');
            $stmt->execute([$nomorUrut, $model['prefix_aset']]);
            $status = $kondisi === 'baik' ? 'tersedia' : 'rusak';
            $stmt = $pdo->prepare("
                INSERT INTO alat_unit (id_alat, kode_aset, nomor_urut, nomor_seri, tahun_perolehan, lokasi, kelompok, kondisi, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$idAlat, $kodeAset, $nomorUrut, $nomorSeri, $tahun, $lokasi, $kelompok, $kondisi, $status]);
            $pdo->commit();
            setFlash('success', 'Unit ' . $kodeAset . ' berhasil ditambahkan.');
            header('Location: unit.php?id_alat=' . $idAlat);
            exit;
        }

        if ($action === 'update') {
            $idUnit = (int)($_POST['id_unit'] ?? 0);
            $pdo->beginTransaction();
            $stmt = $pdo->prepare('SELECT id_alat FROM alat WHERE id_alat = ? FOR UPDATE');
            $stmt->execute([$idAlat]);
            if (!$stmt->fetchColumn()) {
                throw new RuntimeException('Jenis alat tidak ditemukan.');
            }
            $stmt = $pdo->prepare('SELECT * FROM alat_unit WHERE id_unit = ? AND id_alat = ? FOR UPDATE');
            $stmt->execute([$idUnit, $idAlat]);
            $unit = $stmt->fetch();
            if (!$unit) {
                throw new RuntimeException('Unit aset tidak ditemukan.');
            }
            if ($unit['status'] === 'dihapus') {
                throw new InvalidArgumentException('Unit yang sudah dipensiunkan tidak dapat diubah.');
            }

            $nomorSeri = trim($_POST['nomor_seri'] ?? '') ?: null;
            $tahun = trim($_POST['tahun_perolehan'] ?? '');
            $tahun = $tahun === '' ? null : (int)$tahun;
            $lokasi = trim($_POST['lokasi'] ?? '') ?: null;
            $kelompok = trim($_POST['kelompok'] ?? '') ?: null;
            $kondisi = $_POST['kondisi'] ?? '';
            $status = $_POST['status'] ?? '';
            if (!in_array($kondisi, ['baik', 'rusak ringan', 'rusak berat'], true)
                || !in_array($status, ['tersedia', 'rusak', 'hilang', 'dihapus'], true)) {
                throw new InvalidArgumentException('Kondisi atau status unit tidak valid.');
            }
            if ($tahun !== null && ($tahun < 1900 || $tahun > (int)date('Y') + 1)) {
                throw new InvalidArgumentException('Tahun perolehan tidak valid.');
            }
            if ($unit['status'] === 'dipinjam' && $status !== 'dipinjam') {
                throw new InvalidArgumentException('Unit yang sedang dipinjam hanya dapat diubah melalui proses pengembalian.');
            }
            if ($unit['status'] !== 'dipinjam' && $status === 'dipinjam') {
                throw new InvalidArgumentException('Status dipinjam hanya dapat ditetapkan melalui persetujuan peminjaman.');
            }
            if ($kondisi !== 'baik' && $status === 'tersedia') {
                $status = 'rusak';
            } elseif ($kondisi === 'baik' && $status === 'rusak') {
                $status = 'tersedia';
            }
            $photoPath = $unit['foto_kondisi'];
            if (isset($_FILES['foto_kondisi']) && $_FILES['foto_kondisi']['error'] !== UPLOAD_ERR_NO_FILE) {
                $upload = $_FILES['foto_kondisi'];
                if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5 * 1024 * 1024) {
                    throw new InvalidArgumentException('Foto gagal diunggah atau melebihi batas 5 MB.');
                }
                $imageInfo = getimagesize($upload['tmp_name']);
                $fileInfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = $fileInfo->file($upload['tmp_name']);
                $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                if (!$imageInfo || !isset($extensions[$mime]) || $imageInfo['mime'] !== $mime) {
                    throw new InvalidArgumentException('Format foto harus JPG, PNG, atau WebP.');
                }
                $uploadDirectory = __DIR__ . '/../uploads/unit_conditions';
                if (!is_dir($uploadDirectory) && !mkdir($uploadDirectory, 0750, true) && !is_dir($uploadDirectory)) {
                    throw new RuntimeException('Folder penyimpanan foto tidak dapat dibuat.');
                }
                $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                if (!move_uploaded_file($upload['tmp_name'], $uploadDirectory . '/' . $filename)) {
                    throw new RuntimeException('Foto kondisi gagal disimpan.');
                }
                $newPhotoPath = 'uploads/unit_conditions/' . $filename;
                $photoPath = $newPhotoPath;
            }

            $stmt = $pdo->prepare("
                UPDATE alat_unit
                SET nomor_seri = ?, tahun_perolehan = ?, lokasi = ?, kelompok = ?,
                    kondisi = ?, status = ?, foto_kondisi = ?
                WHERE id_unit = ? AND id_alat = ?
            ");
            $stmt->execute([$nomorSeri, $tahun, $lokasi, $kelompok, $kondisi, $status, $photoPath, $idUnit, $idAlat]);
            $pdo->commit();
            setFlash('success', 'Data unit ' . $unit['kode_aset'] . ' berhasil diperbarui.');
            header('Location: unit.php?id_alat=' . $idAlat);
            exit;
        }

        throw new InvalidArgumentException('Aksi tidak dikenali.');
    }
} catch (PDOException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($newPhotoPath !== null && is_file(__DIR__ . '/../' . $newPhotoPath)) {
        unlink(__DIR__ . '/../' . $newPhotoPath);
    }
    error_log('Gagal mengelola unit aset: ' . $error->getMessage());
    setFlash('error', $error->getCode() === '23000'
        ? 'Nomor seri atau kode aset bentrok; pastikan nomor seri unik dan coba lagi.'
        : 'Gagal menyimpan data unit aset.');
    header('Location: unit.php?id_alat=' . $idAlat);
    exit;
} catch (InvalidArgumentException | RuntimeException $error) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($newPhotoPath !== null && is_file(__DIR__ . '/../' . $newPhotoPath)) {
        unlink(__DIR__ . '/../' . $newPhotoPath);
    }
    setFlash('error', $error->getMessage());
    header('Location: unit.php?id_alat=' . $idAlat);
    exit;
}

$editUnit = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare('SELECT * FROM alat_unit WHERE id_unit = ? AND id_alat = ?');
    $stmt->execute([(int)$_GET['edit'], $idAlat]);
    $editUnit = $stmt->fetch();
}
$stmt = $pdo->prepare('SELECT * FROM alat_unit WHERE id_alat = ? ORDER BY nomor_urut');
$stmt->execute([$idAlat]);
$units = $stmt->fetchAll();

include 'includes/header.php';
?>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
        <p class="text-muted mb-0"><?= htmlspecialchars($alat['nama_alat']) ?> - <?= htmlspecialchars($alat['nama_kategori']) ?></p>
        <small class="text-muted">Setiap unit memiliki kode aset unik dengan prefix <?= htmlspecialchars($alat['prefix_aset']) ?>.</small>
    </div>
    <a href="alat.php" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1"></i>Kembali ke Data Alat</a>
</div>

<?php if ($editUnit): ?>
<div class="card slide-up mb-4">
    <div class="card-header"><h6 class="mb-0">Edit Unit <?= htmlspecialchars($editUnit['kode_aset']) ?></h6></div>
    <div class="card-body">
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id_alat" value="<?= $idAlat ?>">
            <input type="hidden" name="id_unit" value="<?= (int)$editUnit['id_unit'] ?>">
            <div class="row g-3">
                <div class="col-md-4"><label class="form-label">Nomor Seri</label><input class="form-control" name="nomor_seri" maxlength="100" value="<?= htmlspecialchars($editUnit['nomor_seri'] ?? '') ?>"></div>
                <div class="col-md-2"><label class="form-label">Tahun Perolehan</label><input class="form-control" type="number" name="tahun_perolehan" min="1900" max="<?= (int)date('Y') + 1 ?>" value="<?= htmlspecialchars($editUnit['tahun_perolehan'] ?? '') ?>"></div>
                <div class="col-md-3"><label class="form-label">Lokasi</label><input class="form-control" name="lokasi" maxlength="100" value="<?= htmlspecialchars($editUnit['lokasi'] ?? '') ?>" placeholder="Contoh: Lab RPL 1"></div>
                <div class="col-md-3"><label class="form-label">Kelompok/Meja</label><input class="form-control" name="kelompok" maxlength="50" value="<?= htmlspecialchars($editUnit['kelompok'] ?? '') ?>" placeholder="Contoh: RPL1-M07"></div>
                <div class="col-md-3">
                    <label class="form-label">Kondisi</label>
                    <select class="form-select" name="kondisi">
                        <?php foreach (['baik' => 'Baik', 'rusak ringan' => 'Rusak Ringan', 'rusak berat' => 'Rusak Berat'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $editUnit['kondisi'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="status" <?= $editUnit['status'] === 'dipinjam' ? 'disabled' : '' ?>>
                        <?php foreach (['tersedia' => 'Tersedia', 'rusak' => 'Rusak', 'hilang' => 'Hilang', 'dihapus' => 'Pensiunkan'] as $value => $label): ?>
                        <option value="<?= $value ?>" <?= $editUnit['status'] === $value ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($editUnit['status'] === 'dipinjam'): ?><input type="hidden" name="status" value="dipinjam"><small class="text-muted">Status unit berubah melalui proses pengembalian.</small><?php endif; ?>
                </div>
                <div class="col-md-6"><label class="form-label">Foto Kondisi (JPG/PNG/WebP, maks. 5 MB)</label><input class="form-control" type="file" name="foto_kondisi" accept="image/jpeg,image/png,image/webp"><?php if ($editUnit['foto_kondisi']): ?><a href="../<?= htmlspecialchars($editUnit['foto_kondisi']) ?>" target="_blank" rel="noopener">Lihat foto saat ini</a><?php endif; ?></div>
            </div>
            <div class="mt-3 d-flex gap-2"><button class="btn btn-primary-custom" type="submit"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button><a class="btn btn-outline-secondary" href="unit.php?id_alat=<?= $idAlat ?>">Batal</a></div>
        </form>
    </div>
</div>
<?php endif; ?>

<div class="card slide-up mb-4">
    <div class="card-header"><h6 class="mb-0"><i class="bi bi-plus-circle me-2 text-primary"></i>Tambah Unit Fisik</h6></div>
    <div class="card-body">
        <form method="POST">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="id_alat" value="<?= $idAlat ?>">
            <div class="row g-3 align-items-end">
                <div class="col-md-3"><label class="form-label">Nomor Seri</label><input class="form-control" name="nomor_seri" maxlength="100" placeholder="Opsional"></div>
                <div class="col-md-2"><label class="form-label">Tahun Perolehan</label><input class="form-control" type="number" name="tahun_perolehan" min="1900" max="<?= (int)date('Y') + 1 ?>" placeholder="Opsional"></div>
                <div class="col-md-3"><label class="form-label">Lokasi</label><input class="form-control" name="lokasi" maxlength="100" placeholder="Contoh: Lab RPL 1"></div>
                <div class="col-md-2"><label class="form-label">Kelompok/Meja</label><input class="form-control" name="kelompok" maxlength="50" placeholder="RPL1-M07"></div>
                <div class="col-md-2"><label class="form-label">Kondisi</label><select class="form-select" name="kondisi"><option value="baik">Baik</option><option value="rusak ringan">Rusak ringan</option><option value="rusak berat">Rusak berat</option></select></div>
            </div>
            <button class="btn btn-primary-custom mt-3" type="submit"><i class="bi bi-plus-lg me-1"></i>Buat Kode Aset & Tambahkan Unit</button>
        </form>
    </div>
</div>

<div class="card slide-up">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0">Daftar Unit (<?= count($units) ?>)</h6>
        <a href="barcode.php?alat=<?= $idAlat ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-qr-code me-1"></i>Cetak QR unit</a>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableUnit">
                <thead><tr><th>Kode Aset</th><th>Nomor Seri</th><th>Lokasi / Kelompok</th><th>Kondisi</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    <?php foreach ($units as $unit): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($unit['kode_aset']) ?></code></td>
                        <td><?= htmlspecialchars($unit['nomor_seri'] ?: '-') ?></td>
                        <td><?= htmlspecialchars($unit['lokasi'] ?: '-') ?><br><small class="text-muted"><?= htmlspecialchars($unit['kelompok'] ?: '') ?></small></td>
                        <td><?= htmlspecialchars(ucfirst($unit['kondisi'])) ?></td>
                        <td><span class="badge <?= $unit['status'] === 'tersedia' ? 'bg-success' : ($unit['status'] === 'dipinjam' ? 'bg-warning text-dark' : 'bg-secondary') ?>"><?= htmlspecialchars(ucfirst($unit['status'])) ?></span></td>
                        <td class="d-flex gap-1">
                            <a class="btn-action btn-edit" href="unit.php?id_alat=<?= $idAlat ?>&edit=<?= (int)$unit['id_unit'] ?>" title="Edit"><i class="bi bi-pencil"></i></a>
                            <a class="btn-action btn-view" href="barcode.php?unit=<?= (int)$unit['id_unit'] ?>" title="Cetak QR"><i class="bi bi-qr-code"></i></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
$(document).ready(function() { initDataTable('#tableUnit'); });
</script>
<?php include 'includes/footer.php'; ?>
