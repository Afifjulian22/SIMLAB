<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$userId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);

if ($userId <= 0) {
    header("Location: ../login.php");
    exit;
}

function e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, "UTF-8");
}

$bookingId = (int) ($_GET["id"] ?? $_POST["booking_id"] ?? 0);

if ($bookingId <= 0) {
    die("ID booking tidak valid.");
}

if (empty($_SESSION["csrf_logbook"])) {
    $_SESSION["csrf_logbook"] = bin2hex(random_bytes(32));
}

/* Ambil booking dan pastikan booking milik user yang login */
$stmt = $conn->prepare("
    SELECT
        b.id,
        b.user_id,
        b.keperluan,
        b.tanggal_booking,
        b.jam_mulai,
        b.jam_selesai,
        b.status,
        COALESCE(l.nama_lab, 'Laboratorium Saintek') AS nama_lab,
        COALESCE(u.nama, 'Pengguna') AS nama_user
    FROM bookings b
    LEFT JOIN labs l ON b.lab_id = l.id
    LEFT JOIN users u ON b.user_id = u.id
    WHERE b.id = ? AND b.user_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $bookingId, $userId);
$stmt->execute();
$booking = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$booking) {
    http_response_code(403);
    die("Booking tidak ditemukan atau bukan milik akun Anda.");
}

$statusBooking = strtolower(trim((string) $booking["status"]));
$isApproved = in_array($statusBooking, ["disetujui", "approved"], true);

