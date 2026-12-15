<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);
$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

$userName = $_SESSION["nama"] ?? "Civitas User";
$userRoleLabel = "Mahasiswa";

// Ambil profil terbaru user jika sudah login
if ($isLoggedIn && $userId > 0 && isset($conn) && $conn instanceof mysqli) {
    $stmtUser = $conn->prepare("SELECT nama, role, identity_number FROM users WHERE id = ? LIMIT 1");
    if ($stmtUser) {
        $stmtUser->bind_param("i", $userId);
        $stmtUser->execute();
        $resUser = $stmtUser->get_result();

        if ($rowUser = $resUser->fetch_assoc()) {
            $userName = $rowUser["nama"] ?: $userName;

            $roleMap = [
                "mahasiswa" => "Mahasiswa",
                "dosen"     => "Dosen",
                "mitra"     => "Mitra",
                "admin"     => "Administrator",
                "user"      => "Mahasiswa",
            ];

            $userRoleLabel = $roleMap[strtolower((string) $rowUser["role"])] ?? ucfirst((string) $rowUser["role"]);
            if (strtolower(trim((string) ($_SESSION["role"] ?? ""))) !== "admin") {
                $_SESSION["nama"] = $userName;
            }
        }

        $stmtUser->close();
    }
}

$searchQuery = trim($_GET["q"] ?? "");

// Nilai default sesuai tampilan referensi
$stats = [
    "total"      => 12,
    "selesai"    => 8,
    "pending"    => 3,
    "dibatalkan" => 1,
    "trend"      => "+20%",
];

$activities = [];
$hasDbBookings = false;

