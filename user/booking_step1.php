<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";
require_once __DIR__ . "/../includes/lab_schedule.php";
require_once __DIR__ . "/../includes/operational_hours.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login terlebih dahulu untuk mengajukan booking laboratorium.";
    header("Location: ../login.php");
    exit;
}

if (empty($_SESSION["csrf_booking_step1"])) {
    $_SESSION["csrf_booking_step1"] = bin2hex(random_bytes(32));
}

// Verifikasi role langsung dari database.
$role = "";

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit("Koneksi database tidak tersedia.");
}

$stmtRole = $conn->prepare("
    SELECT role
    FROM users
    WHERE id = ?
    LIMIT 1
");

if (!$stmtRole) {
    http_response_code(500);
    exit("Gagal memverifikasi akun.");
}

$stmtRole->bind_param("i", $userId);
$stmtRole->execute();

$resultRole = $stmtRole->get_result();
$rowRole = $resultRole->fetch_assoc();

$stmtRole->close();

if (!$rowRole) {
    session_destroy();
    header("Location: ../login.php");
    exit;
}

$role = strtolower(trim((string) $rowRole["role"]));
$_SESSION["role"] = $role;

if (!in_array($role, ["mahasiswa", "dosen"], true)) {
    http_response_code(403);
    exit("Akses ditolak. Booking hanya diperbolehkan untuk mahasiswa dan dosen.");
}

$profile = [
    "nama"            => $_SESSION["nama"] ?? "",
    "identity_number" => $_SESSION["identity_number"] ?? "",
    "email"           => $_SESSION["email"] ?? "",
    "role"            => strtolower((string) ($_SESSION["role"] ?? "mahasiswa")),
    "prodi"           => $_SESSION["prodi"] ?? "",
    "kelas"           => $_SESSION["kelas"] ?? "",
    "no_hp"           => $_SESSION["no_hp"] ?? "",
];

if (isset($conn) && $conn instanceof mysqli) {
    $stmtU = $conn->prepare("SELECT nama, email, identity_number, role, prodi, kelas, no_hp FROM users WHERE id = ? LIMIT 1");
    if ($stmtU) {
        $stmtU->bind_param("i", $userId);
        $stmtU->execute();
        if ($rowU = $stmtU->get_result()->fetch_assoc()) {
            $profile["nama"]            = (string) ($rowU["nama"] ?? $profile["nama"]);
            $profile["email"]           = (string) ($rowU["email"] ?? $profile["email"]);
            $profile["identity_number"] = (string) ($rowU["identity_number"] ?? $profile["identity_number"]);
            $profile["role"]            = strtolower((string) ($rowU["role"] ?? $profile["role"]));
            $profile["prodi"]           = (string) ($rowU["prodi"] ?? $profile["prodi"]);
            $profile["kelas"]           = (string) ($rowU["kelas"] ?? $profile["kelas"]);
            $profile["no_hp"]           = (string) ($rowU["no_hp"] ?? $profile["no_hp"]);
        }
        $stmtU->close();
    }
}

$labs = [];
if (isset($conn) && $conn instanceof mysqli) {
    $checkLabs = $conn->query("SHOW TABLES LIKE 'labs'");
    if ($checkLabs && $checkLabs->num_rows > 0) {
        $resL = $conn->query("SELECT id, nama_lab, lokasi, kapasitas, status FROM labs ORDER BY nama_lab ASC");
        while ($r = $resL->fetch_assoc()) {
            $labs[] = $r;
        }
    }
}
if (empty($labs)) {
    exit("Data laboratorium belum tersedia. Silakan hubungi administrator.");
}

// Rentang tanggal: mulai hari ini sampai kapan saja ke depan (tidak boleh tanggal terlewatkan).
$todayStr   = date("Y-m-d");
$minDateStr = $todayStr;
$nowTimeStr = date("H:i");

function parse24Time(string $raw): ?string
{
    $val = trim($raw);
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $val, $m)) {
        return null;
    }
    return sprintf("%02d:%02d", (int) $m[1], (int) $m[2]);
}

