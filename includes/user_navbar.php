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

$isLoggedIn = !empty($_SESSION["id"]) || !empty($_SESSION["user_id"]);
$userName = $_SESSION["nama"] ?? "Civitas User";
$userFoto = (string) ($_SESSION["foto_profil"] ?? "");
$userSound = (string) ($_SESSION["notif_sound"] ?? "assets/uploads/notif/notification-default.mp3");
if ($userSound === "") $userSound = "assets/uploads/notif/notification-default.mp3";
$userBack = (string) ($_SESSION["backsound"] ?? "assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3");
if ($userBack === "") $userBack = "assets/uploads/backsound/Early Morning Jazz - Coffee by the Window.mp3";
$userBackOn = (int) ($_SESSION["backsound_enabled"] ?? 0) === 1;

$roleLabels = [
    "mahasiswa" => "Mahasiswa",
    "dosen"     => "Dosen",
    "user"      => "Mahasiswa",
];
$rawRole = strtolower(trim((string) ($_SESSION["role"] ?? "mahasiswa")));
$userRoleLabel = $roleLabels[$rawRole] ?? ucfirst($rawRole);
?>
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

        <button type="button" class="btn-icon-alert" id="btnBacksoundToggle" title="<?= $userBackOn ? 'Matikan backsound' : 'Nyalakan backsound' ?>">
            <i class="<?= $userBackOn ? 'fa-solid fa-volume-high' : 'fa-solid fa-volume-xmark' ?>" id="backIconUser"></i>
        </button>

        <?php if ($isLoggedIn): ?>
            <div class="navbar-user-pill">
                <div class="user-pill-info">
                    <strong><?= htmlspecialchars($userName, ENT_QUOTES, "UTF-8") ?></strong>
                    <span><?= htmlspecialchars($userRoleLabel, ENT_QUOTES, "UTF-8") ?></span>
                </div>
                <div class="user-pill-avatar">
                    <?php if ($userFoto !== ""): ?>
                        <img src="<?= htmlspecialchars($userFoto, ENT_QUOTES, 'UTF-8') ?>" alt="Foto Profil" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
                    <?php else: ?>
                        <i class="fa-regular fa-circle"></i>
                    <?php endif; ?>
                </div>
            </div>
            <a href="../suara_notifikasi.php" class="btn-logout-pill" title="Pengaturan Suara Notifikasi">
                <i class="fa-solid fa-gear"></i>
            </a>
        <?php else: ?>
            <a href="../login.php" class="btn-login-pill">
                Masuk <i class="fa-solid fa-arrow-right"></i>
            </a>
        <?php endif; ?>
    </div>
</header>
<?php require_once __DIR__ . "/logout_confirm.php"; ?>

<!-- Suara notifikasi persetujuan/penolakan untuk user -->
<audio id="userNotifSound" src="../<?= htmlspecialchars($userSound, ENT_QUOTES, 'UTF-8') ?>" preload="auto"></audio>

<!-- Backsound -->
<audio id="userBacksound" loop src="../<?= htmlspecialchars(str_replace([' ', '–'], ['%20', '%E2%80%93'], $userBack), ENT_QUOTES, 'UTF-8') ?>" preload="auto"></audio>
<script>
(function () {
    const audio = document.getElementById('userNotifSound');
    if (!audio) return;

    const storageKey = 'simlab_user_notif_id';
    let lastId = localStorage.getItem(storageKey);
    lastId = lastId === null ? null : parseInt(lastId, 10);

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
            const id = parseInt(data.count, 10) || 0;

            if (lastId === null) {
                lastId = id;
            } else if (id > lastId) {
                playSound();
            }
            localStorage.setItem(storageKey, String(id));
        } catch (e) {}
    }

    check();
    setInterval(check, 15000);
})();

(function () {
    const back = document.getElementById('userBacksound');
    const btn = document.getElementById('btnBacksoundToggle');
    const icon = document.getElementById('backIconUser');
    if (!back || !btn) return;

    let enabled = <?= $userBackOn ? 'true' : 'false' ?>;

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