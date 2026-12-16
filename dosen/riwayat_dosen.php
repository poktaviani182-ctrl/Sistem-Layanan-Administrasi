<?php
require_once __DIR__ . '/../includes/auth_dosen.php';

if (!function_exists('waktu_indo')) {
    function waktu_indo(?string $tanggalWaktu): string
    {
        if (empty($tanggalWaktu)) {
            return '-';
        }
        $ts = strtotime($tanggalWaktu);
        if ($ts === false) {
            return (string) $tanggalWaktu;
        }
        $bulan = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];
        $bln = (int) date('n', $ts);
        return date('d', $ts) . ' ' . ($bulan[$bln] ?? date('M', $ts)) . ' ' . date('Y', $ts) . ' ' . date('H:i', $ts) . ' WIB';
    }
}

$id_u_dosen = (int) ($dosen['id_user'] ?? 0);
$nip_d      = (string) ($dosen['nip_dosen'] ?? '');

$riwayat_catatan = [];
$stmtRev = $conn->prepare("
    SELECT
        cr.id_revisi,
        cr.pesan_revisi,
        cr.is_resolved,
        cr.created_at,
        ps.kode_antrian,
        m.nim,
        m.nama_lengkap,
        p.kode_prodi,
        js.nama_surat,
        sp.nama_status
    FROM catatan_revisi cr
    JOIN pengajuan_surat ps ON cr.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    LEFT JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    LEFT JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    WHERE cr.id_user_aktor = ?
    ORDER BY cr.created_at DESC, cr.id_revisi DESC
");
if ($stmtRev) {
    $stmtRev->bind_param("i", $id_u_dosen);
    $stmtRev->execute();
    $resRev = $stmtRev->get_result();
    if ($resRev instanceof mysqli_result) {
        while ($row = $resRev->fetch_assoc()) {
            $riwayat_catatan[] = $row;
        }
    }
    $stmtRev->close();
}

require_once __DIR__ . '/../includes/sidebar_dosen.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Riwayat catatan dosen</h3>
    <p class="text-muted small mb-0">Daftar catatan tinjauan atau revisi yang telah Anda kirimkan (NIP: <?= htmlspecialchars($nip_d, ENT_QUOTES, 'UTF-8') ?>).</p>
</div>

<div class="card-clean p-4">
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Waktu</th>
                    <th>Kode Antrian</th>
                    <th>Mahasiswa</th>
                    <th>Jenis Surat</th>
                    <th>Catatan</th>
                    <th>Status Catatan</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($riwayat_catatan)): ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">Belum ada riwayat catatan yang tersimpan.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riwayat_catatan as $rc):
                        $resolved = (int) ($rc['is_resolved'] ?? 0) === 1;
                    ?>
                    <tr>
                        <td class="text-muted"><?= htmlspecialchars(waktu_indo((string) ($rc['created_at'] ?? '')), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars((string) ($rc['kode_antrian'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars((string) ($rc['nama_lengkap'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-muted" style="font-size:11px;">
                                <?= htmlspecialchars((string) ($rc['nim'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                                <?php if (!empty($rc['kode_prodi'])): ?>
                                    &bull; <?= htmlspecialchars((string) $rc['kode_prodi'], ENT_QUOTES, 'UTF-8') ?>
                                <?php endif; ?>
                            </div>
                        </td>
                        <td><?= htmlspecialchars((string) ($rc['nama_surat'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td><?= htmlspecialchars((string) ($rc['pesan_revisi'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <?php if ($resolved): ?>
                                <span class="badge bg-success-subtle text-success px-2 py-1">Selesai</span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis px-2 py-1">Menunggu Tindak Lanjut</span>
                            <?php endif; ?>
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