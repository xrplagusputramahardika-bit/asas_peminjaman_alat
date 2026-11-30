<?php $pageTitle = 'Scanner Barcode'; include 'includes/header.php'; ?>

<div class="row g-4">
    <div class="col-lg-5">
        <div class="card slide-up">
            <div class="card-header">
                <h6 class="mb-0"><i class="bi bi-upc-scan me-2 text-primary"></i>Scan Barcode / QR Code</h6>
            </div>
            <div class="card-body">
                <div class="scanner-container">
                    <div class="scanner-box" id="scannerBox">
                        <div id="scannerReader" style="display:none"></div>
                        <div id="scannerPlaceholder">
                            <i class="bi bi-upc-scan d-block"></i>
                            <h6 class="fw-bold mb-2">Scanner Barcode</h6>
                            <p class="text-muted small mb-3">Klik tombol di bawah untuk mengaktifkan kamera atau masukkan kode manual</p>
                            <button class="btn btn-primary-custom" onclick="startScanner()" id="btnStartScan">
                                <i class="bi bi-camera me-2"></i>Aktifkan Kamera
                            </button>
                        </div>
                    </div>
                    <div class="mt-3">
                        <div class="input-group">
                            <span class="input-group-text bg-transparent"><i class="bi bi-search"></i></span>
                            <input type="text" class="form-control" id="manualBarcode" placeholder="Masukkan kode barcode manual..." onkeypress="if(event.key==='Enter')scanManual()">
                            <button class="btn btn-primary-custom" onclick="scanManual()">Cari</button>
                        </div>
                    </div>
                    <div class="mt-2 text-center">
                        <button class="btn btn-sm btn-outline-danger" onclick="stopScanner()" id="btnStopScan" style="display:none">
                            <i class="bi bi-stop-circle me-1"></i>Hentikan Kamera
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <div class="col-lg-7">
        <div class="card slide-up" id="resultCard" style="display:none">
            <div class="card-header d-flex align-items-center justify-content-between">
                <h6 class="mb-0"><i class="bi bi-info-circle me-2 text-primary"></i>Hasil Scan</h6>
                <span class="badge bg-success" id="scanBadge">Ditemukan</span>
            </div>
            <div class="card-body" id="resultBody">
            </div>
        </div>
        
        <div class="card slide-up" id="emptyResult">
            <div class="card-body">
                <div class="empty-state">
                    <i class="bi bi-upc-scan d-block"></i>
                    <h5 class="fw-bold text-muted">Scan atau Cari Alat</h5>
                    <p class="text-muted">Gunakan kamera atau masukkan kode barcode untuk mencari informasi alat</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Riwayat Scan -->
<div class="card mt-4 slide-up">
    <div class="card-header d-flex align-items-center justify-content-between">
        <h6 class="mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Scan</h6>
        <button class="btn btn-sm btn-outline-danger" onclick="clearHistory()"><i class="bi bi-trash me-1"></i>Hapus Riwayat</button>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0" id="scanHistory">
                <thead>
                    <tr><th>Waktu</th><th>Barcode</th><th>Alat</th><th>Status</th></tr>
                </thead>
                <tbody id="historyBody">
                    <tr><td colspan="4" class="text-center text-muted py-3">Belum ada riwayat scan</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<style>
#scannerReader { width: 100%; max-width: 480px; margin: 0 auto; }
#scannerReader video { width: 100%; border-radius: 12px; }
</style>
<script>
let scanner = null;
let scannerStarting = false;
let scanInProgress = false;
let lastScannedCode = '';
let lastScannedAt = 0;

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, character => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
    })[character]);
}

