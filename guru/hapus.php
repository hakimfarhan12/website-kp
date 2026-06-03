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
include '../includes/log_activity.php'; // ✅ Sudah ada

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php?error=invalid_id");
    exit();
}

$id = (int)$_GET['id'];

// Cek apakah guru benar-benar ada
$check = $conn->prepare("SELECT nama, nip FROM guru WHERE id_guru = ?");
$check->bind_param("i", $id);
$check->execute();
$result = $check->get_result();
if ($result->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}
$guru = $result->fetch_assoc();
$check->close();

// 🔒 Cek apakah guru masih mengampu mata pelajaran
$cekMapel = $conn->prepare("SELECT id_mapel FROM mapel WHERE id_guru = ? LIMIT 1");
$cekMapel->bind_param("i", $id);
$cekMapel->execute();
if ($cekMapel->get_result()->num_rows > 0) {
    header("Location: index.php?error=has_mapel");
    exit();
}
$cekMapel->close();

// Jika aman, hapus guru
$stmt = $conn->prepare("DELETE FROM guru WHERE id_guru = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    // ✅ TAMBAHKAN LOG ACTIVITY DI SINI
    logActivity(
        $_SESSION['id'],
        $_SESSION['user'],
        $_SESSION['role'],
        "Menghapus data guru: {$guru['nama']} (NIP: {$guru['nip']})",
        'guru'
    );
    
    header("Location: index.php?deleted=1");
} else {
    header("Location: index.php?error=delete_failed");
}

$stmt->close();
exit();
?>