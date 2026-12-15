<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function labGetCols(mysqli $conn, string $table): array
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

function labLogActivity(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

require_once __DIR__ . "/../includes/lab_schedule.php";

$lCols = [];
$bCols = [];
$scheduleCols = [];

if (isset($conn) && $conn instanceof mysqli) {
    $lCols = labGetCols($conn, "labs");
    $bCols = labGetCols($conn, "bookings");

    if (empty($lCols)) {
        $conn->query("
            CREATE TABLE IF NOT EXISTS labs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nama_lab VARCHAR(150) NOT NULL,
                kode_lab VARCHAR(40) NOT NULL DEFAULT '',
                lokasi VARCHAR(120) NOT NULL DEFAULT '',
                kapasitas INT NOT NULL DEFAULT 30,
                status ENUM('tersedia','perbaikan','nonaktif') NOT NULL DEFAULT 'tersedia',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $lCols = labGetCols($conn, "labs");
    }

    labEnsureFixedScheduleTable($conn);
    $scheduleCols = labGetCols($conn, "lab_fixed_schedules");

    if ($adminId > 0) {
        $uCols = labGetCols($conn, "users");

        if (!empty($uCols)) {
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
    }
}

$flashMsg = "";
$flashType = "success";
if (!empty($_SESSION["kelola_flash"]) && is_array($_SESSION["kelola_flash"])) {
    $flashMsg = (string) ($_SESSION["kelola_flash"]["msg"] ?? "");
    $flashType = (string) ($_SESSION["kelola_flash"]["type"] ?? "success");
    unset($_SESSION["kelola_flash"]);
}

if (isset($conn) && $conn instanceof mysqli && !empty($lCols) && $_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "");

    if ($postAction === "create_lab" || $postAction === "update_lab") {
        $labId = (int) ($_POST["lab_id"] ?? 0);
        $namaLab = trim($_POST["nama_lab"] ?? "");
        $kodeLab = strtoupper(trim($_POST["kode_lab"] ?? ""));
        $lokasiLab = trim($_POST["lokasi"] ?? "");
        $kapasitasLab = max(1, (int) ($_POST["kapasitas"] ?? 30));

        $statusInput = strtolower(trim($_POST["status"] ?? "tersedia"));

        if (in_array($statusInput, ["nonaktif", "tidak aktif", "non-aktif"], true)) {
            $statusVal = "nonaktif";
        } elseif (in_array($statusInput, ["perbaikan", "maintenance"], true)) {
            $statusVal = "perbaikan";
        } else {
            $statusVal = "tersedia";
        }

        if ($namaLab === "" || $lokasiLab === "") {
            $flashMsg = "Nama laboratorium dan lokasi wajib diisi.";
            $flashType = "error";
        } else {
            if ($postAction === "create_lab") {
                if ($kodeLab === "") {
                    $cntRes = $conn->query("SELECT COUNT(*) AS cnt FROM labs");
                    $cntRow = $cntRes ? $cntRes->fetch_assoc() : ["cnt" => 0];
                    $kodeLab = "LAB-" . str_pad((string) (((int) ($cntRow["cnt"] ?? 0)) + 1), 2, "0", STR_PAD_LEFT);
                }

                $insCols = [];
                $insPh = [];
                $insTypes = "";
                $insVals = [];

                $fields = [
                    ["col" => "nama_lab",  "t" => "s", "v" => $namaLab],
                    ["col" => "kode_lab",  "t" => "s", "v" => $kodeLab],
                    ["col" => "lokasi",    "t" => "s", "v" => $lokasiLab],
                    ["col" => "kapasitas", "t" => "i", "v" => $kapasitasLab],
                    ["col" => "status",    "t" => "s", "v" => $statusVal],
                ];

                foreach ($fields as $f) {
                    if (isset($lCols[$f["col"]])) {
                        $insCols[] = $f["col"];
                        $insPh[] = "?";
                        $insTypes .= $f["t"];
                        $insVals[] = $f["v"];
                    }
                }

                if (!empty($insCols)) {
                    $stIns = $conn->prepare(
                        "INSERT INTO labs (" . implode(", ", $insCols) . ")
                         VALUES (" . implode(", ", $insPh) . ")"
                    );

                    if ($stIns) {
                        $stIns->bind_param($insTypes, ...$insVals);

                        if ($stIns->execute()) {
                            labLogActivity(
                                $conn,
                                $adminId,
                                $adminName,
                                "Menambah laboratorium baru {$namaLab} ({$kodeLab})"
                            );

                            $flashMsg = "Laboratorium {$namaLab} ({$kodeLab}) berhasil ditambahkan.";
                            $flashType = "success";
                        } else {
                            $flashMsg = "Gagal menambahkan laboratorium: " . $stIns->error;
                            $flashType = "error";
                        }

                        $stIns->close();
                    }
                }
            } elseif ($postAction === "update_lab" && $labId > 0) {
                $setParts = [];
                $upTypes = "";
                $upVals = [];

                $fields = [
                    ["col" => "nama_lab",  "t" => "s", "v" => $namaLab],
                    ["col" => "kode_lab",  "t" => "s", "v" => $kodeLab],
                    ["col" => "lokasi",    "t" => "s", "v" => $lokasiLab],
                    ["col" => "kapasitas", "t" => "i", "v" => $kapasitasLab],
                    ["col" => "status",    "t" => "s", "v" => $statusVal],
                ];

                foreach ($fields as $f) {
                    if (isset($lCols[$f["col"]])) {
                        $setParts[] = $f["col"] . " = ?";
                        $upTypes .= $f["t"];
                        $upVals[] = $f["v"];
                    }
                }

                if (!empty($setParts)) {
                    $sqlUp = "UPDATE labs SET " . implode(", ", $setParts) . " WHERE id = ?";
                    $upTypes .= "i";
                    $upVals[] = $labId;

                    $stUp = $conn->prepare($sqlUp);

                    if ($stUp) {
                        $stUp->bind_param($upTypes, ...$upVals);

                        if ($stUp->execute()) {
                            labLogActivity(
                                $conn,
                                $adminId,
                                $adminName,
                                "Memperbarui data lab {$namaLab} ({$kodeLab}) menjadi " . strtoupper($statusVal)
                            );

                            $flashMsg = "Data laboratorium {$namaLab} berhasil diperbarui.";
                            $flashType = "success";
                        } else {
                            $flashMsg = "Gagal memperbarui laboratorium: " . $stUp->error;
                            $flashType = "error";
                        }

                        $stUp->close();
                    }
                }
            }
        }
    } elseif ($postAction === "toggle_status") {
        $labId = (int) ($_POST["lab_id"] ?? 0);
        $targetStatus = strtolower(trim($_POST["target_status"] ?? "nonaktif"));

        if (in_array($targetStatus, ["tersedia", "aktif", "available"], true)) {
            $finalStatus = "tersedia";
        } elseif (in_array($targetStatus, ["perbaikan", "maintenance"], true)) {
            $finalStatus = "perbaikan";
        } else {
            $finalStatus = "nonaktif";
        }

        if ($labId > 0 && isset($lCols["status"])) {
            $namaLabTmp = "Laboratorium #" . $labId;

            if (isset($lCols["nama_lab"])) {
                $stN = $conn->prepare("SELECT nama_lab FROM labs WHERE id = ? LIMIT 1");

                if ($stN) {
                    $stN->bind_param("i", $labId);
                    $stN->execute();
                    $rN = $stN->get_result()->fetch_assoc();
                    $stN->close();

                    if ($rN && !empty($rN["nama_lab"])) {
                        $namaLabTmp = (string) $rN["nama_lab"];
                    }
                }
            }

            $stT = $conn->prepare("UPDATE labs SET status = ? WHERE id = ?");

            if ($stT) {
                $stT->bind_param("si", $finalStatus, $labId);

                if ($stT->execute()) {
                    labLogActivity(
                        $conn,
                        $adminId,
                        $adminName,
                        ($finalStatus === "nonaktif"
                            ? "Menonaktifkan "
                            : ($finalStatus === "perbaikan"
                                ? "Mengubah status menjadi perbaikan "
                                : "Mengaktifkan kembali ")) . $namaLabTmp
                    );

                    $flashMsg = "Status {$namaLabTmp} berhasil diubah menjadi " . strtoupper($finalStatus) . ".";
                    $flashType = "success";
                } else {
                    $flashMsg = "Gagal mengubah status laboratorium: " . $stT->error;
                    $flashType = "error";
                }

                $stT->close();
            }
        }
    }
}

// =====================
// JADWAL TETAP (LAB TIDAK BISA DIPAKAI)
// =====================
if (isset($conn) && $conn instanceof mysqli && !empty($lCols) && $_SERVER["REQUEST_METHOD"] === "POST") {
    $postActionSched = trim($_POST["action"] ?? "");
    $urutanPost = strtolower(trim((string) ($_POST["urutan"] ?? ($_GET["urutan"] ?? "terbaru"))));
    if (!in_array($urutanPost, ["terbaru", "terlama"], true)) $urutanPost = "terbaru";
    $redirectSched = "kelola_lab.php?view=jadwal&urutan=" . $urutanPost;

    if (in_array($postActionSched, ["create_schedule", "update_schedule"], true)) {
        $scheduleId = $postActionSched === "update_schedule" ? (int) ($_POST["schedule_id"] ?? 0) : 0;
        $labId = (int) ($_POST["lab_id"] ?? 0);
        $startTime = trim((string) ($_POST["start_time"] ?? ""));
        $endTime = trim((string) ($_POST["end_time"] ?? ""));
        $repeatUnit = strtolower(trim((string) ($_POST["repeat_unit"] ?? "week")));
        if (!in_array($repeatUnit, ["week", "month", "once"], true)) $repeatUnit = "week";
        if ($repeatUnit === "once") {
            $repeatInterval = 0;
        } else {
            $repeatInterval = max(1, (int) ($_POST["repeat_interval"] ?? 1));
        }
        $startDate = trim((string) ($_POST["start_date"] ?? ""));
        $endDate = trim((string) ($_POST["end_date"] ?? ""));
        $note = trim((string) ($_POST["note"] ?? ""));

        $startTimeNorm = preg_match('/^\d{2}:\d{2}$/', $startTime) ? ($startTime . ':00') : (preg_match('/^\d{2}:\d{2}:\d{2}$/', $startTime) ? $startTime : '');
        $endTimeNorm = preg_match('/^\d{2}:\d{2}$/', $endTime) ? ($endTime . ':00') : (preg_match('/^\d{2}:\d{2}:\d{2}$/', $endTime) ? $endTime : '');
        $startDateNorm = preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) && strtotime($startDate) ? $startDate : '';
        $endDateNorm = ($endDate !== "" && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate) && strtotime($endDate)) ? $endDate : null;

        // Hari diambil otomatis dari tanggal "Berlaku Mulai" (1=Senin..7=Minggu).
        $dayOfWeek = ($startDateNorm !== '') ? (int) date('N', strtotime($startDateNorm)) : 0;

        // Nama lab untuk log.
        $labNameSched = '';
        if ($labId > 0 && isset($lCols['nama_lab'])) {
            $stL = $conn->prepare("SELECT nama_lab FROM labs WHERE id=? LIMIT 1");
            if ($stL) {
                $stL->bind_param('i', $labId);
                $stL->execute();
                $rL = $stL->get_result()->fetch_assoc();
                $stL->close();
                $labNameSched = (string) ($rL['nama_lab'] ?? '');
            }
        } elseif ($labId > 0) {
            $labNameSched = 'Lab #' . $labId;
        }

        $schedError = "";
        if ($postActionSched === "update_schedule") {
            labEnsureFixedScheduleTable($conn);
            $stC = $conn->prepare("SELECT id FROM lab_fixed_schedules WHERE id=? LIMIT 1");
            if ($stC) {
                $stC->bind_param('i', $scheduleId);
                $stC->execute();
                $exists = $stC->get_result()->fetch_assoc();
                $stC->close();
                if (!$exists) $schedError = "Jadwal yang akan diubah tidak ditemukan.";
            }
        }

        if ($schedError === "" && ($labId <= 0 || $labNameSched === '')) $schedError = "Pilih laboratorium yang valid.";
        if ($schedError === "" && ($startTimeNorm === '' || $endTimeNorm === '')) $schedError = "Jam mulai dan jam selesai wajib diisi (format HH:MM).";
        if ($schedError === "" && substr($endTimeNorm, 0, 5) <= substr($startTimeNorm, 0, 5)) $schedError = "Jam selesai harus lebih besar dari jam mulai.";
        if ($schedError === "" && $startDateNorm === '') $schedError = "Tanggal mulai berlaku wajib diisi.";
        if ($schedError === "" && $endDateNorm !== null && $endDateNorm < $startDateNorm) $schedError = "Tanggal selesai tidak boleh sebelum tanggal mulai.";

        if ($schedError === "") {
            labEnsureFixedScheduleTable($conn);

            // CEK BENTROK: lab + hari yang sama tidak boleh memiliki rentang jam yang tumpang tindih.
            $overlaps = labFindOverlappingRules($conn, $labId, $dayOfWeek, $startTimeNorm, $endTimeNorm, $scheduleId);
            if (!empty($overlaps)) {
                $o = $overlaps[0];
                $oS = substr((string) $o['start_time'], 0, 5);
                $oE = substr((string) $o['end_time'], 0, 5);
                $schedError = "Jadwal sudah ada untuk lab hari " . labDayName($dayOfWeek) . " pada jam {$oS}-{$oE}. Buat jadwal baru sebelum {$oS} atau setelah {$oE}.";
            }
        }

        if ($schedError !== "") {
            $flashMsg = $schedError;
            $flashType = "error";
        } else {
            $hari = labDayName($dayOfWeek);
            if ($repeatUnit === 'once') {
                $intervalLabel = "hanya sekali";
            } else {
                $unitLabel = $repeatUnit === 'month' ? 'bulan' : 'minggu';
                $intervalLabel = $repeatInterval <= 1 ? "setiap $unitLabel" : "setiap $repeatInterval $unitLabel";
            }
            $jamLabel = substr($startTimeNorm, 0, 5) . "-" . substr($endTimeNorm, 0, 5);

            if ($postActionSched === "create_schedule") {
                $stIns = $conn->prepare("INSERT INTO lab_fixed_schedules (lab_id, day_of_week, start_time, end_time, repeat_unit, repeat_interval, start_date, end_date, is_active, note) VALUES (?,?,?,?,?,?,?,?,1,?)");
                if ($stIns) {
                    $stIns->bind_param("iisssisss", $labId, $dayOfWeek, $startTimeNorm, $endTimeNorm, $repeatUnit, $repeatInterval, $startDateNorm, $endDateNorm, $note);
                    if ($stIns->execute()) {
                        labLogActivity($conn, $adminId, $adminName, "Menambah jadwal tetap {$labNameSched}: {$hari} {$jamLabel} ({$intervalLabel})");
                        $flashMsg = "Jadwal tetap berhasil ditambahkan untuk {$labNameSched} ({$hari}, {$jamLabel}).";
                        $flashType = "success";
                        $_SESSION["kelola_flash"] = ["msg" => $flashMsg, "type" => $flashType];
                        header("Location: " . $redirectSched);
                        exit;
                    }
                    $flashMsg = "Gagal menyimpan jadwal tetap: " . $stIns->error;
                    $flashType = "error";
                    $stIns->close();
                } else {
                    $flashMsg = "Gagal menyiapkan penyimpanan jadwal tetap.";
                    $flashType = "error";
                }
            } else {
                $stUp = $conn->prepare("UPDATE lab_fixed_schedules SET lab_id=?, day_of_week=?, start_time=?, end_time=?, repeat_unit=?, repeat_interval=?, start_date=?, end_date=?, note=? WHERE id=?");
                if ($stUp) {
                    $stUp->bind_param("iisssisssi", $labId, $dayOfWeek, $startTimeNorm, $endTimeNorm, $repeatUnit, $repeatInterval, $startDateNorm, $endDateNorm, $note, $scheduleId);
                    if ($stUp->execute()) {
                        labLogActivity($conn, $adminId, $adminName, "Mengubah jadwal tetap {$labNameSched} menjadi {$hari} {$jamLabel} ({$intervalLabel})");
                        $flashMsg = "Jadwal tetap berhasil diperbarui ({$hari}, {$jamLabel}).";
                        $flashType = "success";
                        $_SESSION["kelola_flash"] = ["msg" => $flashMsg, "type" => $flashType];
                        header("Location: " . $redirectSched);
                        exit;
                    }
                    $flashMsg = "Gagal memperbarui jadwal tetap: " . $stUp->error;
                    $flashType = "error";
                    $stUp->close();
                } else {
                    $flashMsg = "Gagal menyiapkan pembaruan jadwal tetap.";
                    $flashType = "error";
                }
            }
        }
    } elseif ($postActionSched === "delete_schedule") {
        $sid = (int) ($_POST["schedule_id"] ?? 0);
        if ($sid > 0) {
            labEnsureFixedScheduleTable($conn);
            $info = null;
            $stI = $conn->prepare("SELECT s.*, l.nama_lab FROM lab_fixed_schedules s LEFT JOIN labs l ON l.id=s.lab_id WHERE s.id=? LIMIT 1");
            if ($stI) { $stI->bind_param('i', $sid); $stI->execute(); $info = $stI->get_result()->fetch_assoc(); $stI->close(); }
            $stD = $conn->prepare("DELETE FROM lab_fixed_schedules WHERE id=?");
            if ($stD) {
                $stD->bind_param('i', $sid);
                if ($stD->execute()) {
                    $labNm = (string) ($info['nama_lab'] ?? 'Lab');
                    $hari = labDayName((int) ($info['day_of_week'] ?? 0));
                    labLogActivity($conn, $adminId, $adminName, "Menghapus jadwal tetap {$labNm} ({$hari})");
                    $flashMsg = "Jadwal tetap berhasil dihapus.";
                    $flashType = "success";
                    $_SESSION["kelola_flash"] = ["msg" => $flashMsg, "type" => $flashType];
                    header("Location: " . $redirectSched);
                    exit;
                }
                $flashMsg = "Gagal menghapus jadwal tetap.";
                $flashType = "error";
                $stD->close();
            }
        }
    } elseif ($postActionSched === "toggle_schedule") {
        $sid = (int) ($_POST["schedule_id"] ?? 0);
        $to = (int) ($_POST["to_active"] ?? 0) === 1 ? 1 : 0;
        if ($sid > 0) {
            labEnsureFixedScheduleTable($conn);
            $stT = $conn->prepare("UPDATE lab_fixed_schedules SET is_active=? WHERE id=?");
            if ($stT) {
                $stT->bind_param('ii', $to, $sid);
                $stT->execute();
                $stT->close();
                $flashMsg = $to ? "Jadwal tetap diaktifkan." : "Jadwal tetap dinonaktifkan.";
                $flashType = "success";
                $_SESSION["kelola_flash"] = ["msg" => $flashMsg, "type" => $flashType];
                header("Location: " . $redirectSched);
                exit;
            }
        }
    }
}

