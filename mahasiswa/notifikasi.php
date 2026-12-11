<?php
require_once '../includes/auth_mahasiswa.php';

// Tandai semua dibaca
if (isset($_GET['read_all'])) {
    mysqli_query($conn, "UPDATE notifikasi SET is_read = 1 WHERE id_user = $id_user");
    header("Location: notifikasi.php");
    exit;
}

// Tandai satu dibaca lalu buka pengajuan
if (isset($_GET['baca'])) {
    $id_n = (int)$_GET['baca'];
    $id_p = (int)($_GET['id_p'] ?? 0);
    mysqli_query($conn, "UPDATE notifikasi SET is_read = 1 WHERE id_notifikasi = $id_n AND id_user = $id_user");
    if ($id_p > 0) {
        header("Location: riwayat_pengajuan.php?id=$id_p");
        exit;
    }
    header("Location: notifikasi.php");
    exit;
}

$q_notif = mysqli_query($conn, "
    SELECT n.*, ps.kode_antrian
    FROM notifikasi n
    LEFT JOIN pengajuan_surat ps ON n.id_pengajuan = ps.id_pengajuan
    WHERE n.id_user = $id_user
    ORDER BY n.created_at DESC
");
$notifs = [];
while ($r = mysqli_fetch_assoc($q_notif)) $notifs[] = $r;

require_once '../includes/sidebar_mahasiswa.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1">Notifikasi</h3>
        <p class="text-muted small mb-0">Pembaruan status pengajuan melalui Web, Email, dan WhatsApp.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <a href="?read_all=1" class="btn btn-light border btn-sm px-3 py-2 fw-semibold">Tandai semua dibaca</a>
        <div class="btn btn-light border btn-sm position-relative px-2 py-2">
            <i class="bi bi-bell"></i>
            <?php if ($unread_count > 0): ?>
                <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle"></span>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Daftar Notifikasi Kiri -->
    <div class="col-lg-8">
        <?php if (empty($notifs)): ?>
            <div class="card-clean p-5 text-center text-muted">Belum ada notifikasi untuk Anda.</div>
        <?php else: foreach ($notifs as $n): 
            $is_rev = stripos($n['judul'], 'revisi') !== false;
            $bg_card = (!$n['is_read'] && $is_rev) ? 'background:#FEF2F2;border-color:#FECACA;' : (!$n['is_read'] ? 'background:#F0FDFA;border-color:#CCFBF1;' : '');
            $dot_cls = $is_rev ? 'text-danger' : ($n['is_read'] ? 'text-secondary' : 'text-success');
        ?>
        <a href="?baca=<?= $n['id_notifikasi'] ?>&id_p=<?= (int)$n['id_pengajuan'] ?>" class="text-decoration-none text-dark d-block mb-3">
            <div class="card-clean p-4" style="<?= $bg_card ?>">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="fw-bold">
                        <i class="bi bi-circle-fill me-2 <?= $dot_cls ?>" style="font-size:9px;"></i>
                        <?= htmlspecialchars($n['judul']) ?>
                    </div>
                    <span class="text-muted small"><?= waktu_indo($n['created_at']) ?></span>
                </div>
                <p class="text-secondary small mb-2 ms-3"><?= htmlspecialchars($n['pesan']) ?></p>
                <div class="ms-3">
                    <span class="badge bg-light text-secondary border"><?= htmlspecialchars($n['channel']) ?></span>
                </div>
            </div>
        </a>
        <?php endforeach; endif; ?>
    </div>

    <!-- Panel Cepat Lonceng di Kanan -->
    <div class="col-lg-4">
        <div class="card-clean p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0">Panel cepat lonceng (<?= $unread_count ?> baru)</h6>
            </div>
            <?php 
            $baru = array_filter($notifs, fn($x) => $x['is_read'] == 0);
            if (empty($baru)): ?>
                <div class="text-muted small py-3 text-center">Semua notifikasi sudah dibaca.</div>
            <?php else: foreach (array_slice($baru, 0, 4) as $b): ?>
                <div class="p-3 rounded-3 mb-2 border bg-light">
                    <div class="fw-semibold small"><?= htmlspecialchars($b['judul']) ?></div>
                    <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($b['kode_antrian'] ?? '') ?> &bull; <?= waktu_indo($b['created_at']) ?></div>
                </div>
            <?php endforeach; endif; ?>
            <a href="?read_all=1" class="d-block text-center small fw-semibold text-decoration-none mt-3" style="color:#147D7B;">
                Tandai semua telah dibaca
            </a>
        </div>
    </div>
</div>

</div></body></html>