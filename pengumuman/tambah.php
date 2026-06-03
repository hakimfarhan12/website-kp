<?php
session_start();

// ✅ Hanya admin & guru yang boleh tambah pengumuman
if (!isset($_SESSION['user']) || !in_array($_SESSION['role'], ['admin', 'guru'])) {
    die("Akses ditolak. Hanya admin dan guru yang dapat menambah pengumuman.");
}

include '../config.php';

$error = '';

// Proses simpan pengumuman
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $judul = trim($_POST['judul']);
    $isi   = trim($_POST['isi']);
    
    // Validasi dasar
    if (empty($judul) || empty($isi)) {
        $error = "Judul dan isi pengumuman wajib diisi!";
    } elseif (strlen($judul) < 5) {
        $error = "Judul pengumuman minimal 5 karakter!";
    } elseif (strlen($isi) < 10) {
        $error = "Isi pengumuman minimal 10 karakter!";
    } else {
        try {
            // ✅ DETEKSI KOLOM YANG ADA DI TABEL
            $columns_result = $conn->query("SHOW COLUMNS FROM pengumuman");
            $available_columns = [];
            while ($col = $columns_result->fetch_assoc()) {
                $available_columns[] = $col['Field'];
            }
            
            // ✅ BUILD QUERY SESUAI KOLOM YANG ADA
            $has_dibuat_oleh = in_array('dibuat_oleh', $available_columns);
            $has_tanggal = in_array('tanggal', $available_columns) || in_array('created_at', $available_columns) || in_array('tanggal_dibuat', $available_columns);
            
            if ($has_dibuat_oleh && $has_tanggal) {
                // Struktur lengkap
                $date_col = in_array('tanggal', $available_columns) ? 'tanggal' : (in_array('created_at', $available_columns) ? 'created_at' : 'tanggal_dibuat');
                $stmt = $conn->prepare("INSERT INTO pengumuman (judul, isi, dibuat_oleh, $date_col) VALUES (?, ?, ?, NOW())");
                $stmt->bind_param("ssi", $judul, $isi, $_SESSION['id']);
            } elseif ($has_dibuat_oleh) {
                // Ada dibuat_oleh, tidak ada tanggal
                $stmt = $conn->prepare("INSERT INTO pengumuman (judul, isi, dibuat_oleh) VALUES (?, ?, ?)");
                $stmt->bind_param("ssi", $judul, $isi, $_SESSION['id']);
            } elseif ($has_tanggal) {
                // Ada tanggal, tidak ada dibuat_oleh
                $date_col = in_array('tanggal', $available_columns) ? 'tanggal' : (in_array('created_at', $available_columns) ? 'created_at' : 'tanggal_dibuat');
                $stmt = $conn->prepare("INSERT INTO pengumuman (judul, isi, $date_col) VALUES (?, ?, NOW())");
                $stmt->bind_param("ss", $judul, $isi);
            } else {
                // Struktur minimal: hanya judul & isi
                $stmt = $conn->prepare("INSERT INTO pengumuman (judul, isi) VALUES (?, ?)");
                $stmt->bind_param("ss", $judul, $isi);
            }
            
            if ($stmt->execute()) {
                // Log aktivitas (jika fungsi tersedia)
                if (function_exists('logActivity')) {
                    logActivity($_SESSION['id'], "Menambah pengumuman: {$judul}", 'pengumuman');
                }
                
                // Redirect sukses
                header("Location: index.php?status=sukses");
                exit();
            } else {
                $error = "Gagal menyimpan: " . $stmt->error;
            }
            $stmt->close();
            
        } catch (Exception $e) {
            $error = "Error: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Pengumuman - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include '../includes/sidebar.php'; ?>
<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container">
        <h2><i class="fa-solid fa-bullhorn"></i> Tambah Pengumuman</h2>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-body">
                <form method="POST" class="row g-3">
                    <div class="col-md-12">
                        <label class="form-label">Judul Pengumuman <span class="text-danger">*</span>:</label>
                        <input type="text" name="judul" class="form-control" 
                               value="<?= isset($_POST['judul']) ? htmlspecialchars($_POST['judul']) : '' ?>" 
                               placeholder="Contoh: Libur Semester Genap 2024" required autofocus>
                        <small class="form-text text-muted">Minimal 5 karakter</small>
                    </div>
                    
                    <div class="col-md-12">
                        <label class="form-label">Isi Pengumuman <span class="text-danger">*</span>:</label>
                        <textarea name="isi" class="form-control" rows="8" 
                                  placeholder="Tulis isi pengumuman di sini..." required><?= isset($_POST['isi']) ? htmlspecialchars($_POST['isi']) : '' ?></textarea>
                        <small class="form-text text-muted">Minimal 10 karakter</small>
                    </div>
                    
                    <div class="col-12 d-flex justify-content-between">
                        <a href="index.php" class="btn btn-secondary">
                            <i class="fa-solid fa-arrow-left me-1"></i> Batal
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save me-1"></i> Simpan Pengumuman
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/script.js"></script>
<style>
    .alert { margin-bottom: 20px; padding: 12px 15px; border-radius: 4px; }
    .alert-danger { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
    .card { margin-bottom: 20px; border-radius: 8px; box-shadow: 0 2px 5px rgba(0,0,0,0.1); border: 1px solid #e9ecef; }
    .card-body { padding: 20px; }
    .form-label { font-weight: 600; margin-bottom: 8px; color: #333; }
    .text-danger { color: #dc3545; }
    .form-control { border-radius: 4px; border: 1px solid #ced4da; padding: 10px 15px; font-size: 14px; }
    .form-control:focus { border-color: #80bdff; outline: 0; box-shadow: 0 0 0 0.25rem rgba(0,123,255,0.25); }
    .btn { padding: 10px 20px; border-radius: 4px; font-size: 16px; font-weight: 500; cursor: pointer; transition: 0.2s; text-decoration: none; display: inline-flex; align-items: center; }
    .btn-primary { background: #007bff; color: white; border: none; }
    .btn-secondary { background: #6c757d; color: white; border: none; }
    .btn:hover { opacity: 0.9; }
    .d-flex { display: flex; }
    .justify-content-between { justify-content: space-between; }
    .me-1 { margin-right: 0.25rem; }
    .form-text { font-size: 0.875em; color: #6c757d; margin-top: 5px; }
</style>

</body>
</html>