async function startScanner() {
    if (scanner || scannerStarting) return;
    if (!window.isSecureContext || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
        showToast('error', 'Akses kamera membutuhkan HTTPS atau alamat localhost. Buka aplikasi melalui http://localhost/...');
        return;
    }
    if (typeof Html5Qrcode === 'undefined' || typeof Html5QrcodeSupportedFormats === 'undefined') {
        showToast('error', 'Library scanner gagal dimuat. Periksa koneksi internet atau gunakan input manual.');
        return;
    }

    scannerStarting = true;
    const placeholder = document.getElementById('scannerPlaceholder');
    const box = document.getElementById('scannerBox');
    const reader = document.getElementById('scannerReader');
    const startButton = document.getElementById('btnStartScan');
    startButton.disabled = true;
    reader.style.display = '';
    placeholder.style.display = 'none';
    box.classList.add('active');

    try {
        scanner = new Html5Qrcode('scannerReader', {
            formatsToSupport: [
                Html5QrcodeSupportedFormats.CODE_128,
                Html5QrcodeSupportedFormats.CODE_39,
                Html5QrcodeSupportedFormats.EAN_13,
                Html5QrcodeSupportedFormats.EAN_8,
                Html5QrcodeSupportedFormats.UPC_A,
                Html5QrcodeSupportedFormats.QR_CODE
            ]
        });
        const scanConfig = { fps: 10, qrbox: { width: 250, height: 150 } };
        const onScanSuccess = code => {
            const now = Date.now();
            if (scanInProgress || (code === lastScannedCode && now - lastScannedAt < 2500)) return;
            lastScannedCode = code;
            lastScannedAt = now;
            document.getElementById('manualBarcode').value = code;
            scanInProgress = true;
            lookupBarcode(code).finally(() => { scanInProgress = false; });
        };
        const onScanFailure = () => {};

        try {
            await scanner.start({ facingMode: 'environment' }, scanConfig, onScanSuccess, onScanFailure);
        } catch (error) {
            if (!error || !['OverconstrainedError', 'NotFoundError'].includes(error.name)) throw error;
            const cameras = await Html5Qrcode.getCameras();
            if (!cameras.length) throw error;
            await scanner.start(cameras[0].id, scanConfig, onScanSuccess, onScanFailure);
        }
        document.getElementById('btnStopScan').style.display = 'inline-flex';
    } catch (error) {
        console.error('Gagal mengaktifkan scanner:', error);
        scanner = null;
        try {
            reader.replaceChildren();
        } catch (cleanupError) {
            console.error('Gagal membersihkan scanner:', cleanupError);
        }
        reader.style.display = 'none';
        placeholder.style.display = '';
        box.classList.remove('active');
        const errorName = error && typeof error === 'object' ? error.name : '';
        const guidance = {
            NotAllowedError: 'Izin kamera ditolak. Izinkan kamera untuk situs ini dari ikon gembok di address bar browser.',
            NotFoundError: 'Kamera tidak ditemukan. Sambungkan kamera atau gunakan input barcode manual.',
            NotReadableError: 'Kamera sedang digunakan aplikasi lain. Tutup aplikasi tersebut lalu coba lagi.',
            SecurityError: 'Browser memblokir kamera. Buka aplikasi melalui localhost atau HTTPS.',
            OverconstrainedError: 'Kamera yang diminta tidak tersedia. Periksa perangkat kamera Anda.'
        };
        showToast('error', guidance[errorName] || 'Kamera gagal diaktifkan. Periksa izin kamera browser atau gunakan input manual.');
    } finally {
        scannerStarting = false;
        startButton.disabled = false;
    }
}

async function stopScanner() {
    const currentScanner = scanner;
    if (currentScanner) {
        try {
            await currentScanner.stop();
            await currentScanner.clear();
        } catch (error) {
            console.error('Gagal menghentikan scanner:', error);
            showToast('error', 'Gagal menghentikan kamera. Muat ulang halaman jika kamera tetap menyala.');
            return;
        }
        scanner = null;
    }
    document.getElementById('scannerReader').style.display = 'none';
    document.getElementById('scannerPlaceholder').style.display = '';
    document.getElementById('scannerBox').classList.remove('active');
    document.getElementById('btnStartScan').style.display = '';
    document.getElementById('btnStopScan').style.display = 'none';
}

function scanManual() {
    const code = document.getElementById('manualBarcode').value.trim();
    if (code) lookupBarcode(code);
}

