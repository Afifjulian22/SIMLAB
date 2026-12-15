<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/koneksi.php";

// Kolom suara notifikasi pengguna (dibuat otomatis jika belum ada).
$chkSound = $conn->query("SHOW COLUMNS FROM users LIKE 'notif_sound'");
if (!$chkSound || $chkSound->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN notif_sound VARCHAR(255) NULL AFTER foto_profil");
}
$chkBack = $conn->query("SHOW COLUMNS FROM users LIKE 'backsound'");
if (!$chkBack || $chkBack->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN backsound VARCHAR(255) NULL AFTER notif_sound");
}
$chkBackOn = $conn->query("SHOW COLUMNS FROM users LIKE 'backsound_enabled'");
if (!$chkBackOn || $chkBackOn->num_rows === 0) {
    $conn->query("ALTER TABLE users ADD COLUMN backsound_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER backsound");
}

$notifSoundSelect = "COALESCE(`notif_sound`, 'assets/uploads/notif/notification-default.mp3') AS `notif_sound`";
$backsoundSelect = "COALESCE(`backsound`, 'assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3') AS `backsound`";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login.php");
    exit;
}

$email = trim($_POST["email"] ?? "");
$credential = trim($_POST["credential"] ?? $_POST["identity_number"] ?? "");
$selectedRole = strtolower(trim($_POST["role"] ?? "user"));

if ($email === "" || $credential === "") {
    $_SESSION["login_error"] = "Email dan NIM/NIP atau Password wajib diisi.";
    header("Location: login.php");
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION["login_error"] = "Format email tidak valid.";
    header("Location: login.php");
    exit;
}

if (!in_array($selectedRole, ["user", "admin"], true)) {
    $_SESSION["login_error"] = "Jenis akun tidak valid.";
    header("Location: login.php");
    exit;
}

/**
 * Helper untuk mengecek ketersediaan kolom di tabel `users`
 * agar tetap aman jika database masih menggunakan `prodi_atau_instansi` atau sudah `prodi`.
 */
function hasUsersColumn(mysqli $conn, string $columnName): bool
{
    $safeCol = $conn->real_escape_string($columnName);
    $res = $conn->query("SHOW COLUMNS FROM `users` LIKE '{$safeCol}'");
    return $res && $res->num_rows > 0;
}

$hasProdi = hasUsersColumn($conn, "prodi");
$hasProdiLegacy = hasUsersColumn($conn, "prodi_atau_instansi");
$hasKelas = hasUsersColumn($conn, "kelas");
$hasNoHp = hasUsersColumn($conn, "no_hp");

$prodiSelect = $hasProdi
    ? "`prodi`"
    : ($hasProdiLegacy ? "`prodi_atau_instansi` AS `prodi`" : "'' AS `prodi`");
$kelasSelect = $hasKelas ? "`kelas`" : "'' AS `kelas`";
$noHpSelect = $hasNoHp ? "`no_hp`" : "'' AS `no_hp`";

if ($selectedRole === "admin") {
    $stmt = $conn->prepare("
        SELECT
            `id`,
            `nama`,
            `email`,
            `identity_number`,
            `password`,
            `role`,
            {$prodiSelect},
            {$kelasSelect},
            {$noHpSelect},
            {$notifSoundSelect},
            {$backsoundSelect},
            COALESCE(`backsound_enabled`, 0) AS `backsound_enabled`,
            `status`
        FROM `users`
        WHERE LOWER(`email`) = LOWER(?)
          AND `role` = 'admin'
        LIMIT 1
    ");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$user) {
        $_SESSION["login_error"] = "Akun administrator tidak ditemukan.";
        header("Location: login.php");
        exit;
    }

    if (strtolower((string) ($user["status"] ?? "")) !== "aktif") {
        $_SESSION["login_error"] = "Akun administrator sedang nonaktif.";
        header("Location: login.php");
        exit;
    }

    $storedPass = (string) ($user["password"] ?? "");
    $isPasswordValid = false;

    if ($storedPass !== "") {
        $info = password_get_info($storedPass);
        if (!empty($info["algo"])) {
            $isPasswordValid = password_verify($credential, $storedPass);
        } else {
            $isPasswordValid = hash_equals($storedPass, $credential);
        }
    }

    if (!$isPasswordValid) {
        $_SESSION["login_error"] = "Email atau password administrator salah.";
        header("Location: login.php");
        exit;
    }

    session_regenerate_id(true);
    $_SESSION["id"]              = (int) $user["id"];
    $_SESSION["user_id"]         = (int) $user["id"];
    $_SESSION["nama"]            = (string) ($user["nama"] ?? "");
    $_SESSION["notif_sound"]     = (string) ($user["notif_sound"] ?? "assets/uploads/notif/notification-default.mp3");
    $_SESSION["backsound"]       = (string) ($user["backsound"] ?? "assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3");
    $_SESSION["backsound_enabled"] = (int) ($user["backsound_enabled"] ?? 0);
    $_SESSION["admin_nama"]      = (string) ($user["nama"] ?? "Admin Lab Saintek");
    $_SESSION["admin_id"]        = (int) $user["id"];
    $_SESSION["email"]           = (string) ($user["email"] ?? "");
    $_SESSION["identity_number"] = (string) ($user["identity_number"] ?? "");
    $_SESSION["role"]            = "admin";
    $_SESSION["prodi"]           = (string) ($user["prodi"] ?? "");
    $_SESSION["kelas"]           = (string) ($user["kelas"] ?? "");
    $_SESSION["no_hp"]           = (string) ($user["no_hp"] ?? "");

    header("Location: admin/dashboard.php");
    exit;
}

// Login Pengguna (Mahasiswa / Dosen) menggunakan Email + NIM/NIP
$stmt = $conn->prepare("
    SELECT
        `id`,
        `nama`,
        `email`,
        `identity_number`,
        `role`,
        {$prodiSelect},
        {$kelasSelect},
        {$noHpSelect},
        `status`
    FROM `users`
    WHERE LOWER(`email`) = LOWER(?)
      AND `role` IN ('mahasiswa', 'dosen', 'user')
    LIMIT 1
");
$stmt->bind_param("s", $email);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$user) {
    $_SESSION["login_error"] = "Email belum terdaftar. Hubungi admin laboratorium untuk akses.";
    header("Location: login.php");
    exit;
}

if (strtolower((string) ($user["status"] ?? "")) !== "aktif") {
    $_SESSION["login_error"] = "Akun Anda sedang nonaktif. Hubungi admin laboratorium.";
    header("Location: login.php");
    exit;
}

if (!hash_equals((string) ($user["identity_number"] ?? ""), $credential)) {
    $_SESSION["login_error"] = "Email atau NIM/NIP tidak sesuai.";
    header("Location: login.php");
    exit;
}

session_regenerate_id(true);
$_SESSION["id"]              = (int) $user["id"];
$_SESSION["user_id"]         = (int) $user["id"];
$_SESSION["nama"]            = (string) ($user["nama"] ?? "");
$_SESSION["email"]           = (string) ($user["email"] ?? "");
$_SESSION["identity_number"] = (string) ($user["identity_number"] ?? "");
$_SESSION["role"]            = strtolower((string) ($user["role"] ?? "mahasiswa"));
$_SESSION["prodi"]           = (string) ($user["prodi"] ?? "");
$_SESSION["kelas"]           = (string) ($user["kelas"] ?? "");
$_SESSION["no_hp"]           = (string) ($user["no_hp"] ?? "");

header("Location: user/dashboard.php");
exit;