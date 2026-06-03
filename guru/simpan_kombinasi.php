<?php
session_start();
require_once '../config.php';
include '../includes/log_activity.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$data = json_decode(file_get_contents('php://input'), true);

$id_guru = (int)$data['id_guru'];
$id_mapel = (int)$data['id_mapel'];
$id_kelas = (int)$data['id_kelas'];

if (!$id_guru || !$id_mapel || !$id_kelas) {
    echo json_encode(['success' => false, 'message' => 'Invalid data']);
    exit();
}

// Cek apakah kombinasi sudah ada
$check = $conn->prepare("SELECT id_guru_mapel FROM guru_mapel WHERE id_guru=? AND id_mapel=? AND id_kelas=?");
$check->bind_param("iii", $id_guru, $id_mapel, $id_kelas);
$check->execute();

if ($check->get_result()->num_rows > 0) {
    echo json_encode(['success' => true, 'message' => 'Already exists']);
    exit();
}
$check->close();

// Insert kombinasi baru
$stmt = $conn->prepare("INSERT INTO guru_mapel (id_guru, id_mapel, id_kelas) VALUES (?, ?, ?)");
$stmt->bind_param("iii", $id_guru, $id_mapel, $id_kelas);

if ($stmt->execute()) {
    if (function_exists('logActivity')) {
        logActivity($_SESSION['id'], "Menambahkan kombinasi mengajar guru ID $id_guru: mapel ID $id_mapel kelas ID $id_kelas", 'guru');
    }
    echo json_encode(['success' => true, 'message' => 'Saved']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save']);
}
$stmt->close();
?>