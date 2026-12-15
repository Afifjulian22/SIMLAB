<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

// ==========================================
// 1. CEK LOGIN
// ==========================================
$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login untuk mengakses profil akun.";
    header("Location: ../login.php");
    exit;
}

// ==========================================
// 2. DATA PROFIL DARI DATABASE
// ==========================================
$userData = [
    "id"          => $userId,
    "nama"        => "",
    "nim"         => "",
    "email"       => "",
    "whatsapp"    => "",
    "prodi"       => "",
    "kelas"       => "",
    "role"        => "",
    "foto_profil" => "",
];

$userCols = [];

if (!isset($conn) || !($conn instanceof mysqli)) {
    exit("Koneksi database tidak tersedia.");
}

$checkUsers = $conn->query("SHOW TABLES LIKE 'users'");

if (!$checkUsers || $checkUsers->num_rows === 0) {
    exit("Tabel users tidak ditemukan.");
}

$cRes = $conn->query("SHOW COLUMNS FROM users");

if ($cRes) {
    while ($cRow = $cRes->fetch_assoc()) {
        $userCols[strtolower((string) $cRow["Field"])] = true;
    }
}

$stU = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");

if (!$stU) {
    exit("Gagal menyiapkan query profil.");
}

$stU->bind_param("i", $userId);
$stU->execute();

$rowU = $stU->get_result()->fetch_assoc();
$stU->close();

// Jika ID tidak ditemukan, akhiri sesi login.
if (!$rowU) {
    $_SESSION = [];
    session_destroy();

    header("Location: ../login.php");
    exit;
}

// Ambil data sesuai kolom yang tersedia.
$userData["nama"] = (string) (
    $rowU["nama"] ?? $rowU["nama_lengkap"] ?? ""
);

$userData["nim"] = (string) (
    $rowU["nim"] ?? $rowU["nim_nip"] ?? $rowU["identity_number"] ?? ""
);

$userData["email"] = (string) ($rowU["email"] ?? "");

$userData["whatsapp"] = (string) (
    $rowU["no_hp"] ?? $rowU["whatsapp"] ?? $rowU["telepon"] ?? ""
);

$userData["prodi"] = (string) (
    $rowU["prodi"] ?? $rowU["program_studi"] ?? ""
);

$userData["kelas"] = (string) ($rowU["kelas"] ?? "");

$userData["role"] = ucfirst(
    strtolower((string) ($rowU["role"] ?? ""))
);

$userData["foto_profil"] = (string) (
    $rowU["foto_profil"] ?? $rowU["avatar"] ?? ""
);

// Perbarui data sesi berdasarkan database (kecuali sesi admin).
if (strtolower(trim((string) ($_SESSION["role"] ?? ""))) !== "admin") {
    $_SESSION["nama"] = $userData["nama"];
    $_SESSION["email"] = $userData["email"];
    $_SESSION["role"] = strtolower((string) ($rowU["role"] ?? ""));
}

// ==========================================
// 3. PREFERENSI NOTIFIKASI
// ==========================================
$prefs = [
    "email_reminder" => 1,
    "booking_status" => 1,
    "lab_announcement" => 0,
];

