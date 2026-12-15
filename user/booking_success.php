<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

// Periksa login.
if ($userId <= 0) {
    $_SESSION["login_error"] = "Silakan login terlebih dahulu.";
    header("Location: ../login.php");
    exit;
}

// Periksa role dari database.
$role = "";

if (isset($conn) && $conn instanceof mysqli) {
    $stmtRole = $conn->prepare("SELECT role FROM users WHERE id = ? LIMIT 1");

    if ($stmtRole) {
        $stmtRole->bind_param("i", $userId);
        $stmtRole->execute();

        $resultRole = $stmtRole->get_result();

        if ($rowRole = $resultRole->fetch_assoc()) {
            $role = strtolower(trim((string) $rowRole["role"]));
            $_SESSION["role"] = $role;
        }

        $stmtRole->close();
    }
}

// Hanya mahasiswa dan dosen yang boleh mengakses halaman ini.
if (!in_array($role, ["mahasiswa", "dosen"], true)) {
    http_response_code(403);
    exit("Akses ditolak.");
}

// Pastikan halaman hanya ditampilkan setelah pengajuan berhasil diproses.
if (empty($_SESSION["booking_submitted"])) {
    header("Location: dashboard.php");
    exit;
}

// Hapus penanda agar halaman tidak bisa dibuka ulang dengan status berhasil.
unset($_SESSION["booking_submitted"]);

$active_menu = "status_booking";
$breadcrumb_parent = ["Dashboard" => "dashboard.php", "Status Booking" => "status_booking.php"];
$breadcrumb_current = "Booking Berhasil";
$search_action = "booking_success.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengajuan Berhasil - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dashboard.css">
    <link rel="stylesheet" href="../assets/css/booking-success.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
</head>
<body class="simlab-user-body">

    <div class="app-layout">
        <?php require_once __DIR__ . "/../includes/user_sidebar.php"; ?>

        <div class="main-wrapper simlab-main">
            <?php require_once __DIR__ . "/../includes/user_navbar.php"; ?>

            <main class="content-body simlab-content success-body">
                <div class="success-card-clean">
                    <div class="success-check-clean">
                        <i class="fa-solid fa-check"></i>
                    </div>

                    <h2 class="success-title-clean">Pengajuan berhasil dikirim</h2>

                    <a href="status_booking.php" class="btn-lihat-status-clean">Lihat Status Booking</a>

                    <p class="success-note-clean">Cek status booking untuk melihat persetujuan Admin...</p>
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