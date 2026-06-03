<?php
session_start();

// Cek autentikasi
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Hanya admin yang boleh menghapus
if ($_SESSION['role'] !== 'admin') {
    header("Location: index.php?error=not_authorized");
    exit();
}

include '../config.php';
include '../includes/log_activity.php'; // ✅ TAMBAHKAN INI

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php?error=invalid_id");
    exit();
}

$id = (int)$_GET['id'];

// Cek apakah mapel benar-benar ada
$check = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
$check->bind_param("i", $id);
$check->execute();
$result = $check->get_result();
if ($result->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}
$mapel = $result->fetch_assoc();
$nama_mapel = $mapel['nama_mapel']; // ✅ SIMPAN NAMA UNTUK LOG
$check->close();

// 🔒 Cek apakah mapel masih digunakan di tabel nilai
$cekNilai = $conn->prepare("SELECT id_nilai FROM nilai WHERE id_mapel = ? LIMIT 1");
$cekNilai->bind_param("i", $id);
$cekNilai->execute();
if ($cekNilai->get_result()->num_rows > 0) {
    $cekNilai->close();
    header("Location: index.php?error=has_nilai");
    exit();
}
$cekNilai->close();

// Jika aman, hapus mapel
$stmt = $conn->prepare("DELETE FROM mapel WHERE id_mapel = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    // ✅ TAMBAHKAN LOG ACTIVITY DI SINI
    logActivity(
        $_SESSION['id'],
        $_SESSION['user'],
        $_SESSION['role'],
        "Menghapus mata pelajaran: {$nama_mapel}",
        'mapel'
    );
    header("Location: index.php?deleted=1");
} else {
    header("Location: index.php?error=delete_failed");
}

$stmt->close();
exit();
?>