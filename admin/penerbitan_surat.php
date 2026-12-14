<?php
require_once '../includes/auth_admin.php';

$idUserAdmin = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));
$nipStaf     = (string) ($nip ?? ($_SESSION['username'] ?? ''));
$idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;

$errorMsg = '';

// Proses Unggah Berkas Versi Baru & Pencatatan Sinergi / Tandai Selesai
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan'])) {
    $id_p = (int) $_POST['id_pengajuan'];

    // Upload draf / surat final berversi
    if (isset($_POST['btn_upload_versi']) && !empty($_FILES['file_surat']['name'])) {
        $allowedExt = ['pdf', 'doc', 'docx'];
        $maxBytes   = 10 * 1024 * 1024; // 10 MB
        $ext        = strtolower(pathinfo((string) $_FILES['file_surat']['name'], PATHINFO_EXTENSION));
        $fileSize   = (int) ($_FILES['file_surat']['size'] ?? 0);

        if ($_FILES['file_surat']['error'] !== UPLOAD_ERR_OK) {
            $errorMsg = "Terjadi kesalahan saat mengunggah berkas.";
        } elseif (!in_array($ext, $allowedExt, true)) {
            $errorMsg = "Format berkas tidak diizinkan. Gunakan PDF, DOC, atau DOCX.";
        } elseif ($fileSize <= 0 || $fileSize > $maxBytes) {
            $errorMsg = "Ukuran berkas melebihi batas maksimal 10 MB.";
        } else {
            $next_v = 1;
            $stmtV = $conn->prepare("SELECT COALESCE(MAX(versi), 0) + 1 AS next_v FROM dokumen_hasil_surat WHERE id_pengajuan = ?");
            if ($stmtV) {
                $stmtV->bind_param("i", $id_p);
                $stmtV->execute();
                $resV = $stmtV->get_result();
                if ($rowV = $resV ? $resV->fetch_assoc() : null) {
                    $next_v = (int) ($rowV['next_v'] ?? 1);
                }
                $stmtV->close();
            }

            $jenis_file = in_array($_POST['jenis_file'] ?? '', ['Final_TTD', 'Draf'], true)
                ? $_POST['jenis_file']
                : 'Draf';

            $dir = "../uploads/hasil/";
            if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
                $errorMsg = "Gagal menyiapkan folder penyimpanan berkas.";
            } else {
                $fname = "SURAT_" . $id_p . "_v" . $next_v . "." . $ext;
                if (move_uploaded_file($_FILES['file_surat']['tmp_name'], $dir . $fname)) {
                    $db_path = "uploads/hasil/" . $fname;
                    $stmtIns = $conn->prepare(
                        "INSERT INTO dokumen_hasil_surat (id_pengajuan, id_user_aktor, jenis_file, versi, file_path, uploaded_at)
                         VALUES (?, ?, ?, ?, ?, NOW())"
                    );
                    if ($stmtIns) {
                        $stmtIns->bind_param("iisis", $id_p, $idUserAdmin, $jenis_file, $next_v, $db_path);
                        if ($stmtIns->execute()) {
                            $stmtIns->close();
                            header("Location: penerbitan_surat.php?id=" . $id_p . "&msg=uploaded");
                            exit;
                        }
                        error_log("Gagal insert dokumen_hasil_surat: " . $stmtIns->error);
                        $stmtIns->close();
                    }
                    $errorMsg = "Gagal mencatat metadata berkas hasil surat.";
                } else {
                    $errorMsg = "Gagal memindahkan berkas unggahan ke folder tujuan.";
                }
            }
        }
    }

    // Simpan Pencatatan Sinergi & Tandai Selesai
    if (isset($_POST['btn_selesai'])) {
        $no_agenda  = trim($_POST['nomor_agenda_sinergi'] ?? '');
        $no_resmi   = trim($_POST['nomor_surat_resmi'] ?? '');
        $st_sinergi = in_array($_POST['status_sinergi'] ?? '', ['Diunggah', 'Menunggu TTD', 'Ditandatangani'], true)
            ? $_POST['status_sinergi']
            : 'Menunggu TTD';

        if ($no_agenda === '' || $no_resmi === '') {
            $errorMsg = "Nomor agenda Sinergi dan nomor surat resmi wajib diisi.";
        } else {
            $idRiwayatJabatan = 1;
            $okAll = true;

            $cekId = 0;
            $stmtCek = $conn->prepare("SELECT id_pencatatan FROM pencatatan_sinergi WHERE id_pengajuan = ? LIMIT 1");
            if ($stmtCek) {
                $stmtCek->bind_param("i", $id_p);
                $stmtCek->execute();
                $resCek = $stmtCek->get_result();
                if ($rowCek = $resCek ? $resCek->fetch_assoc() : null) {
                    $cekId = (int) ($rowCek['id_pencatatan'] ?? 0);
                }
                $stmtCek->close();
            }

            if ($cekId > 0) {
                $stmtUpdS = $conn->prepare(
                    "UPDATE pencatatan_sinergi
                     SET nip_staf = ?, id_riwayat_jabatan = ?, nomor_agenda_sinergi = ?, nomor_surat_resmi = ?, status_sinergi = ?, waktu_unggah_sinergi = NOW(), waktu_unggah = NOW()
                     WHERE id_pencatatan = ?"
                );
                if ($stmtUpdS) {
                    $stmtUpdS->bind_param("sisssi", $nipStaf, $idRiwayatJabatan, $no_agenda, $no_resmi, $st_sinergi, $cekId);
                    if (!$stmtUpdS->execute()) {
                        error_log("Gagal update pencatatan_sinergi: " . $stmtUpdS->error);
                        $okAll = false;
                    }
                    $stmtUpdS->close();
                } else {
                    $okAll = false;
                }
            } else {
                $stmtInsS = $conn->prepare(
                    "INSERT INTO pencatatan_sinergi
                     (id_pengajuan, nip_staf, id_riwayat_jabatan, nomor_agenda_sinergi, nomor_surat_resmi, waktu_unggah_sinergi, waktu_ttd_kaprodi, status_sinergi, waktu_unggah)
                     VALUES (?, ?, ?, ?, ?, NOW(), NULL, ?, NOW())"
                );
                if ($stmtInsS) {
                    $stmtInsS->bind_param("isisss", $id_p, $nipStaf, $idRiwayatJabatan, $no_agenda, $no_resmi, $st_sinergi);
                    if (!$stmtInsS->execute()) {
                        error_log("Gagal insert pencatatan_sinergi: " . $stmtInsS->error);
                        $okAll = false;
                    }
                    $stmtInsS->close();
                } else {
                    $okAll = false;
                }
            }

            if ($okAll) {
                $stmtUpdP = $conn->prepare("UPDATE pengajuan_surat SET id_status_terkini = 7 WHERE id_pengajuan = ?");
                if ($stmtUpdP) {
                    $stmtUpdP->bind_param("i", $id_p);
                    if (!$stmtUpdP->execute()) {
                        error_log("Gagal update status selesai: " . $stmtUpdP->error);
                        $okAll = false;
                    }
                    $stmtUpdP->close();
                } else {
                    $okAll = false;
                }
            }

            if ($okAll) {
                $ketRiwayat = "Surat selesai & nomor resmi diterbitkan ($no_resmi)";
                $stmtRsp = $conn->prepare(
                    "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                     VALUES (?, 7, ?, ?, NOW())"
                );
                if ($stmtRsp) {
                    $stmtRsp->bind_param("iis", $id_p, $idUserAdmin, $ketRiwayat);
                    if (!$stmtRsp->execute()) {
                        error_log("Gagal insert riwayat selesai: " . $stmtRsp->error);
                        $okAll = false;
                    }
                    $stmtRsp->close();
                } else {
                    $okAll = false;
                }
            }

            if ($okAll) {
                $stmtM = $conn->prepare("
                    SELECT ps.kode_antrian, js.nama_surat, u.id_user
                    FROM pengajuan_surat ps
                    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
                    JOIN mahasiswa m ON ps.nim = m.nim
                    JOIN users u ON m.nim = u.username
                    WHERE ps.id_pengajuan = ?
                    LIMIT 1
                ");
                if ($stmtM) {
                    $stmtM->bind_param("i", $id_p);
                    $stmtM->execute();
                    $resM = $stmtM->get_result();
                    if ($im = $resM ? $resM->fetch_assoc() : null) {
                        $idUserMhs  = (int) ($im['id_user'] ?? 0);
                        $judulNotif = "Surat selesai & siap diunduh";
                        $pesanNotif = "{$im['nama_surat']} ({$im['kode_antrian']}) telah ditandatangani dan dapat diunduh pada menu Riwayat pengajuan.";
                        $stmtNotif = $conn->prepare(
                            "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at)
                             VALUES (?, ?, ?, ?, 'Web', 0, NOW())"
                        );
                        if ($stmtNotif) {
                            $stmtNotif->bind_param("iiss", $idUserMhs, $id_p, $judulNotif, $pesanNotif);
                            if (!$stmtNotif->execute()) {
                                error_log("Gagal insert notifikasi selesai: " . $stmtNotif->error);
                            }
                            $stmtNotif->close();
                        }
                    }
                    $stmtM->close();
                }

                header("Location: penerbitan_surat.php?msg=done");
                exit;
            }

            if ($errorMsg === '') {
                $errorMsg = "Terjadi kendala saat menyimpan pencatatan Sinergi dan status surat.";
            }
        }
    }
}

