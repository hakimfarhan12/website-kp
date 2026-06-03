<?php
// File: includes/header.php
session_start();

// Cek autentikasi
if (!isset($_SESSION['user'])) {
    header("Location: ../login.php");
    exit;
}

// Include config jika belum
if (!isset($conn) && file_exists(__DIR__ . '/../config.php')) {
    include __DIR__ . '/../config.php';
}

// Sanitasi output
$username = htmlspecialchars($_SESSION['user'] ?? 'Pengguna');
$user_role = htmlspecialchars($_SESSION['role'] ?? '-');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= isset($page_title) ? $page_title . ' - ' : '' ?>SIAKAD SMP</title>
    
    <!-- CSS -->
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/sidebars.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    
    <!-- Chart.js -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>
<body>