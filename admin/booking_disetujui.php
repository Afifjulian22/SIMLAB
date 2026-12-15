<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function approvedTableExists(mysqli $conn, string $table): bool
{
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    return $chk && $chk->num_rows > 0;
}

function approvedColsSet(mysqli $conn, string $table): array
{
    $cols = [];
    if (approvedTableExists($conn, $table)) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

/**
 * Membangun ekspresi SQL COALESCE hanya dari kandidat kolom yang benar-benar ada.
 * Format kandidat: "b.nama_peminjam" atau literal string seperti "'Mitra Saintek'".
 */
function approvedCoalesceExpr(array $candidates, array $bCols, array $uCols, array $lCols, string $fallback = "'-'"): string
{
    $parts = [];
    foreach ($candidates as $cand) {
        if (preg_match('/^([bul])\.([a-z0-9_]+)$/i', $cand, $m)) {
            $alias = strtolower($m[1]);
            $col = strtolower($m[2]);
            $map = $alias === "b" ? $bCols : ($alias === "u" ? $uCols : $lCols);
            if (isset($map[$col])) {
                $parts[] = "NULLIF({$alias}.`{$col}`, '')";
            }
        } elseif (str_starts_with(trim($cand), "'") && str_ends_with(trim($cand), "'")) {
            $parts[] = $cand;
        }
    }
    $parts[] = $fallback;
    return "COALESCE(" . implode(", ", $parts) . ")";
}

function approvedLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

$reqKode = trim($_GET["kode"] ?? ($_POST["kode_booking"] ?? ""));
$reqId = (int) ($_GET["id"] ?? ($_POST["booking_id"] ?? 0));

$bookingData = [
    "id" => 0,
    "kode_booking" => "BKG-2026-031",
    "keperluan" => "Kunjungan Riset Mitra",
    "mitra" => "PT BioTech Nusa",
    "pic_nama" => "Rina Wijaya",
    "pic_email" => "rina@biotech.co.id",
    "lab_nama" => "Lab Kimia Dasar - Ruang 103",
    "tanggal_fmt" => "25 Okt 2026",
    "slot_fmt" => "10.00 - 12.00 WIB",
    "peserta_fmt" => "20 orang",
    "status_label" => "DISETUJUI OTOMATIS",
    "created_fmt" => "2 Nov 2026, 09.12",
    "ticket_fmt" => "2 Nov 2026, 09.13",
];

if (isset($conn) && $conn instanceof mysqli) {
    $uCols = approvedColsSet($conn, "users");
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

    $bCols = approvedColsSet($conn, "bookings");
    if (!empty($bCols)) {
        $lCols = approvedColsSet($conn, "labs");
        $joinU = (isset($bCols["user_id"]) && !empty($uCols)) ? "LEFT JOIN users u ON b.user_id = u.id" : "";
        $joinL = (isset($bCols["lab_id"]) && !empty($lCols)) ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";

        $kodeExpr = isset($bCols["kode_booking"])
            ? "COALESCE(NULLIF(b.`kode_booking`, ''), CONCAT('BKG-2026-', LPAD(b.`id`, 3, '0')))"
            : "CONCAT('BKG-2026-', LPAD(b.`id`, 3, '0'))";

        if (isset($lCols["nama_lab"]) && isset($lCols["lokasi"])) {
            $labExpr = "COALESCE(NULLIF(CONCAT(COALESCE(l.`nama_lab`, ''), ' - ', COALESCE(l.`lokasi`, '')), ' - '), l.`nama_lab`, 'Laboratorium')";
        } elseif (isset($lCols["nama_lab"])) {
            $labExpr = "COALESCE(NULLIF(l.`nama_lab`, ''), 'Laboratorium')";
        } else {
            $labExpr = "'Laboratorium'";
        }

        $pemohonExpr = approvedCoalesceExpr(
            ["b.nama_peminjam", "b.peminjam", "b.nama_mitra", "b.pic", "u.nama", "u.nama_lengkap", "u.name"],
            $bCols,
            $uCols,
            $lCols,
            "'Mitra / Civitas'"
        );

        $emailExpr = approvedCoalesceExpr(
            ["b.email_pic", "b.email", "u.email"],
            $bCols,
            $uCols,
            $lCols,
            "'-'"
        );

        $instansiExpr = approvedCoalesceExpr(
            ["b.instansi", "b.nama_instansi", "b.mitra", "b.nama_mitra", "b.nama_peminjam", "u.nama"],
            $bCols,
            $uCols,
            $lCols,
            "'Mitra Saintek'"
        );

        $kegExpr = approvedCoalesceExpr(
            ["b.keperluan", "b.kegiatan", "b.tujuan", "b.judul_kegiatan"],
            $bCols,
            $uCols,
            $lCols,
            "'Peminjaman Laboratorium'"
        );

        if (isset($bCols["tanggal_booking"])) {
            $tglExpr = "b.`tanggal_booking`";
        } elseif (isset($bCols["tanggal_mulai"])) {
            $tglExpr = "b.`tanggal_mulai`";
        } elseif (isset($bCols["tanggal"])) {
            $tglExpr = "b.`tanggal`";
        } else {
            $tglExpr = "CURDATE()";
        }

        $jmExpr = isset($bCols["jam_mulai"]) ? "COALESCE(b.`jam_mulai`, '08:00:00')" : "'08:00:00'";
        $jsExpr = isset($bCols["jam_selesai"]) ? "COALESCE(b.`jam_selesai`, '10:00:00')" : "'10:00:00'";

        if (isset($bCols["jumlah_peserta"])) {
            $pesertaExpr = "COALESCE(b.`jumlah_peserta`, 10)";
        } elseif (isset($bCols["peserta"])) {
            $pesertaExpr = "COALESCE(b.`peserta`, 10)";
        } else {
            $pesertaExpr = "10";
        }

        $stExpr = isset($bCols["status"]) ? "COALESCE(b.`status`, 'disetujui')" : "'disetujui'";
        $crExpr = isset($bCols["created_at"]) ? "b.`created_at`" : "NOW()";

        $whereSql = "";
        if ($reqKode !== "" && isset($bCols["kode_booking"])) {
            $whereSql = "WHERE b.`kode_booking` = '" . $conn->real_escape_string($reqKode) . "'";
        } elseif ($reqId > 0 && isset($bCols["id"])) {
            $whereSql = "WHERE b.`id` = " . (int) $reqId;
        }

        $orderCol = isset($bCols["id"]) ? "ORDER BY b.`id` DESC" : "";

        $sqlB = "
            SELECT
                " . (isset($bCols["id"]) ? "b.`id`" : "0") . " AS id,
                {$kodeExpr} AS kode_ref,
                {$kegExpr} AS keperluan,
                {$instansiExpr} AS mitra,
                {$pemohonExpr} AS pic_nama,
                {$emailExpr} AS pic_email,
                {$labExpr} AS lab_nama,
                {$tglExpr} AS tgl_pakai,
                {$jmExpr} AS jam_mulai,
                {$jsExpr} AS jam_selesai,
                {$pesertaExpr} AS peserta,
                {$stExpr} AS status_val,
                {$crExpr} AS created_val
            FROM bookings b
            {$joinU}
            {$joinL}
            {$whereSql}
            {$orderCol}
            LIMIT 1
        ";

        try {
            $resB = $conn->query($sqlB);
            if ($resB && ($rowB = $resB->fetch_assoc())) {
                $rawKode = trim((string) ($rowB["kode_ref"] ?? ""));
                $cleanKode = $rawKode !== "" ? $rawKode : ("BKG-2026-" . str_pad((string) ($rowB["id"] ?? 31), 3, "0", STR_PAD_LEFT));
                $tsTgl = !empty($rowB["tgl_pakai"]) ? strtotime((string) $rowB["tgl_pakai"]) : time();
                $jam1 = substr((string) ($rowB["jam_mulai"] ?? "08:00:00"), 0, 5);
                $jam2 = substr((string) ($rowB["jam_selesai"] ?? "10:00:00"), 0, 5);
                $tsCr = !empty($rowB["created_val"]) ? strtotime((string) $rowB["created_val"]) : time();
                $stLower = strtolower((string) ($rowB["status_val"] ?? "disetujui"));

                $bookingData = [
                    "id" => (int) ($rowB["id"] ?? 0),
                    "kode_booking" => $cleanKode,
                    "keperluan" => (string) ($rowB["keperluan"] ?? "Peminjaman Laboratorium"),
                    "mitra" => (string) ($rowB["mitra"] ?? "Mitra Saintek"),
                    "pic_nama" => (string) ($rowB["pic_nama"] ?? "-"),
                    "pic_email" => (string) ($rowB["pic_email"] ?? "-"),
                    "lab_nama" => trim((string) ($rowB["lab_nama"] ?? "Laboratorium"), " -"),
                    "tanggal_fmt" => date("d M Y", $tsTgl ?: time()),
                    "slot_fmt" => $jam1 . " - " . $jam2 . " WIB",
                    "peserta_fmt" => (int) ($rowB["peserta"] ?? 1) . " orang",
                    "status_label" => in_array($stLower, ["disetujui", "approved", "selesai"], true) ? "DISETUJUI OTOMATIS" : strtoupper($stLower),
                    "created_fmt" => date("d M Y, H.i", $tsCr ?: time()),
                    "ticket_fmt" => date("d M Y, H.i", ($tsCr ?: time()) + 60),
                ];
            } elseif ($reqKode !== "") {
                $bookingData["kode_booking"] = $reqKode;
            }
        } catch (mysqli_sql_exception $e) {
            if ($reqKode !== "") {
                $bookingData["kode_booking"] = $reqKode;
            }
        }
    } elseif ($reqKode !== "") {
        $bookingData["kode_booking"] = $reqKode;
    }
}

$activeBookingCode = trim((string) ($bookingData["kode_booking"] ?? ""));
if ($activeBookingCode === "") {
    $activeBookingCode = "BKG-2026-031";
    $bookingData["kode_booking"] = $activeBookingCode;
}

if (isset($conn) && $conn instanceof mysqli && ($_GET["eticket"] ?? "") === "1") {
    approvedLogActivity($conn, $adminId, $adminName, "Mengunduh/mencetak E-Ticket booking {$activeBookingCode}");
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>E-Ticket <?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?> - SIMLAB SAINTEK</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 32px; color: #111827; }
            .ticket-box { max-width: 640px; margin: 0 auto; border: 2px solid #111827; border-radius: 12px; padding: 28px; }
            .ticket-top { display: flex; justify-content: space-between; border-bottom: 1px dashed #9ca3af; padding-bottom: 14px; margin-bottom: 20px; }
            .ticket-code { font-size: 24px; font-weight: 800; margin: 8px 0 18px; }
            .row { margin-bottom: 10px; font-size: 13px; }
            .lbl { color: #6b7280; display: inline-block; width: 150px; }
            .no-print { text-align: center; margin-bottom: 18px; }
            @media print { .no-print { display: none; } }
        </style>
    </head>
    <body>
        <div class="no-print">
            <button type="button" onclick="window.print()">Cetak / Simpan E-Ticket PDF</button>
            <a href="booking_disetujui.php?kode=<?= urlencode($activeBookingCode) ?>">Kembali ke Detail Booking</a>
        </div>
        <div class="ticket-box">
            <div class="ticket-top">
                <strong>E-TICKET SIMLAB SAINTEK UIN SAIZU</strong>
                <span><?= htmlspecialchars((string) $bookingData["status_label"], ENT_QUOTES, "UTF-8") ?></span>
            </div>
            <div>Nomor Booking</div>
            <div class="ticket-code"><?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?></div>
            <div class="row"><span class="lbl">Keperluan</span><strong><?= htmlspecialchars((string) $bookingData["keperluan"], ENT_QUOTES, "UTF-8") ?></strong></div>
            <div class="row"><span class="lbl">Mitra / Instansi</span><strong><?= htmlspecialchars((string) $bookingData["mitra"], ENT_QUOTES, "UTF-8") ?></strong></div>
            <div class="row"><span class="lbl">PIC</span><strong><?= htmlspecialchars((string) $bookingData["pic_nama"], ENT_QUOTES, "UTF-8") ?></strong> (<?= htmlspecialchars((string) $bookingData["pic_email"], ENT_QUOTES, "UTF-8") ?>)</div>
            <div class="row"><span class="lbl">Laboratorium</span><strong><?= htmlspecialchars((string) $bookingData["lab_nama"], ENT_QUOTES, "UTF-8") ?></strong></div>
            <div class="row"><span class="lbl">Tanggal &amp; Slot</span><strong><?= htmlspecialchars((string) $bookingData["tanggal_fmt"] . " | " . (string) $bookingData["slot_fmt"], ENT_QUOTES, "UTF-8") ?></strong></div>
            <div class="row"><span class="lbl">Peserta</span><strong><?= htmlspecialchars((string) $bookingData["peserta_fmt"], ENT_QUOTES, "UTF-8") ?></strong></div>
        </div>
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });</script>
    </body>
    </html>
    <?php
    exit;
}

$flashMsg = "";
if (isset($conn) && $conn instanceof mysqli && $_SERVER["REQUEST_METHOD"] === "POST" && ($_POST["action"] ?? "") === "send_pic") {
    $picEmail = (string) $bookingData["pic_email"];
    approvedLogActivity($conn, $adminId, $adminName, "Mengirimkan E-Ticket booking {$activeBookingCode} ke PIC ({$picEmail})");
    $flashMsg = "E-Ticket {$activeBookingCode} telah dikirimkan ke PIC ({$picEmail}) dan tercatat di logbook.";
}

$active_menu = "booking_manual";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Persetujuan" => "persetujuan.php"];
$breadcrumb_current = $activeBookingCode;
$search_action = "booking_disetujui.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?> Detail Booking - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-booking-disetujui.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="approved-flash" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2><?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?></h2>
                        <p><?= htmlspecialchars((string) $bookingData["keperluan"], ENT_QUOTES, "UTF-8") ?> | <?= htmlspecialchars((string) $bookingData["mitra"], ENT_QUOTES, "UTF-8") ?></p>
                    </div>
                    <span class="badge-approved-auto"><?= htmlspecialchars((string) $bookingData["status_label"], ENT_QUOTES, "UTF-8") ?></span>
                </div>

                <div class="success-hero-card">
                    <div class="success-icon-check">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <h3 class="hero-title">Booking mitra disetujui</h3>
                    <p class="hero-subtitle">Dibuat oleh Administrator, sehingga tidak memerlukan persetujuan.</p>
                    <h1 class="hero-booking-id"><?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?></h1>
                    <div class="hero-action-buttons">
                        <a href="booking_disetujui.php?kode=<?= urlencode($activeBookingCode) ?>&amp;eticket=1" target="_blank" rel="noopener" class="btn-download-eticket">Unduh E-ticket</a>
                        <form method="POST" action="booking_disetujui.php?kode=<?= urlencode($activeBookingCode) ?>" style="flex:1; display:flex;">
                            <input type="hidden" name="action" value="send_pic">
                            <input type="hidden" name="kode_booking" value="<?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?>">
                            <button type="submit" class="btn-send-pic">Kirim ke PIC</button>
                        </form>
                    </div>
                </div>

                <div class="booking-detail-grid">
                    <div class="detail-card">
                        <h3>Detail Booking</h3>
                        <div class="data-row-list">
                            <div class="data-row-item">
                                <span class="data-label">Nomor Booking</span>
                                <strong class="data-value"><?= htmlspecialchars($activeBookingCode, ENT_QUOTES, "UTF-8") ?></strong>
                            </div>
                            <div class="data-row-item">
                                <span class="data-label">Mitra</span>
                                <strong class="data-value"><?= htmlspecialchars((string) $bookingData["mitra"], ENT_QUOTES, "UTF-8") ?></strong>
                            </div>
                            <div class="data-row-item">
                                <span class="data-label">PIC</span>
                                <span class="data-value"><strong><?= htmlspecialchars((string) $bookingData["pic_nama"], ENT_QUOTES, "UTF-8") ?></strong> | <?= htmlspecialchars((string) $bookingData["pic_email"], ENT_QUOTES, "UTF-8") ?></span>
                            </div>
                            <div class="data-row-item">
                                <span class="data-label">Laboratorium</span>
                                <strong class="data-value"><?= htmlspecialchars((string) $bookingData["lab_nama"], ENT_QUOTES, "UTF-8") ?></strong>
                            </div>
                            <div class="data-row-item">
                                <span class="data-label">Tanggal &amp; Slot</span>
                                <strong class="data-value"><?= htmlspecialchars((string) $bookingData["tanggal_fmt"] . " | " . (string) $bookingData["slot_fmt"], ENT_QUOTES, "UTF-8") ?></strong>
                            </div>
                            <div class="data-row-item">
                                <span class="data-label">Peserta</span>
                                <strong class="data-value"><?= htmlspecialchars((string) $bookingData["peserta_fmt"], ENT_QUOTES, "UTF-8") ?></strong>
                            </div>
                        </div>
                    </div>

                    <div class="detail-card">
                        <h3>Riwayat</h3>
                        <div class="timeline-vertical">
                            <div class="timeline-item">
                                <span class="timeline-dot"></span>
                                <div class="timeline-info">
                                    <strong>Dibuat admin</strong>
                                    <span><?= htmlspecialchars((string) $bookingData["created_fmt"], ENT_QUOTES, "UTF-8") ?></span>
                                </div>
                            </div>
                            <div class="timeline-item">
                                <span class="timeline-dot"></span>
                                <div class="timeline-info">
                                    <strong>Disetujui otomatis</strong>
                                    <span><?= htmlspecialchars((string) $bookingData["created_fmt"], ENT_QUOTES, "UTF-8") ?></span>
                                </div>
                            </div>
                            <div class="timeline-item">
                                <span class="timeline-dot"></span>
                                <div class="timeline-info">
                                    <strong>E-ticket terkirim</strong>
                                    <span><?= htmlspecialchars((string) $bookingData["ticket_fmt"], ENT_QUOTES, "UTF-8") ?></span>
                                </div>
                            </div>
                        </div>
                        <p class="timeline-subnote">Tidak masuk antrean Persetujuan.</p>
                    </div>
                </div>

                <p class="bottom-note-text">
                    Booking manual tidak memerlukan persetujuan koordinator karena dibuat oleh Administrator.
                </p>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>