<?php $pageTitle = 'Data User';

if (isset($_GET['action'])) {
    require_once __DIR__ . '/../config/database.php';
    requireAdmin();
    if ($_GET['action'] === 'delete' && isset($_GET['id'])) {
        try {
            $stmt = $pdo->prepare("DELETE FROM users WHERE id_user = ? AND id_user != ?");
            $stmt->execute([$_GET['id'], $_SESSION['user_id']]);
            setFlash('success', 'User berhasil dihapus!');
        } catch (PDOException $e) {
            setFlash('error', 'Gagal menghapus: user masih memiliki data terkait.');
        }
        header('Location: users.php'); exit;
    }
    if ($_GET['action'] === 'toggle' && isset($_GET['id'])) {
        $stmt = $pdo->prepare("UPDATE users SET status = IF(status='aktif','nonaktif','aktif') WHERE id_user = ? AND id_user != ?");
        $stmt->execute([$_GET['id'], $_SESSION['user_id']]);
        setFlash('success', 'Status user berhasil diubah!');
        header('Location: users.php'); exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../config/database.php';
    requireAdmin();
    $id = $_POST['id_user'] ?? '';
    $nama = trim($_POST['nama_lengkap']);
    $username = trim($_POST['username']);
    $password = trim($_POST['password'] ?? '');
    $role = $_POST['role'];
    $no_telp = trim($_POST['no_telp']) ?: null;
    try {
        if ($id) {
            if ($password) {
                $hashed = hash('sha256', $password);
                $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, password=?, role=?, no_telp=? WHERE id_user=?");
                $stmt->execute([$nama, $username, $hashed, $role, $no_telp, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE users SET nama_lengkap=?, username=?, role=?, no_telp=? WHERE id_user=?");
                $stmt->execute([$nama, $username, $role, $no_telp, $id]);
            }
            setFlash('success', 'User berhasil diupdate!');
        } else {
            $hashed = hash('sha256', $password);
            $stmt = $pdo->prepare("INSERT INTO users (nama_lengkap, username, password, role, no_telp) VALUES (?,?,?,?,?)");
            $stmt->execute([$nama, $username, $hashed, $role, $no_telp]);
            setFlash('success', 'User berhasil ditambahkan!');
        }
    } catch (PDOException $e) {
        setFlash('error', 'Gagal: Username sudah digunakan.');
    }
    header('Location: users.php'); exit;
}

include 'includes/header.php';
$userList = $pdo->query("SELECT * FROM users ORDER BY role, nama_lengkap")->fetchAll();
?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <p class="text-muted mb-0">Kelola data pengguna sistem</p>
    <?php if (isAdmin()): ?>
    <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalUser" onclick="resetForm()">
        <i class="bi bi-plus-lg me-2"></i>Tambah User
    </button>
    <?php endif; ?>
</div>

<div class="card slide-up">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableUser">
                <thead>
                    <tr>
                        <th>Nama Lengkap</th>
                        <th>Username</th>
                        <th>Role</th>
                        <th>No. Telp</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($userList as $u): ?>
                    <tr>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <div class="user-avatar-sm" style="width:36px;height:36px;font-size:0.8rem"><?= strtoupper(substr($u['nama_lengkap'], 0, 1)) ?></div>
                                <div>
                                    <div class="fw-medium"><?= htmlspecialchars($u['nama_lengkap']) ?></div>
                                    <small class="text-muted">ID: <?= $u['id_user'] ?></small>
                                </div>
                            </div>
                        </td>
                        <td><code><?= htmlspecialchars($u['username']) ?></code></td>
                        <td><span class="badge-status badge-<?= $u['role'] ?>"><?= ucfirst($u['role']) ?></span></td>
                        <td><?= htmlspecialchars($u['no_telp'] ?? '-') ?></td>
                        <td><span class="badge-status badge-<?= $u['status'] ?>"><?= ucfirst($u['status']) ?></span></td>
                        <td>
                            <?php if (isAdmin() && $u['id_user'] != $_SESSION['user_id']): ?>
                            <div class="d-flex gap-1">
                                <button class="btn-action btn-edit" onclick='editUser(<?= json_encode($u) ?>)' title="Edit"><i class="bi bi-pencil"></i></button>
                                <button class="btn-action <?= $u['status']==='aktif' ? 'btn-reject' : 'btn-approve' ?>" onclick="confirmAction('users.php?action=toggle&id=<?= $u['id_user'] ?>', '<?= $u['status']==='aktif' ? 'Nonaktifkan' : 'Aktifkan' ?> User?', 'User <strong><?= addslashes($u['nama_lengkap']) ?></strong> akan di<?= $u['status']==='aktif' ? 'nonaktifkan' : 'aktifkan' ?>.', 'question', 'Ya', '#6366f1')" title="Toggle Status">
                                    <i class="bi bi-<?= $u['status']==='aktif' ? 'x-circle' : 'check-circle' ?>"></i>
                                </button>
                                <button class="btn-action btn-delete" onclick="confirmDelete('users.php?action=delete&id=<?= $u['id_user'] ?>', '<?= addslashes($u['nama_lengkap']) ?>')" title="Hapus"><i class="bi bi-trash"></i></button>
                            </div>
                            <?php else: ?>
                            <span class="text-muted small">-</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal -->
<div class="modal fade" id="modalUser" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle"><i class="bi bi-plus-circle me-2"></i>Tambah User</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="id_user" id="id_user">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_lengkap" id="nama_lengkap" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Username <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="username" id="username" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Password <span class="text-danger" id="pwdRequired">*</span></label>
                            <input type="password" class="form-control" name="password" id="password">
                            <small class="text-muted" id="pwdHint" style="display:none">Kosongkan jika tidak ingin mengubah password</small>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Role <span class="text-danger">*</span></label>
                            <select class="form-select" name="role" id="role" required>
                                <option value="peminjam">Peminjam</option>
                                <option value="petugas">Petugas</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">No. Telp</label>
                            <input type="text" class="form-control" name="no_telp" id="no_telp">
                        </div>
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
$(document).ready(function() { initDataTable('#tableUser'); });
function resetForm() {
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Tambah User';
    document.getElementById('id_user').value = '';
    document.getElementById('nama_lengkap').value = '';
    document.getElementById('username').value = '';
    document.getElementById('password').value = '';
    document.getElementById('password').required = true;
    document.getElementById('pwdRequired').style.display = '';
    document.getElementById('pwdHint').style.display = 'none';
    document.getElementById('role').value = 'peminjam';
    document.getElementById('no_telp').value = '';
}
function editUser(data) {
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit User';
    document.getElementById('id_user').value = data.id_user;
    document.getElementById('nama_lengkap').value = data.nama_lengkap;
    document.getElementById('username').value = data.username;
    document.getElementById('password').value = '';
    document.getElementById('password').required = false;
    document.getElementById('pwdRequired').style.display = 'none';
    document.getElementById('pwdHint').style.display = '';
    document.getElementById('role').value = data.role;
    document.getElementById('no_telp').value = data.no_telp || '';
    new bootstrap.Modal(document.getElementById('modalUser')).show();
}
</script>

<?php include 'includes/footer.php'; ?>
