<?php
require_once '../includes/auth_kaprodi.php';

// Ambil riwayat tindakan persetujuan / revisi yang dilakukan oleh Kaprodi atau pada prodi Kaprodi
$q_riwayat = mysqli_query($conn, "
    SELECT 
        r.id_riwayat_status,
        r.waktu_perubahan,
        r.keterangan,
        r.id_status,
        sp.nama_status,
        ps.kode_antrian,
        ps.tingkat_urgensi,
        m.nama_lengkap,
        m.nim,
        js.nama_surat,
        u.username AS aktor_username
    FROM riwayat_status_pengajuan r
    JOIN pengajuan_surat ps ON r.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON r.id_status = sp.id_status
    JOIN users u ON r.id_user_aktor = u.id_user
    WHERE (r.id_user_aktor = $id_user OR (m.id_prodi = $id_prodi_kaprodi AND r.id_status IN (6, 7)))
    ORDER BY r.waktu_perubahan DESC
");

require_once '../includes/sidebar_kaprodi.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Riwayat persetujuan</h3>
    <p class="text-muted small mb-0">Daftar draf surat Program Studi <?= htmlspecialchars($kaprodi['nama_prodi']) ?> yang telah Anda tinjau, setujui, atau kembalikan untuk revisi.</p>
</div>

<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Waktu Tindakan</th>
                    <th>Kode Antrian</th>
                    <th>Mahasiswa</th>
                    <th>Jenis Surat</th>
                    <th>Keputusan</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (mysqli_num_rows($q_riwayat) === 0): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">Belum ada riwayat persetujuan surat.</td>
                    </tr>
                <?php else: while ($row = mysqli_fetch_assoc($q_riwayat)):
                    $badge = 'bg-success-subtle text-success';
                    if ($row['id_status'] == 3) $badge = 'bg-danger-subtle text-danger';
                    elseif ($row['id_status'] == 6) $badge = 'bg-info-subtle text-info';
                ?>
                <tr>
                    <td class="text-muted"><?= waktu_indo($row['waktu_perubahan']) ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($row['kode_antrian']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($row['nama_lengkap']) ?></div>
                        <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($row['nim']) ?></div>
                    </td>
                    <td><?= htmlspecialchars($row['nama_surat']) ?></td>
                    <td><span class="badge <?= $badge ?> px-2 py-1"><?= htmlspecialchars($row['nama_status']) ?></span></td>
                    <td class="text-muted"><?= htmlspecialchars($row['keterangan']) ?></td>
                </tr>
                <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div></body></html>