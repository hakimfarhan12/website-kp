<?php
/**
 * File: siswa/hapus.php
 * Deskripsi: Hapus data siswa
 * Location: siakad_smp/siswa/hapus.php
 */

session_start();

// Cek autentikasi dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    $_SESSION['error'] = "Anda tidak memiliki izin untuk mengakses halaman ini.";
    header("Location: ../login.php");
    exit();
}

// ✅ INCLUDE config.php (koneksi database)
include '../config.php';

// ✅ INCLUDE log_activity.php (fungsi logging)
include '../includes/log_activity.php';

// Ambil ID siswa dari URL
$id_siswa = $_GET['id'] ?? 0;

// Validasi ID
if (!$id_siswa || !is_numeric($id_siswa)) {
    header("Location: index.php?error=invalid_id");
    exit();
}

// Ambil data siswa untuk log dan konfirmasi
$stmt = $conn->prepare("SELECT nama, nisn FROM siswa WHERE id_siswa = ?");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();

// Cek apakah data ditemukan
if (!$siswa) {
    header("Location: index.php?error=not_found");
    exit();
}

// Simpan informasi untuk log
$nama_siswa = $siswa['nama'];
$nisn_siswa = $siswa['nisn'];

// Mulai transaksi database (untuk keamanan)
$conn->begin_transaction();

try {
    // Hapus data siswa
    $stmt = $conn->prepare("DELETE FROM siswa WHERE id_siswa = ?");
    $stmt->bind_param("i", $id_siswa);
    
    if (!$stmt->execute()) {
        throw new Exception("Gagal menghapus data siswa: " . $stmt->error);
    }
    
    $stmt->close();
    
    // Commit transaksi
    $conn->commit();
    
    // ✅ CATAT LOG AKTIVITAS
    if (function_exists('logActivity')) {
        logActivity(
            $_SESSION['id'], 
            "Menghapus data siswa: {$nama_siswa} (NISN: {$nisn_siswa})", 
            'siswa'
        );
    }
    
    // Tutup koneksi
    $conn->close();
    
    // Redirect dengan pesan sukses
    header("Location: index.php?status=deleted&msg=" . urlencode("Data siswa {$nama_siswa} berhasil dihapus"));
    exit();
    
} catch (Exception $e) {
    // Rollback transaksi jika ada error
    $conn->rollback();
    
    // Log error
    error_log("[hapus.php] Error: " . $e->getMessage());
    
    // Tutup koneksi
    if (isset($stmt)) $stmt->close();
    $conn->close();
    
    // Redirect dengan pesan error
    header("Location: index.php?error=delete_failed&msg=" . urlencode($e->getMessage()));
    exit();
}
?>