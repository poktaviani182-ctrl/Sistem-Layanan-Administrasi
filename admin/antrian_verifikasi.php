<?php
require_once '../includes/auth_admin.php';

// 1. Aksi Validasi per Dokumen (Valid / Tolak)
if (isset($_GET['set_doc']) && isset($_GET['id_lam']) && isset($_GET['id_p'])) {
    $id_lam = (int)$_GET['id_lam'];
    $id_p   = (int)$_GET['id_p'];
    $st_doc = $_GET['set_doc'] === 'Valid' ? 'Valid' : 'Ditolak';

    mysqli_query($conn, "UPDATE lampiran_pengajuan SET status_validasi = '$st_doc', nip_staf_validator = '$nip' WHERE id_lampiran = $id_lam");
    header("Location: antrian_verifikasi.php?id=$id_p");
    exit;
}

// 2. Aksi Form Kanan: Minta Revisi ATAU Teruskan ke Kaprodi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan'])) {
    $id_p    = (int)$_POST['id_pengajuan'];
    $catatan = mysqli_real_escape_string($conn, trim($_POST['catatan_revisi'] ?? ''));

    $q_m = mysqli_query($conn, "
        SELECT ps.kode_antrian, js.nama_surat, u.id_user AS id_u_mhs
        FROM pengajuan_surat ps
        JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
        JOIN mahasiswa m ON ps.nim = m.nim
        JOIN users u ON m.nim = u.username
        WHERE ps.id_pengajuan = $id_p
    ");
    $info_m = mysqli_fetch_assoc($q_m);
    $id_u_mhs = (int)$info_m['id_u_mhs'];

    if (isset($_POST['btn_revisi'])) {
        $pesan_rev = $catatan !== '' ? $catatan : 'Terdapat dokumen persyaratan yang belum sesuai. Silakan unggah ulang dokumen yang ditolak.';
        mysqli_query($conn, "UPDATE pengajuan_surat SET id_status_terkini = 3 WHERE id_pengajuan = $id_p");
        mysqli_query($conn, "INSERT INTO catatan_revisi (id_pengajuan, id_user_pengirim, pesan_revisi, is_resolved, created_at) VALUES ($id_p, $id_user, '$pesan_rev', 0, NOW())");
        mysqli_query($conn, "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan) VALUES ($id_p, 3, $id_user, 'Admin meminta revisi: $pesan_rev', NOW())");
        mysqli_query($conn, "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at) VALUES ($id_u_mhs, $id_p, 'Dokumen perlu revisi', '$pesan_rev', 'Web', 0, NOW())");

        header("Location: antrian_verifikasi.php?msg=revisi");
        exit;
    }

    if (isset($_POST['btn_teruskan'])) {
        // Ubah status ke 5 (Menunggu TTD / Persetujuan Kaprodi)
        mysqli_query($conn, "UPDATE pengajuan_surat SET id_status_terkini = 5 WHERE id_pengajuan = $id_p");
        mysqli_query($conn, "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan) VALUES ($id_p, 5, $id_user, 'Berkas valid, draf surat diteruskan ke Kaprodi', NOW())");
        mysqli_query($conn, "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at) VALUES ($id_u_mhs, $id_p, 'Menunggu tanda tangan Kaprodi', 'Draf {$info_m['nama_surat']} ({$info_m['kode_antrian']}) telah lolos verifikasi admin dan diteruskan ke Kaprodi.', 'Web', 0, NOW())");

        header("Location: antrian_verifikasi.php?msg=teruskan");
        exit;
    }
}

