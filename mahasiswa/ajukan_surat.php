<?php
require_once '../includes/auth_mahasiswa.php';

// Ambil semua jenis surat aktif & instansi mitra
$q_jenis = mysqli_query($conn, "SELECT * FROM jenis_surat WHERE is_active = 1 ORDER BY nama_surat ASC");
$jenis_list = [];
while ($r = mysqli_fetch_assoc($q_jenis)) $jenis_list[] = $r;

$q_instansi = mysqli_query($conn, "SELECT * FROM instansi_mitra ORDER BY nama_instansi ASC");

// Ambil mapping syarat dokumen per jenis surat untuk ditampilkan dinamis via JS
$q_syarat = mysqli_query($conn, "
    SELECT a.id_jenis_surat, a.wajib, p.id_syarat, p.nama_syarat, p.format_file, p.max_size_mb
    FROM aturan_syarat_surat a
    JOIN persyaratan_dokumen p ON a.id_syarat = p.id_syarat
    ORDER BY a.wajib DESC, p.id_syarat ASC
");
$syarat_map = [];
while ($s = mysqli_fetch_assoc($q_syarat)) {
    $syarat_map[$s['id_jenis_surat']][] = $s;
}

$pesan_sukses = "";
$pesan_error  = "";

// Proses Simpan Pengajuan Surat Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_pengajuan'])) {
    $id_jenis_surat     = (int)$_POST['id_jenis_surat'];
    $id_instansi        = !empty($_POST['id_instansi']) ? (int)$_POST['id_instansi'] : "NULL";
    $nama_instansi_man  = !empty($_POST['nama_instansi_manual']) ? "'" . mysqli_real_escape_string($conn, $_POST['nama_instansi_manual']) . "'" : "NULL";
    $tanggal_dibutuhkan = mysqli_real_escape_string($conn, $_POST['tanggal_dibutuhkan']);
    $tingkat_urgensi    = mysqli_real_escape_string($conn, $_POST['tingkat_urgensi']);
    $alasan_urgensi     = !empty($_POST['alasan_urgensi']) ? "'" . mysqli_real_escape_string($conn, $_POST['alasan_urgensi']) . "'" : "NULL";

    // Ambil tahun akademik aktif
    $q_ta = mysqli_query($conn, "SELECT id_tahun_akademik FROM tahun_akademik WHERE status_aktif = 1 LIMIT 1");
    $id_ta = (int)(mysqli_fetch_assoc($q_ta)['id_tahun_akademik'] ?? 5);

    // Generate kode antrian otomatis: PRODI-YYYY-XXXX
    $q_cnt = mysqli_query($conn, "SELECT COUNT(*) AS jml FROM pengajuan_surat");
    $next_num = str_pad((int)mysqli_fetch_assoc($q_cnt)['jml'] + 1, 4, '0', STR_PAD_LEFT);
    $kode_antrian = "PRODI-" . date('Y') . "-" . $next_num;

    $sql_ins = "
        INSERT INTO pengajuan_surat 
        (nim, id_jenis_surat, id_tahun_akademik, id_instansi, id_status_terkini, kode_antrian, nama_instansi_manual, tanggal_ajuan, tanggal_dibutuhkan, tingkat_urgensi, alasan_urgensi)
        VALUES 
        ('$nim', $id_jenis_surat, $id_ta, $id_instansi, 1, '$kode_antrian', $nama_instansi_man, NOW(), '$tanggal_dibutuhkan', '$tingkat_urgensi', $alasan_urgensi)
    ";

    if (mysqli_query($conn, $sql_ins)) {
        $id_pengajuan_baru = mysqli_insert_id($conn);

        // Simpan detail isian tambahan (keperluan, judul, dll)
        if (!empty($_POST['keperluan'])) {
            $val = mysqli_real_escape_string($conn, $_POST['keperluan']);
            mysqli_query($conn, "INSERT INTO detail_pengajuan (id_pengajuan, nama_key, label_isian, nilai_isian) VALUES ($id_pengajuan_baru, 'keperluan', 'Keperluan / Keterangan', '$val')");
        }

        // Upload file lampiran persyaratan
        $upload_dir = "../uploads/syarat/";
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

        if (!empty($_FILES['dokumen']['name'])) {
            foreach ($_FILES['dokumen']['name'] as $id_syarat => $filename) {
                if ($_FILES['dokumen']['error'][$id_syarat] === UPLOAD_ERR_OK) {
                    $ext = pathinfo($filename, PATHINFO_EXTENSION);
                    $new_name = $nim . "_" . $id_pengajuan_baru . "_" . (int)$id_syarat . "." . $ext;
                    $dest = $upload_dir . $new_name;
                    if (move_uploaded_file($_FILES['dokumen']['tmp_name'][$id_syarat], $dest)) {
                        $db_path = "uploads/syarat/" . $new_name;
                        mysqli_query($conn, "
                            INSERT INTO lampiran_pengajuan (id_pengajuan, id_syarat, file_path, status_validasi)
                            VALUES ($id_pengajuan_baru, " . (int)$id_syarat . ", '$db_path', 'Menunggu')
                        ");
                    }
                }
            }
        }

        // Catat riwayat status awal
        mysqli_query($conn, "
            INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
            VALUES ($id_pengajuan_baru, 1, $id_user, 'Pengajuan dikirim mahasiswa', NOW())
        ");

        header("Location: riwayat_pengajuan.php?id=$id_pengajuan_baru&sukses=1");
        exit;
    } else {
        $pesan_error = "Gagal mengirim pengajuan: " . mysqli_error($conn);
    }
}

require_once '../includes/sidebar_mahasiswa.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Ajukan surat baru</h3>
    <p class="text-muted small mb-0">Lengkapi dokumen persyaratan agar pengajuan dapat segera diverifikasi oleh staf prodi.</p>
</div>

<?php if ($pesan_error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($pesan_error) ?></div>
<?php endif; ?>

<!-- Stepper 4 Tahap -->
<div class="card-clean p-3 mb-4">
    <div class="stepper-box">
        <div class="step-item" id="st-ind-1">
            <div class="step-circle step-active">1</div>
            <div class="step-label">1. Pilih jenis surat</div>
        </div>
        <div class="step-item" id="st-ind-2">
            <div class="step-circle step-pending">2</div>
            <div class="step-label">2. Isi data</div>
        </div>
        <div class="step-item" id="st-ind-3">
            <div class="step-circle step-pending">3</div>
            <div class="step-label">3. Unggah dokumen</div>
        </div>
        <div class="step-item" id="st-ind-4">
            <div class="step-circle step-pending">4</div>
            <div class="step-label">4. Tinjau dan kirim</div>
        </div>
    </div>
</div>

<form method="POST" enctype="multipart/form-data" id="formAjukan">
    <div class="row g-4">
        <!-- Kolom Kiri: Form & Upload Dokumen -->
        <div class="col-lg-8">
            <!-- Step 1: Pilih Jenis Surat -->
            <div class="card-clean p-4 mb-3">
                <h6 class="fw-bold mb-3">1. Pilih Jenis Surat</h6>
                <select name="id_jenis_surat" id="selectJenisSurat" class="form-select" required onchange="updateFormSurat()">
                    <option value="">-- Pilih Jenis Surat Administrasi --</option>
                    <?php foreach ($jenis_list as $j): ?>
                        <option value="<?= $j['id_jenis_surat'] ?>" 
                                data-nama="<?= htmlspecialchars($j['nama_surat']) ?>"
                                data-estimasi="<?= $j['estimasi_hari'] ?>"
                                data-prodi="<?= $j['selesai_di_prodi'] ?>">
                            <?= htmlspecialchars($j['nama_surat']) ?> (Estimasi <?= $j['estimasi_hari'] ?> hari kerja)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Step 2: Isi Data Pengajuan -->
            <div class="card-clean p-4 mb-3">
                <h6 class="fw-bold mb-3">2. Data & Keperluan Surat</h6>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Instansi Tujuan (Opsional)</label>
                        <select name="id_instansi" class="form-select">
                            <option value="">-- Pilih Instansi Mitra / Kosongkan --</option>
                            <?php while ($ins = mysqli_fetch_assoc($q_instansi)): ?>
                                <option value="<?= $ins['id_instansi'] ?>"><?= htmlspecialchars($ins['nama_instansi']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Atau Tulis Nama Instansi Manual</label>
                        <input type="text" name="nama_instansi_manual" class="form-control" placeholder="Contoh: PT Telkom Indonesia">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Keperluan / Judul Penelitian / Keterangan</label>
                        <textarea name="keperluan" class="form-control" rows="2" placeholder="Tuliskan keperluan pengajuan surat secara singkat dan jelas..." required></textarea>
                    </div>
                </div>
            </div>

            <!-- Step 3: Unggah Dokumen Persyaratan -->
            <div class="card-clean p-4">
                <h6 class="fw-bold mb-3">3. Unggah Dokumen Persyaratan</h6>
                <div id="containerDokumen">
                    <div class="text-muted small py-3 text-center">Silakan pilih jenis surat terlebih dahulu untuk melihat daftar dokumen persyaratan.</div>
                </div>
            </div>
        </div>

        <!-- Kolom Kanan: Ringkasan Pengajuan (Sticky seperti Mockup) -->
        <div class="col-lg-4">
            <div class="card-clean p-4 position-sticky" style="top: 24px;">
                <h6 class="fw-bold mb-1">Ringkasan pengajuan</h6>
                <p class="text-muted small mb-3">Pastikan jadwal dan tingkat urgensi sudah sesuai.</p>

                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Jenis surat</span>
                    <span class="fw-semibold text-end" id="sumNamaSurat" style="max-width:180px;">-</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small mb-3">
                    <span class="text-muted">Estimasi proses</span>
                    <span class="fw-semibold" id="sumEstimasi">-</span>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tanggal dibutuhkan</label>
                    <input type="date" name="tanggal_dibutuhkan" class="form-control" value="<?= date('Y-m-d', strtotime('+5 days')) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tingkat urgensi</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="tingkat_urgensi" id="urg1" value="Normal" checked onchange="toggleAlasanUrgensi()">
                        <label class="btn btn-outline-success btn-sm" for="urg1">Normal</label>

                        <input type="radio" class="btn-check" name="tingkat_urgensi" id="urg2" value="Mendesak" onchange="toggleAlasanUrgensi()">
                        <label class="btn btn-outline-warning btn-sm" for="urg2">Mendesak</label>

                        <input type="radio" class="btn-check" name="tingkat_urgensi" id="urg3" value="Sangat Mendesak" onchange="toggleAlasanUrgensi()">
                        <label class="btn btn-outline-danger btn-sm" for="urg3">Sangat mendesak</label>
                    </div>
                </div>

                <div class="mb-3 d-none" id="boxAlasanUrgensi">
                    <label class="form-label small fw-semibold text-danger">Alasan urgensi *</label>
                    <input type="text" name="alasan_urgensi" class="form-control form-control-sm" placeholder="Jelaskan alasan mendesak...">
                </div>

                <div class="d-flex gap-2 mt-4">
                    <a href="dashboard.php" class="btn btn-light border w-50">Kembali</a>
                    <button type="submit" name="kirim_pengajuan" class="btn btn-orange w-50">Kirim pengajuan</button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const syaratMap = <?= json_encode($syarat_map) ?>;

function updateFormSurat() {
    const sel = document.getElementById('selectJenisSurat');
    const opt = sel.options[sel.selectedIndex];
    const idJenis = sel.value;

    document.getElementById('sumNamaSurat').innerText = idJenis ? opt.dataset.nama : '-';
    document.getElementById('sumEstimasi').innerText  = idJenis ? opt.dataset.estimasi + ' hari kerja' : '-';

    // Update stepper warna
    if (idJenis) {
        document.querySelector('#st-ind-1 .step-circle').className = 'step-circle step-done';
        document.querySelector('#st-ind-2 .step-circle').className = 'step-circle step-done';
        document.querySelector('#st-ind-3 .step-circle').className = 'step-circle step-active';
    }

    const box = document.getElementById('containerDokumen');
    if (!idJenis || !syaratMap[idJenis]) {
        box.innerHTML = '<div class="text-muted small py-3 text-center">Tidak ada dokumen khusus yang dipersyaratkan.</div>';
        return;
    }

    let html = '';
    syaratMap[idJenis].forEach(item => {
        const wajibBadge = item.wajib == 1 
            ? '<span class="text-danger small fw-semibold ms-1">Wajib</span>' 
            : '<span class="text-muted small ms-1">Opsional</span>';
        const reqAttr = item.wajib == 1 ? 'required' : '';
        html += `
            <div class="border rounded-3 p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div><strong>${item.nama_syarat}</strong> ${wajibBadge}</div>
                    <span class="badge bg-light text-secondary border">Format: ${item.format_file.toUpperCase()} &bull; Maks ${item.max_size_mb} MB</span>
                </div>
                <input type="file" name="dokumen[${item.id_syarat}]" class="form-control form-control-sm" ${reqAttr}>
            </div>
        `;
    });
    box.innerHTML = html;
}

function toggleAlasanUrgensi() {
    const isUrgent = !document.getElementById('urg1').checked;
    document.getElementById('boxAlasanUrgensi').classList.toggle('d-none', !isUrgent);
}
</script>

</div></body></html>