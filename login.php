<?php
/**
 * File: login.php
 * Location: siakad_smp/login.php
 */

// ✅ PERBAIKAN 1: Cek session sudah aktif atau belum
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ✅ PERBAIKAN 2: Cek apakah sedang logout (dari parameter URL)
$is_logging_out = isset($_GET['logout']) && $_GET['logout'] === 'true';

// ✅ PERBAIKAN 3: Hanya redirect jika session LENGKAP dan TIDAK sedang logout
if (!$is_logging_out && 
    !empty($_SESSION['user']) && 
    !empty($_SESSION['role']) && 
    !empty($_SESSION['id'])) {
    
    // Gunakan ob_end_clean() untuk clear buffer sebelum redirect
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    header("Location: dashboard.php");
    exit();
}

// Proses login
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($username) || empty($password)) {
        $error = "Username dan password wajib diisi.";
    } else {
        include 'config.php';
        include 'includes/log_activity.php';

        $stmt = $conn->prepare("SELECT id, username, password, role, id_guru, id_siswa, must_change_password FROM users WHERE username = ?");
        $stmt->bind_param("s", $username);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $user = $result->fetch_assoc();
            if (password_verify($password, $user['password'])) {
                $_SESSION['user'] = $user['username'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['id'] = $user['id'];
                $_SESSION['id_guru'] = null;
                $_SESSION['id_siswa'] = null;

                if ($user['role'] === 'guru') {
                    $_SESSION['id_guru'] = $user['id_guru'] ?? null;
                    if (empty($_SESSION['id_guru'])) {
                        $guru_stmt = $conn->prepare("SELECT id_guru FROM guru WHERE id_user = ?");
                        $guru_stmt->bind_param("i", $user['id']);
                        $guru_stmt->execute();
                        $guru_result = $guru_stmt->get_result();
                        if ($guru_result->num_rows > 0) {
                            $_SESSION['id_guru'] = $guru_result->fetch_assoc()['id_guru'];
                        }
                        $guru_stmt->close();
                    }
                }

                if ($user['role'] === 'siswa') {
                    $_SESSION['id_siswa'] = $user['id_siswa'] ?? null;
                    if (empty($_SESSION['id_siswa'])) {
                        $siswa_stmt = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_user = ?");
                        $siswa_stmt->bind_param("i", $user['id']);
                        $siswa_stmt->execute();
                        $siswa_result = $siswa_stmt->get_result();
                        
                        if ($siswa_result->num_rows > 0) {
                            $siswa_data = $siswa_result->fetch_assoc();
                            $_SESSION['id_siswa'] = $siswa_data['id_siswa'];
                        }
                        $siswa_stmt->close();
                    }
                }

                logActivity($_SESSION['id'], "Login berhasil: {$user['username']} ({$user['role']})", 'auth');

                // Jika harus ganti password, arahkan ke halaman perubahan dulu
                if (!empty($user['must_change_password']) && $user['must_change_password'] == 1) {
                    $_SESSION['must_change_password'] = 1;
                    // Clear buffer sebelum redirect
                    if (ob_get_level()) {
                        ob_end_clean();
                    }
                    header("Location: force_change_password.php");
                    exit();
                }

                // Clear buffer sebelum redirect
                if (ob_get_level()) {
                    ob_end_clean();
                }
                
                header("Location: dashboard.php");
                exit();
            } else {
                $error = "Password salah.";
                logActivity(0, "Gagal login: password salah untuk username {$username}", 'auth');
            }
        } else {
            $error = "Username tidak ditemukan.";
            logActivity(0, "Gagal login: username tidak ditemukan ({$username})", 'auth');
        }
        $stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SIAKAD SMP</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* ... CSS tetap sama seperti sebelumnya ... */
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { background-color: #f5f5f5; display: flex; height: 100vh; overflow: hidden; }
        .left-panel { width: 35%; background: #1d04ffff; color: white; display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 20px; }
        .right-panel { width: 65%; background: url('assets/images/sekolah.png') center center / cover no-repeat; display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 20px; position: relative; }
        .right-panel::before { content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 100%; background: rgba(255, 255, 255, 0.85); z-index: 1; }
        .logo-container { text-align: center; margin-bottom: 30px; }
        .logo-container img { width: 150px; height: auto; border-radius: 50%; box-shadow: 0 4px 12px rgba(0,0,0,0.1); background: white; padding: 10px; }
        .logo-container h2 { font-size: 1.5em; margin-top: 15px; color: #ffffff; }
        .form-container { width: 100%; max-width: 400px; padding: 30px; background: white; border-radius: 10px; box-shadow: 0 4px 20px rgba(0,0,0,0.05); z-index: 2; position: relative; }
        .form-title { text-align: center; margin-bottom: 20px; color: #333; font-weight: 600; }
        .form-group { margin-bottom: 20px; position: relative; }
        label { display: block; margin-bottom: 5px; color: #555; font-size: 0.9em; }
        input[type="text"], input[type="password"] { width: 100%; padding: 12px 40px 12px 12px; border: 1px solid #ddd; border-radius: 5px; font-size: 1em; }
        .toggle-password { position: absolute; right: 12px; top: 38px; cursor: pointer; color: #777; font-size: 1.1em; }
        .btn-login { width: 100%; padding: 12px; background: #0056b3; color: white; border: none; border-radius: 5px; cursor: pointer; font-size: 1em; font-weight: 600; }
        .btn-login:hover { background: #004494; }
        .error-message { background: #f8d7da; color: #721c24; padding: 10px; border-radius: 5px; margin-bottom: 20px; text-align: center; }
        .warning-message { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; padding: 15px; border-radius: 8px; margin: 20px 0; font-size: 0.9em; }
        .footer { text-align: center; margin-top: 20px; font-size: 0.8em; color: #000000; }
    </style>
</head>
<body>

    <div class="left-panel">
        <div class="logo-container">
            <img src="assets/images/logo_smp.png" alt="Logo SMP">
            <h2>SIAKAD SMP</h2>
            <p>Sistem Informasi Akademik SMP</p>
        </div>
        <div class="footer">
            <p>© <?= date('Y') ?> SIAKAD SMP</p>
            <p>Developed by TIM IT</p>
        </div>
    </div>

    <div class="right-panel">
        <div class="form-container">
            <div class="form-title">🔐 Masuk ke SIAKAD SMP</div>

            <?php if ($error): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>

            <div class="warning-message">
                <i class="fa-solid fa-exclamation-triangle"></i>
                <strong>PERHATIAN!</strong><br>
                Jika Anda lupa password atau belum memiliki akun, 
                <strong>segera hubungi admin secara langsung</strong> di kantor tata usaha sekolah.
            </div>

            <form method="POST" action="">
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" value="<?= isset($_POST['username']) ? htmlspecialchars($_POST['username']) : '' ?>" required>
                </div>

                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required>
                    <span class="toggle-password" id="togglePassword">
                        <i class="fa fa-eye"></i>
                    </span>
                </div>

                <button type="submit" class="btn-login">Masuk</button>
            </form>

            <div class="footer" style="margin-top: 20px;">
                <strong>Hubungi Admin:</strong> Kantor Tata Usaha SMP FDS Al-Manshuriyah Cimanggu
            </div>
        </div>
    </div>

    <script>
    document.getElementById('togglePassword').addEventListener('click', function() {
        const passwordField = document.getElementById('password');
        const icon = this.querySelector('i');
        if (passwordField.type === 'password') {
            passwordField.type = 'text';
            icon.classList.remove('fa-eye');
            icon.classList.add('fa-eye-slash');
        } else {
            passwordField.type = 'password';
            icon.classList.remove('fa-eye-slash');
            icon.classList.add('fa-eye');
        }
    });
    </script>
</body>
</html>