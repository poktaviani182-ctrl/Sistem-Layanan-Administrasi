<?php
require_once '../includes/auth_admin.php';

// Otomatis buat tabel pengumuman & faq jika belum ada di database
mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `pengumuman` (
        `id_pengumuman` INT AUTO_INCREMENT PRIMARY KEY,
        `nip_staf` VARCHAR(30) DEFAULT NULL,
        `judul` VARCHAR(200) NOT NULL,
        `isi_pengumuman` TEXT NOT NULL,
        `is_published` TINYINT(1) DEFAULT 1,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

mysqli_query($conn, "
    CREATE TABLE IF NOT EXISTS `faq` (
        `id_faq` INT AUTO_INCREMENT PRIMARY KEY,
        `pertanyaan` VARCHAR(255) NOT NULL,
        `jawaban` TEXT NOT NULL,
        `urutan` INT DEFAULT 1
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// Isi data awal otomatis jika tabel masih kosong
$cek_p = mysqli_query($conn, "SELECT COUNT(*) AS total FROM pengumuman");
if ((int)mysqli_fetch_assoc($cek_p)['total'] === 0) {
    mysqli_query($conn, "INSERT INTO pengumuman (nip_staf, judul, isi_pengumuman, is_published, created_at) VALUES 
        ('$nip', 'Jadwal Layanan Administrasi Akhir Semester', 'Pengajuan surat pengantar magang dan penelitian harap diajukan maksimal 3 hari kerja sebelum tanggal dibutuhkan.', 1, NOW())
    ");
}

$cek_f = mysqli_query($conn, "SELECT COUNT(*) AS total FROM faq");
if ((int)mysqli_fetch_assoc($cek_f)['total'] === 0) {
    mysqli_query($conn, "INSERT INTO faq (pertanyaan, jawaban, urutan) VALUES 
        ('Berapa lama proses penerbitan surat?', 'Estimasi proses penerbitan adalah 2 sampai 5 hari kerja tergantung jenis surat dan kelengkapan berkas.', 1),
        ('Bagaimana jika dokumen saya ditolak admin?', 'Silakan buka menu Riwayat Pengajuan, lihat catatan revisi dari admin, lalu unggah ulang dokumen yang diminta.', 2)
    ");
}

// Proses Simpan Pengumuman Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_pengumuman'])) {
    $judul = mysqli_real_escape_string($conn, trim($_POST['judul']));
    $isi   = mysqli_real_escape_string($conn, trim($_POST['isi_pengumuman']));
    mysqli_query($conn, "INSERT INTO pengumuman (nip_staf, judul, isi_pengumuman, is_published, created_at) VALUES ('$nip', '$judul', '$isi', 1, NOW())");
    header("Location: pengumuman_faq.php?ok=pengumuman");
    exit;
}

// Proses Hapus Pengumuman
if (isset($_GET['hapus_pengumuman'])) {
    $id_pg = (int)$_GET['hapus_pengumuman'];
    mysqli_query($conn, "DELETE FROM pengumuman WHERE id_pengumuman = $id_pg");
    header("Location: pengumuman_faq.php?ok=hapus");
    exit;
}

// Proses Simpan FAQ Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_faq'])) {
    $tanya = mysqli_real_escape_string($conn, trim($_POST['pertanyaan']));
    $jawab = mysqli_real_escape_string($conn, trim($_POST['jawaban']));
    mysqli_query($conn, "INSERT INTO faq (pertanyaan, jawaban, urutan) VALUES ('$tanya', '$jawab', 99)");
    header("Location: pengumuman_faq.php?ok=faq");
    exit;
}

// Proses Hapus FAQ
if (isset($_GET['hapus_faq'])) {
    $id_fq = (int)$_GET['hapus_faq'];
    mysqli_query($conn, "DELETE FROM faq WHERE id_faq = $id_fq");
    header("Location: pengumuman_faq.php?ok=hapus");
    exit;
}

$q_peng = mysqli_query($conn, "SELECT * FROM pengumuman ORDER BY created_at DESC");
$q_faq  = mysqli_query($conn, "SELECT * FROM faq ORDER BY urutan ASC, id_faq ASC");

require_once '../includes/sidebar_admin.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Pengumuman dan FAQ</h3>
    <p class="text-muted small mb-0">Kelola informasi layanan administrasi dan pertanyaan yang sering diajukan mahasiswa.</p>
</div>

<?php if (isset($_GET['ok'])): ?>
    <div class="alert alert-success py-2 small">Perubahan pada Pengumuman / FAQ berhasil disimpan.</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Kolom Kiri: Pengumuman -->
    <div class="col-lg-6">
        <div class="card-clean p-4 mb-3">
            <h6 class="fw-bold mb-3">Buat Pengumuman Baru</h6>
            <form method="POST">
                <input type="text" name="judul" class="form-control form-control-sm mb-2" placeholder="Judul pengumuman..." required>
                <textarea name="isi_pengumuman" class="form-control form-control-sm mb-2" rows="2" placeholder="Isi pengumuman..." required></textarea>
                <button type="submit" name="simpan_pengumuman" class="btn btn-teal btn-sm">Terbitkan Pengumuman</button>
            </form>
        </div>

        <div class="card-clean p-4">
            <h6 class="fw-bold mb-3">Daftar Pengumuman Aktif</h6>
            <?php if (mysqli_num_rows($q_peng) === 0): ?>
                <div class="text-muted small">Belum ada pengumuman.</div>
            <?php else: while ($p = mysqli_fetch_assoc($q_peng)): ?>
                <div class="border-bottom pb-2 mb-2 small d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-bold"><?= htmlspecialchars($p['judul']) ?></div>
                        <div class="text-muted"><?= htmlspecialchars($p['isi_pengumuman']) ?></div>
                    </div>
                    <a href="?hapus_pengumuman=<?= $p['id_pengumuman'] ?>" class="text-danger small text-decoration-none" title="Hapus" onclick="return confirm('Hapus pengumuman ini?')"><i class="bi bi-trash"></i></a>
                </div>
            <?php endwhile; endif; ?>
        </div>
    </div>

    <!-- Kolom Kanan: FAQ -->
    <div class="col-lg-6">
        <div class="card-clean p-4 mb-3">
            <h6 class="fw-bold mb-3">Tambah FAQ Baru</h6>
            <form method="POST">
                <input type="text" name="pertanyaan" class="form-control form-control-sm mb-2" placeholder="Pertanyaan..." required>
                <textarea name="jawaban" class="form-control form-control-sm mb-2" rows="2" placeholder="Jawaban..." required></textarea>
                <button type="submit" name="simpan_faq" class="btn btn-teal btn-sm">Simpan FAQ</button>
            </form>
        </div>

        <div class="card-clean p-4">
            <h6 class="fw-bold mb-3">Daftar FAQ</h6>
            <?php if (mysqli_num_rows($q_faq) === 0): ?>
                <div class="text-muted small">Belum ada data FAQ.</div>
            <?php else: while ($f = mysqli_fetch_assoc($q_faq)): ?>
                <div class="border-bottom pb-2 mb-2 small d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-bold">Q: <?= htmlspecialchars($f['pertanyaan']) ?></div>
                        <div class="text-muted">A: <?= htmlspecialchars($f['jawaban']) ?></div>
                    </div>
                    <a href="?hapus_faq=<?= $f['id_faq'] ?>" class="text-danger small text-decoration-none" title="Hapus" onclick="return confirm('Hapus FAQ ini?')"><i class="bi bi-trash"></i></a>
                </div>
            <?php endwhile; endif; ?>
        </div>
    </div>
</div>

</div></body></html>