$viewTab = strtolower(trim((string)($_GET['view'] ?? 'lab')));
if (!in_array($viewTab, ['lab','jadwal'], true)) $viewTab = 'lab';

$statusFilter = strtolower(trim($_GET["status"] ?? "all"));

if (!in_array($statusFilter, ["all", "tersedia", "perbaikan", "nonaktif"], true)) {
    $statusFilter = "all";
}

$searchLab = trim($_GET["q"] ?? "");

$allLabsRows = [];
$filteredLabsRows = [];
$aktifCount = 0;
$totalTerdaftar = 0;
$maintenanceCount = 0;
$utilisasiBulanIni = 78;

if (isset($conn) && $conn instanceof mysqli && !empty($lCols)) {
    $resAll = $conn->query("SELECT * FROM labs ORDER BY id ASC");

    if ($resAll) {
        $idx = 0;

        while ($r = $resAll->fetch_assoc()) {
            $idx++;

            $idVal = (int) ($r["id"] ?? $idx);
            $namaVal = (string) ($r["nama_lab"] ?? $r["nama"] ?? "Laboratorium #" . $idVal);
            $kodeVal = (string) ($r["kode_lab"] ?? $r["kode"] ?? ("LAB-" . str_pad((string) $idx, 2, "0", STR_PAD_LEFT)));
            $lokasiVal = (string) ($r["lokasi"] ?? $r["ruangan"] ?? "Saintek");
            $kapVal = (int) ($r["kapasitas"] ?? 30);
            $stRaw = strtolower(trim((string) ($r["status"] ?? "tersedia")));

            $isMaint = in_array($stRaw, [
                "perbaikan",
                "maintenance",
                "nonaktif",
                "tidak aktif",
                "non-aktif",
                "rusak"
            ], true);

            $totalTerdaftar++;

            if ($isMaint) {
                $maintenanceCount++;
            } else {
                $aktifCount++;
            }

            if ($stRaw === "nonaktif") {
                $statusLabel = "NONAKTIF";
            } elseif (in_array($stRaw, ["perbaikan", "maintenance", "rusak"], true)) {
                $statusLabel = "PERBAIKAN";
            } else {
                $statusLabel = "TERSEDIA";
            }

            $item = [
                "id" => $idVal,
                "nama_lab" => $namaVal,
                "kode_lab" => $kodeVal,
                "lokasi" => $lokasiVal,
                "kapasitas" => $kapVal,
                "status_raw" => $stRaw,
                "is_maintenance" => $isMaint,
                "status_label" => $statusLabel,
            ];

            $allLabsRows[] = $item;

            $matchStatus = (
                $statusFilter === "all"
                || ($statusFilter === "tersedia" && $stRaw === "tersedia")
                || ($statusFilter === "perbaikan" && in_array($stRaw, ["perbaikan", "maintenance", "rusak"], true))
                || ($statusFilter === "nonaktif" && in_array($stRaw, ["nonaktif", "tidak aktif", "non-aktif"], true))
            );

            $matchSearch = (
                $searchLab === ""
                || stripos($namaVal, $searchLab) !== false
                || stripos($kodeVal, $searchLab) !== false
                || stripos($lokasiVal, $searchLab) !== false
            );

            if ($matchStatus && $matchSearch) {
                $filteredLabsRows[] = $item;
            }
        }
    }

    if (!empty($bCols) && $totalTerdaftar > 0) {
        $tglCol = isset($bCols["tanggal_booking"])
            ? "tanggal_booking"
            : (isset($bCols["tanggal_mulai"]) ? "tanggal_mulai" : null);

        $sqlB = "SELECT COUNT(*) AS cnt FROM bookings";

        if ($tglCol !== null) {
            $sqlB .= " WHERE DATE_FORMAT({$tglCol}, '%Y-%m') = '" . date("Y-m") . "'";
        }

        $rB = $conn->query($sqlB);

        if ($rB && ($rbRow = $rB->fetch_assoc())) {
            $bCount = (int) ($rbRow["cnt"] ?? 0);

            if ($bCount > 0) {
                $utilisasiBulanIni = min(100, max(15, (int) round(($bCount / ($totalTerdaftar * 20)) * 100)));
            }
        }
    }
}

