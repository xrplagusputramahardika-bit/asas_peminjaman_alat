<?php
$pageTitle = 'Cetak Label QR Aset';
include 'includes/header.php';

$filterAlat = (int)($_GET['alat'] ?? 0);
$filterUnit = (int)($_GET['unit'] ?? 0);
$stmt = $pdo->prepare("
    SELECT u.id_unit, u.kode_aset, u.nomor_seri, u.lokasi, u.kelompok, u.status,
        a.nama_alat, a.kode_alat, k.nama_kategori
    FROM alat_unit u
    JOIN alat a ON a.id_alat = u.id_alat
    JOIN kategori k ON k.id_kategori = a.id_kategori
    WHERE u.status <> 'dihapus' AND (? = 0 OR u.id_alat = ?) AND (? = 0 OR u.id_unit = ?)
    ORDER BY a.nama_alat, u.nomor_urut
");
$stmt->execute([$filterAlat, $filterAlat, $filterUnit, $filterUnit]);
$units = $stmt->fetchAll();
?>

<div class="d-flex align-items-center justify-content-between mb-4 flex-wrap gap-3">
    <div>
        <p class="text-muted mb-0">Label QR berisi kode aset unit, bukan barcode pabrik.</p>
        <small class="text-muted">Cetak pada ukuran label 50 x 25 mm; kode aset tetap terbaca tanpa kamera.</small>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary" type="button" onclick="toggleAllUnits()"><i class="bi bi-check-all me-1"></i>Pilih Semua</button>
        <button class="btn btn-primary-custom" type="button" onclick="printSelectedUnits()"><i class="bi bi-printer me-1"></i>Cetak Label Terpilih</button>
    </div>
</div>

<?php if (!$units): ?>
<div class="card"><div class="card-body text-center py-5 text-muted">
    <i class="bi bi-qr-code fs-1 d-block mb-2"></i>Belum ada unit aset yang dapat dicetak.
</div></div>
<?php else: ?>
<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0">Unit Aset</h6>
                <div class="d-flex align-items-center gap-2">
                    <input type="search" class="form-control form-control-sm" style="width:180px" placeholder="Cari kode/nama..." oninput="filterLabelRows(this.value)">
                    <span class="badge bg-primary-subtle text-primary" id="selectedCount">0 dipilih</span>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table mb-0" id="tableBarcode">
                        <thead><tr><th></th><th>Kode Aset</th><th>Nama Alat</th><th>Lokasi</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($units as $unit): ?>
                            <tr>
                                <td><input class="form-check-input unit-check" type="checkbox" value="<?= (int)$unit['id_unit'] ?>" onchange="updateSelectedCount()"></td>
                                <td><code><?= htmlspecialchars($unit['kode_aset']) ?></code></td>
                                <td><?= htmlspecialchars($unit['nama_alat']) ?></td>
                                <td><?= htmlspecialchars($unit['lokasi'] ?: '-') ?></td>
                                <td><?= htmlspecialchars(ucfirst($unit['status'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header"><h6 class="mb-0">Preview Label</h6></div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <div class="border rounded-3 p-3 d-flex align-items-center gap-3" style="width:300px;min-height:145px" id="qrPreview">
                    <div class="text-muted small">Pilih unit untuk melihat label.</div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.3/build/qrcode.min.js"></script>
<script>
const unitLabels = <?= json_encode($units, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const directSelectedUnit = <?= $filterUnit ?>;

function escapeLabelText(value) {
    return String(value || '').replace(/[&<>"']/g, character => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'
    })[character]);
}

function updateSelectedCount() {
    const checked = Array.from(document.querySelectorAll('.unit-check:checked'));
    document.getElementById('selectedCount').textContent = checked.length + ' dipilih';
    const unit = unitLabels.find(item => String(item.id_unit) === String(checked.length ? checked[checked.length - 1].value : ''));
    if (!unit) return;
    const preview = document.getElementById('qrPreview');
    preview.innerHTML = '<canvas id="qrPreviewCanvas" width="100" height="100"></canvas><div><div class="fw-bold">' + escapeLabelText(unit.kode_aset) + '</div><div class="small">' + escapeLabelText(unit.nama_alat) + '</div><div class="text-muted small">' + escapeLabelText(unit.lokasi || '') + '</div></div>';
    if (typeof QRCode === 'undefined') {
        preview.querySelector('canvas').remove();
        preview.insertAdjacentHTML('afterbegin', '<div class="text-danger small">Library QR tidak termuat.</div>');
        return;
    }
    QRCode.toCanvas(document.getElementById('qrPreviewCanvas'), unit.kode_aset, { width: 100, margin: 1 });
}

function toggleAllUnits() {
    const checkboxes = Array.from(document.querySelectorAll('.unit-check'));
    const checkAll = checkboxes.some(checkbox => !checkbox.checked);
    checkboxes.forEach(checkbox => { checkbox.checked = checkAll; });
    updateSelectedCount();
}

function filterLabelRows(query) {
    const normalized = query.trim().toLowerCase();
    document.querySelectorAll('#tableBarcode tbody tr').forEach(row => {
        row.style.display = row.textContent.toLowerCase().includes(normalized) ? '' : 'none';
    });
}

async function printSelectedUnits() {
    const selectedIds = new Set(Array.from(document.querySelectorAll('.unit-check:checked'), checkbox => checkbox.value));
    if (!selectedIds.size) {
        showToast('error', 'Pilih setidaknya satu unit untuk dicetak.');
        return;
    }
    if (typeof QRCode === 'undefined') {
        showToast('error', 'Library QR tidak dapat dimuat. Periksa koneksi internet lalu coba lagi.');
        return;
    }
    const win = window.open('', '_blank', 'width=900,height=700');
    if (!win) {
        showToast('error', 'Jendela cetak diblokir browser. Izinkan pop-up lalu coba lagi.');
        return;
    }
    const selected = unitLabels.filter(unit => selectedIds.has(String(unit.id_unit)));
    let qrImages;
    try {
        qrImages = await Promise.all(selected.map(unit => QRCode.toDataURL(unit.kode_aset, { width: 180, margin: 1 })));
    } catch (error) {
        win.close();
        console.error('Gagal membuat QR label:', error);
        showToast('error', 'QR gagal dibuat. Periksa data unit lalu coba lagi.');
        return;
    }
    const labels = selected.map((unit, index) => `
        <article class="label">
            <div class="institution">SMK PGRI 2 PONOROGO</div>
            <img src="${qrImages[index]}" alt="QR ${escapeLabelText(unit.kode_aset)}">
            <div class="label-info">
                <strong>${escapeLabelText(unit.kode_aset)}</strong>
                <span>${escapeLabelText(unit.nama_alat)}</span>
                <small>${escapeLabelText(unit.lokasi || '')}${unit.kelompok ? ' / ' + escapeLabelText(unit.kelompok) : ''}</small>
            </div>
            <div class="color-strip" style="background:${({PC:'#2563eb',MON:'#2563eb',LPT:'#2563eb',RTR:'#16a34a',SWT:'#16a34a',MTR:'#f97316',TLS:'#f97316'})[unit.kode_aset.split('-')[0]] || '#64748b'}"></div>
        </article>`).join('');
    win.document.write(`<!doctype html><html lang="id"><head><meta charset="utf-8"><title>Label QR Aset</title>
        <style>
            *{box-sizing:border-box}body{font-family:Arial,sans-serif;margin:0;padding:12mm;color:#111}
            .toolbar{text-align:center;margin-bottom:12mm}.toolbar button{padding:10px 24px;font-size:15px}
            .labels{display:grid;grid-template-columns:repeat(2,50mm);gap:4mm;align-content:start}
            .label{position:relative;width:50mm;height:25mm;border:1px solid #bbb;padding:2mm;display:flex;align-items:center;gap:2mm;overflow:hidden;break-inside:avoid}
            .institution{position:absolute;top:1mm;left:2mm;font-size:5pt;font-weight:bold}
            .label img{width:17mm;height:17mm;margin-top:3mm}
            .label-info{display:flex;flex-direction:column;gap:1mm;max-width:27mm;margin-top:3mm}
            .label-info strong{font-size:11pt}.label-info span{font-size:7pt;line-height:1.15}.label-info small{font-size:6pt;color:#555}
            .color-strip{position:absolute;left:0;bottom:0;height:1.5mm;width:100%;background:#2563eb}
            @media print{body{padding:0}.toolbar{display:none}.labels{gap:2mm}}
        </style></head><body><div class="toolbar"><button onclick="window.print()">Cetak Label</button></div><main class="labels">${labels}</main></body></html>`);
    win.document.close();
}

document.addEventListener('DOMContentLoaded', function() {
    const initial = directSelectedUnit
        ? document.querySelector('.unit-check[value="' + directSelectedUnit + '"]')
        : document.querySelector('.unit-check');
    if (initial) {
        initial.checked = true;
        updateSelectedCount();
    }
});
</script>

<?php include 'includes/footer.php'; ?>
