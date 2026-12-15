<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$flashMsg = "";
$flashType = "success";

$reports = [];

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
            status_tindak_lanjut VARCHAR(30) NOT NULL DEFAULT 'menunggu',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $colsRes = $conn->query("SHOW COLUMNS FROM lab_conditions");
    $cols = [];
    if ($colsRes) {
        while ($c = $colsRes->fetch_assoc()) {
            $cols[strtolower((string) $c["Field"])] = true;
        }
    }

    $alterColumns = [
        "created_at"           => "ALTER TABLE lab_conditions ADD COLUMN created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
        "status_tindak_lanjut" => "ALTER TABLE lab_conditions ADD COLUMN status_tindak_lanjut VARCHAR(30) NOT NULL DEFAULT 'menunggu'",
        "judul_laporan"        => "ALTER TABLE lab_conditions ADD COLUMN judul_laporan VARCHAR(200) NOT NULL DEFAULT ''",
        "deskripsi_kondisi"    => "ALTER TABLE lab_conditions ADD COLUMN deskripsi_kondisi TEXT NULL",
        "catatan"              => "ALTER TABLE lab_conditions ADD COLUMN catatan TEXT NULL",
        "tanggal_penggunaan"   => "ALTER TABLE lab_conditions ADD COLUMN tanggal_penggunaan DATE NULL",
        "waktu_selesai"        => "ALTER TABLE lab_conditions ADD COLUMN waktu_selesai VARCHAR(30) NOT NULL DEFAULT ''",
        "ac_dimatikan"         => "ALTER TABLE lab_conditions ADD COLUMN ac_dimatikan TINYINT(1) NOT NULL DEFAULT 1",
        "lampu_dimatikan"      => "ALTER TABLE lab_conditions ADD COLUMN lampu_dimatikan TINYINT(1) NOT NULL DEFAULT 1",
        "komputer_dimatikan"   => "ALTER TABLE lab_conditions ADD COLUMN komputer_dimatikan TINYINT(1) NOT NULL DEFAULT 1",
        "status_kondisi"       => "ALTER TABLE lab_conditions ADD COLUMN status_kondisi VARCHAR(30) NOT NULL DEFAULT 'baik'",
    ];

    $schemaChanged = false;
    foreach ($alterColumns as $colKey => $alterSql) {
        if (!isset($cols[$colKey])) {
            if ($conn->query($alterSql)) {
                $schemaChanged = true;
            }
        }
    }

    if ($schemaChanged) {
        $colsResAfter = $conn->query("SHOW COLUMNS FROM lab_conditions");
        $cols = [];
        if ($colsResAfter) {
            while ($c = $colsResAfter->fetch_assoc()) {
                $cols[strtolower((string) $c["Field"])] = true;
            }
        }
    }

    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        $postAction = trim($_POST["action"] ?? "");
        if ($postAction === "delete_report") {
            $reportId = (int) ($_POST["report_id"] ?? 0);
            if ($reportId > 0) {
                $stmtDel = $conn->prepare("DELETE FROM lab_conditions WHERE id = ?");
                if ($stmtDel) {
                    $stmtDel->bind_param("i", $reportId);
                    if ($stmtDel->execute()) {
                        $flashMsg = "Laporan #{$reportId} berhasil dihapus.";
                        $flashType = "success";
                    } else {
                        $flashMsg = "Gagal menghapus laporan.";
                        $flashType = "error";
                    }
                    $stmtDel->close();
                }
            }
        }
    }

    $checkUsers = $conn->query("SHOW TABLES LIKE 'users'");
    $hasUsersTable = ($checkUsers && $checkUsers->num_rows > 0);
    $hasUserIdCol = isset($cols["user_id"]);

    $userCols = [];
    if ($hasUsersTable) {
        $uColsRes = $conn->query("SHOW COLUMNS FROM users");
        if ($uColsRes) {
            while ($uc = $uColsRes->fetch_assoc()) {
                $userCols[strtolower((string) $uc["Field"])] = true;
            }
        }
    }

    $joinUsersSql = ($hasUsersTable && $hasUserIdCol)
        ? "LEFT JOIN users u ON lc.user_id = u.id"
        : "";

    if ($hasUsersTable && $hasUserIdCol) {
        $namaExpr = isset($userCols["nama"])
            ? "COALESCE(u.nama, 'Civitas Akademika')"
            : (isset($userCols["nama_lengkap"]) ? "COALESCE(u.nama_lengkap, 'Civitas Akademika')" : "'Civitas Akademika'");
        $idExpr = isset($userCols["identity_number"])
            ? "COALESCE(u.identity_number, '-')"
            : (isset($userCols["nim"]) ? "COALESCE(u.nim, '-')" : "'-'");
        $selectPelaporSql = "{$namaExpr} AS nama_pelapor, {$idExpr} AS identitas_pelapor";
    } else {
        $selectPelaporSql = "'Civitas Akademika' AS nama_pelapor, '-' AS identitas_pelapor";
    }

    $orderBySql = isset($cols["created_at"])
        ? "ORDER BY lc.created_at DESC, lc.id DESC"
        : "ORDER BY lc.id DESC";

    $sql = "
        SELECT
            lc.*,
            {$selectPelaporSql}
        FROM lab_conditions lc
        {$joinUsersSql}
        {$orderBySql}
    ";

    $res = $conn->query($sql);
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $reports[] = $row;
        }
    }
}

