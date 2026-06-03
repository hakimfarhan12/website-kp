<?php
session_start();
if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Anda tidak memiliki izin untuk mengakses halaman ini.");
}

include '../config.php';
include '../includes/log_activity.php'; // ✅ TAMBAHKAN INI

// Validasi ID
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID tidak valid.");
}
$id = (int)$_GET['id'];

// Ambil data guru (hanya kolom yang ada)
$stmt = $conn->prepare("SELECT id_guru, nip, nama, alamat, no_hp FROM guru WHERE id_guru = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Data guru tidak ditemukan.");
}
$data = $result->fetch_assoc();
$stmt->close();

$error = '';

// Proses update
if (isset($_POST['update'])) {
    $nip = trim($_POST['nip']);
    $nama = trim($_POST['nama']);
    $alamat = trim($_POST['alamat']);
    $no_hp = trim($_POST['no_hp']);

    if (empty($nip) || empty($nama)) {
        $error = "NIP dan Nama wajib diisi.";
    } else {
        // Cek NIP duplikat (kecuali untuk diri sendiri)
        $check = $conn->prepare("SELECT id_guru FROM guru WHERE nip = ? AND id_guru != ?");
        $check->bind_param("si", $nip, $id);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $error = "NIP sudah digunakan oleh guru lain.";
        } else {
            $update = $conn->prepare("UPDATE guru SET nip = ?, nama = ?, alamat = ?, no_hp = ? WHERE id_guru = ?");
            $update->bind_param("ssssi", $nip, $nama, $alamat, $no_hp, $id);
            if ($update->execute()) {
                // ✅ TAMBAHKAN LOG ACTIVITY DI SINI
                logActivity(
                    $_SESSION['id'],
                    $_SESSION['user'],
                    $_SESSION['role'],
                    "Mengedit data guru: {$nama} (NIP: {$nip})",
                    'guru'
                );
                
                header("Location: index.php?updated=1");
                exit();
            } else {
                $error = "Gagal memperbarui  " . $update->error;
            }
            $update->close();
        }
        $check->close();
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Edit Guru</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <h2>✏️ Edit Data Guru</h2>

    <?php if ($error): ?>
        <p style="color: red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="post">
        <label>NIP:</label><br>
        <input type="text" name="nip" value="<?= htmlspecialchars($data['nip']) ?>" required><br><br>

        <label>Nama:</label><br>
        <input type="text" name="nama" value="<?= htmlspecialchars($data['nama']) ?>" required><br><br>

        <label>Alamat:</label><br>
        <textarea name="alamat" rows="4" cols="50"><?= htmlspecialchars($data['alamat']) ?></textarea><br><br>

        <label>No HP:</label><br>
        <input type="text" name="no_hp" value="<?= htmlspecialchars($data['no_hp']) ?>"><br><br>

        <button type="submit" name="update">Perbarui</button>
        <a href="index.php">Batal</a>
    </form>

    <p style="margin-top: 20px; font-size: 0.9em; color: #666;">
      ℹ️ Untuk mengelola <strong>mata pelajaran yang diampu</strong>, silakan edit data di menu <a href="../mapel/">Data Mapel</a>.
    </p>
 
    <script src="../assets/js/script.js"></script>   
</body>
</html>