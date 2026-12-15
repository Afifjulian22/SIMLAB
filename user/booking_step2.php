<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");

require_once __DIR__ . "/../koneksi.php";
require_once __DIR__ . "/../includes/lab_schedule.php";
require_once __DIR__ . "/../includes/operational_hours.php";

// =====================================================
// 1. VALIDASI LOGIN
// =====================================================

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login terlebih dahulu untuk mengajukan booking.";
    header("Location: ../login.php");
    exit;
}

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    exit("Koneksi database tidak tersedia.");
}

// =====================================================
// 2. VALIDASI ROLE DARI DATABASE
// =====================================================

$stmtRole = $conn->prepare(
    "SELECT role FROM users WHERE id = ? LIMIT 1"
);

if (!$stmtRole) {
    http_response_code(500);
    exit("Gagal memeriksa hak akses pengguna.");
}

$stmtRole->bind_param("i", $userId);
$stmtRole->execute();

$resultRole = $stmtRole->get_result();
$rowRole = $resultRole->fetch_assoc();

$stmtRole->close();

if (!$rowRole) {
    session_unset();
    session_destroy();

    header("Location: ../login.php");
    exit;
}

$role = strtolower(trim((string) $rowRole["role"]));
$_SESSION["role"] = $role;

if (!in_array($role, ["mahasiswa", "dosen"], true)) {
    http_response_code(403);
    exit("Akses ditolak. Booking hanya diperbolehkan untuk mahasiswa dan dosen.");
}

// =====================================================
// 3. VALIDASI DRAFT BOOKING
// =====================================================

$draft = $_SESSION["booking_draft"] ?? null;

if (
    !is_array($draft) ||
    empty($draft["user_id"]) ||
    (int) $draft["user_id"] !== $userId ||
    empty($draft["lab_id"]) ||
    empty($draft["tanggal_booking"]) ||
    empty($draft["jam_mulai"]) ||
    empty($draft["jam_selesai"]) ||
    empty($draft["keperluan"])
) {
    unset($_SESSION["booking_draft"]);

    header("Location: booking_step1.php");
    exit;
}

// =====================================================
// 4. TOKEN CSRF
// =====================================================

if (empty($_SESSION["csrf_booking_step2"])) {
    $_SESSION["csrf_booking_step2"] = bin2hex(random_bytes(32));
}

// =====================================================
// 5. NILAI AWAL FORM
// =====================================================

$errorStep2 = "";

$namaPeminjam = (string) ($draft["nama"] ?? "");
$dosenPengampu = "";
$mataKuliah = "";
$jumlahPeserta = 1;

