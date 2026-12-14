<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Hapus semua variabel session
$_SESSION = [];
session_unset();

// Hapus cookie session jika menggunakan cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params["path"],
        $params["domain"],
        $params["secure"],
        $params["httponly"]
    );
}

// Hancurkan session aktif
session_destroy();

// Arahkan kembali ke halaman login
header("Location: login.php");
exit;