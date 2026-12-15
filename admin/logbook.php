<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

function logbookTableExists(mysqli $conn, string $table): bool
{
    $table = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$table}'");
    return $result && $result->num_rows > 0;
}

function logbookColsSet(mysqli $conn, string $table): array
{
    $cols = [];

    if (logbookTableExists($conn, $table)) {
        $result = $conn->query("SHOW COLUMNS FROM `{$table}`");

        while ($result && ($row = $result->fetch_assoc())) {
            $cols[strtolower($row["Field"])] = true;
        }
    }

    return $cols;
}

$entries = [];
$labOptions = [];
$uniqueUsers = [];
$labActivityCounts = [];

if (isset($conn) && $conn instanceof mysqli) {

    $leCols = logbookColsSet($conn, "logbook_entries");
    $uCols = logbookColsSet($conn, "users");
    $bCols = logbookColsSet($conn, "bookings");
    $lCols = logbookColsSet($conn, "labs");

    // Ambil daftar laboratorium untuk filter.
    if (!empty($lCols)) {
        $rLabs = $conn->query("SELECT * FROM labs ORDER BY id ASC");

        if ($rLabs) {
            while ($lr = $rLabs->fetch_assoc()) {
                $lname = (string)($lr["nama_lab"] ?? $lr["nama"] ?? "");

                if ($lname !== "" && !in_array($lname, $labOptions, true)) {
                    $labOptions[] = $lname;
                }
            }
        }
    }

    // =========================================
    // HANYA DATA LOGBOOK YANG DIISI USER
    // =========================================

    if (
        isset($leCols["id"]) &&
        isset($leCols["booking_id"]) &&
        isset($leCols["user_id"]) &&
        isset($leCols["uraian_kegiatan"])
    ) {

        $joinU = (
            isset($uCols["id"]) &&
            isset($uCols["nama"])
        )
            ? "LEFT JOIN users u ON le.user_id = u.id"
            : "";

        $joinB = (
            isset($bCols["id"]) &&
            isset($bCols["lab_id"])
        )
            ? "LEFT JOIN bookings b ON le.booking_id = b.id"
            : "";

        $joinL = (
            $joinB !== "" &&
            isset($lCols["id"]) &&
            isset($lCols["nama_lab"])
        )
            ? "LEFT JOIN labs l ON b.lab_id = l.id"
            : "";

        $namaExpr = ($joinU !== "")
            ? "COALESCE(u.nama, 'Civitas Akademika')"
            : "'Civitas Akademika'";

        $nimParts = [];

        if ($joinU !== "" && isset($uCols["nim"])) {
            $nimParts[] = "NULLIF(u.nim, '')";
        }

        if ($joinU !== "" && isset($uCols["nim_nip"])) {
            $nimParts[] = "NULLIF(u.nim_nip, '')";
        }

        $nimExpr = !empty($nimParts)
            ? "COALESCE(" . implode(", ", $nimParts) . ", '-')"
            : "'-'";

        $labExpr = ($joinL !== "")
            ? "COALESCE(l.nama_lab, 'Laboratorium')"
            : "'Laboratorium'";

        $hasilExpr = isset($leCols["hasil_kegiatan"])
            ? "le.hasil_kegiatan"
            : "''";

        $kendalaExpr = isset($leCols["kendala"])
            ? "le.kendala"
            : "''";

        $createdExpr = isset($leCols["created_at"])
            ? "le.created_at"
            : "NOW()";

        $sqlUserLogbook = "
            SELECT
                le.id,
                le.booking_id,
                le.user_id,
                le.uraian_kegiatan,
                {$hasilExpr} AS hasil_kegiatan,
                {$kendalaExpr} AS kendala,
                {$createdExpr} AS created_at,
                {$namaExpr} AS nama_pengguna,
                {$nimExpr} AS nim_nip,
                {$labExpr} AS nama_lab
            FROM logbook_entries le
            {$joinU}
            {$joinB}
            {$joinL}
            ORDER BY le.id DESC
        ";

        $resultUserLogbook = $conn->query($sqlUserLogbook);

        if ($resultUserLogbook) {
            while ($lr = $resultUserLogbook->fetch_assoc()) {

                $logId = (int)$lr["id"];

                $createdRaw = (string)(
                    $lr["created_at"] ?? date("Y-m-d H:i:s")
                );

                $timestamp = strtotime($createdRaw) ?: time();

                $nama = (string)(
                    $lr["nama_pengguna"] ?? "Civitas Akademika"
                );

                $nim = (string)($lr["nim_nip"] ?? "-");

                $lab = (string)(
                    $lr["nama_lab"] ?? "Laboratorium"
                );

                $kegiatan = (string)(
                    $lr["uraian_kegiatan"] ?? "-"
                );

                $entries[] = [
                    "id" => $logId,
                    "code" => "LBE-" . str_pad(
                        (string)$logId,
                        4,
                        "0",
                        STR_PAD_LEFT
                    ),
                    "tanggal" => date("d M Y", $timestamp),
                    "jam" => date("H:i", $timestamp),
                    "pengguna" => $nama,
                    "nim_nip" => $nim,
                    "lab" => $lab,
                    "kegiatan" => $kegiatan,
                    "hasil_kegiatan" => (string)(
                        $lr["hasil_kegiatan"] ?? ""
                    ),
                    "kendala" => (string)(
                        $lr["kendala"] ?? ""
                    ),
                    "booking_id" => (int)(
                        $lr["booking_id"] ?? 0
                    ),
                    "user_id" => (int)(
                        $lr["user_id"] ?? 0
                    ),
                    "is_admin" => false,
                    "status_label" => "User",
                    "jenis_entri" => "user_logbook",
                ];

                $uniqueUsers[strtolower($nama . "|" . $nim)] = true;

                if ($lab !== "-" && $lab !== "Laboratorium") {
                    $labActivityCounts[$lab] =
                        ($labActivityCounts[$lab] ?? 0) + 1;

                    if (!in_array($lab, $labOptions, true)) {
                        $labOptions[] = $lab;
                    }
                }
            }
        }
    }
}