$conn->query("
    CREATE TABLE IF NOT EXISTS user_preferences (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL UNIQUE,
        email_reminder TINYINT(1) NOT NULL DEFAULT 1,
        booking_status TINYINT(1) NOT NULL DEFAULT 1,
        lab_announcement TINYINT(1) NOT NULL DEFAULT 0,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

$stP = $conn->prepare("
    SELECT email_reminder, booking_status, lab_announcement
    FROM user_preferences
    WHERE user_id = ?
    LIMIT 1
");

if ($stP) {
    $stP->bind_param("i", $userId);
    $stP->execute();

    $rowP = $stP->get_result()->fetch_assoc();
    $stP->close();

    if ($rowP) {
        $prefs["email_reminder"] = (int) $rowP["email_reminder"];
        $prefs["booking_status"] = (int) $rowP["booking_status"];
        $prefs["lab_announcement"] = (int) $rowP["lab_announcement"];
    }
}

// ==========================================
// 4. PROSES FORM
// ==========================================
$flashMsg = "";
$flashType = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "");

    // --------------------------------------
    // A. UPDATE WHATSAPP DAN PREFERENSI
    // --------------------------------------
    if ($postAction === "update_profile_prefs") {
        $waInput = trim($_POST["whatsapp"] ?? "");

        $emailRem = isset($_POST["email_reminder"]) ? 1 : 0;
        $bookStat = isset($_POST["booking_status"]) ? 1 : 0;
        $labAnn = isset($_POST["lab_announcement"]) ? 1 : 0;

        $updated = true;
        $waColumn = null;

        foreach (["no_hp", "whatsapp", "telepon"] as $column) {
            if (isset($userCols[$column])) {
                $waColumn = $column;
                break;
            }
        }

        if ($waColumn !== null) {
            $stWa = $conn->prepare(
                "UPDATE users SET {$waColumn} = ? WHERE id = ?"
            );

            if ($stWa) {
                $stWa->bind_param("si", $waInput, $userId);
                $updated = $stWa->execute();
                $stWa->close();
            } else {
                $updated = false;
            }
        }

        $stUpP = $conn->prepare("
            INSERT INTO user_preferences
                (user_id, email_reminder, booking_status, lab_announcement)
            VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                email_reminder = VALUES(email_reminder),
                booking_status = VALUES(booking_status),
                lab_announcement = VALUES(lab_announcement)
        ");

        if ($stUpP) {
            $stUpP->bind_param(
                "iiii",
                $userId,
                $emailRem,
                $bookStat,
                $labAnn
            );

            if (!$stUpP->execute()) {
                $updated = false;
            }

            $stUpP->close();
        } else {
            $updated = false;
        }

        if ($updated) {
            $userData["whatsapp"] = $waInput;

            $_SESSION["no_hp"] = $waInput;

            $prefs["email_reminder"] = $emailRem;
            $prefs["booking_status"] = $bookStat;
            $prefs["lab_announcement"] = $labAnn;

            $flashMsg = "Perubahan kontak dan preferensi notifikasi berhasil disimpan.";
            $flashType = "success";
        } else {
            $flashMsg = "Gagal menyimpan perubahan. Silakan coba kembali.";
            $flashType = "error";
        }
    }

    // --------------------------------------
    // B. GANTI PASSWORD
    // --------------------------------------
    elseif ($postAction === "change_password") {
        $passBaru = (string) ($_POST["password_baru"] ?? "");
        $passKonf = (string) ($_POST["konfirmasi_password"] ?? "");

        if ($passBaru === "" || strlen($passBaru) < 6) {
            $flashMsg = "Password baru minimal 6 karakter.";
            $flashType = "error";
        } elseif ($passBaru !== $passKonf) {
            $flashMsg = "Konfirmasi password tidak cocok dengan password baru.";
            $flashType = "error";
        } else {
            $passwordColumn = null;

            foreach (["password", "password_hash"] as $column) {
                if (isset($userCols[$column])) {
                    $passwordColumn = $column;
                    break;
                }
            }

            if ($passwordColumn === null) {
                $flashMsg = "Kolom password tidak ditemukan pada tabel users.";
                $flashType = "error";
            } else {
                $hash = password_hash($passBaru, PASSWORD_BCRYPT);

                $stPw = $conn->prepare(
                    "UPDATE users SET {$passwordColumn} = ? WHERE id = ?"
                );

                if ($stPw) {
                    $stPw->bind_param("si", $hash, $userId);

                    if ($stPw->execute() && $stPw->affected_rows >= 0) {
                        $flashMsg = "Password akun berhasil diperbarui.";
                        $flashType = "success";
                    } else {
                        $flashMsg = "Gagal memperbarui password.";
                        $flashType = "error";
                    }

                    $stPw->close();
                } else {
                    $flashMsg = "Gagal menyiapkan perubahan password.";
                    $flashType = "error";
                }
            }
        }
    }

    // --------------------------------------
    // C. UPLOAD FOTO PROFIL
    // --------------------------------------
    elseif ($postAction === "upload_avatar") {
        if (
            !isset($_FILES["foto_profil"]) ||
            (int) ($_FILES["foto_profil"]["error"] ?? UPLOAD_ERR_NO_FILE)
                !== UPLOAD_ERR_OK
        ) {
            $flashMsg = "Silakan pilih file gambar terlebih dahulu.";
            $flashType = "error";
        } else {
            $tmpPath = (string) $_FILES["foto_profil"]["tmp_name"];
            $sizeBytes = (int) $_FILES["foto_profil"]["size"];

            $allowedMime = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp",
            ];

            $mime = mime_content_type($tmpPath);

            if (!isset($allowedMime[$mime])) {
                $flashMsg = "Format foto harus JPG, PNG, atau WEBP.";
                $flashType = "error";
            } elseif ($sizeBytes > 2 * 1024 * 1024) {
                $flashMsg = "Ukuran foto maksimal 2 MB.";
                $flashType = "error";
            } else {
                $ext = $allowedMime[$mime];

                $uploadDir = __DIR__ . "/../assets/uploads/avatars";

                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }

                $newFileName = "avatar_" . $userId . "_" .
                    bin2hex(random_bytes(6)) . "." . $ext;

                $destPath = $uploadDir . "/" . $newFileName;
                $relPath = "../assets/uploads/avatars/" . $newFileName;

                if (move_uploaded_file($tmpPath, $destPath)) {
                    if (!isset($userCols["foto_profil"])) {
                        $conn->query(
                            "ALTER TABLE users ADD COLUMN foto_profil VARCHAR(255) NULL"
                        );

                        $userCols["foto_profil"] = true;
                    }

                    $stAv = $conn->prepare(
                        "UPDATE users SET foto_profil = ? WHERE id = ?"
                    );

                    if ($stAv) {
                        $stAv->bind_param("si", $relPath, $userId);

                        if ($stAv->execute()) {
                            $userData["foto_profil"] = $relPath;
                            $_SESSION["foto_profil"] = $relPath;

                            $flashMsg = "Foto profil berhasil diperbarui.";
                            $flashType = "success";
                        } else {
                            $flashMsg = "Foto terunggah, tetapi gagal menyimpan data profil.";
                            $flashType = "error";
                        }

                        $stAv->close();
                    }
                } else {
                    $flashMsg = "Gagal mengunggah file foto profil.";
                    $flashType = "error";
                }
            }
        }
    }
}

