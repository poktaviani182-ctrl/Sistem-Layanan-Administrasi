<?php
require_once '../includes/auth_admin.php';

$idUserAdmin = (int) ($id_user ?? ($_SESSION['id_user'] ?? 0));
$nipStaf     = (string) ($nip ?? ($_SESSION['username'] ?? ''));

$errorMsg = '';

$daftarProdi = [];
$stmtListProdi = $conn->prepare("
    SELECT p.id_prodi, p.kode_prodi, p.nama_prodi, j.kode_jenjang
    FROM program_studi p
    LEFT JOIN jenjang_studi j ON p.id_jenjang = j.id_jenjang
    ORDER BY p.id_prodi ASC
");
if ($stmtListProdi) {
    $stmtListProdi->execute();
    $resListProdi = $stmtListProdi->get_result();
    if ($resListProdi instanceof mysqli_result) {
        while ($rp = $resListProdi->fetch_assoc()) {
            $daftarProdi[] = $rp;
        }
    }
    $stmtListProdi->close();
}

$selectedProdiFilter = 'all';
$idProdiFilter       = null;
$labelScopeProdi     = 'Semua Program Studi';

$rawProdiParam = $_GET['id_prodi'] ?? 'all';
if ($rawProdiParam !== 'all' && $rawProdiParam !== '' && ctype_digit((string) $rawProdiParam)) {
    $candidateProdi = (int) $rawProdiParam;
    foreach ($daftarProdi as $dp) {
        if ((int) $dp['id_prodi'] === $candidateProdi) {
            $idProdiFilter       = $candidateProdi;
            $selectedProdiFilter = (string) $candidateProdi;
            $labelScopeProdi     = 'Prodi ' . $dp['kode_prodi'] . ' - ' . $dp['nama_prodi'];
            break;
        }
    }
}

$redirectBase = "id_prodi=" . urlencode($selectedProdiFilter);

if (!function_exists('penerbitan_bulan_romawi')) {
    function penerbitan_bulan_romawi(?string $tanggal = null): string
    {
        $ts = ($tanggal !== null && trim($tanggal) !== '' && strtotime($tanggal) !== false)
            ? strtotime($tanggal)
            : time();
        $bln = (int) date('n', $ts);
        $map = [
            1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV',
            5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII',
            9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII',
        ];
        return $map[$bln] ?? 'XII';
    }
}

if (!function_exists('penerbitan_default_nomor_surat')) {
    function penerbitan_default_nomor_surat(int $idPengajuan, string $kodeProdi, string $kodeSurat, ?string $tanggalAcuan = null): string
    {
        $ts = ($tanggalAcuan !== null && trim($tanggalAcuan) !== '' && strtotime($tanggalAcuan) !== false)
            ? strtotime($tanggalAcuan)
            : time();
        $urut = str_pad((string) max(1, $idPengajuan + 400), 4, '0', STR_PAD_LEFT);
        $prodiClean = strtoupper(trim($kodeProdi)) !== '' ? strtoupper(trim($kodeProdi)) : 'PRODI';
        $suratClean = strtoupper(trim($kodeSurat)) !== '' ? strtoupper(trim($kodeSurat)) : 'SRT';
        $romawi = penerbitan_bulan_romawi($tanggalAcuan);
        $tahun  = date('Y', $ts);

        return "{$urut}/FT-UNIV/{$prodiClean}/{$suratClean}/{$romawi}/{$tahun}";
    }
}

if (!function_exists('penerbitan_default_agenda')) {
    function penerbitan_default_agenda(int $idPengajuan, ?string $tanggalAcuan = null): string
    {
        $ts = ($tanggalAcuan !== null && trim($tanggalAcuan) !== '' && strtotime($tanggalAcuan) !== false)
            ? strtotime($tanggalAcuan)
            : time();
        $tahun = date('Y', $ts);
        $kode  = 88400 + max(1, $idPengajuan);
        return "SNG-{$tahun}-{$kode}";
    }
}

if (!function_exists('penerbitan_nomor_dipakai_lain')) {
    function penerbitan_nomor_dipakai_lain(mysqli $conn, string $kolom, string $nilai, int $idPengajuanSendiri): bool
    {
        if (!in_array($kolom, ['nomor_agenda_sinergi', 'nomor_surat_resmi'], true) || trim($nilai) === '') {
            return false;
        }
        $sql = "SELECT 1 FROM pencatatan_sinergi WHERE {$kolom} = ? AND id_pengajuan <> ? LIMIT 1";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("si", $nilai, $idPengajuanSendiri);
        $stmt->execute();
        $res = $stmt->get_result();
        $used = ($res instanceof mysqli_result) && $res->num_rows > 0;
        $stmt->close();
        return $used;
    }
}

if (!function_exists('penerbitan_unik_otomatis')) {
    function penerbitan_unik_otomatis(mysqli $conn, string $kolom, string $kandidat, int $idPengajuanSendiri): string
    {
        if (!penerbitan_nomor_dipakai_lain($conn, $kolom, $kandidat, $idPengajuanSendiri)) {
            return $kandidat;
        }
        for ($i = 2; $i <= 50; $i++) {
            $alternatif = "{$kandidat}-{$i}";
            if (!penerbitan_nomor_dipakai_lain($conn, $kolom, $alternatif, $idPengajuanSendiri)) {
                return $alternatif;
            }
        }
        return $kandidat . '-' . $idPengajuanSendiri;
    }
}

if (!function_exists('penerbitan_punya_final_ttd')) {
    function penerbitan_punya_final_ttd(mysqli $conn, int $idPengajuan): bool
    {
        $stmt = $conn->prepare("
            SELECT 1
            FROM dokumen_hasil_surat
            WHERE id_pengajuan = ? AND jenis_file = 'Final_TTD'
            LIMIT 1
        ");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param("i", $idPengajuan);
        $stmt->execute();
        $res = $stmt->get_result();
        $ada = ($res instanceof mysqli_result) && $res->num_rows > 0;
        $stmt->close();
        return $ada;
    }
}

if (!function_exists('resolve_waktu_ttd_kaprodi')) {
    function resolve_waktu_ttd_kaprodi(
        mysqli $conn,
        int $idPengajuan,
        ?string $waktuTersimpan,
        int $idStatusTerkini,
        string $statusSinergi
    ): ?string {
        if (!empty($waktuTersimpan)) {
            return (string) $waktuTersimpan;
        }

        $stmt = $conn->prepare("
            SELECT rsp.waktu_perubahan
            FROM riwayat_status_pengajuan rsp
            JOIN user_roles ur ON rsp.id_user_aktor = ur.id_user
            WHERE rsp.id_pengajuan = ?
              AND ur.id_role = 3
              AND rsp.id_status IN (5, 6, 7)
            ORDER BY rsp.waktu_perubahan DESC, rsp.id_riwayat_status DESC
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("i", $idPengajuan);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res instanceof mysqli_result && ($row = $res->fetch_assoc()) && !empty($row['waktu_perubahan'])) {
                $stmt->close();
                return (string) $row['waktu_perubahan'];
            }
            $stmt->close();
        }

        if (in_array($idStatusTerkini, [6, 7], true) || $statusSinergi === 'Ditandatangani') {
            return date('Y-m-d H:i:s');
        }

        return null;
    }
}

if (!function_exists('resolve_id_riwayat_jabatan_kaprodi')) {
    function resolve_id_riwayat_jabatan_kaprodi(mysqli $conn, int $idProdi): int
    {
        if ($idProdi > 0) {
            $stmt = $conn->prepare("
                SELECT id_riwayat_jabatan
                FROM riwayat_jabatan_dosen
                WHERE id_prodi = ? AND id_jabatan = 1 AND status_aktif = 1
                ORDER BY id_riwayat_jabatan DESC
                LIMIT 1
            ");
            if ($stmt) {
                $stmt->bind_param("i", $idProdi);
                $stmt->execute();
                $res = $stmt->get_result();
                if ($res instanceof mysqli_result && ($row = $res->fetch_assoc())) {
                    $val = (int) ($row['id_riwayat_jabatan'] ?? 0);
                    $stmt->close();
                    if ($val > 0) {
                        return $val;
                    }
                } else {
                    $stmt->close();
                }
            }
        }

        $resFallback = $conn->query("SELECT id_riwayat_jabatan FROM riwayat_jabatan_dosen WHERE id_jabatan = 1 ORDER BY id_riwayat_jabatan ASC LIMIT 1");
        if ($resFallback instanceof mysqli_result && ($rowFb = $resFallback->fetch_assoc())) {
            return max(1, (int) ($rowFb['id_riwayat_jabatan'] ?? 1));
        }

        return 1;
    }
}

// 1. Proses Unggah Draf / Surat Final ke tabel `dokumen_hasil_surat`
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_unggah_hasil'])) {
    $id_p = (int) ($_POST['id_pengajuan'] ?? 0);
    $jenis_file = (($_POST['jenis_file'] ?? '') === 'Draf') ? 'Draf' : 'Final_TTD';

    if ($id_p <= 0) {
        $errorMsg = "ID pengajuan tidak valid.";
    } elseif ($idUserAdmin <= 0) {
        $errorMsg = "Sesi pengguna admin tidak valid.";
    } elseif (!isset($_FILES['file_hasil']) || !is_array($_FILES['file_hasil']) || (int) ($_FILES['file_hasil']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        $errorMsg = "Silakan pilih berkas PDF/dokumen yang akan diunggah.";
    } else {
        $tmpName = (string) $_FILES['file_hasil']['tmp_name'];
        $origName = basename((string) $_FILES['file_hasil']['name']);
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['pdf', 'doc', 'docx'];

        $maxBytes = 10 * 1024 * 1024;
        $fileSize = (int) ($_FILES['file_hasil']['size'] ?? 0);

        $allowedMime = [
            'pdf'  => ['application/pdf'],
            'doc'  => ['application/msword'],
            'docx' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
            ],
        ];

        $detectedMime = '';
        if (class_exists('finfo') && is_file($tmpName)) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $detectedMime = (string) ($finfo->file($tmpName) ?: '');
        }

        if (!in_array($ext, $allowedExt, true)) {
            $errorMsg = "Format berkas harus PDF, DOC, atau DOCX.";
        } elseif ($fileSize <= 0 || $fileSize > $maxBytes) {
            $errorMsg = "Ukuran berkas tidak valid atau melebihi batas maksimal 10 MB.";
        } elseif ($detectedMime !== '' && !in_array($detectedMime, $allowedMime[$ext], true)) {
            $errorMsg = "Isi berkas tidak sesuai dengan format ekstensi yang dipilih.";
        } else {
            $nextVersi = 1;
            $stmtVer = $conn->prepare("SELECT COALESCE(MAX(versi), 0) + 1 AS next_versi FROM dokumen_hasil_surat WHERE id_pengajuan = ? AND jenis_file = ?");
            if ($stmtVer) {
                $stmtVer->bind_param("is", $id_p, $jenis_file);
                $stmtVer->execute();
                $resVer = $stmtVer->get_result();
                if ($resVer instanceof mysqli_result && ($rowVer = $resVer->fetch_assoc())) {
                    $nextVersi = max(1, (int) ($rowVer['next_versi'] ?? 1));
                }
                $stmtVer->close();
            }

            $uploadDirRel = 'uploads/hasil';
            $uploadDirAbs = __DIR__ . '/../' . $uploadDirRel;
            if (!is_dir($uploadDirAbs)) {
                @mkdir($uploadDirAbs, 0775, true);
            }

            $safeName = 'surat_' . $id_p . '_' . strtolower($jenis_file) . '_v' . $nextVersi . '_' . time() . '.' . $ext;
            $targetAbs = $uploadDirAbs . '/' . $safeName;
            $targetRel = $uploadDirRel . '/' . $safeName;

            if (!move_uploaded_file($tmpName, $targetAbs)) {
                $errorMsg = "Gagal menyimpan berkas ke folder unggahan.";
            } else {
                $stmtInsFile = $conn->prepare("
                    INSERT INTO dokumen_hasil_surat (id_pengajuan, id_user_aktor, jenis_file, versi, file_path, uploaded_at)
                    VALUES (?, ?, ?, ?, ?, NOW())
                ");
                if ($stmtInsFile) {
                    $stmtInsFile->bind_param("iisis", $id_p, $idUserAdmin, $jenis_file, $nextVersi, $targetRel);
                    if ($stmtInsFile->execute()) {
                        $stmtInsFile->close();
                        header("Location: penerbitan_surat.php?" . $redirectBase . "&id=" . $id_p . "&msg=unggah");
                        exit;
                    }
                    error_log("Gagal insert dokumen_hasil_surat: " . $stmtInsFile->error);
                    $errorMsg = "Gagal mencatat berkas hasil surat ke database.";
                    $stmtInsFile->close();
                } else {
                    $errorMsg = "Gagal menyiapkan penyimpanan berkas hasil surat.";
                }
            }
        }
    }
}

// 2. Proses Pemberesan Akhir oleh Admin setelah berkas diperiksa & dikonfirmasi lewat pop-up
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['aksi_tandai_selesai'])) {
    $id_p = (int) ($_POST['id_pengajuan'] ?? 0);
    $sudahDiperiksa = !empty($_POST['berkas_sudah_dibuka']);
    $bolehSynergiInput = (string) ($_POST['boleh_synergi'] ?? '');

    if ($id_p <= 0) {
        $errorMsg = "Pengajuan tidak valid.";
    } elseif (!$sudahDiperiksa) {
        $errorMsg = "Silakan tekan dan buka berkas hasil & tanda tangan Kaprodi terlebih dahulu sebelum menyelesaikan surat.";
    } elseif (!in_array($bolehSynergiInput, ['ya', 'tidak'], true)) {
        $errorMsg = "Silakan pilih apakah pengajuan ini boleh masuk Synergi atau tidak.";
    } else {
        $stmtDetailPost = $conn->prepare("
            SELECT
                ps.id_pengajuan,
                ps.kode_antrian,
                ps.tanggal_ajuan,
                ps.id_status_terkini,
                m.id_prodi,
                js.nama_surat,
                js.selesai_di_prodi,
                u.id_user AS id_u_mhs,
                sn.waktu_ttd_kaprodi AS waktu_ttd_ada,
                sn.waktu_unggah_sinergi AS waktu_unggah_ada
            FROM pengajuan_surat ps
            JOIN mahasiswa m ON ps.nim = m.nim
            JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
            LEFT JOIN users u ON m.nim = u.username
            LEFT JOIN pencatatan_sinergi sn ON ps.id_pengajuan = sn.id_pengajuan
            WHERE ps.id_pengajuan = ?
            LIMIT 1
        ");
        $rowPost = null;
        if ($stmtDetailPost) {
            $stmtDetailPost->bind_param("i", $id_p);
            $stmtDetailPost->execute();
            $resDetailPost = $stmtDetailPost->get_result();
            $rowPost = ($resDetailPost instanceof mysqli_result) ? $resDetailPost->fetch_assoc() : null;
            $stmtDetailPost->close();
        }

        if (!$rowPost) {
            $errorMsg = "Data pengajuan tidak ditemukan.";
        } else {
            $pakaiSynergi = ($bolehSynergiInput === 'ya');
            $punyaFinalTtd = penerbitan_punya_final_ttd($conn, $id_p);

            if ($pakaiSynergi && !$punyaFinalTtd) {
                $errorMsg = "Pengajuan dipilih Boleh Synergi: berkas bertanda tangan dari Kaprodi (Final_TTD) belum tersedia.";
            } elseif (!$pakaiSynergi && empty($_POST['validasi_beres_admin'])) {
                $errorMsg = "Centang validasi bahwa berkas surat sudah diperiksa dan beres oleh Admin sebelum menyelesaikan surat.";
            } else {
                $noAgendaSinergi = trim((string) ($_POST['nomor_agenda_sinergi'] ?? ''));
                $noSuratResmi = trim((string) ($_POST['nomor_surat_resmi'] ?? ''));
                $statusSinergi = trim((string) ($_POST['status_sinergi'] ?? 'Ditandatangani'));

                if (!in_array($statusSinergi, ['Diunggah', 'Menunggu TTD', 'Ditandatangani'], true)) {
                    $statusSinergi = 'Ditandatangani';
                }

                if ($pakaiSynergi && ($noAgendaSinergi === '' || $noSuratResmi === '')) {
                    $errorMsg = "Nomor agenda Sinergi dan nomor surat resmi wajib diisi jika pengajuan boleh masuk Synergi.";
                } elseif ($pakaiSynergi && penerbitan_nomor_dipakai_lain($conn, 'nomor_agenda_sinergi', $noAgendaSinergi, $id_p)) {
                    $errorMsg = "Nomor agenda Sinergi tersebut sudah digunakan oleh pengajuan lain.";
                } elseif ($pakaiSynergi && penerbitan_nomor_dipakai_lain($conn, 'nomor_surat_resmi', $noSuratResmi, $id_p)) {
                    $errorMsg = "Nomor surat resmi tersebut sudah digunakan oleh pengajuan lain.";
                } else {
                    $idProdiMhs = (int) ($rowPost['id_prodi'] ?? 0);
                    $statusKini = (int) ($rowPost['id_status_terkini'] ?? 0);
                    $id_u_mhs = (int) ($rowPost['id_u_mhs'] ?? 0);
                    $namaSuratMhs = (string) ($rowPost['nama_surat'] ?? 'Surat');
                    $kodeAntrianMhs = (string) ($rowPost['kode_antrian'] ?? '');
                    $waktuTtdKaprodi = resolve_waktu_ttd_kaprodi(
                        $conn,
                        $id_p,
                        $rowPost['waktu_ttd_ada'] ?? null,
                        $statusKini,
                        $statusSinergi
                    );
                    $waktuUnggahSinergi = !empty($rowPost['waktu_unggah_ada'])
                        ? (string) $rowPost['waktu_unggah_ada']
                        : date('Y-m-d H:i:s');
                    $idRiwayatJabatan = resolve_id_riwayat_jabatan_kaprodi($conn, $idProdiMhs);

                    $conn->begin_transaction();
                    try {
                        if ($pakaiSynergi) {
                            $idSinergiAda = 0;
                            $stmtCekSn = $conn->prepare("SELECT id_pencatatan FROM pencatatan_sinergi WHERE id_pengajuan = ? LIMIT 1");
                            if (!$stmtCekSn) {
                                throw new RuntimeException("Prepare cek pencatatan_sinergi gagal: " . $conn->error);
                            }
                            $stmtCekSn->bind_param("i", $id_p);
                            $stmtCekSn->execute();
                            $resCekSn = $stmtCekSn->get_result();
                            if ($resCekSn instanceof mysqli_result && ($rowSn = $resCekSn->fetch_assoc())) {
                                $idSinergiAda = (int) ($rowSn['id_pencatatan'] ?? 0);
                            }
                            $stmtCekSn->close();

                            if ($idSinergiAda > 0) {
                                $stmtSn = $conn->prepare("
                                    UPDATE pencatatan_sinergi
                                    SET nip_staf = ?,
                                        id_riwayat_jabatan = ?,
                                        nomor_agenda_sinergi = ?,
                                        nomor_surat_resmi = ?,
                                        waktu_unggah_sinergi = ?,
                                        waktu_ttd_kaprodi = ?,
                                        status_sinergi = ?
                                    WHERE id_pencatatan = ? AND id_pengajuan = ?
                                ");
                                if (!$stmtSn) {
                                    throw new RuntimeException("Prepare update pencatatan_sinergi gagal: " . $conn->error);
                                }
                                $stmtSn->bind_param(
                                    "sisssssii",
                                    $nipStaf,
                                    $idRiwayatJabatan,
                                    $noAgendaSinergi,
                                    $noSuratResmi,
                                    $waktuUnggahSinergi,
                                    $waktuTtdKaprodi,
                                    $statusSinergi,
                                    $idSinergiAda,
                                    $id_p
                                );
                                $stmtSn->execute();
                                $stmtSn->close();
                            } else {
                                $stmtSn = $conn->prepare("
                                    INSERT INTO pencatatan_sinergi (
                                        id_pengajuan, nip_staf, id_riwayat_jabatan,
                                        nomor_agenda_sinergi, nomor_surat_resmi,
                                        waktu_unggah_sinergi, waktu_ttd_kaprodi, status_sinergi
                                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                                ");
                                if (!$stmtSn) {
                                    throw new RuntimeException("Prepare insert pencatatan_sinergi gagal: " . $conn->error);
                                }
                                $stmtSn->bind_param(
                                    "isisssss",
                                    $id_p,
                                    $nipStaf,
                                    $idRiwayatJabatan,
                                    $noAgendaSinergi,
                                    $noSuratResmi,
                                    $waktuUnggahSinergi,
                                    $waktuTtdKaprodi,
                                    $statusSinergi
                                );
                                $stmtSn->execute();
                                $stmtSn->close();
                            }
                        }

                        $stmtUpd = $conn->prepare("UPDATE pengajuan_surat SET id_status_terkini = 7 WHERE id_pengajuan = ?");
                        if (!$stmtUpd) {
                            throw new RuntimeException("Prepare update status selesai gagal: " . $conn->error);
                        }
                        $stmtUpd->bind_param("i", $id_p);
                        $stmtUpd->execute();
                        $stmtUpd->close();

                        $ketSelesai = $pakaiSynergi
                            ? "Surat divalidasi & diselesaikan oleh Admin melalui Synergi (No. Surat: {$noSuratResmi}, Agenda: {$noAgendaSinergi})"
                            : "Berkas bertanda tangan Kaprodi divalidasi dan diselesaikan oleh Admin (tanpa Synergi)";

                        $stmtRsp = $conn->prepare(
                            "INSERT INTO riwayat_status_pengajuan (id_pengajuan, id_status, id_user_aktor, keterangan, waktu_perubahan)
                             VALUES (?, 7, ?, ?, NOW())"
                        );
                        if (!$stmtRsp) {
                            throw new RuntimeException("Prepare insert riwayat selesai gagal: " . $conn->error);
                        }
                        $stmtRsp->bind_param("iis", $id_p, $idUserAdmin, $ketSelesai);
                        $stmtRsp->execute();
                        $stmtRsp->close();

                        if ($id_u_mhs > 0) {
                            $judulNotif = "Surat telah terbit";
                            $pesanNotif = $pakaiSynergi
                                ? "Pengajuan {$namaSuratMhs} ({$kodeAntrianMhs}) telah selesai diproses Admin (No. Surat: {$noSuratResmi})."
                                : "Pengajuan {$namaSuratMhs} ({$kodeAntrianMhs}) telah divalidasi dan selesai diproses oleh Admin.";
                            $stmtNotif = $conn->prepare(
                                "INSERT INTO notifikasi (id_user, id_pengajuan, judul, pesan, channel, is_read, created_at)
                                 VALUES (?, ?, ?, ?, 'Web', 0, NOW())"
                            );
                            if ($stmtNotif) {
                                $stmtNotif->bind_param("iiss", $id_u_mhs, $id_p, $judulNotif, $pesanNotif);
                                $stmtNotif->execute();
                                $stmtNotif->close();
                            }
                        }

                        $conn->commit();
                        header("Location: penerbitan_surat.php?" . $redirectBase . "&msg=selesai");
                        exit;
                    } catch (Throwable $e) {
                        $conn->rollback();
                        error_log("Rollback penerbitan surat #{$id_p}: " . $e->getMessage());
                        $errorMsg = "Gagal menyelesaikan penerbitan surat.";
                    }
                }
            }
        }
    }
}

// 3. Ambil daftar pengajuan yang masih perlu dibereskan Admin setelah ACC Kaprodi (status 6); yang sudah selesai (7) otomatis keluar dari antrian aktif
$daftarPenerbitan = [];
$sqlList = "
    SELECT
        ps.*,
        m.nama_lengkap,
        m.nim,
        m.id_prodi,
        p.kode_prodi,
        p.nama_prodi,
        js.nama_surat,
        js.kode_surat,
        js.selesai_di_prodi,
        sp.nama_status,
        sn.nomor_agenda_sinergi,
        sn.nomor_surat_resmi,
        sn.status_sinergi,
        sn.waktu_ttd_kaprodi
    FROM pengajuan_surat ps
    JOIN mahasiswa m ON ps.nim = m.nim
    JOIN program_studi p ON m.id_prodi = p.id_prodi
    JOIN jenis_surat js ON ps.id_jenis_surat = js.id_jenis_surat
    JOIN status_pengajuan sp ON ps.id_status_terkini = sp.id_status
    LEFT JOIN pencatatan_sinergi sn ON ps.id_pengajuan = sn.id_pengajuan
    WHERE ps.id_status_terkini = 6
";
if ($idProdiFilter !== null) {
    $sqlList .= " AND m.id_prodi = ?";
}
$sqlList .= " ORDER BY ps.id_pengajuan DESC";

$stmtList = $conn->prepare($sqlList);
if ($stmtList) {
    if ($idProdiFilter !== null) {
        $stmtList->bind_param("i", $idProdiFilter);
    }
    $stmtList->execute();
    $resList = $stmtList->get_result();
    if ($resList instanceof mysqli_result) {
        while ($row = $resList->fetch_assoc()) {
            $daftarPenerbitan[] = $row;
        }
    }
    $stmtList->close();
}

$selected_id = isset($_GET['id']) ? (int) $_GET['id'] : (int) ($daftarPenerbitan[0]['id_pengajuan'] ?? 0);
$aktif = null;
foreach ($daftarPenerbitan as $dp) {
    if ((int) $dp['id_pengajuan'] === $selected_id) {
        $aktif = $dp;
        break;
    }
}
if (!$aktif && !empty($daftarPenerbitan)) {
    $aktif = $daftarPenerbitan[0];
    $selected_id = (int) $aktif['id_pengajuan'];
}

$hasilFiles = [];
$adaFinalTtdAktif = false;
$bolehSynergiDefault = 'tidak';
$nomorSuratPreview = '';
$nomorAgendaPreview = '';
$statusSinergiPreview = 'Ditandatangani';
$waktuTtdPreview = null;

if ($aktif) {
    $idAktif = (int) $aktif['id_pengajuan'];
    $kodeProdiAktif = (string) ($aktif['kode_prodi'] ?? '');
    $kodeSuratAktif = (string) ($aktif['kode_surat'] ?? '');
    $tglAcuan = (string) ($aktif['tanggal_ajuan'] ?? date('Y-m-d'));
    $statusKiniAktif = (int) ($aktif['id_status_terkini'] ?? 0);
    $bolehSynergiDefault = ((int) ($aktif['selesai_di_prodi'] ?? 1) === 0) ? 'ya' : 'tidak';

    $stmtFiles = $conn->prepare("
        SELECT id_dokumen, jenis_file, versi, file_path, uploaded_at
        FROM dokumen_hasil_surat
        WHERE id_pengajuan = ?
        ORDER BY id_dokumen DESC
    ");
    if ($stmtFiles) {
        $stmtFiles->bind_param("i", $idAktif);
        $stmtFiles->execute();
        $resFiles = $stmtFiles->get_result();
        if ($resFiles instanceof mysqli_result) {
            while ($rf = $resFiles->fetch_assoc()) {
                $hasilFiles[] = $rf;
                if (($rf['jenis_file'] ?? '') === 'Final_TTD') {
                    $adaFinalTtdAktif = true;
                }
            }
        }
        $stmtFiles->close();
    }

    $tersimpanSurat = trim((string) ($aktif['nomor_surat_resmi'] ?? ''));
    $tersimpanAgenda = trim((string) ($aktif['nomor_agenda_sinergi'] ?? ''));
    $tersimpanStatusSinergi = trim((string) ($aktif['status_sinergi'] ?? ''));

    $kandidatSurat = $tersimpanSurat !== ''
        ? $tersimpanSurat
        : penerbitan_default_nomor_surat($idAktif, $kodeProdiAktif, $kodeSuratAktif, $tglAcuan);
    $kandidatAgenda = $tersimpanAgenda !== ''
        ? $tersimpanAgenda
        : penerbitan_default_agenda($idAktif, $tglAcuan);

    $nomorSuratPreview = penerbitan_unik_otomatis($conn, 'nomor_surat_resmi', $kandidatSurat, $idAktif);
    $nomorAgendaPreview = penerbitan_unik_otomatis($conn, 'nomor_agenda_sinergi', $kandidatAgenda, $idAktif);

    if (in_array($tersimpanStatusSinergi, ['Diunggah', 'Menunggu TTD', 'Ditandatangani'], true)) {
        $statusSinergiPreview = $tersimpanStatusSinergi;
    } elseif ($adaFinalTtdAktif) {
        $statusSinergiPreview = 'Ditandatangani';
    } else {
        $statusSinergiPreview = 'Menunggu TTD';
    }

    $waktuTtdPreview = resolve_waktu_ttd_kaprodi(
        $conn,
        $idAktif,
        $aktif['waktu_ttd_kaprodi'] ?? null,
        $statusKiniAktif,
        $statusSinergiPreview
    );
}

require_once '../includes/sidebar_admin.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4">
    <div>
        <h3 class="fw-bold mb-1">Penerbitan surat</h3>
        <p class="text-muted small mb-0">
            Cakupan: <strong><?= htmlspecialchars($labelScopeProdi, ENT_QUOTES, 'UTF-8') ?></strong> &bull;
            Boleh pilih prodi tertentu atau semua prodi; surat yang sudah selesai otomatis keluar dari daftar aktif.
        </p>
    </div>
    <form method="GET" class="d-flex align-items-center gap-2">
        <label for="id_prodi" class="small fw-semibold text-muted mb-0">Prodi:</label>
        <select id="id_prodi" name="id_prodi" class="form-select form-select-sm" style="width:auto;" onchange="this.form.submit()">
            <option value="all" <?= $selectedProdiFilter === 'all' ? 'selected' : '' ?>>Semua Program Studi</option>
            <?php foreach ($daftarProdi as $dp):
                $pid = (int) $dp['id_prodi'];
                $lblProdi = htmlspecialchars((string) $dp['kode_prodi'], ENT_QUOTES, 'UTF-8') . ' - ' . htmlspecialchars((string) $dp['nama_prodi'], ENT_QUOTES, 'UTF-8');
            ?>
                <option value="<?= $pid ?>" <?= $selectedProdiFilter === (string) $pid ? 'selected' : '' ?>><?= $lblProdi ?></option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-danger py-2 small"><?= htmlspecialchars($errorMsg, ENT_QUOTES, 'UTF-8') ?></div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'unggah'): ?>
    <div class="alert alert-success py-2 small">Berkas hasil surat berhasil diunggah.</div>
<?php elseif (isset($_GET['msg']) && $_GET['msg'] === 'selesai'): ?>
    <div class="alert alert-success py-2 small">Surat telah divalidasi, diselesaikan oleh Admin, dan dihapus dari daftar aktif.</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-4">
        <?php if (empty($daftarPenerbitan)): ?>
            <div class="card-clean p-4 text-center text-muted small">Tidak ada pengajuan aktif yang perlu dibereskan pada cakupan prodi ini.</div>
        <?php else: foreach ($daftarPenerbitan as $item):
            $isAct = ((int) $item['id_pengajuan'] === $selected_id) ? 'active' : '';
            $isSyn = ((int) ($item['selesai_di_prodi'] ?? 1) === 0);
        ?>
            <a href="?<?= $redirectBase ?>&amp;id=<?= (int) $item['id_pengajuan'] ?>" class="card-queue mb-3 d-block text-decoration-none text-dark <?= $isAct ?>">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) $item['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></span>
                    <span class="badge <?= $isSyn ? 'bg-info-subtle text-info' : 'bg-light text-dark border' ?>">
                        <?= $isSyn ? 'Synergi' : 'Non-Synergi' ?> &bull; <?= htmlspecialchars((string) $item['nama_status'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                </div>
                <div class="fw-bold"><?= htmlspecialchars((string) $item['nama_lengkap'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-muted small"><?= htmlspecialchars((string) $item['nama_surat'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $item['kode_prodi'], ENT_QUOTES, 'UTF-8') ?></div>
            </a>
        <?php endforeach; endif; ?>
    </div>

    <div class="col-lg-8">
        <?php if ($aktif):
            $idAktif = (int) $aktif['id_pengajuan'];
        ?>
            <div class="card-clean p-4 mb-4">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <div class="text-muted small"><?= htmlspecialchars((string) $aktif['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></div>
                        <h5 class="fw-bold mb-0">Berkas hasil &amp; tanda tangan Kaprodi</h5>
                    </div>
                    <span class="badge <?= $adaFinalTtdAktif ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning' ?>">
                        <?= $adaFinalTtdAktif ? 'File TTD Kaprodi Tersedia' : 'Belum Ada File Final_TTD' ?>
                    </span>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 border rounded-3 p-3 bg-light mb-3">
                    <div class="small">
                        <div class="fw-semibold">Periksa berkas hasil &amp; tanda tangan Kaprodi</div>
                        <div class="text-muted" style="font-size:12px;" id="status-buka-berkas">Tekan tombol untuk menampilkan berkas sebelum melanjutkan proses.</div>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-semibold" id="btnBukaBerkasHasil" onclick="tampilkanBerkasHasil()">
                        <i class="bi bi-eye me-1"></i> Lihat berkas &amp; TTD Kaprodi
                    </button>
                </div>

                <div id="panelBerkasHasil" class="d-none border rounded-3 p-3 mb-3">
                    <?php if (!empty($hasilFiles)): ?>
                        <div class="small">
                            <?php foreach ($hasilFiles as $hf): ?>
                                <div class="d-flex justify-content-between align-items-center py-1 border-bottom last:border-0">
                                    <a href="../<?= htmlspecialchars((string) $hf['file_path'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" class="text-decoration-none fw-semibold" style="color:#147D7B;">
                                        <i class="bi bi-file-earmark-check me-1"></i><?= htmlspecialchars(basename((string) $hf['file_path']), ENT_QUOTES, 'UTF-8') ?>
                                    </a>
                                    <span class="text-muted" style="font-size:11px;"><?= htmlspecialchars((string) $hf['jenis_file'], ENT_QUOTES, 'UTF-8') ?> v<?= (int) ($hf['versi'] ?? 1) ?> &bull; <?= htmlspecialchars(waktu_indo((string) $hf['uploaded_at']), ENT_QUOTES, 'UTF-8') ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-muted small">Belum ada berkas hasil pada pengajuan ini.</div>
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data" class="row g-2 align-items-center">
                    <input type="hidden" name="aksi_unggah_hasil" value="1">
                    <input type="hidden" name="id_pengajuan" value="<?= $idAktif ?>">
                    <div class="col-md-3">
                        <select name="jenis_file" class="form-select form-select-sm">
                            <option value="Final_TTD" selected>Final_TTD</option>
                            <option value="Draf">Draf</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <input type="file" name="file_hasil" class="form-control form-control-sm" accept=".pdf,.doc,.docx" required>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn-secondary btn-sm w-100">Unggah berkas</button>
                    </div>
                </form>
            </div>

            <div class="card-clean p-4">
                <h5 class="fw-bold mb-2"><i class="bi bi-check2-square me-2"></i>Validasi &amp; Pemberesan Akhir Admin</h5>
                <div class="text-muted small mb-3">
                    Waktu TTD Kaprodi: <strong><?= htmlspecialchars($waktuTtdPreview ? waktu_indo($waktuTtdPreview) : '-', ENT_QUOTES, 'UTF-8') ?></strong>
                </div>

                <form method="POST" id="formPemberesanSurat">
                    <input type="hidden" name="aksi_tandai_selesai" value="1">
                    <input type="hidden" name="id_pengajuan" value="<?= $idAktif ?>">
                    <input type="hidden" name="berkas_sudah_dibuka" id="berkasSudahDibuka" value="0">

                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Boleh masuk Synergi?</label>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="border rounded-3 p-2 d-flex align-items-center gap-2 small fw-semibold">
                                    <input type="radio" name="boleh_synergi" value="ya" <?= $bolehSynergiDefault === 'ya' ? 'checked' : '' ?> onchange="toggleModeSynergi()">
                                    <span>Ya (Boleh Synergi)</span>
                                </label>
                            </div>
                            <div class="col-6">
                                <label class="border rounded-3 p-2 d-flex align-items-center gap-2 small fw-semibold">
                                    <input type="radio" name="boleh_synergi" value="tidak" <?= $bolehSynergiDefault === 'tidak' ? 'checked' : '' ?> onchange="toggleModeSynergi()">
                                    <span>Tidak (Langsung Beres di Admin)</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <div id="blokSynergi" class="<?= $bolehSynergiDefault === 'ya' ? '' : 'd-none' ?>">
                        <?php if (!$adaFinalTtdAktif): ?>
                            <div class="alert alert-danger py-2 small">
                                Cek validasi gagal: berkas bertanda tangan Kaprodi (<code>Final_TTD</code>) belum ditemukan. Surat ini tidak dapat diproses ke Synergi sebelum ditandatangani Kaprodi.
                            </div>
                        <?php else: ?>
                            <div class="alert alert-success py-2 small">
                                Validasi TTD Kaprodi lolos: berkas bertanda tangan sudah tersedia untuk diproses ke Synergi.
                            </div>
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Status Sinergi</label>
                            <div class="row g-2">
                                <?php foreach (['Diunggah', 'Menunggu TTD', 'Ditandatangani'] as $optSt):
                                    $checked = ($statusSinergiPreview === $optSt) ? 'checked' : '';
                                ?>
                                    <div class="col-4">
                                        <label class="border rounded-3 p-2 d-flex align-items-center justify-content-center gap-2 small fw-semibold">
                                            <input type="radio" name="status_sinergi" value="<?= htmlspecialchars($optSt, ENT_QUOTES, 'UTF-8') ?>" <?= $checked ?>>
                                            <span><?= htmlspecialchars($optSt, ENT_QUOTES, 'UTF-8') ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="row g-3 mb-4">
                            <div class="col-md-6">
                                <label for="nomor_agenda_sinergi" class="form-label small fw-semibold">Nomor agenda Sinergi</label>
                                <input type="text" id="nomor_agenda_sinergi" name="nomor_agenda_sinergi" class="form-control form-control-sm" value="<?= htmlspecialchars($nomorAgendaPreview, ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="nomor_surat_resmi" class="form-label small fw-semibold">Nomor surat resmi</label>
                                <input type="text" id="nomor_surat_resmi" name="nomor_surat_resmi" class="form-control form-control-sm" value="<?= htmlspecialchars($nomorSuratPreview, ENT_QUOTES, 'UTF-8') ?>">
                            </div>
                        </div>
                    </div>

                    <div id="blokNonSynergi" class="<?= $bolehSynergiDefault === 'tidak' ? '' : 'd-none' ?>">
                        <div class="border rounded-3 p-3 bg-light mb-4">
                            <div class="form-check small mb-0">
                                <input class="form-check-input" type="checkbox" value="1" id="validasi_beres_admin" name="validasi_beres_admin">
                                <label class="form-check-label fw-semibold" for="validasi_beres_admin">
                                    Saya menyatakan berkas surat dari Kaprodi sudah diperiksa dan beres untuk diterbitkan oleh Admin.
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end">
                        <button type="button" id="btnPicuKonfirmasi" class="btn btn-teal" onclick="bukaPopupKonfirmasi()">
                            Validasi &amp; Selesaikan Surat
                        </button>
                    </div>
                </form>
            </div>

            <!-- Pop-up Konfirmasi Kembali -->
            <div class="modal fade" id="modalKonfirmasiPenerbitan" tabindex="-1" aria-labelledby="modalKonfirmasiLabel" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header">
                            <h6 class="modal-title fw-bold" id="modalKonfirmasiLabel">Konfirmasi Penyelesaian Surat</h6>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                        </div>
                        <div class="modal-body small">
                            <p class="mb-2">Apakah Anda yakin berkas hasil dan tanda tangan Kaprodi untuk pengajuan <strong><?= htmlspecialchars((string) $aktif['kode_antrian'], ENT_QUOTES, 'UTF-8') ?></strong> sudah sesuai?</p>
                            <p class="text-muted mb-0" id="teksKonfirmasiSynergi"></p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal / Cek Lagi</button>
                            <button type="button" class="btn btn-teal btn-sm" onclick="kirimFormPenerbitan()">Ya, Selesaikan Sekarang</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card-clean p-5 text-center text-muted">Pilih salah satu pengajuan di sebelah kiri untuk memproses pemberesan surat.</div>
        <?php endif; ?>
    </div>
</div>

</main></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
const adaFinalTtd = <?= $adaFinalTtdAktif ? 'true' : 'false' ?>;
let berkasSudahDibuka = false;

function getBolehSynergi() {
    const checked = document.querySelector('input[name="boleh_synergi"]:checked');
    return checked ? checked.value : 'tidak';
}

function toggleModeSynergi() {
    const mode = getBolehSynergi();
    const blokSyn = document.getElementById('blokSynergi');
    const blokNon = document.getElementById('blokNonSynergi');
    const btnKonf = document.getElementById('btnPicuKonfirmasi');

    if (blokSyn) {
        blokSyn.classList.toggle('d-none', mode !== 'ya');
    }
    if (blokNon) {
        blokNon.classList.toggle('d-none', mode !== 'tidak');
    }
    if (btnKonf) {
        btnKonf.disabled = (mode === 'ya' && !adaFinalTtd);
    }
}

function tampilkanBerkasHasil() {
    const panel = document.getElementById('panelBerkasHasil');
    const statusTxt = document.getElementById('status-buka-berkas');
    const hiddenInput = document.getElementById('berkasSudahDibuka');
    if (panel) {
        panel.classList.remove('d-none');
    }
    berkasSudahDibuka = true;
    if (hiddenInput) {
        hiddenInput.value = '1';
    }
    if (statusTxt) {
        statusTxt.textContent = 'Berkas hasil & tanda tangan Kaprodi sudah dibuka.';
    }
}

function bukaPopupKonfirmasi() {
    if (!berkasSudahDibuka) {
        alert('Silakan tekan tombol "Lihat berkas & TTD Kaprodi" terlebih dahulu untuk membuka dan memeriksa berkas.');
        return;
    }

    const mode = getBolehSynergi();
    if (mode === 'ya') {
        if (!adaFinalTtd) {
            alert('Berkas bertanda tangan Kaprodi (Final_TTD) belum tersedia untuk proses Synergi.');
            return;
        }
        const noAgenda = document.getElementById('nomor_agenda_sinergi');
        if (noAgenda && noAgenda.value.trim() === '') {
            noAgenda.reportValidity();
            return;
        }
        const noSurat = document.getElementById('nomor_surat_resmi');
        if (noSurat && noSurat.value.trim() === '') {
            noSurat.reportValidity();
            return;
        }
    } else {
        const chk = document.getElementById('validasi_beres_admin');
        if (chk && !chk.checked) {
            chk.reportValidity();
            return;
        }
    }

    const teksKonf = document.getElementById('teksKonfirmasiSynergi');
    if (teksKonf) {
        teksKonf.textContent = (mode === 'ya')
            ? 'Mode dipilih: Boleh Synergi (akan mencatat data Sinergi dan menandai surat selesai).'
            : 'Mode dipilih: Tidak Synergi (akan menyelesaikan surat langsung di Admin setelah validasi).';
    }

    const modalEl = document.getElementById('modalKonfirmasiPenerbitan');
    if (modalEl && typeof bootstrap !== 'undefined') {
        const modalInstance = bootstrap.Modal.getOrCreateInstance(modalEl);
        modalInstance.show();
    }
}

function kirimFormPenerbitan() {
    const form = document.getElementById('formPemberesanSurat');
    if (form) {
        form.submit();
    }
}

document.addEventListener('DOMContentLoaded', toggleModeSynergi);
</script>
</body></html>