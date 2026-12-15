<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

// Nomor WhatsApp admin laboratorium (format internasional tanpa tanda +).
$adminWhatsapp = "6287794552004";
$adminWhatsappText = urlencode("Halo Admin SIMLAB SAINTEK, saya butuh bantuan terkait peminjaman laboratorium.");

$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);
$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

$role = strtolower(trim((string) ($_SESSION["role"] ?? "")));

$isMitra = $isLoggedIn && $role === "mitra";

$canBook = $isLoggedIn
    && in_array($role, ["mahasiswa", "dosen", "user"], true);

if ($isLoggedIn && $userId > 0 && isset($conn) && $conn instanceof mysqli) {
    $stmtU = $conn->prepare("SELECT nama, role, identity_number, prodi, kelas, no_hp FROM users WHERE id = ? LIMIT 1");
    if ($stmtU) {
        $stmtU->bind_param("i", $userId);
        $stmtU->execute();
        if ($rowU = $stmtU->get_result()->fetch_assoc()) {
            if (strtolower(trim((string) ($_SESSION["role"] ?? ""))) !== "admin") {
                $_SESSION["nama"] = $rowU["nama"] ?? ($_SESSION["nama"] ?? "Civitas User");
                $_SESSION["role"] = strtolower((string) ($rowU["role"] ?? ($_SESSION["role"] ?? "mahasiswa")));
                $_SESSION["identity_number"] = $rowU["identity_number"] ?? ($_SESSION["identity_number"] ?? "");
                $_SESSION["prodi"] = $rowU["prodi"] ?? ($_SESSION["prodi"] ?? "");
                $_SESSION["kelas"] = $rowU["kelas"] ?? ($_SESSION["kelas"] ?? "");
                $_SESSION["no_hp"] = $rowU["no_hp"] ?? ($_SESSION["no_hp"] ?? "");
            }
        }
        $stmtU->close();
    }
}

$q = trim($_GET["q"] ?? "");
$chip = trim($_GET["kategori"] ?? "Semua");

$chips = [
    "Semua"      => "Semua",
    "Ilmu Ling"  => "Ilmu Lingkungan",
    "Arsitektur" => "Arsitektur",
    "Perpustakaan"   => "Perpustakaan",
    "Informatika"=> "Informatika",
];

$labs = [];
$hasDbLabs = false;

if (isset($conn) && $conn instanceof mysqli) {
    $checkLabs = $conn->query("SHOW TABLES LIKE 'labs'");
    if ($checkLabs && $checkLabs->num_rows > 0) {
        $hasDbLabs = true;
        $sql = "SELECT id, kode_lab, nama_lab, lokasi, kapasitas, deskripsi, fasilitas, foto, status FROM labs WHERE 1=1";
        $params = [];
        $types = "";

        if ($q !== "") {
            $sql .= " AND (nama_lab LIKE ? OR lokasi LIKE ? OR deskripsi LIKE ? OR fasilitas LIKE ?)";
            $like = "%" . $q . "%";
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
            $types .= "ssss";
        }

        if ($chip !== "" && strtolower($chip) !== "semua") {
            $targetChip = $chips[$chip] ?? $chip;
            $sql .= " AND (nama_lab LIKE ? OR deskripsi LIKE ? OR fasilitas LIKE ?)";
            $likeChip = "%" . $targetChip . "%";
            $params[] = $likeChip;
            $params[] = $likeChip;
            $params[] = $likeChip;
            $types .= "sss";
        }

        $sql .= " ORDER BY id ASC";
        $stmtL = $conn->prepare($sql);
        if ($stmtL) {
            if (!empty($params)) {
                $stmtL->bind_param($types, ...$params);
            }
            $stmtL->execute();
            $resL = $stmtL->get_result();
            while ($rowL = $resL->fetch_assoc()) {
                $labs[] = $rowL;
            }
            $stmtL->close();
        }
    }
}

