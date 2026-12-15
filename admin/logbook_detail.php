<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

// =========================================
// FUNGSI PEMERIKSAAN TABEL DAN KOLOM
// =========================================

function ldTableExists(mysqli $conn, string $table): bool
{
    $table = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$table}'");

    return $result && $result->num_rows > 0;
}

function ldColsSet(mysqli $conn, string $table): array
{
    $cols = [];

    if (ldTableExists($conn, $table)) {
        $result = $conn->query("SHOW COLUMNS FROM `{$table}`");

        while ($result && ($row = $result->fetch_assoc())) {
            $cols[strtolower((string)$row["Field"])] = true;
        }
    }

    return $cols;
}

// =========================================
// AMBIL ID LOGBOOK
// =========================================

$reqCode = trim($_GET["id"] ?? ($_GET["kode"] ?? ""));

$logbookId = 0;

if (preg_match('/^LBE-0*(\d+)$/i', $reqCode, $matches)) {
    $logbookId = (int)$matches[1];
} elseif (ctype_digit($reqCode)) {
    $logbookId = (int)$reqCode;
}

$activity = null;
$errorMessage = "";

// =========================================
// AMBIL DATA HANYA DARI LOGBOOK_ENTRIES
// =========================================

if ($logbookId <= 0) {

    $errorMessage = "ID logbook tidak valid.";

} elseif (!isset($conn) || !($conn instanceof mysqli)) {

    $errorMessage = "Koneksi database tidak tersedia.";

} elseif (!ldTableExists($conn, "logbook_entries")) {

    $errorMessage = "Tabel logbook_entries tidak ditemukan.";

} else {

    $leCols = ldColsSet($conn, "logbook_entries");
    $uCols = ldColsSet($conn, "users");
    $bCols = ldColsSet($conn, "bookings");
    $lCols = ldColsSet($conn, "labs");

    $requiredCols = [
        "id",
        "booking_id",
        "user_id",
        "uraian_kegiatan"
    ];

    $missingCols = [];

    foreach ($requiredCols as $col) {
        if (!isset($leCols[$col])) {
            $missingCols[] = $col;
        }
    }

    if (!empty($missingCols)) {

        $errorMessage = "Struktur tabel logbook_entries belum lengkap.";

    } else {

        // Hubungkan user untuk mengambil identitas pengisi.
        $joinU = isset($uCols["id"])
            ? "LEFT JOIN users u ON le.user_id = u.id"
            : "";

        // Hubungkan booking hanya untuk mendapatkan nama lab.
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

        // Nama pengguna.
        $namaExpr = "'Civitas Akademika'";

        if ($joinU !== "") {
            if (isset($uCols["nama"])) {
                $namaExpr = "COALESCE(NULLIF(u.nama, ''), 'Civitas Akademika')";
            } elseif (isset($uCols["nama_lengkap"])) {
                $namaExpr = "COALESCE(NULLIF(u.nama_lengkap, ''), 'Civitas Akademika')";
            } elseif (isset($uCols["name"])) {
                $namaExpr = "COALESCE(NULLIF(u.name, ''), 'Civitas Akademika')";
            }
        }

        // NIM/NIP.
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

        // Role pengguna.
        $roleExpr = (
            $joinU !== "" &&
            isset($uCols["role"])
        )
            ? "COALESCE(NULLIF(u.role, ''), 'User')"
            : "'User'";

        // Nama laboratorium.
        $labExpr = ($joinL !== "")
            ? "COALESCE(l.nama_lab, '-')"
            : "'-'";

        // Hasil kegiatan.
        $hasilExpr = isset($leCols["hasil_kegiatan"])
            ? "le.hasil_kegiatan"
            : "''";

        // Kendala.
        $kendalaExpr = isset($leCols["kendala"])
            ? "le.kendala"
            : "''";

        // Waktu pengisian.
        $createdExpr = isset($leCols["created_at"])
            ? "le.created_at"
            : (
                isset($leCols["updated_at"])
                    ? "le.updated_at"
                    : "NOW()"
            );

        $sql = "
            SELECT
                le.id,
                le.booking_id,
                le.user_id,
                le.uraian_kegiatan,
                {$hasilExpr} AS hasil_kegiatan,
                {$kendalaExpr} AS kendala,
                {$createdExpr} AS waktu_pengisian,
                {$namaExpr} AS nama_pengguna,
                {$nimExpr} AS nim_nip,
                {$roleExpr} AS role_pengguna,
                {$labExpr} AS nama_lab
            FROM logbook_entries le
            {$joinU}
            {$joinB}
            {$joinL}
            WHERE le.id = ?
            LIMIT 1
        ";

        try {

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("i", $logbookId);
            $stmt->execute();

            $result = $stmt->get_result();
            $row = $result->fetch_assoc();

            $stmt->close();

            if ($row) {

                $timestamp = !empty($row["waktu_pengisian"])
                    ? strtotime((string)$row["waktu_pengisian"])
                    : false;

                $timestamp = $timestamp ?: time();

                $role = ucfirst(
                    strtolower((string)($row["role_pengguna"] ?? "User"))
                );

                $activity = [
                    "id" => (int)$row["id"],

                    "code" => "LBE-" . str_pad(
                        (string)$row["id"],
                        4,
                        "0",
                        STR_PAD_LEFT
                    ),

                    "status_label" => "Laporan User",

                    "pengguna" => (string)(
                        $row["nama_pengguna"] ?? "Civitas Akademika"
                    ),

                    "nim_role" => (string)(
                        $row["nim_nip"] ?? "-"
                    ) . " · " . $role,

                    "lab" => (string)(
                        $row["nama_lab"] ?? "-"
                    ),

                    "waktu" => date(
                        "d M Y · H.i",
                        $timestamp
                    ) . " WIB",

                    "uraian_kegiatan" => (string)(
                        $row["uraian_kegiatan"] ?? ""
                    ),

                    "hasil_kegiatan" => (string)(
                        $row["hasil_kegiatan"] ?? ""
                    ),

                    "kendala" => (string)(
                        $row["kendala"] ?? ""
                    ),

                    "booking_id" => (int)(
                        $row["booking_id"] ?? 0
                    ),

                    "user_id" => (int)(
                        $row["user_id"] ?? 0
                    ),
                ];

            } else {

                $errorMessage = "Laporan logbook dengan ID tersebut tidak ditemukan.";

            }

        } catch (mysqli_sql_exception $e) {

            $errorMessage = "Terjadi kesalahan saat mengambil data logbook.";

        }
    }
}

