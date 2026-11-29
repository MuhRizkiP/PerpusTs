// ============================================================
// js/reader.js — Pembaca Buku Lengkap Internal MYPERPUS
// ============================================================

(function () {
    'use strict';

    const params = new URLSearchParams(window.location.search);
    const bookId = params.get('id');
    const urlPage = parseInt(params.get('page') || '', 10);

    const backLink = document.getElementById('reader-back-link');
    const titleEl = document.getElementById('reader-title');
    const authorEl = document.getElementById('reader-author');
    const statusEl = document.getElementById('reader-status');
    const contentEl = document.getElementById('reader-content');
    const bottomBar = document.getElementById('reader-bottom-bar');
    const chapterSelect = document.getElementById('reader-chapter-select');
    const themeSelect = document.getElementById('reader-theme-select');
    const btnFontDec = document.getElementById('btn-font-dec');
    const btnFontInc = document.getElementById('btn-font-inc');
    const btnPrev = document.getElementById('btn-prev-page');
    const btnNext = document.getElementById('btn-next-page');
    const inputPage = document.getElementById('input-page-num');
    const totalPagesEl = document.getElementById('reader-total-pages');
    const progressFill = document.getElementById('reader-progress-fill');

    let currentPage = 1;
    let totalPages = 1;
    let historyLogged = false;
    let chaptersPopulated = false;
    let fontSize = parseInt(localStorage.getItem('reader_font_size') || '18', 10) || 18;
    const savedTheme = localStorage.getItem('reader_theme') || 'light';

    if (bookId && backLink) {
        backLink.href = 'detail.html?id=' + encodeURIComponent(bookId);
    }

    function applyTheme(theme) {
        document.body.classList.remove('theme-sepia', 'theme-dark');
        if (theme === 'sepia') document.body.classList.add('theme-sepia');
        if (theme === 'dark') document.body.classList.add('theme-dark');
        if (themeSelect) themeSelect.value = theme;
        localStorage.setItem('reader_theme', theme);
    }

    function applyFontSize(size) {
        fontSize = Math.min(26, Math.max(14, size));
        contentEl.style.fontSize = fontSize + 'px';
        localStorage.setItem('reader_font_size', String(fontSize));
    }

    applyTheme(savedTheme);
    applyFontSize(fontSize);

    if (themeSelect) {
        themeSelect.addEventListener('change', () => applyTheme(themeSelect.value));
    }
    if (btnFontDec) {
        btnFontDec.addEventListener('click', () => applyFontSize(fontSize - 2));
    }
    if (btnFontInc) {
        btnFontInc.addEventListener('click', () => applyFontSize(fontSize + 2));
    }

    async function recordReadingHistory(bookData) {
        if (historyLogged) return;
        historyLogged = true;
        const cover = `/api/books/${bookData.book_id}/cover?title=${encodeURIComponent(bookData.title)}&author=${encodeURIComponent(bookData.authors)}`;

        try {
            if (typeof API !== 'undefined' && API.ready) {
                await API.ready;
                if (API.isLoggedIn()) {
                    await API.post(
                        '/api/history',
                        {
                            book_id: bookData.book_id,
                            title: bookData.title,
                            cover,
                            authors: bookData.authors,
                        },
                        { silentError: true }
                    );
                    return;
                }
            }
        } catch {
            // fallback to guest local history below
        }

        let daftar = JSON.parse(localStorage.getItem('history')) || [];
        daftar = daftar.filter((h) => String(h.id) !== String(bookData.book_id));
        daftar.unshift({
            id: bookData.book_id,
            judul: bookData.title,
            cover,
            penulis: bookData.authors,
            waktu: Date.now(),
        });
        localStorage.setItem('history', JSON.stringify(daftar.slice(0, 30)));
    }

    function renderParagraphs(text) {
        contentEl.innerHTML = '';
        const headingRegex = /^(chapter|book|part|act|letter|epilogue|prologue|preface|introduction)\b[^\n]{0,70}$/i;
        const paragraphs = String(text || '').split('\n\n').filter(Boolean);

        for (const pText of paragraphs) {
            const p = document.createElement('p');
            if (pText.length <= 80 && headingRegex.test(pText)) {
                p.className = 'reader-heading';
            }
            p.textContent = pText;
            contentEl.appendChild(p);
        }
    }

    async function loadPage(pageNum) {
        if (!bookId) {
            statusEl.textContent = 'Buku tidak dipilih. Silakan kembali ke katalog.';
            return;
        }

        statusEl.textContent = `Memuat halaman ${pageNum}...`;
        statusEl.classList.remove('hidden');
        contentEl.classList.add('hidden');

        try {
            const res = await fetch(`/api/books/${encodeURIComponent(bookId)}/read?page=${pageNum}`);
            const raw = await res.text();
            if (!raw || raw.trimStart().startsWith('<')) {
                throw new Error('Respons server tidak valid');
            }
            const json = JSON.parse(raw);

            if (!res.ok || !json.success) {
                throw new Error(json.message || 'Gagal memuat isi buku.');
            }

            const data = json.data;
            currentPage = data.page;
            totalPages = data.total_pages;

            document.title = `${data.title} (Hal. ${currentPage}) - MYPERPUS`;
            titleEl.textContent = data.title;
            authorEl.textContent = `${data.authors} • Halaman ${currentPage} dari ${totalPages}`;

            renderParagraphs(data.content);

            statusEl.classList.add('hidden');
            contentEl.classList.remove('hidden');
            bottomBar.classList.remove('hidden');

            inputPage.value = String(currentPage);
            inputPage.max = String(totalPages);
            totalPagesEl.textContent = `dari ${totalPages}`;
            btnPrev.disabled = currentPage <= 1;
            btnNext.disabled = currentPage >= totalPages;

            const pct = totalPages > 0 ? Math.round((currentPage / totalPages) * 100) : 100;
            progressFill.style.width = `${pct}%`;

            localStorage.setItem(`reader_page_${bookId}`, String(currentPage));

            const newUrl = new URL(window.location.href);
            newUrl.searchParams.set('page', String(currentPage));
            window.history.replaceState(null, '', newUrl.toString());

            if (!chaptersPopulated && Array.isArray(data.chapters) && data.chapters.length > 0) {
                chaptersPopulated = true;
                chapterSelect.classList.remove('hidden');
                for (const ch of data.chapters) {
                    const opt = document.createElement('option');
                    opt.value = String(ch.page);
                    opt.textContent = `${ch.title} (Hal. ${ch.page})`;
                    chapterSelect.appendChild(opt);
                }
            }

            window.scrollTo({ top: 0, behavior: 'smooth' });
            recordReadingHistory(data);
        } catch (err) {
            statusEl.textContent = err.message || 'Teks buku gagal dimuat.';
            statusEl.classList.remove('hidden');
            contentEl.classList.add('hidden');
        }
    }

    if (btnPrev) {
        btnPrev.addEventListener('click', () => {
            if (currentPage > 1) loadPage(currentPage - 1);
        });
    }

    if (btnNext) {
        btnNext.addEventListener('click', () => {
            if (currentPage < totalPages) loadPage(currentPage + 1);
        });
    }

    if (inputPage) {
        inputPage.addEventListener('change', () => {
            const target = Math.min(Math.max(1, parseInt(inputPage.value, 10) || 1), totalPages);
            loadPage(target);
        });
    }

    if (chapterSelect) {
        chapterSelect.addEventListener('change', () => {
            const p = parseInt(chapterSelect.value, 10);
            if (p > 0) {
                loadPage(p);
                chapterSelect.value = '';
            }
        });
    }

    document.addEventListener('keydown', (e) => {
        if (e.target && (e.target.tagName === 'INPUT' || e.target.tagName === 'SELECT')) return;
        if (e.key === 'ArrowLeft' && currentPage > 1) loadPage(currentPage - 1);
        if (e.key === 'ArrowRight' && currentPage < totalPages) loadPage(currentPage + 1);
    });

    const initialPage =
        Number.isInteger(urlPage) && urlPage > 0
            ? urlPage
            : parseInt(localStorage.getItem(`reader_page_${bookId}`) || '1', 10) || 1;

    loadPage(initialPage);
})();
