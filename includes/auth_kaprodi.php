<?php
require_once __DIR__ . '/../config/koneksi.php';

// Cek sesi login Kaprodi (id_role = 3)
if (!isset($_SESSION['id_user']) || ($_SESSION['id_role'] ?? 0) != 3) {
    header("Location: ../login.php");
    exit;
}

$id_user = (int)$_SESSION['id_user'];
$nip     = mysqli_real_escape_string($conn, $_SESSION['username']);

// Ambil data dosen berdasarkan NIP
$q_dosen = mysqli_query($conn, "SELECT * FROM dosen WHERE nip = '$nip' LIMIT 1");
$dosen   = mysqli_fetch_assoc($q_dosen);

// Petakan NIP Kaprodi ke Program Studi masing-masing
$map_prodi = [
    '197602142003121001' => 1, // CSE - Pendidikan Ilmu Komputer
    '197811302005012002' => 2, // CS  - Ilmu Komputer
    '197304192000031003' => 3  // MCS - Magister Ilmu Komputer
];
$id_prodi_kaprodi = $map_prodi[$nip] ?? 1;

$q_prodi = mysqli_query($conn, "
    SELECT p.*, j.kode_jenjang 
    FROM program_studi p 
    LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang 
    WHERE p.id_prodi = $id_prodi_kaprodi 
    LIMIT 1
");
$prodi = mysqli_fetch_assoc($q_prodi);

$kaprodi = [
    'nip'          => $nip,
    'nama_dosen'   => $dosen['nama_dosen'] ?? 'Ketua Program Studi',
    'id_prodi'     => $id_prodi_kaprodi,
    'nama_prodi'   => $prodi['nama_prodi'] ?? 'Pendidikan Ilmu Komputer',
    'kode_prodi'   => $prodi['kode_prodi'] ?? 'CSE',
    'kode_jenjang' => $prodi['kode_jenjang'] ?? 'S1'
];

// Hitung jumlah surat menunggu persetujuan Kaprodi pada prodi ini (id_status_terkini = 5)
$q_wait = mysqli_query($conn, "
    SELECT COUNT(*) AS total 
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    WHERE m.id_prodi = $id_prodi_kaprodi AND ps.id_status_terkini = 5
");
$wait_count = $q_wait ? (int)mysqli_fetch_assoc($q_wait)['total'] : 0;