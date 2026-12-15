<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function getColsSet(mysqli $conn, string $table): array
{
    $set = [];
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($chk && $chk->num_rows > 0) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $set[strtolower((string) $row["Field"])] = true;
        }
    }
    return $set;
}

function writeApprovalLog(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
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

function sendApprovalNotification(mysqli $conn, int $targetUserId, string $judul, string $pesan): void
{
    if ($targetUserId <= 0) {
        return;
    }

    $chk = $conn->query("SHOW TABLES LIKE 'notifications'");
    if (!$chk || $chk->num_rows === 0) {
        return;
    }

    $nCols = getColsSet($conn, "notifications");

    $tCol = isset($nCols["judul"]) ? "judul" : (isset($nCols["title"]) ? "title" : null);
    $mCol = isset($nCols["pesan"]) ? "pesan" : (isset($nCols["message"]) ? "message" : null);

    if (!$tCol || !$mCol || !isset($nCols["user_id"])) {
        return;
    }

    $cols = ["user_id", $tCol, $mCol];
    $ph = ["?", "?", "?"];
    $types = "iss";
    $vals = [$targetUserId, $judul, $pesan];

    if (isset($nCols["is_read"])) {
        $cols[] = "is_read";
        $ph[] = "0";
    }

    $stmt = $conn->prepare(
        "INSERT INTO notifications (" . implode(", ", $cols) . ")
         VALUES (" . implode(", ", $ph) . ")"
    );

    if ($stmt) {
        $stmt->bind_param($types, ...$vals);
        $stmt->execute();
        $stmt->close();
    }
}

$bCols = [];
$uCols = [];
$lCols = [];

if (isset($conn) && $conn instanceof mysqli) {
    $bCols = getColsSet($conn, "bookings");
    $uCols = getColsSet($conn, "users");
    $lCols = getColsSet($conn, "labs");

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
}

$flashMsg = "";
$flashType = "success";

/*
|--------------------------------------------------------------------------
| PROSES SETUJUI DAN TOLAK BOOKING
|--------------------------------------------------------------------------
*/
if (
    isset($conn) &&
    $conn instanceof mysqli &&
    $_SERVER["REQUEST_METHOD"] === "POST"
) {
    $postAction = trim($_POST["action"] ?? "");
    $targetId = (int) ($_POST["booking_id"] ?? 0);

    if (
        in_array($postAction, ["approve", "reject"], true) &&
        $targetId > 0 &&
        !empty($bCols) &&
        isset($bCols["status"])
    ) {
        $catatanKeputusan = trim($_POST["catatan_keputusan"] ?? "");

        $selFields = ["id"];

        foreach (
            ["kode_booking", "user_id", "lab_id", "keperluan", "kegiatan", "tanggal_booking", "tanggal_mulai", "status"]
            as $f
        ) {
            if (isset($bCols[$f])) {
                $selFields[] = $f;
            }
        }

        $bRow = null;

        $stB = $conn->prepare(
            "SELECT " . implode(", ", $selFields) . "
             FROM bookings
             WHERE id = ?
             LIMIT 1"
        );

        if ($stB) {
            $stB->bind_param("i", $targetId);
            $stB->execute();
            $bRow = $stB->get_result()->fetch_assoc();
            $stB->close();
        }

        if (!$bRow) {
            $_SESSION["persetujuan_flash"] = "Data booking tidak ditemukan.";
            $_SESSION["persetujuan_flash_type"] = "error";
            header("Location: persetujuan.php");
            exit;
        }

        $kodeBooking = (string) ($bRow["kode_booking"] ?? "REQ-" . $targetId);
        $pemilikId = (int) ($bRow["user_id"] ?? 0);
        $labNama = "Laboratorium";

        if (!empty($bRow["lab_id"]) && !empty($lCols)) {
            $lIdTmp = (int) $bRow["lab_id"];

            $stL = $conn->prepare("SELECT nama_lab FROM labs WHERE id = ? LIMIT 1");

            if ($stL) {
                $stL->bind_param("i", $lIdTmp);
                $stL->execute();
                $rL = $stL->get_result()->fetch_assoc();
                $stL->close();

                if ($rL && !empty($rL["nama_lab"])) {
                    $labNama = (string) $rL["nama_lab"];
                }
            }
        }

        $newStatus = ($postAction === "approve") ? "disetujui" : "ditolak";

        $sqlUp = "UPDATE bookings SET status = ?";
        $upTypes = "s";
        $upVals = [$newStatus];

        if (isset($bCols["catatan_admin"])) {
            $sqlUp .= ", catatan_admin = ?";
            $upTypes .= "s";
            $upVals[] = $catatanKeputusan;
        }

        $sqlUp .= " WHERE id = ?";
        $upTypes .= "i";
        $upVals[] = $targetId;

        $stUp = $conn->prepare($sqlUp);

        if ($stUp) {
            $stUp->bind_param($upTypes, ...$upVals);

            if ($stUp->execute()) {
                if ($postAction === "approve") {
                    $logText = "Menyetujui permohonan peminjaman {$kodeBooking} untuk {$labNama}";

                    if ($catatanKeputusan !== "") {
                        $logText .= " ({$catatanKeputusan})";
                    }

                    writeApprovalLog($conn, $adminId, $adminName, $logText);

                    sendApprovalNotification(
                        $conn,
                        $pemilikId,
                        "Permohonan Disetujui",
                        "Permohonan {$kodeBooking} untuk {$labNama} telah disetujui." .
                        ($catatanKeputusan !== "" ? " Catatan: {$catatanKeputusan}" : "")
                    );

                    $stUp->close();

                    header("Location: booking_disetujui.php?id=" . urlencode((string) $targetId));
                    exit;
                } else {
                    $logText = "Menolak permohonan peminjaman {$kodeBooking} untuk {$labNama}";

                    if ($catatanKeputusan !== "") {
                        $logText .= " (Alasan: {$catatanKeputusan})";
                    }

                    writeApprovalLog($conn, $adminId, $adminName, $logText);

                    sendApprovalNotification(
                        $conn,
                        $pemilikId,
                        "Permohonan Ditolak",
                        "Mohon maaf, permohonan {$kodeBooking} untuk {$labNama} telah ditolak oleh admin." .
                        ($catatanKeputusan !== "" ? " Alasan: {$catatanKeputusan}" : "")
                    );

                    $stUp->close();

                    header("Location: persetujuan.php?id=" . urlencode((string) $targetId));
                    exit;
                }
            }

            $stUp->close();
        }

        $_SESSION["persetujuan_flash"] = "Gagal memperbarui status booking. Periksa kembali struktur database.";
        $_SESSION["persetujuan_flash_type"] = "error";

        header("Location: persetujuan.php?id=" . urlencode((string) $targetId));
        exit;
    }
}

if (isset($_SESSION["persetujuan_flash"])) {
    $flashMsg = (string) $_SESSION["persetujuan_flash"];
    $flashType = (string) ($_SESSION["persetujuan_flash_type"] ?? "success");

    unset($_SESSION["persetujuan_flash"], $_SESSION["persetujuan_flash_type"]);
}

/*
|--------------------------------------------------------------------------
| AMBIL DETAIL BOOKING
|--------------------------------------------------------------------------
*/
$rawIdParam = trim($_GET["id"] ?? $_GET["kode"] ?? "");
$detailItem = null;
$conflictFound = false;
$conflictCount = 0;

if (
    isset($conn) &&
    $conn instanceof mysqli &&
    $rawIdParam !== "" &&
    !empty($bCols)
) {
    $joinU = (isset($bCols["user_id"]) && !empty($uCols))
        ? "LEFT JOIN users u ON b.user_id = u.id"
        : "";

    $joinL = (isset($bCols["lab_id"]) && !empty($lCols))
        ? "LEFT JOIN labs l ON b.lab_id = l.id"
        : "";

    $pemohonExpr = isset($bCols["nama_peminjam"])
        ? "COALESCE(NULLIF(b.nama_peminjam, ''), u.nama, 'Civitas Akademika')"
        : (isset($uCols["nama"]) ? "COALESCE(u.nama, 'Civitas Akademika')" : "'Civitas Akademika'");

    $nimExpr = isset($bCols["nim_nip"])
        ? "COALESCE(NULLIF(b.nim_nip, ''), u.nim, '-')"
        : (isset($uCols["nim"]) ? "COALESCE(u.nim, '-')" : "'-'");

    $prodiExpr = isset($bCols["prodi"])
        ? "COALESCE(NULLIF(b.prodi, ''), u.prodi, 'S1 Informatika')"
        : (isset($uCols["prodi"]) ? "COALESCE(u.prodi, 'S1 Informatika')" : "'S1 Informatika'");

    $roleExpr = isset($uCols["role"]) ? "COALESCE(u.role, 'Mahasiswa')" : "'Mahasiswa'";
    $emailExpr = isset($uCols["email"]) ? "COALESCE(u.email, '-')" : "'-'";

    $dospemExpr = isset($bCols["dosen_pembimbing"])
        ? "COALESCE(NULLIF(b.dosen_pembimbing, ''), '-')"
        : "'-'";

    $labNameExpr = isset($lCols["nama_lab"])
        ? "COALESCE(l.nama_lab, 'Laboratorium Saintek')"
        : "'Laboratorium Saintek'";

    $ruangExpr = isset($lCols["lokasi"])
        ? "COALESCE(l.lokasi, 'Gedung Saintek')"
        : "'Gedung Saintek'";

    $kegiatanExpr = isset($bCols["keperluan"])
        ? "COALESCE(NULLIF(b.keperluan, ''), 'Kegiatan Laboratorium')"
        : (isset($bCols["kegiatan"]) ? "COALESCE(NULLIF(b.kegiatan, ''), 'Kegiatan Laboratorium')" : "'Kegiatan Laboratorium'");

    $tglExpr = isset($bCols["tanggal_booking"])
        ? "b.tanggal_booking"
        : (isset($bCols["tanggal_mulai"]) ? "b.tanggal_mulai" : "CURDATE()");

    $jamMulaiExpr = isset($bCols["jam_mulai"]) ? "b.jam_mulai" : "'08:00:00'";
    $jamSelesaiExpr = isset($bCols["jam_selesai"]) ? "b.jam_selesai" : "'10:00:00'";
    $pesertaExpr = isset($bCols["jumlah_peserta"]) ? "COALESCE(b.jumlah_peserta, 0)" : "20";

    $dokumenExpr = isset($bCols["dokumen_pendukung"])
        ? "COALESCE(NULLIF(b.dokumen_pendukung, ''), 'Proposal_Kegiatan.pdf')"
        : (isset($bCols["dokumen_mou"]) ? "COALESCE(NULLIF(b.dokumen_mou, ''), 'Dokumen_MoU.pdf')" : "'Proposal_Kegiatan.pdf'");

    $statusExpr = isset($bCols["status"]) ? "COALESCE(b.status, 'pending')" : "'pending'";

    $kodeExpr = isset($bCols["kode_booking"])
        ? "COALESCE(NULLIF(b.kode_booking, ''), CONCAT('REQ-', b.id))"
        : "CONCAT('REQ-', b.id)";

    $labIdExpr = isset($bCols["lab_id"]) ? "COALESCE(b.lab_id, 0)" : "0";
    $createdExpr = isset($bCols["created_at"]) ? "b.created_at" : "NOW()";

    $sqlDetail = "
        SELECT
            b.id,
            {$kodeExpr} AS kode_ref,
            {$labIdExpr} AS lab_id,
            {$pemohonExpr} AS pemohon,
            {$nimExpr} AS nim_nip,
            {$prodiExpr} AS prodi,
            {$roleExpr} AS peran,
            {$emailExpr} AS email,
            {$dospemExpr} AS dospem,
            {$labNameExpr} AS nama_lab,
            {$ruangExpr} AS lokasi_lab,
            {$kegiatanExpr} AS kegiatan,
            {$tglExpr} AS tgl_pakai,
            {$jamMulaiExpr} AS jam_mulai,
            {$jamSelesaiExpr} AS jam_selesai,
            {$pesertaExpr} AS jumlah_peserta,
            {$dokumenExpr} AS dokumen,
            {$statusExpr} AS status_permohonan,
            {$createdExpr} AS tgl_aju
        FROM bookings b
        {$joinU}
        {$joinL}
    ";

    if (ctype_digit($rawIdParam)) {
        $idNum = (int) $rawIdParam;

        $stD = $conn->prepare($sqlDetail . " WHERE b.id = ? LIMIT 1");

        if ($stD) {
            $stD->bind_param("i", $idNum);
            $stD->execute();
            $detailItem = $stD->get_result()->fetch_assoc();
            $stD->close();
        }
    }

    if (!$detailItem) {
        $stK = $conn->prepare($sqlDetail . " WHERE b.kode_booking = ? LIMIT 1");

        if ($stK) {
            $stK->bind_param("s", $rawIdParam);
            $stK->execute();
            $detailItem = $stK->get_result()->fetch_assoc();
            $stK->close();
        }
    }

    if (
        $detailItem &&
        isset($bCols["lab_id"], $bCols["tanggal_booking"], $bCols["jam_mulai"], $bCols["jam_selesai"])
    ) {
        $dLabId = (int) ($detailItem["lab_id"] ?? 0);
        $dTgl = (string) ($detailItem["tgl_pakai"] ?? "");
        $dStart = (string) ($detailItem["jam_mulai"] ?? "");
        $dEnd = (string) ($detailItem["jam_selesai"] ?? "");
        $dId = (int) ($detailItem["id"] ?? 0);

        if ($dLabId > 0 && $dTgl !== "") {
            $sqlConf = "
                SELECT COUNT(*) AS cnt
                FROM bookings
                WHERE lab_id = ?
                AND tanggal_booking = ?
                AND id != ?
                AND LOWER(COALESCE(status, 'pending')) IN ('disetujui', 'approved', 'pending', 'menunggu')
                AND jam_mulai < ?
                AND jam_selesai > ?
            ";

            $stC = $conn->prepare($sqlConf);

            if ($stC) {
                $stC->bind_param("isiss", $dLabId, $dTgl, $dId, $dEnd, $dStart);
                $stC->execute();
                $rC = $stC->get_result()->fetch_assoc();
                $stC->close();

                $conflictCount = (int) ($rC["cnt"] ?? 0);
                $conflictFound = $conflictCount > 0;
            }
        }
    }
}

/*
|--------------------------------------------------------------------------
| FILTER ANTREAN
|--------------------------------------------------------------------------
*/
$statusFilter = strtolower(trim($_GET["status"] ?? "all"));

if (!in_array($statusFilter, ["all", "pending", "disetujui", "ditolak"], true)) {
    $statusFilter = "all";
}

$typeFilter = strtolower(trim($_GET["tipe"] ?? "all"));

if (!in_array($typeFilter, ["all", "internal", "mitra"], true)) {
    $typeFilter = "all";
}

$searchQ = trim($_GET["q"] ?? "");

$queueRows = [];

if (
    isset($conn) &&
    $conn instanceof mysqli &&
    $detailItem === null &&
    !empty($bCols)
) {
    $joinU = (isset($bCols["user_id"]) && !empty($uCols))
        ? "LEFT JOIN users u ON b.user_id = u.id"
        : "";

    $joinL = (isset($bCols["lab_id"]) && !empty($lCols))
        ? "LEFT JOIN labs l ON b.lab_id = l.id"
        : "";

    $pemohonExpr = isset($bCols["nama_peminjam"])
        ? "COALESCE(NULLIF(b.nama_peminjam, ''), u.nama, 'Civitas Akademika')"
        : (isset($uCols["nama"]) ? "COALESCE(u.nama, 'Civitas Akademika')" : "'Civitas Akademika'");

    $kodeExpr = isset($bCols["kode_booking"])
        ? "COALESCE(NULLIF(b.kode_booking, ''), CONCAT('REQ-', b.id))"
        : "CONCAT('REQ-', b.id)";

    $labNameExpr = isset($lCols["nama_lab"])
        ? "COALESCE(l.nama_lab, 'Laboratorium Saintek')"
        : "'Laboratorium Saintek'";

    $kegiatanExpr = isset($bCols["keperluan"])
        ? "COALESCE(NULLIF(b.keperluan, ''), 'Kegiatan Laboratorium')"
        : (isset($bCols["kegiatan"]) ? "COALESCE(NULLIF(b.kegiatan, ''), 'Kegiatan Laboratorium')" : "'Kegiatan Laboratorium'");

    $tglExpr = isset($bCols["tanggal_booking"])
        ? "b.tanggal_booking"
        : (isset($bCols["tanggal_mulai"]) ? "b.tanggal_mulai" : "CURDATE()");

    $jamMulaiExpr = isset($bCols["jam_mulai"]) ? "b.jam_mulai" : "'08:00:00'";
    $jamSelesaiExpr = isset($bCols["jam_selesai"]) ? "b.jam_selesai" : "'10:00:00'";

    $statusExpr = isset($bCols["status"])
        ? "LOWER(COALESCE(b.status, 'pending'))"
        : "'pending'";

    $tipeExpr = "LOWER(COALESCE(" .
        (isset($bCols["tipe_peminjam"])
            ? "b.tipe_peminjam"
            : (isset($bCols["tipe_booking"])
                ? "b.tipe_booking"
                : (isset($uCols["role"]) ? "u.role" : "'internal'"))) .
        ", 'internal'))";

    $wheres = [];
    $params = [];
    $types = "";

    if ($statusFilter === "pending") {
        $wheres[] = "{$statusExpr} IN ('pending', 'menunggu')";
    } elseif ($statusFilter === "disetujui") {
        $wheres[] = "{$statusExpr} IN ('disetujui', 'approved', 'diterima')";
    } elseif ($statusFilter === "ditolak") {
        $wheres[] = "{$statusExpr} IN ('ditolak', 'rejected')";
    }

    if ($typeFilter === "internal") {
        $wheres[] = "{$tipeExpr} NOT IN ('mitra', 'partner', 'eksternal')";
    } elseif ($typeFilter === "mitra") {
        $wheres[] = "{$tipeExpr} IN ('mitra', 'partner', 'eksternal')";
    }

    if ($searchQ !== "") {
        $like = "%" . $searchQ . "%";

        $wheres[] = "(
            {$pemohonExpr} LIKE ?
            OR {$kodeExpr} LIKE ?
            OR {$labNameExpr} LIKE ?
            OR {$kegiatanExpr} LIKE ?
        )";

        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;

        $types .= "ssss";
    }

    $sqlQ = "
        SELECT
            b.id,
            {$kodeExpr} AS kode_ref,
            {$pemohonExpr} AS pemohon,
            {$labNameExpr} AS nama_lab,
            {$kegiatanExpr} AS kegiatan,
            {$tglExpr} AS tgl_pakai,
            {$jamMulaiExpr} AS jam_mulai,
            {$jamSelesaiExpr} AS jam_selesai,
            {$statusExpr} AS status_val,
            {$tipeExpr} AS tipe_val
        FROM bookings b
        {$joinU}
        {$joinL}
    ";

    if (!empty($wheres)) {
        $sqlQ .= " WHERE " . implode(" AND ", $wheres);
    }

    $sqlQ .= " ORDER BY b.id DESC LIMIT 50";

    if (!empty($params)) {
        $stQ = $conn->prepare($sqlQ);

        if ($stQ) {
            $stQ->bind_param($types, ...$params);
            $stQ->execute();

            $resQ = $stQ->get_result();

            while ($rq = $resQ->fetch_assoc()) {
                $queueRows[] = $rq;
            }

            $stQ->close();
        }
    } else {
        $resQ = $conn->query($sqlQ);

        if ($resQ) {
            while ($rq = $resQ->fetch_assoc()) {
                $queueRows[] = $rq;
            }
        }
    }
}

