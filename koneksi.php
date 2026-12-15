<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Railway otomatis mengirim variabel MYSQL* jika service MySQL
// dihubungkan (Service Variables) ke service web.
// Fallback DB_* dipakai jika Anda set manual.
// Fallback localhost dipakai saat development di XAMPP/Laragon.
$host = getenv("MYSQLHOST") ?: getenv("DB_HOST") ?: "localhost";
$user = getenv("MYSQLUSER") ?: getenv("DB_USER") ?: "root";
$pass = getenv("MYSQLPASSWORD");
if ($pass === false) {
    $pass = getenv("DB_PASS");
}
if ($pass === false) {
    $pass = "";
}
$db   = getenv("MYSQLDATABASE") ?: getenv("MYSQL_DATABASE") ?: getenv("DB_NAME") ?: "mylab";
$port = getenv("MYSQLPORT") ?: getenv("DB_PORT") ?: "3306";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli($host, $user, $pass, $db, (int) $port);
    $conn->set_charset("utf8mb4");
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    die("Koneksi database gagal. Hubungi administrator sistem.");
}
