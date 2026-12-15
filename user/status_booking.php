<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";


$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$userRole = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$isAdmin = ($userRole === "admin");

$flashMessage = "";
$flashType = "success";

// Halaman status booking hanya untuk pengguna yang sudah login.
if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login untuk melihat status peminjaman.";
    header("Location: ../login.php");
    exit;
}

// Token keamanan untuk proses pembatalan booking.
if (empty($_SESSION["csrf_status_booking"])) {
    $_SESSION["csrf_status_booking"] = bin2hex(random_bytes(32));
}

// Proses pembatalan booking.
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $csrfToken = (string) ($_POST["csrf_token"] ?? "");

    if (
        empty($csrfToken) ||
        !hash_equals($_SESSION["csrf_status_booking"], $csrfToken)
    ) {
        $flashMessage = "Permintaan tidak valid. Silakan muat ulang halaman.";
        $flashType = "error";

    } elseif (
        ($_POST["action"] ?? "") === "cancel_booking" &&
        isset($conn) &&
        $conn instanceof mysqli
    ) {
        $bookingId = (int) ($_POST["booking_id"] ?? 0);

        if ($bookingId <= 0) {
            $flashMessage = "ID peminjaman tidak valid.";
            $flashType = "error";

        } else {
            $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");

            if ($checkBookings && $checkBookings->num_rows > 0) {

                // Admin dapat membatalkan booking mana pun.
                // Pengguna biasa hanya dapat membatalkan booking miliknya.
                if ($isAdmin) {
                    $sqlUpdate = "
                        UPDATE bookings
                        SET status = 'dibatalkan'
                        WHERE id = ?
                        AND LOWER(status) IN ('pending', 'menunggu')
                    ";

                    $stmtUpd = $conn->prepare($sqlUpdate);

                    if ($stmtUpd) {
                        $stmtUpd->bind_param("i", $bookingId);
                    }

                } else {
                    $sqlUpdate = "
                        UPDATE bookings
                        SET status = 'dibatalkan'
                        WHERE id = ?
                        AND user_id = ?
                        AND LOWER(status) IN ('pending', 'menunggu')
                    ";

                    $stmtUpd = $conn->prepare($sqlUpdate);

                    if ($stmtUpd) {
                        $stmtUpd->bind_param("ii", $bookingId, $userId);
                    }
                }

                if (isset($stmtUpd) && $stmtUpd) {
                    if ($stmtUpd->execute()) {
                        if ($stmtUpd->affected_rows > 0) {
                            $flashMessage = "Permohonan peminjaman berhasil dibatalkan.";
                            $flashType = "success";
                        } else {
                            $flashMessage = "Booking tidak ditemukan, bukan milik Anda, atau statusnya tidak dapat dibatalkan.";
                            $flashType = "error";
                        }
                    } else {
                        $flashMessage = "Gagal membatalkan permohonan.";
                        $flashType = "error";
                    }

                    $stmtUpd->close();
                } else {
                    $flashMessage = "Terjadi kesalahan saat memproses pembatalan.";
                    $flashType = "error";
                }
            }
        }
    }
}

$bookings = [];
$hasDbBookings = false;

