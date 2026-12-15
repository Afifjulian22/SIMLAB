<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login untuk mengatur suara.";
    header("Location: login.php");
    exit;
}

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$isAdmin = $role === "admin";

/* Pastikan kolom suara tersedia */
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

$defaultNotif = "assets/uploads/notif/notification-default.mp3";
$defaultBack = "assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3";

function soundFiles(string $dir): array
{
    $files = [];
    $handle = @opendir($dir);
    if ($handle) {
        while (($file = readdir($handle)) !== false) {
            if (preg_match('/\.mp3$/i', $file)) $files[] = $file;
        }
        closedir($handle);
    }
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);
    return $files;
}

function soundSrc(string $relative): string
{
    $parts = explode("/", $relative);
    $parts[count($parts) - 1] = rawurlencode($parts[count($parts) - 1]);
    return implode("/", $parts);
}

$notifFiles = soundFiles(__DIR__ . "/assets/uploads/notif");
$backFiles = soundFiles(__DIR__ . "/assets/uploads/backsound");

$currentNotif = (string) ($_SESSION["notif_sound"] ?? $defaultNotif);
if ($currentNotif === "") $currentNotif = $defaultNotif;

$currentBack = (string) ($_SESSION["backsound"] ?? $defaultBack);
if ($currentBack === "") $currentBack = $defaultBack;

$backEnabled = (int) ($_SESSION["backsound_enabled"] ?? 0) === 1;

$flashMsg = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $action = trim((string) ($_POST["action"] ?? ""));

    if ($action === "save_notif") {
        $picked = basename(trim((string) ($_POST["suara"] ?? "")));
        if (!in_array($picked, $notifFiles, true)) {
            $flashMsg = "Pilihan suara notifikasi tidak valid.";
        } else {
            $rel = "assets/uploads/notif/" . $picked;
            $st = $conn->prepare("UPDATE users SET notif_sound = ? WHERE id = ?");
            if ($st) {
                $st->bind_param("si", $rel, $userId);
                $st->execute();
                $st->close();
                $_SESSION["notif_sound"] = $rel;
                $currentNotif = $rel;
                $flashMsg = "Suara notifikasi berhasil disimpan.";
            } else {
                $flashMsg = "Gagal menyimpan suara notifikasi.";
            }
        }
    } elseif ($action === "save_backsound") {
        $picked = basename(trim((string) ($_POST["backsound"] ?? "")));
        if (!in_array($picked, $backFiles, true)) {
            $flashMsg = "Pilihan backsound tidak valid.";
        } else {
            $rel = "assets/uploads/backsound/" . $picked;
            $enabled = isset($_POST["backsound_enabled"]) ? 1 : 0;
            $st = $conn->prepare("UPDATE users SET backsound = ?, backsound_enabled = ? WHERE id = ?");
            if ($st) {
                $st->bind_param("sii", $rel, $enabled, $userId);
                $st->execute();
                $st->close();
                $_SESSION["backsound"] = $rel;
                $_SESSION["backsound_enabled"] = $enabled;
                $currentBack = $rel;
                $backEnabled = $enabled === 1;
                $flashMsg = "Backsound berhasil disimpan.";
            } else {
                $flashMsg = "Gagal menyimpan backsound.";
            }
        }
    }
}

$active_menu = "pengaturan";
$breadcrumb_parent = $isAdmin
    ? ["Dashboard" => "admin/dashboard.php"]
    : ["Dashboard" => "user/dashboard.php"];