// =====================================================
// 6. PROSES PENGIRIMAN BOOKING
// =====================================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validasi CSRF
    $csrfToken = (string) ($_POST["csrf_token"] ?? "");

    if (
        $csrfToken === "" ||
        !hash_equals($_SESSION["csrf_booking_step2"], $csrfToken)
    ) {
        $errorStep2 = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } else {

        // Ambil input
        $namaPeminjam = trim((string) ($_POST["nama"] ?? ""));
        $dosenPengampu = trim((string) ($_POST["dosen_pengampu"] ?? ""));
        $mataKuliah = trim((string) ($_POST["mata_kuliah"] ?? ""));

        $jumlahPeserta = filter_var(
            $_POST["jumlah_peserta"] ?? null,
            FILTER_VALIDATE_INT
        );

        // Validasi input
        if (
            $namaPeminjam === "" ||
            $dosenPengampu === "" ||
            $mataKuliah === ""
        ) {
            $errorStep2 = "Nama, Dosen Pengampu Mata Kuliah, dan Mata Kuliah wajib diisi.";

        } elseif (
            $jumlahPeserta === false ||
            $jumlahPeserta < 1 ||
            $jumlahPeserta > 200
        ) {
            $jumlahPeserta = 1;
            $errorStep2 = "Jumlah peserta harus antara 1 sampai 200.";

        } elseif (
            mb_strlen($namaPeminjam) > 150 ||
            mb_strlen($dosenPengampu) > 150 ||
            mb_strlen($mataKuliah) > 150
        ) {
            $errorStep2 = "Panjang data nama atau mata kuliah terlalu panjang.";

        } else {

            // =====================================================
            // 7. VALIDASI TANGGAL DAN JAM
            // =====================================================

            $tanggalBooking = (string) $draft["tanggal_booking"];
            $jamMulai = (string) $draft["jam_mulai"];
            $jamSelesai = (string) $draft["jam_selesai"];

            $tanggalValid = DateTime::createFromFormat(
                "!Y-m-d",
                $tanggalBooking
            );

            $jamMulaiValid = DateTime::createFromFormat(
                "!H:i",
                substr($jamMulai, 0, 5)
            );

            $jamSelesaiValid = DateTime::createFromFormat(
                "!H:i",
                substr($jamSelesai, 0, 5)
            );

            if (
                !$tanggalValid ||
                $tanggalValid->format("Y-m-d") !== $tanggalBooking ||
                !$jamMulaiValid ||
                !$jamSelesaiValid
            ) {
                $errorStep2 = "Tanggal atau jam booking tidak valid.";

            } elseif (
    $tanggalBooking < date("Y-m-d")
) {
    $errorStep2 = "Tanggal booking tidak boleh sudah berlalu.";

} elseif (
    $tanggalBooking === date("Y-m-d") &&
    $jamMulaiValid->format("H:i") < date("H:i")
) {
    $errorStep2 = "Jam mulai booking tidak boleh sebelum waktu sekarang.";

} elseif (
    $jamSelesaiValid <= $jamMulaiValid
) {
                $errorStep2 = "Jam selesai harus lebih besar daripada jam mulai.";

            } else {

                // Format jam untuk database
                $jamMulaiDb = $jamMulaiValid->format("H:i:s");
                $jamSelesaiDb = $jamSelesaiValid->format("H:i:s");

                $labId = (int) $draft["lab_id"];
                $keperluan = (string) $draft["keperluan"];

                $kodeBooking = "BKG-" . date("Ymd") . "-" .
                    strtoupper(bin2hex(random_bytes(4)));

                $gabunganKet = "Dosen: " . $dosenPengampu
                    . " | Mata Kuliah: " . $mataKuliah
                    . (!empty($draft["prodi"]) ? " | Prodi: " . $draft["prodi"] : "")
                    . (!empty($draft["kelas"]) ? " | Kelas: " . $draft["kelas"] : "")
                    . (!empty($draft["no_hp"]) ? " | HP: " . $draft["no_hp"] : "");

                // =====================================================
                // 8. TRANSAKSI DATABASE
                // =====================================================

                try {
                    $conn->begin_transaction();

                    // Periksa laboratorium dan kunci barisnya
                    $stmtLab = $conn->prepare("
                        SELECT id, status, kapasitas
                        FROM labs
                        WHERE id = ?
                        LIMIT 1
                        FOR UPDATE
                    ");

                    if (!$stmtLab) {
                        throw new Exception("Gagal memeriksa laboratorium.");
                    }

                    $stmtLab->bind_param("i", $labId);
                    $stmtLab->execute();

                    $resultLab = $stmtLab->get_result();
                    $lab = $resultLab->fetch_assoc();

                    $stmtLab->close();

                    if (!$lab) {
                        throw new Exception("Laboratorium tidak ditemukan.");
                    }

                    if (
                        strtolower(trim((string) $lab["status"])) !== "tersedia"
                    ) {
                        throw new Exception("Laboratorium sedang tidak tersedia.");
                    }
                    if ($jumlahPeserta > (int) $lab["kapasitas"]) {
    throw new Exception(
        "Jumlah peserta melebihi kapasitas laboratorium. Kapasitas maksimal: "
        . (int) $lab["kapasitas"] . " orang."
    );
}

                    // =====================================================
                    // 8B. CEK JAM OPERASIONAL & HARI LIBUR AKADEMIK
                    // =====================================================
                    $opsResult = opsCheckBooking($conn, $tanggalBooking, $jamMulaiDb, $jamSelesaiDb);
                    if (!$opsResult["ok"]) {
                        throw new Exception($opsResult["message"]);
                    }

                    // =====================================================
                    // 9. CEK BENTROK JADWAL TETAP (LAB DITUTUP)
                    // =====================================================
                    if (isset($conn) && $conn instanceof mysqli) {
                        $fixedConflicts = labIsScheduleConflict($conn, $labId, $tanggalBooking, $jamMulaiDb, $jamSelesaiDb);
                        if (!empty($fixedConflicts)) {
                            $fc = $fixedConflicts[0];
                            throw new Exception("Lab tutup pada jadwal tetap ({$fc['day']} {$fc['start']}-{$fc['end']}). Pilih waktu lain.");
                        }
                    }

                    // =====================================================
                    // 9B. CEK BENTROK JADWAL BOOKING
                    // =====================================================

                    $stmtConflict = $conn->prepare("
                        SELECT id
                        FROM bookings
                        WHERE lab_id = ?
                          AND tanggal_booking = ?
                          AND LOWER(status) NOT IN ('dibatalkan', 'ditolak')
                          AND jam_mulai < ?
                          AND jam_selesai > ?
                        LIMIT 1
                        FOR UPDATE
                    ");

                    if (!$stmtConflict) {
                        throw new Exception("Gagal memeriksa jadwal booking.");
                    }

                    $stmtConflict->bind_param(
                        "isss",
                        $labId,
                        $tanggalBooking,
                        $jamSelesaiDb,
                        $jamMulaiDb
                    );

                    $stmtConflict->execute();

                    $resultConflict = $stmtConflict->get_result();
                    $conflict = $resultConflict->fetch_assoc();

                    $stmtConflict->close();

                    if ($conflict) {
                        throw new Exception(
                            "Jadwal laboratorium sudah digunakan. Silakan pilih jadwal lain."
                        );
                    }

                    // =====================================================
                    // 10. SIMPAN BOOKING
                    // =====================================================

                    $stmtIns = $conn->prepare("
                        INSERT INTO bookings
                        (
                            kode_booking,
                            user_id,
                            lab_id,
                            keperluan,
                            keterangan,
                            tanggal_booking,
                            jam_mulai,
                            jam_selesai,
                            jumlah_peserta,
                            status
                        )
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
                    ");

                    if (!$stmtIns) {
                        throw new Exception("Gagal menyiapkan penyimpanan booking.");
                    }

                    $stmtIns->bind_param(
                        "siisssssi",
                        $kodeBooking,
                        $userId,
                        $labId,
                        $keperluan,
                        $gabunganKet,
                        $tanggalBooking,
                        $jamMulaiDb,
                        $jamSelesaiDb,
                        $jumlahPeserta
                    );

                    if (!$stmtIns->execute() || $stmtIns->affected_rows !== 1) {
                        $stmtIns->close();
                        throw new Exception("Booking gagal disimpan ke database.");
                    }

                    $stmtIns->close();

                    // =====================================================
                    // 11. UPDATE PROFIL PENGGUNA
                    // =====================================================

                    $stmtUpdUser = $conn->prepare("
                        UPDATE users
                        SET no_hp = ?, kelas = ?, prodi = ?
                        WHERE id = ?
                    ");

                    if ($stmtUpdUser) {
                        $hpVal = (string) ($draft["no_hp"] ?? "");
                        $kelasVal = (string) ($draft["kelas"] ?? "");
                        $prodiVal = (string) ($draft["prodi"] ?? "");

                        $stmtUpdUser->bind_param(
                            "sssi",
                            $hpVal,
                            $kelasVal,
                            $prodiVal,
                            $userId
                        );

                        $stmtUpdUser->execute();
                        $stmtUpdUser->close();
                    }

                    // =====================================================
                    // 12. SIMPAN NOTIFIKASI
                    // =====================================================

                    $checkNotif = $conn->query(
                        "SHOW TABLES LIKE 'notifications'"
                    );

                    if ($checkNotif && $checkNotif->num_rows > 0) {

                        $stmtNotif = $conn->prepare("
                            INSERT INTO notifications
                            (user_id, judul, pesan, is_read)
                            VALUES (?, ?, ?, 0)
                        ");

                        if ($stmtNotif) {
                            $judulN = "Pengajuan Booking Dikirim";

                            $pesanN = "Pengajuan " . $keperluan
                                . " pada tanggal " . $tanggalBooking
                                . " (" . $jamMulai . " - " . $jamSelesai
                                . ") menunggu persetujuan admin.";

                            $stmtNotif->bind_param(
                                "iss",
                                $userId,
                                $judulN,
                                $pesanN
                            );

                            $stmtNotif->execute();
                            $stmtNotif->close();
                        }
                    }

                    // =====================================================
                    // 13. SELESAIKAN TRANSAKSI
                    // =====================================================

                    $conn->commit();

                    unset($_SESSION["booking_draft"]);
                    unset($_SESSION["csrf_booking_step1"]);
                    unset($_SESSION["csrf_booking_step2"]);

                    $_SESSION["booking_submitted"] = true;
                    $_SESSION["booking_success_code"] = $kodeBooking;

                    header("Location: booking_success.php");
                    exit;

                } catch (Throwable $e) {

                    $conn->rollback();

                    error_log(
                        "Booking Step 2 Error: " . $e->getMessage()
                    );

                    $errorStep2 = $e instanceof Exception
                        ? $e->getMessage()
                        : "Terjadi kesalahan saat menyimpan booking. Silakan coba kembali.";
                }
            }
        }
    }
}

// =====================================================
// 14. PENGATURAN TAMPILAN
// =====================================================

$active_menu = "lab_list";

$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Daftar Lab" => "lab_list.php"];
$breadcrumb_current = "Form Booking (Langkah 2)";
$search_action = "booking_step2.php";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Form Booking - Langkah 2 - SIMLAB SAINTEK UIN SAIZU</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/booking-wizard.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">

    <style>
        .content-body .wizard-header .header-text p,
        .content-body .wizard-header .step-label,
        .content-body .card-form-header p,
        .content-body .form-group label,
        .content-body .form-group input,
        .content-body .card-form-footer button,
        .content-body .guide-number-list p {
            font-size: 14px !important;
            line-height: 1.5 !important;
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

    <div class="main-wrapper">

        <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

        <main class="content-body">

            <div class="wizard-header">

                <div class="header-title-box">

                    <div class="plus-icon-badge">
                        <i class="fa-solid fa-plus"></i>
                    </div>

                    <div class="header-text">
                        <h2>Formulir Booking Lab</h2>
                        <p>Silakan lengkapi detail pengajuan peminjaman laboratorium secara berurutan.</p>
                    </div>

                </div>

                <div class="stepper-wrapper">

                    <div class="step-item">
                        <div class="step-circle"></div>
                        <span class="step-label">INFORMASI KEGIATAN</span>
                    </div>

                    <div class="step-line"></div>

                    <div class="step-item active">
                        <div class="step-circle">
                            <span class="step-dot"></span>
                        </div>
                        <span class="step-label">PESERTA &amp; DOSEN</span>
                    </div>

                </div>

            </div>

            <div class="wizard-layout">

                <div class="wizard-card-container">

                    <form action="booking_step2.php" method="POST">

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= htmlspecialchars(
                                $_SESSION["csrf_booking_step2"],
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>"
                        >

                        <div class="card-form-header">
                            <h3>Peserta &amp; Dosen Pengampu</h3>
                            <p>Ketik manual nama dosen pengampu beserta mata kuliah dan jumlah peserta.</p>
                        </div>

                        <div class="form-body">

                            <?php if ($errorStep2 !== ""): ?>
                                <div class="wizard-alert">
                                    <?= htmlspecialchars(
                                        $errorStep2,
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </div>
                            <?php endif; ?>

                            <div class="form-group">

                                <label for="nama">Nama Penanggung Jawab</label>

                                <input
                                    type="text"
                                    id="nama"
                                    name="nama"
                                    maxlength="150"
                                    value="<?= htmlspecialchars(
                                        $namaPeminjam,
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>"
                                    required
                                >

                            </div>

                            <div class="form-group">

                                <label for="dosen_pengampu">Dosen Pengampu Mata Kuliah</label>

                                <input
                                    type="text"
                                    id="dosen_pengampu"
                                    name="dosen_pengampu"
                                    maxlength="150"
                                    value="<?= htmlspecialchars(
                                        $dosenPengampu,
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>"
                                    placeholder="Ketik nama lengkap dosen pengampu (contoh: Dr. Ahmad Fauzi, M.Kom.)"
                                    required
                                >

                            </div>

                            <div class="form-grid-2">

                                <div class="form-group">

                                    <label for="mata_kuliah">Mata Kuliah</label>

                                    <input
                                        type="text"
                                        id="mata_kuliah"
                                        name="mata_kuliah"
                                        maxlength="150"
                                        value="<?= htmlspecialchars(
                                            $mataKuliah,
                                            ENT_QUOTES,
                                            "UTF-8"
                                        ) ?>"
                                        placeholder="Contoh: Pemrograman Web"
                                        required
                                    >

                                </div>

                                <div class="form-group">

                                    <label for="jumlah_peserta">Jumlah Peserta</label>

                                    <input
                                        type="number"
                                        id="jumlah_peserta"
                                        name="jumlah_peserta"
                                        min="1"
                                        max="200"
                                        value="<?= (int) $jumlahPeserta ?>"
                                        required
                                    >

                                </div>

                            </div>

                        </div>

                        <div class="card-form-footer">

                            <button type="submit" class="btn-submit-final">
                                Kirim <i class="fa-solid fa-arrow-right"></i>
                            </button>

                        </div>

                    </form>

                </div>

                <div class="wizard-sidebar">

                    <div class="widget-card guide-widget">

                        <div class="widget-head">
                            <i class="fa-regular fa-square"></i>
                            <h3>Ringkasan Jadwal</h3>
                        </div>

                        <ol class="guide-number-list">

                            <li>
                                <span class="num-badge">1</span>
                                <p>
                                    <strong>Tanggal:</strong>
                                    <?= htmlspecialchars(
                                        (string) $draft["tanggal_booking"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </p>
                            </li>

                            <li>
                                <span class="num-badge">2</span>
                                <p>
                                    <strong>Waktu (24 Jam):</strong>
                                    <?= htmlspecialchars(
                                        (string) $draft["jam_mulai"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                    -
                                    <?= htmlspecialchars(
                                        (string) $draft["jam_selesai"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </p>
                            </li>

                            <li>
                                <span class="num-badge">3</span>
                                <p>
                                    <strong>Keperluan:</strong>
                                    <?= htmlspecialchars(
                                        (string) $draft["keperluan"],
                                        ENT_QUOTES,
                                        "UTF-8"
                                    ) ?>
                                </p>
                            </li>

                        </ol>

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
