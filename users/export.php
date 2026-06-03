<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Akses ditolak.");
}
include '../config.php';
include '../includes/log_activity.php';

$where = "1=1";
$params = [];
$types = "";

if (!empty($_GET['role'])) {
    $where .= " AND u.role = ?";
    $params[] = $_GET['role'];
    $types .= "s";
}

if (!empty($_GET['status'])) {
    $where .= " AND u.status = ?";
    $params[] = $_GET['status'];
    $types .= "s";
}

if (!empty($_GET['search'])) {
    $search = '%' . $_GET['search'] . '%';
    $where .= " AND (u.username LIKE ? OR u.nama_lengkap LIKE ?)";
    $params = array_merge($params, [$search, $search]);
    $types .= "ss";
}

$query = $conn->prepare("
    SELECT u.username, u.role, u.status, u.created_at,
           COALESCE(s.nama, g.nama, u.nama_lengkap) as nama_lengkap
    FROM users u
    LEFT JOIN siswa s ON u.id = s.id_user
    LEFT JOIN guru g ON u.id = g.id_user
    WHERE $where
    ORDER BY u.role, u.status, u.created_at DESC
");

if (!empty($params)) {
    $query->bind_param($types, ...$params);
}
$query->execute();
if (function_exists('logActivity')) {
    logActivity($_SESSION['id'], "Export daftar akun pengguna", 'users');
}
$result = $query->get_result();

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="daftar_akun_' . date('Y-m-d') . '.csv"');

$output = fopen('php://output', 'w');
fputcsv($output, ['Username', 'Nama Lengkap', 'Role', 'Status', 'Tanggal Daftar']);

while ($row = $result->fetch_assoc()) {
    fputcsv($output, [
        $row['username'],
        $row['nama_lengkap'] ?? '-',
        ucfirst($row['role']),
        ucfirst($row['status']),
        date('d-m-Y', strtotime($row['created_at']))
    ]);
}

fclose($output);
exit;
?>