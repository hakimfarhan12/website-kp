<?php
session_start();

if (!isset($_SESSION['user']) || !isset($_SESSION['role'])) {
    header("Location: ../login.php");
    exit();
}

include '../config.php';
include '../includes/log_activity.php';

$role = $_SESSION['role'];

if ($role !== 'guru') {
    die("Anda tidak memiliki izin untuk mengakses halaman ini.");
}

if ($role === 'guru' && empty($_SESSION['id_guru'])) {
    $guru_stmt = $conn->prepare("SELECT id_guru FROM guru WHERE id_user = ?");
    $guru_stmt->bind_param("i", $_SESSION['id']);
    $guru_stmt->execute();
    $guru_result = $guru_stmt->get_result();
    if ($guru_result->num_rows > 0) {
        $_SESSION['id_guru'] = $guru_result->fetch_assoc()['id_guru'];
    }
    $guru_stmt->close();
}

if ($role === 'guru') {
    $mapel_stmt = $conn->prepare("SELECT DISTINCT m.id_mapel, m.nama_mapel FROM guru_mapel gm INNER JOIN mapel m ON gm.id_mapel = m.id_mapel WHERE gm.id_guru = ? ORDER BY m.nama_mapel");
    $mapel_stmt->bind_param("i", $_SESSION['id_guru']);
    $mapel_stmt->execute();
    $mapel_list = $mapel_stmt->get_result();
    $mapel_stmt->close();

    $siswa_stmt = $conn->prepare("SELECT s.id_siswa, s.nis, s.nama FROM siswa s WHERE s.id_kelas IN (SELECT id_kelas FROM guru_mapel WHERE id_guru = ?) ORDER BY s.nama");
    $siswa_stmt->bind_param("i", $_SESSION['id_guru']);
    $siswa_stmt->execute();
    $siswa_list = $siswa_stmt->get_result();
    $siswa_stmt->close();
} else {
    $siswa_list = $conn->query("SELECT id_siswa, nis, nama FROM siswa ORDER BY nama");
    $mapel_list = $conn->query("SELECT id_mapel, nama_mapel FROM mapel ORDER BY nama_mapel");
}

// Ambil data siswa yang dipilih
$selected_siswa = null;
if (isset($_GET['id_siswa'])) {
    $selected_siswa = (int)$_GET['id_siswa'];
}

// Ambil data mapel yang dipilih
$selected_mapel = null;
if (isset($_GET['id_mapel'])) {
    $selected_mapel = (int)$_GET['id_mapel'];
}

