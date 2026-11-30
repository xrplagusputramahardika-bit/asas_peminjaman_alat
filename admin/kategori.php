<?php $pageTitle = 'Kategori';

if (isset($_GET['action'])) {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();
    if ($_GET['action'] === 'delete' && isset($_GET['id'])) {
        try {
            $stmt = $pdo->prepare("DELETE FROM kategori WHERE id_kategori = ?");
            $stmt->execute([$_GET['id']]);
            setFlash('success', 'Kategori berhasil dihapus!');
        } catch (PDOException $e) {
            setFlash('error', 'Gagal menghapus: kategori masih digunakan.');
        }
        header('Location: kategori.php'); exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();
    $id = $_POST['id_kategori'] ?? '';
    $nama = trim($_POST['nama_kategori']);
    $deskripsi = trim($_POST['deskripsi']) ?: null;
    try {
        if ($id) {
            $stmt = $pdo->prepare("UPDATE kategori SET nama_kategori=?, deskripsi=? WHERE id_kategori=?");
            $stmt->execute([$nama, $deskripsi, $id]);
            setFlash('success', 'Kategori berhasil diupdate!');
        } else {
            $stmt = $pdo->prepare("INSERT INTO kategori (nama_kategori, deskripsi) VALUES (?,?)");
            $stmt->execute([$nama, $deskripsi]);
            setFlash('success', 'Kategori berhasil ditambahkan!');
        }
    } catch (PDOException $e) {
        setFlash('error', 'Gagal: ' . $e->getMessage());
    }
    header('Location: kategori.php'); exit;
}

include 'includes/header.php';

$kategoriList = $pdo->query("
    SELECT k.*, COUNT(a.id_alat) as jumlah_alat
    FROM kategori k LEFT JOIN alat a ON k.id_kategori = a.id_kategori
    GROUP BY k.id_kategori ORDER BY k.nama_kategori
")->fetchAll();
?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <p class="text-muted mb-0">Kelola kategori alat</p>
    <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalKategori" onclick="resetForm()">
        <i class="bi bi-plus-lg me-2"></i>Tambah Kategori
    </button>
</div>

<div class="row g-4">
    <?php foreach ($kategoriList as $k): ?>
    <div class="col-md-6 col-lg-4 fade-in">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-start justify-content-between mb-3">
                    <div class="stat-icon" style="background:rgba(99,102,241,0.1);width:48px;height:48px;border-radius:12px;display:flex;align-items:center;justify-content:center">
                        <i class="bi bi-tag-fill text-primary"></i>
                    </div>
                    <div class="d-flex gap-1">
                        <button class="btn-action btn-edit" onclick='editKategori(<?= json_encode($k) ?>)' title="Edit">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn-action btn-delete" onclick="confirmDelete('kategori.php?action=delete&id=<?= $k['id_kategori'] ?>', '<?= addslashes($k['nama_kategori']) ?>')" title="Hapus">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
                <h5 class="fw-bold mb-1"><?= htmlspecialchars($k['nama_kategori']) ?></h5>
                <p class="text-muted small mb-3"><?= htmlspecialchars($k['deskripsi'] ?? 'Tidak ada deskripsi') ?></p>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary bg-opacity-10 text-primary"><i class="bi bi-box me-1"></i><?= $k['jumlah_alat'] ?> alat</span>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Modal -->
<div class="modal fade" id="modalKategori" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle"><i class="bi bi-plus-circle me-2"></i>Tambah Kategori</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="id_kategori" id="id_kategori">
                    <div class="mb-3">
                        <label class="form-label">Nama Kategori <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nama_kategori" id="nama_kategori" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Deskripsi</label>
                        <textarea class="form-control" name="deskripsi" id="deskripsi" rows="3"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom"><i class="bi bi-check-lg me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function resetForm() {
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Tambah Kategori';
    document.getElementById('id_kategori').value = '';
    document.getElementById('nama_kategori').value = '';
    document.getElementById('deskripsi').value = '';
}
function editKategori(data) {
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit Kategori';
    document.getElementById('id_kategori').value = data.id_kategori;
    document.getElementById('nama_kategori').value = data.nama_kategori;
    document.getElementById('deskripsi').value = data.deskripsi || '';
    new bootstrap.Modal(document.getElementById('modalKategori')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
