<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/../koneksi.php";

header("Content-Type: application/json; charset=utf-8");

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);

if (!$isLoggedIn || $role !== "admin") {
    echo json_encode(["count" => 0]);
    exit;
}

$res = $conn->query("
    SELECT COUNT(*) AS cnt
    FROM bookings
    WHERE LOWER(COALESCE(status, 'pending')) IN ('pending', 'menunggu')
");
$row = $res ? $res->fetch_assoc() : ["cnt" => 0];

echo json_encode(["count" => (int) ($row["cnt"] ?? 0)]);
