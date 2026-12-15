<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";
require_once __DIR__ . "/../includes/lab_schedule.php";
require_once __DIR__ . "/../includes/operational_hours.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function manualGetCols(mysqli $conn, string $table): array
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

function manualLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

function parseSlotTimeRange(string $slotText): array
{
    if (preg_match("/(\d{1,2})[:.](\d{2})\s*[-–]\s*(\d{1,2})[:.](\d{2})/", $slotText, $m)) {
        $start = sprintf("%02d:%02d:00", (int) $m[1], (int) $m[2]);
        $end = sprintf("%02d:%02d:00", (int) $m[3], (int) $m[4]);
        return [$start, $end];
    }
    return ["10:00:00", "12:00:00"];
}

function parseDateToIso(string $rawDate): string
{
    $rawDate = trim($rawDate);
    if ($rawDate === "") {
        return date("Y-m-d");
    }
    if (preg_match("/^\d{4}-\d{2}-\d{2}$/", $rawDate)) {
        return $rawDate;
    }
    $bulanMap = [
        "januari" => "01", "jan" => "01",
        "februari" => "02", "feb" => "02",
        "maret" => "03", "mar" => "03",
        "april" => "04", "apr" => "04",
        "mei" => "05",
        "juni" => "06", "jun" => "06",
        "juli" => "07", "jul" => "07",
        "agustus" => "08", "agu" => "08", "ags" => "08",
        "september" => "09", "sep" => "09",
        "oktober" => "10", "okt" => "10",
        "november" => "11", "nov" => "11",
        "desember" => "12", "des" => "12",
    ];
    $lower = strtolower($rawDate);
    foreach ($bulanMap as $idBulan => $numBulan) {
        if (preg_match("/^(\d{1,2})\s+" . preg_quote($idBulan, "/") . "\s+(\d{4})$/", $lower, $m)) {
            return sprintf("%04d-%s-%02d", (int) $m[2], $numBulan, (int) $m[1]);
        }
    }
    $ts = strtotime($rawDate);
    return $ts ? date("Y-m-d", $ts) : date("Y-m-d");
}

$bCols = [];
$lCols = [];
$labsData = [];

if (isset($conn) && $conn instanceof mysqli) {
    $bCols = manualGetCols($conn, "bookings");
    $lCols = manualGetCols($conn, "labs");

    if (!empty($lCols)) {
        $selLabCols = ["id"];
        $selLabCols[] = isset($lCols["nama_lab"]) ? "nama_lab" : (isset($lCols["nama"]) ? "nama AS nama_lab" : "CONCAT('Lab #', id) AS nama_lab");
        if (isset($lCols["lokasi"])) {
            $selLabCols[] = "lokasi";
        }
        $rLabs = $conn->query("SELECT " . implode(", ", $selLabCols) . " FROM labs ORDER BY id ASC");
        if ($rLabs) {
            while ($lr = $rLabs->fetch_assoc()) {
                $labsData[] = $lr;
            }
        }
    }
}

$formValues = [
    "nama_mitra" => "PT BioTech Nusa",
    "nama_pic" => "Rina Wijaya",
    "email_pic" => "rina@biotech.co.id",
    "telepon_pic" => "0812 3456 7890",
    "laboratorium" => !empty($labsData) ? (string) ($labsData[0]["nama_lab"] ?? "Lab Kimia Dasar") : "Lab Kimia Dasar",
    "ruangan" => !empty($labsData[0]["lokasi"]) ? (string) $labsData[0]["lokasi"] : "Ruang 103, Saintek L.1",
    "tanggal" => date("Y-m-d", strtotime("+1 day")),
    "slot_jam" => "10:00 - 12:00",
    "jumlah_peserta" => "20",
    "tujuan_kegiatan" => "Kunjungan riset mitra",
    "kirim_eticket" => true,
];

