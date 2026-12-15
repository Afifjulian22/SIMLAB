<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/koneksi.php";

header("Content-Type: application/json; charset=utf-8");

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
if ($userId <= 0) {
    echo json_encode(["ok" => false, "enabled" => 0]);
    exit;
}

$chk = $conn->query("SHOW COLUMNS FROM users LIKE 'backsound_enabled'");
if (!$chk || $chk->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN backsound_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER backsound");
}

$enabled = (int) ($_SESSION["backsound_enabled"] ?? 0) === 1 ? 0 : 1;

$st = $conn->prepare("UPDATE users SET backsound_enabled = ? WHERE id = ?");
if ($st) {
    $st->bind_param("ii", $enabled, $userId);
    $st->execute();
    $st->close();
}
$_SESSION["backsound_enabled"] = $enabled;

echo json_encode(["ok" => true, "enabled" => $enabled]);
