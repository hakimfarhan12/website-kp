<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
include '../includes/log_activity.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_guru = (int)$_POST['id_guru'];
    $id_mapel = (int)$_POST['id_mapel'];
    $id_kelas = (int)$_POST['id_kelas'];
    
    // Cek apakah sudah ada
    $check = $conn->prepare("SELECT id_guru_mapel FROM guru_mapel WHERE id_guru = ? AND id_mapel = ? AND id_kelas = ?");
    $check->bind_param("iii", $id_guru, $id_mapel, $id_kelas);
    $check->execute();
    
    if ($check->get_result()->num_rows > 0) {
        // Sudah ada, redirect dengan error
        header("Location: atur_mengajar.php?id=$id_guru&error=Kombinasi sudah ada!");
        exit();
    }
    $check->close();
    
    // Insert baru
    $stmt = $conn->prepare("INSERT INTO guru_mapel (id_guru, id_mapel, id_kelas) VALUES (?, ?, ?)");
    $stmt->bind_param("iii", $id_guru, $id_mapel, $id_kelas);
    
    if ($stmt->execute()) {
        if (function_exists('logActivity')) {
            logActivity($_SESSION['id'], "Menambahkan kombinasi mengajar untuk guru ID $id_guru: mapel ID $id_mapel kelas ID $id_kelas", 'guru');
        }
        header("Location: atur_mengajar.php?id=$id_guru&status=saved");
    } else {
        header("Location: atur_mengajar.php?id=$id_guru&error=Gagal menyimpan data");
    }
    exit();
}
?>