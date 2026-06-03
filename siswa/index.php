<?php
require_once '../includes/session_validation.php';
requireRoles(['admin', 'guru', 'siswa']);

include '../config.php';
include '../includes/log_activity.php';

$search = $_GET['search'] ?? '';
$filter_kelas = $_GET['kelas'] ?? '';
$filter_status = $_GET['filter_status'] ?? '';

$has_status_column = $conn->query("SHOW COLUMNS FROM siswa LIKE 'status'")->num_rows > 0;
$has_siswa_kelas_table = $conn->query("SHOW TABLES LIKE 'siswa_kelas'")->num_rows > 0;

// Jika role siswa, pastikan kita tahu `id_siswa` dan batasi query hanya untuk siswa itu
if ($_SESSION['role'] === 'siswa') {
    if (empty($_SESSION['id_siswa'])) {
        $tmp = $conn->prepare("SELECT id_siswa FROM siswa WHERE id_user = ? LIMIT 1");
        $tmp->bind_param("i", $_SESSION['id']);
        $tmp->execute();
        $res = $tmp->get_result();
        if ($res && $res->num_rows > 0) {
            $_SESSION['id_siswa'] = $res->fetch_assoc()['id_siswa'];
        }
        $tmp->close();
    }
}

function getCurrentAcademicYear() {
    $year = (int) date('Y');
    $month = (int) date('n');
    if ($month >= 7) {
        return $year . '/' . ($year + 1);
    }
    return ($year - 1) . '/' . $year;
}

$sql = "SELECT s.*, k.nama_kelas 
        FROM siswa s 
        LEFT JOIN kelas k ON s.id_kelas = k.id_kelas 
        WHERE 1=1";

$params = [];
$types = '';

if ($search) { 
    $sql .= " AND (s.nama LIKE ? OR s.nisn LIKE ?)"; 
    $params[] = "%$search%";
    $params[] = "%$search%";
    $types .= 'ss'; 
}
if ($filter_kelas) { 
    $sql .= " AND s.id_kelas = ?"; 
    $params[] = $filter_kelas; 
    $types .= 'i'; 
}
if ($filter_status && $has_status_column) {
    $sql .= " AND s.status = ?";
    $params[] = $filter_status;
    $types .= 's';
}

// Jika role siswa, batasi hanya untuk siswa yang sedang login
if ($_SESSION['role'] === 'siswa') {
    $siswa_only = isset($_SESSION['id_siswa']) ? (int)$_SESSION['id_siswa'] : 0;
    // jika tidak ada id_siswa yang ditemukan, kosongkan hasil dengan kondisi yang selalu false
    if ($siswa_only <= 0) {
        $sql .= " AND 1=0";
    } else {
        $sql .= " AND s.id_siswa = ?";
        $params[] = $siswa_only;
        $types .= 'i';
    }
}

$sql .= " ORDER BY s.nama ASC";

$stmt = $conn->prepare($sql);
if ($params) $stmt->bind_param($types, ...$params);
$stmt->execute();
$siswa_list = $stmt->get_result();

$kelas_list = $conn->query("SELECT id_kelas, nama_kelas FROM kelas ORDER BY nama_kelas");

$success = $_GET['status'] ?? '';
$error_msg = '';

// ✅ PROSES PROMOSI SISWA
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['promote_siswa'])) {
    $id = (int)$_POST['id_siswa'];
    $target_kelas = (int)$_POST['target_kelas'];
    $tahun_ajaran = trim($_POST['tahun_ajaran'] ?? getCurrentAcademicYear());

    if ($target_kelas <= 0) {
        $error_msg = "Pilih kelas tujuan promosi.";
    } else {
        $check_kelas = $conn->prepare("SELECT id_kelas FROM kelas WHERE id_kelas = ?");
        $check_kelas->bind_param("i", $target_kelas);
        $check_kelas->execute();
        if ($check_kelas->get_result()->num_rows === 0) {
            $error_msg = "Kelas tujuan promosi tidak ditemukan.";
        }
        $check_kelas->close();
    }

    if (empty($error_msg)) {
        $stmt = $conn->prepare("UPDATE siswa SET id_kelas = ?, status = 'aktif' WHERE id_siswa = ?");
        $stmt->bind_param("ii", $target_kelas, $id);
        if ($stmt->execute()) {
            if ($has_siswa_kelas_table) {
                $history = $conn->prepare("INSERT INTO siswa_kelas (id_siswa, id_kelas, tahun_ajaran, status_tahun) VALUES (?, ?, ?, 'aktif')");
                $history->bind_param("iis", $id, $target_kelas, $tahun_ajaran);
                $history->execute();
                $history->close();
            }
            if (function_exists('logActivity')) logActivity($_SESSION['id'], "Mempromosikan siswa ID $id ke kelas ID $target_kelas (tahun ajaran $tahun_ajaran)", 'siswa');
            header("Location: index.php?status=promoted");
            exit();
        } else {
            $error_msg = "Gagal mempromosikan siswa: " . $stmt->error;
        }
        $stmt->close();
    }
}

