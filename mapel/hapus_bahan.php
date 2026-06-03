<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'guru') {
    die("Akses ditolak.");
}

include '../config.php';
include '../includes/log_activity.php'; // ✅ TAMBAHKAN INI

$id = $_GET['id'] ?? 0;
$mapel_id = $_GET['mapel'] ?? 0;

if (!$id || !is_numeric($id) || !$mapel_id || !is_numeric($mapel_id)) {
    die("ID tidak valid.");
}

// ✅ Ambil informasi bahan ajar & mata pelajaran untuk log
$info_stmt = $conn->prepare("
    SELECT 
        b.judul, 
        b.file_path, 
        m.nama_mapel 
    FROM bahan_ajar b 
    INNER JOIN mapel m ON b.id_mapel = m.id_mapel 
    WHERE b.id_bahan = ?
");
$info_stmt->bind_param("i", $id);
$info_stmt->execute();
$info_result = $info_stmt->get_result();

if ($info_result->num_rows === 0) {
    header("Location: bahan_ajar.php?id=$mapel_id&error=not_found");
    exit();
}

$file_info = $info_result->fetch_assoc();
$judul_file = $file_info['judul'];
$nama_mapel = $file_info['nama_mapel'];
$file_path = $file_info['file_path'];
$info_stmt->close();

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

$auth_check = $conn->prepare("SELECT b.id_bahan FROM bahan_ajar b
    INNER JOIN guru_mapel gm ON b.id_mapel = gm.id_mapel AND b.id_kelas = gm.id_kelas
    WHERE b.id_bahan = ? AND gm.id_guru = ? LIMIT 1");
$auth_check->bind_param("ii", $id, $_SESSION['id_guru']);
$auth_check->execute();
$auth_result = $auth_check->get_result();
$auth_check->close();

if ($auth_result->num_rows === 0) {
    die("Anda tidak memiliki izin untuk menghapus bahan ajar ini.");
}

// Hapus file fisik
$full_path = '../uploads/bahan_ajar/' . $file_path;
if (file_exists($full_path)) {
    unlink($full_path);
}

// ✅ Gunakan prepared statement untuk hapus dari database
$delete_stmt = $conn->prepare("DELETE FROM bahan_ajar WHERE id_bahan = ?");
$delete_stmt->bind_param("i", $id);

if ($delete_stmt->execute()) {
    // ✅ CATAT AKTIVITAS HAPUS YANG INFORMATIF
    logActivity(
        $_SESSION['id'],
        "Menghapus bahan ajar: '{$judul_file}' dari mata pelajaran '{$nama_mapel}'",
        'bahan_ajar'
    );
    
    header("Location: bahan_ajar.php?id=$mapel_id&deleted=1");
} else {
    header("Location: bahan_ajar.php?id=$mapel_id&error=delete_failed");
}

$delete_stmt->close();
exit();
?>