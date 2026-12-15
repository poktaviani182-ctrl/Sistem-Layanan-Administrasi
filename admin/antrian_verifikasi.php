<?php
require_once '../includes/auth_admin.php';

$idUserAdmin = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));
$nipStaf     = (string) ($nip ?? ($_SESSION['username'] ?? ''));
$idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;

$errorMsg = '';

function verifikasi_pengajuan_in_scope(mysqli $conn, int $idPengajuan, ?int $idProdiStaf): bool
{
    if ($idPengajuan <= 0) {
        return false;
    }
    if ($idProdiStaf === null) {
        $stmt = $conn->prepare("SELECT 1 FROM pengajuan_surat WHERE id_pengajuan = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("i", $idPengajuan);
    } else {
        $stmt = $conn->prepare("
            SELECT 1
            FROM pengajuan_surat ps
            JOIN mahasiswa m ON ps.nim = m.nim
            WHERE ps.id_pengajuan = ? AND m.id_prodi = ?
            LIMIT 1
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("ii", $idPengajuan, $idProdiStaf);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $ok = ($res instanceof mysqli_result) && $res->num_rows > 0;
    $stmt->close();
    return $ok;
}

// 1. Aksi Validasi per Dokumen (Valid / Tolak) via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_validasi_doc'])) {
    $id_lam = (int) ($_POST['id_lampiran'] ?? 0);
    $id_p   = (int) ($_POST['id_pengajuan'] ?? 0);
    $st_doc = (($_POST['status_doc'] ?? '') === 'Valid') ? 'Valid' : 'Ditolak';

    if ($id_lam <= 0 || $id_p <= 0 || !verifikasi_pengajuan_in_scope($conn, $id_p, $idProdiStaf)) {
        $errorMsg = "Pengajuan atau dokumen tidak ditemukan dalam cakupan program studi Anda.";
    } else {
        $stmtDoc = $conn->prepare(
            "UPDATE lampiran_pengajuan SET status_validasi = ?, nip_staf_validator = ? WHERE id_lampiran = ? AND id_pengajuan = ?"
        );
        if ($stmtDoc) {
            $stmtDoc->bind_param("ssii", $st_doc, $nipStaf, $id_lam, $id_p);
            if (!$stmtDoc->execute()) {
                error_log("Gagal update status lampiran: " . $stmtDoc->error);
                $errorMsg = "Gagal memperbarui status validasi dokumen.";
            }
            $stmtDoc->close();
        }
    }

    if ($errorMsg === '') {
        header("Location: antrian_verifikasi.php?id=" . $id_p);
        exit;
    }
}

// 2. Aksi Form Kanan: Minta Revisi ATAU Teruskan ke Kaprodi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan']) && !isset($_POST['aksi_validasi_doc'])) {
    $id_p    = (int) $_POST['id_pengajuan'];
    $catatan = trim($_POST['catatan_revisi'] ?? '');

    if (!verifikasi_pengajuan_in_scope($conn, $id_p, $idProdiStaf)) {
        $errorMsg = "Pengajuan tidak ditemukan atau berada di luar cakupan program studi Anda.";
    } else {
        $stmtInfo = $conn->prepare("
            SELECT ps.kode_antrian, js.nama_surat, u.id_user AS id_u_mhs
            FROM pengajuan_surat ps
            JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
            JOIN mahasiswa m ON ps.nim = m.nim
            JOIN users u ON m.nim = u.username
            WHERE ps.id_pengajuan = ?
            LIMIT 1
        ");
        $info_m = null;
        if ($stmtInfo) {
            $stmtInfo->bind_param("i", $id_p);
            $stmtInfo->execute();
            $resInfo = $stmtInfo->get_result();
            $info_m = ($resInfo instanceof mysqli_result) ? $resInfo->fetch_assoc() : null;
            $stmtInfo->close();
        }

        $id_u_mhs = (int) ($info_m['id_u_mhs'] ?? 0);

        if (isset($_POST['btn_revisi'])) {
            $pesan_rev = $catatan !== ''
                ? $catatan
                : 'Terdapat dokumen persyaratan yang belum sesuai. Silakan unggah ulang dokumen yang ditolak.';

            $okAll = true;

            $stmtUpd = $conn->prepare("UPDATE pengajuan_surat SET id_status_terkini = 3 WHERE id_pengajuan = ?");
            if ($stmtUpd) {
                $stmtUpd->bind_param("i", $id_p);
                if (!$stmtUpd->execute()) {
                    error_log("Gagal update status revisi: " . $stmtUpd->error);
                    $okAll = false;
                }
                $stmtUpd->close();
            } else {
                $okAll = false;
            }

            $stmtRev = $conn->prepare(
                "INSERT INTO catatan_revisi (id_pengajuan, id_user_aktor, pesan_revisi, is_resolved, created_at)
                 VALUES (?, ?, ?, 0, NOW())"
            );
            if ($stmtRev) {
                $stmtRev->bind_param("iis", $id_p, $idUserAdmin, $pesan_rev);
                if (!$stmtRev->execute()) {
                    error_log("Gagal insert catatan revisi: " . $stmtRev->error);
                    $okAll = false;
                }
                $stmtRev->close();
            } else {
                $okAll = false;
            }

            $ketRiwayat = "Admin meminta revisi: " . $pesan_rev;
            $stmtRsp = $conn->prepare(
                "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                 VALUES (?, 3, ?, ?, NOW())"
            );
            if ($stmtRsp) {
                $stmtRsp->bind_param("iis", $id_p, $idUserAdmin, $ketRiwayat);
                if (!$stmtRsp->execute()) {
                    error_log("Gagal insert riwayat revisi: " . $stmtRsp->error);
                    $okAll = false;
                }
                $stmtRsp->close();
            } else {
                $okAll = false;
            }

            if ($id_u_mhs > 0) {
                $judulNotif = "Dokumen perlu revisi";
                $stmtNotif = $conn->prepare(
                    "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at)
                     VALUES (?, ?, ?, ?, 'Web', 0, NOW())"
                );
                if ($stmtNotif) {
                    $stmtNotif->bind_param("iiss", $id_u_mhs, $id_p, $judulNotif, $pesan_rev);
                    if (!$stmtNotif->execute()) {
                        error_log("Gagal insert notifikasi revisi: " . $stmtNotif->error);
                    }
                    $stmtNotif->close();
                }
            }

            if ($okAll) {
                header("Location: antrian_verifikasi.php?msg=revisi");
                exit;
            }
            $errorMsg = "Terjadi kendala saat menyimpan permintaan revisi.";
        }

        if (isset($_POST['btn_teruskan'])) {
            $adaDokBermasalah = false;
            $stmtCekDoc = $conn->prepare("
                SELECT COUNT(*) AS bermasalah
                FROM lampiran_pengajuan
                WHERE id_pengajuan = ?
                  AND (status_validasi IS NULL OR status_validasi <> 'Valid')
            ");
            if ($stmtCekDoc) {
                $stmtCekDoc->bind_param("i", $id_p);
                $stmtCekDoc->execute();
                $resCekDoc = $stmtCekDoc->get_result();
                if ($resCekDoc instanceof mysqli_result && ($rowCekDoc = $resCekDoc->fetch_assoc())) {
                    $adaDokBermasalah = ((int) ($rowCekDoc['bermasalah'] ?? 0)) > 0;
                }
                $stmtCekDoc->close();
            }

            if ($adaDokBermasalah) {
                $errorMsg = "Tidak dapat meneruskan ke Kaprodi sebelum seluruh dokumen berstatus Valid.";
            } else {
                $okAll = true;

                $stmtUpd = $conn->prepare("UPDATE pengajuan_surat SET id_status_terkini = 5 WHERE id_pengajuan = ?");
                if ($stmtUpd) {
                    $stmtUpd->bind_param("i", $id_p);
                    if (!$stmtUpd->execute()) {
                        error_log("Gagal update status teruskan: " . $stmtUpd->error);
                        $okAll = false;
                    }
                    $stmtUpd->close();
                } else {
                    $okAll = false;
                }

                $ketRiwayat = "Berkas valid, draf surat diteruskan ke Kaprodi";
                $stmtRsp = $conn->prepare(
                    "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                     VALUES (?, 5, ?, ?, NOW())"
                );
                if ($stmtRsp) {
                    $stmtRsp->bind_param("iis", $id_p, $idUserAdmin, $ketRiwayat);
                    if (!$stmtRsp->execute()) {
                        error_log("Gagal insert riwayat teruskan: " . $stmtRsp->error);
                        $okAll = false;
                    }
                    $stmtRsp->close();
                } else {
                    $okAll = false;
                }

                if ($id_u_mhs > 0 && $info_m) {
                    $judulNotif = "Menunggu tanda tangan Kaprodi";
                    $pesanNotif = "Draf {$info_m['nama_surat']} ({$info_m['kode_antrian']}) telah lolos verifikasi admin dan diteruskan ke Kaprodi.";
                    $stmtNotif = $conn->prepare(
                        "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at)
                         VALUES (?, ?, ?, ?, 'Web', 0, NOW())"
                    );
                    if ($stmtNotif) {
                        $stmtNotif->bind_param("iiss", $id_u_mhs, $id_p, $judulNotif, $pesanNotif);
                        if (!$stmtNotif->execute()) {
                            error_log("Gagal insert notifikasi teruskan: " . $stmtNotif->error);
                        }
                        $stmtNotif->close();
                    }
                }

                if ($okAll) {
                    header("Location: antrian_verifikasi.php?msg=teruskan");
                    exit;
                }
                $errorMsg = "Terjadi kendala saat meneruskan pengajuan ke Kaprodi.";
            }
        }
    }
}

// Hitung jumlah per filter pill
$cnt = [
    'semua'          => 0,
    'mendesak'       => 0,
    'sangat_mendesak'=> 0,
    'perlu_revisi'   => 0,
];
if ($idProdiStaf !== null) {
    $stmtCnt = $conn->prepare("
        SELECT
            COUNT(*) AS semua,
            SUM(CASE WHEN ps.tingkat_urgensi = 'Mendesak' THEN 1 ELSE 0 END) AS mendesak,
            SUM(CASE WHEN ps.tingkat_urgensi = 'Sangat Mendesak' THEN 1 ELSE 0 END) AS sangat_mendesak,
            SUM(CASE WHEN ps.id_status_terkini = 3 THEN 1 ELSE 0 END) AS perlu_revisi
        FROM pengajuan_surat ps
        JOIN mahasiswa m ON ps.nim = m.nim
        WHERE ps.id_status_terkini IN (1, 2, 3) AND m.id_prodi = ?
    ");
    if ($stmtCnt) {
        $stmtCnt->bind_param("i", $idProdiStaf);
        $stmtCnt->execute();
        $resCnt = $stmtCnt->get_result();
        if ($resCnt instanceof mysqli_result && ($rowCnt = $resCnt->fetch_assoc())) {
            $cnt = $rowCnt;
        }
        $stmtCnt->close();
    }
} else {
    $stmtCnt = $conn->prepare("
        SELECT
            COUNT(*) AS semua,
            SUM(CASE WHEN tingkat_urgensi = 'Mendesak' THEN 1 ELSE 0 END) AS mendesak,
            SUM(CASE WHEN tingkat_urgensi = 'Sangat Mendesak' THEN 1 ELSE 0 END) AS sangat_mendesak,
            SUM(CASE WHEN id_status_terkini = 3 THEN 1 ELSE 0 END) AS perlu_revisi
        FROM pengajuan_surat
        WHERE id_status_terkini IN (1, 2, 3)
    ");
    if ($stmtCnt) {
        $stmtCnt->execute();
        $resCnt = $stmtCnt->get_result();
        if ($resCnt instanceof mysqli_result && ($rowCnt = $resCnt->fetch_assoc())) {
            $cnt = $rowCnt;
        }
        $stmtCnt->close();
    }
}

$filter = $_GET['filter'] ?? 'semua';
if (!in_array($filter, ['semua', 'mendesak', 'sangat', 'revisi'], true)) {
    $filter = 'semua';
}

$where = "ps.id_status_terkini IN (1, 2, 3)";
if ($filter === 'mendesak') {
    $where .= " AND ps.tingkat_urgensi = 'Mendesak'";
} elseif ($filter === 'sangat') {
    $where .= " AND ps.tingkat_urgensi = 'Sangat Mendesak'";
} elseif ($filter === 'revisi') {
    $where .= " AND ps.id_status_terkini = 3";
}
if ($idProdiStaf !== null) {
    $where .= " AND m.id_prodi = ?";
}

$antrian = [];
$sqlList = "
    SELECT ps.*, m.nama_lengkap, m.nim, p.kode_prodi, js.nama_surat
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    WHERE $where
    ORDER BY FIELD(ps.tingkat_urgensi, 'Sangat Mendesak', 'Mendesak', 'Normal'), ps.tanggal_dibutuhkan ASC
";
$stmtList = $conn->prepare($sqlList);
if ($stmtList) {
    if ($idProdiStaf !== null) {
        $stmtList->bind_param("i", $idProdiStaf);
    }
    $stmtList->execute();
    $resList = $stmtList->get_result();
    if ($resList instanceof mysqli_result) {
        while ($r = $resList->fetch_assoc()) {
            $antrian[] = $r;
        }
    }
    $stmtList->close();
}

$selected_id = isset($_GET['id']) ? (int) $_GET['id'] : ($antrian[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($antrian as $a) {
    if ((int) $a['id_pengajuan'] === $selected_id) {
        $aktif = $a;
        break;
    }
}

$docsList = [];
if ($aktif) {
    $id_p_aktif = (int) $aktif['id_pengajuan'];
    $stmtDocs = $conn->prepare("
        SELECT lp.*, pd.nama_syarat
        FROM lampiran_pengajuan lp
        JOIN persyaratan_dokumen pd ON lp.id_syarat = pd.id_syarat
        WHERE lp.id_pengajuan = ?
        ORDER BY lp.id_lampiran ASC
    ");
    if ($stmtDocs) {
        $stmtDocs->bind_param("i", $id_p_aktif);
        $stmtDocs->execute();
        $resDocs = $stmtDocs->get_result();
        if ($resDocs instanceof mysqli_result) {
            while ($d = $resDocs->fetch_assoc()) {
                $docsList[] = $d;
            }
        }
        $stmtDocs->close();
    }
}

require_once '../includes/sidebar_admin.php';
?>

<div class="mb-3">
    <h3 class="fw-bold mb-1">Antrian verifikasi</h3>
    <p class="text-muted small mb-0">Periksa kelengkapan dokumen mahasiswa sebelum meneruskan draf ke Kaprodi.</p>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'teruskan'): ?>
    <div class="alert alert-success py-2 small">Pengajuan berhasil diverifikasi dan diteruskan ke Kaprodi.</div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'revisi'): ?>
    <div class="alert alert-warning py-2 small">Permintaan revisi telah dikirim ke mahasiswa.</div>
<?php endif; ?>

<!-- Filter Pills -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="?filter=semua" class="filter-pill <?= $filter === 'semua' ? 'active' : '' ?>">Semua (<?= (int) ($cnt['semua'] ?? 0) ?>)</a>
    <a href="?filter=mendesak" class="filter-pill <?= $filter === 'mendesak' ? 'active' : '' ?>">Mendesak (<?= (int) ($cnt['mendesak'] ?? 0) ?>)</a>
    <a href="?filter=sangat" class="filter-pill <?= $filter === 'sangat' ? 'active' : '' ?>">Sangat mendesak (<?= (int) ($cnt['sangat_mendesak'] ?? 0) ?>)</a>
    <a href="?filter=revisi" class="filter-pill <?= $filter === 'revisi' ? 'active' : '' ?>">Perlu revisi (<?= (int) ($cnt['perlu_revisi'] ?? 0) ?>)</a>
</div>

<div class="row g-4">
    <!-- Kolom Kiri: Daftar Antrian -->
    <div class="col-lg-5">
        <?php if (empty($antrian)): ?>
            <div class="card-clean p-4 text-center text-muted small">Tidak ada pengajuan pada kategori ini.</div>
        <?php else: foreach ($antrian as $item):
            $is_act = ((int) $item['id_pengajuan'] === $selected_id) ? 'active' : '';
            if ((int) $item['id_status_terkini'] === 3) {
                $b_cls = 'urg-revisi'; $b_txt = 'Perlu revisi';
            } elseif ($item['tingkat_urgensi'] === 'Sangat Mendesak') {
                $b_cls = 'urg-sangat'; $b_txt = 'Sangat mendesak';
            } elseif ($item['tingkat_urgensi'] === 'Mendesak') {
                $b_cls = 'urg-mendesak'; $b_txt = 'Mendesak';
            } else {
                $b_cls = 'urg-normal'; $b_txt = 'Normal';
            }
        ?>
        <div class="card-queue mb-3 d-flex justify-content-between align-items-center <?= $is_act ?>">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) $item['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge-urg <?= $b_cls ?>"><?= htmlspecialchars((string) $b_txt, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="fw-bold text-dark"><?= htmlspecialchars((string) $item['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted small"><?= htmlspecialchars((string) $item['nama_surat'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <a href="?filter=<?= urlencode($filter) ?>&id=<?= (int) $item['id_pengajuan'] ?>" class="btn <?= $is_act ? 'btn-teal' : 'btn-outline-secondary' ?> btn-sm px-3">
                Verifikasi
            </a>
        </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Kolom Kanan: Detail Verifikasi Dokumen -->
    <div class="col-lg-7">
        <?php if ($aktif):
            $id_p = (int) $aktif['id_pengajuan'];
        ?>
        <div class="card-clean p-4">
            <div class="text-muted small mb-1"><?= htmlspecialchars((string) $aktif['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></div>
            <h5 class="fw-bold mb-1">Detail verifikasi</h5>
            <div class="text-muted small mb-4">
                <?= htmlspecialchars((string) $aktif['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?> (NIM <?= htmlspecialchars((string) $aktif['nim'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $aktif['kode_prodi'], ENT_QUOTES, 'UTF-8') ?>) &bull; Dibutuhkan <?= htmlspecialchars((string) tgl_indo((string) $aktif['tanggal_dibutuhkan']), ENT_QUOTES, 'UTF-8') ?>
            </div>

            <div class="fw-semibold small mb-3">Daftar periksa dokumen</div>

            <?php if (empty($docsList)): ?>
                <div class="alert alert-light border small text-muted">Tidak ada lampiran dokumen pada pengajuan ini.</div>
            <?php else: foreach ($docsList as $doc):
                $st = (string) ($doc['status_validasi'] ?? 'Menunggu');
                $card_style = ($st === 'Ditolak') ? 'background:#FEF2F2;border-color:#FECACA;' : '';
                $badge_st = ($st === 'Valid') ? 'bg-success-subtle text-success' : (($st === 'Ditolak') ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning');
            ?>
            <div class="border rounded-3 p-3 mb-3" style="<?= $card_style ?>">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-semibold small"><?= htmlspecialchars((string) $doc['nama_syarat'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge <?= $badge_st ?>"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-2">
                    <a href="../<?= htmlspecialchars((string) $doc['file_path'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="small text-decoration-none" style="color:#147D7B;">
                        <i class="bi bi-file-earmark-pdf me-1"></i><?= htmlspecialchars(basename((string) $doc['file_path']), ENT_QUOTES, 'UTF-8') ?>
                    </a>
                    <div class="d-flex gap-1">
                        <form method="POST" class="m-0">
                            <input type="hidden" name="aksi_validasi_doc" value="1">
                            <input type="hidden" name="id_lampiran" value="<?= (int) $doc['id_lampiran'] ?>">
                            <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                            <input type="hidden" name="status_doc" value="Valid">
                            <button type="submit" class="btn btn-sm <?= $st === 'Valid' ? 'btn-success' : 'btn-outline-success' ?>">Valid</button>
                        </form>
                        <form method="POST" class="m-0">
                            <input type="hidden" name="aksi_validasi_doc" value="1">
                            <input type="hidden" name="id_lampiran" value="<?= (int) $doc['id_lampiran'] ?>">
                            <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                            <input type="hidden" name="status_doc" value="Ditolak">
                            <button type="submit" class="btn btn-sm <?= $st === 'Ditolak' ? 'btn-danger' : 'btn-outline-danger' ?>">Tolak</button>
                        </form>
                    </div>
                </div>
            </div>
            <?php endforeach; endif; ?>

            <form method="POST" class="mt-4 pt-3 border-top">
                <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Catatan Admin / Alasan Revisi (jika ada dokumen ditolak)</label>
                    <input type="text" name="catatan_revisi" class="form-control form-control-sm" placeholder="Contoh: Surat permohonan instansi belum bertanda tangan dan berstempel resmi...">
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" name="btn_revisi" class="btn btn-outline-secondary w-50 fw-semibold">Minta revisi</button>
                    <button type="submit" name="btn_teruskan" class="btn btn-teal w-50">Teruskan ke Kaprodi</button>
                </div>
            </form>
        </div>
        <?php else: ?>
        <div class="card-clean p-5 text-center text-muted">Pilih salah satu pengajuan di sebelah kiri untuk memverifikasi berkas.</div>
        <?php endif; ?>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>