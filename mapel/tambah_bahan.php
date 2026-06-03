<?php
session_start();

// ✅ IZINKAN AKSES HANYA UNTUK GURU
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'guru') {
    die("Akses ditolak. Silakan login sebagai guru.");
}

include '../config.php';

$error = '';
$success = '';

// ✅ CEK APAKAH USER BOLEH MENAMBAH BAHAN AJAR (Hanya Guru)
$can_add = $_SESSION['role'] === 'guru';

// Ambil ID mapel dari URL
$id_mapel = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Validasi ID mapel
if ($id_mapel <= 0) {
    die("ID mata pelajaran tidak valid.");
}

// Ambil data mapel
$mapel_stmt = $conn->prepare("SELECT nama_mapel, id_guru FROM mapel WHERE id_mapel = ?");
$mapel_stmt->bind_param("i", $id_mapel);
$mapel_stmt->execute();
$mapel = $mapel_stmt->get_result()->fetch_assoc();
$mapel_stmt->close();

if (!$mapel) {
    die("Mata pelajaran tidak ditemukan.");
}

// ✅ DAPATKAN id_guru YANG BENAR UNTUK uploaded_by
$id_guru_pengupload = null;

if ($_SESSION['role'] === 'guru') {
    // ✅ UNTUK GURU: Cari id_guru yang terhubung dengan user yang login
    $guru_stmt = $conn->prepare("SELECT id_guru FROM guru WHERE id_user = ?");
    $guru_stmt->bind_param("i", $_SESSION['id']);
    $guru_stmt->execute();
    $guru_result = $guru_stmt->get_result();
    
    if ($guru_result && $guru_result->num_rows > 0) {
        $guru_data = $guru_result->fetch_assoc();
        $id_guru_pengupload = $guru_data['id_guru'];
    }
    $guru_stmt->close();
    
    // ✅ CEK APAKAH GURU ADALAH PENGAMPU MAPEL INI
    if ($id_guru_pengupload && $id_guru_pengupload != $mapel['id_guru']) {
        $can_add = false;
    }
}

if ($_SESSION['role'] === 'guru' && !$id_guru_pengupload) {
    die("Guru tidak ditemukan. Pastikan data guru sudah terhubung dengan akun user.");
}

// Ambil daftar kelas
$kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");

