<?php
require_once 'includes/session_validation.php';
validateSession(['admin', 'guru', 'siswa']);

// Koneksi database dan ambil jumlah data
include 'config.php';

// Hitung jumlah data dari masing-masing tabel
$tables = ['siswa', 'guru', 'kelas', 'mapel'];
$counts = [];

foreach ($tables as $table) {
    $result = $conn->query("SELECT COUNT(*) as total FROM `$table`");
    $counts[$table] = $result ? (int)$result->fetch_assoc()['total'] : 0;
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Dashboard - SIAKAD SMP</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <!-- Perbaiki CDN Chart.js (hapus spasi berlebihan) -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <!-- Tambahkan Font Awesome untuk ikon -->
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<!-- SIDEBAR DENGAN TOGGLE -->
<div class="sidebar" id="sidebar">
  <div class="sidebar-header">
    <h2>SIAKAD SMP</h2>
    <button id="toggleSidebar" class="toggle-btn">☰</button>
  </div>
  <ul>
    <li><a href="/siakad_smp/dashboard.php"><i class="fa-solid fa-house"></i> <span>Dashboard</span></a></li>
    <li><a href="/siakad_smp/siswa/"><i class="fa-solid fa-user-graduate"></i> <span>Data Siswa</span></a></li>
    <li><a href="/siakad_smp/guru/"><i class="fa-solid fa-chalkboard-teacher"></i> <span>Data Guru</span></a></li>
    <li><a href="/siakad_smp/kelas/"><i class="fa-solid fa-school"></i> <span>Data Kelas</span></a></li>
    <li><a href="/siakad_smp/mapel/"><i class="fa-solid fa-book-open"></i> <span>Data Mapel</span></a></li>
    <li><a href="/siakad_smp/pengumuman/"><i class="fa-solid fa-bullhorn"></i> <span>Pengumuman</span></a></li>
    <?php if (isset($_SESSION['role']) && $_SESSION['role'] === 'admin'): ?>
    <li><a href="/siakad_smp/log_activity.php"><i class="fa-solid fa-clipboard-list"></i> <span>Log Aktivitas</span></a></li>
    <li><a href="/siakad_smp/users/list.php"><i class="fa-solid fa-users"></i> <span>Manajemen Akun</span></a></li>
    <li><a href="/siakad_smp/users/tambah.php"><i class="fa-solid fa-user-plus"></i> <span>Tambah User</span></a></li>
    <?php endif; ?>
    <li><a href="/siakad_smp/logout.php" class="logout"><i class="fa-solid fa-door-open"></i> <span>Logout</span></a></li>
  </ul>
</div>

  <!-- Konten Utama -->
  <div class="main-content" id="mainContent">
    <div class="topbar">
      <p>👋 Halo, <b><?= htmlspecialchars($_SESSION['user'], ENT_QUOTES, 'UTF-8') ?></b> (<?= htmlspecialchars($_SESSION['role'], ENT_QUOTES, 'UTF-8') ?>)</p>
    </div>

    <div class="container">
      <h1>Dashboard Utama</h1>
      <div class="card-container">
        <div class="card blue">
          <h3><i class="fa-solid fa-user-graduate"></i> Siswa</h3>
          <p><strong><?= $counts['siswa'] ?></strong> data</p>
          <p><a href="siswa/">Lihat Data</a></p>
        </div>
        <div class="card green">
          <h3><i class="fa-solid fa-chalkboard-teacher"></i> Guru</h3>
          <p><strong><?= $counts['guru'] ?></strong> data</p>
          <p><a href="guru/">Lihat Data</a></p>
        </div>
        <div class="card orange">
          <h3><i class="fa-solid fa-school"></i> Kelas</h3>
          <p><strong><?= $counts['kelas'] ?></strong> data</p>
          <p><a href="kelas/">Lihat Data</a></p>
        </div>
        <div class="card red">
          <h3><i class="fa-solid fa-book-open"></i> Mapel</h3>
          <p><strong><?= $counts['mapel'] ?></strong> data</p>
          <p><a href="mapel/">Lihat Data</a></p>
        </div>
      </div>

      <canvas id="chartData" height="100"></canvas>
    </div>
  </div>

  <!-- Script JavaScript -->
  <script src="assets/js/script.js"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      const ctx = document.getElementById('chartData').getContext('2d');
      new Chart(ctx, {
        type: 'bar',
        data: {
          labels: ['Siswa', 'Guru', 'Kelas', 'Mapel'],
          datasets: [{
            label: 'Jumlah Data',
             [<?= $counts['siswa'] ?>, <?= $counts['guru'] ?>, <?= $counts['kelas'] ?>, <?= $counts['mapel'] ?>],
            backgroundColor: ['#007bff', '#28a745', '#ffc107', '#dc3545']
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          plugins: {
            legend: { position: 'top' }
          },
          scales: {
            y: {
              beginAtZero: true,
              ticks: {
                stepSize: <?= max(1, max($counts) > 20 ? 10 : (max($counts) > 10 ? 5 : 1)) ?>
              }
            }
          }
        }
      });
    });
  </script>

</body>
</html>