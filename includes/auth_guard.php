<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

function currentUserData(mysqli $conn): array
{
    $userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

    $data = [
        "id"              => $userId,
        "nama"            => $_SESSION["nama"] ?? "Civitas User",
        "email"           => $_SESSION["email"] ?? "",
        "identity_number" => $_SESSION["identity_number"] ?? "",
        "role"            => strtolower(trim((string) ($_SESSION["role"] ?? "mahasiswa"))),
        "prodi"           => $_SESSION["prodi"] ?? "",
        "kelas"           => $_SESSION["kelas"] ?? "",
        "no_hp"           => $_SESSION["no_hp"] ?? "",
    ];

    if ($userId > 0) {
        $stmt = $conn->prepare("
            SELECT id, nama, email, identity_number, role, prodi, kelas, no_hp
            FROM users
            WHERE id = ?
            LIMIT 1
        ");
        if ($stmt) {
            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($row) {
                $data["id"]              = (int) $row["id"];
                $data["nama"]            = $row["nama"] ?? "";
                $data["email"]           = $row["email"] ?? "";
                $data["identity_number"] = $row["identity_number"] ?? "";
                $data["role"]            = strtolower(trim((string) ($row["role"] ?? "mahasiswa")));
                $data["prodi"]           = $row["prodi"] ?? "";
                $data["kelas"]           = $row["kelas"] ?? "";
                $data["no_hp"]           = $row["no_hp"] ?? "";

                // Jangan timpa identitas admin dengan data pengguna lain.
                if (strtolower(trim((string) ($_SESSION["role"] ?? ""))) !== "admin") {
                    $_SESSION["nama"]            = $data["nama"];
                    $_SESSION["email"]           = $data["email"];
                    $_SESSION["identity_number"] = $data["identity_number"];
                    $_SESSION["role"]            = $data["role"];
                    $_SESSION["prodi"]           = $data["prodi"];
                    $_SESSION["kelas"]           = $data["kelas"];
                    $_SESSION["no_hp"]           = $data["no_hp"];
                }
            }
        }
    }

    $roleLabels = [
        "mahasiswa" => "Mahasiswa",
        "dosen"     => "Dosen",
        "mitra"     => "Mitra",
        "admin"     => "Administrator",
        "user"      => "Mahasiswa",
    ];
    $data["role_label"] = $roleLabels[$data["role"]] ?? ucfirst($data["role"]);

    return $data;
}

function requireLogin(bool $strict = false, string $expectedArea = "user"): array
{
    global $conn;

    $isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);
    $role = strtolower(trim((string) ($_SESSION["role"] ?? "")));

    if ($strict && !$isLoggedIn) {
        header("Location: ../login.php");
        exit;
    }

    if ($strict && $expectedArea === "admin" && $role !== "admin") {
        header("Location: ../user/dashboard.php");
        exit;
    }

    return currentUserData($conn);
}