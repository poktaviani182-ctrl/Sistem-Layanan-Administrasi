<?php
require_once '../includes/auth_kaprodi.php';

// Proses Aksi Kaprodi: Setujui dan teruskan ATAU Minta revisi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan'])) {
    $id_p    = (int)$_POST['id_pengajuan'];
    $catatan = mysqli_real_escape_string($conn, trim($_POST['catatan_revisi'] ?? ''));

    // Ambil info surat & id_user mahasiswa untuk notifikasi
    $q_info = mysqli_query($conn, "
        SELECT ps.kode_antrian, js.nama_surat, js.selesai_di_prodi, u.id_user AS id_user_mhs
        FROM pengajuan_surat ps
        JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
        JOIN mahasiswa m ON ps.nim = m.nim
        JOIN users u ON m.nim = u.username
        WHERE ps.id_pengajuan = $id_p
    ");
    $info = mysqli_fetch_assoc($q_info);

    if (isset($_POST['btn_setujui'])) {
        // Jika selesai_di_prodi = 1 maka status Selesai (7), jika butuh fakultas maka Disposisi Sinergi (6)
        $status_baru = ($info['selesai_di_prodi'] == 1) ? 7 : 6;
        $ket_status  = ($status_baru == 7)
            ? "Disetujui dan ditandatangani oleh Kaprodi " . $kaprodi['kode_prodi'] . " (" . $kaprodi['nama_dosen'] . ")"
            : "Disetujui oleh Kaprodi " . $kaprodi['kode_prodi'] . " (" . $kaprodi['nama_dosen'] . "), diteruskan ke Disposisi Sinergi";

        mysqli_query($conn, "UPDATE pengajuan_surat SET id_status_terkini = $status_baru WHERE id_pengajuan = $id_p");
        mysqli_query($conn, "
            INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
            VALUES ($id_p, $status_baru, $id_user, '$ket_status', NOW())
        ");

        // Kirim notifikasi ke mahasiswa
        $id_u_mhs = (int)$info['id_user_mhs'];
        $judul_n  = "Draf surat disetujui Kaprodi";
        $pesan_n  = "Pengajuan " . $info['nama_surat'] . " (" . $info['kode_antrian'] . ") telah disetujui oleh Ketua Program Studi.";
        mysqli_query($conn, "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at) VALUES ($id_u_mhs, $id_p, '$judul_n', '$pesan_n', 'Web', 0, NOW())");

        header("Location: persetujuan.php?msg=approved");
        exit;
    }

    if (isset($_POST['btn_revisi'])) {
        $pesan_rev = $catatan !== '' ? $catatan : 'Draf surat dikembalikan oleh Kaprodi untuk perbaikan format/isi oleh Admin.';
        mysqli_query($conn, "UPDATE pengajuan_surat SET id_status_terkini = 3 WHERE id_pengajuan = $id_p");
        mysqli_query($conn, "
            INSERT INTO catatan_revisi (id_pengajuan, id_user_pengirim, pesan_revisi, is_resolved, created_at)
            VALUES ($id_p, $id_user, '$pesan_rev', 0, NOW())
        ");
        mysqli_query($conn, "
            INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
            VALUES ($id_p, 3, $id_user, 'Kaprodi meminta revisi: $pesan_rev', NOW())
        ");

        header("Location: persetujuan.php?msg=revised");
        exit;
    }
}

// Ambil daftar pengajuan Menunggu TTD / Persetujuan Kaprodi (id_status_terkini = 5) pada prodi Kaprodi
$q_antrian = mysqli_query($conn, "
    SELECT ps.*, m.nama_lengkap, m.nim, m.angkatan, js.nama_surat, js.kode_surat, im.nama_instansi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    LEFT JOIN instansi_mitra im ON ps.id_instansi = im.id_instansi
    WHERE m.id_prodi = $id_prodi_kaprodi AND ps.id_status_terkini = 5
    ORDER BY FIELD(ps.tingkat_urgensi, 'Sangat Mendesak', 'Mendesak', 'Normal'), ps.tanggal_dibutuhkan ASC
");
$antrian = [];
while ($r = mysqli_fetch_assoc($q_antrian)) $antrian[] = $r;

$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : ($antrian[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($antrian as $a) {
    if ($a['id_pengajuan'] == $selected_id) { $aktif = $a; break; }
}

require_once '../includes/sidebar_kaprodi.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Persetujuan draf surat</h3>
    <p class="text-muted small mb-0">Tinjau isi draf surat yang telah diverifikasi admin sebelum diteruskan untuk penomoran dan tanda tangan.</p>
</div>

<?php if (isset($_GET['msg']) && $_GET['msg'] === 'approved'): ?>
    <div class="alert alert-success py-2 small">Draf surat berhasil disetujui dan diteruskan ke tahap berikutnya.</div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'revised'): ?>
    <div class="alert alert-warning py-2 small">Catatan revisi telah dikirim kembali ke Admin Prodi.</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Kolom Kiri: Daftar Menunggu Persetujuan -->
    <div class="col-lg-4">
        <div class="fw-bold small mb-3">Menunggu persetujuan (<?= count($antrian) ?>)</div>

        <?php if (empty($antrian)): ?>
            <div class="card-clean p-4 text-center text-muted small">
                <i class="bi bi-check2-circle fs-2 text-success d-block mb-2"></i>
                Tidak ada draf surat yang menunggu persetujuan saat ini.
            </div>
        <?php else: foreach ($antrian as $item):
            $u_cls = 'urg-normal';
            if ($item['tingkat_urgensi'] == 'Sangat Mendesak') $u_cls = 'urg-sangat';
            elseif ($item['tingkat_urgensi'] == 'Mendesak') $u_cls = 'urg-mendesak';
            $is_act = ($item['id_pengajuan'] == $selected_id) ? 'active' : '';
        ?>
        <a href="?id=<?= $item['id_pengajuan'] ?>" class="card-queue mb-3 <?= $is_act ?>">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars($item['kode_antrian']) ?></span>
                <span class="badge-urg <?= $u_cls ?>"><?= htmlspecialchars($item['tingkat_urgensi']) ?></span>
            </div>
            <div class="fw-bold text-dark mb-1"><?= htmlspecialchars($item['nama_lengkap']) ?></div>
            <div class="text-muted small mb-1"><?= htmlspecialchars($item['nama_surat']) ?></div>
            <div class="text-secondary" style="font-size:11px;">Dibutuhkan: <?= tgl_indo($item['tanggal_dibutuhkan']) ?></div>
        </a>
        <?php endforeach; endif; ?>
    </div>

    <!-- Kolom Kanan: Pratinjau Draf Surat & Form Persetujuan -->
    <div class="col-lg-8">
        <?php if ($aktif):
            $id_p = (int)$aktif['id_pengajuan'];
            $q_det = mysqli_query($conn, "SELECT * FROM detail_pengajuan WHERE id_pengajuan = $id_p");
            $instansi_tujuan = $aktif['nama_instansi'] ?: ($aktif['nama_instansi_manual'] ?: '-');
        ?>
        <!-- Pratinjau Kertas Surat -->
        <div class="letter-paper mb-3">
            <div class="letter-kop">
                <div class="small text-uppercase fw-semibold text-muted">Kementerian Pendidikan Tinggi, Sains, dan Teknologi</div>
                <div class="fs-6 fw-bold text-uppercase">Program Studi <?= htmlspecialchars($kaprodi['nama_prodi']) ?></div>
                <div class="text-muted" style="font-size:11px;">Jl. Dr. Setiabudhi No. 229, Bandung 40154</div>
            </div>

            <div class="text-center mb-4">
                <div class="fw-bold text-decoration-underline text-uppercase"><?= htmlspecialchars($aktif['nama_surat']) ?></div>
                <div class="text-muted small">Nomor: [Otomatis]/FT-UNIV/<?= htmlspecialchars($kaprodi['kode_prodi']) ?>/<?= htmlspecialchars($aktif['kode_surat']) ?>/XII/<?= date('Y') ?></div>
            </div>

            <p>Ketua Program Studi <?= htmlspecialchars($kaprodi['nama_prodi']) ?> dengan ini menerangkan bahwa mahasiswa di bawah ini:</p>

            <div class="bg-light rounded-3 p-3 my-3 border">
                <table class="table table-borderless table-sm mb-0 small">
                    <tr>
                        <td class="text-muted" style="width:170px;">Nama</td>
                        <td class="fw-semibold"><?= htmlspecialchars($aktif['nama_lengkap']) ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">NIM</td>
                        <td class="fw-semibold"><?= htmlspecialchars($aktif['nim']) ?></td>
                    </tr>
                    <?php if ($instansi_tujuan !== '-'): ?>
                    <tr>
                        <td class="text-muted">Instansi Tujuan</td>
                        <td class="fw-semibold"><?= htmlspecialchars($instansi_tujuan) ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php while ($dt = mysqli_fetch_assoc($q_det)): ?>
                    <tr>
                        <td class="text-muted"><?= htmlspecialchars($dt['label_isian']) ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars($dt['nilai_isian']) ?></td>
                    </tr>
                    <?php endwhile; ?>
                </table>
            </div>

            <p>Adalah benar mahasiswa aktif Program Studi <?= htmlspecialchars($kaprodi['nama_prodi']) ?> dan mengajukan permohonan layanan administrasi sesuai keterangan di atas untuk digunakan sebagaimana mestinya.</p>

            <div class="row mt-4 pt-2">
                <div class="col-6"></div>
                <div class="col-6">
                    <div>Bandung, <?= tgl_indo(date('Y-m-d')) ?></div>
                    <div class="fw-semibold mb-5">Ketua Program Studi,</div>
                    <div class="fw-bold"><?= htmlspecialchars($kaprodi['nama_dosen']) ?></div>
                    <div class="text-muted small">NIP. <?= htmlspecialchars($kaprodi['nip']) ?></div>
                </div>
            </div>
        </div>

        <!-- Kotak Catatan Revisi & Tombol Aksi -->
        <form method="POST" class="card-clean p-4">
            <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
            <label class="form-label small fw-semibold">Catatan revisi</label>
            <textarea name="catatan_revisi" class="form-control mb-3" rows="2" placeholder="Isi catatan apabila draf perlu diperbaiki oleh admin sebelum disetujui..."></textarea>

            <div class="d-flex justify-content-end gap-2">
                <button type="submit" name="btn_revisi" class="btn btn-outline-secondary px-4 fw-semibold">Minta revisi</button>
                <button type="submit" name="btn_setujui" class="btn btn-teal px-4">Setujui dan teruskan</button>
            </div>
        </form>
        <?php else: ?>
        <div class="card-clean p-5 text-center text-muted">
            Pilih pengajuan di sebelah kiri untuk meninjau draf surat.
        </div>
        <?php endif; ?>
    </div>
</div>

</div></body></html>