<?php
require_once __DIR__ . '/../../config/database.php';
requirePetugas();
?>
<!DOCTYPE html>
<html lang="id" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $pageTitle ?? 'Admin Panel' ?> — Sistem Peminjaman Alat</title>
    <!-- Bootstrap -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <!-- Google Font -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <!-- DataTables -->
    <link href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <!-- Custom Admin CSS -->
    <link href="../assets/css/admin.css?v=<?= filemtime(__DIR__ . '/../../assets/css/admin.css') ?>" rel="stylesheet">
</head>
<body>
<?php include 'sidebar.php'; ?>
<main class="main-content" id="mainContent">
    <!-- TOPBAR -->
    <nav class="topbar">
        <div class="topbar-left">
            <button class="btn-toggle-sidebar" onclick="toggleSidebar()" aria-label="Toggle Sidebar">
                <i class="bi bi-list"></i>
            </button>
            <div>
                <h4 class="page-title mb-0"><?= $pageTitle ?? 'Dashboard' ?></h4>
                <nav aria-label="breadcrumb">
                    <ol class="breadcrumb mb-0 mt-0">
                        <li class="breadcrumb-item"><a href="dashboard.php"><i class="bi bi-house-door-fill me-1"></i>Home</a></li>
                        <li class="breadcrumb-item active"><?= $pageTitle ?? 'Dashboard' ?></li>
                    </ol>
                </nav>
            </div>
        </div>
        <div class="topbar-right">
            <!-- Theme Toggle -->
            <div class="topbar-item">
                <button class="btn-topbar" id="themeToggle" onclick="toggleTheme()" title="Toggle Dark Mode">
                    <i class="bi bi-moon-stars-fill"></i>
                </button>
            </div>
            <!-- Notifications -->
            <div class="topbar-item" style="position:relative">
                <button class="btn-topbar" onclick="toggleNotif()" title="Notifikasi">
                    <i class="bi bi-bell-fill"></i>
                    <span class="notif-badge" id="notifBadge"></span>
                </button>
                <div class="notif-dropdown" id="notifDropdown">
                    <div class="notif-header">
                        <i class="bi bi-bell me-2 text-primary"></i>Notifikasi
                    </div>
                    <div class="notif-body" id="notifBody">
                        <div class="text-center text-muted py-4">
                            <i class="bi bi-arrow-clockwise fs-4 d-block mb-2 opacity-25"></i>
                            Memuat notifikasi...
                        </div>
                    </div>
                </div>
            </div>
            <div class="topbar-divider"></div>
            <!-- User Menu -->
            <div class="topbar-item dropdown">
                <a class="user-menu" href="#" data-bs-toggle="dropdown" aria-expanded="false">
                    <div class="user-avatar-sm"><?= strtoupper(substr($_SESSION['nama'] ?? 'A', 0, 1)) ?></div>
                    <div class="d-none d-md-block">
                        <div style="font-size:0.82rem;font-weight:700;color:var(--text-900);line-height:1.2"><?= htmlspecialchars(explode(' ', $_SESSION['nama'] ?? 'Admin')[0]) ?></div>
                        <div style="font-size:0.68rem;color:var(--text-500);text-transform:uppercase;letter-spacing:0.5px"><?= ucfirst($_SESSION['role'] ?? 'admin') ?></div>
                    </div>
                    <i class="bi bi-chevron-down small text-muted"></i>
                </a>
                <ul class="dropdown-menu dropdown-menu-end shadow-lg">
                    <li>
                        <div class="px-3 py-2 border-bottom" style="border-color:var(--border)!important">
                            <div style="font-weight:700;font-size:0.85rem;color:var(--text-900)"><?= htmlspecialchars($_SESSION['nama'] ?? '') ?></div>
                            <div style="font-size:0.75rem;color:var(--text-500)"><?= htmlspecialchars($_SESSION['username'] ?? '') ?></div>
                        </div>
                    </li>
                    <li><a class="dropdown-item mt-1 text-danger" href="../logout.php">
                        <i class="bi bi-box-arrow-right me-2"></i>Keluar
                    </a></li>
                </ul>
            </div>
        </div>
    </nav>
    <!-- CONTENT -->
    <div class="content-wrapper">