// ==========================================
// 5. INISIAL NAMA PROFIL
// ==========================================
$words = preg_split('/\s+/', trim((string) $userData["nama"]));

$initials = "";

if ($words && count($words) >= 2) {
    $initials = strtoupper(
        substr($words[0], 0, 1) .
        substr($words[count($words) - 1], 0, 1)
    );
} elseif ($words && !empty($words[0])) {
    $initials = strtoupper(substr($words[0], 0, 2));
}

if ($initials === "") {
    $initials = "U";
}

// ==========================================
// 6. NAVIGASI
// ==========================================
$active_menu = "pengaturan";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Profil";
$search_action = "pengaturan.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Profil &amp; Pengaturan Akun - SIMLAB SAINTEK UIN SAIZU</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/pengaturan.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">

    <style>
        .content-body .page-header-row .header-text p,
        .content-body .settings-card .card-title-box p,
        .content-body .settings-card .logout-text-box p {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        .content-body .settings-card .form-group label,
        .content-body .settings-card .form-group input,
        .content-body .settings-card button,
        .content-body .settings-card .btn-logout {
            font-size: 14px !important;
            line-height: 1.45 !important;
        }

        /* Hanya tombol logout pada kartu Sesi Akun yang merah */
        .content-body .settings-card .btn-logout {
            background: #dc2626 !important;
            color: #ffffff !important;
            border-color: #dc2626 !important;
        }

        .content-body .settings-card .btn-logout:hover {
            background: #b91c1c !important;
        }

        .content-body .settings-card .user-display-role,
        .content-body .settings-card .toggle-label,
        .content-body .notice-lock-card span {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }
    </style>
</head>

<body>
    <div class="app-layout">

        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">

            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">

                <?php if ($flashMsg !== ""): ?>
                    <div class="pengaturan-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Profil &amp; Pengaturan Akun</h2>
                        <p>Kelola data pribadi, keamanan, dan preferensi notifikasi.</p>
                    </div>
                </div>

                <div class="profile-layout-grid">

                    <div class="left-profile-column">

                        <!-- CARD 1: PROFIL PENGGUNA -->
                        <div class="settings-card">

                            <div class="card-title-box">
                                <h3>Profil Pengguna</h3>
                                <p>Data ini tersinkron dengan sistem akademik kampus.</p>
                            </div>

                            <form action="pengaturan.php" method="POST" class="profile-form" id="profilePrefsForm">

                                <input type="hidden" name="action" value="update_profile_prefs">

                                <div class="form-grid-two">

                                    <div class="form-group">
                                        <label for="nama_lengkap">Nama Lengkap</label>
                                        <input
                                            type="text"
                                            id="nama_lengkap"
                                            name="nama_lengkap"
                                            value="<?= htmlspecialchars($userData["nama"], ENT_QUOTES, "UTF-8") ?>"
                                            readonly
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="nim">NIM</label>
                                        <input
                                            type="text"
                                            id="nim"
                                            name="nim"
                                            value="<?= htmlspecialchars($userData["nim"], ENT_QUOTES, "UTF-8") ?>"
                                            readonly
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="email">Email Institusi</label>
                                        <input
                                            type="email"
                                            id="email"
                                            name="email"
                                            value="<?= htmlspecialchars($userData["email"], ENT_QUOTES, "UTF-8") ?>"
                                            readonly
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="whatsapp">Nomor WhatsApp</label>
                                        <input
                                            type="text"
                                            id="whatsapp"
                                            name="whatsapp"
                                            value="<?= htmlspecialchars($userData["whatsapp"], ENT_QUOTES, "UTF-8") ?>"
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="prodi">Program Studi</label>
                                        <input
                                            type="text"
                                            id="prodi"
                                            name="prodi"
                                            value="<?= htmlspecialchars($userData["prodi"], ENT_QUOTES, "UTF-8") ?>"
                                            readonly
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="kelas">Kelas</label>
                                        <input
                                            type="text"
                                            id="kelas"
                                            name="kelas"
                                            value="<?= htmlspecialchars($userData["kelas"], ENT_QUOTES, "UTF-8") ?>"
                                            readonly
                                        >
                                    </div>

                                </div>
                            </form>
                        </div>

                        <!-- CARD 2: KEAMANAN AKUN -->
                        <div class="settings-card">

                            <div class="card-title-box">
                                <h3>Keamanan Akun</h3>
                                <p>Ganti password secara berkala.</p>
                            </div>

                            <form action="pengaturan.php" method="POST" class="security-form">

                                <input type="hidden" name="action" value="change_password">

                                <div class="form-grid-two">

                                    <div class="form-group">
                                        <label for="password_baru">Password Baru</label>
                                        <input
                                            type="password"
                                            id="password_baru"
                                            name="password_baru"
                                            placeholder="Masukkan password baru"
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="konfirmasi_password">Konfirmasi Password</label>
                                        <input
                                            type="password"
                                            id="konfirmasi_password"
                                            name="konfirmasi_password"
                                            placeholder="Ulangi password baru"
                                        >
                                    </div>

                                </div>

                                <div class="form-action-right">
                                    <button type="submit" class="btn-save">Simpan</button>
                                </div>

                            </form>
                        </div>

                    </div>

                    <div class="right-profile-column">

                        <!-- CARD 1: FOTO PROFIL -->
                        <div class="settings-card text-center">

                            <?php if ($userData["foto_profil"] !== ""): ?>

                                <img
                                    src="<?= htmlspecialchars($userData["foto_profil"], ENT_QUOTES, "UTF-8") ?>"
                                    alt="Foto Profil"
                                    class="avatar-large-img"
                                >

                            <?php else: ?>

                                <div class="avatar-large-circle">
                                    <?= htmlspecialchars($initials, ENT_QUOTES, "UTF-8") ?>
                                </div>

                            <?php endif; ?>

                            <h3 class="user-display-name">
                                <?= htmlspecialchars($userData["nama"], ENT_QUOTES, "UTF-8") ?>
                            </h3>

                            <span class="user-display-role">
                                <?= htmlspecialchars($userData["role"] . " | " . $userData["prodi"], ENT_QUOTES, "UTF-8") ?>
                            </span>

                            <form
                                action="pengaturan.php"
                                method="POST"
                                enctype="multipart/form-data"
                                id="avatarUploadForm"
                            >
                                <input type="hidden" name="action" value="upload_avatar">

                                <input
                                    type="file"
                                    id="fotoProfilInput"
                                    name="foto_profil"
                                    accept="image/jpeg,image/png,image/webp"
                                    style="display:none;"
                                >

                                <button
                                    type="button"
                                    class="btn-change-photo"
                                    id="btnPickPhoto"
                                >
                                    Ganti Foto Profil
                                </button>
                            </form>

                        </div>

                        <!-- CARD 2: PREFERENSI NOTIFIKASI -->
                        <div class="settings-card">

                            <h3 class="card-subtitle">Preferensi Notifikasi</h3>

                            <div class="toggle-list">

                                <div class="toggle-item">
                                    <span class="toggle-label">Email pengingat jadwal</span>

                                    <label class="switch">
                                        <input
                                            type="checkbox"
                                            name="email_reminder"
                                            form="profilePrefsForm"
                                            value="1"
                                            <?= (int) $prefs["email_reminder"] === 1 ? "checked" : "" ?>
                                        >
                                        <span class="slider"></span>
                                    </label>
                                </div>

                                <div class="toggle-item">
                                    <span class="toggle-label">Notifikasi status booking</span>

                                    <label class="switch">
                                        <input
                                            type="checkbox"
                                            name="booking_status"
                                            form="profilePrefsForm"
                                            value="1"
                                            <?= (int) $prefs["booking_status"] === 1 ? "checked" : "" ?>
                                        >
                                        <span class="slider"></span>
                                    </label>
                                </div>

                                <div class="toggle-item">
                                    <span class="toggle-label">Pengumuman laboratorium</span>

                                    <label class="switch">
                                        <input
                                            type="checkbox"
                                            name="lab_announcement"
                                            form="profilePrefsForm"
                                            value="1"
                                            <?= (int) $prefs["lab_announcement"] === 1 ? "checked" : "" ?>
                                        >
                                        <span class="slider"></span>
                                    </label>
                                </div>

                            </div>

                            <div class="form-action-right" style="margin-top: 18px;">
                                <button
                                    type="submit"
                                    form="profilePrefsForm"
                                    class="btn-save-pref"
                                >
                                    Simpan Preferensi
                                </button>
                            </div>

                        </div>

                        <!-- CARD 3: NOTICE LOCK AKADEMIK -->
                        <div class="notice-lock-card">
                            <i class="fa-solid fa-lock icon-lock"></i>
                            <span>Data akademik terkunci oleh admin.</span>
                        </div>

                        <!-- CARD 4: LOGOUT -->
                        <div class="settings-card logout-card">

                            <div class="logout-text-box">
                                <h3>Sesi Akun</h3>
                                <p>Keluar dari akun ini.</p>
                            </div>

                            <a href="../logout.php" class="btn-logout js-logout-confirm">
                                Logout
                            </a>

                        </div>

                    </div>
                </div>

            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>

        </div>
    </div>

    <script src="../assets/js/main.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const btnPickPhoto = document.getElementById('btnPickPhoto');
            const fotoInput = document.getElementById('fotoProfilInput');
            const avatarForm = document.getElementById('avatarUploadForm');

            if (btnPickPhoto && fotoInput && avatarForm) {
                btnPickPhoto.addEventListener('click', function () {
                    fotoInput.click();
                });

                fotoInput.addEventListener('change', function () {
                    if (fotoInput.files && fotoInput.files.length > 0) {
                        avatarForm.submit();
                    }
                });
            }
        });
    </script>

</body>
</html>
