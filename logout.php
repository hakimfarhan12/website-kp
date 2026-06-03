<?php
/**
 * File: logout.php
 * PENTING: Tidak boleh ada spasi/karakter sebelum <?php
 */

// ✅ Start output buffering untuk tangkap semua output
ob_start();

// ✅ Cek session sudah aktif atau belum
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ Include config dan helper log activity
include 'config.php';
include 'includes/log_activity.php';

// ✅ Catat logout sebelum session dihancurkan
if (isset($_SESSION['id'])) {
    logActivity($_SESSION['id'], "Logout user: {$_SESSION['user']}", 'auth');
}

// ✅ Hapus semua session variables
$_SESSION = array();

// ✅ Hapus session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time() - 3600, '/');
}

// ✅ Destroy session
if (session_status() === PHP_SESSION_ACTIVE) {
    session_destroy();
}

// ✅ Clear output buffer
ob_end_clean();

// ✅ Redirect dengan cache buster
header("Location: login.php?logout=true&t=" . time());
exit();
?>