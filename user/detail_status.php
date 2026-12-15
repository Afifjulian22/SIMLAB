<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$userRole = strtolower(trim((string) ($_SESSION["role"] ?? "")));
$isAdmin = ($userRole === "admin");
$bookingId = (int) ($_GET["id"] ?? 0);

$flashMessage = "";
$flashType = "success";

// Halaman detail hanya untuk pengguna yang sudah login.
if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login untuk melihat detail booking.";
    header("Location: ../login.php");
    exit;
}

if ($bookingId <= 0) {
    $_SESSION["booking_error"] = "ID booking tidak valid.";
    header("Location: status_booking.php");
    exit;
}

// Token CSRF.
if (empty($_SESSION["csrf_detail_booking"])) {
    $_SESSION["csrf_detail_booking"] = bin2hex(random_bytes(32));
}

$booking = null;
$isFromDb = false;

// Periksa keberadaan tabel booking.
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

        $hasUser = in_array("user_id", $cols, true);
        $hasKode = in_array("kode_booking", $cols, true);
        $hasLab = in_array("lab_id", $cols, true);
        $hasPeserta = in_array("jumlah_peserta", $cols, true);
        $hasKet = in_array("keterangan", $cols, true);

        // Booking wajib memiliki user_id agar kepemilikan dapat diperiksa.
        if ($hasUser) {
            $selKode = $hasKode
                ? "COALESCE(b.kode_booking, CONCAT('BKG-', b.id)) AS kode_booking"
                : "CONCAT('BKG-', b.id) AS kode_booking";

            $selPeserta = $hasPeserta
                ? "COALESCE(b.jumlah_peserta, 1) AS jumlah_peserta"
                : "1 AS jumlah_peserta";

            $selKet = $hasKet
                ? "COALESCE(b.keterangan, '') AS keterangan"
                : "'' AS keterangan";

            $selLabId = $hasLab
                ? "b.lab_id"
                : "NULL AS lab_id";

            $joinLab = $hasLab
                ? "LEFT JOIN labs l ON b.lab_id = l.id"
                : "";

            $selLab = $hasLab
                ? "COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab,
                   COALESCE(l.lokasi, 'Gedung Saintek') AS lokasi"
                : "'Laboratorium Saintek' AS nama_lab,
                   'Gedung Saintek' AS lokasi";

            $sql = "
                SELECT
                    b.id,
                    {$selKode},
                    COALESCE(b.keperluan, 'Peminjaman Lab') AS keperluan,
                    b.tanggal_booking,
                    b.jam_mulai,
                    b.jam_selesai,
                    {$selPeserta},
                    {$selKet},
                    COALESCE(b.status, 'pending') AS status,
                    {$selLabId},
                    {$selLab},
                    COALESCE(u.nama, 'Civitas Akademika') AS pemohon_nama
                FROM bookings b
                {$joinLab}
                LEFT JOIN users u ON b.user_id = u.id
                WHERE b.id = ?
            ";

            if ($isAdmin) {
                $sql .= " LIMIT 1";
                $stmt = $conn->prepare($sql);

                if ($stmt) {
                    $stmt->bind_param("i", $bookingId);
                }
            } else {
                $sql .= " AND b.user_id = ? LIMIT 1";
                $stmt = $conn->prepare($sql);

                if ($stmt) {
                    $stmt->bind_param("ii", $bookingId, $userId);
                }
            }

            if (isset($stmt) && $stmt) {
                if ($stmt->execute()) {
                    $resRow = $stmt->get_result()->fetch_assoc();

                    if ($resRow) {
                        $booking = $resRow;
                        $isFromDb = true;
                    }
                }

                $stmt->close();
            }
        }
    }
}

// Jangan tampilkan data contoh atau booking milik pengguna lain.
if (!$booking || !$isFromDb) {
    http_response_code(404);
    $_SESSION["booking_error"] = "Data booking tidak ditemukan atau Anda tidak memiliki akses.";
    header("Location: status_booking.php");
    exit;
}

