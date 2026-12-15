<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";
require_once __DIR__ . "/../includes/lab_schedule.php";
require_once __DIR__ . "/../includes/operational_hours.php";

/* =========================================
   IDENTITAS USER LOGIN
========================================= */
$currentUserId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

$todayStr = date("Y-m-d");
$selectedDate = trim($_GET["tgl"] ?? "");
if (
    $selectedDate === "" ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/', $selectedDate) ||
    !strtotime($selectedDate)
) {
    // Kalender mengikuti tanggal hari ini secara realtime.
    $selectedDate = $todayStr;
}

// Filter lab: pilih lab tertentu (0 = semua lab).
$selectedLab = (int) ($_GET["lab"] ?? 0);
$quickFilter = trim($_GET["filter"] ?? "");

$tsSelected = strtotime($selectedDate);
$year = (int) date("Y", $tsSelected);
$month = (int) date("m", $tsSelected);

$firstOfMonthTs = strtotime(sprintf("%04d-%02d-01", $year, $month));
$daysInMonth = (int) date("t", $firstOfMonthTs);
$startWeekday = (int) date("w", $firstOfMonthTs);

$prevMonthStr = date("Y-m-d", strtotime("-1 month", $firstOfMonthTs));
$nextMonthStr = date("Y-m-d", strtotime("+1 month", $firstOfMonthTs));
$prevDayStr = date("Y-m-d", strtotime("-1 day", $tsSelected));
$nextDayStr = date("Y-m-d", strtotime("+1 day", $tsSelected));

$monthNamesEn = [
    1 => "January", 2 => "February", 3 => "March", 4 => "April",
    5 => "May", 6 => "June", 7 => "July", 8 => "August",
    9 => "September", 10 => "October", 11 => "November", 12 => "December",
];

$dayNamesId = [
    "Sunday" => "Minggu",
    "Monday" => "Senin",
    "Tuesday" => "Selasa",
    "Wednesday" => "Rabu",
    "Thursday" => "Kamis",
    "Friday" => "Jumat",
    "Saturday" => "Sabtu",
];

$monthNamesId = [
    1 => "Januari", 2 => "Februari", 3 => "Maret", 4 => "April",
    5 => "Mei", 6 => "Juni", 7 => "Juli", 8 => "Agustus",
    9 => "September", 10 => "Oktober", 11 => "November", 12 => "Desember",
];

$dayId = $dayNamesId[date("l", $tsSelected)] ?? date("l", $tsSelected);
$monthId = $monthNamesId[$month] ?? date("F", $tsSelected);

$agendaHeadingDate = $dayId . ", " . (int) date("d", $tsSelected) . " " . $monthId . " " . $year;
$monthYearLabel = ($monthNamesId[$month] ?? date("F", $tsSelected)) . " " . $year;

$agendas = [];
$hasDbRows = false;

/* =========================================
   DAFTAR LAB UNTUK FILTER PILIH LAB
========================================= */
$labOptions = [];
if (isset($conn) && $conn instanceof mysqli) {
    $checkLabs = $conn->query("SHOW TABLES LIKE 'labs'");
    if ($checkLabs && $checkLabs->num_rows > 0) {
        $resLabs = $conn->query("SELECT id, nama_lab FROM labs ORDER BY nama_lab ASC");
        while ($resLabs && ($rowLab = $resLabs->fetch_assoc())) {
            $labOptions[] = [
                "id" => (int) $rowLab["id"],
                "nama_lab" => (string) $rowLab["nama_lab"],
            ];
        }
    }
}

/* =========================================
   TANGGAL YANG MEMILIKI BOOKING / JADWAL TETAP
   (UNTUK TITIK MERAH PADA KALENDER)
========================================= */
$markedDates = [];
$holidayDates = [];
$fixedRules = [];

