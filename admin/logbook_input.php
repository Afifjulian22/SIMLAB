<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function logInputColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($chk && $chk->num_rows > 0) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

function logInputRecordActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

$activityOptions = [];

if (isset($conn) && $conn instanceof mysqli) {
    $uCols = logInputColsSet($conn, "users");
    if ($adminId > 0 && !empty($uCols)) {
        $stA = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if ($stA) {
            $stA->bind_param("i", $adminId);
            $stA->execute();
            $rA = $stA->get_result()->fetch_assoc();
            $stA->close();
            if ($rA) {
                $adminName = (string) ($_SESSION["admin_nama"] ?? $rA["nama"] ?? $rA["nama_lengkap"] ?? $rA["name"] ?? $adminName);
            }
        }
    }

    $bCols = logInputColsSet($conn, "bookings");
    $lCols = logInputColsSet($conn, "labs");
    if (!empty($bCols)) {
        $joinU = (isset($bCols["user_id"]) && !empty($uCols)) ? "LEFT JOIN users u ON b.user_id = u.id" : "";
        $joinL = (isset($bCols["lab_id"]) && !empty($lCols)) ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";

        $kodeExpr = isset($bCols["kode_booking"]) ? "COALESCE(NULLIF(b.kode_booking, ''), CONCAT('BKG-', b.id))" : "CONCAT('BKG-', b.id)";
        $pemohonExpr = isset($bCols["nama_peminjam"])
            ? "COALESCE(NULLIF(b.nama_peminjam, ''), u.nama, 'Civitas Akademika')"
            : (isset($uCols["nama"]) ? "COALESCE(u.nama, 'Civitas Akademika')" : "'Civitas Akademika'");
        $labExpr = isset($lCols["nama_lab"]) ? "COALESCE(l.nama_lab, 'Laboratorium')" : "'Laboratorium'";
        $tglExpr = isset($bCols["tanggal_booking"]) ? "b.tanggal_booking" : (isset($bCols["tanggal_mulai"]) ? "b.tanggal_mulai" : "CURDATE()");

        $sqlAct = "
            SELECT
                b.id,
                {$kodeExpr} AS kode_ref,
                {$pemohonExpr} AS pemohon,
                {$labExpr} AS nama_lab,
                {$tglExpr} AS tgl_pakai
            FROM bookings b
            {$joinU}
            {$joinL}
            ORDER BY b.id DESC
            LIMIT 50
        ";
        $rAct = $conn->query($sqlAct);
        if ($rAct) {
            while ($ar = $rAct->fetch_assoc()) {
                $kodeVal = (string) ($ar["kode_ref"] ?? ("BKG-" . ($ar["id"] ?? 0)));
                $tglFmt = !empty($ar["tgl_pakai"]) ? date("d M Y", strtotime((string) $ar["tgl_pakai"])) : "-";
                $labelVal = $kodeVal . "   " . ($ar["pemohon"] ?? "-") . " · " . ($ar["nama_lab"] ?? "-") . " · " . $tglFmt;
                $activityOptions[] = [
                    "value" => $kodeVal,
                    "label" => $labelVal,
                ];
            }
        }
    }

    $alCols = logInputColsSet($conn, "activity_logs");
    if (!empty($alCols)) {
        $rAl = $conn->query("SELECT id, actor_name, aktivitas, created_at FROM activity_logs ORDER BY id DESC LIMIT 30");
        if ($rAl) {
            while ($lr = $rAl->fetch_assoc()) {
                $lCode = "LOG-" . str_pad((string) ($lr["id"] ?? 0), 4, "0", STR_PAD_LEFT);
                $tglFmt = !empty($lr["created_at"]) ? date("d M Y", strtotime((string) $lr["created_at"])) : "-";
                $actShort = mb_substr((string) ($lr["aktivitas"] ?? "Aktivitas"), 0, 48);
                $activityOptions[] = [
                    "value" => $lCode,
                    "label" => $lCode . "   " . ($lr["actor_name"] ?? "Admin") . " · " . $actShort . " · " . $tglFmt,
                ];
            }
        }
    }
}

$selectedAct = trim($_POST["aktivitas_terkait"] ?? ($_GET["ref"] ?? (!empty($activityOptions) ? $activityOptions[0]["value"] : "L06-001")));
$selectedCategory = trim($_POST["kategori_catatan"] ?? "Catatan pribadi");
if (!in_array($selectedCategory, ["Catatan pribadi", "Kondisi lab", "Tindak lanjut"], true)) {
    $selectedCategory = "Catatan pribadi";
}
$catatanText = trim($_POST["catatan_admin"] ?? "");

$flashMsg = "";
$flashType = "error";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if ($catatanText === "") {
        $flashMsg = "Catatan admin wajib diisi sebelum menyimpan.";
        $flashType = "error";
    } elseif (mb_strlen($catatanText) > 1000) {
        $flashMsg = "Catatan admin maksimal 1.000 karakter.";
        $flashType = "error";
    } else {
        if ($flashMsg === "") {
            if (isset($conn) && $conn instanceof mysqli) {
                $ringkasCatatan = mb_substr($catatanText, 0, 120);
                logInputRecordActivity(
                    $conn,
                    $adminId,
                    $adminName,
                    "[{$selectedCategory}] Catatan logbook {$selectedAct}: {$ringkasCatatan}"
                );
            }

            header("Location: logbook.php?status=admin&q=" . urlencode($selectedAct));
            exit;
        }
    }
}