// Proses aksi pada halaman detail.
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $act = trim((string) ($_POST["action"] ?? ""));
    $csrfToken = (string) ($_POST["csrf_token"] ?? "");

    if (
        $csrfToken === "" ||
        !hash_equals($_SESSION["csrf_detail_booking"], $csrfToken)
    ) {
        $flashMessage = "Permintaan tidak valid. Silakan muat ulang halaman.";
        $flashType = "error";
    } elseif ($act === "cancel_booking") {
        $curStatus = strtolower(trim((string) $booking["status"]));

        if (in_array($curStatus, ["pending", "menunggu"], true)) {
            if ($isAdmin) {
                $sqlCancel = "
                    UPDATE bookings
                    SET status = 'dibatalkan'
                    WHERE id = ?
                    AND LOWER(status) IN ('pending', 'menunggu')
                ";

                $stmtC = $conn->prepare($sqlCancel);

                if ($stmtC) {
                    $stmtC->bind_param("i", $bookingId);
                }
            } else {
                $sqlCancel = "
                    UPDATE bookings
                    SET status = 'dibatalkan'
                    WHERE id = ?
                    AND user_id = ?
                    AND LOWER(status) IN ('pending', 'menunggu')
                ";

                $stmtC = $conn->prepare($sqlCancel);

                if ($stmtC) {
                    $stmtC->bind_param("ii", $bookingId, $userId);
                }
            }

            if (isset($stmtC) && $stmtC) {
                if ($stmtC->execute() && $stmtC->affected_rows > 0) {
                    $booking["status"] = "dibatalkan";
                    $flashMessage = "Permohonan peminjaman berhasil dibatalkan.";
                    $flashType = "success";
                } else {
                    $flashMessage = "Booking tidak dapat dibatalkan atau statusnya sudah berubah.";
                    $flashType = "error";
                }

                $stmtC->close();
            } else {
                $flashMessage = "Terjadi kesalahan saat memproses pembatalan.";
                $flashType = "error";
            }
        } else {
            $flashMessage = "Booking yang sudah diproses tidak dapat dibatalkan.";
            $flashType = "error";
        }
    } elseif ($act === "request_reschedule") {
        $curStatus = strtolower(trim((string) $booking["status"]));

        if (in_array($curStatus, ["pending", "menunggu", "disetujui", "approved"], true)) {
            $_SESSION["booking_draft"] = [
                "user_id"         => $userId,
                "nama"            => $_SESSION["nama"] ?? ($booking["pemohon_nama"] ?? ""),
                "identity_number" => $_SESSION["identity_number"] ?? "",
                "email"           => $_SESSION["email"] ?? "",
                "role"            => $userRole,
                "no_hp"           => $_SESSION["no_hp"] ?? "",
                "prodi"           => $_SESSION["prodi"] ?? "",
                "kelas"           => $_SESSION["kelas"] ?? "",
                "lab_id"          => (int) ($booking["lab_id"] ?? 1),
                "tanggal_booking" => (string) ($booking["tanggal_booking"] ?? date("Y-m-d")),
                "jam_mulai"       => substr((string) ($booking["jam_mulai"] ?? "08:00:00"), 0, 5),
                "jam_selesai"     => substr((string) ($booking["jam_selesai"] ?? "10:00:00"), 0, 5),
                "keperluan"       => (string) ($booking["keperluan"] ?? ""),
            ];

            header("Location: booking_step1.php");
            exit;
        } else {
            $flashMessage = "Pengajuan ubah jadwal tidak tersedia untuk status ini.";
            $flashType = "error";
        }
    }
}

$ketRaw = (string) ($booking["keterangan"] ?? "");
$dosenParsed = (string) ($booking["dosen_pembimbing"] ?? "");

if ($dosenParsed === "" && preg_match('/Dosen:\s*([^|]+)/i', $ketRaw, $mDosen)) {
    $dosenParsed = trim($mDosen[1]);
}

if ($dosenParsed === "") {
    $dosenParsed = "-";
}

$statusDocParsed = (string) ($booking["status_dokumen"] ?? "");

if ($statusDocParsed === "") {
    $stNow = strtolower(trim((string) ($booking["status"] ?? "pending")));

    $statusDocParsed = in_array($stNow, ["disetujui", "approved"], true)
        ? "Proposal terverifikasi"
        : "Menunggu verifikasi";
}