// ✅ PROSES KELULUSAN SISWA
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['graduate_siswa'])) {
    $id = (int)$_POST['id_siswa'];
    $tahun_ajaran = trim($_POST['tahun_ajaran'] ?? getCurrentAcademicYear());

    $siswa_stmt = $conn->prepare("SELECT id_kelas FROM siswa WHERE id_siswa = ?");
    $siswa_stmt->bind_param("i", $id);
    $siswa_stmt->execute();
    $siswa_res = $siswa_stmt->get_result();
    $siswa_data = $siswa_res->fetch_assoc();
    $siswa_stmt->close();

    $stmt = $conn->prepare("UPDATE siswa SET status = 'lulus' WHERE id_siswa = ?");
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        if ($has_siswa_kelas_table && !empty($siswa_data['id_kelas'])) {
            $history = $conn->prepare("INSERT INTO siswa_kelas (id_siswa, id_kelas, tahun_ajaran, status_tahun) VALUES (?, ?, ?, 'lulus')");
            $history->bind_param("iis", $id, $siswa_data['id_kelas'], $tahun_ajaran);
            $history->execute();
            $history->close();
        }
        if (function_exists('logActivity')) logActivity($_SESSION['id'], "Menandai siswa ID $id sebagai lulus (tahun ajaran $tahun_ajaran)", 'siswa');
        header("Location: index.php?status=graduated");
        exit();
    } else {
        $error_msg = "Gagal memperbarui status kelulusan: " . $stmt->error;
    }
    $stmt->close();
}

// ✅ PROSES TAMBAH SISWA
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_siswa'])) {
    $nisn = trim($_POST['nisn']);
    $nama = trim($_POST['nama']);
    $jk = $_POST['jk'];
    $id_kelas = $_POST['id_kelas'] ?: null;
    $alamat = trim($_POST['alamat']);
    $no_hp = trim($_POST['no_hp']);
    
    if (empty($nisn) || empty($nama) || empty($jk)) {
        $error_msg = "NISN, Nama, dan Jenis Kelamin wajib diisi!";
    } else {
        $check = $conn->prepare("SELECT id_siswa FROM siswa WHERE nisn = ?");
        $check->bind_param("s", $nisn);
        $check->execute();
        
        if ($check->get_result()->num_rows > 0) {
            $error_msg = "NISN sudah terdaftar!";
        } else {
            $stmt = $conn->prepare("INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("sssiss", $nisn, $nama, $jk, $id_kelas, $alamat, $no_hp);
            
            if ($stmt->execute()) {
                $new_student_id = $stmt->insert_id;
                if ($has_siswa_kelas_table && !empty($id_kelas)) {
                    $tahun_ajaran = getCurrentAcademicYear();
                    $history = $conn->prepare("INSERT INTO siswa_kelas (id_siswa, id_kelas, tahun_ajaran, status_tahun) VALUES (?, ?, ?, 'aktif')");
                    $history->bind_param("iis", $new_student_id, $id_kelas, $tahun_ajaran);
                    $history->execute();
                    $history->close();
                }
                if (function_exists('logActivity')) logActivity($_SESSION['id'], "Menambah siswa: $nama", 'siswa');
                header("Location: index.php?status=added");
                exit();
            } else {
                $error_msg = "Gagal menyimpan: " . $stmt->error;
            }
        }
        $check->close();
    }
}

