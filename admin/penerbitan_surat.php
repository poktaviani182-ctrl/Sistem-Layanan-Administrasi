<?php
require_once '../includes/auth_admin.php';

// Proses Unggah Berkas Versi Baru & Pencatatan Sinergi / Tandai Selesai
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan'])) {
    $id_p = (int)$_POST['id_pengajuan'];

    // Upload draf / surat final berversi
    if (isset($_POST['btn_upload_versi']) && !empty($_FILES['file_surat']['name'])) {
        $q_v = mysqli_query($conn, "SELECT COALESCE(MAX(versi), 0) + 1 AS next_v FROM dokumen_hasil_surat WHERE id_pengajuan = $id_p");
        $next_v = (int)mysqli_fetch_assoc($q_v)['next_v'];
        $jenis_file = mysqli_real_escape_string($conn, $_POST['jenis_file']);

        $dir = "../uploads/hasil/";
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        $ext = pathinfo($_FILES['file_surat']['name'], PATHINFO_EXTENSION);
        $fname = "SURAT_" . $id_p . "_v" . $next_v . "." . $ext;

        if (move_uploaded_file($_FILES['file_surat']['tmp_name'], $dir . $fname)) {
            $db_path = "uploads/hasil/" . $fname;
            mysqli_query($conn, "INSERT INTO dokumen_hasil_surat (id_pengajuan, id_user_aktor, jenis_file, versi, file_path, uploaded_at) VALUES ($id_p, $id_user, '$jenis_file', $next_v, '$db_path', NOW())");
        }
        header("Location: penerbitan_surat.php?id=$id_p&msg=uploaded");
        exit;
    }

    // Simpan Pencatatan Sinergi & Tandai Selesai
    if (isset($_POST['btn_selesai'])) {
        $no_agenda = mysqli_real_escape_string($conn, $_POST['nomor_agenda_sinergi']);
        $no_resmi  = mysqli_real_escape_string($conn, $_POST['nomor_surat_resmi']);
        $st_sinergi = mysqli_real_escape_string($conn, $_POST['status_sinergi']);

        $cek_s = mysqli_query($conn, "SELECT id_sinergi FROM pencatatan_sinergi WHERE id_pengajuan = $id_p");
        if (mysqli_num_rows($cek_s) > 0) {
            mysqli_query($conn, "UPDATE pencatatan_sinergi SET nip_staf='$nip', nomor_agenda_sinergi='$no_agenda', nomor_surat_resmi='$no_resmi', status_sinergi='$st_sinergi', waktu_unggah=NOW() WHERE id_pengajuan=$id_p");
        } else {
            mysqli_query($conn, "INSERT INTO pencatatan_sinergi (id_pengajuan, nip_staf, nomor_agenda_sinergi, nomor_surat_resmi, waktu_unggah, status_sinergi) VALUES ($id_p, '$nip', '$no_agenda', '$no_resmi', NOW(), '$st_sinergi')");
        }

        // Update status pengajuan menjadi Selesai (7)
        mysqli_query($conn, "UPDATE pengajuan_surat SET id_status_terkini = 7 WHERE id_pengajuan = $id_p");
        mysqli_query($conn, "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan) VALUES ($id_p, 7, $id_user, 'Surat selesai & nomor resmi diterbitkan ($no_resmi)', NOW())");

        // Notifikasi ke Mahasiswa
        $q_m = mysqli_query($conn, "SELECT ps.kode_antrian, js.nama_surat, u.id_user FROM pengajuan_surat ps JOIN jenis_surat js ON ps.id_jenis_surat=js.id_jenis_surat JOIN mahasiswa m ON ps.nim=m.nim JOIN users u ON m.nim=u.username WHERE ps.id_pengajuan=$id_p");
        $im = mysqli_fetch_assoc($q_m);
        mysqli_query($conn, "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at) VALUES ({$im['id_user']}, $id_p, 'Surat selesai & siap diunduh', '{$im['nama_surat']} ({$im['kode_antrian']}) telah ditandatangani dan dapat diunduh pada menu Riwayat pengajuan.', 'Web', 0, NOW())");

        header("Location: penerbitan_surat.php?msg=done");
        exit;
    }
}

