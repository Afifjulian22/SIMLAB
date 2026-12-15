<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);

if ($isLoggedIn && $role === "admin") {
    header("Location: admin/dashboard.php");
    exit;
}

// Pengunjung dan user diarahkan ke dashboard yang sudah ada
header("Location: user/dashboard.php");
exit;