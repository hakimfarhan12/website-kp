<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

// Ambil ID siswa dari URL
$id_siswa = $_GET['id'] ?? 0;

// Ambil data siswa
$stmt = $conn->prepare("
    SELECT s.*, k.nama_kelas, k.id_kelas 
    FROM siswa s 
    JOIN kelas k ON s.id_kelas = k.id_kelas 
    WHERE s.id_siswa = ?
");
$stmt->bind_param("i", $id_siswa);
$stmt->execute();
$siswa = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$siswa) {
    die("Data siswa tidak ditemukan.");
}

// Ambil daftar kelas
$kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");

$error = '';
$success = '';

// Proses update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nisn = trim($_POST['nisn']);
    $nama = trim($_POST['nama']);
    $jenis_kelamin = $_POST['jenis_kelamin'];
    $id_kelas = (int)$_POST['id_kelas'];
    $alamat = trim($_POST['alamat']);
    $no_telp = trim($_POST['no_telp'] ?? '');
    
    if (empty($nisn) || empty($nama) || !$id_kelas) {
        $error = "NISN, Nama, dan Kelas wajib diisi!";
    } else {
        // Cek apakah kolom no_telp ada
        $col_check = $conn->query("SHOW COLUMNS FROM siswa LIKE 'no_telp'");
        $has_no_telp = $col_check->num_rows > 0;
        
        if ($has_no_telp) {
            $stmt = $conn->prepare("
                UPDATE siswa SET 
                    nisn = ?, nama = ?, jenis_kelamin = ?, 
                    id_kelas = ?, alamat = ?, no_telp = ? 
                WHERE id_siswa = ?
            ");
            $stmt->bind_param("sssisii", $nisn, $nama, $jenis_kelamin, $id_kelas, $alamat, $no_telp, $id_siswa);
        } else {
            $stmt = $conn->prepare("
                UPDATE siswa SET 
                    nisn = ?, nama = ?, jenis_kelamin = ?, 
                    id_kelas = ?, alamat = ? 
                WHERE id_siswa = ?
            ");
            $stmt->bind_param("sssisi", $nisn, $nama, $jenis_kelamin, $id_kelas, $alamat, $id_siswa);
        }
        
        if ($stmt->execute()) {
            if (function_exists('logActivity')) {
                logActivity($_SESSION['id'], "Mengupdate data siswa: {$nama} (NISN: {$nisn})", 'siswa');
            }
            header("Location: index.php?status=updated");
            exit();
        } else {
            $error = "Gagal mengupdate data: " . $stmt->error;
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
    <title>Edit Data Siswa - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .container { max-width: 800px; padding: 20px; }
        
        /* Header */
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
        
        /* Card Form */
        .form-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        
        /* Alert Messages */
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
        
        /* Form Body */
        .form-body {
            padding: 25px 30px;
        }
        
        /* Form Section */
        .form-section {
            margin-bottom: 25px;
        }
        .form-section-title {
            font-size: 0.85em;
            font-weight: 600;
            color: #6c757d;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 15px;
            padding-bottom: 8px;
            border-bottom: 1px dashed #dee2e6;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .form-section-title i {
            color: #007bff;
        }
        
        /* Form Grid */
        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
        }
        .form-grid .full-width {
            grid-column: 1 / -1;
        }
        
        /* Form Group */
        .form-group {
            margin-bottom: 0;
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
        
        /* Form Controls */
        .form-control, .form-select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 8px;
            font-size: 1em;
            transition: all 0.2s;
            background: #fff;
        }
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: #007bff;
            box-shadow: 0 0 0 3px rgba(0,123,255,0.15);
        }
        .form-control::placeholder {
            color: #adb5bd;
        }
        textarea.form-control {
            resize: vertical;
            min-height: 80px;
        }
        
        /* Input with icon */
        .input-icon-wrapper {
            position: relative;
        }
        .input-icon-wrapper .input-icon {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #6c757d;
            font-size: 1em;
        }
        .input-icon-wrapper .form-control {
            padding-left: 42px;
        }
        
        /* Form Footer */
        .form-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 30px;
            background: #f8f9fa;
            border-top: 1px solid #e9ecef;
        }
        
        /* Buttons */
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
        
        /* Student Info Badge */
        .student-info {
            display: flex;
            align-items: center;
            gap: 15px;
            background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 25px;
        }
        .student-avatar {
            width: 50px;
            height: 50px;
            background: #007bff;
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3em;
            font-weight: bold;
            flex-shrink: 0;
        }
        .student-details h4 {
            margin: 0 0 3px 0;
            color: #333;
            font-size: 1.1em;
        }
        .student-details p {
            margin: 0;
            color: #6c757d;
            font-size: 0.9em;
        }
        
        /* Responsive */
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
            .form-grid {
                grid-template-columns: 1fr;
            }
            .page-header h2 {
                font-size: 1.2em;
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
            <i class="fa-solid fa-user-pen"></i>
            <h2>Edit Data Siswa</h2>
        </div>
        
        <!-- Student Info Badge -->
        <div class="student-info">
            <div class="student-avatar">
                <?= strtoupper(substr($siswa['nama'], 0, 1)) ?>
            </div>
            <div class="student-details">
                <h4><?= htmlspecialchars($siswa['nama']) ?></h4>
                <p>NISN: <?= htmlspecialchars($siswa['nisn']) ?> • Kelas: <?= htmlspecialchars($siswa['nama_kelas']) ?></p>
            </div>
        </div>
        
        <!-- Alert Messages -->
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i>
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success">
                <i class="fa-solid fa-circle-check"></i>
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
        
        <!-- Form Card -->
        <form method="POST" class="form-card">
            <div class="form-body">
                
                <!-- Section: Data Identitas -->
                <div class="form-section">
                    <div class="form-section-title">
                        <i class="fa-solid fa-id-card"></i> Data Identitas
                    </div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>NISN <span class="required">*</span></label>
                            <div class="input-icon-wrapper">
                                <i class="fa-solid fa-fingerprint input-icon"></i>
                                <input type="text" name="nisn" class="form-control" 
                                       value="<?= htmlspecialchars($siswa['nisn']) ?>" 
                                       placeholder="Masukkan 10 digit NISN" 
                                       maxlength="10" required>
                            </div>
                            <small class="form-text"><i class="fa-solid fa-info-circle"></i> 10 digit angka, tidak dapat diubah</small>
                        </div>
                        
                        <div class="form-group">
                            <label>Nama Lengkap <span class="required">*</span></label>
                            <div class="input-icon-wrapper">
                                <i class="fa-solid fa-user input-icon"></i>
                                <input type="text" name="nama" class="form-control" 
                                       value="<?= htmlspecialchars($siswa['nama']) ?>" 
                                       placeholder="Masukkan nama lengkap" required>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label>Jenis Kelamin</label>
                            <select name="jenis_kelamin" class="form-select">
                                <option value="L" <?= $siswa['jenis_kelamin'] == 'L' ? 'selected' : '' ?>>👨 Laki-laki</option>
                                <option value="P" <?= $siswa['jenis_kelamin'] == 'P' ? 'selected' : '' ?>>👩 Perempuan</option>
                            </select>
                        </div>
                        
                        <div class="form-group">
                            <label>Kelas <span class="required">*</span></label>
                            <select name="id_kelas" class="form-select" required>
                                <option value="">-- Pilih Kelas --</option>
                                <?php 
                                $kelas_list->data_seek(0);
                                while ($kelas = $kelas_list->fetch_assoc()): 
                                ?>
                                    <option value="<?= $kelas['id_kelas'] ?>" 
                                            <?= $siswa['id_kelas'] == $kelas['id_kelas'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($kelas['nama_kelas']) ?>
                                    </option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                    </div>
                </div>
                
                <!-- Section: Data Kontak -->
                <div class="form-section">
                    <div class="form-section-title">
                        <i class="fa-solid fa-address-book"></i> Data Kontak
                    </div>
                    <div class="form-grid">
                        <div class="form-group full-width">
                            <label>Alamat Lengkap</label>
                            <textarea name="alamat" class="form-control" rows="3" 
                                      placeholder="Masukkan alamat lengkap siswa"><?= htmlspecialchars($siswa['alamat'] ?? '') ?></textarea>
                            <small class="form-text"><i class="fa-solid fa-location-dot"></i> Alamat domisili siswa</small>
                        </div>
                        
                        <div class="form-group">
                            <label>No. Telepon / HP</label>
                            <div class="input-icon-wrapper">
                                <i class="fa-solid fa-phone input-icon"></i>
                                <input type="tel" name="no_telp" class="form-control" 
                                       value="<?= htmlspecialchars($siswa['no_telp'] ?? '') ?>" 
                                       placeholder="Contoh: 081234567890">
                            </div>
                            <small class="form-text"><i class="fa-solid fa-info-circle"></i> Opsional - format: 08xxxxxxxxxx</small>
                        </div>
                    </div>
                </div>
                
            </div>
            
            <!-- Form Footer -->
            <div class="form-footer">
                <a href="index.php" class="btn btn-secondary">
                    <i class="fa-solid fa-arrow-left"></i> Kembali
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fa-solid fa-save"></i> Perbarui Data
                </button>
            </div>
        </form>
        
    </div>
</div>

<script src="../assets/js/script.js"></script>

</body>
</html>