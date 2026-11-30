<?php
session_start();
if (isset($_SESSION['user_id'])) {
    if (in_array($_SESSION['role'] ?? '', ['admin', 'petugas'])) {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: login.php');
    }
} else {
    header('Location: login.php');
}
exit;
?>
