<?php
require_once __DIR__ . '/../config/koneksi.php';

// Cek sesi login Admin / Staf Prodi (id_role = 2)
if (!isset($_SESSION['id_user']) || ($_SESSION['id_role'] ?? 0) != 2) {
    header("Location: ../login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$nip     = mysqli_real_escape_string($conn, $_SESSION['username']);

// Ambil profil staf admin & prodi (jika terikat prodi tertentu)
$q_staf = mysqli_query($conn, "
    SELECT s.*, p.nama_prodi, p.kode_prodi
    FROM staf_admin s
    LEFT JOIN program_studi p ON s.id_prodi = p.id_prodi
    WHERE s.nip = '$nip'
    LIMIT 1
");
$staf = mysqli_fetch_assoc($q_staf);

// Hitung jumlah antrian verifikasi (status 1 = Diajukan, 2 = Diverifikasi, 3 = Perlu Revisi)
$q_badge = mysqli_query($conn, "SELECT COUNT(*) AS total FROM pengajuan_surat WHERE id_status_terkini IN (1, 2, 3)");
$antrian_count = (int)mysqli_fetch_assoc($q_badge)['total'];