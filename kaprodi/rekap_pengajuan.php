<?php
require_once __DIR__ . '/../includes/auth_kaprodi.php';

$id_prodi_kaprodi = (int) ($id_prodi_kaprodi ?? 0);
if ($id_prodi_kaprodi <= 0) {
    header('Location: ../login.php');
    exit;
}

$filter_ta        = isset($_GET['id_tahun_akademik']) ? (int) $_GET['id_tahun_akademik'] : 0;
$filter_status    = isset($_GET['id_status']) ? (int) $_GET['id_status'] : 0;
$filter_jenis     = isset($_GET['id_jenis_surat']) ? (int) $_GET['id_jenis_surat'] : 0;

$daftar_ta = [];
$stmt_ta = $conn->prepare("
    SELECT id_tahun_akademik, kode_tahun, semester, status_aktif
    FROM tahun_akademik
    ORDER BY id_tahun_akademik DESC
");
if ($stmt_ta) {
    $stmt_ta->execute();
    $res_ta = $stmt_ta->get_result();
    if ($res_ta instanceof mysqli_result) {
        while ($row_ta = $res_ta->fetch_assoc()) {
            $daftar_ta[] = $row_ta;
        }
    }
    $stmt_ta->close();
}

if (!isset($_GET['id_tahun_akademik']) && !empty($daftar_ta)) {
    foreach ($daftar_ta as $row_ta) {
        if ((int) $row_ta['status_aktif'] === 1) {
            $filter_ta = (int) $row_ta['id_tahun_akademik'];
            break;
        }
    }
}

$daftar_jenis = [];
$stmt_js = $conn->prepare("
    SELECT id_jenis_surat, kode_surat, nama_surat
    FROM jenis_surat
    WHERE is_active = 1
    ORDER BY nama_surat ASC
");
if ($stmt_js) {
    $stmt_js->execute();
    $res_js = $stmt_js->get_result();
    if ($res_js instanceof mysqli_result) {
        while ($row_js = $res_js->fetch_assoc()) {
            $daftar_jenis[] = $row_js;
        }
    }
    $stmt_js->close();
}

$daftar_status = [];
$stmt_st = $conn->prepare("
    SELECT id_status, nama_status
    FROM status_pengajuan
    ORDER BY urutan ASC
");
if ($stmt_st) {
    $stmt_st->execute();
    $res_st = $stmt_st->get_result();
    if ($res_st instanceof mysqli_result) {
        while ($row_st = $res_st->fetch_assoc()) {
            $daftar_status[] = $row_st;
        }
    }
    $stmt_st->close();
}

$where_sql = " WHERE m.id_prodi = ? ";
$types = "i";
$params = [$id_prodi_kaprodi];

if ($filter_ta > 0) {
    $where_sql .= " AND ps.id_tahun_akademik = ? ";
    $types .= "i";
    $params[] = $filter_ta;
}
if ($filter_status > 0) {
    $where_sql .= " AND ps.id_status_terkini = ? ";
    $types .= "i";
    $params[] = $filter_status;
}
if ($filter_jenis > 0) {
    $where_sql .= " AND ps.id_jenis_surat = ? ";
    $types .= "i";
    $params[] = $filter_jenis;
}

$stat_where_sql = " WHERE m.id_prodi = ? ";
$stat_types = "i";
$stat_params = [$id_prodi_kaprodi];
if ($filter_ta > 0) {
    $stat_where_sql .= " AND ps.id_tahun_akademik = ? ";
    $stat_types .= "i";
    $stat_params[] = $filter_ta;
}
if ($filter_jenis > 0) {
    $stat_where_sql .= " AND ps.id_jenis_surat = ? ";
    $stat_types .= "i";
    $stat_params[] = $filter_jenis;
}

$stat = [
    'total_ajuan'      => 0,
    'menunggu_kaprodi' => 0,
    'disetujui'        => 0,
    'revisi'           => 0,
];
$stmt_stat = $conn->prepare("
    SELECT
        COUNT(*) AS total_ajuan,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini = 5 THEN 1 ELSE 0 END), 0) AS menunggu_kaprodi,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini IN (6, 7) THEN 1 ELSE 0 END), 0) AS disetujui,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini = 3 THEN 1 ELSE 0 END), 0) AS revisi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    {$stat_where_sql}
