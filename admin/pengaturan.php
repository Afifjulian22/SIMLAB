<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";
require_once __DIR__ . "/../includes/operational_hours.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function settingsTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function settingsColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    if (settingsTableExists($conn, $table)) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

/** Pisahkan nilai "08.00 - 17.00" / "08:00 - 17:00" menjadi [08:00, 17:00] untuk input type=time. */
function settingTimeParts(string $raw): array
{
    if (preg_match('/(\d{1,2})[.:](\d{2})\s*-\s*(\d{1,2})[.:](\d{2})/', $raw, $m)) {
        return [
            sprintf("%02d:%02d", (int) $m[1], (int) $m[2]),
            sprintf("%02d:%02d", (int) $m[3], (int) $m[4]),
        ];
    }
    return ["", ""];
}

/** Label tanggal libur yang ramah dibaca, mis. 2026-08-17 -> 17 Agu 2026. */
function holidayLabel(string $raw): string
{
    $iso = opsParseHolidayDate($raw);
    if ($iso === null) {
        return $raw;
    }
    $months = ["Jan", "Feb", "Mar", "Apr", "Mei", "Jun", "Jul", "Agu", "Sep", "Okt", "Nov", "Des"];
    $ts = strtotime($iso);
    return (int) date("j", $ts) . " " . $months[(int) date("n", $ts) - 1] . " " . date("Y", $ts);
}

function settingsLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            actor_name VARCHAR(120) NOT NULL,
            aktivitas TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $uParam = $actorId > 0 ? $actorId : null;
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, actor_name, aktivitas) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("iss", $uParam, $actorName, $aktivitas);
        $stmt->execute();
        $stmt->close();
    }
}

$defaultConfig = [
    "durasi_maksimal" => "4",
    "batas_approval" => "24",
    "booking_maks" => "30 hari",
    "kuota_per_bulan" => "8",
    "minimal_peserta" => "5",
    "batas_pembatalan" => "12",
    "jam_senin_kamis" => "08.00 - 17.00",
    "status_senin_kamis" => "Normal",
    "jam_jumat" => "08.00 - 16.30",
    "status_jumat" => "Normal",
    "jam_sabtu" => "09.00 - 12.00",
    "status_sabtu" => "Terbatas",
    "jam_minggu" => "Tutup",
    "status_minggu" => "Tutup",
    "holidays" => ["17 Agu 2026", "25 Des 2026", "1 Jan 2027"],
];

$config = $defaultConfig;
$targetSettingsTable = null;

$adminFoto = (string) ($_SESSION["foto_profil"] ?? "");

