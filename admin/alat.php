<?php $pageTitle = 'Data Alat';

$uploadDir = __DIR__ . '/../uploads/alat';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Handle actions
if (isset($_GET['action'])) {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();

    if (in_array($_GET['action'], ['archive', 'restore'], true) && isset($_GET['id'])) {
        try {
            $id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
            if (!$id || $id < 1) {
                throw new InvalidArgumentException('Jenis alat tidak valid.');
            }

            $diarsipkan = $_GET['action'] === 'archive' ? 1 : 0;
            $stmt = $pdo->prepare('UPDATE alat SET diarsipkan = ? WHERE id_alat = ?');
            $stmt->execute([$diarsipkan, $id]);
            if ($stmt->rowCount() === 0) {
                $stmt = $pdo->prepare('SELECT diarsipkan FROM alat WHERE id_alat = ?');
                $stmt->execute([$id]);
                if ($stmt->fetchColumn() === false) {
                    throw new RuntimeException('Jenis alat tidak ditemukan.');
                }
            }
            setFlash('success', $diarsipkan
                ? 'Alat berhasil diarsipkan. Riwayat dan foto tetap tersimpan.'
                : 'Alat berhasil dipulihkan dan tersedia kembali.');
        } catch (InvalidArgumentException | RuntimeException $e) {
            setFlash('error', $e->getMessage());
        } catch (PDOException $e) {
            error_log('Gagal mengubah status arsip alat: ' . $e->getMessage());
            setFlash('error', 'Gagal mengubah status arsip alat. Periksa koneksi database.');
        }
        header('Location: alat.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();

    $id = (int)($_POST['id_alat'] ?? 0);
    $id_kategori = (int)($_POST['id_kategori'] ?? 0);
    $kode_alat = trim($_POST['kode_alat'] ?? '');
    $barcode = trim($_POST['barcode'] ?? '') ?: null;
    $nama_alat = trim($_POST['nama_alat'] ?? '');
    $metode_pelacakan = $_POST['metode_pelacakan'] ?? 'unit';
    $prefix_aset = strtoupper(trim($_POST['prefix_aset'] ?? 'TLS'));
    $stok = max(0, (int)($_POST['stok'] ?? 0));
    $keterangan = trim($_POST['keterangan'] ?? '') ?: null;
    $prefixYangDiizinkan = ['PC', 'RTR', 'MON', 'SWT', 'KBD', 'PRJ', 'MSE', 'MTR', 'LPT', 'TLS'];

    try {
        if ($id_kategori < 1 || $kode_alat === '' || $nama_alat === '') {
            throw new InvalidArgumentException('Kode jenis, nama alat, dan kategori wajib diisi.');
        }
        if (!in_array($metode_pelacakan, ['unit', 'jumlah'], true) || !in_array($prefix_aset, $prefixYangDiizinkan, true)) {
            throw new InvalidArgumentException('Prefix aset atau metode pelacakan tidak valid.');
        }

        // Handle image upload if provided
        $uploadedFileName = null;
        if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['gambar']['error'] !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException('Gagal mengunggah gambar alat.');
            }
            if ($_FILES['gambar']['size'] > 2 * 1024 * 1024) {
                throw new InvalidArgumentException('Ukuran gambar maksimal 2 MB.');
            }
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES['gambar']['tmp_name']);
            $allowedMimes = [
                'image/jpeg' => 'jpg',
                'image/png'  => 'png',
                'image/webp' => 'webp',
            ];
            if (!isset($allowedMimes[$mime])) {
                throw new InvalidArgumentException('Format gambar harus JPG, PNG, atau WEBP.');
            }
            $uploadedFileName = 'alat_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
            if (!move_uploaded_file($_FILES['gambar']['tmp_name'], $uploadDir . '/' . $uploadedFileName)) {
                throw new RuntimeException('Gagal menyimpan file gambar ke server.');
            }
        }

        if ($id) {
            $stmt = $pdo->prepare('SELECT metode_pelacakan, prefix_aset, gambar FROM alat WHERE id_alat = ?');
            $stmt->execute([$id]);
            $existing = $stmt->fetch();
            if (!$existing) {
                if ($uploadedFileName) @unlink($uploadDir . '/' . $uploadedFileName);
                throw new RuntimeException('Jenis alat tidak ditemukan.');
            }
            if ($existing['metode_pelacakan'] !== $metode_pelacakan) {
                if ($uploadedFileName) @unlink($uploadDir . '/' . $uploadedFileName);
                throw new InvalidArgumentException('Metode pelacakan tidak dapat diubah setelah jenis alat dibuat.');
            }
            if ($existing['prefix_aset'] !== $prefix_aset) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM alat_unit WHERE id_alat = ?');
                $stmt->execute([$id]);
                if ((int)$stmt->fetchColumn() > 0) {
                    if ($uploadedFileName) @unlink($uploadDir . '/' . $uploadedFileName);
                    throw new InvalidArgumentException('Prefix tidak dapat diubah setelah unit aset dibuat.');
                }
            }

            $finalGambar = $uploadedFileName ?: $existing['gambar'];
            if (isset($_POST['hapus_gambar']) && $_POST['hapus_gambar'] === '1' && !$uploadedFileName) {
                $finalGambar = null;
            }

            $stmt = $pdo->prepare("UPDATE alat SET id_kategori=?, kode_alat=?, barcode=?, nama_alat=?, prefix_aset=?, stok=IF(metode_pelacakan='jumlah', ?, stok), keterangan=?, gambar=? WHERE id_alat=?");
            $stmt->execute([$id_kategori, $kode_alat, $barcode, $nama_alat, $prefix_aset, $stok, $keterangan, $finalGambar, $id]);

            if (($uploadedFileName || $finalGambar === null) && $existing['gambar'] && $existing['gambar'] !== $finalGambar) {
                @unlink($uploadDir . '/' . $existing['gambar']);
            }
            setFlash('success', 'Alat berhasil diupdate!');
        } else {
            $stmt = $pdo->prepare("INSERT INTO alat (id_kategori, kode_alat, prefix_aset, barcode, metode_pelacakan, nama_alat, stok, kondisi, keterangan, gambar) VALUES (?,?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$id_kategori, $kode_alat, $prefix_aset, $barcode, $metode_pelacakan, $nama_alat, $metode_pelacakan === 'jumlah' ? $stok : 0, 'baik', $keterangan, $uploadedFileName]);
            setFlash('success', $metode_pelacakan === 'unit'
                ? 'Jenis alat berhasil ditambahkan. Tambahkan unit fisiknya melalui Kelola Unit.'
                : 'Alat massal berhasil ditambahkan!');
        }
    } catch (PDOException $e) {
        if (!empty($uploadedFileName)) @unlink($uploadDir . '/' . $uploadedFileName);
        error_log('Gagal menyimpan jenis alat: ' . $e->getMessage());
        setFlash('error', $e->getCode() === '23000'
            ? 'Kode jenis alat tersebut sudah digunakan.'
            : 'Gagal menyimpan alat. Periksa kembali data dan koneksi database.');
    } catch (InvalidArgumentException | RuntimeException $e) {
        if (!empty($uploadedFileName)) @unlink($uploadDir . '/' . $uploadedFileName);
        setFlash('error', $e->getMessage());
    }
    header('Location: alat.php');
    exit;
}

