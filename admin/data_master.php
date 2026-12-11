<?php
require_once '../includes/auth_admin.php';

$tab = $_GET['tab'] ?? 'jenis_surat';

// Helper cek keberadaan tabel & daftar kolomnya
function table_exists($conn, $table) {
    $res = mysqli_query($conn, "SHOW TABLES LIKE '$table'");
    return $res && mysqli_num_rows($res) > 0;
}

function get_columns($conn, $table) {
    $cols = [];
    $qc = mysqli_query($conn, "SHOW COLUMNS FROM `$table`");
    if ($qc) {
        while ($c = mysqli_fetch_assoc($qc)) {
            $cols[] = $c['Field'];
        }
    }
    return $cols;
}

// Toggle aktif/nonaktif jenis surat
if (isset($_GET['toggle_jenis'])) {
    $id_j = (int)$_GET['toggle_jenis'];
    mysqli_query($conn, "UPDATE jenis_surat SET is_active = IF(is_active=1, 0, 1) WHERE id_jenis_surat = $id_j");
    header("Location: data_master.php?tab=jenis_surat");
    exit;
}

// 1. Tambah Jenis Surat Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_jenis'])) {
    $kode       = mysqli_real_escape_string($conn, strtoupper(trim($_POST['kode_surat'])));
    $nama       = mysqli_real_escape_string($conn, trim($_POST['nama_surat']));
    $est        = (int)$_POST['estimasi_hari'];
    $prodi_only = isset($_POST['selesai_di_prodi']) ? 1 : 0;

    $cols   = get_columns($conn, 'jenis_surat');
    $fields = ['kode_surat', 'nama_surat', 'estimasi_hari', 'selesai_di_prodi', 'is_active'];
    $values = ["'$kode'", "'$nama'", $est, $prodi_only, 1];

    if (in_array('id_kategori', $cols) && !empty($_POST['id_kategori'])) {
        $fields[] = 'id_kategori';
        $values[] = (int)$_POST['id_kategori'];
    } elseif (in_array('kategori', $cols) && !empty($_POST['kategori'])) {
        $fields[] = 'kategori';
        $values[] = "'" . mysqli_real_escape_string($conn, $_POST['kategori']) . "'";
    }

    mysqli_query($conn, "INSERT INTO jenis_surat (" . implode(',', $fields) . ") VALUES (" . implode(',', $values) . ")");
    header("Location: data_master.php?tab=jenis_surat&ok=1");
    exit;
}

// 2. Tambah Persyaratan Dokumen Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_syarat'])) {
    $nama_syarat = mysqli_real_escape_string($conn, trim($_POST['nama_syarat']));
    $format_file = mysqli_real_escape_string($conn, strtolower(trim($_POST['format_file'])));
    $max_size    = (int)$_POST['max_size_mb'];

    $cols   = get_columns($conn, 'persyaratan_dokumen');
    $fields = ['nama_syarat'];
    $values = ["'$nama_syarat'"];

    if (in_array('format_file', $cols)) {
        $fields[] = 'format_file';
        $values[] = "'$format_file'";
    }
    if (in_array('max_size_mb', $cols)) {
        $fields[] = 'max_size_mb';
        $values[] = $max_size;
    }

    mysqli_query($conn, "INSERT INTO persyaratan_dokumen (" . implode(',', $fields) . ") VALUES (" . implode(',', $values) . ")");
    header("Location: data_master.php?tab=persyaratan&ok=1");
    exit;
}

// 3. Tambah Dosen Baru
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_dosen'])) {
    $nip_dosen  = mysqli_real_escape_string($conn, trim($_POST['nip']));
    $nama_dosen = mysqli_real_escape_string($conn, trim($_POST['nama_dosen']));
    $email      = mysqli_real_escape_string($conn, trim($_POST['email'] ?? ''));
    $no_hp      = mysqli_real_escape_string($conn, trim($_POST['no_hp'] ?? ''));
    $id_prodi   = (int)($_POST['id_prodi'] ?? 0);

    $cols   = get_columns($conn, 'dosen');
    $fields = ['nip', 'nama_dosen'];
    $values = ["'$nip_dosen'", "'$nama_dosen'"];

    if (in_array('email', $cols) && $email !== '') {
        $fields[] = 'email';
        $values[] = "'$email'";
    }
    if (in_array('no_hp', $cols) && $no_hp !== '') {
        $fields[] = 'no_hp';
        $values[] = "'$no_hp'";
    }
    if (in_array('id_prodi', $cols) && $id_prodi > 0) {
        $fields[] = 'id_prodi';
        $values[] = $id_prodi;
    }

    mysqli_query($conn, "INSERT INTO dosen (" . implode(',', $fields) . ") VALUES (" . implode(',', $values) . ")");
    header("Location: data_master.php?tab=prodi&ok=1");
    exit;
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

