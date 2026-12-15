<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

$labId = max(1, (int) ($_GET["id"] ?? 1));
$lab = null;
$schedules = [];

if (isset($conn) && $conn instanceof mysqli) {
    $checkLabs = $conn->query("SHOW TABLES LIKE 'labs'");
    if ($checkLabs && $checkLabs->num_rows > 0) {
        $stmt = $conn->prepare("SELECT id, kode_lab, nama_lab, lokasi, kapasitas, deskripsi, fasilitas, foto, status FROM labs WHERE id = ? LIMIT 1");
        if ($stmt) {
            $stmt->bind_param("i", $labId);
            $stmt->execute();
            $lab = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }

    $checkBookings = $conn->query("SHOW TABLES LIKE 'bookings'");
    if ($checkBookings && $checkBookings->num_rows > 0 && $lab) {
        $stmtSch = $conn->prepare("
            SELECT b.tanggal_booking, b.jam_mulai, b.jam_selesai, b.keperluan, b.status, u.nama AS peminjam
            FROM bookings b
            LEFT JOIN users u ON b.user_id = u.id
            WHERE b.lab_id = ?
              AND b.status IN ('disetujui', 'pending', 'selesai')
            ORDER BY b.tanggal_booking DESC, b.jam_mulai ASC
            LIMIT 6
        ");
        if ($stmtSch) {
            $stmtSch->bind_param("i", $labId);
            $stmtSch->execute();
            $resSch = $stmtSch->get_result();
            while ($rowS = $resSch->fetch_assoc()) {
                $schedules[] = $rowS;
            }
            $stmtSch->close();
        }
    }
}

if (!$lab) {
    $lab = [
        "id" => $labId,
        "kode_lab" => "LAB-01",
        "nama_lab" => "Laboratorium Komputer & Informatika",
        "lokasi" => "Gedung Saintek Lt. 2",
        "kapasitas" => 40,
        "deskripsi" => "Laboratorium ini dirancang untuk mendukung kegiatan praktikum pemrograman, basis data, dan pengembangan sistem informasi Fakultas Saintek UIN SAIZU.",
        "fasilitas" => "Komputer, Proyektor, Jaringan Stabil, AC",
        "foto" => "",
        "status" => "tersedia",
    ];
}

if (empty($schedules)) {
    $schedules = [
        [
            "tanggal_booking" => date("Y-m-d"),
            "jam_mulai" => "08:00:00",
            "jam_selesai" => "10:00:00",
            "keperluan" => "Praktikum Basis Data",
            "peminjam" => "Dr. Ahmad Fauzi, M.Kom.",
            "status" => "disetujui",
        ],
        [
            "tanggal_booking" => date("Y-m-d"),
            "jam_mulai" => "13:00:00",
            "jam_selesai" => "15:00:00",
            "keperluan" => "Praktikum Pemrograman Web",
            "peminjam" => "Laboratorium Informatika",
            "status" => "pending",
        ],
    ];
}

$active_menu = "lab_list";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Daftar Lab" => "lab_list.php"];
$breadcrumb_current = "Detail Lab";
$search_action = "lab_detail.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars((string) $lab["nama_lab"], ENT_QUOTES, "UTF-8") ?> - SIMLAB SAINTEK UIN SAIZU</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/lab-detail.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        /* Perbesar subjudul header & tombol booking */
        .simlab-content .detail-header-row .header-text p,
        .simlab-content .detail-header-row .btn-booking-primary {
            font-size: 14.5px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar badge & metadata pada hero card */
        .simlab-content .lab-hero-card .badge-row span,
        .simlab-content .lab-hero-card .lab-meta-info,
        .simlab-content .lab-hero-card .lab-meta-info span {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }

        /* Perbesar deskripsi, fasilitas, aturan lab, & tab jadwal */
        .simlab-content .lab-description-card .desc-text,
        .simlab-content .lab-description-card .rules-list li,
        .simlab-content .schedule-section .schedule-tab-header .tab-item {
            font-size: 14.5px !important;
            line-height: 1.6 !important;
        }

        .simlab-content .lab-description-card .rules-heading {
            font-size: 13px !important;
            letter-spacing: 0.5px;
        }

        /* Perbesar waktu, nama peminjam, & status pada daftar jadwal */
        .simlab-content .schedule-list .schedule-time,
        .simlab-content .schedule-list .session-instructor,
        .simlab-content .schedule-list .badge-status {
            font-size: 13.5px !important;
            line-height: 1.45 !important;
        }

        .simlab-content .schedule-list .session-title {
            font-size: 15.5px !important;
            line-height: 1.4 !important;
        }
    </style>
</head>
<body class="simlab-user-body">

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper simlab-main">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body simlab-content">
                <div class="detail-header-row">
                    <div class="header-left">
                        <a href="lab_list.php" class="btn-back" title="Kembali ke Daftar Lab"><i class="fa-solid fa-arrow-left"></i></a>
                        <div class="header-text">
                            <h2>Detail Laboratorium</h2>
                            <p>Lihat spesifikasi dan ketersediaan jadwal ruangan.</p>
                        </div>
                    </div>
                    <a href="booking_step1.php?lab_id=<?= (int) $lab["id"] ?>" class="btn-booking-primary">
                        <i class="fa-regular fa-square"></i> Booking Laboratorium
                    </a>
                </div>

                <div class="lab-overview-grid">
                    <div class="lab-hero-card">
                        <div class="hero-image-placeholder">
                            <?php if (!empty($lab["foto"]) && file_exists(__DIR__ . "/../assets/img/" . ltrim((string) $lab["foto"], "/"))): ?>
                                <img src="../assets/img/<?= htmlspecialchars(ltrim((string) $lab["foto"], "/"), ENT_QUOTES, "UTF-8") ?>" alt="<?= htmlspecialchars((string) $lab["nama_lab"], ENT_QUOTES, "UTF-8") ?>">
                            <?php else: ?>
                                <div class="hero-icon-box"><i class="fa-regular fa-square"></i></div>
                                <span>FOTO LABORATORIUM</span>
                            <?php endif; ?>
                        </div>
                        <div class="hero-banner-info">
                            <div class="badge-row">
                                <span class="badge-tag-yellow"><?= htmlspecialchars((string) ($lab["kode_lab"] ?: "FST UIN SAIZU"), ENT_QUOTES, "UTF-8") ?></span>
                                <span class="badge-tag-dark">Kapasitas <?= (int) $lab["kapasitas"] ?> Mahasiswa</span>
                            </div>
                            <h1 class="lab-main-title"><?= htmlspecialchars((string) $lab["nama_lab"], ENT_QUOTES, "UTF-8") ?></h1>
                            <div class="lab-meta-info">
                                <span><i class="fa-solid fa-diamond"></i> <?= htmlspecialchars((string) $lab["lokasi"], ENT_QUOTES, "UTF-8") ?></span>
                                <span><i class="fa-solid fa-circle-info"></i> Status: <?= strtoupper(htmlspecialchars((string) $lab["status"], ENT_QUOTES, "UTF-8")) ?></span>
                            </div>
                        </div>
                    </div>

                    <div class="lab-description-card">
                        <div class="desc-card-head">
                            <i class="fa-regular fa-circle desc-icon"></i>
                            <h3>Deskripsi &amp; Fasilitas Ruangan</h3>
                        </div>
                        <p class="desc-text">
                            <?= htmlspecialchars((string) $lab["deskripsi"], ENT_QUOTES, "UTF-8") ?>
                        </p>
                        <?php if (!empty($lab["fasilitas"])): ?>
                            <p class="desc-text"><strong>Fasilitas:</strong> <?= htmlspecialchars((string) $lab["fasilitas"], ENT_QUOTES, "UTF-8") ?></p>
                        <?php endif; ?>
                        <hr class="divider-line">
                        <h4 class="rules-heading">ATURAN LABORATORIUM</h4>
                        <ul class="rules-list">
                            <li><i class="fa-solid fa-check check-icon"></i><span>Wajib menggunakan jas lab dan identitas civitas akademika.</span></li>
                            <li><i class="fa-solid fa-check check-icon"></i><span>Dilarang membawa makanan atau minuman ke dalam ruang lab.</span></li>
                            <li><i class="fa-solid fa-check check-icon"></i><span>Menjaga kebersihan dan merapikan perangkat setelah digunakan.</span></li>
                        </ul>
                    </div>
                </div>

                <div class="schedule-section">
                    <div class="schedule-tab-header">
                        <span class="tab-item active">Jadwal Peminjaman</span>
                    </div>

                    <div class="schedule-card-box">
                        <h3 class="schedule-box-title">Jadwal Terdaftar pada Ruangan Ini</h3>
                        <div class="schedule-list">
                            <?php foreach ($schedules as $sch): ?>
                                <?php
                                    $jamMulai = substr((string) ($sch["jam_mulai"] ?? "08:00:00"), 0, 5);
                                    $jamSelesai = substr((string) ($sch["jam_selesai"] ?? "10:00:00"), 0, 5);
                                    $st = strtolower((string) ($sch["status"] ?? "pending"));
                                    $badgeClass = $st === "disetujui" ? "badge-ongoing" : "badge-upcoming";
                                    $badgeLabel = $st === "disetujui" ? "Disetujui" : "Menunggu";
                                ?>
                                <div class="schedule-item">
                                    <div class="schedule-time"><?= htmlspecialchars((string) $sch["tanggal_booking"], ENT_QUOTES, "UTF-8") ?> • <?= htmlspecialchars($jamMulai . " - " . $jamSelesai, ENT_QUOTES, "UTF-8") ?></div>
                                    <div class="schedule-detail">
                                        <h4 class="session-title"><?= htmlspecialchars((string) ($sch["keperluan"] ?? "Kegiatan Lab"), ENT_QUOTES, "UTF-8") ?></h4>
                                        <span class="session-instructor"><?= htmlspecialchars((string) ($sch["peminjam"] ?? "Civitas Akademika"), ENT_QUOTES, "UTF-8") ?></span>
                                    </div>
                                    <div class="schedule-status"><span class="badge-status <?= $badgeClass ?>"><?= $badgeLabel ?></span></div>
                                </div>
                            <?php endforeach; ?>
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