if (isset($conn) && $conn instanceof mysqli) {
    // Hari libur akademik dari pengaturan admin.
    $holidayCfg = opsLoadConfig($conn);
    foreach (($holidayCfg["holidays"] ?? []) as $holidayRaw) {
        $holidayIso = opsParseHolidayDate((string) $holidayRaw);
        if ($holidayIso !== null) {
            $holidayDates[$holidayIso] = true;
            $markedDates[$holidayIso] = true;
        }
    }


    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0) {
        $monthStart = sprintf("%04d-%02d-01", $year, $month);
        $monthEnd = sprintf("%04d-%02d-%02d", $year, $month, $daysInMonth);

        $sqlMark = "
            SELECT DISTINCT b.tanggal_booking AS tanggal
            FROM bookings b
            WHERE b.tanggal_booking BETWEEN ? AND ?
              AND LOWER(COALESCE(b.status, 'pending')) NOT IN
                  ('ditolak', 'rejected', 'dibatalkan', 'cancelled', 'canceled')
        ";
        $markParams = [$monthStart, $monthEnd];
        $markTypes = "ss";
        if ($selectedLab > 0) {
            $sqlMark .= " AND b.lab_id = ?";
            $markParams[] = $selectedLab;
            $markTypes .= "i";
        }

        $stmtMark = $conn->prepare($sqlMark);
        if ($stmtMark) {
            $stmtMark->bind_param($markTypes, ...$markParams);
            $stmtMark->execute();
            $resMark = $stmtMark->get_result();
            while ($resMark && ($rowMark = $resMark->fetch_assoc())) {
                $markedDates[(string) $rowMark["tanggal"]] = true;
            }
            $stmtMark->close();
        }
    }

    $checkFixed = $conn->query("SHOW TABLES LIKE 'lab_fixed_schedules'");
    if ($checkFixed && $checkFixed->num_rows > 0) {
        $resFixed = $conn->query("SELECT * FROM lab_fixed_schedules WHERE is_active = 1");
        while ($resFixed && ($rowFixed = $resFixed->fetch_assoc())) {
            $fixedRules[] = $rowFixed;
        }

        for ($d = 1; $d <= $daysInMonth; $d++) {
            $cellDate = sprintf("%04d-%02d-%02d", $year, $month, $d);
            foreach ($fixedRules as $rule) {
                if ($selectedLab > 0 && (int) ($rule["lab_id"] ?? 0) !== $selectedLab) {
                    continue;
                }
                if (labScheduleMatchesDate($rule, $cellDate)) {
                    $markedDates[$cellDate] = true;
                    break;
                }
            }
        }
    }
}

/* =========================================
   AMBIL BOOKING DARI DATABASE
========================================= */
if (isset($conn) && $conn instanceof mysqli) {
    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");

    if ($checkBookings && $checkBookings->num_rows > 0) {
        $sql = "
            SELECT
                b.id,
                b.user_id,
                b.keperluan,
                b.keterangan,
                b.tanggal_booking,
                b.jam_mulai,
                b.jam_selesai,
                b.status,
                COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab,
                COALESCE(l.lokasi, 'Gedung Saintek') AS lokasi,
                COALESCE(u.nama, 'Civitas Akademika') AS peminjam
            FROM bookings b
            LEFT JOIN labs l ON b.lab_id = l.id
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.tanggal_booking = ?
              AND LOWER(b.status) NOT IN (
                  'ditolak',
                  'rejected',
                  'dibatalkan',
                  'cancelled',
                  'canceled'
              )
        ";

        $params = [$selectedDate];
        $types = "s";

        if ($selectedLab > 0) {
            $sql .= " AND b.lab_id = ?";
            $params[] = $selectedLab;
            $types .= "i";
        }

        if ($quickFilter !== "") {
            $sql .= "
                AND (
                    l.nama_lab LIKE ?
                    OR b.keperluan LIKE ?
                    OR b.keterangan LIKE ?
                )
            ";

            $likeF = "%" . $quickFilter . "%";
            $params[] = $likeF;
            $params[] = $likeF;
            $params[] = $likeF;
            $types .= "sss";
        }

        $sql .= " ORDER BY b.jam_mulai ASC";

        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();

            $res = $stmt->get_result();

            while ($row = $res->fetch_assoc()) {
                $hasDbRows = true;
                $agendas[] = $row;
            }

            $stmt->close();
        }
    }
}

