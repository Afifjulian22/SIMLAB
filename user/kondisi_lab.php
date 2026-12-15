<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$isLoggedIn = $userId > 0;
$pelaporNama = (string) ($_SESSION["nama"] ?? "Civitas Akademika");

$recentBookings = [];
if (isset($conn) && $conn instanceof mysqli) {
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0) {
        $colsRes = $conn->query("SHOW COLUMNS FROM bookings");
        $cols = [];
        while ($c = $colsRes->fetch_assoc()) {
            $cols[] = strtolower((string) $c["Field"]);
        }

        $hasKode = in_array("kode_booking", $cols, true);
        $hasUser = in_array("user_id", $cols, true);
        $hasLab  = in_array("lab_id", $cols, true);

        $selKode = $hasKode ? "COALESCE(b.kode_booking, CONCAT('LAB-', b.id))" : "CONCAT('LAB-', b.id) AS kode_booking";
        $selLabId = $hasLab ? "COALESCE(b.lab_id, 0)" : "0 AS lab_id";
        $joinLab = $hasLab ? "LEFT JOIN labs l ON b.lab_id = l.id" : "";
        $selLabName = $hasLab ? "COALESCE(l.nama_lab, 'Laboratorium Komputer Terpadu') AS nama_lab" : "'Laboratorium Komputer Terpadu' AS nama_lab";

        $sql = "
            SELECT
                b.id,
                {$selKode} AS kode_booking,
                {$selLabId} AS lab_id,
                {$selLabName},
                b.tanggal_booking,
                b.jam_selesai
            FROM bookings b
            {$joinLab}
        ";

        if ($userId > 0 && $hasUser) {
            $stmt = $conn->prepare($sql . " WHERE b.user_id = ? ORDER BY b.tanggal_booking DESC, b.id DESC LIMIT 10");
            if ($stmt) {
                $stmt->bind_param("i", $userId);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $recentBookings[] = $r;
                }
                $stmt->close();
            }
        }
    }
}

$labsList = [];
if (isset($conn) && $conn instanceof mysqli) {
    $checkLabs = $conn->query("SHOW TABLES LIKE 'labs'");
    if ($checkLabs && $checkLabs->num_rows > 0) {
        $resL = $conn->query("SELECT id, nama_lab FROM labs ORDER BY nama_lab ASC");
        while ($l = $resL->fetch_assoc()) {
            $labsList[] = $l;
        }
    }
}
if (empty($labsList)) {
    $labsList = [
        ["id" => 1, "nama_lab" => "Laboratorium Komputer Terpadu"],
        ["id" => 2, "nama_lab" => "Laboratorium Ilmu Lingkungan"],
        ["id" => 3, "nama_lab" => "Laboratorium Arsitektur"],
        ["id" => 4, "nama_lab" => "Laboratorium Pemrograman"],
    ];
}

$latestRef = !empty($recentBookings)
    ? (string) ($recentBookings[0]["kode_booking"] ?? "LAB-CS-2023-084")
    : "LAB-CS-2023-084";

$defaultLabName = !empty($recentBookings)
    ? (string) ($recentBookings[0]["nama_lab"] ?? "Laboratorium Komputer Terpadu")
    : "Laboratorium Komputer Terpadu";

$defaultLabId = !empty($recentBookings)
    ? (int) ($recentBookings[0]["lab_id"] ?? ($labsList[0]["id"] ?? 1))
    : (int) ($labsList[0]["id"] ?? 1);

$defaultTanggal = !empty($recentBookings) && !empty($recentBookings[0]["tanggal_booking"])
    ? (string) $recentBookings[0]["tanggal_booking"]
    : date("Y-m-d");

$defaultWaktuSelesai = !empty($recentBookings) && !empty($recentBookings[0]["jam_selesai"])
    ? substr((string) $recentBookings[0]["jam_selesai"], 0, 5) . " WIB"
    : date("H:i") . " WIB";

$labNameVal     = $defaultLabName;
$labIdVal       = $defaultLabId;
$tanggalPakai   = $defaultTanggal;
$waktuSelesai   = $defaultWaktuSelesai;
$jenisLaporan   = "rusak";
$namaAlatVal    = "";
$jumlahAlatVal  = 1;
$catatanVal     = "";
$acOff          = true;
$lampOff        = true;
$computerOff    = true;

$flashMsg = "";
$flashTitle = "";
$flashType = "success";
$submittedSummary = null;