$filterJenis = strtolower(trim($_GET["jenis"] ?? "semua"));
$searchQuery = trim($_GET["q"] ?? "");

$totalAll = count($reports);
$countRusak = 0;
$countHilang = 0;
$countLainnya = 0;

foreach ($reports as $r) {
    $gabunganStats = strtolower(
        (string) ($r["judul_laporan"] ?? "") . " " .
        (string) ($r["deskripsi_kondisi"] ?? "") . " " .
        (string) ($r["catatan"] ?? "")
    );
    $adaRusak = strpos($gabunganStats, "rusak") !== false;
    $adaHilang = strpos($gabunganStats, "hilang") !== false;

    if ($adaRusak) {
        $countRusak++;
    }
    if ($adaHilang) {
        $countHilang++;
    }
    if (!$adaRusak && !$adaHilang) {
        $countLainnya++;
    }
}

$filteredReports = array_filter($reports, function ($r) use ($filterJenis, $searchQuery) {
    $gabunganTeks = strtolower(
        (string) ($r["nama_lab"] ?? "") . " " .
        (string) ($r["judul_laporan"] ?? "") . " " .
        (string) ($r["deskripsi_kondisi"] ?? "") . " " .
        (string) ($r["catatan"] ?? "") . " " .
        (string) ($r["nama_pelapor"] ?? "")
    );

    if ($filterJenis === "rusak" && strpos($gabunganTeks, "rusak") === false) {
        return false;
    }
    if ($filterJenis === "hilang" && strpos($gabunganTeks, "hilang") === false) {
        return false;
    }

    if ($searchQuery !== "" && strpos($gabunganTeks, strtolower($searchQuery)) === false) {
        return false;
    }

    return true;
});

