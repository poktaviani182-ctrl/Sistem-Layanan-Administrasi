<?php
require_once '../includes/auth_admin.php';

$q_sinergi = mysqli_query($conn, "
    SELECT sn.*, ps.kode_antrian, m.nama_lengkap, m.nim, js.nama_surat, sa.nama_staf
    FROM pencatatan_sinergi sn
    JOIN pengajuan_surat ps ON sn.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    LEFT JOIN staf_admin sa ON sn.nip_staf = sa.nip
    ORDER BY sn.waktu_unggah DESC
");

require_once '../includes/sidebar_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1">Pencatatan Sinergi</h3>
        <p class="text-muted small mb-0">Daftar agenda disposisi dan penomoran surat resmi pada sistem Sinergi Universitas.</p>
    </div>
    <a href="penerbitan_surat.php" class="btn btn-teal">+ Catat Agenda Baru</a>
</div>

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
                <?php if (mysqli_num_rows($q_sinergi) === 0): ?>
                    <tr><td colspan="7" class="text-center py-4 text-muted">Belum ada data pencatatan Sinergi.</td></tr>
                <?php else: while ($r = mysqli_fetch_assoc($q_sinergi)): ?>
                <tr>
                    <td class="fw-bold"><?= htmlspecialchars($r['nomor_agenda_sinergi']) ?></td>
                    <td><?= htmlspecialchars($r['nomor_surat_resmi']) ?></td>
                    <td class="text-muted"><?= htmlspecialchars($r['kode_antrian']) ?></td>
                    <td><?= htmlspecialchars($r['nama_lengkap']) ?> (<?= htmlspecialchars($r['nim']) ?>)</td>
                    <td><?= htmlspecialchars($r['nama_surat']) ?></td>
                    <td><span class="badge bg-info-subtle text-info"><?= htmlspecialchars($r['status_sinergi']) ?></span></td>
                    <td><a href="penerbitan_surat.php?id=<?= $r['id_pengajuan'] ?>" class="text-decoration-none fw-semibold" style="color:#147D7B;">Kelola</a></td>
                </tr>
                <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div></body></html>