<?php if (isset($_GET['ok'])): ?>
    <div class="alert alert-success py-2 small">Data master baru berhasil ditambahkan ke database.</div>
<?php endif; ?>

<ul class="nav nav-tabs mb-4 small fw-semibold">
    <li class="nav-item"><a class="nav-link <?= $tab=='jenis_surat' ? 'active text-dark' : 'text-muted' ?>" href="?tab=jenis_surat">Jenis surat</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab=='persyaratan' ? 'active text-dark' : 'text-muted' ?>" href="?tab=persyaratan">Persyaratan dokumen</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab=='disposisi' ? 'active text-dark' : 'text-muted' ?>" href="?tab=disposisi">Alur disposisi</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab=='prodi' ? 'active text-dark' : 'text-muted' ?>" href="?tab=prodi">Program studi</a></li>
    <li class="nav-item"><a class="nav-link <?= $tab=='jadwal' ? 'active text-dark' : 'text-muted' ?>" href="?tab=jadwal">Jadwal dan hari libur</a></li>
</ul>

<div class="card-clean p-4">
    <?php if ($tab === 'jenis_surat'):
        $has_kat_tbl = table_exists($conn, 'kategori_surat');
        if ($has_kat_tbl) {
            $q_js = mysqli_query($conn, "SELECT js.*, ks.nama_kategori FROM jenis_surat js LEFT JOIN kategori_surat ks ON js.id_kategori = ks.id_kategori ORDER BY js.id_jenis_surat ASC");
        } else {
            $q_js = mysqli_query($conn, "SELECT * FROM jenis_surat ORDER BY id_jenis_surat ASC");
        }
    ?>
    <div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead class="table-light small text-muted">
                <tr>
                    <th>Kode</th>
                    <th>Nama surat</th>
                    <th>Lingkup Proses</th>
                    <th>Estimasi hari</th>
                    <th>Aktif</th>
                </tr>
            </thead>
            <tbody class="small">
                <?php while ($r = mysqli_fetch_assoc($q_js)): 
                    $lingkup = $r['nama_kategori'] ?? ($r['kategori'] ?? (($r['selesai_di_prodi'] ?? 1) ? 'Tingkat Prodi' : 'Prodi & Fakultas (Sinergi)'));
                ?>
                <tr>
                    <td class="fw-semibold text-muted"><?= htmlspecialchars($r['kode_surat']) ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($r['nama_surat']) ?></td>
                    <td><?= htmlspecialchars($lingkup) ?></td>
                    <td><?= (int)$r['estimasi_hari'] ?> hari</td>
                    <td>
                        <a href="?toggle_jenis=<?= $r['id_jenis_surat'] ?>" class="text-decoration-none">
                            <?php if ($r['is_active']): ?>
                                <span class="badge bg-success px-3 py-2 rounded-pill">Aktif</span>
                            <?php else: ?>
                                <span class="badge bg-secondary px-3 py-2 rounded-pill">Nonaktif</span>
                            <?php endif; ?>
                        </a>
                    </td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <?php elseif ($tab === 'persyaratan'):
        $q_pd = mysqli_query($conn, "SELECT * FROM persyaratan_dokumen ORDER BY id_syarat ASC");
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
                <?php $no = 1; while ($r = mysqli_fetch_assoc($q_pd)): ?>
                <tr>
                    <td class="text-muted"><?= $no++ ?></td>
                    <td class="fw-semibold"><?= htmlspecialchars($r['nama_syarat']) ?></td>
                    <td><span class="badge bg-light text-dark border"><?= strtoupper($r['format_file'] ?? 'PDF') ?></span></td>
                    <td><?= (int)($r['max_size_mb'] ?? 5) ?> MB</td>
                </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>

    <?php elseif ($tab === 'disposisi'):
        $q_sp = mysqli_query($conn, "SELECT * FROM status_pengajuan ORDER BY urutan ASC");
    ?>
    <div class="mb-2 text-muted small">Tahapan status alur pemrosesan surat di sistem:</div>
    <table class="table align-middle mb-0 small">
        <thead class="table-light text-muted"><tr><th>Urutan</th><th>Kode Status</th><th>Nama Tahapan</th></tr></thead>
        <tbody>
            <?php while ($r = mysqli_fetch_assoc($q_sp)): ?>
            <tr>
                <td>Langkah <?= (int)$r['urutan'] ?></td>
                <td class="fw-semibold text-muted"><?= htmlspecialchars($r['kode_status']) ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($r['nama_status']) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <?php elseif ($tab === 'prodi'):
        $q_pr = mysqli_query($conn, "
            SELECT p.*, j.nama_jenjang
            FROM program_studi p 
            LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
            ORDER BY p.id_prodi ASC
        ");
        $q_ds = mysqli_query($conn, "SELECT * FROM dosen ORDER BY nama_dosen ASC");
        $dosen_cols = get_columns($conn, 'dosen');
    ?>
    <h6 class="fw-bold mb-2">Daftar Program Studi</h6>
    <table class="table align-middle mb-4 small">
        <thead class="table-light text-muted"><tr><th>Kode</th><th>Jenjang</th><th>Program Studi</th></tr></thead>
        <tbody>
            <?php while ($r = mysqli_fetch_assoc($q_pr)): ?>
            <tr>
                <td class="fw-bold"><?= htmlspecialchars($r['kode_prodi']) ?></td>
                <td><?= htmlspecialchars($r['nama_jenjang'] ?? '-') ?></td>
                <td><?= htmlspecialchars($r['nama_prodi']) ?></td>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <h6 class="fw-bold mb-2">Daftar Dosen / Ketua Program Studi</h6>
    <table class="table align-middle mb-0 small">
        <thead class="table-light text-muted">
            <tr>
                <th>NIP</th>
                <th>Nama Dosen</th>
                <?php if (in_array('email', $dosen_cols)): ?><th>Email</th><?php endif; ?>
                <?php if (in_array('no_hp', $dosen_cols)): ?><th>No. HP</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
            <?php while ($d = mysqli_fetch_assoc($q_ds)): ?>
            <tr>
                <td class="fw-semibold text-muted"><?= htmlspecialchars($d['nip']) ?></td>
                <td class="fw-semibold"><?= htmlspecialchars($d['nama_dosen']) ?></td>
                <?php if (in_array('email', $dosen_cols)): ?><td class="text-muted"><?= htmlspecialchars($d['email'] ?? '-') ?></td><?php endif; ?>
                <?php if (in_array('no_hp', $dosen_cols)): ?><td class="text-muted"><?= htmlspecialchars($d['no_hp'] ?? '-') ?></td><?php endif; ?>
            </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <?php elseif ($tab === 'jadwal'):
        if (table_exists($conn, 'hari_libur')) {
            $q_hl = mysqli_query($conn, "SELECT * FROM hari_libur");
            if (mysqli_num_rows($q_hl) > 0) {
                $first = mysqli_fetch_assoc($q_hl);
                mysqli_data_seek($q_hl, 0);
                echo '<table class="table align-middle mb-0 small"><thead class="table-light text-muted"><tr>';
                foreach (array_keys($first) as $col) {
                    echo '<th>' . htmlspecialchars(ucwords(str_replace('_', ' ', $col))) . '</th>';
                }
                echo '</tr></thead><tbody>';
                while ($r = mysqli_fetch_assoc($q_hl)) {
                    echo '<tr>';
                    foreach ($r as $val) {
                        echo '<td>' . htmlspecialchars((string)$val) . '</td>';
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
                    <label class="form-label fw-semibold">Estimasi Hari Kerja</label>
                    <input type="number" name="estimasi_hari" class="form-control form-control-sm" value="3" min="1" required>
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
                        <option value="pdf,jpg,png">PDF / Gambar (.pdf, .jpg, .png)</option>
                        <option value="docx,pdf">Word / PDF (.docx, .pdf)</option>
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
                    <label class="form-label fw-semibold">NIP</label>
                    <input type="text" name="nip" class="form-control form-control-sm" placeholder="Contoh: 198504122010121004" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nama Dosen (beserta gelar)</label>
                    <input type="text" name="nama_dosen" class="form-control form-control-sm" placeholder="Contoh: Dr. Ahmad Fauzi, M.Kom." required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Email (opsional)</label>
                    <input type="email" name="email" class="form-control form-control-sm" placeholder="dosen@upi.edu">
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">No. HP (opsional)</label>
                    <input type="text" name="no_hp" class="form-control form-control-sm" placeholder="0812xxxxxxxx">
                </div>
            </div>
            <div class="modal-footer"><button type="submit" name="tambah_dosen" class="btn btn-teal btn-sm">Simpan Dosen</button></div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</div></body></html>