$active_menu = "kondisi_lab";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Kelola Lab" => "kelola_lab.php"];
$breadcrumb_current = "Kondisi Lab & Alat";
$search_action = "kondisi_lab.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Kondisi Lab &amp; Alat - Admin SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .simlab-admin-body .sidebar {
            background-color: #5c4610;
            border-right-color: rgba(255, 255, 255, 0.14);
        }
        .simlab-admin-body .sidebar .logo-text strong,
        .simlab-admin-body .sidebar .logo-text span,
        .simlab-admin-body .sidebar .sidebar-menu a,
        .simlab-admin-body .sidebar .sidebar-footer .user-info strong,
        .simlab-admin-body .sidebar .sidebar-footer .user-info span {
            color: #ffffff;
        }
        .simlab-admin-body .sidebar .sidebar-menu li.active a,
        .simlab-admin-body .sidebar .sidebar-menu a:hover {
            background-color: rgba(255, 255, 255, 0.16);
            color: #ffffff;
        }

        .admin-kondisi-page {
            padding: 24px 32px;
            display: flex;
            flex-direction: column;
            gap: 20px;
        }
        .admin-page-header h2 {
            font-size: 22px;
            font-weight: 800;
            color: #18181b;
            margin-bottom: 4px;
        }
        .admin-page-header p {
            font-size: 14px;
            color: #71717a;
        }
        .admin-flash {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 16px;
            border-radius: 10px;
            font-size: 14px;
            font-weight: 600;
        }
        .admin-flash.is-success {
            background-color: #ecfdf5;
            color: #065f46;
            border: 1px solid #a7f3d0;
        }
        .admin-flash.is-error {
            background-color: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        .admin-stats-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .admin-stat-card {
            background-color: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 12px;
            padding: 16px 18px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .admin-stat-card .stat-label {
            font-size: 13px;
            font-weight: 600;
            color: #71717a;
        }
        .admin-stat-card .stat-value {
            font-size: 24px;
            font-weight: 800;
            color: #18181b;
        }
        .admin-stat-card .stat-sub {
            font-size: 12.5px;
            color: #a1a1aa;
        }
        .admin-stat-card.is-warning .stat-value { color: #b45309; }
        .admin-stat-card.is-danger .stat-value { color: #b91c1c; }
        .admin-stat-card.is-success .stat-value { color: #047857; }

        .admin-filter-bar {
            background-color: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 12px;
            padding: 14px 16px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 12px;
        }
        .filter-search-box {
            position: relative;
            flex: 1 1 240px;
        }
        .filter-search-box i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #a1a1aa;
            font-size: 14px;
        }
        .filter-search-box input,
        .filter-select {
            height: 38px;
            border: 1px solid #e4e4e7;
            border-radius: 8px;
            font-size: 14px;
            color: #18181b;
            background-color: #ffffff;
        }
        .filter-search-box input {
            width: 100%;
            padding: 0 12px 0 36px;
        }
        .filter-select {
            padding: 0 12px;
            min-width: 160px;
        }
        .btn-filter-apply {
            height: 38px;
            padding: 0 18px;
            border: none;
            border-radius: 8px;
            background-color: #f3af00;
            color: #18181b;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }
        .btn-filter-apply:hover { background-color: #d99c00; }
        .btn-filter-reset {
            height: 38px;
            padding: 0 14px;
            border-radius: 8px;
            border: 1px solid #e4e4e7;
            color: #71717a;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            font-size: 14px;
            font-weight: 600;
        }
        .admin-table-card {
            background-color: #ffffff;
            border: 1px solid #e4e4e7;
            border-radius: 12px;
            overflow: hidden;
        }
        .table-responsive {
            width: 100%;
            overflow-x: auto;
        }
        .admin-reports-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        .admin-reports-table th,
        .admin-reports-table td {
            padding: 14px 16px;
            border-bottom: 1px solid #e4e4e7;
            text-align: left;
            vertical-align: top;
        }
        .admin-reports-table th {
            background-color: #fafafa;
            font-size: 13px;
            font-weight: 700;
            color: #71717a;
            white-space: nowrap;
        }
        .cell-strong {
            font-weight: 700;
            color: #18181b;
            margin-bottom: 2px;
        }
        .cell-muted {
            font-size: 12.5px;
            color: #71717a;
        }
        .detail-col { max-width: 340px; }
        .report-title {
            font-weight: 700;
            color: #18181b;
            margin-bottom: 4px;
        }
        .report-desc {
            font-size: 13px;
            color: #71717a;
            line-height: 1.45;
        }
        .util-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
        }
        .util-pill {
            font-size: 12px;
            font-weight: 600;
            padding: 3px 8px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .util-pill.is-off { background-color: #f4f4f5; color: #3f3f46; }
        .util-pill.is-on { background-color: #fef3c7; color: #92400e; }

        .btn-lihat-detail {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            height: 34px;
            padding: 0 12px;
            border-radius: 8px;
            border: 1px solid #e4e4e7;
            background-color: #ffffff;
            color: #18181b;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            transition: all 0.15s ease;
        }
        .btn-lihat-detail:hover {
            background-color: #fef3c7;
            border-color: #f3af00;
        }

        .action-group {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn-delete-report {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            border: 1px solid #fecaca;
            background-color: #fef2f2;
            color: #dc2626;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .btn-delete-report:hover { background-color: #fee2e2; }
        .empty-table-cell {
            text-align: center !important;
            padding: 28px 16px !important;
            color: #71717a;
        }

        /* Modal Detail */
        .detail-modal-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background-color: rgba(0, 0, 0, 0.45);
            z-index: 999;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .detail-modal-backdrop.is-open {
            display: flex;
        }
        .detail-modal-card {
            width: 100%;
            max-width: 540px;
            background-color: #ffffff;
            border-radius: 14px;
            border: 1px solid #e4e4e7;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.18);
            overflow: hidden;
        }
        .detail-modal-header {
            padding: 16px 20px;
            border-bottom: 1px solid #e4e4e7;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        .detail-modal-header h3 {
            font-size: 17px;
            font-weight: 800;
            color: #18181b;
        }
        .btn-close-modal {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            border: 1px solid #e4e4e7;
            background: #ffffff;
            color: #71717a;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .detail-modal-body {
            padding: 18px 20px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            font-size: 14px;
        }
        .detail-row-item {
            display: flex;
            flex-direction: column;
            gap: 3px;
            padding-bottom: 10px;
            border-bottom: 1px solid #f4f4f5;
        }
        .detail-row-item:last-child {
            border-bottom: none;
            padding-bottom: 0;
        }
        .detail-row-label {
            font-size: 12px;
            font-weight: 700;
            color: #71717a;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .detail-row-val {
            color: #18181b;
            font-weight: 600;
            line-height: 1.5;
            white-space: pre-line;
        }
        .detail-modal-footer {
            padding: 14px 20px;
            background-color: #fafafa;
            border-top: 1px solid #e4e4e7;
            display: flex;
            justify-content: flex-end;
        }
        .btn-modal-close {
            height: 36px;
            padding: 0 16px;
            border-radius: 8px;
            border: none;
            background-color: #f3af00;
            color: #18181b;
            font-size: 13.5px;
            font-weight: 700;
            cursor: pointer;
        }

        @media (max-width: 1024px) {
            .admin-stats-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 768px) {
            .admin-kondisi-page { padding: 16px; }
            .admin-stats-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body class="simlab-admin-body">
    <div class="app-layout">
        <?php
        if (file_exists(__DIR__ . "/../includes/admin_sidebar.php")) {
            require_once __DIR__ . "/../includes/admin_sidebar.php";
        }
        ?>

        <div class="main-wrapper">
            <?php
            if (file_exists(__DIR__ . "/../includes/admin_navbar.php")) {
                require_once __DIR__ . "/../includes/admin_navbar.php";
            }
            ?>

            <main class="content-body admin-kondisi-page">
                <?php if ($flashMsg !== ""): ?>
                    <div class="admin-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <i class="fa-solid <?= $flashType === "error" ? "fa-circle-exclamation" : "fa-circle-check" ?>"></i>
                        <span><?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?></span>
                    </div>
                <?php endif; ?>

                <div class="admin-page-header">
                    <div>
                        <h2>Laporan Alat Rusak atau Hilang</h2>
                        <p>Pantau rincian laporan alat laboratorium dari pengguna setelah kegiatan berlangsung.</p>
                    </div>
                </div>

                <div class="admin-stats-grid">
                    <div class="admin-stat-card">
                        <span class="stat-label">Total Laporan</span>
                        <strong class="stat-value"><?= (int) $totalAll ?></strong>
                        <span class="stat-sub">Seluruh laporan masuk</span>
                    </div>
                    <div class="admin-stat-card is-warning">
                        <span class="stat-label">Menyebut Rusak</span>
                        <strong class="stat-value"><?= (int) $countRusak ?></strong>
                        <span class="stat-sub">Laporan alat rusak</span>
                    </div>
                    <div class="admin-stat-card is-danger">
                        <span class="stat-label">Menyebut Hilang</span>
                        <strong class="stat-value"><?= (int) $countHilang ?></strong>
                        <span class="stat-sub">Laporan alat hilang</span>
                    </div>
                    <div class="admin-stat-card is-success">
                        <span class="stat-label">Catatan Umum</span>
                        <strong class="stat-value"><?= (int) $countLainnya ?></strong>
                        <span class="stat-sub">Catatan / kondisi ruangan</span>
                    </div>
                </div>

                <form method="GET" action="kondisi_lab.php" class="admin-filter-bar">
                    <div class="filter-search-box">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input
                            type="text"
                            name="q"
                            value="<?= htmlspecialchars($searchQuery, ENT_QUOTES, "UTF-8") ?>"
                            placeholder="Cari nama lab, alat, pelapor, atau catatan..."
                        >
                    </div>

                    <select name="jenis" class="filter-select">
                        <option value="semua" <?= $filterJenis === "semua" ? "selected" : "" ?>>Semua Jenis</option>
                        <option value="rusak" <?= $filterJenis === "rusak" ? "selected" : "" ?>>Alat Rusak</option>
                        <option value="hilang" <?= $filterJenis === "hilang" ? "selected" : "" ?>>Alat Hilang</option>
                    </select>

                    <button type="submit" class="btn-filter-apply">Filter</button>
                    <?php if ($filterJenis !== "semua" || $searchQuery !== ""): ?>
                        <a href="kondisi_lab.php" class="btn-filter-reset">Reset</a>
                    <?php endif; ?>
                </form>

                <div class="admin-table-card">
                    <div class="table-responsive">
                        <table class="admin-reports-table">
                            <thead>
                                <tr>
                                    <th>No</th>
                                    <th>Laboratorium &amp; Waktu</th>
                                    <th>Pelapor</th>
                                    <th>Ringkasan &amp; Rincian Alat</th>
                                    <th>Utilitas</th>
                                    <th>Rincian</th>
                                    <th>Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($filteredReports)): ?>
                                    <tr>
                                        <td colspan="7" class="empty-table-cell">
                                            Belum ada laporan kondisi alat yang sesuai dengan filter saat ini.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php $no = 1; foreach ($filteredReports as $rep): ?>
                                        <?php
                                        $repId = (int) ($rep["id"] ?? 0);
                                        $labStr = (string) ($rep["nama_lab"] ?? "-");
                                        $tglStr = (string) ($rep["tanggal_penggunaan"] ?? "-");
                                        $wktStr = (string) ($rep["waktu_selesai"] ?? "-");
                                        $pelaporStr = (string) ($rep["nama_pelapor"] ?? "Civitas Akademika");
                                        $identitasStr = (string) ($rep["identitas_pelapor"] ?? "-");
                                        $detailText = (string) ($rep["deskripsi_kondisi"] ?? $rep["catatan"] ?? "-");
                                        $judulText = (string) ($rep["judul_laporan"] ?? "Laporan Kondisi Lab");
                                        $acState = (int) ($rep["ac_dimatikan"] ?? 0) === 1;
                                        $lpState = (int) ($rep["lampu_dimatikan"] ?? 0) === 1;
                                        $cpState = (int) ($rep["komputer_dimatikan"] ?? 0) === 1;
                                        $utilSummary = "AC: " . ($acState ? "Off" : "On")
                                            . " | Lampu: " . ($lpState ? "Off" : "On")
                                            . " | PC: " . ($cpState ? "Off" : "On");
                                        ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td>
                                                <div class="cell-strong"><?= htmlspecialchars($labStr, ENT_QUOTES, "UTF-8") ?></div>
                                                <div class="cell-muted">
                                                    <?= htmlspecialchars($tglStr, ENT_QUOTES, "UTF-8") ?> &bull;
                                                    <?= htmlspecialchars($wktStr, ENT_QUOTES, "UTF-8") ?>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="cell-strong"><?= htmlspecialchars($pelaporStr, ENT_QUOTES, "UTF-8") ?></div>
                                                <div class="cell-muted"><?= htmlspecialchars($identitasStr, ENT_QUOTES, "UTF-8") ?></div>
                                            </td>
                                            <td class="detail-col">
                                                <div class="report-title"><?= htmlspecialchars($judulText, ENT_QUOTES, "UTF-8") ?></div>
                                                <div class="report-desc"><?= htmlspecialchars($detailText, ENT_QUOTES, "UTF-8") ?></div>
                                            </td>
                                            <td>
                                                <div class="util-badges">
                                                    <span class="util-pill <?= $acState ? "is-off" : "is-on" ?>">AC: <?= $acState ? "Off" : "On" ?></span>
                                                    <span class="util-pill <?= $lpState ? "is-off" : "is-on" ?>">Lampu: <?= $lpState ? "Off" : "On" ?></span>
                                                    <span class="util-pill <?= $cpState ? "is-off" : "is-on" ?>">PC: <?= $cpState ? "Off" : "On" ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <button
                                                    type="button"
                                                    class="btn-lihat-detail"
                                                    data-judul="<?= htmlspecialchars($judulText, ENT_QUOTES, "UTF-8") ?>"
                                                    data-lab="<?= htmlspecialchars($labStr, ENT_QUOTES, "UTF-8") ?>"
                                                    data-waktu="<?= htmlspecialchars($tglStr . " • " . $wktStr, ENT_QUOTES, "UTF-8") ?>"
                                                    data-pelapor="<?= htmlspecialchars($pelaporStr . " (" . $identitasStr . ")", ENT_QUOTES, "UTF-8") ?>"
                                                    data-detail="<?= htmlspecialchars($detailText, ENT_QUOTES, "UTF-8") ?>"
                                                    data-utilitas="<?= htmlspecialchars($utilSummary, ENT_QUOTES, "UTF-8") ?>"
                                                    onclick="openDetailModal(this)"
                                                >
                                                    <i class="fa-regular fa-eye"></i>
                                                    <span>Lihat Detail</span>
                                                </button>
                                            </td>
                                            <td>
                                                <form method="POST" action="kondisi_lab.php" onsubmit="return confirm('Hapus laporan ini?');">
                                                    <input type="hidden" name="action" value="delete_report">
                                                    <input type="hidden" name="report_id" value="<?= $repId ?>">
                                                    <button type="submit" class="btn-delete-report" title="Hapus Laporan">
                                                        <i class="fa-regular fa-trash-can"></i>
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <div class="detail-modal-backdrop" id="detailModal" onclick="handleBackdropClick(event)">
        <div class="detail-modal-card">
            <div class="detail-modal-header">
                <h3>Detail Laporan Kondisi Lab</h3>
                <button type="button" class="btn-close-modal" onclick="closeDetailModal()" title="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="detail-modal-body">
                <div class="detail-row-item">
                    <span class="detail-row-label">Ringkasan Laporan</span>
                    <span class="detail-row-val" id="modalJudul">-</span>
                </div>
                <div class="detail-row-item">
                    <span class="detail-row-label">Laboratorium &amp; Waktu Selesai</span>
                    <span class="detail-row-val" id="modalLabWaktu">-</span>
                </div>
                <div class="detail-row-item">
                    <span class="detail-row-label">Pelapor</span>
                    <span class="detail-row-val" id="modalPelapor">-</span>
                </div>
                <div class="detail-row-item">
                    <span class="detail-row-label">Rincian Alat / Kejadian</span>
                    <span class="detail-row-val" id="modalDetail">-</span>
                </div>
                <div class="detail-row-item">
                    <span class="detail-row-label">Status Utilitas</span>
                    <span class="detail-row-val" id="modalUtilitas">-</span>
                </div>
            </div>
            <div class="detail-modal-footer">
                <button type="button" class="btn-modal-close" onclick="closeDetailModal()">Tutup</button>
            </div>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        function openDetailModal(btn) {
            const modal = document.getElementById("detailModal");
            if (!modal || !btn) return;

            document.getElementById("modalJudul").textContent = btn.getAttribute("data-judul") || "-";
            document.getElementById("modalLabWaktu").textContent =
                (btn.getAttribute("data-lab") || "-") + " — " + (btn.getAttribute("data-waktu") || "-");
            document.getElementById("modalPelapor").textContent = btn.getAttribute("data-pelapor") || "-";
            document.getElementById("modalDetail").textContent = btn.getAttribute("data-detail") || "-";
            document.getElementById("modalUtilitas").textContent = btn.getAttribute("data-utilitas") || "-";

            modal.classList.add("is-open");
        }

        function closeDetailModal() {
            const modal = document.getElementById("detailModal");
            if (modal) modal.classList.remove("is-open");
        }

        function handleBackdropClick(e) {
            if (e.target && e.target.id === "detailModal") {
                closeDetailModal();
            }
        }
    </script>
</body>
</html>