$flashMsg = "";
$flashType = "error";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $formValues["nama_mitra"] = trim($_POST["nama_mitra"] ?? "");
    $formValues["nama_pic"] = trim($_POST["nama_pic"] ?? "");
    $formValues["email_pic"] = trim($_POST["email_pic"] ?? "");
    $formValues["telepon_pic"] = trim($_POST["telepon_pic"] ?? "");
    $formValues["laboratorium"] = trim($_POST["laboratorium"] ?? "");
    $formValues["ruangan"] = trim($_POST["ruangan"] ?? "");
    $formValues["tanggal"] = trim($_POST["tanggal"] ?? "");
    $formValues["slot_jam"] = trim($_POST["slot_jam"] ?? "");
    $formValues["jumlah_peserta"] = trim($_POST["jumlah_peserta"] ?? "");
    $formValues["tujuan_kegiatan"] = trim($_POST["tujuan_kegiatan"] ?? "");
    $formValues["kirim_eticket"] = isset($_POST["kirim_eticket"]);

    $pesertaInt = (int) preg_replace("/\D+/", "", $formValues["jumlah_peserta"]);
    if ($pesertaInt <= 0) {
        $pesertaInt = 20;
    }

    $isoDate = parseDateToIso($formValues["tanggal"]);
    [$jamMulai, $jamSelesai] = parseSlotTimeRange($formValues["slot_jam"]);

    if (
        $formValues["nama_mitra"] === "" ||
        $formValues["nama_pic"] === "" ||
        $formValues["laboratorium"] === "" ||
        $isoDate === ""
    ) {
        $flashMsg = "Lengkapi Nama Instansi/Mitra, Nama PIC, Laboratorium, dan Tanggal.";
        $flashType = "error";
    } else {
        $matchedLabId = 0;
        foreach ($labsData as $ld) {
            if (strcasecmp(trim((string) ($ld["nama_lab"] ?? "")), $formValues["laboratorium"]) === 0) {
                $matchedLabId = (int) ($ld["id"] ?? 0);
                break;
            }
        }

        $hasConflict = false;
        if (isset($conn) && $conn instanceof mysqli && !empty($bCols) && $matchedLabId > 0 && isset($bCols["lab_id"], $bCols["tanggal_booking"], $bCols["jam_mulai"], $bCols["jam_selesai"])) {
            $stConf = $conn->prepare("
                SELECT COUNT(*) AS cnt FROM bookings
                WHERE lab_id = ? AND tanggal_booking = ?
                AND LOWER(COALESCE(status, 'pending')) IN ('disetujui', 'approved', 'pending', 'menunggu')
                AND jam_mulai < ? AND jam_selesai > ?
            ");
            if ($stConf) {
                $stConf->bind_param("isss", $matchedLabId, $isoDate, $jamSelesai, $jamMulai);
                $stConf->execute();
                $rConf = $stConf->get_result()->fetch_assoc();
                $stConf->close();
                if ((int) ($rConf["cnt"] ?? 0) > 0) {
                    $hasConflict = true;
                }
            }
        }

        $fixedConflictMsg = "";
        if (!$hasConflict && isset($conn) && $conn instanceof mysqli && $matchedLabId > 0) {
            $fixedConflicts = labIsScheduleConflict($conn, $matchedLabId, $isoDate, $jamMulai, $jamSelesai);
            if (!empty($fixedConflicts)) {
                $fc = $fixedConflicts[0];
                $fixedConflictMsg = "Lab ditutup jadwal tetap ({$fc['day']} {$fc['start']}-{$fc['end']}).";
            }
        }

        $opsErrorMsg = "";
        if (isset($conn) && $conn instanceof mysqli) {
            $opsResult = opsCheckBooking($conn, $isoDate, $jamMulai, $jamSelesai);
            if (!$opsResult["ok"]) {
                $opsErrorMsg = $opsResult["message"];
            }
        }

        if ($opsErrorMsg !== "") {
            $flashMsg = $opsErrorMsg;
            $flashType = "error";
        } elseif ($hasConflict) {
            $flashMsg = "Jadwal bentrok pada {$formValues["laboratorium"]} tanggal {$isoDate} pukul " . substr($jamMulai, 0, 5) . " - " . substr($jamSelesai, 0, 5) . ".";
            $flashType = "error";
        } elseif ($fixedConflictMsg !== "") {
            $flashMsg = $fixedConflictMsg . " Pilih jam lain.";
            $flashType = "error";
        } else {
            $insertedId = 0;
            $kodeBooking = "BKG-" . date("Ymd") . "-" . rand(100, 999);
            $pemohonDisplay = $formValues["nama_mitra"] . " - " . $formValues["nama_pic"];

            if (isset($conn) && $conn instanceof mysqli && !empty($bCols)) {
                $insCols = [];
                $insPh = [];
                $insTypes = "";
                $insVals = [];

                $candidates = [
                    ["col" => "kode_booking",    "t" => "s", "v" => $kodeBooking],
                    ["col" => "user_id",         "t" => "i", "v" => $adminId > 0 ? $adminId : null],
                    ["col" => "lab_id",          "t" => "i", "v" => $matchedLabId > 0 ? $matchedLabId : null],
                    ["col" => "nama_peminjam",   "t" => "s", "v" => $pemohonDisplay],
                    ["col" => "nama_instansi",   "t" => "s", "v" => $formValues["nama_mitra"]],
                    ["col" => "pic_nama",        "t" => "s", "v" => $formValues["nama_pic"]],
                    ["col" => "email_pic",       "t" => "s", "v" => $formValues["email_pic"]],
                    ["col" => "telepon_pic",     "t" => "s", "v" => $formValues["telepon_pic"]],
                    ["col" => "ruangan",         "t" => "s", "v" => $formValues["ruangan"]],
                    ["col" => "tipe_peminjam",   "t" => "s", "v" => "mitra"],
                    ["col" => "tipe_booking",    "t" => "s", "v" => "mitra"],
                    ["col" => "tanggal_booking", "t" => "s", "v" => $isoDate],
                    ["col" => "tanggal_mulai",   "t" => "s", "v" => $isoDate],
                    ["col" => "tanggal_selesai", "t" => "s", "v" => $isoDate],
                    ["col" => "jam_mulai",       "t" => "s", "v" => $jamMulai],
                    ["col" => "jam_selesai",     "t" => "s", "v" => $jamSelesai],
                    ["col" => "jumlah_peserta",  "t" => "i", "v" => $pesertaInt],
                    ["col" => "keperluan",       "t" => "s", "v" => $formValues["tujuan_kegiatan"]],
                    ["col" => "deskripsi",       "t" => "s", "v" => $formValues["tujuan_kegiatan"]],
                    ["col" => "status",          "t" => "s", "v" => "disetujui"],
                ];

                foreach ($candidates as $c) {
                    if (isset($bCols[$c["col"]])) {
                        $insCols[] = $c["col"];
                        $insPh[] = "?";
                        $insTypes .= $c["t"];
                        $insVals[] = $c["v"];
                    }
                }

                if (!empty($insCols)) {
                    $stIns = $conn->prepare("INSERT INTO bookings (" . implode(", ", $insCols) . ") VALUES (" . implode(", ", $insPh) . ")");
                    if ($stIns) {
                        $stIns->bind_param($insTypes, ...$insVals);
                        if ($stIns->execute()) {
                            $insertedId = (int) $conn->insert_id;
                        }
                        $stIns->close();
                    }
                }

                $eticketNote = $formValues["kirim_eticket"] ? " (e-ticket ditandai kirim ke {$formValues["email_pic"]})" : "";
                manualLogActivity(
                    $conn,
                    $adminId,
                    $adminName,
                    "Booking manual mitra {$formValues["nama_mitra"]} ({$kodeBooking}) pada {$formValues["laboratorium"]} tanggal {$isoDate}{$eticketNote}"
                );
            }

            $redirectTarget = $insertedId > 0
                ? "booking_disetujui.php?id=" . urlencode((string) $insertedId)
                : "booking_disetujui.php?kode=" . urlencode($kodeBooking);

            header("Location: " . $redirectTarget);
            exit;
        }
    }
}

