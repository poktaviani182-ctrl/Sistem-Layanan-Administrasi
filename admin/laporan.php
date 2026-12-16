<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once '../config/koneksi.php';

$idUserCurrent = (int) ($_SESSION['id_user'] ?? 0);
$idRoleCurrent = (int) ($_SESSION['id_role'] ?? 0);
$usernameCurr  = trim((string) ($_SESSION['username'] ?? ''));

$isKaprodi    = ($idRoleCurrent === 3);
$idProdiKunci = null;
$idProdiStaf  = null;
$labelScope   = 'Semua Program Studi';

if ($isKaprodi) {
    if (file_exists('../includes/auth_kaprodi.php')) {
        require_once '../includes/auth_kaprodi.php';
        $idUserCurrent = (int) ($id_user ?? $idUserCurrent);
        $usernameCurr  = trim((string) ($nip ?? $usernameCurr));
        if (isset($id_prodi_kaprodi) && (int) $id_prodi_kaprodi > 0) {
            $idProdiKunci = (int) $id_prodi_kaprodi;
        }
    }

    if ($idProdiKunci === null && $usernameCurr !== '') {
        $stmtKp = $conn->prepare("
            SELECT rj.id_prodi, p.kode_prodi, p.nama_prodi
            FROM riwayat_jabatan_dosen rj
            JOIN program_studi p ON rj.id_prodi = p.id_prodi
            WHERE rj.nip_dosen = ? AND rj.id_jabatan = 1 AND rj.status_aktif = 1
            ORDER BY rj.id_riwayat_jabatan DESC
            LIMIT 1
        ");
        if ($stmtKp) {
            $stmtKp->bind_param("s", $usernameCurr);
            $stmtKp->execute();
            $resKp = $stmtKp->get_result();
            if ($resKp instanceof mysqli_result && ($rowKp = $resKp->fetch_assoc())) {
                $idProdiKunci = (int) ($rowKp['id_prodi'] ?? 0);
                if ($idProdiKunci > 0) {
                    $labelScope = 'Prodi ' . trim(($rowKp['kode_prodi'] ?? '') . ' - ' . ($rowKp['nama_prodi'] ?? ''));
                }
            }
            $stmtKp->close();
        }
    }

    if ($idProdiKunci === null || $idProdiKunci <= 0) {
        header("Location: ../login.php");
        exit;
    }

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
            return date('d', $ts) . ' ' . ($bulan[(int) date('n', $ts)] ?? date('M', $ts)) . ' ' . date('Y', $ts);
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
} else {
    require_once '../includes/auth_admin.php';
    $idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;
}

$errorMsg = '';

$daftarProdi = [];
$stmtListProdi = $conn->prepare("
    SELECT p.id_prodi, p.kode_prodi, p.nama_prodi, j.kode_jenjang
    FROM program_studi p
    LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
    ORDER BY p.id_prodi ASC
");
if ($stmtListProdi) {
    $stmtListProdi->execute();
    $resListProdi = $stmtListProdi->get_result();
    if ($resListProdi instanceof mysqli_result) {
        while ($rp = $resListProdi->fetch_assoc()) {
            $daftarProdi[] = $rp;
        }
    }
    $stmtListProdi->close();
}

$selectedProdiFilter = 'all';
$idProdiFilter       = null;

if ($isKaprodi) {
    $idProdiFilter       = $idProdiKunci;
    $selectedProdiFilter = (string) $idProdiKunci;
    foreach ($daftarProdi as $dp) {
        if ((int) $dp['id_prodi'] === $idProdiKunci) {
            $labelScope = 'Prodi ' . $dp['kode_prodi'] . ' - ' . $dp['nama_prodi'];
            break;
        }
    }
} else {
    // Disatukan untuk Admin TU maupun Admin Prodi: default 'all' (semua prodi), bisa pilih prodi tertentu
    $defaultVal   = 'all';
    $rawProdiParam = $_GET['id_prodi'] ?? $defaultVal;

    if ($rawProdiParam !== 'all' && $rawProdiParam !== '' && ctype_digit((string) $rawProdiParam)) {
        $candidateProdi = (int) $rawProdiParam;
        foreach ($daftarProdi as $dp) {
            if ((int) $dp['id_prodi'] === $candidateProdi) {
                $idProdiFilter       = $candidateProdi;
                $selectedProdiFilter = (string) $candidateProdi;
                $labelScope          = 'Prodi ' . $dp['kode_prodi'] . ' - ' . $dp['nama_prodi'];
                break;
            }
        }
    }
}

$bulanFilter = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulanFilter)) {
    $bulanFilter = date('Y-m');
}

