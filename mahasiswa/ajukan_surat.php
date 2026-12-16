<?php
require_once '../includes/auth_mahasiswa.php';

$idUserMhs  = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));
$nimMhs     = (string) ($nim ?? ($_SESSION['username'] ?? ''));
$namaMhsLog = (string) ($mhs['nama_lengkap'] ?? $nimMhs);

// Ambil id_prodi, kode_prodi, dan nama_prodi mahasiswa yang sedang login
$idProdiMhs   = (int) ($mhs['id_prodi'] ?? 0);
$kodeProdiMhs = strtoupper(trim((string) ($mhs['kode_prodi'] ?? '')));
$namaProdiMhs = trim((string) ($mhs['nama_prodi'] ?? ''));

if ($idProdiMhs <= 0 || $kodeProdiMhs === '') {
    $stmtProdiMhs = $conn->prepare("
        SELECT m.id_prodi, ps.kode_prodi, ps.nama_prodi
        FROM mahasiswa m
        JOIN program_studi ps ON m.id_prodi = ps.id_prodi
        WHERE m.nim = ?
        LIMIT 1
    ");
    if ($stmtProdiMhs) {
        $stmtProdiMhs->bind_param("s", $nimMhs);
        $stmtProdiMhs->execute();
        $resProdiMhs = $stmtProdiMhs->get_result();
        if ($resProdiMhs instanceof mysqli_result && ($rowPr = $resProdiMhs->fetch_assoc())) {
            $idProdiMhs   = (int) ($rowPr['id_prodi'] ?? $idProdiMhs);
            $kodeProdiMhs = strtoupper(trim((string) ($rowPr['kode_prodi'] ?? $kodeProdiMhs)));
            $namaProdiMhs = trim((string) ($rowPr['nama_prodi'] ?? $namaProdiMhs));
        }
        $stmtProdiMhs->close();
    }
}

$errorMsg = '';

/**
 * Jenis surat yang dapat menggunakan dosen pembimbing (role 4 & 5) sesuai prodi mahasiswa.
 * Jenis surat di luar daftar ini (seperti SKA, SKB, SKL, LGL) diproses tanpa dosen pembimbing.
 */
$kodeSuratPakaiDosen = ['SPM', 'SPO', 'SPT', 'SPJ', 'SCA', 'SRB', 'STL', 'SKI'];

/**
 * Jenis surat yang menampilkan kolom Instansi Tujuan (instansi mitra / manual).
 * Surat lain seperti SKA, SKB, SKL, SPJ, SCA, SRB, LGL tidak menampilkan kolom instansi.
 */
$kodeSuratPakaiInstansi = ['SPM', 'SPO', 'SPT', 'STL', 'SKI'];

// Pemetaan fallback NIP dosen per KODE_PRODI jika riwayat_jabatan_dosen belum memuat semua dosen role 4 & 5
$fallbackNipPerProdi = [
    'CSE'  => ['198109222008121002', '198406182010122003'],
    'CS'   => ['198203112009011001', '198504192011012002'],
    'MCS'  => ['198011052007011003', '198307272010012004'],
    'DCS'  => ['198102142008011002', '198409092011012001'],
    'MI'   => ['198605122012011001', '198810232014022002'],
    'TRPL' => ['198701182013011003', '198906302015042001'],
];

function ajukan_validate_file(string $tmpPath, string $ext, int $fileSize, int $maxMb, string $allowedFormatCsv): bool
{
    if ($fileSize <= 0 || $fileSize > ($maxMb * 1024 * 1024)) {
        return false;
    }

    $allowedExts = array_filter(array_map(
        fn($x) => strtolower(trim((string) $x)),
        explode(',', $allowedFormatCsv)
    ));
    if (empty($allowedExts)) {
        $allowedExts = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
    }
    if (!in_array($ext, $allowedExts, true)) {
        return false;
    }

    if (!is_file($tmpPath) || !function_exists('finfo_open')) {
        return true;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if (!$finfo) {
        return true;
    }
    $mime = strtolower((string) finfo_file($finfo, $tmpPath));
    finfo_close($finfo);

    $mimeMap = [
        'pdf'  => ['application/pdf'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'doc'  => ['application/msword', 'application/x-ole-storage', 'application/octet-stream'],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/octet-stream',
        ],
    ];

    if (!isset($mimeMap[$ext])) {
        return false;
    }
    return in_array($mime, $mimeMap[$ext], true);
}

// Ambil semua jenis surat aktif
$jenis_list = [];
$jenis_by_id = [];
$stmtJenis = $conn->prepare("SELECT * FROM jenis_surat WHERE is_active = 1 ORDER BY nama_surat ASC");
if ($stmtJenis) {
    $stmtJenis->execute();
    $resJenis = $stmtJenis->get_result();
    if ($resJenis instanceof mysqli_result) {
        while ($r = $resJenis->fetch_assoc()) {
            $kodeS = strtoupper(trim((string) ($r['kode_surat'] ?? '')));
            $r['pakai_dosen']    = in_array($kodeS, $kodeSuratPakaiDosen, true) ? 1 : 0;
            $r['pakai_instansi'] = in_array($kodeS, $kodeSuratPakaiInstansi, true) ? 1 : 0;
            $jenis_list[] = $r;
            $jenis_by_id[(int) $r['id_jenis_surat']] = $r;
        }
    }
    $stmtJenis->close();
}

// Ambil daftar dosen role 4 & 5 yang sesuai dengan prodi mahasiswa
$dosen_prodi_list = [];
$dosen_prodi_by_nip = [];
$stmtDosen = $conn->prepare("
    SELECT DISTINCT
        d.nip_dosen,
        d.nidn,
        d.nama_dosen,
        d.gelar,
        u.id_user,
        u.password AS label_akun,
        ur.id_role,
        rjd.id_prodi AS prodi_jabatan
    FROM dosen d
    JOIN users u ON d.nip_dosen = u.username
    JOIN user_roles ur ON u.id_user = ur.id_user
    LEFT JOIN riwayat_jabatan_dosen rjd
        ON d.nip_dosen = rjd.nip_dosen AND rjd.status_aktif = 1
    WHERE ur.id_role IN (4, 5)
      AND u.is_active = 1
    ORDER BY d.nama_dosen ASC, ur.id_role ASC
");
if ($stmtDosen) {
    $stmtDosen->execute();
    $resDosen = $stmtDosen->get_result();
    if ($resDosen instanceof mysqli_result) {
        $fallbackList = $fallbackNipPerProdi[$kodeProdiMhs] ?? [];
        $patternProdi = $kodeProdiMhs !== '' ? ('dosen' . strtolower($kodeProdiMhs)) : '';

        while ($rowD = $resDosen->fetch_assoc()) {
            $nipD = (string) ($rowD['nip_dosen'] ?? '');
            $prodiJab = (int) ($rowD['prodi_jabatan'] ?? 0);
            $akunStr = strtolower((string) ($rowD['label_akun'] ?? ''));

            $cocokProdi = false;
            if ($idProdiMhs > 0 && $prodiJab === $idProdiMhs) {
                $cocokProdi = true;
            } elseif (in_array($nipD, $fallbackList, true)) {
                $cocokProdi = true;
            } elseif ($patternProdi !== '' && strpos($akunStr, $patternProdi) === 0) {
                $cocokProdi = true;
            }

            if ($cocokProdi) {
                if (!isset($dosen_prodi_by_nip[$nipD])) {
                    $dosen_prodi_by_nip[$nipD] = $rowD;
                    $dosen_prodi_list[] = $rowD;
                } elseif ((int) $rowD['id_role'] === 4 && (int) $dosen_prodi_by_nip[$nipD]['id_role'] !== 4) {
                    $dosen_prodi_by_nip[$nipD]['id_role'] = 4;
                }
            }
        }
    }
    $stmtDosen->close();
}

// Ambil daftar instansi mitra
$instansi_list = [];
$stmtIns = $conn->prepare("SELECT id_instansi, nama_instansi FROM instansi_mitra ORDER BY nama_instansi ASC");
if ($stmtIns) {
    $stmtIns->execute();
    $resIns = $stmtIns->get_result();
    if ($resIns instanceof mysqli_result) {
        while ($ins = $resIns->fetch_assoc()) {
            $instansi_list[] = $ins;
        }
    }
    $stmtIns->close();
}

// Ambil mapping syarat dokumen per jenis surat
$syarat_map = [];
$stmtSyarat = $conn->prepare("
    SELECT a.id_jenis_surat, a.wajib, p.id_syarat, p.nama_syarat, p.format_file, p.max_size_mb
    FROM aturan_syarat_surat a
    JOIN persyaratan_dokumen p ON a.id_syarat = p.id_syarat
    ORDER BY a.wajib DESC, p.id_syarat ASC
");
if ($stmtSyarat) {
    $stmtSyarat->execute();
    $resSyarat = $stmtSyarat->get_result();
    if ($resSyarat instanceof mysqli_result) {
        while ($s = $resSyarat->fetch_assoc()) {
            $syarat_map[(int) $s['id_jenis_surat']][] = $s;
        }
    }
    $stmtSyarat->close();
}

// Proses Simpan Pengajuan Surat Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kirim_pengajuan'])) {
    $id_jenis_surat     = (int) ($_POST['id_jenis_surat'] ?? 0);
    $jenisDipilih       = $jenis_by_id[$id_jenis_surat] ?? null;
    $pakaiDosenSurat    = $jenisDipilih ? ((int) ($jenisDipilih['pakai_dosen'] ?? 0) === 1) : false;
    $pakaiInstansiSurat = $jenisDipilih ? ((int) ($jenisDipilih['pakai_instansi'] ?? 0) === 1) : false;

    $id_instansi_raw    = $pakaiInstansiSurat ? (int) ($_POST['id_instansi'] ?? 0) : 0;
    $id_instansi        = $id_instansi_raw > 0 ? $id_instansi_raw : null;
    $nama_instansi_man  = $pakaiInstansiSurat ? trim((string) ($_POST['nama_instansi_manual'] ?? '')) : '';
    $nama_instansi_val  = $nama_instansi_man !== '' ? $nama_instansi_man : null;

    $tanggal_dibutuhkan = trim((string) ($_POST['tanggal_dibutuhkan'] ?? ''));
    $tingkat_urgensi    = in_array($_POST['tingkat_urgensi'] ?? '', ['Normal', 'Mendesak', 'Sangat Mendesak'], true)
        ? $_POST['tingkat_urgensi']
        : 'Normal';
    $alasan_urgensi_raw = trim((string) ($_POST['alasan_urgensi'] ?? ''));
    $alasan_urgensi     = ($tingkat_urgensi !== 'Normal' && $alasan_urgensi_raw !== '')
        ? $alasan_urgensi_raw
        : null;
    $keperluan          = trim((string) ($_POST['keperluan'] ?? ''));

    $nip_dosen_pilih    = trim((string) ($_POST['nip_dosen'] ?? ''));
    $peran_dosen_raw    = trim((string) ($_POST['peran_dosen'] ?? ''));

    if ($id_jenis_surat <= 0 || !$jenisDipilih || $tanggal_dibutuhkan === '' || $keperluan === '') {
        $errorMsg = "Jenis surat, keperluan, dan tanggal dibutuhkan wajib diisi.";
    } elseif ($tingkat_urgensi !== 'Normal' && $alasan_urgensi === null) {
        $errorMsg = "Alasan urgensi wajib diisi untuk tingkat urgensi Mendesak atau Sangat Mendesak.";
    } elseif ($pakaiDosenSurat && $nip_dosen_pilih !== '' && !isset($dosen_prodi_by_nip[$nip_dosen_pilih])) {
        $errorMsg = "Dosen pembimbing yang dipilih harus berasal dari prodi Anda (" . ($kodeProdiMhs !== '' ? $kodeProdiMhs : 'sesuai prodi') . ").";
    } else {
        $dosenDipilih = ($pakaiDosenSurat && $nip_dosen_pilih !== '' && isset($dosen_prodi_by_nip[$nip_dosen_pilih]))
            ? $dosen_prodi_by_nip[$nip_dosen_pilih]
            : null;

        $id_ta = 5;
        $stmtTa = $conn->prepare("SELECT id_tahun_akademik FROM tahun_akademik WHERE status_aktif = 1 LIMIT 1");
        if ($stmtTa) {
            $stmtTa->execute();
            $resTa = $stmtTa->get_result();
            if ($resTa instanceof mysqli_result && ($rowTa = $resTa->fetch_assoc())) {
                $id_ta = (int) ($rowTa['id_tahun_akademik'] ?? 5);
            }
            $stmtTa->close();
        }

        // Metadata syarat dokumen untuk validasi file
        $syaratMeta = [];
        foreach ($syarat_map[$id_jenis_surat] ?? [] as $sm) {
            $syaratMeta[(int) $sm['id_syarat']] = $sm;
        }

        $upload_dir = "../uploads/syarat/";
        if (!is_dir($upload_dir) && !mkdir($upload_dir, 0775, true) && !is_dir($upload_dir)) {
            $errorMsg = "Gagal menyiapkan folder penyimpanan dokumen.";
        } else {
            $conn->begin_transaction();
            try {
                // Trigger BEFORE INSERT akan otomatis memformat kode_antrian sesuai kode_prodi mahasiswa
                $kode_antrian_seed = "TEMP-" . date('YmdHis');

                $stmtIns = $conn->prepare("
                    INSERT INTO pengajuan_surat
                    (nim, id_jenis_surat, id_tahun_akademik, id_instansi, id_status_terkini, kode_antrian, nama_instansi_manual, tanggal_ajuan, tanggal_dibutuhkan, tingkat_urgensi, alasan_urgensi)
                    VALUES (?, ?, ?, ?, 1, ?, ?, NOW(), ?, ?, ?)
                ");
                if (!$stmtIns) {
                    throw new RuntimeException("Gagal menyiapkan insert pengajuan_surat.");
                }
                $stmtIns->bind_param(
                    "siiisssss",
                    $nimMhs,
                    $id_jenis_surat,
                    $id_ta,
                    $id_instansi,
                    $kode_antrian_seed,
                    $nama_instansi_val,
                    $tanggal_dibutuhkan,
                    $tingkat_urgensi,
                    $alasan_urgensi
                );
                if (!$stmtIns->execute()) {
                    throw new RuntimeException("Gagal menyimpan pengajuan_surat: " . $stmtIns->error);
                }
                $id_pengajuan_baru = (int) $conn->insert_id;
                $stmtIns->close();

                // Ambil kode_antrian final dari database
                $kode_antrian_final = $kode_antrian_seed;
                $stmtKode = $conn->prepare("SELECT kode_antrian FROM pengajuan_surat WHERE id_pengajuan = ? LIMIT 1");
                if ($stmtKode) {
                    $stmtKode->bind_param("i", $id_pengajuan_baru);
                    $stmtKode->execute();
                    $resKode = $stmtKode->get_result();
                    if ($resKode instanceof mysqli_result && ($rowKode = $resKode->fetch_assoc())) {
                        $kode_antrian_final = (string) ($rowKode['kode_antrian'] ?? $kode_antrian_seed);
                    }
                    $stmtKode->close();
                }

                // Simpan relasi dosen pembimbing jika dipilih oleh mahasiswa
                if ($dosenDipilih !== null) {
                    $nipDsn = (string) $dosenDipilih['nip_dosen'];
                    $roleDsn = (int) ($dosenDipilih['id_role'] ?? 4);
                    $defaultPeran = ($roleDsn === 5 ? 'Dosen Pembimbing / Pengampu' : 'Dosen Pembimbing')
                        . ($kodeProdiMhs !== '' ? ' ' . $kodeProdiMhs : '');
                    $peranDsnVal = $peran_dosen_raw !== '' ? $peran_dosen_raw : $defaultPeran;

                    $stmtPdt = $conn->prepare("
                        INSERT INTO pengajuan_dosen_terkait (id_pengajuan, nip_dosen, peran_dosen)
                        VALUES (?, ?, ?)
                    ");
                    if (!$stmtPdt) {
                        throw new RuntimeException("Gagal menyiapkan pengajuan_dosen_terkait.");
                    }
                    $stmtPdt->bind_param("iss", $id_pengajuan_baru, $nipDsn, $peranDsnVal);
                    if (!$stmtPdt->execute()) {
                        throw new RuntimeException("Gagal menyimpan pengajuan_dosen_terkait: " . $stmtPdt->error);
                    }
                    $stmtPdt->close();

                    $idUsrDsn = (int) ($dosenDipilih['id_user'] ?? 0);
                    if ($idUsrDsn > 0) {
                        $judulNotif = "Bimbingan Mahasiswa (" . $kode_antrian_final . ")";
                        $pesanNotif = "Mahasiswa " . $namaMhsLog . " (" . $nimMhs . ") memilih Anda sebagai "
                            . $peranDsnVal . " pada pengajuan " . ($jenisDipilih['nama_surat'] ?? 'surat') . ".";
                        $stmtNotif = $conn->prepare("
                            INSERT INTO notifikasi (id_user, id_pengajuan, channel, judul, pesan, is_read, created_at)
                            VALUES (?, ?, 'Web', ?, ?, 0, NOW())
                        ");
                        if ($stmtNotif) {
                            $stmtNotif->bind_param("iiss", $idUsrDsn, $id_pengajuan_baru, $judulNotif, $pesanNotif);
                            $stmtNotif->execute();
                            $stmtNotif->close();
                        }
                    }
                }

                $namaKey   = 'keperluan';
                $labelIsi  = 'Keperluan / Keterangan';
                $stmtDet = $conn->prepare("
                    INSERT INTO detail_pengajuan (id_pengajuan, nama_key, label_isian, nilai_isian)
                    VALUES (?, ?, ?, ?)
                ");
                if (!$stmtDet) {
                    throw new RuntimeException("Gagal menyiapkan detail_pengajuan.");
                }
                $stmtDet->bind_param("isss", $id_pengajuan_baru, $namaKey, $labelIsi, $keperluan);
                if (!$stmtDet->execute()) {
                    throw new RuntimeException("Gagal menyimpan detail_pengajuan: " . $stmtDet->error);
                }
                $stmtDet->close();

                $movedFiles = [];
                if (!empty($_FILES['dokumen']['name']) && is_array($_FILES['dokumen']['name'])) {
                    $stmtLam = $conn->prepare("
                        INSERT INTO lampiran_pengajuan (id_pengajuan, id_syarat, file_path, status_validasi)
                        VALUES (?, ?, ?, 'Menunggu')
                    ");
                    if (!$stmtLam) {
                        throw new RuntimeException("Gagal menyiapkan lampiran_pengajuan.");
                    }

                    foreach ($_FILES['dokumen']['name'] as $id_syarat_raw => $filename) {
                        $id_syarat = (int) $id_syarat_raw;
                        $errCode   = (int) ($_FILES['dokumen']['error'][$id_syarat_raw] ?? UPLOAD_ERR_NO_FILE);
                        if ($errCode === UPLOAD_ERR_NO_FILE || (string) $filename === '') {
                            continue;
                        }
                        if ($errCode !== UPLOAD_ERR_OK) {
                            throw new RuntimeException("Gagal mengunggah salah satu berkas syarat.");
                        }

                        $tmpName  = (string) ($_FILES['dokumen']['tmp_name'][$id_syarat_raw] ?? '');
                        $fileSize = (int) ($_FILES['dokumen']['size'][$id_syarat_raw] ?? 0);
                        $ext      = strtolower(pathinfo((string) $filename, PATHINFO_EXTENSION));
                        $meta     = $syaratMeta[$id_syarat] ?? null;
                        $maxMb    = (int) ($meta['max_size_mb'] ?? 5);
                        $fmtCsv   = (string) ($meta['format_file'] ?? 'pdf,jpg,jpeg,png,docx');

                        if (!ajukan_validate_file($tmpName, $ext, $fileSize, $maxMb, $fmtCsv)) {
                            throw new RuntimeException("Berkas lampiran tidak memenuhi format atau ukuran maksimum yang diizinkan.");
                        }

                        $new_name = $nimMhs . "_" . $id_pengajuan_baru . "_" . $id_syarat . "." . $ext;
                        $dest     = $upload_dir . $new_name;
                        if (!move_uploaded_file($tmpName, $dest)) {
                            throw new RuntimeException("Gagal memindahkan berkas ke folder tujuan.");
                        }
                        $movedFiles[] = $dest;

                        $db_path = "uploads/syarat/" . $new_name;
                        $stmtLam->bind_param("iis", $id_pengajuan_baru, $id_syarat, $db_path);
                        if (!$stmtLam->execute()) {
                            throw new RuntimeException("Gagal menyimpan lampiran_pengajuan: " . $stmtLam->error);
                        }
                    }
                    $stmtLam->close();
                }

                $ketAwal = "Pengajuan dikirim mahasiswa";
                $stmtRiw = $conn->prepare("
                    INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                    VALUES (?, 1, ?, ?, NOW())
                ");
                if (!$stmtRiw) {
                    throw new RuntimeException("Gagal menyiapkan riwayat_status_pengajuan.");
                }
                $stmtRiw->bind_param("iis", $id_pengajuan_baru, $idUserMhs, $ketAwal);
                if (!$stmtRiw->execute()) {
                    throw new RuntimeException("Gagal menyimpan riwayat_status_pengajuan: " . $stmtRiw->error);
                }
                $stmtRiw->close();

                $conn->commit();
                header("Location: riwayat_pengajuan.php?id=" . $id_pengajuan_baru . "&sukses=1");
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                foreach ($movedFiles ?? [] as $mf) {
                    if (is_file($mf)) {
                        @unlink($mf);
                    }
                }
                error_log("Gagal kirim pengajuan: " . $e->getMessage());
                $errorMsg = "Gagal mengirim pengajuan. Periksa kelengkapan data dan format berkas unggahan.";
            }
        }
    }
}

require_once '../includes/sidebar_mahasiswa.php';

$opsiDosenJs = array_map(function ($d) {
    $namaD = trim((string) $d['nama_dosen']);
    if (!empty($d['gelar'])) {
        $namaD .= ', ' . trim((string) $d['gelar']);
    }
    return [
        'nip'   => (string) $d['nip_dosen'],
        'nama'  => $namaD,
        'label' => $namaD,
    ];
}, $dosen_prodi_list);
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1">Ajukan surat baru</h3>
    <p class="text-muted small mb-0">Lengkapi dokumen persyaratan agar pengajuan dapat segera diverifikasi oleh staf prodi.</p>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php endif; ?>

<div class="card-clean p-3 mb-4">
    <div class="stepper-box">
        <div class="step-item" id="st-ind-1">
            <div class="step-circle step-active">1</div>
            <div class="step-label">1. Pilih jenis surat</div>
        </div>
        <div class="step-item" id="st-ind-2">
            <div class="step-circle step-pending">2</div>
            <div class="step-label">2. Isi data</div>
        </div>
        <div class="step-item" id="st-ind-3">
            <div class="step-circle step-pending">3</div>
            <div class="step-label">3. Unggah dokumen</div>
        </div>
        <div class="step-item" id="st-ind-4">
            <div class="step-circle step-pending">4</div>
            <div class="step-label">4. Tinjau dan kirim</div>
        </div>
    </div>
</div>

<form method="POST" enctype="multipart/form-data" id="formAjukan">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card-clean p-4 mb-3">
                <h6 class="fw-bold mb-3">1. Pilih Jenis Surat</h6>
                <select name="id_jenis_surat" id="selectJenisSurat" class="form-select" required onchange="updateFormSurat()">
                    <option value="">-- Pilih Jenis Surat Administrasi --</option>
                    <?php foreach ($jenis_list as $j): ?>
                        <option value="<?= (int) $j['id_jenis_surat'] ?>"
                                data-kode="<?= htmlspecialchars((string) ($j['kode_surat'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                data-nama="<?= htmlspecialchars((string) $j['nama_surat'], ENT_QUOTES, 'UTF-8') ?>"
                                data-estimasi="<?= (int) $j['estimasi_hari'] ?>"
                                data-prodi="<?= (int) $j['selesai_di_prodi'] ?>"
                                data-pakai-dosen="<?= (int) ($j['pakai_dosen'] ?? 0) ?>"
                                data-pakai-instansi="<?= (int) ($j['pakai_instansi'] ?? 0) ?>">
                            <?= htmlspecialchars((string) $j['nama_surat'], ENT_QUOTES, 'UTF-8') ?> (Estimasi <?= (int) $j['estimasi_hari'] ?> hari kerja)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="card-clean p-4 mb-3">
                <h6 class="fw-bold mb-3">2. Data &amp; Keperluan Surat</h6>
                <div class="row g-3">
                    <div class="col-12" id="boxInstansi">
                        <div class="border rounded-3 p-3 bg-light text-muted small text-center">
                            Silakan pilih jenis surat terlebih dahulu untuk melihat kolom instansi tujuan.
                        </div>
                    </div>

                    <div class="col-12" id="boxPilihDosen">
                        <div class="border rounded-3 p-3 bg-light text-muted small text-center">
                            Silakan pilih jenis surat terlebih dahulu untuk melihat opsi dosen pembimbing.
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="form-label small fw-semibold">Keperluan / Judul Penelitian / Keterangan</label>
                        <textarea name="keperluan" class="form-control" rows="2" placeholder="Tuliskan keperluan pengajuan surat secara singkat dan jelas..." required></textarea>
                    </div>
                </div>
            </div>

            <div class="card-clean p-4">
                <h6 class="fw-bold mb-3">3. Unggah Dokumen Persyaratan</h6>
                <div id="containerDokumen">
                    <div class="text-muted small py-3 text-center">Silakan pilih jenis surat terlebih dahulu untuk melihat daftar dokumen persyaratan.</div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card-clean p-4 position-sticky" style="top: 24px;">
                <h6 class="fw-bold mb-1">Ringkasan pengajuan</h6>
                <p class="text-muted small mb-3">Pastikan jadwal dan tingkat urgensi sudah sesuai.</p>

                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Jenis surat</span>
                    <span class="fw-semibold text-end" id="sumNamaSurat" style="max-width:180px;">-</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small">
                    <span class="text-muted">Dosen pembimbing</span>
                    <span class="fw-semibold text-end" id="sumDosenPembimbing" style="max-width:180px;">-</span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom small mb-3">
                    <span class="text-muted">Estimasi proses</span>
                    <span class="fw-semibold" id="sumEstimasi">-</span>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tanggal dibutuhkan</label>
                    <input type="date" name="tanggal_dibutuhkan" class="form-control" value="<?= htmlspecialchars(date('Y-m-d', strtotime('+5 days')), ENT_QUOTES, 'UTF-8') ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tingkat urgensi</label>
                    <div class="btn-group w-100" role="group">
                        <input type="radio" class="btn-check" name="tingkat_urgensi" id="urg1" value="Normal" checked onchange="toggleAlasanUrgensi()">
                        <label class="btn btn-outline-success btn-sm" for="urg1">Normal</label>

                        <input type="radio" class="btn-check" name="tingkat_urgensi" id="urg2" value="Mendesak" onchange="toggleAlasanUrgensi()">
                        <label class="btn btn-outline-warning btn-sm" for="urg2">Mendesak</label>

                        <input type="radio" class="btn-check" name="tingkat_urgensi" id="urg3" value="Sangat Mendesak" onchange="toggleAlasanUrgensi()">
                        <label class="btn btn-outline-danger btn-sm" for="urg3">Sangat mendesak</label>
                    </div>
                </div>

                <div class="mb-3 d-none" id="boxAlasanUrgensi">
                    <label class="form-label small fw-semibold text-danger">Alasan urgensi *</label>
                    <input type="text" name="alasan_urgensi" class="form-control form-control-sm" placeholder="Jelaskan alasan mendesak...">
                </div>

                <div class="d-flex gap-2 mt-4">
                    <a href="dashboard.php" class="btn btn-light border w-50">Kembali</a>
                    <button type="submit" name="kirim_pengajuan" class="btn btn-orange w-50">Kirim pengajuan</button>
                </div>
            </div>
        </div>
    </div>
</form>

<script>
const syaratMap = <?= json_encode($syarat_map, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const dosenProdiList = <?= json_encode($opsiDosenJs, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const instansiList = <?= json_encode($instansi_list, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const kodeProdiMhs = <?= json_encode($kodeProdiMhs, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const namaProdiMhs = <?= json_encode($namaProdiMhs !== '' ? $namaProdiMhs : $kodeProdiMhs, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function updateRingkasanDosen() {
    const sel = document.getElementById('selectJenisSurat');
    const opt = sel.options[sel.selectedIndex];
    const pakaiDosen = sel.value ? Number(opt.dataset.pakaiDosen || 0) === 1 : false;
    const sumDosen = document.getElementById('sumDosenPembimbing');
    const selDosen = document.getElementById('selectDosenPembimbing');

    if (!sel.value) {
        sumDosen.innerText = '-';
        return;
    }
    if (!pakaiDosen) {
        sumDosen.innerText = 'Tanpa dosen pembimbing';
        return;
    }
    if (selDosen && selDosen.value) {
        const optDosen = selDosen.options[selDosen.selectedIndex];
        sumDosen.innerText = optDosen.dataset.nama || selDosen.value;
    } else {
        sumDosen.innerText = 'Tidak dipilih';
    }
}

function updateFormSurat() {
    const sel = document.getElementById('selectJenisSurat');
    const opt = sel.options[sel.selectedIndex];
    const idJenis = sel.value;
    const pakaiDosen = idJenis ? Number(opt.dataset.pakaiDosen || 0) === 1 : false;
    const pakaiInstansi = idJenis ? Number(opt.dataset.pakaiInstansi || 0) === 1 : false;

    document.getElementById('sumNamaSurat').innerText = idJenis ? (opt.dataset.nama || '-') : '-';
    document.getElementById('sumEstimasi').innerText  = idJenis ? ((opt.dataset.estimasi || '0') + ' hari kerja') : '-';

    const boxInstansi = document.getElementById('boxInstansi');
    if (!idJenis) {
        boxInstansi.innerHTML = `
            <div class="border rounded-3 p-3 bg-light text-muted small text-center">
                Silakan pilih jenis surat terlebih dahulu untuk melihat kolom instansi tujuan.
            </div>
        `;
    } else if (pakaiInstansi) {
        const opsiInstansiHtml = instansiList
            .map(ins => `<option value="${Number(ins.id_instansi)}">${escapeHtml(ins.nama_instansi)}</option>`)
            .join('');

        boxInstansi.innerHTML = `
            <div class="row g-3 align-items-start">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Instansi Tujuan (Opsional)</label>
                    <select name="id_instansi" class="form-select form-select-sm">
                        <option value="">-- Pilih Instansi Mitra / Kosongkan --</option>
                        ${opsiInstansiHtml}
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold mb-1">Atau Tulis Nama Instansi Manual</label>
                    <input type="text" name="nama_instansi_manual" class="form-control form-control-sm" placeholder="Contoh: PT Telkom Indonesia">
                </div>
            </div>
        `;
    } else {
        boxInstansi.innerHTML = `
            <div class="border rounded-3 p-3 bg-light text-muted small text-center">
                Jenis surat ini tidak memerlukan instansi tujuan.
            </div>
        `;
    }

    const boxDosen = document.getElementById('boxPilihDosen');
    if (!idJenis) {
        boxDosen.innerHTML = `
            <div class="border rounded-3 p-3 bg-light text-muted small text-center">
                Silakan pilih jenis surat terlebih dahulu untuk melihat opsi dosen pembimbing.
            </div>
        `;
    } else if (pakaiDosen) {
        const opsiDosenHtml = dosenProdiList
            .map(d => `<option value="${escapeHtml(d.nip)}" data-nama="${escapeHtml(d.nama)}">${escapeHtml(d.label)}</option>`)
            .join('');

        boxDosen.innerHTML = `
            <div class="border rounded-3 p-3 bg-light">
                <div class="row g-3 align-items-start">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">
                            Dosen Pembimbing (Prodi ${escapeHtml(kodeProdiMhs || 'Anda')}, Opsional)
                        </label>
                        <select name="nip_dosen" id="selectDosenPembimbing" class="form-select form-select-sm" onchange="updateRingkasanDosen()">
                            <option value="">-- Tanpa Dosen Pembimbing --</option>
                            ${opsiDosenHtml}
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold mb-1">Keterangan Peran Bimbingan</label>
                        <input type="text" name="peran_dosen" id="inputPeranDosen" class="form-control form-control-sm"
                               placeholder="Contoh: Pembimbing Akademik / Riset">
                    </div>
                </div>
            </div>
        `;
    } else {
        boxDosen.innerHTML = `
            <div class="border rounded-3 p-3 bg-light text-muted small text-center">
                Jenis surat ini diproses <strong>tanpa dosen pembimbing</strong>.
            </div>
        `;
    }
    updateRingkasanDosen();

    if (idJenis) {
        document.querySelector('#st-ind-1 .step-circle').className = 'step-circle step-done';
        document.querySelector('#st-ind-2 .step-circle').className = 'step-circle step-done';
        document.querySelector('#st-ind-3 .step-circle').className = 'step-circle step-active';
    }

    const box = document.getElementById('containerDokumen');
    if (!idJenis || !syaratMap[idJenis]) {
        box.innerHTML = '<div class="text-muted small py-3 text-center">Tidak ada dokumen khusus yang dipersyaratkan.</div>';
        return;
    }

    let html = '';
    syaratMap[idJenis].forEach(item => {
        const wajibBadge = Number(item.wajib) === 1
            ? '<span class="text-danger small fw-semibold ms-1">Wajib</span>'
            : '<span class="text-muted small ms-1">Opsional</span>';
        const reqAttr = Number(item.wajib) === 1 ? 'required' : '';
        const idSyarat = Number(item.id_syarat);
        html += `
            <div class="border rounded-3 p-3 mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <div><strong>${escapeHtml(item.nama_syarat)}</strong> ${wajibBadge}</div>
                    <span class="badge bg-light text-secondary border">Format: ${escapeHtml(String(item.format_file || '').toUpperCase())} &bull; Maks ${escapeHtml(item.max_size_mb)} MB</span>
                </div>
                <input type="file" name="dokumen[${idSyarat}]" class="form-control form-control-sm" ${reqAttr}>
            </div>
        `;
    });
    box.innerHTML = html;
}

function toggleAlasanUrgensi() {
    const isUrgent = !document.getElementById('urg1').checked;
    document.getElementById('boxAlasanUrgensi').classList.toggle('d-none', !isUrgent);
}
</script>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>