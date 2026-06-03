<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
include '../includes/log_activity.php';

$id_guru_mapel = (int)($_GET['id'] ?? 0);
$id_guru = (int)($_GET['id_guru'] ?? 0);

$combo = $conn->query("SELECT gm.id_guru_mapel, m.nama_mapel, k.nama_kelas, gm.id_guru
    FROM guru_mapel gm
    LEFT JOIN mapel m ON gm.id_mapel = m.id_mapel
    LEFT JOIN kelas k ON gm.id_kelas = k.id_kelas
    WHERE gm.id_guru_mapel = $id_guru_mapel")->fetch_assoc();

if (!$combo) {
    header("Location: atur_mengajar.php?id=$id_guru");
    exit();
}

$conn->query("DELETE FROM guru_mapel WHERE id_guru_mapel = $id_guru_mapel");
if (function_exists('logActivity')) {
    logActivity($_SESSION['id'], "Menghapus kombinasi mengajar: {$combo['nama_mapel']} - {$combo['nama_kelas']} untuk guru ID {$combo['id_guru']}", 'guru');
}

header("Location: atur_mengajar.php?id=$id_guru&status=deleted");
exit();
?>