<?php
require_once '../includes/auth_admin.php';

$tab = $_GET['tab'] ?? 'jenis_surat';
if (!in_array($tab, ['jenis_surat', 'persyaratan', 'disposisi', 'prodi', 'jadwal'], true)) {
    $tab = 'jenis_surat';
}

$errorMsg = '';

function table_exists_master(mysqli $conn, string $table): bool
{
    $stmt = $conn->prepare("SHOW TABLES LIKE ?");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param("s", $table);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = $res instanceof mysqli_result && $res->num_rows > 0;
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

// 3. Tambah Dosen Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_dosen'])) {
    $nipDosen  = trim($_POST['nip_dosen'] ?? '');
    $nidn      = trim($_POST['nidn'] ?? '');
    $namaDosen = trim($_POST['nama_dosen'] ?? '');
    $gelar     = trim($_POST['gelar'] ?? '');

    if ($nipDosen === '' || $nidn === '' || $namaDosen === '') {
        $errorMsg = "NIP dosen, NIDN, dan nama dosen wajib diisi.";
    } else {
        $gelarVal = $gelar !== '' ? $gelar : null;
        $stmt = $conn->prepare(
            "INSERT INTO dosen (nip_dosen, nidn, nama_dosen, gelar) VALUES (?, ?, ?, ?)"
        );
        if ($stmt) {
            $stmt->bind_param("ssss", $nipDosen, $nidn, $namaDosen, $gelarVal);
            if ($stmt->execute()) {
                $stmt->close();
                header("Location: data_master.php?tab=prodi&ok=1");
                exit;
            }
            error_log("Gagal insert dosen: " . $stmt->error);
            $errorMsg = "Gagal menyimpan data dosen. Pastikan NIP atau NIDN belum terdaftar.";
            $stmt->close();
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
    if ($resKat) {
        while ($rk = $resKat->fetch_assoc()) {
            $daftarKategori[] = $rk;
        }
    }
    $stmtKat->close();
}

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
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg) ?></div>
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
            if ($resJs) {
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
                    <td class="fw-semibold text-muted"><?= htmlspecialchars($r['kode_surat']) ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($r['nama_surat']) ?></td>
                    <td><?= htmlspecialchars($lingkup) ?></td>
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
            if ($resPd) {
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
                    <td class="fw-semibold"><?= htmlspecialchars($r['nama_syarat']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= htmlspecialchars(strtoupper((string) ($r['format_file'] ?? 'PDF'))) ?></span></td>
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
            if ($resSp) {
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
                <td class="fw-semibold text-muted"><?= htmlspecialchars($r['kode_status']) ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($r['nama_status']) ?></td>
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
            if ($resPr) {
                while ($r = $resPr->fetch_assoc()) {
                    $rowsPr[] = $r;
                }
            }
            $stmtPr->close();
        }

        $rowsDs = [];
        $stmtDs = $conn->prepare("SELECT * FROM dosen ORDER BY nama_dosen ASC");
        if ($stmtDs) {
            $stmtDs->execute();
            $resDs = $stmtDs->get_result();
            if ($resDs) {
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
                <td class="fw-bold"><?= htmlspecialchars($r['kode_prodi']) ?></td>
                <td><?= htmlspecialchars($r['nama_jenjang'] ?? '-') ?></td>
                <td><?= htmlspecialchars($r['nama_prodi']) ?></td>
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
            </tr>
        </thead>
        <tbody>
            <?php if (empty($rowsDs)): ?>
                <tr><td colspan="4" class="text-center py-3 text-muted">Belum ada data dosen.</td></tr>
            <?php else: foreach ($rowsDs as $d): ?>
            <tr>
                <td class="fw-semibold text-muted"><?= htmlspecialchars($d['nip_dosen']) ?></td>
                <td class="text-muted"><?= htmlspecialchars($d['nidn']) ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($d['nama_dosen']) ?></td>
                <td class="text-muted"><?= htmlspecialchars($d['gelar'] ?? '-') ?></td>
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
                if ($resHl) {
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
                    echo '<th>' . htmlspecialchars(ucwords(str_replace('_', ' ', (string) $col))) . '</th>';
                }
                echo '</tr></thead><tbody>';
                foreach ($rowsHl as $r) {
                    echo '<tr>';
                    foreach ($r as $val) {
                        echo '<td>' . htmlspecialchars((string) $val) . '</td>';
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
                            <option value="<?= (int) $kat['id_kategori'] ?>"><?= htmlspecialchars($kat['nama_kategori']) ?></option>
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
                    <label class="form-label fw-semibold">NIP Dosen</label>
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
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_dosen" class="btn btn-teal btn-sm">Simpan Dosen</button></div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</main></div>
</body></html>