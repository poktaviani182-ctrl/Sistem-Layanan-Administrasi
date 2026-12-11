<?php
require_once '../includes/auth_kaprodi.php';

// Statistik rekap pengajuan khusus prodi Kaprodi
$q_stat = mysqli_query($conn, "
    SELECT 
        COUNT(*) AS total_ajuan,
        SUM(CASE WHEN ps.id_status_terkini = 5 THEN 1 ELSE 0 END) AS menunggu_kaprodi,
        SUM(CASE WHEN ps.id_status_terkini IN (6,7) THEN 1 ELSE 0 END) AS disetujui,
        SUM(CASE WHEN ps.id_status_terkini = 3 THEN 1 ELSE 0 END) AS revisi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    WHERE m.id_prodi = $id_prodi_kaprodi
");
$stat = mysqli_fetch_assoc($q_stat);

// Seluruh pengajuan pada prodi Kaprodi
$q_all = mysqli_query($conn, "
    SELECT ps.*, m.nama_lengkap, m.nim, js.nama_surat, sp.nama_status
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    WHERE m.id_prodi = $id_prodi_kaprodi
    ORDER BY ps.tanggal_ajuan DESC
");

require_once '../includes/sidebar_kaprodi.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Rekap pengajuan surat</h3>
    <p class="text-muted small mb-0">Ringkasan seluruh layanan administrasi surat mahasiswa Program Studi <?= htmlspecialchars($kaprodi['nama_prodi']) ?>.</p>
</div>

<!-- 4 Kartu Ringkasan -->
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Total Pengajuan</div>
            <div class="fs-3 fw-bold mt-1"><?= (int)$stat['total_ajuan'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Menunggu Persetujuan</div>
            <div class="fs-3 fw-bold text-warning mt-1"><?= (int)$stat['menunggu_kaprodi'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Disetujui / Selesai</div>
            <div class="fs-3 fw-bold text-success mt-1"><?= (int)$stat['disetujui'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card-clean p-3">
            <div class="text-muted small">Perlu Revisi</div>
            <div class="fs-3 fw-bold text-danger mt-1"><?= (int)$stat['revisi'] ?></div>
        </div>
    </div>
</div>

<!-- Tabel Rekap -->
<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Kode Antrian</th>
                    <th>Tanggal Ajuan</th>
                    <th>Mahasiswa</th>
                    <th>Jenis Surat</th>
                    <th>Urgensi</th>
                    <th>Status Terkini</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (mysqli_num_rows($q_all) === 0): ?>
                    <tr><td colspan="6" class="text-center py-4 text-muted">Belum ada data pengajuan.</td></tr>
                <?php else: while ($r = mysqli_fetch_assoc($q_all)): ?>
                <tr>
                    <td class="fw-semibold"><?= htmlspecialchars($r['kode_antrian']) ?></td>
                    <td class="text-muted"><?= tgl_indo($r['tanggal_ajuan']) ?></td>
                    <td>
                        <div class="fw-semibold"><?= htmlspecialchars($r['nama_lengkap']) ?></div>
                        <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($r['nim']) ?></div>
                    </td>
                    <td><?= htmlspecialchars($r['nama_surat']) ?></td>
                    <td><?= htmlspecialchars($r['tingkat_urgensi']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($r['nama_status']) ?></span></td>
                </tr>
                <?php endwhile; endif; ?>
            </tbody>
        </table>
    </div>
</div>

</div></body></html>