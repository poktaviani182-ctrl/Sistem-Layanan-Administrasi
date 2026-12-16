<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/koneksi.php';

// Isi URL Google Form setelah form selesai dibuat (kosongkan jika belum tersedia)
$googleFormSurveiUrl = ''; // Contoh: 'https://docs.google.com/forms/d/e/.../viewform'

$safeGoogleFormUrl = '';
if ($googleFormSurveiUrl !== '') {
    $trimmedFormUrl = trim($googleFormSurveiUrl);
    $scheme = strtolower((string) parse_url($trimmedFormUrl, PHP_URL_SCHEME));
    if (in_array($scheme, ['https', 'http'], true) && filter_var($trimmedFormUrl, FILTER_VALIDATE_URL)) {
        $safeGoogleFormUrl = $trimmedFormUrl;
    }
}

if (!function_exists('tgl_indo')) {
    function tgl_indo(?string $tanggal): string
    {
        if (empty($tanggal)) {
            return '-';
        }
        $ts = strtotime($tanggal);
        if ($ts === false) {
            return (string) $tanggal;
        }
        $bulan = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];
        $bln = (int) date('n', $ts);
        return date('d', $ts) . ' ' . ($bulan[$bln] ?? date('M', $ts)) . ' ' . date('Y', $ts);
    }
}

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
        return tgl_indo($tanggalWaktu) . ' ' . date('H:i', $ts) . ' WIB';
    }
}

