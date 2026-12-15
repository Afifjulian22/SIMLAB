<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

/* =========================================
   FUNGSI PEMERIKSAAN TABEL DAN KOLOM
========================================= */

function eksportTableExists(mysqli $conn, string $table): bool
{
    $table = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '{$table}'");

    return $result && $result->num_rows > 0;
}

function eksportColsSet(mysqli $conn, string $table): array
{
    $cols = [];

    if (eksportTableExists($conn, $table)) {
        $result = $conn->query("SHOW COLUMNS FROM `{$table}`");

        while ($result && ($row = $result->fetch_assoc())) {
            $cols[strtolower($row["Field"])] = true;
        }
    }

    return $cols;
}

/* =========================================
   MENGAMBIL SELURUH DATA LOGBOOK USER
   SUMBER UTAMA: logbook_entries
========================================= */

function buildLogbookExportRows(mysqli $conn): array
{
    $rows = [];

    $leCols = eksportColsSet($conn, "logbook_entries");
    $uCols = eksportColsSet($conn, "users");
    $bCols = eksportColsSet($conn, "bookings");
    $lCols = eksportColsSet($conn, "labs");

    if (
        !isset($leCols["id"]) ||
        !isset($leCols["booking_id"]) ||
        !isset($leCols["user_id"]) ||
        !isset($leCols["uraian_kegiatan"])
    ) {
        return $rows;
    }

    /* JOIN USERS */

    $joinU = "";
    $namaExpr = "'Civitas Akademika'";
    $nimExpr = "'-'";

    if (isset($uCols["id"])) {
        $namaParts = [];

        foreach (["nama", "nama_lengkap", "name"] as $col) {
            if (isset($uCols[$col])) {
                $namaParts[] = "NULLIF(u.`{$col}`, '')";
            }
        }

        if (!empty($namaParts)) {
            $joinU = "LEFT JOIN users u ON le.user_id = u.id";
            $namaExpr = "COALESCE(" . implode(", ", $namaParts) . ", 'Civitas Akademika')";
        }

        $nimParts = [];

        foreach (["nim", "nim_nip", "identity_number"] as $col) {
            if (isset($uCols[$col])) {
                $nimParts[] = "NULLIF(u.`{$col}`, '')";
            }
        }

        if (!empty($nimParts) && $joinU !== "") {
            $nimExpr = "COALESCE(" . implode(", ", $nimParts) . ", '-')";
        }
    }

    /* JOIN BOOKINGS DAN LABS */

    $joinB = "";
    $joinL = "";
    $labExpr = "'-'";

    if (
        isset($bCols["id"]) &&
        isset($bCols["lab_id"]) &&
        isset($lCols["id"]) &&
        isset($lCols["nama_lab"])
    ) {
        $joinB = "LEFT JOIN bookings b ON le.booking_id = b.id";
        $joinL = "LEFT JOIN labs l ON b.lab_id = l.id";
        $labExpr = "COALESCE(l.nama_lab, '-')";
    }

    /* KOLOM TAMBAHAN */

    $hasilExpr = isset($leCols["hasil_kegiatan"])
        ? "COALESCE(le.hasil_kegiatan, '-')"
        : "'-'";

    $kendalaExpr = isset($leCols["kendala"])
        ? "COALESCE(le.kendala, '-')"
        : "'-'";

    $createdExpr = isset($leCols["created_at"])
        ? "le.created_at"
        : (isset($leCols["updated_at"]) ? "le.updated_at" : "NOW()");

    /* QUERY SELURUH LOGBOOK */

    $sql = "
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

    $result = $conn->query($sql);

    if (!$result) {
        return $rows;
    }

    while ($r = $result->fetch_assoc()) {
        $id = (int) ($r["id"] ?? 0);

        $createdRaw = (string) ($r["created_at"] ?? "");
        $timestamp = strtotime($createdRaw);

        $rows[] = [
            "kode" => "LBE-" . str_pad((string) $id, 4, "0", STR_PAD_LEFT),
            "tanggal" => $timestamp ? date("d-m-Y", $timestamp) : "-",
            "jam" => $timestamp ? date("H:i", $timestamp) : "-",
            "pengguna" => (string) ($r["nama_pengguna"] ?? "-"),
            "nim_nip" => (string) ($r["nim_nip"] ?? "-"),
            "lab" => (string) ($r["nama_lab"] ?? "-"),
            "uraian" => (string) ($r["uraian_kegiatan"] ?? "-"),
            "hasil" => (string) ($r["hasil_kegiatan"] ?? "-"),
            "kendala" => (string) ($r["kendala"] ?? "-"),
        ];
    }

    return $rows;
}

