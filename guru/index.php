<?php
require_once '../includes/session_validation.php';
requireRoles(['admin', 'guru']);

include '../config.php';
include '../includes/log_activity.php';

// Query guru dengan LEFT JOIN untuk mendapatkan data mapel dan kelas
$guru_query = $conn->query("
    SELECT g.*, 
           GROUP_CONCAT(DISTINCT m.nama_mapel SEPARATOR ', ') as mapel_diampu,
           GROUP_CONCAT(DISTINCT k.nama_kelas SEPARATOR ', ') as kelas_diampu
    FROM guru g
    LEFT JOIN guru_mapel gm ON g.id_guru = gm.id_guru
    LEFT JOIN mapel m ON gm.id_mapel = m.id_mapel
    LEFT JOIN kelas k ON gm.id_kelas = k.id_kelas
    GROUP BY g.id_guru
    ORDER BY g.nama ASC
");

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES TAMBAH GURU (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_guru'])) {
    $nip = trim($_POST['nip']);
    $nama = trim($_POST['nama']);
    $alamat = trim($_POST['alamat']);
    $no_hp = trim($_POST['no_hp'] ?? '');
    
    if (empty($nip) || empty($nama)) {
        $error_msg = "NIP dan Nama wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ?");
        $check->bind_param("s", $nip);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "NIP sudah terdaftar!";
        } else {
            $stmt = $conn->prepare("INSERT INTO guru (nip, nama, alamat, no_hp) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssss", $nip, $nama, $alamat, $no_hp);
            
            if ($stmt->execute()) {
                header("Location: index.php?status=added");
                exit();
            } else {
                $error_msg = "Gagal: " . $stmt->error;
            }
        }
        $check->close();
    }
}

// ✅ PROSES IMPORT CSV GURU (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_guru'])) {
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
                fgetcsv($handle, 0, $delimiter);
                
                $row = 1;
                while (($data = fgetcsv($handle, 0, $delimiter)) !== FALSE) {
                    $row++;
                    
                    if (count($data) < 2) {
                        $errors[] = "Baris $row: Kolom tidak lengkap";
                        $error_count++;
                        continue;
                    }
                    
                    $nip = trim($data[0]);
                    $nama = trim($data[1]);
                    $alamat = isset($data[2]) ? trim($data[2]) : '';
                    $no_hp = isset($data[3]) ? trim($data[3]) : '';
                    
                    if (empty($nip) || empty($nama)) {
                        $errors[] = "Baris $row: NIP/Nama kosong";
                        $error_count++;
                        continue;
                    }
                    
                    $stmt_cek = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ?");
                    $stmt_cek->bind_param("s", $nip);
                    $stmt_cek->execute();
                    
                    if ($stmt_cek->get_result()->num_rows > 0) {
                        $errors[] = "Baris $row: NIP $nip sudah ada";
                        $error_count++;
                        $stmt_cek->close();
                        continue;
                    }
                    $stmt_cek->close();
                    
                    $stmt_insert = $conn->prepare("INSERT INTO guru (nip, nama, alamat, no_hp) VALUES (?, ?, ?, ?)");
                    $stmt_insert->bind_param("ssss", $nip, $nama, $alamat, $no_hp);
                    
                    if ($stmt_insert->execute()) {
                        $success_count++;
                    } else {
                        $errors[] = "Baris $row: Gagal insert";
                        $error_count++;
                    }
                    $stmt_insert->close();
                }
                
                fclose($handle);
                
                if (!empty($errors)) {
                    $_SESSION['import_errors'] = array_slice($errors, 0, 10);
                }
                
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

// ✅ PROSES EDIT GURU (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_guru'])) {
    $id = (int)$_POST['id_guru'];
    $nip = trim($_POST['nip']);
    $nama = trim($_POST['nama']);
    $alamat = trim($_POST['alamat']);
    $no_hp = trim($_POST['no_hp'] ?? '');
    
    if (empty($nip) || empty($nama)) {
        $error_msg = "NIP dan Nama wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ? AND id_guru != ?");
        $check->bind_param("si", $nip, $id);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "NIP sudah digunakan oleh guru lain!";
        } else {
            $stmt = $conn->prepare("UPDATE guru SET nip=?, nama=?, alamat=?, no_hp=? WHERE id_guru=?");
            $stmt->bind_param("ssssi", $nip, $nama, $alamat, $no_hp, $id);
            
            if ($stmt->execute()) {
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Mengubah data guru: $nama", 'guru');
                }
                header("Location: index.php?status=updated");
                exit();
            } else {
                $error_msg = "Gagal update: " . $stmt->error;
            }
        }
        $check->close();
    }
}

