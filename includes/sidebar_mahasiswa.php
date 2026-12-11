<?php
// Proses Logout langsung tanpa file logout.php terpisah
if (isset($_GET['aksi']) && $_GET['aksi'] === 'logout') {
    $_SESSION = [];
    session_unset();
    session_destroy();
    header("Location: ../index.php");
    exit;
}

$current_page = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Prodi - Portal Mahasiswa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        :root {
            --sidebar-bg: #0B3B46;
            --sidebar-active: #147D7B;
            --bg-main: #F4F6F8;
            --btn-orange: #F39C2D;
            --btn-orange-hover: #df8a1e;
            --text-dark: #1E293B;
            --text-muted: #64748B;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: var(--bg-main);
            color: var(--text-dark);
            margin: 0;
        }
        .app-wrapper {
            display: flex;
            min-height: 100vh;
        }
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
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 4px 10px 24px;
            font-weight: 700;
            font-size: 16px;
            color: #fff;
            text-decoration: none;
        }
        .brand-icon {
            width: 34px; height: 34px;
            background: #147D7B;
            border-radius: 9px;
            display: grid;
            place-items: center;
            font-size: 17px;
        }
        .nav-menu {
            list-style: none;
            padding: 0;
            margin: 0;
            display: flex;
            flex-direction: column;
            gap: 6px;
        }
        .nav-menu a {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 11px 14px;
            border-radius: 10px;
            color: #CBD5E1;
            text-decoration: none;
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s;
        }
        .nav-menu a:hover {
            background: rgba(255,255,255,0.08);
            color: #fff;
        }
        .nav-menu a.active {
            background-color: var(--sidebar-active);
            color: #fff;
            font-weight: 600;
        }
        .nav-left {
            display: flex;
            align-items: center;
            gap: 11px;
        }
        .badge-notif {
            background-color: #EF4444;
            color: #fff;
            font-size: 11px;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 999px;
        }
        .sidebar-footer {
            border-top: 1px solid rgba(255,255,255,0.1);
            padding-top: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding-left: 8px;
            padding-right: 8px;
        }
        .user-mini-name {
            font-size: 13px;
            font-weight: 600;
            color: #fff;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            max-width: 165px;
        }
        .user-mini-nim {
            font-size: 11px;
            color: #94A3B8;
        }
        .main-content {
            margin-left: 245px;
            flex: 1;
            padding: 28px 32px;
        }
        .card-clean {
            background: #fff;
            border: 1px solid #E2E8F0;
            border-radius: 14px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.02);
        }
        .btn-orange {
            background-color: var(--btn-orange);
            color: #1E293B;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            padding: 10px 18px;
            font-size: 14px;
        }
        .btn-orange:hover {
            background-color: var(--btn-orange-hover);
            color: #0F172A;
        }
        .btn-teal {
            background-color: var(--sidebar-active);
            color: #fff;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            padding: 10px 18px;
            font-size: 14px;
        }
        .btn-teal:hover {
            background-color: #0f6664;
            color: #fff;
        }
        .stepper-box {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .step-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            text-align: center;
            flex: 1;
            position: relative;
        }
        .step-circle {
            width: 34px; height: 34px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            font-size: 13px;
            font-weight: 700;
            margin-bottom: 6px;
        }
        .step-done { background: #147D7B; color: #fff; }
        .step-active { background: #F39C2D; color: #fff; }
        .step-pending { background: #E2E8F0; color: #64748B; }
        .step-label { font-size: 12px; font-weight: 500; color: #334155; }
        .badge-status {
            font-size: 12px;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 8px;
            display: inline-block;
        }
        .st-selesai { background: #DCFCE7; color: #15803D; }
        .st-proses { background: #FEF3C7; color: #B45309; }
        .st-revisi { background: #FEE2E2; color: #B91C1C; }
        .st-baru { background: #E0F2FE; color: #0369A1; }
    </style>
</head>
<body>
<div class="app-wrapper">
    <!-- SIDEBAR -->
    <aside class="sidebar">
        <div>
            <a href="dashboard.php" class="brand-logo">
                <div class="brand-icon"><i class="bi bi-file-earmark-text"></i></div>
                <span>Surat Prodi</span>
            </a>

            <ul class="nav-menu">
                <li>
                    <a href="dashboard.php" class="<?= $current_page == 'dashboard.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-grid"></i> Dashboard</span>
                    </a>
                </li>
                <li>
                    <a href="ajukan_surat.php" class="<?= $current_page == 'ajukan_surat.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-file-earmark-plus"></i> Ajukan surat</span>
                    </a>
                </li>
                <li>
                    <a href="riwayat_pengajuan.php" class="<?= $current_page == 'riwayat_pengajuan.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-clock-history"></i> Riwayat pengajuan</span>
                    </a>
                </li>
                <li>
                    <a href="notifikasi.php" class="<?= $current_page == 'notifikasi.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-bell"></i> Notifikasi</span>
                        <?php if ($unread_count > 0): ?>
                            <span class="badge-notif"><?= $unread_count ?></span>
                        <?php endif; ?>
                    </a>
                </li>
                <li>
                    <a href="profil.php" class="<?= $current_page == 'profil.php' ? 'active' : '' ?>">
                        <span class="nav-left"><i class="bi bi-person"></i> Profil</span>
                    </a>
                </li>
            </ul>
        </div>

        <div class="sidebar-footer">
            <div>
                <div class="user-mini-name"><?= htmlspecialchars($mhs['nama_lengkap']) ?></div>
                <div class="user-mini-nim"><?= htmlspecialchars($mhs['nim']) ?></div>
            </div>
            <a href="?aksi=logout" class="text-white-50 text-decoration-none" title="Keluar">
                <i class="bi bi-box-arrow-right fs-5"></i>
            </a>
        </div>
    </aside>

    <!-- MAIN CONTENT -->
    <main class="main-content">