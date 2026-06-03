<?php
require_once '../includes/session_validation.php';
requireAdmin();

include '../config.php';
include '../includes/log_activity.php';

// ✅ PROSES TAMBAH USER BARU
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_user'])) {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    $status = isset($_POST['status']) ? $_POST['status'] : 'aktif';
    $id_guru = isset($_POST['id_guru']) && !empty($_POST['id_guru']) ? (int)$_POST['id_guru'] : null;
    $id_siswa = isset($_POST['id_siswa']) && !empty($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : null;
    
    // Validasi sederhana
    if (empty($username) || empty($password) || empty($role)) {
        $error_msg = "Username, password, dan role wajib diisi!";
    } else {
        // Cek username duplikat
        $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $check->bind_param("s", $username);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "Username sudah terdaftar!";
        } else {
            // Cek apakah Guru/Siswa sudah punya akun
            if ($role === 'guru' && $id_guru) {
                $acc_check = $conn->prepare("SELECT id FROM users WHERE id_guru = ?");
                $acc_check->bind_param("i", $id_guru);
                $acc_check->execute();
                if ($acc_check->get_result()->num_rows > 0) $error_msg = "Guru ini sudah memiliki akun!";
                $acc_check->close();
            } elseif ($role === 'siswa' && $id_siswa) {
                $acc_check = $conn->prepare("SELECT id FROM users WHERE id_siswa = ?");
                $acc_check->bind_param("i", $id_siswa);
                $acc_check->execute();
                if ($acc_check->get_result()->num_rows > 0) $error_msg = "Siswa ini sudah memiliki akun!";
                $acc_check->close();
            }
            
            if (!isset($error_msg)) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("INSERT INTO users (username, password, role, status, id_guru, id_siswa, created_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                $stmt->bind_param("ssssii", $username, $hashed_password, $role, $status, $id_guru, $id_siswa);
                
                if ($stmt->execute()) {
                    logActivity($_SESSION['id'], "Menambah user baru: $username", 'users');
                    header("Location: list.php?status=added"); exit();
                } else {
                    $error_msg = "Gagal menyimpan: " . $stmt->error;
                }
            }
        }
        $check->close();
    }
}

// ✅ PROSES EDIT USER (DIPINDAHKAN KEMARI AGAR TIDAK PERLU HALAMAN BARU)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_user'])) {
    $id = (int)$_POST['user_id'];
    $username = trim($_POST['username']);
    $password = $_POST['password']; // Kosong jika tidak diubah
    $role = $_POST['role'];
    $status = $_POST['status'];
    $id_guru = isset($_POST['id_guru']) && !empty($_POST['id_guru']) ? (int)$_POST['id_guru'] : null;
    $id_siswa = isset($_POST['id_siswa']) && !empty($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : null;

    // Cek username duplikat (kecuali user itu sendiri)
    $check = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
    $check->bind_param("si", $username, $id);
    $check->execute();
    if ($check->get_result()->num_rows > 0) {
        $error_msg = "Username sudah digunakan user lain!";
    } else {
        // Validasi Guru/Siswa yang sama tidak boleh dipakai akun lain
        if ($role === 'guru' && $id_guru) {
            $acc_check = $conn->prepare("SELECT id FROM users WHERE id_guru = ? AND id != ?");
            $acc_check->bind_param("ii", $id_guru, $id);
            $acc_check->execute();
            if ($acc_check->get_result()->num_rows > 0) $error_msg = "Guru ini sudah digunakan akun lain!";
            $acc_check->close();
        } elseif ($role === 'siswa' && $id_siswa) {
            $acc_check = $conn->prepare("SELECT id FROM users WHERE id_siswa = ? AND id != ?");
            $acc_check->bind_param("ii", $id_siswa, $id);
            $acc_check->execute();
            if ($acc_check->get_result()->num_rows > 0) $error_msg = "Siswa ini sudah digunakan akun lain!";
            $acc_check->close();
        }

        if (!isset($error_msg)) {
            if (!empty($password)) {
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET username=?, password=?, role=?, status=?, id_guru=?, id_siswa=? WHERE id=?");
                $stmt->bind_param("ssssiis", $username, $hashed_password, $role, $status, $id_guru, $id_siswa, $id);
            } else {
                $stmt = $conn->prepare("UPDATE users SET username=?, role=?, status=?, id_guru=?, id_siswa=? WHERE id=?");
                $stmt->bind_param("ssssis", $username, $role, $status, $id_guru, $id_siswa, $id);
            }
            
            if ($stmt->execute()) {
                logActivity($_SESSION['id'], "Mengupdate user: $username", 'users');
                header("Location: list.php?status=updated"); exit();
            } else {
                $error_msg = "Gagal update: " . $stmt->error;
            }
        }
    }
    $check->close();
}