// ✅ PROSES HAPUS GURU (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $stmt = $conn->prepare("DELETE FROM guru WHERE id_guru = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: index.php?status=deleted");
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Data Guru - SIAKAD SMP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f5f7fa; overflow-x: hidden; }
        .wrapper { display: flex; min-height: 100vh; width: 100%; }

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

        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 1000px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        
        .badge { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; margin: 2px; background: #e3f2fd; color: #1976d2; }
        .no-data { color: #999; font-style: italic; font-size: 12px; }

        .btn { padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: white; font-weight: 500; transition: background 0.2s; }
        .btn-primary { background: #007bff; } .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; } .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; } .btn-warning:hover { background: #e0a800; }
        .btn-danger { background: #dc3545; } .btn-danger:hover { background: #c82333; }
        .btn-secondary { background: #6c757d; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 750px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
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
        textarea.form-control { resize: vertical; min-height: 70px; }
        
        .file-input-wrapper { position: relative; overflow: hidden; display: inline-block; width: 100%; }
        .file-input-wrapper input[type=file] { position: absolute; left: -9999px; }
        .file-input-label { display: block; padding: 9px 12px; border: 2px dashed #ced4da; border-radius: 6px; text-align: center; cursor: pointer; transition: all 0.2s; font-size: 13px; color: #6c757d; }
        .file-input-label:hover { border-color: #007bff; background: #f8f9fa; }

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
            table { min-width: 800px; }
            .action-buttons { flex-direction: column; }
        }

        /* === PRINT STYLES - HANYA CETAK TABEL === */
        @media print {
            /* Sembunyikan semua elemen yang tidak perlu */
            .sidebar,
            .topbar,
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
            
            /* Sembunyikan kolom AKSI di tabel */
            th:nth-child(7),
            td:nth-child(7),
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
            <a href="index.php" class="active"><i class="fa-solid fa-chalkboard-user"></i><span>Data Guru</span></a>
            <a href="../kelas/index.php"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
            <a href="../mapel/index.php"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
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
                <h2><i class="fa-solid fa-chalkboard-user" style="font-size: 22px; color: #0056b3;"></i> Data Guru</h2>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="btn-group">
                    <button class="btn btn-info" onclick="cetakData()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <button class="btn btn-primary" onclick="openTambahModal()"><i class="fa-solid fa-plus"></i> Tambah Guru</button>
                    <button class="btn btn-success" onclick="openImportModal()"><i class="fa-solid fa-file-import"></i> Import Data</button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Header untuk Print (hanya muncul saat dicetak) -->
            <div class="print-header">
                <h1>LAPORAN DATA GURU</h1>
                <p>SMP AL-MANSHURIYAH CIMANGGU</p>
                <p>Dicetak pada: <?= date('d/m/Y H:i') ?></p>
            </div>

            <!-- Alerts -->
            <?php if ($success === 'added'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data guru berhasil ditambahkan!</div>
            <?php elseif ($success === 'updated'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data guru berhasil diperbarui!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data guru berhasil dihapus!</div>
            <?php elseif ($success === 'mengajar_updated'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data mengajar berhasil diperbarui!</div>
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
                                <th width="12%">NIP</th>
                                <th width="20%">NAMA LENGKAP</th>
                                <th width="15%">MAPEL DIAMPU</th>
                                <th width="15%">KELAS DIAMPU</th>
                                <th width="18%">ALAMAT</th>
                                <th width="10%" class="text-center">NO. HP</th>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <th width="5%" class="text-center no-print">AKSI</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1;
                            while ($g = $guru_query->fetch_assoc()): 
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($g['nip']) ?></td>
                                <td><strong><?= htmlspecialchars($g['nama']) ?></strong></td>
                                <td>
                                    <?php if (!empty($g['mapel_diampu'])): ?>
                                        <?php foreach(explode(', ', $g['mapel_diampu']) as $mapel): ?>
                                            <span class="badge"><?= htmlspecialchars($mapel) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?><span class="no-data">-</span><?php endif; ?>
                                </td>
                                <td>
                                    <?php if (!empty($g['kelas_diampu'])): ?>
                                        <?php foreach(explode(', ', $g['kelas_diampu']) as $kelas): ?>
                                            <span class="badge" style="background:#fff3e0;color:#f57c00"><?= htmlspecialchars($kelas) ?></span>
                                        <?php endforeach; ?>
                                    <?php else: ?><span class="no-data">-</span><?php endif; ?>
                                </td>
                                <td><?= htmlspecialchars($g['alamat'] ?? '-') ?></td>
                                <td class="text-center"><?= htmlspecialchars($g['no_hp'] ?? '-') ?></td>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <td class="text-center no-print">
                                    <div class="action-buttons" style="flex-direction: column; gap: 4px;">
                                        <button class="btn btn-sm btn-info" onclick="openMengajarModal(<?= $g['id_guru'] ?>, '<?= addslashes($g['nama']) ?>', '<?= addslashes($g['nip']) ?>')" title="Atur Mengajar">
                                            <i class="fa-solid fa-chalkboard"></i> Atur
                                        </button>
                                        <button class="btn btn-sm btn-warning btn-edit-modal" 
                                                data-id="<?= $g['id_guru'] ?>"
                                                data-nip="<?= htmlspecialchars($g['nip']) ?>"
                                                data-nama="<?= htmlspecialchars($g['nama']) ?>"
                                                data-alamat="<?= htmlspecialchars($g['alamat'] ?? '') ?>"
                                                data-hp="<?= htmlspecialchars($g['no_hp'] ?? '') ?>"
                                                title="Edit">
                                            <i class="fa-solid fa-pen"></i> Edit
                                        </button>
                                        <a href="hapus.php?id=<?= $g['id_guru'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus?')" title="Hapus">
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
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Data Guru</h3>
            <button class="modal-close" onclick="closeTambahModal()">&times;</button>
        </div>
        <form method="POST" action="" id="tambahForm">
            <input type="hidden" name="tambah_guru" value="1">
            <div class="modal-body">
                <div class="form-group"><label>NIP:</label><input type="text" name="nip" class="form-control" required></div>
                <div class="form-group"><label>Nama Lengkap:</label><input type="text" name="nama" class="form-control" required></div>
                <div class="form-group"><label>Alamat:</label><textarea name="alamat" class="form-control"></textarea></div>
                <div class="form-group"><label>No. HP:</label><input type="tel" name="no_hp" class="form-control"></div>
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
    <div class="modal-content" style="max-width: 600px;">
        <div class="modal-header">
            <h3><i class="fa-solid fa-file-import"></i> Import Data Guru</h3>
            <button class="modal-close" onclick="closeImportModal()">&times;</button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" id="importForm">
            <input type="hidden" name="import_guru" value="1">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:15px; font-size:12px; padding:12px;">
                    <strong><i class="fa-solid fa-info-circle"></i> Format CSV:</strong> nip,nama,alamat,no_hp
                </div>
                <div style="background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:10px; margin-bottom:15px; font-family:monospace; font-size:11px;">
                    <strong>nip,nama,alamat,no_hp</strong><br>
                    19870101...,Ahmad Fauzi,Jl. Merdeka,0812...<br>
                    19870102...,Siti Nur,Jl. Sudirman,0813...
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
    <div class="modal-content" style="max-width: 500px;">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen"></i> Edit Data Guru</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST" action="" id="editForm">
            <input type="hidden" name="id_guru" id="edit_id_guru">
            <input type="hidden" name="update_guru" value="1">
            <div class="modal-body">
                <div class="form-group"><label>NIP:</label><input type="text" name="nip" id="edit_nip" class="form-control" required></div>
                <div class="form-group"><label>Nama Lengkap:</label><input type="text" name="nama" id="edit_nama" class="form-control" required></div>
                <div class="form-group"><label>Alamat:</label><textarea name="alamat" id="edit_alamat" class="form-control"></textarea></div>
                <div class="form-group"><label>No. HP:</label><input type="tel" name="no_hp" id="edit_hp" class="form-control"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Batal</button>
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-save"></i> Update</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL ATUR MENGAJAR (CHECKLIST) -->
<div id="mengajarModal" class="modal-overlay">
    <div class="modal-content" style="max-width: 850px;">
        <div class="modal-header">
            <h3><i class="fa-solid fa-chalkboard-user"></i> Atur Mengajar</h3>
            <button class="modal-close" onclick="closeMengajarModal()">&times;</button>
        </div>
        <div class="modal-body">
            <div style="margin-bottom:20px; padding:12px; background:#f8f9fa; border-radius:8px; border-left:4px solid #007bff;">
                <strong id="mengajar_guru_nama" style="font-size:15px;"></strong> 
                <span style="color:#666; font-size:13px;">(NIP: <span id="mengajar_guru_nip"></span>)</span>
            </div>
            
            <input type="hidden" id="mengajar_id_guru">

            <div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:20px;">
                <div>
                    <label style="font-weight:600; margin-bottom:8px; display:block; color:#333;"><i class="fa-solid fa-book"></i> Pilih Mata Pelajaran:</label>
                    <div style="max-height:150px; overflow-y:auto; border:1px solid #dee2e6; border-radius:6px; padding:10px; background:#fff;">
                        <?php 
                        $mapel_list = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
                        while($m = $mapel_list->fetch_assoc()): 
                        ?>
                        <label style="display:flex; align-items:center; gap:8px; padding:6px; cursor:pointer; border-bottom:1px solid #f0f0f0;">
                            <input type="checkbox" name="mapel[]" value="<?= $m['id_mapel'] ?>" class="mapel-check" onchange="generateKombinasi()">
                            <span><?= htmlspecialchars($m['nama_mapel']) ?></span>
                        </label>
                        <?php endwhile; ?>
                    </div>
                </div>
                
                <div>
                    <label style="font-weight:600; margin-bottom:8px; display:block; color:#333;"><i class="fa-solid fa-school"></i> Pilih Kelas:</label>
                    <div style="max-height:150px; overflow-y:auto; border:1px solid #dee2e6; border-radius:6px; padding:10px; background:#fff;">
                        <?php 
                        $kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");
                        while($k = $kelas_list->fetch_assoc()): 
                        ?>
                        <label style="display:flex; align-items:center; gap:8px; padding:6px; cursor:pointer; border-bottom:1px solid #f0f0f0;">
                            <input type="checkbox" name="kelas[]" value="<?= $k['id_kelas'] ?>" class="kelas-check" onchange="generateKombinasi()">
                            <span><?= htmlspecialchars($k['nama_kelas']) ?></span>
                        </label>
                        <?php endwhile; ?>
                    </div>
                </div>
            </div>
            
            <div style="margin-bottom:15px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                    <label style="font-weight:600; color:#333;"><i class="fa-solid fa-list-check"></i> Preview Kombinasi:</label>
                    <span id="kombinasi_count" style="font-size:12px; color:#666; background:#e9ecef; padding:2px 8px; border-radius:10px;">0 kombinasi</span>
                </div>
                <div id="kombinasi_preview" style="max-height:200px; overflow-y:auto; display:flex; flex-wrap:wrap; gap:8px; padding:10px; background:#f8f9fa; border-radius:6px; min-height:60px;">
                    <div style="width:100%; text-align:center; color:#999; padding:15px; font-style:italic;">Centang mapel dan kelas untuk generate kombinasi</div>
                </div>
            </div>
            
            <div style="text-align:right; padding-top:10px; border-top:1px solid #dee2e6;">
                <button type="button" class="btn btn-secondary" onclick="closeMengajarModal()" style="margin-right:8px;">Batal</button>
                <button type="button" class="btn btn-success" id="btn_simpan_mengajar" onclick="simpanKombinasi()" disabled>
                    <i class="fa-solid fa-save"></i> Simpan Semua
                </button>
            </div>
        </div>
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

// Modal Functions
function openTambahModal(){document.getElementById('tambahModal').classList.add('active')}
function closeTambahModal(){document.getElementById('tambahModal').classList.remove('active');document.getElementById('tambahForm').reset()}
function openImportModal(){document.getElementById('importModal').classList.add('active')}
function closeImportModal(){document.getElementById('importModal').classList.remove('active');document.getElementById('importForm').reset();document.getElementById('fileLabel').innerHTML='<i class="fa-solid fa-cloud-upload-alt"></i> Klik pilih file'}
function closeEditModal(){document.getElementById('editModal').classList.remove('active')}
function closeMengajarModal(){document.getElementById('mengajarModal').classList.remove('active');}

function updateFileName(input) {
    const label = document.getElementById('fileLabel');
    if (input.files && input.files[0]) {
        label.innerHTML = '<i class="fa-solid fa-file"></i> ' + input.files[0].name;
        label.style.borderColor = '#28a745';
        label.style.background = '#d4edda';
    }
}

// Edit Modal
document.querySelectorAll('.btn-edit-modal').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id_guru').value = this.dataset.id;
        document.getElementById('edit_nip').value = this.dataset.nip;
        document.getElementById('edit_nama').value = this.dataset.nama;
        document.getElementById('edit_alamat').value = this.dataset.alamat;
        document.getElementById('edit_hp').value = this.dataset.hp;
        document.getElementById('editModal').classList.add('active');
    });
});

// === LOGIC ATUR MENGAJAR (CHECKLIST) ===
let currentKombinasi = [];

function openMengajarModal(id_guru, nama, nip) {
    document.getElementById('mengajar_id_guru').value = id_guru;
    document.getElementById('mengajar_guru_nama').textContent = nama;
    document.getElementById('mengajar_guru_nip').textContent = nip;
    document.getElementById('mengajarModal').classList.add('active');
    
    document.querySelectorAll('.mapel-check, .kelas-check').forEach(cb => cb.checked = false);
    currentKombinasi = [];
    updatePreview();
}

function generateKombinasi() {
    const mapelChecked = Array.from(document.querySelectorAll('.mapel-check:checked')).map(cb => ({
        id: cb.value,
        name: cb.parentElement.querySelector('span').textContent
    }));
    
    const kelasChecked = Array.from(document.querySelectorAll('.kelas-check:checked')).map(cb => ({
        id: cb.value,
        name: cb.parentElement.querySelector('span').textContent
    }));
    
    currentKombinasi = [];
    
    if (mapelChecked.length > 0 && kelasChecked.length > 0) {
        mapelChecked.forEach(m => {
            kelasChecked.forEach(k => {
                currentKombinasi.push({ mapel_id: m.id, mapel_name: m.name, kelas_id: k.id, kelas_name: k.name });
            });
        });
    }
    updatePreview();
}

function updatePreview() {
    const previewContainer = document.getElementById('kombinasi_preview');
    document.getElementById('kombinasi_count').textContent = currentKombinasi.length + ' kombinasi';
    document.getElementById('btn_simpan_mengajar').disabled = currentKombinasi.length === 0;
    
    if (currentKombinasi.length === 0) {
        previewContainer.innerHTML = '<div style="width:100%; text-align:center; color:#999; padding:15px; font-style:italic;">Centang mapel dan kelas untuk generate kombinasi</div>';
    } else {
        previewContainer.innerHTML = '';
        currentKombinasi.forEach((item, index) => {
            const div = document.createElement('div');
            div.style.cssText = 'display:inline-flex; align-items:center; gap:6px; padding:6px 10px; background:#fff; border:1px solid #dee2e6; border-radius:6px; font-size:12px;';
            div.innerHTML = `
                <span style="background:#e3f2fd; color:#1976d2; padding:2px 6px; border-radius:4px; font-weight:600;">${item.mapel_name}</span>
                <span style="color:#999;">•</span>
                <span style="background:#fff3e0; color:#f57c00; padding:2px 6px; border-radius:4px; font-weight:600;">${item.kelas_name}</span>
                <button type="button" onclick="hapusKombinasi(${index})" style="background:none; border:none; color:#dc3545; cursor:pointer; font-weight:bold; margin-left:4px;">×</button>
            `;
            previewContainer.appendChild(div);
        });
    }
}

function hapusKombinasi(index) {
    currentKombinasi.splice(index, 1);
    updatePreview();
}

async function simpanKombinasi() {
    if (currentKombinasi.length === 0) return;
    const id_guru = document.getElementById('mengajar_id_guru').value;
    const btn = document.getElementById('btn_simpan_mengajar');
    
    btn.disabled = true;
    btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Menyimpan...';
    
    let saved = 0;
    for (const item of currentKombinasi) {
        try {
            const res = await fetch('simpan_kombinasi.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({ id_guru, id_mapel: item.mapel_id, id_kelas: item.kelas_id })
            });
            const data = await res.json();
            if(data.success) saved++;
        } catch(e) {}
    }
    
    btn.disabled = false;
    btn.innerHTML = '<i class="fa-solid fa-save"></i> Simpan Semua';
    alert(`Berhasil menyimpan ${saved} kombinasi!`);
    closeMengajarModal();
    location.reload();
}

// Close modal on outside click
document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', e => { if(e.target===modal) modal.classList.remove('active'); });
});

// ESC key to close modals
document.addEventListener('keydown', e => { if(e.key==='Escape'){ closeTambahModal(); closeEditModal(); closeImportModal(); closeMengajarModal() }});

setTimeout(() => {
    const alert = document.querySelector('.alert-success, .alert-info, .alert-danger');
    if(alert){ alert.style.transition='opacity 0.5s'; alert.style.opacity='0'; setTimeout(()=>alert.remove(), 500) }
}, 5000);
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>