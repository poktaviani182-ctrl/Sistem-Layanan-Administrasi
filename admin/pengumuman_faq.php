<?php
require_once '../includes/auth_admin.php';

$nipStaf = trim((string) ($nip ?? ''));
if ($nipStaf === '' && !empty($_SESSION['username'])) {
    $stmtNip =$conn->prepare("SELECT nip_staf FROM staf_administrasi WHERE nip_staf = ? LIMIT 1");
    if ($stmtNip) {$stmtNip->bind_param("s", $_SESSION['username']);$stmtNip->execute();
        $resNip =$stmtNip->get_result();
        if ($rowNip = $resNip ? $resNip->fetch_assoc() : null) {
            $nipStaf = (string) ($rowNip['nip_staf'] ?? '');
        }
        $stmtNip->close();
    }
}

$errorMsg = '';

// Proses Simpan Pengumuman Baru ke pengumuman_administrasi
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_pengumuman'])) {
    $judul = trim($_POST['judul'] ?? '');
    $isi   = trim($_POST['isi_pengumuman'] ?? '');

    if ($judul === '' || $isi === '') {$errorMsg = "Judul dan isi pengumuman wajib diisi.";
    } elseif ($nipStaf === '') {$errorMsg = "Data NIP staf administrasi tidak ditemukan.";
    } else {
        $stmtIns =$conn->prepare(
            "INSERT INTO pengumuman_administrasi (nip_staf, judul, isi_pengumuman, is_published, tanggal_tayang)
             VALUES (?, ?, ?, 1, NOW())"
        );
        if ($stmtIns) {
            $stmtIns->bind_param("sss", $nipStaf, $judul,$isi);
            if ($stmtIns->execute()) {$stmtIns->close();
                header("Location: pengumuman_faq.php?ok=pengumuman");
                exit;
            }
            error_log("Gagal insert pengumuman_administrasi: " . $stmtIns->error);$errorMsg = "Gagal menerbitkan pengumuman.";
            $stmtIns->close();
        } else {
            $errorMsg = "Gagal menyiapkan perintah penyimpanan pengumuman.";
        }
    }
}

// Proses Hapus Pengumuman dari pengumuman_administrasi via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_pengumuman'])) {
    $id_pg = (int) ($_POST['id_pengumuman'] ?? 0);
    if ($id_pg > 0) {
        $stmtDel =$conn->prepare("DELETE FROM pengumuman_administrasi WHERE id_pengumuman = ?");
        if ($stmtDel) {
            $stmtDel->bind_param("i", $id_pg);
            if ($stmtDel->execute()) {$stmtDel->close();
                header("Location: pengumuman_faq.php?ok=hapus");
                exit;
            }
            error_log("Gagal hapus pengumuman_administrasi: " . $stmtDel->error);$errorMsg = "Gagal menghapus pengumuman.";
            $stmtDel->close();
        } else {
            $errorMsg = "Gagal menyiapkan perintah hapus pengumuman.";
        }
    }
}

// Proses Simpan FAQ Baru ke faq_layanan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_faq'])) {
    $tanya = trim($_POST['pertanyaan'] ?? '');
    $jawab = trim($_POST['jawaban'] ?? '');

    if ($tanya === '' || $jawab === '') {$errorMsg = "Pertanyaan dan jawaban FAQ wajib diisi.";
    } else {
        $stmtFaq =$conn->prepare(
            "INSERT INTO faq_layanan (id_kategori, pertanyaan, jawaban, urutan) VALUES (NULL, ?, ?, 99)"
        );
        if ($stmtFaq) {$stmtFaq->bind_param("ss", $tanya,$jawab);
            if ($stmtFaq->execute()) {$stmtFaq->close();
                header("Location: pengumuman_faq.php?ok=faq");
                exit;
            }
            error_log("Gagal insert faq_layanan: " . $stmtFaq->error);$errorMsg = "Gagal menyimpan FAQ.";
            $stmtFaq->close();
        } else {
            $errorMsg = "Gagal menyiapkan perintah penyimpanan FAQ.";
        }
    }
}

// Proses Hapus FAQ dari faq_layanan via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_faq'])) {
    $id_fq = (int) ($_POST['id_faq'] ?? 0);
    if ($id_fq > 0) {
        $stmtDelFaq =$conn->prepare("DELETE FROM faq_layanan WHERE id_faq = ?");
        if ($stmtDelFaq) {
            $stmtDelFaq->bind_param("i", $id_fq);
            if ($stmtDelFaq->execute()) {$stmtDelFaq->close();
                header("Location: pengumuman_faq.php?ok=hapus");
                exit;
            }
            error_log("Gagal hapus faq_layanan: " . $stmtDelFaq->error);$errorMsg = "Gagal menghapus FAQ.";
            $stmtDelFaq->close();
        } else {
            $errorMsg = "Gagal menyiapkan perintah hapus FAQ.";
        }
    }
}

