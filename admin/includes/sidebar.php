<?php
$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$adminMenuItems = [
    ['icon' => 'bi-grid-1x2-fill', 'text' => 'Dashboard', 'link' => 'dashboard.php', 'page' => 'dashboard'],
    ['icon' => 'bi-box-seam-fill', 'text' => 'Data Alat', 'link' => 'alat.php', 'page' => 'alat'],
    ['icon' => 'bi-layers-fill', 'text' => 'Inventaris', 'link' => 'inventaris.php', 'page' => 'inventaris'],
    ['icon' => 'bi-tags-fill', 'text' => 'Kategori', 'link' => 'kategori.php', 'page' => 'kategori'],
    ['icon' => 'bi-people-fill', 'text' => 'Data User', 'link' => 'users.php', 'page' => 'users'],
    ['icon' => 'bi-clipboard2-check-fill', 'text' => 'Peminjaman', 'link' => 'peminjaman.php', 'page' => 'peminjaman'],
    ['icon' => 'bi-arrow-return-left', 'text' => 'Pengembalian', 'link' => 'pengembalian.php', 'page' => 'pengembalian'],
    ['icon' => 'bi-upc-scan', 'text' => 'Scanner', 'link' => 'scanner.php', 'page' => 'scanner'],
    ['icon' => 'bi-qr-code', 'text' => 'Cetak QR Unit', 'link' => 'barcode.php', 'page' => 'barcode'],
    ['icon' => 'bi-file-earmark-bar-graph-fill', 'text' => 'Laporan', 'link' => 'laporan.php', 'page' => 'laporan'],
    ['icon' => 'bi-clock-history', 'text' => 'Log Aktivitas', 'link' => 'log.php', 'page' => 'log'],
    ['icon' => 'bi-database-fill-gear', 'text' => 'Backup & Restore', 'link' => 'cadangan.php', 'page' => 'cadangan'],
];
$petugasMenuItems = [
    ['icon' => 'bi-grid-1x2-fill', 'text' => 'Dashboard', 'link' => 'dashboard.php', 'page' => 'dashboard'],
    ['icon' => 'bi-box-seam-fill', 'text' => 'Data Alat', 'link' => 'alat.php', 'page' => 'alat'],
    ['icon' => 'bi-layers-fill', 'text' => 'Inventaris', 'link' => 'inventaris.php', 'page' => 'inventaris'],
    ['icon' => 'bi-clipboard2-check-fill', 'text' => 'Peminjaman', 'link' => 'peminjaman.php', 'page' => 'peminjaman'],
    ['icon' => 'bi-arrow-return-left', 'text' => 'Pengembalian', 'link' => 'pengembalian.php', 'page' => 'pengembalian'],
    ['icon' => 'bi-upc-scan', 'text' => 'Scanner', 'link' => 'scanner.php', 'page' => 'scanner'],
    ['icon' => 'bi-qr-code', 'text' => 'Cetak QR Unit', 'link' => 'barcode.php', 'page' => 'barcode'],
];
$menuItems = isAdmin() ? $adminMenuItems : $petugasMenuItems;
?>
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="sidebar-brand">
            <div class="brand-icon"><i class="bi bi-tools"></i></div>
            <div class="brand-text">
                <span class="brand-name">PinjamAlat</span>
                <span class="brand-sub">Management System</span>
            </div>
        </div>
    </div>
    <div class="sidebar-menu">
        <div class="menu-label">MENU UTAMA</div>
        <?php foreach ($menuItems as $item): ?>
        <a href="<?= $item['link'] ?>" class="menu-item <?= $currentPage === $item['page'] ? 'active' : '' ?>" title="<?= $item['text'] ?>">
            <i class="bi <?= $item['icon'] ?>"></i>
            <span><?= $item['text'] ?></span>
            <?php if ($currentPage === $item['page']): ?><div class="active-indicator"></div><?php endif; ?>
        </a>
        <?php endforeach; ?>
    </div>
    <div class="sidebar-footer">
        <div class="user-card">
            <div class="user-avatar"><?= strtoupper(substr($_SESSION['nama'] ?? 'A', 0, 1)) ?></div>
            <div class="user-info">
                <span class="user-name"><?= htmlspecialchars($_SESSION['nama'] ?? 'Admin') ?></span>
                <span class="user-role"><?= ucfirst($_SESSION['role'] ?? 'admin') ?></span>
            </div>
            <a href="../logout.php" class="btn-logout" title="Logout"><i class="bi bi-box-arrow-right"></i></a>
        </div>
    </div>
</aside>
