<?php
require_once __DIR__ . '/../includes/auth_kaprodi.php';

$id_user_kaprodi  = (int) ($id_user ?? 0);
$id_prodi_kaprodi = (int) ($id_prodi_kaprodi ?? 0);

function redirect_persetujuan(string $msg, int $idPengajuan = 0): void
{
    $allowed = ['approved', 'revised', 'rejected', 'invalid', 'error', 'file_error'];
    $safe_msg = in_array($msg, $allowed, true) ? $msg : 'error';
    $url = 'persetujuan.php?msg=' . rawurlencode($safe_msg);
    if ($idPengajuan > 0) {
        $url .= '&id=' . $idPengajuan;
    }
    header('Location: ' . $url);
    exit;
}

function kaprodi_validate_signed_file(string $tmpPath, string $ext, int $fileSize, int $maxBytes = 10485760): bool
{
    if ($fileSize <= 0 || $fileSize > $maxBytes) {
        return false;
    }

    $allowedExt = ['pdf', 'doc', 'docx'];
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
        'doc'  => ['application/msword', 'application/x-ole-storage', 'application/octet-stream'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    return isset($mimeMap[$ext]) && in_array($mime, $mimeMap[$ext], true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan'])) {
    $id_p    = (int) $_POST['id_pengajuan'];
    $catatan = trim((string) ($_POST['catatan_revisi'] ?? ''));

    if ($id_p <= 0 || $id_user_kaprodi <= 0 || $id_prodi_kaprodi <= 0) {
        redirect_persetujuan('invalid');
    }

    $stmt_info = $conn->prepare("
        SELECT
            ps.id_pengajuan,
            ps.kode_antrian,
            ps.id_status_terkini,
            js.nama_surat,
            js.selesai_di_prodi,
            m.nim,
            m.id_prodi,
            u_mhs.id_user AS id_user_mhs
        FROM pengajuan_surat ps
        JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
        JOIN mahasiswa m ON ps.nim = m.nim
        LEFT JOIN users u_mhs ON m.nim = u_mhs.username AND u_mhs.is_active = 1
        WHERE ps.id_pengajuan = ? AND m.id_prodi = ?
        LIMIT 1
    ");
    if (!$stmt_info) {
        redirect_persetujuan('error', $id_p);
    }
    $stmt_info->bind_param("ii", $id_p, $id_prodi_kaprodi);
    $stmt_info->execute();
    $res_info = $stmt_info->get_result();
    $info = ($res_info instanceof mysqli_result) ? $res_info->fetch_assoc() : null;
    $stmt_info->close();

    if (!$info || (int) $info['id_status_terkini'] !== 5) {
        redirect_persetujuan('invalid', $id_p);
    }

    $kode_prodi = (string) ($kaprodi['kode_prodi'] ?? '');
    $nama_dosen = (string) ($kaprodi['nama_dosen'] ?? '');
    $id_u_mhs   = (int) ($info['id_user_mhs'] ?? 0);
    $nama_surat = (string) $info['nama_surat'];
    $kode_ant   = (string) $info['kode_antrian'];

    if (isset($_POST['btn_kirim_ttd'])) {
        if (
            empty($_FILES['file_ttd']['name']) ||
            (int) ($_FILES['file_ttd']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        ) {
            redirect_persetujuan('file_error', $id_p);
        }

        $tmpName  = (string) ($_FILES['file_ttd']['tmp_name'] ?? '');
        $fileSize = (int) ($_FILES['file_ttd']['size'] ?? 0);
        $ext      = strtolower(pathinfo((string) $_FILES['file_ttd']['name'], PATHINFO_EXTENSION));

        if (!kaprodi_validate_signed_file($tmpName, $ext, $fileSize)) {
            redirect_persetujuan('file_error', $id_p);
        }

        $nextVersi = 1;
        $stmtVer = $conn->prepare("
            SELECT COALESCE(MAX(versi), 0) + 1 AS next_versi
            FROM dokumen_hasil_surat
            WHERE id_pengajuan = ? AND jenis_file = 'Final_TTD'
        ");
        if ($stmtVer) {
            $stmtVer->bind_param("i", $id_p);
            $stmtVer->execute();
            $resVer = $stmtVer->get_result();
            if ($resVer instanceof mysqli_result && ($rowVer = $resVer->fetch_assoc())) {
                $nextVersi = max(1, (int) ($rowVer['next_versi'] ?? 1));
            }
            $stmtVer->close();
        }

        $uploadDirRel = 'uploads/hasil';
        $uploadDirAbs = __DIR__ . '/../' . $uploadDirRel;
        if (!is_dir($uploadDirAbs) && !mkdir($uploadDirAbs, 0775, true) && !is_dir($uploadDirAbs)) {
            redirect_persetujuan('error', $id_p);
        }

        $safeName  = 'surat_' . $id_p . '_ttd_kaprodi_v' . $nextVersi . '_' . time() . '.' . $ext;
        $targetAbs = $uploadDirAbs . '/' . $safeName;
        $targetRel = $uploadDirRel . '/' . $safeName;

        if (!move_uploaded_file($tmpName, $targetAbs)) {
            redirect_persetujuan('error', $id_p);
        }

        $status_baru = ((int) $info['selesai_di_prodi'] === 1) ? 7 : 6;
        $ket_status  = ($status_baru === 7)
            ? "Berkas bertanda tangan dikirim oleh Kaprodi {$kode_prodi} ({$nama_dosen}) (v{$nextVersi})"
            : "Berkas bertanda tangan dikirim oleh Kaprodi {$kode_prodi} ({$nama_dosen}) (v{$nextVersi}), diteruskan ke Disposisi Sinergi";

        $judul_notif = ($status_baru === 7)
            ? "Surat Selesai Diterbitkan"
            : "Surat Bertanda Tangan Dikirim Kaprodi";
        $pesan_notif = ($status_baru === 7)
            ? "Pengajuan {$nama_surat} ({$kode_ant}) telah ditandatangani dan selesai diproses oleh Ketua Program Studi."
            : "Pengajuan {$nama_surat} ({$kode_ant}) telah ditandatangani Kaprodi dan diteruskan untuk proses Disposisi Sinergi.";

        $conn->begin_transaction();
        try {
            $stmt_doc = $conn->prepare("
                INSERT INTO dokumen_hasil_surat (id_pengajuan, id_user_aktor, jenis_file, versi, file_path, uploaded_at)
                VALUES (?, ?, 'Final_TTD', ?, ?, NOW())
            ");
            if (!$stmt_doc) {
                throw new RuntimeException('Gagal menyiapkan dokumen hasil surat.');
            }
            $stmt_doc->bind_param("iiis", $id_p, $id_user_kaprodi, $nextVersi, $targetRel);
            $stmt_doc->execute();
            $stmt_doc->close();

            $stmt_upd = $conn->prepare("
                UPDATE pengajuan_surat
                SET id_status_terkini = ?
                WHERE id_pengajuan = ? AND id_status_terkini = 5
            ");
            if (!$stmt_upd) {
                throw new RuntimeException('Gagal menyiapkan update status.');
            }
            $stmt_upd->bind_param("ii", $status_baru, $id_p);
            $stmt_upd->execute();
            $affected = $stmt_upd->affected_rows;
            $stmt_upd->close();

            if ($affected !== 1) {
                throw new RuntimeException('Status pengajuan tidak berubah.');
            }

            $stmt_sin = $conn->prepare("
                UPDATE pencatatan_sinergi
                SET waktu_ttd_kaprodi = COALESCE(waktu_ttd_kaprodi, NOW()),
                    status_sinergi = CASE
                        WHEN status_sinergi = 'Menunggu TTD' THEN 'Ditandatangani'
                        ELSE status_sinergi
                    END
                WHERE id_pengajuan = ?
            ");
            if ($stmt_sin) {
                $stmt_sin->bind_param("i", $id_p);
                $stmt_sin->execute();
                $stmt_sin->close();
            }

            $stmt_riw = $conn->prepare("
                INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                VALUES (?, ?, ?, ?, NOW())
            ");
            if (!$stmt_riw) {
                throw new RuntimeException('Gagal menyiapkan riwayat status.');
            }
            $stmt_riw->bind_param("iiis", $id_p, $status_baru, $id_user_kaprodi, $ket_status);
            $stmt_riw->execute();
            $stmt_riw->close();

            if ($id_u_mhs > 0) {
                $stmt_not = $conn->prepare("
                    INSERT INTO notifikasi (id_user, id_pengajuan, channel, judul, pesan, is_read, created_at)
                    VALUES (?, ?, 'Web', ?, ?, 0, NOW())
                ");
                if ($stmt_not) {
                    $stmt_not->bind_param("iiss", $id_u_mhs, $id_p, $judul_notif, $pesan_notif);
                    $stmt_not->execute();
                    $stmt_not->close();
                }
            }

            $conn->commit();
            redirect_persetujuan('approved');
        } catch (Throwable $e) {
            $conn->rollback();
            if (is_file($targetAbs)) {
                @unlink($targetAbs);
            }
            redirect_persetujuan('error', $id_p);
        }
    }

    if (isset($_POST['btn_revisi'])) {
        $status_rev = 3;
        $pesan_rev  = ($catatan !== '')
            ? $catatan
            : 'Berkas draf dikembalikan oleh Kaprodi untuk diperbaiki oleh admin/pengaju.';
        $ket_riw    = "Kaprodi meminta revisi: {$pesan_rev}";
        $judul_rev  = "Permohonan Revisi Surat";
        $pesan_not  = "Pengajuan {$nama_surat} ({$kode_ant}) dikembalikan untuk revisi: {$pesan_rev}";

        $conn->begin_transaction();
        try {
            $stmt_upd = $conn->prepare("
                UPDATE pengajuan_surat
                SET id_status_terkini = ?
                WHERE id_pengajuan = ? AND id_status_terkini = 5
            ");
            if (!$stmt_upd) {
                throw new RuntimeException('Gagal menyiapkan update revisi.');
            }
            $stmt_upd->bind_param("ii", $status_rev, $id_p);
            $stmt_upd->execute();
            $affected = $stmt_upd->affected_rows;
            $stmt_upd->close();

            if ($affected !== 1) {
                throw new RuntimeException('Status revisi tidak berubah.');
            }

            $stmt_rev = $conn->prepare("
                INSERT INTO catatan_revisi (id_pengajuan, id_user_aktor, pesan_revisi, is_resolved, created_at)
                VALUES (?, ?, ?, 0, NOW())
            ");
            if (!$stmt_rev) {
                throw new RuntimeException('Gagal menyimpan catatan revisi.');
            }
            $stmt_rev->bind_param("iis", $id_p, $id_user_kaprodi, $pesan_rev);
            $stmt_rev->execute();
            $stmt_rev->close();

            $stmt_riw = $conn->prepare("
                INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                VALUES (?, ?, ?, ?, NOW())
            ");
            if (!$stmt_riw) {
                throw new RuntimeException('Gagal menyimpan riwayat revisi.');
            }
            $stmt_riw->bind_param("iiis", $id_p, $status_rev, $id_user_kaprodi, $ket_riw);
            $stmt_riw->execute();
            $stmt_riw->close();

            if ($id_u_mhs > 0) {
                $stmt_not = $conn->prepare("
                    INSERT INTO notifikasi (id_user, id_pengajuan, channel, judul, pesan, is_read, created_at)
                    VALUES (?, ?, 'Web', ?, ?, 0, NOW())
                ");
                if ($stmt_not) {
                    $stmt_not->bind_param("iiss", $id_u_mhs, $id_p, $judul_rev, $pesan_not);
                    $stmt_not->execute();
                    $stmt_not->close();
                }
            }

            $conn->commit();
            redirect_persetujuan('revised');
        } catch (Throwable $e) {
            $conn->rollback();
            redirect_persetujuan('error', $id_p);
        }
    }

    if (isset($_POST['btn_tolak'])) {
        $status_tolak = 8;
        $alasan_tolak = ($catatan !== '')
            ? $catatan
            : 'Pengajuan ditolak oleh Ketua Program Studi.';
        $ket_riw      = "Ditolak oleh Kaprodi {$kode_prodi} ({$nama_dosen}): {$alasan_tolak}";
        $judul_tolak  = "Pengajuan Surat Ditolak";
        $pesan_not    = "Pengajuan {$nama_surat} ({$kode_ant}) ditolak oleh Kaprodi: {$alasan_tolak}";

        $conn->begin_transaction();
        try {
            $stmt_upd = $conn->prepare("
                UPDATE pengajuan_surat
                SET id_status_terkini = ?
                WHERE id_pengajuan = ? AND id_status_terkini = 5
            ");
            if (!$stmt_upd) {
                throw new RuntimeException('Gagal menyiapkan update penolakan.');
            }
            $stmt_upd->bind_param("ii", $status_tolak, $id_p);
            $stmt_upd->execute();
            $affected = $stmt_upd->affected_rows;
            $stmt_upd->close();

            if ($affected !== 1) {
                throw new RuntimeException('Status penolakan tidak berubah.');
            }

            $stmt_rev = $conn->prepare("
                INSERT INTO catatan_revisi (id_pengajuan, id_user_aktor, pesan_revisi, is_resolved, created_at)
                VALUES (?, ?, ?, 0, NOW())
            ");
            if ($stmt_rev) {
                $stmt_rev->bind_param("iis", $id_p, $id_user_kaprodi, $alasan_tolak);
                $stmt_rev->execute();
                $stmt_rev->close();
            }

            $stmt_riw = $conn->prepare("
                INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                VALUES (?, ?, ?, ?, NOW())
            ");
            if (!$stmt_riw) {
                throw new RuntimeException('Gagal menyimpan riwayat penolakan.');
            }
            $stmt_riw->bind_param("iiis", $id_p, $status_tolak, $id_user_kaprodi, $ket_riw);
            $stmt_riw->execute();
            $stmt_riw->close();

            if ($id_u_mhs > 0) {
                $stmt_not = $conn->prepare("
                    INSERT INTO notifikasi (id_user, id_pengajuan, channel, judul, pesan, is_read, created_at)
                    VALUES (?, ?, 'Web', ?, ?, 0, NOW())
                ");
                if ($stmt_not) {
                    $stmt_not->bind_param("iiss", $id_u_mhs, $id_p, $judul_tolak, $pesan_not);
                    $stmt_not->execute();
                    $stmt_not->close();
                }
            }

            $conn->commit();
            redirect_persetujuan('rejected');
        } catch (Throwable $e) {
            $conn->rollback();
            redirect_persetujuan('error', $id_p);
        }
    }

    redirect_persetujuan('invalid', $id_p);
}

$antrian = [];
$stmt_antrian = $conn->prepare("
    SELECT
        ps.id_pengajuan,
        ps.kode_antrian,
        ps.nama_instansi_manual,
        ps.tanggal_dibutuhkan,
        ps.tingkat_urgensi,
        m.nim,
        m.nama_lengkap,
        m.angkatan,
        js.nama_surat,
        js.kode_surat,
        im.nama_instansi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    LEFT JOIN instansi_mitra im ON ps.id_instansi = im.id_instansi
    WHERE m.id_prodi = ? AND ps.id_status_terkini = 5
    ORDER BY FIELD(ps.tingkat_urgensi, 'Sangat Mendesak', 'Mendesak', 'Normal'), ps.tanggal_dibutuhkan ASC, ps.id_pengajuan ASC
");
if ($stmt_antrian) {
    $stmt_antrian->bind_param("i", $id_prodi_kaprodi);
    $stmt_antrian->execute();
    $res_antrian = $stmt_antrian->get_result();
    if ($res_antrian instanceof mysqli_result) {
        while ($r = $res_antrian->fetch_assoc()) {
            $antrian[] = $r;
        }
    }
    $stmt_antrian->close();
}

$selected_id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($antrian[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($antrian as $a) {
    if ((int) $a['id_pengajuan'] === $selected_id) {
        $aktif = $a;
        break;
    }
}
if (!$aktif && !empty($antrian)) {
    $aktif = $antrian[0];
    $selected_id = (int) $aktif['id_pengajuan'];
}

$berkas_kiriman = [];
if ($aktif) {
    $id_aktif = (int) $aktif['id_pengajuan'];
    $stmt_bk = $conn->prepare("
        SELECT
            dhs.id_dokumen,
            dhs.jenis_file,
            dhs.versi,
            dhs.file_path,
            dhs.uploaded_at,
            u.username AS pengirim_username
        FROM dokumen_hasil_surat dhs
        LEFT JOIN users u ON dhs.id_user_aktor = u.id_user
        WHERE dhs.id_pengajuan = ?
          AND dhs.id_user_aktor <> ?
        ORDER BY dhs.id_dokumen DESC
    ");
    if ($stmt_bk) {
        $stmt_bk->bind_param("ii", $id_aktif, $id_user_kaprodi);
        $stmt_bk->execute();
        $res_bk = $stmt_bk->get_result();
        if ($res_bk instanceof mysqli_result) {
            while ($bk = $res_bk->fetch_assoc()) {
                $berkas_kiriman[] = $bk;
            }
        }
        $stmt_bk->close();
    }
}

require_once __DIR__ . '/../includes/sidebar_kaprodi.php';
$msg = isset($_GET['msg']) && is_string($_GET['msg']) ? $_GET['msg'] : '';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Persetujuan &amp; tanda tangan surat</h3>
    <p class="text-muted small mb-0">Buka berkas yang dikirim admin untuk Program Studi <?= htmlspecialchars((string) ($kaprodi['nama_prodi'] ?? ''), ENT_QUOTES, 'UTF-8') ?>, lalu kirimkan kembali berkas yang sudah ditandatangani.</p>
</div>

<?php if ($msg === 'approved'): ?>
    <div class="alert alert-success py-2 small">Berkas bertanda tangan berhasil dikirim dan status pengajuan diperbarui.</div>
<?php elseif ($msg === 'revised'): ?>
    <div class="alert alert-warning py-2 small">Catatan revisi telah dikirim dan status pengajuan diperbarui menjadi Perlu Revisi.</div>
<?php elseif ($msg === 'rejected'): ?>
    <div class="alert alert-danger py-2 small">Pengajuan surat telah ditolak dan dicatat ke riwayat status.</div>
<?php elseif ($msg === 'file_error'): ?>
    <div class="alert alert-danger py-2 small">Pilih berkas bertanda tangan (PDF/DOC/DOCX, maks 10 MB) yang valid sebelum mengirim.</div>
<?php elseif ($msg === 'invalid'): ?>
    <div class="alert alert-secondary py-2 small">Pengajuan sudah diproses atau tidak berada pada status Menunggu Tanda Tangan.</div>
<?php elseif ($msg === 'error'): ?>
    <div class="alert alert-danger py-2 small">Terjadi kesalahan saat menyimpan berkas atau tindakan. Perubahan dibatalkan.</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="fw-bold small mb-3">Menunggu persetujuan (<?= count($antrian) ?>)</div>

        <?php if (empty($antrian)): ?>
            <div class="card-clean p-4 text-center text-muted small">
                <i class="bi bi-check2-circle fs-2 text-success d-block mb-2"></i>
                Tidak ada berkas surat yang menunggu tanda tangan Kaprodi saat ini.
            </div>
        <?php else: ?>
            <?php foreach ($antrian as $item):
                $urg = (string) $item['tingkat_urgensi'];
                $u_cls = 'urg-normal';
                if ($urg === 'Sangat Mendesak') {
                    $u_cls = 'urg-sangat';
                } elseif ($urg === 'Mendesak') {
                    $u_cls = 'urg-mendesak';
                }
                $is_act = ((int) $item['id_pengajuan'] === $selected_id) ? 'active' : '';
            ?>
            <a href="persetujuan.php?id=<?= (int) $item['id_pengajuan'] ?>" class="card-queue mb-3 <?= $is_act ?>">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) $item['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge-urg <?= $u_cls ?>"><?= htmlspecialchars($urg, ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <div class="fw-bold text-dark mb-1"><?= htmlspecialchars((string) $item['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted small mb-1"><?= htmlspecialchars((string) $item['nama_surat'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-secondary" style="font-size:11px;">Dibutuhkan: <?= htmlspecialchars((string) tgl_indo((string) $item['tanggal_dibutuhkan']), ENT_QUOTES, 'UTF-8') ?></div>
            </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="col-lg-8">
        <?php if ($aktif):
            $id_p = (int) $aktif['id_pengajuan'];
            $instansi_tujuan = trim((string) ($aktif['nama_instansi'] ?: ($aktif['nama_instansi_manual'] ?: '-')));
        ?>
        <div class="card-clean p-4 mb-4">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <div class="text-muted small"><?= htmlspecialchars((string) $aktif['kode_antrian'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $aktif['nama_surat'], ENT_QUOTES, 'UTF-8') ?></div>
                    <h5 class="fw-bold mb-0">Berkas dari Admin</h5>
                </div>
                <span class="badge bg-light text-dark border"><?= count($berkas_kiriman) ?> berkas</span>
            </div>

            <div class="row g-2 small bg-light rounded-3 p-3 border mb-3">
                <div class="col-md-6"><span class="text-muted">Mahasiswa:</span> <strong><?= htmlspecialchars((string) $aktif['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></strong> (<?= htmlspecialchars((string) $aktif['nim'], ENT_QUOTES, 'UTF-8') ?>)</div>
                <div class="col-md-6"><span class="text-muted">Instansi Tujuan:</span> <strong><?= htmlspecialchars($instansi_tujuan, ENT_QUOTES, 'UTF-8') ?></strong></div>
            </div>

            <?php if (empty($berkas_kiriman)): ?>
                <div class="border rounded-3 p-3 text-muted small text-center">
                    Belum ada berkas yang dikirim admin untuk pengajuan ini.
                </div>
            <?php else: ?>
                <div class="list-group">
                    <?php foreach ($berkas_kiriman as $bk):
                        $relPath = ltrim((string) ($bk['file_path'] ?? ''), '/');
                        $namaBerkas = basename($relPath);
                    ?>
                    <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                        <div>
                            <a href="../<?= htmlspecialchars($relPath, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="fw-semibold text-decoration-none" style="color:#147D7B;">
                                <i class="bi bi-link-45deg me-1"></i><?= htmlspecialchars($namaBerkas, ENT_QUOTES, 'UTF-8') ?>
                            </a>
                            <div class="text-muted" style="font-size:11px;">
                                Jenis: <?= htmlspecialchars((string) ($bk['jenis_file'] ?? 'Draf'), ENT_QUOTES, 'UTF-8') ?> v<?= (int) ($bk['versi'] ?? 1) ?> &bull; <?= htmlspecialchars((string) waktu_indo((string) ($bk['uploaded_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </div>
                        <a href="../<?= htmlspecialchars($relPath, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-secondary">
                            Buka berkas
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <form method="POST" action="persetujuan.php?id=<?= $id_p ?>" enctype="multipart/form-data" class="card-clean p-4">
            <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">

            <h6 class="fw-bold mb-2">Kirim balik berkas yang sudah ditandatangani</h6>
            <p class="text-muted small mb-3">Unggah berkas surat yang telah Anda tanda tangani (PDF, DOC, atau DOCX, maks 10 MB).</p>

            <div class="mb-3">
                <label for="file_ttd" class="form-label small fw-semibold">Berkas bertanda tangan</label>
                <input type="file" id="file_ttd" name="file_ttd" class="form-control form-control-sm" accept=".pdf,.doc,.docx">
            </div>

            <div class="mb-3">
                <label for="catatan_revisi" class="form-label small fw-semibold">Catatan revisi / alasan penolakan (opsional untuk kirim TTD)</label>
                <textarea id="catatan_revisi" name="catatan_revisi" class="form-control form-control-sm" rows="2" placeholder="Isi catatan apabila berkas perlu revisi atau ditolak..."></textarea>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2">
                <button type="submit" name="btn_tolak" class="btn btn-outline-danger px-3 fw-semibold">Tolak</button>
                <button type="submit" name="btn_revisi" class="btn btn-outline-secondary px-3 fw-semibold">Minta revisi</button>
                <button type="submit" name="btn_kirim_ttd" class="btn btn-teal px-4">Kirim berkas bertanda tangan</button>
            </div>
        </form>
        <?php else: ?>
        <div class="card-clean p-5 text-center text-muted">
            Pilih pengajuan di sebelah kiri untuk melihat berkas dari admin.
        </div>
        <?php endif; ?>
    </div>
</div>

</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>