// Mengambil data booking dari database.
if (isset($conn) && $conn instanceof mysqli) {

    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");

    if ($checkBookings && $checkBookings->num_rows > 0) {

        $colsRes = $conn->query("SHOW COLUMNS FROM bookings");
        $cols = [];

        if ($colsRes) {
            while ($c = $colsRes->fetch_assoc()) {
                $cols[] = strtolower((string) $c["Field"]);
            }
        }

        $hasUserCol = in_array("user_id", $cols, true);
        $hasLabCol = in_array("lab_id", $cols, true);
        $hasKetCol = in_array("keterangan", $cols, true);
        $hasAlasanCol = in_array("alasan_penolakan", $cols, true);

        // Jangan pernah menampilkan seluruh data jika kolom user_id tidak tersedia.
        if ($hasUserCol) {

            $selectKet = $hasKetCol
                ? "b.keterangan"
                : "'' AS keterangan";

            $selectAlasan = $hasAlasanCol
                ? "b.alasan_penolakan"
                : "'' AS alasan_penolakan";

            $joinLab = $hasLabCol
                ? "LEFT JOIN labs l ON b.lab_id = l.id"
                : "";

            $selectLab = $hasLabCol
                ? "COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab,
                   COALESCE(l.lokasi, 'Gedung Saintek') AS lokasi"
                : "'Laboratorium Saintek' AS nama_lab,
                   'Gedung Saintek' AS lokasi";

            $sql = "
                SELECT
                    b.id,
                    COALESCE(b.keperluan, 'Peminjaman Lab') AS keperluan,
                    {$selectKet},
                    {$selectAlasan},
                    b.tanggal_booking,
                    b.jam_mulai,
                    b.jam_selesai,
                    COALESCE(b.status, 'pending') AS status,
                    {$selectLab},
                    COALESCE(u.nama, 'Civitas Akademika') AS pemohon_nama,
                    COALESCE(u.prodi, 'INFORMATIKA') AS pemohon_prodi
                FROM bookings b
                {$joinLab}
                LEFT JOIN users u ON b.user_id = u.id
            ";

            if ($isAdmin) {
                // Admin dapat melihat seluruh booking.
                $sql .= "
                    ORDER BY b.tanggal_booking DESC, b.jam_mulai DESC
                ";

                $res = $conn->query($sql);

                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $bookings[] = $r;
                        $hasDbBookings = true;
                    }
                }

            } else {
                // Pengguna hanya melihat booking miliknya.
                $sql .= "
                    WHERE b.user_id = ?
                    ORDER BY b.tanggal_booking DESC, b.jam_mulai DESC
                ";

                $stmt = $conn->prepare($sql);

                if ($stmt) {
                    $stmt->bind_param("i", $userId);
                    $stmt->execute();

                    $res = $stmt->get_result();

                    while ($r = $res->fetch_assoc()) {
                        $bookings[] = $r;
                        $hasDbBookings = true;
                    }

                    $stmt->close();
                }
            }
        }
    }
}

// Jika belum ada data, tampilkan tabel kosong.
// Jangan menggunakan data contoh sebagai data booking sungguhan.
if (!$hasDbBookings) {
    $bookings = [];
}


// Hitung statistik status
$stats = [
    "total"    => count($bookings),
    "approved" => 0,
    "pending"  => 0,
    "rejected" => 0,
];

foreach ($bookings as $b) {
    $st = strtolower(trim((string) ($b["status"] ?? "pending")));
    if (in_array($st, ["disetujui", "approved", "selesai"], true)) {
        $stats["approved"]++;
    } elseif (in_array($st, ["ditolak", "rejected", "dibatalkan", "cancelled"], true)) {
        $stats["rejected"]++;
    } else {
        $stats["pending"]++;
    }
}

// Ekspor CSV jika diminta
if (isset($_GET["export"]) && $_GET["export"] === "csv") {
    header("Content-Type: text/csv; charset=utf-8");
    header("Content-Disposition: attachment; filename=status_peminjaman_simlab_" . date("Ymd") . ".csv");
    $out = fopen("php://output", "w");
    fputcsv($out, ["Kegiatan", "Laboratorium", "Lokasi", "Tanggal", "Jam Mulai", "Jam Selesai", "Pemohon", "Prodi", "Status"]);
    foreach ($bookings as $b) {
        fputcsv($out, [
            (string) ($b["keperluan"] ?? ""),
            (string) ($b["nama_lab"] ?? ""),
            (string) ($b["lokasi"] ?? ""),
            (string) ($b["tanggal_booking"] ?? ""),
            substr((string) ($b["jam_mulai"] ?? "00:00:00"), 0, 5),
            substr((string) ($b["jam_selesai"] ?? "00:00:00"), 0, 5),
            (string) ($b["pemohon_nama"] ?? ""),
            strtoupper((string) ($b["pemohon_prodi"] ?? "")),
            strtoupper((string) ($b["status"] ?? "pending")),
        ]);
    }
    fclose($out);
    exit;
}