$awalBulan  = $bulanFilter . '-01 00:00:00';
$akhirBulan = date('Y-m-t 23:59:59', strtotime($bulanFilter . '-01'));

function laporan_table_exists(mysqli $conn, string $table): bool
{
    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res instanceof mysqli_result) && $res->num_rows > 0;
    $stmt->close();
    return $exists;
}

$totalPengajuan = 0;
$totalSelesai   = 0;
$totalProses    = 0;
$totalRevisi    = 0;

$sqlKpi = "
    SELECT
        COUNT(*) AS total_pengajuan,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END), 0) AS total_selesai,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini IN (1, 2, 4, 5, 6) THEN 1 ELSE 0 END), 0) AS total_proses,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini = 3 THEN 1 ELSE 0 END), 0) AS total_revisi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    WHERE ps.tanggal_ajuan BETWEEN ? AND ?
";
if ($idProdiFilter !== null) {
    $sqlKpi .= " AND m.id_prodi = ?";
}

$stmtKpi = $conn->prepare($sqlKpi);
if ($stmtKpi) {
    if ($idProdiFilter !== null) {
        $stmtKpi->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiFilter);
    } else {
        $stmtKpi->bind_param("ss", $awalBulan, $akhirBulan);
    }
    if ($stmtKpi->execute()) {
        $resKpi = $stmtKpi->get_result();
        if ($resKpi instanceof mysqli_result && ($rowKpi = $resKpi->fetch_assoc())) {
            $totalPengajuan = (int) ($rowKpi['total_pengajuan'] ?? 0);
            $totalSelesai   = (int) ($rowKpi['total_selesai'] ?? 0);
            $totalProses    = (int) ($rowKpi['total_proses'] ?? 0);
            $totalRevisi    = (int) ($rowKpi['total_revisi'] ?? 0);
        }
    } else {
        error_log("Gagal query KPI laporan: " . $stmtKpi->error);
        $errorMsg = "Gagal memuat ringkasan laporan.";
    }
    $stmtKpi->close();
}

$surveiSummary = [
    'jumlah_responden' => 0,
    'rata_kecepatan'   => null,
    'rata_kemudahan'   => null,
    'rata_kejelasan'   => null,
    'rata_keramahan'   => null,
    'rata_ketepatan'   => null,
    'rata_keseluruhan' => null,
    'rata_gabungan'    => null,
];
$daftarKomentarSurvei = [];
$hasSurveiTable = laporan_table_exists($conn, 'survei_kepuasan_layanan');