$scheduleSort = strtolower(trim((string) ($_GET["urutan"] ?? "terbaru")));
if (!in_array($scheduleSort, ["terbaru", "terlama"], true)) $scheduleSort = "terbaru";
$fixedSchedules = [];
if (isset($conn) && $conn instanceof mysqli) {
    $chkS = $conn->query("SHOW TABLES LIKE 'lab_fixed_schedules'");
    if ($chkS && $chkS->num_rows > 0) {
        $orderBy = $scheduleSort === "terlama"
            ? "s.created_at ASC, s.id ASC"
            : "s.created_at DESC, s.id DESC";
        $sqlS = "SELECT s.*, l.nama_lab, l.kode_lab FROM lab_fixed_schedules s LEFT JOIN labs l ON l.id = s.lab_id ORDER BY {$orderBy}";
        $resS = $conn->query($sqlS);
        while ($resS && ($rowS = $resS->fetch_assoc())) {
            $fixedSchedules[] = $rowS;
        }
    }
}

$active_menu = "kelola_lab";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Kelola Lab";
$search_action = "kelola_lab.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Laboratorium - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-kelola-lab.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .content-body .header-text h2 {
            font-size: 26px !important;
            line-height: 1.3 !important;
        }
        .content-body .header-text p,
        .content-body .stat-subtext,
        .content-body .table-note-text {
            font-size: 14.5px !important;
            line-height: 1.55 !important;
        }
        .content-body .stat-number {
            font-size: 28px !important;
            line-height: 1.25 !important;
        }
        .content-body .stat-title {
            font-size: 15px !important;
            line-height: 1.4 !important;
        }
        .content-body .lab-filter-select,
        .content-body .lab-filter-input,
        .content-body .btn-lab-filter,
        .content-body .btn-lab-reset,
        .content-body .btn-primary-action,
        .content-body .link-edit,
        .content-body .link-disable,
        .content-body .divider {
            font-size: 14px !important;
            line-height: 1.45 !important;
        }
        .content-body .lab-table th {
            font-size: 13.5px !important;
        }
        .content-body .lab-table td,
        .content-body .lab-name strong,
        .content-body .lab-code {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }
        .content-body .badge-status {
            font-size: 13px !important;
        }
        .lab-modal-head h3 {
            font-size: 18.5px !important;
            line-height: 1.35 !important;
        }
        .lab-modal-field label,
        .lab-modal-field input,
        .lab-modal-field select,
        .btn-modal-cancel {
            font-size: 14px !important;
            line-height: 1.5 !important;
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
                    <div class="kelola-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Kelola Laboratorium</h2>
                        <p>Master data lab, ruangan, kapasitas, status operasional, dan jadwal tetap.</p>
                    </div>
                    <?php if ($viewTab === 'lab'): ?>
                    <button type="button" class="btn-primary-action" id="btnTambahLab">
                        <i class="fa-solid fa-plus"></i> Tambah Lab
                    </button>
                    <?php endif; ?>
                </div>

                <div class="lab-view-tabs" style="display:flex; gap:8px; margin-bottom:18px; flex-wrap:wrap;">
                    <a href="kelola_lab.php?view=lab" class="btn-lab-filter" style="display:inline-flex;align-items:center;justify-content:center;height:40px;line-height:1;text-decoration:none; <?= $viewTab==='lab' ? '' : 'background:#fff;color:#555;border:1px solid #e5e5e5;' ?>">Data Lab</a>
                    <a href="kelola_lab.php?view=jadwal" class="btn-lab-filter" style="display:inline-flex;align-items:center;justify-content:center;height:40px;line-height:1;text-decoration:none; <?= $viewTab==='jadwal' ? '' : 'background:#fff;color:#555;border:1px solid #e5e5e5;' ?>">Jadwal Tetap</a>
                </div>

                <?php if ($viewTab === 'lab'): ?>
                <!-- 3 STAT CARDS GRID -->
                <div class="lab-stats-grid">
                    <div class="lab-stat-card">
                        <h3 class="stat-number"><?= number_format($aktifCount, 0, ",", ".") ?></h3>
                        <strong class="stat-title">Laboratorium aktif</strong>
                        <span class="stat-subtext">Dari <?= number_format($totalTerdaftar, 0, ",", ".") ?> ruang terdaftar</span>
                    </div>

                    <div class="lab-stat-card">
                        <h3 class="stat-number"><?= number_format($maintenanceCount, 0, ",", ".") ?></h3>
                        <strong class="stat-title">Dalam maintenance</strong>
                        <span class="stat-subtext">Tidak dapat dipinjam</span>
                    </div>

                    <div class="lab-stat-card">
                        <h3 class="stat-number"><?= (int) $utilisasiBulanIni ?>%</h3>
                        <strong class="stat-title">Utilisasi bulan ini</strong>
                        <span class="stat-subtext">Rata-rata seluruh lab</span>
                    </div>
                </div>

                <!-- FILTER BAR -->
                <form method="GET" action="kelola_lab.php" class="lab-filter-bar">
                    <input type="hidden" name="view" value="lab">
                    <select name="status" class="lab-filter-select" onchange="this.form.submit()">
                        <option value="all" <?= $statusFilter === "all" ? "selected" : "" ?>>Semua Status</option>
                        <option value="tersedia" <?= $statusFilter === "tersedia" ? "selected" : "" ?>>Tersedia</option>
                        <option value="perbaikan" <?= $statusFilter === "perbaikan" ? "selected" : "" ?>>Perbaikan</option>
                        <option value="nonaktif" <?= $statusFilter === "nonaktif" ? "selected" : "" ?>>Nonaktif</option>
                    </select>
                    <input type="text" name="q" class="lab-filter-input" value="<?= htmlspecialchars($searchLab, ENT_QUOTES, "UTF-8") ?>" placeholder="Cari nama lab, kode, atau lokasi...">
                    <button type="submit" class="btn-lab-filter">Filter</button>
                    <?php if ($statusFilter !== "all" || $searchLab !== ""): ?>
                        <a href="kelola_lab.php?view=lab" class="btn-lab-reset">Reset</a>
                    <?php endif; ?>
                </form>

                <!-- MAIN DATA TABLE CARD -->
                <div class="lab-table-card">
                    <div class="table-responsive">
                        <table class="lab-table">
                            <thead>
                                <tr>
                                    <th>NAMA LABORATORIUM</th>
                                    <th>KODE</th>
                                    <th>LOKASI</th>
                                    <th>KAPASITAS</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($filteredLabsRows)): ?>
                                    <?php foreach ($filteredLabsRows as $lr): ?>
                                        <?php
                                        $lId = (int) $lr["id"];
                                        $statusSekarang = (string) $lr["status_raw"];
                                        $isNonaktif = ($statusSekarang === "nonaktif");
                                        $isPerbaikan = in_array($statusSekarang, ["perbaikan", "maintenance", "rusak"], true);
                                        $isMaint = $isNonaktif || $isPerbaikan;
                                        $nextStatus = $isMaint ? "tersedia" : "nonaktif";
                                        $toggleLabel = $isMaint ? "Aktifkan" : "Nonaktifkan";
                                        ?>
                                        <tr>
                                            <td class="lab-name"><strong><?= htmlspecialchars((string) $lr["nama_lab"], ENT_QUOTES, "UTF-8") ?></strong></td>
                                            <td class="lab-code"><?= htmlspecialchars((string) $lr["kode_lab"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><?= htmlspecialchars((string) $lr["lokasi"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><?= (int) $lr["kapasitas"] ?></td>
                                            <td><span class="badge-status <?= $isMaint ? "status-maintenance" : "status-available" ?>"><?= htmlspecialchars((string) $lr["status_label"], ENT_QUOTES, "UTF-8") ?></span></td>
                                            <td>
                                                <div class="action-links">
                                                    <button type="button" class="link-edit btn-edit-lab"
                                                        data-id="<?= $lId ?>"
                                                        data-nama="<?= htmlspecialchars((string) $lr["nama_lab"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-kode="<?= htmlspecialchars((string) $lr["kode_lab"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-lokasi="<?= htmlspecialchars((string) $lr["lokasi"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-kapasitas="<?= (int) $lr["kapasitas"] ?>"
                                                        data-status="<?= htmlspecialchars($statusSekarang, ENT_QUOTES, "UTF-8") ?>">Ubah</button>
                                                    <span class="divider">|</span>
                                                    <form method="POST" action="kelola_lab.php?view=lab" style="display:inline;">
                                                        <input type="hidden" name="action" value="toggle_status">
                                                        <input type="hidden" name="lab_id" value="<?= $lId ?>">
                                                        <input type="hidden" name="target_status" value="<?= $nextStatus ?>">
                                                        <button type="submit" class="link-disable btn-toggle-lab"><?= htmlspecialchars($toggleLabel, ENT_QUOTES, "UTF-8") ?></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="6" style="text-align:center; padding:24px; color:var(--text-muted);">Belum ada data laboratorium yang cocok dengan filter.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <p class="table-note-text">Perubahan status langsung memengaruhi ketersediaan slot pada formulir booking.</p>

                <?php else: ?>
                <!-- JADWAL TETAP -->
                <div class="lab-table-card" style="margin-bottom:18px;">
                    <div style="padding:18px 20px; border-bottom:1px solid #eee;">
                        <h3 style="margin:0 0 6px 0; font-size:16px; color:#1f2937;">Tambah Jadwal Tetap</h3>
                        <p style="margin:0; color:#6b7280; font-size:13px; line-height:1.6;">
                            Contoh: Lab Pemrograman setiap <b>Senin</b> jam <b>08:00-12:00</b>.
                        </p>
                    </div>
                    <div style="padding:20px;">
                        <form method="POST" action="kelola_lab.php?view=jadwal">
                            <input type="hidden" name="action" value="create_schedule">
                            <input type="hidden" name="urutan" value="<?= htmlspecialchars($scheduleSort, ENT_QUOTES, 'UTF-8') ?>">

                            <div style="display:grid; grid-template-columns:repeat(3, minmax(0,1fr)); gap:16px 18px;">

                                <div class="lab-modal-field" style="grid-column:span 2;">
                                    <label for="schedLab" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Laboratorium</label>
                                    <select id="schedLab" name="lab_id" required style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                        <option value="">-- Pilih Lab --</option>
                                        <?php foreach ($allLabsRows as $lrOpt): ?>
                                            <option value="<?= (int)$lrOpt['id'] ?>"><?= htmlspecialchars((string)$lrOpt['nama_lab'], ENT_QUOTES, 'UTF-8') ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedNote" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Catatan (opsional)</label>
                                    <input type="text" id="schedNote" name="note" placeholder="Contoh: Kelas rutin" style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedStartTime" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Jam Mulai</label>
                                    <input type="time" id="schedStartTime" name="start_time" required style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedEndTime" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Jam Selesai</label>
                                    <input type="time" id="schedEndTime" name="end_time" required style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                </div>

                                <div class="lab-modal-field">
                                    <label style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Hari</label>
                                    <div id="schedDayPreview" class="sched-day-preview" style="height:42px;display:flex;align-items:center;padding:0 12px;border:1px dashed #f0c04a;border-radius:8px;background:#fffbeb;color:#92400e;font-weight:700;font-size:14px;">-</div>
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedRepeat" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Pengulangan</label>
                                    <select id="schedRepeat" name="repeat_unit" style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                        <option value="week">Per Minggu</option>
                                        <option value="month">Per Bulan</option>
                                        <option value="once">Hanya Sekali</option>
                                    </select>
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedInterval" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Setiap (interval)</label>
                                    <input type="number" id="schedInterval" name="repeat_interval" min="0" value="1" required style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                    <small style="display:block;color:#6b7280;font-size:11px;margin-top:4px;">1 = setiap minggu/bulan, 2 = setiap 2 minggu/bulan, 0 = hanya sekali</small>
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedStartDate" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Berlaku Mulai</label>
                                    <input type="date" id="schedStartDate" name="start_date" value="<?= htmlspecialchars(date('Y-m-d'), ENT_QUOTES, 'UTF-8') ?>" required style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                </div>

                                <div class="lab-modal-field">
                                    <label for="schedEndDate" style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">Berlaku Sampai (opsional)</label>
                                    <input type="date" id="schedEndDate" name="end_date" style="width:100%;height:42px;border:1px solid #ddd;border-radius:8px;padding:0 12px;font-size:14px;">
                                    <small style="display:block;color:#6b7280;font-size:11px;margin-top:4px;">Kosongkan jika tanpa batas.</small>
                                </div>

                                <div class="lab-modal-field" style="align-items:flex-start;">
                                    <label style="display:block;font-weight:600;font-size:13px;color:#374151;margin-bottom:6px;">&nbsp;</label>
                                    <button type="submit" class="btn-lab-filter" style="display:inline-flex;align-items:center;justify-content:center;height:40px;line-height:1;"><i class="fa-solid fa-plus"></i> Simpan Jadwal</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="lab-table-card">
                    <div style="padding:16px 20px; border-bottom:1px solid #eee;">
                        <h3 style="margin:0;font-size:16px;color:#1f2937;">Daftar Jadwal Tetap</h3>
                    </div>

                    <div class="table-responsive">
                        <table class="lab-table">
                            <thead>
                                <tr>
                                    <th>LAB</th>
                                    <th>HARI</th>
                                    <th>JAM</th>
                                    <th>PENGULANGAN</th>
                                    <th>PERIODE</th>
                                    <th>STATUS</th>
                                    <th style="white-space:nowrap;">
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                                            <span>AKSI</span>
                                            <form method="GET" action="kelola_lab.php" style="display:inline;margin:0;">
                                                <input type="hidden" name="view" value="jadwal">
                                                <select name="urutan" aria-label="Urutan jadwal" onchange="this.form.submit()" style="height:26px;padding:0 6px;border:1px solid #ddd;border-radius:6px;font-size:11px;font-weight:600;background:#fff;">
                                                    <option value="terbaru" <?= $scheduleSort === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
                                                    <option value="terlama" <?= $scheduleSort === 'terlama' ? 'selected' : '' ?>>Terlama</option>
                                                </select>
                                            </form>
                                        </div>
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($fixedSchedules)): ?>
                                    <?php foreach ($fixedSchedules as $sc): ?>
                                        <?php
                                            $scId = (int)($sc['id'] ?? 0);
                                            $scLab = (string)($sc['nama_lab'] ?? ('Lab #'.(int)($sc['lab_id'] ?? 0)));
                                            $scDay = labDayName((int)($sc['day_of_week'] ?? 0));
                                            $scStart = substr((string)($sc['start_time'] ?? ''),0,5);
                                            $scEnd = substr((string)($sc['end_time'] ?? ''),0,5);
                                            $scRepeatUnit = (string)($sc['repeat_unit'] ?? 'week');
                                            $scInt = (int)($sc['repeat_interval'] ?? 1);
                                            if ($scRepeatUnit === 'once') {
                                                $scRepeat = 'Hanya Sekali';
                                            } else {
                                                $scUnit = $scRepeatUnit === 'month' ? 'bulan' : 'minggu';
                                                $scInt = max(1, $scInt);
                                                $scRepeat = $scInt <= 1 ? "Setiap $scUnit" : "Setiap $scInt $scUnit";
                                            }
                                            $scPeriod = (string)($sc['start_date'] ?? '-') . ' s/d ' . ((trim((string)($sc['end_date'] ?? '')) !== '') ? (string)$sc['end_date'] : 'selamanya');
                                            $scActive = !empty($sc['is_active']);
                                            $scNote = trim((string)($sc['note'] ?? ''));
                                        ?>
                                        <tr>
                                            <td class="lab-name">
                                                <strong><?= htmlspecialchars($scLab, ENT_QUOTES, 'UTF-8') ?></strong>
                                                <?php if($scNote!==''): ?><div style="color:#6b7280;font-size:12px;"><?= htmlspecialchars($scNote, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
                                            </td>
                                            <td><?= htmlspecialchars($scDay, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td style="font-weight:700;color:#b45309;"><?= htmlspecialchars($scStart.' - '.$scEnd, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($scRepeat, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><?= htmlspecialchars($scPeriod, ENT_QUOTES, 'UTF-8') ?></td>
                                            <td><span class="badge-status <?= $scActive ? 'status-maintenance' : 'status-available' ?>" style="<?= $scActive ? 'background:#fff7ed;color:#c2410c;border-color:#fed7aa;' : '' ?>"><?= $scActive ? 'AKTIF' : 'NONAKTIF' ?></span></td>
                                            <td>
                                                <div class="action-links">
                                                    <button type="button" class="link-edit btn-edit-schedule"
                                                        data-id="<?= $scId ?>"
                                                        data-lab-id="<?= (int)($sc['lab_id'] ?? 0) ?>"
                                                        data-start-time="<?= htmlspecialchars($scStart, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-end-time="<?= htmlspecialchars($scEnd, ENT_QUOTES, 'UTF-8') ?>"
                                                        data-repeat-unit="<?= htmlspecialchars((string)($sc['repeat_unit'] ?? 'week'), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-repeat-interval="<?= $scInt ?>"
                                                        data-start-date="<?= htmlspecialchars((string)($sc['start_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-end-date="<?= htmlspecialchars((string)($sc['end_date'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                                                        data-note="<?= htmlspecialchars($scNote, ENT_QUOTES, 'UTF-8') ?>"
                                                    >Ubah</button>
                                                    <span class="divider">|</span>
                                                    <form method="POST" action="kelola_lab.php?view=jadwal" style="display:inline;">
                                                        <input type="hidden" name="urutan" value="<?= htmlspecialchars($scheduleSort, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="action" value="toggle_schedule">
                                                        <input type="hidden" name="schedule_id" value="<?= $scId ?>">
                                                        <input type="hidden" name="to_active" value="<?= $scActive ? 0 : 1 ?>">
                                                        <button type="submit" class="link-edit" style="background:none;border:none;padding:0;cursor:pointer;"><?= $scActive ? 'Nonaktifkan' : 'Aktifkan' ?></button>
                                                    </form>
                                                    <span class="divider">|</span>
                                                    <form method="POST" action="kelola_lab.php?view=jadwal" style="display:inline;" onsubmit="return confirm('Hapus jadwal ini?');">
                                                        <input type="hidden" name="urutan" value="<?= htmlspecialchars($scheduleSort, ENT_QUOTES, 'UTF-8') ?>">
                                                        <input type="hidden" name="action" value="delete_schedule">
                                                        <input type="hidden" name="schedule_id" value="<?= $scId ?>">
                                                        <button type="submit" class="link-disable" style="background:none;border:none;padding:0;cursor:pointer;">Hapus</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr><td colspan="7" style="text-align:center;padding:24px;color:var(--text-muted);">Belum ada jadwal tetap.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endif; ?>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <!-- MODAL TAMBAH / UBAH LAB -->
    <div class="lab-modal-backdrop" id="labFormModal" aria-hidden="true">
        <div class="lab-modal-box">
            <div class="lab-modal-head">
                <h3 id="labModalTitle">Tambah Laboratorium</h3>
                <button type="button" class="lab-modal-close" id="btnCloseLabModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="kelola_lab.php" id="labCrudForm">
                <input type="hidden" name="action" id="labFormAction" value="create_lab">
                <input type="hidden" name="lab_id" id="labFormId" value="0">

                <div class="lab-modal-field">
                    <label for="modalNamaLab">Nama Laboratorium</label>
                    <input type="text" id="modalNamaLab" name="nama_lab" placeholder="Contoh: Laboratorium Komputer Terpadu" required>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="modalKodeLab">Kode Lab</label>
                        <input type="text" id="modalKodeLab" name="kode_lab" placeholder="LAB-07">
                    </div>

                    <div class="lab-modal-field">
                        <label for="modalKapasitas">Kapasitas</label>
                        <input type="number" id="modalKapasitas" name="kapasitas" min="1" value="30" required>
                    </div>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="modalLokasi">Lokasi / Ruangan</label>
                        <input type="text" id="modalLokasi" name="lokasi" placeholder="Saintek L.2 / 204" required>
                    </div>

                    <div class="lab-modal-field">
                        <label for="modalStatus">Status</label>
                        <select id="modalStatus" name="status">
                            <option value="tersedia">TERSEDIA</option>
                            <option value="perbaikan">PERBAIKAN</option>
                            <option value="nonaktif">NONAKTIF</option>
                        </select>
                    </div>
                </div>

                <div class="lab-modal-actions">
                    <button type="button" class="btn-modal-cancel" id="btnCancelLabModal">Batal</button>
                    <button type="submit" class="btn-primary-action">Simpan Data</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL UBAH JADWAL TETAP -->
    <div class="lab-modal-backdrop" id="scheduleEditModal" aria-hidden="true">
        <div class="lab-modal-box">
            <div class="lab-modal-head">
                <h3>Ubah Jadwal Tetap</h3>
                <button type="button" class="lab-modal-close" id="btnCloseScheduleModal" aria-label="Tutup">&times;</button>
            </div>

            <form method="POST" action="kelola_lab.php?view=jadwal" id="scheduleEditForm">
                <input type="hidden" name="action" value="update_schedule">
                <input type="hidden" name="schedule_id" id="editScheduleId" value="0">
                <input type="hidden" name="urutan" value="<?= htmlspecialchars($scheduleSort, ENT_QUOTES, 'UTF-8') ?>">

                <div class="lab-modal-field">
                    <label for="editLab">Laboratorium</label>
                    <select id="editLab" name="lab_id" required style="width:100%;height:40px;border:1px solid #ddd;border-radius:8px;padding:0 10px;">
                        <?php foreach ($allLabsRows as $lrOpt): ?>
                            <option value="<?= (int)$lrOpt['id'] ?>"><?= htmlspecialchars((string)$lrOpt['nama_lab'], ENT_QUOTES, 'UTF-8') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="editStartTime">Jam Mulai</label>
                        <input type="time" id="editStartTime" name="start_time" required>
                    </div>
                    <div class="lab-modal-field">
                        <label for="editEndTime">Jam Selesai</label>
                        <input type="time" id="editEndTime" name="end_time" required>
                    </div>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="editStartDate">Berlaku Mulai</label>
                        <input type="date" id="editStartDate" name="start_date" required>
                    </div>
                    <div class="lab-modal-field">
                        <label>Hari</label>
                        <div id="editDayPreview" style="height:40px;display:flex;align-items:center;padding:0 10px;border:1px dashed #f0c04a;border-radius:8px;background:#fffbeb;color:#92400e;font-weight:700;">-</div>
                    </div>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="editRepeatUnit">Pengulangan</label>
                        <select id="editRepeatUnit" name="repeat_unit">
                            <option value="week">Per Minggu</option>
                            <option value="month">Per Bulan</option>
                            <option value="once">Hanya Sekali</option>
                        </select>
                    </div>
                    <div class="lab-modal-field">
                        <label for="editRepeatInterval">Setiap (interval)</label>
                        <input type="number" id="editRepeatInterval" name="repeat_interval" min="0" value="1" required>
                    </div>
                </div>

                <div class="lab-modal-grid-2">
                    <div class="lab-modal-field">
                        <label for="editEndDate">Berlaku Sampai (opsional)</label>
                        <input type="date" id="editEndDate" name="end_date">
                    </div>
                    <div class="lab-modal-field">
                        <label for="editNote">Catatan (opsional)</label>
                        <input type="text" id="editNote" name="note" placeholder="Contoh: Kelas rutin">
                    </div>
                </div>

                <div class="lab-modal-actions">
                    <button type="button" class="btn-modal-cancel" id="btnCancelScheduleModal">Batal</button>
                    <button type="submit" class="btn-primary-action">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modal = document.getElementById('labFormModal');
            const btnOpenAdd = document.getElementById('btnTambahLab');
            const btnClose = document.getElementById('btnCloseLabModal');
            const btnCancel = document.getElementById('btnCancelLabModal');
            const modalTitle = document.getElementById('labModalTitle');
            const formAction = document.getElementById('labFormAction');
            const formId = document.getElementById('labFormId');
            const inputNama = document.getElementById('modalNamaLab');
            const inputKode = document.getElementById('modalKodeLab');
            const inputLokasi = document.getElementById('modalLokasi');
            const inputKapasitas = document.getElementById('modalKapasitas');
            const selectStatus = document.getElementById('modalStatus');

            function openModal() {
                if (modal) {
                    modal.classList.add('is-open');
                    modal.setAttribute('aria-hidden', 'false');
                }
            }

            function closeModal() {
                if (modal) {
                    modal.classList.remove('is-open');
                    modal.setAttribute('aria-hidden', 'true');
                }
            }

            if (btnOpenAdd) {
                btnOpenAdd.addEventListener('click', function () {
                    if (modalTitle) modalTitle.textContent = 'Tambah Laboratorium';
                    if (formAction) formAction.value = 'create_lab';
                    if (formId) formId.value = '0';
                    if (inputNama) inputNama.value = '';
                    if (inputKode) inputKode.value = '';
                    if (inputLokasi) inputLokasi.value = '';
                    if (inputKapasitas) inputKapasitas.value = '30';
                    if (selectStatus) selectStatus.value = 'tersedia';

                    openModal();
                });
            }

            document.querySelectorAll('.btn-edit-lab').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (modalTitle) modalTitle.textContent = 'Ubah Laboratorium';
                    if (formAction) formAction.value = 'update_lab';
                    if (formId) formId.value = btn.getAttribute('data-id') || '0';
                    if (inputNama) inputNama.value = btn.getAttribute('data-nama') || '';
                    if (inputKode) inputKode.value = btn.getAttribute('data-kode') || '';
                    if (inputLokasi) inputLokasi.value = btn.getAttribute('data-lokasi') || '';
                    if (inputKapasitas) inputKapasitas.value = btn.getAttribute('data-kapasitas') || '30';

                    const statusEdit = btn.getAttribute('data-status') || 'tersedia';

                    if (selectStatus) {
                        selectStatus.value = statusEdit;
                    }

                    openModal();
                });
            });

            if (btnClose) btnClose.addEventListener('click', closeModal);
            if (btnCancel) btnCancel.addEventListener('click', closeModal);

            if (modal) {
                modal.addEventListener('click', function (e) {
                    if (e.target === modal) {
                        closeModal();
                    }
                });
            }

            /* ===== JADWAL TETAP: hari otomatis dari tanggal mulai ===== */
            const dayNames = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
            function syncSchedDayPreview(dateVal, el) {
                if (!el) return;
                if (!dateVal || !/^\d{4}-\d{2}-\d{2}$/.test(dateVal)) {
                    el.textContent = '-';
                    return;
                }
                const p = dateVal.split('-').map(Number);
                const dt = new Date(p[0], p[1] - 1, p[2]);
                el.textContent = dayNames[dt.getDay()] + ' (' + dateVal + ')';
            }

            // "Hanya Sekali" membuat interval menjadi 0.
            function syncIntervalForRepeat(selectEl, inputEl) {
                if (!selectEl || !inputEl) return;
                if (selectEl.value === 'once') {
                    inputEl.value = '0';
                    inputEl.readOnly = true;
                } else {
                    if (inputEl.value === '0' || inputEl.value === '') inputEl.value = '1';
                    inputEl.readOnly = false;
                }
            }

            const schedStart = document.getElementById('schedStartDate');
            const schedPreview = document.getElementById('schedDayPreview');
            if (schedStart) {
                syncSchedDayPreview(schedStart.value, schedPreview);
                schedStart.addEventListener('change', function () {
                    syncSchedDayPreview(schedStart.value, schedPreview);
                });
            }

            const schedRepeat = document.getElementById('schedRepeat');
            const schedInterval = document.getElementById('schedInterval');
            if (schedRepeat && schedInterval) {
                syncIntervalForRepeat(schedRepeat, schedInterval);
                schedRepeat.addEventListener('change', function () {
                    syncIntervalForRepeat(schedRepeat, schedInterval);
                });
            }

            const schedModal = document.getElementById('scheduleEditModal');
            const schedBtnClose = document.getElementById('btnCloseScheduleModal');
            const schedBtnCancel = document.getElementById('btnCancelScheduleModal');
            const editId = document.getElementById('editScheduleId');
            const editLab = document.getElementById('editLab');
            const editStart = document.getElementById('editStartTime');
            const editEnd = document.getElementById('editEndTime');
            const editStartDate = document.getElementById('editStartDate');
            const editEndDate = document.getElementById('editEndDate');
            const editRepeat = document.getElementById('editRepeatUnit');
            const editInterval = document.getElementById('editRepeatInterval');
            const editNote = document.getElementById('editNote');
            const editPreview = document.getElementById('editDayPreview');

            function openSchedModal() {
                if (!schedModal) return;
                schedModal.classList.add('is-open');
                schedModal.setAttribute('aria-hidden', 'false');
            }
            function closeSchedModal() {
                if (!schedModal) return;
                schedModal.classList.remove('is-open');
                schedModal.setAttribute('aria-hidden', 'true');
            }

            document.querySelectorAll('.btn-edit-schedule').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (editId) editId.value = btn.getAttribute('data-id') || '0';
                    if (editLab) editLab.value = btn.getAttribute('data-lab-id') || '';
                    if (editStart) editStart.value = btn.getAttribute('data-start-time') || '';
                    if (editEnd) editEnd.value = btn.getAttribute('data-end-time') || '';
                    if (editRepeat) editRepeat.value = btn.getAttribute('data-repeat-unit') || 'week';
                    if (editInterval) editInterval.value = btn.getAttribute('data-repeat-interval') || '1';
                    syncIntervalForRepeat(editRepeat, editInterval);
                    if (editStartDate) editStartDate.value = btn.getAttribute('data-start-date') || '';
                    if (editEndDate) editEndDate.value = btn.getAttribute('data-end-date') || '';
                    if (editNote) editNote.value = btn.getAttribute('data-note') || '';
                    syncSchedDayPreview(editStartDate ? editStartDate.value : '', editPreview);
                    openSchedModal();
                });
            });

            if (editStartDate) {
                editStartDate.addEventListener('change', function () {
                    syncSchedDayPreview(editStartDate.value, editPreview);
                });
            }
            if (editRepeat && editInterval) {
                editRepeat.addEventListener('change', function () {
                    syncIntervalForRepeat(editRepeat, editInterval);
                });
            }
            if (schedBtnClose) schedBtnClose.addEventListener('click', closeSchedModal);
            if (schedBtnCancel) schedBtnCancel.addEventListener('click', closeSchedModal);
            if (schedModal) {
                schedModal.addEventListener('click', function (e) {
                    if (e.target === schedModal) closeSchedModal();
                });
            }
        });
    </script>
</body>
</html>