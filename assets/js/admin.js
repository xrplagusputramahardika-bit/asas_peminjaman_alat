/* =============================================================
   SISTEM PEMINJAMAN ALAT — Admin JS
   ============================================================= */

/* ============ SIDEBAR ============ */
function toggleSidebar() {
    if (window.innerWidth >= 992) {
        document.body.classList.toggle('sidebar-collapsed');
        localStorage.setItem('sidebarCollapsed', document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
        return;
    }
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    if (!sidebar || !overlay) return;
    sidebar.classList.toggle('show');
    overlay.classList.toggle('show');
}

(function () {
    if (window.innerWidth >= 992 && localStorage.getItem('sidebarCollapsed') === '1') {
        document.body.classList.add('sidebar-collapsed');
    }
})();

window.addEventListener('resize', () => {
    if (window.innerWidth >= 992) {
        const s = document.getElementById('sidebar');
        const o = document.getElementById('sidebarOverlay');
        if (s) s.classList.remove('show');
        if (o) o.classList.remove('show');
    }
});

/* ============ THEME ============ */
function toggleTheme() {
    const html = document.documentElement;
    const icon = document.querySelector('#themeToggle i');
    const isDark = html.dataset.bsTheme === 'dark';
    html.dataset.bsTheme = isDark ? 'light' : 'dark';
    if (icon) icon.className = isDark ? 'bi bi-moon-stars-fill' : 'bi bi-sun-fill';
    localStorage.setItem('theme', isDark ? 'light' : 'dark');
}

/* Apply saved theme on load */
(function () {
    const saved = localStorage.getItem('theme');
    if (saved) {
        document.documentElement.dataset.bsTheme = saved;
        // icon updated after DOM ready
        document.addEventListener('DOMContentLoaded', () => {
            const icon = document.querySelector('#themeToggle i');
            if (icon && saved === 'dark') icon.className = 'bi bi-sun-fill';
        });
    }
})();

/* ============ NOTIFICATIONS ============ */
function toggleNotif() {
    const dd = document.getElementById('notifDropdown');
    if (!dd) return;
    const isOpen = dd.classList.contains('show');
    // close all other dropdowns first
    document.querySelectorAll('.notif-dropdown.show').forEach(el => el.classList.remove('show'));
    if (!isOpen) {
        dd.classList.add('show');
        loadNotifications();
    }
}

document.addEventListener('click', function (e) {
    const dd = document.getElementById('notifDropdown');
    if (dd && !e.target.closest('[onclick="toggleNotif()"]') && !e.target.closest('.notif-dropdown')) {
        dd.classList.remove('show');
    }
});

function loadNotifications() {
    const body = document.getElementById('notifBody');
    if (!body) return;
    fetch('api/notifications.php')
        .then(r => r.json())
        .then(data => {
            const badge = document.getElementById('notifBadge');
            if (!data.length) {
                if (badge) badge.classList.remove('show');
                body.innerHTML = `
                    <div class="text-center py-4">
                        <i class="bi bi-check-circle fs-3 d-block mb-2" style="color:#10B981;opacity:.6"></i>
                        <span style="font-size:.8rem;color:var(--text-500)">Tidak ada notifikasi baru</span>
                    </div>`;
                return;
            }
            if (badge) badge.classList.add('show');
            body.innerHTML = data.map(n => `
                <div class="notif-item">
                    <div class="notif-icon" style="background:${n.color}18;color:${n.color}">
                        <i class="bi ${n.icon}"></i>
                    </div>
                    <div style="flex:1;min-width:0">
                        <div style="font-size:.82rem;font-weight:600;color:var(--text-900);line-height:1.3">${n.title}</div>
                        <div style="font-size:.72rem;color:var(--text-500);margin-top:2px">${n.time}</div>
                    </div>
                </div>`).join('');
        })
        .catch(() => {
            const body = document.getElementById('notifBody');
            if (body) body.innerHTML = '<div class="text-center text-muted py-3" style="font-size:.8rem">Gagal memuat</div>';
        });
}

// Auto-load after page ready
document.addEventListener('DOMContentLoaded', () => setTimeout(loadNotifications, 1200));

/* ============ TOAST ============ */
function showToast(type, message) {
    const container = document.getElementById('toastContainer');
    if (!container) return;

    const palette = {
        success: { color: '#10B981', icon: 'check-circle-fill', bg: 'rgba(16,185,129,0.1)' },
        error:   { color: '#EF4444', icon: 'x-circle-fill',     bg: 'rgba(239,68,68,0.08)' },
        warning: { color: '#FBBF24', icon: 'exclamation-triangle-fill', bg: 'rgba(251,191,36,0.1)' },
        info:    { color: '#38BDF8', icon: 'info-circle-fill',  bg: 'rgba(56,189,248,0.1)' },
    };
    const p = palette[type] || palette.info;

    const wrap = document.createElement('div');
    wrap.style.cssText = `
        display:flex;align-items:center;gap:12px;
        min-width:300px;max-width:380px;
        background:#fff;border-radius:14px;
        padding:14px 16px;
        box-shadow:0 8px 32px rgba(0,0,0,0.12);
        border-left:4px solid ${p.color};
        animation:slideUp .3s ease;
        font-family:'Inter',sans-serif;
        margin-bottom:8px;
    `;
    wrap.innerHTML = `
        <div style="width:36px;height:36px;border-radius:10px;background:${p.bg};
                    display:flex;align-items:center;justify-content:center;flex-shrink:0">
            <i class="bi bi-${p.icon}" style="color:${p.color};font-size:1.1rem"></i>
        </div>
        <span style="flex:1;font-size:.875rem;font-weight:500;color:#374151;line-height:1.4">${message}</span>
        <button onclick="this.parentElement.remove()" style="
            border:none;background:none;padding:4px;cursor:pointer;
            color:#9CA3AF;font-size:1rem;line-height:1;border-radius:6px;
            transition:all .2s;flex-shrink:0"
            onmouseover="this.style.background='rgba(0,0,0,0.05)'"
            onmouseout="this.style.background='none'"
        >&times;</button>
    `;
    container.appendChild(wrap);

    setTimeout(() => {
        wrap.style.opacity = '0';
        wrap.style.transform = 'translateX(20px)';
        wrap.style.transition = 'all .3s ease';
        setTimeout(() => wrap.remove(), 320);
    }, 4000);
}

/* ============ CONFIRM DELETE ============ */
function confirmDelete(url, name) {
    Swal.fire({
        title: 'Hapus Data?',
        html: `Anda yakin ingin menghapus <strong>${name}</strong>?<br>
               <small style="color:#9CA3AF">Tindakan ini tidak dapat dibatalkan.</small>`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#EF4444',
        cancelButtonColor: '#6B7280',
        confirmButtonText: '<i class="bi bi-trash3 me-1"></i>Ya, Hapus',
        cancelButtonText: 'Batal',
    }).then(r => { if (r.isConfirmed) window.location.href = url; });
}

/* ============ CONFIRM ACTION ============ */
function confirmAction(url, title, text, icon, btnText, btnColor) {
    Swal.fire({
        title: title,
        html: text,
        icon: icon || 'question',
        showCancelButton: true,
        confirmButtonColor: btnColor || '#6C63FF',
        cancelButtonColor: '#6B7280',
        confirmButtonText: btnText || 'Ya',
        cancelButtonText: 'Batal',
    }).then(r => { if (r.isConfirmed) window.location.href = url; });
}

/* ============ DATATABLES ============ */
function initDataTable(selector, extraOptions) {
    return $(selector).DataTable(Object.assign({
        language: {
            search: '',
            searchPlaceholder: '🔍  Cari data...',
            lengthMenu: 'Tampilkan _MENU_ baris',
            info: 'Menampilkan _START_–_END_ dari _TOTAL_ data',
            infoEmpty: 'Tidak ada data',
            infoFiltered: '(dari _MAX_ total)',
            zeroRecords: `<div style="text-align:center;padding:40px 0;color:#9CA3AF">
                <i class="bi bi-inbox" style="font-size:2.5rem;display:block;margin-bottom:8px;opacity:.25"></i>
                Tidak ada data yang cocok
            </div>`,
            paginate: {
                previous: '<i class="bi bi-chevron-left"></i>',
                next:     '<i class="bi bi-chevron-right"></i>'
            }
        },
        pageLength: 10,
        responsive: true,
        dom: '<"row align-items-center mb-3"<"col"l><"col-auto"f>>rtip',
    }, extraOptions || {}));
}

/* ============ CHART.JS DEFAULTS ============ */
document.addEventListener('DOMContentLoaded', function () {
    if (typeof Chart !== 'undefined') {
        Chart.defaults.font.family = "'Inter', sans-serif";
        Chart.defaults.font.size   = 12;
        Chart.defaults.color       = '#6B7280';
        Chart.defaults.plugins.legend.labels.padding = 20;
        Chart.defaults.plugins.legend.labels.usePointStyle = true;
        Chart.defaults.plugins.legend.labels.pointStyle   = 'circle';
    }
});
