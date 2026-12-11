<?php
require_once 'config/koneksi.php';

// 1. Ambil daftar jenis surat aktif untuk modal "Lihat syarat"
$q_jenis = mysqli_query($conn, "SELECT * FROM jenis_surat WHERE is_active = 1 ORDER BY id_jenis_surat ASC");
$daftar_jenis = [];
if ($q_jenis) {
    while ($r = mysqli_fetch_assoc($q_jenis)) {
        $daftar_jenis[] = $r;
    }
}

// 2. Ambil Pengumuman terbaru (jika tabel pengumuman tersedia)
$pengumuman_list = [];
$cek_tbl_p = mysqli_query($conn, "SHOW TABLES LIKE 'pengumuman'");
if ($cek_tbl_p && mysqli_num_rows($cek_tbl_p) > 0) {
    $q_peng = mysqli_query($conn, "SELECT * FROM pengumuman WHERE is_published = 1 ORDER BY created_at DESC LIMIT 3");
    if ($q_peng) {
        while ($p = mysqli_fetch_assoc($q_peng)) {
            $pengumuman_list[] = $p;
        }
    }
}

// 3. Ambil FAQ (jika tabel faq tersedia)
$faq_list = [];
$cek_tbl_f = mysqli_query($conn, "SHOW TABLES LIKE 'faq'");
if ($cek_tbl_f && mysqli_num_rows($cek_tbl_f) > 0) {
    $q_faq = mysqli_query($conn, "SELECT * FROM faq ORDER BY urutan ASC, id_faq ASC LIMIT 5");
    if ($q_faq) {
        while ($f = mysqli_fetch_assoc($q_faq)) {
            $faq_list[] = $f;
        }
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
        /* Navbar */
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

        /* Hero Section (Rata Kiri & Diperbesar Proporsional) */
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

        /* Section Jenis Layanan & Info */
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

<!-- NAVBAR -->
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
            <?php if (isset($_SESSION['id_user'])): ?>
                <a href="login.php" class="btn-teal">Buka Dashboard</a>
            <?php else: ?>
                <a href="login.php" class="btn-teal">Masuk</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<!-- HERO SECTION -->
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
                    <a href="login.php" class="btn-orange">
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

<!-- JENIS LAYANAN, PENGUMUMAN & JAM LAYANAN -->
<section class="soft-section" id="layanan">
    <div class="container">
        <div class="mb-4">
            <h4 class="fw-bold mb-1">Jenis layanan</h4>
            <p class="text-muted small mb-0">Pilih kategori surat untuk melihat daftar dokumen persyaratan dan estimasi waktu terbit.</p>
        </div>

        <!-- 5 Kartu Kategori Layanan -->
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-5 g-3 mb-5">
            <div class="col">
                <div class="service-card" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                    <div class="service-icon"><i class="bi bi-person-vcard"></i></div>
                    <div class="fw-bold small mb-1">Surat Keterangan</div>
                    <div class="text-muted" style="font-size:12px;">3 jenis surat</div>
                </div>
            </div>
            <div class="col">
                <div class="service-card" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                    <div class="service-icon"><i class="bi bi-briefcase"></i></div>
                    <div class="fw-bold small mb-1">Pengantar dan Izin</div>
                    <div class="text-muted" style="font-size:12px;">3 jenis surat</div>
                </div>
            </div>
            <div class="col">
                <div class="service-card" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                    <div class="service-icon"><i class="bi bi-journal-bookmark"></i></div>
                    <div class="fw-bold small mb-1">Surat Akademik</div>
                    <div class="text-muted" style="font-size:12px;">2 jenis surat</div>
                </div>
            </div>
            <div class="col">
                <div class="service-card" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                    <div class="service-icon"><i class="bi bi-patch-check"></i></div>
                    <div class="fw-bold small mb-1">Rekomendasi dan Tugas</div>
                    <div class="text-muted" style="font-size:12px;">2 jenis surat</div>
                </div>
            </div>
            <div class="col">
                <div class="service-card" data-bs-toggle="modal" data-bs-target="#modalSyarat">
                    <div class="service-icon"><i class="bi bi-building-check"></i></div>
                    <div class="fw-bold small mb-1">Kerja Sama</div>
                    <div class="text-muted" style="font-size:12px;">1 jenis surat</div>
                </div>
            </div>
        </div>

        <!-- Pengumuman & Jam Layanan -->
        <div class="row g-4" id="pengumuman">
            <div class="col-lg-7">
                <div class="info-box">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-bold mb-0"><i class="bi bi-megaphone me-2" style="color:#147D7B;"></i>Pengumuman</h5>
                        <a href="login.php" class="small fw-semibold text-decoration-none" style="color:#147D7B;">Lihat semua</a>
                    </div>

                    <?php if (!empty($pengumuman_list)): ?>
                        <?php foreach ($pengumuman_list as $idx => $pg): ?>
                            <div class="<?= $idx < count($pengumuman_list)-1 ? 'border-bottom pb-3 mb-3' : '' ?>">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                    <div class="fw-bold small"><?= htmlspecialchars($pg['judul']) ?></div>
                                    <span class="text-muted text-nowrap" style="font-size:11.5px;"><?= function_exists('tgl_indo') ? tgl_indo($pg['created_at']) : date('d M Y', strtotime($pg['created_at'])) ?></span>
                                </div>
                                <div class="text-muted small"><?= htmlspecialchars($pg['isi_pengumuman']) ?></div>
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

        <!-- FAQ Section -->
        <?php if (!empty($faq_list)): ?>
        <div class="info-box mt-4" id="faq">
            <h5 class="fw-bold mb-3"><i class="bi bi-question-circle me-2" style="color:#147D7B;"></i>Pertanyaan yang sering diajukan (FAQ)</h5>
            <div class="accordion accordion-flush" id="accordionFaq">
                <?php foreach ($faq_list as $i => $fq): ?>
                <div class="accordion-item">
                    <h2 class="accordion-header">
                        <button class="accordion-button collapsed fw-semibold small px-0" type="button" data-bs-toggle="collapse" data-bs-target="#faqItem<?= $i ?>">
                            <?= htmlspecialchars($fq['pertanyaan']) ?>
                        </button>
                    </h2>
                    <div id="faqItem<?= $i ?>" class="accordion-collapse collapse" data-bs-parent="#accordionFaq">
                        <div class="accordion-body px-0 pt-1 text-muted small">
                            <?= htmlspecialchars($fq['jawaban']) ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<!-- FOOTER -->
<footer class="footer-bar">
    <div class="container d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>&copy; 2026 Layanan Surat Prodi &bull; Program Studi Pendidikan Ilmu Komputer</div>
        <div class="d-flex gap-4">
            <a href="#layanan" class="text-decoration-none text-muted">Panduan pengguna</a>
            <a href="#faq" class="text-decoration-none text-muted">FAQ</a>
            <span class="text-muted">Kontak tata usaha: 022-2013163</span>
        </div>
    </div>
</footer>

<!-- MODAL DAFTAR JENIS SURAT & PERSYARATAN -->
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
                                <td class="fw-semibold text-muted"><?= htmlspecialchars($dj['kode_surat']) ?></td>
                                <td class="fw-semibold"><?= htmlspecialchars($dj['nama_surat']) ?></td>
                                <td><?= (int)$dj['estimasi_hari'] ?> hari kerja</td>
                                <td><a href="login.php" class="btn btn-teal btn-sm py-1 px-3">Ajukan</a></td>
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