// Hitung jumlah per filter pill
$q_cnt = mysqli_query($conn, "
    SELECT 
        COUNT(*) AS semua,
        SUM(CASE WHEN tingkat_urgensi = 'Mendesak' THEN 1 ELSE 0 END) AS mendesak,
        SUM(CASE WHEN tingkat_urgensi = 'Sangat Mendesak' THEN 1 ELSE 0 END) AS sangat_mendesak,
        SUM(CASE WHEN id_status_terkini = 3 THEN 1 ELSE 0 END) AS perlu_revisi
    FROM pengajuan_surat WHERE id_status_terkini IN (1, 2, 3)
");
$cnt = mysqli_fetch_assoc($q_cnt);

$filter = $_GET['filter'] ?? 'semua';
$where  = "ps.id_status_terkini IN (1, 2, 3)";
if ($filter === 'mendesak') $where .= " AND ps.tingkat_urgensi = 'Mendesak'";
elseif ($filter === 'sangat') $where .= " AND ps.tingkat_urgensi = 'Sangat Mendesak'";
elseif ($filter === 'revisi') $where .= " AND ps.id_status_terkini = 3";

$q_list = mysqli_query($conn, "
    SELECT ps.*, m.nama_lengkap, m.nim, p.kode_prodi, js.nama_surat
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    WHERE $where
    ORDER BY FIELD(ps.tingkat_urgensi, 'Sangat Mendesak', 'Mendesak', 'Normal'), ps.tanggal_dibutuhkan ASC
");
$antrian = [];
while ($r = mysqli_fetch_assoc($q_list)) $antrian[] = $r;

$selected_id = isset($_GET['id']) ? (int)$_GET['id'] : ($antrian[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($antrian as $a) {
    if ($a['id_pengajuan'] == $selected_id) { $aktif = $a; break; }
}

require_once '../includes/sidebar_admin.php';
?>

<div class="mb-3">
    <h3 class="fw-bold mb-1">Antrian verifikasi</h3>
    <p class="text-muted small mb-0">Periksa kelengkapan dokumen mahasiswa sebelum meneruskan draf ke Kaprodi.</p>
</div>

<?php if (isset($_GET['msg']) && $_GET['msg'] === 'teruskan'): ?>
    <div class="alert alert-success py-2 small">Pengajuan berhasil diverifikasi dan diteruskan ke Kaprodi.</div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'revisi'): ?>
    <div class="alert alert-warning py-2 small">Permintaan revisi telah dikirim ke mahasiswa.</div>
<?php endif; ?>

<!-- Filter Pills -->
<div class="d-flex flex-wrap gap-2 mb-4">
    <a href="?filter=semua" class="filter-pill <?= $filter=='semua' ? 'active' : '' ?>">Semua (<?= (int)$cnt['semua'] ?>)</a>
    <a href="?filter=mendesak" class="filter-pill <?= $filter=='mendesak' ? 'active' : '' ?>">Mendesak (<?= (int)$cnt['mendesak'] ?>)</a>
    <a href="?filter=sangat" class="filter-pill <?= $filter=='sangat' ? 'active' : '' ?>">Sangat mendesak (<?= (int)$cnt['sangat_mendesak'] ?>)</a>
    <a href="?filter=revisi" class="filter-pill <?= $filter=='revisi' ? 'active' : '' ?>">Perlu revisi (<?= (int)$cnt['perlu_revisi'] ?>)</a>
</div>

<div class="row g-4">
    <!-- Kolom Kiri: Daftar Antrian -->
    <div class="col-lg-5">
        <?php if (empty($antrian)): ?>
            <div class="card-clean p-4 text-center text-muted small">Tidak ada pengajuan pada kategori ini.</div>
        <?php else: foreach ($antrian as $item):
            $is_act = ($item['id_pengajuan'] == $selected_id) ? 'active' : '';
            if ($item['id_status_terkini'] == 3) {
                $b_cls = 'urg-revisi'; $b_txt = 'Perlu revisi';
            } elseif ($item['tingkat_urgensi'] == 'Sangat Mendesak') {
                $b_cls = 'urg-sangat'; $b_txt = 'Sangat mendesak';
            } elseif ($item['tingkat_urgensi'] == 'Mendesak') {
                $b_cls = 'urg-mendesak'; $b_txt = 'Mendesak';
            } else {
                $b_cls = 'urg-normal'; $b_txt = 'Normal';
            }
        ?>
        <div class="card-queue mb-3 d-flex justify-content-between align-items-center <?= $is_act ?>">
            <div>
                <div class="d-flex align-items-center gap-2 mb-1">
                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars($item['kode_antrian']) ?></span>
                    <span class="badge-urg <?= $b_cls ?>"><?= $b_txt ?></span>
                </div>
                <div class="fw-bold text-dark"><?= htmlspecialchars($item['nama_lengkap']) ?></div>
                <div class="text-muted small"><?= htmlspecialchars($item['nama_surat']) ?></div>
            </div>
            <a href="?filter=<?= urlencode($filter) ?>&id=<?= $item['id_pengajuan'] ?>" class="btn <?= $is_act ? 'btn-teal' : 'btn-outline-secondary' ?> btn-sm px-3">
                Verifikasi
            </a>
        </div>
        <?php endforeach; endif; ?>
    </div>

    <!-- Kolom Kanan: Detail Verifikasi Dokumen -->
    <div class="col-lg-7">
        <?php if ($aktif):
            $id_p = (int)$aktif['id_pengajuan'];
            $q_docs = mysqli_query($conn, "
                SELECT lp.*, pd.nama_syarat
                FROM lampiran_pengajuan lp
                JOIN persyaratan_dokumen pd ON lp.id_syarat = pd.id_syarat
                WHERE lp.id_pengajuan = $id_p
            ");
        ?>
        <div class="card-clean p-4">
            <div class="text-muted small mb-1"><?= htmlspecialchars($aktif['kode_antrian']) ?></div>
            <h5 class="fw-bold mb-1">Detail verifikasi</h5>
            <div class="text-muted small mb-4">
                <?= htmlspecialchars($aktif['nama_lengkap']) ?> (NIM <?= htmlspecialchars($aktif['nim']) ?> &bull; <?= htmlspecialchars($aktif['kode_prodi']) ?>) &bull; Dibutuhkan <?= tgl_indo($aktif['tanggal_dibutuhkan']) ?>
            </div>

            <div class="fw-semibold small mb-3">Daftar periksa dokumen</div>

            <?php if (mysqli_num_rows($q_docs) === 0): ?>
                <div class="alert alert-light border small text-muted">Tidak ada lampiran dokumen pada pengajuan ini.</div>
            <?php else: while ($doc = mysqli_fetch_assoc($q_docs)):
                $st = $doc['status_validasi'];
                $card_style = ($st == 'Ditolak') ? 'background:#FEF2F2;border-color:#FECACA;' : '';
                $badge_st = ($st == 'Valid') ? 'bg-success-subtle text-success' : (($st == 'Ditolak') ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning');
            ?>
            <div class="border rounded-3 p-3 mb-3" style="<?= $card_style ?>">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-semibold small"><?= htmlspecialchars($doc['nama_syarat']) ?></span>
                    <span class="badge <?= $badge_st ?>"><?= htmlspecialchars($st) ?></span>
                </div>
                <div class="d-flex justify-content-between align-items-center">
                    <a href="../<?= htmlspecialchars($doc['file_path']) ?>" target="_blank" class="small text-decoration-none" style="color:#147D7B;">
                        <i class="bi bi-file-earmark-pdf me-1"></i><?= basename($doc['file_path']) ?>
                    </a>
                    <div class="btn-group btn-group-sm">
                        <a href="?set_doc=Valid&id_lam=<?= $doc['id_lampiran'] ?>&id_p=<?= $id_p ?>" class="btn <?= $st=='Valid' ? 'btn-success' : 'btn-outline-success' ?>">Valid</a>
                        <a href="?set_doc=Ditolak&id_lam=<?= $doc['id_lampiran'] ?>&id_p=<?= $id_p ?>" class="btn <?= $st=='Ditolak' ? 'btn-danger' : 'btn-outline-danger' ?>">Tolak</a>
                    </div>
                </div>
            </div>
            <?php endwhile; endif; ?>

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

</div></body></html>