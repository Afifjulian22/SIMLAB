<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . "/../koneksi.php";

header("Content-Type: application/json; charset=utf-8");

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    echo json_encode(["count" => 0]);
    exit;
}

$stmt = $conn->prepare("
    SELECT COALESCE(MAX(id), 0) AS last_id
    FROM notifications
    WHERE user_id = ?
      AND (
          LOWER(COALESCE(tipe, '')) IN ('approved', 'rejected')
          OR LOWER(COALESCE(judul, '')) LIKE '%disetujui%'
          OR LOWER(COALESCE(judul, '')) LIKE '%ditolak%'
      )
");
$last = 0;
if ($stmt) {
    $stmt->bind_param("i", $userId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    $last = (int) ($row["last_id"] ?? 0);
}

echo json_encode(["count" => $last]);
