<?php
session_start();

if (!isset($_SESSION['id'])) {
    header('Location: login.php'); exit();
}

include 'config.php';
include 'includes/log_activity.php';

$user_id = (int)$_SESSION['id'];
$error = '';
$success = '';

// Pastikan user masih memerlukan pergantian
$check = $conn->prepare("SELECT username, must_change_password FROM users WHERE id = ? LIMIT 1");
$check->bind_param("i", $user_id);
$check->execute();
$res = $check->get_result();
if ($res->num_rows === 0) {
    header('Location: login.php'); exit();
}
$user = $res->fetch_assoc();
$check->close();

if (empty($user['must_change_password']) || $user['must_change_password'] != 1) {
    header('Location: dashboard.php'); exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_username = trim($_POST['username'] ?? '');
    $new_password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (empty($new_username) || empty($new_password) || empty($confirm)) {
        $error = 'Semua field wajib diisi.';
    } elseif ($new_password !== $confirm) {
        $error = 'Password dan konfirmasi tidak cocok.';
    } else {
        // cek username unik (kecuali milik user sendiri)
        $chk = $conn->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $chk->bind_param("si", $new_username, $user_id);
        $chk->execute();
        if ($chk->get_result()->num_rows > 0) {
            $error = 'Username sudah digunakan oleh akun lain.';
            $chk->close();
        } else {
            $chk->close();
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $upd = $conn->prepare("UPDATE users SET username = ?, password = ?, must_change_password = 0 WHERE id = ?");
            $upd->bind_param("ssi", $new_username, $hashed, $user_id);
            if ($upd->execute()) {
                if (function_exists('logActivity')) logActivity($user_id, "Mengganti username/password pada login pertama", 'auth');
                $upd->close();
                unset($_SESSION['must_change_password']);
                $_SESSION['user'] = $new_username;
                header('Location: dashboard.php'); exit();
            } else {
                $error = 'Gagal menyimpan perubahan: ' . $upd->error;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Paksa Ganti Username & Password - SIAKAD SMP</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div style="max-width:480px;margin:40px auto;background:#fff;padding:20px;border-radius:8px;box-shadow:0 4px 12px rgba(0,0,0,0.05);">
        <h3>Ganti Username & Password (Login Pertama)</h3>
        <?php if ($error): ?>
            <div style="background:#f8d7da;color:#721c24;padding:10px;border-radius:6px;margin-bottom:12px;"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div style="margin-bottom:10px;">
                <label>Username baru</label>
                <input type="text" name="username" value="<?= htmlspecialchars($user['username']) ?>" required class="form-control">
            </div>
            <div style="margin-bottom:10px;">
                <label>Password baru</label>
                <input type="password" name="password" required class="form-control">
            </div>
            <div style="margin-bottom:10px;">
                <label>Konfirmasi password</label>
                <input type="password" name="confirm_password" required class="form-control">
            </div>
            <div style="display:flex;gap:8px;justify-content:flex-end;margin-top:12px;">
                <button type="submit" class="btn btn-primary">Simpan & Lanjut</button>
            </div>
        </form>
    </div>
</body>
</html>