if (!$hasDbLabs) {
    $labs = [
        [
            "id" => 1,
            "kode_lab" => "LAB-01",
            "nama_lab" => "Laboratorium Komputer & Informatika",
            "lokasi" => "Gedung Saintek Lantai 2",
            "kapasitas" => 40,
            "deskripsi" => "Fasilitas praktikum komputasi, jaringan, basis data, dan pengembangan perangkat lunak.",
            "fasilitas" => "Komputer, Informatika, Proyektor, AC",
            "foto" => "",
            "status" => "tersedia",
        ],
        [
            "id" => 2,
            "kode_lab" => "LAB-02",
            "nama_lab" => "Laboratorium Pemrograman",
            "lokasi" => "Gedung Saintek Lantai 1",
            "kapasitas" => 35,
            "deskripsi" => "Ruang praktikum algoritma, pemrograman web/mobile, dan riset mahasiswa Informatika.",
            "fasilitas" => "Informatika, Komputer, Workstation",
            "foto" => "",
            "status" => "tersedia",
        ],
        [
            "id" => 3,
            "kode_lab" => "LAB-03",
            "nama_lab" => "Laboratorium Ilmu Lingkungan",
            "lokasi" => "Gedung Saintek Lantai 3",
            "kapasitas" => 50,
            "deskripsi" => "Laboratorium pengujian kualitas air, tanah, dan analisis lingkungan Fakultas Saintek.",
            "fasilitas" => "Ilmu Lingkungan, Spektrofotometer, Fume Hood",
            "foto" => "",
            "status" => "penuh",
        ],
        [
            "id" => 4,
            "kode_lab" => "LAB-04",
            "nama_lab" => "Laboratorium Arsitektur",
            "lokasi" => "Gedung Saintek Lantai 2",
            "kapasitas" => 25,
            "deskripsi" => "Studio perancangan arsitektur, maket, dan visualisasi ruang.",
            "fasilitas" => "Arsitektur, Meja Gambar, Plotter",
            "foto" => "",
            "status" => "maintenance",
        ],
        [
            "id" => 5,
            "kode_lab" => "LAB-05",
            "nama_lab" => "Laboratorium Multimedia",
            "lokasi" => "Gedung Saintek Lantai 3",
            "kapasitas" => 30,
            "deskripsi" => "Studio pengembangan konten digital, desain visual, dan multimedia interaktif.",
            "fasilitas" => "Komputer, Multimedia, Audio Visual",
            "foto" => "",
            "status" => "tersedia",
        ],
        [
            "id" => 6,
            "kode_lab" => "LAB-06",
            "nama_lab" => "Laboratorium Fisika Lanjut",
            "lokasi" => "Gedung Saintek Lantai 1",
            "kapasitas" => 40,
            "deskripsi" => "Pusat eksperimen mekanika, optika, kelistrikan, dan instrumentasi sains.",
            "fasilitas" => "Fisika, Kit Optik, Sensor",
            "foto" => "",
            "status" => "tersedia",
        ],
    ];

    $labs = array_values(array_filter($labs, function ($item) use ($q, $chip, $chips) {
        if ($q !== "") {
            $haystack = mb_strtolower($item["nama_lab"] . " " . $item["lokasi"] . " " . $item["deskripsi"] . " " . $item["fasilitas"]);
            if (!str_contains($haystack, mb_strtolower($q))) {
                return false;
            }
        }
        if ($chip !== "" && strtolower($chip) !== "semua") {
            $target = $chips[$chip] ?? $chip;
            $haystack = mb_strtolower($item["nama_lab"] . " " . $item["deskripsi"] . " " . $item["fasilitas"]);
            if (!str_contains($haystack, mb_strtolower($target))) {
                return false;
            }
        }
        return true;
    }));
}

function renderLabStatusBadge(string $status): string
{
    $st = strtolower(trim($status));
    return match ($st) {
        "tersedia", "available" => '<span class="status-badge badge-available">TERSEDIA</span>',
        "penuh", "full"         => '<span class="status-badge badge-full">PENUH</span>',
        "maintenance", "perbaikan" => '<span class="status-badge badge-maintenance">MAINTENANCE</span>',
        "nonaktif", "non-aktif", "tidak aktif", "inactive" => '<span class="status-badge badge-maintenance">NONAKTIF</span>',
        default                 => '<span class="status-badge badge-available">' . strtoupper(htmlspecialchars($status, ENT_QUOTES, "UTF-8")) . '</span>',
    };
}

