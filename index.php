<?php
session_start();
if (isset($_SESSION['user_id'])) {
    if (in_array($_SESSION['role'] ?? '', ['admin', 'petugas'], true)) {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: peminjam.php');
    }
} else {
    header('Location: login.php');
}
exit;
?>
