<?php
session_start();

// Cek autentikasi
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit();
}

// Hanya admin yang boleh edit
if ($_SESSION['role'] !== 'admin') {
    die("Anda tidak memiliki izin untuk mengakses halaman ini.");
}

include '../config.php';
include '../includes/log_activity.php';

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID mapel tidak valid.");
}
$id = (int)$_GET['id'];

$stmt = $conn->prepare("SELECT id_mapel, nama_mapel FROM mapel WHERE id_mapel = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Data mapel tidak ditemukan.");
}
$data = $result->fetch_assoc();
$stmt->close();

$error = '';

// Proses update
if (isset($_POST['update'])) {
    $nama_mapel = trim($_POST['nama_mapel']);

    if (empty($nama_mapel)) {
        $error = "Nama mata pelajaran wajib diisi.";
    } else {
        $check = $conn->prepare("SELECT id_mapel FROM mapel WHERE nama_mapel = ? AND id_mapel != ?");
        $check->bind_param("si", $nama_mapel, $id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "Nama mata pelajaran sudah digunakan oleh data lain.";
        }
        $check->close();

        if (empty($error)) {
            $nama_lama = $data['nama_mapel'];
            $update = $conn->prepare("UPDATE mapel SET nama_mapel = ? WHERE id_mapel = ?");
            $update->bind_param("si", $nama_mapel, $id);
            if ($update->execute()) {
                logActivity($_SESSION['id'], "Mengedit mata pelajaran: {$nama_lama} → {$nama_mapel}", 'mapel');
                header("Location: index.php?updated=1");
                exit();
            } else {
                $error = "Gagal memperbarui: " . $update->error;
            }
            $update->close();
        }
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Edit Mata Pelajaran</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <h2>✏️ Edit Mata Pelajaran</h2>

    <?php if ($error): ?>
        <p style="color: red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="post">
        <label>Nama Mata Pelajaran <span style="color: red;">*</span>:</label><br>
        <input type="text" name="nama_mapel" value="<?= htmlspecialchars($data['nama_mapel']) ?>" required><br><br>


        <button type="submit" name="update">Perbarui</button>
        <a href="index.php">Batal</a>
    </form>

 <script src="../assets/js/script.js"></script>   
</body>
</html>