// Proses simpan (Hanya untuk Guru yang berwenang)
if ($can_add && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_kelas = (int)$_POST['id_kelas'];
    $judul = trim($_POST['nama_bahan']);
    $deskripsi = trim($_POST['deskripsi']);
    
    // Validasi
    if (empty($id_kelas) || empty($judul)) {
        $error = "Kelas dan judul bahan ajar wajib diisi!";
    } else {
        // Upload file terlebih dahulu
        $upload_dir = '../uploads/bahan/';
        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        if (!isset($_FILES['file_bahan']) || $_FILES['file_bahan']['error'] !== UPLOAD_ERR_OK) {
            $error = "File bahan ajar wajib diunggah!";
        } else {
            $file = $_FILES['file_bahan'];
            $allowed = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xlsx'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            
            // Validasi ukuran file (max 5MB)
            if ($file['size'] > 5 * 1024 * 1024) {
                $error = "Ukuran file maksimal 5MB!";
            } elseif (!in_array($ext, $allowed)) {
                $error = "Format file tidak didukung. Hanya PDF, DOC, PPT, XLSX.";
            } else {
                // Generate nama file unik
                $filename = 'bahan_' . time() . '_' . uniqid() . '.' . $ext;
                $filepath = $upload_dir . basename($filename);
                
                if (move_uploaded_file($file['tmp_name'], $filepath)) {
                    try {
                        // ✅ INSERT dengan id_guru yang benar
                        $stmt = $conn->prepare("
                            INSERT INTO bahan_ajar (id_mapel, id_kelas, judul, deskripsi, file_path, uploaded_by, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, NOW())
                        ");
                        $stmt->bind_param("iisssi", $id_mapel, $id_kelas, $judul, $deskripsi, $filename, $id_guru_pengupload);
                        
                        if ($stmt->execute()) {
                            // Log aktivitas
                            if (function_exists('logActivity')) {
                                logActivity($_SESSION['id'], "Menambahkan bahan ajar: {$judul} (Mapel: {$mapel['nama_mapel']})", 'bahan_ajar');
                            }
                            
                            $success = "✅ Berhasil menambahkan bahan ajar!";
                            
                            // Redirect dengan pesan sukses
                            header("Location: bahan_ajar.php?id=" . $id_mapel . "&success=" . urlencode($success));
                            exit();
                        } else {
                            $error = "Gagal menyimpan data bahan ajar: " . $stmt->error;
                            // Hapus file yang sudah terupload
                            if (file_exists($filepath)) {
                                unlink($filepath);
                            }
                        }
                        $stmt->close();
                    } catch (Exception $e) {
                        $error = "Error database: " . $e->getMessage();
                        // Hapus file yang sudah terupload
                        if (file_exists($filepath)) {
                            unlink($filepath);
                        }
                    }
                } else {
                    $error = "Gagal mengunggah file ke server.";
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
    <title>Tambah Bahan Ajar - <?= htmlspecialchars($mapel['nama_mapel']) ?></title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include '../includes/sidebar.php'; ?>
<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container">
        <h2><i class="fa-solid fa-plus-circle"></i> Tambah Bahan Ajar</h2>
        <p class="text-muted">Mata Pelajaran: <strong><?= htmlspecialchars($mapel['nama_mapel']) ?></strong></p>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= $success ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>
        
        <?php if ($can_add): ?>
        <div class="card">
            <div class="card-body">
                <form method="POST" enctype="multipart/form-data" class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label">Kelas:</label>
                        <select name="id_kelas" class="form-select" required>
                            <option value="">-- Pilih Kelas --</option>
                            <?php while ($kelas = $kelas_list->fetch_assoc()): ?>
                                <option value="<?= $kelas['id_kelas'] ?>" <?= isset($_POST['id_kelas']) && $_POST['id_kelas'] == $kelas['id_kelas'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($kelas['nama_kelas']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-12">
                        <label class="form-label">Judul Bahan Ajar:</label>
                        <input type="text" name="nama_bahan" class="form-control" value="<?= isset($_POST['nama_bahan']) ? htmlspecialchars($_POST['nama_bahan']) : '' ?>" placeholder="Contoh: Materi Bab 1, Tugas Harian, Kuis" required>
                    </div>
                    
                    <div class="col-md-12">
                        <label class="form-label">Deskripsi:</label>
                        <textarea name="deskripsi" class="form-control" rows="3" placeholder="Berikan deskripsi singkat tentang bahan ajar ini" required><?= isset($_POST['deskripsi']) ? htmlspecialchars($_POST['deskripsi']) : '' ?></textarea>
                    </div>
                    
                    <div class="col-md-12">
                        <label class="form-label">File Bahan Ajar:</label>
                        <input type="file" name="file_bahan" class="form-control" accept=".pdf,.doc,.docx,.ppt,.pptx,.xlsx" required>
                        <small class="form-text text-muted">
                            <i class="fa-solid fa-info-circle"></i> Format file yang didukung: PDF, DOC, PPT, XLSX. Ukuran maksimal: 5MB
                        </small>
                    </div>
                    
                    <div class="col-12 d-flex justify-content-between">
                        <a href="bahan_ajar.php?id=<?= $id_mapel ?>" class="btn btn-secondary">
                            <i class="fa-solid fa-arrow-left me-1"></i> Kembali
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save me-1"></i> Simpan Bahan Ajar
                        </button>
                    </div>
                </form>
            </div>
        </div>
        <?php else: ?>
        <div class="alert alert-info" style="text-align: center; padding: 40px;">
            <i class="fa-solid fa-info-circle" style="font-size: 3em; margin-bottom: 15px; display: block;"></i>
            <h3>Akses Terbatas</h3>
            <p>
                <?php if ($_SESSION['role'] === 'siswa'): ?>
                    Siswa tidak dapat menambah bahan ajar. Silakan hubungi guru atau admin.
                <?php else: ?>
                    Anda tidak memiliki izin untuk menambah bahan ajar pada mata pelajaran ini.
                    <br><small>Hanya guru yang mengampu mata pelajaran ini yang dapat menambah bahan ajar.</small>
                <?php endif; ?>
            </p>
            <a href="bahan_ajar.php?id=<?= $id_mapel ?>" class="btn btn-primary" style="margin-top: 15px;">
                <i class="fa-solid fa-arrow-left"></i> Kembali
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>

<script src="../assets/js/script.js"></script>
<style>
    .alert {
        margin-bottom: 20px;
        padding: 12px 15px;
        border-radius: 4px;
    }
    .alert-danger { background-color: #f8d7da; border-color: #f5c6cb; color: #721c24; }
    .alert-success { background-color: #d4edda; border-color: #c3e6cb; color: #155724; }
    .alert-info { background-color: #d1ecf1; border-color: #bee5eb; color: #0c5460; }
    .card {
        margin-bottom: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        border: 1px solid #e9ecef;
    }
    .card-body { padding: 20px; }
    .form-label { font-weight: 600; margin-bottom: 8px; color: #333; }
    .form-control {
        border-radius: 4px;
        border: 1px solid #ced4da;
        padding: 10px 15px;
        font-size: 14px;
        transition: border-color 0.15s ease-in-out;
    }
    .form-control:focus {
        border-color: #80bdff;
        outline: 0;
        box-shadow: 0 0 0 0.25rem rgba(0, 123, 255, 0.25);
    }
    .btn {
        padding: 10px 20px;
        border-radius: 4px;
        font-size: 16px;
        font-weight: 500;
        cursor: pointer;
        transition: opacity 0.2s;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .btn-primary { background-color: #007bff; color: white; border: none; }
    .btn-secondary { background-color: #6c757d; color: white; border: none; }
    .btn:hover { opacity: 0.9; }
    .d-flex { display: flex; }
    .justify-content-between { justify-content: space-between; }
    .me-1 { margin-right: 0.25rem; }
    .form-text { font-size: 0.875em; color: #6c757d; margin-top: 5px; }
    .form-select {
        border-radius: 4px;
        border: 1px solid #ced4da;
        padding: 10px 15px;
        font-size: 14px;
        transition: border-color 0.15s ease-in-out;
    }
    .form-select:focus {
        border-color: #80bdff;
        outline: 0;
        box-shadow: 0 0 0 0.25rem rgba(0, 123, 255, 0.25);
    }
    .text-muted { color: #6c757d; }
</style>

</body>
</html>