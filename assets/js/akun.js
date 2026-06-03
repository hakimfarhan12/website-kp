// Konfirmasi modal
document.addEventListener('DOMContentLoaded', function() {
    const confirmModal = document.getElementById('confirmModal');
    confirmModal.addEventListener('show.bs.modal', function (event) {
        const button = event.relatedTarget;
        const action = button.getAttribute('data-action');
        const id = button.getAttribute('data-id');
        const name = button.getAttribute('data-name');
        
        document.getElementById('action-text').textContent = action === 'nonaktifkan' ? 'nonaktifkan' : 'aktifkan';
        document.getElementById('username-text').textContent = name;
        document.getElementById('confirm-link').href = `manajemen_akun.php?${action}=${id}`;
    });
    
    // Filter tombol reset
    document.querySelectorAll('a[href="manajemen_akun.php"]').forEach(link => {
        link.addEventListener('click', function(e) {
            if (window.location.search) {
                e.preventDefault();
                window.location.href = 'manajemen_akun.php';
            }
        });
    });
});