<?php
/**
 * File: includes/session_validation.php
 * Deskripsi: Fungsi untuk validasi session yang konsisten di seluruh modul
 * Location: siakad_smp/includes/session_validation.php
 */

/**
 * Validasi session dengan pola yang konsisten
 * 
 * @param array $allowed_roles Array role yang diizinkan
 * @param bool $redirect Jika true, redirect ke login jika gagal
 * @return bool True jika session valid
 */
function validateSession($allowed_roles = ['admin', 'guru', 'siswa'], $redirect = true) {
    // Cek apakah session sudah aktif
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    
    // Cek apakah session ada dan role diizinkan
    if (!isset($_SESSION['user']) || !isset($_SESSION['role']) || !in_array($_SESSION['role'], $allowed_roles)) {
        if ($redirect) {
            $_SESSION['error'] = "Session tidak valid atau Anda tidak memiliki izin untuk mengakses halaman ini.";
            header("Location: ../login.php");
            exit();
        }
        return false;
    }
    
    return true;
}

/**
 * Validasi role spesifik untuk aksi sensitif
 * 
 * @param string $required_role Role yang dibutuhkan
 * @param bool $redirect Jika true, redirect jika gagal
 * @return bool True jika role sesuai
 */
function requireRole($required_role, $redirect = true) {
    if (!validateSession(['admin', 'guru', 'siswa'], false)) {
        if ($redirect) {
            $_SESSION['error'] = "Silakan login terlebih dahulu.";
            header("Location: ../login.php");
            exit();
        }
        return false;
    }
    
    if ($_SESSION['role'] !== $required_role) {
        if ($redirect) {
            $_SESSION['error'] = "Anda tidak memiliki izin untuk melakukan aksi ini.";
            header("Location: ../login.php");
            exit();
        }
        return false;
    }
    
    return true;
}

/**
 * Validasi multiple roles (admin OR guru OR siswa)
 * 
 * @param array $required_roles Array role yang diizinkan
 * @param bool $redirect Jika true, redirect jika gagal
 * @return bool True jika salah satu role sesuai
 */
function requireRoles($required_roles, $redirect = true) {
    if (!validateSession(['admin', 'guru', 'siswa'], false)) {
        if ($redirect) {
            $_SESSION['error'] = "Silakan login terlebih dahulu.";
            header("Location: ../login.php");
            exit();
        }
        return false;
    }
    
    if (!in_array($_SESSION['role'], $required_roles)) {
        if ($redirect) {
            $_SESSION['error'] = "Anda tidak memiliki izin untuk mengakses halaman ini.";
            header("Location: ../login.php");
            exit();
        }
        return false;
    }
    
    return true;
}

/**
 * Validasi untuk aksi admin (hanya admin yang boleh)
 * 
 * @param bool $redirect Jika true, redirect jika gagal
 * @return bool True jika role admin
 */
function requireAdmin($redirect = true) {
    return requireRole('admin', $redirect);
}

/**
 * Validasi untuk aksi guru (admin atau guru)
 * 
 * @param bool $redirect Jika true, redirect jika gagal
 * @return bool True jika admin atau guru
 */
function requireGuru($redirect = true) {
    return requireRoles(['admin', 'guru'], $redirect);
}

/**
 * Validasi untuk aksi siswa (admin, guru, atau siswa)
 * 
 * @param bool $redirect Jika true, redirect jika gagal
 * @return bool True jika admin, guru, atau siswa
 */
function requireSiswaAccess($redirect = true) {
    return requireRoles(['admin', 'guru', 'siswa'], $redirect);
}

/**
 * Validasi untuk aksi tertentu (misal: guru hanya bisa lihat mapelnya sendiri)
 * 
 * @param array $permissions Array permission yang diizinkan
 * @param array $context Data konteks tambahan (misal: id_guru, id_kelas)
 * @param bool $redirect Jika true, redirect jika gagal
 * @return bool True jika permission diizinkan
 */
function checkPermission($permissions, $context = [], $redirect = true) {
    // Validasi dasar session
    if (!validateSession(['admin', 'guru', 'siswa'], false)) {
        if ($redirect) {
            $_SESSION['error'] = "Silakan login terlebih dahulu.";
            header("Location: ../login.php");
            exit();
        }
        return false;
    }
    
    // Admin memiliki semua permission
    if ($_SESSION['role'] === 'admin') {
        return true;
    }
    
    // Cek permission spesifik
    foreach ($permissions as $permission) {
        switch ($permission) {
            case 'own_data':
                // User bisa mengakses data miliknya sendiri
                if (isset($context['own_id']) && $_SESSION['id'] == $context['own_id']) {
                    return true;
                }
                break;
                
            case 'own_class':
                // Guru bisa mengakses kelas yang diampu
                if ($_SESSION['role'] === 'guru' && isset($context['id_kelas'])) {
                    global $conn;
                    $stmt = $conn->prepare("SELECT 1 FROM guru_mapel WHERE id_guru = ? AND id_kelas = ?");
                    $stmt->bind_param("ii", $_SESSION['id_guru'], $context['id_kelas']);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $has_access = $result->num_rows > 0;
                    $stmt->close();
                    return $has_access;
                }
                break;
                
            case 'own_students':
                // Guru bisa mengaksis siswa di kelas yang diampu
                if ($_SESSION['role'] === 'guru' && isset($context['id_kelas'])) {
                    global $conn;
                    $stmt = $conn->prepare("SELECT 1 FROM guru_mapel WHERE id_guru = ? AND id_kelas = ?");
                    $stmt->bind_param("ii", $_SESSION['id_guru'], $context['id_kelas']);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    $has_access = $result->num_rows > 0;
                    $stmt->close();
                    return $has_access;
                }
                break;
        }
    }
    
    if ($redirect) {
        $_SESSION['error'] = "Anda tidak memiliki izin untuk melakukan aksi ini.";
        header("Location: ../login.php");
        exit();
    }
    
    return false;
}

?>