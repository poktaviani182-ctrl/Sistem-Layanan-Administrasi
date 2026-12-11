<?php
require_once '../includes/auth_mahasiswa.php';

// Proses simpan Survei Kepuasan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_survei'])) {
    $id_p = (int)$_POST['id_pengajuan'];
    $komentar = mysqli_real_escape_string($conn, $_POST['komentar_saran']);
    $skor_arr = $_POST['skor'] ?? [];

    if (count($skor_arr) > 0) {
        $rata = round(array_sum($skor_arr) / count($skor_arr), 2);
        mysqli_query($conn, "
            INSERT INTO survei_kepuasan (id_pengajuan, komentar_saran, tanggal_isi, rata_rata_nilai)
            VALUES ($id_p, '$komentar', NOW(), $rata)
        ");
        $id_survei = mysqli_insert_id($conn);
        foreach ($skor_arr as $id_pert => $nilai) {
            mysqli_query($conn, "
                INSERT INTO detail_jawaban_survei (id_survei, id_pertanyaan, skor_nilai)
                VALUES ($id_survei, " . (int)$id_pert . ", " . (int)$nilai . ")
            ");
        }
        header("Location: riwayat_pengajuan.php?id=$id_p&survei_ok=1");
        exit;
    }
}

// Proses unggah ulang dokumen revisi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['upload_revisi'])) {
    $id_p   = (int)$_POST['id_pengajuan'];
    $id_lam = (int)$_POST['id_lampiran'];

    if (!empty($_FILES['file_revisi']['name']) && $_FILES['file_revisi']['error'] === UPLOAD_ERR_OK) {
        $ext = pathinfo($_FILES['file_revisi']['name'], PATHINFO_EXTENSION);
        $new_name = $nim . "_rev_" . $id_lam . "_" . time() . "." . $ext;
        if (move_uploaded_file($_FILES['file_revisi']['tmp_name'], "../uploads/syarat/" . $new_name)) {
            $db_path = "uploads/syarat/" . $new_name;
            mysqli_query($conn, "UPDATE lampiran_pengajuan SET file_path='$db_path', status_validasi='Menunggu' WHERE id_lampiran=$id_lam");
            mysqli_query($conn, "UPDATE catatan_revisi SET is_resolved=1 WHERE id_pengajuan=$id_p");
            mysqli_query($conn, "UPDATE pengajuan_surat SET id_status_terkini=2 WHERE id_pengajuan=$id_p");
            mysqli_query($conn, "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan) VALUES ($id_p, 2, $id_user, 'Mahasiswa mengunggah ulang dokumen revisi', NOW())");
            header("Location: riwayat_pengajuan.php?id=$id_p&revisi_ok=1");
            exit;
        }
    }
}

