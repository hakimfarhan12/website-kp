<?php
session_start();

// Cek autentikasi
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Hanya admin/guru yang boleh menghapus pengumuman
if ($_SESSION['role'] === 'siswa') {
    die("Anda tidak memiliki izin untuk menghapus pengumuman.");
}

include '../config.php';
include '../includes/log_activity.php'; // ✅ TAMBAHKAN INI

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php?error=invalid_id");
    exit();
}

$id = (int)$_GET['id'];

// ✅ Ambil judul pengumuman untuk log activity
$title_stmt = $conn->prepare("SELECT judul FROM pengumuman WHERE id_pengumuman = ?");
$title_stmt->bind_param("i", $id);
$title_stmt->execute();
$title_result = $title_stmt->get_result();

if ($title_result->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}

$judul_pengumuman = $title_result->fetch_assoc()['judul'];
$title_stmt->close();

// Cek apakah pengumuman benar-benar ada (double check)
$check = $conn->prepare("SELECT id_pengumuman FROM pengumuman WHERE id_pengumuman = ?");
$check->bind_param("i", $id);
$check->execute();
if ($check->get_result()->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}
$check->close();

// Hapus pengumuman
$stmt = $conn->prepare("DELETE FROM pengumuman WHERE id_pengumuman = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    // ✅ CATAT AKTIVITAS HAPUS YANG INFORMATIF
    logActivity(
        $_SESSION['id'],
        $_SESSION['user'],
        $_SESSION['role'],
        "Menghapus pengumuman: '{$judul_pengumuman}'",
        'pengumuman'
    );
    
    header("Location: index.php?deleted=1");
} else {
    header("Location: index.php?error=delete_failed");
}

$stmt->close();
exit();
?>