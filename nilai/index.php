<?php
require_once '../includes/session_validation.php';
requireRoles(['admin', 'guru', 'siswa']);

include '../config.php';
include '../includes/log_activity.php';

// Pastikan ID siswa ada di session untuk filter data siswa
if ($_SESSION['role'] === 'siswa' && !isset($_SESSION['id_siswa'])) {
    $stmt_user = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_user = ?");
    $stmt_user->bind_param("i", $_SESSION['id']);
    $stmt_user->execute();
    if ($stmt_user->get_result()->num_rows > 0) {
        $_SESSION['id_siswa'] = $stmt_user->get_result()->fetch_assoc()['id_siswa'];
    }
    $stmt_user->close();
}

// Pastikan ID guru tersedia untuk filter nilai guru
if ($_SESSION['role'] === 'guru' && empty($_SESSION['id_guru'])) {
    $stmt_guru = $conn->prepare("SELECT id_guru FROM guru WHERE id_user = ?");
    $stmt_guru->bind_param("i", $_SESSION['id']);
    $stmt_guru->execute();
    $result_guru = $stmt_guru->get_result();
    if ($result_guru->num_rows > 0) {
        $_SESSION['id_guru'] = $result_guru->fetch_assoc()['id_guru'];
    }
    $stmt_guru->close();
}

$search = $_GET['search'] ?? '';
$filter_kelas = $_GET['kelas'] ?? '';
$filter_semester = $_GET['semester'] ?? '';
$filter_tahun = $_GET['tahun'] ?? '';

// Build Query
$sql = "SELECT n.*, s.nisn, s.nama as nama_siswa, k.nama_kelas, m.nama_mapel 
        FROM nilai n
        LEFT JOIN siswa s ON n.id_siswa = s.id_siswa
        LEFT JOIN kelas k ON s.id_kelas = k.id_kelas
        LEFT JOIN mapel m ON n.id_mapel = m.id_mapel
        WHERE 1=1";
        
$params = [];
$types = '';

if ($search) { $sql .= " AND s.nama LIKE ?"; $params[] = "%$search%"; $types .= 's'; }
if ($filter_kelas) { $sql .= " AND k.id_kelas = ?"; $params[] = $filter_kelas; $types .= 'i'; }
if ($filter_semester) { $sql .= " AND n.semester = ?"; $params[] = $filter_semester; $types .= 's'; }
if ($filter_tahun) { $sql .= " AND n.tahun_ajaran = ?"; $params[] = $filter_tahun; $types .= 's'; }

// Jika Guru, HANYA tampilkan nilai untuk mapel dan kelas yang diampu
if ($_SESSION['role'] === 'guru') {
    $guru_id = isset($_SESSION['id_guru']) ? (int)$_SESSION['id_guru'] : 0;
    $sql .= " AND EXISTS (
        SELECT 1 FROM guru_mapel gm
        WHERE gm.id_guru = ?
          AND gm.id_mapel = n.id_mapel
          AND gm.id_kelas = s.id_kelas
    )";
    $params[] = $guru_id;
    $types .= 'i';
}

// Jika Siswa, HANYA tampilkan nilainya sendiri
if ($_SESSION['role'] === 'siswa') {
    $sql .= " AND n.id_siswa = ?";
    $params[] = $_SESSION['id_siswa'];
    $types .= 'i';
}

$sql .= " ORDER BY n.id_nilai DESC";

$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$nilai_list = $stmt->get_result();

