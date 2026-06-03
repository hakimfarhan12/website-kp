<?php
require_once '../includes/session_validation.php';
requireAdmin();

include '../config.php';
include '../includes/log_activity.php';

$message = '';

// Ambil daftar siswa yang belum memiliki akun untuk dropdown (selalu di-load)
$siswa_list = [];
$siswa_query = $conn->query("
    SELECT s.id_siswa, s.nisn, s.nama 
    FROM siswa s 
    LEFT JOIN users u ON s.id_user = u.id 
    WHERE u.id IS NULL 
    ORDER BY s.nama
");
if ($siswa_query) {
    while ($row = $siswa_query->fetch_assoc()) {
        $siswa_list[] = $row;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    $id_siswa = isset($_POST['id_siswa']) ? (int)$_POST['id_siswa'] : null;

    if (empty($username) || empty($password) || empty($role)) {
        $message = "Semua field wajib diisi!";
    } else {
        // Cek apakah username sudah ada
        $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
        $check->bind_param("s", $username);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $message = "Username sudah digunakan!";
        } else {
            // Validasi khusus untuk role siswa
            if ($role === 'siswa') {
                if (empty($id_siswa)) {
                    $message = "Silakan pilih siswa dari daftar yang tersedia!";
                } else {
                    // Cek apakah id_siswa valid dan belum memiliki akun
                    $check_siswa = $conn->prepare("
                        SELECT s.id_siswa, s.nama, s.nisn 
                        FROM siswa s 
                        LEFT JOIN users u ON s.id_user = u.id 
                        WHERE s.id_siswa = ? AND u.id IS NULL
                    ");
                    $check_siswa->bind_param("i", $id_siswa);
                    $check_siswa->execute();
                    $siswa_result = $check_siswa->get_result();
                    
                    if ($siswa_result->num_rows === 0) {
                        $message = "Siswa tidak ditemukan atau sudah memiliki akun!";
                    } else {
                        $siswa_data = $siswa_result->fetch_assoc();
                        $siswa_nama = $siswa_data['nama'];
                        $siswa_nisn = $siswa_data['nisn'];
                    }
                    $check_siswa->close();
                }
            }

            // Jika tidak ada error, simpan ke database dengan transaksi
            if (empty($message)) {
                try {
                    // 🔑 MULAI TRANSAKSI
                    $conn->begin_transaction();
                    
                    // Langkah 1: Insert ke tabel users
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
                    $stmt->bind_param("sss", $username, $hash, $role);
                    $stmt->execute();
                    $new_user_id = $stmt->insert_id;
                    $stmt->close();

                    // Langkah 2: Update relasi untuk siswa
                    if ($role === 'siswa') {
                        $update_siswa = $conn->prepare("UPDATE siswa SET id_user = ? WHERE id_siswa = ?");
                        $update_siswa->bind_param("ii", $new_user_id, $id_siswa);
                        
                        if (!$update_siswa->execute()) {
                            throw new Exception("Gagal mengupdate relasi siswa");
                        }
                        $update_siswa->close();
                    }

                    // 🔑 COMMIT TRANSAKSI
                    $conn->commit();
                    
                    if (function_exists('logActivity')) {
                        if ($role === 'siswa') {
                            logActivity($_SESSION['id'], "Menambahkan akun siswa: {$username} untuk {$siswa_nama} (NISN: {$siswa_nisn})", 'users');
                        } else {
                            logActivity($_SESSION['id'], "Menambahkan akun {$role}: {$username}", 'users');
                        }
                    }

                    // Pesan sukses
                    if ($role === 'siswa') {
                        $message = "✅ Akun siswa berhasil dibuat untuk: {$siswa_nama} (NISN: {$siswa_nisn})!";
                    } else {
                        $message = "✅ Akun berhasil dibuat!";
                    }
                    
                } catch (Exception $e) {
                    // 🔑 ROLLBACK TRANSAKSI
                    $conn->rollback();
                    $message = "❌ Gagal membuat akun: " . $e->getMessage();
                    error_log("Error membuat akun: " . $e->getMessage());
                }
            }
        }
        $check->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah User - SIAKAD SMP</title>
    <!-- CSS Utama -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <!-- Font Awesome untuk ikon -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .form-group {
            margin-bottom: 15px;
        }
        .form-label {
            display: block;
            margin-bottom: 5px;
            font-weight: bold;
        }
        .form-control {
            width: 100%;
            padding: 8px;
            border: 1px solid #ccc;
            border-radius: 4px;
            font-size: 14px;
        }
        .btn {
            padding: 8px 16px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            text-decoration: none;
            display: inline-block;
            text-align: center;
            margin-right: 8px;
            transition: opacity 0.2s;
        }
        .btn-add { background: #17a2b8; color: white; }
        .btn-back { background: #6c757d; color: white; }
        .btn:hover { opacity: 0.9; }
        .alert {
            padding: 10px;
            border-radius: 4px;
            margin: 15px 0;
        }
        .alert-success { background: #d4edda; color: #155724; }
        .alert-danger { background: #f8d7da; color: #721c24; }
        #siswa-select {
            display: none;
        }
    </style>
</head>
<body>

    <?php include '../includes/sidebar.php'; ?>
    
    <div class="main-content" id="mainContent">
        <?php include '../includes/topbar.php'; ?>
        
        <div class="container">
            <h2><i class="fa-solid fa-user-plus"></i> Tambah User Baru</h2>
            
            <?php if ($message): ?>
                <div class="alert <?= strpos($message, '✅') !== false ? 'alert-success' : 'alert-danger' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="userForm">
                <div class="form-group">
                    <label class="form-label">Username:</label>
                    <input type="text" name="username" class="form-control" required value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>">
                </div>
                
                <div class="form-group">
                    <label class="form-label">Password:</label>
                    <input type="password" name="password" class="form-control" required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Role:</label>
                    <select name="role" class="form-control" required id="roleSelect">
                        <option value="">-- Pilih Role --</option>
                        <option value="admin" <?= (isset($_POST['role']) && $_POST['role'] == 'admin') ? 'selected' : '' ?>>Admin</option>
                        <option value="guru" <?= (isset($_POST['role']) && $_POST['role'] == 'guru') ? 'selected' : '' ?>>Guru</option>
                        <option value="siswa" <?= (isset($_POST['role']) && $_POST['role'] == 'siswa') ? 'selected' : '' ?>>Siswa</option>
                    </select>
                </div>
                
                <!-- Dropdown Siswa (muncul hanya saat memilih role siswa) -->
                <div class="form-group" id="siswa-select">
                    <label class="form-label">Pilih Siswa:</label>
                    <select name="id_siswa" class="form-control" <?= (isset($_POST['role']) && $_POST['role'] == 'siswa') ? 'required' : '' ?>>
                        <option value="">-- Pilih Siswa --</option>
                        <?php foreach ($siswa_list as $siswa): ?>
                            <option value="<?= $siswa['id_siswa'] ?>" <?= (isset($_POST['id_siswa']) && $_POST['id_siswa'] == $siswa['id_siswa']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($siswa['nisn']) ?> - <?= htmlspecialchars($siswa['nama']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small class="form-text text-muted">Hanya menampilkan siswa yang belum memiliki akun.</small>
                </div>
                
                <div style="margin-top: 20px;">
                    <button type="submit" class="btn btn-add">
                        <i class="fa-solid fa-save"></i> Simpan User
                    </button>
                    <a href="../dashboard.php" class="btn btn-back">
                        <i class="fa-solid fa-arrow-left"></i> Kembali
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- JavaScript untuk Toggle Sidebar dan Dinamis Form -->
    <script src="../assets/js/script.js"></script>
    <script>
        // Tampilkan/sembunyikan dropdown siswa berdasarkan role yang dipilih
        document.getElementById('roleSelect').addEventListener('change', function() {
            const siswaSelect = document.getElementById('siswa-select');
            const siswaDropdown = siswaSelect.querySelector('select');
            
            if (this.value === 'siswa') {
                siswaSelect.style.display = 'block';
                siswaDropdown.setAttribute('required', 'required');
            } else {
                siswaSelect.style.display = 'none';
                siswaDropdown.removeAttribute('required');
            }
        });

        // Set initial state
        document.addEventListener('DOMContentLoaded', function() {
            const roleSelect = document.getElementById('roleSelect');
            const siswaSelect = document.getElementById('siswa-select');
            const siswaDropdown = siswaSelect.querySelector('select');
            
            // Jika form sudah di-submit sebelumnya dan role = siswa
            if (roleSelect.value === 'siswa') {
                siswaSelect.style.display = 'block';
                siswaDropdown.setAttribute('required', 'required');
            }
        });
    </script>
</body>
</html>