<?php
require_once '../includes/auth_admin.php';

$idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;
$errorMsg = '';

$bulanFilter = $_GET['bulan'] ?? date('Y-m');
if (!preg_match('/^\d{4}-\d{2}$/', $bulanFilter)) {
    $bulanFilter = date('Y-m');
}

$awalBulan  = $bulanFilter . '-01 00:00:00';
$akhirBulan = date('Y-m-t 23:59:59', strtotime($bulanFilter . '-01'));

// Ringkasan KPI bulan terpilih
$totalPengajuan = 0;
$totalSelesai   = 0;
$totalProses    = 0;
$totalRevisi    = 0;

$sqlKpi = "
    SELECT
        COUNT(*) AS total_pengajuan,
        SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END) AS total_selesai,
        SUM(CASE WHEN ps.id_status_terkini IN (1, 2, 4, 5, 6) THEN 1 ELSE 0 END) AS total_proses,
        SUM(CASE WHEN ps.id_status_terkini = 3 THEN 1 ELSE 0 END) AS total_revisi
    FROM pengajuan_surat ps
";
if ($idProdiStaf !== null) {
    $sqlKpi .= " JOIN mahasiswa m ON ps.nim = m.nim WHERE ps.tanggal_ajuan BETWEEN ? AND ? AND m.id_prodi = ?";
} else {
    $sqlKpi .= " WHERE ps.tanggal_ajuan BETWEEN ? AND ?";
}

$stmtKpi = $conn->prepare($sqlKpi);
if ($stmtKpi) {
    if ($idProdiStaf !== null) {
        $stmtKpi->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiStaf);
    } else {
        $stmtKpi->bind_param("ss", $awalBulan, $akhirBulan);
    }
    if ($stmtKpi->execute()) {
        $resKpi = $stmtKpi->get_result();
        if ($rowKpi = $resKpi ? $resKpi->fetch_assoc() : null) {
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

// Rekap per jenis surat pada bulan terpilih
$rekapJenis = [];
if ($idProdiStaf !== null) {
    $sqlJenis = "
        SELECT
            js.kode_surat,
            js.nama_surat,
            COUNT(ps.id_pengajuan) AS jumlah_pengajuan,
            SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END) AS jumlah_selesai
        FROM jenis_surat js
        LEFT JOIN pengajuan_surat ps
            ON js.id_jenis_surat = ps.id_jenis_surat
            AND ps.tanggal_ajuan BETWEEN ? AND ?
        LEFT JOIN mahasiswa m
            ON ps.nim = m.nim
        WHERE (ps.id_pengajuan IS NULL OR m.id_prodi = ?)
        GROUP BY js.id_jenis_surat, js.kode_surat, js.nama_surat
        ORDER BY jumlah_pengajuan DESC, js.nama_surat ASC
    ";
    $stmtJenis = $conn->prepare($sqlJenis);
    if ($stmtJenis) {
        $stmtJenis->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiStaf);
    }
} else {
    $sqlJenis = "
        SELECT
            js.kode_surat,
            js.nama_surat,
            COUNT(ps.id_pengajuan) AS jumlah_pengajuan,
            SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END) AS jumlah_selesai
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
        if ($resJenis) {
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

// Daftar rincian pengajuan pada bulan terpilih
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
if ($idProdiStaf !== null) {
    $sqlRincian .= " AND m.id_prodi = ?";
}
$sqlRincian .= " ORDER BY ps.tanggal_ajuan DESC, ps.id_pengajuan DESC";

$stmtRincian = $conn->prepare($sqlRincian);
if ($stmtRincian) {
    if ($idProdiStaf !== null) {
        $stmtRincian->bind_param("ssi", $awalBulan, $akhirBulan, $idProdiStaf);
    } else {
        $stmtRincian->bind_param("ss", $awalBulan, $akhirBulan);
    }
    if ($stmtRincian->execute()) {
        $resRincian = $stmtRincian->get_result();
        if ($resRincian) {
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

require_once '../includes/sidebar_admin.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Laporan administrasi surat</h3>
        <p class="text-muted small mb-0">Rekapitulasi pengajuan, status proses, dan nomor surat resmi per periode bulan.</p>
    </div>
    <form method="GET" class="d-flex align-items-center gap-2">
        <label for="bulan" class="small fw-semibold text-muted mb-0">Periode:</label>
        <input type="month" id="bulan" name="bulan" class="form-control form-control-sm" value="<?= htmlspecialchars($bulanFilter) ?>">
        <button type="submit" class="btn btn-teal btn-sm">Tampilkan</button>
    </form>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg) ?></div>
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
                        <td class="fw-semibold text-muted"><?= htmlspecialchars($rj['kode_surat']) ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($rj['nama_surat']) ?></td>
                        <td class="text-end"><?= (int) ($rj['jumlah_pengajuan'] ?? 0) ?></td>
                        <td class="text-end text-success fw-semibold"><?= (int) ($rj['jumlah_selesai'] ?? 0) ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card-clean p-4">
    <h6 class="fw-bold mb-3">Rincian Pengajuan (<?= htmlspecialchars($bulanFilter) ?>)</h6>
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
                        <td class="fw-semibold"><?= htmlspecialchars($row['kode_antrian']) ?></td>
                        <td class="text-muted"><?= htmlspecialchars(waktu_indo($row['tanggal_ajuan'])) ?></td>
                        <td><?= htmlspecialchars($row['nama_lengkap']) ?> <span class="text-muted">(<?= htmlspecialchars($row['nim']) ?>)</span></td>
                        <td><?= htmlspecialchars($row['kode_prodi']) ?></td>
                        <td><?= htmlspecialchars($row['nama_surat']) ?></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($row['nama_status']) ?></span></td>
                        <td><?= htmlspecialchars($row['nomor_surat_resmi'] ?? '-') ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>