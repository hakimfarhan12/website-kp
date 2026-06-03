<?php
/**
 * File: guru/tambah.php
 * Deskripsi: Tambah data guru
 * Location: siakad_smp/guru/tambah.php
 */

session_start();

// Cek autentikasi dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// Include config dan log_activity
include '../config.php';
include '../includes/log_activity.php';

$error = '';
$success = '';

// Proses tambah data guru
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nip = trim($_POST['nip']);
    $nama = trim($_POST['nama']);
    $alamat = trim($_POST['alamat']);
    $no_hp = trim($_POST['no_hp'] ?? '');
    
    // Validasi
    if (empty($nip) || empty($nama)) {
        $error = "NIP dan Nama wajib diisi!";
    } else {
        // ✅ CEK apakah NIP sudah ada di database
        $check_nip = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ?");
        $check_nip->bind_param("s", $nip);
        $check_nip->execute();
        $result = $check_nip->get_result();
        
        if ($result->num_rows > 0) {
            // NIP sudah ada
            $error = "NIP <strong>" . htmlspecialchars($nip) . "</strong> sudah terdaftar! Silakan gunakan NIP yang lain.";
            $check_nip->close();
        } else {
            // NIP belum ada, lanjutkan insert
            $check_nip->close();
            
            // Cek apakah kolom no_hp ada di tabel guru
            $col_check = $conn->query("SHOW COLUMNS FROM guru LIKE 'no_hp'");
            $has_no_hp = $col_check->num_rows > 0;
            
            try {
                if ($has_no_hp) {
                    $stmt = $conn->prepare("
                        INSERT INTO guru (nip, nama, alamat, no_hp) 
                        VALUES (?, ?, ?, ?)
                    ");
                    $stmt->bind_param("ssss", $nip, $nama, $alamat, $no_hp);
                } else {
                    $stmt = $conn->prepare("
                        INSERT INTO guru (nip, nama, alamat) 
                        VALUES (?, ?, ?)
                    ");
                    $stmt->bind_param("sss", $nip, $nama, $alamat);
                }
                
                if ($stmt->execute()) {
                    $id_guru_baru = $stmt->insert_id;

                    // Buat akun users otomatis untuk guru baru
                    try {
                        $conn->begin_transaction();

                        // Username dasar dari NIP
                        $base_username = $nip;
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

                        $temp_password = bin2hex(random_bytes(4));
                        $hashed = password_hash($temp_password, PASSWORD_DEFAULT);
                        $role = 'guru';

                        $ins = $conn->prepare("INSERT INTO users (username, password, role, id_guru, must_change_password, created_at) VALUES (?, ?, ?, ?, 1, NOW())");
                        $ins->bind_param("sssi", $username, $hashed, $role, $id_guru_baru);
                        if (!$ins->execute()) throw new Exception('Gagal membuat akun user: ' . $ins->error);
                        $new_user_id = $ins->insert_id;
                        $ins->close();

                        // Update relasi guru -> users (kolom id_user di tabel guru)
                        $upd = $conn->prepare("UPDATE guru SET id_user = ? WHERE id_guru = ?");
                        $upd->bind_param("ii", $new_user_id, $id_guru_baru);
                        if (!$upd->execute()) throw new Exception('Gagal mengaitkan akun ke guru');
                        $upd->close();

                        $conn->commit();

                        if (function_exists('logActivity')) {
                            logActivity(
                                $_SESSION['id'], 
                                "Menambah data guru: {$nama} (NIP: {$nip}) dan membuat akun pengguna: {$username}",
                                'guru'
                            );
                        }

                        $success = "Data guru berhasil ditambahkan dan akun pengguna telah dibuat.";
                    } catch (Exception $e) {
                        $conn->rollback();
                        $error = "Gagal menambahkan guru/akun: " . $e->getMessage();
                    }

                    $stmt->close();
                } else {
                    // Handle error lainnya
                    $error = "Gagal menambah data: " . $stmt->error;
                    $stmt->close();
                }
            } catch (Exception $e) {
                // Handle duplicate entry error
                if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                    $error = "NIP <strong>" . htmlspecialchars($nip) . "</strong> sudah terdaftar! Silakan gunakan NIP yang lain.";
                } else {
                    $error = "Terjadi kesalahan: " . $e->getMessage();
                }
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
    <title>Tambah Data Guru - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .container { max-width: 600px; padding: 20px; }
        .page-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid #e9ecef;
        }
        .page-header i {
            font-size: 1.8em;
            color: #007bff;
        }
        .page-header h2 {
            margin: 0;
            font-size: 1.5em;
            color: #333;
        }
        .form-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        .alert {
            padding: 12px 20px;
            margin: 0;
            border-radius: 0;
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 500;
        }
        .alert-danger {
            background: #f8d7da;
            color: #721c24;
            border-left: 4px solid #dc3545;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border-left: 4px solid #28a745;
        }
        .alert-warning {
            background: #fff3cd;
            color: #856404;
            border-left: 4px solid #ffc107;
        }
        .form-body {
            padding: 25px 30px;
        }
        .form-group {
            margin-bottom: 20px;
        }
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #333;
            font-size: 0.95em;
        }
        .form-group label .required {
            color: #dc3545;
            margin-left: 3px;
        }
        .form-group .form-text {
            font-size: 0.8em;
            color: #6c757d;
            margin-top: 5px;
            display: block;
        }
        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1em;
            transition: all 0.2s;
            background: #fff;
        }
        .form-control:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0,123,255,0.15);
        }
        .form-control.error {
            border-color: #dc3545;
        }
        textarea.form-control {
            resize: vertical;
            min-height: 80px;
        }
        .form-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            background: #f8f9fa;
            border-top: 1px solid #e9ecef;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 24px;
            border: none;
            border-radius: 8px;
            font-size: 0.95em;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s;
        }
        .btn-primary {
            background: #007bff;
            color: white;
        }
        .btn-primary:hover {
            background: #0056b3;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(0,123,255,0.3);
        }
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        .btn-secondary:hover {
            background: #545b62;
        }
        @media (max-width: 768px) {
            .container { padding: 15px; }
            .form-body { padding: 20px; }
            .form-footer { 
                flex-direction: column; 
                gap: 10px; 
                padding: 15px 20px;
            }
            .form-footer .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>

<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container">
        <!-- Page Header -->
        <div class="page-header">
            <i class="fa-solid fa-user-plus"></i>
            <h2>Tambah Data Guru</h2>
        </div>
        
        <!-- Alert Messages -->
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= $error ?>
            </div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fa-solid fa-circle-check"></i>
                <?= htmlspecialchars($success) ?>
            </div>
            <?php if (isset($username) && isset($temp_password)): ?>
                <div class="card" style="padding:12px; margin-bottom:12px;">
                    <strong>Informasi Akun Guru (Serahkan ke guru):</strong>
                    <p>Username: <strong><?= htmlspecialchars($username) ?></strong></p>
                    <p>Password Sementara: <strong><?= htmlspecialchars($temp_password) ?></strong></p>
                    <p>Catatan: Pada login pertama guru akan diminta mengganti username & password.</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
        
        <!-- Form Card -->
        <form method="POST" class="form-card">
            <div class="form-body">
                
                <!-- NIP -->
                <div class="form-group">
                    <label>NIP <span class="required">*</span></label>
                    <input type="text" name="nip" id="nip" class="form-control <?= $error && strpos($error, 'NIP') !== false ? 'error' : '' ?>" 
                           value="<?= isset($_POST['nip']) ? htmlspecialchars($_POST['nip']) : '' ?>" 
                           placeholder="Masukkan NIP" required
                           onblur="checkNIP(this.value)">
                    <small class="form-text"><i class="fa-solid fa-info-circle"></i> Nomor Induk Pegawai (harus unik)</small>
                    <div id="nipCheck" style="margin-top: 5px;"></div>
                </div>
                
                <!-- Nama -->
                <div class="form-group">
                    <label>Nama Lengkap <span class="required">*</span></label>
                    <input type="text" name="nama" class="form-control" 
                           value="<?= isset($_POST['nama']) ? htmlspecialchars($_POST['nama']) : '' ?>" 
                           placeholder="Masukkan nama lengkap" required>
                </div>
                
                <!-- Alamat -->
                <div class="form-group">
                    <label>Alamat</label>
                    <textarea name="alamat" class="form-control" rows="3" 
                              placeholder="Masukkan alamat lengkap"><?= isset($_POST['alamat']) ? htmlspecialchars($_POST['alamat']) : '' ?></textarea>
                </div>
                
                <!-- No. HP -->
                <div class="form-group">
                    <label>No. HP</label>
                    <input type="tel" name="no_hp" class="form-control" 
                           value="<?= isset($_POST['no_hp']) ? htmlspecialchars($_POST['no_hp']) : '' ?>" 
                           placeholder="Contoh: 081234567890">
                    <small class="form-text"><i class="fa-solid fa-info-circle"></i> Opsional - format: 08xxxxxxxxxx</small>
                </div>
                
            </div>
            
            <!-- Form Footer -->
            <div class="form-footer">
                <a href="index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Kembali
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-save"></i> Simpan Data
                </button>
            </div>
        </form>
        
    </div>
</div>

<script>
// Real-time NIP check (optional)
function checkNIP(nip) {
    if (nip.length < 5) return;
    
    const nipCheckDiv = document.getElementById('nipCheck');
    nipCheckDiv.innerHTML = '<small style="color: #6c757d;"><i class="fa-solid fa-spinner fa-spin"></i> Memeriksa...</small>';
    
    // Buat request ke server untuk cek NIP
    const formData = new FormData();
    formData.append('check_nip', nip);
    
    fetch('check_nip.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.exists) {
            nipCheckDiv.innerHTML = '<small style="color: #dc3545;"><i class="fa-solid fa-circle-exclamation"></i> NIP sudah terdaftar!</small>';
            document.querySelector('input[name="nip"]').classList.add('error');
        } else {
            nipCheckDiv.innerHTML = '<small style="color: #28a745;"><i class="fa-solid fa-check-circle"></i> NIP tersedia</small>';
            document.querySelector('input[name="nip"]').classList.remove('error');
        }
    })
    .catch(error => {
        // Silent fail - tidak masalah jika check gagal
        nipCheckDiv.innerHTML = '';
    });
}
</script>

</body>
</html>