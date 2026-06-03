<?php
require_once '../includes/session_validation.php';
requireRoles(['admin', 'guru']);

include '../config.php';
include '../includes/log_activity.php';

// ✅ Ambil data guru untuk dropdown
$guru_list = $conn->query("SELECT id_guru, nama FROM guru ORDER BY nama ASC");

$search = $_GET['search'] ?? '';

// ✅ Query dengan JOIN untuk menampilkan nama wali kelas
$sql = "SELECT k.*, COUNT(s.id_siswa) as jumlah_siswa, g.nama as nama_wali 
        FROM kelas k 
        LEFT JOIN guru g ON k.id_guru = g.id_guru 
        LEFT JOIN siswa s ON k.id_kelas = s.id_kelas 
        WHERE 1=1";

$params = [];
$types = '';

if ($search) { 
    $sql .= " AND (k.nama_kelas LIKE ? OR g.nama LIKE ?)"; 
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'ss'; 
}

$sql .= " GROUP BY k.id_kelas ORDER BY k.nama_kelas ASC";

$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$kelas_list = $stmt->get_result();

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES TAMBAH KELAS (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_kelas'])) {
    $nama_kelas = trim($_POST['nama_kelas']);
    $id_guru = isset($_POST['id_guru']) && $_POST['id_guru'] !== '' ? (int)$_POST['id_guru'] : null;
    
    if (empty($nama_kelas)) {
        $error_msg = "Nama kelas wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ?");
        $check->bind_param("s", $nama_kelas);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "Kelas sudah ada!";
        } else {
            $stmt = $conn->prepare("INSERT INTO kelas (nama_kelas, id_guru) VALUES (?, ?)");
            $stmt->bind_param("si", $nama_kelas, $id_guru);
            
            if ($stmt->execute()) {
                header("Location: index.php?status=added");
                exit();
            } else {
                $error_msg = "Gagal menyimpan: " . $stmt->error;
            }
        }
        $check->close();
    }
}

