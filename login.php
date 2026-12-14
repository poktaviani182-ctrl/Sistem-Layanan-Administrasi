<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once 'config/koneksi.php';

function getClientIpAddress(): ?string
{
    $candidates = [
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null,
        $_SERVER['HTTP_X_REAL_IP'] ?? null,
        $_SERVER['REMOTE_ADDR'] ?? null,
    ];

    foreach ($candidates as $rawIp) {
        if (!$rawIp) {
            continue;
        }

        $parts = explode(',', $rawIp);
        $ip = trim($parts[0]);

        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip === '::1' ? '127.0.0.1' : $ip;
        }
    }

    return null;
}

// Jika sudah login, langsung arahkan sesuai role
if (isset($_SESSION['id_user']) && isset($_SESSION['id_role'])) {
    $sessionRole = (int) $_SESSION['id_role'];
    if ($sessionRole === 1) {
        header("Location: mahasiswa/dashboard.php");
        exit;
    } elseif ($sessionRole === 2) {
        header("Location: admin/antrian_verifikasi.php");
        exit;
    } elseif ($sessionRole === 3) {
        header("Location: kaprodi/persetujuan.php");
        exit;
    }
}

$error = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = "NIM / NIP dan kata sandi wajib diisi.";
    } else {
        $sql = "SELECT u.id_user, u.username, u.password, u.is_active, ur.id_role
                FROM users u
                LEFT JOIN user_roles ur ON u.id_user = ur.id_user
                WHERE u.username = ? AND u.is_active = 1
                LIMIT 1";

        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param("s", $username);
            $stmt->execute();
            $result = $stmt->get_result();
            $user = $result ? $result->fetch_assoc() : null;
            $stmt->close();
        } else {
            $user = null;
        }

        // Mendukung password plain text (dummy) maupun password_hash
        $passwordValid = $user && (
            hash_equals((string) $user['password'], $password) ||
            password_verify($password, (string) $user['password'])
        );

        if ($passwordValid) {
            $idRole = isset($user['id_role']) ? (int) $user['id_role'] : 0;

            session_regenerate_id(true);
            $_SESSION['id_user']  = (int) $user['id_user'];
            $_SESSION['id_role']  = $idRole;
            $_SESSION['username'] = $user['username'];

            // Catat aktivitas login ke log_aktivitas (1 = LOGIN)
            $ipAddress = getClientIpAddress();
            $stmtLog = $conn->prepare(
                "INSERT INTO log_aktivitas (id_user, aktivitas, ip_address) VALUES (?, 1, ?)"
            );
            if ($stmtLog) {
                $idUser = (int) $user['id_user'];
                $stmtLog->bind_param("is", $idUser, $ipAddress);
                $stmtLog->execute();
                $stmtLog->close();
            }

            if ($idRole === 1) {
                header("Location: mahasiswa/dashboard.php");
                exit;
            } elseif ($idRole === 2) {
                header("Location: admin/antrian_verifikasi.php");
                exit;
            } elseif ($idRole === 3) {
                header("Location: kaprodi/persetujuan.php");
                exit;
            } else {
                $error = "Role akun belum terdaftar.";
            }
        } else {
            $error = "NIM / NIP atau kata sandi tidak sesuai.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Surat Prodi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Inter', sans-serif;
            background-color: #F4F6F8;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 24px;
            color: #1E293B;
        }
        .login-container {
            background: #FFFFFF;
            border-radius: 18px;
            box-shadow: 0 10px 30px rgba(11, 59, 70, 0.08);
            overflow: hidden;
            max-width: 900px;
            width: 100%;
            display: flex;
            min-height: 500px;
        }
        .left-panel {
            background-color: #0B3B46;
            color: #FFFFFF;
            width: 44%;
            padding: 40px 36px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .brand-row {
            display: flex;
            align-items: center;
            gap: 12px;
            font-weight: 700;
            font-size: 16px;
        }
        .brand-icon {
            width: 36px;
            height: 36px;
            background-color: #147D7B;
            border-radius: 10px;
            display: grid;
            place-items: center;
            font-size: 18px;
            color: #fff;
        }
        .hero-title {
            font-size: 26px;
            font-weight: 700;
            line-height: 1.3;
            margin-bottom: 14px;
        }
        .hero-desc {
            font-size: 13.5px;
            color: #CBD5E1;
            line-height: 1.6;
        }
        .left-footer {
            border-top: 1px solid rgba(255, 255, 255, 0.12);
            padding-top: 16px;
            font-size: 12px;
        }
        .left-footer .title {
            font-weight: 600;
            color: #fff;
            margin-bottom: 4px;
        }
        .left-footer .roles {
            color: #94A3B8;
        }
        .right-panel {
            width: 56%;
            padding: 46px 52px;
            display: flex;
            flex-direction: column;
            justify-content: center;
        }
        .input-group-custom {
            position: relative;
        }
        .input-group-custom i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: #94A3B8;
            font-size: 16px;
        }
        .input-group-custom .form-control {
            padding-left: 40px;
            height: 44px;
            border-radius: 10px;
            border: 1px solid #E2E8F0;
            font-size: 14px;
        }
        .input-group-custom .form-control:focus {
            border-color: #147D7B;
            box-shadow: 0 0 0 3px rgba(20, 125, 123, 0.12);
        }
        .link-teal {
            color: #147D7B;
            text-decoration: none;
            font-weight: 600;
            font-size: 12.5px;
        }
        .link-teal:hover {
            text-decoration: underline;
            color: #0f6664;
        }
        .btn-teal {
            background-color: #147D7B;
            color: #FFFFFF;
            font-weight: 600;
            border: none;
            border-radius: 10px;
            height: 44px;
            font-size: 14.5px;
            transition: background 0.2s;
        }
        .btn-teal:hover {
            background-color: #0f6664;
            color: #FFFFFF;
        }
        .right-footer {
            border-top: 1px solid #F1F5F9;
            padding-top: 18px;
            margin-top: 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 12.5px;
        }
        @media (max-width: 768px) {
            .login-container { flex-direction: column; }
            .left-panel, .right-panel { width: 100%; padding: 32px 26px; }
        }
    </style>
