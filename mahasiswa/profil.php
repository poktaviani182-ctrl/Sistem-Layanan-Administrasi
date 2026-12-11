<?php
require_once '../includes/auth_mahasiswa.php';

$msg = "";
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_profil'])) {
    $no_hp  = mysqli_real_escape_string($conn, $_POST['no_hp']);
    $alamat = mysqli_real_escape_string($conn, $_POST['alamat']);
    mysqli_query($conn, "UPDATE mahasiswa SET no_hp='$no_hp', alamat='$alamat' WHERE nim='$nim'");

    if (!empty($_POST['password_baru'])) {
        $pass_baru = mysqli_real_escape_string($conn, $_POST['password_baru']);
        mysqli_query($conn, "UPDATE users SET password='$pass_baru' WHERE id_user=$id_user");
    }
    $msg = "Data profil berhasil diperbarui.";
    $mhs['no_hp'] = $no_hp;
    $mhs['alamat'] = $alamat;
}

require_once '../includes/sidebar_mahasiswa.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Profil Mahasiswa</h3>
    <p class="text-muted small mb-0">Kelola informasi kontak dan keamanan akun portal Surat Prodi Anda.</p>
</div>

<?php if ($msg): ?>
    <div class="alert alert-success py-2 small"><?= $msg ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card-clean p-4 text-center">
            <div class="mx-auto mb-3 rounded-circle d-grid place-items-center text-white fw-bold fs-3" style="width:72px;height:72px;background:#147D7B;">
                <?= strtoupper(substr($mhs['nama_lengkap'], 0, 1)) ?>
            </div>
            <h5 class="fw-bold mb-1"><?= htmlspecialchars($mhs['nama_lengkap']) ?></h5>
            <div class="text-muted small mb-2">NIM: <?= htmlspecialchars($mhs['nim']) ?></div>
            <span class="badge-status st-selesai"><?= htmlspecialchars($mhs['status_mahasiswa']) ?></span>
            <hr>
            <div class="text-start small">
                <div class="mb-2"><span class="text-muted d-block">Program Studi</span><strong><?= htmlspecialchars($mhs['kode_jenjang'] . ' - ' . $mhs['nama_prodi']) ?></strong></div>
                <div><span class="text-muted d-block">Angkatan</span><strong><?= htmlspecialchars($mhs['angkatan']) ?></strong></div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card-clean p-4">
            <h6 class="fw-bold mb-3">Perbarui Kontak & Password</h6>
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nomor HP / WhatsApp (Untuk Notifikasi)</label>
                    <input type="text" name="no_hp" class="form-control" value="<?= htmlspecialchars($mhs['no_hp']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Alamat Domisili</label>
                    <textarea name="alamat" class="form-control" rows="2" required><?= htmlspecialchars($mhs['alamat']) ?></textarea>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-semibold">Password Baru (Kosongkan jika tidak ingin mengubah)</label>
                    <input type="password" name="password_baru" class="form-control" placeholder="Masukkan password baru...">
                </div>
                <button type="submit" name="simpan_profil" class="btn btn-teal">Simpan Perubahan</button>
            </form>
        </div>
    </div>
</div>

</div></body></html>