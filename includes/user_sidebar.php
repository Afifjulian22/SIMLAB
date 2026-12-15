<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$active_menu = $active_menu ?? "dashboard";

$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);

$userName = $_SESSION["nama"] ?? "Pengunjung";
$userFoto = (string) ($_SESSION["foto_profil"] ?? "");

$roleLabels = [
    "mahasiswa" => "Mahasiswa",
    "dosen"     => "Dosen",
    "mitra"     => "Mitra",
    "user"      => "Mahasiswa",
];

$rawRole = strtolower(trim((string) ($_SESSION["role"] ?? "")));

$userRoleLabel = $isLoggedIn
    ? ($roleLabels[$rawRole] ?? ucfirst($rawRole))
    : "Pengunjung";

$loginUrl = "../login.php";
?>
<style>
    /* Kartu profil sidebar: kontras tinggi agar ikon (logo) dan tulisan mudah dibaca. */
    .app-layout .sidebar .sidebar-footer {
        display: block !important;
        visibility: visible !important;
        opacity: 1 !important;
        margin-top: auto !important;
        padding: 14px !important;
        background: transparent !important;
        border-top: 1px solid rgba(255, 253, 248, 0.28) !important;
    }

    .app-layout .sidebar .sidebar-footer .user-profile-card {
        display: flex !important;
        align-items: center !important;
        gap: 12px !important;
        width: 100% !important;
        padding: 12px !important;
        background-color: #FFFFFF !important;
        background-image: none !important;
        border: 1px solid #F5C400 !important;
        border-radius: 12px !important;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.30) !important;
    }

    .app-layout .sidebar .sidebar-footer .avatar-circle {
        width: 40px !important;
        height: 40px !important;
        min-width: 40px !important;
        border-radius: 50% !important;
        display: flex !important;
        align-items: center !important;
        justify-content: center !important;
        background-color: #F5C400 !important;
        background-image: linear-gradient(135deg, #FFD84D 0%, #E0B200 100%) !important;
        color: #1F1A17 !important;
        font-size: 17px !important;
        font-weight: 800 !important;
        line-height: 1 !important;
        flex-shrink: 0 !important;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.45) !important;
    }

    .app-layout .sidebar .sidebar-footer .user-info {
        display: flex !important;
        flex-direction: column !important;
        min-width: 0 !important;
        gap: 3px !important;
    }

    .app-layout .sidebar .sidebar-footer .user-info strong {
        display: block !important;
        color: #1F1A17 !important;
        font-size: 14px !important;
        font-weight: 800 !important;
        line-height: 1.35 !important;
        white-space: nowrap !important;
        overflow: hidden !important;
        text-overflow: ellipsis !important;
    }

    .app-layout .sidebar .sidebar-footer .user-info span {
        display: block !important;
        color: #6B4F3A !important;
        font-size: 12px !important;
        font-weight: 700 !important;
        line-height: 1.35 !important;
    }
</style>

<aside class="sidebar" id="sidebar">
    <div class="sidebar-header">
        <div class="brand-logo">
            <div class="logo-icon">S</div>
            <div class="logo-text">
                <strong>SIMLAB</strong>
                <span>SAINTEK UIN</span>
            </div>
        </div>
        <button type="button" class="btn-close-sidebar" id="btnCloseSidebar" title="Tutup Menu">
            <i class="fa-solid fa-xmark"></i>
        </button>
    </div>

    <nav class="sidebar-menu">
        <ul>
            <li class="<?= ($active_menu === "dashboard") ? "active" : "" ?>">
                <a href="dashboard.php">
                    <i class="fa-regular fa-square-check"></i>
                    <span>Dashboard</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "lab_list") ? "active" : "" ?>">
                <a href="lab_list.php">
                    <i class="fa-regular fa-square"></i>
                    <span>Daftar Lab</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "jadwal") ? "active" : "" ?>">
                <a href="jadwal.php">
                    <i class="fa-regular fa-calendar"></i>
                    <span>Jadwal</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "status_booking") ? "active" : "" ?>">
                <a href="status_booking.php">
                    <i class="fa-regular fa-rectangle-list"></i>
                    <span>Status Booking</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "kondisi_lab") ? "active" : "" ?>">
                <a href="kondisi_lab.php">
                    <i class="fa-regular fa-folder"></i>
                    <span>Kondisi Lab</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "notifikasi") ? "active" : "" ?>">
                <a href="notifikasi.php">
                    <i class="fa-regular fa-bell"></i>
                    <span>Notifikasi</span>
                </a>
            </li>
            <li class="<?= ($active_menu === "pengaturan") ? "active" : "" ?>">
                <a href="pengaturan.php">
                    <i class="fa-solid fa-gear"></i>
                    <span>Profil</span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <div class="user-profile-card">
            <div class="avatar-circle" title="<?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($userFoto !== ""): ?>
                    <img src="<?= htmlspecialchars($userFoto, ENT_QUOTES, 'UTF-8') ?>" alt="Foto Profil" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
                <?php else: ?>
                    <?= strtoupper(substr($userName, 0, 1)) ?>
                <?php endif; ?>
            </div>
            <div class="user-info">
                <strong><?= htmlspecialchars($userName, ENT_QUOTES, "UTF-8") ?></strong>
                <span><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, "UTF-8") ?></span>
            </div>
        </div>
    </div>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>