");
if ($stmt_stat) {
    $stmt_stat->bind_param($stat_types, ...$stat_params);
    $stmt_stat->execute();
    $res_stat = $stmt_stat->get_result();
    if ($res_stat instanceof mysqli_result && ($row_stat = $res_stat->fetch_assoc())) {
        $stat = $row_stat;
    }
    $stmt_stat->close();
}

$has_survei_kaprodi = false;
$stmt_chk_srv = $conn->prepare("
    SELECT 1
    FROM information_schema.tables
    WHERE table_schema = DATABASE()
      AND table_name = 'survei_kepuasan_layanan'
    LIMIT 1
");
if ($stmt_chk_srv) {
    $stmt_chk_srv->execute();
    $res_chk_srv = $stmt_chk_srv->get_result();
    $has_survei_kaprodi = ($res_chk_srv instanceof mysqli_result) && $res_chk_srv->num_rows > 0;
    $stmt_chk_srv->close();
}

$kaprodi_survei = [
    'total'            => 0,
    'rata_kecepatan'   => null,
    'rata_kemudahan'   => null,
    'rata_kejelasan'   => null,
    'rata_keramahan'   => null,
    'rata_ketepatan'   => null,
    'rata_keseluruhan' => null,
    'rata_gabungan'    => null,
];
$kaprodi_komentar = [];

if ($has_survei_kaprodi && $id_prodi_kaprodi > 0) {
    $sql_ks = "
        SELECT
            COUNT(*) AS total,
            ROUND(AVG(sk.skor_kecepatan), 2) AS rata_kecepatan,
            ROUND(AVG(sk.skor_kemudahan), 2) AS rata_kemudahan,
            ROUND(AVG(sk.skor_kejelasan), 2) AS rata_kejelasan,
            ROUND(AVG(sk.skor_keramahan), 2) AS rata_keramahan,
            ROUND(AVG(sk.skor_ketepatan), 2) AS rata_ketepatan,
            ROUND(AVG(sk.skor_keseluruhan), 2) AS rata_keseluruhan,
            ROUND(AVG(sk.rata_rata_skor), 2) AS rata_gabungan
        FROM survei_kepuasan_layanan sk
        JOIN pengajuan_surat ps ON sk.id_pengajuan = ps.id_pengajuan
        JOIN mahasiswa m ON ps.nim = m.nim
        WHERE sk.id_prodi = ? AND m.id_prodi = ?
    ";
    $ks_types = "ii";
    $ks_params = [$id_prodi_kaprodi, $id_prodi_kaprodi];
    if ($filter_ta > 0) {
        $sql_ks .= " AND ps.id_tahun_akademik = ?";
        $ks_types .= "i";
        $ks_params[] = $filter_ta;
    }
    if ($filter_jenis > 0) {
        $sql_ks .= " AND ps.id_jenis_surat = ?";
        $ks_types .= "i";
        $ks_params[] = $filter_jenis;
    }

    $stmt_ks = $conn->prepare($sql_ks);
    if ($stmt_ks) {
        $stmt_ks->bind_param($ks_types, ...$ks_params);
        $stmt_ks->execute();
        $res_ks = $stmt_ks->get_result();
        if ($res_ks instanceof mysqli_result && ($row_ks = $res_ks->fetch_assoc())) {
            $kaprodi_survei['total']            = (int) ($row_ks['total'] ?? 0);
            $kaprodi_survei['rata_kecepatan']   = $row_ks['rata_kecepatan'];
            $kaprodi_survei['rata_kemudahan']   = $row_ks['rata_kemudahan'];
            $kaprodi_survei['rata_kejelasan']   = $row_ks['rata_kejelasan'];
            $kaprodi_survei['rata_keramahan']   = $row_ks['rata_keramahan'];
            $kaprodi_survei['rata_ketepatan']   = $row_ks['rata_ketepatan'];
            $kaprodi_survei['rata_keseluruhan'] = $row_ks['rata_keseluruhan'];
            $kaprodi_survei['rata_gabungan']    = $row_ks['rata_gabungan'];
        }
        $stmt_ks->close();
    }

    $sql_kk = "
        SELECT
            sk.rata_rata_skor,
            sk.saran_komentar,
            sk.created_at,
            ps.kode_antrian,
            m.nim,
            m.nama_lengkap,
            js.nama_surat
        FROM survei_kepuasan_layanan sk
        JOIN pengajuan_surat ps ON sk.id_pengajuan = ps.id_pengajuan
        JOIN mahasiswa m ON ps.nim = m.nim
        JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
        WHERE sk.id_prodi = ? AND m.id_prodi = ?
          AND sk.saran_komentar IS NOT NULL
          AND TRIM(sk.saran_komentar) <> ''
    ";
    if ($filter_ta > 0) {
        $sql_kk .= " AND ps.id_tahun_akademik = ?";
    }
    if ($filter_jenis > 0) {
        $sql_kk .= " AND ps.id_jenis_surat = ?";
    }
    $sql_kk .= " ORDER BY sk.created_at DESC LIMIT 10";

    $stmt_kk = $conn->prepare($sql_kk);
    if ($stmt_kk) {
        $stmt_kk->bind_param($ks_types, ...$ks_params);
        $stmt_kk->execute();
        $res_kk = $stmt_kk->get_result();
        if ($res_kk instanceof mysqli_result) {
            while ($row_kk = $res_kk->fetch_assoc()) {
                $kaprodi_komentar[] = $row_kk;
            }
        }
        $stmt_kk->close();
    }
}

$rekap_jenis = [];
$sql_rekap_js = "
    SELECT
        js.id_jenis_surat,
        js.kode_surat,
        js.nama_surat,
        COUNT(ps.id_pengajuan) AS jumlah_pengajuan,
        COALESCE(SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END), 0) AS jumlah_selesai
    FROM jenis_surat js
    JOIN pengajuan_surat ps ON js.id_jenis_surat = ps.id_jenis_surat
    JOIN mahasiswa m ON ps.nim = m.nim
    WHERE js.is_active = 1 AND m.id_prodi = ?
