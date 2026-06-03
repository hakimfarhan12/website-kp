<?php
session_start();

// Cek autentikasi
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Hanya admin/guru yang boleh edit pengumuman
if ($_SESSION['role'] === 'siswa') {
    die("Anda tidak memiliki izin untuk mengakses halaman ini.");
}

include '../config.php';
include '../includes/log_activity.php'; // ✅ TAMBAHKAN INI

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID pengumuman tidak valid.");
}

$id = (int)$_GET['id'];

// Ambil data pengumuman
$stmt = $conn->prepare("SELECT id_pengumuman, judul, isi, tanggal FROM pengumuman WHERE id_pengumuman = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Data pengumuman tidak ditemukan.");
}
$data = $result->fetch_assoc();
$stmt->close();

$error = '';

// Proses update
if (isset($_POST['update'])) {
    $judul = trim($_POST['judul']);
    $isi = trim($_POST['isi']);
    $tanggal = $_POST['tanggal'];

    if (empty($judul) || empty($isi) || empty($tanggal)) {
        $error = "Judul, isi, dan tanggal wajib diisi.";
    } else {
        $update = $conn->prepare("UPDATE pengumuman SET judul = ?, isi = ?, tanggal = ? WHERE id_pengumuman = ?");
        $update->bind_param("sssi", $judul, $isi, $tanggal, $id);
        if ($update->execute()) {
            // ✅ BUAT DESKRIPSI LOG YANG INFORMATIF
            $judul_lama = $data['judul'];
            $log_desc = "Mengedit pengumuman: '{$judul_lama}'";
            if ($judul !== $judul_lama) {
                $log_desc .= " → '{$judul}'";
            }
            
            logActivity(
                $_SESSION['id'],
                $_SESSION['user'],
                $_SESSION['role'],
                $log_desc,
                'pengumuman'
            );
            
            header("Location: index.php?updated=1");
            exit();
        } else {
            $error = "Gagal memperbarui  " . $update->error;
        }
        $update->close();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Edit Pengumuman</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <h2>✏️ Edit Pengumuman</h2>

    <?php if ($error): ?>
        <p style="color: red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="post">
        <label>Judul Pengumuman <span style="color: red;">*</span>:</label><br>
        <input type="text" name="judul" value="<?= htmlspecialchars($data['judul']) ?>" required><br><br>

        <label>Isi Pengumuman <span style="color: red;">*</span>:</label><br>
        <textarea name="isi" rows="6" cols="50" required><?= htmlspecialchars($data['isi']) ?></textarea><br><br>

        <label>Tanggal <span style="color: red;">*</span>:</label><br>
        <input type="date" name="tanggal" value="<?= htmlspecialchars($data['tanggal']) ?>" required><br><br>

        <button type="submit" name="update">Perbarui</button>
        <a href="index.php">Batal</a>
    </form>
 <script src="../assets/js/script.js"></script>   
</body>
</html>