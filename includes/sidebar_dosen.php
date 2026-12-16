<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_page = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
$dosenNama = (string) ($dosen['nama_dosen'] ?? 'Dosen');
$dosenKodeProdi = (string) ($dosen['kode_prodi'] ?? '');
$waitDosenCount = (int) ($wait_dosen_count ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Prodi - Portal Dosen</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #0B3B46;
            --sidebar-active: #147D7B;
            --bg-main: #F4F6F8;
            --btn-orange: #F39C2D;
            --text-dark: #1E293B;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-main);
            color: var(--text-dark);
            margin: 0;
        }
        .app-wrapper { display: flex; min-height: 100vh; }
        .sidebar {
            width: 245px;
            background-color: var(--sidebar-bg);
            color: #fff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            padding: 22px 14px;
            position: fixed;
            top: 0; bottom: 0; left: 0;
            z-index: 100;
        }
        .brand-logo {
            display: flex; align-items: center; gap: 12px;
            padding: 4px 10px 24px; font-weight: 700; font-size: 16px;
            color: #fff; text-decoration: none;
        }
        .brand-icon {
            width: 34px; height: 34px; background: #147D7B;
            border-radius: 9px; display: grid; place-items: center; font-size: 17px;
        }
        .nav-menu { list-style: none; padding: 0; margin: 0; display: flex; flex-direction: column; gap: 6px; }
        .nav-menu a {
            display: flex; align-items: center; justify-content: space-between;
            padding: 11px 14px; border-radius: 10px; color: #CBD5E1;
            text-decoration: none; font-size: 14px; font-weight: 500; transition: all 0.2s;
        }
        .nav-menu a:hover { background: rgba(255,255,255,0.08); color: #fff; }
        .nav-menu a.active { background-color: var(--sidebar-active); color: #fff; font-weight: 600; }
        .nav-left { display: flex; align-items: center; gap: 11px; }
        .badge-count {
            background-color: var(--btn-orange); color: #1E293B;
            font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 999px;
        }
        .sidebar-footer {
            border-top: 1px solid rgba(255,255,255,0.1); padding-top: 14px;
            display: flex; align-items: center; justify-content: space-between;
            padding-left: 8px; padding-right: 8px;
        }
        .user-mini-name {
            font-size: 13px; font-weight: 600; color: #fff;
            white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 165px;
        }
        .user-mini-role { font-size: 11px; color: #94A3B8; }
        .main-content { margin-left: 245px; flex: 1; padding: 28px 32px; }
        .card-clean {
            background: #fff; border: 1px solid #E2E8F0;
            border-radius: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }
        .btn-teal {
            background-color: var(--sidebar-active); color: #fff;
            font-weight: 600; border: none; border-radius: 10px; padding: 10px 18px; font-size: 14px;
        }
        .btn-teal:hover { background-color: #0f6664; color: #fff; }
    </style>
</head>
<body>
<div class="app-wrapper">
    <aside class="sidebar">
        <div>
            <a href="pengajuan_mahasiswa.php" class="brand-logo">
                <div class="brand-icon"><i class="bi bi-mortarboard"></i></div>
                <span>Surat Dosen</span>
            </a>

            <ul class="nav-menu">
                <li>
                    <a href="pengajuan_mahasiswa.php" class="<?= $current_page === 'pengajuan_mahasiswa.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-people"></i> Mahasiswa Bimbingan</span>
                        <?php if ($waitDosenCount > 0): ?>
                            <span class="badge-count"><?= $waitDosenCount ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="riwayat_dosen.php" class="<?= $current_page === 'riwayat_dosen.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-clock-history"></i> Riwayat Catatan</span>
                    </a>
                </li>
            </ul>
        </div>

        <div class="sidebar-footer">
            <div>
                <div class="user-mini-name"><?= htmlspecialchars($dosenNama, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="user-mini-role">Dosen <?= htmlspecialchars($dosenKodeProdi, ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <form method="POST" action="../logout.php" class="m-0">
                <button type="submit" class="btn btn-link text-white-50 text-decoration-none p-0" title="Keluar">
                    <i class="bi bi-box-arrow-right fs-5"></i>
                </button>
            </form>
        </div>
    </aside>

    <main class="main-content">