<?php
require_once __DIR__ . '/../includes/auth_kaprodi.php';

$id_user_kaprodi  = (int) ($id_user ?? 0);
$id_prodi_kaprodi = (int) ($id_prodi_kaprodi ?? 0);

$riwayat = [];
$stmt_riwayat = $conn->prepare("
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
        js.selesai_di_prodi,
        ps_sin.nomor_agenda_sinergi,
        ps_sin.status_sinergi,
        ps_sin.waktu_ttd_kaprodi,
        u.username AS aktor_username
    FROM riwayat_status_pengajuan r
    JOIN pengajuan_surat ps ON r.id_pengajuan = ps.id_pengajuan
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON r.id_status = sp.id_status
    JOIN users u ON r.id_user_aktor = u.id_user AND u.is_active = 1
    JOIN user_roles ur ON u.id_user = ur.id_user AND ur.id_role = 3
    LEFT JOIN pencatatan_sinergi ps_sin ON ps.id_pengajuan = ps_sin.id_pengajuan
    WHERE m.id_prodi = ?
      AND r.id_user_aktor = ?
      AND r.id_status IN (3, 6, 7, 8)
    ORDER BY r.waktu_perubahan DESC, r.id_riwayat_status DESC
");
if ($stmt_riwayat) {
    $stmt_riwayat->bind_param("ii", $id_prodi_kaprodi, $id_user_kaprodi);
    $stmt_riwayat->execute();
    $res_riwayat = $stmt_riwayat->get_result();
    if ($res_riwayat instanceof mysqli_result) {
        while ($row = $res_riwayat->fetch_assoc()) {
            $riwayat[] = $row;
        }
    }
    $stmt_riwayat->close();
}

require_once __DIR__ . '/../includes/sidebar_kaprodi.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Riwayat persetujuan</h3>
    <p class="text-muted small mb-0">Daftar draf surat Program Studi <?= htmlspecialchars((string) ($kaprodi['nama_prodi'] ?? ''), ENT_QUOTES, 'UTF-8') ?> yang telah Anda tinjau, setujui, kembalikan untuk revisi, atau tolak.</p>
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
                    <th>Jalur / Sinergi</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($riwayat)): ?>
                    <tr>
                        <td colspan="7" class="text-center py-4 text-muted">Belum ada riwayat persetujuan surat.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($riwayat as $row):
                        $st = (int) $row['id_status'];
                        $badge = 'bg-success-subtle text-success';
                        if ($st === 3 || $st === 8) {
                            $badge = 'bg-danger-subtle text-danger';
                        } elseif ($st === 6) {
                            $badge = 'bg-info-subtle text-info';
                        }

                        $jalur_teks = ((int) $row['selesai_di_prodi'] === 1) ? 'Selesai di Prodi' : 'Disposisi Sinergi';
                        if (!empty($row['nomor_agenda_sinergi'])) {
                            $jalur_teks .= ' (' . (string) $row['nomor_agenda_sinergi'] . ')';
                        }
                        if (!empty($row['waktu_ttd_kaprodi'])) {
                            $jalur_teks .= ' • TTD: ' . (string) waktu_indo((string) $row['waktu_ttd_kaprodi']);
                        }
                    ?>
                    <tr>
                        <td class="text-muted"><?= htmlspecialchars((string) waktu_indo((string) $row['waktu_perubahan']), ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="fw-semibold"><?= htmlspecialchars((string) $row['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td>
                            <div class="fw-semibold"><?= htmlspecialchars((string) $row['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) $row['nim'], ENT_QUOTES, 'UTF-8') ?></div>
                        </td>
                        <td><?= htmlspecialchars((string) $row['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                        <td><span class="badge <?= $badge ?> px-2 py-1"><?= htmlspecialchars((string) $row['nama_status'], ENT_QUOTES, 'UTF-8') ?></span></td>
                        <td class="text-muted"><?= htmlspecialchars($jalur_teks, ENT_QUOTES, 'UTF-8') ?></td>
                        <td class="text-muted"><?= htmlspecialchars((string) ($row['keterangan'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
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