$jenisLabelMap = [
    "rusak"  => "Alat Rusak",
    "hilang" => "Alat Hilang",
    "keduanya" => "Alat Rusak & Hilang",
    "normal" => "Kondisi Normal / Tanpa Kendala",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Pengunjung wajib login sebelum mengisi atau mengirim logbook.
    if (!$isLoggedIn) {
        $_SESSION["login_error"] = "Silakan login terlebih dahulu untuk mengisi logbook kondisi laboratorium.";
        header("Location: ../login.php");
        exit;
    }

    $postAction = trim($_POST["action"] ?? "submit");

    if ($postAction === "cancel") {
        $jenisLaporan = "rusak";
        $namaAlatVal  = "";
        $jumlahAlatVal = 1;
        $catatanVal   = "";
        $acOff        = false;
        $lampOff      = false;
        $computerOff  = false;
        $flashTitle   = "Formulir Dikosongkan";
        $flashMsg     = "Isian laporan alat rusak/hilang telah dikosongkan.";
        $flashType    = "info";
    } else {
        $labIdVal      = (int) ($_POST["lab_id"] ?? $defaultLabId);
        $tanggalPakai  = trim($_POST["tanggal_penggunaan"] ?? $defaultTanggal);
        $waktuSelesai  = trim($_POST["waktu_selesai"] ?? $defaultWaktuSelesai);
        $jenisLaporan  = trim($_POST["jenis_laporan"] ?? "rusak");
        if (!array_key_exists($jenisLaporan, $jenisLabelMap)) {
            $jenisLaporan = "rusak";
        }
        $namaAlatVal   = trim($_POST["nama_alat"] ?? "");
        $jumlahAlatVal = max(1, (int) ($_POST["jumlah_alat"] ?? 1));
        $catatanVal    = trim($_POST["catatan"] ?? "");
        $acOff         = isset($_POST["ac_dimatikan"]);
        $lampOff       = isset($_POST["lampu_dimatikan"]);
        $computerOff   = isset($_POST["komputer_dimatikan"]);

        foreach ($labsList as $lItem) {
            if ((int) $lItem["id"] === $labIdVal) {
                $labNameVal = (string) $lItem["nama_lab"];
                break;
            }
        }

        $isToolIssue = in_array($jenisLaporan, ["rusak", "hilang", "keduanya"], true);
        $allUtilitiesOff = ($acOff && $lampOff && $computerOff);
        $hasIssue = ($isToolIssue || $catatanVal !== "" || !$allUtilitiesOff);
        $kondisiStatus = $hasIssue ? "perlu_perhatian" : "baik";

        $jenisLabelText = $jenisLabelMap[$jenisLaporan];
        $alatRingkas = $namaAlatVal !== "" ? "{$namaAlatVal} ({$jumlahAlatVal} unit)" : "Tidak disebutkan";

        $judulLaporanVal = $isToolIssue
            ? "Laporan {$jenisLabelText}: {$alatRingkas} — {$labNameVal}"
            : "Laporan Kondisi {$labNameVal} ({$tanggalPakai})";

        $detailParts = [
            "Jenis: {$jenisLabelText}",
            "Alat: {$alatRingkas}",
            "Pelapor: {$pelaporNama}",
        ];
        if ($catatanVal !== "") {
            $detailParts[] = "Rincian: {$catatanVal}";
        }
        $detailParts[] = "Utilitas (AC/Lampu/Komputer): "
            . ($acOff ? "AC Off" : "AC On") . ", "
            . ($lampOff ? "Lampu Off" : "Lampu On") . ", "
            . ($computerOff ? "Komputer Off" : "Komputer On");

        $deskripsiKondisiVal = implode(" | ", $detailParts);

        if ($tanggalPakai === "" || $waktuSelesai === "") {
            $flashTitle = "Data Belum Lengkap";
            $flashMsg = "Tanggal penggunaan dan waktu selesai wajib diisi.";
            $flashType = "error";
        } elseif ($isToolIssue && $namaAlatVal === "") {
            $flashTitle = "Nama Alat Belum Diisi";
            $flashMsg = "Silakan tuliskan nama atau kode alat yang rusak atau hilang agar admin dapat menindaklanjutinya.";
            $flashType = "error";
        } else {
            $savedToDb = false;

            if (isset($conn) && $conn instanceof mysqli) {
                $conn->query("
                    CREATE TABLE IF NOT EXISTS lab_conditions (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        user_id INT NULL,
                        booking_ref VARCHAR(60) NULL,
                        lab_id INT NULL,
                        nama_lab VARCHAR(150) NOT NULL,
                        judul_laporan VARCHAR(200) NOT NULL DEFAULT '',
                        deskripsi_kondisi TEXT NOT NULL,
                        tanggal_penggunaan DATE NOT NULL,
                        waktu_selesai VARCHAR(30) NOT NULL,
                        catatan TEXT NULL,
                        ac_dimatikan TINYINT(1) NOT NULL DEFAULT 1,
                        lampu_dimatikan TINYINT(1) NOT NULL DEFAULT 1,
                        komputer_dimatikan TINYINT(1) NOT NULL DEFAULT 1,
                        status_kondisi VARCHAR(30) NOT NULL DEFAULT 'baik',
                        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");

                $existingCols = [];
                $colRes = $conn->query("SHOW COLUMNS FROM lab_conditions");
                if ($colRes) {
                    while ($cRow = $colRes->fetch_assoc()) {
                        $existingCols[strtolower((string) $cRow["Field"])] = true;
                    }
                }

                $alterMap = [
                    "user_id"            => "ALTER TABLE lab_conditions ADD COLUMN user_id INT NULL AFTER id",
                    "booking_ref"        => "ALTER TABLE lab_conditions ADD COLUMN booking_ref VARCHAR(60) NULL",
                    "lab_id"             => "ALTER TABLE lab_conditions ADD COLUMN lab_id INT NULL",
                    "nama_lab"           => "ALTER TABLE lab_conditions ADD COLUMN nama_lab VARCHAR(150) NOT NULL DEFAULT ''",
                    "judul_laporan"      => "ALTER TABLE lab_conditions ADD COLUMN judul_laporan VARCHAR(200) NOT NULL DEFAULT ''",
                    "deskripsi_kondisi"  => "ALTER TABLE lab_conditions ADD COLUMN deskripsi_kondisi TEXT NOT NULL",
                    "tanggal_penggunaan" => "ALTER TABLE lab_conditions ADD COLUMN tanggal_penggunaan DATE NULL",
                    "waktu_selesai"      => "ALTER TABLE lab_conditions ADD COLUMN waktu_selesai VARCHAR(30) NOT NULL DEFAULT ''",
                    "catatan"            => "ALTER TABLE lab_conditions ADD COLUMN catatan TEXT NULL",
                    "ac_dimatikan"       => "ALTER TABLE lab_conditions ADD COLUMN ac_dimatikan TINYINT(1) NOT NULL DEFAULT 1",
                    "lampu_dimatikan"    => "ALTER TABLE lab_conditions ADD COLUMN lampu_dimatikan TINYINT(1) NOT NULL DEFAULT 1",
                    "komputer_dimatikan" => "ALTER TABLE lab_conditions ADD COLUMN komputer_dimatikan TINYINT(1) NOT NULL DEFAULT 1",
                    "status_kondisi"     => "ALTER TABLE lab_conditions ADD COLUMN status_kondisi VARCHAR(30) NOT NULL DEFAULT 'baik'",
                ];

                foreach ($alterMap as $colKey => $alterSql) {
                    if (!isset($existingCols[$colKey])) {
                        $conn->query($alterSql);
                        $existingCols[$colKey] = true;
                    }
                }

                $insertCols = [];
                $insertPlaceholders = [];
                $bindTypes = "";
                $bindValues = [];

                $acInt = $acOff ? 1 : 0;
                $lpInt = $lampOff ? 1 : 0;
                $cpInt = $computerOff ? 1 : 0;
                $uIdParam = $userId > 0 ? $userId : null;

                $candidateFields = [
                    ["col" => "user_id",            "type" => "i", "val" => $uIdParam],
                    ["col" => "booking_ref",        "type" => "s", "val" => $latestRef],
                    ["col" => "lab_id",             "type" => "i", "val" => $labIdVal],
                    ["col" => "nama_lab",           "type" => "s", "val" => $labNameVal],
                    ["col" => "judul_laporan",      "type" => "s", "val" => $judulLaporanVal],
                    ["col" => "deskripsi_kondisi",  "type" => "s", "val" => $deskripsiKondisiVal],
                    ["col" => "tanggal_penggunaan", "type" => "s", "val" => $tanggalPakai],
                    ["col" => "waktu_selesai",      "type" => "s", "val" => $waktuSelesai],
                    ["col" => "catatan",            "type" => "s", "val" => $deskripsiKondisiVal],
                    ["col" => "ac_dimatikan",       "type" => "i", "val" => $acInt],
                    ["col" => "lampu_dimatikan",    "type" => "i", "val" => $lpInt],
                    ["col" => "komputer_dimatikan", "type" => "i", "val" => $cpInt],
                    ["col" => "status_kondisi",     "type" => "s", "val" => $kondisiStatus],
                ];

                foreach ($candidateFields as $f) {
                    if (isset($existingCols[$f["col"]])) {
                        $insertCols[] = $f["col"];
                        $insertPlaceholders[] = "?";
                        $bindTypes .= $f["type"];
                        $bindValues[] = $f["val"];
                    }
                }

                if (!empty($insertCols)) {
                    $sqlIns = "INSERT INTO lab_conditions (" . implode(", ", $insertCols) . ") VALUES (" . implode(", ", $insertPlaceholders) . ")";
                    $stmtIns = $conn->prepare($sqlIns);
                    if ($stmtIns) {
                        $stmtIns->bind_param($bindTypes, ...$bindValues);
                        if ($stmtIns->execute()) {
                            $savedToDb = true;
                        }
                        $stmtIns->close();
                    }
                }

                $checkNotif = $conn->query("SHOW TABLES LIKE 'notifications'");
                if ($checkNotif && $checkNotif->num_rows > 0) {
                    $nColsRes = $conn->query("SHOW COLUMNS FROM notifications");
                    $nCols = [];
                    if ($nColsRes) {
                        while ($nc = $nColsRes->fetch_assoc()) {
                            $nCols[strtolower((string) $nc["Field"])] = true;
                        }
                    }

                    $judulN = $isToolIssue
                        ? "Pemberitahuan Admin: {$jenisLabelText} di {$labNameVal}"
                        : "Laporan Kondisi Lab Tercatat";

                    $pesanN = $isToolIssue
                        ? "Pelapor {$pelaporNama} melaporkan {$jenisLabelText}: {$alatRingkas} di {$labNameVal} ({$tanggalPakai}, {$waktuSelesai})."
                            . ($catatanVal !== "" ? " Keterangan: {$catatanVal}" : "")
                        : "Laporan kondisi untuk {$labNameVal} ({$tanggalPakai}, selesai {$waktuSelesai}) telah dikirim.";

                    if (isset($nCols["tipe"], $nCols["pesan"])) {
                        $tipeN = $isToolIssue ? "warning" : "info";
                        $uNotif = $userId > 0 ? $userId : null;
                        $stmtN = $conn->prepare("INSERT INTO notifications (user_id, tipe, judul, pesan, is_read) VALUES (?, ?, ?, ?, 0)");
                        if ($stmtN) {
                            $stmtN->bind_param("isss", $uNotif, $tipeN, $judulN, $pesanN);
                            $stmtN->execute();
                            $stmtN->close();
                        }
                    } elseif ($userId > 0 && isset($nCols["pesan"])) {
                        $stmtN = $conn->prepare("INSERT INTO notifications (user_id, judul, pesan, is_read) VALUES (?, ?, ?, 0)");
                        if ($stmtN) {
                            $stmtN->bind_param("iss", $userId, $judulN, $pesanN);
                            $stmtN->execute();
                            $stmtN->close();
                        }
                    }
                }
            }

            $flashTitle = $isToolIssue ? "Laporan alat terkirim ke Admin" : "Laporan kondisi terkirim";
            $flashMsg = $isToolIssue
                ? "Pemberitahuan {$jenisLabelText} ({$alatRingkas}) pada {$labNameVal} ({$tanggalPakai}) sudah dicatat dan diteruskan untuk ditinjau Admin."
                : "Laporan kondisi untuk {$labNameVal} ({$tanggalPakai}, selesai {$waktuSelesai}) berhasil terkirim.";
            $flashType = "success";
            $submittedSummary = [
                "lab" => $labNameVal,
                "alat" => $isToolIssue ? "{$jenisLabelText} — {$alatRingkas}" : "Kondisi Normal",
                "tanggal" => $tanggalPakai,
                "waktu" => $waktuSelesai,
            ];
            $namaAlatVal = "";
            $jumlahAlatVal = 1;
            $catatanVal = "";
        }
    }
}

$active_menu = "kondisi_lab";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Daftar Lab" => "lab_list.php"];
$breadcrumb_current = "Kondisi Lab";
$search_action = "kondisi_lab.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pelaporan Alat Rusak / Hilang - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/kondisi-lab.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .content-body .kondisi-title-box p,
        .content-body .section-heading-bar h3,
        .content-body .usage-field-group label,
        .content-body .usage-field-group input,
        .content-body .usage-field-group select,
        .content-body .catatan-card textarea,
        .content-body .utilities-sub,
        .content-body .utility-label-text,
        .content-body .btn-kondisi-cancel,
        .content-body .btn-kondisi-submit {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        .content-body .tool-report-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }

        .content-body .catatan-card label {
            display: block;
            font-weight: 700;
            margin-bottom: 8px;
            font-size: 14px !important;
        }

        @media (max-width: 768px) {
            .content-body .tool-report-grid {
                grid-template-columns: 1fr;
            }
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
                    <div class="kondisi-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <div class="flash-icon-wrap">
                            <?php if ($flashType === "success"): ?>
                                <i class="fa-solid fa-circle-check"></i>
                            <?php elseif ($flashType === "error"): ?>
                                <i class="fa-solid fa-circle-exclamation"></i>
                            <?php else: ?>
                                <i class="fa-solid fa-circle-info"></i>
                            <?php endif; ?>
                        </div>
                        <div class="flash-content-wrap">
                            <strong><?= htmlspecialchars($flashTitle !== "" ? $flashTitle : "Informasi", ENT_QUOTES, "UTF-8") ?></strong>
                            <p><?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?></p>
                            <?php if ($submittedSummary !== null): ?>
                                <span class="flash-meta-tag">
                                    <?= htmlspecialchars($submittedSummary["lab"], ENT_QUOTES, "UTF-8") ?> &bull;
                                    <?= htmlspecialchars($submittedSummary["alat"], ENT_QUOTES, "UTF-8") ?> &bull;
                                    <?= htmlspecialchars($submittedSummary["tanggal"] . " " . $submittedSummary["waktu"], ENT_QUOTES, "UTF-8") ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="kondisi-header-row">
                    <div class="kondisi-title-box">
                        <h2>Pelaporan Alat Rusak atau Hilang</h2>
                        <p>Beri tahu admin laboratorium jika menemukan alat praktikum yang rusak atau hilang setelah penggunaan.</p>
                    </div>
                </div>

                <form method="POST" action="kondisi_lab.php" id="kondisiLabForm">

    <?php if (!$isLoggedIn): ?>
        <div style="background:#fff7ed; border:1px solid #fed7aa; color:#9a3412; padding:14px 18px; border-radius:10px; margin-bottom:20px;">
            <strong><i class="fa-solid fa-lock"></i> Login Diperlukan</strong>
            <p style="margin:6px 0 10px;">
                Silakan login terlebih dahulu untuk mengisi dan mengirim logbook kondisi laboratorium.
            </p>
            <a href="../login.php" style="display:inline-block; padding:9px 16px; background:#1c2b5c; color:white; text-decoration:none; border-radius:7px;">
                Login Sekarang
            </a>
        </div>
    <?php endif; ?>

    <fieldset <?= !$isLoggedIn ? "disabled" : "" ?> style="border:0; padding:0; margin:0; min-width:0;">
                    <section class="kondisi-section">
                        <div class="section-heading-bar">
                            <span class="heading-accent-bar"></span>
                            <h3>Informasi Penggunaan</h3>
                        </div>

                        <div class="usage-info-panel">
                            <div class="usage-grid-3">
                                <div class="usage-field-group">
                                    <label for="lab_id">Laboratorium</label>
                                    <select id="lab_id" name="lab_id" class="usage-input">
                                        <?php foreach ($labsList as $l): ?>
                                            <?php $lid = (int) $l["id"]; ?>
                                            <option value="<?= $lid ?>" <?= $lid === $labIdVal ? "selected" : "" ?>>
                                                <?= htmlspecialchars((string) $l["nama_lab"], ENT_QUOTES, "UTF-8") ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="usage-field-group">
                                    <label for="tanggal_penggunaan">Tanggal Penggunaan</label>
                                    <input
                                        type="date"
                                        id="tanggal_penggunaan"
                                        name="tanggal_penggunaan"
                                        class="usage-input"
                                        value="<?= htmlspecialchars($tanggalPakai, ENT_QUOTES, "UTF-8") ?>"
                                        required
                                    >
                                </div>

                                <div class="usage-field-group">
                                    <label for="waktu_selesai">Waktu Selesai</label>
                                    <input
                                        type="text"
                                        id="waktu_selesai"
                                        name="waktu_selesai"
                                        class="usage-input"
                                        value="<?= htmlspecialchars($waktuSelesai, ENT_QUOTES, "UTF-8") ?>"
                                        placeholder="15:30 WIB"
                                        required
                                    >
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="kondisi-section">
                        <div class="section-heading-bar">
                            <span class="heading-accent-bar"></span>
                            <h3>Data Alat Rusak / Hilang &amp; Pengecekan Ruangan</h3>
                        </div>

                        <div class="usage-info-panel">
                            <div class="tool-report-grid">
                                <div class="usage-field-group">
                                    <label for="jenis_laporan">Jenis Laporan Alat</label>
                                    <select id="jenis_laporan" name="jenis_laporan" class="usage-input">
                                        <option value="rusak" <?= $jenisLaporan === "rusak" ? "selected" : "" ?>>Alat Rusak</option>
                                        <option value="hilang" <?= $jenisLaporan === "hilang" ? "selected" : "" ?>>Alat Hilang</option>
                                        <option value="keduanya" <?= $jenisLaporan === "keduanya" ? "selected" : "" ?>>Alat Rusak &amp; Hilang</option>
                                        <option value="normal" <?= $jenisLaporan === "normal" ? "selected" : "" ?>>Kondisi Normal / Tanpa Kendala</option>
                                    </select>
                                </div>

                                <div class="usage-field-group">
                                    <label for="nama_alat">Nama / Kode Alat</label>
                                    <input
                                        type="text"
                                        id="nama_alat"
                                        name="nama_alat"
                                        class="usage-input"
                                        value="<?= htmlspecialchars($namaAlatVal, ENT_QUOTES, "UTF-8") ?>"
                                        placeholder="Contoh: Kabel HDMI / Mikroskop #04"
                                    >
                                </div>

                                <div class="usage-field-group">
                                    <label for="jumlah_alat">Jumlah Alat (Unit)</label>
                                    <input
                                        type="number"
                                        id="jumlah_alat"
                                        name="jumlah_alat"
                                        class="usage-input"
                                        min="1"
                                        max="500"
                                        value="<?= (int) $jumlahAlatVal ?>"
                                    >
                                </div>
                            </div>
                        </div>

                        <div class="notes-checklist-grid">
                            <div class="catatan-card">
                                <label for="catatan">Rincian Kerusakan / Kehilangan untuk Admin</label>
                                <textarea
                                    name="catatan"
                                    id="catatan"
                                    placeholder="Jelaskan kondisi kerusakan, bagian alat yang hilang, atau posisi/nomor meja alat..."
                                ><?= htmlspecialchars($catatanVal, ENT_QUOTES, "UTF-8") ?></textarea>
                            </div>

                            <div class="utilities-card">
                                <div class="utilities-head">
                                    <span class="utilities-star"><i class="fa-solid fa-asterisk"></i></span>
                                    <h4>Listrik &amp; AC</h4>
                                </div>
                                <p class="utilities-sub">Pastikan semua utilitas dalam posisi mati.</p>

                                <div class="checklist-stack">
                                    <label class="utility-check-item">
                                        <input type="checkbox" name="ac_dimatikan" value="1" <?= $acOff ? "checked" : "" ?>>
                                        <span class="custom-check-box"><i class="fa-solid fa-check"></i></span>
                                        <span class="utility-label-text">AC Sudah Dimatikan</span>
                                    </label>

                                    <label class="utility-check-item">
                                        <input type="checkbox" name="lampu_dimatikan" value="1" <?= $lampOff ? "checked" : "" ?>>
                                        <span class="custom-check-box"><i class="fa-solid fa-check"></i></span>
                                        <span class="utility-label-text">Lampu Sudah Dimatikan</span>
                                    </label>

                                    <label class="utility-check-item">
                                        <input type="checkbox" name="komputer_dimatikan" value="1" <?= $computerOff ? "checked" : "" ?>>
                                        <span class="custom-check-box"><i class="fa-solid fa-check"></i></span>
                                        <span class="utility-label-text">Komputer/Alat Listrik Sudah Mati</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </section>

                    <div class="kondisi-divider"></div>

                    <div class="kondisi-footer-actions">
                        <button type="submit" name="action" value="cancel" class="btn-kondisi-cancel" formnovalidate>
                            Batal
                        </button>
                        <button type="submit" name="action" value="submit" class="btn-kondisi-submit">
                            <span>Kirim ke Admin</span>
                            <span class="submit-circle-icon"><i class="fa-regular fa-circle"></i></span>
                        </button>
                    </div>
                            </fieldset>
            </form>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>