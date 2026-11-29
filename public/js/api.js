/**
 * ============================================================
 * js/api.js — Helper Tunggal Pemanggilan API MYPERPUS
 * ============================================================
 * Menggunakan FirebaseAuthBridge (token disimpan di memory, bukan localStorage)
 */

const API = (function () {
    'use strict';

    const bridge = () => window.FirebaseAuthBridge;
    const ready = (bridge() && bridge().ready) ? bridge().ready : Promise.resolve();

    function getToken() {
        return bridge() ? bridge().getCachedToken() : null;
    }

    function getUser() {
        return bridge() ? bridge().getUser() : null;
    }

    function isLoggedIn() {
        return !!getUser();
    }

    function isAdmin() {
        const u = getUser();
        return !!u && u.role === 'admin';
    }

    async function refreshUser() {
        if (!bridge()) return null;
        return await bridge().refreshProfile();
    }

    function showToast(message, type = 'info') {
        const existing = document.querySelector('.toast-notification');
        if (existing) existing.remove();

        const toast = document.createElement('div');
        toast.className = `toast-notification ${type}`;
        toast.textContent = message;

        if (type === 'error') {
            toast.style.background = '#dc2626';
        } else if (type === 'success') {
            toast.style.background = '#16a34a';
        } else {
            toast.style.background = '#1e293b';
        }

        document.body.appendChild(toast);

        setTimeout(() => {
            toast.style.opacity = '0';
            toast.style.transition = 'opacity 0.3s ease';
            setTimeout(() => toast.remove(), 300);
        }, 2500);
    }

    async function logout(silent = false) {
        try {
            if (bridge()) {
                await bridge().signOutUser();
            }
        } catch (err) {
            console.warn('Logout warning:', err);
        }

        if (!silent) {
            showToast('Sesi Anda telah berakhir. Silakan login kembali.', 'error');
            setTimeout(() => {
                window.location.href = '/login.html';
            }, 800);
        }
    }

    async function request(endpoint, options = {}) {
        await ready;

        const headers = { ...(options.headers || {}) };
        let token = null;

        if (bridge()) {
            token = await bridge().getToken();
        }

        if (token) {
            headers['Authorization'] = `Bearer ${token}`;
        }

        const fetchOptions = { ...options, headers };

        if (fetchOptions.body && typeof fetchOptions.body === 'object' && !(fetchOptions.body instanceof FormData)) {
            headers['Content-Type'] = 'application/json';
            fetchOptions.body = JSON.stringify(fetchOptions.body);
        }

        const res = await fetch(endpoint, fetchOptions);

        if (res.status === 401 && !options.skipAuthRedirect) {
            await logout(false);
            throw new Error('Sesi berakhir');
        }

        const data = await res.json().catch(() => ({
            success: false,
            message: 'Gagal memproses respons server'
        }));

        if (!res.ok) {
            const errMsg = data.message || (data.errors ? data.errors.join(', ') : 'Terjadi kesalahan');
            throw new Error(errMsg);
        }

        return data;
    }

    return {
        ready,
        getToken,
        getUser,
        isLoggedIn,
        isAdmin,
        refreshUser,
        showToast,
        logout,
        get:    (url, opts)       => request(url, { method: 'GET', ...opts }),
        post:   (url, body, opts) => request(url, { method: 'POST', body, ...opts }),
        put:    (url, body, opts) => request(url, { method: 'PUT', body, ...opts }),
        patch:  (url, body, opts) => request(url, { method: 'PATCH', body, ...opts }),
        delete: (url, opts)       => request(url, { method: 'DELETE', ...opts }),
    };
})();
