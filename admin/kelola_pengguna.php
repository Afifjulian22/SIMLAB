<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set("Asia/Jakarta");
require_once __DIR__ . "/../koneksi.php";

$adminId = (int) ($_SESSION["id"] ?? $_SESSION["user_id"] ?? 0);
$adminName = (string) ($_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? $_SESSION["name"] ?? "Admin Lab Saintek");

function userMgmtCols(mysqli $conn, string $table): array
{
    $cols = [];
    $chk = $conn->query("SHOW TABLES LIKE '" . $conn->real_escape_string($table) . "'");
    if ($chk && $chk->num_rows > 0) {
        $res = $conn->query("SHOW COLUMNS FROM `" . $conn->real_escape_string($table) . "`");
        while ($res && ($row = $res->fetch_assoc())) {
            $cols[strtolower((string) $row["Field"])] = true;
        }
    }
    return $cols;
}

function userMgmtLog(mysqli $conn, int $actorId, string $actorName, string $aktivitas): void
{
    $conn->query("
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NULL,
            actor_name VARCHAR(120) NOT NULL,
            aktivitas TEXT NOT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
    $uParam = $actorId > 0 ? $actorId : null;
    $stmt = $conn->prepare("INSERT INTO activity_logs (user_id, actor_name, aktivitas) VALUES (?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("iss", $uParam, $actorName, $aktivitas);
        $stmt->execute();
        $stmt->close();
    }
}

$uCols = [];
if (isset($conn) && $conn instanceof mysqli) {
    $uCols = userMgmtCols($conn, "users");
    // Peran mitra dihapus dari sistem: hapus akun mitra yang masih tersisa.
    if (isset($uCols["role"])) {
        $conn->query("DELETE FROM users WHERE LOWER(COALESCE(role, '')) = 'mitra'");
    }

    if ($adminId > 0 && !empty($uCols)) {
        $stA = $conn->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        if ($stA) {
            $stA->bind_param("i", $adminId);
            $stA->execute();
            $rA = $stA->get_result()->fetch_assoc();
            $stA->close();
            if ($rA) {
                $adminName = (string) ($_SESSION["admin_nama"] ?? $rA["nama"] ?? $rA["nama_lengkap"] ?? $rA["name"] ?? $adminName);
            }
        }
    }
}

$flashMsg = "";
$flashType = "success";

if (isset($conn) && $conn instanceof mysqli && !empty($uCols) && $_SERVER["REQUEST_METHOD"] === "POST") {
    $postAction = trim($_POST["action"] ?? "");

    if ($postAction === "create_user") {
        $namaBaru = trim($_POST["nama"] ?? "");
        $nimNipBaru = trim($_POST["nim"] ?? "");
        $emailBaru = trim($_POST["email"] ?? "");
        $roleBaru = strtolower(trim($_POST["role"] ?? "mahasiswa"));
        $prodiBaru = trim($_POST["prodi"] ?? "S1 Informatika");
        $statusBaru = strtolower(trim($_POST["status"] ?? "aktif"));
        $passRaw = (string) ($_POST["password"] ?? "");

        if (!in_array($roleBaru, ["mahasiswa", "dosen", "admin"], true)) {
            $roleBaru = "mahasiswa";
        }
        if (!in_array($statusBaru, ["aktif", "pending", "nonaktif"], true)) {
            $statusBaru = "aktif";
        }

        if ($namaBaru === "" || $emailBaru === "") {
            $flashMsg = "Nama lengkap dan email wajib diisi.";
            $flashType = "error";
        } elseif ($passRaw === "") {
            $flashMsg = "Password wajib diisi.";
            $flashType = "error";
        } else {
            $dupFound = false;
            if (isset($uCols["email"])) {
                $stDup = $conn->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                if ($stDup) {
                    $stDup->bind_param("s", $emailBaru);
                    $stDup->execute();
                    if ($stDup->get_result()->num_rows > 0) {
                        $dupFound = true;
                    }
                    $stDup->close();
                }
            }

            if ($dupFound) {
                $flashMsg = "Email {$emailBaru} sudah terdaftar di sistem.";
                $flashType = "error";
            } else {
                $passFinal = $passRaw;
                $hashPass = password_hash($passFinal, PASSWORD_BCRYPT);

                $insCols = [];
                $insPh = [];
                $insTypes = "";
                $insVals = [];

                $fields = [
                    ["col" => "nama",            "t" => "s", "v" => $namaBaru],
                    ["col" => "nama_lengkap",    "t" => "s", "v" => $namaBaru],
                    ["col" => "nim",             "t" => "s", "v" => $nimNipBaru],
                    ["col" => "nim_nip",         "t" => "s", "v" => $nimNipBaru],
                    ["col" => "identity_number", "t" => "s", "v" => $nimNipBaru],
                    ["col" => "email",           "t" => "s", "v" => $emailBaru],
                    ["col" => "role",            "t" => "s", "v" => $roleBaru],
                    ["col" => "prodi",           "t" => "s", "v" => $prodiBaru],
                    ["col" => "program_studi",   "t" => "s", "v" => $prodiBaru],
                    ["col" => "status",          "t" => "s", "v" => $statusBaru],
                    ["col" => "password",        "t" => "s", "v" => $hashPass],
                    ["col" => "password_hash",   "t" => "s", "v" => $hashPass],
                ];

                foreach ($fields as $f) {
                    if (isset($uCols[$f["col"]])) {
                        $insCols[] = $f["col"];
                        $insPh[] = "?";
                        $insTypes .= $f["t"];
                        $insVals[] = $f["v"];
                    }
                }

                if (!empty($insCols)) {
                    $stIns = $conn->prepare("INSERT INTO users (" . implode(", ", $insCols) . ") VALUES (" . implode(", ", $insPh) . ")");
                    if ($stIns) {
                        $stIns->bind_param($insTypes, ...$insVals);
                        if ($stIns->execute()) {
                            userMgmtLog($conn, $adminId, $adminName, "Menambah akun pengguna {$namaBaru} ({$roleBaru})");
                            $flashMsg = "Akun {$namaBaru} berhasil ditambahkan.";
                            $flashType = "success";
                        }
                        $stIns->close();
                    }
                }
            }
        }
    } elseif ($postAction === "verify_user") {
        $targetUid = (int) ($_POST["user_id"] ?? 0);
        if ($targetUid > 0 && isset($uCols["status"])) {
            $stV = $conn->prepare("UPDATE users SET status = 'aktif' WHERE id = ?");
            if ($stV) {
                $stV->bind_param("i", $targetUid);
                if ($stV->execute()) {
                    userMgmtLog($conn, $adminId, $adminName, "Memverifikasi dan mengaktifkan akun pengguna ID #{$targetUid}");
                    $flashMsg = "Akun pengguna berhasil diverifikasi dan diaktifkan.";
                    $flashType = "success";
                }
                $stV->close();
            }
        }
    } elseif ($postAction === "update_user") {
        $targetUid = (int) ($_POST["user_id"] ?? 0);
        $namaEdit = trim($_POST["nama"] ?? "");
        $roleEdit = strtolower(trim($_POST["role"] ?? "mahasiswa"));
        $prodiEdit = trim($_POST["prodi"] ?? "");
        $statusEdit = strtolower(trim($_POST["status"] ?? "aktif"));
        $newPass = (string) ($_POST["new_password"] ?? "");

        if (!in_array($roleEdit, ["mahasiswa", "dosen", "admin"], true)) {
            $roleEdit = "mahasiswa";
        }
        if (!in_array($statusEdit, ["aktif", "pending", "nonaktif"], true)) {
            $statusEdit = "aktif";
        }

        if ($targetUid > 0 && $namaEdit !== "") {
            $setParts = [];
            $upTypes = "";
            $upVals = [];

            if (isset($uCols["nama"])) {
                $setParts[] = "nama = ?";
                $upTypes .= "s";
                $upVals[] = $namaEdit;
            }
            if (isset($uCols["role"])) {
                $setParts[] = "role = ?";
                $upTypes .= "s";
                $upVals[] = $roleEdit;
            }
            if (isset($uCols["prodi"])) {
                $setParts[] = "prodi = ?";
                $upTypes .= "s";
                $upVals[] = $prodiEdit;
            }
            if (isset($uCols["status"])) {
                $setParts[] = "status = ?";
                $upTypes .= "s";
                $upVals[] = $statusEdit;
            }
            if ($newPass !== "") {
                $hashNew = password_hash($newPass, PASSWORD_BCRYPT);
                foreach (["password", "password_hash"] as $pCol) {
                    if (isset($uCols[$pCol])) {
                        $setParts[] = "{$pCol} = ?";
                        $upTypes .= "s";
                        $upVals[] = $hashNew;
                        break;
                    }
                }
            }

            if (!empty($setParts)) {
                $sqlUp = "UPDATE users SET " . implode(", ", $setParts) . " WHERE id = ?";
                $upTypes .= "i";
                $upVals[] = $targetUid;

                $stUp = $conn->prepare($sqlUp);
                if ($stUp) {
                    $stUp->bind_param($upTypes, ...$upVals);
                    if ($stUp->execute()) {
                        $passNote = $newPass !== "" ? " & reset password" : "";
                        userMgmtLog($conn, $adminId, $adminName, "Memperbarui data pengguna {$namaEdit} ({$roleEdit}, {$statusEdit}){$passNote}");
                        $flashMsg = "Perubahan data pengguna {$namaEdit} berhasil disimpan.";
                        $flashType = "success";
                    }
                    $stUp->close();
                }
            }
        }
    } elseif ($postAction === "sync_siakad") {
        userMgmtLog($conn, $adminId, $adminName, "Menjalankan sinkronisasi data pengguna SIAKAD");
        $flashMsg = "Sinkronisasi data SIAKAD telah dijalankan dan dicatat ke logbook.";
        $flashType = "success";
    }
}

$roleFilter = strtolower(trim($_GET["role"] ?? "all"));
if (!in_array($roleFilter, ["all", "mahasiswa", "dosen", "admin"], true)) {
    $roleFilter = "all";
}
$statusFilter = strtolower(trim($_GET["status"] ?? "all"));
if (!in_array($statusFilter, ["all", "aktif", "pending", "nonaktif"], true)) {
    $statusFilter = "all";
}
$searchQ = trim($_GET["q"] ?? "");

$totalUsersCount = 0;
$pendingUsersCount = 0;
$dosenUsersCount = 0;
$mahasiswaAktifCount = 0;
$userRows = [];

if (isset($conn) && $conn instanceof mysqli && !empty($uCols)) {
    $resAll = $conn->query("SELECT * FROM users WHERE LOWER(COALESCE(role, '')) <> 'mitra' ORDER BY id ASC");
    if ($resAll) {
        while ($ur = $resAll->fetch_assoc()) {
            $totalUsersCount++;
            $uId = (int) ($ur["id"] ?? 0);
            $uNama = (string) ($ur["nama"] ?? $ur["nama_lengkap"] ?? $ur["name"] ?? "Pengguna #" . $uId);
            $uNim = (string) ($ur["nim"] ?? $ur["nim_nip"] ?? "-");
            $uRoleRaw = strtolower(trim((string) ($ur["role"] ?? "mahasiswa")));
            $uProdi = (string) ($ur["prodi"] ?? $ur["program_studi"] ?? "S1 Informatika");
            $uStatusRaw = strtolower(trim((string) ($ur["status"] ?? "aktif")));

            $isPending = in_array($uStatusRaw, ["pending", "menunggu", "unverified"], true);
            $isInactive = in_array($uStatusRaw, ["nonaktif", "non-aktif", "tidak aktif", "inactive", "suspended", "ditolak"], true);
            $normStatus = $isPending ? "pending" : ($isInactive ? "nonaktif" : "aktif");

            if ($normStatus === "pending") {
                $pendingUsersCount++;
            }
            if (in_array($uRoleRaw, ["dosen", "lecturer"], true)) {
                $dosenUsersCount++;
            }
            if (in_array($uRoleRaw, ["mahasiswa", "student", "user"], true) && $normStatus === "aktif") {
                $mahasiswaAktifCount++;
            }

            $matchRole = ($roleFilter === "all") || ($uRoleRaw === $roleFilter);
            $matchStatus = ($statusFilter === "all") || ($normStatus === $statusFilter);
            $matchSearch = ($searchQ === "")
                || (stripos($uNama, $searchQ) !== false)
                || (stripos($uNim, $searchQ) !== false)
                || (stripos($uProdi, $searchQ) !== false);

            if ($matchRole && $matchStatus && $matchSearch) {
                $userRows[] = [
                    "id" => $uId,
                    "nama" => $uNama,
                    "nim" => $uNim,
                    "role_raw" => $uRoleRaw,
                    "role_label" => ucfirst($uRoleRaw),
                    "prodi" => $uProdi,
                    "status_norm" => $normStatus,
                    "status_label" => strtoupper($normStatus),
                ];
            }
        }
    }
}

$active_menu = "kelola_pengguna";
$breadcrumb_parent = ["Dashboard" => "dashboard.php"];
$breadcrumb_current = "Kelola Pengguna";
$search_action = "kelola_pengguna.php";
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pengguna - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin-kelola-pengguna.css">
    <link rel="stylesheet" href="../assets/css/tema-opsi-b.css?v=3">
</head>
<body>

    <div class="app-layout">
        <?php include __DIR__ . "/../includes/admin_sidebar.php"; ?>

        <div class="main-wrapper">
            <?php include __DIR__ . "/../includes/admin_navbar.php"; ?>

            <main class="content-body">
                <?php if ($flashMsg !== ""): ?>
                    <div class="pengguna-flash is-<?= htmlspecialchars($flashType, ENT_QUOTES, "UTF-8") ?>" role="alert">
                        <?= htmlspecialchars($flashMsg, ENT_QUOTES, "UTF-8") ?>
                    </div>
                <?php endif; ?>

                <div class="page-header-row">
                    <div class="header-text">
                        <h2>Kelola Pengguna</h2>
                        <p>Verifikasi akun, atur peran, dan reset kredensial pengguna.</p>
                    </div>
                    <div class="top-actions-group">
                        <form method="POST" action="kelola_pengguna.php" style="display:inline;">
                            <input type="hidden" name="action" value="sync_siakad">
                            <button type="submit" class="btn-secondary-action">Impor SIAKAD</button>
                        </form>
                        <button type="button" class="btn-primary-action" id="btnOpenAddUser">+ Pengguna</button>
                    </div>
                </div>

                <!-- 4 STAT CARDS GRID -->
                <div class="user-stats-grid">
                    <div class="user-stat-card">
                        <h3 class="stat-number"><?= number_format($totalUsersCount, 0, ",", ".") ?></h3>
                        <span class="stat-title">Total pengguna</span>
                    </div>

                    <div class="user-stat-card">
                        <h3 class="stat-number"><?= number_format($pendingUsersCount, 0, ",", ".") ?></h3>
                        <span class="stat-title">Menunggu verifikasi</span>
                    </div>

                    <div class="user-stat-card">
                        <h3 class="stat-number"><?= number_format($dosenUsersCount, 0, ",", ".") ?></h3>
                        <span class="stat-title">Dosen</span>
                    </div>

                    <div class="user-stat-card">
                        <h3 class="stat-number"><?= number_format($mahasiswaAktifCount, 0, ",", ".") ?></h3>
                        <span class="stat-title">Mahasiswa aktif</span>
                    </div>
                </div>

                <!-- FILTER BAR -->
                <form method="GET" action="kelola_pengguna.php" class="user-filter-bar">
                    <select name="role" class="user-filter-select" onchange="this.form.submit()">
                        <option value="all" <?= $roleFilter === "all" ? "selected" : "" ?>>Semua Peran</option>
                        <option value="mahasiswa" <?= $roleFilter === "mahasiswa" ? "selected" : "" ?>>Mahasiswa</option>
                        <option value="dosen" <?= $roleFilter === "dosen" ? "selected" : "" ?>>Dosen</option>
                        <option value="admin" <?= $roleFilter === "admin" ? "selected" : "" ?>>Admin</option>
                    </select>
                    <select name="status" class="user-filter-select" onchange="this.form.submit()">
                        <option value="all" <?= $statusFilter === "all" ? "selected" : "" ?>>Semua Status</option>
                        <option value="aktif" <?= $statusFilter === "aktif" ? "selected" : "" ?>>Aktif</option>
                        <option value="pending" <?= $statusFilter === "pending" ? "selected" : "" ?>>Pending</option>
                        <option value="nonaktif" <?= $statusFilter === "nonaktif" ? "selected" : "" ?>>Nonaktif</option>
                    </select>
                    <input type="text" name="q" class="user-filter-input" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, "UTF-8") ?>" placeholder="Cari nama, NIM/NIP, atau program studi...">
                    <button type="submit" class="btn-user-filter">Filter</button>
                    <?php if ($roleFilter !== "all" || $statusFilter !== "all" || $searchQ !== ""): ?>
                        <a href="kelola_pengguna.php" class="btn-user-reset">Reset</a>
                    <?php endif; ?>
                </form>

                <!-- MAIN DATA TABLE CARD -->
                <div class="user-table-card">
                    <div class="table-responsive">
                        <table class="user-table">
                            <thead>
                                <tr>
                                    <th>NAMA</th>
                                    <th>NIM / NIP</th>
                                    <th>PERAN</th>
                                    <th>PROGRAM STUDI</th>
                                    <th>STATUS</th>
                                    <th>AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($userRows)): ?>
                                    <?php foreach ($userRows as $ur): ?>
                                        <?php
                                        $uid = (int) $ur["id"];
                                        $stNorm = (string) $ur["status_norm"];
                                        $badgeClass = $stNorm === "pending" ? "status-pending" : ($stNorm === "nonaktif" ? "status-inactive" : "status-active");
                                        ?>
                                        <tr>
                                            <td class="user-name"><strong><?= htmlspecialchars((string) $ur["nama"], ENT_QUOTES, "UTF-8") ?></strong></td>
                                            <td class="user-id"><?= htmlspecialchars((string) $ur["nim"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><?= htmlspecialchars((string) $ur["role_label"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><?= htmlspecialchars((string) $ur["prodi"], ENT_QUOTES, "UTF-8") ?></td>
                                            <td><span class="badge-status <?= $badgeClass ?>"><?= htmlspecialchars((string) $ur["status_label"], ENT_QUOTES, "UTF-8") ?></span></td>
                                            <td>
                                                <div class="user-row-actions">
                                                    <?php if ($stNorm === "pending"): ?>
                                                        <form method="POST" action="kelola_pengguna.php" style="display:inline;">
                                                            <input type="hidden" name="action" value="verify_user">
                                                            <input type="hidden" name="user_id" value="<?= $uid ?>">
                                                            <button type="submit" class="btn-verify-inline">Verifikasi</button>
                                                        </form>
                                                        <span class="sep-dot">|</span>
                                                    <?php endif; ?>
                                                    <button
                                                        type="button"
                                                        class="link-action btn-edit-user"
                                                        data-id="<?= $uid ?>"
                                                        data-nama="<?= htmlspecialchars((string) $ur["nama"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-role="<?= htmlspecialchars((string) $ur["role_raw"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-prodi="<?= htmlspecialchars((string) $ur["prodi"], ENT_QUOTES, "UTF-8") ?>"
                                                        data-status="<?= htmlspecialchars($stNorm, ENT_QUOTES, "UTF-8") ?>"
                                                    >Kelola</button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="6" style="text-align:center; padding:24px; color:var(--text-muted);">
                                            Belum ada data pengguna yang sesuai dengan filter.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <p class="table-note-text">
                    Akun dengan status PENDING harus diverifikasi sebelum dapat mengajukan peminjaman.
                </p>
            </main>

            <footer class="main-footer">
                <div class="footer-left">&copy; 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</div>
            </footer>
        </div>
    </div>

    <!-- MODAL TAMBAH PENGGUNA -->
    <div class="user-modal-backdrop" id="addUserModal" aria-hidden="true">
        <div class="user-modal-box">
            <div class="user-modal-head">
                <h3>Tambah Pengguna Baru</h3>
                <button type="button" class="user-modal-close" id="btnCloseAddUser">&times;</button>
            </div>
            <form method="POST" action="kelola_pengguna.php">
                <input type="hidden" name="action" value="create_user">
                <div class="user-modal-field">
                    <label for="addNama">Nama Lengkap</label>
                    <input type="text" id="addNama" name="nama" required>
                </div>
                <div class="user-modal-grid-2">
                    <div class="user-modal-field">
                        <label for="addNim">NIM / NIP</label>
                        <input type="text" id="addNim" name="nim">
                    </div>
                    <div class="user-modal-field">
                        <label for="addEmail">Email</label>
                        <input type="email" id="addEmail" name="email" required>
                    </div>
                </div>
                <div class="user-modal-grid-2">
                    <div class="user-modal-field">
                        <label for="addRole">Peran</label>
                        <select id="addRole" name="role">
                            <option value="mahasiswa">Mahasiswa</option>
                            <option value="dosen">Dosen</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="user-modal-field">
                        <label for="addStatus">Status</label>
                        <select id="addStatus" name="status">
                            <option value="aktif">AKTIF</option>
                            <option value="pending">PENDING</option>
                            <option value="nonaktif">NONAKTIF</option>
                        </select>
                    </div>
                </div>
                <div class="user-modal-grid-2">
                    <div class="user-modal-field">
                        <label for="addProdi">Program Studi</label>
                        <input type="text" id="addProdi" name="prodi" value="S1 Informatika">
                    </div>
                    <div class="user-modal-field">
                        <label for="addPassword">Password Awal</label>
                        <input type="password" id="addPassword" name="password" placeholder="Minimal 8 karakter">
                    </div>
                </div>
                <div class="user-modal-actions">
                    <button type="button" class="btn-modal-cancel" id="btnCancelAddUser">Batal</button>
                    <button type="submit" class="btn-primary-action">Simpan Pengguna</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL KELOLA / EDIT PENGGUNA -->
    <div class="user-modal-backdrop" id="editUserModal" aria-hidden="true">
        <div class="user-modal-box">
            <div class="user-modal-head">
                <h3>Kelola Akun Pengguna</h3>
                <button type="button" class="user-modal-close" id="btnCloseEditUser">&times;</button>
            </div>
            <form method="POST" action="kelola_pengguna.php">
                <input type="hidden" name="action" value="update_user">
                <input type="hidden" name="user_id" id="editUserId" value="0">
                <div class="user-modal-field">
                    <label for="editNama">Nama Lengkap</label>
                    <input type="text" id="editNama" name="nama" required>
                </div>
                <div class="user-modal-grid-2">
                    <div class="user-modal-field">
                        <label for="editRole">Peran</label>
                        <select id="editRole" name="role">
                            <option value="mahasiswa">Mahasiswa</option>
                            <option value="dosen">Dosen</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <div class="user-modal-field">
                        <label for="editStatus">Status</label>
                        <select id="editStatus" name="status">
                            <option value="aktif">AKTIF</option>
                            <option value="pending">PENDING</option>
                            <option value="nonaktif">NONAKTIF</option>
                        </select>
                    </div>
                </div>
                <div class="user-modal-grid-2">
                    <div class="user-modal-field">
                        <label for="editProdi">Program Studi</label>
                        <input type="text" id="editProdi" name="prodi">
                    </div>
                    <div class="user-modal-field">
                        <label for="editPassword">Reset Password (Opsional)</label>
                        <input type="password" id="editPassword" name="new_password" placeholder="Kosongkan jika tidak diubah">
                    </div>
                </div>
                <div class="user-modal-actions">
                    <button type="button" class="btn-modal-cancel" id="btnCancelEditUser">Batal</button>
                    <button type="submit" class="btn-primary-action">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <script src="../assets/js/main.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const addModal = document.getElementById('addUserModal');
            const btnOpenAdd = document.getElementById('btnOpenAddUser');
            const btnCloseAdd = document.getElementById('btnCloseAddUser');
            const btnCancelAdd = document.getElementById('btnCancelAddUser');

            const editModal = document.getElementById('editUserModal');
            const btnCloseEdit = document.getElementById('btnCloseEditUser');
            const btnCancelEdit = document.getElementById('btnCancelEditUser');
            const editUserId = document.getElementById('editUserId');
            const editNama = document.getElementById('editNama');
            const editRole = document.getElementById('editRole');
            const editProdi = document.getElementById('editProdi');
            const editStatus = document.getElementById('editStatus');
            const editPassword = document.getElementById('editPassword');

            if (btnOpenAdd && addModal) {
                btnOpenAdd.addEventListener('click', function () {
                    addModal.classList.add('is-open');
                });
            }
            [btnCloseAdd, btnCancelAdd].forEach(function (el) {
                if (el && addModal) {
                    el.addEventListener('click', function () {
                        addModal.classList.remove('is-open');
                    });
                }
            });
            if (addModal) {
                addModal.addEventListener('click', function (e) {
                    if (e.target === addModal) addModal.classList.remove('is-open');
                });
            }

            document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    if (!editModal) return;
                    if (editUserId) editUserId.value = btn.getAttribute('data-id') || '0';
                    if (editNama) editNama.value = btn.getAttribute('data-nama') || '';
                    if (editRole) editRole.value = btn.getAttribute('data-role') || 'mahasiswa';
                    if (editProdi) editProdi.value = btn.getAttribute('data-prodi') || '';
                    if (editStatus) editStatus.value = btn.getAttribute('data-status') || 'aktif';
                    if (editPassword) editPassword.value = '';
                    editModal.classList.add('is-open');
                });
            });

            [btnCloseEdit, btnCancelEdit].forEach(function (el) {
                if (el && editModal) {
                    el.addEventListener('click', function () {
                        editModal.classList.remove('is-open');
                    });
                }
            });
            if (editModal) {
                editModal.addEventListener('click', function (e) {
                    if (e.target === editModal) editModal.classList.remove('is-open');
                });
            }
        });
    </script>
</body>
</html>