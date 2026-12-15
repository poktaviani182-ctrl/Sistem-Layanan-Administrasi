<?php
require_once '../includes/auth_mahasiswa.php';

$nimMhs = (string) ($nim ?? ($_SESSION['username'] ?? ''));

$stat = [
    'diproses' => 0,
    'revisi'   => 0,
    'selesai'  => 0,
];
$stmtStat = $conn->prepare("
    SELECT
        COALESCE(SUM(CASE WHEN id_status_terkini IN (1,2,4,5,6) THEN 1 ELSE 0 END), 0) AS diproses,
        COALESCE(SUM(CASE WHEN id_status_terkini = 3 THEN 1 ELSE 0 END), 0) AS revisi,
        COALESCE(SUM(CASE WHEN id_status_terkini = 7 THEN 1 ELSE 0 END), 0) AS selesai
    FROM pengajuan_surat
    WHERE nim = ?
");
if ($stmtStat) {
    $stmtStat->bind_param("s", $nimMhs);
    $stmtStat->execute();
    $resStat = $stmtStat->get_result();
    if ($resStat instanceof mysqli_result && ($rowStat = $resStat->fetch_assoc())) {
        $stat = $rowStat;
    }
    $stmtStat->close();
}

$aktif = null;
$stmtAktif = $conn->prepare("
    SELECT ps.*, js.nama_surat, js.estimasi_hari, sp.nama_status, sp.urutan AS step_urutan
    FROM pengajuan_surat ps
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    WHERE ps.nim = ? AND ps.id_status_terkini NOT IN (8,9)
    ORDER BY ps.tanggal_ajuan DESC, ps.id_pengajuan DESC
    LIMIT 1
");
if ($stmtAktif) {
    $stmtAktif->bind_param("s", $nimMhs);
    $stmtAktif->execute();
    $resAktif = $stmtAktif->get_result();
    $aktif = ($resAktif instanceof mysqli_result) ? $resAktif->fetch_assoc() : null;
    $stmtAktif->close();
}

$revisi = null;
$stmtRev = $conn->prepare("
    SELECT ps.id_pengajuan, ps.kode_antrian, js.nama_surat, cr.pesan_revisi
    FROM pengajuan_surat ps
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    LEFT JOIN catatan_revisi cr
        ON ps.id_pengajuan = cr.id_pengajuan AND cr.is_resolved = 0
    WHERE ps.nim = ? AND ps.id_status_terkini = 3
    ORDER BY ps.tanggal_ajuan DESC, cr.id_revisi DESC
    LIMIT 1
");
if ($stmtRev) {
    $stmtRev->bind_param("s", $nimMhs);
    $stmtRev->execute();
    $resRev = $stmtRev->get_result();
    $revisi = ($resRev instanceof mysqli_result) ? $resRev->fetch_assoc() : null;
    $stmtRev->close();
}

require_once '../includes/sidebar_mahasiswa.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1">Halo, <?= htmlspecialchars((string) ($mhs['nama_lengkap'] ?? 'Mahasiswa'), ENT_QUOTES, 'UTF-8') ?></h3>
        <div class="text-muted small">
            NIM <?= htmlspecialchars((string) ($mhs['nim'] ?? $nimMhs), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) ($mhs['nama_prodi'] ?? ''), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) ($mhs['status_mahasiswa'] ?? 'Aktif'), ENT_QUOTES, 'UTF-8') ?>
        </div>
    </div>
    <a href="ajukan_surat.php" class="btn btn-orange">
        <i class="bi bi-plus-lg me-1"></i> Ajukan surat baru
    </a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card-clean p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="text-muted small mb-1">Sedang diproses</div>
                <div class="fs-2 fw-bold"><?= (int) ($stat['diproses'] ?? 0) ?></div>
            </div>
            <div class="rounded-3 d-grid place-items-center" style="width:44px;height:44px;background:#FEF3C7;color:#D97706;">
                <i class="bi bi-hourglass-split fs-5"></i>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card-clean p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="text-muted small mb-1">Perlu revisi</div>
                <div class="fs-2 fw-bold text-danger"><?= (int) ($stat['revisi'] ?? 0) ?></div>
            </div>
            <div class="rounded-3 d-grid place-items-center" style="width:44px;height:44px;background:#FEE2E2;color:#DC2626;">
                <i class="bi bi-exclamation-circle fs-5"></i>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card-clean p-3 d-flex justify-content-between align-items-center">
            <div>
                <div class="text-muted small mb-1">Selesai</div>
                <div class="fs-2 fw-bold text-success"><?= (int) ($stat['selesai'] ?? 0) ?></div>
            </div>
            <div class="rounded-3 d-grid place-items-center" style="width:44px;height:44px;background:#DCFCE7;color:#16A34A;">
                <i class="bi bi-check-circle fs-5"></i>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card-clean p-4 h-100 d-flex flex-column justify-content-between">
            <?php if ($aktif):
                $cur = (int) ($aktif['step_urutan'] ?? 1);
                $steps = [
                    1 => 'Diajukan',
                    2 => 'Diverifikasi',
                    4 => 'Draf diproses',
                    5 => 'Menunggu TTD',
                    6 => 'Disposisi Sinergi',
                    7 => 'Selesai'
                ];
            ?>
            <div>
                <div class="text-muted small mb-1">
                    <?= htmlspecialchars((string) $aktif['kode_antrian'], ENT_QUOTES, 'UTF-8') ?> &bull; Estimasi <?= (int) $aktif['estimasi_hari'] ?> hari
                </div>
                <h5 class="fw-bold mb-2"><?= htmlspecialchars((string) $aktif['nama_surat'], ENT_QUOTES, 'UTF-8') ?></h5>
                <span class="badge-status st-proses mb-4"><?= htmlspecialchars((string) $aktif['nama_status'], ENT_QUOTES, 'UTF-8') ?></span>

                <div class="stepper-box my-3">
                    <?php $idx = 1; foreach ($steps as $urutan_db => $label):
                        if ($cur > $urutan_db || $cur === 7) {
                            $cls = 'step-done'; $icon = '<i class="bi bi-check-lg"></i>';
                        } elseif ($cur === $urutan_db) {
                            $cls = 'step-active'; $icon = $idx;
                        } else {
                            $cls = 'step-pending'; $icon = $idx;
                        }
                    ?>
                    <div class="step-item">
                        <div class="step-circle <?= $cls ?>"><?= $icon ?></div>
                        <div class="step-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></div>
                    </div>
                    <?php $idx++; endforeach; ?>
                </div>
            </div>

            <div class="d-flex justify-content-between align-items-center pt-3 border-top mt-3">
                <span class="text-muted small">Diajukan <?= htmlspecialchars((string) waktu_indo((string) $aktif['tanggal_ajuan']), ENT_QUOTES, 'UTF-8') ?></span>
                <a href="riwayat_pengajuan.php?id=<?= (int) $aktif['id_pengajuan'] ?>" class="text-decoration-none fw-semibold small" style="color:#147D7B;">
                    Lihat detail &rarr;
                </a>
            </div>
            <?php else: ?>
                <div class="text-center py-5 text-muted">
                    Belum ada pengajuan surat. Klik <strong>Ajukan surat baru</strong> untuk memulai.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if ($revisi): ?>
        <div class="p-4 h-100 d-flex flex-column justify-content-between rounded-4" style="background:#FEF2F2;border:1px solid #FECACA;">
            <div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold text-danger"><i class="bi bi-exclamation-triangle me-1"></i> Perlu revisi</span>
                    <span class="small text-danger"><?= htmlspecialchars((string) $revisi['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <h6 class="fw-bold text-dark mb-2"><?= htmlspecialchars((string) $revisi['nama_surat'], ENT_QUOTES, 'UTF-8') ?></h6>
                <p class="small text-secondary mb-0">
                    <strong>Catatan admin:</strong> <?= htmlspecialchars((string) ($revisi['pesan_revisi'] ?? 'Silakan periksa kembali dokumen persyaratan Anda.'), ENT_QUOTES, 'UTF-8') ?>
                </p>
            </div>
            <a href="riwayat_pengajuan.php?id=<?= (int) $revisi['id_pengajuan'] ?>#revisi" class="btn btn-outline-danger bg-white w-100 mt-4 fw-semibold">
                <i class="bi bi-upload me-1"></i> Unggah ulang dokumen
            </a>
        </div>
        <?php else: ?>
        <div class="card-clean p-4 h-100 d-flex flex-column justify-content-center text-center">
            <i class="bi bi-shield-check fs-1 text-success mb-2"></i>
            <h6 class="fw-bold">Tidak Ada Revisi</h6>
            <p class="small text-muted mb-0">Semua dokumen pengajuan Anda dalam kondisi baik.</p>
        </div>
        <?php endif; ?>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>