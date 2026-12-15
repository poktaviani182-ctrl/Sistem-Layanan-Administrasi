<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/koneksi.php';

if (!isset($_SESSION['id_user']) || (int) ($_SESSION['id_role'] ?? 0) !== 3) {
    header('Location: ../login.php');
    exit;
}

$id_user = (int) $_SESSION['id_user'];
$nip = isset($_SESSION['username']) && is_string($_SESSION['username']) ? trim($_SESSION['username']) : '';

if ($nip === '') {
    header('Location: ../login.php');
    exit;
}

$dosen = null;
$stmtDosen = $conn->prepare("SELECT nip_dosen, nidn, nama_dosen, gelar FROM dosen WHERE nip_dosen = ? LIMIT 1");
if ($stmtDosen) {
    $stmtDosen->bind_param("s", $nip);
    $stmtDosen->execute();
    $resDosen = $stmtDosen->get_result();
    if ($resDosen instanceof mysqli_result) {
        $dosen = $resDosen->fetch_assoc();
    }
    $stmtDosen->close();
}

$id_prodi_kaprodi = 0;
$stmtJabatan = $conn->prepare("
    SELECT id_prodi
    FROM riwayat_jabatan_dosen
    WHERE nip_dosen = ? AND id_jabatan = 1 AND status_aktif = 1
    ORDER BY id_riwayat_jabatan DESC
    LIMIT 1
");
if ($stmtJabatan) {
    $stmtJabatan->bind_param("s", $nip);
    $stmtJabatan->execute();
    $resJabatan = $stmtJabatan->get_result();
    if ($resJabatan instanceof mysqli_result && ($rowJab = $resJabatan->fetch_assoc())) {
        $id_prodi_kaprodi = (int) $rowJab['id_prodi'];
    }
    $stmtJabatan->close();
}

if ($id_prodi_kaprodi <= 0) {
    $map_prodi = [
        '197602142003121001' => 1,
        '197811302005012002' => 2,
        '197304192000031003' => 3,
    ];
    $id_prodi_kaprodi = $map_prodi[$nip] ?? 1;
}

$prodi = null;
$stmtProdi = $conn->prepare("
    SELECT p.*, j.kode_jenjang
    FROM program_studi p
    LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
    WHERE p.id_prodi = ?
    LIMIT 1
");
if ($stmtProdi) {
    $stmtProdi->bind_param("i", $id_prodi_kaprodi);
    $stmtProdi->execute();
    $resProdi = $stmtProdi->get_result();
    if ($resProdi instanceof mysqli_result) {
        $prodi = $resProdi->fetch_assoc();
    }
    $stmtProdi->close();
}

$kaprodi = [
    'id_user'      => $id_user,
    'nip'          => $nip,
    'nama_dosen'   => $dosen['nama_dosen'] ?? 'Ketua Program Studi',
    'gelar'        => $dosen['gelar'] ?? '',
    'id_prodi'     => $id_prodi_kaprodi,
    'nama_prodi'   => $prodi['nama_prodi'] ?? 'Pendidikan Ilmu Komputer',
    'kode_prodi'   => $prodi['kode_prodi'] ?? 'CSE',
    'kode_jenjang' => $prodi['kode_jenjang'] ?? 'S1',
];

$wait_count = 0;
$stmtWait = $conn->prepare("
    SELECT COUNT(*) AS total
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    WHERE m.id_prodi = ? AND ps.id_status_terkini = 5
");
if ($stmtWait) {
    $stmtWait->bind_param("i", $id_prodi_kaprodi);
    $stmtWait->execute();
    $resWait = $stmtWait->get_result();
    if ($resWait instanceof mysqli_result && ($rowWait = $resWait->fetch_assoc())) {
        $wait_count = (int) $rowWait['total'];
    }
    $stmtWait->close();
}