/* =========================================
   AMBIL JADWAL TETAP (LAB DITUTUP) PADA TANGGAL INI
========================================= */
if (!empty($fixedRules)) {
    $labNameById = [];
    foreach ($labOptions as $lo) {
        $labNameById[$lo["id"]] = $lo["nama_lab"];
    }

    foreach ($fixedRules as $rule) {
        $ruleLabId = (int) ($rule["lab_id"] ?? 0);
        if ($selectedLab > 0 && $ruleLabId !== $selectedLab) {
            continue;
        }
        if (!labScheduleMatchesDate($rule, $selectedDate)) {
            continue;
        }

        $hasDbRows = true;
        $agendas[] = [
            "id" => 0,
            "user_id" => 0,
            "keperluan" => trim((string) ($rule["note"] ?? "")) !== ""
                ? (string) $rule["note"]
                : "Lab Ditutup (Jadwal Tetap)",
            "nama_lab" => $labNameById[$ruleLabId] ?? "Laboratorium Saintek",
            "lokasi" => "-",
            "jam_mulai" => (string) $rule["start_time"],
            "jam_selesai" => (string) $rule["end_time"],
            "status" => "jadwal_tetap",
            "peminjam" => "Jadwal Tetap",
        ];
    }
}

/* =========================================
   AMBIL BOOKING YANG SUDAH MEMILIKI LOGBOOK
   KHUSUS USER YANG SEDANG LOGIN
========================================= */
$logbookBookingIds = [];