include 'includes/header.php';

$kategoriList = $pdo->query("SELECT * FROM kategori ORDER BY nama_kategori")->fetchAll();
$alatList = $pdo->query("
    SELECT a.*, k.nama_kategori, v.stok_tersedia, v.sedang_dipinjam, v.total_aset
    FROM alat a
    JOIN kategori k ON a.id_kategori = k.id_kategori
    JOIN v_inventaris_alat v ON v.id_alat = a.id_alat
    ORDER BY a.kode_alat
")->fetchAll();

$editData = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM alat WHERE id_alat = ?");
    $stmt->execute([$_GET['edit']]);
    $editData = $stmt->fetch();
}

function getAlatIcon($prefix) {
    return match(strtoupper((string)$prefix)) {
        'LPT' => 'bi-laptop',
        'PC'  => 'bi-pc-display',
        'MON' => 'bi-display',
        'RTR' => 'bi-router',
        'SWT' => 'bi-hdd-network',
        'KBD' => 'bi-keyboard',
        'MSE' => 'bi-mouse',
        'PRJ' => 'bi-projector',
        'MTR' => 'bi-speedometer2',
        default => 'bi-tools',
    };
}
?>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
        <p class="text-muted mb-0">Kelola data alat, termasuk alat yang diarsipkan</p>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <div class="btn-group" role="group" aria-label="Mode tampilan">
            <button type="button" class="btn btn-outline-primary active" id="btnViewCard" onclick="setViewMode('card')">
                <i class="bi bi-grid-fill me-1"></i>Card
            </button>
            <button type="button" class="btn btn-outline-primary" id="btnViewTable" onclick="setViewMode('table')">
                <i class="bi bi-list-ul me-1"></i>Tabel
            </button>
        </div>
        <a href="barcode.php" class="btn btn-outline-primary">
            <i class="bi bi-qr-code me-1"></i>Cetak QR Unit
        </a>
        <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalAlat" onclick="resetForm()">
            <i class="bi bi-plus-lg me-1"></i>Tambah Alat
        </button>
    </div>
