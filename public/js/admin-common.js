/**
 * ============================================================
 * js/admin-common.js — Autentikasi & Shell Admin Terpusat
 * ============================================================
 */

window.adminReady = (async function () {
    'use strict';

    if (typeof API === 'undefined') {
        window.location.href = '../login.html';
        throw new Error('API helper missing');
    }

    await API.ready;
    const user = API.getUser();

    if (!user || user.role !== 'admin') {
        window.location.href = '../login.html';
        throw new Error('Unauthorized');
    }

    const bindTopbar = () => {
        const adminNameEl = document.getElementById('admin-display-name');
        if (adminNameEl) {
            adminNameEl.textContent = user.full_name || user.username;
        }

        const logoutBtn = document.getElementById('admin-logout-btn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', async () => {
                await API.logout(true);
                window.location.href = '../login.html';
            });
        }
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bindTopbar);
    } else {
        bindTopbar();
    }

    return user;
})();

function formatTglWaktu(isoString) {
    if (!isoString) return '-';
    const d = new Date(isoString);
    return d.toLocaleString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function aman(teks) {
    return String(teks || '').replace(/&/g, "&amp;").replace(/"/g, "&quot;").replace(/</g, "&lt;");
}