// Daftar riwayat pengajuan mahasiswa
$q_list = mysqli_query($conn, "
    SELECT ps.*, js.nama_surat, sp.kode_status, sp.nama_status
    FROM pengajuan_surat ps
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    WHERE ps.nim = '$nim'
    ORDER BY ps.tanggal_ajuan DESC
");
$daftar = [];
while ($row = mysqli_fetch_assoc($q_list)) $daftar[] = $row;

// Tentukan item yang sedang dibuka di panel kanan
$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : ($daftar[0]['id_pengajuan'] ?? 0);
$detail = null;
foreach ($daftar as $d) {
    if ($d['id_pengajuan'] == $selected_id) { $detail = $d; break; }
}

require_once '../includes/sidebar_mahasiswa.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Riwayat pengajuan</h3>
    <p class="text-muted small mb-0">Pantau seluruh pengajuan surat Anda, lihat linimasa perubahan status, dan unduh surat yang telah terbit.</p>
</div>

<?php if (isset($_GET['sukses'])): ?>
    <div class="alert alert-success py-2 small">Pengajuan surat berhasil dikirim dan masuk ke antrian verifikasi prodi.</div>
<?php elseif (isset($_GET['revisi_ok'])): ?>
    <div class="alert alert-success py-2 small">Dokumen revisi berhasil diunggah ulang dan diteruskan ke admin.</div>
<?php elseif (isset($_GET['survei_ok'])): ?>
    <div class="alert alert-success py-2 small">Terima kasih! Penilaian survei kepuasan layanan Anda telah tersimpan.</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Tabel Kiri -->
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
                            $st_cls = 'st-proses';
                            if ($row['id_status_terkini'] == 7) $st_cls = 'st-selesai';
                            elseif ($row['id_status_terkini'] == 3 || $row['id_status_terkini'] == 8) $st_cls = 'st-revisi';
                            elseif ($row['id_status_terkini'] == 1) $st_cls = 'st-baru';
                            $active_row = ($row['id_pengajuan'] == $selected_id) ? 'table-active' : '';
                        ?>
                        <tr class="<?= $active_row ?>">
                            <td class="fw-semibold"><?= htmlspecialchars($row['kode_antrian']) ?></td>
                            <td><?= htmlspecialchars($row['nama_surat']) ?></td>
                            <td class="text-muted"><?= tgl_indo($row['tanggal_ajuan']) ?></td>
                            <td><span class="badge-status <?= $st_cls ?>"><?= htmlspecialchars($row['nama_status']) ?></span></td>
                            <td>
                                <a href="?id=<?= $row['id_pengajuan'] ?>" class="text-decoration-none fw-semibold" style="color:#147D7B;">Lihat</a>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Panel Detail Kanan -->
    <div class="col-lg-5">
        <?php if ($detail): 
            $id_p = (int)$detail['id_pengajuan'];
            // Linimasa status
            $q_tl = mysqli_query($conn, "
                SELECT r.*, s.nama_status, u.username
                FROM riwayat_status_pengajuan r
                JOIN status_pengajuan s ON r.id_status = s.id_status
                JOIN users u ON r.id_user_aktor = u.id_user
                WHERE r.id_pengajuan = $id_p
                ORDER BY r.waktu_perubahan DESC
            ");
            // Dokumen terunggah
            $q_doc = mysqli_query($conn, "
                SELECT lp.*, pd.nama_syarat
                FROM lampiran_pengajuan lp
                JOIN persyaratan_dokumen pd ON lp.id_syarat = pd.id_syarat
                WHERE lp.id_pengajuan = $id_p
            ");
            // Catatan revisi
            $q_rev = mysqli_query($conn, "SELECT * FROM catatan_revisi WHERE id_pengajuan = $id_p ORDER BY created_at DESC LIMIT 1");
            $rev = mysqli_fetch_assoc($q_rev);
            // File hasil akhir
            $q_fin = mysqli_query($conn, "SELECT * FROM dokumen_hasil_surat WHERE id_pengajuan = $id_p AND jenis_file = 'Final_TTD' ORDER BY versi DESC LIMIT 1");
            $fin = mysqli_fetch_assoc($q_fin);
        ?>
        <div class="card-clean p-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted small"><?= htmlspecialchars($detail['kode_antrian']) ?></span>
                <span class="badge-status <?= $detail['id_status_terkini']==7 ? 'st-selesai' : ($detail['id_status_terkini']==3 ? 'st-revisi' : 'st-proses') ?>">
                    <?= htmlspecialchars($detail['nama_status']) ?>
                </span>
            </div>
            <h5 class="fw-bold mb-3"><?= htmlspecialchars($detail['nama_surat']) ?></h5>

            <!-- Linimasa Status -->
            <div class="fw-semibold small mb-2">Linimasa status</div>
            <div class="border-start border-2 ps-3 mb-3" style="border-color:#147D7B !important;">
                <?php while ($tl = mysqli_fetch_assoc($q_tl)): ?>
                <div class="mb-2">
                    <div class="fw-semibold small"><?= htmlspecialchars($tl['nama_status']) ?></div>
                    <div class="text-muted" style="font-size:11px;">
                        <?= waktu_indo($tl['waktu_perubahan']) ?> &bull; <?= htmlspecialchars($tl['keterangan']) ?>
                    </div>
                </div>
                <?php endwhile; ?>
            </div>

            <!-- Dokumen Terunggah -->
            <div class="fw-semibold small mb-2">Dokumen terunggah</div>
            <?php while ($doc = mysqli_fetch_assoc($q_doc)): ?>
                <div class="d-flex justify-content-between align-items-center border rounded-3 px-3 py-2 mb-2 small">
                    <span class="text-truncate" style="max-width:210px;"><?= htmlspecialchars($doc['nama_syarat']) ?></span>
                    <?php if ($doc['status_validasi'] == 'Valid'): ?>
                        <span class="badge bg-success-subtle text-success">Valid</span>
                    <?php elseif ($doc['status_validasi'] == 'Ditolak'): ?>
                        <span class="badge bg-danger-subtle text-danger">Perlu Revisi</span>
                    <?php else: ?>
                        <span class="badge bg-warning-subtle text-warning">Menunggu</span>
                    <?php endif; ?>
                </div>

                <?php if ($doc['status_validasi'] == 'Ditolak'): ?>
                <form method="POST" enctype="multipart/form-data" class="bg-light p-2 rounded-3 mb-2" id="revisi">
                    <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                    <input type="hidden" name="id_lampiran" value="<?= $doc['id_lampiran'] ?>">
                    <div class="input-group input-group-sm">
                        <input type="file" name="file_revisi" class="form-control" required>
                        <button type="submit" name="upload_revisi" class="btn btn-danger">Unggah Ulang</button>
                    </div>
                </form>
                <?php endif; ?>
            <?php endwhile; ?>

            <!-- Catatan Petugas -->
            <div class="bg-light rounded-3 p-3 my-3 small">
                <div class="fw-semibold mb-1">Catatan petugas</div>
                <div class="text-muted">
                    <?= $rev ? htmlspecialchars($rev['pesan_revisi']) : 'Tidak ada catatan revisi. Dokumen lengkap dan sesuai.' ?>
                </div>
            </div>

            <!-- Tombol Unduh Surat -->
            <?php if ($detail['id_status_terkini'] == 7 && $fin): ?>
                <a href="../<?= htmlspecialchars($fin['file_path']) ?>" target="_blank" class="btn btn-teal w-100">
                    <i class="bi bi-download me-1"></i> Unduh surat
                </a>
            <?php endif; ?>
        </div>

        <!-- Survei Kepuasan Layanan (Muncul jika Selesai) -->
        <?php if ($detail['id_status_terkini'] == 7): 
            $q_cek_survei = mysqli_query($conn, "SELECT * FROM survei_kepuasan WHERE id_pengajuan = $id_p");
            $sudah_survei = mysqli_fetch_assoc($q_cek_survei);
        ?>
        <div class="card-clean p-4">
            <h6 class="fw-bold mb-1">Survei kepuasan layanan</h6>
            <?php if ($sudah_survei): ?>
                <div class="small text-success fw-semibold">
                    <i class="bi bi-star-fill text-warning"></i> Terima kasih! Anda memberikan nilai rata-rata <?= $sudah_survei['rata_rata_nilai'] ?> / 5.00
                </div>
            <?php else: 
                $q_pert = mysqli_query($conn, "SELECT * FROM pertanyaan_survei WHERE is_active = 1 ORDER BY urutan ASC");
            ?>
                <p class="text-muted small mb-3">Bantu kami meningkatkan kecepatan dan kualitas layanan surat prodi.</p>
                <form method="POST">
                    <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
                    <?php while ($pt = mysqli_fetch_assoc($q_pert)): ?>
                    <div class="mb-2">
                        <label class="small fw-semibold d-block"><?= $pt['urutan'] ?>. <?= htmlspecialchars($pt['teks_pertanyaan']) ?></label>
                        <select name="skor[<?= $pt['id_pertanyaan'] ?>]" class="form-select form-select-sm" required>
                            <option value="5">⭐⭐⭐⭐⭐ (5 - Sangat Puas)</option>
                            <option value="4">⭐⭐⭐⭐ (4 - Puas)</option>
                            <option value="3">⭐⭐⭐ (3 - Cukup)</option>
                            <option value="2">⭐⭐ (2 - Kurang)</option>
                            <option value="1">⭐ (1 - Sangat Kurang)</option>
                        </select>
                    </div>
                    <?php endwhile; ?>
                    <div class="mb-3 mt-2">
                        <label class="small fw-semibold">Saran atau komentar</label>
                        <textarea name="komentar_saran" class="form-control form-control-sm" rows="2" placeholder="Tuliskan masukan Anda di sini..."></textarea>
                    </div>
                    <button type="submit" name="kirim_survei" class="btn btn-orange w-100">Kirim penilaian</button>
                </form>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

</div></body></html>