/* Periksa apakah laporan untuk booking ini sudah pernah dibuat */
$stmt = $conn->prepare("
    SELECT id, booking_id, user_id, uraian_kegiatan,
           hasil_kegiatan, kendala, created_at
    FROM logbook_entries
    WHERE booking_id = ? AND user_id = ?
    LIMIT 1
");
$stmt->bind_param("ii", $bookingId, $userId);
$stmt->execute();
$existingLogbook = $stmt->get_result()->fetch_assoc();
$stmt->close();

$error = "";

/* Simpan laporan */
if ($_SERVER["REQUEST_METHOD"] === "POST" && !$existingLogbook) {
    $csrf = (string) ($_POST["csrf_token"] ?? "");

    if (!hash_equals($_SESSION["csrf_logbook"], $csrf)) {
        $error = "Sesi formulir tidak valid. Silakan muat ulang halaman.";
    } elseif (!$isApproved) {
        $error = "Logbook hanya dapat diisi setelah booking disetujui Admin.";
    } else {
        $uraian = trim((string) ($_POST["uraian_kegiatan"] ?? ""));
        $hasil = trim((string) ($_POST["hasil_kegiatan"] ?? ""));
        $kendala = trim((string) ($_POST["kendala"] ?? ""));

        if ($uraian === "" || $hasil === "") {
            $error = "Uraian kegiatan dan hasil kegiatan wajib diisi.";
        } else {
            try {
                $insert = $conn->prepare("
                    INSERT INTO logbook_entries
                    (booking_id, user_id, uraian_kegiatan, hasil_kegiatan, kendala)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $insert->bind_param(
                    "iisss",
                    $bookingId,
                    $userId,
                    $uraian,
                    $hasil,
                    $kendala
                );
                $insert->execute();
                $insert->close();

                unset($_SESSION["csrf_logbook"]);

                header("Location: logbook_input.php?id=" . $bookingId . "&success=1");
                exit;
            } catch (mysqli_sql_exception $ex) {
                if ((int) $ex->getCode() === 1062) {
                    header("Location: logbook_input.php?id=" . $bookingId);
                    exit;
                }
                $error = "Gagal menyimpan laporan. Silakan coba kembali.";
            }
        }
    }
}

$isView = !empty($existingLogbook);
$success = isset($_GET["success"]) && $_GET["success"] === "1";

$jamMulai = substr((string) $booking["jam_mulai"], 0, 5);
$jamSelesai = substr((string) $booking["jam_selesai"], 0, 5);
$tanggal = !empty($booking["tanggal_booking"])
    ? date("d M Y", strtotime((string) $booking["tanggal_booking"]))
    : "-";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isView ? "Detail Logbook" : "Isi Logbook" ?> - SIMLAB SAINTEK</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
    <style>
        .logbook-page {
            max-width: 900px;
            margin: 0 auto;
        }
        .logbook-page h2 {
            margin-bottom: 8px;
        }
        .logbook-card {
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 24px;
            margin-top: 22px;
        }
        .booking-summary {
            background: #faf8f1;
            border: 1px solid #eee4c5;
            border-radius: 12px;
            padding: 18px;
            margin-bottom: 22px;
        }
        .booking-summary h3 {
            margin: 0 0 14px;
            font-size: 17px;
        }
        .booking-meta {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 14px;
        }
        .booking-meta span {
            display: block;
            color: #777;
            font-size: 12px;
            margin-bottom: 5px;
        }
        .booking-meta strong {
            color: #222;
            font-size: 14px;
        }
        .logbook-field {
            margin-bottom: 20px;
        }
        .logbook-field label {
            display: block;
            font-weight: 700;
            font-size: 14px;
            margin-bottom: 8px;
            color: #292929;
        }
        .logbook-field textarea {
            display: block;
            width: 100%;
            min-height: 115px;
            resize: vertical;
            padding: 13px 14px;
            border: 1px solid #d9d9d9;
            border-radius: 9px;
            font: inherit;
            font-size: 14px;
            box-sizing: border-box;
        }
        .logbook-field textarea:focus {
            outline: none;
            border-color: #e5a900;
            box-shadow: 0 0 0 3px rgba(229,169,0,.12);
        }
        .logbook-alert {
            padding: 13px 15px;
            border-radius: 9px;
            margin-bottom: 18px;
            font-size: 14px;
        }
        .logbook-alert.error {
            background: #fff0f0;
            color: #a32626;
        }
        .logbook-alert.success {
            background: #edf9f0;
            color: #216b36;
        }
        .logbook-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            flex-wrap: wrap;
            margin-top: 22px;
        }
        .logbook-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 18px;
            border-radius: 9px;
            text-decoration: none;
            border: 0;
            cursor: pointer;
            font-weight: 700;
            font-size: 14px;
        }
        .logbook-btn.primary {
            background: #e5a900;
            color: #211900;
        }
        .logbook-btn.secondary {
            background: #f0f0f0;
            color: #333;
        }
        .readonly-content {
            white-space: pre-wrap;
            line-height: 1.7;
            color: #333;
            background: #fafafa;
            border: 1px solid #eee;
            border-radius: 9px;
            padding: 14px;
        }
        @media (max-width: 600px) {
            .logbook-card { padding: 17px; }
            .booking-meta { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
<div class="app-layout">
    <?php include __DIR__ . "/../includes/user_sidebar.php"; ?>

    <div class="main-wrapper">
        <?php include __DIR__ . "/../includes/user_navbar.php"; ?>

        <main class="content-body">
            <div class="logbook-page">
                <h2><?= $isView ? "Detail Logbook" : "Formulir Logbook Kegiatan" ?></h2>
                <p>
                    <?= $isView
                        ? "Berikut laporan kegiatan yang sudah Anda kirim."
                        : "Lengkapi laporan kegiatan setelah menggunakan laboratorium." ?>
                </p>

                <?php if ($success): ?>
                    <div class="logbook-alert success">
                        Laporan logbook berhasil disimpan.
                    </div>
                <?php endif; ?>

                <?php if ($error !== ""): ?>
                    <div class="logbook-alert error"><?= e($error) ?></div>
                <?php endif; ?>

                <section class="logbook-card">
                    <div class="booking-summary">
                        <h3>Informasi Booking</h3>
                        <div class="booking-meta">
                            <div>
                                <span>Laboratorium</span>
                                <strong><?= e($booking["nama_lab"]) ?></strong>
                            </div>
                            <div>
                                <span>Tanggal</span>
                                <strong><?= e($tanggal) ?></strong>
                            </div>
                            <div>
                                <span>Waktu</span>
                                <strong><?= e($jamMulai . " - " . $jamSelesai) ?></strong>
                            </div>
                            <div>
                                <span>Keperluan</span>
                                <strong><?= e($booking["keperluan"] ?: "-") ?></strong>
                            </div>
                        </div>
                    </div>

                    <?php if ($isView): ?>
                        <div class="logbook-field">
                            <label>Uraian Kegiatan</label>
                            <div class="readonly-content"><?= e($existingLogbook["uraian_kegiatan"]) ?></div>
                        </div>
                        <div class="logbook-field">
                            <label>Hasil Kegiatan</label>
                            <div class="readonly-content"><?= e($existingLogbook["hasil_kegiatan"]) ?></div>
                        </div>
                        <div class="logbook-field">
                            <label>Kendala / Catatan</label>
                            <div class="readonly-content"><?= e($existingLogbook["kendala"] ?: "Tidak ada kendala.") ?></div>
                        </div>
                        <p style="font-size:13px;color:#777;">
                            Dikirim pada <?= e(date("d M Y, H:i", strtotime((string) $existingLogbook["created_at"]))) ?> WIB.
                        </p>
                    <?php elseif (!$isApproved): ?>
                        <div class="logbook-alert error">
                            Booking ini belum disetujui Admin. Formulir logbook akan tersedia setelah status booking menjadi Disetujui.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="">
                            <input type="hidden" name="booking_id" value="<?= $bookingId ?>">
                            <input type="hidden" name="csrf_token" value="<?= e($_SESSION["csrf_logbook"]) ?>">

                            <div class="logbook-field">
                                <label for="uraian_kegiatan">Uraian Kegiatan <span style="color:#d33">*</span></label>
                                <textarea id="uraian_kegiatan" name="uraian_kegiatan" required placeholder="Jelaskan kegiatan yang dilakukan selama menggunakan laboratorium..."><?= e($_POST["uraian_kegiatan"] ?? "") ?></textarea>
                            </div>

                            <div class="logbook-field">
                                <label for="hasil_kegiatan">Hasil Kegiatan <span style="color:#d33">*</span></label>
                                <textarea id="hasil_kegiatan" name="hasil_kegiatan" required placeholder="Tuliskan hasil yang diperoleh dari kegiatan..."><?= e($_POST["hasil_kegiatan"] ?? "") ?></textarea>
                            </div>

                            <div class="logbook-field">
                                <label for="kendala">Kendala / Catatan (Opsional)</label>
                                <textarea id="kendala" name="kendala" placeholder="Tuliskan kendala atau catatan tambahan jika ada..."><?= e($_POST["kendala"] ?? "") ?></textarea>
                            </div>

                            <div class="logbook-actions">
                                <a href="jadwal.php" class="logbook-btn secondary">Kembali</a>
                                <button type="submit" class="logbook-btn primary">Kirim Logbook</button>
                            </div>
                        </form>
                    <?php endif; ?>

                    <?php if ($isView): ?>
                        <div class="logbook-actions">
                            <a href="jadwal.php" class="logbook-btn secondary">Kembali ke Jadwal</a>
                        </div>
                    <?php endif; ?>
                </section>
            </div>
        </main>
    </div>
</div>
<script src="../assets/js/main.js"></script>
</body>
</html>