if ($hasSurveiTable) {
    $sqlSurvei = "
        SELECT
            COUNT(*) AS jumlah_responden,
            ROUND(AVG(sk.skor_kecepatan), 2) AS rata_kecepatan,
            ROUND(AVG(sk.skor_kemudahan), 2) AS rata_kemudahan,
            ROUND(AVG(sk.skor_kejelasan), 2) AS rata_kejelasan,
            ROUND(AVG(sk.skor_keramahan), 2) AS rata_keramahan,
            ROUND(AVG(sk.skor_ketepatan), 2) AS rata_ketepatan,
            ROUND(AVG(sk.skor_keseluruhan), 2) AS rata_keseluruhan,
            ROUND(AVG(sk.rata_rata_skor), 2) AS rata_gabungan
        FROM survei_kepuasan_layanan sk
        WHERE sk.created_at BETWEEN ? AND ?
    ";
    if ($idProdiFilter !== null) {
        $sqlSurvei .= " AND sk.id_prodi = ?";
    }
    $stmtSurvei = $conn->prepare($sqlSurvei);
    if ($stmtSurvei) {
        if ($idProdiFilter !== null) {
            $stmtSurvei->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiFilter);
        } else {
            $stmtSurvei->bind_param("ss", $awalBulan, $akhirBulan);
        }
        if ($stmtSurvei->execute()) {
            $resSurvei = $stmtSurvei->get_result();
            if ($resSurvei instanceof mysqli_result && ($rowSurvei = $resSurvei->fetch_assoc())) {
                $surveiSummary['jumlah_responden'] = (int) ($rowSurvei['jumlah_responden'] ?? 0);
                $surveiSummary['rata_kecepatan']   = $rowSurvei['rata_kecepatan'];
                $surveiSummary['rata_kemudahan']   = $rowSurvei['rata_kemudahan'];
                $surveiSummary['rata_kejelasan']   = $rowSurvei['rata_kejelasan'];
                $surveiSummary['rata_keramahan']   = $rowSurvei['rata_keramahan'];
                $surveiSummary['rata_ketepatan']   = $rowSurvei['rata_ketepatan'];
                $surveiSummary['rata_keseluruhan'] = $rowSurvei['rata_keseluruhan'];
                $surveiSummary['rata_gabungan']    = $rowSurvei['rata_gabungan'];
            }
        } else {
            error_log("Gagal query survei laporan: " . $stmtSurvei->error);
        }
        $stmtSurvei->close();
    }

    $sqlKomen = "
        SELECT
            sk.rata_rata_skor,
            sk.saran_komentar,
            sk.created_at,
            ps.kode_antrian,
            m.nim,
            m.nama_lengkap,
            p.kode_prodi,
            js.nama_surat
        FROM survei_kepuasan_layanan sk
        JOIN pengajuan_surat ps ON sk.id_pengajuan = ps.id_pengajuan
        JOIN mahasiswa m ON ps.nim = m.nim
        JOIN program_studi p ON sk.id_prodi = p.id_prodi
        JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
        WHERE sk.created_at BETWEEN ? AND ?
          AND sk.saran_komentar IS NOT NULL
          AND TRIM(sk.saran_komentar) <> ''
    ";
    if ($idProdiFilter !== null) {
        $sqlKomen .= " AND sk.id_prodi = ?";
    }
    $sqlKomen .= " ORDER BY sk.created_at DESC LIMIT 15";

    $stmtKomen = $conn->prepare($sqlKomen);
    if ($stmtKomen) {
        if ($idProdiFilter !== null) {
            $stmtKomen->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiFilter);
        } else {
            $stmtKomen->bind_param("ss", $awalBulan, $akhirBulan);
        }
        if ($stmtKomen->execute()) {
            $resKomen = $stmtKomen->get_result();
            if ($resKomen instanceof mysqli_result) {
                while ($rk = $resKomen->fetch_assoc()) {
                    $daftarKomentarSurvei[] = $rk;
                }
            }
        }
        $stmtKomen->close();
    }
}

$rekapJenis = [];
if ($idProdiFilter !== null) {
    $sqlJenis = "
        SELECT
            js.kode_surat,
            js.nama_surat,
            COUNT(ps.id_pengajuan) AS jumlah_pengajuan,
            COALESCE(SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END), 0) AS jumlah_selesai
        FROM jenis_surat js
        LEFT JOIN pengajuan_surat ps
            ON js.id_jenis_surat = ps.id_jenis_surat
            AND ps.tanggal_ajuan BETWEEN ? AND ?
            AND EXISTS (
                SELECT 1
                FROM mahasiswa m
                WHERE m.nim = ps.nim
                  AND m.id_prodi = ?
            )
        GROUP BY js.id_jenis_surat, js.kode_surat, js.nama_surat
        ORDER BY jumlah_pengajuan DESC, js.nama_surat ASC
    ";
    $stmtJenis = $conn->prepare($sqlJenis);
    if ($stmtJenis) {
        $stmtJenis->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiFilter);
    }
} else {
    $sqlJenis = "
        SELECT
            js.kode_surat,
            js.nama_surat,
            COUNT(ps.id_pengajuan) AS jumlah_pengajuan,
            COALESCE(SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END), 0) AS jumlah_selesai
        FROM jenis_surat js
        LEFT JOIN pengajuan_surat ps
            ON js.id_jenis_surat = ps.id_jenis_surat
            AND ps.tanggal_ajuan BETWEEN ? AND ?
        GROUP BY js.id_jenis_surat, js.kode_surat, js.nama_surat
        ORDER BY jumlah_pengajuan DESC, js.nama_surat ASC
    ";
    $stmtJenis = $conn->prepare($sqlJenis);
    if ($stmtJenis) {
        $stmtJenis->bind_param("ss", $awalBulan, $akhirBulan);
    }
}

if ($stmtJenis) {
    if ($stmtJenis->execute()) {
        $resJenis = $stmtJenis->get_result();
        if ($resJenis instanceof mysqli_result) {
            while ($rj = $resJenis->fetch_assoc()) {
                $rekapJenis[] = $rj;
            }
        }
    } else {
        error_log("Gagal query rekap jenis laporan: " . $stmtJenis->error);
        if ($errorMsg === '') {
            $errorMsg = "Gagal memuat rekapitulasi per jenis surat.";
        }
    }
    $stmtJenis->close();
}

