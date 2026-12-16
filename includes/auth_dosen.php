<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/koneksi.php';

$roleId = (int) ($_SESSION['id_role'] ?? 0);
if (!isset($_SESSION['id_user']) || !in_array($roleId, [4, 5], true)) {
    header('Location: ../login.php');
    exit;
}

$id_user_dosen = (int) $_SESSION['id_user'];
$nip_dosen = isset($_SESSION['username']) && is_string($_SESSION['username']) ? trim($_SESSION['username']) : '';

if ($nip_dosen === '') {
    header('Location: ../login.php');
    exit;
}

$rowDosen = null;
$stmtDosen = $conn->prepare("
    SELECT nip_dosen, nidn, nama_dosen, gelar
    FROM dosen
    WHERE nip_dosen = ?
    LIMIT 1
");
if ($stmtDosen) {
    $stmtDosen->bind_param("s", $nip_dosen);
    $stmtDosen->execute();
    $resDosen = $stmtDosen->get_result();
    if ($resDosen instanceof mysqli_result) {
        $rowDosen = $resDosen->fetch_assoc();
    }
    $stmtDosen->close();
}

$id_prodi_dosen = 0;
$nama_prodi_dosen = '';
$kode_prodi_dosen = '';

$stmtProdiDosen = $conn->prepare("
    SELECT rjd.id_prodi, p.nama_prodi, p.kode_prodi
    FROM riwayat_jabatan_dosen rjd
    LEFT JOIN program_studi p ON rjd.id_prodi = p.id_prodi
    WHERE rjd.nip_dosen = ?
    ORDER BY rjd.id_riwayat_jabatan DESC
    LIMIT 1
");
if ($stmtProdiDosen) {
    $stmtProdiDosen->bind_param("s", $nip_dosen);
    $stmtProdiDosen->execute();
    $resProdiDosen = $stmtProdiDosen->get_result();
    if ($resProdiDosen instanceof mysqli_result && ($rProd = $resProdiDosen->fetch_assoc())) {
        $id_prodi_dosen   = (int) ($rProd['id_prodi'] ?? 0);
        $nama_prodi_dosen = (string) ($rProd['nama_prodi'] ?? '');
        $kode_prodi_dosen = (string) ($rProd['kode_prodi'] ?? '');
    }
    $stmtProdiDosen->close();
}

$labelPeranDosen = ($roleId === 4)
    ? 'Dosen Pembimbing'
    : 'Dosen Pengampu MK / Pembimbing Kegiatan';

$dosen = [
    'id_user'     => $id_user_dosen,
    'id_role'     => $roleId,
    'peran_label' => $labelPeranDosen,
    'nip_dosen'   => $nip_dosen,
    'nidn'        => $rowDosen['nidn'] ?? '',
    'nama_dosen'  => $rowDosen['nama_dosen'] ?? 'Dosen',
    'gelar'       => $rowDosen['gelar'] ?? '',
    'id_prodi'    => $id_prodi_dosen,
    'nama_prodi'  => $nama_prodi_dosen,
    'kode_prodi'  => $kode_prodi_dosen,
];

// Hitung pengajuan mahasiswa yang terkait dengan dosen ini saja
$wait_dosen_count = 0;
$stmtWaitDosen = $conn->prepare("
    SELECT COUNT(DISTINCT ps.id_pengajuan) AS total
    FROM pengajuan_dosen_terkait pdt
    JOIN pengajuan_surat ps ON pdt.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    WHERE pdt.nip_dosen = ?
      AND ps.id_status_terkini IN (2, 4)
");
if ($stmtWaitDosen) {
    $stmtWaitDosen->bind_param("s", $nip_dosen);
    $stmtWaitDosen->execute();
    $resWaitDosen = $stmtWaitDosen->get_result();
    if ($resWaitDosen instanceof mysqli_result && ($rWait = $resWaitDosen->fetch_assoc())) {
        $wait_dosen_count = (int) $rWait['total'];
    }
    $stmtWaitDosen->close();
}