function table_exists_index(mysqli $conn, string $tableName): bool
{
    $stmt = $conn->prepare(
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $tableName);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res instanceof mysqli_result && $res->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Tentukan tujuan dashboard sesuai role jika sudah login (1=Mahasiswa, 2=Admin, 3=Kaprodi, 4 & 5=Dosen)
$dashboardUrl = 'login.php';
$isLoggedIn = isset($_SESSION['id_user']);
if ($isLoggedIn && isset($_SESSION['id_role'])) {
    $roleId = (int) $_SESSION['id_role'];
    if ($roleId === 1) {
        $dashboardUrl = 'mahasiswa/dashboard.php';
    } elseif ($roleId === 2) {
        $dashboardUrl = 'admin/antrian_verifikasi.php';
    } elseif ($roleId === 3) {
        $dashboardUrl = 'kaprodi/persetujuan.php';
    } elseif (in_array($roleId, [4, 5], true)) {
        $dashboardUrl = 'dosen/pengajuan_mahasiswa.php';
    }
}

// 1. Ambil daftar jenis surat aktif untuk modal "Lihat syarat" dan hitung per kategori
$daftar_jenis = [];
$jumlahPerKategori = [];
$stmtJenis = $conn->prepare("
    SELECT js.*, k.nama_kategori
    FROM jenis_surat js
    LEFT JOIN kategori k ON js.id_kategori = k.id_kategori
    WHERE js.is_active = 1
    ORDER BY js.id_jenis_surat ASC
");
if ($stmtJenis) {
    $stmtJenis->execute();
    $resJenis = $stmtJenis->get_result();
    if ($resJenis) {
        while ($r = $resJenis->fetch_assoc()) {
            $daftar_jenis[] = $r;
            $katKey = (string) ($r['id_kategori'] ?? 0);
            $jumlahPerKategori[$katKey] = ($jumlahPerKategori[$katKey] ?? 0) + 1;
        }
    }
    $stmtJenis->close();
}

$kategoriCards = [
    ['id' => 1, 'judul' => 'Surat Keterangan', 'icon' => 'bi-person-vcard', 'fallback' => 3],
    ['id' => 2, 'judul' => 'Pengantar dan Izin', 'icon' => 'bi-briefcase', 'fallback' => 3],
    ['id' => 3, 'judul' => 'Surat Akademik', 'icon' => 'bi-journal-bookmark', 'fallback' => 2],
    ['id' => 4, 'judul' => 'Rekomendasi dan Tugas', 'icon' => 'bi-patch-check', 'fallback' => 2],
    ['id' => 5, 'judul' => 'Kerja Sama', 'icon' => 'bi-building-check', 'fallback' => 1],
];

// 2. Ambil Pengumuman terbaru dari tabel pengumuman_administrasi
$pengumuman_list = [];
if (table_exists_index($conn, 'pengumuman_administrasi')) {
    $stmtPeng = $conn->prepare(
        "SELECT * FROM pengumuman_administrasi WHERE is_published = 1 ORDER BY tanggal_tayang DESC LIMIT 3"
    );
    if ($stmtPeng) {
        $stmtPeng->execute();
        $resPeng = $stmtPeng->get_result();
        if ($resPeng) {
            while ($p = $resPeng->fetch_assoc()) {
                $pengumuman_list[] = $p;
            }
        }
        $stmtPeng->close();
    }
}

// 3. Ambil FAQ dari tabel faq_layanan
$faq_list = [];
if (table_exists_index($conn, 'faq_layanan')) {
    $stmtFaq = $conn->prepare("SELECT * FROM faq_layanan ORDER BY urutan ASC, id_faq ASC LIMIT 5");
    if ($stmtFaq) {
        $stmtFaq->execute();
        $resFaq = $stmtFaq->get_result();
        if ($resFaq) {
            while ($f = $resFaq->fetch_assoc()) {
                $faq_list[] = $f;
            }
        }
        $stmtFaq->close();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Prodi - Layanan Administrasi Surat Program Studi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --teal-dark: #0B3B46;
            --teal-main: #147D7B;
            --orange-btn: #F39C2D;
            --bg-soft: #F6F8F9;
            --text-dark: #1E293B;
        }
        body {
            font-family: 'Inter', sans-serif;
            color: var(--text-dark);
            background-color: #FFFFFF;
            margin: 0;
        }
        .navbar-custom {
            background: #FFFFFF;
            border-bottom: 1px solid #F1F5F9;
            padding: 16px 0;
        }
        .brand-logo {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 16px;
            color: var(--text-dark);
            text-decoration: none;
        }
        .brand-icon {
            width: 34px; height: 34px;
            background: var(--teal-dark);
            color: #fff;
            border-radius: 9px;
            display: grid;
            place-items: center;
            font-size: 16px;
        }
        .nav-links a {
            color: #475569;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            margin: 0 14px;
            transition: color 0.15s;
        }
        .nav-links a:hover { color: var(--teal-main); }
        .btn-teal {
            background-color: var(--teal-main);
            color: #fff;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            padding: 9px 22px;
            font-size: 14px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-teal:hover { background-color: #0f6664; color: #fff; }
        .btn-orange {
            background-color: var(--orange-btn);
            color: #1E293B;
            font-weight: 600;
            border: none;
            border-radius: 12px;
            padding: 13px 28px;
            font-size: 15px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            transition: background 0.2s;
        }
        .btn-orange:hover { background-color: #e08b1e; color: #1E293B; }
        .hero-section {
            padding: 80px 0 88px;
            background: #FFFFFF;
            text-align: left;
        }
        .pill-semester {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background-color: #E6F4F3;
            color: #147D7B;
            font-size: 13px;
            font-weight: 600;
            padding: 7px 16px;
            border-radius: 999px;
            margin-bottom: 22px;
        }
        .hero-title {
            font-size: 54px;
            font-weight: 800;
            line-height: 1.15;
            letter-spacing: -0.025em;
            max-width: 880px;
            margin-bottom: 20px;
            color: #0F172A;
        }
        .hero-subtitle {
            font-size: 18px;
            color: #64748B;
            line-height: 1.7;
            max-width: 760px;
            margin-bottom: 36px;
        }
        .btn-outline-hero {
            border-radius: 12px;
            padding: 13px 28px;
            font-size: 15px;
            font-weight: 600;
        }
        @media (max-width: 768px) {
            .hero-section { padding: 56px 0 64px; }
            .hero-title { font-size: 34px; }
            .hero-subtitle { font-size: 15.5px; }
        }
        .soft-section {
            background-color: var(--bg-soft);
            padding: 60px 0 68px;
            border-top: 1px solid #EEF2F6;
        }
        .service-card {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            padding: 22px 20px;
            height: 100%;
            transition: all 0.2s;
            cursor: pointer;
        }
        .service-card:hover {
            border-color: var(--teal-main);
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(20, 125, 123, 0.07);
        }
        .service-icon {
            width: 38px; height: 38px;
            background: #E6F4F3;
            color: var(--teal-main);
            border-radius: 10px;
            display: grid;
            place-items: center;
            font-size: 18px;
            margin-bottom: 16px;
        }
        .info-box {
            background: #FFFFFF;
            border: 1px solid #E2E8F0;
            border-radius: 16px;
            padding: 28px;
            height: 100%;
        }
        .footer-bar {
            background: #FFFFFF;
            border-top: 1px solid #E2E8F0;
            padding: 22px 0;
            font-size: 12.5px;
            color: #64748B;
        }
    </style>
</head>
<body>

<header class="navbar-custom sticky-top">
    <div class="container d-flex justify-content-between align-items-center">
        <a href="index.php" class="brand-logo">
            <div class="brand-icon"><i class="bi bi-file-earmark-text"></i></div>
            <span>Surat Prodi</span>
        </a>

        <nav class="nav-links d-none d-md-block">
            <a href="#layanan">Layanan</a>
            <a href="#pengumuman">Pengumuman</a>
            <a href="#jadwal">Jadwal</a>
            <a href="#faq">FAQ</a>
        </nav>

        <div>
            <?php if ($isLoggedIn): ?>
                <a href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-teal">Buka Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="btn-teal">Masuk</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<section class="hero-section">
    <div class="container">
        <div class="row">
            <div class="col-lg-10">
                <div class="pill-semester">
                    <i class="bi bi-mortarboard-fill"></i>
                    <span>Tahun akademik 20261 Ganjil</span>
                </div>
                <h1 class="hero-title">Ajukan surat prodi tanpa antre</h1>
                <p class="hero-subtitle">
                    Layanan pengajuan, verifikasi berkas, hingga penerbitan surat resmi Program Studi secara daring dan terpantau.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn-orange">
                        Ajukan surat <i class="bi bi-arrow-right"></i>
                    </a>
                    <button type="button" class="btn btn-outline-secondary btn-outline-hero" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                        Lihat syarat
                    </button>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="soft-section" id="layanan">
    <div class="container">
        <div class="mb-4">
            <h4 class="fw-bold mb-1">Jenis layanan</h4>
            <p class="text-muted small mb-0">Pilih kategori surat untuk melihat daftar dokumen persyaratan dan estimasi waktu terbit.</p>
        </div>

        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-5 g-3 mb-5">
            <?php foreach ($kategoriCards as $card):
                $katId = (string) $card['id'];
                $jumlahSurat = isset($jumlahPerKategori[$katId]) ? (int) $jumlahPerKategori[$katId] : (int) $card['fallback'];
            ?>
            <div class="col">
                <div class="service-card" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                    <div class="service-icon"><i class="bi <?= htmlspecialchars($card['icon'], ENT_QUOTES, 'UTF-8') ?>"></i></div>
                    <div class="fw-bold small mb-1"><?= htmlspecialchars($card['judul'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-muted" style="font-size:12px;"><?= $jumlahSurat ?> jenis surat</div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <div class="row g-4" id="pengumuman">
            <div class="col-lg-7">
                <div class="info-box">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0"><i class="bi bi-megaphone me-2" style="color:#147D7B;"></i>Pengumuman</h5>
                        <a href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>" class="small fw-semibold text-decoration-none" style="color:#147D7B;">Lihat semua</a>
                    </div>

                    <?php if (!empty($pengumuman_list)): ?>
                        <?php foreach ($pengumuman_list as $idx => $pg): ?>
                            <?php $tglTayang = $pg['tanggal_tayang'] ?? ''; ?>
                            <div class="<?= $idx < count($pengumuman_list) - 1 ? 'border-bottom pb-3 mb-3' : '' ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold small"><?= htmlspecialchars($pg['judul'], ENT_QUOTES, 'UTF-8') ?></div>
                                    <span class="text-muted text-nowrap" style="font-size:11.5px;"><?= htmlspecialchars(tgl_indo($tglTayang), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                                <div class="text-muted small"><?= htmlspecialchars($pg['isi_pengumuman'], ENT_QUOTES, 'UTF-8') ?></div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="border-bottom pb-3 mb-3">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <div class="fw-bold small">Batas akhir pengajuan surat pengantar magang semester ganjil</div>
                                <span class="text-muted text-nowrap" style="font-size:11.5px;">10 Des 2026</span>
                            </div>
                            <div class="text-muted small">Pengajuan surat pengantar kerja praktik periode Januari 2027 paling lambat diterima tanggal 20 Desember 2026.</div>
                        </div>
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <div class="fw-bold small">Pembaruan format surat aktif kuliah dengan tanda tangan elektronik</div>
                                <span class="text-muted text-nowrap" style="font-size:11.5px;">04 Des 2026</span>
                            </div>
                            <div class="text-muted small">Seluruh surat keterangan kini dilengkapi kode verifikasi Sinergi dan dapat langsung diunduh dalam format PDF.</div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-lg-5" id="jadwal">
                <div class="info-box">
                    <h5 class="fw-bold mb-3"><i class="bi bi-clock me-2" style="color:#147D7B;"></i>Jam layanan</h5>

                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="fw-semibold">Senin – Kamis</span>
                        <span class="text-muted">08.00 – 16.00 WIB</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small">
                        <span class="fw-semibold">Jumat</span>
                        <span class="text-muted">08.00 – 16.30 WIB</span>
                    </div>
                    <div class="d-flex justify-content-between py-2 border-bottom small mb-3">
                        <span class="fw-semibold">Waktu istirahat</span>
                        <span class="text-muted">12.00 – 13.00 WIB</span>
                    </div>

                    <p class="text-muted mb-0" style="font-size:12px; line-height:1.6;">
                        Pengajuan daring tetap dibuka 24 jam. Verifikasi oleh staf tata usaha diproses pada jam kerja aktif.
                    </p>
                </div>
            </div>
        </div>

        <?php if (!empty($faq_list)): ?>
        <div class="info-box mt-4" id="faq">
            <h5 class="fw-bold mb-3"><i class="bi bi-question-circle me-2" style="color:#147D7B;"></i>Pertanyaan yang sering diajukan (FAQ)</h5>
            <div class="accordion accordion-flush" id="accordionFaq">
                <?php foreach ($faq_list as $i => $fq): ?>
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold small px-0" type="button" data-bs-toggle="collapse" data-bs-target="#faqItem<?= $i ?>">
                            <?= htmlspecialchars($fq['pertanyaan'], ENT_QUOTES, 'UTF-8') ?>
                        </button>
                    </h2>
                    <div id="faqItem<?= $i ?>" class="accordion-collapse collapse" data-bs-parent="#accordionFaq">
                        <div class="accordion-body px-0 pt-1 text-muted small">
                            <?= htmlspecialchars($fq['jawaban'], ENT_QUOTES, 'UTF-8') ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<footer class="footer-bar">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>&copy; 2026 Layanan Surat Prodi &bull; Program Studi Pendidikan Ilmu Komputer</div>
        <div class="d-flex flex-wrap align-items-center gap-4">
            <a href="#layanan" class="text-decoration-none text-muted">Panduan pengguna</a>
            <a href="#faq" class="text-decoration-none text-muted">FAQ</a>
            <?php if ($safeGoogleFormUrl !== ''): ?>
                <a href="<?= htmlspecialchars($safeGoogleFormUrl, ENT_QUOTES, 'UTF-8') ?>"
                   target="_blank"
                   rel="noopener noreferrer"
                   class="text-decoration-none fw-semibold"
                   style="color:#147D7B;">
                    Survei layanan
                </a>
            <?php endif; ?>
            <span class="text-muted">Kontak tata usaha: 022-2013163</span>
        </div>
    </div>
</footer>

<div class="modal fade" id="modalSyarat" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Daftar Jenis Layanan Surat & Estimasi Penerbitan</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light text-muted">
                            <tr>
                                <th>Kode</th>
                                <th>Nama Layanan Surat</th>
                                <th>Estimasi</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($daftar_jenis as $dj): ?>
                            <tr>
                                <td class="fw-semibold text-muted"><?= htmlspecialchars($dj['kode_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($dj['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                                <td><?= (int) $dj['estimasi_hari'] ?> hari kerja</td>
                                <td><a href="<?= htmlspecialchars($dashboardUrl, ENT_QUOTES, 'UTF-8') ?>" class="btn btn-teal btn-sm py-1 px-3">Ajukan</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>