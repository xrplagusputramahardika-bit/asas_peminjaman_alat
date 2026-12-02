<?php
require_once __DIR__ . '/config/database.php';
requireBorrower();

$activeQuantityStmt = $pdo->prepare("
    SELECT COALESCE(SUM(jumlah), 0)
    FROM peminjaman
    WHERE id_user = ? AND status IN ('menunggu', 'disetujui')
");
$activeQuantityStmt->execute([$_SESSION['user_id']]);
$activeQuantity = (int)$activeQuantityStmt->fetchColumn();
$remainingQuota = max(0, 3 - $activeQuantity);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idAlat = filter_input(INPUT_POST, 'id_alat', FILTER_VALIDATE_INT);
    $jumlah = filter_input(INPUT_POST, 'jumlah', FILTER_VALIDATE_INT);
    $tglPinjam = trim($_POST['tgl_pinjam'] ?? '');
    $tglKembali = trim($_POST['tgl_kembali'] ?? '');
    $today = date('Y-m-d');
    $validPinjam = DateTime::createFromFormat('!Y-m-d', $tglPinjam);
    $validKembali = DateTime::createFromFormat('!Y-m-d', $tglKembali);

    try {
        if (!$idAlat || !$jumlah || $jumlah < 1) {
            throw new InvalidArgumentException('Pilih barang dan jumlah yang valid.');
        }
        if ($jumlah > $remainingQuota) {
            throw new InvalidArgumentException('Batas pinjaman aktif 3 unit. Kuota Anda yang tersisa: ' . $remainingQuota . ' unit.');
        }
        if (!$validPinjam || $validPinjam->format('Y-m-d') !== $tglPinjam || $tglPinjam < $today) {
            throw new InvalidArgumentException('Tanggal pinjam harus hari ini atau setelahnya.');
        }
        if (!$validKembali || $validKembali->format('Y-m-d') !== $tglKembali || $tglKembali < $tglPinjam) {
            throw new InvalidArgumentException('Tanggal kembali harus sama atau setelah tanggal pinjam.');
        }

        $checkItem = $pdo->prepare('SELECT stok_tersedia FROM v_inventaris_alat WHERE id_alat = ? AND diarsipkan = 0');
        $checkItem->execute([$idAlat]);
        $stokTersedia = $checkItem->fetchColumn();
        if ($stokTersedia === false || $jumlah > (int)$stokTersedia) {
            throw new InvalidArgumentException('Jumlah melebihi stok barang yang tersedia.');
        }

        $stmt = $pdo->prepare('CALL sp_ajukan_peminjaman(?, ?, ?, ?, ?)');
        $stmt->execute([$_SESSION['user_id'], $idAlat, $jumlah, $tglPinjam, $tglKembali]);
        $stmt->fetch();
        $stmt->closeCursor();
        setFlash('success', 'Pengajuan peminjaman berhasil dikirim dan menunggu persetujuan petugas.');
    } catch (InvalidArgumentException $e) {
        setFlash('error', $e->getMessage());
    } catch (PDOException $e) {
        setFlash('error', 'Pengajuan gagal: ' . $e->getMessage());
    }

    header('Location: peminjam.php#aktivitas');
    exit;
}

