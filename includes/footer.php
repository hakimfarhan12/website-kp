<?php
/**
 * File: includes/footer.php
 * Deskripsi: Footer universal untuk semua halaman SIAKAD SMP
 * Usage: include 'includes/footer.php'; (root) atau include '../includes/footer.php'; (subfolder)
 */
?>

    </div> <!-- /.container -->
    
    <!-- Footer -->
    <footer class="site-footer">
        <div class="footer-content">
            <span>&copy; <?= date('Y') ?> <strong>SIAKAD SMP</strong>. Dibuat dengan <i class="fa-solid fa-heart" style="color:#dc3545"></i> untuk Sekolah Anda.</span>
            <?php if (defined('APP_VERSION')): ?>
                <small class="version">v<?= APP_VERSION ?></small>
            <?php endif; ?>
        </div>
    </footer>
    
</main> <!-- /.main-content -->

<!-- JavaScript Libraries -->
<script src="../assets/js/script.js"></script>
<script src="../assets/js/sidebars.js"></script>
<?php if (isset($page_scripts) && is_array($page_scripts)): ?>
    <?php foreach ($page_scripts as $script): ?>
        <script src="<?= htmlspecialchars($script) ?>"></script>
    <?php endforeach; ?>
<?php endif; ?>

<!-- Toast Notification Container -->
<div id="toast-container"></div>

</body>
</html>