function getBookedSlots(mysqli $conn, int $labId, string $tanggal): array
{
    $slots = [];
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if (!$checkBookings || $checkBookings->num_rows === 0) {
        return $slots;
    }

    $stmt = $conn->prepare("
        SELECT jam_mulai, jam_selesai, status
        FROM bookings
        WHERE lab_id = ?
          AND tanggal_booking = ?
          AND LOWER(status) NOT IN ('ditolak', 'rejected', 'dibatalkan', 'cancelled', 'canceled')
        ORDER BY jam_mulai ASC
    ");
    if ($stmt) {
        $stmt->bind_param("is", $labId, $tanggal);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $start = substr((string) ($row["jam_mulai"] ?? "00:00:00"), 0, 5);
            $end   = substr((string) ($row["jam_selesai"] ?? "00:00:00"), 0, 5);
            $slots[] = [
                "start"  => $start,
                "end"    => $end,
                "status" => (string) ($row["status"] ?? "pending"),
            ];
        }
        $stmt->close();
    }
    return $slots;
}

$draft = $_SESSION["booking_draft"] ?? [];
$selectedLabId = (int) ($_GET["lab_id"] ?? $draft["lab_id"] ?? ($labs[0]["id"] ?? 1));
$tanggalBooking = (string) ($draft["tanggal_booking"] ?? $todayStr);
if ($tanggalBooking === "" || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalBooking) || $tanggalBooking < $minDateStr) {
    $tanggalBooking = $todayStr;
}

$defaultStart = ($tanggalBooking === $todayStr)
    ? date("H:i", strtotime("+30 minutes"))
    : "08:00";
$defaultEnd = ($tanggalBooking === $todayStr)
    ? date("H:i", strtotime("+2 hours"))
    : "10:00";

$initStart = (string) ($draft["jam_mulai"] ?? $defaultStart);
$initEnd   = (string) ($draft["jam_selesai"] ?? $defaultEnd);

