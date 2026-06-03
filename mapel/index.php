<?php
require_once '../includes/session_validation.php';
requireRoles(['admin', 'guru']);

include '../config.php';
include '../includes/log_activity.php';

// Query Mapel dengan relasi Guru dan Kelas
$sql_mapel = "SELECT m.id_mapel, m.nama_mapel,
                     GROUP_CONCAT(DISTINCT k.nama_kelas ORDER BY k.nama_kelas SEPARATOR ', ') AS kelas_mapel,
                     GROUP_CONCAT(DISTINCT g.nama ORDER BY g.nama SEPARATOR ', ') AS guru_pengampu
              FROM mapel m
              LEFT JOIN guru_mapel gm ON m.id_mapel = gm.id_mapel
              LEFT JOIN kelas k ON gm.id_kelas = k.id_kelas
              LEFT JOIN guru g ON gm.id_guru = g.id_guru
              GROUP BY m.id_mapel
              ORDER BY m.nama_mapel ASC";

$mapel_query = $conn->query($sql_mapel);

$kelas_list = [];
$kelas_result = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");
if ($kelas_result) {
    while ($row = $kelas_result->fetch_assoc()) {
        $kelas_list[] = $row;
    }
}

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES TAMBAH MAPEL (HANYA ADMIN) - DENGAN LOG
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_mapel'])) {
    $nama_mapel = trim($_POST['nama_mapel']);
    
    if (empty($nama_mapel)) {
        $error_msg = "Nama mapel wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ?");
        $check->bind_param("s", $nama_mapel);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "Mapel sudah ada!";
        } else {
            $stmt = $conn->prepare("INSERT INTO mapel (nama_mapel) VALUES (?)");
            $stmt->bind_param("s", $nama_mapel);
            
            if ($stmt->execute()) {
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Menambah mapel: $nama_mapel", 'mapel');
                }
                header("Location: index.php?status=added");
                exit();
            } else {
                $error_msg = "Gagal menyimpan: " . $stmt->error;
            }
        }
        $check->close();
    }
}

// ✅ PROSES IMPORT CSV MAPEL (HANYA ADMIN) - DENGAN LOG
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_mapel'])) {
    if (isset($_FILES['file_import']) && $_FILES['file_import']['error'] == 0) {
        $filename = $_FILES['file_import']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if ($ext === 'csv') {
            $success_count = 0;
            $error_count = 0;
            $errors = [];
            
            $file = $_FILES['file_import']['tmp_name'];
            $handle = fopen($file, 'r');
            
            if ($handle) {
                $first_line = fgets($handle);
                $delimiter = (strpos($first_line, ';') !== false) ? ';' : ',';
                
                rewind($handle);
                fgetcsv($handle, 0, $delimiter); // Skip header
                
                $row = 1;
                while (($data = fgetcsv($handle, 0, $delimiter)) !== FALSE) {
                    $row++;
                    if (count($data) < 1) {
                        $errors[] = "Baris $row: Kolom tidak lengkap. Format: nama_mapel";
                        $error_count++;
                        continue;
                    }
                    
                    $nama_mapel = trim($data[0]);
                    if (empty($nama_mapel)) {
                        $errors[] = "Baris $row: Nama mapel kosong";
                        $error_count++;
                        continue;
                    }
                    
                    $stmt_cek = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ?");
                    $stmt_cek->bind_param("s", $nama_mapel);
                    $stmt_cek->execute();
                    
                    if ($stmt_cek->get_result()->num_rows > 0) {
                        $errors[] = "Baris $row: Mapel $nama_mapel sudah ada";
                        $error_count++;
                        $stmt_cek->close();
                        continue;
                    }
                    $stmt_cek->close();
                    
                    $stmt_insert = $conn->prepare("INSERT INTO mapel (nama_mapel) VALUES (?)");
                    $stmt_insert->bind_param("s", $nama_mapel);
                    
                    if ($stmt_insert->execute()) {
                        $success_count++;
                    } else {
                        $errors[] = "Baris $row: Gagal insert";
                        $error_count++;
                    }
                    $stmt_insert->close();
                }
                
                fclose($handle);
                
                // ✅ CATAT IMPORT KE LOG AKTIVITAS (sekali saja di akhir)
                if ($success_count > 0 && function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Import $success_count data mapel via CSV", 'mapel');
                }
                
                if (!empty($errors)) $_SESSION['import_errors'] = array_slice($errors, 0, 10);
                header("Location: index.php?status=imported&success=$success_count&error=$error_count");
                exit();
            } else {
                $error_msg = "Gagal membuka file CSV!";
            }
        } else {
            $error_msg = "Format file tidak didukung. Silakan gunakan CSV.";
        }
    } else {
        $error_msg = "Silakan pilih file untuk diimport!";
    }
}

