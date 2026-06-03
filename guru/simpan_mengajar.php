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
    $mapel_list = $_POST['mapel'] ?? [];
    $kelas_list = $_POST['kelas'] ?? [];
    
    // Hapus data lama
    $conn->query("DELETE FROM guru_mapel WHERE id_guru = $id_guru");
    
    // Insert kombinasi baru
    $inserted = 0;
    foreach ($mapel_list as $id_mapel) {
        foreach ($kelas_list as $id_kelas) {
            $stmt = $conn->prepare("INSERT IGNORE INTO guru_mapel (id_guru, id_mapel, id_kelas) VALUES (?, ?, ?)");
            $stmt->bind_param("iii", $id_guru, $id_mapel, $id_kelas);
            if ($stmt->execute()) {
                $inserted++;
            }
        }
    }
    
    if (function_exists('logActivity')) {
        logActivity($_SESSION['id'], "Menyimpan kombinasi mengajar untuk guru ID $id_guru ($inserted kombinasi)", 'guru');
    }
    
    header("Location: atur_mengajar.php?id=$id_guru&status=saved");
    exit();
}
?>