<?php
session_start();

if (!isset($_SESSION['user']) || $_SESSION['role'] !== 'admin') {
    die("Anda tidak memiliki izin untuk mengakses halaman ini.");
}

include '../config.php';
include '../includes/log_activity.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    die("ID kelas tidak valid.");
}
$id = (int)$_GET['id'];

// Ambil data kelas
$stmt = $conn->prepare("SELECT id_kelas, nama_kelas, id_guru FROM kelas WHERE id_kelas = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Data kelas tidak ditemukan.");
}
$data = $result->fetch_assoc();
$stmt->close();

// Ambil daftar guru
$guru_list = $conn->query("SELECT id_guru, nama FROM guru ORDER BY nama");

$error = '';

if (isset($_POST['update'])) {
    $nama_kelas = trim($_POST['nama_kelas']);
    $id_guru = !empty($_POST['id_guru']) ? (int)$_POST['id_guru'] : null;

    if (empty($nama_kelas)) {
        $error = "Nama kelas wajib diisi.";
    } elseif (empty($id_guru)) {
        $error = "Wali kelas wajib dipilih.";
    } else {
        $update = $conn->prepare("UPDATE kelas SET nama_kelas = ?, id_guru = ? WHERE id_kelas = ?");
        $update->bind_param("sii", $nama_kelas, $id_guru, $id);
        if ($update->execute()) {
            // ✅ Ambil nama wali kelas untuk log activity
            $guru_stmt = $conn->prepare("SELECT nama FROM guru WHERE id_guru = ?");
            $guru_stmt->bind_param("i", $id_guru);
            $guru_stmt->execute();
            $guru_result = $guru_stmt->get_result();
            $guru_nama = $guru_result->num_rows > 0 ? $guru_result->fetch_assoc()['nama'] : "Tidak diketahui";
            $guru_stmt->close();

            // ✅ Catat aktivitas dengan nama wali kelas
            logActivity(
                $_SESSION['id'],
                $_SESSION['user'],
                $_SESSION['role'],
                "Mengedit data kelas: {$nama_kelas} (Wali Kelas: {$guru_nama})",
                'kelas'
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
    <title>Edit Kelas</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
    <h2>✏️ Edit Data Kelas</h2>

    <?php if ($error): ?>
        <p style="color: red;"><?= htmlspecialchars($error) ?></p>
    <?php endif; ?>

    <form method="post">
        <label>Nama Kelas:</label><br>
        <input type="text" name="nama_kelas" value="<?= htmlspecialchars($data['nama_kelas']) ?>" required><br><br>

        <label>Wali Kelas <span style="color: red;">*</span>:</label><br>
        <select name="id_guru" required>
            <option value="">-- Pilih Wali Kelas --</option>
            <?php while ($guru = $guru_list->fetch_assoc()): ?>
                <option value="<?= (int)$guru['id_guru'] ?>" 
                    <?= ($guru['id_guru'] == $data['id_guru']) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($guru['nama']) ?>
                </option>
            <?php endwhile; ?>
        </select><br><br>

        <button type="submit" name="update">Perbarui</button>
        <a href="index.php">Batal</a>
    </form>

    <script src="../assets/js/script.js"></script>   
</body>
</html>