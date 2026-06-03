<?php
/**
 * File: includes/log_activity.php
 * Deskripsi: Fungsi untuk mencatat log aktivitas sistem
 * Location: siakad_smp/includes/log_activity.php
 */

// ✅ CEK apakah fungsi sudah ada (untuk menghindari error redeclare)
if (!function_exists('logActivity')) {
    
    /**
     * Fungsi log activity yang konsisten dengan struktur tabel log_activity
     * 
     * @param int|null $user_id ID pengguna dari session
     * @param string $activity Deskripsi aktivitas
     * @param string $module Modul yang diakses (default: 'dashboard')
     * @return bool True jika berhasil, false jika gagal
     */
    function logActivity($user_id, $activity, $module = 'dashboard') {
        // Akses koneksi database global
        global $conn;
        
        // Validasi koneksi database
        if (!isset($conn) || !$conn || $conn->connect_error) {
            error_log("[logActivity] Database connection failed");
            return false;
        }
        
        // Validasi input minimal
        if (empty($activity)) {
            error_log("[logActivity] Empty activity description");
            return false;
        }
        
        // Truncate activity jika terlalu panjang
        $activity = substr(trim($activity), 0, 255);
        $module = substr(trim($module), 0, 100);
        
        // Ambil metadata request
        $ip_address = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $user_agent = substr($_SERVER['HTTP_USER_AGENT'] ?? 'unknown', 0, 255);
        $created_at = date('Y-m-d H:i:s');
        
        try {
            // Prepare statement
            $stmt = $conn->prepare("
                INSERT INTO log_activity (
                    id_user, 
                    activity, 
                    module, 
                    ip_address, 
                    user_agent, 
                    created_at
                ) VALUES (?, ?, ?, ?, ?, ?)
            ");
            
            if (!$stmt) {
                error_log("[logActivity] Prepare failed: " . $conn->error);
                return false;
            }
            
            // Bind parameter: i=integer, s=string
            $stmt->bind_param("isssss", $user_id, $activity, $module, $ip_address, $user_agent, $created_at);
            
            // Execute
            $executed = $stmt->execute();
            
            if (!$executed) {
                error_log("[logActivity] Execute failed: " . $stmt->error);
                $stmt->close();
                return false;
            }
            
            // Cleanup
            $stmt->close();
            return true;
            
        } catch (Exception $e) {
            error_log("[logActivity] Exception: " . $e->getMessage());
            return false;
        }
    }
    
} // End function_exists check

/**
 * Fungsi helper: Log activity dengan data dari session secara otomatis
 * 
 * @param string $activity Deskripsi aktivitas
 * @param string $module Modul yang diakses
 * @return bool
 */
if (!function_exists('logUserActivity')) {
    function logUserActivity($activity, $module = 'dashboard') {
        $user_id = isset($_SESSION['id']) ? (int)$_SESSION['id'] : null;
        return logActivity($user_id, $activity, $module);
    }
}

/**
 * Fungsi helper: Log activity untuk aksi CRUD yang umum
 * 
 * @param string $action Aksi: 'create', 'read', 'update', 'delete'
 * @param string $resource Nama resource: 'siswa', 'guru', 'nilai', dll
 * @param int|null $resource_id ID resource yang diakses (opsional)
 * @return bool
 */
if (!function_exists('logCRUD')) {
    function logCRUD($action, $resource, $resource_id = null) {
        $actions = [
            'create' => 'Menambahkan data',
            'read' => 'Melihat data',
            'update' => 'Memperbarui data',
            'delete' => 'Menghapus data'
        ];
        
        $action_label = $actions[$action] ?? $action;
        $id_info = $resource_id ? " (ID: $resource_id)" : '';
        
        return logUserActivity(
            "{$action_label} {$resource}{$id_info}", 
            $resource
        );
    }
}

?>