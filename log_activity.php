<?php
require_once 'includes/session_validation.php';
requireAdmin();

include 'config.php';
include 'includes/log_activity.php';

// ✅ PAGINATION SETUP
$records_per_page = 50;
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
if ($page < 1) $page = 1;
$offset = ($page - 1) * $records_per_page;

// Hitung total data
$total_query = $conn->query("SELECT COUNT(*) as total FROM log_activity");
$total_data = $total_query->fetch_assoc()['total'];
$total_pages = ceil($total_data / $records_per_page);

// ✅ QUERY DIPERBAIKI: JOIN dengan tabel users untuk mengambil username & role
$sql = "
    SELECT 
        l.id_log,
        COALESCE(u.username, 'Sistem/Aplikasi') as username,
        COALESCE(u.role, '-') as role,
        l.activity,
        l.module,
        l.ip_address,
        l.created_at
    FROM log_activity l
    LEFT JOIN users u ON l.id_user = u.id
    ORDER BY l.created_at DESC
    LIMIT $records_per_page OFFSET $offset
";

$query = $conn->query($sql);

if (!$query) {
    die("Error mengambil data: " . $conn->error);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Log Aktivitas - SIAKAD SMP</title>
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
        .info-box { 
            background: white; 
            border-radius: 10px; 
            padding: 12px 16px; 
            margin-bottom: 16px; 
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 13px;
            color: #0c5460;
            background: #d1ecf1;
            border: 1px solid #bee5eb;
        }
        .info-box i { font-size: 16px; }

        /* === TABLE - COMPACT === */
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 900px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        .text-left { text-align: left; }
        
        /* === BADGE ROLE === */
        .badge { display: inline-block; padding: 4px 10px; border-radius: 20px; font-size: 11px; font-weight: 600; text-transform: uppercase; color: white; }
        .badge-admin { background: #dc3545; }
        .badge-guru { background: #007bff; }
        .badge-siswa { background: #28a745; }
        .badge-default { background: #6c757d; }

        /* === BUTTONS (SAMA PERSIS) === */
        .btn { padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: white; font-weight: 500; transition: background 0.2s; }
        .btn-primary { background: #007bff; } .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; } .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; } .btn-warning:hover { background: #e0a800; }
        .btn-danger { background: #dc3545; } .btn-danger:hover { background: #c82333; }
        .btn-secondary { background: #6c757d; } .btn-secondary:hover { background: #545b62; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        /* === PAGINATION === */
        .pagination { display: flex; justify-content: center; align-items: center; gap: 10px; margin-top: 16px; flex-wrap: wrap; }
        .pagination .btn { min-width: auto; }
        .pagination-info { color: #666; font-size: 13px; }

        /* === NO DATA === */
        .no-data { 
            background: white; 
            border-radius: 10px; 
            padding: 40px; 
            text-align: center; 
            color: #666;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
        }
        .no-data i { font-size: 40px; color: #999; margin-bottom: 15px; }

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
            table { min-width: 750px; }
            .pagination { flex-direction: column; gap: 8px; }
        }
        @media (max-width: 480px) {
            .topbar { padding: 10px 12px; }
            .page-title { margin-bottom: 12px; }
            .btn { padding: 8px 16px; font-size: 12px; }
            table { min-width: 650px; font-size: 11px; }
            th, td { padding: 8px 10px; }
        }
        
        /* Print Styles */
        @media print {
            .sidebar, .topbar, .no-print, .btn, .pagination { display: none !important; }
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
            <a href="dashboard.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="siswa/index.php"><i class="fa-solid fa-graduation-cap"></i><span>Data Siswa</span></a>
            <a href="guru/index.php"><i class="fa-solid fa-chalkboard-user"></i><span>Data Guru</span></a>
            <a href="kelas/index.php"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
            <a href="mapel/index.php"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
            <a href="nilai/index.php"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
            <a href="pengumuman/index.php"><i class="fa-solid fa-bullhorn"></i><span>Pengumuman</span></a>
            <a href="log_activity.php" class="active"><i class="fa-solid fa-clipboard-list"></i><span>Log Aktivitas</span></a>
            <a href="users/list.php"><i class="fa-solid fa-users-gear"></i><span>Manajemen Akun</span></a>
        </nav>
        <div class="sidebar-footer">
            <a href="login.php?logout=true" class="logout-btn" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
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
                <h2><i class="fa-solid fa-clipboard-list" style="font-size: 22px; color: #0056b3;"></i> Log Aktivitas Sistem</h2>
                <div class="btn-group">
                    <button class="btn btn-info no-print" onclick="window.print()"><i class="fa-solid fa-print"></i> Cetak</button>
                </div>
            </div>

            <!-- Info Box -->
            <div class="info-box">
                <i class="fa-solid fa-info-circle"></i> 
                Menampilkan <strong><?= $query->num_rows ?></strong> dari <strong><?= number_format($total_data) ?></strong> total log aktivitas
            </div>

            <?php if (!$query || $query->num_rows === 0): ?>
                <div class="no-data">
                    <i class="fa-solid fa-clipboard-list"></i>
                    <p>📋 Belum ada aktivitas yang dicatat.</p>
                </div>
            <?php else: ?>
                <div class="table-card">
                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th width="5%" class="text-center">No</th>
                                    <th width="15%">Username</th>
                                    <th width="10%">Role</th>
                                    <th width="30%">Aktivitas</th>
                                    <th width="12%">Modul</th>
                                    <th width="13%">IP Address</th>
                                    <th width="15%">Waktu</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $no = $offset + 1;
                                while ($log = $query->fetch_assoc()): 
                                    // Truncate activity jika terlalu panjang
                                    $activity = htmlspecialchars($log['activity'], ENT_QUOTES, 'UTF-8');
                                    $full_activity = $activity;
                                    if (strlen($activity) > 80) {
                                        $activity = substr($activity, 0, 80) . '...';
                                    }
                                    
                                    // Badge role
                                    $role_lower = strtolower($log['role']);
                                    $role_class = 'badge-default';
                                    if ($role_lower === 'admin') $role_class = 'badge-admin';
                                    elseif ($role_lower === 'guru') $role_class = 'badge-guru';
                                    elseif ($role_lower === 'siswa') $role_class = 'badge-siswa';
                                ?>
                                <tr>
                                    <td class="text-center"><?= $no++ ?></td>
                                    <td class="text-left"><strong><?= htmlspecialchars($log['username']) ?></strong></td>
                                    <td class="text-center"><span class="badge <?= $role_class ?>"><?= htmlspecialchars($log['role']) ?></span></td>
                                    <td class="text-left" title="<?= $full_activity ?>"><?= $activity ?></td>
                                    <td class="text-left"><?= htmlspecialchars($log['module']) ?></td>
                                    <td class="text-center"><?= htmlspecialchars($log['ip_address']) ?></td>
                                    <td class="text-center"><?= date('d M Y H:i', strtotime($log['created_at'])) ?></td>
                                </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination no-print">
                    <?php if ($page > 1): ?>
                        <a href="?page=<?= $page - 1 ?>" class="btn btn-sm btn-secondary"><i class="fa-solid fa-arrow-left"></i> Sebelumnya</a>
                    <?php endif; ?>
                    
                    <span class="pagination-info">
                        Halaman <strong><?= $page ?></strong> dari <strong><?= $total_pages ?></strong>
                    </span>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?page=<?= $page + 1 ?>" class="btn btn-sm btn-primary">Selanjutnya <i class="fa-solid fa-arrow-right"></i></a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Sidebar Toggle
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay?.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });
</script>

<script src="assets/js/script.js"></script>

</body>
</html>