// Proses simpan nilai
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_siswa = (int)$_POST['id_siswa'];
    $id_mapel = (int)$_POST['id_mapel'];
    $tugas1 = (int)$_POST['tugas1'];
    $tugas2 = (int)$_POST['tugas2'];
    $tugas3 = (int)$_POST['tugas3'];
    $tugas4 = (int)$_POST['tugas4'];
    $tugas5 = (int)$_POST['tugas5'];
    $uts = (int)$_POST['uts'];
    $uas = (int)$_POST['uas'];
    $semester = $_POST['semester'];
    $tahun_ajaran = $_POST['tahun_ajaran'];

    // Hitung rata-rata
    $rata_rata = ($tugas1 + $tugas2 + $tugas3 + $tugas4 + $tugas5 + $uts + $uas) / 7;
    $rata_rata = round($rata_rata, 2);

    // Validasi dan otorisasi untuk guru
    if ($role === 'guru') {
        $auth = $conn->prepare("SELECT 1 FROM guru_mapel gm INNER JOIN siswa s ON gm.id_kelas = s.id_kelas WHERE gm.id_guru = ? AND gm.id_mapel = ? AND s.id_siswa = ? LIMIT 1");
        $auth->bind_param("iii", $_SESSION['id_guru'], $id_mapel, $id_siswa);
        $auth->execute();
        if ($auth->get_result()->num_rows === 0) {
            $error = "Anda tidak memiliki izin untuk menambahkan nilai untuk mapel atau siswa ini.";
        }
        $auth->close();
    }

    if (empty($error)) {
        // Simpan ke database
        $stmt = $conn->prepare("
            INSERT INTO nilai (
                id_siswa, id_mapel, tugas1, tugas2, tugas3, tugas4, tugas5, uts, uas, rata_rata, 
                semester, tahun_ajaran
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->bind_param("iiiiiiiiidss", 
            $id_siswa, $id_mapel, $tugas1, $tugas2, $tugas3, $tugas4, $tugas5, $uts, $uas, $rata_rata,
            $semester, $tahun_ajaran
        );
        $stmt->execute();

        if ($stmt->affected_rows > 0) {
            $siswa_name = $conn->query("SELECT nama FROM siswa WHERE id_siswa = $id_siswa")->fetch_assoc()['nama'];
            $mapel_name = $conn->query("SELECT nama_mapel FROM mapel WHERE id_mapel = $id_mapel")->fetch_assoc()['nama_mapel'];
            logActivity($_SESSION['id'], "Menambahkan nilai untuk {$siswa_name} - {$mapel_name}", 'nilai');

            header("Location: index.php?added=1");
            exit();
        }

        $error = "Gagal menyimpan: " . $stmt->error;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Nilai Siswa - SIAKAD SMP</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>

<?php include '../includes/sidebar.php'; ?>
<div class="main-content" id="mainContent">
    <?php include '../includes/topbar.php'; ?>

    <div class="container">
        <h2><i class="fa-solid fa-plus"></i> Tambah Nilai Siswa</h2>
        
        <?php if (isset($_GET['error'])): ?>
            <div class="alert alert-danger">Gagal menambahkan nilai. Silakan coba lagi.</div>
        <?php endif; ?>
        
        <div class="card">
            <div class="card-body">
                <form method="POST" class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label">Siswa:</label>
                        <select name="id_siswa" class="form-select" required>
                            <option value="">-- Pilih Siswa --</option>
                            <?php while ($siswa = $siswa_list->fetch_assoc()): ?>
                                <option value="<?= $siswa['id_siswa'] ?>" <?= $selected_siswa == $siswa['id_siswa'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($siswa['nis']) ?> - <?= htmlspecialchars($siswa['nama']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Mata Pelajaran:</label>
                        <select name="id_mapel" class="form-select" required>
                            <option value="">-- Pilih Mata Pelajaran --</option>
                            <?php while ($mapel = $mapel_list->fetch_assoc()): ?>
                                <option value="<?= $mapel['id_mapel'] ?>" <?= $selected_mapel == $mapel['id_mapel'] ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($mapel['nama_mapel']) ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <!-- Tambahkan kolom semester -->
                    <div class="col-md-6">
                        <label class="form-label">Semester:</label>
                        <select name="semester" class="form-select" required>
                            <option value="ganjil">Ganjil</option>
                            <option value="genap">Genap</option>
                        </select>
                    </div>
                    
                    <div class="col-md-6">
                        <label class="form-label">Tahun Ajaran:</label>
                        <select name="tahun_ajaran" class="form-select" required>
                            <option value="2023-2024">2023-2024</option>
                            <option value="2024-2025">2024-2025</option>
                            <option value="2025-2026">2025-2026</option>
                        </select>
                    </div>
                    
                    <div class="col-md-12">
                        <h4><i class="fa-solid fa-book"></i> Nilai Tugas (1-5)</h4>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Tugas 1 (0-100):</label>
                        <input type="number" name="tugas1" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Tugas 2 (0-100):</label>
                        <input type="number" name="tugas2" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Tugas 3 (0-100):</label>
                        <input type="number" name="tugas3" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Tugas 4 (0-100):</label>
                        <input type="number" name="tugas4" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">Tugas 5 (0-100):</label>
                        <input type="number" name="tugas5" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-md-12">
                        <h4><i class="fa-solid fa-graduation-cap"></i> Nilai Ujian</h4>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">UTS (0-100):</label>
                        <input type="number" name="uts" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-md-2">
                        <label class="form-label">UAS (0-100):</label>
                        <input type="number" name="uas" class="form-control" min="0" max="100" required>
                    </div>
                    
                    <div class="col-12 d-flex justify-content-between">
                        <a href="index.php" class="btn btn-secondary">
                            <i class="fa-solid fa-arrow-left me-1"></i> Kembali
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fa-solid fa-save me-1"></i> Simpan Nilai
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
        padding: 12px 15px;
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
</style>

</body>
</html>