</head>
<body>

<div class="login-container">
    <!-- PANEL KIRI -->
    <div class="left-panel">
        <div class="brand-row">
            <div class="brand-icon"><i class="bi bi-file-earmark-text"></i></div>
            <span>Surat Prodi</span>
        </div>

        <div class="my-4">
            <h2 class="hero-title">Satu portal untuk semua surat prodi</h2>
            <p class="hero-desc mb-0">
                Ajukan surat keterangan, pengantar magang, hingga surat tugas secara terstruktur dengan pelacakan status waktu nyata.
            </p>
        </div>

        <div class="left-footer">
            <div class="title">Akses terintegrasi</div>
            <div class="roles">Mahasiswa &bull; Admin Prodi &bull; Kaprodi</div>
        </div>
    </div>

    <!-- PANEL KANAN -->
    <div class="right-panel">
        <h4 class="fw-bold mb-1">Masuk ke akun</h4>
        <p class="text-muted small mb-4">Gunakan kredensial akademik Anda untuk melanjutkan.</p>

        <?php if ($error): ?>
            <div class="alert alert-danger py-2 small mb-3"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label class="form-label small fw-semibold">NIM / NIP</label>
                <div class="input-group-custom">
                    <i class="bi bi-person-badge"></i>
                    <input type="text" name="username" class="form-control" placeholder="Masukkan NIM atau NIP" required autofocus>
                </div>
            </div>

            <div class="mb-2">
                <label class="form-label small fw-semibold">Kata sandi</label>
                <div class="input-group-custom">
                    <i class="bi bi-lock"></i>
                    <input type="password" name="password" class="form-control" placeholder="Masukkan kata sandi" required>
                </div>
            </div>

            <div class="text-end mb-4">
                <a href="#" class="link-teal" onclick="alert('Silakan hubungi staf Tata Usaha Prodi (022-2013163) untuk reset kata sandi.'); return false;">Lupa kata sandi?</a>
            </div>

            <button type="submit" name="login" class="btn btn-teal w-100">Masuk</button>
        </form>

        <div class="right-footer">
            <a href="index.php" class="text-dark fw-semibold text-decoration-none">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Beranda
            </a>
            <span class="text-muted">Bantuan TU: 022-2013163</span>
        </div>
    </div>
</div>

</body>
</html>