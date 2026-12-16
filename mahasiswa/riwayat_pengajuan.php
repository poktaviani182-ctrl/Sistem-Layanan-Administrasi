<?php
require_once __DIR__ . '/../includes/auth_mahasiswa.php';

$idUserMhs  = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));
$nimMhs     = (string) ($nim ?? ($_SESSION['username'] ?? ''));
$idProdiMhs = (int) ($mhs['id_prodi'] ?? 0);

if ($idProdiMhs <= 0 && $nimMhs !== '') {
    $stmtPr = $conn->prepare("SELECT id_prodi FROM mahasiswa WHERE nim = ? LIMIT 1");
    if ($stmtPr) {
        $stmtPr->bind_param("s", $nimMhs);
        $stmtPr->execute();
        $resPr = $stmtPr->get_result();
        if ($resPr instanceof mysqli_result && ($rowPr = $resPr->fetch_assoc())) {
            $idProdiMhs = (int) ($rowPr['id_prodi'] ?? 0);
        }
        $stmtPr->close();
    }
}

$errorMsg = '';

function riwayat_validate_revisi_file(string $tmpPath, string $ext, int $fileSize, int $maxBytes = 5242880): bool
{
    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        return false;
    }

    $allowedExt = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
    if (!in_array($ext, $allowedExt, true)) {
        return false;
    }

    if (!is_file($tmpPath) || !function_exists('finfo_open')) {
        return true;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$finfo) {
        return true;
    }
    $mime = strtolower((string) finfo_file($finfo, $tmpPath));
    finfo_close($finfo);

    $mimeMap = [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    return isset($mimeMap[$ext]) && in_array($mime, $mimeMap[$ext], true);
}