if (isset($conn) && $conn instanceof mysqli) {
    $checkTable = $conn->query("SHOW TABLES LIKE 'bookings'");

    if ($checkTable && $checkTable->num_rows > 0) {
        $hasDbBookings = true;

        // Hitung statistik (jika login: milik user; jika belum login: ringkasan semester)
        if ($isLoggedIn && $userId > 0) {
            $stmtStat = $conn->prepare("
                SELECT
                    COUNT(*) AS total_all,
                    SUM(CASE WHEN status IN ('selesai', 'completed') THEN 1 ELSE 0 END) AS total_selesai,
                    SUM(CASE WHEN status IN ('pending', 'menunggu') THEN 1 ELSE 0 END) AS total_pending,
                    SUM(CASE WHEN status IN ('ditolak', 'dibatalkan', 'rejected', 'cancelled') THEN 1 ELSE 0 END) AS total_batal
                FROM bookings
                WHERE user_id = ?
            ");

            if ($stmtStat) {
                $stmtStat->bind_param("i", $userId);
                $stmtStat->execute();

                $rowStat = $stmtStat->get_result()->fetch_assoc();

                if ($rowStat && (int) $rowStat["total_all"] > 0) {
                    $stats["total"]      = (int) $rowStat["total_all"];
                    $stats["selesai"]    = (int) $rowStat["total_selesai"];
                    $stats["pending"]    = (int) $rowStat["total_pending"];
                    $stats["dibatalkan"] = (int) $rowStat["total_batal"];
                }

                $stmtStat->close();
            }
        }

        // Ambil aktivitas terkini (4 item sesuai desain)
        $sqlAct = "
            SELECT
                b.id,
                b.keperluan,
                b.tanggal_booking,
                b.jam_mulai,
                b.jam_selesai,
                b.status,
                l.id AS lab_id,
                l.nama_lab,
                l.foto
            FROM bookings b
            LEFT JOIN labs l ON b.lab_id = l.id
            WHERE 1=1
        ";

        $params = [];
        $types = "";

        if ($isLoggedIn && $userId > 0) {
            $sqlAct .= " AND b.user_id = ?";
            $params[] = $userId;
            $types .= "i";
        }

        if ($searchQuery !== "") {
            $sqlAct .= " AND (l.nama_lab LIKE ? OR b.keperluan LIKE ?)";

            $like = "%" . $searchQuery . "%";

            $params[] = $like;
            $params[] = $like;
            $types .= "ss";
        }

        $sqlAct .= " ORDER BY b.tanggal_booking DESC, b.jam_mulai DESC, b.id DESC LIMIT 4";

        $stmtAct = $conn->prepare($sqlAct);

        if ($stmtAct) {
            if (!empty($params)) {
                $stmtAct->bind_param($types, ...$params);
            }

            $stmtAct->execute();

            $resAct = $stmtAct->get_result();

            while ($row = $resAct->fetch_assoc()) {
                $activities[] = $row;
            }

            $stmtAct->close();
        }
    }
}

// Fallback data sampel bila tabel kosong atau belum di-seed
if (!$hasDbBookings || (empty($activities) && $searchQuery === "")) {
    $activities = [
        [
            "id"              => 1,
            "lab_id"          => 1,
            "nama_lab"        => "Lab Ilmu Lingkungan",
            "keperluan"       => "Praktikum Kimia Organik II",
            "tanggal_booking" => "2023-10-24",
            "jam_mulai"       => "08:00:00",
            "jam_selesai"     => "12:00:00",
            "status"          => "disetujui",
            "foto"            => "",
        ],
        [
            "id"              => 2,
            "lab_id"          => 2,
            "nama_lab"        => "Lab Komputer & Informatika",
            "keperluan"       => "Uji Coba Algoritma Machine Learning",
            "tanggal_booking" => "2023-10-25",
            "jam_mulai"       => "13:00:00",
            "jam_selesai"     => "15:30:00",
            "status"          => "pending",
            "foto"            => "",
        ],
        [
            "id"              => 3,
            "lab_id"          => 3,
            "nama_lab"        => "Laboratorium Pemrograman",
            "keperluan"       => "Penelitian Tugas Akhir - Ekstraksi DNA",
            "tanggal_booking" => "2023-10-20",
            "jam_mulai"       => "09:00:00",
            "jam_selesai"     => "11:00:00",
            "status"          => "ditolak",
            "foto"            => "",
        ],
        [
            "id"              => 4,
            "lab_id"          => 4,
            "nama_lab"        => "Lab Arsitektur",
            "keperluan"       => "Praktikum Optik",
            "tanggal_booking" => "2023-10-18",
            "jam_mulai"       => "10:00:00",
            "jam_selesai"     => "14:00:00",
            "status"          => "disetujui",
            "foto"            => "",
        ],
    ];

    if ($searchQuery !== "") {
        $needle = mb_strtolower($searchQuery);

        $activities = array_values(array_filter($activities, function ($item) use ($needle) {
            return str_contains(mb_strtolower($item["nama_lab"]), $needle)
                || str_contains(mb_strtolower($item["keperluan"]), $needle);
        }));
    }
}

// ======================================================
// PERBAIKAN: AMBIL FOTO LABORATORIUM DARI DATABASE
// Berlaku untuk aktivitas database maupun fallback
// ======================================================
if (isset($conn) && $conn instanceof mysqli && !empty($activities)) {
    $resultLabs = $conn->query("
        SELECT id, foto
        FROM labs
    ");

    if ($resultLabs) {
        $fotoLaboratorium = [];

        while ($rowLab = $resultLabs->fetch_assoc()) {
            $fotoLaboratorium[(int) $rowLab["id"]] = $rowLab["foto"];
        }

        foreach ($activities as &$act) {
            $labId = (int) ($act["lab_id"] ?? 0);

            if (
                $labId > 0 &&
                isset($fotoLaboratorium[$labId]) &&
                !empty($fotoLaboratorium[$labId])
            ) {
                $act["foto"] = $fotoLaboratorium[$labId];
            }
        }

        unset($act);
    }
}

function formatTanggalIndo(string $dateStr): string
{
    $ts = strtotime($dateStr);

    if (!$ts) {
        return htmlspecialchars($dateStr, ENT_QUOTES, "UTF-8");
    }

    $bulan = [
        1 => "Jan", 2 => "Feb", 3 => "Mar", 4 => "Apr",
        5 => "Mei", 6 => "Jun", 7 => "Jul", 8 => "Agu",
        9 => "Sep", 10 => "Okt", 11 => "Nov", 12 => "Des",
    ];

    $d = (int) date("j", $ts);
    $m = (int) date("n", $ts);
    $y = date("Y", $ts);

    return $d . " " . ($bulan[$m] ?? date("M", $ts)) . " " . $y;
}

function formatJamRange(?string $start, ?string $end): string
{
    $s = $start ? substr($start, 0, 5) : "08:00";
    $e = $end ? substr($end, 0, 5) : "12:00";

    return $s . " - " . $e;
}

function renderStatusBadge(string $status): string
{
    $s = strtolower(trim($status));

    return match ($s) {
        "disetujui", "approved" => '<span class="badge-pill badge-approved">DISETUJUI</span>',
        "pending", "menunggu"   => '<span class="badge-pill badge-pending">PENDING</span>',
        "ditolak", "rejected"   => '<span class="badge-pill badge-rejected">DITOLAK</span>',
        "dibatalkan", "cancelled" => '<span class="badge-pill badge-rejected">DIBATALKAN</span>',
        "selesai", "completed"  => '<span class="badge-pill badge-approved">SELESAI</span>',
        default                 => '<span class="badge-pill badge-pending">' . strtoupper(htmlspecialchars($status, ENT_QUOTES, "UTF-8")) . '</span>',
    };
}

// Konfigurasi sidebar & navbar dari includes/
$active_menu = "dashboard";
$breadcrumb_current = "Dashboard";
$search_action = "dashboard.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - SIMLAB SAINTEK UIN SAIZU</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        /* Header & tombol utama di dashboard */
        .simlab-user-body .simlab-content .page-subtitle,
        .simlab-user-body .simlab-content .activity-section-head p {
            font-size: 14.5px !important;
            line-height: 1.45;
        }

        .simlab-user-body .simlab-content .btn-buat-booking {
            font-size: 14px !important;
        }

        /* 4 Kartu Statistik */
        .simlab-user-body .stats-row .stat-trend {
            font-size: 13.5px !important;
        }

        .simlab-user-body .stats-row .stat-tile-label {
            font-size: 15px !important;
            line-height: 1.35;
        }

        .simlab-user-body .stats-row .stat-tile-desc {
            font-size: 13.5px !important;
            line-height: 1.4;
        }

        /* Header & item Aktivitas Terkini */
        .simlab-user-body .activity-section-head .link-lihat-semua {
            font-size: 15px !important;
            line-height: 1.4;
        }

        .simlab-user-body .activity-info h3 {
            font-size: 16.5px !important;
            line-height: 1.35;
        }

        .simlab-user-body .activity-info .activity-purpose {
            font-size: 15px !important;
            line-height: 1.45;
        }

        .simlab-user-body .activity-info .activity-datetime,
        .simlab-user-body .activity-info .activity-datetime span {
            font-size: 13.5px !important;
            line-height: 1.4;
        }

        .simlab-user-body .activity-right .badge-pill {
            font-size: 12.5px !important;
        }

        /* Footer dashboard */
        .simlab-user-body .simlab-footer,
        .simlab-user-body .simlab-footer a {
            font-size: 13px !important;
        }
    </style>
</head>
<body class="simlab-user-body">

    <div class="app-layout">

        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <!-- AREA KONTEN UTAMA -->
        <div class="main-wrapper simlab-main">

            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <!-- ISI DASHBOARD -->
            <main class="simlab-content">
                <div class="page-head-row">
                    <div>
                        <h1 class="page-heading">
                            <?= $isLoggedIn ? "Selamat Datang, " . htmlspecialchars($userName, ENT_QUOTES, "UTF-8") . "!" : "Selamat Datang!" ?>
                        </h1>
                        <p class="page-subtitle">Pantau aktivitas laboratorium dan kelola peminjaman Anda di sini.</p>
                    </div>

                    <a href="<?= $isLoggedIn ? 'booking_step1.php' : '../login.php' ?>" class="btn-buat-booking">
                        <i class="fa-solid fa-plus"></i> Buat Booking Baru
                    </a>
                </div>

                <!-- 4 KARTU STATISTIK -->
                <section class="stats-row" aria-label="Ringkasan Statistik">
                    <div class="stat-tile">
                        <div class="stat-tile-top">
                            <span class="stat-mini-icon ico-yellow"><i class="fa-regular fa-square"></i></span>
                            <span class="stat-trend"><?= htmlspecialchars($stats["trend"], ENT_QUOTES, "UTF-8") ?></span>
                        </div>
                        <div class="stat-tile-label">Total Booking</div>
                        <div class="stat-tile-num"><?= (int) $stats["total"] ?></div>
                        <div class="stat-tile-desc">Keseluruhan semester ini</div>
                    </div>

                    <div class="stat-tile">
                        <div class="stat-tile-top">
                            <span class="stat-mini-icon ico-green"><i class="fa-solid fa-check"></i></span>
                        </div>
                        <div class="stat-tile-label">Selesai</div>
                        <div class="stat-tile-num"><?= (int) $stats["selesai"] ?></div>
                        <div class="stat-tile-desc">Peminjaman yang telah selesai</div>
                    </div>

                    <div class="stat-tile">
                        <div class="stat-tile-top">
                            <span class="stat-mini-icon ico-amber"><i class="fa-regular fa-circle"></i></span>
                        </div>
                        <div class="stat-tile-label">Pending</div>
                        <div class="stat-tile-num"><?= (int) $stats["pending"] ?></div>
                        <div class="stat-tile-desc">Menunggu persetujuan admin</div>
                    </div>

                    <div class="stat-tile">
                        <div class="stat-tile-top">
                            <span class="stat-mini-icon ico-red">!</span>
                        </div>
                        <div class="stat-tile-label">Dibatalkan</div>
                        <div class="stat-tile-num"><?= (int) $stats["dibatalkan"] ?></div>
                        <div class="stat-tile-desc">Request yang ditolak/batal</div>
                    </div>
                </section>

                <!-- AKTIVITAS TERKINI -->
                <section class="activity-section" aria-label="Aktivitas Terkini">
                    <div class="activity-section-head">
                        <div>
                            <h2>Aktivitas Terkini</h2>
                            <p>Daftar riwayat dan status peminjaman lab Anda.</p>
                        </div>

                        <a href="status_booking.php" class="link-lihat-semua">Lihat Semua</a>
                    </div>

                    <div class="activity-rows">
                        <?php if (empty($activities)): ?>
                            <div class="activity-empty">
                                Tidak ada aktivitas peminjaman yang cocok dengan pencarian "<?= htmlspecialchars($searchQuery, ENT_QUOTES, "UTF-8") ?>".
                            </div>
                        <?php else: ?>
                            <?php foreach ($activities as $act): ?>
                                <?php
                                    $labName = $act["nama_lab"] ?: "Laboratorium";
                                    $keperluan = $act["keperluan"] ?: "Kegiatan Laboratorium";
                                    $tglLabel = formatTanggalIndo((string) ($act["tanggal_booking"] ?? ""));
                                    $jamLabel = formatJamRange($act["jam_mulai"] ?? null, $act["jam_selesai"] ?? null);

                                    $fotoPath = !empty($act["foto"])
                                        ? "../assets/img/" . ltrim((string) $act["foto"], "/")
                                        : "";
                                ?>

                                <article class="activity-row-item">
                                    <div class="activity-photo-box">
                                        <?php if ($fotoPath !== "" && file_exists(__DIR__ . "/" . $fotoPath)): ?>
                                            <img src="<?= htmlspecialchars($fotoPath, ENT_QUOTES, "UTF-8") ?>" alt="<?= htmlspecialchars($labName, ENT_QUOTES, "UTF-8") ?>">
                                        <?php else: ?>
                                            <i class="fa-regular fa-square"></i>
                                            <span>FOTO</span>
                                        <?php endif; ?>
                                    </div>

                                    <div class="activity-info">
                                        <h3><?= htmlspecialchars($labName, ENT_QUOTES, "UTF-8") ?></h3>
                                        <p class="activity-purpose"><?= htmlspecialchars($keperluan, ENT_QUOTES, "UTF-8") ?></p>

                                        <div class="activity-datetime">
                                            <span><i class="fa-regular fa-calendar"></i> <?= htmlspecialchars($tglLabel, ENT_QUOTES, "UTF-8") ?></span>
                                            <span><i class="fa-regular fa-clock"></i> <?= htmlspecialchars($jamLabel, ENT_QUOTES, "UTF-8") ?></span>
                                        </div>
                                    </div>

                                    <div class="activity-right">
                                        <?= renderStatusBadge((string) ($act["status"] ?? "pending")) ?>
                                    </div>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </main>

            <!-- FOOTER -->
            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
</body>
</html>