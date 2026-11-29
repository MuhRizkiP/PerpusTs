// ============================================================
// js/auth.js — Script Frontend Google Sign-In + Sinkronisasi Lokal
// ============================================================

function showMessage(type, message) {
    const el = document.getElementById('auth-message');
    if (!el) return;

    el.textContent = message;
    el.className = `auth-message ${type}`;
    el.classList.remove('hidden');
}

function setLoading(btn, isLoading) {
    if (!btn) return;
    const textEl = btn.querySelector('.btn-text');
    const loadingEl = btn.querySelector('.btn-loading');

    btn.disabled = isLoading;
    if (textEl) textEl.classList.toggle('hidden', isLoading);
    if (loadingEl) loadingEl.classList.toggle('hidden', !isLoading);
}

// Helper sinkronisasi bookmark & riwayat tamu ke database setelah login
async function sinkronkanDataLokal(token) {
    try {
        const localBookmarks = JSON.parse(localStorage.getItem('bookmark')) || [];
        const localHistory = JSON.parse(localStorage.getItem('history')) || [];

        if (localBookmarks.length === 0 && localHistory.length === 0) {
            return;
        }

        const res = await fetch('/api/sync/local', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Authorization': `Bearer ${token}`
            },
            body: JSON.stringify({
                bookmarks: localBookmarks,
                history: localHistory
            })
        });

        if (res.ok) {
            localStorage.removeItem('bookmark');
            localStorage.removeItem('history');
        }
    } catch (err) {
        console.warn('Gagal sinkronisasi data lokal:', err);
    }
}

async function initAuthPage() {
    if (window.FirebaseAuthBridge) {
        await window.FirebaseAuthBridge.ready;
        const existingUser = window.FirebaseAuthBridge.getUser();
        if (existingUser) {
            window.location.href = existingUser.role === 'admin' ? '/admin/index.html' : '/index.html';
            return;
        }
    }

    const googleBtn = document.getElementById('btn-google-signin');
    if (!googleBtn) return;

    googleBtn.addEventListener('click', async () => {
        if (!window.FirebaseAuthBridge) {
            showMessage('error', 'Layanan autentikasi belum siap. Muat ulang halaman.');
            return;
        }

        setLoading(googleBtn, true);

        try {
            const { token, user } = await window.FirebaseAuthBridge.signInWithGoogle();
            await sinkronkanDataLokal(token);

            showMessage('success', 'Berhasil masuk! Mengalihkan...');
            setTimeout(() => {
                if (user && user.role === 'admin') {
                    window.location.href = '/admin/index.html';
                } else {
                    window.location.href = '/index.html';
                }
            }, 600);
        } catch (err) {
            console.error('Google Sign-In error:', err);
            const code = err && err.code ? err.code : '';
            if (code === 'auth/popup-closed-by-user' || code === 'auth/cancelled-popup-request') {
                showMessage('error', 'Jendela login Google ditutup sebelum proses selesai.');
            } else if (code === 'auth/popup-blocked') {
                showMessage('error', 'Popup diblokir browser. Izinkan popup untuk melanjutkan login.');
            } else {
                showMessage('error', err.message || 'Gagal masuk dengan Google. Silakan coba lagi.');
            }
        } finally {
            setLoading(googleBtn, false);
        }
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAuthPage);
} else {
    initAuthPage();
}
