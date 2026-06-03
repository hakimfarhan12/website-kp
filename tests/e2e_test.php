<?php
// Simple E2E test for account creation and first-login flow
chdir(__DIR__ . '/..');
include 'config.php';

echo "Starting E2E test...\n";

// Ensure there's a kelas
$kelas = $conn->query("SELECT id_kelas FROM kelas LIMIT 1")->fetch_assoc();
if (!$kelas) {
    $conn->query("INSERT INTO kelas (nama_kelas) VALUES ('Kelas Test')");
    $kelas_id = $conn->insert_id;
    echo "Created test kelas id $kelas_id\n";
} else {
    $kelas_id = $kelas['id_kelas'];
    echo "Using existing kelas id $kelas_id\n";
}

// Create test siswa
$nisn = 'TEST' . bin2hex(random_bytes(3));
$nama = 'Test Siswa e2e';
$stmt = $conn->prepare("INSERT INTO siswa (nisn, nama, jenis_kelamin, id_kelas, alamat) VALUES (?, ?, 'L', ?, 'Alamat test')");
$stmt->bind_param('ssi', $nisn, $nama, $kelas_id);
$stmt->execute();
$siswa_id = $stmt->insert_id;
$stmt->close();
echo "Inserted siswa id $siswa_id (nisn $nisn)\n";

// Create users account with must_change_password=1
$username = 'e2e_siswa_' . rand(1000,9999);
$plain = 'TempPass123!';
$hash = password_hash($plain, PASSWORD_DEFAULT);
$ins = $conn->prepare("INSERT INTO users (username, password, role, id_siswa, must_change_password, created_at) VALUES (?, ?, 'siswa', ?, 1, NOW())");
$ins->bind_param('ssi', $username, $hash, $siswa_id);
$ins->execute();
$user_id = $ins->insert_id;
$ins->close();

// Link siswa.id_user if column exists
$cols = $conn->query("SHOW COLUMNS FROM siswa LIKE 'id_user'")->num_rows;
if ($cols) {
    $upd = $conn->prepare("UPDATE siswa SET id_user = ? WHERE id_siswa = ?");
    $upd->bind_param('ii', $user_id, $siswa_id);
    $upd->execute();
    $upd->close();
    echo "Linked siswa.id_user -> $user_id\n";
}

echo "Created user $username with temp password $plain and must_change_password=1\n";

// Simulate login: verify password and must_change_password
$stmt = $conn->prepare("SELECT id, username, password, must_change_password FROM users WHERE username = ?");
$stmt->bind_param('s', $username);
$stmt->execute();
$u = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$u) {
    echo "User not found after insert!\n";
    exit(1);
}

if (!password_verify($plain, $u['password'])) {
    echo "Password verify failed!\n";
    exit(1);
}

if ($u['must_change_password'] == 1) {
    echo "Login would redirect to force_change_password.php (expected)\n";
} else {
    echo "must_change_password flag not set!\n";
    exit(1);
}

// Simulate force_change_password: change username & password
$new_username = $username . '_new';
$new_pass = 'NewPass456!';
$new_hash = password_hash($new_pass, PASSWORD_DEFAULT);
$upd = $conn->prepare("UPDATE users SET username = ?, password = ?, must_change_password = 0 WHERE id = ?");
$upd->bind_param('ssi', $new_username, $new_hash, $user_id);
if ($upd->execute()) {
    echo "force_change_password simulated: username -> $new_username\n";
} else {
    echo "Failed to update during force_change_password: " . $upd->error . "\n";
    exit(1);
}
$upd->close();

// Re-check login
$stmt = $conn->prepare("SELECT id, username, password, must_change_password FROM users WHERE username = ?");
$stmt->bind_param('s', $new_username);
$stmt->execute();
$u2 = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$u2) { echo "Updated user not found!\n"; exit(1); }
if (!password_verify($new_pass, $u2['password'])) { echo "New password verify failed!\n"; exit(1); }
if ($u2['must_change_password'] != 0) { echo "Flag not cleared!\n"; exit(1); }

echo "E2E test passed: login redirect and force-change flow OK\n";

// Cleanup: remove created user and siswa
$conn->query("DELETE FROM users WHERE id = $user_id");
$conn->query("DELETE FROM siswa WHERE id_siswa = $siswa_id");
echo "Cleaned up test records\n";

echo "Done.\n";

?>
