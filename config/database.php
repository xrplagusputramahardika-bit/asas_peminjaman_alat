<?php
session_start();
date_default_timezone_set('Asia/Jakarta');

$host = getenv('DB_HOST') ?: '127.0.0.1';
$dbname = getenv('DB_NAME') ?: 'db_peminjaman_alat';
$username = getenv('DB_USER') ?: 'root';
$password = getenv('DB_PASSWORD') ?: '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    die('<div style="text-align:center;padding:50px;font-family:sans-serif"><h2>Koneksi Database Gagal</h2><p>' . $e->getMessage() . '</p></div>');
}

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function isAdmin() {
    return isset($_SESSION['role']) && $_SESSION['role'] === 'admin';
}

function isPetugas() {
    return isset($_SESSION['role']) && in_array($_SESSION['role'], ['admin', 'petugas']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: ../login.php');
        exit;
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        header('Location: ../login.php?error=unauthorized');
        exit;
    }
}

function requirePetugas() {
    requireLogin();
    if (!isPetugas()) {
        header('Location: ../login.php?error=unauthorized');
        exit;
    }
}

function requireBorrower() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit;
    }
    if (($_SESSION['role'] ?? '') !== 'peminjam') {
        if (isPetugas()) {
            header('Location: admin/dashboard.php');
        } else {
            header('Location: login.php?error=unauthorized');
        }
        exit;
    }
}

function formatTanggal($date) {
    if (!$date) return '-';
    $bulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    $split = explode('-', date('Y-m-d', strtotime($date)));
    return $split[2] . ' ' . $bulan[(int)$split[1]-1] . ' ' . $split[0];
}

function formatRupiah($angka) {
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function setFlash($type, $message) {
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}
?>