if ($_SESSION['role'] === 'guru') {
    $guru_id = (int)$_SESSION['id_guru'];

    $mapel_stmt = $conn->prepare("SELECT DISTINCT m.id_mapel, m.nama_mapel FROM guru_mapel gm INNER JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? ORDER BY m.nama_mapel");
    $mapel_stmt->bind_param("i", $guru_id);
    $mapel_stmt->execute();
    $mapel_list = $mapel_stmt->get_result();
    $mapel_stmt->close();

    $kelas_stmt = $conn->prepare("SELECT DISTINCT k.id_kelas, k.nama_kelas FROM guru_mapel gm INNER JOIN kelas k ON gm.id_kelas = k.id_kelas WHERE gm.id_guru = ? ORDER BY k.nama_kelas");
    $kelas_stmt->bind_param("i", $guru_id);
    $kelas_stmt->execute();
    $kelas_list = $kelas_stmt->get_result();
    $kelas_stmt->close();

    $siswa_stmt = $conn->prepare("SELECT s.id_siswa, s.nisn, s.nama, s.id_kelas, k.nama_kelas FROM siswa s INNER JOIN kelas k ON s.id_kelas = k.id_kelas WHERE s.id_kelas IN (SELECT id_kelas FROM guru_mapel WHERE id_guru = ?) ORDER BY k.nama_kelas, s.nama");
    $siswa_stmt->bind_param("i", $guru_id);
    $siswa_stmt->execute();
    $siswa_list = $siswa_stmt->get_result();
    $siswa_stmt->close();
} else {
    $siswa_list = $conn->query("SELECT s.id_siswa, s.nisn, s.nama, s.id_kelas, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON s.id_kelas = k.id_kelas ORDER BY k.nama_kelas, s.nama");
    $mapel_list = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
    $kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");
}

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES TAMBAH NILAI (HANYA GURU)
if ($_SESSION['role'] === 'guru' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_nilai'])) {
    $id_siswa = (int)$_POST['id_siswa'];
    $id_mapel = (int)$_POST['id_mapel'];
    $t1 = isset($_POST['tugas1']) && $_POST['tugas1'] !== '' ? (int)$_POST['tugas1'] : null;
    $t2 = isset($_POST['tugas2']) && $_POST['tugas2'] !== '' ? (int)$_POST['tugas2'] : null;
    $t3 = isset($_POST['tugas3']) && $_POST['tugas3'] !== '' ? (int)$_POST['tugas3'] : null;
    $t4 = isset($_POST['tugas4']) && $_POST['tugas4'] !== '' ? (int)$_POST['tugas4'] : null;
    $t5 = isset($_POST['tugas5']) && $_POST['tugas5'] !== '' ? (int)$_POST['tugas5'] : null;
    $uts = isset($_POST['uts']) && $_POST['uts'] !== '' ? (int)$_POST['uts'] : null;
    $uas = isset($_POST['uas']) && $_POST['uas'] !== '' ? (int)$_POST['uas'] : null;
    $semester = $_POST['semester'];
    $tahun = $_POST['tahun'];

    $sum = 0; $count = 0;
    foreach([$t1,$t2,$t3,$t4,$t5,$uts,$uas] as $v) { if($v !== null){ $sum+=$v; $count++; } }
    $rata = $count > 0 ? $sum / $count : 0;

    if ($_SESSION['role'] === 'guru') {
        $auth = $conn->prepare("SELECT 1 FROM guru_mapel gm INNER JOIN siswa s ON gm.id_kelas = s.id_kelas WHERE gm.id_guru = ? AND gm.id_mapel = ? AND s.id_siswa = ? LIMIT 1");
        $auth->bind_param("iii", $_SESSION['id_guru'], $id_mapel, $id_siswa);
        $auth->execute();
        if ($auth->get_result()->num_rows === 0) {
            $error_msg = "Anda tidak memiliki izin untuk menambahkan nilai untuk mapel atau siswa ini.";
        }
        $auth->close();
    }

    if (!$error_msg) {
        $stmt = $conn->prepare("INSERT INTO nilai (id_siswa, id_mapel, tugas1, tugas2, tugas3, tugas4, tugas5, uts, uas, rata_rata, semester, tahun_ajaran) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $stmt->bind_param("iiiiiiiiiidss", $id_siswa, $id_mapel, $t1, $t2, $t3, $t4, $t5, $uts, $uas, $rata, $semester, $tahun);
        
        if ($stmt->execute()) {
            if (function_exists('logActivity')) logActivity($_SESSION['id'], "Menambah nilai siswa untuk id_siswa={$id_siswa} mapel_id={$id_mapel}", 'nilai');
            header("Location: index.php?status=added"); exit();
        } else {
            $error_msg = "Gagal menyimpan: " . $stmt->error;
        }
    }
}

// ✅ PROSES EDIT NILAI (HANYA GURU)
if ($_SESSION['role'] === 'guru' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_nilai'])) {
    $id = (int)$_POST['id_nilai'];
    $t1 = isset($_POST['tugas1']) && $_POST['tugas1'] !== '' ? (int)$_POST['tugas1'] : null;
    $t2 = isset($_POST['tugas2']) && $_POST['tugas2'] !== '' ? (int)$_POST['tugas2'] : null;
    $t3 = isset($_POST['tugas3']) && $_POST['tugas3'] !== '' ? (int)$_POST['tugas3'] : null;
    $t4 = isset($_POST['tugas4']) && $_POST['tugas4'] !== '' ? (int)$_POST['tugas4'] : null;
    $t5 = isset($_POST['tugas5']) && $_POST['tugas5'] !== '' ? (int)$_POST['tugas5'] : null;
    $uts = isset($_POST['uts']) && $_POST['uts'] !== '' ? (int)$_POST['uts'] : null;
    $uas = isset($_POST['uas']) && $_POST['uas'] !== '' ? (int)$_POST['uas'] : null;
    $semester = $_POST['semester']; $tahun = $_POST['tahun'];

    $sum = 0; $count = 0;
    foreach([$t1,$t2,$t3,$t4,$t5,$uts,$uas] as $v) { if($v !== null){ $sum+=$v; $count++; } }
    $rata = $count > 0 ? $sum / $count : 0;

    if ($_SESSION['role'] === 'guru') {
        $current_stmt = $conn->prepare("SELECT n.id_siswa, n.id_mapel, s.id_kelas FROM nilai n INNER JOIN siswa s ON n.id_siswa = s.id_siswa WHERE n.id_nilai = ?");
        $current_stmt->bind_param("i", $id);
        $current_stmt->execute();
        $current_result = $current_stmt->get_result();
        if ($current_result->num_rows === 0) {
            $error_msg = "Data nilai tidak ditemukan.";
        } else {
            $current = $current_result->fetch_assoc();
            $auth = $conn->prepare("SELECT 1 FROM guru_mapel gm WHERE gm.id_guru = ? AND gm.id_mapel = ? AND gm.id_kelas = ? LIMIT 1");
            $auth->bind_param("iii", $_SESSION['id_guru'], $current['id_mapel'], $current['id_kelas']);
            $auth->execute();
            if ($auth->get_result()->num_rows === 0) {
                $error_msg = "Anda tidak memiliki izin untuk memperbarui nilai ini.";
            }
            $auth->close();
        }
        $current_stmt->close();
    }

    if (!$error_msg) {
        $stmt = $conn->prepare("UPDATE nilai SET tugas1=?, tugas2=?, tugas3=?, tugas4=?, tugas5=?, uts=?, uas=?, rata_rata=?, semester=?, tahun_ajaran=? WHERE id_nilai=?");
        $stmt->bind_param("iiiiiiidssi", $t1, $t2, $t3, $t4, $t5, $uts, $uas, $rata, $semester, $tahun, $id);
        
        if ($stmt->execute()) {
            if (function_exists('logActivity')) logActivity($_SESSION['id'], "Mengupdate nilai siswa id_nilai={$id}", 'nilai');
            header("Location: index.php?status=updated"); exit();
        } else {
            $error_msg = "Gagal update: " . $stmt->error;
        }
    }
}

// ✅ PROSES HAPUS NILAI (HANYA GURU)
if ($_SESSION['role'] === 'guru' && isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $auth = $conn->prepare("SELECT 1 FROM nilai n INNER JOIN siswa s ON n.id_siswa = s.id_siswa INNER JOIN guru_mapel gm ON gm.id_mapel = n.id_mapel AND gm.id_kelas = s.id_kelas WHERE n.id_nilai = ? AND gm.id_guru = ? LIMIT 1");
    $auth->bind_param("ii", $id, $_SESSION['id_guru']);
    $auth->execute();
    if ($auth->get_result()->num_rows === 0) {
        header("Location: index.php?status=unauthorized");
        exit();
    }
    $auth->close();

    $stmt = $conn->prepare("DELETE FROM nilai WHERE id_nilai = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: index.php?status=deleted"); exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Data Nilai - SIAKAD SMP</title>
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

        /* === FILTER CARD - COMPACT === */
        .filter-card { 
            background: white; 
            border-radius: 10px; 
            padding: 16px; 
            margin-bottom: 16px; 
            box-shadow: 0 2px 8px rgba(0,0,0,0.06); 
        }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end; }
        
        /* === TABLE - COMPACT === */
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 1100px; font-size: 12px; }
        thead { background: #0056b3; color: white; }
        th { padding: 10px 8px; text-align: center; font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: 0.3px; white-space: nowrap; }
        td { padding: 10px 8px; border-bottom: 1px solid #eee; color: #333; text-align: center; }
        td:first-child, td:nth-child(2), td:nth-child(3), td:nth-child(4), td:nth-child(5) { text-align: left; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        
        .badge-nilai { 
            display: inline-block; 
            padding: 3px 8px; 
            border-radius: 4px; 
            font-size: 11px; 
            font-weight: 700; 
            background: #e3f2fd; 
            color: #1976d2; 
        }
        .badge-nilai.lulus { background: #d4edda; color: #155724; }
        .badge-nilai.tidak { background: #f8d7da; color: #721c24; }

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
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 700px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; border-bottom: 1px solid #e9ecef; }
        .modal-header h3 { margin: 0; color: #333; font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .modal-header h3 i { color: #007bff; }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: #6c757d; padding: 0; line-height: 1; }
        .modal-body { padding: 16px 18px; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 18px; background: #f8f9fa; border-top: 1px solid #e9ecef; border-radius: 0 0 10px 10px; }

        /* === FORM - COMPACT === */
        .form-group { margin-bottom: 12px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 4px; color: #333; font-size: 12px; }
        .form-control, .form-select { width: 100%; padding: 8px 10px; border: 1px solid #ced4da; border-radius: 6px; box-sizing: border-box; font-size: 13px; }
        .form-control:focus, .form-select:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.15); }
        .form-control[readonly] { background: #e9ecef; cursor: not-allowed; }
        .form-hint { display: block; font-size: 10px; color: #6c757d; margin-top: 2px; }
        
        .form-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; }
        .form-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

        /* === OVERLAY & RESPONSIVE (SAMA PERSIS) === */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999; }
        .sidebar-overlay.active { display: block; }

        @media (max-width: 992px) { 
            table { font-size: 11px; } 
            th, td { padding: 8px 6px; } 
        }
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
            .filter-grid { grid-template-columns: 1fr 1fr; }
            .form-grid { grid-template-columns: 1fr 1fr; }
            table { min-width: 900px; font-size: 10px; }
            th, td { padding: 6px 4px; }
        }
        @media (max-width: 480px) {
            .topbar { padding: 10px 12px; }
            .page-title { margin-bottom: 12px; }
            .btn { padding: 8px 12px; font-size: 12px; }
            .filter-grid { grid-template-columns: 1fr; }
            .form-grid { grid-template-columns: 1fr; }
            table { min-width: 800px; font-size: 9px; }
            th, td { padding: 5px 3px; }
        }
        
        /* === PRINT STYLES - HANYA CETAK TABEL (KONSISTEN DENGAN DATA KELAS) === */
        @media print {
            /* Sembunyikan semua elemen yang tidak perlu */
            .sidebar,
            .topbar,
            .filter-card,
            .btn-group,
            .action-buttons,
            .action-column,
            .no-print,
            .modal-overlay,
            .sidebar-overlay,
            .alert,
            .page-title h2 i,
            .btn {
                display: none !important;
            }
            
            /* Sembunyikan kolom AKSI (kolom terakhir) */
            th:last-child,
            td:last-child {
                display: none !important;
            }
            
            /* Reset layout untuk print */
            .wrapper { display: block; }
            .main-content { margin: 0 !important; width: 100% !important; padding: 0 !important; }
            .container { padding: 0 !important; max-width: 100% !important; }
            
            /* Tampilkan hanya judul dan tabel */
            .page-title { margin: 0 0 20px 0 !important; padding: 0 !important; }
            .page-title h2 { 
                font-size: 18px !important; 
                color: #000 !important; 
                margin: 0 !important;
                display: block !important;
            }
            
            /* Styling tabel untuk print */
            .table-card { 
                box-shadow: none !important; 
                border: none !important; 
                margin: 0 !important;
                background: transparent !important;
            }
            .table-responsive { overflow: visible !important; }
            
            table { 
                width: 100% !important; 
                border-collapse: collapse !important; 
                font-size: 8px !important; /* Lebih kecil agar semua kolom muat */
                min-width: auto !important;
            }
            
            thead { background: #f0f0f0 !important; }
            th { 
                background: #333 !important; 
                color: white !important; 
                padding: 6px 4px !important; 
                border: 1px solid #000 !important;
                font-size: 8px !important;
            }
            td { 
                padding: 4px 6px !important; 
                border: 1px solid #ccc !important; 
                color: #000 !important;
                font-size: 8px !important;
            }
            
            /* Badge untuk print */
            .badge-nilai { 
                border: 1px solid #333 !important; 
                color: #000 !important;
                background: transparent !important;
                padding: 2px 4px !important;
                font-size: 7px !important;
            }
            
            /* Header laporan */
            .print-header {
                display: block !important;
                text-align: center;
                margin-bottom: 15px;
                border-bottom: 2px solid #000;
                padding-bottom: 8px;
            }
            .print-header h1 {
                font-size: 14px !important;
                margin: 0 0 3px 0 !important;
                color: #000 !important;
            }
            .print-header p {
                font-size: 9px !important;
                margin: 1px 0 !important;
                color: #333 !important;
            }
            
            /* Paksa orientasi landscape jika diperlukan */
            @page {
                size: landscape;
                margin: 10mm;
            }
        }
        
        /* Header untuk print (hidden di screen) */
        .print-header { display: none; }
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
            <a href="index.php" class="active"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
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
                <h2><i class="fa-solid fa-chart-bar" style="font-size: 22px; color: #0056b3;"></i> Data Nilai Siswa</h2>
                <div class="btn-group">
                    <button class="btn btn-info" onclick="cetakData()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <?php if ($_SESSION['role'] === 'guru'): ?>
                    <button class="btn btn-primary" onclick="openTambah()"><i class="fa-solid fa-plus"></i> Tambah Nilai</button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Header untuk Print (hanya muncul saat dicetak) -->
            <div class="print-header">
                <h1>LAPORAN DATA NILAI SISWA</h1>
                <p>SMP AL-MANSHURIYAH CIMANGGU</p>
                <p>Dicetak pada: <?= date('d/m/Y H:i') ?></p>
            </div>

            <!-- Filter Card (Hanya untuk Admin/Guru) -->
            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
            <div class="filter-card no-print">
                <form method="GET" class="filter-grid">
                    <div class="form-group">
                        <label>Cari Nama:</label>
                        <input type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Nama siswa...">
                    </div>
                    <div class="form-group">
                        <label>Kelas:</label>
                        <select name="kelas" class="form-select">
                            <option value="">-- Semua --</option>
                            <?php $kelas_list->data_seek(0); while($k=$kelas_list->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas==$k['id_kelas']?'selected':'' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Semester:</label>
                        <select name="semester" class="form-select">
                            <option value="">-- Semua --</option>
                            <option value="ganjil" <?= $filter_semester=='ganjil'?'selected':'' ?>>Ganjil</option>
                            <option value="genap" <?= $filter_semester=='genap'?'selected':'' ?>>Genap</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tahun:</label>
                        <input type="text" name="tahun" class="form-control" value="<?= htmlspecialchars($filter_tahun) ?>" placeholder="2023/2024">
                    </div>
                    <div class="form-group" style="display:flex;gap:8px">
                        <button type="submit" class="btn btn-success" style="flex:1"><i class="fa-solid fa-search"></i> Cari</button>
                        <a href="index.php" class="btn btn-secondary" style="flex:1"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($success === 'added' || $success === 'updated'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> Berhasil disimpan!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> Berhasil dihapus!</div>
            <?php endif; ?>
            <?php if ($error_msg): ?>
                <div class="alert alert-danger no-print"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th width="4%">No</th>
                                <th width="10%">NISN</th>
                                <th width="15%">Nama</th>
                                <th width="8%">Kelas</th>
                                <th width="12%">Mapel</th>
                                <th width="5%">T1</th>
                                <th width="5%">T2</th>
                                <th width="5%">T3</th>
                                <th width="5%">T4</th>
                                <th width="5%">T5</th>
                                <th width="5%">UTS</th>
                                <th width="5%">UAS</th>
                                <th width="6%">Rata</th>
                                <th width="5%">Sem</th>
                                <th width="8%">Tahun</th>
                                <?php if ($_SESSION['role'] === 'guru'): ?>
                                <th width="7%" class="no-print">Aksi</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no=1; while($n=$nilai_list->fetch_assoc()): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($n['nisn']??'-') ?></td>
                                <td class="text-left"><strong><?= htmlspecialchars($n['nama_siswa']) ?></strong></td>
                                <td><?= htmlspecialchars($n['nama_kelas']??'-') ?></td>
                                <td class="text-left"><?= htmlspecialchars($n['nama_mapel']) ?></td>
                                <td><?= $n['tugas1']??'-' ?></td>
                                <td><?= $n['tugas2']??'-' ?></td>
                                <td><?= $n['tugas3']??'-' ?></td>
                                <td><?= $n['tugas4']??'-' ?></td>
                                <td><?= $n['tugas5']??'-' ?></td>
                                <td><?= $n['uts']??'-' ?></td>
                                <td><?= $n['uas']??'-' ?></td>
                                <td><span class="badge-nilai <?= $n['rata_rata']>=75?'lulus':'tidak' ?>"><?= number_format($n['rata_rata'],1) ?></span></td>
                                <td><?= ucfirst($n['semester']) ?></td>
                                <td><?= $n['tahun_ajaran'] ?></td>
                                <?php if ($_SESSION['role'] === 'guru'): ?>
                                <td class="no-print">
                                    <div class="action-buttons" style="justify-content:center;gap:3px">
                                        <button class="btn btn-sm btn-warning btn-edit" 
                                                data-id="<?= $n['id_nilai'] ?>"
                                                data-t1="<?= $n['tugas1']??'' ?>"
                                                data-t2="<?= $n['tugas2']??'' ?>"
                                                data-t3="<?= $n['tugas3']??'' ?>"
                                                data-t4="<?= $n['tugas4']??'' ?>"
                                                data-t5="<?= $n['tugas5']??'' ?>"
                                                data-uts="<?= $n['uts']??'' ?>"
                                                data-uas="<?= $n['uas']??'' ?>"
                                                data-sem="<?= $n['semester'] ?>"
                                                data-tahun="<?= $n['tahun_ajaran'] ?>"
                                                title="Edit">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <a href="?hapus=<?= $n['id_nilai'] ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Hapus data nilai ini?')"
                                           title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH & EDIT (HANYA GURU) -->
<?php if ($_SESSION['role'] === 'guru'): ?>
<div id="tambahModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Nilai</h3>
            <button class="modal-close" onclick="closeTambah()">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="tambah_nilai" value="1">
            <div class="modal-body">
                <!-- Filter Kelas untuk Siswa -->
                <div class="form-grid-2">
                    <div class="form-group">
                        <label>Filter Kelas:</label>
                        <select id="filter_kelas_tambah" class="form-select" onchange="filterSiswa('tambah')">
                            <option value="">-- Pilih Kelas --</option>
                            <?php $kelas_list->data_seek(0); while($k=$kelas_list->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endwhile; ?>
                        </select>
                        <small class="form-hint">Pilih kelas untuk memfilter siswa</small>
                    </div>
                    <div class="form-group">
                        <label>Mapel:</label>
                        <select name="id_mapel" class="form-select" required>
                            <option value="">-- Pilih Mapel --</option>
                            <?php $mapel_list->data_seek(0); while($m=$mapel_list->fetch_assoc()): ?>
                            <option value="<?= $m['id_mapel'] ?>"><?= htmlspecialchars($m['nama_mapel']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group" style="margin-top:12px">
                    <label>Siswa:</label>
                    <select name="id_siswa" id="siswa_tambah" class="form-select" required>
                        <option value="">-- Pilih Kelas Terlebih Dahulu --</option>
                    </select>
                </div>
                
                <div style="margin:16px 0;padding:12px;background:#f8f9fa;border-radius:6px">
                    <label style="font-weight:700;color:#333;margin-bottom:10px;display:block">Nilai Komponen</label>
                    <div class="form-grid">
                        <div class="form-group"><label>T1:</label><input type="number" name="tugas1" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>T2:</label><input type="number" name="tugas2" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>T3:</label><input type="number" name="tugas3" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>T4:</label><input type="number" name="tugas4" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>T5:</label><input type="number" name="tugas5" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>UTS:</label><input type="number" name="uts" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>UAS:</label><input type="number" name="uas" class="form-control val" min="0" max="100" placeholder="0-100"></div>
                        <div class="form-group"><label>Rata:</label><input type="text" id="rata" class="form-control" readonly style="font-weight:700"></div>
                    </div>
                </div>
                
                <div class="form-grid-2">
                    <div class="form-group">
                        <label>Semester:</label>
                        <select name="semester" class="form-select" required>
                            <option value="ganjil">Ganjil</option>
                            <option value="genap">Genap</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tahun Ajaran:</label>
                        <input type="text" name="tahun" class="form-control" placeholder="2023/2024" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTambah()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen"></i> Edit Nilai</h3>
            <button class="modal-close" onclick="closeEdit()">&times;</button>
        </div>
        <form method="POST">
            <input type="hidden" name="update_nilai" value="1">
            <input type="hidden" id="edit_id" name="id_nilai">
            <div class="modal-body">
                <div style="margin:0 0 16px 0;padding:12px;background:#f8f9fa;border-radius:6px">
                    <label style="font-weight:700;color:#333;margin-bottom:10px;display:block">Nilai Komponen</label>
                    <div class="form-grid">
                        <div class="form-group"><label>T1:</label><input type="number" id="e1" name="tugas1" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>T2:</label><input type="number" id="e2" name="tugas2" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>T3:</label><input type="number" id="e3" name="tugas3" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>T4:</label><input type="number" id="e4" name="tugas4" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>T5:</label><input type="number" id="e5" name="tugas5" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>UTS:</label><input type="number" id="euts" name="uts" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>UAS:</label><input type="number" id="euas" name="uas" class="form-control val" min="0" max="100"></div>
                        <div class="form-group"><label>Rata:</label><input type="text" id="erata" class="form-control" readonly style="font-weight:700"></div>
                    </div>
                </div>
                
                <div class="form-grid-2">
                    <div class="form-group">
                        <label>Semester:</label>
                        <select name="semester" id="esem" class="form-select" required>
                            <option value="ganjil">Ganjil</option>
                            <option value="genap">Genap</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Tahun Ajaran:</label>
                        <input type="text" name="tahun" id="etahun" class="form-control" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEdit()">Batal</button>
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-save"></i> Update</button>
            </div>
        </form>
    </div>
</div>

<!-- Data Siswa untuk JavaScript Filter -->
<script>
// Data siswa dari PHP untuk filtering
const siswaData = [
    <?php 
    $siswa_list->data_seek(0);
    $first = true;
    while($s = $siswa_list->fetch_assoc()): 
        if (!$first) echo ',';
        $first = false;
    ?>
    {
        id: <?= $s['id_siswa'] ?>,
        nama: "<?= addslashes($s['nama']) ?>",
        nisn: "<?= addslashes($s['nisn']) ?>",
        kelas: "<?= addslashes($s['nama_kelas'] ?? '-') ?>",
        id_kelas: <?= $s['id_kelas'] ?? 0 ?>
    }
    <?php endwhile; ?>
];
</script>
<?php endif; ?>

<script>
// Sidebar Toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay?.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });

// Modal Functions
function openTambah(){ 
    document.getElementById('tambahModal').classList.add('active'); 
    calcRata('#tambahModal'); 
    // Reset filter kelas
    document.getElementById('filter_kelas_tambah').value = '';
    document.getElementById('siswa_tambah').innerHTML = '<option value="">-- Pilih Kelas Terlebih Dahulu --</option>';
}
function closeTambah(){ document.getElementById('tambahModal').classList.remove('active'); }
function closeEdit(){ document.getElementById('editModal').classList.remove('active'); }

// Filter Siswa berdasarkan Kelas
function filterSiswa(modal) {
    const kelasId = document.getElementById('filter_kelas_' + modal).value;
    const siswaSelect = document.getElementById('siswa_' + modal);
    
    if (!kelasId) {
        siswaSelect.innerHTML = '<option value="">-- Pilih Kelas Terlebih Dahulu --</option>';
        return;
    }
    
    // Filter siswa berdasarkan kelas
    const filteredSiswa = siswaData.filter(s => s.id_kelas == kelasId);
    
    if (filteredSiswa.length === 0) {
        siswaSelect.innerHTML = '<option value="">-- Tidak Ada Siswa --</option>';
        return;
    }
    
    let options = '<option value="">-- Pilih Siswa --</option>';
    filteredSiswa.forEach(s => {
        options += `<option value="${s.id}">${s.nama} (${s.nisn})</option>`;
    });
    
    siswaSelect.innerHTML = options;
}

// Edit Button Handler
document.querySelectorAll('.btn-edit').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id').value = this.dataset.id;
        document.getElementById('e1').value = this.dataset.t1;
        document.getElementById('e2').value = this.dataset.t2;
        document.getElementById('e3').value = this.dataset.t3;
        document.getElementById('e4').value = this.dataset.t4;
        document.getElementById('e5').value = this.dataset.t5;
        document.getElementById('euts').value = this.dataset.uts;
        document.getElementById('euas').value = this.dataset.uas;
        document.getElementById('esem').value = this.dataset.sem;
        document.getElementById('etahun').value = this.dataset.tahun;
        calcRata('#editModal');
        document.getElementById('editModal').classList.add('active');
    });
});

// Auto-calc rata-rata
function calcRata(modalSelector) {
    let sum = 0, count = 0;
    document.querySelectorAll(`${modalSelector} .val`).forEach(input => {
        let val = parseFloat(input.value);
        if (!isNaN(val)) { sum += val; count++; }
    });
    const rataField = modalSelector === '#tambahModal' ? document.getElementById('rata') : document.getElementById('erata');
    rataField.value = count > 0 ? (sum / count).toFixed(1) : '';
}

// Input event listener for auto-calc
document.addEventListener('input', function(e) {
    if (e.target.classList.contains('val')) {
        if (e.target.closest('#tambahModal')) calcRata('#tambahModal');
        if (e.target.closest('#editModal')) calcRata('#editModal');
    }
});

// Fungsi Cetak Data
function cetakData() {
    window.print();
}

// Close modal on outside click
document.getElementById('tambahModal')?.addEventListener('click', e => { if(e.target.id==='tambahModal') closeTambah(); });
document.getElementById('editModal')?.addEventListener('click', e => { if(e.target.id==='editModal') closeEdit(); });

// ESC key to close modals
document.addEventListener('keydown', e => { 
    if(e.key==='Escape'){ closeTambah(); closeEdit(); } 
});
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>