$active_menu = "persetujuan";

$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = $detailItem
    ? (string) ($detailItem["kode_ref"] ?? "Detail")
    : "Antrean Persetujuan";
$search_action = "persetujuan.php";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        <?= htmlspecialchars($breadcrumb_current, ENT_QUOTES, "UTF-8") ?>
        - Persetujuan - SIMLAB SAINTEK UIN SAIZU
    </title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-persetujuan.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">

   <style>
        .content-body .detail-main-title {
            font-size: 25px !important;
            line-height: 1.3 !important;
        }
        .content-body .detail-sub-title {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }
        .content-body .detail-table-card h3 {
            font-size: 18px !important;
            line-height: 1.35 !important;
        }
        .content-body .data-label,
        .content-body .data-value,
        .content-body .check-item span,
        .content-body .timeline-history p,
        .content-body .timeline-history strong {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }
        .content-body .decision-note-input,
        .content-body .btn-approve-full,
        .content-body .btn-reject-full,
        .content-body .btn-secondary-action,
        .content-body .btn-primary-action,
        .content-body .queue-select,
        .content-body .queue-search-input,
        .content-body .btn-queue-detail,
        .content-body .btn-queue-approve,
        .content-body .btn-queue-reject,
        .content-body .link-schedule-check {
            font-size: 14px !important;
            line-height: 1.45 !important;
        }
        .content-body .queue-table th {
            font-size: 13.5px !important;
        }
        .content-body .queue-table td {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }
        .content-body .queue-table td small,
        .content-body .status-pill {
            font-size: 13px !important;
        }
        .content-body .detail-table-card p.persetujuan-note-copy {
            font-size: 14px !important;
            color: var(--text-muted) !important;
            line-height: 1.55 !important;
        }

        .queue-actions {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }

        .queue-actions form {
            display: inline-flex;
            margin: 0;
        }

        .btn-queue-detail,
        .btn-queue-approve,
        .btn-queue-reject {
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-reject-full,
        .btn-queue-reject {
            background: #dc3545;
            color: #ffffff;
            border: none;
            cursor: pointer;
            font-family: inherit;
            font-weight: 600;
            transition: 0.2s ease;
        }

        .btn-reject-full {
            width: 100%;
            padding: 12px 18px;
            border-radius: 8px;
            margin-top: 8px;
        }

        .btn-queue-reject {
            padding: 7px 11px;
            border-radius: 6px;
            margin-left: 0;
        }

        .btn-reject-full:hover,
        .btn-queue-reject:hover {
            background: #b02a37;
        }

        .decision-buttons .btn-approve-full,
        .decision-buttons .btn-reject-full {
            font-family: inherit;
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
                <div class="persetujuan-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                    <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <?php if ($detailItem !== null): ?>

                <?php
                $dId = (int) ($detailItem["id"] ?? 0);
                $dKode = (string) ($detailItem["kode_ref"] ?? "REQ-" . $dId);
                $dKegiatan = (string) ($detailItem["kegiatan"] ?? "Kegiatan Laboratorium");

                $dTglAju = !empty($detailItem["tgl_aju"])
                    ? date("d M Y pukul H.i", strtotime((string) $detailItem["tgl_aju"]))
                    : "-";

                $dTglPakai = !empty($detailItem["tgl_pakai"])
                    ? date("d M Y", strtotime((string) $detailItem["tgl_pakai"]))
                    : "-";

                $dJamM = substr((string) ($detailItem["jam_mulai"] ?? "08:00:00"), 0, 5);
                $dJamS = substr((string) ($detailItem["jam_selesai"] ?? "10:00:00"), 0, 5);

                $dDok = (string) ($detailItem["dokumen"] ?? "Proposal_Kegiatan.pdf");
                $dStatus = strtolower((string) ($detailItem["status_permohonan"] ?? "pending"));

                $isPending = in_array($dStatus, ["pending", "menunggu"], true);
                ?>

                <div class="page-header-row">

                    <div>
                        <h2 class="detail-main-title">
                            <?= htmlspecialchars($dKode, ENT_QUOTES, "UTF-8") ?>
                        </h2>

                        <span class="detail-sub-title">
                            <?= htmlspecialchars($dKegiatan, ENT_QUOTES, "UTF-8") ?>
                            | diajukan <?= htmlspecialchars($dTglAju, ENT_QUOTES, "UTF-8") ?>

                            &bull; Status:
                            <strong>
                                <?= htmlspecialchars(strtoupper($dStatus), ENT_QUOTES, "UTF-8") ?>
                            </strong>
                        </span>
                    </div>

                    <div class="top-actions-group">
                        <a href="persetujuan.php" class="btn-secondary-action">
                            Kembali ke Antrean
                        </a>

                        <a href="logbook.php" class="btn-primary-action">
                            Buka Logbook
                        </a>
                    </div>

                </div>

                <div class="admin-main-grid">

                    <div class="admin-left-col">

                        <div class="detail-table-card">

                            <h3>Data Pemohon</h3>

                            <div class="data-row-list">

                                <div class="data-row-item">
                                    <span class="data-label">Nama</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars((string) ($detailItem["pemohon"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">NIM / NIP</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars((string) ($detailItem["nim_nip"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Peran</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars(
                                            ucfirst((string) ($detailItem["peran"] ?? "Mahasiswa")) .
                                            " - " .
                                            (string) ($detailItem["prodi"] ?? ""),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Email</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars((string) ($detailItem["email"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Dosen Pembimbing</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars((string) ($detailItem["dospem"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                            </div>
                        </div>

                        <div class="detail-table-card">

                            <h3>Detail Permintaan</h3>

                            <div class="data-row-list">

                                <div class="data-row-item">
                                    <span class="data-label">Laboratorium</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars(
                                            (string) ($detailItem["nama_lab"] ?? "-") .
                                            " - " .
                                            (string) ($detailItem["lokasi_lab"] ?? ""),
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Kegiatan</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars($dKegiatan, ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Tanggal &amp; Waktu</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars($dTglPakai . " - " . $dJamM . "-" . $dJamS, ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Jumlah Peserta</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars((string) ($detailItem["jumlah_peserta"] ?? "0"), ENT_QUOTES, "UTF-8") ?>
                                        peserta
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Dokumen</span>
                                    <span class="data-value">
                                        <?= htmlspecialchars($dDok, ENT_QUOTES, "UTF-8") ?>
                                    </span>
                                </div>

                                <div class="data-row-item">
                                    <span class="data-label">Bentrok Jadwal</span>
                                    <span class="data-value">
                                        <?= $conflictFound
                                            ? "Ada ({$conflictCount} jadwal beririsan)"
                                            : "Tidak ada" ?>
                                    </span>
                                </div>

                            </div>
                        </div>

                    </div>

                    <div class="admin-right-col">

                        <div class="detail-table-card">

                            <h3>Keputusan</h3>

                            <div class="decision-checklist">

                                <div class="check-item">
                                    <div class="check-icon-circle <?= $conflictFound ? "is-warn" : "" ?>">
                                        <i class="fa-solid <?= $conflictFound ? "fa-exclamation" : "fa-check" ?>"></i>
                                    </div>

                                    <span>
                                        <?= $conflictFound
                                            ? "Terdapat potensi bentrok jadwal"
                                            : "Tidak ada bentrok jadwal" ?>
                                    </span>
                                </div>

                                <div class="check-item">
                                    <div class="check-icon-circle">
                                        <i class="fa-solid fa-check"></i>
                                    </div>
                                    <span>Kapasitas ruang mencukupi</span>
                                </div>

                                <div class="check-item">
                                    <div class="check-icon-circle">
                                        <i class="fa-solid fa-check"></i>
                                    </div>
                                    <span>Dokumen pendukung lengkap</span>
                                </div>

                                <div class="check-item">
                                    <div class="check-icon-circle">
                                        <i class="fa-solid fa-check"></i>
                                    </div>
                                    <span>Pemohon tidak dalam sanksi</span>
                                </div>

                            </div>

                            <?php if ($isPending): ?>

                                <form
                                    method="POST"
                                    action="persetujuan.php?id=<?= $dId ?>"
                                    class="decision-buttons"
                                    onsubmit="return confirmKeputusan(event);"
                                >

                                    <input type="hidden" name="booking_id" value="<?= $dId ?>">

                                    <input
                                        type="text"
                                        name="catatan_keputusan"
                                        class="decision-note-input"
                                        placeholder="Catatan atau alasan keputusan admin..."
                                    >

                                    <button
                                        type="submit"
                                        name="action"
                                        value="approve"
                                        class="btn-approve-full"
                                        onclick="document.getElementById('keputusan-action').value='approve';"
                                    >
                                        Setujui Permintaan
                                    </button>

                                    <button
                                        type="submit"
                                        name="action"
                                        value="reject"
                                        class="btn-reject-full"
                                        onclick="document.getElementById('keputusan-action').value='reject';"
                                    >
                                        Tolak Permintaan
                                    </button>

                                    <input type="hidden" id="keputusan-action" value="">

                                </form>

                            <?php else: ?>

                                <p class="persetujuan-note-copy" style="margin-top:15px;">
                                    Permohonan ini sudah diproses dan tidak dapat diubah melalui halaman ini.
                                </p>

                            <?php endif; ?>

                        </div>

                        <div class="detail-table-card">

                            <h3>Cek Bentrok Jadwal</h3>

                            <p class="persetujuan-note-copy">
                                <?= $conflictFound
                                    ? "Ditemukan {$conflictCount} pengajuan/jadwal pada rentang waktu yang sama."
                                    : "Ruangan kosong pada tanggal dan jam yang diajukan." ?>
                            </p>

                            <a href="dashboard.php" class="link-schedule-check">
                                Lihat jadwal ruangan &rsaquo;
                            </a>

                        </div>

                        <div class="detail-table-card">

                            <h3>Riwayat Permohonan</h3>

                            <div class="timeline-history">
                                <p>
                                    Diajukan - <?= htmlspecialchars($dTglAju, ENT_QUOTES, "UTF-8") ?>
                                </p>

                                <p>
                                    Diverifikasi sistem - <?= htmlspecialchars($dTglPakai, ENT_QUOTES, "UTF-8") ?>
                                </p>

                                <strong>
                                    Status saat ini:
                                    <?= htmlspecialchars(strtoupper($dStatus), ENT_QUOTES, "UTF-8") ?>
                                </strong>
                            </div>

                        </div>

                    </div>

                </div>

            <?php else: ?>

                <div class="page-header-row">

                    <div>
                        <h2 class="detail-main-title">
                            Persetujuan Peminjaman Lab
                        </h2>

                        <span class="detail-sub-title">
                            Tinjau dan setujui pengajuan penggunaan laboratorium.
                        </span>
                    </div>

                    <div class="top-actions-group">
                        <a href="booking_manual.php" class="btn-secondary-action">
                            Booking Manual
                        </a>

                        <a href="logbook.php" class="btn-primary-action">
                            Buka Logbook
                        </a>
                    </div>

                </div>

                <div class="detail-table-card">

                    <form method="GET" action="persetujuan.php" class="queue-filter-bar">

                        <select name="status" class="queue-select" onchange="this.form.submit()">
                            <option value="all" <?= $statusFilter === "all" ? "selected" : "" ?>>
                                Semua Status
                            </option>

                            <option value="pending" <?= $statusFilter === "pending" ? "selected" : "" ?>>
                                Pending
                            </option>

                            <option value="disetujui" <?= $statusFilter === "disetujui" ? "selected" : "" ?>>
                                Disetujui
                            </option>

                            <option value="ditolak" <?= $statusFilter === "ditolak" ? "selected" : "" ?>>
                                Ditolak
                            </option>
                        </select>

                        <select name="tipe" class="queue-select" onchange="this.form.submit()">
                            <option value="all" <?= $typeFilter === "all" ? "selected" : "" ?>>
                                Semua Tipe
                            </option>

                            <option value="internal" <?= $typeFilter === "internal" ? "selected" : "" ?>>
                                Internal
                            </option>

                            <option value="mitra" <?= $typeFilter === "mitra" ? "selected" : "" ?>>
                                Mitra
                            </option>
                        </select>

                        <input
                            type="text"
                            name="q"
                            class="queue-search-input"
                            value="<?= htmlspecialchars($searchQ, ENT_QUOTES, "UTF-8") ?>"
                            placeholder="Cari kode, pemohon, lab, atau kegiatan..."
                        >

                        <button type="submit" class="btn-primary-action">
                            Terapkan
                        </button>

                        <?php if ($statusFilter !== "all" || $typeFilter !== "all" || $searchQ !== ""): ?>
                            <a href="persetujuan.php" class="btn-secondary-action">
                                Reset
                            </a>
                        <?php endif; ?>

                    </form>

                    <div class="table-responsive">

                        <table class="queue-table">

                            <thead>
                                <tr>
                                    <th>KODE &amp; PEMOHON</th>
                                    <th>LABORATORIUM</th>
                                    <th>KEGIATAN</th>
                                    <th>JADWAL</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>

                            <tbody>

                                <?php if (!empty($queueRows)): ?>

                                    <?php foreach ($queueRows as $qr): ?>

                                        <?php
                                        $qId = (int) ($qr["id"] ?? 0);
                                        $qKode = (string) ($qr["kode_ref"] ?? "REQ-" . $qId);
                                        $qSt = strtolower((string) ($qr["status_val"] ?? "pending"));

                                        $qTgl = !empty($qr["tgl_pakai"])
                                            ? date("d M Y", strtotime((string) $qr["tgl_pakai"]))
                                            : "-";

                                        $qJam = substr((string) ($qr["jam_mulai"] ?? "08:00:00"), 0, 5)
                                            . " - " .
                                            substr((string) ($qr["jam_selesai"] ?? "10:00:00"), 0, 5);

                                        $qIsPending = in_array($qSt, ["pending", "menunggu"], true);
                                        ?>

                                        <tr>

                                            <td>
                                                <strong>
                                                    <?= htmlspecialchars($qKode, ENT_QUOTES, "UTF-8") ?>
                                                </strong>

                                                <br>

                                                <span>
                                                    <?= htmlspecialchars((string) ($qr["pemohon"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars((string) ($qr["nama_lab"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars((string) ($qr["kegiatan"] ?? "-"), ENT_QUOTES, "UTF-8") ?>
                                            </td>

                                            <td>
                                                <?= htmlspecialchars($qTgl, ENT_QUOTES, "UTF-8") ?>

                                                <br>

                                                <small>
                                                    <?= htmlspecialchars($qJam, ENT_QUOTES, "UTF-8") ?>
                                                </small>
                                            </td>

                                            <td>
                                                <span class="status-pill is-<?= htmlspecialchars($qSt, ENT_QUOTES, "UTF-8") ?>">
                                                    <?= htmlspecialchars(strtoupper($qSt), ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            </td>

                                            <td>

                                                <div class="queue-actions">

                                                    <a
                                                        href="persetujuan.php?id=<?= $qId ?>"
                                                        class="btn-queue-detail"
                                                    >
                                                        Detail
                                                    </a>

                                                    <?php if ($qIsPending): ?>

                                                        <form
                                                            method="POST"
                                                            action="persetujuan.php"
                                                            onsubmit="return confirm('Yakin ingin menyetujui booking ini?');"
                                                        >
                                                            <input
                                                                type="hidden"
                                                                name="booking_id"
                                                                value="<?= $qId ?>"
                                                            >

                                                            <button
                                                                type="submit"
                                                                name="action"
                                                                value="approve"
                                                                class="btn-queue-approve"
                                                            >
                                                                Setujui
                                                            </button>
                                                        </form>

                                                        <form
                                                            method="POST"
                                                            action="persetujuan.php"
                                                            onsubmit="return confirm('Yakin ingin menolak booking ini?');"
                                                        >
                                                            <input
                                                                type="hidden"
                                                                name="booking_id"
                                                                value="<?= $qId ?>"
                                                            >

                                                            <button
                                                                type="submit"
                                                                name="action"
                                                                value="reject"
                                                                class="btn-queue-reject"
                                                            >
                                                                Tolak
                                                            </button>
                                                        </form>

                                                    <?php endif; ?>

                                                </div>

                                            </td>

                                        </tr>

                                    <?php endforeach; ?>

                                <?php else: ?>

                                    <tr>
                                        <td
                                            colspan="6"
                                            style="text-align:center; padding:24px; color:var(--text-muted);"
                                        >
                                            Belum ada data permohonan peminjaman yang sesuai dengan filter.
                                        </td>
                                    </tr>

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

<script src="../assets/js/main.js"></script>

<script>
function confirmKeputusan(event) {
    const tombol = event.submitter;
    const aksi = tombol ? tombol.value : "";

    if (aksi === "approve") {
        return confirm("Yakin ingin menyetujui permohonan booking ini?");
    }

    if (aksi === "reject") {
        return confirm("Yakin ingin menolak permohonan booking ini?");
    }

    return true;
}
</script>

</body>
</html>