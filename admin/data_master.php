<?php
require_once '../includes/auth_admin.php';

$idProdiStaf = isset($idProdiStaf) && (int) $idProdiStaf > 0 ? (int) $idProdiStaf : null;

$tab = $_GET['tab'] ?? 'jenis_surat';
if (!in_array($tab, ['jenis_surat', 'persyaratan', 'disposisi', 'prodi', 'jadwal'], true)) {
    $tab = 'jenis_surat';
}

$errorMsg = '';
$infoMsg  = '';

function table_exists_master(mysqli $conn, string $table): bool
{
    $stmt = $conn->prepare("
        SELECT 1
        FROM information_schema.tables
        WHERE table_schema = DATABASE()
          AND table_name = ?
        LIMIT 1
    ");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res instanceof mysqli_result) && $res->num_rows > 0;
    $stmt->close();
    return $exists;
}

// Toggle aktif/nonaktif jenis surat via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_jenis'])) {
    $id_j = (int) ($_POST['id_jenis_surat'] ?? 0);
    if ($id_j > 0) {
        $stmt = $conn->prepare(
            "UPDATE jenis_surat SET is_active = IF(is_active = 1, 0, 1) WHERE id_jenis_surat = ?"
        );
        if ($stmt) {
            $stmt->bind_param("i", $id_j);
            if (!$stmt->execute()) {
                error_log("Gagal toggle jenis surat: " . $stmt->error);
                $errorMsg = "Gagal mengubah status aktif jenis surat.";
            }
            $stmt->close();
        }
    }
    if ($errorMsg === '') {
        header("Location: data_master.php?tab=jenis_surat&ok=1");
        exit;
    }
    $tab = 'jenis_surat';
}

// 1. Tambah Jenis Surat Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_jenis'])) {
    $kode        = strtoupper(trim($_POST['kode_surat'] ?? ''));
    $nama        = trim($_POST['nama_surat'] ?? '');
    $idKategori  = (int) ($_POST['id_kategori'] ?? 0);
    $est         = max(1, (int) ($_POST['estimasi_hari'] ?? 3));
    $prodiOnly   = isset($_POST['selesai_di_prodi']) ? 1 : 0;
    $formatNomor = trim($_POST['format_nomor'] ?? '');

    if ($formatNomor === '') {
        $formatNomor = "{nomor}/FT-UNIV/{kode_prodi}/" . $kode . "/{bulan_romawi}/{tahun}";
    }

    if ($kode === '' || $nama === '' || $idKategori <= 0) {
        $errorMsg = "Kode surat, nama surat, dan kategori wajib diisi.";
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO jenis_surat (id_kategori, kode_surat, nama_surat, selesai_di_prodi, estimasi_hari, is_active, file_template_docx, format_nomor)
             VALUES (?, ?, ?, ?, ?, 1, NULL, ?)"
        );
        if ($stmt) {
            $stmt->bind_param("issiis", $idKategori, $kode, $nama, $prodiOnly, $est, $formatNomor);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: data_master.php?tab=jenis_surat&ok=1");
                exit;
            }
            error_log("Gagal insert jenis_surat: " . $stmt->error);
            $errorMsg = "Gagal menyimpan jenis surat. Periksa kembali kode atau data yang dimasukkan.";
            $stmt->close();
        }
    }
    $tab = 'jenis_surat';
}

// 2. Tambah Persyaratan Dokumen Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_syarat'])) {
    $namaSyarat = trim($_POST['nama_syarat'] ?? '');
    $formatFile = strtolower(trim($_POST['format_file'] ?? 'pdf'));
    $maxSize    = max(1, min(20, (int) ($_POST['max_size_mb'] ?? 5)));

    if ($namaSyarat === '') {
        $errorMsg = "Nama syarat dokumen wajib diisi.";
    } else {
        $stmt = $conn->prepare(
            "INSERT INTO persyaratan_dokumen (nama_syarat, format_file, max_size_mb) VALUES (?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param("ssi", $namaSyarat, $formatFile, $maxSize);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: data_master.php?tab=persyaratan&ok=1");
                exit;
            }
            error_log("Gagal insert persyaratan_dokumen: " . $stmt->error);
            $errorMsg = "Gagal menyimpan persyaratan dokumen.";
            $stmt->close();
        }
    }
    $tab = 'persyaratan';
}

