<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/koneksi.php';

// Cek sesi login Mahasiswa (id_role = 1)
if (!isset($_SESSION['id_user']) || (int) ($_SESSION['id_role'] ?? 0) !== 1) {
    header("Location: ../login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$nim     = isset($_SESSION['username']) && is_string($_SESSION['username']) ? trim($_SESSION['username']) : '';

if ($nim === '') {
    header("Location: ../login.php");
    exit;
}

// Ambil profil mahasiswa & prodi
$mhs = null;
$stmtMhs =$conn->prepare("
    SELECT m.*, p.nama_prodi, p.kode_prodi, j.kode_jenjang
    FROM mahasiswa m
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
    WHERE m.nim = ?
    LIMIT 1
");
if ($stmtMhs) {$stmtMhs->bind_param("s", $nim);$stmtMhs->execute();
    $resMhs =$stmtMhs->get_result();
    if ($resMhs instanceof mysqli_result) {
        $mhs =$resMhs->fetch_assoc();
    }
    $stmtMhs->close();
}

// Hitung notifikasi belum dibaca untuk badge merah di sidebar
$unread_count = 0;
$stmtUnread =$conn->prepare("SELECT COUNT(*) AS total FROM notifikasi WHERE id_user = ? AND is_read = 0");
if ($stmtUnread) {$stmtUnread->bind_param("i", $id_user);$stmtUnread->execute();
    $resUnread =$stmtUnread->get_result();
    if ($resUnread instanceof mysqli_result && ($rowUnread = $resUnread->fetch_assoc())) {$unread_count = (int) ($rowUnread['total'] ?? 0); }$stmtUnread->close();
}