<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Sesuaikan path login jika file login kamu berada di lokasi lain (misal ../login.php atau ../index.php)
$loginUrl = "../login.php";
if (!file_exists(__DIR__ . "/../login.php") && file_exists(__DIR__ . "/../index.php")) {
    $loginUrl = "../index.php";
}

// Cek apakah user sudah login (dukung beberapa kemungkinan key session umum)
$isLoggedIn = !empty($_SESSION["logged_in"])
    || !empty($_SESSION["is_logged_in"])
    || !empty($_SESSION["user_id"])
    || !empty($_SESSION["id"]);

if (!$isLoggedIn) {
    $_SESSION["redirect_after_login"] = $_SERVER["REQUEST_URI"] ?? "/admin/dashboard.php";
    header("Location: " . $loginUrl);
    exit;
}

// Cek role/level admin bila tersedia di session
$rawRole = $_SESSION["role"] ?? $_SESSION["user_role"] ?? $_SESSION["level"] ?? "";
$roleNormalized = strtolower(trim((string) $rawRole));

if ($roleNormalized !== "" && !in_array($roleNormalized, ["admin", "administrator", "superadmin"], true)) {
    // Jika akun yang login bukan admin, arahkan ke dashboard user atau halaman login
    $userDash = "../dashboard.php";
    if (!file_exists(__DIR__ . "/../dashboard.php")) {
        $userDash = $loginUrl;
    }
    header("Location: " . $userDash);
    exit;
}