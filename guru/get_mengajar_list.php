<?php
require_once '../config.php';
$id_guru = (int)($_GET['id'] ?? 0);

$query = $conn->query("
    SELECT gm.id_guru_mapel, m.nama_mapel, k.nama_kelas 
    FROM guru_mapel gm
    LEFT JOIN mapel m ON gm.id_mapel = m.id_mapel
    LEFT JOIN kelas k ON gm.id_kelas = k.id_kelas
    WHERE gm.id_guru = $id_guru
    ORDER BY k.nama_kelas, m.nama_mapel
");

if ($query->num_rows > 0) {
    while($row = $query->fetch_assoc()):
?>
    <div class="mengajar-item" style="display:inline-flex; align-items:center; gap:8px; padding:6px 10px; background:#fff; border:1px solid #e0e0e0; border-radius:6px; font-size:12px;">
        <span style="background:#e3f2fd; color:#1976d2; padding:3px 6px; border-radius:4px; font-weight:600;"><?= htmlspecialchars($row['nama_mapel']) ?></span>
        <span style="color:#999;">•</span>
        <span style="background:#fff3e0; color:#f57c00; padding:3px 6px; border-radius:4px; font-weight:600;"><?= htmlspecialchars($row['nama_kelas']) ?></span>
        <a href="?hapus_mengajar=<?= $row['id_guru_mapel'] ?>&id_guru=<?= $id_guru ?>" 
           style="color:#dc3545; margin-left:4px; text-decoration:none; font-weight:bold;" 
           onclick="return confirm('Hapus kombinasi ini?')">&times;</a>
    </div>
<?php
    endwhile;
} else {
    echo '<div style="width:100%; text-align:center; color:#999; padding:20px; font-style:italic;">Belum ada data mengajar.</div>';
}
?>