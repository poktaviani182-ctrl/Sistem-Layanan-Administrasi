<?php
require_once __DIR__ . '/../includes/auth_dosen.php';

$id_u_dosen = (int) ($dosen['id_user'] ?? 0);
$nip_d      = (string) ($dosen['nip_dosen'] ?? '');
$msg        = isset($_GET['msg']) && is_string($_GET['msg']) ? $_GET['msg'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['id_pengajuan'], $_POST['catatan_dosen'])) {
    $id_p    = (int) $_POST['id_pengajuan'];
    $catatan = trim((string) $_POST['catatan_dosen']);

    // Pastikan pengajuan memang milik mahasiswa yang terkait dengan dosen ini
    $stmtCek = $conn->prepare("
        SELECT 1
        FROM pengajuan_dosen_terkait pdt
        JOIN pengajuan_surat ps ON pdt.id_pengajuan = ps.id_pengajuan
        WHERE pdt.id_pengajuan = ? AND pdt.nip_dosen = ?
        LIMIT 1
    ");
    $boleh = false;
    if ($stmtCek) {
        $stmtCek->bind_param("is", $id_p, $nip_d);
        $stmtCek->execute();
        $resCek = $stmtCek->get_result();
        $boleh = ($resCek instanceof mysqli_result) && $resCek->num_rows > 0;
        $stmtCek->close();
    }

    if ($boleh && $catatan !== '' && $id_u_dosen > 0) {
        $conn->begin_transaction();
        try {
            $stmtRev = $conn->prepare("
                INSERT INTO catatan_revisi (id_pengajuan, id_user_aktor, pesan_revisi, is_resolved, created_at)
                VALUES (?, ?, ?, 0, NOW())
            ");
            if (!$stmtRev) {
                throw new RuntimeException('Gagal menyiapkan catatan dosen.');
            }
            $stmtRev->bind_param("iis", $id_p, $id_u_dosen, $catatan);
            $stmtRev->execute();
            $stmtRev->close();

            $ket_riw = "Catatan/tinjauan dosen ({$nip_d}): {$catatan}";
            $stmtRiw = $conn->prepare("
                INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                SELECT id_pengajuan, id_status_terkini, ?, ?, NOW()
                FROM pengajuan_surat
                WHERE id_pengajuan = ?
            ");
            if (!$stmtRiw) {
                throw new RuntimeException('Gagal menyimpan riwayat dosen.');
            }
            $stmtRiw->bind_param("isi", $id_u_dosen, $ket_riw, $id_p);
            $stmtRiw->execute();
            $stmtRiw->close();

            $conn->commit();
            header('Location: pengajuan_mahasiswa.php?msg=saved');
            exit;
        } catch (Throwable $e) {
            $conn->rollback();
            header('Location: pengajuan_mahasiswa.php?msg=error');
            exit;
        }
    } else {
        header('Location: pengajuan_mahasiswa.php?msg=invalid');
        exit;
    }
}

$daftar_mhs_pengajuan = [];
$stmtList = $conn->prepare("
    SELECT
        ps.id_pengajuan,
        ps.kode_antrian,
        ps.tanggal_ajuan,
        ps.tanggal_dibutuhkan,
        ps.tingkat_urgensi,
        m.nim,
        m.nama_lengkap,
        m.angkatan,
        p.kode_prodi,
        js.nama_surat,
        sp.nama_status,
        pdt.peran_dosen
    FROM pengajuan_dosen_terkait pdt
    JOIN pengajuan_surat ps ON pdt.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    LEFT JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    WHERE pdt.nip_dosen = ?
    ORDER BY ps.tanggal_ajuan DESC, ps.id_pengajuan DESC
");
if ($stmtList) {
    $stmtList->bind_param("s", $nip_d);
    $stmtList->execute();
    $resList = $stmtList->get_result();
    if ($resList instanceof mysqli_result) {
        while ($row = $resList->fetch_assoc()) {
            $daftar_mhs_pengajuan[] = $row;
        }
    }
    $stmtList->close();
}

require_once __DIR__ . '/../includes/sidebar_dosen.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Pengajuan mahasiswa terkait</h3>
    <p class="text-muted small mb-0">Menampilkan pengajuan surat dari mahasiswa yang terhubung dengan Anda (NIP: <?= htmlspecialchars($nip_d, ENT_QUOTES, 'UTF-8') ?>).</p>
</div>

<?php if ($msg === 'saved'): ?>
    <div class="alert alert-success py-2 small">Catatan tinjauan dosen berhasil disimpan.</div>
<?php elseif ($msg === 'invalid'): ?>
    <div class="alert alert-warning py-2 small">Catatan tidak boleh kosong atau pengajuan tidak termasuk mahasiswa terkait Anda.</div>
<?php elseif ($msg === 'error'): ?>
    <div class="alert alert-danger py-2 small">Gagal menyimpan catatan dosen.</div>
<?php endif; ?>

<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Kode Antrian</th>
                    <th>Mahasiswa</th>
                    <th>Peran Dosen</th>
                    <th>Jenis Surat</th>
                    <th>Status</th>
                    <th style="width:320px;">Catatan Tinjauan Dosen</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($daftar_mhs_pengajuan)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">Belum ada pengajuan mahasiswa yang terhubung dengan dosen ini.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($daftar_mhs_pengajuan as $item): ?>
                    <tr>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $item['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars((string) $item['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-muted" style="font-size:11px;">
                                <?= htmlspecialchars((string) $item['nim'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) ($item['kode_prodi'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                            </div>
                        </td>
                        <td class="text-muted"><?= htmlspecialchars((string) ($item['peran_dosen'] ?? 'Dosen Terkait'), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) $item['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge bg-light text-dark border"><?= htmlspecialchars((string) $item['nama_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td>
                            <form method="POST" action="pengajuan_mahasiswa.php" class="d-flex gap-2">
                                <input type="hidden" name="id_pengajuan" value="<?= (int) $item['id_pengajuan'] ?>">
                                <input type="text" name="catatan_dosen" class="form-control form-control-sm" placeholder="Tulis catatan untuk mahasiswa..." required>
                                <button type="submit" class="btn btn-teal btn-sm">Simpan</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>