<?php
require_once '../includes/auth_mahasiswa.php';

$idUserMhs = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));
$nimMhs    = (string) ($nim ?? ($_SESSION['username'] ?? ''));

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_profil'])) {
    $no_hp  = trim((string) ($_POST['no_hp'] ?? ''));
    $alamat = trim((string) ($_POST['alamat'] ?? ''));
    $pass_baru = (string) ($_POST['password_baru'] ?? '');

    if ($no_hp === '' || $alamat === '') {
        $err = "Nomor HP/WhatsApp dan alamat domisili wajib diisi.";
    } else {
        $stmtMhs = $conn->prepare("UPDATE mahasiswa SET no_hp = ?, alamat = ? WHERE nim = ?");
        $okMhs = false;
        if ($stmtMhs) {
            $stmtMhs->bind_param("sss", $no_hp, $alamat, $nimMhs);
            $okMhs = $stmtMhs->execute();
            if (!$okMhs) {
                error_log("Gagal update profil mahasiswa: " . $stmtMhs->error);
            }
            $stmtMhs->close();
        }

        $okPass = true;
        if ($pass_baru !== '') {
            if (strlen($pass_baru) < 6) {
                $okPass = false;
                $err = "Password baru minimal 6 karakter.";
            } else {
                $hashPass = password_hash($pass_baru, PASSWORD_DEFAULT);
                $stmtUsr = $conn->prepare("UPDATE users SET password = ? WHERE id_user = ?");
                if ($stmtUsr) {
                    $stmtUsr->bind_param("si", $hashPass, $idUserMhs);
                    $okPass = $stmtUsr->execute();
                    if (!$okPass) {
                        error_log("Gagal update password user: " . $stmtUsr->error);
                    }
                    $stmtUsr->close();
                } else {
                    $okPass = false;
                }
            }
        }

        if ($okMhs && $okPass) {
            $msg = "Data profil berhasil diperbarui.";
            if (!is_array($mhs)) {
                $mhs = [];
            }
            $mhs['no_hp']  = $no_hp;
            $mhs['alamat'] = $alamat;
        } elseif ($err === '') {
            $err = "Gagal memperbarui data profil.";
        }
    }
}

require_once '../includes/sidebar_mahasiswa.php';

$namaMhs   = (string) ($mhs['nama_lengkap'] ?? 'Mahasiswa');
$inisial   = strtoupper(substr($namaMhs, 0, 1) ?: 'M');
$statusMhs = (string) ($mhs['status_mahasiswa'] ?? 'Aktif');
$jenjang   = (string) ($mhs['kode_jenjang'] ?? '');
$namaProdi = (string) ($mhs['nama_prodi'] ?? '');
$angkatan  = (string) ($mhs['angkatan'] ?? '');
$noHpVal   = (string) ($mhs['no_hp'] ?? '');
$alamatVal = (string) ($mhs['alamat'] ?? '');
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Profil Mahasiswa</h3>
    <p class="text-muted small mb-0">Kelola informasi kontak dan keamanan akun portal Surat Prodi Anda.</p>
</div>

<?php if ($err !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($err, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif ($msg !== ''): ?>
    <div class="alert alert-success py-2 small"><?= htmlspecialchars($msg, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card-clean p-4 text-center">
            <div class="mx-auto mb-3 rounded-circle d-grid place-items-center text-white fw-bold fs-3" style="width:72px;height:72px;background:#147D7B;">
                <?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8') ?>
            </div>
            <h5 class="fw-bold mb-1"><?= htmlspecialchars($namaMhs, ENT_QUOTES, 'UTF-8') ?></h5>
            <div class="text-muted small mb-2">NIM: <?= htmlspecialchars((string) ($mhs['nim'] ?? $nimMhs), ENT_QUOTES, 'UTF-8') ?></div>
            <span class="badge-status st-selesai"><?= htmlspecialchars($statusMhs, ENT_QUOTES, 'UTF-8') ?></span>
            <hr>
            <div class="text-start small">
                <div class="mb-2"><span class="text-muted d-block">Program Studi</span><strong><?= htmlspecialchars(trim($jenjang . ' - ' . $namaProdi, ' -'), ENT_QUOTES, 'UTF-8') ?></strong></div>
                <div><span class="text-muted d-block">Angkatan</span><strong><?= htmlspecialchars($angkatan, ENT_QUOTES, 'UTF-8') ?></strong></div>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card-clean p-4">
            <h6 class="fw-bold mb-3">Perbarui Kontak &amp; Password</h6>
            <form method="POST">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nomor HP / WhatsApp (Untuk Notifikasi)</label>
                    <input type="text" name="no_hp" class="form-control" value="<?= htmlspecialchars($noHpVal, ENT_QUOTES, 'UTF-8') ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Alamat Domisili</label>
                    <textarea name="alamat" class="form-control" rows="2" required><?= htmlspecialchars($alamatVal, ENT_QUOTES, 'UTF-8') ?></textarea>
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

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>