<?php
// Pastikan BASE_URL sudah didefinisikan
if (!defined('BASE_URL')) {
    define('BASE_URL', '/siakad_smp');
}

// Fungsi untuk cek menu aktif
function isMenuActive($pattern) {
    $current_page = $_SERVER['PHP_SELF'] ?? '';
    return strpos($current_page, $pattern) !== false;
}
?>

<div class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <span class="sidebar-title">SIAKAD SMP</span>
        <button class="sidebar-toggle-btn"  type="button" onclick="toggleSidebar()" aria-label="Toggle menu">
            <i class="fa-solid fa-bars"></i>
        </button>
    </div>
    
    <nav class="sidebar-nav">
        <!-- Dashboard -->
        <a href="<?= BASE_URL ?>/dashboard.php" class="<?= isMenuActive('dashboard.php') ? 'active' : '' ?>">
            <i class="fa-solid fa-house"></i>
            <span>Dashboard</span>
        </a>
        
        <!-- Data Siswa -->
        <a href="<?= BASE_URL ?>/siswa/index.php" class="<?= isMenuActive('/siswa/') ? 'active' : '' ?>">
            <i class="fa-solid fa-graduation-cap"></i>
            <span>Data Siswa</span>
        </a>
        
        <!-- Data Guru -->
        <?php if ($_SESSION['role'] !== 'siswa'): ?>
        <a href="<?= BASE_URL ?>/guru/index.php" class="<?= isMenuActive('/guru/') ? 'active' : '' ?>">
            <i class="fa-solid fa-chalkboard-user"></i>
            <span>Data Guru</span>
        </a>
        <?php endif; ?>
        
        <!-- Data Kelas -->
        <a href="<?= BASE_URL ?>/kelas/index.php" class="<?= isMenuActive('/kelas/') ? 'active' : '' ?>">
            <i class="fa-solid fa-school"></i>
            <span>Data Kelas</span>
        </a>
        
        <!-- Data Mapel -->
        <a href="<?= BASE_URL ?>/mapel/index.php" class="<?= isMenuActive('/mapel/') ? 'active' : '' ?>">
            <i class="fa-solid fa-book"></i>
            <span>Data Mapel</span>
        </a>
        
        <!-- Data Nilai -->
        <a href="<?= BASE_URL ?>/nilai/index.php" class="<?= isMenuActive('/nilai/') ? 'active' : '' ?>">
            <i class="fa-solid fa-chart-bar"></i>
            <span>Data Nilai</span>
        </a>
        
        <!-- Pengumuman -->
        <?php if ($_SESSION['role'] !== 'siswa'): ?>
        <a href="<?= BASE_URL ?>/pengumuman/index.php" class="<?= isMenuActive('/pengumuman/') ? 'active' : '' ?>">
            <i class="fa-solid fa-bullhorn"></i>
            <span>Pengumuman</span>
        </a>
        <?php endif; ?>
        
        <?php if ($_SESSION['role'] === 'admin'): ?>
        <!-- Log Aktivitas -->
        <a href="<?= BASE_URL ?>/log_activity.php" class="<?= isMenuActive('log_activity') ? 'active' : '' ?>">
            <i class="fa-solid fa-clipboard-list"></i>
            <span>Log Aktivitas</span>
        </a>
        
        <!-- Manajemen Akun -->
        <a href="<?= BASE_URL ?>/users/list.php" class="<?= isMenuActive('/users/') ? 'active' : '' ?>">
            <i class="fa-solid fa-users-gear"></i>
            <span>Manajemen Akun</span>
        </a>
        
        <!-- Tambah User -->
        <a href="<?= BASE_URL ?>/users/tambah.php" class="<?= isMenuActive('tambah') && isMenuActive('/users/') ? 'active' : '' ?>">
            <i class="fa-solid fa-user-plus"></i>
            <span>Tambah User</span>
        </a>
        <?php endif; ?>
    </nav>
    
    <!-- Logout Button (Footer) -->
    <div class="sidebar-footer">
        <a href="<?= BASE_URL ?>/login.php?logout=true" class="logout-btn" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
            <i class="fa-solid fa-right-from-bracket"></i>
            <span>Logout</span>
        </a>
    </div>
</div>

<!-- Overlay untuk mobile -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>