<style>
/* Pop-up konfirmasi logout */
.logout-confirm-modal {
    position: fixed;
    inset: 0;
    z-index: 9999;
    display: none;
    align-items: center;
    justify-content: center;
    padding: 20px;
    background: rgba(15, 23, 42, 0.66);
    backdrop-filter: blur(4px);
}

.logout-confirm-modal.is-open {
    display: flex;
}

.logout-confirm-box {
    width: 100%;
    max-width: 380px;
    background: #ffffff;
    border-radius: 16px;
    padding: 28px 26px 22px;
    text-align: center;
    box-shadow: 0 24px 60px rgba(0, 0, 0, 0.28);
    animation: logoutPop 0.18s ease-out;
}

@keyframes logoutPop {
    from { opacity: 0; transform: translateY(8px) scale(0.97); }
    to { opacity: 1; transform: translateY(0) scale(1); }
}

.logout-confirm-icon {
    width: 56px;
    height: 56px;
    margin: 0 auto 14px;
    border-radius: 50%;
    background: #fff7df;
    color: #b45309;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
}

.logout-confirm-box h3 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #1f2937;
}

.logout-confirm-box p {
    margin: 0 0 20px;
    font-size: 13px;
    line-height: 1.6;
    color: #6b7280;
}

.logout-confirm-actions {
    display: flex;
    gap: 10px;
}

.logout-confirm-actions button {
    flex: 1;
    height: 40px;
    border-radius: 9px;
    font-weight: 800;
    font-size: 13px;
    cursor: pointer;
    border: 1px solid #e5e7eb;
}

.logout-confirm-cancel {
    background: #ffffff;
    color: #4b5563;
}

.logout-confirm-cancel:hover {
    background: #f9fafb;
}

.logout-confirm-yes {
    background: #f5c400;
    color: #1f2937;
    border-color: #f5c400 !important;
}

.logout-confirm-yes:hover {
    background: #e0b200;
}
</style>

<div class="logout-confirm-modal" id="logoutConfirmModal" aria-hidden="true">
    <div class="logout-confirm-box" role="dialog" aria-modal="true" aria-labelledby="logoutConfirmTitle">
        <div class="logout-confirm-icon"><i class="fa-solid fa-right-from-bracket"></i></div>
        <h3 id="logoutConfirmTitle">Keluar dari akun?</h3>
        <p>Anda akan keluar dari sesi ini. Pastikan pekerjaan Anda sudah tersimpan.</p>
        <div class="logout-confirm-actions">
            <button type="button" class="logout-confirm-cancel" id="logoutConfirmCancel">Batal</button>
            <button type="button" class="logout-confirm-yes" id="logoutConfirmYes">Ya, Keluar</button>
        </div>
    </div>
</div>

<script>
(function () {
    let pendingLogoutHref = "";
    const modal = document.getElementById("logoutConfirmModal");
    const btnCancel = document.getElementById("logoutConfirmCancel");
    const btnYes = document.getElementById("logoutConfirmYes");

    function openLogoutConfirm(href) {
        pendingLogoutHref = href;
        if (!modal) return;
        modal.classList.add("is-open");
        modal.setAttribute("aria-hidden", "false");
        if (btnCancel) btnCancel.focus();
    }

    function closeLogoutConfirm() {
        pendingLogoutHref = "";
        if (!modal) return;
        modal.classList.remove("is-open");
        modal.setAttribute("aria-hidden", "true");
    }

    document.addEventListener("click", function (event) {
        const link = event.target.closest("a.js-logout-confirm");
        if (!link) return;
        event.preventDefault();
        openLogoutConfirm(link.getAttribute("href") || "");
    });

    if (btnCancel) btnCancel.addEventListener("click", closeLogoutConfirm);
    if (btnYes) {
        btnYes.addEventListener("click", function () {
            if (pendingLogoutHref) window.location.href = pendingLogoutHref;
        });
    }
    if (modal) {
        modal.addEventListener("click", function (event) {
            if (event.target === modal) closeLogoutConfirm();
        });
    }
    document.addEventListener("keydown", function (event) {
        if (event.key === "Escape") closeLogoutConfirm();
    });
})();
</script>
