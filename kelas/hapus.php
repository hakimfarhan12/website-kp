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
include '../includes/log_activity.php';

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php?error=invalid_id");
    exit();
}

$id = (int)$_GET['id'];

// Cek apakah kelas benar-benar ada
$check = $conn->prepare("SELECT nama_kelas FROM kelas WHERE id_kelas = ?");
$check->bind_param("i", $id);
$check->execute();
$result = $check->get_result();

if ($result->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}

// ✅ Ambil nama kelas segera
$kelas = $result->fetch_assoc();
$nama_kelas = $kelas['nama_kelas'];
$check->close();

// 🔒 Cek apakah masih ada siswa di kelas ini
$cekSiswa = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_kelas = ? LIMIT 1");
$cekSiswa->bind_param("i", $id);
$cekSiswa->execute();
$siswaResult = $cekSiswa->get_result();

if ($siswaResult->num_rows > 0) {
    $cekSiswa->close();
    header("Location: index.php?error=has_siswa");
    exit();
}
$cekSiswa->close();

// Jika aman, hapus kelas
$stmt = $conn->prepare("DELETE FROM kelas WHERE id_kelas = ?");
$stmt->bind_param("i", $id);

if ($stmt->execute()) {
    // ✅ Log activity dengan nama kelas
    logActivity(
        $_SESSION['id'],
        $_SESSION['user'],
        $_SESSION['role'],
        "Menghapus data kelas: {$nama_kelas}",
        'kelas'
    );
    header("Location: index.php?deleted=1");
} else {
    header("Location: index.php?error=delete_failed");
}

$stmt->close();
exit();
?>