// ✅ PROSES IMPORT CSV SISWA
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['import_siswa'])) {
    if (isset($_FILES['file_import']) && $_FILES['file_import']['error'] == 0) {
        $filename = $_FILES['file_import']['name'];
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        if ($ext === 'csv') {
            $success_count = 0;
            $error_count = 0;
            $errors = [];
            
            $file = $_FILES['file_import']['tmp_name'];
            $handle = fopen($file, 'r');
            
            if ($handle) {
                $first_line = fgets($handle);
                $delimiter = (strpos($first_line, ';') !== false) ? ';' : ',';
                
                rewind($handle);
                fgetcsv($handle, 0, $delimiter);
                
                $row = 1;
                while (($data = fgetcsv($handle, 0, $delimiter)) !== FALSE) {
                    $row++;
                    
                    if (count($data) < 4) {
                        $errors[] = "Baris $row: Kolom tidak lengkap";
                        $error_count++;
                        continue;
                    }
                    
                    $nisn = trim($data[0]);
                    $nama = trim($data[1]);
                    $jk = strtoupper(trim($data[2]));
                    $kelas_input = trim($data[3]);
                    $alamat = isset($data[4]) ? trim($data[4]) : '';
                    $no_hp = isset($data[5]) ? trim($data[5]) : '';
                    
                    if (empty($nisn) || empty($nama) || empty($jk)) {
                        $errors[] = "Baris $row: NISN/Nama/JK kosong";
                        $error_count++;
                        continue;
                    }
                    
                    if (!in_array($jk, ['L', 'P'])) {
                        $errors[] = "Baris $row: Jenis kelamin harus L atau P";
                        $error_count++;
                        continue;
                    }
                    
                    $id_kelas = null;
                    if (!empty($kelas_input)) {
                        $stmt_kelas = $conn->prepare("SELECT id_kelas FROM kelas WHERE nama_kelas = ?");
                        $stmt_kelas->bind_param("s", $kelas_input);
                        $stmt_kelas->execute();
                        $result = $stmt_kelas->get_result();
                        if ($result->num_rows > 0) {
                            $id_kelas = $result->fetch_assoc()['id_kelas'];
                        }
                        $stmt_kelas->close();
                    }
                    
                    $stmt_cek = $conn->prepare("SELECT id_siswa FROM siswa WHERE nisn = ?");
                    $stmt_cek->bind_param("s", $nisn);
                    $stmt_cek->execute();
                    
                    if ($stmt_cek->get_result()->num_rows > 0) {
                        $errors[] = "Baris $row: NISN $nisn sudah ada";
                        $error_count++;
                        $stmt_cek->close();
                        continue;
                    }
                    $stmt_cek->close();
                    
                    $stmt_insert = $conn->prepare("INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat, no_hp) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt_insert->bind_param("sssiss", $nisn, $nama, $jk, $id_kelas, $alamat, $no_hp);
                    
                    if ($stmt_insert->execute()) {
                        $success_count++;
                        if ($has_siswa_kelas_table && !empty($id_kelas)) {
                            $history = $conn->prepare("INSERT INTO siswa_kelas (id_siswa, id_kelas, tahun_ajaran, status_tahun) VALUES (?, ?, ?, 'aktif')");
                            $new_student_id = $conn->insert_id;
                            $tahun_ajaran = getCurrentAcademicYear();
                            $history->bind_param("iis", $new_student_id, $id_kelas, $tahun_ajaran);
                            $history->execute();
                            $history->close();
                        }
                    } else {
                        $errors[] = "Baris $row: Gagal insert";
                        $error_count++;
                    }
                    $stmt_insert->close();
                }
                
                fclose($handle);
                
                if (!empty($errors)) {
                    $_SESSION['import_errors'] = array_slice($errors, 0, 10);
                }
                
                header("Location: index.php?status=imported&success=$success_count&error=$error_count");
                exit();
                
            } else {
                $error_msg = "Gagal membuka file CSV!";
            }
        } else {
            $error_msg = "Format file tidak didukung. Silakan gunakan CSV.";
        }
    } else {
        $error_msg = "Silakan pilih file untuk diimport!";
    }
}

// ✅ PROSES EDIT SISWA
if ($_SESSION['role'] === 'admin' && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_siswa'])) {
    $id = (int)$_POST['id_siswa'];
    $nisn = trim($_POST['nisn']);
    $nama = trim($_POST['nama']);
    $jk = $_POST['jk'];
    $id_kelas = $_POST['id_kelas'] ?: null;
    $alamat = trim($_POST['alamat']);
    $no_hp = trim($_POST['no_hp']);
    
    $stmt = $conn->prepare("UPDATE siswa SET nisn=?, nama=?, jenis_kelamin=?, id_kelas=?, alamat=?, no_hp=? WHERE id_siswa=?");
    $stmt->bind_param("ssisssi", $nisn, $nama, $jk, $id_kelas, $alamat, $no_hp, $id);
    
    if ($stmt->execute()) {
        if (function_exists('logActivity')) logActivity($_SESSION['id'], "Mengupdate siswa: $nama", 'siswa');
        header("Location: index.php?status=updated");
        exit();
    } else {
        $error_msg = "Gagal update!";
    }
}

// ✅ PROSES HAPUS SISWA
if ($_SESSION['role'] === 'admin' && isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $stmt = $conn->prepare("DELETE FROM siswa WHERE id_siswa = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    header("Location: index.php?status=deleted");
    exit();
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Data Siswa - SIAKAD SMP</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', system-ui, sans-serif; background: #f5f7fa; overflow-x: hidden; }
        .wrapper { display: flex; min-height: 100vh; width: 100%; }

        .sidebar { width: 250px; min-height: 100vh; background: #0056b3; color: white; position: fixed; left: 0; top: 0; z-index: 1000; display: flex; flex-direction: column; transition: transform 0.3s ease; }
        .sidebar-header { padding: 16px 20px; background: #004494; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header h3 { margin: 0; font-size: 18px; font-weight: 700; }
        .sidebar-nav { flex: 1; padding: 10px 0; overflow-y: auto; }
        .sidebar-nav a { display: flex; align-items: center; gap: 12px; padding: 12px 20px; color: #e0e0e0; text-decoration: none; transition: all 0.2s; border-left: 3px solid transparent; font-size: 14px; }
        .sidebar-nav a:hover, .sidebar-nav a.active { background: rgba(255,255,255,0.1); color: white; border-left-color: #ffc107; }
        .sidebar-nav a i { width: 20px; text-align: center; font-size: 14px; }
        .sidebar-footer { padding: 12px 20px; border-top: 1px solid rgba(255,255,255,0.1); }
        .logout-btn { display: flex; align-items: center; gap: 10px; padding: 10px 12px; color: #ffc107; text-decoration: none; font-weight: 600; border-radius: 6px; transition: background 0.2s; font-size: 14px; }
        .logout-btn:hover { background: rgba(255,193,7,0.15); color: #ffca2c; }

        .main-content { margin-left: 250px; flex: 1; width: calc(100% - 250px); min-height: 100vh; background: #f4f6f9; transition: margin-left 0.3s ease; overflow-x: hidden; }
        .topbar { background: white; padding: 12px 20px; box-shadow: 0 2px 5px rgba(0,0,0,0.05); display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; }
        .topbar-left { display: flex; align-items: center; gap: 12px; }
        .menu-toggle { display: none; background: none; border: none; font-size: 20px; color: #0056b3; cursor: pointer; padding: 5px; }
        .greeting { margin: 0; font-size: 13px; color: #333; }
        .greeting strong { color: #0056b3; }

        .container { padding: 16px; max-width: 100%; }
        .page-title { margin-bottom: 16px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
        .page-title h2 { margin: 0; color: #333; font-size: 19px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .btn-group { display: flex; gap: 8px; flex-wrap: wrap; }

        .filter-card { background: white; border-radius: 10px; padding: 16px; margin-bottom: 16px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); }
        .filter-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; align-items: end; }
        
        .table-card { background: white; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); overflow: hidden; margin-bottom: 16px; }
        .table-responsive { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; min-width: 900px; font-size: 13px; }
        thead { background: #0056b3; color: white; }
        th { padding: 12px 14px; text-align: left; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; }
        td { padding: 12px 14px; border-bottom: 1px solid #eee; color: #333; }
        tbody tr:hover { background: #f8f9fa; }
        .text-center { text-align: center; }
        
        .badge { display: inline-block; padding: 4px 8px; border-radius: 4px; font-size: 11px; font-weight: 600; }
        .badge-l { background: #e3f2fd; color: #1976d2; }
        .badge-p { background: #fce4ec; color: #c2185b; }

        .btn { padding: 9px 18px; border: none; border-radius: 6px; cursor: pointer; font-size: 13px; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; color: white; font-weight: 500; transition: background 0.2s; }
        .btn-primary { background: #007bff; } .btn-primary:hover { background: #0069d9; }
        .btn-success { background: #28a745; } .btn-success:hover { background: #218838; }
        .btn-info { background: #17a2b8; } .btn-info:hover { background: #138496; }
        .btn-warning { background: #ffc107; color: #212529; } .btn-warning:hover { background: #e0a800; }
        .btn-danger { background: #dc3545; } .btn-danger:hover { background: #c82333; }
        .btn-secondary { background: #6c757d; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; display: flex; align-items: center; gap: 8px; }
        .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .alert-danger { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

        .modal-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 9999; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-content { background: white; border-radius: 10px; width: 95%; max-width: 650px; max-height: 90vh; overflow-y: auto; box-shadow: 0 10px 40px rgba(0,0,0,0.15); }
        .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 14px 18px; border-bottom: 1px solid #e9ecef; }
        .modal-header h3 { margin: 0; color: #333; font-size: 16px; font-weight: 700; display: flex; align-items: center; gap: 8px; }
        .modal-header h3 i { color: #007bff; }
        .modal-close { background: none; border: none; font-size: 22px; cursor: pointer; color: #6c757d; padding: 0; line-height: 1; }
        .modal-body { padding: 16px 18px; }
        .modal-footer { display: flex; justify-content: flex-end; gap: 10px; padding: 12px 18px; background: #f8f9fa; border-top: 1px solid #e9ecef; border-radius: 0 0 10px 10px; }

        .form-group { margin-bottom: 14px; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 5px; color: #333; font-size: 13px; }
        .form-control, .form-select { width: 100%; padding: 9px 12px; border: 1px solid #ced4da; border-radius: 6px; box-sizing: border-box; font-size: 13px; }
        .form-control:focus, .form-select:focus { outline: none; border-color: #007bff; box-shadow: 0 0 0 3px rgba(0,123,255,0.15); }
        textarea.form-control { resize: vertical; min-height: 70px; }
        
        .file-input-wrapper { position: relative; overflow: hidden; display: inline-block; width: 100%; }
        .file-input-wrapper input[type=file] { position: absolute; left: -9999px; }
        .file-input-label { display: block; padding: 9px 12px; border: 2px dashed #ced4da; border-radius: 6px; text-align: center; cursor: pointer; transition: all 0.2s; font-size: 13px; color: #6c757d; }
        .file-input-label:hover { border-color: #007bff; background: #f8f9fa; }

        .action-buttons { display: flex; gap: 4px; }
        .error-details { background: #fff3cd; border: 1px solid #ffeaa7; border-radius: 6px; padding: 10px; margin-top: 10px; font-size: 12px; }
        .error-details summary { cursor: pointer; color: #856404; font-weight: 600; }
        .error-details ul { margin: 8px 0 0 20px; }

        .sidebar-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); z-index: 999; }
        .sidebar-overlay.active { display: block; }

        @media (max-width: 768px) {
            .menu-toggle { display: block; }
            .sidebar { transform: translateX(-100%); }
            .sidebar.active { transform: translateX(0); }
            .main-content { margin-left: 0; width: 100%; }
            .container { padding: 12px; }
            .page-title { flex-direction: column; align-items: flex-start; }
            .btn-group { width: 100%; }
            .btn { flex: 1; justify-content: center; }
            .modal-content { width: 95%; max-height: 95vh; }
            .modal-footer { flex-direction: column; }
            .modal-footer .btn { width: 100%; justify-content: center; }
            table { min-width: 700px; }
            .action-buttons { flex-direction: column; }
        }

        /* === PRINT STYLES - HANYA CETAK TABEL === */
        @media print {
            /* Sembunyikan semua elemen yang tidak perlu */
            .sidebar,
            .topbar,
            .filter-card,
            .btn-group,
            .action-buttons,
            .action-column,
            .no-print,
            .modal-overlay,
            .sidebar-overlay,
            .alert,
            .page-title h2 i,
            .btn {
                display: none !important;
            }
            
            /* Sembunyikan kolom AKSI di tabel */
            th:nth-child(8),
            td:nth-child(8),
            th:last-child,
            td:last-child {
                display: none !important;
            }
            
            /* Reset layout untuk print */
            .wrapper { display: block; }
            .main-content { margin: 0 !important; width: 100% !important; padding: 0 !important; }
            .container { padding: 0 !important; max-width: 100% !important; }
            
            /* Tampilkan hanya judul dan tabel */
            .page-title { margin: 0 0 20px 0 !important; padding: 0 !important; }
            .page-title h2 { 
                font-size: 18px !important; 
                color: #000 !important; 
                margin: 0 !important;
                display: block !important;
            }
            
            /* Styling tabel untuk print */
            .table-card { 
                box-shadow: none !important; 
                border: none !important; 
                margin: 0 !important;
                background: transparent !important;
            }
            .table-responsive { overflow: visible !important; }
            
            table { 
                width: 100% !important; 
                border-collapse: collapse !important; 
                font-size: 10px !important;
                min-width: auto !important;
            }
            
            thead { background: #f0f0f0 !important; }
            th { 
                background: #333 !important; 
                color: white !important; 
                padding: 8px !important; 
                border: 1px solid #000 !important;
                font-size: 10px !important;
            }
            td { 
                padding: 6px 8px !important; 
                border: 1px solid #ccc !important; 
                color: #000 !important;
                font-size: 9px !important;
            }
            
            /* Badge untuk print */
            .badge { 
                border: 1px solid #333 !important; 
                color: #000 !important;
                background: transparent !important;
                padding: 2px 6px !important;
            }
            
            /* Header laporan */
            .print-header {
                display: block !important;
                text-align: center;
                margin-bottom: 20px;
                border-bottom: 2px solid #000;
                padding-bottom: 10px;
            }
            .print-header h1 {
                font-size: 16px !important;
                margin: 0 0 5px 0 !important;
                color: #000 !important;
            }
            .print-header p {
                font-size: 10px !important;
                margin: 2px 0 !important;
                color: #333 !important;
            }
        }
        
        /* Header untuk print (hidden di screen) */
        .print-header { display: none; }
    </style>
</head>
<body>

<div class="wrapper">
    <!-- SIDEBAR -->
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header"><h3>SIAKAD SMP</h3></div>
        <nav class="sidebar-nav">
            <a href="../dashboard.php"><i class="fa-solid fa-house"></i><span>Dashboard</span></a>
            <a href="index.php" class="active"><i class="fa-solid fa-graduation-cap"></i><span>Data Siswa</span></a>
            <a href="../guru/index.php"><i class="fa-solid fa-chalkboard-user"></i><span>Data Guru</span></a>
            <a href="../kelas/index.php"><i class="fa-solid fa-school"></i><span>Data Kelas</span></a>
            <a href="../mapel/index.php"><i class="fa-solid fa-book"></i><span>Data Mapel</span></a>
            <a href="../nilai/index.php"><i class="fa-solid fa-chart-bar"></i><span>Data Nilai</span></a>
            <a href="../pengumuman/index.php"><i class="fa-solid fa-bullhorn"></i><span>Pengumuman</span></a>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="../log_activity.php"><i class="fa-solid fa-clipboard-list"></i><span>Log Aktivitas</span></a>
            <a href="../users/list.php"><i class="fa-solid fa-users-gear"></i><span>Manajemen Akun</span></a>
            <?php endif; ?>
        </nav>
        <div class="sidebar-footer">
            <a href="../login.php?logout=true" class="logout-btn" onclick="return confirm('Apakah Anda yakin ingin keluar?')">
                <i class="fa-solid fa-right-from-bracket"></i><span>Logout</span>
            </a>
        </div>
    </div>
    
    <div class="sidebar-overlay" id="sidebarOverlay"></div>
    
    <!-- MAIN CONTENT -->
    <div class="main-content">
        <div class="topbar">
            <div class="topbar-left">
                <button class="menu-toggle" id="menuToggle"><i class="fa-solid fa-bars"></i></button>
                <p class="greeting">👋 Halo, <strong><?= htmlspecialchars($_SESSION['user']) ?></strong></p>
            </div>
        </div>
        
        <div class="container">
            <div class="page-title">
                <h2><i class="fa-solid fa-graduation-cap" style="font-size: 22px; color: #0056b3;"></i> Data Siswa</h2>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <div class="btn-group">
                    <button class="btn btn-info" onclick="cetakData()"><i class="fa-solid fa-print"></i> Cetak</button>
                    <button class="btn btn-primary" onclick="openTambahModal()"><i class="fa-solid fa-plus"></i> Tambah Siswa</button>
                    <button class="btn btn-success" onclick="openImportModal()"><i class="fa-solid fa-file-import"></i> Import Data</button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Header untuk Print (hanya muncul saat dicetak) -->
            <div class="print-header">
                <h1>LAPORAN DATA SISWA</h1>
                <p>SMP AL-MANSHURIYAH CIMANGGU</p>
                <p>Dicetak pada: <?= date('d/m/Y H:i') ?></p>
                <?php if ($filter_kelas): 
                    $kelas_list->data_seek(0);
                    while($k = $kelas_list->fetch_assoc()):
                        if($k['id_kelas'] == $filter_kelas):
                ?>
                <p><strong>Filter Kelas:</strong> <?= htmlspecialchars($k['nama_kelas']) ?></p>
                <?php 
                        endif;
                    endwhile;
                endif; 
                ?>
            </div>

            <!-- Filter -->
            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'guru'): ?>
            <div class="filter-card">
                <form method="GET" class="filter-grid">
                    <div class="form-group">
                        <label>Cari:</label>
                        <input type="text" name="search" class="form-control" placeholder="Nama atau NISN..." value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <div class="form-group">
                        <label>Kelas:</label>
                        <select name="kelas" class="form-select">
                            <option value="">-- Semua Kelas --</option>
                            <?php $kelas_list->data_seek(0); while($k=$kelas_list->fetch_assoc()): ?>
                            <option value="<?= $k['id_kelas'] ?>" <?= $filter_kelas==$k['id_kelas']?'selected':'' ?>><?= htmlspecialchars($k['nama_kelas']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Status:</label>
                        <select name="filter_status" class="form-select">
                            <option value="">-- Semua Status --</option>
                            <option value="aktif" <?= $filter_status=='aktif' ? 'selected' : '' ?>>Aktif</option>
                            <option value="lulus" <?= $filter_status=='lulus' ? 'selected' : '' ?>>Lulus</option>
                            <option value="alumni" <?= $filter_status=='alumni' ? 'selected' : '' ?>>Alumni</option>
                            <option value="nonaktif" <?= $filter_status=='nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                        </select>
                    </div>
                    <div class="form-group" style="display:flex;gap:8px">
                        <button type="submit" class="btn btn-success" style="flex:1"><i class="fa-solid fa-search"></i> Cari</button>
                        <a href="index.php" class="btn btn-secondary" style="flex:1"><i class="fa-solid fa-rotate-left"></i> Reset</a>
                    </div>
                </form>
            </div>
            <?php endif; ?>

            <!-- Alerts -->
            <?php if ($success === 'added'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data siswa berhasil ditambahkan!</div>
            <?php elseif ($success === 'updated'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data siswa berhasil diperbarui!</div>
            <?php elseif ($success === 'deleted'): ?>
                <div class="alert alert-success"><i class="fa-solid fa-circle-check"></i> Data siswa berhasil dihapus!</div>
            <?php elseif ($success === 'imported'): ?>
                <?php if (($_GET['success'] ?? 0) > 0): ?>
                    <div class="alert alert-success">
                        <i class="fa-solid fa-circle-check"></i> 
                        <strong>Import Berhasil!</strong><br>
                        ✅ <?= $_GET['success'] ?> data berhasil diimport<br>
                        ❌ <?= $_GET['error'] ?? 0 ?> data gagal
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger">
                        <i class="fa-solid fa-circle-exclamation"></i> 
                        <strong>Import Gagal!</strong><br>
                        <?php if (isset($_SESSION['import_errors']) && !empty($_SESSION['import_errors'])): ?>
                            <details class="error-details">
                                <summary>🔍 Lihat detail error</summary>
                                <ul>
                                    <?php foreach ($_SESSION['import_errors'] as $err): ?>
                                        <li><?= htmlspecialchars($err) ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </details>
                            <?php unset($_SESSION['import_errors']); ?>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            
            <?php if ($error_msg): ?>
                <div class="alert alert-danger"><i class="fa-solid fa-circle-exclamation"></i> <?= htmlspecialchars($error_msg) ?></div>
            <?php endif; ?>

            <!-- Table -->
            <div class="table-card">
                <div class="table-responsive">
                    <table>
                        <thead>
                            <tr>
                                <th width="5%" class="text-center">NO</th>
                                <th width="12%">NISN</th>
                                <th width="20%">NAMA LENGKAP</th>
                                <th width="6%">JK</th>
                                <th width="8%">KELAS</th>
                                <th width="24%">ALAMAT</th>
                                <th width="12%">NO. HP</th>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <th width="13%" class="text-center no-print">AKSI</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $no=1; while($s=$siswa_list->fetch_assoc()): ?>
                            <tr>
                                <td class="text-center"><?= $no++ ?></td>
                                <td><?= htmlspecialchars($s['nisn']) ?></td>
                                <td><strong><?= htmlspecialchars($s['nama']) ?></strong></td>
                                <td class="text-center"><span class="badge badge-<?= strtolower($s['jenis_kelamin']) ?>"><?= $s['jenis_kelamin'] ?></span></td>
                                <td><?= htmlspecialchars($s['nama_kelas'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($s['alamat'] ?? '-') ?></td>
                                <td><?= htmlspecialchars($s['no_hp'] ?? '-') ?></td>
                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                <td class="text-center no-print">
                                    <div class="action-buttons" style="justify-content:center">
                                        <button class="btn btn-sm btn-warning btn-edit-modal" 
                                                data-id="<?= $s['id_siswa'] ?>"
                                                data-nisn="<?= htmlspecialchars($s['nisn']) ?>"
                                                data-nama="<?= htmlspecialchars($s['nama']) ?>"
                                                data-jk="<?= $s['jenis_kelamin'] ?>"
                                                data-kelas="<?= $s['id_kelas'] ?? '' ?>"
                                                data-alamat="<?= htmlspecialchars($s['alamat'] ?? '') ?>"
                                                data-hp="<?= htmlspecialchars($s['no_hp'] ?? '') ?>">
                                            <i class="fa-solid fa-pen"></i>
                                        </button>
                                        <a href="?hapus=<?= $s['id_siswa'] ?>" class="btn btn-sm btn-danger" onclick="return confirm('Hapus data siswa ini?')">
                                            <i class="fa-solid fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                                <?php endif; ?>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php if ($_SESSION['role'] === 'admin'): ?>
<!-- MODAL TAMBAH -->
<div id="tambahModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-plus-circle"></i> Tambah Data Siswa</h3>
            <button class="modal-close" onclick="closeTambahModal()">&times;</button>
        </div>
        <form method="POST" action="" id="tambahForm">
            <input type="hidden" name="tambah_siswa" value="1">
            <div class="modal-body">
                <div class="form-group"><label>NISN:</label><input type="text" name="nisn" class="form-control" placeholder="Contoh: 0025467819" required></div>
                <div class="form-group"><label>Nama Lengkap:</label><input type="text" name="nama" class="form-control" placeholder="Nama lengkap siswa" required></div>
                <div class="form-group">
                    <label>Jenis Kelamin:</label>
                    <select name="jk" class="form-select" required>
                        <option value="">-- Pilih --</option>
                        <option value="L">Laki-laki</option>
                        <option value="P">Perempuan</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Kelas:</label>
                    <select name="id_kelas" class="form-select">
                        <option value="">-- Belum Ada Kelas --</option>
                        <?php $kelas_list->data_seek(0); while($k=$kelas_list->fetch_assoc()): ?>
                        <option value="<?= $k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group"><label>Alamat:</label><textarea name="alamat" class="form-control" rows="2" placeholder="Alamat lengkap"></textarea></div>
                <div class="form-group"><label>No. HP:</label><input type="text" name="no_hp" class="form-control" placeholder="081234567890"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeTambahModal()">Batal</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Simpan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL IMPORT -->
<div id="importModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-file-import"></i> Import Data Siswa</h3>
            <button class="modal-close" onclick="closeImportModal()">&times;</button>
        </div>
        <form method="POST" action="" enctype="multipart/form-data" id="importForm">
            <input type="hidden" name="import_siswa" value="1">
            <div class="modal-body">
                <div class="alert alert-info" style="margin-bottom:15px; font-size:12px; padding:12px;">
                    <strong><i class="fa-solid fa-info-circle"></i> Format CSV:</strong> nisn,nama_lengkap,jenis_kelamin,id_kelas,alamat,no_hp
                </div>
                <div style="background:#f8f9fa; border:1px solid #dee2e6; border-radius:6px; padding:10px; margin-bottom:15px; font-family:monospace; font-size:11px;">
                    <strong>nisn,nama_lengkap,jenis_kelamin,id_kelas,alamat,no_hp</strong><br>
                    0025467819,Agum,L,8A,Jl. Merdeka,0812...<br>
                    00145872,Ashof,L,8A,Jl. Sudirman,0823...
                </div>
                <div class="form-group">
                    <label>Pilih File CSV:</label>
                    <div class="file-input-wrapper">
                        <input type="file" name="file_import" id="file_import" accept=".csv" required onchange="updateFileName(this)">
                        <label for="file_import" class="file-input-label" id="fileLabel"><i class="fa-solid fa-cloud-upload-alt"></i> Klik pilih file</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeImportModal()">Batal</button>
                <button type="submit" class="btn btn-success"><i class="fa-solid fa-upload"></i> Import</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL EDIT -->
<div id="editModal" class="modal-overlay">
    <div class="modal-content">
        <div class="modal-header">
            <h3><i class="fa-solid fa-pen"></i> Edit Data Siswa</h3>
            <button class="modal-close" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST" action="" id="editForm">
            <input type="hidden" name="id_siswa" id="edit_id_siswa">
            <input type="hidden" name="update_siswa" value="1">
            <div class="modal-body">
                <div class="form-group"><label>NISN:</label><input type="text" name="nisn" id="edit_nisn" class="form-control" required></div>
                <div class="form-group"><label>Nama Lengkap:</label><input type="text" name="nama" id="edit_nama" class="form-control" required></div>
                <div class="form-group">
                    <label>Jenis Kelamin:</label>
                    <select name="jk" id="edit_jk" class="form-select" required>
                        <option value="L">Laki-laki</option>
                        <option value="P">Perempuan</option>
                    </select>
                </div>
                <div class="form-group">
                    <label>Kelas:</label>
                    <select name="id_kelas" id="edit_kelas" class="form-select">
                        <option value="">-- Belum Ada Kelas --</option>
                        <?php $kelas_list->data_seek(0); while($k=$kelas_list->fetch_assoc()): ?>
                        <option value="<?= $k['id_kelas'] ?>"><?= htmlspecialchars($k['nama_kelas']) ?></option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <div class="form-group"><label>Alamat:</label><textarea name="alamat" id="edit_alamat" class="form-control" rows="2"></textarea></div>
                <div class="form-group"><label>No. HP:</label><input type="text" name="no_hp" id="edit_hp" class="form-control"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeEditModal()">Batal</button>
                <button type="submit" class="btn btn-warning"><i class="fa-solid fa-save"></i> Update</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const menuToggle = document.getElementById('menuToggle');
const sidebar = document.getElementById('sidebar');
const sidebarOverlay = document.getElementById('sidebarOverlay');
menuToggle?.addEventListener('click', () => { sidebar.classList.toggle('active'); sidebarOverlay.classList.toggle('active'); });
sidebarOverlay?.addEventListener('click', () => { sidebar.classList.remove('active'); sidebarOverlay.classList.remove('active'); });

// Fungsi Cetak Data
function cetakData() {
    window.print();
}

function openTambahModal(){document.getElementById('tambahModal').classList.add('active')}
function closeTambahModal(){document.getElementById('tambahModal').classList.remove('active');document.getElementById('tambahForm').reset()}
function openImportModal(){document.getElementById('importModal').classList.add('active')}
function closeImportModal(){document.getElementById('importModal').classList.remove('active');document.getElementById('importForm').reset();document.getElementById('fileLabel').innerHTML='<i class="fa-solid fa-cloud-upload-alt"></i> Klik pilih file'}
function closeEditModal(){document.getElementById('editModal').classList.remove('active')}

function updateFileName(input) {
    const label = document.getElementById('fileLabel');
    if (input.files && input.files[0]) {
        label.innerHTML = '<i class="fa-solid fa-file"></i> ' + input.files[0].name;
        label.style.borderColor = '#28a745';
        label.style.background = '#d4edda';
    }
}

document.querySelectorAll('.btn-edit-modal').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('edit_id_siswa').value = this.dataset.id;
        document.getElementById('edit_nisn').value = this.dataset.nisn;
        document.getElementById('edit_nama').value = this.dataset.nama;
        document.getElementById('edit_jk').value = this.dataset.jk;
        document.getElementById('edit_kelas').value = this.dataset.kelas;
        document.getElementById('edit_alamat').value = this.dataset.alamat;
        document.getElementById('edit_hp').value = this.dataset.hp;
        document.getElementById('editModal').classList.add('active');
    });
});

document.querySelectorAll('.modal-overlay').forEach(modal => {
    modal.addEventListener('click', e => { if(e.target===modal) modal.classList.remove('active'); });
});

document.addEventListener('keydown', e => { if(e.key==='Escape'){ closeTambahModal(); closeEditModal(); closeImportModal() }});

setTimeout(() => {
    const alert = document.querySelector('.alert-success, .alert-info, .alert-danger');
    if(alert){ alert.style.transition='opacity 0.5s'; alert.style.opacity='0'; setTimeout(()=>alert.remove(), 500) }
}, 5000);
</script>

<script src="../assets/js/script.js"></script>

</body>
</html>