$active_menu = "lab_list";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Daftar Lab";
$search_action = "lab_list.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Lab - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/lab-list.css?v=2">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .simlab-content .directory-header p,
        .simlab-content .results-subtext {
            font-size: 14.5px !important;
            line-height: 1.55 !important;
        }

        .simlab-content .results-count {
            font-size: 15px !important;
        }

        .simlab-content .lab-card .lab-title {
            font-size: 18px !important;
            line-height: 1.35 !important;
        }

        .simlab-content .lab-card .lab-location {
            font-size: 14px !important;
            line-height: 1.45 !important;
        }

        .simlab-content .lab-card .lab-desc {
            font-size: 14.5px !important;
            line-height: 1.55 !important;
        }

        .simlab-content .lab-card .cap-label {
            font-size: 12.5px !important;
            letter-spacing: 0.4px;
        }

        .simlab-content .lab-card .cap-value,
        .simlab-content .lab-card .btn-link-detail,
        .simlab-content .lab-card .btn-select-lab {
            font-size: 14px !important;
        }

        .simlab-content .widgets-column .widget-desc,
        .simlab-content .widgets-column .help-desc,
        .simlab-content .widgets-column .help-person-name {
            font-size: 14px !important;
            line-height: 1.55 !important;
        }

        .simlab-content .widgets-column .booking-steps-list li strong {
            font-size: 15px !important;
            line-height: 1.4 !important;
        }

        .simlab-content .widgets-column .booking-steps-list li p {
            font-size: 14px !important;
            line-height: 1.55 !important;
        }

        .simlab-content .widgets-column .help-role-label {
            font-size: 12.5px !important;
        }
    </style>
</head>
<body class="simlab-user-body">

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper simlab-main">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body simlab-content">
                <div class="directory-header">
                    <h2>Direktori Laboratorium</h2>
                    <p>Telusuri daftar lengkap fasilitas laboratorium Fakultas Sains dan Teknologi UIN SAIZU. Gunakan filter untuk menemukan ruangan yang sesuai dengan bidang studi Anda.</p>
                </div>

                <form action="lab_list.php" method="GET" class="filter-bar-card" id="filterLabForm">
                    <div class="filter-search-input">
                        <i class="fa-solid fa-magnifying-glass"></i>
                        <input
                            type="text"
                            name="q"
                            id="labSearchInput"
                            value="<?= htmlspecialchars($q, ENT_QUOTES, "UTF-8") ?>"
                            placeholder="Cari nama lab atau lokasi..."
                        >
                    </div>
                    <input type="hidden" name="kategori" id="kategoriInput" value="<?= htmlspecialchars($chip, ENT_QUOTES, "UTF-8") ?>">
                    <div class="filter-chips">
                        <?php foreach ($chips as $label => $val): ?>
                            <?php $isAct = (strcasecmp($chip, $label) === 0 || strcasecmp($chip, $val) === 0); ?>
                            <button
                                type="submit"
                                name="kategori"
                                value="<?= htmlspecialchars($label, ENT_QUOTES, "UTF-8") ?>"
                                class="chip-btn <?= $isAct ? "active" : "" ?>"
                            >
                                <?php if ($label !== "Semua"): ?><i class="fa-solid fa-diamond"></i><?php endif; ?>
                                <?= htmlspecialchars($label, ENT_QUOTES, "UTF-8") ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </form>

                <div class="results-header">
                    <div class="results-count">
                        <span class="dot-indicator"></span>
                        <strong>Hasil Penelusuran</strong>
                        <span class="badge-count" id="labResultCount"><?= count($labs) ?></span>
                    </div>
                    <span class="results-subtext">
                        <?= $chip !== "" && strtolower($chip) !== "semua" ? "Filter: " . htmlspecialchars($chip, ENT_QUOTES, "UTF-8") : "Menampilkan Semua Laboratorium" ?>
                    </span>
                </div>

                <div class="lab-directory-layout">
                    <div class="lab-cards-grid" id="labCardsGrid">
                        <?php if (empty($labs)): ?>
                            <div class="empty-lab-box">
                                <p>Tidak ada laboratorium yang sesuai dengan filter pencarian saat ini.</p>
                                <a href="lab_list.php" class="btn-select-lab">Reset Filter</a>
                            </div>
                        <?php else: ?>
                            <?php foreach ($labs as $lab): ?>
                                <?php
                                    $labId = (int) ($lab["id"] ?? 1);
                                    $namaLab = $lab["nama_lab"] ?? "Laboratorium";
                                    $lokasiLab = $lab["lokasi"] ?? "Gedung Saintek";
                                    $kapasitasLab = (int) ($lab["kapasitas"] ?? 30);
                                    $deskripsiLab = $lab["deskripsi"] ?? "Fasilitas laboratorium Fakultas Sains dan Teknologi UIN SAIZU.";
                                    $statusLab = strtolower((string) ($lab["status"] ?? "tersedia"));
                                    $isSelectable = in_array($statusLab, ["tersedia", "available"], true);
                                    $fotoLab = !empty($lab["foto"]) ? "../assets/img/" . ltrim((string) $lab["foto"], "/") : "";
                                ?>
                                <div class="lab-card" data-name="<?= htmlspecialchars(mb_strtolower($namaLab . " " . $lokasiLab . " " . $deskripsiLab), ENT_QUOTES, "UTF-8") ?>">
                                    <div class="lab-card-thumb">
                                        <?= renderLabStatusBadge($statusLab) ?>
                                        <?php if ($fotoLab !== "" && file_exists(__DIR__ . "/" . $fotoLab)): ?>
                                            <img src="<?= htmlspecialchars($fotoLab, ENT_QUOTES, "UTF-8") ?>" alt="<?= htmlspecialchars($namaLab, ENT_QUOTES, "UTF-8") ?>">
                                        <?php else: ?>
                                            <div class="thumb-placeholder">FOTO LAB</div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="lab-card-body">
                                        <h3 class="lab-title"><?= htmlspecialchars($namaLab, ENT_QUOTES, "UTF-8") ?></h3>
                                        <div class="lab-location">
                                            <i class="fa-solid fa-diamond"></i>
                                            <span><?= htmlspecialchars($lokasiLab, ENT_QUOTES, "UTF-8") ?></span>
                                        </div>
                                        <p class="lab-desc"><?= htmlspecialchars($deskripsiLab, ENT_QUOTES, "UTF-8") ?></p>
                                        <div class="lab-capacity-row">
                                            <div class="capacity-info">
                                                <span class="cap-label">KAPASITAS</span>
                                                <strong class="cap-value"><?= $kapasitasLab ?> Mahasiswa</strong>
                                            </div>
                                            <a href="lab_detail.php?id=<?= $labId ?>" class="btn-link-detail">DETAIL &rsaquo;</a>
                                        </div>
                                    </div>
                                    <div class="lab-card-footer">
                                        <?php if ($isSelectable && $canBook): ?>

    <a href="lab_detail.php?id=<?= $labId ?>" class="btn-select-lab">
        Lihat Jadwal / Detail &rarr;
    </a>