// ✅ PROSES EDIT KELAS (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_kelas'])) {
    $id = (int)$_POST['id_kelas'];
    $nama_kelas = trim($_POST['nama_kelas']);
    $id_guru = isset($_POST['id_guru']) && $_POST['id_guru'] !== '' ? (int)$_POST['id_guru'] : null;
    
    if (empty($nama_kelas)) {
        $error_msg = "Nama kelas wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ? AND id_kelas != ?");
        $check->bind_param("si", $nama_kelas, $id);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "Nama kelas sudah digunakan!";
        } else {
            $stmt = $conn->prepare("UPDATE kelas SET nama_kelas=?, id_guru=? WHERE id_kelas=?");
            $stmt->bind_param("sii", $nama_kelas, $id_guru, $id);
            
            if ($stmt->execute()) {
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Mengubah kelas: $nama_kelas", 'kelas');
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

// ✅ PROSES HAPUS KELAS (HANYA ADMIN)
if ($_SESSION['role'] === 'admin' && isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $stmt = $conn->prepare("DELETE FROM kelas WHERE id_kelas = ?");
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
    <title>Data Kelas - SIAKAD SMP</title>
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

        /* FILTER CARD - COMPACT & PROFESSIONAL */
        .filter-card { background: white; border-radius: 10px; padding: 14px 16px; margin-bottom: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .filter-form { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
        .filter-input-wrapper { flex: 1; min-width: 200px; position: relative; }
        .filter-input-wrapper i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #999; font-size: 14px; pointer-events: none; }
        .filter-input { width: 100%; padding: 8px 12px 8px 36px; border: 1px solid #ddd; border-radius: 6px; font-size: 13px; transition: border-color 0.2s; }
        .filter-input:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.1); }
        .filter-btn { padding: 8px 16px; border: none; border-radius: 6px; font-size: 13px; font-weight: 500; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; transition: all 0.2s; white-space: nowrap; }
        .filter-btn-primary { background: #28a745; color: white; } .filter-btn-primary:hover { background: #218838; }
        .filter-btn-secondary { background: #6c757d; color: white; } .filter-btn-secondary:hover { background: #545b62; }
        
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 600px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        
        .badge { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; background: #e3f2fd; color: #1976d2; }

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
            table { min-width: 500px; }
            .action-buttons { flex-direction: column; }
            .filter-form { flex-direction: column; align-items: stretch; }
            .filter-input-wrapper { min-width: 100%; }
            .filter-btn { width: 100%; justify-content: center; }
        }

        /* PRINT STYLES */
        @media print {
            .sidebar, .topbar, .filter-card, .btn-group, .action-buttons, .no-print, .modal-overlay, .sidebar-overlay, .alert, .page-title h2 i, .btn { display: none !important; }
            th:last-child, td:last-child { display: none !important; }
            .wrapper { display: block; }
            .main-content { margin: 0 !important; width: 100% !important; padding: 0 !important; }
            .container { padding: 0 !important; max-width: 100% !important; }
            .page-title { margin: 0 0 20px 0 !important; padding: 0 !important; }
            .page-title h2 { font-size: 18px !important; color: #000 !important; margin: 0 !important; display: block !important; }
            .table-card { box-shadow: none !important; border: none !important; margin: 0 !important; background: transparent !important; }
            .table-responsive { overflow: visible !important; }
            table { width: 100% !important; border-collapse: collapse !important; font-size: 10px !important; min-width: auto !important; }
            thead { background: #f0f0f0 !important; }
            th { background: #333 !important; color: white !important; padding: 8px !important; border: 1px solid #000 !important; font-size: 10px !important; }
            td { padding: 6px 8px !important; border: 1px solid #ccc !important; color: #000 !important; font-size: 9px !important; }
            .print-header { display: block !important; text-align: center; margin-bottom: 20px; border-bottom: 2px solid #000; padding-bottom: 10px; }
            .print-header h1 { font-size: 16px !important; margin: 0 0 5px 0 !important; color: #000 !important; }
            .print-header p { font-size: 10px !important; margin: 2px 0 !important; color: #333 !important; }
        }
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
            <a href="index.php" class="active"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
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
                <h2><i class="fa-solid fa-school" style="font-size: 22px; color: #0056b3;"></i> Data Kelas</h2>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="btn-group">
                    <button class="btn btn-info" onclick="cetakData()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <button class="btn btn-primary" onclick="openTambahModal()"><i class="fa-solid fa-plus"></i> Tambah Kelas</button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Header untuk Print -->
            <div class="print-header">
                <h1>LAPORAN DATA KELAS</h1>
                <p>SMP AL-MANSHURIYAH CIMANGGU</p>
                <p>Dicetak pada: <?= date('d/m/Y H:i') ?></p>
            </div>

            <!-- Filter -->
            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
            <div class="filter-card">
                <form method="GET" class="filter-form">
                    <div class="filter-input-wrapper">
                        <i class="fa-solid fa-search"></i>
                        <input type="text" name="search" class="filter-input" placeholder="Cari nama kelas atau wali kelas..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <button type="submit" class="filter-btn filter-btn-primary">
                        <i class="fa-solid fa-search"></i> Cari
                    </button>
                    <a href="index.php" class="filter-btn filter-btn-secondary">
                        <i class="fa-solid fa-rotate-left"></i> Reset
                    </a>
                </form>
            </div>
            <?php endif; ?>

            <!-- Alerts -->
            <?php if ($success === 'added'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data kelas berhasil ditambahkan!</div>
            <?php elseif ($success === 'updated'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data kelas berhasil diperbarui!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data kelas berhasil dihapus!</div>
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
                                <th width="20%">NAMA KELAS</th>
                                <th width="30%">WALI KELAS</th>
                                <th width="15%" class="text-center">JUMLAH SISWA</th>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <th width="15%" class="text-center no-print">AKSI</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no=1; while($k=$kelas_list->fetch_assoc()): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><strong><?= htmlspecialchars($k['nama_kelas']) ?></strong></td>
                                <td><?= htmlspecialchars($k['nama_wali'] ?? '-') ?></td>
                                <td class="text-center"><span class="badge"><?= $k['jumlah_siswa'] ?> Siswa</span></td>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <td class="text-center no-print">
                                    <div class="action-buttons" style="justify-content:center">
                                        <button class="btn btn-sm btn-warning btn-edit-modal" 
                                                data-id="<?= $k['id_kelas'] ?>"
                                                data-nama="<?= htmlspecialchars($k['nama_kelas']) ?>"
                                                data-guru="<?= $k['id_guru'] ?? '' ?>">
                                            <i class="fa-solid fa-pen"></i> Edit
                                        </button>
                                        <a href="?hapus=<?= $k['id_kelas'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus data kelas ini?')">
                                            <i class="fa-solid fa-trash"></i> Hapus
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
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Data Kelas</h3>
            <button class="modal-close" onclick="closeTambahModal()">&times;</button>
        </div>
        <form method="POST" action="" id="tambahForm">
            <input type="hidden" name="tambah_kelas" value="1">
            <div class="modal-body">
                <div class="form-group"><label>Nama Kelas:</label><input type="text" name="nama_kelas" class="form-control" placeholder="Contoh: 7A, 8B, 9C" required></div>
                <div class="form-group">
                    <label>Wali Kelas:</label>
                    <select name="id_guru" class="form-select">
                        <option value="">-- Belum Ada --</option>
                        <?php $guru_list->data_seek(0); while($g = $guru_list->fetch_assoc()): ?>
                        <option value="<?= $g['id_guru'] ?>"><?= htmlspecialchars($g['nama']) ?></option>
                        <?php endwhile; ?>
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

<!-- MODAL EDIT -->
<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen"></i> Edit Data Kelas</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST" action="" id="editForm">
            <input type="hidden" name="id_kelas" id="edit_id_kelas">
            <input type="hidden" name="update_kelas" value="1">
            <div class="modal-body">
                <div class="form-group"><label>Nama Kelas:</label><input type="text" name="nama_kelas" id="edit_nama_kelas" class="form-control" required></div>
                <div class="form-group">
                    <label>Wali Kelas:</label>
                    <select name="id_guru" id="edit_id_guru" class="form-select">
                        <option value="">-- Belum Ada --</option>
                        <?php $guru_list->data_seek(0); while($g = $guru_list->fetch_assoc()): ?>
                        <option value="<?= $g['id_guru'] ?>"><?= htmlspecialchars($g['nama']) ?></option>
                        <?php endwhile; ?>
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
<?php endif; ?>

<script>
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay?.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });

function cetakData() { window.print(); }

function openTambahModal(){
    document.getElementById('tambahModal').classList.add('active');
    document.getElementById('tambahForm').reset();
}
function closeTambahModal(){ document.getElementById('tambahModal').classList.remove('active'); }
function closeEditModal(){ document.getElementById('editModal').classList.remove('active'); }

// Edit Modal Logic
document.querySelectorAll('.btn-edit-modal').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id_kelas').value = this.dataset.id;
        document.getElementById('edit_nama_kelas').value = this.dataset.nama;
        document.getElementById('edit_id_guru').value = this.dataset.guru; // Set dropdown value
        document.getElementById('editModal').classList.add('active');
    });
});

document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', e => { if(e.target===modal) modal.classList.remove('active'); });
});

document.addEventListener('keydown', e => { if(e.key==='Escape'){ closeTambahModal(); closeEditModal() }});

setTimeout(() => {
    const alert = document.querySelector('.alert-success, .alert-info, .alert-danger');
    if(alert){ alert.style.transition='opacity 0.5s'; alert.style.opacity='0'; setTimeout(()=>alert.remove(), 500) }
}, 5000);
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>