// ✅ PROSES EDIT MAPEL (HANYA ADMIN) - DENGAN LOG
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_mapel'])) {
    $id_mapel = (int)$_POST['id_mapel'];
    $nama_mapel = trim($_POST['nama_mapel']);
    
    if (empty($nama_mapel)) {
        $error_msg = "Nama mapel wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ? AND id_mapel != ?");
        $check->bind_param("si", $nama_mapel, $id_mapel);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "Mapel sudah ada!";
        } else {
            $stmt = $conn->prepare("UPDATE mapel SET nama_mapel=? WHERE id_mapel=?");
            $stmt->bind_param("si", $nama_mapel, $id_mapel);
            
            if ($stmt->execute()) {
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Mengubah mapel: $nama_mapel", 'mapel');
                }
                header("Location: index.php?status=updated");
                exit();
            } else {
                $error_msg = "Gagal update!";
            }
        }
        $check->close();
    }
}

// ✅ PROSES HAPUS MAPEL (HANYA ADMIN) - DENGAN LOG
if ($_SESSION['role'] === 'admin' && isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    
    // Ambil nama mapel sebelum dihapus agar bisa dicatat di log
    $stmt_name = $conn->prepare("SELECT nama_mapel FROM mapel WHERE id_mapel = ?");
    $stmt_name->bind_param("i", $id);
    $stmt_name->execute();
    $res_name = $stmt_name->get_result();
    $nama_mapel_hapus = "Mapel ID $id";
    if ($res_name->num_rows > 0) {
        $nama_mapel_hapus = $res_name->fetch_assoc()['nama_mapel'];
    }
    $stmt_name->close();

    $stmt = $conn->prepare("DELETE FROM mapel WHERE id_mapel = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();

    // ✅ CATAT KE LOG AKTIVITAS
    if (function_exists('logActivity')) {
        logActivity($_SESSION['id'], "Menghapus mapel: $nama_mapel_hapus", 'mapel');
    }
    
    header("Location: index.php?status=deleted");
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Data Mapel - SIAKAD SMP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* === GLOBAL RESET === */
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f5f7fa; overflow-x: hidden; }
        .wrapper { display: flex; min-height: 100vh; width: 100%; }

        /* === SIDEBAR === */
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

        /* === MAIN CONTENT === */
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

        /* === TABLE === */
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 700px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        
        .badge { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; margin: 2px; background: #e3f2fd; color: #1976d2; }
        .no-data { color: #999; font-style: italic; font-size: 12px; }

        /* === BUTTONS === */
        .btn { padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: white; font-weight: 500; transition: background 0.2s; }
        .btn-primary { background: #007bff; } .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; } .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; } .btn-warning:hover { background: #e0a800; }
        .btn-danger { background: #dc3545; } .btn-danger:hover { background: #c82333; }
        .btn-secondary { background: #6c757d; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        /* === ALERTS === */
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        /* === MODAL === */
        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 500px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; border-bottom: 1px solid #e9ecef; }
        .modal-header h3 { margin: 0; color: #333; font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .modal-header h3 i { color: #007bff; }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: #6c757d; padding: 0; line-height: 1; }
        .modal-body { padding: 16px 18px; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 18px; background: #f8f9fa; border-top: 1px solid #e9ecef; border-radius: 0 0 10px 10px; }

        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #333; font-size: 13px; }
        .form-control, .form-select { width: 100%; padding: 9px 12px; border: 1px solid #ced4da; border-radius: 6px; box-sizing: border-box; font-size: 13px; }
        .form-control:focus, .form-select:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.15); }

        .action-buttons { display: flex; gap: 4px; }
        .error-details { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 6px; padding: 10px; margin-top: 10px; font-size: 12px; }
        .error-details summary { cursor: pointer; color: #856404; font-weight: 600; }
        .error-details ul { margin: 8px 0 0 20px; }

        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999; }
        .sidebar-overlay.active { display: block; }

        @media (max-width: 768px) {
            .menu-toggle { display: block; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; width: 100%; }
            .container { padding: 12px; }
            .page-title { flex-direction: column; align-items: flex-start; }
            .btn-group { width: 100%; }
            .btn { flex: 1; justify-content: center; }
            .modal-content { width: 95%; max-height: 95vh; }
            .modal-footer { flex-direction: column; }
            .modal-footer .btn { width: 100%; justify-content: center; }
            table { min-width: 550px; }
            .action-buttons { flex-direction: column; }
        }

        /* === PRINT STYLES - HANYA CETAK TABEL === */
        @media print {
            /* Sembunyikan semua elemen yang tidak perlu */
            .sidebar,
            .topbar,
            .btn-group,
            .action-buttons,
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
                font-size: 10px !important;
                min-width: auto !important;
            }
            
            thead { background: #f0f0f0 !important; }
            th { 
                background: #333 !important; 
                color: white !important; 
                padding: 8px !important; 
                border: 1px solid #000 !important;
                font-size: 10px !important;
            }
            td { 
                padding: 6px 8px !important; 
                border: 1px solid #ccc !important; 
                color: #000 !important;
                font-size: 9px !important;
            }
            
            /* Badge untuk print */
            .badge { 
                border: 1px solid #333 !important; 
                color: #000 !important;
                background: transparent !important;
                padding: 2px 6px !important;
            }
            
            /* Header laporan */
            .print-header {
                display: block !important;
                text-align: center;
                margin-bottom: 20px;
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
            }
            .print-header h1 {
                font-size: 16px !important;
                margin: 0 0 5px 0 !important;
                color: #000 !important;
            }
            .print-header p {
                font-size: 10px !important;
                margin: 2px 0 !important;
                color: #333 !important;
            }
        }
        
        /* Header untuk print (hidden di screen) */
        .print-header { display: none; }
    </style>
</head>
<body>

<div class="wrapper">
    <!-- SIDEBAR -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header"><h3>SIAKAD SMP</h3></div>
        <nav class="sidebar-nav">
            <a href="../dashboard.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="../siswa/index.php"><i class="fa-solid fa-graduation-cap"></i><span>Data Siswa</span></a>
            <a href="../guru/index.php"><i class="fa-solid fa-chalkboard-user"></i><span>Data Guru</span></a>
            <a href="../kelas/index.php"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
            <a href="index.php" class="active"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
            <a href="../nilai/index.php"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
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
                <h2><i class="fa-solid fa-book" style="font-size: 22px; color: #0056b3;"></i> Data Mata Pelajaran</h2>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="btn-group">
                    <button class="btn btn-info" onclick="cetakData()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <button class="btn btn-primary" onclick="openTambahModal()"><i class="fa-solid fa-plus"></i> Tambah Mapel</button>
                    <button class="btn btn-success" onclick="openImportModal()"><i class="fa-solid fa-file-import"></i> Import Data</button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Header untuk Print (hanya muncul saat dicetak) -->
            <div class="print-header">
                <h1>LAPORAN DATA MATA PELAJARAN</h1>
                <p>SMP AL-MANSHURIYAH CIMANGGU</p>
                <p>Dicetak pada: <?= date('d/m/Y H:i') ?></p>
            </div>

            <!-- Alerts -->
            <?php if ($success === 'added'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data mapel berhasil ditambahkan!</div>
            <?php elseif ($success === 'updated'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data mapel berhasil diperbarui!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data mapel berhasil dihapus!</div>
            <?php elseif ($success === 'imported'): ?>
                <?php if (($_GET['success'] ?? 0) > 0): ?>
                    <div class="alert alert-success">
                        <i class="fa-solid fa-circle-check"></i> 
                        <strong>Import Berhasil!</strong><br>
                        ✅ <?= $_GET['success'] ?> data berhasil diimport<br>
                        ❌ <?= $_GET['error'] ?? 0 ?> data gagal
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger">
                        <i class="fa-solid fa-circle-exclamation"></i> 
                        <strong>Import Gagal!</strong><br>
                        <?php if (isset($_SESSION['import_errors']) && !empty($_SESSION['import_errors'])): ?>
                            <details class="error-details">
                                <summary>🔍 Lihat detail error</summary>
                                <ul>
                                    <?php foreach ($_SESSION['import_errors'] as $err): ?>
                                        <li><?= htmlspecialchars($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                            <?php unset($_SESSION['import_errors']); ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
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
                                <th width="5%" class="text-center">NO</th>
                                <th width="25%">NAMA MAPEL</th>
                                <th width="25%">KELAS DIAMPU</th>
                                <th width="25%">GURU PENGAMPU</th>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <th width="20%" class="text-center no-print">AKSI</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no=1; while($m=$mapel_query->fetch_assoc()): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($m['nama_mapel']) ?></strong></td>
                                <td>
                                    <?php if (!empty($m['kelas_mapel'])): ?>
                                        <span class="badge"><?= htmlspecialchars($m['kelas_mapel']) ?></span>
                                    <?php else: ?><span class="no-data">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($m['guru_pengampu'])): ?>
                                        <?php foreach(explode(', ', $m['guru_pengampu']) as $guru): ?>
                                            <span class="badge" style="background:#fff3e0;color:#f57c00"><?= htmlspecialchars($guru) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?><span class="no-data">-</span><?php endif; ?>
                                </td>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <td class="text-center no-print">
                                    <div class="action-buttons" style="justify-content:center">
                                        <a href="bahan_ajar.php?id_mapel=<?= $m['id_mapel'] ?>" class="btn btn-sm btn-info" title="Bahan Ajar"><i class="fa-solid fa-book-open"></i></a>
                                        <button class="btn btn-sm btn-warning btn-edit-modal" 
                                                data-id="<?= $m['id_mapel'] ?>"
                                                data-nama="<?= htmlspecialchars($m['nama_mapel']) ?>"
                                                title="Edit">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <a href="?hapus=<?= $m['id_mapel'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus data mapel ini?')">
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

<?php if ($_SESSION['role'] === 'admin'): ?>
<!-- MODAL TAMBAH -->
<div id="tambahModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Mata Pelajaran</h3>
            <button class="modal-close" onclick="closeTambahModal()">&times;</button>
        </div>
        <form method="POST" action="" id="tambahForm">
            <input type="hidden" name="tambah_mapel" value="1">
            <div class="modal-body">
                <div class="form-group"><label>Nama Mapel:</label><input type="text" name="nama_mapel" class="form-control" placeholder="Contoh: Matematika" required></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTambahModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL IMPORT -->
<div id="importModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-file-import"></i> Import Data Mapel</h3>
            <button class="modal-close" onclick="closeImportModal()">&times;</button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" id="importForm">
            <input type="hidden" name="import_mapel" value="1">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:15px; font-size:12px; padding:12px;">
                    <strong><i class="fa-solid fa-info-circle"></i> Format CSV:</strong> nama_mapel
                </div>
                <div style="background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:10px; margin-bottom:15px; font-family:monospace; font-size:11px;">
                    <strong>nama_mapel</strong><br>
                    Matematika<br>
                    Bahasa Indonesia<br>
                    Bahasa Inggris
                </div>
                <div class="form-group">
                    <label>Pilih File CSV:</label>
                    <div class="file-input-wrapper">
                        <input type="file" name="file_import" id="file_import" accept=".csv" required onchange="updateFileName(this)">
                        <label for="file_import" class="file-input-label" id="fileLabel"><i class="fa-solid fa-cloud-upload-alt"></i> Klik pilih file</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeImportModal()">Batal</button>
                <button type="submit" class="btn btn-success"><i class="fa-solid fa-upload"></i> Import</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT -->
<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen"></i> Edit Mata Pelajaran</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST" action="" id="editForm">
            <input type="hidden" name="id_mapel" id="edit_id_mapel">
            <input type="hidden" name="update_mapel" value="1">
            <div class="modal-body">
                <div class="form-group"><label>Nama Mapel:</label><input type="text" name="nama_mapel" id="edit_nama_mapel" class="form-control" required></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Batal</button>
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-save"></i> Update</button>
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

// Fungsi Cetak Data
function cetakData() {
    window.print();
}

function openTambahModal(){document.getElementById('tambahModal').classList.add('active')}
function closeTambahModal(){document.getElementById('tambahModal').classList.remove('active');document.getElementById('tambahForm').reset()}
function openImportModal(){document.getElementById('importModal').classList.add('active')}
function closeImportModal(){document.getElementById('importModal').classList.remove('active');document.getElementById('importForm').reset();document.getElementById('fileLabel').innerHTML='<i class="fa-solid fa-cloud-upload-alt"></i> Klik pilih file'}
function closeEditModal(){document.getElementById('editModal').classList.remove('active')}

function updateFileName(input) {
    const label = document.getElementById('fileLabel');
    if (input.files && input.files[0]) {
        label.innerHTML = '<i class="fa-solid fa-file"></i> ' + input.files[0].name;
        label.style.borderColor = '#28a745';
        label.style.background = '#d4edda';
    }
}

document.querySelectorAll('.btn-edit-modal').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id_mapel').value = this.dataset.id;
        document.getElementById('edit_nama_mapel').value = this.dataset.nama;
        document.getElementById('editModal').classList.add('active');
    });
});

document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', e => { if(e.target===modal) modal.classList.remove('active'); });
});

document.addEventListener('keydown', e => { if(e.key==='Escape'){ closeTambahModal(); closeEditModal(); closeImportModal() }});

setTimeout(() => {
    const alert = document.querySelector('.alert-success, .alert-info, .alert-danger');
    if(alert){ alert.style.transition='opacity 0.5s'; alert.style.opacity='0'; setTimeout(()=>alert.remove(), 500) }
}, 5000);
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>