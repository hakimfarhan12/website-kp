<div class="topbar">
    <!-- ✅ Tombol Hamburger Menu -->
    <div class="menu-toggle" onclick="toggleSidebar()">
        <i class="fa-solid fa-bars"></i>
    </div>
    
    <div style="font-weight: 600;">
        👋 Halo, <?= htmlspecialchars($_SESSION['user']) ?> (<?= htmlspecialchars($_SESSION['role']) ?>)
    </div>
</div>