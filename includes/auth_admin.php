<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/koneksi.php';

if (!function_exists('tgl_indo')) {
    function tgl_indo(?string $tanggal): string
    {
        if (empty($tanggal)) {
            return '-';
        }
        $ts = strtotime($tanggal);
        if ($ts === false) {
            return (string) $tanggal;
        }
        $bulan = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];
        $bln = (int) date('n', $ts);
        return date('d', $ts) . ' ' . ($bulan[$bln] ?? date('M', $ts)) . ' ' . date('Y', $ts);
    }
}

if (!function_exists('waktu_indo')) {
    function waktu_indo(?string $tanggalWaktu): string
    {
        if (empty($tanggalWaktu)) {
            return '-';
        }
        $ts = strtotime($tanggalWaktu);
        if ($ts === false) {
            return (string) $tanggalWaktu;
        }
        return tgl_indo($tanggalWaktu) . ' ' . date('H:i', $ts) . ' WIB';
    }
}

// Cek sesi login Admin / Staf Prodi (id_role = 2)
if (!isset($_SESSION['id_user']) || (int) ($_SESSION['id_role'] ?? 0) !== 2) {
    header("Location: ../login.php");
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nip     = trim((string) ($_SESSION['username'] ?? ''));

// Ambil profil staf administrasi & prodi (jika terikat prodi tertentu)
$staf = null;
$stmtStaf = $conn->prepare("
    SELECT s.*, p.nama_prodi, p.kode_prodi
    FROM staf_administrasi s
    LEFT JOIN program_studi p ON s.id_prodi = p.id_prodi
    WHERE s.nip_staf = ?
    LIMIT 1
");
if ($stmtStaf) {
    $stmtStaf->bind_param("s", $nip);
    $stmtStaf->execute();
    $resStaf = $stmtStaf->get_result();
    $staf = $resStaf ? $resStaf->fetch_assoc() : null;
    $stmtStaf->close();
}

$idProdiStaf = isset($staf['id_prodi']) && (int) $staf['id_prodi'] > 0
    ? (int) $staf['id_prodi']
    : null;

// Hitung jumlah antrian verifikasi (status 1 = Diajukan, 2 = Diverifikasi, 3 = Perlu Revisi)
$antrian_count = 0;
if ($idProdiStaf !== null) {
    $stmtBadge = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM pengajuan_surat ps
        JOIN mahasiswa m ON ps.nim = m.nim
        WHERE ps.id_status_terkini IN (1, 2, 3)
          AND m.id_prodi = ?
    ");
    if ($stmtBadge) {
        $stmtBadge->bind_param("i", $idProdiStaf);
        $stmtBadge->execute();
        $resBadge = $stmtBadge->get_result();
        if ($rowBadge = $resBadge ? $resBadge->fetch_assoc() : null) {
            $antrian_count = (int) ($rowBadge['total'] ?? 0);
        }
        $stmtBadge->close();
    }
} else {
    $stmtBadge = $conn->prepare("
        SELECT COUNT(*) AS total
        FROM pengajuan_surat
        WHERE id_status_terkini IN (1, 2, 3)
    ");
    if ($stmtBadge) {
        $stmtBadge->execute();
        $resBadge = $stmtBadge->get_result();
        if ($rowBadge = $resBadge ? $resBadge->fetch_assoc() : null) {
            $antrian_count = (int) ($rowBadge['total'] ?? 0);
        }
        $stmtBadge->close();
    }
}