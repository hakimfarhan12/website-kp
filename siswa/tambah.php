<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
include '../includes/log_activity.php';

$error = '';
$success = '';

// Ambil data kelas untuk dropdown
$kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nisn = trim($_POST['nisn']);
    $nama = trim($_POST['nama']);
    $jenis_kelamin = $_POST['jenis_kelamin'];
    $id_kelas = (int)$_POST['id_kelas'];
    $alamat = trim($_POST['alamat']);
    $no_telp = trim($_POST['no_telp'] ?? ''); // Optional
    
    // Validasi
    if (empty($nisn) || empty($nama) || empty($id_kelas)) {
        $error = "NISN, Nama, dan Kelas wajib diisi!";
    } else {
        // ✅ CEK apakah kolom no_telp ada di database
        $columns = $conn->query("SHOW COLUMNS FROM siswa LIKE 'no_telp'");
        $has_no_telp = $columns->num_rows > 0;
        
        if ($has_no_telp) {
            // Database memiliki kolom no_telp
            $stmt = $conn->prepare("
                INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat, no_telp) 
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssisss", $nisn, $nama, $jenis_kelamin, $id_kelas, $alamat, $no_telp);
        } else {
            // Database TIDAK memiliki kolom no_telp
            $stmt = $conn->prepare("
                INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat) 
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssis", $nisn, $nama, $jenis_kelamin, $id_kelas, $alamat);
        }
        
        if ($stmt->execute()) {
            $siswa_id = $stmt->insert_id;

            // Buat akun users otomatis untuk siswa baru
            try {
                $conn->begin_transaction();

                // Tentukan username dasar dari NISN dan pastikan unik
                $base_username = $nisn;
                $username = $base_username;
                $i = 0;
                $check = $conn->prepare("SELECT id FROM users WHERE username = ?");
                $check->bind_param("s", $username);
                while (true) {
                    $check->execute();
                    $res = $check->get_result();
                    if ($res->num_rows === 0) break;
                    $i++; $username = $base_username . '_' . $i;
                }
                $check->close();

                // Password temporer
                $temp_password = bin2hex(random_bytes(4));
                $hashed = password_hash($temp_password, PASSWORD_DEFAULT);

                $role = 'siswa';
                $ins = $conn->prepare("INSERT INTO users (username, password, role, id_siswa, must_change_password, created_at) VALUES (?, ?, ?, ?, 1, NOW())");
                $ins->bind_param("sssi", $username, $hashed, $role, $siswa_id);
                if (!$ins->execute()) throw new Exception('Gagal membuat akun user: ' . $ins->error);
                $new_user_id = $ins->insert_id;
                $ins->close();

                // Update relasi siswa -> users
                $upd = $conn->prepare("UPDATE siswa SET id_user = ? WHERE id_siswa = ?");
                $upd->bind_param("ii", $new_user_id, $siswa_id);
                if (!$upd->execute()) throw new Exception('Gagal mengaitkan akun ke siswa');
                $upd->close();

                $conn->commit();

                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Menambah siswa: {$nama} (NISN: {$nisn}) dan membuat akun pengguna: {$username}", 'siswa');
                }

                $success = "Siswa berhasil ditambahkan dan akun pengguna telah dibuat.";
            } catch (Exception $e) {
                $conn->rollback();
                $error = "Gagal menambahkan siswa/akun: " . $e->getMessage();
            }
        } else {
            $error = "Gagal menambah data: " . $stmt->error;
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
    <title>Tambah Siswa - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container">
        <h2><i class="fa-solid fa-user-plus"></i> Tambah Data Siswa</h2>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if (!empty($success)): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
            <?php if (isset($username) && isset($temp_password)): ?>
                <div class="card" style="padding:12px; margin-bottom:12px;">
                    <strong>Informasi Akun Siswa (Serahkan ke siswa):</strong>
                    <p>Username: <strong><?= htmlspecialchars($username) ?></strong></p>
                    <p>Password Sementara: <strong><?= htmlspecialchars($temp_password) ?></strong></p>
                    <p>Catatan: Pada login pertama siswa akan diminta mengganti username & password.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <form method="POST" class="card">
            <div class="card-body">
                <div class="form-group">
                    <label>NISN <span class="text-danger">*</span>:</label>
                    <input type="text" name="nisn" class="form-control" 
                           value="<?= isset($_POST['nisn']) ? htmlspecialchars($_POST['nisn']) : '' ?>" 
                           placeholder="Contoh: 0012345678" required>
                    <small class="text-muted">10 digit angka</small>
                </div>
                
                <div class="form-group">
                    <label>Nama Lengkap <span class="text-danger">*</span>:</label>
                    <input type="text" name="nama" class="form-control" 
                           value="<?= isset($_POST['nama']) ? htmlspecialchars($_POST['nama']) : '' ?>" 
                           placeholder="Nama lengkap siswa" required>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label>Jenis Kelamin:</label>
                        <select name="jenis_kelamin" class="form-select">
                            <option value="L" <?= (isset($_POST['jenis_kelamin']) && $_POST['jenis_kelamin'] == 'L') ? 'selected' : '' ?>>Laki-laki</option>
                            <option value="P" <?= (isset($_POST['jenis_kelamin']) && $_POST['jenis_kelamin'] == 'P') ? 'selected' : '' ?>>Perempuan</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label>Kelas <span class="text-danger">*</span>:</label>
                        <select name="id_kelas" class="form-select" required>
                            <option value="">-- Pilih Kelas --</option>
                            <?php while ($kelas = $kelas_list->fetch_assoc()): ?>
                                <option value="<?= $kelas['id_kelas'] ?>" 
                                        <?= (isset($_POST['id_kelas']) && $_POST['id_kelas'] == $kelas['id_kelas']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($kelas['nama_kelas']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                
                <div class="form-group">
                    <label>Alamat:</label>
                    <textarea name="alamat" class="form-control" rows="3" 
                              placeholder="Alamat lengkap siswa"><?= isset($_POST['alamat']) ? htmlspecialchars($_POST['alamat']) : '' ?></textarea>
                </div>
                
                <div class="form-group">
                    <label>No. Telepon/HP:</label>
                    <input type="text" name="no_telp" class="form-control" 
                           value="<?= isset($_POST['no_telp']) ? htmlspecialchars($_POST['no_telp']) : '' ?>" 
                           placeholder="Contoh: 081234567890">
                    <small class="text-muted">Opsional - Format: 08xxxxxxxxxx</small>
                </div>
            </div>
            
            <div class="card-footer">
                <a href="index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Batal
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-save"></i> Simpan Data
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.form-group { margin-bottom: 15px; }
.form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; }
.card { background: white; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
.card-body { padding: 20px; }
.card-footer { padding: 15px 20px; border-top: 1px solid #e9ecef; display: flex; gap: 10px; justify-content: flex-end; }
.alert { padding: 12px 15px; border-radius: 4px; margin-bottom: 20px; }
.alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
.text-danger { color: #dc3545; }
.text-muted { color: #6c757d; font-size: 0.875em; }
.btn { padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; }
.btn-primary { background: #007bff; color: white; }
.btn-secondary { background: #6c757d; color: white; }
.form-control, .form-select { width: 100%; padding: 10px; border: 1px solid #ced4da; border-radius: 4px; font-size: 14px; }

@media (max-width: 768px) {
    .form-row { grid-template-columns: 1fr; }
}
</style>

<script src="../assets/js/script.js"></script>

</body>
</html>