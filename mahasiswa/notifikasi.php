<?php
require_once '../includes/auth_mahasiswa.php';

$idUserMhs = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));

// Tandai semua dibaca via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['read_all'])) {
    $stmtAll = $conn->prepare("UPDATE notifikasi SET is_read = 1 WHERE id_user = ? AND is_read = 0");
    if ($stmtAll) {
        $stmtAll->bind_param("i", $idUserMhs);
        $stmtAll->execute();
        $stmtAll->close();
    }
    header("Location: notifikasi.php");
    exit;
}

// Tandai satu dibaca via POST lalu buka pengajuan jika ada
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['baca_notif'])) {
    $id_n = (int) ($_POST['id_notifikasi'] ?? 0);
    $id_p = (int) ($_POST['id_pengajuan'] ?? 0);

    if ($id_n > 0) {
        $stmtOne = $conn->prepare("UPDATE notifikasi SET is_read = 1 WHERE id_notifikasi = ? AND id_user = ?");
        if ($stmtOne) {
            $stmtOne->bind_param("ii", $id_n, $idUserMhs);
            $stmtOne->execute();
            $stmtOne->close();
        }
    }

    if ($id_p > 0) {
        header("Location: riwayat_pengajuan.php?id=" . $id_p);
        exit;
    }
    header("Location: notifikasi.php");
    exit;
}

$notifs = [];
$stmtNotif = $conn->prepare("
    SELECT n.*, ps.kode_antrian
    FROM notifikasi n
    LEFT JOIN pengajuan_surat ps ON n.id_pengajuan = ps.id_pengajuan
    WHERE n.id_user = ?
    ORDER BY n.created_at DESC, n.id_notifikasi DESC
");
if ($stmtNotif) {
    $stmtNotif->bind_param("i", $idUserMhs);
    $stmtNotif->execute();
    $resNotif = $stmtNotif->get_result();
    if ($resNotif instanceof mysqli_result) {
        while ($r = $resNotif->fetch_assoc()) {
            $notifs[] = $r;
        }
    }
    $stmtNotif->close();
}

require_once '../includes/sidebar_mahasiswa.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-1">Notifikasi</h3>
        <p class="text-muted small mb-0">Pembaruan status pengajuan melalui Web, Email, dan WhatsApp.</p>
    </div>
    <div class="d-flex align-items-center gap-2">
        <form method="POST" class="m-0">
            <button type="submit" name="read_all" value="1" class="btn btn-light border btn-sm px-3 py-2 fw-semibold">Tandai semua dibaca</button>
        </form>
        <div class="btn btn-light border btn-sm position-relative px-2 py-2">
            <i class="bi bi-bell"></i>
            <?php if ($unread_count > 0): ?>
                <span class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle"></span>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <?php if (empty($notifs)): ?>
            <div class="card-clean p-5 text-center text-muted">Belum ada notifikasi untuk Anda.</div>
        <?php else: foreach ($notifs as $n):
            $isUnread = (int) ($n['is_read'] ?? 0) === 0;
            $is_rev   = stripos((string) ($n['judul'] ?? ''), 'revisi') !== false;
            $bg_card  = ($isUnread && $is_rev) ? 'background:#FEF2F2;border-color:#FECACA;' : ($isUnread ? 'background:#F0FDFA;border-color:#CCFBF1;' : '');
            $dot_cls  = $is_rev ? 'text-danger' : (!$isUnread ? 'text-secondary' : 'text-success');
        ?>
        <form method="POST" class="mb-3">
            <input type="hidden" name="baca_notif" value="1">
            <input type="hidden" name="id_notifikasi" value="<?= (int) $n['id_notifikasi'] ?>">
            <input type="hidden" name="id_pengajuan" value="<?= (int) ($n['id_pengajuan'] ?? 0) ?>">
            <button type="submit" class="card-clean p-4 w-100 text-start border" style="<?= $bg_card ?>">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="fw-bold text-dark">
                        <i class="bi bi-circle-fill me-2 <?= $dot_cls ?>" style="font-size:9px;"></i>
                        <?= htmlspecialchars((string) $n['judul'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                    <span class="text-muted small"><?= htmlspecialchars((string) waktu_indo((string) $n['created_at']), ENT_QUOTES, 'UTF-8') ?></span>
                </div>
                <p class="text-secondary small mb-2 ms-3"><?= htmlspecialchars((string) $n['pesan'], ENT_QUOTES, 'UTF-8') ?></p>
                <div class="ms-3">
                    <span class="badge bg-light text-secondary border"><?= htmlspecialchars((string) $n['channel'], ENT_QUOTES, 'UTF-8') ?></span>
                </div>
            </button>
        </form>
        <?php endforeach; endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card-clean p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h6 class="fw-bold mb-0">Panel cepat lonceng (<?= (int) $unread_count ?> baru)</h6>
            </div>
            <?php
            $baru = array_filter($notifs, fn($x) => (int) ($x['is_read'] ?? 0) === 0);
            if (empty($baru)): ?>
                <div class="text-muted small py-3 text-center">Semua notifikasi sudah dibaca.</div>
            <?php else: foreach (array_slice($baru, 0, 4) as $b): ?>
                <div class="p-3 rounded-3 mb-2 border bg-light">
                    <div class="fw-semibold small"><?= htmlspecialchars((string) $b['judul'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) ($b['kode_antrian'] ?? ''), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) waktu_indo((string) $b['created_at']), ENT_QUOTES, 'UTF-8') ?></div>
                </div>
            <?php endforeach; endif; ?>
            <form method="POST" class="mt-3 text-center">
                <button type="submit" name="read_all" value="1" class="btn btn-link small fw-semibold text-decoration-none p-0" style="color:#147D7B;">
                    Tandai semua telah dibaca
                </button>
            </form>
        </div>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>