// 3. Tambah Dosen Baru + Relasi Program Studi (riwayat_jabatan_dosen)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_dosen'])) {
    $nipDosen  = trim($_POST['nip_dosen'] ?? '');
    $nidn      = trim($_POST['nidn'] ?? '');
    $namaDosen = trim($_POST['nama_dosen'] ?? '');
    $gelar     = trim($_POST['gelar'] ?? '');
    $idProdiDs = (int) ($_POST['id_prodi'] ?? ($idProdiStaf ?? 1));
    $idJabatan = (int) ($_POST['id_jabatan'] ?? 1);

    if ($nipDosen === '' || $nidn === '' || $namaDosen === '' || $idProdiDs <= 0) {
        $errorMsg = "NIP dosen, NIDN, nama dosen, dan program studi wajib diisi.";
    } else {
        // Pastikan nip_dosen ada di tabel users.username (sesuai FK fk_dosen_username)
        $adaUser = false;
        $stmtUsr = $conn->prepare("SELECT 1 FROM users WHERE username = ? LIMIT 1");
        if ($stmtUsr) {
            $stmtUsr->bind_param("s", $nipDosen);
            $stmtUsr->execute();
            $resUsr = $stmtUsr->get_result();
            $adaUser = ($resUsr instanceof mysqli_result) && $resUsr->num_rows > 0;
            $stmtUsr->close();
        }

        if (!$adaUser) {
            $errorMsg = "NIP/username {$nipDosen} belum terdaftar di tabel users. Tambahkan dulu akun user dengan username yang sama sebelum menambah data dosen.";
        } else {
            // Pastikan id_jabatan valid di jabatan_struktural
            if ($idJabatan <= 0) {
                $idJabatan = 1;
            }
            $stmtJab = $conn->prepare("SELECT id_jabatan FROM jabatan_struktural WHERE id_jabatan = ? LIMIT 1");
            if ($stmtJab) {
                $stmtJab->bind_param("i", $idJabatan);
                $stmtJab->execute();
                $resJab = $stmtJab->get_result();
                if (!($resJab instanceof mysqli_result) || $resJab->num_rows === 0) {
                    $stmtJab->close();
                    $stmtJabAlt = $conn->prepare("SELECT id_jabatan FROM jabatan_struktural ORDER BY id_jabatan ASC LIMIT 1");
                    if ($stmtJabAlt) {
                        $stmtJabAlt->execute();
                        $resJabAlt = $stmtJabAlt->get_result();
                        if ($resJabAlt instanceof mysqli_result && ($rowJabAlt = $resJabAlt->fetch_assoc())) {
                            $idJabatan = (int) $rowJabAlt['id_jabatan'];
                        }
                        $stmtJabAlt->close();
                    }
                } else {
                    $stmtJab->close();
                }
            }

            $gelarVal   = $gelar !== '' ? $gelar : null;
            $tglMulai   = date('Y-m-d');
            $tglSelesai = date('Y-m-d', strtotime('+4 years'));

            $conn->begin_transaction();
            try {
                $stmt = $conn->prepare(
                    "INSERT INTO dosen (nip_dosen, nidn, nama_dosen, gelar) VALUES (?, ?, ?, ?)"
                );
                if (!$stmt) {
                    throw new Exception("Gagal menyiapkan insert dosen.");
                }
                $stmt->bind_param("ssss", $nipDosen, $nidn, $namaDosen, $gelarVal);
                if (!$stmt->execute()) {
                    throw new Exception($stmt->error);
                }
                $stmt->close();

                $stmtRj = $conn->prepare(
                    "INSERT INTO riwayat_jabatan_dosen
                     (nip_dosen, id_jabatan, id_prodi, tgl_mulai, tgl_selesai, status_aktif)
                     VALUES (?, ?, ?, ?, ?, 1)"
                );
                if (!$stmtRj) {
                    throw new Exception("Gagal menyiapkan insert riwayat_jabatan_dosen.");
                }
                $stmtRj->bind_param("siiss", $nipDosen, $idJabatan, $idProdiDs, $tglMulai, $tglSelesai);
                if (!$stmtRj->execute()) {
                    throw new Exception($stmtRj->error);
                }
                $stmtRj->close();

                $conn->commit();
                header("Location: data_master.php?tab=prodi&ok=1");
                exit;
            } catch (Throwable $e) {
                $conn->rollback();
                error_log("Gagal simpan dosen & prodi: " . $e->getMessage());
                $errorMsg = "Gagal menyimpan data dosen. Pastikan NIP atau NIDN belum terdaftar.";
            }
        }
    }
    $tab = 'prodi';
}

