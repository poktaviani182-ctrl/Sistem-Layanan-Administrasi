<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = "localhost";
$user = "root";
$pass = "";
$db   = "db_informasi_administrasi";

$conn = @mysqli_connect($host, $user, $pass, $db);
if (!$conn) {
    error_log("Koneksi database gagal: " . mysqli_connect_error());
    die("Koneksi database gagal. Silakan hubungi administrator.");
}

if (!mysqli_set_charset($conn, "utf8mb4")) {
    error_log("Gagal mengatur charset utf8mb4: " . mysqli_error($conn));
}

if (!function_exists('tgl_indo')) {
    function tgl_indo(?string $datetime): string
    {
        if (empty($datetime)) {
            return '-';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return (string) $datetime;
        }
        $bulan = [
            1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
            'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
        ];
        $bln = (int) date('n', $ts);
        return date('d', $ts) . ' ' . ($bulan[$bln] ?? date('M', $ts)) . ' ' . date('Y', $ts);
    }
}

if (!function_exists('waktu_indo')) {
    function waktu_indo(?string $datetime): string
    {
        if (empty($datetime)) {
            return '-';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return (string) $datetime;
        }
        return tgl_indo($datetime) . ', ' . date('H:i', $ts) . ' WIB';
    }
}