<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Akses ditolak.");
}

// Pastikan PhpSpreadsheet tersedia
if (!file_exists('../vendor/autoload.php')) {
    die("❌ Error: Folder 'vendor' tidak ditemukan. Jalankan 'composer install'.");
}

require_once '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\IOFactory;

include '../config.php';

$error = '';
$success = '';
$errors = [];

if ($_POST && isset($_FILES['file']) && $_FILES['file']['name']) {
    $file = $_FILES['file'];
    $allowed = ['xlsx', 'xls'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed)) {
        $error = "Hanya file .xlsx atau .xls yang diizinkan.";
    } elseif ($file['size'] > 5 * 1024 * 1024) {
        $error = "Ukuran file maksimal 5MB.";
    } else {
        $filename = 'siswa_excel_' . time() . '.' . $ext;
        $filepath = '../uploads/temp/' . basename($filename);

        if (!is_dir('../uploads/temp')) {
            mkdir('../uploads/temp', 0777, true);
        }

        if (move_uploaded_file($file['tmp_name'], $filepath)) {
            try {
                $spreadsheet = IOFactory::load($filepath);
                $worksheet = $spreadsheet->getActiveSheet();
                $rows = $worksheet->getHighestRow();

                if ($rows < 2) {
                    $error = "File Excel kosong (minimal butuh 1 baris data).";
                    unlink($filepath);
                    goto end;
                }

                // === BACA HEADER (case-insensitive, trim spasi) ===
                $header_map = [];
                $highestCol = $worksheet->getHighestColumn();
                for ($col = 'A'; $col <= $highestCol; $col++) {
                    $rawValue = $worksheet->getCell($col . '1')->getValue();
                    $cleanHeader = strtolower(trim((string)$rawValue));
                    if ($cleanHeader !== '') {
                        $header_map[$cleanHeader] = $col;
                    }
                }

                // Kolom wajib sesuai kebutuhan Anda
                $required_headers = ['nisn', 'nama', 'jenis kelamin', 'kelas', 'alamat'];
                $missing_headers = array_diff($required_headers, array_keys($header_map));

                if (!empty($missing_headers)) {
                    $error = "Header wajib tidak ditemukan: " . implode(', ', $missing_headers);
                    unlink($filepath);
                    goto end;
                }

                $insert_count = 0;

                for ($row = 2; $row <= $rows; $row++) {
                    // Ambil data berdasarkan header
                    $record = [
                        'nisn'          => isset($header_map['nisn']) ? trim((string)$worksheet->getCell($header_map['nisn'] . $row)->getValue()) : '',
                        'nama'          => isset($header_map['nama']) ? trim((string)$worksheet->getCell($header_map['nama'] . $row)->getValue()) : '',
                        'jenis kelamin' => isset($header_map['jenis kelamin']) ? strtoupper(trim((string)$worksheet->getCell($header_map['jenis kelamin'] . $row)->getValue())) : '',
                        'kelas'         => isset($header_map['kelas']) ? trim((string)$worksheet->getCell($header_map['kelas'] . $row)->getValue()) : '',
                        'alamat'        => isset($header_map['alamat']) ? trim((string)$worksheet->getCell($header_map['alamat'] . $row)->getValue()) : '',
                        'nomor hp'      => isset($header_map['nomor hp']) ? trim((string)$worksheet->getCell($header_map['nomor hp'] . $row)->getValue()) : '',
                    ];

                    // Validasi field wajib
                    $missing = [];
                    foreach ($required_headers as $field) {
                        if (empty($record[$field])) {
                            $missing[] = $field;
                        }
                    }
                    if (!empty($missing)) {
                        $errors[] = "Baris $row: Data wajib (" . implode(', ', $missing) . ") tidak lengkap.";
                        continue;
                    }

                    // Validasi jenis kelamin
                    if (!in_array($record['jenis kelamin'], ['L', 'P'])) {
                        $errors[] = "Baris $row: Jenis kelamin harus 'L' atau 'P'.";
                        continue;
                    }

                    // Cari ID kelas berdasarkan nama kelas
                    $kelas_nama = $record['kelas'];
                    $kelas_stmt = $conn->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ?");
                    $kelas_stmt->bind_param("s", $kelas_nama);
                    $kelas_stmt->execute();
                    $kelas_result = $kelas_stmt->get_result();
                    
                    if ($kelas_result->num_rows === 0) {
                        $errors[] = "Baris $row: Kelas '$kelas_nama' tidak ditemukan di database.";
                        $kelas_stmt->close();
                        continue;
                    }
                    
                    $kelas_data = $kelas_result->fetch_assoc();
                    $id_kelas = $kelas_data['id_kelas'];
                    $kelas_stmt->close();

                    // Cek duplikat NISN
                    $nisn_check = $conn->prepare("SELECT id_siswa FROM siswa WHERE nisn = ?");
                    $nisn_check->bind_param("s", $record['nisn']);
                    $nisn_check->execute();
                    if ($nisn_check->get_result()->num_rows > 0) {
                        $errors[] = "Baris $row: NISN '{$record['nisn']}' sudah digunakan.";
                        $nisn_check->close();
                        continue;
                    }
                    $nisn_check->close();

                    // Ekstrak untuk query
                    $nisn     = $record['nisn'];
                    $nama     = $record['nama'];
                    $jk       = $record['jenis kelamin'];
                    $alamat   = $record['alamat'];
                    $no_hp    = $record['nomor hp'];

                    // ✅ PERBAIKAN UTAMA: Gunakan kolom yang benar (tanpa 'id')
                    $stmt = $conn->prepare("
                        INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat, no_hp) 
                        VALUES (?, ?, ?, ?, ?, ?)
                    ");

                    if (!$stmt) {
                        $errors[] = "Baris $row: Gagal menyiapkan query: " . $conn->error;
                        continue;
                    }

                    // ✅ PERBAIKAN: Gunakan binding parameter yang benar
                    $stmt->bind_param("sssiis", $nisn, $nama, $jk, $id_kelas, $alamat, $no_hp);

                    if (!$stmt->execute()) {
                        $errors[] = "Baris $row: Gagal menyimpan: " . $stmt->error;
                    } else {
                        $insert_count++;
                    }
                    $stmt->close();
                }

                unlink($filepath);

                if (empty($errors)) {
                    $success = "✅ Berhasil mengimpor $insert_count data siswa!";
                    
                    // ✅ LOG ACTIVITY YANG SESUAI
                    logActivity($_SESSION['id'], "Mengimpor $insert_count data siswa dari Excel", 'siswa');
                    
                    header("Refresh: 2; url=index.php");
                    echo "<h3>$success</h3><p>Anda akan dialihkan ke halaman data siswa dalam 2 detik...</p>";
                    exit();
                } else {
                    $error = "⚠️ Impor selesai dengan " . count($errors) . " error:";
                }

            } catch (Exception $e) {
                $error = "❌ Error membaca file Excel: " . htmlspecialchars($e->getMessage());
                if (file_exists($filepath)) {
                    unlink($filepath);
                }
            }
        } else {
            $error = "❌ Gagal menyimpan file sementara.";
        }
    }
}