</div>

<!-- Filter & Search Bar (for Card View) -->
<div class="card mb-4 slide-up" id="cardFilterBar">
    <div class="card-body py-3">
        <div class="row g-2 align-items-center">
            <div class="col-md-5">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search"></i></span>
                    <input type="text" class="form-control" id="searchAlatCard" placeholder="Cari nama alat, kode, atau barcode..." oninput="filterAlatCards()">
                </div>
            </div>
            <div class="col-md-3">
                <select class="form-select" id="filterKategoriCard" onchange="filterAlatCards()">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($kategoriList as $k): ?>
                    <option value="<?= htmlspecialchars($k['nama_kategori']) ?>"><?= htmlspecialchars($k['nama_kategori']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <select class="form-select" id="filterMetodeCard" onchange="filterAlatCards()">
                    <option value="">Semua Pelacakan</option>
                    <option value="unit">Per unit</option>
                    <option value="jumlah">Massal</option>
                </select>
            </div>
            <div class="col-md-1 text-end">
                <span class="text-muted small fw-semibold" id="alatCardCount"><?= count($alatList) ?> alat</span>
            </div>
        </div>
    </div>
</div>

<!-- CARD GRID VIEW -->
<div class="row g-4 mb-4" id="viewCardContainer">
    <?php foreach ($alatList as $a):
        $hasImage = !empty($a['gambar']) && file_exists($uploadDir . '/' . $a['gambar']);
        $imgUrl = $hasImage ? '../uploads/alat/' . rawurlencode($a['gambar']) : '';
        $iconClass = getAlatIcon($a['prefix_aset']);
    ?>
    <div class="col-xl-3 col-lg-4 col-md-6 alat-card-col fade-in"
         data-search="<?= htmlspecialchars(strtolower($a['nama_alat'] . ' ' . $a['kode_alat'] . ' ' . ($a['barcode'] ?? '') . ' ' . $a['nama_kategori'])) ?>"
         data-kategori="<?= htmlspecialchars($a['nama_kategori']) ?>"
         data-metode="<?= htmlspecialchars($a['metode_pelacakan']) ?>">
        <div class="card alat-card h-100">
            <div class="alat-card-media">
                <?php if ($hasImage): ?>
                    <img src="<?= $imgUrl ?>" alt="<?= htmlspecialchars($a['nama_alat']) ?>" class="alat-card-img">
                <?php else: ?>
                    <div class="alat-card-placeholder">
                        <i class="bi <?= $iconClass ?>"></i>
                    </div>
                <?php endif; ?>
                <span class="alat-badge-kategori"><?= htmlspecialchars($a['nama_kategori']) ?></span>
                <span class="alat-badge-metode"><?= $a['metode_pelacakan'] === 'unit' ? 'Per unit' : 'Massal' ?></span>
            </div>

            <div class="card-body d-flex flex-column">
                <div class="d-flex align-items-start justify-content-between gap-2 mb-1">
                    <h6 class="fw-bold mb-0 text-truncate" title="<?= htmlspecialchars($a['nama_alat']) ?>" style="color:var(--txt-900)">
                        <?= htmlspecialchars($a['nama_alat']) ?>
                    </h6>
                    <?php if ($a['diarsipkan']): ?>
                    <span class="badge text-bg-secondary flex-shrink-0">Diarsipkan</span>
                    <?php endif; ?>
                </div>
                <div class="d-flex align-items-center gap-2 mb-3 flex-wrap">
                    <code><?= htmlspecialchars($a['kode_alat']) ?></code>
                    <small class="text-muted">Prefix: <?= htmlspecialchars($a['prefix_aset']) ?></small>
                    <?php if ($a['barcode']): ?>
                    <small class="text-muted"><i class="bi bi-upc me-1"></i><?= htmlspecialchars($a['barcode']) ?></small>
                    <?php endif; ?>
                </div>

                <?php if (!empty($a['keterangan'])): ?>
                <p class="text-muted small mb-3" style="display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden;">
                    <?= htmlspecialchars($a['keterangan']) ?>
                </p>
                <?php endif; ?>

                <div class="alat-stats-row mt-auto">
                    <div class="alat-stat-box">
                        <span class="alat-stat-lbl">Tersedia</span>
                        <span class="alat-stat-val <?= $a['stok_tersedia'] <= 2 ? 'text-danger' : '' ?>"><?= $a['stok_tersedia'] ?></span>
                    </div>
                    <div class="alat-stat-divider"></div>
                    <div class="alat-stat-box">
                        <span class="alat-stat-lbl">Dipinjam</span>
                        <span class="alat-stat-val"><?= $a['sedang_dipinjam'] ?></span>
                    </div>
                    <div class="alat-stat-divider"></div>
                    <div class="alat-stat-box">
                        <span class="alat-stat-lbl">Total</span>
                        <span class="alat-stat-val"><?= $a['total_aset'] ?></span>
                    </div>
                </div>
            </div>

            <div class="alat-card-footer">
                <?php if ($a['metode_pelacakan'] === 'unit'): ?>
                <a href="unit.php?id_alat=<?= $a['id_alat'] ?>" class="btn btn-sm btn-outline-primary flex-grow-1">
                    <i class="bi bi-upc-scan me-1"></i>Kelola Unit
                </a>
                <?php else: ?>
                <span class="text-muted small flex-grow-1"><i class="bi bi-boxes me-1"></i>Stok massal</span>
                <?php endif; ?>
                <div class="d-flex gap-1">
                    <button class="btn-action btn-edit" onclick="editAlat(<?= htmlspecialchars(json_encode($a), ENT_QUOTES, 'UTF-8') ?>)" title="Edit">
                        <i class="bi bi-pencil"></i>
                    </button>
                    <?php if ($a['diarsipkan']): ?>
                    <button class="btn-action btn-approve" onclick="confirmAction('alat.php?action=restore&id=<?= $a['id_alat'] ?>', 'Pulihkan alat?', 'Alat akan tersedia kembali untuk peminjam.', 'question', 'Pulihkan', '#10b981')" title="Pulihkan">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </button>
                    <?php else: ?>
                    <button class="btn-action btn-view" onclick="confirmAction('alat.php?action=archive&id=<?= $a['id_alat'] ?>', 'Arsipkan alat?', 'Alat tidak akan tampil di katalog peminjam. Riwayat peminjaman dan foto tetap tersimpan.', 'warning', 'Arsipkan', '#6366f1')" title="Arsipkan">
                        <i class="bi bi-archive"></i>
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card slide-up mb-4" id="emptyCardState" style="display:none">
    <div class="card-body">
        <div class="empty-state">
            <i class="bi bi-inbox"></i>
            <h6 class="fw-bold">Tidak ada alat ditemukan</h6>
            <p class="small mb-0">Coba ubah kata kunci pencarian atau filter kategori</p>
        </div>
    </div>
</div>

<!-- TABLE VIEW (Optional Toggle) -->
<div class="card slide-up" id="viewTableContainer" style="display:none">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableAlat">
                <thead>
                    <tr>
                        <th>Gambar</th>
                        <th>Kode Jenis</th>
                        <th>Barcode Pabrik</th>
                        <th>Nama Alat</th>
                        <th>Kategori</th>
                        <th>Tersedia</th>
                        <th>Dipinjam</th>
                        <th>Pelacakan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($alatList as $a):
                        $hasImage = !empty($a['gambar']) && file_exists($uploadDir . '/' . $a['gambar']);
                        $imgUrl = $hasImage ? '../uploads/alat/' . rawurlencode($a['gambar']) : '';
                        $iconClass = getAlatIcon($a['prefix_aset']);
                    ?>
                    <tr>
                        <td>
                            <?php if ($hasImage): ?>
                            <img src="<?= $imgUrl ?>" alt="<?= htmlspecialchars($a['nama_alat']) ?>" style="width:44px;height:44px;object-fit:cover;border-radius:8px;border:1px solid var(--border)">
                            <?php else: ?>
                            <div style="width:44px;height:44px;border-radius:8px;background:var(--surface2);border:1px solid var(--border);display:flex;align-items:center;justify-content:center;color:var(--txt-500)">
                                <i class="bi <?= $iconClass ?>"></i>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td><code><?= htmlspecialchars($a['kode_alat']) ?></code><br><small class="text-muted">Prefix aset: <?= htmlspecialchars($a['prefix_aset']) ?></small></td>
                        <td><?= $a['barcode'] ? '<code>' . htmlspecialchars($a['barcode']) . '</code>' : '<span class="text-muted">-</span>' ?></td>
                        <td class="fw-medium">
                            <?= htmlspecialchars($a['nama_alat']) ?>
                            <?php if ($a['diarsipkan']): ?>
                            <span class="badge text-bg-secondary ms-1">Diarsipkan</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($a['nama_kategori']) ?></td>
                        <td><span class="fw-bold <?= $a['stok_tersedia'] <= 2 ? 'text-danger' : 'text-success' ?>"><?= $a['stok_tersedia'] ?></span></td>
                        <td><span class="text-warning fw-semibold"><?= $a['sedang_dipinjam'] ?></span></td>
                        <td><span class="badge" style="background:var(--surface2);color:var(--txt-700);border:1px solid var(--border)"><?= $a['metode_pelacakan'] === 'unit' ? 'Per unit' : 'Massal' ?></span></td>
                        <td>
                            <div class="d-flex gap-1">
                                <?php if ($a['metode_pelacakan'] === 'unit'): ?>
                                <a href="unit.php?id_alat=<?= $a['id_alat'] ?>" class="btn-action btn-view" title="Kelola Unit">
                                    <i class="bi bi-upc-scan"></i>
                                </a>
                                <?php endif; ?>
                                <button class="btn-action btn-edit" onclick="editAlat(<?= htmlspecialchars(json_encode($a), ENT_QUOTES, 'UTF-8') ?>)" title="Edit">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php if ($a['diarsipkan']): ?>
                                <button class="btn-action btn-approve" onclick="confirmAction('alat.php?action=restore&id=<?= $a['id_alat'] ?>', 'Pulihkan alat?', 'Alat akan tersedia kembali untuk peminjam.', 'question', 'Pulihkan', '#10b981')" title="Pulihkan">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                                <?php else: ?>
                                <button class="btn-action btn-view" onclick="confirmAction('alat.php?action=archive&id=<?= $a['id_alat'] ?>', 'Arsipkan alat?', 'Alat tidak akan tampil di katalog peminjam. Riwayat peminjaman dan foto tetap tersimpan.', 'warning', 'Arsipkan', '#6366f1')" title="Arsipkan">
                                    <i class="bi bi-archive"></i>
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

<!-- Modal -->
<div class="modal fade" id="modalAlat" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalTitle"><i class="bi bi-plus-circle me-2"></i>Tambah Alat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <input type="hidden" name="id_alat" id="id_alat">
                    <input type="hidden" name="hapus_gambar" id="hapus_gambar" value="0">
                    <div class="row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Gambar Alat</label>
                            <div class="d-flex align-items-center gap-3 flex-wrap">
                                <div id="gambarPreviewBox" class="alat-upload-preview">
                                    <i class="bi bi-image text-muted fs-3"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <input type="file" class="form-control" name="gambar" id="gambar" accept="image/jpeg,image/png,image/webp" onchange="previewGambarAlat(this)">
                                    <div class="d-flex align-items-center justify-content-between mt-1">
                                        <small class="text-muted">Format JPG, PNG, atau WEBP (maks. 2 MB)</small>
                                        <button type="button" class="btn btn-sm btn-link text-danger p-0 text-decoration-none" id="btnHapusGambar" style="display:none" onclick="clearGambarPreview()">Hapus gambar</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kode Jenis (internal) <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="kode_alat" id="kode_alat" required placeholder="JENIS-001">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Prefix Kode Aset <span class="text-danger">*</span></label>
                            <select class="form-select" name="prefix_aset" id="prefix_aset" required>
                                <option value="PC">PC - Komputer</option>
                                <option value="RTR">RTR - Router</option>
                                <option value="MON">MON - Monitor</option>
                                <option value="SWT">SWT - Switch</option>
                                <option value="KBD">KBD - Keyboard</option>
                                <option value="PRJ">PRJ - Proyektor</option>
                                <option value="MSE">MSE - Mouse</option>
                                <option value="MTR">MTR - Multimeter</option>
                                <option value="LPT">LPT - Laptop</option>
                                <option value="TLS">TLS - Peralatan</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Barcode Pabrik (EAN/UPC)</label>
                            <div class="input-group">
                                <input type="text" class="form-control" name="barcode" id="barcode" maxlength="30" placeholder="Opsional; sama untuk produk sejenis">
                                <button type="button" class="btn btn-outline-primary" id="btnScanAlatBarcode" onclick="startAlatBarcodeScanner()">
                                    <i class="bi bi-upc-scan me-1"></i>Scan
                                </button>
                            </div>
                            <div id="alatBarcodeReader" class="mt-2" style="display:none"></div>
                            <button type="button" class="btn btn-sm btn-outline-danger mt-2" id="btnStopAlatBarcodeScanner" onclick="stopAlatBarcodeScanner()" style="display:none">
                                <i class="bi bi-stop-circle me-1"></i>Hentikan Kamera
                            </button>
                            <div class="form-text">Barcode pabrik mengenali model, bukan unit aset.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nama Alat <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="nama_alat" id="nama_alat" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kategori <span class="text-danger">*</span></label>
                            <select class="form-select" name="id_kategori" id="id_kategori" required>
                                <option value="">Pilih Kategori</option>
                                <?php foreach ($kategoriList as $k): ?>
                                <option value="<?= $k['id_kategori'] ?>"><?= htmlspecialchars($k['nama_kategori']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Metode Pelacakan</label>
                            <select class="form-select" id="metode_pelacakan" onchange="toggleMetodePelacakan()">
                                <option value="unit">Per unit - aset berlabel unik</option>
                                <option value="jumlah">Massal - stok per kelompok/boks</option>
                            </select>
                            <input type="hidden" name="metode_pelacakan" id="metodePelacakanValue" value="unit">
                            <div id="unitTrackingHelp" class="form-text">Tambahkan jenis alat dahulu, lalu daftarkan setiap unit beserta serial dan lokasi.</div>
                        </div>
                        <div class="col-md-6" id="bulkStockField" style="display:none">
                            <label class="form-label">Jumlah stok massal</label>
                            <input type="number" class="form-control" name="stok" id="stok" min="0" value="0">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Keterangan</label>
                            <textarea class="form-control" name="keterangan" id="keterangan" rows="2"></textarea>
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

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script>
let alatBarcodeScanner = null;
let alatBarcodeScannerStarting = false;
let alatBarcodeScannerRunning = false;
let alatBarcodeScannerStopRequested = false;
let alatBarcodeScanHandled = false;
let dataTableInstance = null;

document.addEventListener('DOMContentLoaded', function() {
    const savedMode = localStorage.getItem('alatViewMode') || 'card';
    setViewMode(savedMode);
    document.getElementById('modalAlat').addEventListener('hidden.bs.modal', stopAlatBarcodeScanner);
});

function setViewMode(mode) {
    const isCard = mode === 'card';
    document.getElementById('viewCardContainer').style.display = isCard ? '' : 'none';
    document.getElementById('cardFilterBar').style.display = isCard ? '' : 'none';
    document.getElementById('viewTableContainer').style.display = isCard ? 'none' : '';
    document.getElementById('emptyCardState').style.display = 'none';

    document.getElementById('btnViewCard').classList.toggle('active', isCard);
    document.getElementById('btnViewTable').classList.toggle('active', !isCard);
    localStorage.setItem('alatViewMode', mode);

    if (!isCard && !dataTableInstance) {
        dataTableInstance = initDataTable('#tableAlat');
    }
    if (isCard) {
        filterAlatCards();
    }
}

function filterAlatCards() {
    const q = document.getElementById('searchAlatCard').value.toLowerCase().trim();
    const kat = document.getElementById('filterKategoriCard').value;
    const met = document.getElementById('filterMetodeCard').value;
    let visible = 0;

    document.querySelectorAll('.alat-card-col').forEach(col => {
        const matchQ = !q || col.dataset.search.includes(q);
        const matchK = !kat || col.dataset.kategori === kat;
        const matchM = !met || col.dataset.metode === met;
        const show = matchQ && matchK && matchM;
        col.style.display = show ? '' : 'none';
        if (show) visible++;
    });

    document.getElementById('alatCardCount').textContent = visible + ' alat';
    document.getElementById('emptyCardState').style.display = visible === 0 ? '' : 'none';
}

function previewGambarAlat(input) {
    const box = document.getElementById('gambarPreviewBox');
    const btnHapus = document.getElementById('btnHapusGambar');
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            box.innerHTML = `<img src="${e.target.result}" alt="Preview">`;
            btnHapus.style.display = '';
            document.getElementById('hapus_gambar').value = '0';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function clearGambarPreview() {
    document.getElementById('gambar').value = '';
    document.getElementById('gambarPreviewBox').innerHTML = '<i class="bi bi-image text-muted fs-3"></i>';
    document.getElementById('btnHapusGambar').style.display = 'none';
    document.getElementById('hapus_gambar').value = '1';
}

async function startAlatBarcodeScanner() {
    if (alatBarcodeScanner || alatBarcodeScannerStarting) return;
    if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        showToast('error', 'Kamera membutuhkan HTTPS atau localhost. Buka aplikasi melalui http://localhost/...');
        return;
    }
    if (typeof Html5Qrcode === 'undefined' || typeof Html5QrcodeSupportedFormats === 'undefined') {
        showToast('error', 'Scanner gagal dimuat. Periksa koneksi internet atau isi barcode secara manual.');
        return;
    }

    const reader = document.getElementById('alatBarcodeReader');
    const scanButton = document.getElementById('btnScanAlatBarcode');
    const stopButton = document.getElementById('btnStopAlatBarcodeScanner');
    alatBarcodeScannerStarting = true;
    alatBarcodeScannerStopRequested = false;
    alatBarcodeScanHandled = false;
    scanButton.disabled = true;
    reader.style.display = '';

    const scanConfig = { fps: 10, qrbox: { width: 250, height: 150 } };
    const onScanSuccess = async code => {
        if (alatBarcodeScanHandled) return;
        alatBarcodeScanHandled = true;
        document.getElementById('barcode').value = code.trim();
        await stopAlatBarcodeScanner();
        document.getElementById('barcode').focus();
        showToast('success', 'Barcode berhasil dipindai. Lengkapi data alat lalu tekan Simpan.');
    };

    try {
        alatBarcodeScanner = new Html5Qrcode('alatBarcodeReader', {
            formatsToSupport: [
                Html5QrcodeSupportedFormats.CODE_128,
                Html5QrcodeSupportedFormats.CODE_39,
                Html5QrcodeSupportedFormats.EAN_13,
                Html5QrcodeSupportedFormats.EAN_8,
                Html5QrcodeSupportedFormats.UPC_A
            ]
        });

        try {
            await alatBarcodeScanner.start({ facingMode: 'environment' }, scanConfig, onScanSuccess, () => {});
        } catch (error) {
            if (!error || !['OverconstrainedError', 'NotFoundError'].includes(error.name)) throw error;
            const cameras = await Html5Qrcode.getCameras();
            if (!cameras.length) throw error;
            await alatBarcodeScanner.start(cameras[0].id, scanConfig, onScanSuccess, () => {});
        }

        alatBarcodeScannerRunning = true;
        stopButton.style.display = '';
        if (alatBarcodeScannerStopRequested) {
            alatBarcodeScannerStarting = false;
            await stopAlatBarcodeScanner();
        }
    } catch (error) {
        console.error('Gagal mengaktifkan scanner barcode alat:', error);
        const errorName = error && typeof error === 'object' ? error.name : '';
        const guidance = {
            NotAllowedError: 'Izin kamera ditolak. Izinkan kamera untuk situs ini dari pengaturan browser.',
            NotFoundError: 'Kamera tidak ditemukan. Sambungkan kamera atau isi barcode secara manual.',
            NotReadableError: 'Kamera sedang digunakan aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.',
            SecurityError: 'Kamera hanya dapat digunakan melalui localhost atau HTTPS.'
        };
        if (alatBarcodeScanner) {
            try { alatBarcodeScanner.clear(); } catch (cleanupError) {}
        }
        alatBarcodeScanner = null;
        alatBarcodeScannerRunning = false;
        alatBarcodeScannerStopRequested = false;
        reader.replaceChildren();
        reader.style.display = 'none';
        stopButton.style.display = 'none';
        showToast('error', guidance[errorName] || 'Kamera gagal diaktifkan. Periksa izin kamera atau isi barcode secara manual.');
    } finally {
        alatBarcodeScannerStarting = false;
        scanButton.disabled = false;
    }
}

async function stopAlatBarcodeScanner() {
    if (alatBarcodeScannerStarting) {
        alatBarcodeScannerStopRequested = true;
        return;
    }
    const scanner = alatBarcodeScanner;
    if (scanner) {
        try {
            if (alatBarcodeScannerRunning) await scanner.stop();
            scanner.clear();
        } catch (error) {
            showToast('error', 'Gagal menghentikan kamera. Tutup modal atau muat ulang halaman.');
            return;
        }
    }
    alatBarcodeScanner = null;
    alatBarcodeScannerRunning = false;
    alatBarcodeScannerStopRequested = false;
    document.getElementById('alatBarcodeReader').replaceChildren();
    document.getElementById('alatBarcodeReader').style.display = 'none';
    document.getElementById('btnStopAlatBarcodeScanner').style.display = 'none';
}

function resetForm() {
    stopAlatBarcodeScanner();
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-plus-circle me-2"></i>Tambah Alat';
    document.getElementById('id_alat').value = '';
    document.getElementById('kode_alat').value = '';
    document.getElementById('prefix_aset').value = 'TLS';
    document.getElementById('barcode').value = '';
    document.getElementById('nama_alat').value = '';
    document.getElementById('id_kategori').value = '';
    document.getElementById('stok').value = '0';
    document.getElementById('metode_pelacakan').value = 'unit';
    document.getElementById('metode_pelacakan').disabled = false;
    document.getElementById('metodePelacakanValue').value = 'unit';
    document.getElementById('keterangan').value = '';
    clearGambarPreview();
    document.getElementById('hapus_gambar').value = '0';
    toggleMetodePelacakan();
}

function editAlat(data) {
    stopAlatBarcodeScanner();
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit Alat';
    document.getElementById('id_alat').value = data.id_alat;
    document.getElementById('kode_alat').value = data.kode_alat;
    document.getElementById('prefix_aset').value = data.prefix_aset;
    document.getElementById('barcode').value = data.barcode || '';
    document.getElementById('nama_alat').value = data.nama_alat;
    document.getElementById('id_kategori').value = data.id_kategori;
    document.getElementById('stok').value = data.stok;
    document.getElementById('metode_pelacakan').value = data.metode_pelacakan;
    document.getElementById('metode_pelacakan').disabled = true;
    document.getElementById('metodePelacakanValue').value = data.metode_pelacakan;
    document.getElementById('keterangan').value = data.keterangan || '';
    document.getElementById('gambar').value = '';
    document.getElementById('hapus_gambar').value = '0';

    const box = document.getElementById('gambarPreviewBox');
    const btnHapus = document.getElementById('btnHapusGambar');
    if (data.gambar) {
        box.innerHTML = `<img src="../uploads/alat/${encodeURIComponent(data.gambar)}" alt="Preview">`;
        btnHapus.style.display = '';
    } else {
        box.innerHTML = '<i class="bi bi-image text-muted fs-3"></i>';
        btnHapus.style.display = 'none';
    }

    toggleMetodePelacakan();
    new bootstrap.Modal(document.getElementById('modalAlat')).show();
}

function toggleMetodePelacakan() {
    const metode = document.getElementById('metode_pelacakan').value;
    document.getElementById('metodePelacakanValue').value = metode;
    document.getElementById('bulkStockField').style.display = metode === 'jumlah' ? '' : 'none';
    document.getElementById('unitTrackingHelp').style.display = metode === 'unit' ? '' : 'none';
}

<?php if ($editData): ?>
document.addEventListener('DOMContentLoaded', () => editAlat(<?= json_encode($editData) ?>));
<?php endif; ?>
</script>

<?php include 'includes/footer.php'; ?>
