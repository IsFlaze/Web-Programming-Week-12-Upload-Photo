<?php
declare(strict_types=1);

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$dbHost = 'localhost';
$dbUser = 'root';
$dbPass = '';
$dbName = 'db_siswa';

try {
    $koneksi = new mysqli($dbHost, $dbUser, $dbPass, $dbName);
    $koneksi->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    http_response_code(500);
    exit('Koneksi database gagal. Periksa pengaturan di config.php dan pastikan database db_siswa sudah dibuat.');
}