$rincianPengajuan = [];
$sqlRincian = "
    SELECT
        ps.id_pengajuan,
        ps.kode_antrian,
        ps.tanggal_ajuan,
        ps.id_status_terkini,
        m.nim,
        m.nama_lengkap,
        p.kode_prodi,
        js.nama_surat,
        sp.nama_status,
        sn.nomor_surat_resmi,
        sn.status_sinergi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    LEFT JOIN pencatatan_sinergi sn ON ps.id_pengajuan = sn.id_pengajuan
    WHERE ps.tanggal_ajuan BETWEEN ? AND ?
";
if ($idProdiFilter !== null) {
    $sqlRincian .= " AND m.id_prodi = ?";
}
$sqlRincian .= " ORDER BY ps.tanggal_ajuan DESC, ps.id_pengajuan DESC";

$stmtRincian = $conn->prepare($sqlRincian);
if ($stmtRincian) {
    if ($idProdiFilter !== null) {
        $stmtRincian->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiFilter);
    } else {
        $stmtRincian->bind_param("ss", $awalBulan, $akhirBulan);
    }
    if ($stmtRincian->execute()) {
        $resRincian = $stmtRincian->get_result();
        if ($resRincian instanceof mysqli_result) {
            while ($rr = $resRincian->fetch_assoc()) {
                $rincianPengajuan[] = $rr;
            }
        }
    } else {
        error_log("Gagal query rincian laporan: " . $stmtRincian->error);
        if ($errorMsg === '') {
            $errorMsg = "Gagal memuat rincian pengajuan.";
        }
    }
    $stmtRincian->close();
}

if ($isKaprodi && file_exists('../includes/sidebar_kaprodi.php')) {
    require_once '../includes/sidebar_kaprodi.php';
} else {
    require_once '../includes/sidebar_admin.php';
}
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Laporan Administrasi Surat</h3>
        <p class="text-muted small mb-0">
            Cakupan: <strong><?= htmlspecialchars($labelScope, ENT_QUOTES, 'UTF-8') ?></strong> &bull;
            Rekapitulasi pengajuan, status proses, nomor surat resmi, dan survei kepuasan layanan per periode bulan.
        </p>
    </div>
    <form method="GET" class="d-flex flex-wrap align-items-center gap-2">
        <?php if (!$isKaprodi): ?>
            <label for="id_prodi" class="small fw-semibold text-muted mb-0">Prodi:</label>
            <select id="id_prodi" name="id_prodi" class="form-select form-select-sm" style="width:auto;">
                <option value="all" <?= $selectedProdiFilter === 'all' ? 'selected' : '' ?>>Semua Program Studi</option>
                <?php foreach ($daftarProdi as $dp):
                    $pid = (int) $dp['id_prodi'];
                    $lblProdi = htmlspecialchars((string) $dp['kode_prodi'], ENT_QUOTES, 'UTF-8') . ' - ' . htmlspecialchars((string) $dp['nama_prodi'], ENT_QUOTES, 'UTF-8');
                ?>
                    <option value="<?= $pid ?>" <?= $selectedProdiFilter === (string) $pid ? 'selected' : '' ?>><?= $lblProdi ?></option>
                <?php endforeach; ?>
            </select>
        <?php endif; ?>
        <label for="bulan" class="small fw-semibold text-muted mb-0">Periode:</label>
        <input type="month" id="bulan" name="bulan" class="form-control form-control-sm" value="<?= htmlspecialchars($bulanFilter, ENT_QUOTES, 'UTF-8') ?>">
        <button type="submit" class="btn btn-teal btn-sm">Tampilkan</button>
    </form>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Total Pengajuan</div>
            <div class="fs-4 fw-bold mt-1"><?= $totalPengajuan ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Selesai Diterbitkan</div>
            <div class="fs-4 fw-bold text-success mt-1"><?= $totalSelesai ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Sedang Diproses</div>
            <div class="fs-4 fw-bold text-primary mt-1"><?= $totalProses ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Perlu Revisi</div>
            <div class="fs-4 fw-bold text-danger mt-1"><?= $totalRevisi ?></div>
        </div>
    </div>
</div>

