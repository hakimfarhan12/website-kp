<?php
session_start();

if (!isset($_SESSION['user']) || ($_SESSION['role'] !== 'admin' && $_SESSION['role'] !== 'guru' && $_SESSION['role'] !== 'siswa')) {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
include '../includes/log_activity.php';

// ✅ Ambil ID mapel dari URL
$id_mapel = isset($_GET['id_mapel']) ? (int)$_GET['id_mapel'] : 0;

if ($id_mapel <= 0) {
    die("❌ ID mata pelajaran tidak valid.");
}

// ✅ Cek keberadaan mapel
$check_mapel = $conn->prepare("SELECT m.id_mapel, m.nama_mapel,
    GROUP_CONCAT(DISTINCT k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ') AS kelas_mapel,
    GROUP_CONCAT(DISTINCT g.nama ORDER BY g.nama SEPARATOR ', ') AS nama_guru
    FROM mapel m
    LEFT JOIN guru_mapel gm ON m.id_mapel = gm.id_mapel
    LEFT JOIN kelas k ON gm.id_kelas = k.id_kelas
    LEFT JOIN guru g ON gm.id_guru = g.id_guru
    WHERE m.id_mapel = ?
    GROUP BY m.id_mapel");
$check_mapel->bind_param("i", $id_mapel);
$check_mapel->execute();
$mapel_data = $check_mapel->get_result()->fetch_assoc();
$check_mapel->close();

if (!$mapel_data) {
    die("❌ Data mata pelajaran tidak ditemukan.");
}

// Ambil daftar kelas yang terhubung dengan mapel ini melalui guru_mapel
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

    $kelas_options_stmt = $conn->prepare("SELECT DISTINCT k.id_kelas, k.nama_kelas
        FROM guru_mapel gm
        JOIN kelas k ON gm.id_kelas = k.id_kelas
        WHERE gm.id_mapel = ? AND gm.id_guru = ?
        ORDER BY k.nama_kelas");
    $kelas_options_stmt->bind_param("ii", $id_mapel, $_SESSION['id_guru']);
} else {
    $kelas_options_stmt = $conn->prepare("SELECT DISTINCT k.id_kelas, k.nama_kelas
        FROM guru_mapel gm
        JOIN kelas k ON gm.id_kelas = k.id_kelas
        WHERE gm.id_mapel = ?
        ORDER BY k.nama_kelas");
    $kelas_options_stmt->bind_param("i", $id_mapel);
}
if ($_SESSION['role'] === 'siswa' && empty($_SESSION['id_siswa'])) {
    $siswa_stmt = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_user = ?");
    $siswa_stmt->bind_param("i", $_SESSION['id']);
    $siswa_stmt->execute();
    $siswa_result = $siswa_stmt->get_result();
    if ($siswa_result->num_rows > 0) {
        $_SESSION['id_siswa'] = $siswa_result->fetch_assoc()['id_siswa'];
    }
    $siswa_stmt->close();
}

if ($_SESSION['role'] === 'guru' && empty($_SESSION['id_guru'])) {
    $guru_stmt = $conn->prepare("SELECT id_guru FROM guru WHERE id_user = ?");
    $guru_stmt->bind_param("i", $_SESSION['id']);
    $guru_stmt->execute();
    $guru_result = $guru_stmt->get_result();
    if ($guru_result->num_rows > 0) {
        $_SESSION['id_guru'] = $guru_result->fetch_assoc()['id_guru'];
    }
    $guru_stmt->close();
}

$kelas_options_stmt->execute();
$kelas_options_result = $kelas_options_stmt->get_result();
$kelas_options = [];
while ($row = $kelas_options_result->fetch_assoc()) {
    $kelas_options[] = $row;
}
$kelas_options_stmt->close();

$guru_class_ids = [];
if ($_SESSION['role'] === 'guru') {
    $guru_class_ids = array_column($kelas_options, 'id_kelas');
}

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES HAPUS (HANYA GURU, Dengan Log Aktivitas)
if ($_SESSION['role'] === 'guru' && isset($_GET['hapus'])) {
    $id_bahan = (int)$_GET['hapus'];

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

    $check_auth = $conn->prepare("SELECT b.id_bahan FROM bahan_ajar b
        INNER JOIN guru_mapel gm ON b.id_mapel = gm.id_mapel AND b.id_kelas = gm.id_kelas
        WHERE b.id_bahan = ? AND b.id_mapel = ? AND gm.id_guru = ? LIMIT 1");
    $check_auth->bind_param("iii", $id_bahan, $id_mapel, $_SESSION['id_guru']);
    $check_auth->execute();
    if ($check_auth->get_result()->num_rows === 0) {
        $check_auth->close();
        $error_msg = "Anda tidak memiliki izin untuk menghapus bahan ajar ini.";
    } else {
        $check_auth->close();

        // Ambil judul bahan ajar sebelum dihapus untuk log
        $stmt_title = $conn->prepare("SELECT judul FROM bahan_ajar WHERE id_bahan = ?");
        $stmt_title->bind_param("i", $id_bahan);
        $stmt_title->execute();
        $res_title = $stmt_title->get_result();
        $judul_bahan = "Bahan Ajar ID $id_bahan";
        if ($res_title->num_rows > 0) {
            $judul_bahan = $res_title->fetch_assoc()['judul'];
        }
        $stmt_title->close();

        // 1. Ambil data file path dulu
        $stmt = $conn->prepare("SELECT file_path FROM bahan_ajar WHERE id_bahan = ?");
        $stmt->bind_param("i", $id_bahan);
        $stmt->execute();
        $res = $stmt->get_result();
        $file_data = $res->fetch_assoc();
        $stmt->close();

    if ($file_data) {
        // 2. Hapus file fisik (jika ada path)
        if (!empty($file_data['file_path'])) {
            $file_loc = __DIR__ . '/../' . $file_data['file_path'];
            if (file_exists($file_loc)) {
                @unlink($file_loc);
            }
        }

        // 3. Hapus dari Database
        $stmt = $conn->prepare("DELETE FROM bahan_ajar WHERE id_bahan = ?");
        $stmt->bind_param("i", $id_bahan);

        if ($stmt->execute() && $stmt->affected_rows > 0) {
            // ✅ CATAT KE LOG AKTIVITAS
            if (function_exists('logActivity')) {
                logActivity($_SESSION['id'], "Menghapus bahan ajar: $judul_bahan (Mapel: " . $mapel_data['nama_mapel'] . ")", 'bahan_ajar');
            }
            header("Location: bahan_ajar.php?id_mapel={$id_mapel}&status=deleted");
            exit();
        } else {
            $error_msg = "Gagal menghapus data (ID: {$id_bahan}). Data mungkin sudah terhapus.";
        }
        $stmt->close();
    } else {
        $error_msg = "Data bahan ajar tidak ditemukan.";
    }
}
}

// ✅ PROSES UPLOAD (HANYA GURU, Diperbaiki - Tanpa mengubah struktur tabel)
if ($_SESSION['role'] === 'guru' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_bahan'])) {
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

    $judul = trim($_POST['judul']);
    $deskripsi = trim($_POST['deskripsi'] ?? '');
    $id_kelas = isset($_POST['id_kelas']) ? (int)$_POST['id_kelas'] : 0;
    $file_path = '';
    
    if (empty($judul)) {
        $error_msg = "Judul wajib diisi!";
    } elseif (empty($kelas_options)) {
        $error_msg = "Mapel ini belum memiliki kelas terkait. Silakan atur kombinasi guru-mapel-kelas terlebih dahulu.";
    } elseif ($id_kelas <= 0) {
        $error_msg = "Kelas bahan ajar wajib dipilih!";
    } else {
        if (isset($_FILES['file_bahan']) && $_FILES['file_bahan']['error'] === UPLOAD_ERR_OK) {
            $upload_dir = __DIR__ . '/../uploads/bahan_ajar/';
            if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
            
            $file_name = $_FILES['file_bahan']['name'];
            $file_size = $_FILES['file_bahan']['size'];
            $file_tmp = $_FILES['file_bahan']['tmp_name'];
            $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            
            $allowed_ext = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx'];
            
            if (!in_array($file_ext, $allowed_ext)) {
                $error_msg = "Format file tidak diizinkan!";
            } elseif ($file_size > 10485760) {
                $error_msg = "Ukuran file terlalu besar! Maksimal 10MB";
            } else {
                $new_filename = 'bahan_' . time() . '_' . uniqid() . '.' . $file_ext;
                $upload_path = $upload_dir . $new_filename;
                
                if (move_uploaded_file($file_tmp, $upload_path)) {
                    $file_path = 'uploads/bahan_ajar/' . $new_filename;
                } else {
                    $error_msg = "Gagal memindahkan file!";
                }
            }
        } elseif (isset($_FILES['file_bahan']) && $_FILES['file_bahan']['error'] !== UPLOAD_ERR_NO_FILE) {
            $error_msg = "Error upload code: " . $_FILES['file_bahan']['error'];
        }
        
        if (empty($error_msg)) {
            $valid_class_ids = array_column($kelas_options, 'id_kelas');
            if (!in_array($id_kelas, $valid_class_ids)) {
                $error_msg = "Kelas yang dipilih tidak valid untuk mapel ini.";
            }
        }
        
        if (empty($error_msg)) {
            $uploaded_by = (int)$_SESSION['id'];
            $stmt = $conn->prepare("INSERT INTO bahan_ajar (id_mapel, id_kelas, judul, deskripsi, file_path, uploaded_by) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("iisssi", $id_mapel, $id_kelas, $judul, $deskripsi, $file_path, $uploaded_by);
            if ($stmt->execute()) {
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Menambah bahan ajar: $judul (Mapel: " . $mapel_data['nama_mapel'] . ")", 'bahan_ajar');
                }
                header("Location: bahan_ajar.php?id_mapel={$id_mapel}&status=added");
                exit();
            } else {
                $error_msg = "Gagal menyimpan ke database: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// ✅ Ambil bahan ajar sesuai peran dan akses
if ($_SESSION['role'] === 'guru') {
    $bahan_query = $conn->prepare(
        "SELECT b.* FROM bahan_ajar b
         WHERE b.id_mapel = ? AND b.id_kelas IN (
             SELECT id_kelas FROM guru_mapel WHERE id_guru = ? AND id_mapel = ?
         )
         ORDER BY b.created_at DESC"
    );
    $bahan_query->bind_param("iii", $id_mapel, $_SESSION['id_guru'], $id_mapel);
} elseif ($_SESSION['role'] === 'siswa') {
    if (empty($_SESSION['id_siswa'])) {
        die("Akses ditolak. Data siswa tidak ditemukan.");
    }
    $kelas_stmt = $conn->prepare("SELECT id_kelas FROM siswa WHERE id_siswa = ?");
    $kelas_stmt->bind_param("i", $_SESSION['id_siswa']);
    $kelas_stmt->execute();
    $kelas_result = $kelas_stmt->get_result();
    if ($kelas_result->num_rows === 0) {
        die("Akses ditolak. Data siswa tidak valid.");
    }
    $id_kelas_siswa = $kelas_result->fetch_assoc()['id_kelas'];
    $kelas_stmt->close();

    $bahan_query = $conn->prepare(
        "SELECT * FROM bahan_ajar WHERE id_mapel = ? AND id_kelas = ? ORDER BY created_at DESC"
    );
    $bahan_query->bind_param("ii", $id_mapel, $id_kelas_siswa);
} else {
    $bahan_query = $conn->prepare("SELECT * FROM bahan_ajar WHERE id_mapel = ? ORDER BY created_at DESC");
    $bahan_query->bind_param("i", $id_mapel);
}
$bahan_query->execute();
$bahan_list = $bahan_query->get_result();

function canPreview($file_path) {
    if (empty($file_path)) return false;
    $ext = strtolower(pathinfo($file_path, PATHINFO_EXTENSION));
    return in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'gif', 'txt']);
}

function formatTanggal($tanggal) {
    return date('d/m/Y H:i', strtotime($tanggal));
}

function fileExists($file_path) {
    if (empty($file_path)) return false;
    $full_path = __DIR__ . '/../' . $file_path;
    return file_exists($full_path);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Bahan Ajar - <?= htmlspecialchars($mapel_data['nama_mapel']) ?> - SIAKAD SMP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* === GLOBAL RESET (SAMA PERSIS DENGAN DASHBOARD) === */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f5f7fa; overflow-x: hidden; }
        .wrapper { display: flex; min-height: 100vh; width: 100%; }

        /* === SIDEBAR (SAMA PERSIS) === */
        .sidebar { width: 250px; min-height: 100vh; background: #0056b3; color: white; position: fixed; left: 0; top: 0; z-index: 1000; display: flex; flex-direction: column; transition: transform 0.3s ease; }
        .sidebar-header { padding: 16px 20px; background: #004494; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header h3 { margin: 0; font-size: 18px; font-weight: 700; }
        .sidebar-nav { flex: 1; padding: 10px 0; overflow-y: auto; }
        .sidebar-nav a { display: flex; align-items: center; gap: 12px; padding: 12px 20px; color: #e0e0e0; text-decoration: none; transition: all 0.2s; border-left: 3px solid transparent; font-size: 14px; }
        .sidebar-nav a:hover, .sidebar-nav a.active { background: rgba(255,255,255,0.1); color: white; border-left-color: #ffc107; }
        .sidebar-nav a i { width: 20px; text-align: center; font-size: 14px; }
        .sidebar-footer { padding: 12px 20px; border-top: 1px solid rgba(255,255,255,0.1); }
        .logout-btn { display: flex; align-items: center; gap: 10px; padding: 10px 12px; color: #ffc107; text-decoration: none; font-weight: 600; border-radius: 6px; transition: background 0.2s; font-size: 14px; }
        .logout-btn:hover { background: rgba(255,193,7,0.15); color: #ffca2c; }

        /* === MAIN CONTENT (SAMA PERSIS) === */
        .main-content { margin-left: 250px; flex: 1; width: calc(100% - 250px); min-height: 100vh; background: #f4f6f9; transition: margin-left 0.3s ease; overflow-x: hidden; }
        .topbar { background: white; padding: 12px 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-left { display: flex; align-items: center; gap: 12px; }
        .menu-toggle { display: none; background: none; border: none; font-size: 20px; color: #0056b3; cursor: pointer; padding: 5px; }
        .greeting { margin: 0; font-size: 13px; color: #333; }
        .greeting strong { color: #0056b3; }

        .container { padding: 16px; max-width: 100%; }
        .page-title { margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
        .page-title h2 { margin: 0; color: #333; font-size: 19px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .btn-group { display: flex; gap: 8px; flex-wrap: wrap; }

        /* === INFO BOX === */
        .mapel-info { 
            background: white; 
            border-radius: 10px; 
            padding: 16px; 
            margin-bottom: 16px; 
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border-left: 4px solid #007bff;
        }
        .mapel-info h3 { margin: 0 0 8px 0; color: #0056b3; font-size: 16px; font-weight: 700; }
        .mapel-info p { margin: 4px 0; color: #666; font-size: 13px; }
        .mapel-info strong { color: #333; }

        /* === TABLE - COMPACT === */
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 800px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        
        .file-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 4px 8px;
            background: #e9ecef;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            color: #495057;
        }

        /* === BUTTONS (SAMA PERSIS) === */
        .btn { padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: white; font-weight: 500; transition: background 0.2s; }
        .btn-primary { background: #007bff; } .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; } .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; } .btn-warning:hover { background: #e0a800; }
        .btn-danger { background: #dc3545; } .btn-danger:hover { background: #c82333; }
        .btn-secondary { background: #6c757d; } .btn-secondary:hover { background: #545b62; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        /* === ALERTS (SAMA PERSIS) === */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* === MODAL - COMPACT === */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 480px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
        .modal-content.preview { max-width: 900px; max-height: 95vh; }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; border-bottom: 1px solid #e9ecef; }
        .modal-header h3 { margin: 0; color: #333; font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .modal-header h3 i { color: #007bff; }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: #6c757d; padding: 0; line-height: 1; }
        .modal-body { padding: 16px 18px; }
        .modal-body.preview-body { padding: 0; background: #f5f5f5; }
        .modal-body.preview-body iframe { width: 100%; height: 600px; border: none; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 18px; background: #f8f9fa; border-top: 1px solid #e9ecef; border-radius: 0 0 10px 10px; }

        /* === FORM - COMPACT === */
        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #333; font-size: 13px; }
        .form-control { width: 100%; padding: 9px 12px; border: 1px solid #ced4da; border-radius: 6px; box-sizing: border-box; font-size: 13px; }
        .form-control:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.15); }
        .form-hint { display: block; font-size: 11px; color: #6c757d; margin-top: 3px; }
        textarea.form-control { resize: vertical; min-height: 70px; }
        
        .file-input-wrapper { position: relative; overflow: hidden; display: inline-block; width: 100%; }
        .file-input-wrapper input[type=file] { position: absolute; left: -9999px; }
        .file-input-label { display: block; padding: 9px 12px; border: 2px dashed #ced4da; border-radius: 6px; text-align: center; cursor: pointer; transition: all 0.2s; font-size: 13px; color: #6c757d; }
        .file-input-label:hover { border-color: #007bff; background: #f8f9fa; }

        .action-buttons { display: flex; gap: 4px; justify-content: center; }

        /* === OVERLAY & RESPONSIVE (SAMA PERSIS) === */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999; }
        .sidebar-overlay.active { display: block; }

        @media (max-width: 992px) { .table-responsive { font-size: 12px; } th, td { padding: 10px 12px; } }
        @media (max-width: 768px) {
            .menu-toggle { display: block; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; width: 100%; }
            .container { padding: 12px; }
            .page-title { flex-direction: column; align-items: flex-start; }
            .page-title h2 { font-size: 17px; }
            .btn-group { width: 100%; }
            .btn { flex: 1; justify-content: center; }
            .modal-content { width: 95%; max-height: 95vh; }
            .modal-footer { flex-direction: column; }
            .modal-footer .btn { width: 100%; justify-content: center; }
            .modal-body.preview-body iframe { height: 400px; }
            table { min-width: 650px; }
            .action-buttons { flex-direction: column; }
        }
        @media (max-width: 480px) {
            .topbar { padding: 10px 12px; }
            .page-title { margin-bottom: 12px; }
            .btn { padding: 8px 16px; font-size: 12px; }
            table { min-width: 550px; font-size: 11px; }
            th, td { padding: 8px 10px; }
            .modal-body.preview-body iframe { height: 300px; }
        }
    </style>
</head>
<body>

<div class="wrapper">
    <!-- SIDEBAR (SAMA PERSIS DENGAN DASHBOARD) -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header"><h3>SIAKAD SMP</h3></div>
        <nav class="sidebar-nav">
            <a href="../dashboard.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="../siswa/index.php"><i class="fa-solid fa-graduation-cap"></i><span>Data Siswa</span></a>
            <a href="../guru/index.php"><i class="fa-solid fa-chalkboard-user"></i><span>Data Guru</span></a>
            <a href="../kelas/index.php"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
            <a href="../mapel/index.php"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
          
            <a href="../nilai/index.php"><i class="fa-solid fa-list-check"></i><span>Data Nilai</span></a>
            <a href="../pengumuman/index.php"><i class="fa-solid fa-bullhorn"></i><span>Pengumuman</span></a>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="../log_activity.php"><i class="fa-solid fa-clipboard-list"></i><span>Log Aktivitas</span></a>
            <a href="../users/list.php"><i class="fa-solid fa-users-gear"></i><span>Manajemen Akun</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <a href="../login.php?logout=true" class="logout-btn" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
                <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
            </a>
        </div>
    </div>
    
    <!-- OVERLAY -->
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    
    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle"><i class="fa-solid fa-bars"></i></button>
                <p class="greeting">👋 Halo, <strong><?= htmlspecialchars($_SESSION['user']) ?></strong></p>
            </div>
        </div>
        
        <div class="container">
            <div class="page-title">
                <h2><i class="fa-solid fa-book-open" style="font-size: 22px; color: #0056b3;"></i> Bahan Ajar</h2>
                <div class="btn-group">
                    <a href="index.php" class="btn btn-secondary"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
                    <?php if ($_SESSION['role'] === 'guru' && !empty($kelas_options)): ?>
                    <button class="btn btn-primary" onclick="openTambahModal()"><i class="fa-solid fa-plus"></i> Tambah Bahan</button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Info Mapel -->
            <div class="mapel-info">
                <h3><?= htmlspecialchars($mapel_data['nama_mapel']) ?></h3>
                <p><strong>Kelas:</strong> <?= htmlspecialchars($mapel_data['kelas_mapel'] ?? '-') ?></p>
                <p><strong>Guru Pengampu:</strong> <?= htmlspecialchars($mapel_data['nama_guru'] ?? '-') ?></p>
            </div>

            <!-- Alerts -->
            <?php if ($success === 'added'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Bahan ajar berhasil ditambahkan!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Bahan ajar berhasil dihapus!</div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <!-- Table -->
            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th width="5%" class="text-center">No</th>
                                <th width="25%">Judul</th>
                                <th width="25%">Deskripsi</th>
                                <th width="12%">File</th>
                                <th width="15%">Diupload</th>
                                <th width="18%" class="text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            if ($bahan_list->num_rows > 0):
                                while ($bahan = $bahan_list->fetch_assoc()): 
                                    $file_ext = !empty($bahan['file_path']) ? strtoupper(pathinfo($bahan['file_path'], PATHINFO_EXTENSION)) : '';
                                    $can_preview = canPreview($bahan['file_path']);
                                    $file_exists = fileExists($bahan['file_path']);
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($bahan['judul']) ?></strong></td>
                                <td><?= htmlspecialchars($bahan['deskripsi'] ?? '-') ?></td>
                                <td>
                                    <?php if (!empty($bahan['file_path']) && $file_exists): ?>
                                        <span class="file-badge">
                                            <i class="fa-solid fa-file-<?= $file_ext == 'PDF' ? 'pdf' : ($file_ext == 'PPTX' || $file_ext == 'PPT' ? 'powerpoint' : ($file_ext == 'DOCX' || $file_ext == 'DOC' ? 'word' : 'excel')) ?>"></i> 
                                            <?= $file_ext ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #999;">-</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= formatTanggal($bahan['created_at']) ?></td>
                                <td class="text-center">
                                    <div class="action-buttons">
                                        <?php if (!empty($bahan['file_path']) && $file_exists): ?>
                                            <?php if ($can_preview): ?>
                                            <button class="btn btn-sm btn-info" onclick="openPreviewModal('<?= htmlspecialchars($bahan['file_path']) ?>', '<?= htmlspecialchars($bahan['judul']) ?>')" title="Preview">
                                                <i class="fa-solid fa-eye"></i>
                                            </button>
                                            <?php endif; ?>
                                            <a href="download_bahan.php?id=<?= $bahan['id_bahan'] ?>" class="btn btn-sm btn-success" title="Download">
                                                <i class="fa-solid fa-download"></i>
                                            </a>
                                        <?php endif; ?>
                                        <?php if ($_SESSION['role'] === 'guru' && in_array($bahan['id_kelas'], $guru_class_ids)): ?>
                                        <a href="?id_mapel=<?= $id_mapel ?>&hapus=<?= $bahan['id_bahan'] ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Yakin ingin menghapus bahan ajar ini?')"
                                           title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; else: ?>
                            <tr><td colspan="6" class="text-center" style="padding: 30px; color: #999;">Belum ada bahan ajar.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL PREVIEW -->
<div id="previewModal" class="modal-overlay">
    <div class="modal-content preview">
        <div class="modal-header">
            <h3><i class="fa-solid fa-eye"></i> <span id="previewTitle">Preview</span></h3>
            <button class="modal-close" onclick="closePreviewModal()">&times;</button>
        </div>
        <div class="modal-body preview-body">
            <iframe id="previewFrame" src=""></iframe>
        </div>
        <div class="modal-footer">
            <a id="downloadLink" href="" download class="btn btn-success"><i class="fa-solid fa-download"></i> Download</a>
            <button class="btn btn-secondary" onclick="closePreviewModal()">Tutup</button>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH (HANYA GURU) -->
<?php if ($_SESSION['role'] === 'guru'): ?>
<div id="tambahModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Bahan Ajar</h3>
            <button class="modal-close" onclick="closeTambahModal()">&times;</button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data">
            <div class="modal-body">
                <div class="form-group">
                    <label>Judul:</label>
                    <input type="text" name="judul" class="form-control" placeholder="Contoh: RPP Bab 1" required>
                </div>
                <div class="form-group">
                    <label>Deskripsi:</label>
                    <textarea name="deskripsi" class="form-control" rows="3" placeholder="Deskripsi singkat..."></textarea>
                </div>
                <div class="form-group">
                    <label>Kelas:</label>
                    <select name="id_kelas" class="form-control" required>
                        <option value="">Pilih kelas...</option>
                        <?php foreach ($kelas_options as $kelas): ?>
                            <option value="<?= $kelas['id_kelas'] ?>" <?= isset($_POST['id_kelas']) && $_POST['id_kelas'] == $kelas['id_kelas'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($kelas['nama_kelas']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Upload File:</label>
                    <div class="file-input-wrapper">
                        <input type="file" name="file_bahan" id="file_bahan" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx" required>
                        <label for="file_bahan" class="file-input-label" id="fileLabel">
                            <i class="fa-solid fa-cloud-upload-alt"></i> Klik pilih file
                        </label>
                    </div>
                    <small class="form-hint">Format: PDF, DOC, PPT, XLS (Max 10MB)</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTambahModal()">Batal</button>
                <button type="submit" name="tambah_bahan" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
// Sidebar Toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay?.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });

// Preview Modal
function openPreviewModal(filePath, title) {
    document.getElementById('previewTitle').textContent = title;
    document.getElementById('previewFrame').src = '../' + filePath;
    document.getElementById('downloadLink').href = '../' + filePath;
    document.getElementById('previewModal').classList.add('active');
}
function closePreviewModal() {
    document.getElementById('previewModal').classList.remove('active');
    document.getElementById('previewFrame').src = '';
}
document.getElementById('previewModal')?.addEventListener('click', e => { if(e.target===this) closePreviewModal(); });

// Tambah Modal
function openTambahModal(){ document.getElementById('tambahModal').classList.add('active'); }
function closeTambahModal(){ document.getElementById('tambahModal').classList.remove('active'); }
document.getElementById('tambahModal')?.addEventListener('click', e => { if(e.target===this) closeTambahModal(); });

// File input label update
document.getElementById('file_bahan')?.addEventListener('change', function() {
    const label = document.getElementById('fileLabel');
    if (this.files && this.files[0]) {
        label.innerHTML = '<i class="fa-solid fa-file"></i> ' + this.files[0].name;
        label.style.borderColor = '#28a745';
        label.style.background = '#d4edda';
    }
});

// ESC key to close modals
document.addEventListener('keydown', e => { 
    if(e.key==='Escape'){ 
        closePreviewModal(); 
        closeTambahModal(); 
    } 
});
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>