$summaryDateIso = parseDateToIso($formValues["tanggal"]);
$summaryDateFmt = date("d M Y", strtotime($summaryDateIso));
[$sStart, $sEnd] = parseSlotTimeRange($formValues["slot_jam"]);
$summarySlotFmt = substr($sStart, 0, 5) . " - " . substr($sEnd, 0, 5);
$summaryPesertaNum = (int) preg_replace("/\D+/", "", $formValues["jumlah_peserta"]);
$summaryPesertaFmt = ($summaryPesertaNum > 0 ? $summaryPesertaNum : 20) . " orang";

$active_menu = "booking_manual";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Persetujuan" => "persetujuan.php"];
$breadcrumb_current = "Booking Manual";
$search_action = "booking_manual.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Booking untuk Mitra - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-booking-mitra.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .content-body .header-text h2 {
            font-size: 26px !important;
            line-height: 1.3 !important;
        }
        .content-body .header-text p,
        .content-body .card-head-title p,
        .content-body .alert-text-box p,
        .content-body .checkbox-subtext {
            font-size: 14.5px !important;
            line-height: 1.55 !important;
        }
        .content-body .card-head-title h3,
        .content-body .card-subtitle-small {
            font-size: 18px !important;
            line-height: 1.35 !important;
        }
        .content-body .alert-text-box strong,
        .content-body .form-group-admin label,
        .content-body .form-group-admin input,
        .content-body .form-group-admin select,
        .content-body .summary-label,
        .content-body .summary-value,
        .content-body .checkbox-label-text {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }
        .content-body .btn-back,
        .content-body .btn-save-approve,
        .content-body .btn-cancel-link,
        .content-body .badge-status-auto {
            font-size: 14px !important;
            line-height: 1.45 !important;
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
                    <div class="manual-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Buat Booking untuk Mitra</h2>
                        <p>Admin memasukkan pengajuan atas nama mitra. Booking langsung disetujui.</p>
                    </div>
                    <a href="dashboard.php" class="btn-back">Kembali</a>
                </div>

                <div class="info-alert-banner">
                    <div class="alert-icon-shield">
                        <i class="fa-solid fa-shield-halved"></i>
                    </div>
                    <div class="alert-text-box">
                        <strong>Tanpa tahap persetujuan</strong>
                        <p>Booking yang dibuat admin langsung berstatus disetujui dan e-ticket dapat langsung diterbitkan.</p>
                    </div>
                </div>

                <form action="booking_manual.php" method="POST" class="booking-mitra-grid" id="bookingMitraForm">
                    <div class="left-form-column">
                        <div class="form-card">
                            <div class="card-head-title">
                                <h3>Data Mitra</h3>
                                <p>Informasi institusi dan penanggung jawab.</p>
                            </div>

                            <div class="form-grid-two">
                                <div class="form-group-admin">
                                    <label for="nama_mitra">Nama Instansi / Mitra</label>
                                    <input type="text" id="nama_mitra" name="nama_mitra" value="<?= htmlspecialchars($formValues["nama_mitra"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="nama_pic">Nama PIC</label>
                                    <input type="text" id="nama_pic" name="nama_pic" value="<?= htmlspecialchars($formValues["nama_pic"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="email_pic">Email PIC</label>
                                    <input type="email" id="email_pic" name="email_pic" value="<?= htmlspecialchars($formValues["email_pic"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="telepon_pic">Nomor Telepon</label>
                                    <input type="text" id="telepon_pic" name="telepon_pic" value="<?= htmlspecialchars($formValues["telepon_pic"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                            </div>
                        </div>

                        <div class="form-card">
                            <div class="card-head-title">
                                <h3>Detail Booking</h3>
                                <p>Tentukan lab, jadwal, dan kebutuhan kegiatan mitra.</p>
                            </div>

                            <div class="form-grid-two">
                                <div class="form-group-admin">
                                    <label for="laboratorium">Laboratorium</label>
                                    <input type="text" id="laboratorium" name="laboratorium" list="daftarLabManual" value="<?= htmlspecialchars($formValues["laboratorium"], ENT_QUOTES, "UTF-8") ?>" required>
                                    <datalist id="daftarLabManual">
                                        <?php foreach ($labsData as $ld): ?>
                                            <option value="<?= htmlspecialchars((string) ($ld["nama_lab"] ?? ""), ENT_QUOTES, "UTF-8") ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="form-group-admin">
                                    <label for="ruangan">Ruangan</label>
                                    <input type="text" id="ruangan" name="ruangan" value="<?= htmlspecialchars($formValues["ruangan"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="tanggal">Tanggal</label>
                                    <input type="date" id="tanggal" name="tanggal" value="<?= htmlspecialchars($summaryDateIso, ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="slot_jam">Slot Jam</label>
                                    <input type="text" id="slot_jam" name="slot_jam" value="<?= htmlspecialchars($formValues["slot_jam"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="jumlah_peserta">Jumlah Peserta</label>
                                    <input type="text" id="jumlah_peserta" name="jumlah_peserta" value="<?= htmlspecialchars($formValues["jumlah_peserta"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                                <div class="form-group-admin">
                                    <label for="tujuan_kegiatan">Tujuan Kegiatan</label>
                                    <input type="text" id="tujuan_kegiatan" name="tujuan_kegiatan" value="<?= htmlspecialchars($formValues["tujuan_kegiatan"], ENT_QUOTES, "UTF-8") ?>" required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="right-summary-column">
                        <div class="form-card">
                            <div class="card-head-title">
                                <h3>Ringkasan Booking</h3>
                                <p>Periksa sebelum menyimpan.</p>
                            </div>

                            <div class="summary-list">
                                <div class="summary-item">
                                    <span class="summary-label">Laboratorium</span>
                                    <strong class="summary-value" id="summaryLab"><?= htmlspecialchars($formValues["laboratorium"], ENT_QUOTES, "UTF-8") ?></strong>
                                </div>
                                <div class="summary-item">
                                    <span class="summary-label">Tanggal</span>
                                    <strong class="summary-value" id="summaryTanggal"><?= htmlspecialchars($summaryDateFmt, ENT_QUOTES, "UTF-8") ?></strong>
                                </div>
                                <div class="summary-item">
                                    <span class="summary-label">Slot</span>
                                    <strong class="summary-value" id="summarySlot"><?= htmlspecialchars($summarySlotFmt, ENT_QUOTES, "UTF-8") ?></strong>
                                </div>
                                <div class="summary-item">
                                    <span class="summary-label">Peserta</span>
                                    <strong class="summary-value" id="summaryPeserta"><?= htmlspecialchars($summaryPesertaFmt, ENT_QUOTES, "UTF-8") ?></strong>
                                </div>
                                <div class="summary-item status-row">
                                    <span class="summary-label">Status</span>
                                    <span class="badge-status-auto">DISETUJUI OTOMATIS</span>
                                </div>
                            </div>
                        </div>

                        <div class="form-card">
                            <h3 class="card-subtitle-small">E-ticket &amp; Notifikasi</h3>
                            <label class="custom-checkbox-row" for="kirimEticketCheck">
                                <input type="checkbox" id="kirimEticketCheck" name="kirim_eticket" value="1" <?= $formValues["kirim_eticket"] ? "checked" : "" ?>>
                                <span class="checkbox-custom-box">
                                    <i class="fa-solid fa-check"></i>
                                </span>
                                <span class="checkbox-label-text">Kirim e-ticket ke email PIC</span>
                            </label>
                            <p class="checkbox-subtext">PIC akan menerima e-ticket dan detail jadwal.</p>
                        </div>

                        <div class="action-buttons-group">
                            <button type="submit" class="btn-save-approve">Simpan &amp; Setujui</button>
                            <a href="dashboard.php" class="btn-cancel-link">Batalkan</a>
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
            const labInput = document.getElementById('laboratorium');
            const tglInput = document.getElementById('tanggal');
            const slotInput = document.getElementById('slot_jam');
            const pesertaInput = document.getElementById('jumlah_peserta');

            const sumLab = document.getElementById('summaryLab');
            const sumTgl = document.getElementById('summaryTanggal');
            const sumSlot = document.getElementById('summarySlot');
            const sumPeserta = document.getElementById('summaryPeserta');

            const monthNames = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

            function syncSummary() {
                if (labInput && sumLab) {
                    sumLab.textContent = labInput.value.trim() || '-';
                }
                if (tglInput && sumTgl && tglInput.value) {
                    const parts = tglInput.value.split('-');
                    if (parts.length === 3) {
                        const mIdx = parseInt(parts[1], 10) - 1;
                        const dNum = parseInt(parts[2], 10);
                        sumTgl.textContent = `${dNum} ${monthNames[mIdx] || parts[1]} ${parts[0]}`;
                    }
                }
                if (slotInput && sumSlot) {
                    const m = slotInput.value.match(/(\d{1,2})[:.](\d{2})\s*[-–]\s*(\d{1,2})[:.](\d{2})/);
                    if (m) {
                        sumSlot.textContent = `${m[1].padStart(2, '0')}:${m[2]} - ${m[3].padStart(2, '0')}:${m[4]}`;
                    } else {
                        sumSlot.textContent = slotInput.value.trim() || '-';
                    }
                }
                if (pesertaInput && sumPeserta) {
                    const num = pesertaInput.value.replace(/\D+/g, '');
                    sumPeserta.textContent = `${num || '20'} orang`;
                }
            }

            [labInput, tglInput, slotInput, pesertaInput].forEach(function (el) {
                if (el) {
                    el.addEventListener('input', syncSummary);
                    el.addEventListener('change', syncSummary);
                }
            });
        });
    </script>
</body>
</html>