function getInitials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    if (!$parts || count($parts) === 0 || $parts[0] === "") {
        return "CU";
    }
    if (count($parts) === 1) {
        return strtoupper(substr($parts[0], 0, 2));
    }
    return strtoupper(substr($parts[0], 0, 1) . substr($parts[count($parts) - 1], 0, 1));
}

function formatIndoDate(string $ymd): string
{
    $ts = strtotime($ymd);
    if (!$ts) {
        return $ymd;
    }
    $bln = [
        1 => "Jan", 2 => "Feb", 3 => "Mar", 4 => "Apr",
        5 => "Mei", 6 => "Jun", 7 => "Jul", 8 => "Agu",
        9 => "Sep", 10 => "Okt", 11 => "Nov", 12 => "Des",
    ];
    return (int) date("d", $ts) . " " . ($bln[(int) date("n", $ts)] ?? date("M", $ts)) . " " . date("Y", $ts);
}

$active_menu = "status_booking";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Status Booking";
$search_action = "status_booking.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Peminjaman - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/status-booking.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        /* Perbesar subjudul header & tombol aksi atas */
        .content-body .status-header-row .header-title-box p,
        .content-body .status-header-row .top-actions-group a {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar label kartu statistik */
        .content-body .status-stats-grid .stat-label {
            font-size: 14px !important;
            line-height: 1.4 !important;
        }

        /* Perbesar tab filter, input cari tabel, & header tabel */
        .content-body .table-filter-bar .tab-btn,
        .content-body .table-filter-bar .table-search-box input,
        .content-body .status-table thead th {
            font-size: 14px !important;
            line-height: 1.45 !important;
        }

        /* Perbesar teks kecil di dalam baris tabel & tombol detail */
        .content-body .status-table .activity-title {
            font-size: 15.5px !important;
            line-height: 1.4 !important;
        }

        .content-body .status-table .lab-subname,
        .content-body .status-table .date-text,
        .content-body .status-table .time-text,
        .content-body .status-table .user-cell-info span,
        .content-body .status-table .btn-detail-status {
            font-size: 13.5px !important;
            line-height: 1.45 !important;
        }

        .content-body .status-table .user-cell-info strong {
            font-size: 14.5px !important;
            line-height: 1.35 !important;
        }

        .content-body .status-table .status-badge {
            font-size: 12.5px !important;
            letter-spacing: 0.4px;
        }

        /* Perbesar informasi paginasi & tombol halaman */
        .content-body .table-pagination .pagination-info,
        .content-body .table-pagination .btn-page {
            font-size: 13.5px !important;
        }

        /* Perbesar teks pada kartu informasi & bantuan di bagian bawah */
        .content-body .bottom-info-grid .info-card h4 {
            font-size: 16px !important;
        }

        .content-body .bottom-info-grid .info-card-text,
        .content-body .bottom-info-grid .link-contact-admin {
            font-size: 14px !important;
            line-height: 1.55 !important;
        }
    </style>
</head>
<body>

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMessage !== ""): ?>
                    <div class="status-flash <?= $flashType === "error" ? "is-error" : "is-success" ?>">
                        <?= htmlspecialchars($flashMessage, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="status-header-row">
                    <div class="header-title-box">
                        <h2>Status Peminjaman</h2>
                        <p>Pantau riwayat dan status permohonan peminjaman laboratorium Anda di lingkungan Fakultas Sains dan Teknologi UIN SAIZU.</p>
                    </div>
                    <div class="top-actions-group">
                        <a href="status_booking.php?export=csv" class="btn-export-report">
                            <i class="fa-solid fa-arrow-down"></i> Ekspor Laporan
                        </a>
                        <a href="booking_step1.php" class="btn-create-booking">
                            <i class="fa-solid fa-plus"></i> Buat Booking Baru
                        </a>
                    </div>
                </div>

                <div class="status-stats-grid">
                    <div class="stat-box">
                        <div class="stat-icon icon-yellow-bg">
                            <i class="fa-solid fa-plus"></i>
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Total Request</span>
                            <h3 class="stat-number"><?= (int) $stats["total"] ?></h3>
                        </div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-icon icon-green-bg">
                            <i class="fa-solid fa-check"></i>
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Disetujui</span>
                            <h3 class="stat-number"><?= (int) $stats["approved"] ?></h3>
                        </div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-icon icon-orange-bg">
                            <i class="fa-regular fa-circle"></i>
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Menunggu</span>
                            <h3 class="stat-number"><?= (int) $stats["pending"] ?></h3>
                        </div>
                    </div>

                    <div class="stat-box">
                        <div class="stat-icon icon-red-bg">
                            !
                        </div>
                        <div class="stat-info-group">
                            <span class="stat-label">Ditolak</span>
                            <h3 class="stat-number"><?= (int) $stats["rejected"] ?></h3>
                        </div>
                    </div>
                </div>

                <div class="table-card-panel">
                    <div class="table-filter-bar">
                        <div class="filter-tabs" id="statusFilterTabs">
                            <button type="button" class="tab-btn active" data-filter="semua">Semua</button>
                            <button type="button" class="tab-btn" data-filter="disetujui">Disetujui</button>
                            <button type="button" class="tab-btn" data-filter="pending">Pending</button>
                            <button type="button" class="tab-btn" data-filter="ditolak">Ditolak</button>
                        </div>

                        <div class="filter-controls-right">
                            <div class="table-search-box">
                                <i class="fa-solid fa-magnifying-glass"></i>
                                <input type="text" id="tableSearchInput" placeholder="Cari kegiatan atau lab...">
                            </div>
                            <button type="button" class="btn-filter-icon" id="btnToggleSort" data-sort="newest" title="Urutkan Tanggal (Terbaru / Terlama)">
                                <i class="fa-solid fa-sliders"></i>
                            </button>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="status-table" id="statusBookingTable">
                            <thead>
                                <tr>
                                    <th>Laboratorium &amp; Kegiatan</th>
                                    <th>Waktu Pelaksanaan</th>
                                    <th>Pemohon</th>
                                    <th>Status</th>
                                    <th class="text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody id="statusTableBody">
                                <?php foreach ($bookings as $row): ?>
                                    <?php
                                        $rawStatus = strtolower(trim((string) ($row["status"] ?? "pending")));
                                        if (in_array($rawStatus, ["disetujui", "approved", "selesai"], true)) {
                                            $catStatus = "disetujui";
                                            $badgeClass = "badge-approved";
                                            $badgeIcon = '<i class="fa-solid fa-check"></i>';
                                            $badgeLabel = "DISETUJUI";
                                        } elseif (in_array($rawStatus, ["ditolak", "rejected", "dibatalkan", "cancelled"], true)) {
                                            $catStatus = "ditolak";
                                            $badgeClass = "badge-rejected";
                                            $badgeIcon = '<i class="fa-solid fa-xmark"></i>';
                                            $badgeLabel = strtoupper($rawStatus === "dibatalkan" ? "DIBATALKAN" : "DITOLAK");
                                        } else {
                                            $catStatus = "pending";
                                            $badgeClass = "badge-pending";
                                            $badgeIcon = '<i class="fa-regular fa-circle"></i>';
                                            $badgeLabel = "PENDING";
                                        }

                                        $tglRaw = (string) ($row["tanggal_booking"] ?? "");
                                        $jamM = substr((string) ($row["jam_mulai"] ?? "00:00:00"), 0, 5);
                                        $jamS = substr((string) ($row["jam_selesai"] ?? "00:00:00"), 0, 5);
                                        $pemohonNama = (string) ($row["pemohon_nama"] ?? "Civitas Akademika");
                                        $pemohonProdi = strtoupper((string) ($row["pemohon_prodi"] ?? "INFORMATIKA"));
                                        $initials = getInitials($pemohonNama);
                                        $searchBlob = strtolower(
                                            (string) ($row["keperluan"] ?? "") . " " .
                                            (string) ($row["nama_lab"] ?? "") . " " .
                                            $pemohonNama . " " .
                                            $pemohonProdi
                                        );
                                    ?>
                                    <tr
                                        class="booking-row"
                                        data-status="<?= htmlspecialchars($catStatus, ENT_QUOTES, "UTF-8") ?>"
                                        data-date="<?= htmlspecialchars($tglRaw, ENT_QUOTES, "UTF-8") ?>"
                                        data-search="<?= htmlspecialchars($searchBlob, ENT_QUOTES, "UTF-8") ?>"
                                        data-id="<?= (int) ($row["id"] ?? 0) ?>"
                                        data-kegiatan="<?= htmlspecialchars((string) ($row["keperluan"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-lab="<?= htmlspecialchars((string) ($row["nama_lab"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-lokasi="<?= htmlspecialchars((string) ($row["lokasi"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-waktu="<?= htmlspecialchars(formatIndoDate($tglRaw) . " • " . $jamM . " - " . $jamS . " WIB", ENT_QUOTES, "UTF-8") ?>"
                                        data-pemohon="<?= htmlspecialchars($pemohonNama . " (" . $pemohonProdi . ")", ENT_QUOTES, "UTF-8") ?>"
                                        data-status-label="<?= htmlspecialchars($badgeLabel, ENT_QUOTES, "UTF-8") ?>"
                                        data-keterangan="<?= htmlspecialchars((string) ($row["keterangan"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                        data-alasan="<?= htmlspecialchars((string) ($row["alasan_penolakan"] ?? ""), ENT_QUOTES, "UTF-8") ?>"
                                    >
                                        <td>
                                            <strong class="activity-title"><?= htmlspecialchars((string) ($row["keperluan"] ?? "Peminjaman Lab"), ENT_QUOTES, "UTF-8") ?></strong>
                                            <span class="lab-subname"><i class="fa-solid fa-diamond"></i> <?= htmlspecialchars((string) ($row["nama_lab"] ?? "Laboratorium Saintek"), ENT_QUOTES, "UTF-8") ?></span>
                                        </td>
                                        <td>
                                            <div class="date-text"><i class="fa-regular fa-square"></i> <?= htmlspecialchars(formatIndoDate($tglRaw), ENT_QUOTES, "UTF-8") ?></div>
                                            <div class="time-text"><i class="fa-regular fa-clock"></i> <?= htmlspecialchars($jamM . " - " . $jamS, ENT_QUOTES, "UTF-8") ?></div>
                                        </td>
                                        <td>
                                            <div class="user-cell">
                                                <div class="user-avatar-initial"><?= htmlspecialchars($initials, ENT_QUOTES, "UTF-8") ?></div>
                                                <div class="user-cell-info">
                                                    <strong><?= htmlspecialchars($pemohonNama, ENT_QUOTES, "UTF-8") ?></strong>
                                                    <span><?= htmlspecialchars($pemohonProdi, ENT_QUOTES, "UTF-8") ?></span>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge <?= $badgeClass ?>"><?= $badgeIcon ?> <?= htmlspecialchars($badgeLabel, ENT_QUOTES, "UTF-8") ?></span>
                                        </td>
                                        <td class="text-right">
                                            <a href="detail_status.php?id=<?= (int) ($row["id"] ?? 0) ?>" class="btn-detail-status">
                                                Detail Status
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="table-pagination">
                        <span class="pagination-info" id="paginationInfo">Menampilkan data peminjaman</span>
                        <div class="pagination-buttons">
                            <button type="button" class="btn-page" id="btnPrevPage">Sebelumnya</button>
                            <button type="button" class="btn-page" id="btnNextPage">Berikutnya</button>
                        </div>
                    </div>
                </div>

                <div class="bottom-info-grid">
                    <div class="info-card card-warning-yellow">
                        <div class="info-card-header">
                            <span class="icon-warning-symbol">!</span>
                            <h4>Informasi Penting</h4>
                        </div>
                        <p class="info-card-text">
                            Setiap permintaan peminjaman akan diproses maksimal 2×24 jam kerja oleh Admin Lab. Pastikan dokumen pendukung telah diunggah dengan benar pada saat pengajuan.
                        </p>
                    </div>

                    <div class="info-card card-help-grey">
                        <div class="info-card-header">
                            <i class="fa-regular fa-circle icon-circle-symbol"></i>
                            <h4>Butuh Bantuan Cepat?</h4>
                        </div>
                        <p class="info-card-text">
                            Jika status peminjaman Anda belum berubah melebihi batas waktu yang ditentukan, silakan hubungi pusat layanan SAINTEK atau kirim email ke simlab@uinsaizu.ac.id.
                        </p>
                        <a href="mailto:simlab@uinsaizu.ac.id" class="link-contact-admin">
                            Hubungi Admin &rsaquo;
                        </a>
                    </div>
                </div>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <!-- MODAL DETAIL & AKSI BOOKING -->
    <div class="booking-modal-backdrop" id="bookingDetailModal" aria-hidden="true">
        <div class="booking-modal-box">
            <div class="booking-modal-head">
                <h4 id="modalKegiatanTitle">Detail Peminjaman</h4>
                <button type="button" class="booking-modal-close" id="btnCloseModal" aria-label="Tutup">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="booking-modal-body">
                <div class="modal-detail-row"><span>Laboratorium</span><strong id="modalLabName">-</strong></div>
                <div class="modal-detail-row"><span>Lokasi</span><strong id="modalLabLokasi">-</strong></div>
                <div class="modal-detail-row"><span>Waktu</span><strong id="modalWaktu">-</strong></div>
                <div class="modal-detail-row"><span>Pemohon</span><strong id="modalPemohon">-</strong></div>
                <div class="modal-detail-row"><span>Status</span><strong id="modalStatus">-</strong></div>
                <div class="modal-detail-block">
                    <span>Keterangan</span>
                    <p id="modalKeterangan">-</p>
                </div>
                <div class="modal-detail-block is-rejection" id="modalRejectionWrap" style="display:none;">
                    <span>Catatan / Alasan Penolakan</span>
                    <p id="modalAlasan">-</p>
                </div>
            </div>
            <div class="booking-modal-foot">
                <form method="POST" action="status_booking.php" id="cancelBookingForm" style="display:none;">
                    <input type="hidden" name="action" value="cancel_booking">
                    <input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION["csrf_status_booking"], ENT_QUOTES, "UTF-8") ?>"
>
                    <input type="hidden" name="booking_id" id="cancelBookingId" value="">
                    <button type="submit" class="btn-cancel-booking" onclick="return confirm('Yakin ingin membatalkan permohonan peminjaman ini?');">
                        Batalkan Permohonan
                    </button>
                </form>
                <button type="button" class="btn-close-detail" id="btnDismissModal">Tutup</button>
            </div>
        </div>
    </div>

    <script>
        (function () {
            const rows = Array.from(document.querySelectorAll("#statusTableBody .booking-row"));
            const tabs = Array.from(document.querySelectorAll("#statusFilterTabs .tab-btn"));
            const searchInput = document.getElementById("tableSearchInput");
            const sortBtn = document.getElementById("btnToggleSort");
            const paginationInfo = document.getElementById("paginationInfo");
            const btnPrev = document.getElementById("btnPrevPage");
            const btnNext = document.getElementById("btnNextPage");

            const modal = document.getElementById("bookingDetailModal");
            const btnCloseModal = document.getElementById("btnCloseModal");
            const btnDismissModal = document.getElementById("btnDismissModal");
            const cancelForm = document.getElementById("cancelBookingForm");
            const cancelBookingId = document.getElementById("cancelBookingId");

            let activeStatus = "semua";
            let searchQuery = "";
            let sortNewest = true;
            let currentPage = 1;
            const pageSize = 5;

            function getFilteredRows() {
                const filtered = rows.filter((r) => {
                    const st = (r.getAttribute("data-status") || "").toLowerCase();
                    const blob = (r.getAttribute("data-search") || "").toLowerCase();
                    const matchStatus = (activeStatus === "semua") || (st === activeStatus);
                    const matchQuery = (searchQuery === "") || blob.includes(searchQuery);
                    return matchStatus && matchQuery;
                });

                filtered.sort((a, b) => {
                    const da = a.getAttribute("data-date") || "";
                    const db = b.getAttribute("data-date") || "";
                    return sortNewest ? db.localeCompare(da) : da.localeCompare(db);
                });

                return filtered;
            }

            function renderTable() {
                const filtered = getFilteredRows();
                const totalFiltered = filtered.length;
                const totalPages = Math.max(1, Math.ceil(totalFiltered / pageSize));
                if (currentPage > totalPages) currentPage = totalPages;

                const startIdx = (currentPage - 1) * pageSize;
                const endIdx = startIdx + pageSize;

                const tbody = document.getElementById("statusTableBody");
                rows.forEach((r) => {
                    r.style.display = "none";
                });

                filtered.forEach((r, idx) => {
                    tbody.appendChild(r);
                    if (idx >= startIdx && idx < endIdx) {
                        r.style.display = "";
                    }
                });

                if (totalFiltered === 0) {
                    paginationInfo.textContent = "Menampilkan 0 permintaan";
                } else {
                    paginationInfo.textContent = `Menampilkan ${Math.min(endIdx, totalFiltered)} dari ${totalFiltered} permintaan`;
                }

                btnPrev.disabled = currentPage <= 1;
                btnNext.disabled = currentPage >= totalPages;
            }

            tabs.forEach((btn) => {
                btn.addEventListener("click", function () {
                    tabs.forEach((t) => t.classList.remove("active"));
                    btn.classList.add("active");
                    activeStatus = (btn.getAttribute("data-filter") || "semua").toLowerCase();
                    currentPage = 1;
                    renderTable();
                });
            });

            if (searchInput) {
                searchInput.addEventListener("input", function () {
                    searchQuery = searchInput.value.trim().toLowerCase();
                    currentPage = 1;
                    renderTable();
                });
            }

            if (sortBtn) {
                sortBtn.addEventListener("click", function () {
                    sortNewest = !sortNewest;
                    sortBtn.setAttribute("data-sort", sortNewest ? "newest" : "oldest");
                    currentPage = 1;
                    renderTable();
                });
            }

            if (btnPrev) {
                btnPrev.addEventListener("click", function () {
                    if (currentPage > 1) {
                        currentPage--;
                        renderTable();
                    }
                });
            }

            if (btnNext) {
                btnNext.addEventListener("click", function () {
                    const totalPages = Math.max(1, Math.ceil(getFilteredRows().length / pageSize));
                    if (currentPage < totalPages) {
                        currentPage++;
                        renderTable();
                    }
                });
            }

            function closeModal() {
                if (modal) {
                    modal.classList.remove("show");
                    modal.setAttribute("aria-hidden", "true");
                }
            }

            if (btnCloseModal) btnCloseModal.addEventListener("click", closeModal);
            if (btnDismissModal) btnDismissModal.addEventListener("click", closeModal);
            if (modal) {
                modal.addEventListener("click", function (e) {
                    if (e.target === modal) closeModal();
                });
            }
            if (cancelForm && cancelBookingId) {
                cancelForm.addEventListener("submit", function () {
                    if (!cancelBookingId.value) return false;
                });
            }

            renderTable();
        })();
    </script>
    <script src="../assets/js/main.js"></script>
</body>
</html>