// =========================================
// FILTER DAN PAGINATION
// =========================================

$searchQ = trim($_GET["q"] ?? "");
$labFilter = trim($_GET["lab"] ?? "");

$pageNum = max(1, (int)($_GET["page"] ?? 1));
$perPage = 10;

$filteredEntries = array_values(array_filter(
    $entries,
    function (array $item) use ($searchQ, $labFilter): bool {

        if (
            $labFilter !== "" &&
            strcasecmp((string)$item["lab"], $labFilter) !== 0
        ) {
            return false;
        }

        if ($searchQ !== "") {
            $haystack =
                ($item["code"] ?? "") . " " .
                ($item["pengguna"] ?? "") . " " .
                ($item["nim_nip"] ?? "") . " " .
                ($item["kegiatan"] ?? "") . " " .
                ($item["lab"] ?? "");

            if (stripos($haystack, $searchQ) === false) {
                return false;
            }
        }

        return true;
    }
));

// Urutkan berdasarkan tanggal terbaru.
usort($filteredEntries, function ($a, $b) {
    $dateA = strtotime(
        ($a["tanggal"] ?? "") . " " . ($a["jam"] ?? "")
    ) ?: 0;

    $dateB = strtotime(
        ($b["tanggal"] ?? "") . " " . ($b["jam"] ?? "")
    ) ?: 0;

    return $dateB <=> $dateA;
});

$totalFiltered = count($filteredEntries);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));

if ($pageNum > $totalPages) {
    $pageNum = $totalPages;
}

$offset = ($pageNum - 1) * $perPage;
$pagedEntries = array_slice($filteredEntries, $offset, $perPage);

// Statistik hanya dari logbook_entries.
$totalAktivitasStat = count($entries);

$topLabName = "-";
$topLabCount = 0;

if (!empty($labActivityCounts)) {
    arsort($labActivityCounts);
    $topLabName = (string)array_key_first($labActivityCounts);
    $topLabCount = (int)current($labActivityCounts);
} elseif (!empty($labOptions)) {
    $topLabName = $labOptions[0];
}

$penggunaAktifStat = count($uniqueUsers);

$active_menu = "logbook";

$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Persetujuan" => "persetujuan.php"];
$breadcrumb_current = "Logbook Admin";
$search_action = "logbook.php";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Logbook Aktivitas Lab - SIMLAB SAINTEK UIN SAIZU</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
</head>

<body>