// Daftar pengajuan yang sudah melewati verifikasi (status 4, 5, 6, 7)
$daftar = [];
$sqlList = "
    SELECT ps.*, m.nama_lengkap, m.nim, p.kode_prodi, js.nama_surat, js.kode_surat, sp.nama_status,
           sn.nomor_agenda_sinergi, sn.nomor_surat_resmi, sn.status_sinergi,
           COALESCE(sn.waktu_unggah_sinergi, sn.waktu_unggah) AS waktu_tampil_sinergi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    LEFT JOIN pencatatan_sinergi sn ON ps.id_pengajuan = sn.id_pengajuan
    WHERE ps.id_status_terkini IN (4, 5, 6, 7)
";
if ($idProdiStaf !== null) {
    $sqlList .= " AND m.id_prodi = ?";
}
$sqlList .= " ORDER BY ps.id_status_terkini ASC, ps.tanggal_ajuan DESC";

$stmtList = $conn->prepare($sqlList);
if ($stmtList) {
    if ($idProdiStaf !== null) {
        $stmtList->bind_param("i", $idProdiStaf);
    }
    $stmtList->execute();
    $resList = $stmtList->get_result();
    if ($resList) {
        while ($r = $resList->fetch_assoc()) {
            $daftar[] = $r;
        }
    }
    $stmtList->close();
}