<?php elseif ($isSelectable && !$isLoggedIn): ?>

    <a href="lab_detail.php?id=<?= $labId ?>" class="btn-select-lab">
        Lihat Jadwal / Detail &rarr;
    </a>

<?php elseif ($isMitra): ?>

    <a href="lab_detail.php?id=<?= $labId ?>" class="btn-select-lab">
        Hubungi Admin untuk Booking
    </a>

<?php else: ?>

    <a href="lab_detail.php?id=<?= $labId ?>" class="btn-select-lab btn-disabled-state">
        Lihat Jadwal / Detail
    </a>

<?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <div class="widgets-column">
                        <div class="widget-card guide-widget">
                            <div class="widget-icon-head">
                                <i class="fa-regular fa-circle"></i>
                            </div>
                            <h3 class="widget-title">Panduan Peminjaman</h3>
                            <p class="widget-desc">Ikuti langkah-langkah berikut untuk melakukan reservasi laboratorium di SIMLAB SAINTEK.</p>

                            <ol class="booking-steps-list">
                                <li>
                                    <strong>Pilih Ruangan</strong>
                                    <p>Cari dan pilih laboratorium sesuai kebutuhan praktikum Anda.</p>
                                </li>
                                <li>
                                    <strong>Cek Jadwal</strong>
                                    <p>Pastikan slot waktu yang Anda inginkan tersedia pada sistem.</p>
                                </li>
                                <li>
                                    <strong>Isi Formulir</strong>
                                    <p>Lengkapi data kegiatan, peserta, dan dosen pembimbing.</p>
                                </li>
                                <li>
                                    <strong>Konfirmasi</strong>
                                    <p>Admin akan melakukan verifikasi peminjaman Anda.</p>
                                </li>
                            </ol>

                            <a href="jadwal.php" class="btn-sop-download">Cek Jadwal Laboratorium</a>
                        </div>

                        <div class="widget-card help-widget">
                            <h3 class="help-title">Butuh Bantuan?</h3>
                            <p class="help-desc">Hubungi Kepala Laboratorium jika Anda mengalami kendala dalam proses booking atau peminjaman laboratorium.</p>

                            <div class="help-inner-box" style="background-color:#ffffff !important; border:2px solid #e0b200 !important; color:#1f2937 !important;">
                                <div class="help-icon-circle">
                                    <i class="fa-solid fa-info"></i>
                                </div>
                                <span class="help-role-label" style="color:#946900 !important;">KEPALA LAB</span>
                                 <a href="https://wa.me/<?= htmlspecialchars($adminWhatsapp, ENT_QUOTES, 'UTF-8') ?>?text=<?= htmlspecialchars($adminWhatsappText, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                                <h4 class="help-phone-number" style="color:#1f2937 !important;">0281-681731</h4>
</a>
                               
                            </div>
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