/* =========================================
   AMBIL NAMA ADMIN
========================================= */

if (isset($conn) && $conn instanceof mysqli && $adminId > 0) {
    $uCols = eksportColsSet($conn, "users");

    if (isset($uCols["id"])) {
        $stA = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");

        if ($stA) {
            $stA->bind_param("i", $adminId);
            $stA->execute();

            $rA = $stA->get_result()->fetch_assoc();

            $stA->close();

            if ($rA) {
                $adminName = (string) (
                    $rA["nama"] ??
                    $rA["nama_lengkap"] ??
                    $rA["name"] ??
                    $adminName
                );
            }
        }
    }
}

/* =========================================
   PROSES DOWNLOAD
========================================= */

$dlType = strtolower(trim($_GET["download"] ?? ""));
$dlFormat = strtolower(trim($_GET["format"] ?? ""));

if (
    isset($conn) &&
    $conn instanceof mysqli &&
    $dlType === "all" &&
    in_array($dlFormat, ["excel", "pdf"], true)
) {
    $reportRows = buildLogbookExportRows($conn);

    $filenameDate = date("Ymd_His");

    /* =====================================
       EKSPOR EXCEL / CSV
    ===================================== */

    if ($dlFormat === "excel") {
        $filename = "Laporan_Seluruh_Logbook_" . $filenameDate . ".csv";

        header("Content-Type: text/csv; charset=UTF-8");
        header("Content-Disposition: attachment; filename=\"{$filename}\"");
        header("Pragma: no-cache");
        header("Expires: 0");

        $out = fopen("php://output", "w");

        // BOM agar karakter Indonesia terbaca baik di Excel.
        fwrite($out, "\xEF\xBB\xBF");

        fputcsv($out, [
            "Kode Logbook",
            "Tanggal",
            "Jam",
            "Nama Pengguna",
            "NIM/NIP",
            "Laboratorium",
            "Uraian Kegiatan",
            "Hasil Kegiatan",
            "Kendala"
        ], ";");

        foreach ($reportRows as $row) {
            fputcsv($out, [
                $row["kode"],
                $row["tanggal"],
                $row["jam"],
                $row["pengguna"],
                $row["nim_nip"],
                $row["lab"],
                $row["uraian"],
                $row["hasil"],
                $row["kendala"]
            ], ";");
        }

        fclose($out);
        exit;
    }

    /* =====================================
       EKSPOR PDF MELALUI CETAK BROWSER
    ===================================== */

    if ($dlFormat === "pdf") {
        $filename = "Laporan_Seluruh_Logbook_" . $filenameDate;

        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">

            <title><?= htmlspecialchars($filename, ENT_QUOTES, "UTF-8") ?></title>

            <style>
                @page {
                    size: A4 landscape;
                    margin: 12mm;
                }

                * {
                    box-sizing: border-box;
                }

                body {
                    font-family: Arial, sans-serif;
                    color: #1f2937;
                    margin: 24px;
                    font-size: 11px;
                }

                .print-actions {
                    display: flex;
                    gap: 10px;
                    margin-bottom: 20px;
                }

                .print-actions button,
                .print-actions a {
                    padding: 9px 15px;
                    border: none;
                    border-radius: 6px;
                    background: #e5e7eb;
                    color: #111827;
                    text-decoration: none;
                    cursor: pointer;
                    font-size: 12px;
                }

                .print-actions .print-button {
                    background: #e5a900;
                    color: #111827;
                }

                .report-header {
                    text-align: center;
                    margin-bottom: 20px;
                    border-bottom: 2px solid #e5a900;
                    padding-bottom: 15px;
                }

                .report-header h1 {
                    font-size: 19px;
                    margin: 0 0 6px;
                }

                .report-header h2 {
                    font-size: 13px;
                    margin: 0 0 7px;
                    font-weight: normal;
                }

                .report-meta {
                    color: #6b7280;
                    font-size: 10px;
                }

                .summary {
                    margin: 15px 0;
                    font-size: 11px;
                }

                table {
                    width: 100%;
                    border-collapse: collapse;
                    table-layout: fixed;
                }

                th,
                td {
                    border: 1px solid #d1d5db;
                    padding: 7px;
                    text-align: left;
                    vertical-align: top;
                    overflow-wrap: anywhere;
                }

                th {
                    background: #f3f4f6;
                    font-size: 9px;
                    text-transform: uppercase;
                }

                td {
                    font-size: 9px;
                    line-height: 1.4;
                }

                .col-kode { width: 8%; }
                .col-tanggal { width: 10%; }
                .col-pengguna { width: 13%; }
                .col-nim { width: 9%; }
                .col-lab { width: 12%; }
                .col-uraian { width: 17%; }
                .col-hasil { width: 15%; }
                .col-kendala { width: 16%; }

                .empty-row {
                    text-align: center;
                    padding: 20px;
                }

                .report-footer {
                    margin-top: 20px;
                    text-align: right;
                    font-size: 10px;
                    color: #6b7280;
                }

                @media print {
                    body {
                        margin: 0;
                    }

                    .print-actions {
                        display: none;
                    }

                    thead {
                        display: table-header-group;
                    }

                    tr {
                        page-break-inside: avoid;
                    }
                }
            </style>
        </head>

        <body>

            <div class="print-actions">
                <button class="print-button" onclick="window.print()">
                    Cetak / Simpan sebagai PDF
                </button>

                <a href="logbook_ekspor.php">
                    Kembali
                </a>
            </div>

            <div class="report-header">
                <h1>SIMLAB SAINTEK UIN SAIZU</h1>
                <h2>LAPORAN SELURUH AKTIVITAS LOGBOOK LABORATORIUM</h2>

                <div class="report-meta">
                    Dicetak oleh:
                    <?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?>
                    &bull;
                    <?= date("d-m-Y H:i") ?> WIB
                </div>
            </div>

            <div class="summary">
                <strong>Total laporan:</strong>
                <?= number_format(count($reportRows), 0, ",", ".") ?> entri
            </div>

            <table>
                <thead>
                    <tr>
                        <th class="col-kode">Kode Logbook</th>
                        <th class="col-tanggal">Tanggal &amp; Jam</th>
                        <th class="col-pengguna">Nama Pengguna</th>
                        <th class="col-nim">NIM/NIP</th>
                        <th class="col-lab">Laboratorium</th>
                        <th class="col-uraian">Uraian Kegiatan</th>
                        <th class="col-hasil">Hasil Kegiatan</th>
                        <th class="col-kendala">Kendala</th>
                    </tr>
                </thead>

                <tbody>
                    <?php if (!empty($reportRows)): ?>

                        <?php foreach ($reportRows as $row): ?>
                            <tr>
                                <td><?= htmlspecialchars($row["kode"], ENT_QUOTES, "UTF-8") ?></td>

                                <td>
                                    <?= htmlspecialchars($row["tanggal"], ENT_QUOTES, "UTF-8") ?>
                                    <br>
                                    <?= htmlspecialchars($row["jam"], ENT_QUOTES, "UTF-8") ?>
                                </td>

                                <td><?= htmlspecialchars($row["pengguna"], ENT_QUOTES, "UTF-8") ?></td>

                                <td><?= htmlspecialchars($row["nim_nip"], ENT_QUOTES, "UTF-8") ?></td>

                                <td><?= htmlspecialchars($row["lab"], ENT_QUOTES, "UTF-8") ?></td>

                                <td><?= nl2br(htmlspecialchars($row["uraian"], ENT_QUOTES, "UTF-8")) ?></td>

                                <td><?= nl2br(htmlspecialchars($row["hasil"], ENT_QUOTES, "UTF-8")) ?></td>

                                <td><?= nl2br(htmlspecialchars($row["kendala"], ENT_QUOTES, "UTF-8")) ?></td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="empty-row">
                                Belum ada data logbook yang dapat diekspor.
                            </td>
                        </tr>

                    <?php endif; ?>
                </tbody>
            </table>

            <div class="report-footer">
                SIMLAB SAINTEK UIN SAIZU &bull; Dokumen laporan logbook
            </div>

            <script>
                window.addEventListener("load", function () {
                    setTimeout(function () {
                        window.print();
                    }, 300);
                });
            </script>

        </body>
        </html>
        <?php

        exit;
    }
}

