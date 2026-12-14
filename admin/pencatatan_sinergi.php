<?php
require_once '../includes/auth_admin.php';

$idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;
$errorMsg = '';

$sinergiRows = [];
$sqlSinergi = "
    SELECT sn.*, ps.kode_antrian, m.nama_lengkap, m.nim, js.nama_surat, sa.nama_staf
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
        <p class="text-muted small mb-0">Daftar agenda disposisi dan penomoran surat resmi pada sistem Sinergi Universitas.</p>
    </div>
    <a href="penerbitan_surat.php" class="btn btn-teal">+ Catat Agenda Baru</a>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg) ?></div>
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
                    <th>Status Sinergi</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($sinergiRows)): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">Belum ada data pencatatan Sinergi.</td></tr>
                <?php else: foreach ($sinergiRows as $r): ?>
                <tr>
                    <td class="fw-bold"><?= htmlspecialchars($r['nomor_agenda_sinergi']) ?></td>
                    <td><?= htmlspecialchars($r['nomor_surat_resmi']) ?></td>
                    <td class="text-muted"><?= htmlspecialchars($r['kode_antrian']) ?></td>
                    <td><?= htmlspecialchars($r['nama_lengkap']) ?> (<?= htmlspecialchars($r['nim']) ?>)</td>
                    <td><?= htmlspecialchars($r['nama_surat']) ?></td>
                    <td><span class="badge bg-info-subtle text-info"><?= htmlspecialchars($r['status_sinergi']) ?></span></td>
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