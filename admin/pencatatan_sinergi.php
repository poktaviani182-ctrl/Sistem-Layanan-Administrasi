<?php
require_once '../includes/auth_admin.php';

$idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;
$errorMsg = '';

$sinergiRows = [];
$sqlSinergi = "
    SELECT
        sn.*,
        ps.kode_antrian,
        ps.id_status_terkini,
        m.nama_lengkap,
        m.nim,
        js.nama_surat,
        sa.nama_staf,
        (
            SELECT COUNT(*)
            FROM dokumen_hasil_surat dhs
            WHERE dhs.id_pengajuan = ps.id_pengajuan AND dhs.jenis_file = 'Final_TTD'
        ) AS jumlah_final_ttd
    FROM pencatatan_sinergi sn
    JOIN pengajuan_surat ps ON sn.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    LEFT JOIN staf_administrasi sa ON sn.nip_staf = sa.nip_staf
";
if ($idProdiStaf !== null) {
    $sqlSinergi .= " WHERE m.id_prodi = ?";
}
$sqlSinergi .= " ORDER BY COALESCE(sn.waktu_unggah_sinergi, sn.waktu_unggah) DESC, sn.id_pencatatan DESC";

$stmtSinergi = $conn->prepare($sqlSinergi);
if ($stmtSinergi) {
    if ($idProdiStaf !== null) {
        $stmtSinergi->bind_param("i", $idProdiStaf);
    }
    if ($stmtSinergi->execute()) {
        $resSinergi = $stmtSinergi->get_result();
        if ($resSinergi) {
            while ($r = $resSinergi->fetch_assoc()) {
                $sinergiRows[] = $r;
            }
        }
    } else {
        error_log("Gagal query pencatatan_sinergi: " . $stmtSinergi->error);
        $errorMsg = "Gagal memuat data pencatatan Sinergi.";
    }
    $stmtSinergi->close();
} else {
    $errorMsg = "Gagal menyiapkan query pencatatan Sinergi.";
}

require_once '../includes/sidebar_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1">Pencatatan Sinergi</h3>
        <p class="text-muted small mb-0">Daftar agenda disposisi dan penomoran surat resmi pada sistem Sinergi Universitas (wajib sudah ditandatangani Kaprodi sebelum diselesaikan).</p>
    </div>
    <a href="penerbitan_surat.php" class="btn btn-teal">+ Catat / Kelola Penerbitan</a>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>No. Agenda Sinergi</th>
                    <th>No. Surat Resmi</th>
                    <th>Kode Antrian</th>
                    <th>Mahasiswa</th>
                    <th>Jenis Surat</th>
                    <th>TTD Kaprodi</th>
                    <th>Status Sinergi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($sinergiRows)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted">Belum ada data pencatatan Sinergi.</td></tr>
                <?php else: foreach ($sinergiRows as $r):
                    $sudahTtd = ((int) ($r['jumlah_final_ttd'] ?? 0)) > 0 || !empty($r['waktu_ttd_kaprodi']);
                ?>
                <tr>
                    <td class="fw-bold"><?= htmlspecialchars((string) $r['nomor_agenda_sinergi'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) $r['nomor_surat_resmi'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="text-muted"><?= htmlspecialchars((string) $r['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) $r['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?> (<?= htmlspecialchars((string) $r['nim'], ENT_QUOTES, 'UTF-8') ?>)</td>
                    <td><?= htmlspecialchars((string) $r['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                        <?php if ($sudahTtd): ?>
                            <span class="badge bg-success-subtle text-success">Sudah TTD</span>
                        <?php else: ?>
                            <span class="badge bg-warning-subtle text-warning">Belum TTD</span>
                        <?php endif; ?>
                    </td>
                    <td><span class="badge bg-info-subtle text-info"><?= htmlspecialchars((string) $r['status_sinergi'], ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td><a href="penerbitan_surat.php?id=<?= (int) $r['id_pengajuan'] ?>" class="text-decoration-none fw-semibold" style="color:#147D7B;">Kelola</a></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>