/* =========================================
   DATA UNTUK HALAMAN EKSPOR
========================================= */

$totalEntriExport = 0;

if (isset($conn) && $conn instanceof mysqli) {
    $totalEntriExport = count(buildLogbookExportRows($conn));
}

$active_menu = "logbook";

$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Persetujuan" => "persetujuan.php", "Logbook" => "logbook.php"];
$breadcrumb_current = "Ekspor Laporan";
$search_action = "logbook_ekspor.php";
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Ekspor Laporan - SIMLAB SAINTEK UIN SAIZU</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook-ekspor.css">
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
                    <h2>Ekspor Laporan</h2>
                    <p>
                        Unduh seluruh laporan kegiatan laboratorium yang telah diisi oleh pengguna.
                    </p>
                </div>

                <a href="logbook.php" class="btn-cancel-top">
                    Batal
                </a>

            </div>

            <!-- KARTU EKSPOR -->

            <div class="export-cards-grid">

                <!-- EXCEL -->

                <div class="export-card">

                    <div class="card-avatar-badge badge-blue">
                        <i class="fa-solid fa-file-excel"></i>
                    </div>

                    <h3 class="export-title">
                        Laporan Logbook Excel
                    </h3>

                    <p class="export-desc">
                        Unduh seluruh data logbook pengguna dalam format CSV yang dapat dibuka menggunakan Microsoft Excel.
                    </p>

                    <ul class="export-feature-list">
                        <li><span class="bullet-dot"></span> Seluruh data logbook pengguna</li>
                        <li><span class="bullet-dot"></span> Identitas pengguna dan laboratorium</li>
                        <li><span class="bullet-dot"></span> Uraian, hasil, dan kendala kegiatan</li>
                    </ul>

                    <a
                        href="logbook_ekspor.php?download=all&amp;format=excel"
                        class="btn-export-outline"
                        style="display:block; text-align:center; text-decoration:none;"
                    >
                        <i class="fa-solid fa-download"></i>
                        Unduh Excel
                    </a>

                </div>

                <!-- PDF -->

                <div class="export-card">

                    <div class="card-avatar-badge badge-yellow">
                        <i class="fa-solid fa-file-pdf"></i>
                    </div>

                    <h3 class="export-title">
                        Laporan Logbook PDF
                    </h3>

                    <p class="export-desc">
                        Cetak atau simpan seluruh data logbook sebagai dokumen PDF untuk kebutuhan arsip dan dokumentasi.
                    </p>

                    <ul class="export-feature-list">
                        <li><span class="bullet-dot"></span> Seluruh data logbook pengguna</li>
                        <li><span class="bullet-dot"></span> Tampilan laporan siap cetak</li>
                        <li><span class="bullet-dot"></span> Format halaman A4 landscape</li>
                    </ul>

                    <a
                        href="logbook_ekspor.php?download=all&amp;format=pdf"
                        class="btn-export-yellow"
                        style="display:block; text-align:center; text-decoration:none;"
                        target="_blank"
                    >
                        <i class="fa-solid fa-download"></i>
                        Unduh PDF
                    </a>

                </div>

            </div>

            <!-- INFORMASI EKSPOR -->

            <div class="export-info-banner">

                <strong>
                    <i class="fa-solid fa-circle-check"></i>
                    Data laporan diambil langsung dari sistem SIMLAB SAINTEK.
                </strong>

                <p>
                    Terdapat
                    <?= number_format($totalEntriExport, 0, ",", ".") ?>
                    entri logbook yang siap diekspor.
                    Seluruh laporan pengguna akan disertakan tanpa filter periode atau laboratorium.
                </p>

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