if (isset($conn) && $conn instanceof mysqli) {
    $uCols = settingsColsSet($conn, "users");
    if (!isset($uCols["foto_profil"])) {
        $conn->query("ALTER TABLE users ADD COLUMN foto_profil VARCHAR(255) NULL");
        $uCols["foto_profil"] = true;
    }
    if ($adminId > 0 && !empty($uCols)) {
        $stA = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if ($stA) {
            $stA->bind_param("i", $adminId);
            $stA->execute();
            $rA = $stA->get_result()->fetch_assoc();
            $stA->close();
            if ($rA) {
                $adminName = (string) ($_SESSION["admin_nama"] ?? $rA["nama"] ?? $rA["nama_lengkap"] ?? $rA["name"] ?? $adminName);
                if ($adminFoto === "") {
                    $adminFoto = (string) ($rA["foto_profil"] ?? "");
                }
            }
        }
    }

    if (settingsTableExists($conn, "system_settings")) {
        $targetSettingsTable = "system_settings";
    } elseif (settingsTableExists($conn, "settings")) {
        $targetSettingsTable = "settings";
    } else {
        $conn->query("
            CREATE TABLE IF NOT EXISTS system_settings (
                setting_key VARCHAR(100) PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $targetSettingsTable = "system_settings";
    }

    if ($targetSettingsTable !== null) {
        $sCols = settingsColsSet($conn, $targetSettingsTable);
        if (isset($sCols["setting_key"]) && isset($sCols["setting_value"])) {
            $resS = $conn->query("SELECT setting_key, setting_value FROM `" . $conn->real_escape_string($targetSettingsTable) . "`");
            if ($resS) {
                while ($sr = $resS->fetch_assoc()) {
                    $k = (string) ($sr["setting_key"] ?? "");
                    $v = (string) ($sr["setting_value"] ?? "");
                    if ($k === "holidays_json") {
                        $decoded = json_decode($v, true);
                        if (is_array($decoded)) {
                            $config["holidays"] = array_values(array_filter(array_map("strval", $decoded)));
                        }
                    } elseif (array_key_exists($k, $config) && $k !== "holidays") {
                        $config[$k] = $v;
                    }
                }
            }
        } elseif (isset($sCols["key_name"]) && isset($sCols["val"])) {
            $resS = $conn->query("SELECT key_name, val FROM `" . $conn->real_escape_string($targetSettingsTable) . "`");
            if ($resS) {
                while ($sr = $resS->fetch_assoc()) {
                    $k = (string) ($sr["key_name"] ?? "");
                    $v = (string) ($sr["val"] ?? "");
                    if ($k === "holidays_json") {
                        $decoded = json_decode($v, true);
                        if (is_array($decoded)) {
                            $config["holidays"] = array_values(array_filter(array_map("strval", $decoded)));
                        }
                    } elseif (array_key_exists($k, $config) && $k !== "holidays") {
                        $config[$k] = $v;
                    }
                }
            }
        }
    }
}

// Samakan semua tanggal libur ke format YYYY-MM-DD agar mudah diolah.
$normalizedHolidays = [];
foreach ($config["holidays"] as $holidayRaw) {
    $iso = opsParseHolidayDate((string) $holidayRaw);
    if ($iso !== null && !in_array($iso, $normalizedHolidays, true)) {
        $normalizedHolidays[] = $iso;
    }
}
$config["holidays"] = $normalizedHolidays;

$flashMsg = "";
$flashType = "success";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "save_settings");
    $holidayError = false;

    if ($postAction === "upload_avatar") {
        $uploadOk = true;
        if (
            !isset($_FILES["foto_profil"]) ||
            (int) ($_FILES["foto_profil"]["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        ) {
            $flashMsg = "Silakan pilih file gambar terlebih dahulu.";
            $flashType = "error";
            $uploadOk = false;
        }

        if ($uploadOk) {
            $tmpPath = (string) $_FILES["foto_profil"]["tmp_name"];
            $sizeBytes = (int) $_FILES["foto_profil"]["size"];
            $allowedMime = ["image/jpeg" => "jpg", "image/png" => "png", "image/webp" => "webp"];
            $mime = function_exists("mime_content_type") ? (string) mime_content_type($tmpPath) : "";

            if (!isset($allowedMime[$mime])) {
                $flashMsg = "Format foto harus JPG, PNG, atau WEBP.";
                $flashType = "error";
                $uploadOk = false;
            } elseif ($sizeBytes > 2 * 1024 * 1024) {
                $flashMsg = "Ukuran foto maksimal 2 MB.";
                $flashType = "error";
                $uploadOk = false;
            }
        }

        if ($uploadOk && $adminId > 0 && isset($conn) && $conn instanceof mysqli) {
            $uploadDir = __DIR__ . "/../assets/uploads/avatars";
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0775, true);
            }
            $newFileName = "avatar_admin_" . $adminId . "_" . bin2hex(random_bytes(6)) . "." . $allowedMime[$mime];
            $destPath = $uploadDir . "/" . $newFileName;
            $relPath = "../assets/uploads/avatars/" . $newFileName;

            if (move_uploaded_file($tmpPath, $destPath)) {
                $stAv = $conn->prepare("UPDATE users SET foto_profil = ? WHERE id = ?");
                if ($stAv) {
                    $stAv->bind_param("si", $relPath, $adminId);
                    if ($stAv->execute()) {
                        $adminFoto = $relPath;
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
    } elseif ($postAction === "add_holiday") {
        $newHoliday = trim((string) ($_POST["new_holiday"] ?? ""));
        $holidayIso = opsParseHolidayDate($newHoliday);
        if ($holidayIso === null) {
            $flashMsg = "Pilih tanggal libur yang valid.";
            $flashType = "error";
            $holidayError = true;
        } elseif (in_array($holidayIso, $config["holidays"], true)) {
            $flashMsg = "Tanggal " . holidayLabel($holidayIso) . " sudah terdaftar.";
            $flashType = "error";
            $holidayError = true;
        } else {
            $config["holidays"][] = $holidayIso;
            $config["holidays"] = array_values($config["holidays"]);
        }
    } elseif ($postAction === "remove_holiday") {
        $remIdx = (int) ($_POST["holiday_index"] ?? -1);
        if ($remIdx >= 0 && isset($config["holidays"][$remIdx])) {
            unset($config["holidays"][$remIdx]);
            $config["holidays"] = array_values($config["holidays"]);
        }
    }

    $fieldsToSave = [
        "durasi_maksimal" => trim($_POST["durasi_maksimal"] ?? $config["durasi_maksimal"]),
        "batas_approval" => trim($_POST["batas_approval"] ?? $config["batas_approval"]),
        "booking_maks" => trim($_POST["booking_maks"] ?? $config["booking_maks"]),
        "kuota_per_bulan" => trim($_POST["kuota_per_bulan"] ?? $config["kuota_per_bulan"]),
        "minimal_peserta" => trim($_POST["minimal_peserta"] ?? $config["minimal_peserta"]),
        "batas_pembatalan" => trim($_POST["batas_pembatalan"] ?? $config["batas_pembatalan"]),
        "jam_senin_kamis" => trim($_POST["jam_senin_kamis"] ?? $config["jam_senin_kamis"]),
        "status_senin_kamis" => trim($_POST["status_senin_kamis"] ?? $config["status_senin_kamis"]),
        "jam_jumat" => trim($_POST["jam_jumat"] ?? $config["jam_jumat"]),
        "status_jumat" => trim($_POST["status_jumat"] ?? $config["status_jumat"]),
        "jam_sabtu" => trim($_POST["jam_sabtu"] ?? $config["jam_sabtu"]),
        "status_sabtu" => trim($_POST["status_sabtu"] ?? $config["status_sabtu"]),
        "jam_minggu" => trim($_POST["jam_minggu"] ?? $config["jam_minggu"]),
        "status_minggu" => trim($_POST["status_minggu"] ?? $config["status_minggu"]),
    ];

    // Jam operasional diisi lewat 2 input time (mulai & selesai).
    foreach (["jam_senin_kamis", "jam_jumat", "jam_sabtu", "jam_minggu"] as $jamKey) {
        $statusKey = str_replace("jam_", "status_", $jamKey);
        $statusPost = strtolower(trim((string) ($_POST[$statusKey] ?? ($config[$statusKey] ?? ""))));

        if (strpos($statusPost, "tutup") !== false) {
            $fieldsToSave[$jamKey] = "Tutup";
            continue;
        }

        $jamStart = trim((string) ($_POST[$jamKey . "_start"] ?? ""));
        $jamEnd = trim((string) ($_POST[$jamKey . "_end"] ?? ""));
        if (preg_match('/^\d{2}:\d{2}$/', $jamStart) && preg_match('/^\d{2}:\d{2}$/', $jamEnd) && $jamEnd > $jamStart) {
            $fieldsToSave[$jamKey] = str_replace(":", ".", $jamStart) . " - " . str_replace(":", ".", $jamEnd);
        }
    }

    foreach ($fieldsToSave as $fk => $fv) {
        if ($fv !== "") {
            $config[$fk] = $fv;
        }
    }

    if (isset($conn) && $conn instanceof mysqli && $targetSettingsTable !== null) {
        $sCols = settingsColsSet($conn, $targetSettingsTable);
        $toPersist = $fieldsToSave;
        $toPersist["holidays_json"] = json_encode($config["holidays"], JSON_UNESCAPED_UNICODE);

        if (isset($sCols["setting_key"]) && isset($sCols["setting_value"])) {
            $stUp = $conn->prepare("
                INSERT INTO `" . $conn->real_escape_string($targetSettingsTable) . "` (setting_key, setting_value)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
            ");
            if ($stUp) {
                foreach ($toPersist as $pk => $pv) {
                    $stUp->bind_param("ss", $pk, $pv);
                    $stUp->execute();
                }
                $stUp->close();
            }
        } elseif (isset($sCols["key_name"]) && isset($sCols["val"])) {
            $stUp = $conn->prepare("
                INSERT INTO `" . $conn->real_escape_string($targetSettingsTable) . "` (key_name, val)
                VALUES (?, ?)
                ON DUPLICATE KEY UPDATE val = VALUES(val)
            ");
            if ($stUp) {
                foreach ($toPersist as $pk => $pv) {
                    $stUp->bind_param("ss", $pk, $pv);
                    $stUp->execute();
                }
                $stUp->close();
            }
        }

        settingsLogActivity($conn, $adminId, $adminName, "Memperbarui konfigurasi pengaturan sistem laboratorium");
        if (!$holidayError && $postAction !== "upload_avatar") {
            $flashMsg = "Pengaturan sistem berhasil disimpan ke database.";
            $flashType = "success";
        }
    }
}

$active_menu = "pengaturan";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Pengaturan";
$search_action = "pengaturan.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Sistem - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-pengaturan.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        /* Tata letak pengaturan lebih ringkas & nyaman */
        .right-settings-column .settings-card {
            padding: 20px;
        }

        .right-settings-column .settings-card + .settings-card {
            margin-top: 0;
        }

        .holiday-chips-wrapper {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 12px;
        }

        .holiday-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #fef2f2;
            border: 1px solid #fecaca;
            color: #b91c1c;
            border-radius: 999px;
            padding: 6px 8px 6px 10px;
            font-size: 12px;
            font-weight: 700;
        }

        .holiday-chip .btn-remove-holiday {
            width: 18px;
            height: 18px;
            border: none;
            border-radius: 50%;
            background: #fee2e2;
            color: #b91c1c;
            font-size: 13px;
            line-height: 1;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .holiday-chip .btn-remove-holiday:hover {
            background: #fecaca;
        }

        .profile-photo-preview {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            margin-bottom: 14px;
        }

        .avatar-large-img {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #f5c400;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.12);
        }

        .avatar-large-circle {
            width: 72px;
            height: 72px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f5c400;
            color: #1f2937;
            font-size: 28px;
            font-weight: 800;
            border: 3px solid #ffffff;
            box-shadow: 0 3px 10px rgba(0, 0, 0, 0.12);
        }

        .profile-photo-preview strong {
            font-size: 14px;
            color: #1f2937;
        }

        .profile-photo-preview span {
            font-size: 12px;
            color: #9ca3af;
        }

        .btn-change-photo {
            width: 100%;
            height: 38px;
            border: 1px solid #f0d88f;
            border-radius: 8px;
            background: #fff7df;
            color: #946900;
            font-weight: 800;
            font-size: 12.5px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
        }

        .btn-change-photo:hover {
            background: #fce9b2;
        }

        /* Penyesuaian tampilan agar pengaturan lebih nyaman */
        .settings-main-grid {
            gap: 20px;
        }

        .settings-card {
            border: 1px solid #eceae4;
            box-shadow: 0 2px 10px rgba(17, 24, 39, 0.03);
            padding: 22px;
        }

        .card-head-title {
            margin-bottom: 16px;
        }

        .card-head-title h3 {
            font-size: 16px;
        }

        .form-group-admin input,
        .form-group-admin select {
            border-radius: 8px;
        }

        .form-group-admin input:focus,
        .form-group-admin select:focus,
        .holiday-add-row input:focus {
            border-color: #f5c400 !important;
            box-shadow: 0 0 0 3px rgba(245, 196, 0, 0.18);
            outline: none;
        }

        .hours-row {
            flex-wrap: wrap;
        }

        .hours-row .day-label {
            min-width: 110px;
            font-weight: 700;
        }

        @media (max-width: 900px) {
            .hours-row .day-label {
                width: 100%;
            }
        }

        /* Kartu sesi akun */
        .btn-logout-yellow {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            white-space: nowrap;
            background: #dc2626 !important;
            color: #ffffff !important;
        }

        .btn-logout-yellow:hover {
            background: #b91c1c !important;
        }

        .logout-settings-card .logout-text-box {
            min-width: 0;
        }

        @media (max-width: 640px) {
            .logout-settings-card {
                flex-direction: column;
                align-items: flex-start;
                gap: 12px;
            }
        }
    </style>
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="settings-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <form action="pengaturan.php" method="POST" enctype="multipart/form-data" class="settings-form" id="settingsMainForm">
                    <input type="hidden" name="action" id="settingsFormAction" value="save_settings">
                    <input type="hidden" name="holiday_index" id="holidayIndexInput" value="-1">

                    <div class="page-header-row">
                        <div class="header-text">
                            <h2>Pengaturan Sistem</h2>
                            <p>Konfigurasi operasional, aturan booking, dan hak akses.</p>
                        </div>
                        <button type="submit" class="btn-save-settings">
                            Simpan Pengaturan
                        </button>
                    </div>

                    <div class="settings-main-grid">
                        <!-- LEFT COLUMN: JAM OPERASIONAL & PERAN/AKSES -->
                        <div class="left-settings-column">
                            <!-- CARD 1: JAM OPERASIONAL -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Jam Operasional</h3>
                                    <p>Berlaku untuk seluruh laboratorium kecuali diatur khusus. Isi jam mulai dan jam selesai; pilih status Tutup untuk menonaktifkan.</p>
                                </div>

                                <div class="operating-hours-list">
                                    <div class="hours-row">
                                        <span class="day-label">Senin - Kamis</span>
                                        <?php $hSk = settingTimeParts((string) $config["jam_senin_kamis"]); ?>
                                        <div style="display:flex;align-items:center;gap:6px;flex:1;min-width:0;">
                                            <input type="time" name="jam_senin_kamis_start" class="hours-inline-input" value="<?= htmlspecialchars($hSk[0], ENT_QUOTES, "UTF-8") ?>">
                                            <span style="color:#9ca3af;font-weight:700;">&ndash;</span>
                                            <input type="time" name="jam_senin_kamis_end" class="hours-inline-input" value="<?= htmlspecialchars($hSk[1], ENT_QUOTES, "UTF-8") ?>">
                                        </div>
                                        <select name="status_senin_kamis" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_senin_kamis"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="hours-row">
                                        <span class="day-label">Jumat</span>
                                        <?php $hJ = settingTimeParts((string) $config["jam_jumat"]); ?>
                                        <div style="display:flex;align-items:center;gap:6px;flex:1;min-width:0;">
                                            <input type="time" name="jam_jumat_start" class="hours-inline-input" value="<?= htmlspecialchars($hJ[0], ENT_QUOTES, "UTF-8") ?>">
                                            <span style="color:#9ca3af;font-weight:700;">&ndash;</span>
                                            <input type="time" name="jam_jumat_end" class="hours-inline-input" value="<?= htmlspecialchars($hJ[1], ENT_QUOTES, "UTF-8") ?>">
                                        </div>
                                        <select name="status_jumat" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_jumat"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="hours-row">
                                        <span class="day-label">Sabtu</span>
                                        <?php $hSab = settingTimeParts((string) $config["jam_sabtu"]); ?>
                                        <div style="display:flex;align-items:center;gap:6px;flex:1;min-width:0;">
                                            <input type="time" name="jam_sabtu_start" class="hours-inline-input" value="<?= htmlspecialchars($hSab[0], ENT_QUOTES, "UTF-8") ?>">
                                            <span style="color:#9ca3af;font-weight:700;">&ndash;</span>
                                            <input type="time" name="jam_sabtu_end" class="hours-inline-input" value="<?= htmlspecialchars($hSab[1], ENT_QUOTES, "UTF-8") ?>">
                                        </div>
                                        <select name="status_sabtu" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_sabtu"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="hours-row">
                                        <span class="day-label">Minggu / Libur</span>
                                        <?php $hMin = settingTimeParts((string) $config["jam_minggu"]); ?>
                                        <div style="display:flex;align-items:center;gap:6px;flex:1;min-width:0;">
                                            <input type="time" name="jam_minggu_start" class="hours-inline-input" value="<?= htmlspecialchars($hMin[0], ENT_QUOTES, "UTF-8") ?>">
                                            <span style="color:#9ca3af;font-weight:700;">&ndash;</span>
                                            <input type="time" name="jam_minggu_end" class="hours-inline-input" value="<?= htmlspecialchars($hMin[1], ENT_QUOTES, "UTF-8") ?>">
                                        </div>
                                        <select name="status_minggu" class="hours-inline-select">
                                            <?php foreach (["Normal", "Terbatas", "Tutup"] as $stOpt): ?>
                                                <option value="<?= $stOpt ?>" <?= $config["status_minggu"] === $stOpt ? "selected" : "" ?>><?= $stOpt ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- CARD 2: PERAN & HAK AKSES -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Peran &amp; Hak Akses</h3>
                                </div>

                                <div class="roles-permission-list">
                                    <div class="role-item">
                                        <strong class="role-name">Administrator</strong>
                                        <span class="role-access">Akses penuh</span>
                                    </div>
                                    <div class="role-item">
                                        <strong class="role-name">Koordinator Lab</strong>
                                        <span class="role-access">Approval &amp; laporan</span>
                                    </div>
                                    <div class="role-item">
                                        <strong class="role-name">Mahasiswa / Dosen</strong>
                                        <span class="role-access">Booking &amp; logbook</span>
                                    </div>
                                </div>
                            </div>


                        </div>

                        <!-- RIGHT COLUMN: HARI LIBUR, PROFIL & SESI AKUN -->
                        <div class="right-settings-column">
                            <!-- CARD 1: HARI LIBUR AKADEMIK -->
                            <div class="settings-card">
                                <div class="card-head-title">
                                    <h3>Hari Libur Akademik</h3>
                                    <p>Pilih tanggal libur. Booking ditolak dan kalender user ditandai merah.</p>
                                </div>

                                <div class="holiday-chips-wrapper">
                                    <?php if (empty($config["holidays"])): ?>
                                        <span style="color:#9ca3af;font-size:12.5px;">Belum ada tanggal libur.</span>
                                    <?php endif; ?>
                                    <?php foreach ($config["holidays"] as $idx => $hDate): ?>
                                        <span class="holiday-chip">
                                            <i class="fa-regular fa-calendar-xmark" style="color:#dc2626;"></i>
                                            <span><?= htmlspecialchars(holidayLabel((string) $hDate), ENT_QUOTES, "UTF-8") ?></span>
                                            <button type="button" class="btn-remove-holiday" data-idx="<?= (int) $idx ?>" title="Hapus tanggal">&times;</button>
                                        </span>
                                    <?php endforeach; ?>
                                </div>

                                <div class="holiday-add-row" style="display:flex;gap:8px;align-items:center;">
                                    <input type="date" name="new_holiday" id="newHolidayInput" style="flex:1;min-width:0;height:38px;padding:0 10px;border:1px solid #e5e7eb;border-radius:8px;font-family:inherit;font-size:12.5px;">
                                    <button type="button" class="btn-add-holiday" id="btnAddHoliday" style="height:38px;padding:0 14px;border:none;border-radius:8px;background:#f5c400;color:#1f2937;font-weight:800;font-size:12.5px;cursor:pointer;white-space:nowrap;">
                                        <i class="fa-solid fa-plus"></i> Tambah
                                    </button>
                                </div>
                            </div>

                            <!-- CARD 3: GANTI PROFIL -->
                            <div class="settings-card profile-photo-card">
                                <div class="card-head-title">
                                    <h3>Ganti Profil</h3>
                                    <p>Foto profil akan tampil di navbar dan sidebar.</p>
                                </div>
                                <div class="profile-photo-preview">
                                    <?php if ($adminFoto !== ""): ?>
                                        <img src="<?= htmlspecialchars($adminFoto, ENT_QUOTES, 'UTF-8') ?>" alt="Foto Profil Admin" class="avatar-large-img">
                                    <?php else: ?>
                                        <div class="avatar-large-circle"><?= htmlspecialchars(strtoupper(substr($adminName, 0, 1)), ENT_QUOTES, 'UTF-8') ?></div>
                                    <?php endif; ?>
                                    <strong><?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?></strong>
                                    <span>Administrator</span>
                                </div>
                                <input type="file" name="foto_profil" id="adminFotoInput" accept="image/jpeg,image/png,image/webp" style="display:none;">
                                <button type="button" class="btn-change-photo" id="btnPickAdminPhoto">
                                    <i class="fa-regular fa-image"></i> Ganti Foto Profil
                                </button>
                                <small style="display:block;color:#9ca3af;font-size:11px;margin-top:8px;">JPG, PNG, atau WEBP &bull; maks 2 MB</small>
                            </div>
                            <!-- CARD 4: SESI AKUN -->
                            <div class="settings-card logout-settings-card">
                                <div class="logout-text-box">
                                    <h3>Sesi Akun</h3>
                                    <p>Keluar dari akun administrator.</p>
                                </div>
                                <a href="../logout.php" class="btn-logout-yellow js-logout-confirm">
                                    <i class="fa-solid fa-right-from-bracket"></i> Logout
                                </a>
                            </div>

                        </div>
                    </div>
                </form>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const form = document.getElementById('settingsMainForm');
            const actionInput = document.getElementById('settingsFormAction');
            const holidayIdxInput = document.getElementById('holidayIndexInput');
            const newHolidayInput = document.getElementById('newHolidayInput');
            const btnAddHoliday = document.getElementById('btnAddHoliday');

            if (btnAddHoliday && form && actionInput && newHolidayInput) {
                btnAddHoliday.addEventListener('click', function () {
                    if (newHolidayInput.value.trim() === '') {
                        newHolidayInput.focus();
                        return;
                    }
                    actionInput.value = 'add_holiday';
                    form.submit();
                });
            }

            document.querySelectorAll('.btn-remove-holiday').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!form || !actionInput || !holidayIdxInput) return;
                    holidayIdxInput.value = btn.getAttribute('data-idx') || '-1';
                    actionInput.value = 'remove_holiday';
                    form.submit();
                });
            });

            const adminFotoInput = document.getElementById('adminFotoInput');
            const btnPickAdminPhoto = document.getElementById('btnPickAdminPhoto');
            if (btnPickAdminPhoto && adminFotoInput) {
                btnPickAdminPhoto.addEventListener('click', function () {
                    adminFotoInput.click();
                });
                adminFotoInput.addEventListener('change', function () {
                    if (adminFotoInput.files && adminFotoInput.files.length > 0) {
                        actionInput.value = 'upload_avatar';
                        form.submit();
                    }
                });
            }
        });
    </script>
</body>
</html>