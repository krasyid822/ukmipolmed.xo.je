(() => {
    'use strict';

    const baseUrl = document.body.dataset.baseUrl || '/terpadu/tools/appstore';
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const themeBtn = document.getElementById('btn-theme-toggle');
    function syncThemeButton() {
        if (!themeBtn) return;
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
        themeBtn.textContent = isDark ? '☀️ Terang' : '🌙 Gelap';
        themeBtn.setAttribute('aria-pressed', isDark ? 'true' : 'false');
    }
    syncThemeButton();
    if (themeBtn) {
        themeBtn.addEventListener('click', (event) => {
            const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
            const next = current === 'dark' ? 'light' : 'dark';

            const applyTheme = () => {
                document.documentElement.setAttribute('data-theme', next);
                try {
                    localStorage.setItem('ukmi-theme', next);
                    localStorage.setItem('appstore_theme', next);
                } catch (e) {}
                syncThemeButton();
            };

            const prefersReducedMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (typeof document.startViewTransition !== 'function' || prefersReducedMotion) {
                applyTheme();
                return;
            }

            const rect = themeBtn.getBoundingClientRect();
            const hasPointerCoords = event && typeof event.clientX === 'number' && (event.clientX !== 0 || event.clientY !== 0);
            const x = hasPointerCoords ? event.clientX : rect.left + rect.width / 2;
            const y = hasPointerCoords ? event.clientY : rect.top + rect.height / 2;
            const endRadius = Math.hypot(
                Math.max(x, window.innerWidth - x),
                Math.max(y, window.innerHeight - y)
            );

            document.documentElement.classList.add('is-theme-transitioning');
            const transition = document.startViewTransition(() => {
                applyTheme();
            });

            transition.ready.then(() => {
                document.documentElement.animate(
                    {
                        clipPath: [
                            `circle(0px at ${x}px ${y}px)`,
                            `circle(${endRadius}px at ${x}px ${y}px)`,
                        ],
                    },
                    {
                        duration: 420,
                        easing: 'cubic-bezier(0.22, 1, 0.36, 1)',
                        pseudoElement: '::view-transition-new(root)',
                    }
                );
            }).catch(() => {});

            transition.finished.finally(() => {
                document.documentElement.classList.remove('is-theme-transitioning');
            });
        });
    }
    if (typeof MutationObserver === 'function') {
        new MutationObserver(syncThemeBtn).observe(document.documentElement, {
            attributes: true,
            attributeFilter: ['data-theme']
        });
    }

    // Portrait / mobile burger menu
    const topbar = document.getElementById('appstore-topbar');
    const menuToggle = document.getElementById('btn-menu-toggle');
    const topbarNav = document.getElementById('appstore-topbar-nav');
    if (topbar && menuToggle && topbarNav) {
        const setMenuOpen = (isOpen) => {
            topbar.classList.toggle('is-menu-open', isOpen);
            menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            menuToggle.setAttribute('aria-label', isOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi');
        };

        menuToggle.addEventListener('click', () => {
            setMenuOpen(!topbar.classList.contains('is-menu-open'));
        });

        document.addEventListener('click', (e) => {
            if (!topbar.classList.contains('is-menu-open')) return;
            if (e.target instanceof Node && !topbar.contains(e.target)) {
                setMenuOpen(false);
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && topbar.classList.contains('is-menu-open')) {
                setMenuOpen(false);
                menuToggle.focus();
            }
        });

        topbarNav.querySelectorAll('a.nav-link').forEach((link) => {
            link.addEventListener('click', () => setMenuOpen(false));
        });

        if (window.matchMedia) {
            const portraitQuery = window.matchMedia('(orientation: portrait), (max-width: 640px)');
            const onViewportChange = (ev) => {
                if (!ev.matches) setMenuOpen(false);
            };
            if (typeof portraitQuery.addEventListener === 'function') {
                portraitQuery.addEventListener('change', onViewportChange);
            } else if (typeof portraitQuery.addListener === 'function') {
                portraitQuery.addListener(onViewportChange);
            }
        }
    }

    window.AppLoading = {
        show(text = 'Memproses...') {
            if (typeof window.ukmiShowLoadingOverlay === 'function') {
                window.ukmiShowLoadingOverlay(text);
            }
        },
        hide() {
            if (typeof window.ukmiHideLoadingOverlay === 'function') {
                window.ukmiHideLoadingOverlay();
            }
        }
    };

    const modalOverlay = document.getElementById('appstore-modal-overlay');
    const modalTitle = document.getElementById('appstore-modal-title');
    const modalBody = document.getElementById('appstore-modal-body');
    const modalActions = document.getElementById('appstore-modal-actions');
    const modalClose = document.getElementById('appstore-modal-close');

    function closeModal() {
        if (!modalOverlay) return;
        modalOverlay.hidden = true;
        modalOverlay.setAttribute('aria-hidden', 'true');
        if (modalBody) modalBody.innerHTML = '';
        if (modalActions) modalActions.innerHTML = '';
    }

    if (modalClose) modalClose.addEventListener('click', closeModal);
    if (modalOverlay) {
        modalOverlay.addEventListener('click', (e) => {
            if (e.target === modalOverlay) closeModal();
        });
    }

    window.AppModal = {
        close: closeModal,
        alert(title, message) {
            return new Promise((resolve) => {
                if (!modalOverlay) return resolve();
                modalTitle.textContent = title || 'Informasi';
                modalBody.textContent = message || '';
                modalActions.innerHTML = '';
                const okBtn = document.createElement('button');
                okBtn.type = 'button';
                okBtn.className = 'btn';
                okBtn.textContent = 'Tutup';
                okBtn.addEventListener('click', () => { closeModal(); resolve(); });
                modalActions.appendChild(okBtn);
                modalOverlay.hidden = false;
                modalOverlay.setAttribute('aria-hidden', 'false');
            });
        },
        confirm(title, message) {
            return new Promise((resolve) => {
                if (!modalOverlay) return resolve(false);
                modalTitle.textContent = title || 'Konfirmasi';
                modalBody.textContent = message || '';
                modalActions.innerHTML = '';

                const cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'btn btn--ghost';
                cancelBtn.textContent = 'Batal';
                cancelBtn.addEventListener('click', () => { closeModal(); resolve(false); });

                const yesBtn = document.createElement('button');
                yesBtn.type = 'button';
                yesBtn.className = 'btn btn--danger';
                yesBtn.textContent = 'Ya, Lanjutkan';
                yesBtn.addEventListener('click', () => { closeModal(); resolve(true); });

                modalActions.appendChild(cancelBtn);
                modalActions.appendChild(yesBtn);
                modalOverlay.hidden = false;
                modalOverlay.setAttribute('aria-hidden', 'false');
            });
        },
        openHtml(title, html) {
            if (!modalOverlay) return;
            modalTitle.textContent = title || '';
            modalBody.innerHTML = html;
            modalActions.innerHTML = '';
            modalOverlay.hidden = false;
            modalOverlay.setAttribute('aria-hidden', 'false');
        }
    };

    // Logout handler
    const logoutBtn = document.getElementById('btn-logout');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', async () => {
            const ok = await AppModal.confirm('Keluar', 'Apakah Anda yakin ingin keluar dari akun pemilik toko?');
            if (!ok) return;
            AppLoading.show('Keluar...');
            try {
                const fd = new FormData();
                fd.append('redirect', `${baseUrl}/`);
                const res = await fetch('/logout', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: fd,
                });
                const data = await res.json();
                window.location.href = data.redirect || `${baseUrl}/`;
            } catch {
                AppLoading.hide();
                await AppModal.alert('Gagal', 'Terjadi kesalahan jaringan saat keluar.');
            }
        });
    }

    // Lightbox for screenshots
    document.querySelectorAll('[data-lightbox-src]').forEach((img) => {
        img.addEventListener('click', () => {
            const src = img.getAttribute('data-lightbox-src');
            const alt = img.getAttribute('alt') || 'Screenshot';
            AppModal.openHtml(alt, `<img src="${src}" alt="${alt}" style="width:100%;border-radius:8px;">`);
        });
    });

    // Generic AJAX form handler
    document.querySelectorAll('form[data-ajax-form]').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const action = form.getAttribute('action');
            if (!action) return;
            const loadingMsg = form.getAttribute('data-loading-text') || 'Menyimpan...';
            AppLoading.show(loadingMsg);
            try {
                const fd = new FormData(form);
                if (!fd.has('csrf_token')) fd.append('csrf_token', csrfToken);
                const res = await fetch(action, { method: 'POST', body: fd });
                const data = await res.json();
                AppLoading.hide();
                if (!res.ok || !data.ok) {
                    await AppModal.alert('Gagal', data.message || 'Terjadi kesalahan.');
                    return;
                }
                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }
                await AppModal.alert('Berhasil', data.message || 'Operasi berhasil.');
                window.location.reload();
            } catch {
                AppLoading.hide();
                await AppModal.alert('Kesalahan Jaringan', 'Tidak dapat terhubung ke server.');
            }
        });
    });

    // Create app modal handler
    const createModal = document.getElementById('appstore-create-modal');
    const createOpenBtn = document.getElementById('btn-open-create-modal');
    const createCloseBtn = document.getElementById('appstore-create-close');
    const createCancelBtn = document.getElementById('appstore-create-cancel');

    function closeCreateModal() {
        if (!createModal) return;
        createModal.hidden = true;
        createModal.setAttribute('aria-hidden', 'true');
    }

    if (createModal && createOpenBtn) {
        createOpenBtn.addEventListener('click', () => {
            createModal.hidden = false;
            createModal.setAttribute('aria-hidden', 'false');
        });
        if (createCloseBtn) createCloseBtn.addEventListener('click', closeCreateModal);
        if (createCancelBtn) createCancelBtn.addEventListener('click', closeCreateModal);
        createModal.addEventListener('click', (e) => {
            if (e.target === createModal) closeCreateModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !createModal.hidden) {
                closeCreateModal();
            }
        });
    }

    // Edit app modal handler
    const editModal = document.getElementById('appstore-edit-modal');
    const editForm = document.getElementById('appstore-edit-form');
    const editClose = document.getElementById('appstore-edit-close');
    const editCancel = document.getElementById('appstore-edit-cancel');

    function closeEditModal() {
        if (!editModal) return;
        editModal.hidden = true;
        editModal.setAttribute('aria-hidden', 'true');
    }

    if (editModal && editForm) {
        if (editClose) editClose.addEventListener('click', closeEditModal);
        if (editCancel) editCancel.addEventListener('click', closeEditModal);
        editModal.addEventListener('click', (e) => {
            if (e.target === editModal) closeEditModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !editModal.hidden) {
                closeEditModal();
            }
        });

        document.querySelectorAll('[data-edit-app]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const raw = btn.getAttribute('data-edit-app');
                if (!raw) return;
                let item;
                try {
                    item = JSON.parse(raw);
                } catch {
                    return;
                }
                const setVal = (id, val) => {
                    const el = document.getElementById(id);
                    if (el) el.value = val ?? '';
                };
                setVal('edit-app-id', item.id);
                setVal('edit-app-name', item.name);
                setVal('edit-app-version', item.version);
                setVal('edit-app-category', item.category || 'Lainnya');
                setVal('edit-app-short', item.short_desc);
                setVal('edit-app-desc', item.description);
                setVal('edit-app-source', item.source_type || 'github');
                setVal('edit-app-os', item.os || 'android');
                setVal('edit-app-release-url', item.release_url);

                const logoInput = document.getElementById('edit-app-logo');
                if (logoInput) logoInput.value = '';
                const ssInput = document.getElementById('edit-app-ss');
                if (ssInput) ssInput.value = '';

                editModal.hidden = false;
                editModal.setAttribute('aria-hidden', 'false');
            });
        });
    }

    // Review modal handler
    const reviewModal = document.getElementById('appstore-review-modal');
    const reviewForm = document.getElementById('appstore-review-form');
    const reviewTitle = document.getElementById('appstore-review-title');
    const reviewSubmitBtn = document.getElementById('appstore-review-submit');
    const reviewOpenBtn = document.getElementById('btn-open-review-modal');
    const reviewCloseBtn = document.getElementById('appstore-review-close');
    const reviewCancelBtn = document.getElementById('appstore-review-cancel');
    const revIdInput = document.getElementById('rev-id');
    const revAuthorInput = document.getElementById('rev-author');
    const revRatingInput = document.getElementById('rev-rating');
    const revCommentInput = document.getElementById('rev-comment');

    function closeReviewModal() {
        if (!reviewModal) return;
        reviewModal.hidden = true;
        reviewModal.setAttribute('aria-hidden', 'true');
    }

    if (reviewModal) {
        if (reviewOpenBtn) {
            reviewOpenBtn.addEventListener('click', () => {
                if (reviewForm) {
                    reviewForm.setAttribute('action', `${baseUrl}/api?action=review-create`);
                    reviewForm.setAttribute('data-loading-text', 'Mengirim ulasan...');
                }
                if (reviewTitle) reviewTitle.textContent = 'Buat Ulasan';
                if (reviewSubmitBtn) reviewSubmitBtn.textContent = 'Kirim Ulasan';
                if (revIdInput) revIdInput.value = '';
                if (revAuthorInput) revAuthorInput.value = '';
                if (revRatingInput) revRatingInput.value = '5';
                if (revCommentInput) revCommentInput.value = '';
                reviewModal.hidden = false;
                reviewModal.setAttribute('aria-hidden', 'false');
            });
        }
        document.querySelectorAll('[data-edit-review]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const raw = btn.getAttribute('data-edit-review');
                if (!raw) return;
                let item;
                try {
                    item = JSON.parse(raw);
                } catch {
                    return;
                }
                if (reviewForm) {
                    reviewForm.setAttribute('action', `${baseUrl}/api?action=review-update`);
                    reviewForm.setAttribute('data-loading-text', 'Menyimpan perubahan...');
                }
                if (reviewTitle) reviewTitle.textContent = 'Edit Ulasan';
                if (reviewSubmitBtn) reviewSubmitBtn.textContent = 'Simpan Perubahan';
                if (revIdInput) revIdInput.value = item.review_id || '';
                if (revAuthorInput) revAuthorInput.value = item.author_name || '';
                if (revRatingInput) revRatingInput.value = String(item.rating || '5');
                if (revCommentInput) revCommentInput.value = item.comment || '';
                reviewModal.hidden = false;
                reviewModal.setAttribute('aria-hidden', 'false');
            });
        });
        if (reviewCloseBtn) reviewCloseBtn.addEventListener('click', closeReviewModal);
        if (reviewCancelBtn) reviewCancelBtn.addEventListener('click', closeReviewModal);
        reviewModal.addEventListener('click', (e) => {
            if (e.target === reviewModal) closeReviewModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !reviewModal.hidden) {
                closeReviewModal();
            }
        });
    }

    // Delete app / review buttons
    document.querySelectorAll('[data-delete-url]').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const url = btn.getAttribute('data-delete-url');
            const confirmMsg = btn.getAttribute('data-confirm') || 'Yakin ingin menghapus item ini?';
            const ok = await AppModal.confirm('Konfirmasi Hapus', confirmMsg);
            if (!ok) return;

            AppLoading.show('Menghapus...');
            try {
                const fd = new FormData();
                fd.append('csrf_token', csrfToken);
                const payloadRaw = btn.getAttribute('data-payload');
                if (payloadRaw) {
                    const payload = JSON.parse(payloadRaw);
                    Object.entries(payload).forEach(([k, v]) => fd.append(k, String(v)));
                }
                const res = await fetch(url, { method: 'POST', body: fd });
                const data = await res.json();
                AppLoading.hide();
                if (!res.ok || !data.ok) {
                    await AppModal.alert('Gagal', data.message || 'Gagal menghapus.');
                    return;
                }
                await AppModal.alert('Berhasil', data.message || 'Berhasil dihapus.');
                window.location.reload();
            } catch {
                AppLoading.hide();
                await AppModal.alert('Kesalahan Jaringan', 'Gagal menghubungi server.');
            }
        });
    });

    // Live catalog search, dropdown filters, and OS pills
    const filterForm = document.getElementById('appstore-filter-form');
    const resultsContainer = document.getElementById('appstore-catalog-results');
    const catalogDataEl = document.getElementById('appstore-catalog-data');
    if (filterForm && resultsContainer && catalogDataEl) {
        let catalogApps = [];
        try {
            const parsed = JSON.parse(catalogDataEl.textContent || '[]');
            if (Array.isArray(parsed)) catalogApps = parsed;
        } catch {
            catalogApps = [];
        }

        const osInput = filterForm.querySelector('input[name="os"]');
        const qInput = filterForm.querySelector('input[name="q"]');
        const catSelect = filterForm.querySelector('select[name="category"]');
        const sortSelect = filterForm.querySelector('select[name="sort"]');
        const osPills = Array.from(document.querySelectorAll('.os-pills .os-pill'));

        let urlSyncTimer = null;

        const syncUrl = () => {
            const params = new URLSearchParams();
            const osVal = (osInput?.value || '').trim().toLowerCase();
            const qVal = (qInput?.value || '').trim();
            const catVal = (catSelect?.value || '').trim();
            const sortVal = (sortSelect?.value || 'newest').trim();

            if (osVal) params.set('os', osVal);
            if (qVal) params.set('q', qVal);
            if (catVal) params.set('category', catVal);
            if (sortVal && sortVal !== 'newest') params.set('sort', sortVal);

            const qs = params.toString();
            const nextUrl = qs ? `${baseUrl}/?${qs}` : `${baseUrl}/`;
            try {
                window.history.replaceState(null, '', nextUrl);
            } catch {}
        };

        const createAppCard = (app) => {
            const article = document.createElement('article');
            article.className = 'app-card';

            const head = document.createElement('div');
            head.className = 'app-card__head';

            const logo = document.createElement('img');
            logo.src = app.logo_src || '';
            logo.alt = `Logo aplikasi ${app.name || ''}`;
            logo.className = 'app-card__logo';
            logo.loading = 'lazy';
            logo.width = 56;
            logo.height = 56;

            const info = document.createElement('div');

            const title = document.createElement('h2');
            title.className = 'app-card__title';
            const titleLink = document.createElement('a');
            titleLink.href = app.detail_url || `${baseUrl}/`;
            titleLink.textContent = app.name || '';
            title.appendChild(titleLink);

            const store = document.createElement('div');
            store.className = 'app-card__store';
            if (app.creator_profile_url) {
                const storeLink = document.createElement('a');
                storeLink.href = app.creator_profile_url;
                storeLink.textContent = app.store_name || '';
                store.appendChild(storeLink);
            } else {
                store.appendChild(document.createTextNode(app.store_name || ''));
            }
            store.appendChild(document.createTextNode(` \u2022 ${app.version || '1.0'}`));

            info.appendChild(title);
            info.appendChild(store);
            head.appendChild(logo);
            head.appendChild(info);

            const desc = document.createElement('p');
            desc.className = 'app-card__desc';
            desc.textContent = app.short_desc || '';

            const meta = document.createElement('div');
            meta.className = 'app-card__meta';

            const osKey = String(app.os || '').toLowerCase();
            const badge = document.createElement('span');
            badge.className = `badge badge--${osKey}`;
            badge.textContent = app.os_label || osKey.toUpperCase();

            const rating = document.createElement('span');
            const ratingAvg = Number(app.rating_avg || 0).toFixed(1);
            const ratingCount = Number(app.rating_count || 0);
            rating.textContent = `\u2605 ${ratingAvg} (${ratingCount})`;

            meta.appendChild(badge);
            meta.appendChild(rating);

            article.appendChild(head);
            article.appendChild(desc);
            article.appendChild(meta);
            return article;
        };

        const renderFiltered = (immediateUrlSync = false) => {
            const osVal = (osInput?.value || '').trim().toLowerCase();
            const qVal = (qInput?.value || '').trim().toLowerCase();
            const catVal = (catSelect?.value || '').trim();
            const sortVal = (sortSelect?.value || 'newest').trim();

            const filtered = catalogApps.filter((app) => {
                if (osVal && String(app.os || '').toLowerCase() !== osVal) return false;
                if (catVal && String(app.category || '') !== catVal) return false;
                if (qVal) {
                    const haystack = `${app.name || ''} ${app.short_desc || ''} ${app.store_name || ''}`.toLowerCase();
                    if (!haystack.includes(qVal)) return false;
                }
                return true;
            });

            filtered.sort((a, b) => {
                if (sortVal === 'rating') {
                    return Number(b.rating_avg || 0) - Number(a.rating_avg || 0);
                }
                if (sortVal === 'downloads') {
                    return Number(b.downloads || 0) - Number(a.downloads || 0);
                }
                const ua = String(a.updated_at || '');
                const ub = String(b.updated_at || '');
                return ub < ua ? -1 : (ub > ua ? 1 : 0);
            });

            resultsContainer.textContent = '';
            if (filtered.length === 0) {
                const emptyCard = document.createElement('div');
                emptyCard.className = 'card';
                const p = document.createElement('p');
                p.textContent = 'Belum ada aplikasi yang sesuai dengan filter saat ini.';
                emptyCard.appendChild(p);
                resultsContainer.appendChild(emptyCard);
            } else {
                const grid = document.createElement('section');
                grid.className = 'app-grid';
                grid.setAttribute('aria-label', 'Daftar Aplikasi');
                const frag = document.createDocumentFragment();
                filtered.forEach((app) => frag.appendChild(createAppCard(app)));
                grid.appendChild(frag);
                resultsContainer.appendChild(grid);
            }

            if (urlSyncTimer) {
                window.clearTimeout(urlSyncTimer);
                urlSyncTimer = null;
            }
            if (immediateUrlSync) {
                syncUrl();
            } else {
                urlSyncTimer = window.setTimeout(syncUrl, 180);
            }
        };

        filterForm.addEventListener('submit', (e) => {
            e.preventDefault();
            renderFiltered(true);
        });

        if (qInput) {
            qInput.addEventListener('input', () => renderFiltered(false));
            qInput.addEventListener('search', () => renderFiltered(true));
        }
        if (catSelect) {
            catSelect.addEventListener('change', () => renderFiltered(true));
        }
        if (sortSelect) {
            sortSelect.addEventListener('change', () => renderFiltered(true));
        }

        osPills.forEach((pill) => {
            pill.addEventListener('click', (e) => {
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                e.preventDefault();
                const nextOs = (pill.getAttribute('data-os') || '').trim().toLowerCase();
                if (osInput) osInput.value = nextOs;
                osPills.forEach((el) => {
                    const active = el === pill;
                    el.classList.toggle('is-active', active);
                    if (active) {
                        el.setAttribute('aria-current', 'page');
                    } else {
                        el.removeAttribute('aria-current');
                    }
                });
                if (typeof pill.scrollIntoView === 'function') {
                    pill.scrollIntoView({ behavior: 'smooth', block: 'nearest', inline: 'nearest' });
                }
                renderFiltered(true);
            });
        });

        const activePill = document.querySelector('.os-pills .os-pill.is-active');
        if (activePill && typeof activePill.scrollIntoView === 'function') {
            activePill.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        }
    }

    const mdEditors = document.querySelectorAll('textarea[data-md-editor]');
    if (mdEditors.length > 0) {
        const mdActions = [
            { label: 'B', title: 'Tebal', before: '**', after: '**', placeholder: 'teks tebal' },
            { label: 'I', title: 'Miring', before: '*', after: '*', placeholder: 'teks miring' },
            { label: '</>', title: 'Kode', before: '`', after: '`', placeholder: 'kode' },
            { label: 'List', title: 'Daftar', before: '- ', after: '', placeholder: 'item daftar', lineStart: true },
            { label: 'Quote', title: 'Kutipan', before: '> ', after: '', placeholder: 'kutipan', lineStart: true },
            { label: 'Link', title: 'Tautan', before: '[', after: '](https://)', placeholder: 'teks tautan' },
        ];

        mdEditors.forEach((textarea) => {
            if (textarea.dataset.mdInit === '1') return;
            textarea.dataset.mdInit = '1';

            const toolbar = document.createElement('div');
            toolbar.className = 'md-toolbar';
            toolbar.setAttribute('role', 'toolbar');
            toolbar.setAttribute('aria-label', 'Format Markdown');

            mdActions.forEach((act) => {
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'md-toolbar__btn';
                btn.textContent = act.label;
                btn.title = act.title;
                btn.setAttribute('aria-label', act.title);
                btn.addEventListener('click', () => {
                    const start = textarea.selectionStart ?? textarea.value.length;
                    const end = textarea.selectionEnd ?? textarea.value.length;
                    const selected = textarea.value.slice(start, end);
                    const inner = selected || act.placeholder;
                    let prefix = act.before;
                    if (act.lineStart && start > 0 && textarea.value[start - 1] !== '\n') {
                        prefix = '\n' + prefix;
                    }
                    const insert = prefix + inner + act.after;
                    textarea.setRangeText(insert, start, end, 'select');
                    if (!selected) {
                        const selStart = start + prefix.length;
                        textarea.setSelectionRange(selStart, selStart + inner.length);
                    }
                    textarea.focus();
                });
                toolbar.appendChild(btn);
            });

            textarea.parentNode.insertBefore(toolbar, textarea);
        });
    }
})();