$selected_id = isset($_GET['id']) ? (int) $_GET['id'] : ($daftar[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($daftar as $d) {
    if ((int) $d['id_pengajuan'] === $selected_id) {
        $aktif = $d;
        break;
    }
}

require_once '../includes/sidebar_admin.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Penerbitan surat dan pencatatan Sinergi</h3>
    <p class="text-muted small mb-0">Unggah berkas surat final berversi, terbitkan nomor surat otomatis, dan catat disposisi Sinergi.</p>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg) ?></div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'uploaded'): ?>
    <div class="alert alert-success py-2 small">Berkas versi baru berhasil diunggah.</div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'done'): ?>
    <div class="alert alert-success py-2 small">Pencatatan Sinergi tersimpan dan surat ditandai Selesai.</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Kolom Kiri -->
    <div class="col-lg-5">
        <div class="fw-bold small mb-3">Disetujui Kaprodi / Penerbitan (<?= count($daftar) ?>)</div>
        <?php if (empty($daftar)): ?>
            <div class="card-clean p-4 text-center text-muted small">Belum ada pengajuan pada tahap penerbitan.</div>
        <?php else: foreach ($daftar as $item):
            $is_act = ((int) $item['id_pengajuan'] === $selected_id) ? 'active' : '';
            $st_badge = ((int) $item['id_status_terkini'] === 7) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning';
        ?>
        <a href="?id=<?= (int) $item['id_pengajuan'] ?>" class="text-decoration-none text-dark d-block mb-3">
            <div class="card-queue <?= $is_act ?>">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars($item['kode_antrian']) ?></span>
                    <span class="badge <?= $st_badge ?>"><?= htmlspecialchars($item['nama_status']) ?></span>
                </div>
                <div class="fw-bold"><?= htmlspecialchars($item['nama_lengkap']) ?></div>
                <div class="text-muted small"><?= htmlspecialchars($item['nama_surat']) ?></div>
            </div>
        </a>
        <?php endforeach; endif; ?>
    </div>

    <!-- Kolom Kanan -->
    <div class="col-lg-7">
        <?php if ($aktif):
            $id_p = (int) $aktif['id_pengajuan'];
            $latest_doc = null;
            $stmtDoc = $conn->prepare("SELECT * FROM dokumen_hasil_surat WHERE id_pengajuan = ? ORDER BY versi DESC LIMIT 1");
            if ($stmtDoc) {
                $stmtDoc->bind_param("i", $id_p);
                $stmtDoc->execute();
                $resDoc = $stmtDoc->get_result();
                $latest_doc = $resDoc ? $resDoc->fetch_assoc() : null;
                $stmtDoc->close();
            }
            $versi_label = $latest_doc ? "Versi v" . (int) $latest_doc['versi'] . ".0" : "Belum ada file";

            $no_urut = str_pad((string) ($id_p + 400), 4, '0', STR_PAD_LEFT);
            $auto_nomor = $aktif['nomor_surat_resmi'] ?: "$no_urut/FT-UNIV/{$aktif['kode_prodi']}/{$aktif['kode_surat']}/XII/" . date('Y');
            $auto_agenda = $aktif['nomor_agenda_sinergi'] ?: "SNG-" . date('Y') . "-" . (88400 + $id_p);
        ?>
        <!-- Kartu 1: Berkas & Nomor Surat -->
        <div class="card-clean p-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small"><?= htmlspecialchars($aktif['kode_antrian']) ?></span>
                <span class="badge bg-light text-dark border"><?= htmlspecialchars($versi_label) ?></span>
            </div>
            <h6 class="fw-bold mb-3">Berkas dan nomor surat</h6>

            <div class="bg-light rounded-3 p-3 border mb-3">
                <div class="text-muted" style="font-size:11px;">Pratinjau nomor surat otomatis</div>
                <div class="fw-bold fs-6 my-1"><?= htmlspecialchars($auto_nomor) ?></div>
                <div class="text-muted" style="font-size:11px;">Format: nomor/FT-UNIV/kode prodi/kode surat/bulan romawi/tahun</div>
            </div>

            <div class="small fw-semibold mb-2">Unggah draf / surat final</div>
            <?php if ($latest_doc): ?>
                <div class="border rounded-3 p-2 px-3 mb-2 d-flex justify-content-between align-items-center bg-light small">
                    <span><i class="bi bi-file-earmark-text me-1"></i> <?= htmlspecialchars(basename((string) $latest_doc['file_path'])) ?> (<?= htmlspecialchars($latest_doc['jenis_file']) ?>)</span>
                    <a href="../<?= htmlspecialchars($latest_doc['file_path']) ?>" target="_blank" class="text-decoration-none fw-semibold" style="color:#147D7B;">Unduh</a>
                </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data" class="row g-2 align-items-center mt-1">
                <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                <div class="col-md-4">
                    <select name="jenis_file" class="form-select form-select-sm">
                        <option value="Final_TTD">Final_TTD (PDF)</option>
                        <option value="Draf">Draf Surat</option>
                    </select>
                </div>
                <div class="col-md-5">
                    <input type="file" name="file_surat" class="form-control form-control-sm" accept=".pdf,.doc,.docx" required>
                </div>
                <div class="col-md-3">
                    <button type="submit" name="btn_upload_versi" class="btn btn-outline-secondary btn-sm w-100">Unggah versi baru</button>
                </div>
            </form>
        </div>

        <!-- Kartu 2: Pencatatan Sinergi -->
        <form method="POST" class="card-clean p-4">
            <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0"><i class="bi bi-arrow-left-right me-1"></i> Pencatatan Sinergi</h6>
                <span class="text-muted" style="font-size:11px;">
                    <?= !empty($aktif['waktu_tampil_sinergi']) ? 'Waktu unggah: ' . htmlspecialchars(waktu_indo($aktif['waktu_tampil_sinergi'])) : '' ?>
                </span>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold d-block">Status Sinergi</label>
                <?php $cur_s = $aktif['status_sinergi'] ?? 'Menunggu TTD'; ?>
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" name="status_sinergi" id="sin1" value="Diunggah" <?= $cur_s === 'Diunggah' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-success btn-sm" for="sin1">Diunggah</label>

                    <input type="radio" class="btn-check" name="status_sinergi" id="sin2" value="Menunggu TTD" <?= $cur_s === 'Menunggu TTD' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-warning btn-sm" for="sin2">Menunggu TTD</label>

                    <input type="radio" class="btn-check" name="status_sinergi" id="sin3" value="Ditandatangani" <?= $cur_s === 'Ditandatangani' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-primary btn-sm" for="sin3">Ditandatangani</label>
                </div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Nomor agenda Sinergi</label>
                    <input type="text" name="nomor_agenda_sinergi" class="form-control form-control-sm" value="<?= htmlspecialchars($auto_agenda) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold">Nomor surat resmi</label>
                    <input type="text" name="nomor_surat_resmi" class="form-control form-control-sm" value="<?= htmlspecialchars($auto_nomor) ?>" required>
                </div>
            </div>

            <div class="text-end">
                <button type="submit" name="btn_selesai" class="btn btn-teal px-4">
                    <i class="bi bi-check-circle me-1"></i> Tandai selesai
                </button>
            </div>
        </form>
        <?php else: ?>
        <div class="card-clean p-5 text-center text-muted">Pilih salah satu pengajuan di sebelah kiri untuk memproses penerbitan surat.</div>
        <?php endif; ?>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>