$errorStep1 = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $csrfToken = (string) ($_POST["csrf_token"] ?? "");

    if (
        $csrfToken === "" ||
        !hash_equals($_SESSION["csrf_booking_step1"], $csrfToken)
    ) {
        $errorStep1 = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } else {
    $selectedLabId  = (int) ($_POST["lab_id"] ?? 0);
    $noHp           = trim($_POST["no_hp"] ?? $profile["no_hp"]);
    $prodi          = trim($_POST["prodi"] ?? $profile["prodi"]);
    $kelas          = trim($_POST["kelas"] ?? $profile["kelas"]);
    $tanggalBooking = trim($_POST["tanggal_booking"] ?? "");
    $initStart      = trim($_POST["jam_mulai"] ?? "");
    $initEnd        = trim($_POST["jam_selesai"] ?? "");
    $keperluan      = trim($_POST["keperluan"] ?? "");

    $jamMulai   = parse24Time($initStart);
    $jamSelesai = parse24Time($initEnd);
    $currentNow = date("H:i");

    $bookedSlots = (isset($conn) && $conn instanceof mysqli && $selectedLabId > 0 && $tanggalBooking !== "")
        ? getBookedSlots($conn, $selectedLabId, $tanggalBooking)
        : [];
    $fixedConflicts = (isset($conn) && $conn instanceof mysqli && $selectedLabId > 0 && $tanggalBooking !== "" && $jamMulai && $jamSelesai)
        ? labIsScheduleConflict($conn, $selectedLabId, $tanggalBooking, $jamMulai, $jamSelesai)
        : [];

    $opsError = "";
    if (isset($conn) && $conn instanceof mysqli && $tanggalBooking !== "" && $jamMulai && $jamSelesai) {
        $opsCheck = opsCheckBooking($conn, $tanggalBooking, $jamMulai, $jamSelesai);
        if (!$opsCheck["ok"]) {
            $opsError = $opsCheck["message"];
        }
    }

    $labValid = false;

foreach ($labs as $lab) {
    if (
        (int) $lab["id"] === $selectedLabId &&
        strtolower(trim((string) $lab["status"])) === "tersedia"
    ) {
        $labValid = true;
        break;
    }
}

if (!$labValid) {
    $errorStep1 = "Laboratorium tidak ditemukan atau sedang tidak tersedia.";
} elseif ($tanggalBooking === "" || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalBooking) || !strtotime($tanggalBooking)) {
        $errorStep1 = "Tanggal booking wajib diisi dengan format tanggal yang valid.";
    } elseif ($tanggalBooking < $minDateStr) {
        $errorStep1 = "Tanggal yang sudah terlewatkan tidak dapat dipilih. Minimal tanggal booking adalah hari ini (" . $minDateStr . ").";
    } elseif ($jamMulai === null || $jamSelesai === null) {
        $errorStep1 = "Format jam harus 24 jam (00:00 - 23:59) tanpa AM/PM, contoh: 08:00 dan 10:00.";
    } elseif ($jamSelesai <= $jamMulai) {
        $errorStep1 = "Jam selesai harus lebih besar dari jam mulai.";
    } elseif ($tanggalBooking === $todayStr && $jamMulai < $currentNow) {
        $errorStep1 = "Untuk tanggal hari ini (" . $todayStr . "), jam mulai tidak boleh sebelum waktu sekarang (" . $currentNow . " WIB).";
    } elseif ($opsError !== "") {
        $errorStep1 = $opsError;
    } elseif ($keperluan === "") {
        $errorStep1 = "Keperluan / judul kegiatan wajib diisi.";
    } else {
        $hasConflict = false;
        $conflictText = "";
        foreach ($bookedSlots as $slot) {
            if ($jamMulai < $slot["end"] && $jamSelesai > $slot["start"]) {
                $hasConflict = true;
                $conflictText = $slot["start"] . " - " . $slot["end"];
                break;
            }
        }

        $fixedText = "";
        if (!empty($fixedConflicts)) {
            $fc = $fixedConflicts[0];
            $fixedText = $fc["start"] . " - " . $fc["end"] . " (" . ($fc["day"] ?? "Jadwal tetap") . ")";
        }

        if ($hasConflict) {
            $errorStep1 = "Jadwal bentrok! Pada tanggal " . $tanggalBooking . " sudah ada booking di jam " . $conflictText . ".";
        } elseif ($fixedText !== "") {
            $errorStep1 = "Tidak bisa booking. Lab sedang ditutup pada jadwal tetap: " . $fixedText . ". Silakan pilih jam lain.";
        } else {
            $_SESSION["booking_draft"] = [
                "user_id"         => $userId,
                "nama"            => $profile["nama"],
                "identity_number" => $profile["identity_number"],
                "email"           => $profile["email"],
                "role"            => $profile["role"],
                "no_hp"           => $noHp,
                "prodi"           => $prodi,
                "kelas"           => $kelas,
                "lab_id"          => $selectedLabId,
                "tanggal_booking" => $tanggalBooking,
                "jam_mulai"       => $jamMulai,
                "jam_selesai"     => $jamSelesai,
                "keperluan"       => $keperluan,
            ];

            header("Location: booking_step2.php");
            exit;
        }
    }
}
}

$activeBookedSlots = (isset($conn) && $conn instanceof mysqli && $selectedLabId > 0 && $tanggalBooking !== "")
    ? getBookedSlots($conn, $selectedLabId, $tanggalBooking)
    : [];
$activeFixedSlots = [];
if (isset($conn) && $conn instanceof mysqli && $selectedLabId > 0 && $tanggalBooking !== "") {
    $chkFs = $conn->query("SHOW TABLES LIKE 'lab_fixed_schedules'");
    if ($chkFs && $chkFs->num_rows > 0) {
        $stFs = $conn->prepare("SELECT * FROM lab_fixed_schedules WHERE lab_id=? AND is_active=1");
        if ($stFs) {
            $stFs->bind_param('i', $selectedLabId);
            $stFs->execute();
            $resFs = $stFs->get_result();
            while ($resFs && ($rfs = $resFs->fetch_assoc())) {
                if (function_exists('labScheduleMatchesDate') && labScheduleMatchesDate($rfs, $tanggalBooking)) {
                    $activeFixedSlots[] = [
                        'start' => substr((string)($rfs['start_time'] ?? ''),0,5),
                        'end' => substr((string)($rfs['end_time'] ?? ''),0,5),
                        'note' => (string)($rfs['note'] ?? ''),
                    ];
                }
            }
            $stFs->close();
        }
    }
}

