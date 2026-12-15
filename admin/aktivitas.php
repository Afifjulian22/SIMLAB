<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

/* =========================================
   HAPUS AKTIVITAS
========================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($conn) && $conn instanceof mysqli && aktivitasTableExists($conn, "activity_logs")) {
    $postAction = trim($_POST["action"] ?? "");

    if ($postAction === "delete_activity") {
        $logId = (int) ($_POST["log_id"] ?? 0);
        if ($logId > 0) {
            $stDel = $conn->prepare("DELETE FROM activity_logs WHERE id = ?");
            if ($stDel) {
                $stDel->bind_param("i", $logId);
                $stDel->execute();
                $stDel->close();
                $_SESSION["aktivitas_flash"] = "Aktivitas #{$logId} berhasil dihapus.";
            }
        }
        header("Location: aktivitas.php");
        exit;
    } elseif ($postAction === "delete_all_activities") {
        $conn->query("DELETE FROM activity_logs");
        $_SESSION["aktivitas_flash"] = "Seluruh riwayat aktivitas berhasil dihapus.";
        header("Location: aktivitas.php");
        exit;
    }
}

$aktivitasFlash = "";
if (!empty($_SESSION["aktivitas_flash"])) {
    $aktivitasFlash = (string) $_SESSION["aktivitas_flash"];
    unset($_SESSION["aktivitas_flash"]);
}

/* =========================================
   KONFIGURASI HALAMAN
========================================= */

$active_menu = "aktivitas";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Riwayat Aktivitas";
$search_action = "aktivitas.php";
$perPage = 10;

$search = trim($_GET["q"] ?? "");
$filterPeran = trim($_GET["peran"] ?? "");
$waktuFilter = strtolower(trim($_GET["waktu"] ?? "terbaru"));
if (!in_array($waktuFilter, ["terbaru", "terlama"], true)) {
    $waktuFilter = "terbaru";
}
$orderDir = $waktuFilter === "terlama" ? "ASC" : "DESC";

$page = max(1, (int) ($_GET["page"] ?? 1));

/* =========================================
   FUNGSI BANTU
========================================= */

function aktivitasTableExists(mysqli $conn, string $table): bool
{
    $table = $conn->real_escape_string($table);
    $result = $conn->query("SHOW TABLES LIKE '$table'");

    return $result && $result->num_rows > 0;
}

function aktivitasGetPeran(
    string $role,
    int $userId,
    string $actorName
): string {
    $role = strtolower(trim($role));
    $actorName = strtolower(trim($actorName));

    if (in_array($role, ["admin", "administrator"], true)) {
        return "Admin";
    }

    if (in_array($role, ["dosen", "lecturer", "dosen_tetap"], true)) {
        return "Dosen";
    }

    // Aktivitas lama yang belum memiliki user_id.
    if (
        $userId <= 0 &&
        (
            strpos($actorName, "admin") !== false ||
            strpos($actorName, "administrator") !== false
        )
    ) {
        return "Admin";
    }

    return "Mahasiswa";
}

function aktivitasBindParams(
    mysqli_stmt $stmt,
    string $types,
    array &$params
): void {
    if ($types === "" || empty($params)) {
        return;
    }

    $bind = [$types];

    foreach ($params as &$value) {
        $bind[] = &$value;
    }

    call_user_func_array([$stmt, "bind_param"], $bind);
}

function aktivitasFormatTanggal(?string $tanggal): string
{
    if (!$tanggal) {
        return "-";
    }

    $timestamp = strtotime($tanggal);

    if (!$timestamp) {
        return htmlspecialchars($tanggal);
    }

    return date("d/m/Y H:i", $timestamp);
}

function aktivitasPageUrl(int $page): string
{
    $query = $_GET;
    $query["page"] = $page;

    return "?" . http_build_query($query);
}

/* =========================================
   VALIDASI DATABASE
========================================= */

if (!isset($conn) || !($conn instanceof mysqli)) {
    die("Koneksi database tidak ditemukan. Periksa koneksi.php.");
}

if (!aktivitasTableExists($conn, "activity_logs")) {
    die("Tabel activity_logs belum tersedia.");
}

if (!aktivitasTableExists($conn, "users")) {
    die("Tabel users belum tersedia.");
}