// Daftar pengajuan yang sudah melewati verifikasi (status 4, 5, 6, 7)
$q_list = mysqli_query($conn, "
    SELECT ps.*, m.nama_lengkap, m.nim, p.kode_prodi, js.nama_surat, js.kode_surat, sp.nama_status,
           sn.nomor_agenda_sinergi, sn.nomor_surat_resmi, sn.status_sinergi, sn.waktu_unggah
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    LEFT JOIN pencatatan_sinergi sn ON ps.id_pengajuan = sn.id_pengajuan
    WHERE ps.id_status_terkini IN (4, 5, 6, 7)
    ORDER BY ps.id_status_terkini ASC, ps.tanggal_ajuan DESC
");
$daftar = [];
while ($r = mysqli_fetch_assoc($q_list)) $daftar[] = $r;

$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : ($daftar[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($daftar as $d) {
    if ($d['id_pengajuan'] == $selected_id) { $aktif = $d; break; }
}

require_once '../includes/sidebar_admin.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Penerbitan surat dan pencatatan Sinergi</h3>
    <p class="text-muted small mb-0">Unggah berkas surat final berversi, terbitkan nomor surat otomatis, dan catat disposisi Sinergi.</p>
</div>

<?php if (isset($_GET['msg']) && $_GET['msg'] === 'uploaded'): ?>
    <div class="alert alert-success py-2 small">Berkas versi baru berhasil diunggah.</div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'done'): ?>
    <div class="alert alert-success py-2 small">Pencatatan Sinergi tersimpan dan surat ditandai Selesai.</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Kolom Kiri -->
    <div class="col-lg-5">
        <div class="fw-bold small mb-3">Disetujui Kaprodi / Penerbitan (<?= count($daftar) ?>)</div>
        <?php foreach ($daftar as $item):
            $is_act = ($item['id_pengajuan'] == $selected_id) ? 'active' : '';
            $st_badge = ($item['id_status_terkini'] == 7) ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning';
        ?>
        <a href="?id=<?= $item['id_pengajuan'] ?>" class="text-decoration-none text-dark d-block mb-3">
            <div class="card-queue <?= $is_act ?>">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars($item['kode_antrian']) ?></span>
                    <span class="badge <?= $st_badge ?>"><?= htmlspecialchars($item['nama_status']) ?></span>
                </div>
                <div class="fw-bold"><?= htmlspecialchars($item['nama_lengkap']) ?></div>
                <div class="text-muted small"><?= htmlspecialchars($item['nama_surat']) ?></div>
            </div>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Kolom Kanan -->
    <div class="col-lg-7">
        <?php if ($aktif):
            $id_p = (int)$aktif['id_pengajuan'];
            $q_latest = mysqli_query($conn, "SELECT * FROM dokumen_hasil_surat WHERE id_pengajuan = $id_p ORDER BY versi DESC LIMIT 1");
            $latest_doc = mysqli_fetch_assoc($q_latest);
            $versi_label = $latest_doc ? "Versi v" . $latest_doc['versi'] . ".0" : "Belum ada file";

            // Generate format nomor surat otomatis
            $no_urut = str_pad($id_p + 400, 4, '0', STR_PAD_LEFT);
            $auto_nomor = $aktif['nomor_surat_resmi'] ?: "$no_urut/FT-UNIV/{$aktif['kode_prodi']}/{$aktif['kode_surat']}/XII/" . date('Y');
            $auto_agenda = $aktif['nomor_agenda_sinergi'] ?: "SNG-" . date('Y') . "-" . (88400 + $id_p);
        ?>
        <!-- Kartu 1: Berkas & Nomor Surat -->
        <div class="card-clean p-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small"><?= htmlspecialchars($aktif['kode_antrian']) ?></span>
                <span class="badge bg-light text-dark border"><?= $versi_label ?></span>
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
                    <span><i class="bi bi-file-earmark-text me-1"></i> <?= basename($latest_doc['file_path']) ?> (<?= $latest_doc['jenis_file'] ?>)</span>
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
                    <input type="file" name="file_surat" class="form-control form-control-sm" required>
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
                    <?= $aktif['waktu_unggah'] ? 'Waktu unggah: ' . waktu_indo($aktif['waktu_unggah']) : '' ?>
                </span>
            </div>

            <div class="mb-3">
                <label class="form-label small fw-semibold d-block">Status Sinergi</label>
                <?php $cur_s = $aktif['status_sinergi'] ?? 'Menunggu TTD'; ?>
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" name="status_sinergi" id="sin1" value="Diunggah" <?= $cur_s=='Diunggah' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-success btn-sm" for="sin1">Diunggah</label>

                    <input type="radio" class="btn-check" name="status_sinergi" id="sin2" value="Menunggu TTD" <?= $cur_s=='Menunggu TTD' ? 'checked' : '' ?>>
                    <label class="btn btn-outline-warning btn-sm" for="sin2">Menunggu TTD</label>

                    <input type="radio" class="btn-check" name="status_sinergi" id="sin3" value="Ditandatangani" <?= $cur_s=='Ditandatangani' ? 'checked' : '' ?>>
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
        <?php endif; ?>
    </div>
</div>

</div></body></html>