$quickSlots = [
    ["label" => "07:30 - 09:30", "start" => "07:30", "end" => "09:30"],
    ["label" => "09:30 - 11:30", "start" => "09:30", "end" => "11:30"],
    ["label" => "13:00 - 15:00", "start" => "13:00", "end" => "15:00"],
    ["label" => "15:00 - 17:00", "start" => "15:00", "end" => "17:00"],
    ["label" => "19:00 - 21:00", "start" => "19:00", "end" => "21:00"],
];

$active_menu = "lab_list";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Daftar Lab" => "lab_list.php"];
$breadcrumb_current = "Form Booking (Langkah 1)";
$search_action = "booking_step1.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Booking Langkah 1 - SIMLAB SAINTEK UIN SAIZU</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/booking-wizard.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .content-body .wizard-header .header-text p,
        .content-body .wizard-header .step-label,
        .content-body .card-form-header p,
        .content-body .form-group label,
        .content-body .form-group input,
        .content-body .form-group select,
        .content-body .slot-info-banner,
        .content-body .card-form-footer a,
        .content-body .card-form-footer button,
        .content-body .guide-number-list p {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        /* Input waktu yang lebih mudah dipilih */
        .time-24-box input[type="time"] {
            flex: 1;
            min-width: 0;
            height: 40px;
            border: none !important;
            background: transparent !important;
            padding: 0 !important;
            font-family: inherit;
            font-size: 15px;
            font-weight: 700;
            color: var(--text-main);
            outline: none;
        }
    </style>
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <div class="wizard-header">
                    <div class="header-title-box">
                        <div class="plus-icon-badge"><i class="fa-solid fa-plus"></i></div>
                        <div class="header-text">
                            <h2>Formulir Booking Lab</h2>
                            <p>Tanggal tersedia: mulai <strong><?= htmlspecialchars($minDateStr, ENT_QUOTES, "UTF-8") ?></strong> ke depan (tidak bisa tanggal terlewat) • Waktu WIB sekarang: <strong><?= htmlspecialchars($nowTimeStr, ENT_QUOTES, "UTF-8") ?></strong></p>
                        </div>
                    </div>
                    <div class="stepper-wrapper">
                        <div class="step-item active"><div class="step-circle"><span class="step-dot"></span></div><span class="step-label">INFORMASI KEGIATAN</span></div>
                        <div class="step-line"></div>
                        <div class="step-item"><div class="step-circle"></div><span class="step-label">PESERTA &amp; DOSEN</span></div>
                    </div>
                </div>

                <div class="wizard-layout">
                    <div class="wizard-card-container">
                        <form action="booking_step1.php?lab_id=<?= $selectedLabId ?>" method="POST" id="bookingStep1Form">
                            <input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION["csrf_booking_step1"], ENT_QUOTES, "UTF-8") ?>"