/* =========================================
   STATISTIK AKTIVITAS
========================================= */

$sqlStats = "
    SELECT
        COUNT(*) AS total,

        SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(u.role, '')))
                    IN ('admin', 'administrator')
                THEN 1

                WHEN al.user_id IS NULL
                    AND LOWER(COALESCE(al.actor_name, ''))
                    LIKE '%admin%'
                THEN 1

                ELSE 0
            END
        ) AS total_admin,

        SUM(
            CASE
                WHEN LOWER(TRIM(COALESCE(u.role, '')))
                    IN ('admin', 'administrator')
                THEN 0

                WHEN al.user_id IS NULL
                    AND LOWER(COALESCE(al.actor_name, ''))
                    LIKE '%admin%'
                THEN 0

                ELSE 1
            END
        ) AS total_pengguna

    FROM activity_logs al
    LEFT JOIN users u ON al.user_id = u.id
";

$statsResult = $conn->query($sqlStats);
$stats = $statsResult ? $statsResult->fetch_assoc() : [];

$totalAktivitas = (int) ($stats["total"] ?? 0);
$totalAdmin = (int) ($stats["total_admin"] ?? 0);
$totalPengguna = (int) ($stats["total_pengguna"] ?? 0);

/* =========================================
   DATA PILIHAN FILTER PELAKU
========================================= */

$daftarNama = [];

$resultNama = $conn->query("
    SELECT DISTINCT actor_name
    FROM activity_logs
    WHERE actor_name IS NOT NULL
      AND actor_name <> ''
    ORDER BY actor_name ASC
");

if ($resultNama) {
    while ($row = $resultNama->fetch_assoc()) {
        $daftarNama[] = $row["actor_name"];
    }
}

/* =========================================
   FILTER DATA AKTIVITAS
========================================= */

$where = [];
$params = [];
$types = "";

if ($search !== "") {
    $where[] = "(
        al.actor_name LIKE ?
        OR al.aktivitas LIKE ?
        OR CAST(al.id AS CHAR) LIKE ?
    )";

    $keyword = "%" . $search . "%";

    $params[] = $keyword;
    $params[] = $keyword;
    $params[] = $keyword;

    $types .= "sss";
}

/* =========================================
   FILTER JENIS PELAKU
========================================= */

if ($filterPeran === "admin") {
    $where[] = "(
        LOWER(TRIM(COALESCE(u.role, '')))
            IN ('admin', 'administrator')

        OR (
            al.user_id IS NULL
            AND LOWER(COALESCE(al.actor_name, ''))
                LIKE '%admin%'
        )
    )";

} elseif ($filterPeran === "dosen") {
    $where[] = "LOWER(TRIM(COALESCE(u.role, ''))) IN ('dosen', 'lecturer', 'dosen_tetap')";

} elseif ($filterPeran === "mahasiswa") {
    $where[] = "(
        (
            LOWER(TRIM(COALESCE(u.role, '')))
                NOT IN ('admin', 'administrator', 'dosen', 'lecturer', 'dosen_tetap')
            OR u.role IS NULL
        )

        AND NOT (
            al.user_id IS NULL
            AND LOWER(COALESCE(al.actor_name, ''))
                LIKE '%admin%'
        )
    )";
}

$whereSQL = !empty($where)
    ? "WHERE " . implode(" AND ", $where)
    : "";

/* =========================================
   HITUNG JUMLAH DATA
========================================= */

$sqlCount = "
    SELECT COUNT(*) AS total
    FROM activity_logs al
    LEFT JOIN users u ON al.user_id = u.id
    $whereSQL
";

$stmtCount = $conn->prepare($sqlCount);

aktivitasBindParams(
    $stmtCount,
    $types,
    $params
);

$stmtCount->execute();

$countResult = $stmtCount->get_result()->fetch_assoc();

