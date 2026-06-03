<?php
session_start();

// Cek autentikasi dan role
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Akses ditolak. Hanya admin yang dapat mengakses halaman ini.");
}

include '../config.php';

$error = '';
$success = '';
$import_errors = [];

// Proses import ketika form disubmit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['excel_file'])) {
    $file = $_FILES['excel_file'];
    
    // Validasi file
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = "Error upload file: " . $file['error'];
    } else {
        $allowed_types = ['application/vnd.ms-excel', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];
        $file_ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        
        if (!in_array($file_ext, ['xls', 'xlsx'])) {
            $error = "Format file harus .xls atau .xlsx";
        } elseif ($file['size'] > 5 * 1024 * 1024) {
            $error = "Ukuran file maksimal 5 MB";
        } else {
            // Cek apakah PhpSpreadsheet tersedia
            if (!file_exists('../vendor/autoload.php')) {
                $error = "Library PhpSpreadsheet tidak ditemukan. Jalankan: composer require phpoffice/phpspreadsheet";
            } else {
                require_once '../vendor/autoload.php';
                
                try {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file['tmp_name']);
                    $worksheet = $spreadsheet->getActiveSheet();
                    $highestRow = $worksheet->getHighestRow();
                    $highestColumn = $worksheet->getHighestColumn();
                    
                    if ($highestRow < 2) {
                        $error = "File Excel kosong atau tidak ada data (minimal 1 baris data setelah header)";
                    } else {
                        // Baca header
                        $headers = [];
                        for ($col = 'A'; $col <= $highestColumn; $col++) {
                            $header = strtolower(trim($worksheet->getCell($col . '1')->getValue()));
                            if ($header) {
                                $headers[$header] = $col;
                            }
                        }
                        
                        // Validasi header wajib
                        $required_headers = ['nisn', 'nama', 'jenis kelamin', 'kelas', 'alamat'];
                        $missing_headers = [];
                        foreach ($required_headers as $req) {
                            if (!isset($headers[$req])) {
                                $missing_headers[] = $req;
                            }
                        }
                        
                        if (!empty($missing_headers)) {
                            $error = "Header wajib tidak ditemukan: " . implode(', ', $missing_headers);
                        } else {
                            // Proses setiap baris
                            $success_count = 0;
                            $fail_count = 0;
                            
                            for ($row = 2; $row <= $highestRow; $row++) {
                                $nisn = trim($worksheet->getCell($headers['nisn'] . $row)->getValue());
                                $nama = trim($worksheet->getCell($headers['nama'] . $row)->getValue());
                                $jenis_kelamin = strtoupper(trim($worksheet->getCell($headers['jenis kelamin'] . $row)->getValue()));
                                $kelas_nama = trim($worksheet->getCell($headers['kelas'] . $row)->getValue());
                                $alamat = trim($worksheet->getCell($headers['alamat'] . $row)->getValue());
                                $no_hp = isset($headers['nomor hp']) ? trim($worksheet->getCell($headers['nomor hp'] . $row)->getValue()) : '';
                                
                                // Validasi data
                                if (empty($nisn) || empty($nama) || empty($jenis_kelamin) || empty($kelas_nama) || empty($alamat)) {
                                    $import_errors[] = "Baris $row: Data wajib kosong";
                                    $fail_count++;
                                    continue;
                                }
                                
                                // Validasi NISN (10 digit)
                                if (!preg_match('/^\d{10}$/', $nisn)) {
                                    $import_errors[] = "Baris $row: NISN harus 10 digit angka";
                                    $fail_count++;
                                    continue;
                                }
                                
                                // Validasi jenis kelamin
                                if (!in_array($jenis_kelamin, ['L', 'P'])) {
                                    $import_errors[] = "Baris $row: Jenis kelamin harus L atau P";
                                    $fail_count++;
                                    continue;
                                }
                                
                                // Cari ID kelas
                                $kelas_stmt = $conn->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ?");
                                $kelas_stmt->bind_param("s", $kelas_nama);
                                $kelas_stmt->execute();
                                $kelas_result = $kelas_stmt->get_result();
                                
                                if ($kelas_result->num_rows === 0) {
                                    $import_errors[] = "Baris $row: Kelas '$kelas_nama' tidak ditemukan di database";
                                    $fail_count++;
                                    $kelas_stmt->close();
                                    continue;
                                }
                                
                                $kelas_data = $kelas_result->fetch_assoc();
                                $id_kelas = $kelas_data['id_kelas'];
                                $kelas_stmt->close();
                                
                                // Cek duplikat NISN
                                $check_nisn = $conn->prepare("SELECT id_siswa FROM siswa WHERE nisn = ?");
                                $check_nisn->bind_param("s", $nisn);
                                $check_nisn->execute();
                                
                                if ($check_nisn->get_result()->num_rows > 0) {
                                    $import_errors[] = "Baris $row: NISN '$nisn' sudah ada di database";
                                    $fail_count++;
                                    $check_nisn->close();
                                    continue;
                                }
                                $check_nisn->close();
                                
                                // ✅ PERBAIKAN: bind_param dengan jumlah parameter yang benar
                                // s = nisn (string)
                                // s = nama (string)
                                // s = jenis_kelamin (string)
                                // i = id_kelas (integer)
                                // s = alamat (string)
                                // s = no_hp (string)
                                // Total: 6 parameter = "sssis s" = "sssiss"
                                $stmt = $conn->prepare("
                                    INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat, no_hp) 
                                    VALUES (?, ?, ?, ?, ?, ?)
                                ");
                                $stmt->bind_param("sssiss", $nisn, $nama, $jenis_kelamin, $id_kelas, $alamat, $no_hp);
                                
                                if ($stmt->execute()) {
                                    $success_count++;
                                } else {
                                    $import_errors[] = "Baris $row: Gagal menyimpan - " . $stmt->error;
                                    $fail_count++;
                                }
                                $stmt->close();
                            }
                            
                            // Log aktivitas
                            if ($success_count > 0 && function_exists('logActivity')) {
                                logActivity($_SESSION['id'], "Import $success_count data siswa dari Excel", 'siswa');
                            }
                            
                            if ($success_count > 0) {
                                $success = "✅ Berhasil mengimpor <strong>$success_count</strong> data siswa.";
                                if ($fail_count > 0) {
                                    $success .= " <br>⚠️ Gagal: <strong>$fail_count</strong> data.";
                                }
                            } else {
                                $error = "❌ Tidak ada data yang berhasil diimpor.";
                            }
                        }
                    }
                } catch (\PhpOffice\PhpSpreadsheet\Reader\Exception $e) {
                    $error = "Error membaca file Excel: " . $e->getMessage();
                } catch (Exception $e) {
                    $error = "Error: " . $e->getMessage();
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
    <title>Impor Data Siswa dari Excel - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .alert { padding: 15px 20px; border-radius: 8px; margin-bottom: 20px; }
        .alert-success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .alert-danger { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
        .alert-warning { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; }
        .alert-info { background: #d1ecf1; border-left: 4px solid #0c5460; color: #0c5460; padding: 15px 20px; margin: 20px 0; }
        .requirements { background: #f8f9fa; padding: 20px; border-radius: 8px; border-left: 4px solid #007bff; margin: 20px 0; }
        .requirements h3 { margin-top: 0; color: #007bff; }
        .requirements ul { margin: 10px 0; padding-left: 20px; }
        .requirements li { margin: 8px 0; }
        table.example { width: 100%; border-collapse: collapse; margin: 20px 0; background: white; }
        table.example th, table.example td { border: 1px solid #dee2e6; padding: 10px; text-align: left; }
        table.example th { background: #f8f9fa; font-weight: 600; }
        .upload-form { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); margin: 20px 0; }
        .form-group { margin-bottom: 20px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: #333; }
        .form-control { width: 100%; padding: 10px 15px; border: 1px solid #ced4da; border-radius: 4px; font-size: 14px; }
        .btn { padding: 12px 24px; border: none; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 500; text-decoration: none; display: inline-flex; align-items: center; gap: 8px; transition: 0.2s; }
        .btn-success { background: #28a745; color: white; }
        .btn-secondary { background: #6c757d; color: white; }
        .btn:hover { opacity: 0.9; transform: translateY(-1px); }
        .error-list { background: #fff5f5; border: 1px solid #feb2b2; border-radius: 4px; padding: 15px; margin: 15px 0; max-height: 300px; overflow-y: auto; }
        .error-list strong { color: #c53030; }
        .error-list ul { margin: 10px 0; padding-left: 20px; }
        .error-list li { margin: 5px 0; color: #742a2a; }
    </style>
</head>
<body>

<?php include '../includes/sidebar.php'; ?>
<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container" style="padding: 30px;">
        <h2><i class="fa-solid fa-file-excel"></i> Impor Data Siswa dari Excel</h2>
        
        <a href="index.php" style="color: #007bff; text-decoration: none; display: inline-block; margin-bottom: 20px;">
            <i class="fa-solid fa-arrow-left"></i> Kembali ke Data Siswa
        </a>
        
        <?php if ($success): ?>
            <div class="alert alert-success">
                <?= $success ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fa-solid fa-circle-exclamation"></i> <?= $error ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($import_errors)): ?>
            <div class="error-list">
                <strong><i class="fa-solid fa-triangle-exclamation"></i> Detail Error:</strong>
                <ul>
                    <?php foreach ($import_errors as $err): ?>
                        <li><?= htmlspecialchars($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
        
        <div class="alert-info">
            <h3 style="margin-top: 0;"><i class="fa-solid fa-clipboard-list"></i> Persyaratan File Excel</h3>
            <ul>
                <li><strong>Format file:</strong> .xlsx atau .xls</li>
                <li><strong>Ukuran maksimal:</strong> 5 MB</li>
                <li><strong>Header wajib (case-insensitive):</strong> <code>nisn</code>, <code>nama</code>, <code>jenis kelamin</code>, <code>kelas</code>, <code>alamat</code></li>
                <li><strong>Jenis kelamin:</strong> L (Laki-laki) atau P (Perempuan)</li>
                <li><strong>Kolom nomor hp</strong> bersifat opsional</li>
                <li><strong>Nama kelas</strong> harus sudah ada di database (misal: "VII A", "VIII B")</li>
            </ul>
        </div>
        
        <h3><i class="fa-solid fa-table"></i> Contoh Format Excel</h3>
        <table class="example">
            <thead>
                <tr>
                    <th>nisn *</th>
                    <th>nama *</th>
                    <th>jenis kelamin *</th>
                    <th>kelas *</th>
                    <th>alamat *</th>
                    <th>nomor hp</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>00123456789012345678</td>
                    <td>Acep Riziq Bukhori</td>
                    <td>L</td>
                    <td>VII A</td>
                    <td>KP. CIMANGGU</td>
                    <td>081234567890</td>
                </tr>
                <tr>
                    <td>00123456789012345679</td>
                    <td>Siti Rahayu</td>
                    <td>P</td>
                    <td>VII B</td>
                    <td>Jl. Merdeka No. 45</td>
                    <td>082345678901</td>
                </tr>
            </tbody>
        </table>
        <p><small>* = wajib diisi</small></p>
        
        <div class="upload-form">
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label for="excel_file"><i class="fa-solid fa-file-excel"></i> Pilih File Excel:</label>
                    <input type="file" name="excel_file" id="excel_file" class="form-control" accept=".xlsx,.xls" required>
                    <small style="color: #6c757d; display: block; margin-top: 5px;">Format: .xlsx atau .xls (Max 5 MB)</small>
                </div>
                
                <button type="submit" class="btn btn-success">
                    <i class="fa-solid fa-file-import"></i> Impor Data Siswa
                </button>
                <a href="index.php" class="btn btn-secondary" style="margin-left: 10px;">
                    <i class="fa-solid fa-times"></i> Batal
                </a>
            </form>
        </div>
    </div>
</div>

<script src="../assets/js/script.js"></script>
</body>
</html>