// Ambil daftar kategori untuk form modal Jenis Surat
$daftarKategori = [];
$stmtKat = $conn->prepare("SELECT id_kategori, nama_kategori FROM kategori ORDER BY id_kategori ASC");
if ($stmtKat) {
    $stmtKat->execute();
    $resKat = $stmtKat->get_result();
    if ($resKat instanceof mysqli_result) {
        while ($rk = $resKat->fetch_assoc()) {
            $daftarKategori[] = $rk;
        }
    }
    $stmtKat->close();
}

// Ambil daftar program studi & jabatan struktural untuk modal Tambah Dosen
$daftarProdiModal = [];
$stmtPrModal = $conn->prepare("
    SELECT p.id_prodi, p.kode_prodi, p.nama_prodi, j.kode_jenjang
    FROM program_studi p
    LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
    ORDER BY p.id_prodi ASC
");
if ($stmtPrModal) {
    $stmtPrModal->execute();
    $resPrModal = $stmtPrModal->get_result();
    if ($resPrModal instanceof mysqli_result) {
        while ($rpm = $resPrModal->fetch_assoc()) {
            $daftarProdiModal[] = $rpm;
        }
    }
    $stmtPrModal->close();
}

$daftarJabatanModal = [];
$stmtJbModal = $conn->prepare("SELECT id_jabatan, nama_jabatan FROM jabatan_struktural ORDER BY id_jabatan ASC");
if ($stmtJbModal) {
    $stmtJbModal->execute();
    $resJbModal = $stmtJbModal->get_result();
    if ($resJbModal instanceof mysqli_result) {
        while ($rjm = $resJbModal->fetch_assoc()) {
            $daftarJabatanModal[] = $rjm;
        }
    }
    $stmtJbModal->close();
}

$defaultProdiDosen = $idProdiStaf ?? 1;

require_once '../includes/sidebar_admin.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <h3 class="fw-bold mb-1">Data master</h3>
        <p class="text-muted small mb-0">Kelola jenis surat, persyaratan dokumen, alur disposisi, dan jadwal operasional prodi.</p>
    </div>
    <?php if ($tab === 'jenis_surat'): ?>
        <button class="btn btn-teal" data-bs-toggle="modal" data-bs-target="#modalTambahJenis">+ Tambah Jenis Surat</button>
    <?php elseif ($tab === 'persyaratan'): ?>
        <button class="btn btn-teal" data-bs-toggle="modal" data-bs-target="#modalTambahSyarat">+ Tambah Persyaratan</button>
    <?php elseif ($tab === 'prodi'): ?>
        <button class="btn btn-teal" data-bs-toggle="modal" data-bs-target="#modalTambahDosen">+ Tambah Dosen</button>
    <?php endif; ?>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif ($infoMsg !== ''): ?>
    <div class="alert alert-info py-2 small"><?= htmlspecialchars($infoMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif (isset($_GET['ok'])): ?>
    <div class="alert alert-success py-2 small">Perubahan data master berhasil disimpan ke database.</div>
<?php endif; ?>

<ul class="nav nav-tabs mb-4 small fw-semibold">
    <li class="nav-item"><a class="nav-link <?= $tab === 'jenis_surat' ? 'active text-dark' : 'text-muted' ?>" href="?tab=jenis_surat">Jenis surat</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'persyaratan' ? 'active text-dark' : 'text-muted' ?>" href="?tab=persyaratan">Persyaratan dokumen</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'disposisi' ? 'active text-dark' : 'text-muted' ?>" href="?tab=disposisi">Alur disposisi</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'prodi' ? 'active text-dark' : 'text-muted' ?>" href="?tab=prodi">Program studi</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab === 'jadwal' ? 'active text-dark' : 'text-muted' ?>" href="?tab=jadwal">Jadwal dan hari libur</a></li>
</ul>

<div class="card-clean p-4">
    <?php if ($tab === 'jenis_surat'):
        $rowsJs = [];
        $stmtJs = $conn->prepare("
            SELECT js.*, k.nama_kategori
            FROM jenis_surat js
            LEFT JOIN kategori k ON js.id_kategori = k.id_kategori
            ORDER BY js.id_jenis_surat ASC
        ");
        if ($stmtJs) {
            $stmtJs->execute();
            $resJs = $stmtJs->get_result();
            if ($resJs instanceof mysqli_result) {
                while ($r = $resJs->fetch_assoc()) {
                    $rowsJs[] = $r;
                }
            }
            $stmtJs->close();
        }
    ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Kode</th>
                    <th>Nama surat</th>
                    <th>Kategori / Lingkup</th>
                    <th>Estimasi hari</th>
                    <th>Aktif</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php if (empty($rowsJs)): ?>
                    <tr><td colspan="5" class="text-center py-3 text-muted">Belum ada data jenis surat.</td></tr>
                <?php else: foreach ($rowsJs as $r):
                    $lingkup = $r['nama_kategori'] ?? (($r['selesai_di_prodi'] ?? 1) ? 'Tingkat Prodi' : 'Prodi & Fakultas (Sinergi)');
                    $isAktif = (int) ($r['is_active'] ?? 0) === 1;
                ?>
                <tr>
                    <td class="fw-semibold text-muted"><?= htmlspecialchars((string) $r['kode_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars((string) $r['nama_surat'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars((string) $lingkup, ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= (int) $r['estimasi_hari'] ?> hari</td>
                    <td>
                        <form method="POST" class="m-0 d-inline">
                            <input type="hidden" name="id_jenis_surat" value="<?= (int) $r['id_jenis_surat'] ?>">
                            <button type="submit" name="toggle_jenis" class="btn btn-link p-0 text-decoration-none">
                                <?php if ($isAktif): ?>
                                    <span class="badge bg-success px-3 py-2 rounded-pill">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary px-3 py-2 rounded-pill">Nonaktif</span>
                                <?php endif; ?>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <?php elseif ($tab === 'persyaratan'):
        $rowsPd = [];
        $stmtPd = $conn->prepare("SELECT * FROM persyaratan_dokumen ORDER BY id_syarat ASC");
        if ($stmtPd) {
            $stmtPd->execute();
            $resPd = $stmtPd->get_result();
            if ($resPd instanceof mysqli_result) {
                while ($r = $resPd->fetch_assoc()) {
                    $rowsPd[] = $r;
                }
            }
            $stmtPd->close();
        }
    ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0 small">
            <thead class="table-light text-muted">
                <tr>
                    <th>No</th>
                    <th>Nama Syarat Dokumen</th>
                    <th>Format File</th>
                    <th>Maks Ukuran</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rowsPd)): ?>
                    <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada data persyaratan dokumen.</td></tr>
                <?php else: $no = 1; foreach ($rowsPd as $r): ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars((string) $r['nama_syarat'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars(strtoupper((string) ($r['format_file'] ?? 'PDF')), ENT_QUOTES, 'UTF-8') ?></span></td>
                    <td><?= (int) ($r['max_size_mb'] ?? 5) ?> MB</td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>

    <?php elseif ($tab === 'disposisi'):
        $rowsSp = [];
        $stmtSp = $conn->prepare("SELECT * FROM status_pengajuan ORDER BY urutan ASC");
        if ($stmtSp) {
            $stmtSp->execute();
            $resSp = $stmtSp->get_result();
            if ($resSp instanceof mysqli_result) {
                while ($r = $resSp->fetch_assoc()) {
                    $rowsSp[] = $r;
                }
            }
            $stmtSp->close();
        }
    ?>
    <div class="mb-2 text-muted small">Tahapan status alur pemrosesan surat di sistem:</div>
    <table class="table align-middle mb-0 small">
        <thead class="table-light text-muted"><tr><th>Urutan</th><th>Kode Status</th><th>Nama Tahapan</th></tr></thead>
        <tbody>
            <?php if (empty($rowsSp)): ?>
                <tr><td colspan="3" class="text-center py-3 text-muted">Belum ada data status pengajuan.</td></tr>
            <?php else: foreach ($rowsSp as $r): ?>
            <tr>
                <td>Langkah <?= (int) $r['urutan'] ?></td>
                <td class="fw-semibold text-muted"><?= htmlspecialchars((string) $r['kode_status'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="fw-semibold"><?= htmlspecialchars((string) $r['nama_status'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <?php elseif ($tab === 'prodi'):
        $rowsPr = [];
        $stmtPr = $conn->prepare("
            SELECT p.*, j.nama_jenjang
            FROM program_studi p
            LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
            ORDER BY p.id_prodi ASC
        ");
        if ($stmtPr) {
            $stmtPr->execute();
            $resPr = $stmtPr->get_result();
            if ($resPr instanceof mysqli_result) {
                while ($r = $resPr->fetch_assoc()) {
                    $rowsPr[] = $r;
                }
            }
            $stmtPr->close();
        }

        $rowsDs = [];
        $stmtDs = $conn->prepare("
            SELECT d.*, js.nama_jabatan, p.kode_prodi, rj.status_aktif
            FROM dosen d
            LEFT JOIN riwayat_jabatan_dosen rj ON d.nip_dosen = rj.nip_dosen AND rj.status_aktif = 1
            LEFT JOIN jabatan_struktural js ON rj.id_jabatan = js.id_jabatan
            LEFT JOIN program_studi p ON rj.id_prodi = p.id_prodi
            ORDER BY d.nama_dosen ASC
        ");
        if ($stmtDs) {
            $stmtDs->execute();
            $resDs = $stmtDs->get_result();
            if ($resDs instanceof mysqli_result) {
                while ($d = $resDs->fetch_assoc()) {
                    $rowsDs[] = $d;
                }
            }
            $stmtDs->close();
        }
    ?>
    <h6 class="fw-bold mb-2">Daftar Program Studi</h6>
    <table class="table align-middle mb-4 small">
        <thead class="table-light text-muted"><tr><th>Kode</th><th>Jenjang</th><th>Program Studi</th></tr></thead>
        <tbody>
            <?php if (empty($rowsPr)): ?>
                <tr><td colspan="3" class="text-center py-3 text-muted">Belum ada data program studi.</td></tr>
            <?php else: foreach ($rowsPr as $r): ?>
            <tr>
                <td class="fw-bold"><?= htmlspecialchars((string) $r['kode_prodi'], ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) ($r['nama_jenjang'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $r['nama_prodi'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <h6 class="fw-bold mb-2">Daftar Dosen / Ketua Program Studi</h6>
    <table class="table align-middle mb-0 small">
        <thead class="table-light text-muted">
            <tr>
                <th>NIP</th>
                <th>NIDN</th>
                <th>Nama Dosen</th>
                <th>Gelar</th>
                <th>Jabatan &amp; Prodi Aktif</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rowsDs)): ?>
                <tr><td colspan="5" class="text-center py-3 text-muted">Belum ada data dosen.</td></tr>
            <?php else: foreach ($rowsDs as $d):
                $jabInfo = !empty($d['nama_jabatan'])
                    ? $d['nama_jabatan'] . (!empty($d['kode_prodi']) ? ' (' . $d['kode_prodi'] . ')' : '')
                    : (!empty($d['kode_prodi']) ? 'Dosen (' . $d['kode_prodi'] . ')' : '-');
            ?>
            <tr>
                <td class="fw-semibold text-muted"><?= htmlspecialchars((string) $d['nip_dosen'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-muted"><?= htmlspecialchars((string) $d['nidn'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="fw-semibold"><?= htmlspecialchars((string) $d['nama_dosen'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="text-muted"><?= htmlspecialchars((string) ($d['gelar'] ?? '-'), ENT_QUOTES, 'UTF-8') ?></td>
                <td><?= htmlspecialchars((string) $jabInfo, ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
            <?php endforeach; endif; ?>
        </tbody>
    </table>

    <?php elseif ($tab === 'jadwal'):
        if (table_exists_master($conn, 'hari_libur')) {
            $rowsHl = [];
            $stmtHl = $conn->prepare("SELECT * FROM hari_libur ORDER BY tanggal ASC");
            if ($stmtHl) {
                $stmtHl->execute();
                $resHl = $stmtHl->get_result();
                if ($resHl instanceof mysqli_result) {
                    while ($r = $resHl->fetch_assoc()) {
                        $rowsHl[] = $r;
                    }
                }
                $stmtHl->close();
            }

            if (!empty($rowsHl)) {
                $cols = array_keys($rowsHl[0]);
                echo '<table class="table align-middle mb-0 small"><thead class="table-light text-muted"><tr>';
                foreach ($cols as $col) {
                    echo '<th>' . htmlspecialchars(ucwords(str_replace('_', ' ', (string) $col)), ENT_QUOTES, 'UTF-8') . '</th>';
                }
                echo '</tr></thead><tbody>';
                foreach ($rowsHl as $r) {
                    echo '<tr>';
                    foreach ($r as $val) {
                        echo '<td>' . htmlspecialchars((string) $val, ENT_QUOTES, 'UTF-8') . '</td>';
                    }
                    echo '</tr>';
                }
                echo '</tbody></table>';
            } else {
                echo '<div class="text-muted small text-center py-3">Belum ada data jadwal hari libur.</div>';
            }
        } else {
            echo '<div class="text-muted small text-center py-3">Jam operasional layanan: Senin - Jumat, 08.00 - 16.00 WIB.</div>';
        }
    endif; ?>
</div>

<!-- MODAL 1: TAMBAH JENIS SURAT -->
<div class="modal fade" id="modalTambahJenis" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Jenis Surat Baru</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body small">
                <div class="mb-2">
                    <label class="form-label fw-semibold">Kode Surat</label>
                    <input type="text" name="kode_surat" class="form-control form-control-sm" placeholder="Contoh: SK-AK" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nama Surat</label>
                    <input type="text" name="nama_surat" class="form-control form-control-sm" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Kategori</label>
                    <select name="id_kategori" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Kategori --</option>
                        <?php foreach ($daftarKategori as $kat): ?>
                            <option value="<?= (int) $kat['id_kategori'] ?>"><?= htmlspecialchars((string) $kat['nama_kategori'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Estimasi Hari Kerja</label>
                    <input type="number" name="estimasi_hari" class="form-control form-control-sm" value="3" min="1" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Format Nomor Surat</label>
                    <input type="text" name="format_nomor" class="form-control form-control-sm" placeholder="{nomor}/FT-UNIV/{kode_prodi}/KODE/{bulan_romawi}/{tahun}">
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="selesai_di_prodi" id="chkProdi" checked>
                    <label class="form-check-label" for="chkProdi">Selesai di tingkat Prodi (tidak perlu disposisi Fakultas)</label>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_jenis" class="btn btn-teal btn-sm">Simpan</button></div>
        </form>
    </div>
</div>

<!-- MODAL 2: TAMBAH PERSYARATAN DOKUMEN -->
<div class="modal fade" id="modalTambahSyarat" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Persyaratan Dokumen</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body small">
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nama Syarat Dokumen</label>
                    <input type="text" name="nama_syarat" class="form-control form-control-sm" placeholder="Contoh: Transkrip Nilai Sementara" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Format File yang Diizinkan</label>
                    <select name="format_file" class="form-select form-select-sm" required>
                        <option value="pdf">PDF (.pdf)</option>
                        <option value="pdf, jpg, png">PDF / Gambar (.pdf, .jpg, .png)</option>
                        <option value="pdf, docx">Word / PDF (.pdf, .docx)</option>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Maksimal Ukuran File (MB)</label>
                    <input type="number" name="max_size_mb" class="form-control form-control-sm" value="5" min="1" max="20" required>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_syarat" class="btn btn-teal btn-sm">Simpan Persyaratan</button></div>
        </form>
    </div>
</div>

<!-- MODAL 3: TAMBAH DOSEN -->
<div class="modal fade" id="modalTambahDosen" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header"><h6 class="modal-title fw-bold">Tambah Dosen Baru</h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body small">
                <div class="mb-2">
                    <label class="form-label fw-semibold">NIP Dosen (harus sama dengan username di akun users)</label>
                    <input type="text" name="nip_dosen" class="form-control form-control-sm" placeholder="Contoh: 198504122010121004" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">NIDN</label>
                    <input type="text" name="nidn" class="form-control form-control-sm" placeholder="Contoh: 0412048501" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nama Dosen</label>
                    <input type="text" name="nama_dosen" class="form-control form-control-sm" placeholder="Contoh: Ahmad Fauzi" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Gelar (opsional)</label>
                    <input type="text" name="gelar" class="form-control form-control-sm" placeholder="Contoh: Dr., M.Kom.">
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Program Studi</label>
                    <select name="id_prodi" class="form-select form-select-sm" required>
                        <?php foreach ($daftarProdiModal as $prm):
                            $pid = (int) $prm['id_prodi'];
                            $lblPr = htmlspecialchars((string) $prm['kode_prodi'], ENT_QUOTES, 'UTF-8') . ' - ' . htmlspecialchars((string) $prm['nama_prodi'], ENT_QUOTES, 'UTF-8');
                        ?>
                            <option value="<?= $pid ?>" <?= $defaultProdiDosen === $pid ? 'selected' : '' ?>><?= $lblPr ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if (!empty($daftarJabatanModal)): ?>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Jabatan Struktural</label>
                    <select name="id_jabatan" class="form-select form-select-sm">
                        <?php foreach ($daftarJabatanModal as $jbm):
                            $jid = (int) $jbm['id_jabatan'];
                        ?>
                            <option value="<?= $jid ?>" <?= $jid === 1 ? 'selected' : '' ?>><?= htmlspecialchars((string) $jbm['nama_jabatan'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_dosen" class="btn btn-teal btn-sm">Simpan Dosen</button></div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</main></div>
</body></html>