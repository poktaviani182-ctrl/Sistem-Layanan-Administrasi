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

/**
 * Menyatukan cakupan filter program studi untuk halaman Admin / TU.
 * - Jika staf memiliki id_prodi tertentu, bawaan awalnya diarahkan ke prodinya,
 *   namun tetap bisa memilih "Semua Program Studi" atau prodi lain bila diizinkan.
 * - Jika staf adalah Admin TU (id_prodi NULL), bawaan awalnya "Semua Program Studi"
 *   dan tetap bisa memilih prodi tertentu.
 */
if (!function_exists('admin_resolve_prodi_scope')) {
    function admin_resolve_prodi_scope(mysqli $conn, ?int $idProdiStaf, bool $allowAllOption = true, ?string $defaultMode = null): array
    {
        $daftarProdi = [];
        $stmtProdi = $conn->prepare("
            SELECT p.id_prodi, p.kode_prodi, p.nama_prodi, j.kode_jenjang
            FROM program_studi p
            LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
            ORDER BY p.id_prodi ASC
        ");
        if ($stmtProdi) {
            $stmtProdi->execute();
            $resProdi = $stmtProdi->get_result();
            if ($resProdi instanceof mysqli_result) {
                while ($row = $resProdi->fetch_assoc()) {
                    $daftarProdi[] = $row;
                }
            }
            $stmtProdi->close();
        }

        $validIds = [];
        foreach ($daftarProdi as $dp) {
            $validIds[(int) $dp['id_prodi']] = $dp;
        }

        if ($defaultMode === 'all' || ($defaultMode === null && ($idProdiStaf === null || $idProdiStaf <= 0))) {
            $defaultVal = $allowAllOption ? 'all' : (string) (array_key_first($validIds) ?? 1);
        } else {
            $defaultVal = ($idProdiStaf !== null && isset($validIds[$idProdiStaf]))
                ? (string) $idProdiStaf
                : ($allowAllOption ? 'all' : (string) (array_key_first($validIds) ?? 1));
        }

        $rawParam = $_GET['id_prodi'] ?? $defaultVal;

        if ($allowAllOption && $rawParam === 'all') {
            return [
                'selected_value' => 'all',
                'id_prodi_query' => null,
                'label_scope'    => 'Semua Program Studi',
                'daftar_prodi'   => $daftarProdi,
            ];
        }

        if (ctype_digit((string) $rawParam) && isset($validIds[(int) $rawParam])) {
            $pid = (int) $rawParam;
            $dp  = $validIds[$pid];
            return [
                'selected_value' => (string) $pid,
                'id_prodi_query' => $pid,
                'label_scope'    => trim(($dp['kode_prodi'] ?? '') . ' - ' . ($dp['nama_prodi'] ?? '')),
                'daftar_prodi'   => $daftarProdi,
            ];
        }

        if ($allowAllOption) {
            return [
                'selected_value' => 'all',
                'id_prodi_query' => null,
                'label_scope'    => 'Semua Program Studi',
                'daftar_prodi'   => $daftarProdi,
            ];
        }

        $fallbackId = (int) (array_key_first($validIds) ?? 0);
        $fallbackDp = $validIds[$fallbackId] ?? null;
        return [
            'selected_value' => (string) $fallbackId,
            'id_prodi_query' => $fallbackId > 0 ? $fallbackId : null,
            'label_scope'    => $fallbackDp ? trim(($fallbackDp['kode_prodi'] ?? '') . ' - ' . ($fallbackDp['nama_prodi'] ?? '')) : 'Program Studi',
            'daftar_prodi'   => $daftarProdi,
        ];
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
    $staf = ($resStaf instanceof mysqli_result) ? $resStaf->fetch_assoc() : null;
    $stmtStaf->close();
}

$idProdiStaf = isset($staf['id_prodi']) && (int) $staf['id_prodi'] > 0
    ? (int) $staf['id_prodi']
    : null;

$jabatanStafTampil = trim((string) ($staf['jabatan'] ?? ''));
if ($jabatanStafTampil === '') {
    $jabatanStafTampil = $idProdiStaf !== null
        ? 'Admin Prodi ' . (string) ($staf['kode_prodi'] ?? '')
        : 'Admin TU';
} elseif ($idProdiStaf !== null && !empty($staf['kode_prodi']) && stripos($jabatanStafTampil, (string) $staf['kode_prodi']) === false && stripos($jabatanStafTampil, 'TU') === false) {
    $jabatanStafTampil .= ' ' . (string) $staf['kode_prodi'];
}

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
        if ($resBadge instanceof mysqli_result && ($rowBadge = $resBadge->fetch_assoc())) {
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
        if ($resBadge instanceof mysqli_result && ($rowBadge = $resBadge->fetch_assoc())) {
            $antrian_count = (int) ($rowBadge['total'] ?? 0);
        }
        $stmtBadge->close();
    }
}