// Proses simpan Survei Kepuasan Layanan ke tabel survei_kepuasan_layanan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_survei'])) {
    $id_p = (int) ($_POST['id_pengajuan'] ?? 0);
    $saran = trim((string) ($_POST['saran_komentar'] ?? ''));
    $saranVal = ($saran !== '') ? $saran : null;

    $skor_kecepatan   = (int) ($_POST['skor_kecepatan'] ?? 0);
    $skor_kemudahan   = (int) ($_POST['skor_kemudahan'] ?? 0);
    $skor_kejelasan   = (int) ($_POST['skor_kejelasan'] ?? 0);
    $skor_keramahan   = (int) ($_POST['skor_keramahan'] ?? 0);
    $skor_ketepatan   = (int) ($_POST['skor_ketepatan'] ?? 0);
    $skor_keseluruhan = (int) ($_POST['skor_keseluruhan'] ?? 0);

    $allScores = [
        $skor_kecepatan,
        $skor_kemudahan,
        $skor_kejelasan,
        $skor_keramahan,
        $skor_ketepatan,
        $skor_keseluruhan,
    ];
    $validScores = count(array_filter($allScores, fn($v) => $v >= 1 && $v <= 5)) === 6;

    $stmtCekP = $conn->prepare("
        SELECT ps.id_pengajuan, m.id_prodi
        FROM pengajuan_surat ps
        JOIN mahasiswa m ON ps.nim = m.nim
        WHERE ps.id_pengajuan = ? AND ps.nim = ? AND ps.id_status_terkini = 7
        LIMIT 1
    ");
    $pengajuanValid = false;
    $idProdiSrv = $idProdiMhs;
    if ($stmtCekP) {
        $stmtCekP->bind_param("is", $id_p, $nimMhs);
        $stmtCekP->execute();
        $resCekP = $stmtCekP->get_result();
        if ($resCekP instanceof mysqli_result && ($rowP = $resCekP->fetch_assoc())) {
            $pengajuanValid = true;
            if ((int) ($rowP['id_prodi'] ?? 0) > 0) {
                $idProdiSrv = (int) $rowP['id_prodi'];
            }
        }
        $stmtCekP->close();
    }

    if (!$pengajuanValid || $idUserMhs <= 0 || $idProdiSrv <= 0 || !$validScores) {
        $errorMsg = "Pastikan seluruh 6 aspek penilaian (1–5) diisi dengan benar untuk pengajuan yang sudah selesai.";
    } else {
        $stmtInsSrv = $conn->prepare("
            INSERT INTO survei_kepuasan_layanan (
                id_pengajuan, id_user_mahasiswa, id_prodi,
                skor_kecepatan, skor_kemudahan, skor_kejelasan,
                skor_keramahan, skor_ketepatan, skor_keseluruhan,
                saran_komentar, created_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE
                skor_kecepatan = VALUES(skor_kecepatan),
                skor_kemudahan = VALUES(skor_kemudahan),
                skor_kejelasan = VALUES(skor_kejelasan),
                skor_keramahan = VALUES(skor_keramahan),
                skor_ketepatan = VALUES(skor_ketepatan),
                skor_keseluruhan = VALUES(skor_keseluruhan),
                saran_komentar = VALUES(saran_komentar),
                updated_at = NOW()
        ");
        if ($stmtInsSrv) {
            $stmtInsSrv->bind_param(
                "iiiiiiiiis",
                $id_p,
                $idUserMhs,
                $idProdiSrv,
                $skor_kecepatan,
                $skor_kemudahan,
                $skor_kejelasan,
                $skor_keramahan,
                $skor_ketepatan,
                $skor_keseluruhan,
                $saranVal
            );
            if ($stmtInsSrv->execute()) {
                $stmtInsSrv->close();
                header("Location: riwayat_pengajuan.php?id=" . $id_p . "&survei_ok=1#detail-pengajuan");
                exit;
            }
            error_log("Gagal simpan survei_kepuasan_layanan: " . $stmtInsSrv->error);
            $errorMsg = "Gagal menyimpan penilaian survei ke database.";
            $stmtInsSrv->close();
        } else {
            $errorMsg = "Gagal menyiapkan penyimpanan survei.";
        }
    }
}

// Proses unggah ulang dokumen revisi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_revisi'])) {
    $id_p   = (int) ($_POST['id_pengajuan'] ?? 0);
    $id_lam = (int) ($_POST['id_lampiran'] ?? 0);

    $milikMhs = false;
    $stmtOwn = $conn->prepare("
        SELECT 1
        FROM lampiran_pengajuan lp
        JOIN pengajuan_surat ps ON lp.id_pengajuan = ps.id_pengajuan
        WHERE lp.id_lampiran = ? AND lp.id_pengajuan = ? AND ps.nim = ?
        LIMIT 1
    ");
    if ($stmtOwn) {
        $stmtOwn->bind_param("iis", $id_lam, $id_p, $nimMhs);
        $stmtOwn->execute();
        $resOwn = $stmtOwn->get_result();
        $milikMhs = ($resOwn instanceof mysqli_result) && $resOwn->num_rows > 0;
        $stmtOwn->close();
    }

    if (!$milikMhs) {
        $errorMsg = "Data lampiran atau pengajuan tidak valid.";
    } elseif (empty($_FILES['file_revisi']['name']) || (int) ($_FILES['file_revisi']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errorMsg = "Silakan pilih berkas revisi yang valid untuk diunggah.";
    } else {
        $tmpName  = (string) ($_FILES['file_revisi']['tmp_name'] ?? '');
        $fileSize = (int) ($_FILES['file_revisi']['size'] ?? 0);
        $ext      = strtolower(pathinfo((string) $_FILES['file_revisi']['name'], PATHINFO_EXTENSION));

        if (!riwayat_validate_revisi_file($tmpName, $ext, $fileSize)) {
            $errorMsg = "Berkas revisi harus berformat PDF, JPG, PNG, atau DOCX dan berukuran maksimal 5 MB.";
        } else {
            $uploadDirRel = 'uploads/syarat';
            $uploadDirAbs = __DIR__ . '/../' . $uploadDirRel;
            if (!is_dir($uploadDirAbs) && !mkdir($uploadDirAbs, 0775, true) && !is_dir($uploadDirAbs)) {
                $errorMsg = "Gagal menyiapkan folder penyimpanan dokumen.";
            } else {
                $new_name = $nimMhs . "_rev_" . $id_lam . "_" . time() . "." . $ext;
                $destPath = $uploadDirAbs . '/' . $new_name;
                if (move_uploaded_file($tmpName, $destPath)) {
                    $db_path = $uploadDirRel . '/' . $new_name;

                    $conn->begin_transaction();
                    try {
                        $stmtLam = $conn->prepare("
                            UPDATE lampiran_pengajuan
                            SET file_path = ?, status_validasi = 'Menunggu'
                            WHERE id_lampiran = ? AND id_pengajuan = ?
                        ");
                        if (!$stmtLam) {
                            throw new RuntimeException("Gagal menyiapkan update lampiran.");
                        }
                        $stmtLam->bind_param("sii", $db_path, $id_lam, $id_p);
                        $stmtLam->execute();
                        $stmtLam->close();

                        $stmtRev = $conn->prepare("UPDATE catatan_revisi SET is_resolved = 1 WHERE id_pengajuan = ?");
                        if (!$stmtRev) {
                            throw new RuntimeException("Gagal menyiapkan update catatan revisi.");
                        }
                        $stmtRev->bind_param("i", $id_p);
                        $stmtRev->execute();
                        $stmtRev->close();

                        $stmtSt = $conn->prepare("UPDATE pengajuan_surat SET id_status_terkini = 2 WHERE id_pengajuan = ? AND nim = ?");
                        if (!$stmtSt) {
                            throw new RuntimeException("Gagal menyiapkan update status pengajuan.");
                        }
                        $stmtSt->bind_param("is", $id_p, $nimMhs);
                        $stmtSt->execute();
                        $stmtSt->close();

                        $ketRev = "Mahasiswa mengunggah ulang dokumen revisi";
                        $stmtRiw = $conn->prepare("
                            INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                            VALUES (?, 2, ?, ?, NOW())
                        ");
                        if (!$stmtRiw) {
                            throw new RuntimeException("Gagal menyiapkan riwayat status.");
                        }
                        $stmtRiw->bind_param("iis", $id_p, $idUserMhs, $ketRev);
                        $stmtRiw->execute();
                        $stmtRiw->close();

                        $conn->commit();
                        header("Location: riwayat_pengajuan.php?id=" . $id_p . "&revisi_ok=1#detail-pengajuan");
                        exit;
                    } catch (Throwable $e) {
                        $conn->rollback();
                        if (is_file($destPath)) {
                            @unlink($destPath);
                        }
                        error_log("Gagal simpan revisi: " . $e->getMessage());
                        $errorMsg = "Gagal memperbarui status dokumen revisi.";
                    }
                } else {
                    $errorMsg = "Gagal memindahkan berkas revisi ke folder tujuan.";
                }
            }
        }
    }
}

// Daftar riwayat pengajuan mahasiswa
$daftar = [];
$stmtList = $conn->prepare("
    SELECT ps.*, js.nama_surat, sp.kode_status, sp.nama_status
    FROM pengajuan_surat ps
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    WHERE ps.nim = ?
    ORDER BY ps.tanggal_ajuan DESC, ps.id_pengajuan DESC
");
if ($stmtList) {
    $stmtList->bind_param("s", $nimMhs);
    $stmtList->execute();
    $resList = $stmtList->get_result();
    if ($resList instanceof mysqli_result) {
        while ($row = $resList->fetch_assoc()) {
            $daftar[] = $row;
        }
    }
    $stmtList->close();
}

$selected_id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($daftar[0]['id_pengajuan'] ?? 0);
$detail = null;
foreach ($daftar as $d) {
    if ((int) $d['id_pengajuan'] === $selected_id) {
        $detail = $d;
        break;
    }
}

require_once __DIR__ . '/../includes/sidebar_mahasiswa.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Riwayat pengajuan</h3>
    <p class="text-muted small mb-0">Pantau seluruh pengajuan surat Anda, lihat linimasa perubahan status, dan unduh surat yang telah terbit.</p>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif (isset($_GET['sukses'])): ?>
    <div class="alert alert-success py-2 small">Pengajuan surat berhasil dikirim dan masuk ke antrian verifikasi prodi.</div>
<?php elseif (isset($_GET['revisi_ok'])): ?>
    <div class="alert alert-success py-2 small">Dokumen revisi berhasil diunggah ulang dan diteruskan ke admin.</div>
<?php elseif (isset($_GET['survei_ok'])): ?>
    <div class="alert alert-success py-2 small">Terima kasih! Penilaian survei kepuasan layanan Anda telah tersimpan.</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card-clean p-3">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light small text-muted">
                        <tr>
                            <th>Kode antrian</th>
                            <th>Jenis surat</th>
                            <th>Tanggal ajuan</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="small">
                        <?php if (empty($daftar)): ?>
                            <tr><td colspan="5" class="text-center py-4 text-muted">Belum ada riwayat pengajuan.</td></tr>
                        <?php else: foreach ($daftar as $row):
                            $idRow = (int) $row['id_pengajuan'];
                            $stId = (int) $row['id_status_terkini'];
                            $st_cls = 'st-proses';
                            if ($stId === 7) $st_cls = 'st-selesai';
                            elseif ($stId === 3 || $stId === 8) $st_cls = 'st-revisi';
                            elseif ($stId === 1) $st_cls = 'st-baru';
                            $isSelected = ($idRow === $selected_id);
                            $active_row = $isSelected ? 'table-active' : '';
                        ?>
                        <tr class="<?= $active_row ?>">
                            <td class="fw-semibold"><?= htmlspecialchars((string) $row['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td><?= htmlspecialchars((string) $row['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                            <td class="text-muted"><?= htmlspecialchars((string) tgl_indo((string) $row['tanggal_ajuan']), ENT_QUOTES, 'UTF-8') ?></td>
                            <td><span class="badge-status <?= $st_cls ?>"><?= htmlspecialchars((string) $row['nama_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                            <td>
                                <a href="?id=<?= $idRow ?>#detail-pengajuan" class="btn btn-sm <?= $isSelected ? 'btn-teal py-1 px-2' : 'btn-link text-decoration-none fw-semibold p-0' ?>" style="<?= $isSelected ? '' : 'color:#147D7B;' ?>">
                                    <?= $isSelected ? 'Sedang dibuka' : 'Lihat' ?>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-lg-5" id="detail-pengajuan">
        <?php if ($detail):
            $id_p = (int) $detail['id_pengajuan'];
            $stDetail = (int) $detail['id_status_terkini'];

            $tlRows = [];
            $stmtTl = $conn->prepare("
                SELECT r.*, s.nama_status, u.username
                FROM riwayat_status_pengajuan r
                JOIN status_pengajuan s ON r.id_status = s.id_status
                JOIN users u ON r.id_user_aktor = u.id_user
                WHERE r.id_pengajuan = ?
                ORDER BY r.waktu_perubahan DESC, r.id_riwayat_status DESC
            ");
            if ($stmtTl) {
                $stmtTl->bind_param("i", $id_p);
                $stmtTl->execute();
                $resTl = $stmtTl->get_result();
                if ($resTl instanceof mysqli_result) {
                    while ($t = $resTl->fetch_assoc()) $tlRows[] = $t;
                }
                $stmtTl->close();
            }

            $docRows = [];
            $stmtDoc = $conn->prepare("
                SELECT lp.*, pd.nama_syarat
                FROM lampiran_pengajuan lp
                JOIN persyaratan_dokumen pd ON lp.id_syarat = pd.id_syarat
                WHERE lp.id_pengajuan = ?
                ORDER BY lp.id_lampiran ASC
            ");
            if ($stmtDoc) {
                $stmtDoc->bind_param("i", $id_p);
                $stmtDoc->execute();
                $resDoc = $stmtDoc->get_result();
                if ($resDoc instanceof mysqli_result) {
                    while ($dc = $resDoc->fetch_assoc()) $docRows[] = $dc;
                }
                $stmtDoc->close();
            }

            $rev = null;
            $stmtRev = $conn->prepare("SELECT * FROM catatan_revisi WHERE id_pengajuan = ? ORDER BY created_at DESC, id_revisi DESC LIMIT 1");
            if ($stmtRev) {
                $stmtRev->bind_param("i", $id_p);
                $stmtRev->execute();
                $resRev = $stmtRev->get_result();
                $rev = ($resRev instanceof mysqli_result) ? $resRev->fetch_assoc() : null;
                $stmtRev->close();
            }

            $fin = null;
            $stmtFin = $conn->prepare("SELECT * FROM dokumen_hasil_surat WHERE id_pengajuan = ? AND jenis_file = 'Final_TTD' ORDER BY versi DESC, id_dokumen DESC LIMIT 1");
            if ($stmtFin) {
                $stmtFin->bind_param("i", $id_p);
                $stmtFin->execute();
                $resFin = $stmtFin->get_result();
                $fin = ($resFin instanceof mysqli_result) ? $resFin->fetch_assoc() : null;
                $stmtFin->close();
            }
        ?>
        <div class="card-clean p-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small"><?= htmlspecialchars((string) $detail['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="badge-status <?= $stDetail === 7 ? 'st-selesai' : ($stDetail === 3 ? 'st-revisi' : 'st-proses') ?>">
                    <?= htmlspecialchars((string) $detail['nama_status'], ENT_QUOTES, 'UTF-8') ?>
                </span>
            </div>
            <h5 class="fw-bold mb-3"><?= htmlspecialchars((string) $detail['nama_surat'], ENT_QUOTES, 'UTF-8') ?></h5>

            <div class="fw-semibold small mb-2">Linimasa status</div>
            <div class="border-start border-2 ps-3 mb-3" style="border-color:#147D7B !important;">
                <?php foreach ($tlRows as $tl): ?>
                <div class="mb-2">
                    <div class="fw-semibold small"><?= htmlspecialchars((string) $tl['nama_status'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted" style="font-size:11px;">
                        <?= htmlspecialchars((string) waktu_indo((string) $tl['waktu_perubahan']), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) ($tl['keterangan'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="fw-semibold small mb-2">Dokumen terunggah</div>
            <?php foreach ($docRows as $doc): ?>
                <div class="d-flex justify-content-between align-items-center border rounded-3 px-3 py-2 mb-2 small">
                    <span class="text-truncate" style="max-width:210px;"><?= htmlspecialchars((string) $doc['nama_syarat'], ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if ($doc['status_validasi'] === 'Valid'): ?>
                        <span class="badge bg-success-subtle text-success">Valid</span>
                    <?php elseif ($doc['status_validasi'] === 'Ditolak'): ?>
                        <span class="badge bg-danger-subtle text-danger">Perlu Revisi</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning">Menunggu</span>
                    <?php endif; ?>
                </div>

                <?php if ($doc['status_validasi'] === 'Ditolak'): ?>
                <form method="POST" enctype="multipart/form-data" class="bg-light p-2 rounded-3 mb-2" id="revisi">
                    <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                    <input type="hidden" name="id_lampiran" value="<?= (int) $doc['id_lampiran'] ?>">
                    <div class="input-group input-group-sm">
                        <input type="file" name="file_revisi" class="form-control" accept=".pdf,.jpg,.jpeg,.png,.docx" required>
                        <button type="submit" name="upload_revisi" class="btn btn-danger">Unggah Ulang</button>
                    </div>
                </form>
                <?php endif; ?>
            <?php endforeach; ?>

            <div class="bg-light rounded-3 p-3 my-3 small">
                <div class="fw-semibold mb-1">Catatan petugas</div>
                <div class="text-muted">
                    <?= $rev ? htmlspecialchars((string) ($rev['pesan_revisi'] ?? ''), ENT_QUOTES, 'UTF-8') : 'Tidak ada catatan revisi. Dokumen lengkap dan sesuai.' ?>
                </div>
            </div>

            <?php if ($stDetail === 7 && $fin): ?>
                <a href="../<?= htmlspecialchars(ltrim((string) $fin['file_path'], '/'), ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-teal w-100">
                    <i class="bi bi-download me-1"></i> Unduh surat
                </a>
            <?php endif; ?>
        </div>

        <?php if ($stDetail === 7):
            $sudah_survei = null;
            $stmtSrv = $conn->prepare("SELECT * FROM survei_kepuasan_layanan WHERE id_pengajuan = ? AND id_user_mahasiswa = ? LIMIT 1");
            if ($stmtSrv) {
                $stmtSrv->bind_param("ii", $id_p, $idUserMhs);
                $stmtSrv->execute();
                $resSrv = $stmtSrv->get_result();
                $sudah_survei = ($resSrv instanceof mysqli_result) ? $resSrv->fetch_assoc() : null;
                $stmtSrv->close();
            }

            $aspekSurvei = [
                'skor_kecepatan'   => 'Kecepatan layanan pengurusan surat',
                'skor_kemudahan'   => 'Kemudahan prosedur pengajuan',
                'skor_kejelasan'   => 'Kejelasan informasi status pengajuan',
                'skor_keramahan'   => 'Keramahan dan responsivitas staf',
                'skor_ketepatan'   => 'Ketepatan hasil surat (data & format)',
                'skor_keseluruhan' => 'Kepuasan secara keseluruhan',
            ];
        ?>
        <div class="card-clean p-4">
            <h6 class="fw-bold mb-1">Survei kepuasan layanan</h6>
            <?php if ($sudah_survei): ?>
                <div class="small text-success fw-semibold mb-2">
                    <i class="bi bi-star-fill text-warning"></i> Terima kasih! Nilai rata-rata Anda: <?= htmlspecialchars((string) ($sudah_survei['rata_rata_skor'] ?? '5.00'), ENT_QUOTES, 'UTF-8') ?> / 5.00
                </div>
                <?php if (!empty($sudah_survei['saran_komentar'])): ?>
                    <div class="small text-muted">"<?= htmlspecialchars((string) $sudah_survei['saran_komentar'], ENT_QUOTES, 'UTF-8') ?>"</div>
                <?php endif; ?>
            <?php else: ?>
                <p class="text-muted small mb-3">Bantu kami meningkatkan kecepatan dan kualitas layanan surat prodi.</p>
                <form method="POST">
                    <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                    <?php $noAsp = 1; foreach ($aspekSurvei as $fieldName => $labelAsp): ?>
                    <div class="mb-2">
                        <label class="small fw-semibold d-block"><?= $noAsp++ ?>. <?= htmlspecialchars($labelAsp, ENT_QUOTES, 'UTF-8') ?></label>
                        <select name="<?= $fieldName ?>" class="form-select form-select-sm" required>
                            <option value="5">⭐⭐⭐⭐⭐ (5 - Sangat Puas)</option>
                            <option value="4">⭐⭐⭐⭐ (4 - Puas)</option>
                            <option value="3">⭐⭐⭐ (3 - Cukup)</option>
                            <option value="2">⭐⭐ (2 - Kurang)</option>
                            <option value="1">⭐ (1 - Sangat Kurang)</option>
                        </select>
                    </div>
                    <?php endforeach; ?>
                    <div class="mb-3 mt-2">
                        <label class="small fw-semibold">Saran atau komentar</label>
                        <textarea name="saran_komentar" class="form-control form-control-sm" rows="2" placeholder="Tuliskan masukan Anda di sini..."></textarea>
                    </div>
                    <button type="submit" name="kirim_survei" class="btn btn-orange w-100">Kirim penilaian</button>
                </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>