async function lookupBarcode(code) {
    try {
        const response = await fetch('api/scan_barcode.php?code=' + encodeURIComponent(code));
        const data = await response.json();
        if (!response.ok) throw new Error(data.message || 'Permintaan gagal.');
            const resultCard = document.getElementById('resultCard');
            const emptyResult = document.getElementById('emptyResult');
            const resultBody = document.getElementById('resultBody');
            const badge = document.getElementById('scanBadge');
            
            if (data.success) {
                resultCard.style.display = '';
                emptyResult.style.display = 'none';
                badge.className = 'badge bg-success';
                badge.textContent = 'Ditemukan';
                
                const a = data.unit || data.alat;
                const activeLoans = data.unit
                    ? (data.unit.id_peminjaman ? [{
                        nama_lengkap: data.unit.nama_peminjam,
                        jumlah: 1,
                        tgl_kembali_rencana: data.unit.tgl_kembali_rencana,
                        status: 'disetujui'
                    }] : [])
                    : (data.peminjaman_aktif || []);
                let peminjamanHtml = '';
                if (activeLoans.length > 0) {
                    peminjamanHtml = '<h6 class="fw-bold mt-4 mb-3"><i class="bi bi-people me-2"></i>Peminjaman Aktif</h6><div class="table-responsive"><table class="table table-sm"><thead><tr><th>Peminjam</th><th>Jumlah</th><th>Batas Kembali</th><th>Status</th></tr></thead><tbody>';
                    activeLoans.forEach(p => {
                        peminjamanHtml += '<tr><td>'+escapeHtml(p.nama_lengkap)+'</td><td>'+escapeHtml(p.jumlah)+' unit</td><td>'+escapeHtml(p.tgl_kembali_rencana)+'</td><td><span class="badge-status badge-'+escapeHtml(p.status)+'">'+escapeHtml(p.status)+'</span></td></tr>';
                    });
                    peminjamanHtml += '</tbody></table></div>';
                }
                
                const kondisiClass = a.kondisi === 'baik' ? 'badge-baik' : (a.kondisi === 'rusak ringan' ? 'badge-rusak-ringan' : 'badge-rusak-berat');
                const unitDetails = data.unit ? `
                    <div class="col-md-4"><div class="p-3 rounded-3" style="background:var(--bg-body)"><small class="text-muted d-block mb-1">Kode Aset</small><h6 class="fw-bold mb-0">${escapeHtml(a.kode_aset)}</h6></div></div>
                    <div class="col-md-4"><div class="p-3 rounded-3" style="background:var(--bg-body)"><small class="text-muted d-block mb-1">Nomor Seri</small><span class="fw-semibold">${escapeHtml(a.nomor_seri || '-')}</span></div></div>
                    <div class="col-md-4"><div class="p-3 rounded-3" style="background:var(--bg-body)"><small class="text-muted d-block mb-1">Status Unit</small><span class="fw-semibold">${escapeHtml(a.status)}</span></div></div>
                    <div class="col-md-6"><div class="p-3 rounded-3" style="background:var(--bg-body)"><small class="text-muted d-block mb-1">Lokasi / Kelompok</small><span class="fw-semibold">${escapeHtml(a.lokasi || '-')} / ${escapeHtml(a.kelompok || '-')}</span></div></div>` : '';
                const availableStock = a.stok ?? a.stok_tersedia ?? '-';
                const borrowedStock = a.sedang_dipinjam ?? '-';
                
                resultBody.innerHTML = `
                    <div class="row g-3">
                        ${unitDetails}
                        <div class="col-md-6">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Nama Alat</small>
                                <h5 class="fw-bold mb-0">${escapeHtml(a.nama_alat)}</h5>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Kode</small>
                                <h6 class="fw-bold mb-0">${escapeHtml(a.kode_alat)}</h6>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Barcode</small>
                                <h6 class="fw-bold mb-0">${escapeHtml(a.barcode || '-')}</h6>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Kategori</small>
                                <span class="fw-semibold">${escapeHtml(a.nama_kategori)}</span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Stok Tersedia</small>
                                <span class="fw-bold fs-5 ${availableStock !== '-' && availableStock <= 2 ? 'text-danger' : 'text-success'}">${escapeHtml(availableStock)}</span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Sedang Dipinjam</small>
                                <span class="fw-bold fs-5 text-warning">${escapeHtml(borrowedStock)}</span>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="p-3 rounded-3" style="background:var(--bg-body)">
                                <small class="text-muted d-block mb-1">Kondisi</small>
                                <span class="badge-status ${kondisiClass}">${escapeHtml(a.kondisi)}</span>
                            </div>
                        </div>
                    </div>
                    ${peminjamanHtml}
                `;
                
                addHistory(code, a.nama_alat, true);
            } else {
                resultCard.style.display = '';
                emptyResult.style.display = 'none';
                badge.className = 'badge bg-danger';
                badge.textContent = 'Tidak Ditemukan';
                resultBody.innerHTML = '<div class="text-center py-4"><i class="bi bi-x-circle fs-1 text-danger d-block mb-2"></i><h5 class="text-danger">Alat Tidak Ditemukan</h5><p class="text-muted">' + escapeHtml(data.message) + '</p></div>';
                addHistory(code, '-', false);
            }
    } catch (error) {
        showToast('error', 'Gagal mengambil data: ' + error.message);
    }
}

function addHistory(code, name, found) {
    const body = document.getElementById('historyBody');
    if (body.querySelector('.text-muted')) body.innerHTML = '';
    const now = new Date();
    const time = now.getHours().toString().padStart(2,'0') + ':' + now.getMinutes().toString().padStart(2,'0') + ':' + now.getSeconds().toString().padStart(2,'0');
    const row = document.createElement('tr');
    row.innerHTML = '<td>' + time + '</td><td><code>' + escapeHtml(code) + '</code></td><td>' + escapeHtml(name) + '</td><td>' + (found ? '<span class="badge bg-success">Ditemukan</span>' : '<span class="badge bg-danger">Tidak Ditemukan</span>') + '</td>';
    body.insertBefore(row, body.firstChild);
}

function clearHistory() {
    document.getElementById('historyBody').innerHTML = '<tr><td colspan="4" class="text-center text-muted py-3">Belum ada riwayat scan</td></tr>';
}
</script>

<?php include 'includes/footer.php'; ?>