function formatTanggalDetail(string $ymd): string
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

$stLower = strtolower(trim((string) ($booking["status"] ?? "pending")));
$isApproved = in_array($stLower, ["disetujui", "approved", "selesai"], true);
$isRejected = in_array($stLower, ["ditolak", "rejected", "dibatalkan", "cancelled"], true);
$canCancel  = in_array($stLower, ["pending", "menunggu"], true);
$canResched = in_array($stLower, ["pending", "menunggu", "disetujui", "approved"], true);

$jamM = substr((string) ($booking["jam_mulai"] ?? "08:00:00"), 0, 5);
$jamS = substr((string) ($booking["jam_selesai"] ?? "12:00:00"), 0, 5);
$kodeTampil = (string) ($booking["kode_booking"] ?? ("BKG-" . (int) ($booking["id"] ?? 1)));

$steps = [
    ["label" => "Pengajuan dikirim", "done" => true],
    ["label" => "Diverifikasi Admin", "done" => !$isRejected],
    ["label" => "Menunggu Koordinator", "done" => $isApproved],
    ["label" => "E-ticket terbit", "done" => $isApproved],
];

$active_menu = "status_booking";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Status Booking" => "status_booking.php"];
$breadcrumb_current = $kodeTampil;
$search_action = "detail_status.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Status <?= htmlspecialchars($kodeTampil, ENT_QUOTES, "UTF-8") ?> - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/detail-status.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        /* Perbesar subjudul kode booking, pill status, & tombol header */
        .content-body .detail-top-header .detail-title-group p,
        .content-body .detail-top-header .detail-status-pill,
        .content-body .detail-top-header .detail-header-actions button,
        .content-body .detail-top-header .detail-header-actions a {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar subjudul & label langkah pada riwayat persetujuan */
        .content-body .timeline-panel .timeline-subtitle,
        .content-body .timeline-panel .approval-label {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar label & nilai pada detail kegiatan */
        .content-body .detail-info-card .detail-kv-list dt,
        .content-body .detail-info-card .detail-kv-list dd {
            font-size: 14.5px !important;
            line-height: 1.55 !important;
        }

        /* Perbesar tombol aksi, tautan kembali, & informasi penting */
        .content-body .action-card .action-btn-stack button,
        .content-body .action-card .back-to-status-link,
        .content-body .notice-card p,
        .content-body .notice-card .notice-link {
            font-size: 14px !important;
            line-height: 1.55 !important;
        }

        .content-body .notice-card h4 {
            font-size: 16px !important;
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
                    <div class="detail-flash <?= $flashType === "error" ? "is-error" : "is-success" ?>">
                        <?= htmlspecialchars($flashMessage, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="detail-top-header">
                    <div class="detail-title-group">
                        <div class="detail-code-row">
                            <h2><?= htmlspecialchars($kodeTampil, ENT_QUOTES, "UTF-8") ?></h2>
                            <span class="detail-status-pill <?= $isApproved ? "is-approved" : ($isRejected ? "is-rejected" : "is-pending") ?>">
                                <?= strtoupper(htmlspecialchars((string) ($booking["status"] ?? "pending"), ENT_QUOTES, "UTF-8")) ?>
                            </span>
                        </div>
                        <p><?= htmlspecialchars((string) ($booking["keperluan"] ?? ""), ENT_QUOTES, "UTF-8") ?> | <?= htmlspecialchars((string) ($booking["nama_lab"] ?? ""), ENT_QUOTES, "UTF-8") ?></p>
                    </div>

                    <div class="detail-header-actions">
                        <button type="button" class="btn-export-pdf" onclick="window.print();">
                            Ekspor PDF
                        </button>
                        <?php if (in_array($userRole, ["mahasiswa", "dosen"], true)): ?>
    <a href="booking_step1.php" class="btn-booking-baru">
        Booking Baru
    </a>
<?php endif; ?>
                    </div>
                </div>

                <!-- RIWAYAT PERSETUJUAN TIMELINE -->
                <section class="timeline-panel">
                    <h3>Riwayat Persetujuan</h3>
                    <p class="timeline-subtitle">Setiap tahap tercatat otomatis beserta waktu dan pelakunya.</p>

                    <div class="approval-stepper">
                        <?php foreach ($steps as $idx => $st): ?>
                            <div class="approval-step <?= $st["done"] ? "is-done" : "is-pending" ?>">
                                <?php if ($idx > 0): ?>
                                    <div class="approval-connector <?= $st["done"] ? "is-done" : "" ?>"></div>
                                <?php endif; ?>
                                <div class="approval-node">
                                    <?php if ($st["done"]): ?>
                                        <i class="fa-solid fa-check"></i>
                                    <?php endif; ?>
                                </div>
                                <span class="approval-label"><?= htmlspecialchars($st["label"], ENT_QUOTES, "UTF-8") ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <!-- DETAIL KEGIATAN & AKSI PEMINJAMAN -->
                <div class="detail-main-grid">
                    <section class="detail-info-card">
                        <h3>Detail Kegiatan</h3>

                        <dl class="detail-kv-list">
                            <div class="detail-kv-row">
                                <dt>Nama Kegiatan</dt>
                                <dd><?= htmlspecialchars((string) ($booking["keperluan"] ?? "-"), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Laboratorium</dt>
                                <dd><?= htmlspecialchars((string) ($booking["nama_lab"] ?? "-"), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Ruangan</dt>
                                <dd><?= htmlspecialchars((string) ($booking["lokasi"] ?? "Gedung Saintek"), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Tanggal</dt>
                                <dd><?= htmlspecialchars(formatTanggalDetail((string) ($booking["tanggal_booking"] ?? "")), ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Waktu</dt>
                                <dd><?= htmlspecialchars($jamM . " - " . $jamS . " WIB", ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Jumlah Peserta</dt>
                                <dd><?= (int) ($booking["jumlah_peserta"] ?? 1) ?> mahasiswa</dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Dosen Pembimbing</dt>
                                <dd><?= htmlspecialchars($dosenParsed, ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                            <div class="detail-kv-row">
                                <dt>Status Dokumen</dt>
                                <dd><?= htmlspecialchars($statusDocParsed, ENT_QUOTES, "UTF-8") ?></dd>
                            </div>
                        </dl>
                    </section>

                    <div class="detail-right-column">
                        <section class="action-card">
                            <h3>Aksi Peminjaman</h3>

                            <form method="POST" action="detail_status.php?id=<?= (int) ($booking["id"] ?? $bookingId) ?>" class="action-btn-stack">
                                <input
    type="hidden"
    name="csrf_token"
    value="<?= htmlspecialchars($_SESSION["csrf_detail_booking"], ENT_QUOTES, "UTF-8") ?>"
>
                                <button
                                    type="submit"
                                    name="action"
                                    value="cancel_booking"
                                    class="btn-action-outline"
                                    <?= $canCancel ? 'onclick="return confirm(\'Batalkan permohonan peminjaman ini?\');"' : "disabled" ?>
                                >
                                    Batalkan Peminjaman
                                </button>

                                <button
                                    type="submit"
                                    name="action"
                                    value="request_reschedule"
                                    class="btn-action-outline"
                                    <?= $canResched ? "" : "disabled" ?>
                                >
                                    Ajukan Ubah Jadwal
                                </button>

                                <button
                                    type="button"
                                    class="btn-action-soft-yellow"
                                    onclick="window.print();"
                                >
                                    Unduh Bukti Pengajuan
                                </button>
                            </form>

                            <a href="status_booking.php" class="back-to-status-link">
                                &lsaquo; Kembali ke Status Booking
                            </a>
                        </section>

                        <section class="notice-card">
                            <h4>Informasi Penting</h4>
                            <p>
                                Peminjaman diproses maksimal 1 &times; 24 jam kerja oleh Admin Lab. Pantau menu Status Booking untuk update terbaru.
                            </p>
                            <a href="mailto:simlab@uinsaizu.ac.id" class="notice-link">Hubungi Admin &rsaquo;</a>
                        </section>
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