$totalData = (int) ($countResult["total"] ?? 0);
$totalPages = max(1, (int) ceil($totalData / $perPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $perPage;

/* =========================================
   AMBIL DATA AKTIVITAS
========================================= */

$sqlData = "
    SELECT
        al.id,
        al.user_id,
        al.actor_name,
        al.aktivitas,
        al.created_at,
        u.nama AS user_name,
        u.role AS user_role

    FROM activity_logs al

    LEFT JOIN users u
        ON al.user_id = u.id

    $whereSQL

    ORDER BY al.created_at $orderDir, al.id $orderDir

    LIMIT ? OFFSET ?
";

$dataParams = $params;
$dataTypes = $types . "ii";

$dataParams[] = $perPage;
$dataParams[] = $offset;

$stmtData = $conn->prepare($sqlData);

aktivitasBindParams(
    $stmtData,
    $dataTypes,
    $dataParams
);

$stmtData->execute();

$dataResult = $stmtData->get_result();

$aktivitasList = [];

while ($row = $dataResult->fetch_assoc()) {

    $row["peran_aktivitas"] = aktivitasGetPeran(
        $row["user_role"] ?? "",
        (int) ($row["user_id"] ?? 0),
        $row["actor_name"] ?? ""
    );

    $aktivitasList[] = $row;
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Riwayat Aktivitas | SIMLAB SAINTEK</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-logbook.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">

    <style>
        /* =====================================
           STATISTIK
        ===================================== */

        .aktivitas-stats-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 18px;
            margin-bottom: 24px;
        }

        .aktivitas-stat-card {
            background: #fff;
            border: 1px solid #e9e9e9;
            border-radius: 14px;
            padding: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            min-width: 0;
        }

        .aktivitas-stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
            background: #fff4d6;
            color: #d99c00;
            flex-shrink: 0;
        }

        .aktivitas-stat-icon.admin {
            background: #e8efff;
            color: #4169c9;
        }

        .aktivitas-stat-icon.pengguna {
            background: #e6f7ed;
            color: #23945b;
        }

        .aktivitas-stat-info small {
            color: #777;
            font-size: 13px;
            display: block;
            margin-bottom: 5px;
        }

        .aktivitas-stat-info strong {
            color: #222;
            font-size: 25px;
            font-weight: 700;
        }

        /* =====================================
           FILTER
        ===================================== */

        .aktivitas-filter-card,
        .aktivitas-table-card {
            background: #fff;
            border: 1px solid #e9e9e9;
            border-radius: 14px;
            padding: 20px;
            margin-bottom: 20px;
            min-width: 0;
            box-sizing: border-box;
        }

        .aktivitas-filter-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 16px;
            color: #222;
        }

        .aktivitas-filter-grid {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 12px;
            align-items: end;
        }

        .page-header-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .page-header-row h1 {
            font-size: 22px;
            margin: 0 0 4px 0;
        }

        .aktivitas-table td:last-child {
            text-align: center;
            width: 70px;
        }

        .aktivitas-filter-group {
            min-width: 0;
        }

        .aktivitas-filter-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #555;
            margin-bottom: 7px;
        }

        .aktivitas-filter-group input,
        .aktivitas-filter-group select {
            width: 100%;
            height: 40px;
            padding: 8px 10px;
            border: 1px solid #ddd;
            border-radius: 8px;
            background: #fff;
            font-size: 13px;
            box-sizing: border-box;
            min-width: 0;
        }

        .aktivitas-btn {
            height: 40px;
            padding: 0 15px;
            border: none;
            border-radius: 8px;
            background: #f3af00;
            color: #222;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
        }

        .aktivitas-btn:hover {
            background: #d99c00;
        }

        .aktivitas-reset {
            display: inline-flex;
            height: 40px;
            padding: 0 13px;
            align-items: center;
            justify-content: center;
            border: 1px solid #ddd;
            border-radius: 8px;
            color: #555;
            text-decoration: none;
            font-size: 13px;
            white-space: nowrap;
            box-sizing: border-box;
        }

        /* =====================================
           TABEL
        ===================================== */

        .aktivitas-table-wrap {
            width: 100%;
            overflow-x: auto;
        }

        .aktivitas-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 750px;
        }

        .aktivitas-table th {
            background: #fafafa;
            color: #666;
            font-size: 12px;
            font-weight: 700;
            text-align: left;
            padding: 14px 12px;
            border-bottom: 1px solid #eee;
            white-space: nowrap;
        }

        .aktivitas-table td {
            padding: 15px 12px;
            border-bottom: 1px solid #eee;
            font-size: 13px;
            color: #444;
            vertical-align: middle;
        }

        .aktivitas-table tbody tr:hover {
            background: #fffdf7;
        }

        .aktivitas-id {
            color: #888;
            font-weight: 600;
        }

        .aktivitas-actor {
            font-weight: 700;
            color: #292929;
        }

        .aktivitas-role {
            display: inline-block;
            margin-top: 5px;
            font-size: 11px;
            color: #888;
        }

        .aktivitas-badge {
            display: inline-block;
            padding: 6px 11px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 700;
            white-space: nowrap;
        }

        .aktivitas-badge.admin {
            color: #3158a8;
            background: #eaf0ff;
        }

        .aktivitas-badge.mahasiswa {
            color: #21804e;
            background: #e8f7ee;
        }

        .aktivitas-badge.dosen {
            color: #8b5cf6;
            background: #f3e8ff;
        }

        .aktivitas-description {
            max-width: 450px;
            line-height: 1.6;
            overflow-wrap: anywhere;
        }

        .aktivitas-empty {
            text-align: center;
            padding: 45px 15px !important;
            color: #999 !important;
        }

        .aktivitas-empty i {
            display: block;
            font-size: 32px;
            margin-bottom: 12px;
            color: #ccc;
        }

        /* =====================================
           PAGINATION
        ===================================== */

        .aktivitas-pagination {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        .aktivitas-pagination-info {
            font-size: 13px;
            color: #777;
        }

        .aktivitas-pagination-links {
            display: flex;
            gap: 6px;
            align-items: center;
        }

        .aktivitas-pagination-links a,
        .aktivitas-pagination-links span {
            min-width: 34px;
            height: 34px;
            padding: 0 9px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #e5e5e5;
            border-radius: 7px;
            color: #555;
            text-decoration: none;
            font-size: 12px;
            box-sizing: border-box;
        }

        .aktivitas-pagination-links .active {
            background: #f3af00;
            border-color: #f3af00;
            color: #222;
            font-weight: 700;
        }

        .aktivitas-pagination-links .disabled {
            opacity: .4;
            pointer-events: none;
        }

        /* =====================================
           RESPONSIVE
        ===================================== */

        @media (max-width: 1100px) {
            .aktivitas-filter-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 700px) {
            .aktivitas-stats-grid {
                grid-template-columns: 1fr;
            }

            .aktivitas-filter-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 450px) {
            .aktivitas-filter-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Tombol hapus aktivitas */
        .btn-delete-all-aktivitas {
            height: 38px;
            padding: 0 14px;
            border: 1px solid #fecaca;
            border-radius: 8px;
            background: #fff7f7;
            color: #dc2626;
            font-size: 12.5px;
            font-weight: 800;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
        }

        .btn-delete-all-aktivitas:hover {
            background: #fee2e2;
        }

        .btn-delete-aktivitas {
            width: 30px;
            height: 30px;
            border: none;
            border-radius: 8px;
            background: #fef2f2;
            color: #dc2626;
            font-size: 12px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-delete-aktivitas:hover {
            background: #fee2e2;
        }
    </style>
</head>

<body>

<div class="app-layout">

    <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

    <div class="main-wrapper">

        <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

        <main class="content-body">

            <?php if ($aktivitasFlash !== ""): ?>
                <div class="kelola-flash is-success" role="alert" style="margin-bottom:16px;">
                    <?= htmlspecialchars($aktivitasFlash, ENT_QUOTES, "UTF-8") ?>
                </div>
            <?php endif; ?>

            <!-- HEADER HALAMAN -->

            <div class="page-header-row">
                <div>
                    <h1>Riwayat Aktivitas</h1>
                    <p>
                        Catatan aktivitas admin dan pengguna
                        dalam sistem SIMLAB SAINTEK.
                    </p>
                </div>

                <form method="POST" action="aktivitas.php" onsubmit="return confirm('Hapus seluruh riwayat aktivitas? Tindakan ini tidak dapat dibatalkan.');">
                    <input type="hidden" name="action" value="delete_all_activities">
                    <button type="submit" class="btn-delete-all-aktivitas">
                        <i class="fa-regular fa-trash-can"></i> Hapus Semua Aktivitas
                    </button>
                </form>
            </div>

            <!-- STATISTIK -->

            <div class="aktivitas-stats-grid">

                <div class="aktivitas-stat-card">
                    <div class="aktivitas-stat-icon">
                        <i class="fa-solid fa-clock-rotate-left"></i>
                    </div>

                    <div class="aktivitas-stat-info">
                        <small>Total Aktivitas</small>
                        <strong><?= number_format($totalAktivitas) ?></strong>
                    </div>
                </div>

                <div class="aktivitas-stat-card">
                    <div class="aktivitas-stat-icon admin">
                        <i class="fa-solid fa-user-shield"></i>
                    </div>

                    <div class="aktivitas-stat-info">
                        <small>Aktivitas Admin</small>
                        <strong><?= number_format($totalAdmin) ?></strong>
                    </div>
                </div>

                <div class="aktivitas-stat-card">
                    <div class="aktivitas-stat-icon pengguna">
                        <i class="fa-solid fa-users"></i>
                    </div>

                    <div class="aktivitas-stat-info">
                        <small>Aktivitas Pengguna</small>
                        <strong><?= number_format($totalPengguna) ?></strong>
                    </div>
                </div>

            </div>

            <!-- FILTER -->

            <div class="aktivitas-filter-card">

                <div class="aktivitas-filter-title">
                    <i class="fa-solid fa-filter"></i>
                    Filter Riwayat Aktivitas
                </div>

                <form method="GET">

                    <div class="aktivitas-filter-grid">

                        <div class="aktivitas-filter-group">
                            <label for="q">Cari Aktivitas</label>

                            <input
                                type="text"
                                name="q"
                                id="q"
                                placeholder="Cari nama atau aktivitas..."
                                value="<?= htmlspecialchars($search) ?>"
                            >
                        </div>

                        <div class="aktivitas-filter-group">
                            <label for="peran">Peran</label>

                            <select name="peran" id="peran" onchange="this.form.submit()">
                                <option value="">Semua Peran</option>

                                <option value="admin"
                                    <?= $filterPeran === "admin" ? "selected" : "" ?>>
                                    Admin
                                </option>

                                <option value="mahasiswa"
                                    <?= $filterPeran === "mahasiswa" ? "selected" : "" ?>>
                                    Mahasiswa
                                </option>

                                <option value="dosen"
                                    <?= $filterPeran === "dosen" ? "selected" : "" ?>>
                                    Dosen
                                </option>
                            </select>
                        </div>

                        <div class="aktivitas-filter-group">
                            <label for="waktu">Waktu</label>

                            <select name="waktu" id="waktu" onchange="this.form.submit()">
                                <option value="terbaru" <?= $waktuFilter === "terbaru" ? "selected" : "" ?>>Terbaru</option>
                                <option value="terlama" <?= $waktuFilter === "terlama" ? "selected" : "" ?>>Terlama</option>
                            </select>
                        </div>

                        <div style="display:flex; gap:7px; align-items:flex-end;">
                            <a
                                href="aktivitas.php"
                                class="aktivitas-reset"
                                title="Reset filter"
                            >
                                <i class="fa-solid fa-rotate-left"></i> Reset
                            </a>
                        </div>

                    </div>

                </form>

            </div>

            <!-- TABEL AKTIVITAS -->

            <div class="aktivitas-table-card">

                <div class="aktivitas-filter-title">
                    <i class="fa-solid fa-list"></i>
                    Daftar Riwayat Aktivitas
                </div>

                <div class="aktivitas-table-wrap">

                    <table class="aktivitas-table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>WAKTU & TANGGAL</th>
                                <th>NAMA</th>
                                <th>AKTIVITAS</th>
                                <th>PERAN</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php if (!empty($aktivitasList)): ?>

                            <?php foreach ($aktivitasList as $item): ?>

                                <?php
                                $peran = $item["peran_aktivitas"];

                                $badgeClass = $peran === "Admin"
                                    ? "admin"
                                    : ($peran === "Dosen" ? "dosen" : "mahasiswa");

                                $nama = $item["actor_name"]
                                    ?: "Tidak diketahui";
                                ?>

                                <tr>

                                    <td>
                                        <span class="aktivitas-id">
                                            #<?= (int) $item["id"] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= aktivitasFormatTanggal($item["created_at"]) ?>
                                    </td>

                                    <td>
                                        <div class="aktivitas-actor">
                                            <?= htmlspecialchars($nama) ?>
                                        </div>

                                        <?php if (!empty($item["user_role"])): ?>

                                            <span class="aktivitas-role">
                                                Role:
                                                <?= htmlspecialchars($item["user_role"]) ?>
                                            </span>

                                        <?php elseif (empty($item["user_id"])): ?>

                                            <span class="aktivitas-role">
                                                Aktivitas sistem
                                            </span>

                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <div class="aktivitas-description">
                                            <?= htmlspecialchars($item["aktivitas"] ?? "-") ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="aktivitas-badge <?= $badgeClass ?>">
                                            <?= htmlspecialchars($peran) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <form method="POST" action="aktivitas.php" onsubmit="return confirm('Hapus aktivitas #<?= (int) $item["id"] ?>?');">
                                            <input type="hidden" name="action" value="delete_activity">
                                            <input type="hidden" name="log_id" value="<?= (int) $item["id"] ?>">
                                            <button type="submit" class="btn-delete-aktivitas" title="Hapus aktivitas">
                                                <i class="fa-regular fa-trash-can"></i>
                                            </button>
                                        </form>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="6" class="aktivitas-empty">
                                    <i class="fa-solid fa-folder-open"></i>
                                    Tidak ada riwayat aktivitas yang ditemukan.
                                </td>
                            </tr>

                        <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- PAGINATION -->

                <div class="aktivitas-pagination">

                    <div class="aktivitas-pagination-info">

                        <?php
                        $mulai = $totalData > 0
                            ? $offset + 1
                            : 0;

                        $sampai = min(
                            $offset + $perPage,
                            $totalData
                        );
                        ?>

                        Menampilkan <?= $mulai ?>–<?= $sampai ?>
                        dari <?= number_format($totalData) ?> aktivitas

                    </div>

                    <?php if ($totalPages > 1): ?>

                        <div class="aktivitas-pagination-links">

                            <a
                                href="<?= htmlspecialchars(aktivitasPageUrl(max(1, $page - 1))) ?>"
                                class="<?= $page <= 1 ? "disabled" : "" ?>"
                                title="Halaman sebelumnya"
                            >
                                <i class="fa-solid fa-chevron-left"></i>
                            </a>

                            <?php
                            $startPage = max(1, $page - 2);
                            $endPage = min($totalPages, $page + 2);
                            ?>

                            <?php if ($startPage > 1): ?>

                                <a href="<?= htmlspecialchars(aktivitasPageUrl(1)) ?>">
                                    1
                                </a>

                                <?php if ($startPage > 2): ?>
                                    <span>...</span>
                                <?php endif; ?>

                            <?php endif; ?>

                            <?php for (
                                $i = $startPage;
                                $i <= $endPage;
                                $i++
                            ): ?>

                                <?php if ($i === $page): ?>

                                    <span class="active"><?= $i ?></span>

                                <?php else: ?>

                                    <a href="<?= htmlspecialchars(aktivitasPageUrl($i)) ?>">
                                        <?= $i ?>
                                    </a>

                                <?php endif; ?>

                            <?php endfor; ?>

                            <?php if ($endPage < $totalPages): ?>

                                <?php if ($endPage < $totalPages - 1): ?>
                                    <span>...</span>
                                <?php endif; ?>

                                <a href="<?= htmlspecialchars(aktivitasPageUrl($totalPages)) ?>">
                                    <?= $totalPages ?>
                                </a>

                            <?php endif; ?>

                            <a
                                href="<?= htmlspecialchars(aktivitasPageUrl(min($totalPages, $page + 1))) ?>"
                                class="<?= $page >= $totalPages ? "disabled" : "" ?>"
                                title="Halaman berikutnya"
                            >
                                <i class="fa-solid fa-chevron-right"></i>
                            </a>

                        </div>

                    <?php endif; ?>

                </div>

            </div>

        </main>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('q');
    if (!searchInput) return;

    let timer = null;
    searchInput.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(function () {
            searchInput.form.submit();
        }, 500);
    });
});
</script>

</body>
</html>