// =========================================
// PENGATURAN HALAMAN
// =========================================

$active_menu = "logbook";

$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Persetujuan" => "persetujuan.php", "Logbook" => "logbook.php"];
$breadcrumb_current = "Detail";
$search_action = "logbook_detail.php";
?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Detail Logbook - SIMLAB SAINTEK UIN SAIZU</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook-detail.css">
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

                    <h2>Detail Catatan Logbook</h2>

                    <p>
                        Detail laporan kegiatan laboratorium yang diisi oleh pengguna.
                    </p>

                </div>

                <div class="top-actions-group">

                    <a href="logbook.php" class="btn-back">
                        Kembali
                    </a>

                </div>

            </div>

            <?php if ($activity !== null): ?>

                <!-- CARD 1: IDENTITAS LAPORAN -->

                <div class="activity-summary-card">

                    <div class="card-top-tags">

                        <span class="id-tag-gray">
                            <?= htmlspecialchars($activity["code"], ENT_QUOTES, "UTF-8") ?>
                        </span>

                        <span class="status-tag-green">
                            <i class="fa-solid fa-check"></i>
                            <?= htmlspecialchars($activity["status_label"], ENT_QUOTES, "UTF-8") ?>
                        </span>

                    </div>

                    <div class="activity-info-grid">

                        <div class="info-col">

                            <span class="info-label">PENGGUNA</span>

                            <strong class="info-title">
                                <?= htmlspecialchars($activity["pengguna"], ENT_QUOTES, "UTF-8") ?>
                            </strong>

                            <span class="info-subtext">
                                <?= htmlspecialchars($activity["nim_role"], ENT_QUOTES, "UTF-8") ?>
                            </span>

                        </div>

                        <div class="info-col">

                            <span class="info-label">LABORATORIUM</span>

                            <strong class="info-title">
                                <?= htmlspecialchars($activity["lab"], ENT_QUOTES, "UTF-8") ?>
                            </strong>

                            <span class="info-subtext">
                                Laboratorium tempat kegiatan dilaksanakan
                            </span>

                        </div>

                        <div class="info-col">

                            <span class="info-label">WAKTU PENGISIAN</span>

                            <strong class="info-title">
                                <?= htmlspecialchars($activity["waktu"], ENT_QUOTES, "UTF-8") ?>
                            </strong>

                            <span class="info-subtext">
                                Waktu laporan disimpan oleh sistem
                            </span>

                        </div>

                    </div>

                    <div class="card-footer-info">
                        Laporan ini berasal dari pengisian logbook oleh pengguna SIMLAB SAINTEK.
                    </div>

                </div>

                <!-- CARD 2: ISI LAPORAN USER -->

                <div class="notes-section-card">

                    <div class="section-card-head">
                        <h3>Isi Laporan Kegiatan</h3>
                        <span class="count-badge-gray">Logbook User</span>
                    </div>

                    <!-- URAIAN KEGIATAN -->

                    <div class="note-item-box">

                        <div class="note-item-header">

                            <div class="author-info-group">

                                <div class="author-avatar">
                                    <i class="fa-solid fa-clipboard-list"></i>
                                </div>

                                <div class="author-text">
                                    <div class="author-name-row">
                                        <strong>Uraian Kegiatan</strong>
                                    </div>

                                    <span class="note-date">
                                        Kegiatan yang dilaporkan oleh pengguna
                                    </span>
                                </div>

                            </div>

                        </div>

                        <div class="note-item-body">

                            <?php if (trim($activity["uraian_kegiatan"]) !== ""): ?>

                                <p>
                                    <?= nl2br(htmlspecialchars(
                                        $activity["uraian_kegiatan"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    )) ?>
                                </p>

                            <?php else: ?>

                                <p class="empty-dash">Tidak ada uraian kegiatan.</p>

                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- HASIL KEGIATAN -->

                    <div class="note-item-box">

                        <div class="note-item-header">

                            <div class="author-info-group">

                                <div class="author-avatar">
                                    <i class="fa-solid fa-check-circle"></i>
                                </div>

                                <div class="author-text">
                                    <div class="author-name-row">
                                        <strong>Hasil Kegiatan</strong>
                                    </div>

                                    <span class="note-date">
                                        Hasil yang diperoleh dari kegiatan
                                    </span>
                                </div>

                            </div>

                        </div>

                        <div class="note-item-body">

                            <?php if (trim($activity["hasil_kegiatan"]) !== ""): ?>

                                <p>
                                    <?= nl2br(htmlspecialchars(
                                        $activity["hasil_kegiatan"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    )) ?>
                                </p>

                            <?php else: ?>

                                <p class="empty-dash">Tidak ada hasil kegiatan yang diisi.</p>

                            <?php endif; ?>

                        </div>

                    </div>

                    <!-- KENDALA -->

                    <div class="note-item-box">

                        <div class="note-item-header">

                            <div class="author-info-group">

                                <div class="author-avatar">
                                    <i class="fa-solid fa-triangle-exclamation"></i>
                                </div>

                                <div class="author-text">
                                    <div class="author-name-row">
                                        <strong>Kendala</strong>
                                    </div>

                                    <span class="note-date">
                                        Kendala yang dialami selama kegiatan
                                    </span>
                                </div>

                            </div>

                        </div>

                        <div class="note-item-body">

                            <?php if (trim($activity["kendala"]) !== ""): ?>

                                <p>
                                    <?= nl2br(htmlspecialchars(
                                        $activity["kendala"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    )) ?>
                                </p>

                            <?php else: ?>

                                <p class="empty-dash">Tidak ada kendala yang diisi.</p>

                            <?php endif; ?>

                        </div>

                    </div>

                    <p class="notes-footer-note">
                        Data di atas ditampilkan sesuai laporan yang dikirim oleh pengguna.
                    </p>

                </div>

                <!-- INFORMASI -->

                <div class="admin-notice-banner">

                    <strong>
                        <i class="fa-solid fa-circle-info"></i>
                        Informasi Logbook
                    </strong>

                    <p>
                        Detail ini menampilkan laporan asli dari pengguna.
                        Admin dapat melihat uraian kegiatan, hasil kegiatan,
                        dan kendala yang telah disampaikan.
                    </p>

                </div>

            <?php else: ?>

                <!-- JIKA DATA TIDAK DITEMUKAN -->

                <div class="activity-summary-card">

                    <div class="card-top-tags">
                        <span class="id-tag-gray">
                            <?= htmlspecialchars($reqCode, ENT_QUOTES, "UTF-8") ?>
                        </span>
                    </div>

                    <div style="text-align:center; padding:35px 20px;">

                        <i
                            class="fa-solid fa-circle-exclamation"
                            style="font-size:36px; color:#d97706; margin-bottom:15px;"
                        ></i>

                        <h3 style="margin-bottom:10px;">
                            Data Logbook Tidak Ditemukan
                        </h3>

                        <p style="color:var(--text-muted);">
                            <?= htmlspecialchars($errorMessage, ENT_QUOTES, "UTF-8") ?>
                        </p>

                        <a
                            href="logbook.php"
                            class="btn-back"
                            style="display:inline-block; margin-top:20px;"
                        >
                            Kembali ke Logbook
                        </a>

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

</body>
</html>