// ✅ PROSES NONAKTIFKAN/AKTIFKAN
if (isset($_GET['action']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $action = $_GET['action'];
    if ($id == $_SESSION['id'] || $id == 1) {
        header("Location: list.php?error=cannot_change_admin"); exit();
    }
    $new_status = ($action === 'deactivate') ? 'nonaktif' : 'aktif';
    $stmt = $conn->prepare("UPDATE users SET status = ? WHERE id = ?");
    $stmt->bind_param("si", $new_status, $id);
    if ($stmt->execute()) {
        logActivity($_SESSION['id'], "Mengubah status user ID: $id", 'users');
        header("Location: list.php?status=updated"); exit();
    }
}

// ✅ QUERY DATA USER
$where = "1=1";
$params = []; $types = '';
if (isset($_GET['role']) && $_GET['role'] !== 'semua') { $where .= " AND role = ?"; $params[] = $_GET['role']; $types .= 's'; }
if (isset($_GET['filter_status']) && $_GET['filter_status'] !== 'semua') { $where .= " AND status = ?"; $params[] = $_GET['filter_status']; $types .= 's'; }
if (isset($_GET['search']) && !empty($_GET['search'])) { $where .= " AND username LIKE ?"; $params[] = "%{$_GET['search']}%"; $types .= 's'; }

$sql = "SELECT id, username, role, status, id_guru, id_siswa, created_at FROM users WHERE $where ORDER BY id ASC";
$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$users = $stmt->get_result();

// ✅ DATA GURU & SISWA UNTUK DROPDOWN
$guru_list = $conn->query("SELECT g.id_guru, g.nama, g.nip, u.id as user_id FROM guru g LEFT JOIN users u ON g.id_guru = u.id_guru ORDER BY g.nama");
$siswa_list = $conn->query("SELECT s.id_siswa, s.nama, s.nisn, k.nama_kelas, u.id as user_id FROM siswa s LEFT JOIN kelas k ON s.id_kelas = k.id_kelas LEFT JOIN users u ON s.id_siswa = u.id_siswa ORDER BY k.nama_kelas, s.nama");

// Statistik
$stats = ['admin' => ['aktif' => 0, 'nonaktif' => 0], 'guru' => ['aktif' => 0, 'nonaktif' => 0], 'siswa' => ['aktif' => 0, 'nonaktif' => 0]];
$stat_query = $conn->query("SELECT role, status, COUNT(*) as total FROM users GROUP BY role, status");
if ($stat_query) { while ($row = $stat_query->fetch_assoc()) { if (isset($stats[$row['role']])) $stats[$row['role']][$row['status']] = $row['total']; } }
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Manajemen Akun - SIAKAD SMP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* === GLOBAL STYLES (SAMA PERSIS DENGAN HALAMAN LAIN) === */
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

        .stats-container { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; margin-bottom: 16px; }
        .stat-card { background: white; border-radius: 10px; padding: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); border-left: 4px solid #28a745; }
        .stat-card.admin { border-left-color: #dc3545; }
        .stat-card.guru { border-left-color: #007bff; }
        .stat-card.siswa { border-left-color: #28a745; }
        .stat-card h4 { margin: 0 0 10px 0; font-size: 14px; font-weight: 700; color: #333; text-transform: uppercase; }
        .stat-card p { margin: 4px 0; font-size: 13px; color: #666; display: flex; justify-content: space-between; }
        .stat-card p strong { color: #333; font-weight: 600; }

        .filter-card { background: white; border-radius: 10px; padding: 16px; margin-bottom: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end; }
        
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 700px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; text-transform: uppercase; color: white; }
        .badge-role-admin { background: #dc3545; }
        .badge-role-guru { background: #007bff; }
        .badge-role-siswa { background: #28a745; }
        .badge-status-aktif { background: #28a745; }
        .badge-status-nonaktif { background: #6c757d; }

        .btn { padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: white; font-weight: 500; transition: background 0.2s; }
        .btn-primary { background: #007bff; } .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; } .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; } .btn-warning:hover { background: #e0a800; }
        .btn-danger { background: #dc3545; } .btn-danger:hover { background: #c82333; }
        .btn-secondary { background: #6c757d; } .btn-secondary:hover { background: #545b62; }
        .btn-warning-sm { background: #fd7e14; color: white; } .btn-warning-sm:hover { background: #e66a00; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 550px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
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
        .form-hint { display: block; font-size: 11px; color: #6c757d; margin-top: 3px; }
        .form-control:disabled, .form-select:disabled { background: #e9ecef; cursor: not-allowed; }
        
        .action-buttons { display: flex; gap: 4px; flex-wrap: wrap; }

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
            .stats-container { grid-template-columns: 1fr; }
            .filter-grid { grid-template-columns: 1fr; }
            .action-buttons { flex-direction: column; }
            .action-buttons .btn { width: 100%; justify-content: center; }
        }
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
            <a href="../mapel/index.php"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
            <a href="../nilai/index.php"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
            <a href="../pengumuman/index.php"><i class="fa-solid fa-bullhorn"></i><span>Pengumuman</span></a>
            <a href="../log_activity.php"><i class="fa-solid fa-clipboard-list"></i><span>Log Aktivitas</span></a>
            <a href="list.php" class="active"><i class="fa-solid fa-users-gear"></i><span>Manajemen Akun</span></a>
        </nav>
        <div class="sidebar-footer">
            <a href="../login.php?logout=true" class="logout-btn" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
                <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
            </a>
        </div>
    </div>
    
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    
    <div class="main-content">
        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle"><i class="fa-solid fa-bars"></i></button>
                <p class="greeting">👋 Halo, <strong><?= htmlspecialchars($_SESSION['user']) ?></strong></p>
            </div>
        </div>
        
        <div class="container">
            <div class="page-title">
                <h2><i class="fa-solid fa-users-gear" style="font-size: 22px; color: #0056b3;"></i> Manajemen Akun Pengguna</h2>
                <div class="btn-group no-print">
                    <button class="btn btn-info" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <button class="btn btn-primary" onclick="openTambahModal()"><i class="fa-solid fa-plus"></i> Tambah Akun</button>
                </div>
            </div>

            <!-- Statistics Cards -->
            <div class="stats-container">
                <div class="stat-card admin">
                    <h4><i class="fa-solid fa-user-shield"></i> Admin</h4>
                    <p>Aktif <strong><?= $stats['admin']['aktif'] ?></strong></p>
                    <p>Nonaktif <strong><?= $stats['admin']['nonaktif'] ?></strong></p>
                </div>
                <div class="stat-card guru">
                    <h4><i class="fa-solid fa-chalkboard-user"></i> Guru</h4>
                    <p>Aktif <strong><?= $stats['guru']['aktif'] ?></strong></p>
                    <p>Nonaktif <strong><?= $stats['guru']['nonaktif'] ?></strong></p>
                </div>
                <div class="stat-card siswa">
                    <h4><i class="fa-solid fa-graduation-cap"></i> Siswa</h4>
                    <p>Aktif <strong><?= $stats['siswa']['aktif'] ?></strong></p>
                    <p>Nonaktif <strong><?= $stats['siswa']['nonaktif'] ?></strong></p>
                </div>
            </div>

            <!-- Filter Card -->
            <div class="filter-card no-print">
                <form method="GET" class="filter-grid">
                    <div class="form-group">
                        <label>Filter Role:</label>
                        <select name="role" class="form-control">
                            <option value="semua" <?= (!isset($_GET['role']) || $_GET['role'] == 'semua') ? 'selected' : '' ?>>Semua Role</option>
                            <option value="admin" <?= (isset($_GET['role']) && $_GET['role'] == 'admin') ? 'selected' : '' ?>>Admin</option>
                            <option value="guru" <?= (isset($_GET['role']) && $_GET['role'] == 'guru') ? 'selected' : '' ?>>Guru</option>
                            <option value="siswa" <?= (isset($_GET['role']) && $_GET['role'] == 'siswa') ? 'selected' : '' ?>>Siswa</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Filter Status:</label>
                        <select name="filter_status" class="form-control">
                            <option value="semua" <?= (!isset($_GET['filter_status']) || $_GET['filter_status'] == 'semua') ? 'selected' : '' ?>>Semua Status</option>
                            <option value="aktif" <?= (isset($_GET['filter_status']) && $_GET['filter_status'] == 'aktif') ? 'selected' : '' ?>>Aktif</option>
                            <option value="nonaktif" <?= (isset($_GET['filter_status']) && $_GET['filter_status'] == 'nonaktif') ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Cari Username:</label>
                        <input type="text" name="search" class="form-control" placeholder="Cari..." value="<?= htmlspecialchars($_GET['search'] ?? '') ?>">
                    </div>
                    <div class="form-group" style="display:flex;gap:8px">
                        <button type="submit" class="btn btn-success" style="flex:1"><i class="fa-solid fa-search"></i> Cari</button>
                        <a href="list.php" class="btn btn-secondary" style="flex:1"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    </div>
                </form>
            </div>

            <!-- Alerts -->
            <?php if (isset($_GET['status']) && $_GET['status'] == 'added'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> User berhasil ditambahkan!</div>
            <?php endif; ?>
            <?php if (isset($_GET['status']) && $_GET['status'] == 'updated'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> Data user berhasil diperbarui!</div>
            <?php endif; ?>
            <?php if (isset($_GET['error']) && $_GET['error'] == 'cannot_change_admin'): ?>
                <div class="alert alert-danger no-print"><i class="fa-solid fa-circle-exclamation"></i> Tidak dapat mengubah status admin utama atau akun sendiri!</div>
            <?php endif; ?>
            <?php if (isset($error_msg)): ?>
                <div class="alert alert-danger no-print"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <!-- Table -->
            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th width="5%" class="text-center">No</th>
                                <th width="25%">Username</th>
                                <th width="12%">Role</th>
                                <th width="12%">Status</th>
                                <th width="20%">Dibuat Pada</th>
                                <th width="26%" class="text-center no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $no = 1; 
                            while($user = $users->fetch_assoc()): 
                                $role_lower = strtolower($user['role']);
                                $role_class = 'badge-role-siswa';
                                if ($role_lower === 'admin') $role_class = 'badge-role-admin';
                                elseif ($role_lower === 'guru') $role_class = 'badge-role-guru';
                                
                                $status_class = $user['status'] == 'aktif' ? 'badge-status-aktif' : 'badge-status-nonaktif';
                                $can_edit = !($user['id'] == 1 || ($user['role'] == 'admin' && $user['id'] == $_SESSION['id']));
                            ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td class="text-left"><strong><?= htmlspecialchars($user['username']) ?></strong></td>
                                <td class="text-center"><span class="badge <?= $role_class ?>"><?= htmlspecialchars($user['role']) ?></span></td>
                                <td class="text-center"><span class="badge <?= $status_class ?>"><?= htmlspecialchars($user['status']) ?></span></td>
                                <td class="text-center"><?= date('d M Y H:i', strtotime($user['created_at'])) ?></td>
                                <td class="text-center no-print">
                                    <div class="action-buttons" style="justify-content:center">
                                        <?php if ($can_edit): ?>
                                        <!-- TOMBOL EDIT DENGAN DATA ATRIBUT LENGKAP -->
                                        <button class="btn btn-sm btn-warning btn-edit-user" 
                                                data-id="<?= $user['id'] ?>"
                                                data-username="<?= htmlspecialchars($user['username']) ?>"
                                                data-role="<?= $user['role'] ?>"
                                                data-status="<?= $user['status'] ?>"
                                                data-id-guru="<?= $user['id_guru'] ?? '' ?>"
                                                data-id-siswa="<?= $user['id_siswa'] ?? '' ?>">
                                            <i class="fa-solid fa-pen"></i> Edit
                                        </button>
                                        
                                        <?php if ($user['status'] == 'aktif'): ?>
                                            <a href="?action=deactivate&id=<?= $user['id'] ?>" class="btn btn-sm btn-warning-sm" onclick="return confirm('Nonaktifkan user <?= htmlspecialchars($user['username']) ?>?')">
                                                <i class="fa-solid fa-user-xmark"></i> Nonaktif
                                            </a>
                                        <?php else: ?>
                                            <a href="?action=activate&id=<?= $user['id'] ?>" class="btn btn-sm btn-success" onclick="return confirm('Aktifkan kembali user <?= htmlspecialchars($user['username']) ?>?')">
                                                <i class="fa-solid fa-user-check"></i> Aktif
                                            </a>
                                        <?php endif; ?>
                                        <?php else: ?>
                                        <span style="color:#999;font-size:11px">Tidak bisa diubah</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            
                            <?php if ($users->num_rows == 0): ?>
                            <tr><td colspan="6" class="text-center" style="padding:30px;color:#999">Tidak ada data user ditemukan.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH USER -->
<div id="tambahModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-user-plus"></i> Tambah Akun Pengguna</h3>
            <button class="modal-close" onclick="closeTambahModal()">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="tambah_user" value="1">
            <div class="modal-body">
                <div class="form-group">
                    <label>Role:</label>
                    <select name="role" id="add_role" class="form-select" required onchange="toggleAddFields()">
                        <option value="">-- Pilih Role --</option>
                        <option value="admin">Admin</option>
                        <option value="guru">Guru</option>
                        <option value="siswa">Siswa</option>
                    </select>
                </div>
                
                <div class="form-group" id="add_guru_field" style="display:none">
                    <label>Pilih Guru:</label>
                    <select name="id_guru" id="add_id_guru" class="form-select">
                        <option value="">-- Pilih Guru --</option>
                        <?php $guru_list->data_seek(0); while($g = $guru_list->fetch_assoc()): ?>
                        <option value="<?= $g['id_guru'] ?>" <?= $g['user_id'] ? 'disabled style="color:#999"' : '' ?>>
                            <?= htmlspecialchars($g['nama']) ?> (<?= htmlspecialchars($g['nip']) ?>) 
                            <?= $g['user_id'] ? '- SUDAH PUNYA AKUN' : '' ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-group" id="add_siswa_field" style="display:none">
                    <label>Filter Kelas:</label>
                    <select id="add_filter_kelas" class="form-select" onchange="filterAddSiswa()">
                        <option value="">-- Semua Kelas --</option>
                        <!-- Kelas options will be added via JS or PHP loop -->
                    </select>
                </div>

                <div class="form-group" id="add_siswa_select_field" style="display:none">
                    <label>Pilih Siswa:</label>
                    <select name="id_siswa" id="add_id_siswa" class="form-select">
                        <option value="">-- Pilih Siswa --</option>
                        <?php $siswa_list->data_seek(0); while($s = $siswa_list->fetch_assoc()): ?>
                        <option value="<?= $s['id_siswa'] ?>" data-kelas="<?= $s['id_kelas'] ?>" <?= $s['user_id'] ? 'disabled style="color:#999"' : '' ?>>
                            <?= htmlspecialchars($s['nama']) ?> - <?= htmlspecialchars($s['nama_kelas']) ?> (<?= htmlspecialchars($s['nisn']) ?>)
                            <?= $s['user_id'] ? '- SUDAH PUNYA AKUN' : '' ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Username:</label>
                    <input type="text" name="username" class="form-control" placeholder="Masukkan username" required>
                </div>
                <div class="form-group">
                    <label>Password:</label>
                    <input type="password" name="password" class="form-control" placeholder="Masukkan password" required minlength="6">
                </div>
                <div class="form-group">
                    <label>Status:</label>
                    <select name="status" class="form-select">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTambahModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT USER (BARU) -->
<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen-to-square"></i> Edit Akun Pengguna</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="update_user" value="1">
            <input type="hidden" name="user_id" id="edit_user_id">
            <div class="modal-body">
                <div class="form-group">
                    <label>Role:</label>
                    <select name="role" id="edit_role" class="form-select" required onchange="toggleEditFields()">
                        <option value="admin">Admin</option>
                        <option value="guru">Guru</option>
                        <option value="siswa">Siswa</option>
                    </select>
                </div>
                
                <div class="form-group" id="edit_guru_field" style="display:none">
                    <label>Pilih Guru:</label>
                    <select name="id_guru" id="edit_id_guru" class="form-select">
                        <option value="">-- Pilih Guru --</option>
                        <?php $guru_list->data_seek(0); while($g = $guru_list->fetch_assoc()): ?>
                        <option value="<?= $g['id_guru'] ?>">
                            <?= htmlspecialchars($g['nama']) ?> (<?= htmlspecialchars($g['nip']) ?>)
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-group" id="edit_siswa_field" style="display:none">
                    <label>Filter Kelas:</label>
                    <select id="edit_filter_kelas" class="form-select" onchange="filterEditSiswa()">
                        <option value="">-- Semua Kelas --</option>
                    </select>
                </div>

                <div class="form-group" id="edit_siswa_select_field" style="display:none">
                    <label>Pilih Siswa:</label>
                    <select name="id_siswa" id="edit_id_siswa" class="form-select">
                        <option value="">-- Pilih Siswa --</option>
                        <?php $siswa_list->data_seek(0); while($s = $siswa_list->fetch_assoc()): ?>
                        <option value="<?= $s['id_siswa'] ?>" data-kelas="<?= $s['id_kelas'] ?>">
                            <?= htmlspecialchars($s['nama']) ?> - <?= htmlspecialchars($s['nama_kelas']) ?> (<?= htmlspecialchars($s['nisn']) ?>)
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label>Username:</label>
                    <input type="text" name="username" id="edit_username" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Password Baru:</label>
                    <input type="password" name="password" class="form-control" placeholder="Kosongkan jika tidak ingin mengubah password" minlength="6">
                    <small class="form-hint">Kosongkan jika tidak ingin mengubah password</small>
                </div>
                <div class="form-group">
                    <label>Status:</label>
                    <select name="status" id="edit_status" class="form-select">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Batal</button>
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-save"></i> Update</button>
            </div>
        </form>
    </div>
</div>

<script>
// Sidebar Toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay?.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });

// Modal Functions
function openTambahModal(){ 
    document.getElementById('tambahModal').classList.add('active'); 
    document.querySelector('#tambahModal form').reset();
    toggleAddFields();
}
function closeTambahModal(){ document.getElementById('tambahModal').classList.remove('active'); }

function closeEditModal(){ document.getElementById('editModal').classList.remove('active'); }

// === LOGIC MODAL TAMBAH ===
function toggleAddFields() {
    const role = document.getElementById('add_role').value;
    document.getElementById('add_guru_field').style.display = role === 'guru' ? 'block' : 'none';
    document.getElementById('add_siswa_field').style.display = role === 'siswa' ? 'block' : 'none';
    document.getElementById('add_siswa_select_field').style.display = role === 'siswa' ? 'block' : 'none';
    
    // Reset filter
    document.getElementById('add_filter_kelas').value = '';
    filterAddSiswa();
}

function filterAddSiswa() {
    const filterKelas = document.getElementById('add_filter_kelas').value;
    const siswaSelect = document.getElementById('add_id_siswa');
    const options = siswaSelect.getElementsByTagName('option');
    
    for (let i = 1; i < options.length; i++) {
        const kelas = options[i].getAttribute('data-kelas');
        options[i].style.display = (filterKelas === '' || kelas === filterKelas) ? 'block' : 'none';
    }
}

// === LOGIC MODAL EDIT ===
document.querySelectorAll('.btn-edit-user').forEach(btn => {
    btn.addEventListener('click', function() {
        const id = this.dataset.id;
        const username = this.dataset.username;
        const role = this.dataset.role;
        const status = this.dataset.status;
        const idGuru = this.dataset.idGuru;
        const idSiswa = this.dataset.idSiswa;

        document.getElementById('edit_user_id').value = id;
        document.getElementById('edit_username').value = username;
        document.getElementById('edit_role').value = role;
        document.getElementById('edit_status').value = status;
        
        toggleEditFields();

        // Set Guru/Siswa jika ada
        if (role === 'guru' && idGuru) document.getElementById('edit_id_guru').value = idGuru;
        if (role === 'siswa' && idSiswa) {
            document.getElementById('edit_id_siswa').value = idSiswa;
            // Trigger filter agar siswa terpilih terlihat
            const kelas = document.querySelector(`#edit_id_siswa option[value="${idSiswa}"]`).getAttribute('data-kelas');
            document.getElementById('edit_filter_kelas').value = kelas;
            filterEditSiswa();
        }

        document.getElementById('editModal').classList.add('active');
    });
});

function toggleEditFields() {
    const role = document.getElementById('edit_role').value;
    document.getElementById('edit_guru_field').style.display = role === 'guru' ? 'block' : 'none';
    document.getElementById('edit_siswa_field').style.display = role === 'siswa' ? 'block' : 'none';
    document.getElementById('edit_siswa_select_field').style.display = role === 'siswa' ? 'block' : 'none';
    
    // Populate filter kelas
    const filterSelect = document.getElementById('edit_filter_kelas');
    filterSelect.innerHTML = '<option value="">-- Semua Kelas --</option>';
    
    const allSiswa = document.querySelectorAll('#edit_id_siswa option[data-kelas]');
    const uniqueKelas = new Set();
    allSiswa.forEach(opt => {
        const k = opt.getAttribute('data-kelas');
        if(k) uniqueKelas.add(k);
    });
    
    uniqueKelas.forEach(k => {
        const opt = document.createElement('option');
        opt.value = k;
        opt.textContent = 'Kelas ' + k; // Sesuaikan jika nama kelas ada di variable lain
        filterSelect.appendChild(opt);
    });

    filterEditSiswa();
}

function filterEditSiswa() {
    const filterKelas = document.getElementById('edit_filter_kelas').value;
    const siswaSelect = document.getElementById('edit_id_siswa');
    const options = siswaSelect.getElementsByTagName('option');
    
    for (let i = 1; i < options.length; i++) {
        const kelas = options[i].getAttribute('data-kelas');
        options[i].style.display = (filterKelas === '' || kelas === filterKelas) ? 'block' : 'none';
    }
}

// Close modal on outside click
document.getElementById('tambahModal')?.addEventListener('click', e => { if(e.target.id==='tambahModal') closeTambahModal(); });
document.getElementById('editModal')?.addEventListener('click', e => { if(e.target.id==='editModal') closeEditModal(); });
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>