";
$rj_types = "i";
$rj_params = [$id_prodi_kaprodi];
if ($filter_ta > 0) {
    $sql_rekap_js .= " AND ps.id_tahun_akademik = ? ";
    $rj_types .= "i";
    $rj_params[] = $filter_ta;
}
$sql_rekap_js .= "
    GROUP BY js.id_jenis_surat, js.kode_surat, js.nama_surat
    HAVING COUNT(ps.id_pengajuan) > 0
    ORDER BY jumlah_pengajuan DESC, js.nama_surat ASC
";

$stmt_rekap_js = $conn->prepare($sql_rekap_js);
if ($stmt_rekap_js) {
    $stmt_rekap_js->bind_param($rj_types, ...$rj_params);
    $stmt_rekap_js->execute();
    $res_rekap_js = $stmt_rekap_js->get_result();
    if ($res_rekap_js instanceof mysqli_result) {
        while ($rj = $res_rekap_js->fetch_assoc()) {
            $rekap_jenis[] = $rj;
        }
    }
    $stmt_rekap_js->close();
}

$daftar_pengajuan = [];
$stmt_all = $conn->prepare("
    SELECT
        ps.kode_antrian,
        ps.tanggal_ajuan,
        ps.tingkat_urgensi,
        m.nama_lengkap,
        m.nim,
        js.nama_surat,
        sp.nama_status,
        ta.kode_tahun,
        ta.semester
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    JOIN tahun_akademik ta ON ps.id_tahun_akademik = ta.id_tahun_akademik
    {$where_sql}
    ORDER BY ps.tanggal_ajuan DESC, ps.id_pengajuan DESC
");
if ($stmt_all) {
    $stmt_all->bind_param($types, ...$params);
    $stmt_all->execute();
    $res_all = $stmt_all->get_result();
    if ($res_all instanceof mysqli_result) {
        while ($r = $res_all->fetch_assoc()) {
            $daftar_pengajuan[] = $r;
        }
    }
    $stmt_all->close();
}

require_once __DIR__ . '/../includes/sidebar_kaprodi.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Rekap pengajuan surat</h3>
    <p class="text-muted small mb-0">Ringkasan layanan administrasi surat mahasiswa Program Studi <?= htmlspecialchars((string) ($kaprodi['nama_prodi'] ?? ''), ENT_QUOTES, 'UTF-8') ?> (khusus prodi Kaprodi).</p>
</div>

<form method="GET" action="rekap_pengajuan.php" class="card-clean p-3 mb-4">
    <div class="row g-2 align-items-end">
        <div class="col-md-4">
            <label for="id_tahun_akademik" class="form-label small fw-semibold mb-1">Tahun Akademik</label>
            <select id="id_tahun_akademik" name="id_tahun_akademik" class="form-select form-select-sm">
                <option value="0">Semua Tahun Akademik</option>
                <?php foreach ($daftar_ta as $ta):
                    $id_t = (int) $ta['id_tahun_akademik'];
                    $label_ta = (string) $ta['kode_tahun'] . ' (' . (string) $ta['semester'] . ')' . ((int) $ta['status_aktif'] === 1 ? ' - Aktif' : '');
                ?>
                    <option value="<?= $id_t ?>" <?= $filter_ta === $id_t ? 'selected' : '' ?>>
                        <?= htmlspecialchars($label_ta, ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-4">
            <label for="id_jenis_surat" class="form-label small fw-semibold mb-1">Jenis Surat</label>
            <select id="id_jenis_surat" name="id_jenis_surat" class="form-select form-select-sm">
                <option value="0">Semua Jenis Surat</option>
                <?php foreach ($daftar_jenis as $js):
                    $id_j = (int) $js['id_jenis_surat'];
                ?>
                    <option value="<?= $id_j ?>" <?= $filter_jenis === $id_j ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $js['nama_surat'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label for="id_status" class="form-label small fw-semibold mb-1">Status</label>
            <select id="id_status" name="id_status" class="form-select form-select-sm">
                <option value="0">Semua Status</option>
                <?php foreach ($daftar_status as $st):
                    $id_s = (int) $st['id_status'];
                ?>
                    <option value="<?= $id_s ?>" <?= $filter_status === $id_s ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $st['nama_status'], ENT_QUOTES, 'UTF-8') ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-teal btn-sm w-100">Filter</button>
            <a href="rekap_pengajuan.php?id_tahun_akademik=0" class="btn btn-outline-secondary btn-sm">Reset</a>
        </div>
    </div>
</form>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Total Pengajuan</div>
            <div class="fs-3 fw-bold mt-1"><?= (int) $stat['total_ajuan'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Menunggu Persetujuan</div>
            <div class="fs-3 fw-bold text-warning mt-1"><?= (int) $stat['menunggu_kaprodi'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Disetujui / Diproses</div>
            <div class="fs-3 fw-bold text-success mt-1"><?= (int) $stat['disetujui'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Perlu Revisi</div>
            <div class="fs-3 fw-bold text-danger mt-1"><?= (int) $stat['revisi'] ?></div>
        </div>
    </div>
</div>

<?php if ($has_survei_kaprodi): ?>
<div class="card-clean p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h6 class="fw-bold mb-0">Survei Kepuasan Layanan Prodi</h6>
            <div class="text-muted small">Rekap penilaian mahasiswa prodi (skala 1–5)</div>
        </div>
        <span class="badge bg-light text-dark border px-3 py-2"><?= (int) $kaprodi_survei['total'] ?> Responden</span>
    </div>

    <?php if ($kaprodi_survei['total'] > 0): ?>
        <div class="row g-2 small mb-3">
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">1. Kecepatan Layanan</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $kaprodi_survei['rata_kecepatan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">2. Kemudahan Prosedur</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $kaprodi_survei['rata_kemudahan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">3. Kejelasan Status</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $kaprodi_survei['rata_kejelasan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">4. Keramahan Staf</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $kaprodi_survei['rata_keramahan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">5. Ketepatan Hasil</div>
                    <div class="fw-bold fs-6 mt-1"><?= htmlspecialchars((string) $kaprodi_survei['rata_ketepatan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <div class="border rounded-3 p-2 bg-light">
                    <div class="text-muted" style="font-size:11px;">6. Keseluruhan</div>
                    <div class="fw-bold fs-6 text-success mt-1"><?= htmlspecialchars((string) $kaprodi_survei['rata_keseluruhan'], ENT_QUOTES, 'UTF-8') ?> / 5</div>
                </div>
            </div>
        </div>

        <div class="text-muted small mb-3">
            Rata-rata gabungan seluruh aspek: <strong><?= htmlspecialchars((string) $kaprodi_survei['rata_gabungan'], ENT_QUOTES, 'UTF-8') ?> / 5</strong>
        </div>

        <?php if (!empty($kaprodi_komentar)): ?>
            <div class="fw-semibold small mb-2">Saran &amp; Komentar Mahasiswa Prodi</div>
            <div class="border rounded-3 p-3 bg-light small">
                <?php foreach ($kaprodi_komentar as $kk): ?>
                    <div class="border-bottom pb-2 mb-2">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="fw-semibold">
                                <?= htmlspecialchars((string) $kk['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?>
                                <span class="text-muted fw-normal">(<?= htmlspecialchars((string) $kk['nim'], ENT_QUOTES, 'UTF-8') ?>)</span>
                            </span>
                            <span class="badge bg-white text-dark border">Rata-rata: <?= htmlspecialchars((string) $kk['rata_rata_skor'], ENT_QUOTES, 'UTF-8') ?>/5</span>
                        </div>
                        <div class="text-muted" style="font-size:11px;">
                            <?= htmlspecialchars((string) $kk['nama_surat'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $kk['kode_antrian'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) waktu_indo((string) $kk['created_at']), ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="mt-1">"<?= htmlspecialchars((string) $kk['saran_komentar'], ENT_QUOTES, 'UTF-8') ?>"</div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="text-muted small">Belum ada pengisian survei kepuasan layanan dari mahasiswa prodi ini.</div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if (!empty($rekap_jenis)): ?>
<div class="card-clean p-4 mb-4">
    <div class="fw-bold small mb-3">Ringkasan per jenis surat</div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Kode</th>
                    <th>Jenis Surat</th>
                    <th class="text-end">Total</th>
                    <th class="text-end">Selesai</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php foreach ($rekap_jenis as $rj): ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars((string) $rj['kode_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) $rj['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="text-end fw-semibold"><?= (int) $rj['jumlah_pengajuan'] ?></td>
                    <td class="text-end text-success"><?= (int) $rj['jumlah_selesai'] ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Kode Antrian</th>
                    <th>Tanggal Ajuan</th>
                    <th>Periode</th>
                    <th>Mahasiswa</th>
                    <th>Jenis Surat</th>
                    <th>Urgensi</th>
                    <th>Status Terkini</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($daftar_pengajuan)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">Belum ada data pengajuan yang sesuai.</td></tr>
                <?php else: ?>
                    <?php foreach ($daftar_pengajuan as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $r['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-muted"><?= htmlspecialchars((string) tgl_indo((string) $r['tanggal_ajuan']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-muted"><?= htmlspecialchars((string) $r['kode_tahun'] . ' (' . (string) $r['semester'] . ')', ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars((string) $r['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) $r['nim'], ENT_QUOTES, 'UTF-8') ?></div>
                        </td>
                        <td><?= htmlspecialchars((string) $r['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $r['tingkat_urgensi'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string) $r['nama_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>