<div class="app-layout">

    <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

        <main class="content-body">

            <div class="page-header-row">

                <div class="header-text">
                    <h2>Logbook Aktivitas Lab</h2>
                    <p>
                        Pantau laporan kegiatan laboratorium yang telah diisi oleh pengguna di lingkungan Fakultas Sains dan Teknologi UIN SAIZU.
                    </p>
                </div>

                <div class="top-actions-group">
                    <a href="logbook_ekspor.php" class="btn-secondary-action">
                        <i class="fa-solid fa-arrow-down"></i> Ekspor Laporan
                    </a>
                </div>

            </div>

            <!-- STATISTIK -->

            <div class="logbook-stats-grid">

                <div class="stat-card">
                    <div class="stat-card-top">
                        <div class="stat-icon-square icon-yellow">+</div>
                        <span class="stat-top-info">Laporan user</span>
                    </div>

                    <span class="stat-label">TOTAL LOGBOOK</span>

                    <h3 class="stat-value">
                        <?= number_format($totalAktivitasStat, 0, ",", ".") ?>
                    </h3>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <div class="stat-icon-square icon-orange">
                            <i class="fa-regular fa-square"></i>
                        </div>

                        <span class="stat-top-info">
                            <?= number_format($topLabCount, 0, ",", ".") ?> Laporan
                        </span>
                    </div>

                    <span class="stat-label">LAB PALING AKTIF</span>

                    <h3 class="stat-value">
                        <?= htmlspecialchars($topLabName, ENT_QUOTES, "UTF-8") ?>
                    </h3>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <div class="stat-icon-square icon-orange">
                            <i class="fa-regular fa-circle"></i>
                        </div>

                        <span class="stat-top-info">Pengisi logbook</span>
                    </div>

                    <span class="stat-label">PENGGUNA AKTIF</span>

                    <h3 class="stat-value">
                        <?= number_format($penggunaAktifStat, 0, ",", ".") ?>
                    </h3>
                </div>

                <div class="stat-card">
                    <div class="stat-card-top">
                        <div class="stat-icon-square icon-orange">
                            <i class="fa-regular fa-circle"></i>
                        </div>

                        <span class="stat-top-info">Senin &ndash; Sabtu</span>
                    </div>

                    <span class="stat-label">JAM OPERASIONAL</span>

                    <h3 class="stat-value">08:00 &ndash; 21:00</h3>
                </div>

            </div>

            <!-- DAFTAR LOGBOOK -->

            <div class="logbook-main-card">

                <form method="GET" action="logbook.php" class="logbook-card-header" id="logbookFilterForm">

                    <div class="header-left">
                        <h3>Daftar Riwayat Logbook User</h3>
                        <p>Menampilkan laporan kegiatan yang diisi langsung oleh pengguna.</p>
                    </div>

                    <div class="header-filters">

                        <div class="filter-search-input">
                            <i class="fa-solid fa-magnifying-glass"></i>

                            <input
                                type="text"
                                name="q"
                                value="<?= htmlspecialchars($searchQ, ENT_QUOTES, "UTF-8") ?>"
                                placeholder="Cari pengguna, NIM, atau kegiatan..."
                            >
                        </div>

                        <select name="lab" class="filter-select" onchange="this.form.submit()">

                            <option value="">Semua Lab</option>

                            <?php foreach ($labOptions as $lo): ?>
                                <option
                                    value="<?= htmlspecialchars($lo, ENT_QUOTES, "UTF-8") ?>"
                                    <?= strcasecmp($labFilter, $lo) === 0 ? "selected" : "" ?>
                                >
                                    <?= htmlspecialchars($lo, ENT_QUOTES, "UTF-8") ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                        <button type="submit" class="btn-logbook-apply">
                            Terapkan
                        </button>

                        <?php if ($searchQ !== "" || $labFilter !== ""): ?>
                            <a href="logbook.php" class="btn-logbook-reset">
                                Reset
                            </a>
                        <?php endif; ?>

                    </div>

                </form>

                <div class="table-responsive">

                    <table class="logbook-table">

                        <thead>
                            <tr>
                                <th>ID LOG</th>
                                <th>WAKTU &amp; TANGGAL</th>
                                <th>PENGGUNA</th>
                                <th>LABORATORIUM</th>
                                <th>KEGIATAN</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php if (!empty($pagedEntries)): ?>

                                <?php foreach ($pagedEntries as $ent): ?>

                                    <?php
                                    $detailHref = "logbook_detail.php?id=" .
                                        urlencode((string)$ent["code"]);
                                    ?>

                                    <tr>

                                        <td class="log-id">
                                            <?= htmlspecialchars((string)$ent["code"], ENT_QUOTES, "UTF-8") ?>
                                        </td>

                                        <td>
                                            <div class="time-cell">
                                                <span>
                                                    <i class="fa-regular fa-calendar"></i>
                                                    <?= htmlspecialchars((string)$ent["tanggal"], ENT_QUOTES, "UTF-8") ?>
                                                </span>

                                                <span>
                                                    <i class="fa-regular fa-clock"></i>
                                                    <?= htmlspecialchars((string)$ent["jam"], ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            </div>
                                        </td>

                                        <td>
                                            <div class="user-cell">
                                                <strong>
                                                    <?= htmlspecialchars((string)$ent["pengguna"], ENT_QUOTES, "UTF-8") ?>
                                                </strong>

                                                <span>
                                                    <?= htmlspecialchars((string)$ent["nim_nip"], ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            </div>
                                        </td>

                                        <td>
                                            <?php if ((string)$ent["lab"] !== "-"): ?>
                                                <span class="lab-pill-tag">
                                                    <?= htmlspecialchars((string)$ent["lab"], ENT_QUOTES, "UTF-8") ?>
                                                </span>
                                            <?php else: ?>
                                                <span class="empty-dash">-</span>
                                            <?php endif; ?>
                                        </td>

                                        <td class="activity-text">
                                            <?= htmlspecialchars((string)$ent["kegiatan"], ENT_QUOTES, "UTF-8") ?>
                                        </td>

                                        <td>
                                            <span class="badge-status status-user">
                                                <i class="fa-solid fa-check"></i> User
                                            </span>
                                        </td>

                                        <td>
                                            <a
                                                href="<?= htmlspecialchars($detailHref, ENT_QUOTES, "UTF-8") ?>"
                                                class="btn-detail-link"
                                            >
                                                Detail
                                            </a>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="7" style="text-align:center; padding:24px; color:var(--text-muted);">
                                        Belum ada laporan logbook yang sesuai dengan filter.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PAGINATION -->

                <div class="logbook-card-footer">

                    <?php
                    $fromEntry = $totalFiltered > 0
                        ? ($offset + 1)
                        : 0;

                    $toEntry = min(
                        $totalFiltered,
                        $offset + count($pagedEntries)
                    );

                    $baseQuery = http_build_query(
                        array_filter([
                            "q" => $searchQ,
                            "lab" => $labFilter,
                        ], fn($v) => $v !== "")
                    );

                    $sepQ = $baseQuery !== ""
                        ? $baseQuery . "&"
                        : "";
                    ?>

                    <span class="footer-entries-info">
                        Menampilkan <?= $fromEntry ?> &ndash; <?= $toEntry ?>
                        dari <?= number_format($totalFiltered, 0, ",", ".") ?> entri
                    </span>

                    <div class="pagination-buttons">

                        <?php if ($pageNum > 1): ?>
                            <a
                                href="logbook.php?<?= $sepQ ?>page=<?= $pageNum - 1 ?>"
                                class="page-btn nav-btn"
                                title="Sebelumnya"
                            >
                                &lsaquo;
                            </a>
                        <?php else: ?>
                            <span class="page-btn nav-btn" aria-disabled="true">
                                &lsaquo;
                            </span>
                        <?php endif; ?>

                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <a
                                href="logbook.php?<?= $sepQ ?>page=<?= $p ?>"
                                class="page-btn <?= $p === $pageNum ? "active" : "" ?>"
                            >
                                <?= $p ?>
                            </a>
                        <?php endfor; ?>

                        <?php if ($pageNum < $totalPages): ?>
                            <a
                                href="logbook.php?<?= $sepQ ?>page=<?= $pageNum + 1 ?>"
                                class="page-btn nav-btn"
                                title="Berikutnya"
                            >
                                &rsaquo;
                            </a>
                        <?php else: ?>
                            <span class="page-btn nav-btn" aria-disabled="true">
                                &rsaquo;
                            </span>
                        <?php endif; ?>

                    </div>

                </div>

            </div>

            <!-- INFORMASI BAWAH -->

            <div class="logbook-bottom-grid">

                <div class="info-card">

                    <div class="info-card-header">
                        <i class="fa-solid fa-asterisk icon-asterisk"></i>
                        <h4>Prinsip Integritas Data</h4>
                    </div>

                    <p class="info-card-desc">
                        &ldquo;Data logbook merupakan laporan kegiatan yang diisi langsung oleh pengguna setelah melaksanakan aktivitas laboratorium. Admin dapat memantau laporan tersebut sebagai dokumentasi dan bahan evaluasi penggunaan fasilitas laboratorium Fakultas Sains dan Teknologi UIN SAIZU.&rdquo;
                    </p>

                </div>

                <div class="info-card">

                    <div class="info-card-header">
                        <i class="fa-solid fa-circle-exclamation icon-alert"></i>
                        <h4>Pusat Bantuan Admin</h4>
                    </div>

                    <p class="info-card-desc">
                        Butuh bantuan teknis terkait data logbook? Anda dapat mengekspor rekap laporan logbook pengguna untuk kebutuhan dokumentasi dan pelaporan.
                    </p>

                    <div class="info-card-links">
                        <a href="logbook_ekspor.php" class="link-yellow">
                            Ekspor Laporan
                        </a>
                    </div>

                </div>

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
