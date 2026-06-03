<?php
require_once '../includes/session_validation.php';
requireRoles(['admin', 'guru']);

include '../config.php';
include '../includes/log_activity.php';

$search = $_GET['search'] ?? '';
$filter_tanggal = $_GET['tanggal'] ?? '';

$sql = "SELECT * FROM pengumuman WHERE 1=1";
$params = [];
$types = '';

if ($search) { 
    $sql .= " AND (judul LIKE ? OR isi LIKE ?)"; 
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'ss'; 
}
if ($filter_tanggal) { 
    $sql .= " AND DATE(tanggal) = ?"; 
    $params[] = $filter_tanggal; 
    $types .= 's'; 
}

$sql .= " ORDER BY tanggal DESC, id_pengumuman DESC";

$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$pengumuman_list = $stmt->get_result();

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES TAMBAH (HANYA ADMIN & GURU)
if (($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru') && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_pengumuman'])) {
    $judul = trim($_POST['judul']);
    $isi = trim($_POST['isi']);
    $tanggal = trim($_POST['tanggal']);
    
    if (empty($judul) || empty($isi) || empty($tanggal)) {
        $error_msg = "Judul, isi, dan tanggal pengumuman wajib diisi!";
    } elseif (strtotime($tanggal) === false) {
        $error_msg = "Tanggal pengumuman tidak valid!";
    } else {
        $stmt = $conn->prepare("INSERT INTO pengumuman (judul, isi, tanggal, created_at) VALUES (?, ?, ?, NOW())");
        $stmt->bind_param("sss", $judul, $isi, $tanggal);
        
        if ($stmt->execute()) {
            if (function_exists('logActivity')) {
                logActivity($_SESSION['id'], "Menambah pengumuman: $judul", 'pengumuman');
            }
            header("Location: index.php?status=added");
            exit();
        } else {
            $error_msg = "Gagal menyimpan: " . $stmt->error;
        }
    }
}

// ✅ PROSES EDIT (HANYA ADMIN & GURU)
if (($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru') && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_pengumuman'])) {
    $id = (int)$_POST['id_pengumuman'];
    $judul = trim($_POST['judul']);
    $isi = trim($_POST['isi']);
    $tanggal = trim($_POST['tanggal']);
    
    if (empty($judul) || empty($isi) || empty($tanggal)) {
        $error_msg = "Judul, isi, dan tanggal pengumuman wajib diisi!";
    } elseif (strtotime($tanggal) === false) {
        $error_msg = "Tanggal pengumuman tidak valid!";
    } else {
        $stmt = $conn->prepare("UPDATE pengumuman SET judul=?, isi=?, tanggal=? WHERE id_pengumuman=?");
        $stmt->bind_param("sssi", $judul, $isi, $tanggal, $id);
        
        if ($stmt->execute()) {
            if (function_exists('logActivity')) {
                logActivity($_SESSION['id'], "Mengupdate pengumuman: $judul", 'pengumuman');
            }
            header("Location: index.php?status=updated");
            exit();
        } else {
            $error_msg = "Gagal update: " . $stmt->error;
        }
    }
}

