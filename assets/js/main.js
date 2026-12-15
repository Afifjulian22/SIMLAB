document.addEventListener('DOMContentLoaded', () => {
    const btnToggleSidebar = document.getElementById('btnToggleSidebar');
    const btnCloseSidebar = document.getElementById('btnCloseSidebar');
    const sidebar = document.getElementById('sidebar');
    const sidebarOverlay = document.getElementById('sidebarOverlay');

    function openSidebar() {
        if (sidebar) sidebar.classList.add('show');
        if (sidebarOverlay) sidebarOverlay.classList.add('show');
    }

    function closeSidebar() {
        if (sidebar) sidebar.classList.remove('show');
        if (sidebarOverlay) sidebarOverlay.classList.remove('show');
    }

    if (btnToggleSidebar) btnToggleSidebar.addEventListener('click', openSidebar);
    if (btnCloseSidebar) btnCloseSidebar.addEventListener('click', closeSidebar);
    if (sidebarOverlay) sidebarOverlay.addEventListener('click', closeSidebar);

    /* ===== Flash message: tombol tutup + auto hide ===== */
    document.querySelectorAll('[role="alert"]').forEach((flash) => {
        if (!flash.classList.contains('admin-flash') &&
            !flash.classList.contains('kelola-flash') &&
            !flash.classList.contains('pengguna-flash') &&
            !flash.classList.contains('settings-flash') &&
            !flash.classList.contains('simlab-flash')) {
            return;
        }
        flash.style.position = 'relative';
        flash.style.transition = 'opacity 0.25s ease, transform 0.25s ease';

        const closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.innerHTML = '&times;';
        closeBtn.setAttribute('aria-label', 'Tutup pesan');
        closeBtn.style.cssText = 'position:absolute;right:10px;top:50%;transform:translateY(-50%);border:none;background:transparent;font-size:18px;line-height:1;cursor:pointer;opacity:0.65;padding:4px;';
        closeBtn.addEventListener('click', () => {
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-6px)';
            setTimeout(() => flash.remove(), 250);
        });
        flash.appendChild(closeBtn);

        setTimeout(() => {
            if (!flash.isConnected) return;
            flash.style.opacity = '0';
            flash.style.transform = 'translateY(-6px)';
            setTimeout(() => flash.remove(), 250);
        }, 7000);
    });

    /* ===== Efek ripple pada tombol utama ===== */
    const rippleTargets = document.querySelectorAll(
        '.btn-primary-action, .btn-submit, .btn-save-settings, .btn-lab-filter, .btn-add-holiday, .tab-pill, .filter-card, .btn-verify-inline, .btn-logout-yellow'
    );
    rippleTargets.forEach((button) => {
        button.style.position = 'relative';
        button.style.overflow = 'hidden';
        button.addEventListener('click', function (event) {
            const rect = this.getBoundingClientRect();
            const span = document.createElement('span');
            const size = Math.max(rect.width, rect.height) * 1.6;
            span.style.cssText = `
                position:absolute;
                width:${size}px;
                height:${size}px;
                left:${event.clientX - rect.left - size / 2}px;
                top:${event.clientY - rect.top - size / 2}px;
                background:rgba(255,255,255,0.45);
                border-radius:50%;
                transform:scale(0);
                opacity:1;
                pointer-events:none;
                animation:rippleAnim 0.45s ease-out forwards;
            `;
            this.appendChild(span);
            setTimeout(() => span.remove(), 500);
        });
    });

    const rippleStyle = document.createElement('style');
    rippleStyle.textContent = '@keyframes rippleAnim{to{transform:scale(1);opacity:0;}}' +
        '.ripple-ready{transition:transform 0.15s ease,box-shadow 0.15s ease;}' +
        '.ripple-ready:hover{transform:translateY(-1px);}';
    document.head.appendChild(rippleStyle);

    /* ===== Animasi muncul untuk kartu ===== */
    const revealTargets = document.querySelectorAll(
        '.admin-card, .lab-table-card, .settings-card, .agenda-card, .notif-item, .user-stat-card, .admin-stat-card, .lab-stat-card, .stat-card, .quick-filter-card, .calendar-card, .notes-card'
    );
    if ('IntersectionObserver' in window && revealTargets.length) {
        revealTargets.forEach((el) => el.classList.add('reveal-ready'));
        const revealStyle = document.createElement('style');
        revealStyle.textContent = `
            .reveal-ready{opacity:0;transform:translateY(10px);transition:opacity 0.35s ease,transform 0.35s ease;}
            .reveal-ready.is-visible{opacity:1;transform:translateY(0);}
            @media (prefers-reduced-motion: reduce){.reveal-ready{opacity:1;transform:none;transition:none;}}
        `;
        document.head.appendChild(revealStyle);

        const observer = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    observer.unobserve(entry.target);
                }
            });
        }, { threshold: 0.08 });

        revealTargets.forEach((el) => observer.observe(el));
    }

    /* ===== Tombol kembali ke atas ===== */
    const backToTop = document.createElement('button');
    backToTop.type = 'button';
    backToTop.innerHTML = '<i class="fa-solid fa-chevron-up"></i>';
    backToTop.title = 'Kembali ke atas';
    backToTop.style.cssText = `
        position:fixed;right:20px;bottom:22px;z-index:90;
        width:40px;height:40px;border-radius:50%;border:none;
        background:#f5c400;color:#1f2937;font-size:14px;
        box-shadow:0 6px 18px rgba(0,0,0,0.18);cursor:pointer;
        opacity:0;visibility:hidden;transition:opacity 0.2s ease,visibility 0.2s ease,transform 0.2s ease;
    `;
    document.body.appendChild(backToTop);

    const toggleBackToTop = () => {
        const show = window.scrollY > 320;
        backToTop.style.opacity = show ? '1' : '0';
        backToTop.style.visibility = show ? 'visible' : 'hidden';
        backToTop.style.transform = show ? 'translateY(0)' : 'translateY(8px)';
    };
    window.addEventListener('scroll', toggleBackToTop, { passive: true });
    toggleBackToTop();
    backToTop.addEventListener('click', () => window.scrollTo({ top: 0, behavior: 'smooth' }));

    /* ===== Tutup modal dengan Escape ===== */
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        document.querySelectorAll('.lab-modal-backdrop.is-open, .logout-confirm-modal.is-open').forEach((modal) => {
            modal.classList.remove('is-open');
            modal.setAttribute('aria-hidden', 'true');
        });
    });
});
