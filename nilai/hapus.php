<?php
session_start();

// Cek autentikasi
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Hanya guru yang boleh menghapus
if ($_SESSION['role'] !== 'guru') {
    die("Anda tidak memiliki izin untuk menghapus data nilai.");
}

include '../config.php';
include '../includes/log_activity.php'; // ✅ TAMBAHKAN INI

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php?error=invalid_id");
    exit();
}

$id_nilai = (int)$_GET['id'];

// ✅ Ambil informasi nilai untuk log activity
$info_stmt = $conn->prepare("
    SELECT 
        s.nama AS nama_siswa,
        m.nama_mapel
    FROM nilai n
    INNER JOIN siswa s ON n.id_siswa = s.id_siswa
    INNER JOIN mapel m ON n.id_mapel = m.id_mapel
    WHERE n.id_nilai = ?
");
$info_stmt->bind_param("i", $id_nilai);
$info_stmt->execute();
$info_result = $info_stmt->get_result();

if ($info_result->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}

$nilai_info = $info_result->fetch_assoc();
$nama_siswa = $nilai_info['nama_siswa'];
$nama_mapel = $nilai_info['nama_mapel'];
$info_stmt->close();

// 🔒 Jika role = guru, pastikan nilai ini milik mapel dan kelas yang diampu
if ($_SESSION['role'] === 'guru') {
    if (empty($_SESSION['id_guru'])) {
        $guru_stmt = $conn->prepare("SELECT id_guru FROM guru WHERE id_user = ?");
        $guru_stmt->bind_param("i", $_SESSION['id']);
        $guru_stmt->execute();
        $guru_result = $guru_stmt->get_result();
        if ($guru_result->num_rows > 0) {
            $_SESSION['id_guru'] = $guru_result->fetch_assoc()['id_guru'];
        }
        $guru_stmt->close();
    }

    $id_guru = (int)$_SESSION['id_guru'];
    $check = $conn->prepare(" 
        SELECT n.id_nilai 
        FROM nilai n
        INNER JOIN siswa s ON n.id_siswa = s.id_siswa
        INNER JOIN guru_mapel gm ON gm.id_mapel = n.id_mapel AND gm.id_kelas = s.id_kelas
        WHERE n.id_nilai = ? AND gm.id_guru = ?
    ");
    $check->bind_param("ii", $id_nilai, $id_guru);
    $check->execute();
    if ($check->get_result()->num_rows === 0) {
        header("Location: index.php?error=not_authorized");
        exit();
    }
    $check->close();
}

// Cek apakah data nilai benar-benar ada (double check)
$exists = $conn->prepare("SELECT id_nilai FROM nilai WHERE id_nilai = ?");
$exists->bind_param("i", $id_nilai);
$exists->execute();
if ($exists->get_result()->num_rows === 0) {
    header("Location: index.php?error=not_found");
    exit();
}
$exists->close();

// Hapus data nilai
$stmt = $conn->prepare("DELETE FROM nilai WHERE id_nilai = ?");
$stmt->bind_param("i", $id_nilai);

if ($stmt->execute()) {
    // ✅ CATAT AKTIVITAS HAPUS YANG INFORMATIF
    logActivity(
        $_SESSION['id'],
        "Menghapus nilai siswa: '{$nama_siswa}' untuk mata pelajaran '{$nama_mapel}'",
        'nilai'
    );
    
    header("Location: index.php?deleted=1");
} else {
    header("Location: index.php?error=delete_failed");
}

$stmt->close();
exit();
?>