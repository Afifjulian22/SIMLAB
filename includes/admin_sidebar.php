<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$active_menu = $active_menu ?? "dashboard";
$adminName = $_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? "Admin Lab Saintek";
$adminFoto = (string) ($_SESSION["foto_profil"] ?? "");
?>
<style>
/* Kartu profil sidebar: kontras tinggi agar ikon (logo) dan tulisan mudah dibaca. */
.app-layout .sidebar .sidebar-footer,
.app-layout .simlab-sidebar .sidebar-footer {
    padding: 14px !important;
    border-top: 1px solid rgba(255, 253, 248, 0.28) !important;
    background: transparent !important;
}

.app-layout .sidebar .sidebar-footer .user-profile-card,
.app-layout .simlab-sidebar .sidebar-footer .user-profile-card {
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

.app-layout .sidebar .sidebar-footer .avatar-circle,
.app-layout .simlab-sidebar .sidebar-footer .avatar-circle {
    width: 40px !important;
    height: 40px !important;
    min-width: 40px !important;
    border-radius: 50% !important;
    background-color: #F5C400 !important;
    background-image: linear-gradient(135deg, #FFD84D 0%, #E0B200 100%) !important;
    color: #1F1A17 !important;
    display: flex !important;
    align-items: center !important;
    justify-content: center !important;
    flex-shrink: 0 !important;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.45) !important;
    font-size: 17px !important;
    font-weight: 800 !important;
    line-height: 1 !important;
}

.app-layout .sidebar .sidebar-footer .avatar-circle i,
.app-layout .simlab-sidebar .sidebar-footer .avatar-circle i {
    color: #1F1A17 !important;
    font-size: 18px !important;
}

.app-layout .sidebar .sidebar-footer .user-info,
.app-layout .simlab-sidebar .sidebar-footer .user-info {
    display: flex !important;
    flex-direction: column !important;
    min-width: 0 !important;
    gap: 3px !important;
}

.app-layout .sidebar .sidebar-footer .user-info strong,
.app-layout .simlab-sidebar .sidebar-footer .user-info strong {
    display: block !important;
    color: #1F1A17 !important;
    font-size: 14px !important;
    font-weight: 800 !important;
    line-height: 1.35 !important;
    white-space: nowrap !important;
    overflow: hidden !important;
    text-overflow: ellipsis !important;
}

.app-layout .sidebar .sidebar-footer .user-info span,
.app-layout .simlab-sidebar .sidebar-footer .user-info span {
    display: block !important;
    color: #6B4F3A !important;
    font-size: 12px !important;
    font-weight: 700 !important;
    line-height: 1.35 !important;
}
</style>
<!-- SIDEBAR MENU ADMIN -->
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
                    <span>Dashboard Admin</span>
                </a>
            </li>

            <li class="<?= ($active_menu === "persetujuan") ? "active" : "" ?>">
                <a href="persetujuan.php">
                    <i class="fa-regular fa-rectangle-list"></i>
                    <span>Persetujuan</span>
                </a>
            </li>

            <li class="<?= ($active_menu === "jadwal") ? "active" : "" ?>">
                <a href="jadwal.php">
                    <i class="fa-regular fa-calendar-days"></i>
                    <span>Jadwal</span>
                </a>
            </li>

            <li class="<?= ($active_menu === "kelola_lab") ? "active" : "" ?>">
                <a href="kelola_lab.php">
                    <i class="fa-regular fa-square"></i>
                    <span>Kelola Lab</span>
                </a>
            </li>

            <li class="<?= ($active_menu === "kondisi_lab") ? "active" : "" ?>">
                <a href="kondisi_lab.php">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <span>Kondisi Lab</span>
                </a>
            </li>

            <li class="<?= ($active_menu === "kelola_pengguna") ? "active" : "" ?>">
                <a href="kelola_pengguna.php">
                    <i class="fa-solid fa-users"></i>
                    <span>Kelola Pengguna</span>
                </a>
            </li>

            <!-- MENU BARU: RIWAYAT AKTIVITAS -->
            <li class="<?= ($active_menu === "aktivitas") ? "active" : "" ?>">
                <a href="aktivitas.php">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                    <span>Riwayat Aktivitas</span>
                </a>
            </li>

            <li class="<?= ($active_menu === "pengaturan") ? "active" : "" ?>">
                <a href="pengaturan.php">
                    <i class="fa-solid fa-gear"></i>
                    <span>Pengaturan</span>
                </a>
            </li>
        </ul>
    </nav>

    <div class="sidebar-footer">
        <div class="user-profile-card">
            <div class="avatar-circle" title="<?= htmlspecialchars($adminName, ENT_QUOTES, 'UTF-8') ?>">
                <?php if ($adminFoto !== ""): ?>
                    <img src="<?= htmlspecialchars($adminFoto, ENT_QUOTES, 'UTF-8') ?>" alt="Foto Profil" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
                <?php else: ?>
                    <?= strtoupper(substr($adminName, 0, 1)) ?>
                <?php endif; ?>
            </div>
            <div class="user-info">
                <strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong>
                <span>Administrator</span>
            </div>
        </div>
    </div>
</aside>

<div class="sidebar-overlay" id="sidebarOverlay"></div>
