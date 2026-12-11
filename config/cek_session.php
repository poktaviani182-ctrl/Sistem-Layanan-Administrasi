<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Pastikan user sudah login
if (!isset($_SESSION['is_login']) || $_SESSION['is_login'] !== true) {
    header("Location: ../index.php?pesan=belum_login");
    exit;
}

// Fungsi pembatas akses berdasarkan id_role (1 = Mahasiswa, 2 = Admin, 3 = Kaprodi)
function wajib_role($role_diizinkan) {
    if (!isset($_SESSION['id_role']) || $_SESSION['id_role'] != $role_diizinkan) {
        header("Location: ../index.php?pesan=akses_ditolak");
        exit;
    }
}