$breadcrumb_current = "Pengaturan Suara";
$search_action = $isAdmin ? "admin/pengaturan.php" : "user/pengaturan.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Suara - SIMLAB SAINTEK</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/sidebar.css">
    <link rel="stylesheet" href="assets/css/tema-opsi-b.css?v=3">
    <style>
        .sound-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 20px;
            max-width: 1000px;
        }

        .sound-card {
            background: #fff;
            border: 1px solid #eceae4;
            border-radius: 14px;
            padding: 22px;
            box-shadow: 0 2px 10px rgba(17, 24, 39, 0.03);
        }

        .sound-card-head {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 6px;
        }

        .sound-card-head i {
            width: 34px;
            height: 34px;
            border-radius: 9px;
            background: #fff7df;
            color: #b45309;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .sound-card h3 {
            margin: 0;
            font-size: 17px;
            color: #1f2937;
        }

        .sound-card > p {
            margin: 0 0 16px 0;
            font-size: 12.5px;
            line-height: 1.6;
            color: #6b7280;
        }

        .sound-list {
            display: grid;
            gap: 8px;
            margin-bottom: 16px;
        }

        .sound-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }

        .sound-item:hover {
            background: #fffdf7;
        }

        .sound-item.active {
            border-color: #f5c400;
            background: #fffbeb;
        }

        .sound-item input {
            accent-color: #d99c00;
            flex-shrink: 0;
        }

        .sound-item span {
            flex: 1;
            min-width: 0;
            font-size: 12.5px;
            font-weight: 600;
            color: #374151;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .sound-item button {
            width: 30px;
            height: 30px;
            min-width: 30px;
            border: none;
            border-radius: 8px;
            background: #f5f5f4;
            color: #4b5563;
            cursor: pointer;
        }

        .sound-toggle {
            display: flex;
            align-items: center;
            gap: 9px;
            margin-bottom: 14px;
            font-size: 12.5px;
            font-weight: 700;
            color: #374151;
        }

        .sound-toggle input {
            width: 16px;
            height: 16px;
            accent-color: #d99c00;
        }

        .btn-simpan-suara {
            width: 100%;
            height: 40px;
            border: none;
            border-radius: 9px;
            background: #f5c400;
            color: #1f2937;
            font-weight: 800;
            font-size: 13px;
            cursor: pointer;
        }

        .btn-simpan-suara:hover {
            background: #e0b200;
        }

        @media (max-width: 900px) {
            .sound-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="app-layout">
    <?php if ($isAdmin): ?>
        <?php require_once __DIR__ . "/includes/admin_sidebar.php"; ?>
    <?php else: ?>
        <?php require_once __DIR__ . "/includes/user_sidebar.php"; ?>
    <?php endif; ?>

    <div class="main-wrapper">
        <?php if ($isAdmin): ?>
            <?php require_once __DIR__ . "/includes/admin_navbar.php"; ?>
        <?php else: ?>
            <?php require_once __DIR__ . "/includes/user_navbar.php"; ?>
        <?php endif; ?>

        <main class="content-body">
            <?php if ($flashMsg !== ""): ?>
                <div class="kelola-flash is-success" role="alert" style="margin-bottom:16px;">
                    <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <div class="page-header-row">
                <div>
                    <h2>Pengaturan Suara</h2>
                    <p>Atur suara notifikasi dan backsound sesuai preferensi Anda.</p>
                </div>
            </div>

            <div class="sound-grid">
                <div class="sound-card">
                    <div class="sound-card-head">
                        <i class="fa-solid fa-bell"></i>
                        <h3>Suara Notifikasi</h3>
                    </div>
                    <p>Berbunyi saat booking disetujui, ditolak, atau ada booking baru.</p>

                    <form method="POST" action="suara_notifikasi.php">
                        <input type="hidden" name="action" value="save_notif">
                        <div class="sound-list">
                            <?php foreach ($notifFiles as $file): ?>
                                <?php $rel = "assets/uploads/notif/" . $file; ?>
                                <label class="sound-item <?= $currentNotif === $rel ? 'active' : '' ?>">
                                    <input type="radio" name="suara" value="<?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?>" <?= $currentNotif === $rel ? 'checked' : '' ?>>
                                    <span><?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?></span>
                                    <button type="button" title="Dengarkan" onclick="dengar('<?= htmlspecialchars(soundSrc($rel), ENT_QUOTES, 'UTF-8') ?>')">
                                        <i class="fa-solid fa-play"></i>
                                    </button>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn-simpan-suara">
                            <i class="fa-solid fa-check"></i> Simpan Suara Notifikasi
                        </button>
                    </form>
                </div>

                <div class="sound-card">
                    <div class="sound-card-head">
                        <i class="fa-solid fa-music"></i>
                        <h3>Backsound</h3>
                    </div>
                    <p>Musik latar yang diputar saat Anda membuka halaman.</p>

                    <form method="POST" action="suara_notifikasi.php">
                        <input type="hidden" name="action" value="save_backsound">
                        <label class="sound-toggle">
                            <input type="checkbox" name="backsound_enabled" value="1" <?= $backEnabled ? 'checked' : '' ?>>
                            Aktifkan backsound otomatis
                        </label>
                        <div class="sound-list">
                            <?php foreach ($backFiles as $file): ?>
                                <?php $rel = "assets/uploads/backsound/" . $file; ?>
                                <label class="sound-item <?= $currentBack === $rel ? 'active' : '' ?>">
                                    <input type="radio" name="backsound" value="<?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?>" <?= $currentBack === $rel ? 'checked' : '' ?>>
                                    <span><?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?></span>
                                    <button type="button" title="Dengarkan" onclick="dengar('<?= htmlspecialchars(soundSrc($rel), ENT_QUOTES, 'UTF-8') ?>')">
                                        <i class="fa-solid fa-play"></i>
                                    </button>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn-simpan-suara">
                            <i class="fa-solid fa-check"></i> Simpan Backsound
                        </button>
                    </form>
                </div>
            </div>
        </main>

        <footer class="main-footer">
            <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
        </footer>
    </div>
</div>

<audio id="previewSuara"></audio>
<script>
function dengar(path) {
    const a = document.getElementById('previewSuara');
    a.src = path;
    const p = a.play();
    if (p && typeof p.catch === 'function') p.catch(function () {});
}
</script>
</body>
</html>