if (
    $currentUserId > 0 &&
    isset($conn) &&
    $conn instanceof mysqli
) {
    $checkLogbook = $conn->query("SHOW TABLES LIKE 'logbook_entries'");

    if ($checkLogbook && $checkLogbook->num_rows > 0) {
        $stmtLogbook = $conn->prepare("
            SELECT booking_id
            FROM logbook_entries
            WHERE user_id = ?
        ");

        if ($stmtLogbook) {
            $stmtLogbook->bind_param("i", $currentUserId);
            $stmtLogbook->execute();

            $resultLogbook = $stmtLogbook->get_result();

            while ($rowLogbook = $resultLogbook->fetch_assoc()) {
                $logbookBookingIds[] = (int) $rowLogbook["booking_id"];
            }

            $stmtLogbook->close();
        }
    }
}

/* =========================================
   BADGE STATUS AGENDA
========================================= */
function renderAgendaBadge(string $status): string
{
    $st = strtolower(trim($status));

    return match ($st) {
        "disetujui", "approved", "selesai" =>
            '<span class="badge-agenda approved">DISETUJUI</span>',

        "pending", "menunggu" =>
            '<span class="badge-agenda pending">PENDING</span>',

        "jadwal_tetap", "ditutup" =>
            '<span class="badge-agenda closed">DITUTUP</span>',

        default =>
            '<span class="badge-agenda pending">' .
            strtoupper(htmlspecialchars($status, ENT_QUOTES, "UTF-8")) .
            '</span>',
    };
}

$quickFilters = [
    "Ilmu Lingkungan",
    "Arsitektur",
    "Informatika",
    "Perpustakaan",
];

$active_menu = "jadwal";

$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Jadwal";
$search_action = "jadwal.php";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Jadwal Penggunaan Lab - SIMLAB SAINTEK UIN SAIZU</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/jadwal.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">

    <style>
        /* Perbesar subjudul header & tombol booking */
        .content-body .page-header-row .header-text p,
        .content-body .page-header-row .btn-new-booking {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar label hari, angka tanggal, & catatan penting pada kalender */
        .content-body .calendar-card .current-month-year {
            font-size: 15px !important;
        }

        .content-body .calendar-card .day-name,
        .content-body .calendar-card .day-num {
            font-size: 13.5px !important;
        }

        .content-body .notes-card .notes-text {
            font-size: 14px !important;
            line-height: 1.55 !important;
        }

        /* Perbesar subjudul agenda & input pencarian lab */
        .content-body .agenda-section-header .agenda-title-box p,
        .content-body .agenda-section-header .agenda-search-input input {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar lokasi, jam/peminjam, & badge status pada kartu agenda */
        .content-body .agenda-card .agenda-title {
            font-size: 16.5px !important;
            line-height: 1.35 !important;
        }

        .content-body .agenda-card .agenda-location,
        .content-body .agenda-card .agenda-meta,
        .content-body .agenda-card .agenda-meta span {
            font-size: 13.5px !important;
            line-height: 1.5 !important;
        }

        .content-body .agenda-card .badge-agenda {
            font-size: 12.5px !important;
            letter-spacing: 0.4px;
        }

        /* Perbesar label pada kartu filter cepat */
        .content-body .quick-filter-grid .filter-card,
        .content-body .quick-filter-grid .filter-card span {
            font-size: 14.5px !important;
            line-height: 1.45 !important;
        }

        /* Tombol logbook pada kartu agenda */
        .btn-logbook-jadwal {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            margin-top: 9px;
            padding: 8px 11px;
            border-radius: 7px;
            background: #fff7df;
            color: #946900;
            border: 1px solid #f0d88f;
            text-decoration: none;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
            transition: background 0.2s ease;
        }

        .btn-logbook-jadwal:hover {
            background: #fce9b2;
        }

        .btn-logbook-jadwal i {
            font-size: 12px;
        }

        .agenda-status {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            justify-content: center;
            gap: 3px;
        }

        /* Badge untuk lab yang ditutup karena jadwal tetap */
        .badge-agenda.closed {
            background: #fee2e2;
            color: #b91c1c;
        }

        /* Titik merah pada tanggal yang punya booking / jadwal tetap */
        .day-num {
            position: relative;
        }

        .day-num .event-dot {
            position: absolute;
            right: 3px;
            bottom: 4px;
            width: 5px;
            height: 5px;
            border-radius: 50%;
            background: #ef4444;
            box-shadow: 0 0 0 1px rgba(255, 255, 255, 0.8);
        }

        .day-num.today {
            box-shadow: inset 0 0 0 1.5px #f5c400;
        }

        /* Tanggal hari libur akademik ditandai merah */
        .day-num.holiday {
            background: #fee2e2;
            color: #dc2626;
            font-weight: 800;
        }

        .day-num.holiday .event-dot {
            background: #dc2626;
        }

        .day-num.holiday:hover {
            background: #fecaca;
        }

        /* Angka hari Minggu merah tanpa lingkaran */
        .day-num.sunday {
            color: #dc2626;
            background: transparent;
        }

        .day-num.sunday.active {
            background: var(--primary-yellow);
            color: #dc2626;
        }

        .day-num.sunday.holiday {
            background: #fee2e2;
            color: #b91c1c;
        }

        /* Filter pilih lab menggantikan pencarian teks */
        .agenda-search-input select {
            width: 100%;
            height: 36px;
            padding: 0 10px;
            border-radius: 8px;
            border: 1px solid #e5e7eb;
            background: #ffffff;
            font-family: inherit;
            font-size: 12px;
            color: var(--text-main);
            outline: none;
        }

        .agenda-search-input select:focus {
            border-color: var(--primary-yellow);
        }

        @media (max-width: 600px) {
            .agenda-status {
                align-items: flex-start;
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

            <div class="page-header-row">
                <div class="header-text">
                    <h2>Jadwal Penggunaan Lab</h2>
                    <p>Lihat ketersediaan dan agenda harian seluruh laboratorium Fakultas Saintek.</p>
                </div>

                <a href="booking_step1.php" class="btn-new-booking">
                    <i class="fa-regular fa-square"></i>
                    Booking Jadwal Baru
                </a>
            </div>

            <div class="jadwal-layout">

                <!-- LEFT COLUMN -->
                <div class="left-jadwal-column">

                    <div class="calendar-card">

                        <div class="calendar-header">
                            <h3>Kalender Akademik</h3>

                            <div class="calendar-nav-top">
                                <a
                                    href="jadwal.php?tgl=<?= urlencode($prevDayStr) ?>&lab=<?= (int) $selectedLab ?>&filter=<?= urlencode($quickFilter) ?>"
                                    class="cal-arrow-btn"
                                    title="Hari Sebelumnya"
                                >
                                    <i class="fa-solid fa-chevron-left"></i>
                                </a>

                                <a
                                    href="jadwal.php?tgl=<?= urlencode($nextDayStr) ?>&lab=<?= (int) $selectedLab ?>&filter=<?= urlencode($quickFilter) ?>"
                                    class="cal-arrow-btn"
                                    title="Hari Berikutnya"
                                >
                                    <i class="fa-solid fa-chevron-right"></i>
                                </a>
                            </div>
                        </div>

                        <div class="calendar-month-selector">

                            <a
                                href="jadwal.php?tgl=<?= urlencode($prevMonthStr) ?>&lab=<?= (int) $selectedLab ?>&filter=<?= urlencode($quickFilter) ?>"
                                class="month-arrow"
                                title="Bulan Sebelumnya"
                            >
                                <i class="fa-solid fa-chevron-left"></i>
                            </a>

                            <span class="current-month-year">
                                <?= htmlspecialchars($monthYearLabel, ENT_QUOTES, "UTF-8") ?>
                            </span>

                            <a
                                href="jadwal.php?tgl=<?= urlencode($nextMonthStr) ?>&lab=<?= (int) $selectedLab ?>&filter=<?= urlencode($quickFilter) ?>"
                                class="month-arrow"
                                title="Bulan Berikutnya"
                            >
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>

                        </div>

                        <div class="calendar-grid">

                            <div class="day-name">Min</div>
                            <div class="day-name">Sen</div>
                            <div class="day-name">Sel</div>
                            <div class="day-name">Rab</div>
                            <div class="day-name">Kam</div>
                            <div class="day-name">Jum</div>
                            <div class="day-name">Sab</div>

                            <?php
                            $prevMonthTotalDays = (int) date("t", strtotime("-1 month", $firstOfMonthTs));
                            $prevMonthPrefix = date("Y-m", strtotime("-1 month", $firstOfMonthTs));
                            $nextMonthPrefix = date("Y-m", strtotime("+1 month", $firstOfMonthTs));
                            $mutedHref = static function (string $date) use ($selectedLab, $quickFilter): string {
                                return "jadwal.php?tgl=" . urlencode($date) .
                                    "&lab=" . (int) $selectedLab .
                                    "&filter=" . urlencode($quickFilter);
                            };

                            for ($i = $startWeekday - 1; $i >= 0; $i--) {
                                $prevDayNum = $prevMonthTotalDays - $i;
                                $prevDate = sprintf("%s-%02d", $prevMonthPrefix, $prevDayNum);
                                echo '<a href="' .
                                    htmlspecialchars($mutedHref($prevDate), ENT_QUOTES, "UTF-8") .
                                    '" class="day-num muted">' . $prevDayNum . '</a>';
                            }

                            for ($d = 1; $d <= $daysInMonth; $d++) {
                                $dateCell = sprintf("%04d-%02d-%02d", $year, $month, $d);
                                $isActive = ($dateCell === $selectedDate);
                                $isToday = ($dateCell === $todayStr);
                                $isSunday = ((int) date("w", strtotime($dateCell)) === 0);
                                $isHoliday = isset($holidayDates[$dateCell]);
                                $hasEvent = isset($markedDates[$dateCell]);

                                $hrefCell = "jadwal.php?tgl=" .
                                    urlencode($dateCell) .
                                    "&lab=" . (int) $selectedLab .
                                    "&filter=" . urlencode($quickFilter);

                                echo '<a href="' .
                                    htmlspecialchars($hrefCell, ENT_QUOTES, "UTF-8") .
                                    '" class="day-num' .
                                    ($isActive ? ' active' : '') .
                                    ($isToday ? ' today' : '') .
                                    ($isSunday ? ' sunday' : '') .
                                    ($isHoliday ? ' holiday' : '') .
                                    '">' . $d .
                                    ($hasEvent ? '<span class="event-dot"></span>' : '') .
                                    '</a>';
                            }

                            $totalCells = $startWeekday + $daysInMonth;
                            $trailing = (7 - ($totalCells % 7)) % 7;

                            for ($t = 1; $t <= $trailing; $t++) {
                                $nextDate = sprintf("%s-%02d", $nextMonthPrefix, $t);
                                echo '<a href="' .
                                    htmlspecialchars($mutedHref($nextDate), ENT_QUOTES, "UTF-8") .
                                    '" class="day-num muted">' . $t . '</a>';
                            }
                            ?>

                        </div>
                    </div>

                    <div class="notes-card">

                        <div class="notes-head">
                            <span class="notes-dot"></span>
                            <h4>Catatan Penting</h4>
                        </div>

                        <p class="notes-text">
                            Waktu operasional laboratorium adalah Senin - Jumat, pukul 07:30 - 18:00 WIB. Peminjaman di luar jam operasional memerlukan izin khusus dekanat.
                        </p>

                    </div>

                </div>

                <!-- RIGHT COLUMN -->
                <div class="right-jadwal-column">

                    <div class="agenda-section-header">

                        <div class="agenda-title-box">
                            <h3>
                                Agenda: <?= htmlspecialchars($agendaHeadingDate, ENT_QUOTES, "UTF-8") ?>
                            </h3>

                            <p>
                                Menampilkan <?= count($agendas) ?> agenda booking dan jadwal tetap.
                            </p>
                        </div>

                        <form method="GET" action="jadwal.php" class="agenda-search-input">

                            <input
                                type="hidden"
                                name="tgl"
                                value="<?= htmlspecialchars($selectedDate, ENT_QUOTES, "UTF-8") ?>"
                            >

                            <?php if ($quickFilter !== ""): ?>
                                <input
                                    type="hidden"
                                    name="filter"
                                    value="<?= htmlspecialchars($quickFilter, ENT_QUOTES, "UTF-8") ?>"
                                >
                            <?php endif; ?>

                            <select name="lab" onchange="this.form.submit()" aria-label="Pilih Lab">
                                <option value="0">Semua Lab</option>
                                <?php foreach ($labOptions as $labOpt): ?>
                                    <option value="<?= (int) $labOpt['id'] ?>" <?= $selectedLab === (int) $labOpt['id'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($labOpt['nama_lab'], ENT_QUOTES, 'UTF-8') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>

                        </form>

                    </div>

                    <div class="agenda-list">

                        <?php if (empty($agendas)): ?>

                            <div class="agenda-empty-card">
                                <p>
                                    Tidak ada agenda kegiatan laboratorium pada tanggal ini sesuai filter yang dipilih.
                                </p>

                                <a
                                    href="jadwal.php?tgl=<?= urlencode($selectedDate) ?>"
                                    class="btn-reset-agenda"
                                >
                                    Tampilkan Semua Agenda Tanggal Ini
                                </a>
                            </div>

                        <?php else: ?>

                            <?php foreach ($agendas as $ag): ?>

                                <?php
                                $jamM = substr(
                                    (string) ($ag["jam_mulai"] ?? "08:00:00"),
                                    0,
                                    5
                                );

                                $jamS = substr(
                                    (string) ($ag["jam_selesai"] ?? "10:00:00"),
                                    0,
                                    5
                                );

                                $stVal = strtolower(
                                    trim((string) ($ag["status"] ?? "pending"))
                                );

                                $iconClass = in_array(
                                    $stVal,
                                    ["pending", "menunggu"],
                                    true
                                )
                                    ? "fa-regular fa-circle"
                                    : "fa-regular fa-square";

                                /* Identitas booking asli */
                                $agendaBookingId = (int) ($ag["id"] ?? 0);
                                $agendaOwnerId = (int) ($ag["user_id"] ?? 0);

                                /* Status persetujuan */
                                $agendaApproved = in_array(
                                    $stVal,
                                    ["disetujui", "approved"],
                                    true
                                );

                                /* Pemeriksaan kepemilikan */
                                $isMyBooking = (
                                    $currentUserId > 0 &&
                                    $agendaOwnerId === $currentUserId
                                );

                                /* Pemeriksaan laporan */
                                $agendaHasLogbook = in_array(
                                    $agendaBookingId,
                                    $logbookBookingIds,
                                    true
                                );
                                ?>

                                <div class="agenda-card">

                                    <div class="agenda-thumb">
                                        <i class="<?= $iconClass ?>"></i>
                                    </div>

                                    <div class="agenda-info">

                                        <h4 class="agenda-title">
                                            <?= htmlspecialchars(
                                                (string) ($ag["keperluan"] ?? "Kegiatan Lab"),
                                                ENT_QUOTES,
                                                "UTF-8"
                                            ) ?>
                                        </h4>

                                        <div class="agenda-location">
                                            <i class="fa-solid fa-diamond"></i>

                                            <span>
                                                <?= htmlspecialchars(
                                                    (string) ($ag["nama_lab"] ?? "Laboratorium Saintek"),
                                                    ENT_QUOTES,
                                                    "UTF-8"
                                                ) ?>
                                            </span>
                                        </div>

                                        <div class="agenda-meta">

                                            <span>
                                                <i class="fa-regular fa-circle"></i>
                                                <?= htmlspecialchars(
                                                    $jamM . " - " . $jamS . " WIB",
                                                    ENT_QUOTES,
                                                    "UTF-8"
                                                ) ?>
                                            </span>

                                            <span>
                                                <i class="fa-regular fa-circle"></i>
                                                <?= htmlspecialchars(
                                                    (string) ($ag["peminjam"] ?? "Civitas Akademika"),
                                                    ENT_QUOTES,
                                                    "UTF-8"
                                                ) ?>
                                            </span>

                                        </div>

                                    </div>

                                    <div class="agenda-status">

                                        <?= renderAgendaBadge(
                                            (string) ($ag["status"] ?? "pending")
                                        ) ?>

                                        <?php if (
                                            $agendaBookingId > 0 &&
                                            $isMyBooking &&
                                            $agendaApproved
                                        ): ?>

                                            <?php if ($agendaHasLogbook): ?>

                                                <a
                                                    href="logbook_input.php?id=<?= $agendaBookingId ?>"
                                                    class="btn-logbook-jadwal"
                                                >
                                                    <i class="fa-regular fa-eye"></i>
                                                    Lihat Logbook
                                                </a>

                                            <?php else: ?>

                                                <a
                                                    href="logbook_input.php?id=<?= $agendaBookingId ?>"
                                                    class="btn-logbook-jadwal"
                                                >
                                                    <i class="fa-solid fa-pen-to-square"></i>
                                                    Isi Logbook
                                                </a>

                                            <?php endif; ?>

                                        <?php endif; ?>

                                    </div>

                                </div>

                            <?php endforeach; ?>

                        <?php endif; ?>

                    </div>

                </div>

            </div>

            <!-- BOTTOM QUICK FILTER CARDS GRID -->
            <div class="quick-filter-grid">

                <?php foreach ($quickFilters as $qf): ?>

                    <?php
                    $isQfActive = (strcasecmp($quickFilter, $qf) === 0);
                    $nextQf = $isQfActive ? "" : $qf;

                    $qfUrl = "jadwal.php?tgl=" .
                        urlencode($selectedDate) .
                        "&lab=" . (int) $selectedLab .
                        ($nextQf !== ""
                            ? "&filter=" . urlencode($nextQf)
                            : "");
                    ?>

                    <a
                        href="<?= htmlspecialchars($qfUrl, ENT_QUOTES, "UTF-8") ?>"
                        class="filter-card <?= $isQfActive ? "active" : "" ?>"
                    >
                        <i class="fa-regular fa-square"></i>

                        <span>
                            <?= htmlspecialchars($qf, ENT_QUOTES, "UTF-8") ?>
                        </span>
                    </a>

                <?php endforeach; ?>

            </div>

        </main>

        <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>

    </div>

</div>

<script src="../assets/js/main.js"></script>

</body>
</html>
