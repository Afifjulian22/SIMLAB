<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$breadcrumb_current = $breadcrumb_current ?? "Dashboard";
if (isset($breadcrumb_parent) && is_string($breadcrumb_parent)) {
    $breadcrumb_parent = [$breadcrumb_parent => "#"];
}
$search_action = $search_action ?? basename((string) ($_SERVER["PHP_SELF"] ?? "dashboard.php"));
$search_query = trim($_GET["q"] ?? "");
$adminName = $_SESSION["admin_nama"] ?? $_SESSION["nama"] ?? "Admin Lab Saintek";
$adminFoto = (string) ($_SESSION["foto_profil"] ?? "");
$adminSound = (string) ($_SESSION["notif_sound"] ?? "assets/uploads/notif/notification-default.mp3");
if ($adminSound === "") $adminSound = "assets/uploads/notif/notification-default.mp3";
$adminBack = (string) ($_SESSION["backsound"] ?? "assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3");
if ($adminBack === "") $adminBack = "assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3";
$adminBackOn = (int) ($_SESSION["backsound_enabled"] ?? 0) === 1;
?>
<!-- TOP NAVBAR ADMIN -->
<header class="top-navbar">
    <div class="navbar-left">
        <button type="button" class="btn-toggle-sidebar" id="btnToggleSidebar" title="Buka Menu">
            <i class="fa-solid fa-bars"></i>
        </button>
        <nav class="breadcrumb">
            <?php if (isset($breadcrumb_parent) && is_array($breadcrumb_parent)): ?>
                <?php foreach ($breadcrumb_parent as $name => $link): ?>
                    <a href="<?= htmlspecialchars((string) $link, ENT_QUOTES, "UTF-8") ?>"><?= htmlspecialchars((string) $name, ENT_QUOTES, "UTF-8") ?></a>
                    <i class="fa-solid fa-chevron-right separator"></i>
                <?php endforeach; ?>
            <?php endif; ?>
            <span class="current"><?= htmlspecialchars((string) $breadcrumb_current, ENT_QUOTES, "UTF-8") ?></span>
        </nav>
    </div>

    <div class="navbar-right">
        <form action="<?= htmlspecialchars($search_action, ENT_QUOTES, "UTF-8") ?>" method="GET" class="search-box">
            <i class="fa-solid fa-magnifying-glass search-icon"></i>
            <input
                type="text"
                name="q"
                value="<?= htmlspecialchars($search_query, ENT_QUOTES, "UTF-8") ?>"
                placeholder="Cari laboratorium..."
            >
        </form>

        <button type="button" class="btn-icon-alert" id="btnBacksoundToggle" title="<?= $adminBackOn ? 'Matikan backsound' : 'Nyalakan backsound' ?>">
            <i class="<?= $adminBackOn ? 'fa-solid fa-volume-high' : 'fa-solid fa-volume-xmark' ?>" id="backIconAdmin"></i>
        </button>

        <div class="navbar-user-pill">
            <div class="user-pill-info">
                <strong><?= htmlspecialchars($adminName, ENT_QUOTES, "UTF-8") ?></strong>
                <span>Administrator</span>
            </div>
            <div class="user-pill-avatar">
                <?php if ($adminFoto !== ""): ?>
                    <img src="<?= htmlspecialchars($adminFoto, ENT_QUOTES, 'UTF-8') ?>" alt="Foto Profil" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
                <?php else: ?>
                    <i class="fa-regular fa-circle"></i>
                <?php endif; ?>
            </div>
        </div>

        <a href="../suara_notifikasi.php" class="btn-logout-pill" title="Pengaturan Suara Notifikasi">
            <i class="fa-solid fa-gear"></i>
        </a>
    </div>
</header>
<?php require_once __DIR__ . "/logout_confirm.php"; ?>

<!-- Suara notifikasi booking baru untuk admin -->
<audio id="adminBookingSound" src="../<?= htmlspecialchars($adminSound, ENT_QUOTES, 'UTF-8') ?>" preload="auto"></audio>

<!-- Backsound -->
<audio id="adminBacksound" loop src="../<?= htmlspecialchars(str_replace([' ', '–'], ['%20', '%E2%80%93'], $adminBack), ENT_QUOTES, 'UTF-8') ?>" preload="auto"></audio>
<script>
(function () {
    const audio = document.getElementById('adminBookingSound');
    if (!audio) return;

    const storageKey = 'simlab_admin_booking_count';
    let lastCount = localStorage.getItem(storageKey);
    lastCount = lastCount === null ? null : parseInt(lastCount, 10);

    function playSound() {
        const p = audio.play();
        if (p && typeof p.catch === 'function') p.catch(function () {});
    }

    document.addEventListener('click', function unlock() {
        const p = audio.play();
        if (p && typeof p.then === 'function') {
            p.then(function () { audio.pause(); audio.currentTime = 0; }).catch(function () {});
        }
    }, { once: true });

    async function check() {
        try {
            const res = await fetch('sound_check.php', { cache: 'no-store' });
            const data = await res.json();
            const count = parseInt(data.count, 10) || 0;

            if (lastCount === null) {
                lastCount = count;
            } else if (count > lastCount) {
                playSound();
            }
            localStorage.setItem(storageKey, String(count));
        } catch (e) {}
    }

    check();
    setInterval(check, 15000);
})();

(function () {
    const back = document.getElementById('adminBacksound');
    const btn = document.getElementById('btnBacksoundToggle');
    const icon = document.getElementById('backIconAdmin');
    if (!back || !btn) return;

    let enabled = <?= $adminBackOn ? 'true' : 'false' ?>;

    function updateIcon() {
        if (!icon) return;
        icon.className = enabled ? 'fa-solid fa-volume-high' : 'fa-solid fa-volume-xmark';
        btn.title = enabled ? 'Matikan backsound' : 'Nyalakan backsound';
    }

    function tryPlay() {
        if (!enabled) return;
        const p = back.play();
        if (p && typeof p.catch === 'function') p.catch(function () {});
    }

    updateIcon();
    document.addEventListener('click', function once() {
        tryPlay();
    }, { once: true });

    btn.addEventListener('click', async function (event) {
        event.stopPropagation();
        enabled = !enabled;
        updateIcon();
        if (!enabled) { back.pause(); back.currentTime = 0; }
        else tryPlay();
        try {
            await fetch('../set_backsound.php', { cache: 'no-store' });
        } catch (e) {}
    });
})();
</script>