// ✅ PROSES HAPUS (HANYA ADMIN & GURU)
if (($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru') && isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $stmt = $conn->prepare("DELETE FROM pengumuman WHERE id_pengumuman = ?");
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
    <title>Data Pengumuman - SIAKAD SMP</title>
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
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; align-items: end; }
        
        /* === TABLE - COMPACT === */
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 700px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        
        .pengumuman-preview {
            color: #666;
            font-size: 13px;
            line-height: 1.4;
            max-height: 40px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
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
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 550px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; border-bottom: 1px solid #e9ecef; }
        .modal-header h3 { margin: 0; color: #333; font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .modal-header h3 i { color: #007bff; }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: #6c757d; padding: 0; line-height: 1; }
        .modal-body { padding: 16px 18px; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 18px; background: #f8f9fa; border-top: 1px solid #e9ecef; border-radius: 0 0 10px 10px; }

        /* === FORM - COMPACT === */
        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #333; font-size: 13px; }
        .form-control { width: 100%; padding: 9px 12px; border: 1px solid #ced4da; border-radius: 6px; box-sizing: border-box; font-size: 13px; }
        .form-control:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.15); }
        textarea.form-control { resize: vertical; min-height: 100px; }

        .action-buttons { display: flex; gap: 4px; justify-content: center; }

        /* === OVERLAY & RESPONSIVE (SAMA PERSIS) === */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999; }
        .sidebar-overlay.active { display: block; }

        @media (max-width: 992px) { 
            table { font-size: 12px; } 
            th, td { padding: 10px 12px; } 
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
            .filter-grid { grid-template-columns: 1fr; }
            table { min-width: 600px; }
            .action-buttons { flex-direction: column; }
        }
        @media (max-width: 480px) {
            .topbar { padding: 10px 12px; }
            .page-title { margin-bottom: 12px; }
            .btn { padding: 8px 16px; font-size: 12px; }
            table { min-width: 500px; font-size: 11px; }
            th, td { padding: 8px 10px; }
        }
        
        /* Print Styles */
        @media print {
            .sidebar, .topbar, .no-print, .btn { display: none !important; }
            .main-content { margin: 0 !important; width: 100% !important; }
            .container { padding: 10px !important; }
            .table-card { box-shadow: none !important; border: 1px solid #ddd !important; }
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
            <a href="../nilai/index.php"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
            <a href="index.php" class="active"><i class="fa-solid fa-bullhorn"></i><span>Pengumuman</span></a>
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
                <h2><i class="fa-solid fa-bullhorn" style="font-size: 22px; color: #0056b3;"></i> Daftar Pengumuman</h2>
                <div class="btn-group">
                    <button class="btn btn-info no-print" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
                    <button class="btn btn-primary" onclick="openTambah()"><i class="fa-solid fa-plus"></i> Tambah Pengumuman</button>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Filter Card (Hanya untuk Admin/Guru) -->
            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
            <div class="filter-card no-print">
                <form method="GET" class="filter-grid">
                    <div class="form-group">
                        <label>Cari Pengumuman:</label>
                        <input type="text" name="search" class="form-control" value="<?= htmlspecialchars($search) ?>" placeholder="Judul atau isi...">
                    </div>
                    <div class="form-group">
                        <label>Filter Tanggal:</label>
                        <input type="date" name="tanggal" class="form-control" value="<?= htmlspecialchars($filter_tanggal) ?>">
                    </div>
                    <div class="form-group" style="display:flex;gap:8px">
                        <button type="submit" class="btn btn-success" style="flex:1"><i class="fa-solid fa-search"></i> Cari</button>
                        <a href="index.php" class="btn btn-secondary" style="flex:1"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <?php if ($success === 'added'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> Pengumuman berhasil ditambahkan!</div>
            <?php elseif ($success === 'updated'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> Pengumuman berhasil diupdate!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success no-print"><i class="fa-solid fa-circle-check"></i> Pengumuman berhasil dihapus!</div>
            <?php endif; ?>
            
            <?php if ($error_msg): ?>
                <div class="alert alert-danger no-print"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th width="5%" class="text-center">No</th>
                                <th width="25%">Judul</th>
                                <th width="45%">Isi Pengumuman</th>
                                <th width="15%" class="text-center">Tanggal</th>
                                <th width="10%" class="text-center no-print">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no=1; while($p=$pengumuman_list->fetch_assoc()): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td class="text-left"><strong><?= htmlspecialchars($p['judul']) ?></strong></td>
                                <td class="text-left">
                                    <div class="pengumuman-preview"><?= htmlspecialchars($p['isi']) ?></div>
                                </td>
                                <td class="text-center"><?= date('d/m/Y', strtotime($p['tanggal'])) ?></td>
                                <td class="text-center no-print">
                                    <div class="action-buttons">
                                        <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
                                        <button class="btn btn-sm btn-warning btn-edit" 
                                                data-id="<?= $p['id_pengumuman'] ?>"
                                                data-judul="<?= htmlspecialchars($p['judul']) ?>"
                                                data-isi="<?= htmlspecialchars($p['isi']) ?>"
                                                data-tanggal="<?= $p['tanggal'] ?>"
                                                title="Edit">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <a href="?hapus=<?= $p['id_pengumuman'] ?>" 
                                           class="btn btn-sm btn-danger" 
                                           onclick="return confirm('Hapus pengumuman ini?')"
                                           title="Hapus">
                                            <i class="fa-solid fa-trash"></i>
                                        </a>
                                        <?php else: ?>
                                        <span style="color:#ccc">-</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                            <?php if ($pengumuman_list->num_rows == 0): ?>
                            <tr><td colspan="5" class="text-center" style="padding:30px;color:#999">Belum ada pengumuman</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL TAMBAH (HANYA ADMIN & GURU) -->
<?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
<div id="tambahModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Pengumuman</h3>
            <button class="modal-close" onclick="closeTambah()">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="tambah_pengumuman" value="1">
            <div class="modal-body">
                <div class="form-group">
                    <label>Judul Pengumuman:</label>
                    <input type="text" name="judul" class="form-control" placeholder="Masukkan judul pengumuman" required>
                </div>
                <div class="form-group">
                    <label>Tanggal:</label>
                    <input type="date" name="tanggal" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Isi Pengumuman:</label>
                    <textarea name="isi" class="form-control" rows="5" placeholder="Masukkan isi pengumuman..." required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTambah()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT (HANYA ADMIN & GURU) -->
<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen"></i> Edit Pengumuman</h3>
            <button class="modal-close" onclick="closeEdit()">&times;</button>
        </div>
        <form method="POST" action="">
            <input type="hidden" name="update_pengumuman" value="1">
            <input type="hidden" id="edit_id" name="id_pengumuman">
            <div class="modal-body">
                <div class="form-group">
                    <label>Judul Pengumuman:</label>
                    <input type="text" id="edit_judul" name="judul" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Tanggal:</label>
                    <input type="date" id="edit_tanggal" name="tanggal" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Isi Pengumuman:</label>
                    <textarea id="edit_isi" name="isi" class="form-control" rows="5" required></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEdit()">Batal</button>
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

// Modal Functions
function openTambah(){ document.getElementById('tambahModal').classList.add('active'); }
function closeTambah(){ document.getElementById('tambahModal').classList.remove('active'); }
function closeEdit(){ document.getElementById('editModal').classList.remove('active'); }

// Edit Button Handler
document.querySelectorAll('.btn-edit').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id').value = this.dataset.id;
        document.getElementById('edit_judul').value = this.dataset.judul;
        document.getElementById('edit_isi').value = this.dataset.isi;
        document.getElementById('edit_tanggal').value = this.dataset.tanggal;
        document.getElementById('editModal').classList.add('active');
    });
});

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