<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Akses ditolak. Hanya admin yang dapat mengakses halaman ini.");
}

include '../config.php';
include '../includes/log_activity.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_mapel = trim($_POST['nama_mapel']);

    if (empty($nama_mapel)) {
        $error = "Nama mata pelajaran wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ?");
        $check->bind_param("s", $nama_mapel);
        $check->execute();

        if ($check->get_result()->num_rows > 0) {
            $error = "Nama mata pelajaran sudah digunakan!";
        } else {
            $stmt = $conn->prepare("INSERT INTO mapel (nama_mapel) VALUES (?)");
            $stmt->bind_param("s", $nama_mapel);

            if ($stmt->execute()) {
                logActivity($_SESSION['id'], "Menambahkan mata pelajaran: {$nama_mapel}", 'mapel');
                $success = "✅ Berhasil menambahkan mata pelajaran!";
                header("Refresh: 2; url=index.php");
                echo "<h3>$success</h3><p>Anda akan dialihkan ke halaman data mata pelajaran dalam 2 detik...</p>";
                exit();
            } else {
                $error = "Gagal menyimpan data mata pelajaran.";
            }
            $stmt->close();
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
    <title>Tambah Mata Pelajaran - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include '../includes/sidebar.php'; ?>
<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container">
        <h2><i class="fa-solid fa-book-open"></i> Tambah Mata Pelajaran</h2>
        
        <?php if ($success): ?>
            <div class="alert alert-success"><?= $success ?></div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger"><?= $error ?></div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-body">
                <form method="POST" class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label">Nama Mata Pelajaran:</label>
                        <input type="text" name="nama_mapel" class="form-control" value="<?= isset($_POST['nama_mapel']) ? htmlspecialchars($_POST['nama_mapel']) : '' ?>" required>
                        <small class="form-text text-muted">Contoh: Matematika, Bahasa Indonesia, IPA</small>
                    </div>
                    
                                        
                    <div class="col-12 d-flex justify-content-between">
                        <a href="index.php" class="btn btn-secondary">
                            <i class="fa-solid fa-arrow-left me-1"></i> Kembali
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save me-1"></i> Simpan Data
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/script.js"></script>
<style>
    .alert {
        margin-bottom: 20px;
        padding:12px 15px;
        border-radius: 4px;
    }
    
    .alert-danger {
        background-color: #f8d7da;
        border-color: #f5c6cb;
        color: #721c24;
    }
    
    .alert-success {
        background-color: #d4edda;
        border-color: #c3e6cb;
        color: #155724;
    }
    
    .card {
        margin-bottom: 20px;
        border-radius: 8px;
        box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        border: 1px solid #e9ecef;
    }
    
    .card-body {
        padding: 20px;
    }
    
    .form-label {
        font-weight: 600;
        margin-bottom: 8px;
        color: #333;
    }
    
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
    
    .btn-primary {
        background-color: #007bff;
        color: white;
        border: none;
    }
    
    .btn-secondary {
        background-color: #6c757d;
        color: white;
        border: none;
    }
    
    .btn:hover {
        opacity: 0.9;
    }
    
    .d-flex {
        display: flex;
    }
    
    .justify-content-between {
        justify-content: space-between;
    }
    
    .me-1 {
        margin-right: 0.25rem;
    }
    
    .form-text {
        font-size: 0.875em;
        color: #6c757d;
        margin-top: 5px;
    }
    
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
</style>

</body>
</html>