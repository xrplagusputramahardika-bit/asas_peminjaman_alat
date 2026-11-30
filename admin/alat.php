<?php $pageTitle = 'Data Alat';

// Handle actions
if (isset($_GET['action'])) {
    require_once __DIR__ . '/../config/database.php';
    requirePetugas();
    
    if ($_GET['action'] === 'delete' && isset($_GET['id'])) {
        try {
            $stmt = $pdo->prepare("DELETE FROM alat WHERE id_alat = ?");
            $stmt->execute([$_GET['id']]);
            setFlash('success', 'Alat berhasil dihapus!');
        } catch (PDOException $e) {
            setFlash('error', 'Gagal menghapus: data masih digunakan di tabel lain.');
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

        if ($id) {
            $stmt = $pdo->prepare('SELECT metode_pelacakan, prefix_aset FROM alat WHERE id_alat = ?');
            $stmt->execute([$id]);
            $existing = $stmt->fetch();
            if (!$existing) {
                throw new RuntimeException('Jenis alat tidak ditemukan.');
            }
            if ($existing['metode_pelacakan'] !== $metode_pelacakan) {
                throw new InvalidArgumentException('Metode pelacakan tidak dapat diubah setelah jenis alat dibuat.');
            }
            if ($existing['prefix_aset'] !== $prefix_aset) {
                $stmt = $pdo->prepare('SELECT COUNT(*) FROM alat_unit WHERE id_alat = ?');
                $stmt->execute([$id]);
                if ((int)$stmt->fetchColumn() > 0) {
                    throw new InvalidArgumentException('Prefix tidak dapat diubah setelah unit aset dibuat.');
                }
            }
            $stmt = $pdo->prepare("UPDATE alat SET id_kategori=?, kode_alat=?, barcode=?, nama_alat=?, prefix_aset=?, stok=IF(metode_pelacakan='jumlah', ?, stok), keterangan=? WHERE id_alat=?");
            $stmt->execute([$id_kategori, $kode_alat, $barcode, $nama_alat, $prefix_aset, $stok, $keterangan, $id]);
            setFlash('success', 'Alat berhasil diupdate!');
        } else {
            $stmt = $pdo->prepare("INSERT INTO alat (id_kategori, kode_alat, prefix_aset, barcode, metode_pelacakan, nama_alat, stok, kondisi, keterangan) VALUES (?,?,?,?,?,?,?,?,?)");
            $stmt->execute([$id_kategori, $kode_alat, $prefix_aset, $barcode, $metode_pelacakan, $nama_alat, $metode_pelacakan === 'jumlah' ? $stok : 0, 'baik', $keterangan]);
            setFlash('success', $metode_pelacakan === 'unit'
                ? 'Jenis alat berhasil ditambahkan. Tambahkan unit fisiknya melalui Kelola Unit.'
                : 'Alat massal berhasil ditambahkan!');
        }
    } catch (PDOException $e) {
        error_log('Gagal menyimpan jenis alat: ' . $e->getMessage());
        setFlash('error', $e->getCode() === '23000'
            ? 'Kode jenis alat tersebut sudah digunakan.'
            : 'Gagal menyimpan alat. Periksa kembali data dan koneksi database.');
    } catch (InvalidArgumentException | RuntimeException $e) {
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
?>

<div class="d-flex align-items-center justify-content-between mb-4">
    <div>
        <p class="text-muted mb-0">Kelola data alat yang tersedia untuk dipinjam</p>
    </div>
    <div class="d-flex gap-2">
        <a href="barcode.php" class="btn btn-outline-primary">
            <i class="bi bi-qr-code me-1"></i>Cetak QR Unit
        </a>
        <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalAlat" onclick="resetForm()">
            <i class="bi bi-plus-lg me-2"></i>Tambah Alat
        </button>
    </div>
</div>

<div class="card slide-up">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table" id="tableAlat">
                <thead>
                    <tr>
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
                    <?php foreach ($alatList as $a): ?>
                    <tr>
                        <td><code><?= htmlspecialchars($a['kode_alat']) ?></code><br><small class="text-muted">Prefix aset: <?= htmlspecialchars($a['prefix_aset']) ?></small></td>
                        <td><?= $a['barcode'] ? '<code>' . htmlspecialchars($a['barcode']) . '</code>' : '<span class="text-muted">-</span>' ?></td>
                        <td class="fw-medium"><?= htmlspecialchars($a['nama_alat']) ?></td>
                        <td><?= htmlspecialchars($a['nama_kategori']) ?></td>
                        <td><span class="fw-bold <?= $a['stok_tersedia'] <= 2 ? 'text-danger' : 'text-success' ?>"><?= $a['stok_tersedia'] ?></span></td>
                        <td><span class="text-warning fw-semibold"><?= $a['sedang_dipinjam'] ?></span></td>
                        <td><span class="badge bg-primary-subtle text-primary"><?= $a['metode_pelacakan'] === 'unit' ? 'Per unit' : 'Massal' ?></span></td>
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
                                <button class="btn-action btn-delete" onclick="confirmDelete('alat.php?action=delete&id=<?= $a['id_alat'] ?>', '<?= addslashes($a['nama_alat']) ?>')" title="Hapus">
                                    <i class="bi bi-trash"></i>
                                </button>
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
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="id_alat" id="id_alat">
                    <div class="row g-3">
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
                        <div class="col-md-12">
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

document.addEventListener('DOMContentLoaded', function() {
    initDataTable('#tableAlat');
    document.getElementById('modalAlat').addEventListener('hidden.bs.modal', stopAlatBarcodeScanner);
});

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
            try {
                alatBarcodeScanner.clear();
            } catch (cleanupError) {
                console.error('Gagal membersihkan scanner barcode alat:', cleanupError);
            }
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
            console.error('Gagal menghentikan scanner barcode alat:', error);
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
    toggleMetodePelacakan();
}

function editAlat(data) {
    stopAlatBarcodeScanner();
    document.getElementById('modalTitle').innerHTML = '<i class="bi bi-pencil me-2"></i>Edit Alat';
    document.getElementById('id_alat').value = data.id_alat;
    document.getElementById('kode_alat').value = data.kode_alat;
    document.getElementById('prefix_aset').value = data.prefix_aset;
    document.getElementById('barcode').value = data.barcode;
    document.getElementById('nama_alat').value = data.nama_alat;
    document.getElementById('id_kategori').value = data.id_kategori;
    document.getElementById('stok').value = data.stok;
    document.getElementById('metode_pelacakan').value = data.metode_pelacakan;
    document.getElementById('metode_pelacakan').disabled = true;
    document.getElementById('metodePelacakanValue').value = data.metode_pelacakan;
    document.getElementById('keterangan').value = data.keterangan || '';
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
