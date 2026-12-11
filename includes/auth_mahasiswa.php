<?php
require_once __DIR__ . '/../config/koneksi.php';

// Cek sesi login Mahasiswa (id_role = 1)
if (!isset($_SESSION['id_user']) || ($_SESSION['id_role'] ?? 0) != 1) {
    header("Location: ../login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$nim     = mysqli_real_escape_string($conn, $_SESSION['username']);

// Ambil profil mahasiswa & prodi
$q_mhs = mysqli_query($conn, "
    SELECT m.*, p.nama_prodi, p.kode_prodi, j.kode_jenjang 
    FROM mahasiswa m
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
    WHERE m.nim = '$nim'
");
$mhs = mysqli_fetch_assoc($q_mhs);

// Hitung notifikasi belum dibaca untuk badge merah di sidebar
$q_unread = mysqli_query($conn, "SELECT COUNT(*) AS total FROM notifikasi WHERE id_user = $id_user AND is_read = 0");
$unread_count = (int)mysqli_fetch_assoc($q_unread)['total'];