<?php if ($hasSurveiTable): ?>
<div class="card-clean p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold mb-0">Survei Kepuasan Layanan</h6>
            <div class="text-muted small">Penilaian Mahasiswa terhadap Layanan Persuratan (<?= htmlspecialchars($labelScope, ENT_QUOTES, 'UTF-8') ?>, skala 1–5)</div>
        </div>
        <span class="badge bg-light text-dark border px-3 py-2"><?= (int) $surveiSummary['jumlah_responden'] ?> Responden</span>
    </div>

    <?php if ($surveiSummary['jumlah_responden'] > 0): ?>
        <div class="row g-2 small mb-3">
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">1. Kecepatan Layanan</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $surveiSummary['rata_kecepatan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">2. Kemudahan Prosedur</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $surveiSummary['rata_kemudahan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">3. Kejelasan Status</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $surveiSummary['rata_kejelasan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">4. Keramahan Staf</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $surveiSummary['rata_keramahan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">5. Ketepatan Hasil</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $surveiSummary['rata_ketepatan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">6. Keseluruhan</div>
                    <div class="fw-bold fs-6 text-success mt-1"><?= htmlspecialchars((string) $surveiSummary['rata_keseluruhan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
        </div>

        <div class="text-muted small mb-3">
            Rata-rata gabungan seluruh aspek: <strong><?= htmlspecialchars((string) $surveiSummary['rata_gabungan'], ENT_QUOTES, 'UTF-8') ?> / 5</strong>
        </div>

        <?php if (!empty($daftarKomentarSurvei)): ?>
            <div class="fw-semibold small mb-2">Saran &amp; Komentar Mahasiswa</div>
            <div class="border rounded-3 p-3 bg-light small">
                <?php foreach ($daftarKomentarSurvei as $ks): ?>
                    <div class="border-bottom pb-2 mb-2 last-no-border">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">
                                <?= htmlspecialchars((string) $ks['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>
                                <span class="text-muted fw-normal">(<?= htmlspecialchars((string) $ks['nim'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $ks['kode_prodi'], ENT_QUOTES, 'UTF-8') ?>)</span>
                            </span>
                            <span class="badge bg-white text-dark border">Rata-rata: <?= htmlspecialchars((string) $ks['rata_rata_skor'], ENT_QUOTES, 'UTF-8') ?>/5</span>
                        </div>
                        <div class="text-muted" style="font-size:11px;">
                            <?= htmlspecialchars((string) $ks['nama_surat'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $ks['kode_antrian'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) waktu_indo((string) $ks['created_at']), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="mt-1">"<?= htmlspecialchars((string) $ks['saran_komentar'], ENT_QUOTES, 'UTF-8') ?>"</div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="text-muted small">Belum ada pengisian survei kepuasan layanan pada periode ini.</div>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card-clean p-4 mb-4">
    <h6 class="fw-bold mb-3">Rekapitulasi per Jenis Surat</h6>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead class="table-light text-muted">
                <tr>
                    <th>Kode</th>
                    <th>Jenis Surat</th>
                    <th class="text-end">Jumlah Pengajuan</th>
                    <th class="text-end">Selesai</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rekapJenis)): ?>
                    <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada data jenis surat.</td></tr>
                <?php else: foreach ($rekapJenis as $rj): ?>
                    <tr>
                        <td class="fw-semibold text-muted"><?= htmlspecialchars((string) $rj['kode_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $rj['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-end"><?= (int) ($rj['jumlah_pengajuan'] ?? 0) ?></td>
                        <td class="text-end text-success fw-semibold"><?= (int) ($rj['jumlah_selesai'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card-clean p-4">
    <h6 class="fw-bold mb-3">Rincian Pengajuan</h6>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead class="table-light text-muted">
                <tr>
                    <th>Kode Antrian</th>
                    <th>Tanggal</th>
                    <th>Mahasiswa</th>
                    <th>Prodi</th>
                    <th>Jenis Surat</th>
                    <th>Status</th>
                    <th>No. Surat Resmi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rincianPengajuan)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">Tidak ada pengajuan pada periode ini.</td></tr>
                <?php else: foreach ($rincianPengajuan as $row): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $row['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-muted"><?= htmlspecialchars((string) waktu_indo((string) $row['tanggal_ajuan']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $row['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?> <span class="text-muted">(<?= htmlspecialchars((string) $row['nim'], ENT_QUOTES, 'UTF-8') ?>)</span></td>
                        <td><?= htmlspecialchars((string) $row['kode_prodi'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $row['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string) $row['nama_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td><?= htmlspecialchars((string) ($row['nomor_surat_resmi'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>