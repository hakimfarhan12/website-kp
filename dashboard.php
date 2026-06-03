<?php
require_once 'includes/session_validation.php';
validateSession(['admin', 'guru', 'siswa']);

include 'config.php';

// Statistik
$total_siswa = $conn->query("SELECT COUNT(*) as total FROM siswa")->fetch_assoc()['total'];
$total_guru = $conn->query("SELECT COUNT(*) as total FROM guru")->fetch_assoc()['total'];
$total_kelas = $conn->query("SELECT COUNT(*) as total FROM kelas")->fetch_assoc()['total'];
$total_mapel = $conn->query("SELECT COUNT(*) as total FROM mapel")->fetch_assoc()['total'];

// Chart Data
$grafik_query = $conn->query("
    SELECT k.nama_kelas, COUNT(s.id_siswa) as jumlah_siswa 
    FROM kelas k LEFT JOIN siswa s ON k.id_kelas = s.id_kelas
    GROUP BY k.id_kelas, k.nama_kelas ORDER BY k.nama_kelas
");

// ✅ PENGUMUMAN TERBARU (MAX 3)
$pengumuman_query = $conn->query("SELECT * FROM pengumuman ORDER BY tanggal DESC, id_pengumuman DESC LIMIT 3");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Dashboard - SIAKAD SMP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f5f7fa; overflow-x: hidden; }
        .wrapper { display: flex; min-height: 100vh; width: 100%; }

        /* Sidebar */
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

        /* Main Content */
        .main-content { margin-left: 250px; flex: 1; width: calc(100% - 250px); min-height: 100vh; background: #f4f6f9; transition: margin-left 0.3s ease; overflow-x: hidden; }
        .topbar { background: white; padding: 12px 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-left { display: flex; align-items: center; gap: 12px; }
        .menu-toggle { display: none; background: none; border: none; font-size: 20px; color: #0056b3; cursor: pointer; padding: 5px; }
        .greeting { margin: 0; font-size: 13px; color: #333; }
        .greeting strong { color: #0056b3; }

        .container { padding: 16px; max-width: 100%; }
        .page-title { margin-bottom: 16px; display: flex; align-items: center; gap: 8px; }
        .page-title h2 { margin: 0; color: #333; font-size: 19px; font-weight: 700; }

        /* Stats */
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 12px; margin-bottom: 16px; width: 100%; }
        .stat-card { background: white; border-radius: 10px; padding: 14px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); display: flex; flex-direction: column; align-items: center; text-align: center; transition: transform 0.2s; border-left: 4px solid; min-height: auto; }
        .stat-card:hover { transform: translateY(-3px); }
        .stat-card.siswa { border-left-color: #1976d2; } .stat-card.guru { border-left-color: #388e3c; }
        .stat-card.kelas { border-left-color: #f57c00; } .stat-card.mapel { border-left-color: #7b1fa2; }
        .stat-icon { width: 42px; height: 42px; border-radius: 10px; display: flex; align-items: center; justify-content: center; margin-bottom: 8px; font-size: 20px; }
        .stat-card.siswa .stat-icon { background: #e3f2fd; color: #1976d2; } .stat-card.guru .stat-icon { background: #e8f5e9; color: #388e3c; }
        .stat-card.kelas .stat-icon { background: #fff3e0; color: #f57c00; } .stat-card.mapel .stat-icon { background: #f3e5f5; color: #7b1fa2; }
        .stat-card h3 { margin: 0 0 4px 0; font-size: 13px; color: #666; font-weight: 600; }
        .stat-number { font-size: 26px; font-weight: 800; color: #222; margin-bottom: 2px; line-height: 1; }
        .stat-label { color: #888; font-size: 11px; margin-bottom: 6px; }
        .stat-link { color: #0066cc; text-decoration: none; font-weight: 600; font-size: 12px; }
        .stat-link:hover { text-decoration: underline; }

        /* ✅ PENGUMUMAN SECTION */
        .announcement-section {
            background: white;
            border-radius: 10px;
            padding: 16px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 16px;
        }
        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 12px;
            padding-bottom: 10px;
            border-bottom: 1px solid #eee;
        }
        .section-header h3 { margin: 0; font-size: 16px; font-weight: 700; color: #333; display: flex; align-items: center; gap: 8px; }
        .section-header h3 i { color: #0056b3; }
        .view-all-btn { color: #0066cc; text-decoration: none; font-size: 13px; font-weight: 600; }
        .view-all-btn:hover { text-decoration: underline; }

        .announcement-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 12px;
        }
        .announcement-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            border-left: 3px solid #0056b3;
            transition: background 0.2s;
        }
        .announcement-card:hover { background: #f1f3f5; }
        .ann-date { font-size: 11px; color: #6c757d; margin-bottom: 4px; font-weight: 600; }
        .ann-title { font-size: 14px; font-weight: 700; color: #222; margin-bottom: 4px; line-height: 1.3; }
        .ann-content { font-size: 13px; color: #555; line-height: 1.4; margin: 0; }
        .no-announcement { text-align: center; color: #888; padding: 20px; font-size: 14px; grid-column: 1 / -1; }

        /* Chart */
        .chart-card { background: white; border-radius: 10px; padding: 14px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); width: 100%; }
        .chart-header { margin-bottom: 10px; display: flex; align-items: center; gap: 8px; }
        .chart-header h3 { margin: 0; color: #333; font-size: 15px; font-weight: 700; }
        .chart-container { position: relative; height: 220px; width: 100%; }

        /* Overlay & Responsive */
        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999; }
        .sidebar-overlay.active { display: block; }

        @media (max-width: 992px) { .stats-grid { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 768px) {
            .menu-toggle { display: block; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; width: 100%; }
            .container { padding: 12px; }
            .stats-grid { grid-template-columns: repeat(2, 1fr); gap: 10px; }
            .announcement-grid { grid-template-columns: 1fr; }
            .chart-container { height: 180px; }
            .stat-card { padding: 12px; } .stat-number { font-size: 22px; } .stat-icon { width: 36px; height: 36px; font-size: 18px; }
        }
        @media (max-width: 480px) {
            .stats-grid { grid-template-columns: 1fr 1fr; }
            .page-title h2 { font-size: 17px; }
            .chart-container { height: 160px; }
            .topbar { padding: 10px 12px; }
        }
    </style>
</head>
<body>

<div class="wrapper">
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header"><h3>SIAKAD SMP</h3></div>
        <nav class="sidebar-nav">
            <a href="dashboard.php" class="active"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="siswa/index.php"><i class="fa-solid fa-graduation-cap"></i><span>Data Siswa</span></a>
            <a href="guru/index.php"><i class="fa-solid fa-chalkboard-user"></i><span>Data Guru</span></a>
            <a href="kelas/index.php"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
            <a href="mapel/index.php"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
            <a href="nilai/index.php"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
            <a href="pengumuman/index.php"><i class="fa-solid fa-bullhorn"></i><span>Pengumuman</span></a>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="log_activity.php"><i class="fa-solid fa-clipboard-list"></i><span>Log Aktivitas</span></a>
            <a href="users/list.php"><i class="fa-solid fa-users-gear"></i><span>Manajemen Akun</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <a href="login.php?logout=true" class="logout-btn" onclick="return confirm('Apakah Anda yakin ingin keluar?')"><i class="fa-solid fa-right-from-bracket"></i><span>Logout</span></a>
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
                <i class="fa-solid fa-chart-line" style="font-size: 22px; color: #0056b3;"></i>
                <h2>Dashboard Utama</h2>
            </div>
            
            <!-- STATS -->
            <div class="stats-grid">
                <div class="stat-card siswa">
                    <div class="stat-icon"><i class="fa-solid fa-graduation-cap"></i></div>
                    <h3>Siswa</h3><div class="stat-number"><?= $total_siswa ?></div><div class="stat-label">data</div>
                    <a href="siswa/index.php" class="stat-link">Lihat Data →</a>
                </div>
                <div class="stat-card guru">
                    <div class="stat-icon"><i class="fa-solid fa-chalkboard-user"></i></div>
                    <h3>Guru</h3><div class="stat-number"><?= $total_guru ?></div><div class="stat-label">data</div>
                    <a href="guru/index.php" class="stat-link">Lihat Data →</a>
                </div>
                <div class="stat-card kelas">
                    <div class="stat-icon"><i class="fa-solid fa-school"></i></div>
                    <h3>Kelas</h3><div class="stat-number"><?= $total_kelas ?></div><div class="stat-label">data</div>
                    <a href="kelas/index.php" class="stat-link">Lihat Data →</a>
                </div>
                <div class="stat-card mapel">
                    <div class="stat-icon"><i class="fa-solid fa-book"></i></div>
                    <h3>Mapel</h3><div class="stat-number"><?= $total_mapel ?></div><div class="stat-label">data</div>
                    <a href="mapel/index.php" class="stat-link">Lihat Data →</a>
                </div>
            </div>

            <!-- ✅ PENGUMUMAN -->
            <div class="announcement-section">
                <div class="section-header">
                    <h3><i class="fa-solid fa-bullhorn"></i> Pengumuman Terbaru</h3>
                    <a href="pengumuman/index.php" class="view-all-btn">Lihat Semua →</a>
                </div>
                <div class="announcement-grid">
                    <?php if ($pengumuman_query->num_rows > 0): ?>
                        <?php while($p = $pengumuman_query->fetch_assoc()): ?>
                        <div class="announcement-card">
                            <div class="ann-date"><i class="fa-regular fa-calendar"></i> <?= date('d M Y', strtotime($p['tanggal'])) ?></div>
                            <h4 class="ann-title"><?= htmlspecialchars($p['judul']) ?></h4>
                            <p class="ann-content"><?= htmlspecialchars(substr(strip_tags($p['isi']), 0, 90)) ?>...</p>
                        </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="no-announcement"><i class="fa-regular fa-bell-slash"></i> Belum ada pengumuman terbaru.</div>
                    <?php endif; ?>
                </div>
            </div>
            
            <!-- CHART -->
            <div class="chart-card">
                <div class="chart-header">
                    <i class="fa-solid fa-chart-bar" style="color: #0056b3; font-size: 16px;"></i>
                    <h3>Jumlah Siswa per Kelas</h3>
                </div>
                <div class="chart-container">
                    <canvas id="siswaPerKelasChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });

const ctx = document.getElementById('siswaPerKelasChart').getContext('2d');
const labels = [<?php $grafik_query->data_seek(0); $l=[]; $d=[]; while($r=$grafik_query->fetch_assoc()){ $l[]=$r['nama_kelas']; $d[]=$r['jumlah_siswa']; } echo "'".implode("','",$l)."'"; ?>];
const data = [<?php echo implode(',',$d); ?>];
const colors = ['#1e3a8a','#0d7377','#f59e0b','#8b5cf6','#10b981','#ea580c','#dc2626','#059669'];

new Chart(ctx, {
    type: 'bar',
    data: { labels, datasets: [{ label: 'Jumlah Siswa', data, backgroundColor: colors, borderRadius: 6, borderSkipped: false, maxBarThickness: 60 }] },
    options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { stepSize: 1, font: { size: 11 } }, grid: { color: '#eee' } }, x: { grid: { display: false }, ticks: { font: { size: 11 } } } } }
});
</script>

</body>
</html>