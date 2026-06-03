<?php
session_start();

// Cek autentikasi dan role admin
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Include config
include '../config.php';

// Include log activity
$log_activity_file = '../includes/log_activity.php';
if (file_exists($log_activity_file)) {
    include $log_activity_file;
}

// Definisi fungsi dummy jika file log tidak ada
if (!function_exists('logActivity')) {
    function logActivity($user_id, $activity, $module = 'dashboard') {
        return true;
    }
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$error = '';
$success = '';

// Ambil data user
$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    header("Location: list.php?error=not_found");
    exit();
}

// Proses update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username']);
    $role = $_POST['role'];
    $password = $_POST['password'];
    
    if (empty($username) || empty($role)) {
        $error = "Username dan role wajib diisi!";
    } else {
        // Cek username duplikat (kecuali user yang sedang diedit)
        $check = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $check->bind_param("si", $username, $id);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error = "Username sudah digunakan!";
            $check->close();
        } else {
            $check->close();
            
            // Update dengan atau tanpa password
            if (!empty($password)) {
                // Update dengan password baru
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $conn->prepare("UPDATE users SET username = ?, role = ?, password = ? WHERE id = ?");
                $stmt->bind_param("sssi", $username, $role, $hashed_password, $id);
            } else {
                // Update tanpa mengubah password
                $stmt = $conn->prepare("UPDATE users SET username = ?, role = ? WHERE id = ?");
                $stmt->bind_param("ssi", $username, $role, $id);
            }
            
            if ($stmt->execute()) {
                logActivity($_SESSION['id'], "Mengupdate akun user: {$username}", 'users');
                
                $stmt->close();
                $conn->close();
                
                header("Location: list.php?status=updated");
                exit();
            } else {
                $error = "Gagal mengupdate data: " . $stmt->error;
                $stmt->close();
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .container { max-width: 600px; margin: 50px auto; padding: 20px; }
        .card { background: white; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); padding: 30px; }
        .card-header { margin-bottom: 25px; padding-bottom: 15px; border-bottom: 2px solid #e9ecef; }
        .card-header h2 { margin: 0; color: #333; display: flex; align-items: center; gap: 10px; }
        .form-group { margin-bottom: 20px; position: relative; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: #555; }
        .form-control { width: 100%; padding: 10px 12px; border: 1px solid #ced4da; border-radius: 6px; font-size: 1em; box-sizing: border-box; }
        .form-control:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.15); }
        
        /* ✅ STYLING UNTUK TOGGLE PASSWORD */
        .password-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }
        .password-wrapper input {
            padding-right: 40px;
            flex: 1;
        }
        .toggle-password {
            position: absolute;
            right: 12px;
            top: 50%;
            transform: translateY(-50%);
            cursor: pointer;
            color: #6c757d;
            font-size: 1.1em;
            padding: 5px;
            transition: color 0.2s;
            background: none;
            border: none;
        }
        .toggle-password:hover {
            color: #007bff;
        }
        
        .form-hint { font-size: 0.85em; color: #6c757d; margin-top: 5px; }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 10px 20px; border: none; border-radius: 6px; font-size: 0.95em; font-weight: 500; cursor: pointer; text-decoration: none; transition: 0.2s; }
        .btn-primary { background: #007bff; color: white; }
        .btn-primary:hover { background: #0056b3; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #545b62; }
        .alert { padding: 12px 20px; border-radius: 6px; margin-bottom: 20px; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
    </style>
</head>
<body>

<div class="container">
    <div class="card">
        <div class="card-header">
            <h2><i class="fa-solid fa-user-pen"></i> Edit User: <?= htmlspecialchars($user['username']) ?></h2>
        </div>

        <?php if ($error): ?>
        <div class="alert alert-danger">
            <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label>Username:</label>
                <input type="text" name="username" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" required>
            </div>

            <div class="form-group">
                <label>Role:</label>
                <select name="role" class="form-control" required>
                    <option value="admin" <?= $user['role'] == 'admin' ? 'selected' : '' ?>>Admin</option>
                    <option value="guru" <?= $user['role'] == 'guru' ? 'selected' : '' ?>>Guru</option>
                    <option value="siswa" <?= $user['role'] == 'siswa' ? 'selected' : '' ?>>Siswa</option>
                </select>
            </div>

            <!-- ✅ PASSWORD DENGAN TOGGLE -->
            <div class="form-group">
                <label>Password Baru:</label>
                <div class="password-wrapper">
                    <input type="password" name="password" id="password" class="form-control" placeholder="Kosongkan jika tidak ingin mengubah password">
                    <button type="button" class="toggle-password" id="togglePassword" title="Lihat Password">
                        <i class="fa-solid fa-eye"></i>
                    </button>
                </div>
                <div class="form-hint"><i class="fa-solid fa-info-circle"></i> Kosongkan jika tidak ingin mengubah password</div>
            </div>

            <div style="display: flex; gap: 10px; margin-top: 25px;">
                <a href="list.php" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Kembali
                </a>
                <button type="submit" class="btn btn-primary" style="margin-left: auto;">
                    <i class="fa-solid fa-save"></i> Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>

<!-- ✅ JAVASCRIPT UNTUK TOGGLE PASSWORD -->
<script>
document.getElementById('togglePassword').addEventListener('click', function() {
    const passwordInput = document.getElementById('password');
    const icon = this.querySelector('i');
    
    if (passwordInput.type === 'password') {
        passwordInput.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
        this.title = 'Sembunyikan Password';
    } else {
        passwordInput.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
        this.title = 'Lihat Password';
    }
});
</script>

</body>
</html>