$pengumumanRows = [];
$stmtPeng =$conn->prepare("SELECT * FROM pengumuman_administrasi ORDER BY tanggal_tayang DESC");
if ($stmtPeng) {$stmtPeng->execute();
    $resPeng =$stmtPeng->get_result();
    if ($resPeng) {
        while ($p =$resPeng->fetch_assoc()) {
            $pengumumanRows[] =$p;
        }
    }
    $stmtPeng->close();
}

$faqRows = [];
$stmtFaqList =$conn->prepare("SELECT * FROM faq_layanan ORDER BY urutan ASC, id_faq ASC");
if ($stmtFaqList) {$stmtFaqList->execute();
    $resFaqList =$stmtFaqList->get_result();
    if ($resFaqList) {
        while ($f =$resFaqList->fetch_assoc()) {
            $faqRows[] =$f;
        }
    }
    $stmtFaqList->close();
}

require_once '../includes/sidebar_admin.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Pengumuman dan FAQ</h3>
    <p class="text-muted small mb-0">Kelola informasi layanan administrasi dan pertanyaan yang sering diajukan mahasiswa.</p>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg) ?></div>
<?php elseif (isset($_GET['ok'])): ?>
    <div class="alert alert-success py-2 small">Perubahan pada Pengumuman / FAQ berhasil disimpan.</div>
<?php endif; ?>

<div class="row g-4">
    <!-- Kolom Kiri: Pengumuman -->
    <div class="col-lg-6">
        <div class="card-clean p-4 mb-3">
            <h6 class="fw-bold mb-3">Buat Pengumuman Baru</h6>
            <form method="POST">
                <input type="text" name="judul" class="form-control form-control-sm mb-2" placeholder="Judul pengumuman..." required>
                <textarea name="isi_pengumuman" class="form-control form-control-sm mb-2" rows="2" placeholder="Isi pengumuman..." required></textarea>
                <button type="submit" name="simpan_pengumuman" class="btn btn-teal btn-sm">Terbitkan Pengumuman</button>
            </form>
        </div>

        <div class="card-clean p-4">
            <h6 class="fw-bold mb-3">Daftar Pengumuman Aktif</h6>
            <?php if (empty($pengumumanRows)): ?>
                <div class="text-muted small">Belum ada pengumuman.</div>
            <?php else: foreach ($pengumumanRows as$p): ?>
                <div class="border-bottom pb-2 mb-2 small d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-bold"><?= htmlspecialchars($p['judul']) ?></div>
                        <div class="text-muted"><?= htmlspecialchars($p['isi_pengumuman']) ?></div>
                    </div>
                    <form method="POST" class="m-0" onsubmit="return confirm('Hapus pengumuman ini?')">
                        <input type="hidden" name="id_pengumuman" value="<?= (int) $p['id_pengumuman'] ?>">
                        <button type="submit" name="hapus_pengumuman" class="btn btn-link text-danger p-0 small text-decoration-none" title="Hapus" aria-label="Hapus pengumuman">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- Kolom Kanan: FAQ -->
    <div class="col-lg-6">
        <div class="card-clean p-4 mb-3">
            <h6 class="fw-bold mb-3">Tambah FAQ Baru</h6>
            <form method="POST">
                <input type="text" name="pertanyaan" class="form-control form-control-sm mb-2" placeholder="Pertanyaan..." required>
                <textarea name="jawaban" class="form-control form-control-sm mb-2" rows="2" placeholder="Jawaban..." required></textarea>
                <button type="submit" name="simpan_faq" class="btn btn-teal btn-sm">Simpan FAQ</button>
            </form>
        </div>

        <div class="card-clean p-4">
            <h6 class="fw-bold mb-3">Daftar FAQ</h6>
            <?php if (empty($faqRows)): ?>
                <div class="text-muted small">Belum ada data FAQ.</div>
            <?php else: foreach ($faqRows as$f): ?>
                <div class="border-bottom pb-2 mb-2 small d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <div class="fw-bold">Q: <?= htmlspecialchars($f['pertanyaan']) ?></div>
                        <div class="text-muted">A: <?= htmlspecialchars($f['jawaban']) ?></div>
                    </div>
                    <form method="POST" class="m-0" onsubmit="return confirm('Hapus FAQ ini?')">
                        <input type="hidden" name="id_faq" value="<?= (int) $f['id_faq'] ?>">
                        <button type="submit" name="hapus_faq" class="btn btn-link text-danger p-0 small text-decoration-none" title="Hapus" aria-label="Hapus FAQ">
                            <i class="bi bi-trash"></i>
                        </button>
                    </form>
                </div>
            <?php endforeach; endif; ?>
        </div>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>