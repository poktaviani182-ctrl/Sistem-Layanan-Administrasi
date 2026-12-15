<?php
require_once __DIR__ . '/../includes/auth_kaprodi.php';

$id_user_kaprodi  = (int) ($id_user ?? 0);
$id_prodi_kaprodi = (int) ($id_prodi_kaprodi ?? 0);

function redirect_persetujuan(string $msg): void
{
    $allowed = ['approved', 'revised', 'rejected', 'invalid', 'error'];
    $safe_msg = in_array($msg, $allowed, true) ? $msg : 'error';
    header('Location: persetujuan.php?msg=' . rawurlencode($safe_msg));
    exit;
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
        redirect_persetujuan('error');
    }
    $stmt_info->bind_param("ii", $id_p, $id_prodi_kaprodi);
    $stmt_info->execute();
    $res_info = $stmt_info->get_result();
    $info = ($res_info instanceof mysqli_result) ? $res_info->fetch_assoc() : null;
    $stmt_info->close();

    if (!$info || (int) $info['id_status_terkini'] !== 5) {
        redirect_persetujuan('invalid');
    }

    $kode_prodi = (string) ($kaprodi['kode_prodi'] ?? '');
    $nama_dosen = (string) ($kaprodi['nama_dosen'] ?? '');
    $id_u_mhs   = (int) ($info['id_user_mhs'] ?? 0);
    $nama_surat = (string) $info['nama_surat'];
    $kode_ant   = (string) $info['kode_antrian'];

    if (isset($_POST['btn_setujui'])) {
        $status_baru = ((int) $info['selesai_di_prodi'] === 1) ? 7 : 6;
        $ket_status  = ($status_baru === 7)
            ? "Disetujui dan ditandatangani oleh Kaprodi {$kode_prodi} ({$nama_dosen})"
            : "Disetujui oleh Kaprodi {$kode_prodi} ({$nama_dosen}), diteruskan ke Disposisi Sinergi";

        $judul_notif = ($status_baru === 7)
            ? "Surat Selesai Diterbitkan"
            : "Draf Surat Disetujui Kaprodi";
        $pesan_notif = ($status_baru === 7)
            ? "Pengajuan {$nama_surat} ({$kode_ant}) telah disetujui dan selesai diproses oleh Ketua Program Studi."
            : "Pengajuan {$nama_surat} ({$kode_ant}) telah disetujui Kaprodi dan diteruskan untuk proses Disposisi Sinergi.";

        $conn->begin_transaction();
        try {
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
            redirect_persetujuan('error');
        }
    }

    if (isset($_POST['btn_revisi'])) {
        $status_rev = 3;
        $pesan_rev  = ($catatan !== '')
            ? $catatan
            : 'Draf surat dikembalikan oleh Kaprodi untuk perbaikan format/isi.';
        $ket_riw    = "Kaprodi meminta revisi: {$pesan_rev}";
        $judul_rev  = "Permohonan Revisi Draf Surat";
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
            redirect_persetujuan('error');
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
            redirect_persetujuan('error');
        }
    }

    redirect_persetujuan('invalid');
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