$active_menu = "logbook";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Persetujuan" => "persetujuan.php", "Logbook" => "logbook.php"];
$breadcrumb_current = "Input";
$search_action = "logbook_input.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Input Laporan Logbook - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook-input.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="input-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Input Laporan Logbook</h2>
                        <p>Tambahkan catatan admin pada aktivitas yang sudah tercatat.</p>
                    </div>
                    <a href="logbook.php" class="btn-back">Kembali</a>
                </div>

                <form action="logbook_input.php" method="POST" enctype="multipart/form-data" class="input-logbook-grid" id="logbookInputForm">
                    <input type="hidden" name="kategori_catatan" id="kategoriCatatanInput" value="<?= htmlspecialchars($selectedCategory, ENT_QUOTES, "UTF-8") ?>">

                    <div class="left-form-column">
                        <div class="form-card">
                            <div class="form-group-admin">
                                <label for="aktivitas_terkait">Aktivitas terkait</label>
                                <select id="aktivitas_terkait" name="aktivitas_terkait" class="select-activity">
                                    <?php if (!empty($activityOptions)): ?>
                                        <?php foreach ($activityOptions as $opt): ?>
                                            <option value="<?= htmlspecialchars((string) $opt["value"], ENT_QUOTES, "UTF-8") ?>" <?= $selectedAct === (string) $opt["value"] ? "selected" : "" ?>>
                                                <?= htmlspecialchars((string) $opt["label"], ENT_QUOTES, "UTF-8") ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="L06-001" <?= $selectedAct === "L06-001" ? "selected" : "" ?>>L06-001 &nbsp; Ahmad Fauzi &middot; Lab Biologi Dasar &middot; 24 Mei 2024</option>
                                    <?php endif; ?>
                                </select>
                            </div>

                            <div class="form-group-admin">
                                <label>Kategori catatan</label>
                                <div class="chips-category-group" id="categoryChipsGroup">
                                    <?php foreach (["Catatan pribadi", "Kondisi lab", "Tindak lanjut"] as $catItem): ?>
                                        <button type="button" class="chip-category <?= $selectedCategory === $catItem ? "active" : "" ?>" data-category="<?= htmlspecialchars($catItem, ENT_QUOTES, "UTF-8") ?>">
                                            <?= htmlspecialchars($catItem, ENT_QUOTES, "UTF-8") ?>
                                        </button>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="form-group-admin">
                                <div class="label-row-flex">
                                    <label for="catatan_admin">Catatan Admin</label>
                                    <span class="required-tag">wajib diisi</span>
                                </div>
                                <textarea id="catatan_admin" name="catatan_admin" rows="5" maxlength="1000" placeholder="Tuliskan kondisi aktual, temuan, atau tindak lanjut yang perlu diketahui tim lab.&#10;Contoh: mikroskop no. 4 perlu kalibrasi sebelum sesi berikutnya." required><?= htmlspecialchars($catatanText, ENT_QUOTES, "UTF-8") ?></textarea>
                                <span class="char-count" id="charCounter"><?= mb_strlen($catatanText) ?> / 1.000 karakter</span>
                            </div>

                            <div class="form-actions-footer">
                                <div class="buttons-inline">
                                    <button type="submit" class="btn-save-note">Simpan Catatan</button>
                                    <a href="logbook.php" class="btn-cancel-note">Batal</a>
                                </div>
                                <span class="note-foot-text" id="noteTargetFoot">Catatan akan menempel pada logbook <?= htmlspecialchars($selectedAct, ENT_QUOTES, "UTF-8") ?>.</span>
                            </div>
                        </div>
                    </div>

                    <div class="right-sidebar-column">
                        <div class="guide-card">
                            <h3>Panduan pengisian</h3>
                            <ol class="guide-steps-list">
                                <li>Catat kondisi nyata saat aktivitas berlangsung.</li>
                                <li>Sebutkan kode alat bila ada kerusakan.</li>
                                <li>Gunakan &ldquo;Tindak lanjut&rdquo; untuk hal yang butuh aksi.</li>
                                <li>Pilih &ldquo;Hanya admin&rdquo; untuk catatan sensitif.</li>
                            </ol>
                            <div class="help-link-box">
                                <strong>Butuh bantuan?</strong>
                                <a href="logbook.php">Kembali ke daftar logbook</a>
                            </div>
                        </div>

                        <div class="auto-logbook-card">
                            <h4>Logbook otomatis</h4>
                            <p>Jam check-in/out tercatat sistem.<br>Catatan admin melengkapi data tersebut.</p>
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
            const chips = document.querySelectorAll('.chip-category');
            const catInput = document.getElementById('kategoriCatatanInput');
            const textarea = document.getElementById('catatan_admin');
            const charCounter = document.getElementById('charCounter');
            const actSelect = document.getElementById('aktivitas_terkait');
            const noteTargetFoot = document.getElementById('noteTargetFoot');

            chips.forEach(function (chip) {
                chip.addEventListener('click', function () {
                    chips.forEach(function (c) { c.classList.remove('active'); });
                    chip.classList.add('active');
                    if (catInput) {
                        catInput.value = chip.getAttribute('data-category') || 'Catatan pribadi';
                    }
                });
            });

            if (textarea && charCounter) {
                const updateCount = function () {
                    const len = textarea.value.length;
                    charCounter.textContent = len.toLocaleString('id-ID') + ' / 1.000 karakter';
                };
                textarea.addEventListener('input', updateCount);
            }

            if (actSelect && noteTargetFoot) {
                actSelect.addEventListener('change', function () {
                    noteTargetFoot.textContent = 'Catatan akan menempel pada logbook ' + actSelect.value + '.';
                });
            }
        });
    </script>
</body>
</html>