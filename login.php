<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika sudah login, langsung ke dashboard sesuai role
if (!empty($_SESSION["id"]) || !empty($_SESSION["user_id"])) {
    $role = strtolower(trim((string) ($_SESSION["role"] ?? "")));
    header("Location: " . ($role === "admin" ? "admin/dashboard.php" : "user/dashboard.php"));
    exit;
}

$errorMsg = $_SESSION["login_error"] ?? "";
unset($_SESSION["login_error"]);

// Nomor WhatsApp admin (format internasional tanpa tanda +). Ganti sesuai kebutuhan.
$adminWhatsapp = "6287794552004";
$adminWhatsappText = urlencode("Halo Admin SIMLAB SAINTEK, saya butuh bantuan terkait akun/login.");

$hasLoginImg = file_exists(__DIR__ . "/assets/img/login_img.png");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SIMLAB SAINTEK UIN SAIZU</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="assets/css/auth.css">
    <link rel="stylesheet" href="assets/css/tema-opsi-b.css?v=3">
    <style>
        .auth-hero {
            position: relative;
            overflow: hidden;
            padding: 52px 48px 40px !important;
            background-color: #0F172A !important;
            background-image: none !important;
        }

        /* Cahaya emas di kanan atas + garis aksen di tepi kiri */
        .auth-hero::before {
            content: "";
            position: absolute;
            top: -190px;
            right: -140px;
            width: 540px;
            height: 540px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(245, 196, 0, 0.24) 0%, rgba(245, 196, 0, 0) 68%);
            z-index: 2;
            pointer-events: none;
        }
        .auth-hero::after {
            content: "";
            position: absolute;
            left: 0;
            top: 12%;
            bottom: 12%;
            width: 4px;
            border-radius: 0 4px 4px 0;
            background: linear-gradient(180deg, #FFD84D 0%, #F5C400 50%, rgba(245, 196, 0, 0) 100%);
            z-index: 4;
        }

        .hero-bg-photo {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            object-position: center;
            z-index: 0;
        }
        .hero-scrim {
            position: absolute;
            inset: 0;
            background:
                linear-gradient(115deg, rgba(245, 196, 0, 0.10) 0%, rgba(245, 196, 0, 0) 45%),
                linear-gradient(180deg, rgba(8, 15, 28, 0.55) 0%, rgba(10, 18, 32, 0.80) 55%, rgba(8, 14, 26, 0.95) 100%);
            z-index: 1;
        }

        .auth-hero .hero-content,
        .auth-hero .hero-footer {
            position: relative;
            z-index: 3;
        }

        /* Badges, judul, dan deskripsi */
        .auth-hero .hero-content .badge-tag {
            background: linear-gradient(135deg, rgba(245, 196, 0, 0.24), rgba(245, 196, 0, 0.08)) !important;
            border: 1px solid rgba(245, 196, 0, 0.55) !important;
            border-radius: 999px !important;
            box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25), inset 0 1px 0 rgba(255, 255, 255, 0.14);
            padding: 8px 14px !important;
            font-size: 11px !important;
            font-weight: 800 !important;
            letter-spacing: 0.09em !important;
            backdrop-filter: blur(8px);
        }
        .auth-hero .hero-content .badge-dot {
            box-shadow: 0 0 0 4px rgba(245, 196, 0, 0.18), 0 0 12px rgba(245, 196, 0, 0.85);
        }
        .auth-hero .hero-content .hero-title {
            font-size: 40px !important;
            line-height: 1.14 !important;
            letter-spacing: -0.025em !important;
            margin-bottom: 16px !important;
            text-shadow: 0 3px 18px rgba(0, 0, 0, 0.65);
        }
        .auth-hero .hero-content .hero-title .text-accent {
            background: linear-gradient(100deg, #FFE07A 0%, #F5C400 55%, #E0B200 100%);
            -webkit-background-clip: text;
            background-clip: text;
            color: transparent !important;
        }
        .auth-hero .hero-content .hero-description {
            color: rgba(255, 253, 248, 0.94) !important;
            font-size: 14.5px !important;
            font-weight: 500 !important;
            line-height: 1.75 !important;
            max-width: 470px !important;
            margin-bottom: 30px !important;
            text-shadow: 0 2px 10px rgba(0, 0, 0, 0.7);
        }

        /* Kartu fitur bergaya glass */
        .auth-hero .hero-cards {
            background-color: transparent !important;
            background-image: none !important;
            border-color: transparent !important;
            gap: 12px !important;
            max-width: 560px;
        }
        .auth-hero .hero-cards .feature-card {
            background-color: rgba(15, 23, 42, 0.45) !important;
            background-image: linear-gradient(135deg, rgba(255, 253, 248, 0.13), rgba(255, 253, 248, 0.04)) !important;
            backdrop-filter: blur(10px);
            border: 1px solid rgba(245, 196, 0, 0.38) !important;
            border-radius: 14px !important;
            padding: 16px !important;
            box-shadow: 0 10px 26px rgba(0, 0, 0, 0.28), inset 0 1px 0 rgba(255, 255, 255, 0.08) !important;
            transition: transform 0.25s ease, border-color 0.25s ease, box-shadow 0.25s ease;
        }
        .auth-hero .hero-cards .feature-card:hover {
            transform: translateY(-4px);
            border-color: rgba(245, 196, 0, 0.85) !important;
            box-shadow: 0 16px 32px rgba(0, 0, 0, 0.35) !important;
        }
        .auth-hero .hero-cards .feature-card .card-icon {
            width: 42px !important;
            height: 42px !important;
            border-radius: 11px !important;
            background-color: #F5C400 !important;
            background-image: linear-gradient(135deg, #FFD84D, #E0B200) !important;
            color: #1F1A17 !important;
            font-size: 18px !important;
            font-weight: 800 !important;
            box-shadow: 0 6px 16px rgba(245, 196, 0, 0.28), inset 0 1px 0 rgba(255, 255, 255, 0.5) !important;
        }
        .auth-hero .hero-cards .feature-card .card-text {
            background-color: transparent !important;
            background-image: none !important;
            border: 0 !important;
        }
        .auth-hero .hero-cards .feature-card .card-text strong {
            display: block;
            color: #FFFFFF !important;
            font-size: 13.5px !important;
            font-weight: 800 !important;
        }
        .auth-hero .hero-cards .feature-card .card-text span {
            display: block;
            color: rgba(255, 253, 248, 0.82) !important;
            font-size: 11.5px !important;
            font-weight: 500 !important;
            margin-top: 3px !important;
        }

        /* Ringkasan di bagian bawah hero */
        .auth-hero .hero-footer {
            display: flex;
            flex-direction: column;
            gap: 18px;
            margin-top: 40px;
        }
        .auth-hero .hero-stats {
            display: flex;
            align-items: center;
            gap: 28px;
            flex-wrap: wrap;
        }
        .auth-hero .hero-stat {
            display: flex;
            flex-direction: column;
            gap: 3px;
            padding-left: 14px;
            border-left: 2px solid rgba(245, 196, 0, 0.65);
        }
        .auth-hero .hero-stat strong {
            color: #FFD84D;
            font-size: 22px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: -0.02em;
        }
        .auth-hero .hero-stat span {
            color: rgba(255, 253, 248, 0.72);
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.04em;
            text-transform: uppercase;
        }
        .auth-hero .hero-footnote {
            display: flex;
            align-items: center;
            gap: 12px;
            color: rgba(255, 253, 248, 0.55);
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.05em;
            text-transform: uppercase;
        }
        .auth-hero .hero-footnote::before {
            content: "";
            width: 34px;
            height: 1px;
            background: linear-gradient(90deg, #F5C400, rgba(245, 196, 0, 0));
        }

        @media (max-width: 900px) {
            .auth-hero { padding: 36px 28px 30px !important; }
            .auth-hero .hero-content .hero-title { font-size: 32px !important; }
            .auth-hero .hero-stats { gap: 18px; }
        }

        /* ---- Panel form login lebih menarik ---- */
        .auth-form-box {
            background: #ffffff;
            border: 1px solid #f1ead8;
            border-radius: 20px;
            padding: 32px 30px 24px;
            box-shadow: 0 22px 55px rgba(17, 24, 39, 0.07);
        }

        .auth-form-box .brand-logo {
            margin-bottom: 22px;
        }

        .form-header h2 {
            font-size: 26px !important;
            letter-spacing: -0.02em;
        }

        .form-header p {
            font-size: 13.5px !important;
            line-height: 1.6 !important;
            color: #6b7280 !important;
        }

        .role-switch {
            background: #f5f5f4;
            padding: 5px;
            border-radius: 12px;
            gap: 6px;
        }

        .role-btn {
            border-radius: 9px !important;
            font-size: 12.5px !important;
            font-weight: 800 !important;
            padding: 10px 12px !important;
            color: #6b7280 !important;
            transition: all 0.18s ease;
        }

        .role-btn.active {
            background: #f5c400 !important;
            color: #1f2937 !important;
            box-shadow: 0 4px 12px rgba(245, 196, 0, 0.32);
        }

        .form-group label {
            font-size: 12px !important;
            font-weight: 800 !important;
            letter-spacing: 0.02em;
            color: #374151 !important;
            margin-bottom: 7px !important;
            display: block;
        }

        .input-with-icon {
            position: relative;
        }

        .input-with-icon > i:first-child {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            color: #9ca3af;
            font-size: 13px;
            pointer-events: none;
        }

        .password-toggle i {
            position: static !important;
            left: auto !important;
            top: auto !important;
            transform: none !important;
            pointer-events: none;
        }

        .input-with-icon input {
            width: 100%;
            height: 44px;
            border: 1px solid #e5e7eb !important;
            border-radius: 10px !important;
            padding: 0 12px 0 38px !important;
            font-family: inherit;
            font-size: 13px !important;
            background: #ffffff !important;
            outline: none;
            transition: border-color 0.18s ease, box-shadow 0.18s ease;
        }

        .input-with-icon input:focus {
            border-color: #f5c400 !important;
            box-shadow: 0 0 0 3px rgba(245, 196, 0, 0.18);
        }

        .input-with-icon.has-toggle input {
            padding-right: 42px !important;
        }

        .password-toggle {
            position: absolute;
            right: 8px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #9ca3af;
            font-size: 14px;
            padding: 5px 7px;
            cursor: pointer;
            z-index: 2;
        }

        .password-toggle:hover {
            color: #b45309;
        }

        .btn-submit {
            height: 46px;
            border-radius: 11px !important;
            font-size: 13.5px !important;
            font-weight: 800 !important;
            box-shadow: 0 8px 18px rgba(245, 196, 0, 0.34);
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }

        .btn-submit:hover {
            transform: translateY(-1px);
            box-shadow: 0 12px 22px rgba(245, 196, 0, 0.42);
        }

        .auth-help-box {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-top: 18px;
            padding: 12px 14px;
            border: 1px solid #e7edf5;
            border-radius: 12px;
            background: #f8fafc;
        }

        .auth-help-icon {
            width: 34px;
            height: 34px;
            min-width: 34px;
            border-radius: 50%;
            background: #dcfce7;
            color: #16a34a;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 17px;
        }

        .auth-help-text {
            flex: 1;
            min-width: 0;
            display: flex;
            flex-direction: column;
            gap: 2px;
        }

        .auth-help-text strong {
            font-size: 12px;
            color: #1f2937;
        }

        .auth-help-text span {
            font-size: 10.5px;
            color: #6b7280;
            line-height: 1.4;
        }

        .auth-help-box a {
            font-size: 11px;
            font-weight: 800;
            color: #946900;
            text-decoration: none;
            white-space: nowrap;
        }

        .auth-help-box a:hover {
            color: #6b4f00;
            text-decoration: underline;
        }

        .auth-footer .copyright {
            font-size: 11px !important;
            color: #9ca3af !important;
        }

        /* Perlebar panel form agar proporsional dengan separuh layar */
        .auth-form-container {
            padding: 36px 52px;
        }

        .auth-form-box {
            max-width: 560px;
            padding: 38px 40px 30px;
        }

        .auth-help-box {
            padding: 14px 16px;
        }

        .auth-help-text span {
            font-size: 11px !important;
        }

        .auth-help-box a {
            font-size: 12px !important;
        }

        @media (min-width: 1600px) {
            .auth-form-box {
                max-width: 620px;
                padding: 44px 46px 34px;
            }
        }

        @media (max-width: 1200px) {
            .auth-form-container {
                padding: 30px 26px;
            }

            .auth-form-box {
                max-width: 480px;
                padding: 30px 28px 24px;
            }
        }

        @media (max-width: 600px) {
            .auth-form-container {
                padding: 20px 16px 28px;
                align-items: flex-start;
            }

            .auth-form-box {
                max-width: 100%;
                padding: 24px 20px 20px;
                border-radius: 16px;
            }

            .form-header h2 {
                font-size: 23px !important;
            }

            .auth-help-box {
                flex-wrap: wrap;
            }

            .auth-help-box a {
                width: 100%;
                text-align: center;
                padding-top: 4px;
                border-top: 1px dashed #e5e7eb;
            }

            .auth-hero .hero-cards,
            .auth-hero .hero-stats {
                display: none;
            }

            .auth-hero {
                min-height: 260px;
            }
        }
    </style>
</head>
<body>

    <div class="auth-wrapper">

        <!-- SIDEBAR KIRI: HERO BANNER -->
        <div class="auth-hero">
            <?php if ($hasLoginImg): ?>
                <img src="assets/img/login_img.png" alt="Suasana Laboratorium Fakultas Saintek UIN SAIZU" class="hero-bg-photo">
                <div class="hero-scrim" aria-hidden="true"></div>
            <?php else: ?>
                <div class="hero-image-placeholder">
                    <div class="hero-icon-box">
                        <i class="fa-regular fa-square"></i>
                    </div>
                    <span>FOTO HERO — SUASANA LABORATORIUM</span>
                </div>
            <?php endif; ?>

            <div class="hero-content">
                <div class="badge-tag">
                    <span class="badge-dot"></span>
                    <span>SISTEM MANAJEMEN LABORATORIUM</span>
                </div>

                <h1 class="hero-title">
                    Optimalkan Riset &amp; Pembelajaran <br>
                    <span class="text-accent">di Fakultas Saintek</span>
                </h1>

                <p class="hero-description">
                    Akses cepat untuk peminjaman alat, penjadwalan laboratorium, dan pelaporan kondisi fasilitas secara digital.
                </p>

                <div class="hero-cards">
                    <div class="feature-card">
                        <div class="card-icon warning">!</div>
                        <div class="card-text">
                            <strong>Keamanan Data</strong>
                            <span>Tersertifikasi UIN</span>
                        </div>
                    </div>
                    <div class="feature-card">
                        <div class="card-icon info">+</div>
                        <div class="card-text">
                            <strong>Lab Terintegrasi</strong>
                            <span>Laboratorium Saintek</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="hero-footer">
                <div class="hero-stats">
                    <div class="hero-stat">
                        <strong>04</strong>
                        <span>Laboratorium</span>
                    </div>
                    <div class="hero-stat">
                        <strong>24/7</strong>
                        <span>Akses Digital</span>
                    </div>
                    <div class="hero-stat">
                        <strong>01</strong>
                        <span>Platform Terpadu</span>
                    </div>
                </div>
                <div class="hero-footnote">
                    SIMLAB SAINTEK UIN SAIZU &bull; Fakultas Sains dan Teknologi
                </div>
            </div>
        </div>

        <!-- SIDEBAR KANAN: FORM LOGIN -->
        <div class="auth-form-container">
            <div class="auth-form-box">

                <!-- BRAND LOGO -->
                <div class="brand-logo">
                    <div class="logo-icon">S</div>
                    <span class="logo-text">SIMLAB SAINTEK</span>
                </div>

                <!-- FORM HEADER -->
                <div class="form-header">
                    <h2>Selamat Datang</h2>
                    <p>Silakan masuk ke akun Anda untuk mengelola aktivitas laboratorium.</p>
                </div>

                <?php if ($errorMsg !== ""): ?>
                    <div class="auth-alert" role="alert">
                        <i class="fa-solid fa-circle-exclamation"></i>
                        <span><?= htmlspecialchars($errorMsg, ENT_QUOTES, "UTF-8") ?></span>
                    </div>
                <?php endif; ?>

                <!-- ROLE TOGGLE SWITCH (Pengguna / Administrator) -->
                <div class="role-switch" role="tablist" aria-label="Pilih Jenis Akun">
                    <button type="button" class="role-btn active" id="btn-user" onclick="switchRole('user')">
                        <span class="radio-indicator"></span> Pengguna
                    </button>
                    <button type="button" class="role-btn" id="btn-admin" onclick="switchRole('admin')">
                        <span class="radio-indicator"></span> Administrator
                    </button>
                </div>

                <!-- FORM LOGIN -->
                <form action="proses_login.php" method="POST" id="loginForm">
                    <input type="hidden" name="role" id="input-role" value="user">

                    <div class="form-group">
                        <label for="email">Email Institusi</label>
                        <div class="input-with-icon">
                            <i class="fa-regular fa-envelope"></i>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                placeholder="nama@uinsaizu.ac.id"
                                autocomplete="email"
                                required
                            >
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="credential" id="label-credential">NIM / NIP</label>
                        <div class="input-with-icon has-toggle">
                            <i class="fa-solid fa-lock"></i>
                            <input
                                type="password"
                                id="credential"
                                name="credential"
                                placeholder="Masukkan NIM / NIP"
                                autocomplete="current-password"
                                required
                            >
                            <button type="button" class="password-toggle" id="togglePassword" title="Tampilkan kata sandi" aria-label="Tampilkan kata sandi">
                                <i class="fa-regular fa-eye" id="togglePasswordIcon"></i>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit">
                        Masuk Sekarang <i class="fa-solid fa-arrow-right"></i>
                    </button>
                </form>

                <!-- BANTUAN AKUN / WHATSAPP ADMIN -->
                <div class="auth-help-box">
                    <div class="auth-help-icon"><i class="fa-brands fa-whatsapp"></i></div>
                    <div class="auth-help-text">
                        <strong>Butuh bantuan akun?</strong>
                        <span>Hubungi admin laboratorium via WhatsApp.</span>
                    </div>
                    <a href="https://wa.me/<?= htmlspecialchars($adminWhatsapp, ENT_QUOTES, 'UTF-8') ?>?text=<?= htmlspecialchars($adminWhatsappText, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener">
                        Hubungi Admin <i class="fa-solid fa-arrow-up-right-from-square"></i>
                    </a>
                </div>

                <!-- FOOTER INFO -->
                <div class="auth-footer">
                    <p class="copyright">© 2026 SIMLAB SAINTEK UIN SAIZU &bull; Manajemen Laboratorium Terpadu</p>
                </div>

            </div>
        </div>

    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const toggleBtn = document.getElementById('togglePassword');
            const passwordInput = document.getElementById('credential');
            const toggleIcon = document.getElementById('togglePasswordIcon');

            if (toggleBtn && passwordInput && toggleIcon) {
                toggleBtn.addEventListener('click', function () {
                    const show = passwordInput.type === 'password';
                    passwordInput.type = show ? 'text' : 'password';
                    toggleIcon.className = show ? 'fa-regular fa-eye-slash' : 'fa-regular fa-eye';
                    toggleBtn.title = show ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi';
                    toggleBtn.setAttribute('aria-label', toggleBtn.title);
                });
            }
        });

        function switchRole(role) {
            const btnUser = document.getElementById('btn-user');
            const btnAdmin = document.getElementById('btn-admin');
            const inputRole = document.getElementById('input-role');
            const labelCred = document.getElementById('label-credential');
            const inputCred = document.getElementById('credential');

            if (role === 'admin') {
                btnAdmin.classList.add('active');
                btnUser.classList.remove('active');
                inputRole.value = 'admin';
                labelCred.textContent = 'Password';
                inputCred.placeholder = 'Masukkan password admin';
            } else {
                btnUser.classList.add('active');
                btnAdmin.classList.remove('active');
                inputRole.value = 'user';
                labelCred.textContent = 'NIM / NIP';
                inputCred.placeholder = 'Masukkan NIM / NIP';
            }
        }
    </script>
</body>
</html>