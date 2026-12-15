<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function guard_redirect_login(string $pesan = ''): void
{
    $target = '../login.php';
    if ($pesan !== '') {
        $target .= '?pesan=' . rawurlencode($pesan);
    }
    header("Location: " . $target);
    exit;
}

if (empty($_SESSION['id_user']) || !isset($_SESSION['id_role'])) {
    guard_redirect_login('belum_login');
}

/**
 * Pembatas akses berdasarkan id_role (1 = Mahasiswa, 2 = Admin, 3 = Kaprodi).
 * Mendukung satu int/string atau array role yang diizinkan.
 */
function wajib_role(int|string|array $role_diizinkan): void
{
    $currentRole = (int) ($_SESSION['id_role'] ?? 0);
    $allowedList = is_array($role_diizinkan)
        ? array_map('intval', $role_diizinkan)
        : [(int) $role_diizinkan];

    if ($currentRole <= 0 || !in_array($currentRole, $allowedList, true)) {
        guard_redirect_login('akses_ditolak');
    }
}