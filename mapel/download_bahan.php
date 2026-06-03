<?php
session_start();
include '../config.php';

// Cek login
if (!isset($_SESSION['user'])) {
    die("Akses ditolak. Silakan login terlebih dahulu.");
}

// Ambil ID bahan ajar
$id_bahan = $_GET['id'] ?? 0;
if (!$id_bahan) {
    die("ID bahan ajar tidak valid.");
}

// Ambil data bahan ajar
$stmt = $conn->prepare(
    "SELECT file_path, judul, id_mapel, id_kelas FROM bahan_ajar WHERE id_bahan = ?"
);
$stmt->bind_param("i", $id_bahan);
$stmt->execute();
$bahan = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$bahan) {
    die("Bahan ajar tidak ditemukan di database.");
}

// Batasi akses berdasarkan peran dan relasi
if ($_SESSION['role'] === 'guru') {
    // Pastikan guru mengajar mapel dan kelas ini
    $guru_stmt = $conn->prepare(
        "SELECT 1 FROM guru_mapel WHERE id_guru = (SELECT id_guru FROM guru WHERE id_user = ?) AND id_mapel = ? AND id_kelas = ? LIMIT 1"
    );
    $guru_stmt->bind_param("iii", $_SESSION['id'], $bahan['id_mapel'], $bahan['id_kelas']);
    $guru_stmt->execute();
    $guru_result = $guru_stmt->get_result();
    $guru_stmt->close();
    if ($guru_result->num_rows === 0) {
        die("Anda tidak memiliki izin untuk mengunduh bahan ajar ini.");
    }
} elseif ($_SESSION['role'] === 'siswa') {
    if (empty($_SESSION['id_siswa'])) {
        $siswa_stmt = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_user = ?");
        $siswa_stmt->bind_param("i", $_SESSION['id']);
        $siswa_stmt->execute();
        $siswa_result = $siswa_stmt->get_result();
        if ($siswa_result->num_rows > 0) {
            $_SESSION['id_siswa'] = $siswa_result->fetch_assoc()['id_siswa'];
        }
        $siswa_stmt->close();
    }

    $siswa_stmt = $conn->prepare("SELECT id_kelas FROM siswa WHERE id_siswa = ? LIMIT 1");
    $siswa_stmt->bind_param("i", $_SESSION['id_siswa']);
    $siswa_stmt->execute();
    $siswa_result = $siswa_stmt->get_result();
    $siswa_stmt->close();
    if ($siswa_result->num_rows === 0) {
        die("Akses ditolak. Data siswa tidak valid.");
    }
    $id_kelas = $siswa_result->fetch_assoc()['id_kelas'];

    if ($id_kelas !== (int)$bahan['id_kelas']) {
        die("Anda tidak memiliki izin untuk mengunduh bahan ajar ini.");
    }
}

// ✅ CEK BERBAGAI KEMUNGKINAN PATH
$possible_paths = [
    '../uploads/bahan_ajar/' . $bahan['file_path'],
    '../uploads/bahan/' . $bahan['file_path'],
    '../uploads/' . $bahan['file_path'],
];

$file_path = null;
foreach ($possible_paths as $path) {
    if (file_exists($path)) {
        $file_path = $path;
        break;
    }
}

if (!$file_path) {
    die("File tidak ditemukan di server. Path yang dicoba:<br>" . 
        implode("<br>", $possible_paths) . 
        "<br><br>Silakan hubungi administrator.");
}

// Log aktivitas download (opsional)
if (function_exists('logActivity')) {
    logActivity($_SESSION['id'], "Download bahan ajar: {$bahan['judul']}", 'bahan_ajar');
}

// ✅ DOWNLOAD FILE DENGAN HEADERS YANG BENAR
$filename = $bahan['judul'] . '.' . pathinfo($bahan['file_path'], PATHINFO_EXTENSION);

// Bersihkan filename dari karakter yang tidak aman
$filename = preg_replace('/[^a-zA-Z0-9._-]/', '_', $filename);

header('Content-Description: File Transfer');
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . basename($filename) . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($file_path));
readfile($file_path);
exit;
?>