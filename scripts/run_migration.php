<?php
// Run DB migrations (single migration for must_change_password)
chdir(__DIR__ . '/..');
include 'config.php';

$sql = "ALTER TABLE `users` ADD COLUMN `must_change_password` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`;";
if ($conn->query($sql) === TRUE) {
    echo "Migration applied: must_change_password added\n";
} else {
    echo "Migration failed: " . $conn->error . "\n";
}

?>