$detail_isian = [];
if ($aktif) {
    $id_aktif = (int) $aktif['id_pengajuan'];
    $stmt_det = $conn->prepare("
        SELECT label_isian, nilai_isian
        FROM detail_pengajuan
        WHERE id_pengajuan = ?
        ORDER BY id_detail_pengajuan ASC
    ");
    if ($stmt_det) {
        $stmt_det->bind_param("i", $id_aktif);
        $stmt_det->execute();
        $res_det = $stmt_det->get_result();
        if ($res_det instanceof mysqli_result) {
            while ($dt = $res_det->fetch_assoc()) {
                $detail_isian[] = $dt;
            }
        }
        $stmt_det->close();
    }
}

require_once __DIR__ . '/../includes/sidebar_kaprodi.php';
$msg = isset($_GET['msg']) && is_string($_GET['msg']) ? $_GET['msg'] : '';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Persetujuan draf surat</h3>
    <p class="text-muted small mb-0">Tinjau isi draf surat mahasiswa Program Studi <?= htmlspecialchars((string) ($kaprodi['nama_prodi'] ?? ''), ENT_QUOTES, 'UTF-8') ?> sebelum diteruskan atau ditandatangani.</p>
</div>

<?php if ($msg === 'approved'): ?>
    <div class="alert alert-success py-2 small">Draf surat berhasil disetujui dan diteruskan sesuai alur.</div>
<?php elseif ($msg === 'revised'): ?>
    <div class="alert alert-warning py-2 small">Catatan revisi telah dikirim dan status pengajuan diperbarui menjadi Perlu Revisi.</div>
<?php elseif ($msg === 'rejected'): ?>
    <div class="alert alert-danger py-2 small">Pengajuan surat telah ditolak dan dicatat ke riwayat status.</div>
<?php elseif ($msg === 'invalid'): ?>
    <div class="alert alert-secondary py-2 small">Pengajuan sudah diproses atau tidak berada pada status Menunggu Tanda Tangan.</div>
<?php elseif ($msg === 'error'): ?>
    <div class="alert alert-danger py-2 small">Terjadi kesalahan saat menyimpan tindakan. Perubahan dibatalkan.</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="fw-bold small mb-3">Menunggu persetujuan (<?= count($antrian) ?>)</div>

        <?php if (empty($antrian)): ?>
            <div class="card-clean p-4 text-center text-muted small">
                <i class="bi bi-check2-circle fs-2 text-success d-block mb-2"></i>
                Tidak ada draf surat yang menunggu persetujuan saat ini.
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
            $instansi_tujuan = trim((string) ($aktif['nama_instansi'] ?: ($aktif['nama_instansi_manual'] ?: '')));
            $nama_prodi_kap = (string) ($kaprodi['nama_prodi'] ?? '');
            $kode_prodi_kap = (string) ($kaprodi['kode_prodi'] ?? '');
            $nama_dosen_kap = (string) ($kaprodi['nama_dosen'] ?? '');
            $nip_dosen_kap  = (string) ($kaprodi['nip'] ?? '');
        ?>
        <div class="letter-paper mb-3">
            <div class="letter-kop">
                <div class="small text-uppercase fw-semibold text-muted">Kementerian Pendidikan Tinggi, Sains, dan Teknologi</div>
                <div class="fs-6 fw-bold text-uppercase">Program Studi <?= htmlspecialchars($nama_prodi_kap, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted" style="font-size:11px;">Jl. Dr. Setiabudhi No. 229, Bandung 40154</div>
            </div>

            <div class="text-center mb-4">
                <div class="fw-bold text-decoration-underline text-uppercase"><?= htmlspecialchars((string) $aktif['nama_surat'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted small">Nomor: [Otomatis]/FT-UNIV/<?= htmlspecialchars($kode_prodi_kap, ENT_QUOTES, 'UTF-8') ?>/<?= htmlspecialchars((string) $aktif['kode_surat'], ENT_QUOTES, 'UTF-8') ?>/XII/<?= htmlspecialchars(date('Y'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>

            <p>Ketua Program Studi <?= htmlspecialchars($nama_prodi_kap, ENT_QUOTES, 'UTF-8') ?> dengan ini menerangkan bahwa mahasiswa di bawah ini:</p>

            <div class="bg-light rounded-3 p-3 my-3 border">
                <table class="table table-borderless table-sm mb-0 small">
                    <tr>
                        <td class="text-muted" style="width:170px;">Nama</td>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $aktif['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted">NIM</td>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $aktif['nim'], ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                    <?php if ($instansi_tujuan !== ''): ?>
                    <tr>
                        <td class="text-muted">Instansi Tujuan</td>
                        <td class="fw-semibold"><?= htmlspecialchars($instansi_tujuan, ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                    <?php endif; ?>
                    <?php foreach ($detail_isian as $dt): ?>
                    <tr>
                        <td class="text-muted"><?= htmlspecialchars((string) $dt['label_isian'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $dt['nilai_isian'], ENT_QUOTES, 'UTF-8') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>

            <p>Adalah benar mahasiswa aktif Program Studi <?= htmlspecialchars($nama_prodi_kap, ENT_QUOTES, 'UTF-8') ?> dan mengajukan permohonan layanan administrasi sesuai keterangan di atas untuk digunakan sebagaimana mestinya.</p>

            <div class="row mt-4 pt-2">
                <div class="col-6"></div>
                <div class="col-6">
                    <div>Bandung, <?= htmlspecialchars((string) tgl_indo(date('Y-m-d')), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="fw-semibold mb-5">Ketua Program Studi,</div>
                    <div class="fw-bold"><?= htmlspecialchars($nama_dosen_kap, ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted small">NIP. <?= htmlspecialchars($nip_dosen_kap, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            </div>
        </div>

        <form method="POST" action="persetujuan.php?id=<?= $id_p ?>" class="card-clean p-4">
            <input type="hidden" name="id_pengajuan" value="<?= $id_p ?>">
            <label for="catatan_revisi" class="form-label small fw-semibold">Catatan revisi / alasan penolakan</label>
            <textarea id="catatan_revisi" name="catatan_revisi" class="form-control mb-3" rows="2" placeholder="Isi catatan apabila draf perlu diperbaiki atau ditolak..."></textarea>

            <div class="d-flex justify-content-end gap-2">
                <button type="submit" name="btn_tolak" class="btn btn-outline-danger px-4 fw-semibold">Tolak</button>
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

</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>