end:
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Impor Data Siswa</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background-color: #f9f9f9;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            padding: 25px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }
        h2 {
            color: #2c3e50;
            margin-bottom: 20px;
        }
        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #3498db;
            text-decoration: none;
            font-weight: bold;
        }
        .alert {
            padding: 15px;
            margin: 20px 0;
            border-radius: 4px;
            font-weight: bold;
        }
        .alert-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }
        .alert-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }
        .error-list p {
            margin: 5px 0;
            color: #721c24;
            font-weight: normal;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
        }
        th, td {
            border: 1px solid #ddd;
            padding: 12px;
            text-align: left;
        }
        th {
            background: #f2f2f2;
            font-weight: bold;
        }
        .btn {
            padding: 10px 20px;
            background: #28a745;
            color: white;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
            margin-top: 10px;
        }
        .btn:hover {
            background: #218838;
        }
        .requirements {
            background: #f8f9fa;
            padding: 15px;
            border-left: 4px solid #3498db;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="container">
        <h2>📤 Impor Data Siswa dari Excel</h2>
        <a href="index.php" class="back-link">← Kembali ke Data Siswa</a>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
            <?php if (!empty($errors)): ?>
                <div class="error-list">
                    <?php foreach ($errors as $err): ?>
                        <p>• <?= htmlspecialchars($err) ?></p>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <div class="requirements">
            <h3>📋 Persyaratan File Excel</h3>
            <ul>
                <li><strong>Format file:</strong> .xlsx atau .xls</li>
                <li><strong>Ukuran maksimal:</strong> 5 MB</li>
                <li><strong>Header wajib (case-insensitive):</strong>
                    <code>nisn</code>, <code>nama</code>, <code>jenis kelamin</code>, <code>kelas</code>, <code>alamat</code>
                </li>
                <li><strong>Jenis kelamin:</strong> <code>L</code> (Laki-laki) atau <code>P</code> (Perempuan)</li>
                <li>Kolom <code>nomor hp</code> bersifat opsional</li>
                <li><strong>Nama kelas</strong> harus sudah ada di database (misal: "VII A", "VIII B")</li>
            </ul>
        </div>

        <h3>📄 Contoh Format Excel</h3>
        <table>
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
            </tbody>
        </table>
        <p><small>* = wajib diisi</small></p>

        <form method="post" enctype="multipart/form-data" style="margin-top: 25px;">
            <label><strong>Pilih File Excel:</strong></label><br>
            <input type="file" name="file" accept=".xlsx,.xls" required><br><br>
            <button type="submit" class="btn">Impor Data Siswa</button>
        </form>
    </div>
</body>
</html>