>
                            <div class="card-form-header">
                                <h3>Data Peminjam &amp; Jadwal (Format 24 Jam)</h3>
                                <p>Identitas terambil otomatis dari akun Anda; waktu memakai format 24 jam (00:00 - 23:59) tanpa AM/PM.</p>
                            </div>

                            <div class="form-body">
                                <?php if ($errorStep1 !== ""): ?>
                                    <div class="wizard-alert"><?= htmlspecialchars($errorStep1, ENT_QUOTES, "UTF-8") ?></div>
                                <?php endif; ?>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label>Nama Lengkap</label>
                                        <input type="text" value="<?= htmlspecialchars($profile["nama"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                    <div class="form-group">
                                        <label><?= $profile["role"] === "dosen" ? "NIP" : "NIM" ?></label>
                                        <input type="text" value="<?= htmlspecialchars($profile["identity_number"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                </div>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label>Email Institusi</label>
                                        <input type="email" value="<?= htmlspecialchars($profile["email"], ENT_QUOTES, "UTF-8") ?>" readonly>
                                    </div>
                                    <div class="form-group">
                                        <label for="no_hp">Nomor HP / WhatsApp</label>
                                        <input type="text" id="no_hp" name="no_hp" value="<?= htmlspecialchars($draft["no_hp"] ?? $profile["no_hp"], ENT_QUOTES, "UTF-8") ?>" placeholder="08xxxxxxxxxx" required>
                                    </div>
                                </div>

                                <div class="form-grid-2">
                                    <div class="form-group">
                                        <label for="prodi">Program Studi</label>
                                        <input type="text" id="prodi" name="prodi" value="<?= htmlspecialchars($draft["prodi"] ?? $profile["prodi"], ENT_QUOTES, "UTF-8") ?>" placeholder="Contoh: Informatika" required>
                                    </div>
                                    <div class="form-group">
                                        <label for="kelas">Kelas</label>
                                        <input type="text" id="kelas" name="kelas" value="<?= htmlspecialchars($draft["kelas"] ?? $profile["kelas"], ENT_QUOTES, "UTF-8") ?>" placeholder="Contoh: 5 Informatika C">
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="lab_id">Pilih Laboratorium</label>
                                    <div class="select-wrapper">
                                        <select id="lab_id" name="lab_id" required>
                                            <?php foreach ($labs as $l): ?>
                                                <?php $lid = (int) $l["id"]; ?>
                                                <option value="<?= $lid ?>" <?= $lid === $selectedLabId ? "selected" : "" ?>>
                                                    <?= htmlspecialchars((string) $l["nama_lab"], ENT_QUOTES, "UTF-8") ?> — <?= htmlspecialchars((string) $l["lokasi"], ENT_QUOTES, "UTF-8") ?> (Kap. <?= (int) $l["kapasitas"] ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="form-grid-3">
                                    <div class="form-group">
                                        <label for="tanggal_booking">Tanggal Booking</label>
                                        <input
                                            type="date"
                                            id="tanggal_booking"
                                            name="tanggal_booking"
                                            min="<?= htmlspecialchars($minDateStr, ENT_QUOTES, "UTF-8") ?>"
                                            value="<?= htmlspecialchars($tanggalBooking, ENT_QUOTES, "UTF-8") ?>"
                                            required
                                        >
                                    </div>

                                    <div class="form-group">
                                        <label for="jam_mulai">Mulai</label>
                                        <div class="time-24-box">
                                            <input
                                                type="time"
                                                id="jam_mulai"
                                                name="jam_mulai"
                                                value="<?= htmlspecialchars($initStart, ENT_QUOTES, "UTF-8") ?>"
                                                required
                                            >
                                        </div>
                                    </div>

                                    <div class="form-group">
                                        <label for="jam_selesai">Selesai</label>
                                        <div class="time-24-box">
                                            <input
                                                type="time"
                                                id="jam_selesai"
                                                name="jam_selesai"
                                                value="<?= htmlspecialchars($initEnd, ENT_QUOTES, "UTF-8") ?>"
                                                required
                                            >
                                        </div>
                                    </div>
                                </div>

                                <div class="slot-info-banner">
                                    <strong>Jam Terpakai pada <?= htmlspecialchars($tanggalBooking, ENT_QUOTES, "UTF-8") ?>:</strong>
                                    <?php if (empty($activeBookedSlots)): ?>
                                        <span>Belum ada jadwal booking terpakai pada tanggal ini.</span>
                                    <?php else: ?>
                                        <?php foreach ($activeBookedSlots as $bs): ?>
                                            <span class="slot-chip"><?= htmlspecialchars($bs["start"] . " - " . $bs["end"], ENT_QUOTES, "UTF-8") ?></span>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                    <?php if (!empty($activeFixedSlots)): ?>
                                        <div style="margin-top:8px; color:#b45309; font-size:12px;"><strong>Jam Tutup (Jadwal Tetap):</strong>
                                            <?php foreach ($activeFixedSlots as $fs): ?>
                                                <span class="slot-chip" style="background:#fff7ed;color:#c2410c;border-color:#fed7aa;"><?= htmlspecialchars($fs["start"] . " - " . $fs["end"], ENT_QUOTES, "UTF-8") ?></span>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (isset($conn) && $conn instanceof mysqli && $tanggalBooking !== ""): ?>
                                        <div style="margin-top:8px; color:#6b7280; font-size:12px;">
                                            <strong>Jam Operasional:</strong>
                                            <?= htmlspecialchars(opsHoursLabel($conn, $tanggalBooking), ENT_QUOTES, "UTF-8") ?>
                                        </div>
                                    <?php endif; ?>
                                </div>

                                <div class="form-group">
                                    <label for="keperluan">Keperluan / Judul Kegiatan</label>
                                    <input type="text" id="keperluan" name="keperluan" value="<?= htmlspecialchars((string) ($draft["keperluan"] ?? ""), ENT_QUOTES, "UTF-8") ?>" placeholder="Contoh: Praktikum Basis Data / Riset Tugas Akhir" required>
                                </div>
                            </div>

                            <div class="card-form-footer">
                                <a href="lab_list.php" class="btn-secondary-step">
                                    <i class="fa-solid fa-arrow-left"></i> Kembali ke Daftar Lab
                                </a>

                                <button type="submit" class="btn-submit-final">
                                    Lanjut ke Langkah 2 <i class="fa-solid fa-arrow-right"></i>
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="wizard-sidebar">
                        <div class="widget-card guide-widget">
                            <div class="widget-head"><i class="fa-regular fa-square"></i><h3>Aturan &amp; Panduan</h3></div>
                            <ol class="guide-number-list">
                                <li><span class="num-badge">1</span><p>Booking bisa dipilih untuk tanggal kapan saja mulai hari ini (<strong><?= htmlspecialchars($minDateStr, ENT_QUOTES, "UTF-8") ?></strong>), namun tanggal yang sudah terlewatkan tidak dapat dipilih.</p></li>
                                <li><span class="num-badge">2</span><p>Jika memilih tanggal hari ini, jam mulai otomatis tidak boleh sebelum jam sekarang (<strong><?= htmlspecialchars($nowTimeStr, ENT_QUOTES, "UTF-8") ?> WIB</strong>).</p></li>
                                <li><span class="num-badge">3</span><p>Jam yang sudah dibooking orang lain otomatis tidak bisa dipilih.</p></li>
                            </ol>
                        </div>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <script>
        (function () {
            const todayStr = <?= json_encode($todayStr) ?>;
            const nowHhMm = <?= json_encode($nowTimeStr) ?>;
            const dateInput = document.getElementById("tanggal_booking");
            const startInput = document.getElementById("jam_mulai");
            const endInput = document.getElementById("jam_selesai");

            function normalize24Time(raw) {
                const clean = String(raw || "").replace(/[^0-9:]/g, "");
                let hh = 0;
                let mm = 0;

                if (clean.includes(":")) {
                    const [hPart, mPart] = clean.split(":");
                    hh = parseInt(hPart || "0", 10);
                    mm = parseInt(mPart || "0", 10);
                } else if (clean.length >= 3) {
                    const padded = clean.padStart(4, "0");
                    hh = parseInt(padded.slice(0, 2), 10);
                    mm = parseInt(padded.slice(2, 4), 10);
                } else {
                    hh = parseInt(clean || "0", 10);
                    mm = 0;
                }

                if (Number.isNaN(hh)) hh = 0;
                if (Number.isNaN(mm)) mm = 0;
                hh = Math.min(23, Math.max(0, hh));
                mm = Math.min(59, Math.max(0, mm));

                return `${String(hh).padStart(2, "0")}:${String(mm).padStart(2, "0")}`;
            }

            function enforceMinDateAndTodayTime() {
                if (dateInput && dateInput.value && dateInput.value < todayStr) {
                    dateInput.value = todayStr;
                }
                if (!dateInput || !startInput) return;
                if (dateInput.value === todayStr) {
                    const currentNorm = normalize24Time(startInput.value);
                    if (currentNorm < nowHhMm) {
                        startInput.value = nowHhMm;
                    } else {
                        startInput.value = currentNorm;
                    }
                }
            }

            [startInput, endInput].forEach((inputEl) => {
                if (!inputEl) return;
                inputEl.addEventListener("blur", function () {
                    inputEl.value = normalize24Time(inputEl.value);
                    enforceMinDateAndTodayTime();
                });
            });

            document.querySelectorAll(".quick-slot-btn:not([disabled])").forEach((btn) => {
                btn.addEventListener("click", function () {
                    if (!startInput || !endInput) return;
                    startInput.value = btn.getAttribute("data-start") || "08:00";
                    endInput.value = btn.getAttribute("data-end") || "10:00";
                    enforceMinDateAndTodayTime();
                });
            });

            if (dateInput) {
                dateInput.addEventListener("change", enforceMinDateAndTodayTime);
                dateInput.addEventListener("input", enforceMinDateAndTodayTime);
            }
        })();
    </script>
    <script src="../assets/js/main.js"></script>
</body>
</html>