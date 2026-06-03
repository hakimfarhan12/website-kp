// File: assets/js/script.js

// Fungsi global toggleSidebar
function toggleSidebar() {
    const sidebar = document.getElementById('sidebar');
    const mainContent = document.getElementById('mainContent');
    const overlay = document.getElementById('sidebarOverlay');
    
    if (sidebar) sidebar.classList.toggle('collapsed');
    if (mainContent) mainContent.classList.toggle('expanded');
    if (overlay) overlay.classList.toggle('active');
}

// Event listener untuk tombol (fallback jika onclick tidak bekerja)
document.addEventListener('DOMContentLoaded', function() {
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    if (toggleBtn) {
        toggleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            toggleSidebar();
        });
    }
    
    // Overlay click untuk mobile
    const overlay = document.getElementById('sidebarOverlay');
    if (overlay) {
        overlay.addEventListener('click', function() {
            const sidebar = document.getElementById('sidebar');
            const mainContent = document.getElementById('mainContent');
            if (sidebar) sidebar.classList.remove('collapsed');
            if (mainContent) mainContent.classList.remove('expanded');
            overlay.classList.remove('active');
        });
    }
});

// === 🚀 INIT ON PAGE LOAD ===
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    
    // Desktop: Restore saved state
    if (window.innerWidth > 768 && localStorage.getItem('sidebarCollapsed') === 'true') {
        sidebar.classList.add('collapsed');
        document.querySelector('.main-content').classList.add('collapsed');
    }
    
    // Close sidebar on link click (mobile)
    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-nav a').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 768) {
                    toggleSidebar();
                }
            });
        });
    }
    
    // Handle resize (reset mobile state)
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (window.innerWidth > 768) {
                const overlay = document.getElementById('sidebarOverlay');
                if (overlay) overlay.classList.remove('show');
                document.body.style.overflow = '';
            }
        }, 250);
    });
});

// === 🍞 TOAST NOTIFICATION ===
function showToast(message, type = 'info', duration = 4000) {
    const existing = document.getElementById('toast-notification');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.id = 'toast-notification';
    
    const icons = { success: '✅', error: '❌', warning: '⚠️', info: 'ℹ️' };
    const colors = {
        success: { bg: '#28a745', border: '#218838' },
        error: { bg: '#dc3545', border: '#c82333' },
        warning: { bg: '#ffc107', border: '#e0a800', text: '#212529' },
        info: { bg: '#0056b3', border: '#004494' }
    };
    
    const style = colors[type] || colors.info;
    
    toast.style.cssText = `
        position: fixed; top: 20px; right: 20px;
        padding: 14px 20px; border-radius: 8px;
        background: ${style.bg}; border-left: 4px solid ${style.border};
        color: ${style.text || 'white'}; font-weight: 500; font-size: 14px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.2); z-index: 10000;
        display: flex; align-items: center; gap: 10px;
        max-width: 350px; animation: slideInRight 0.3s ease-out;
    `;
    
    const safeMessage = String(message).replace(/[<>&"']/g, c => ({'<':'&lt;','>':'&gt;','&':'&amp;','"':'&quot;',"'":'&#39;'}[c]));
    toast.innerHTML = `<span style="font-size:18px">${icons[type] || icons.info}</span><span>${safeMessage}</span>`;
    
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.3s ease-in forwards';
        setTimeout(() => toast.remove(), 300);
    }, duration);
}

// Add animations
if (!document.getElementById('toast-animations')) {
    const s = document.createElement('style');
    s.id = 'toast-animations';
    s.textContent = `
        @keyframes slideInRight { from { transform: translateX(120%); opacity: 0; } to { transform: translateX(0); opacity: 1; } }
        @keyframes slideOutRight { from { transform: translateX(0); opacity: 1; } to { transform: translateX(120%); opacity: 0; } }
    `;
    document.head.appendChild(s);
}

// === 🗑️ CONFIRM DELETE ===
function confirmDelete(url, msg = null) {
    if (confirm(msg || '⚠️ Apakah Anda yakin ingin menghapus data ini?')) {
        window.location.href = url;
    }
}

// === ✅ FORM VALIDATION ===
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return true;
    
    let firstInvalid = null;
    form.querySelectorAll('input[required], select[required], textarea[required]').forEach(field => {
        if (field.offsetParent === null || field.disabled) return;
        if (field.value.trim() === '') {
            if (!firstInvalid) firstInvalid = field;
            field.style.borderColor = '#dc3545';
        } else {
            field.style.borderColor = '';
        }
    });
    
    if (firstInvalid) {
        showToast('⚠️ Harap lengkapi semua field yang wajib diisi!', 'warning');
        firstInvalid.focus();
        if (window.innerWidth <= 768) {
            setTimeout(() => firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' }), 100);
        }
        return false;
    }
    return true;
}

// Reset error on input
document.addEventListener('input', e => {
    if (e.target.classList.contains('form-control') || ['SELECT','TEXTAREA'].includes(e.target.tagName)) {
        e.target.style.borderColor = '';
    }
});

// === 🔔 URL NOTIFICATIONS ===
(function() {
    const params = new URLSearchParams(window.location.search);
    const msgs = {
        'deleted': { msg: '🗑️ Data berhasil dihapus!', type: 'success' },
        'added': { msg: '✅ Data berhasil ditambahkan!', type: 'success' },
        'updated': { msg: '✏️ Data berhasil diperbarui!', type: 'success' },
        'imported': { msg: '📥 Data berhasil diimpor!', type: 'success' },
        'success': { msg: '✅ Operasi berhasil!', type: 'success' },
    };
    
    for (const [key, config] of Object.entries(msgs)) {
        if (params.has(key)) {
            showToast(config.msg, config.type);
            break;
        }
    }
    
    if (params.has('error')) {
        const errorMap = {
            'invalid_id': 'ID tidak valid.',
            'not_found': 'Data tidak ditemukan.',
            'duplicate': 'Data sudah ada.',
            'not_authorized': 'Anda tidak memiliki izin.'
        };
        const code = params.get('error');
        showToast('❌ ' + (errorMap[code] || 'Terjadi kesalahan.'), 'error', 6000);
    }
})();

// === SIDEBAR TOGGLE ===
document.addEventListener('DOMContentLoaded', function() {
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebarOverlay');
    const menuToggle = document.getElementById('menuToggle');
    const sidebarClose = document.getElementById('sidebarClose');
    
    // Fungsi buka sidebar
    function openSidebar() {
        sidebar.classList.add('active');
        overlay.classList.add('show');
        document.body.style.overflow = 'hidden'; // Prevent scroll
    }
    
    // Fungsi tutup sidebar
    function closeSidebar() {
        sidebar.classList.remove('active');
        overlay.classList.remove('show');
        document.body.style.overflow = '';
    }
    
    // Event listener toggle
    if (menuToggle) {
        menuToggle.addEventListener('click', openSidebar);
    }
    
    if (sidebarClose) {
        sidebarClose.addEventListener('click', closeSidebar);
    }
    
    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }
    
    // Tutup sidebar saat klik link menu (mobile)
    if (sidebar) {
        sidebar.querySelectorAll('.sidebar-nav a').forEach(link => {
            link.addEventListener('click', function() {
                if (window.innerWidth <= 768) {
                    closeSidebar();
                }
            });
        });
    }
    
    // Handle resize
    let resizeTimer;
    window.addEventListener('resize', function() {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (window.innerWidth > 768) {
                closeSidebar();
            }
        }, 250);
    });
});