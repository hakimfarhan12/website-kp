<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

include '../config.php';

$id_guru = (int)($_GET['id'] ?? 0);
$guru = $conn->query("SELECT * FROM guru WHERE id_guru = $id_guru")->fetch_assoc();

if (!$guru) {
    header("Location: index.php");
    exit();
}

$mapel_list = $conn->query("SELECT * FROM mapel ORDER BY nama_mapel");
$kelas_list = $conn->query("SELECT * FROM kelas ORDER BY nama_kelas");

$saved_query = $conn->query("
    SELECT gm.id_guru_mapel, m.nama_mapel, m.id_mapel, k.nama_kelas, k.id_kelas
    FROM guru_mapel gm
    LEFT JOIN mapel m ON gm.id_mapel = m.id_mapel
    LEFT JOIN kelas k ON gm.id_kelas = k.id_kelas
    WHERE gm.id_guru = $id_guru
    ORDER BY k.nama_kelas, m.nama_mapel
");

$success = $_GET['status'] ?? '';
$error = $_GET['error'] ?? '';
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Atur Mengajar - <?= htmlspecialchars($guru['nama']) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', sans-serif; background: #f5f7fa; }
        .container { max-width: 900px; margin: 40px auto; padding: 20px; }
        .card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.08); padding: 30px; margin-bottom: 20px; }
        .header { margin-bottom: 30px; padding-bottom: 20px; border-bottom: 2px solid #e9ecef; }
        .header h2 { color: #333; margin-bottom: 5px; }
        .header p { color: #666; }
        .back-btn { display: inline-flex; align-items: center; gap: 8px; padding: 8px 16px; background: #6c757d; color: white; text-decoration: none; border-radius: 6px; margin-bottom: 20px; }
        .back-btn:hover { background: #545b62; }
        
        .form-row { display: grid; grid-template-columns: 1fr 1fr auto; gap: 10px; align-items: end; margin-bottom: 15px; }
        .form-group { margin-bottom: 0; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #333; font-size: 13px; }
        .form-select { width: 100%; padding: 9px 12px; border: 1px solid #ced4da; border-radius: 6px; font-size: 13px; }
        
        .btn { padding: 9px 16px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .btn-primary { background: #007bff; color: white; }
        .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; color: white; }
        .btn-success:hover { background: #218838; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn-secondary:hover { background: #545b62; }
        .btn-danger { background: #dc3545; color: white; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        
        .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
        .alert-info { background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb; }
        
        .saved-list h3 { margin-bottom: 15px; color: #333; font-size: 16px; }
        .teaching-item {
            padding: 12px;
            background: #f8f9fa;
            border-radius: 6px;
            margin-bottom: 8px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border-left: 4px solid #007bff;
        }
        .teaching-item .info { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; }
        .badge { display: inline-block; padding: 6px 12px; border-radius: 4px; font-size: 12px; font-weight: 600; }
        .badge-mapel { background: #e3f2fd; color: #1976d2; }
        .badge-kelas { background: #fff3e0; color: #f57c00; }
        .delete-btn { color: #dc3545; cursor: pointer; padding: 5px 10px; border-radius: 4px; }
        .delete-btn:hover { background: #f8d7da; }
        
        .info-box { background: #e7f3ff; border: 1px solid #b3d9ff; border-radius: 6px; padding: 12px; margin-bottom: 20px; font-size: 13px; color: #004085; }
        .info-box i { margin-right: 8px; }
    </style>
</head>
<body>

<div class="container">
    <a href="index.php" class="back-btn"><i class="fa-solid fa-arrow-left"></i> Kembali</a>
    
    <div class="card">
        <div class="header">
            <h2><i class="fa-solid fa-chalkboard-user"></i> Atur Mengajar</h2>
            <p><strong><?= htmlspecialchars($guru['nama']) ?></strong> (NIP: <?= htmlspecialchars($guru['nip']) ?>)</p>
        </div>
        
        <?php if ($success === 'saved'): ?>
            <div class="alert alert-success">✅ Data berhasil disimpan!</div>
        <?php elseif ($success === 'deleted'): ?>
            <div class="alert alert-success">✅ Data berhasil dihapus!</div>
        <?php elseif ($error): ?>
            <div class="alert alert-danger">❌ <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        
        <div class="info-box">
            <i class="fa-solid fa-info-circle"></i>
            <strong>Cara Penggunaan:</strong><br>
            Pilih mata pelajaran dan kelas, lalu klik "Tambah". Ulangi untuk menambah kombinasi lain.
        </div>
        
        <!-- Form Tambah Kombinasi -->
        <form method="POST" action="tambah_mengajar.php">
            <input type="hidden" name="id_guru" value="<?= $id_guru ?>">
            
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fa-solid fa-book"></i> Mata Pelajaran:</label>
                    <select name="id_mapel" class="form-select" required>
                        <option value="">-- Pilih Mapel --</option>
                        <?php 
                        $mapel_list->data_seek(0);
                        while($m = $mapel_list->fetch_assoc()): 
                        ?>
                        <option value="<?= $m['id_mapel'] ?>"><?= htmlspecialchars($m['nama_mapel']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-group">
                    <label><i class="fa-solid fa-school"></i> Kelas:</label>
                    <select name="id_kelas" class="form-select" required>
                        <option value="">-- Pilih Kelas --</option>
                        <?php 
                        $kelas_list->data_seek(0);
                        while($k = $kelas_list->fetch_assoc()): 
                        ?>
                        <option value="<?= $k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fa-solid fa-plus"></i> Tambah
                    </button>
                </div>
            </div>
        </form>
    </div>
    
    <!-- Daftar yang Sudah Tersimpan -->
    <div class="card">
        <div class="saved-list">
            <h3><i class="fa-solid fa-list"></i> Daftar Mengajar (<?= $saved_query->num_rows ?> kombinasi)</h3>
            
            <?php if ($saved_query->num_rows > 0): ?>
                <?php while($row = $saved_query->fetch_assoc()): ?>
                    <div class="teaching-item">
                        <div class="info">
                            <span class="badge badge-mapel"><?= htmlspecialchars($row['nama_mapel']) ?></span>
                            <span class="badge badge-kelas"><?= htmlspecialchars($row['nama_kelas']) ?></span>
                        </div>
                        <a href="hapus_mengajar.php?id=<?= $row['id_guru_mapel'] ?>&id_guru=<?= $id_guru ?>" 
                           class="delete-btn" 
                           onclick="return confirm('Hapus kombinasi ini?')">
                            <i class="fa-solid fa-trash"></i> Hapus
                        </a>
                    </div>
                <?php endwhile; ?>
            <?php else: ?>
                <p style="color: #999; font-style: italic; text-align: center; padding: 20px;">
                    <i class="fa-solid fa-inbox"></i> Belum ada data mengajar. Tambahkan kombinasi mapel dan kelas di atas.
                </p>
            <?php endif; ?>
        </div>
    </div>
</div>

</body>
</html>