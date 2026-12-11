<?php
require_once '../includes/auth_admin.php';

$q_rekap = mysqli_query($conn, "
    SELECT js.nama_surat, COUNT(ps.id_pengajuan) AS total,
           SUM(CASE WHEN ps.id_status_terkini = 7 THEN 1 ELSE 0 END) AS selesai,
           ROUND(AVG(sk.rata_rata_nilai), 2) AS skor_survei
    FROM jenis_surat js
    LEFT JOIN pengajuan_surat ps ON js.id_jenis_surat = ps.id_jenis_surat
    LEFT JOIN survei_kepuasan sk ON ps.id_pengajuan = sk.id_pengajuan
    GROUP BY js.id_jenis_surat
    ORDER BY total DESC
");

require_once '../includes/sidebar_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1">Laporan layanan surat</h3>
        <p class="text-muted small mb-0">Rekapitulasi volume pengajuan surat dan indeks kepuasan layanan mahasiswa.</p>
    </div>
    <button onclick="window.print()" class="btn btn-outline-secondary btn-sm px-3"><i class="bi bi-printer me-1"></i> Cetak Laporan</button>
</div>

<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Jenis Surat</th>
                    <th class="text-center">Total Pengajuan</th>
                    <th class="text-center">Selesai Diterbitkan</th>
                    <th class="text-center">Rata-rata Survei Kepuasan</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php while ($r = mysqli_fetch_assoc($q_rekap)): ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars($r['nama_surat']) ?></td>
                    <td class="text-center"><?= (int)$r['total'] ?></td>
                    <td class="text-center text-success fw-bold"><?= (int)$r['selesai'] ?></td>
                    <td class="text-center">
                        <?= $r['skor_survei'] ? "⭐ " . $r['skor_survei'] . " / 5.00" : '<span class="text-muted">-</span>' ?>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
</div>

</div></body></html>