$barang = $pdo->query("
    SELECT v.id_alat, v.kode_alat, v.nama_alat, v.nama_kategori, v.kondisi,
        v.stok_tersedia, a.gambar
    FROM v_inventaris_alat v
    JOIN alat a ON a.id_alat = v.id_alat
    WHERE v.diarsipkan = 0
    ORDER BY v.nama_alat
")->fetchAll();

$stmt = $pdo->prepare("
    SELECT p.id_peminjaman, p.jumlah, p.tgl_pengajuan, p.tgl_pinjam,
        p.tgl_kembali_rencana, p.status, p.catatan, a.kode_alat, a.nama_alat,
        pg.tgl_kembali, pg.kondisi_kembali, pg.hari_terlambat, pg.denda
    FROM peminjaman p
    JOIN alat a ON a.id_alat = p.id_alat
    LEFT JOIN pengembalian pg ON pg.id_peminjaman = p.id_peminjaman
    WHERE p.id_user = ?
    ORDER BY p.tgl_pengajuan DESC, p.id_peminjaman DESC
");
$stmt->execute([$_SESSION['user_id']]);
$aktivitas = $stmt->fetchAll();
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Peminjam — Sistem Peminjaman Alat</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: Inter, sans-serif; background: #f4f6fb; color: #172033; }
        .topbar { background: #fff; border-bottom: 1px solid #e8ebf2; }
        .brand-icon { width: 42px; height: 42px; display: grid; place-items: center; border-radius: 12px; color: #fff; background: linear-gradient(135deg,#4f46e5,#818cf8); font-size: 1.25rem; }
        .hero { background: linear-gradient(120deg,#1e1b4b,#4f46e5); color: #fff; border-radius: 20px; }
        .hero p { color: #dfe1ff; }
        .card { border: 1px solid #e9ecf3; border-radius: 16px; box-shadow: 0 8px 24px rgba(29,39,73,.04); }
        .card-header { background: #fff; border-bottom: 1px solid #eef0f5; border-radius: 16px 16px 0 0 !important; }
        .section-icon { width: 38px; height: 38px; display: grid; place-items: center; border-radius: 11px; background: #eef0ff; color: #4f46e5; }
        .table > :not(caption) > * > * { padding: .85rem .75rem; vertical-align: middle; }
        .status { display: inline-block; padding: .35rem .65rem; border-radius: 20px; font-size: .78rem; font-weight: 700; background: #f1f5f9; color: #475569; }
        .status-menunggu { background: #fff7db; color: #9a6700; }
        .status-disetujui { background: #dcfce7; color: #166534; }
        .status-ditolak { background: #fee2e2; color: #b91c1c; }
        .status-dikembalikan { background: #e0e7ff; color: #3730a3; }
        .equipment-thumbnail { width: 64px; height: 54px; object-fit: cover; border-radius: 9px; border: 1px solid #e9ecf3; }
        .equipment-placeholder { width: 64px; height: 54px; display: grid; place-items: center; border-radius: 9px; background: #eef0ff; color: #4f46e5; font-size: 1.25rem; }
        .equipment-card { overflow: hidden; transition: transform .18s ease, box-shadow .18s ease; }
        .equipment-card:hover { transform: translateY(-3px); box-shadow: 0 14px 30px rgba(29,39,73,.1); }
        .equipment-card-media { height: 190px; position: relative; display: grid; place-items: center; overflow: hidden; background: #f1f3fa; }
        .equipment-card-image { width: 100%; height: 100%; object-fit: contain; padding: 12px; }
        .equipment-card-placeholder { color: #818cf8; font-size: 2.5rem; }
        @media (max-width: 576px) { .hero { border-radius: 14px; } }
    </style>
</head>
<body>
<nav class="topbar py-3">
    <div class="container d-flex align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-2">
            <div class="brand-icon"><i class="bi bi-tools"></i></div>
            <div>
                <div class="fw-bold">PinjamAlat</div>
                <small class="text-secondary">Portal Peminjam</small>
            </div>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="d-none d-sm-inline text-secondary">Halo, <strong class="text-dark"><?= htmlspecialchars($_SESSION['nama']) ?></strong></span>
            <a class="btn btn-outline-secondary btn-sm" href="logout.php"><i class="bi bi-box-arrow-right me-1"></i>Keluar</a>
        </div>
    </div>
</nav>

<main class="container py-4 py-lg-5">
    <section class="hero p-4 p-lg-5 mb-4">
        <div class="row align-items-center g-3">
            <div class="col-lg-8">
                <span class="badge rounded-pill text-bg-light mb-3"><i class="bi bi-person-check me-1"></i>Akun Peminjam</span>
                <h1 class="h2 fw-bold mb-2">Selamat datang, <?= htmlspecialchars($_SESSION['nama']) ?>!</h1>
                <p class="mb-0">Lihat ketersediaan barang, ajukan peminjaman, dan pantau aktivitas peminjaman Anda.</p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <a class="btn btn-light fw-semibold" href="#katalog"><i class="bi bi-box-seam me-2"></i>Lihat Katalog Barang</a>
            </div>
        </div>
    </section>

    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] === 'success' ? 'success' : 'danger' ?> alert-dismissible fade show" role="alert">
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
    </div>
    <?php endif; ?>

    <section class="card mb-4" id="katalog">
        <div class="card-header p-3 p-md-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-3">
                <div class="section-icon"><i class="bi bi-box-seam"></i></div>
                <div>
                    <h2 class="h5 fw-bold mb-1">Katalog Barang</h2>
                    <div class="small text-secondary">Barang dan jumlah stok yang tersedia untuk dipinjam</div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="btn-group btn-group-sm" role="group" aria-label="Mode tampilan katalog">
                    <button type="button" class="btn btn-outline-primary active" id="btnKatalogCard" aria-pressed="true" onclick="setKatalogView('card')">
                        <i class="bi bi-grid-fill me-1"></i>Card
                    </button>
                    <button type="button" class="btn btn-outline-primary" id="btnKatalogTable" aria-pressed="false" onclick="setKatalogView('table')">
                        <i class="bi bi-list-ul me-1"></i>Tabel
                    </button>
                </div>
                <span class="badge rounded-pill text-bg-primary"><?= count($barang) ?> jenis barang</span>
            </div>
        </div>
        <div class="card-body p-3 p-md-4" id="katalogCardView">
            <div class="row g-3">
                <?php foreach ($barang as $item): ?>
                <?php
                $imageFile = basename((string)($item['gambar'] ?? ''));
                $hasImage = $imageFile !== '' && is_file(__DIR__ . '/uploads/alat/' . $imageFile);
                ?>
                <div class="col-sm-6 col-lg-4 col-xl-3">
                    <article class="card equipment-card h-100">
                        <div class="equipment-card-media">
                            <?php if ($hasImage): ?>
                            <img src="uploads/alat/<?= rawurlencode($imageFile) ?>" alt="<?= htmlspecialchars($item['nama_alat']) ?>" class="equipment-card-image" loading="lazy">
                            <?php else: ?>
                            <i class="bi bi-image equipment-card-placeholder" aria-hidden="true"></i>
                            <?php endif; ?>
                            <span class="badge <?= (int)$item['stok_tersedia'] > 0 ? 'text-bg-success' : 'text-bg-secondary' ?> position-absolute top-0 end-0 m-2">
                                <?= (int)$item['stok_tersedia'] ?> unit tersedia
                            </span>
                        </div>
                        <div class="card-body d-flex flex-column">
                            <div class="small text-primary fw-semibold mb-1"><?= htmlspecialchars($item['nama_kategori']) ?></div>
                            <h3 class="h6 fw-bold mb-1"><?= htmlspecialchars($item['nama_alat']) ?></h3>
                            <div class="small text-secondary mb-3"><?= htmlspecialchars($item['kode_alat']) ?></div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mt-auto">
                                <span class="badge text-bg-light border"><?= htmlspecialchars(ucfirst($item['kondisi'])) ?></span>
                                <button type="button" class="btn btn-sm btn-primary" onclick="pilihBarang(<?= (int)$item['id_alat'] ?>)" <?= (int)$item['stok_tersedia'] < 1 || $remainingQuota < 1 ? 'disabled' : '' ?>>
                                    <i class="bi bi-send me-1"></i>Pilih
                                </button>
                            </div>
                        </div>
                    </article>
                </div>
                <?php endforeach; ?>
                <?php if (!$barang): ?>
                <div class="col-12 text-center text-secondary py-4">Belum ada barang di katalog.</div>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body p-3 p-md-4" id="katalogTableView" style="display:none">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr><th>Foto</th><th>Barang</th><th>Kategori</th><th>Kondisi</th><th>Stok Tersedia</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($barang as $item): ?>
                        <?php
                        $imageFile = basename((string)($item['gambar'] ?? ''));
                        $hasImage = $imageFile !== '' && is_file(__DIR__ . '/uploads/alat/' . $imageFile);
                        ?>
                        <tr>
                            <td>
                                <?php if ($hasImage): ?>
                                <img src="uploads/alat/<?= rawurlencode($imageFile) ?>" alt="<?= htmlspecialchars($item['nama_alat']) ?>" class="equipment-thumbnail">
                                <?php else: ?>
                                <div class="equipment-placeholder"><i class="bi bi-image"></i></div>
                                <?php endif; ?>
                            </td>
                            <td><div class="fw-semibold"><?= htmlspecialchars($item['nama_alat']) ?></div><small class="text-secondary"><?= htmlspecialchars($item['kode_alat']) ?></small></td>
                            <td><?= htmlspecialchars($item['nama_kategori']) ?></td>
                            <td><?= htmlspecialchars(ucfirst($item['kondisi'])) ?></td>
                            <td><span class="badge <?= (int)$item['stok_tersedia'] > 0 ? 'text-bg-success' : 'text-bg-secondary' ?>"><?= (int)$item['stok_tersedia'] ?> unit</span></td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$barang): ?>
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada barang di katalog.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="card mb-4" id="ajukan">
        <div class="card-header p-3 p-md-4 d-flex align-items-center gap-3">
            <div class="section-icon"><i class="bi bi-send"></i></div>
            <div>
                <h2 class="h5 fw-bold mb-1">Ajukan Peminjaman</h2>
                <div class="small text-secondary">Pengajuan akan menunggu persetujuan petugas.</div>
            </div>
        </div>
        <div class="card-body p-3 p-md-4">
            <form method="POST" class="row g-3">
                <div class="col-md-5">
                    <label class="form-label fw-semibold" for="id_alat">Barang</label>
                    <select class="form-select" name="id_alat" id="id_alat" required>
                        <option value="">Pilih barang</option>
                        <?php foreach ($barang as $item): ?>
                        <option value="<?= (int)$item['id_alat'] ?>" data-stok="<?= (int)$item['stok_tersedia'] ?>" <?= (int)$item['stok_tersedia'] < 1 || $remainingQuota < 1 ? 'disabled' : '' ?>>
                            <?= htmlspecialchars($item['nama_alat']) ?> — tersedia <?= (int)$item['stok_tersedia'] ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold" for="jumlah">Jumlah</label>
                    <input class="form-control" type="number" name="jumlah" id="jumlah" min="1" max="<?= max(1, min(3, $remainingQuota)) ?>" value="1" required>
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-semibold" for="tgl_pinjam">Tanggal pinjam</label>
                    <input class="form-control" type="date" name="tgl_pinjam" id="tgl_pinjam" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="tgl_kembali">Rencana kembali</label>
                    <input class="form-control" type="date" name="tgl_kembali" id="tgl_kembali" min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>" required>
                </div>
                <div class="col-12">
                    <button class="btn btn-primary" type="submit" <?= !$barang || $remainingQuota < 1 ? 'disabled' : '' ?>><i class="bi bi-send me-2"></i>Kirim Pengajuan</button>
                    <small class="text-secondary ms-2">Kuota aktif: <?= $activeQuantity ?>/3 unit digunakan, tersisa <?= $remainingQuota ?> unit.</small>
                </div>
            </form>
        </div>
    </section>

    <section class="card" id="aktivitas">
        <div class="card-header p-3 p-md-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div class="d-flex align-items-center gap-3">
                <div class="section-icon"><i class="bi bi-clock-history"></i></div>
                <div>
                    <h2 class="h5 fw-bold mb-1">Aktivitas Peminjaman Saya</h2>
                    <div class="small text-secondary">Riwayat pengajuan, persetujuan, dan pengembalian milik Anda</div>
                </div>
            </div>
            <span class="badge rounded-pill text-bg-primary"><?= count($aktivitas) ?> aktivitas</span>
        </div>
        <div class="card-body p-3 p-md-4">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr><th>Barang</th><th>Tanggal</th><th>Jumlah</th><th>Status</th><th>Catatan / Pengembalian</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($aktivitas as $row): ?>
                        <tr>
                            <td><div class="fw-semibold"><?= htmlspecialchars($row['nama_alat']) ?></div><small class="text-secondary">#<?= (int)$row['id_peminjaman'] ?> · <?= htmlspecialchars($row['kode_alat']) ?></small></td>
                            <td><div>Pinjam: <?= formatTanggal($row['tgl_pinjam']) ?></div><small class="text-secondary">Kembali: <?= formatTanggal($row['tgl_kembali_rencana']) ?></small></td>
                            <td><?= (int)$row['jumlah'] ?> unit</td>
                            <td><span class="status status-<?= htmlspecialchars($row['status']) ?>"><?= htmlspecialchars(ucfirst($row['status'])) ?></span></td>
                            <td>
                                <?php if ($row['tgl_kembali']): ?>
                                <div>Dikembalikan: <?= formatTanggal($row['tgl_kembali']) ?></div>
                                <small class="text-secondary">Denda: <?= formatRupiah($row['denda']) ?></small>
                                <?php elseif ($row['catatan']): ?>
                                <small class="text-secondary"><?= htmlspecialchars($row['catatan']) ?></small>
                                <?php else: ?>
                                <small class="text-secondary"><?= htmlspecialchars($row['tgl_pengajuan']) ?></small>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (!$aktivitas): ?>
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada aktivitas peminjaman.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const alatSelect = document.getElementById('id_alat');
const jumlahInput = document.getElementById('jumlah');
const remainingQuota = <?= (int)$remainingQuota ?>;
alatSelect.addEventListener('change', function() {
    const option = this.options[this.selectedIndex];
    const stock = Number(option.dataset.stok || 1);
    const limit = Math.min(stock, remainingQuota);
    jumlahInput.max = Math.max(1, limit);
    if (Number(jumlahInput.value) > limit) jumlahInput.value = limit || 1;
});

function setKatalogView(view) {
    const showCards = view === 'card';
    document.getElementById('katalogCardView').style.display = showCards ? '' : 'none';
    document.getElementById('katalogTableView').style.display = showCards ? 'none' : '';
    document.getElementById('btnKatalogCard').classList.toggle('active', showCards);
    document.getElementById('btnKatalogTable').classList.toggle('active', !showCards);
    document.getElementById('btnKatalogCard').setAttribute('aria-pressed', String(showCards));
    document.getElementById('btnKatalogTable').setAttribute('aria-pressed', String(!showCards));
}

function pilihBarang(idAlat) {
    alatSelect.value = String(idAlat);
    alatSelect.dispatchEvent(new Event('change'));
    document.getElementById('ajukan').scrollIntoView({ behavior: 'smooth', block: 'start' });
}

document.getElementById('tgl_pinjam').addEventListener('change', function() {
    const kembali = document.getElementById('tgl_kembali');
    kembali.min = this.value;
    if (kembali.value < this.value) kembali.value = this.value;
});
</script>
</body>
</html>
