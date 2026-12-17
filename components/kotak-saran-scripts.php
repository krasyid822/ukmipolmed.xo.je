<script src="/components/pdfjs-loader.js"></script>
<script>
(function () {
    const VOTER_KEY = 'ukmi_ks_voter';

    function getCookie(name) {
        const m = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]+)'));
        return m ? decodeURIComponent(m[1]) : '';
    }

    function setCookie(name, val) {
        const secure = location.protocol === 'https:' ? '; Secure' : '';
        document.cookie = name + '=' + encodeURIComponent(val) + '; path=/; max-age=' + (365 * 24 * 3600) + '; SameSite=Lax' + secure;
    }

    function ensureVoterToken() {
        let token = '';
        try {
            token = localStorage.getItem(VOTER_KEY) || '';
        } catch (e) {}
        if (!/^[a-f0-9]{32,64}$/i.test(token)) {
            token = getCookie(VOTER_KEY);
        }
        if (/^[a-f0-9]{32,64}$/i.test(token)) {
            try { localStorage.setItem(VOTER_KEY, token); } catch (e) {}
            if (!getCookie(VOTER_KEY)) setCookie(VOTER_KEY, token);
        }
        return token;
    }

    function saveVoterToken(token) {
        if (!/^[a-f0-9]{32,64}$/i.test(token || '')) return;
        try { localStorage.setItem(VOTER_KEY, token); } catch (e) {}
        setCookie(VOTER_KEY, token);
    }

    const loadPdfJs = () => window.ukmiLoadPdfJs();

    function drawHighlight(canvas, rects, activeRect = null) {
        if (!canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        const list = Array.isArray(rects) ? rects : (rects ? [rects] : []);
        list.forEach((rect) => {
            if (!rect || rect.w <= 0.005 || rect.h <= 0.005) return;
            const isActive = activeRect && rect === activeRect;
            const x = rect.x * canvas.width;
            const y = rect.y * canvas.height;
            const w = rect.w * canvas.width;
            const h = rect.h * canvas.height;
            ctx.fillStyle = isActive ? 'rgba(250, 204, 21, 0.46)' : 'rgba(250, 204, 21, 0.32)';
            ctx.fillRect(x, y, w, h);
            ctx.strokeStyle = isActive ? 'rgba(234, 88, 12, 1)' : 'rgba(217, 119, 6, 0.9)';
            ctx.lineWidth = isActive ? 3 : 2;
            ctx.strokeRect(x, y, w, h);
        });
    }

    async function renderPdfPage(pdfDoc, pageNum, pdfCanvas, hlCanvas, highlightRect, activeRect = null) {
        const clamped = Math.max(1, Math.min(pageNum, pdfDoc.numPages));
        const page = await pdfDoc.getPage(clamped);
        const containerWidth = (pdfCanvas.parentElement && pdfCanvas.parentElement.clientWidth) ? pdfCanvas.parentElement.clientWidth - 4 : 680;
        const baseViewport = page.getViewport({ scale: 1 });
        const scale = Math.max(0.6, Math.min(1.8, containerWidth / baseViewport.width));
        const viewport = page.getViewport({ scale });

        pdfCanvas.width = Math.floor(viewport.width);
        pdfCanvas.height = Math.floor(viewport.height);
        hlCanvas.width = pdfCanvas.width;
        hlCanvas.height = pdfCanvas.height;

        const ctx = pdfCanvas.getContext('2d');
        await page.render({ canvasContext: ctx, viewport }).promise;
        drawHighlight(hlCanvas, highlightRect, activeRect);
        return clamped;
    }

    // Composer toggle & mode switch
    const toggleBtn = document.getElementById('ks-toggle-composer');
    const cancelBtn = document.getElementById('ks-cancel-composer');
    const composerCard = document.getElementById('ks-composer-card');
    const docFields = document.getElementById('ks-doc-fields');
    const docSelect = document.getElementById('ks-doc-select');
    const docSection = document.getElementById('ks-doc-section');
    const docSectionField = document.getElementById('ks-doc-section-field');
    const docQuoteField = document.getElementById('ks-doc-quote-field');
    const docSectionChips = document.getElementById('ks-doc-section-chips');
    const pdfPicker = document.getElementById('ks-pdf-picker');
    const postModeInput = document.getElementById('ks-post-mode');
    const defaultPostMode = (postModeInput && postModeInput.value === 'umum') ? 'umum' : 'aturan';

    if (toggleBtn && composerCard) {
        const ksHeader = toggleBtn.closest('.ks-header');
        const applyToggleVisual = (isOpen) => {
            toggleBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            toggleBtn.classList.toggle('is-open', isOpen);
            toggleBtn.textContent = isOpen ? '× Tutup Form' : '+ Buat Postingan';
            if (ksHeader) ksHeader.classList.toggle('is-composer-open', isOpen);
        };

        const setComposerOpen = (open, sourceEl = null) => {
            const shouldOpen = Boolean(open);
            const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const anchorEl = sourceEl || toggleBtn;

            const scrollToComposer = (focusTitle) => {
                composerCard.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                if (!reduceMotion) {
                    composerCard.classList.remove('ks-composer-edit-focus');
                    void composerCard.offsetWidth;
                    composerCard.classList.add('ks-composer-edit-focus');
                    setTimeout(() => composerCard.classList.remove('ks-composer-edit-focus'), 760);
                }
                if (focusTitle) {
                    const titleEl = document.getElementById('ks-title');
                    titleEl?.focus({ preventScroll: true });
                }
            };

            if (shouldOpen === !composerCard.hidden) {
                if (shouldOpen && sourceEl) {
                    scrollToComposer(true);
                }
                return;
            }

            toggleBtn.setAttribute('aria-expanded', shouldOpen ? 'true' : 'false');

            const runFallbackReveal = () => {
                if (!shouldOpen || reduceMotion) return;
                composerCard.classList.remove('ks-composer-entering');
                void composerCard.offsetWidth;
                composerCard.classList.add('ks-composer-entering');
                const cleanup = () => composerCard.classList.remove('ks-composer-entering');
                composerCard.addEventListener('animationend', cleanup, { once: true });
                setTimeout(cleanup, 350);
            };

            if (typeof document.startViewTransition === 'function' && !reduceMotion) {
                if (shouldOpen) {
                    anchorEl.style.viewTransitionName = 'ks-composer-morph';
                } else {
                    composerCard.style.viewTransitionName = 'ks-composer-morph';
                }

                const transition = document.startViewTransition(() => {
                    applyToggleVisual(shouldOpen);
                    if (shouldOpen) {
                        anchorEl.style.viewTransitionName = '';
                        composerCard.hidden = false;
                        composerCard.style.viewTransitionName = 'ks-composer-morph';
                    } else {
                        composerCard.style.viewTransitionName = '';
                        composerCard.hidden = true;
                        anchorEl.style.viewTransitionName = 'ks-composer-morph';
                    }
                });

                transition.updateCallbackDone?.catch(() => {});
                transition.ready?.catch(() => {
                    if (shouldOpen) runFallbackReveal();
                });
                transition.finished
                    .catch(() => {})
                    .finally(() => {
                        anchorEl.style.viewTransitionName = '';
                        composerCard.style.viewTransitionName = '';
                        if (shouldOpen) {
                            scrollToComposer(Boolean(sourceEl));
                        } else {
                            toggleBtn?.focus({ preventScroll: true });
                        }
                    });
                return;
            }

            applyToggleVisual(shouldOpen);
            composerCard.hidden = !shouldOpen;
            runFallbackReveal();
            if (shouldOpen) {
                scrollToComposer(Boolean(sourceEl));
            } else {
                toggleBtn?.focus({ preventScroll: true });
            }
        };

        toggleBtn.addEventListener('click', () => {
            const willOpen = composerCard.hidden;
            if (willOpen) {
                if (typeof resetComposerToCreateMode === 'function') {
                    resetComposerToCreateMode();
                }
                if (typeof restoreKsDraft === 'function') {
                    restoreKsDraft();
                }
            } else if (typeof resetComposerToCreateMode === 'function') {
                resetComposerToCreateMode();
            }
            setComposerOpen(willOpen);
        });
        if (cancelBtn) {
            cancelBtn.addEventListener('click', () => {
                if (typeof resetComposerToCreateMode === 'function') {
                    resetComposerToCreateMode();
                }
                setComposerOpen(false);
            });
        }
        window.__ksSetComposerOpen = setComposerOpen;
    }

    const addDocBtn = null;
    const selectedDocsList = document.getElementById('ks-selected-docs-list');
    const docRefsJsonInput = document.getElementById('ks-doc-refs-json');
    const docQuote = document.getElementById('ks-doc-quote');
    const docQuoteLabel = document.getElementById('ks-doc-quote-label');
    const composerTitleEl = document.getElementById('ks-composer-title');
    const formActionInput = document.getElementById('ks-form-action');
    const editPostIdInput = document.getElementById('ks-edit-post-id');
    const parentPostIdInput = document.getElementById('ks-parent-post-id');
    const parentContextEl = document.getElementById('ks-parent-context');
    const submitBtnEl = document.getElementById('ks-submit-btn');
    const authorInput = document.getElementById('ks-author');
    const titleInput = document.getElementById('ks-title');
    const bodyInput = document.getElementById('ks-body');
    const selectedDocs = [];
    let activeDocId = '';
    const KS_DRAFT_KEY = 'ukmi_ks_post_draft_v1';

    function clearKsDraft() {
        try { localStorage.removeItem(KS_DRAFT_KEY); } catch (_) {}
    }

    async function hydrateSelectedDocsFromArray(docs) {
        selectedDocs.length = 0;
        activeDocId = '';
        if (Array.isArray(docs)) {
            docs.forEach((d) => {
                if (!d || typeof d !== 'object') return;
                const docId = String(d.doc_id || '').trim();
                if (!docId || selectedDocs.some((x) => x.doc_id === docId)) return;
                const opt = docSelect ? Array.from(docSelect.options).find((o) => o.value === docId) : null;
                selectedDocs.push({
                    doc_id: docId,
                    doc_title: String(d.doc_title || (opt ? opt.textContent : docId) || docId),
                    doc_page: Math.max(1, Number(d.doc_page || 1)),
                    section: String(d.section || ''),
                    quote: String(d.quote || ''),
                    highlights: Array.isArray(d.highlights) ? d.highlights : []
                });
            });
        }
        renderSelectedDocs();
        if (selectedDocs.length > 0) {
            await activateDoc(selectedDocs[0].doc_id);
        } else {
            syncModeUI();
        }
    }

    function saveKsDraft() {
        if (formActionInput && formActionInput.value && formActionInput.value !== 'create_post') return;
        const isAturan = !postModeInput || postModeInput.value === 'aturan';
        if (isAturan) {
            saveActiveDocState();
        }
        const draft = {
            author: authorInput ? authorInput.value : '',
            title: titleInput ? titleInput.value : '',
            body: bodyInput ? bodyInput.value : '',
            post_mode: postModeInput ? postModeInput.value : defaultPostMode,
            doc_section: docSection ? docSection.value : '',
            doc_quote: docQuote ? docQuote.value : '',
            selected_docs: selectedDocs.map((d) => ({
                doc_id: d.doc_id,
                doc_title: d.doc_title,
                doc_page: d.doc_page,
                section: d.section,
                quote: d.quote,
                highlights: Array.isArray(d.highlights) ? d.highlights : []
            }))
        };
        const hasContent = Boolean(
            draft.title.trim()
            || draft.body.trim()
            || draft.doc_section.trim()
            || draft.doc_quote.trim()
            || draft.selected_docs.length > 0
        );
        try {
            if (hasContent) {
                localStorage.setItem(KS_DRAFT_KEY, JSON.stringify(draft));
            } else {
                localStorage.removeItem(KS_DRAFT_KEY);
            }
        } catch (_) {}
    }

    async function restoreKsDraft() {
        let raw = null;
        try { raw = localStorage.getItem(KS_DRAFT_KEY); } catch (_) {}
        if (!raw) return;
        let draft = null;
        try { draft = JSON.parse(raw); } catch (_) { return; }
        if (!draft || typeof draft !== 'object') return;

        if (postModeInput && (draft.post_mode === 'umum' || draft.post_mode === 'aturan')) {
            postModeInput.value = draft.post_mode;
        }
        if (authorInput && typeof draft.author === 'string') authorInput.value = draft.author;
        if (titleInput && typeof draft.title === 'string') titleInput.value = draft.title;
        if (bodyInput && typeof draft.body === 'string') bodyInput.value = draft.body;
        if (Array.isArray(draft.selected_docs) && draft.selected_docs.length > 0) {
            await hydrateSelectedDocsFromArray(draft.selected_docs);
        } else {
            if (docSection && typeof draft.doc_section === 'string') {
                docSection.value = draft.doc_section;
                renderDocSectionChips();
            }
            if (docQuote && typeof draft.doc_quote === 'string') {
                docQuote.value = draft.doc_quote;
            }
            syncModeUI();
        }
    }

    if (window.location.hash && window.location.hash.indexOf('#post-') === 0) {
        clearKsDraft();
    }

    function resetComposerToCreateMode() {
        if (formActionInput) formActionInput.value = 'create_post';
        if (editPostIdInput) editPostIdInput.value = '';
        if (parentPostIdInput) parentPostIdInput.value = '';
        if (parentContextEl) {
            parentContextEl.textContent = '';
            parentContextEl.hidden = true;
        }
        if (composerTitleEl) composerTitleEl.textContent = 'Buat Postingan Kotak Saran';
        if (submitBtnEl) submitBtnEl.textContent = 'Kirim Postingan';
        if (postModeInput) postModeInput.value = defaultPostMode;
        if (authorInput) authorInput.value = '';
        if (titleInput) titleInput.value = '';
        if (bodyInput) bodyInput.value = '';
        if (docSection) docSection.value = '';
        renderDocSectionChips();
        if (docQuote) docQuote.value = '';
        if (docSelect) docSelect.value = '';
        selectedDocs.length = 0;
        activeDocId = '';
        if (docRefsJsonInput) docRefsJsonInput.value = '';
        renderSelectedDocs();
        loadComposerDoc('');
    }

    function syncModeUI() {
        const isAturan = !postModeInput || postModeInput.value === 'aturan';
        const isSubPost = Boolean(parentPostIdInput && parentPostIdInput.value.trim() !== '');
        const hasSelectedDoc = selectedDocs.length > 0;
        const showDocDetailFields = isAturan && hasSelectedDoc;
        if (docFields) docFields.hidden = !isAturan;
        if (docSelect) docSelect.required = false;
        if (docSectionField) docSectionField.hidden = !showDocDetailFields;
        if (docQuoteField) docQuoteField.hidden = !showDocDetailFields;
        if (docSection) {
            docSection.disabled = !showDocDetailFields;
            docSection.required = showDocDetailFields && !isSubPost;
        }
        if (docQuote) {
            docQuote.disabled = !showDocDetailFields;
        }
    }
    syncModeUI();

    // Composer PDF + Highlighter + Search
    const compPdfCanvas = document.getElementById('ks-composer-pdf-canvas');
    const compHlCanvas = document.getElementById('ks-composer-hl-canvas');
    const compPageInput = document.getElementById('ks-doc-page');
    const compTotalSpan = document.getElementById('ks-pdf-total');
    const compPrevBtn = document.getElementById('ks-pdf-prev');
    const compNextBtn = document.getElementById('ks-pdf-next');
    const compClearBtn = document.getElementById('ks-hl-clear');
    const compClearAllBtn = document.getElementById('ks-hl-clear-all');
    const compHlStatus = document.getElementById('ks-hl-status');
    const compHlChips = document.getElementById('ks-hl-chips');
    const hlX = document.getElementById('ks-hl-x');
    const hlY = document.getElementById('ks-hl-y');
    const hlW = document.getElementById('ks-hl-w');
    const hlH = document.getElementById('ks-hl-h');
    const highlightsJsonInput = document.getElementById('ks-highlights-json');
    const searchInput = document.getElementById('ks-pdf-search-input');
    const searchBtn = document.getElementById('ks-pdf-search-btn');
    const searchPrevBtn = document.getElementById('ks-pdf-search-prev');
    const searchNextBtn = document.getElementById('ks-pdf-search-next');
    const searchStatus = document.getElementById('ks-pdf-search-status');

    let composerPdf = null;
    let currentComposerPage = 1;
    let composerHighlights = [];
    let activeHighlightIdx = -1;
    let docTextCache = new Map();
    let searchMatches = [];
    let searchMatchIdx = -1;

    function getActiveHighlight() {
        if (activeHighlightIdx >= 0 && activeHighlightIdx < composerHighlights.length) {
            return composerHighlights[activeHighlightIdx];
        }
        return null;
    }

    function syncQuoteInputFromActiveHighlight() {
        const curHl = getActiveHighlight();
        if (docQuote) {
            docQuote.value = curHl ? (curHl.quote || '') : '';
        }
    }

    if (docQuote) {
        docQuote.addEventListener('input', () => {
            const curHl = getActiveHighlight();
            if (curHl) {
                curHl.quote = docQuote.value;
            }
        });
    }

    function syncHighlightState() {
        const sorted = composerHighlights.slice();

        if (docQuoteLabel) {
            const curHl = getActiveHighlight();
            docQuoteLabel.textContent = curHl
                ? ('Kutipan Teks — Sorotan #' + (activeHighlightIdx + 1) + ' (Hal. ' + curHl.page + ', opsional)')
                : 'Kutipan Teks yang Dimaksud';
        }

        if (highlightsJsonInput) {
            highlightsJsonInput.value = sorted.length > 0 ? JSON.stringify(sorted) : '';
        }

        const first = sorted[0] || null;
        if (!first) {
            if (hlX) hlX.value = '';
            if (hlY) hlY.value = '';
            if (hlW) hlW.value = '';
            if (hlH) hlH.value = '';
            if (compHlStatus) compHlStatus.textContent = 'Belum ada sorotan dipilih (opsional, namun sangat membantu).';
        } else {
            if (hlX) hlX.value = first.x.toFixed(4);
            if (hlY) hlY.value = first.y.toFixed(4);
            if (hlW) hlW.value = first.w.toFixed(4);
            if (hlH) hlH.value = first.h.toFixed(4);
            if (compHlStatus) {
                compHlStatus.textContent = sorted.length === 1
                    ? '1 sorotan aktif (Hal. ' + first.page + ').'
                    : sorted.length + ' sorotan aktif.';
            }
        }

        if (compClearAllBtn) {
            compClearAllBtn.hidden = sorted.length <= 1;
        }

        if (compHlChips) {
            compHlChips.innerHTML = '';
            const pageCounts = new Map();
            sorted.forEach((item) => {
                pageCounts.set(item.page, (pageCounts.get(item.page) || 0) + 1);
            });
            const pageSeen = new Map();
            sorted.forEach((item, idx) => {
                const n = (pageSeen.get(item.page) || 0) + 1;
                pageSeen.set(item.page, n);
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'ks-hl-chip' + (idx === activeHighlightIdx ? ' active' : '');
                chip.textContent = (pageCounts.get(item.page) > 1)
                    ? ('Hal. ' + item.page + ' #' + n)
                    : ('Hal. ' + item.page);
                chip.addEventListener('click', () => {
                    activeHighlightIdx = idx;
                    if (item.page !== currentComposerPage) {
                        goComposerPage(item.page);
                    } else {
                        syncHighlightState();
                        syncQuoteInputFromActiveHighlight();
                    }
                });
                compHlChips.appendChild(chip);
            });
        }

        const pageRects = composerHighlights.filter((h) => h.page === currentComposerPage);
        const curHl = getActiveHighlight();
        drawHighlight(compHlCanvas, pageRects, curHl && curHl.page === currentComposerPage ? curHl : null);
    }

    function resetSearchState() {
        docTextCache = new Map();
        searchMatches = [];
        searchMatchIdx = -1;
        if (searchInput) searchInput.value = '';
        if (searchPrevBtn) searchPrevBtn.hidden = true;
        if (searchNextBtn) searchNextBtn.hidden = true;
        if (searchStatus) searchStatus.textContent = '';
    }

    async function loadComposerDoc(docId) {
        if (!docId || !pdfPicker) {
            if (pdfPicker) pdfPicker.hidden = true;
            composerPdf = null;
            return;
        }
        pdfPicker.hidden = false;
        composerHighlights = [];
        activeHighlightIdx = -1;
        currentComposerPage = 1;
        resetSearchState();
        syncHighlightState();
        try {
            const pdfjsLib = await loadPdfJs();
            composerPdf = await pdfjsLib.getDocument('/dokumen?id=' + encodeURIComponent(docId)).promise;
            if (compTotalSpan) compTotalSpan.textContent = '/ ' + composerPdf.numPages;
            if (compPageInput) {
                compPageInput.max = String(composerPdf.numPages);
                compPageInput.value = '1';
            }
            const pageRects = composerHighlights.filter((h) => h.page === 1);
            await renderPdfPage(composerPdf, 1, compPdfCanvas, compHlCanvas, pageRects);
        } catch (err) {
            if (compHlStatus) compHlStatus.textContent = 'Gagal memuat PDF: ' + (err && err.message ? err.message : 'kesalahan jaringan');
        }
    }

    function collectCurrentHighlights() {
        const list = composerHighlights
            .filter((rect) => rect && rect.w > 0.005 && rect.h > 0.005)
            .map((rect) => ({
                page: rect.page,
                x: rect.x,
                y: rect.y,
                w: rect.w,
                h: rect.h,
                quote: (rect.quote || '').trim(),
            }));
        list.sort((a, b) => a.page - b.page);
        return list;
    }

    function parseDocSections(raw) {
        return String(raw || '').split(/[,;]+/).map((s) => s.trim()).filter(Boolean);
    }

    function renderDocSectionChips() {
        if (!docSectionChips || !docSection) return;
        const parts = parseDocSections(docSection.value);
        if (parts.length < 2) {
            docSectionChips.innerHTML = '';
            docSectionChips.hidden = true;
            return;
        }
        docSectionChips.hidden = false;
        docSectionChips.innerHTML = '';

        const label = document.createElement('span');
        label.className = 'ks-section-chips-label';
        label.textContent = parts.length + ' bagian terdeteksi:';
        docSectionChips.appendChild(label);

        parts.forEach((part, idx) => {
            const chip = document.createElement('span');
            chip.className = 'ks-section-chip';

            const text = document.createElement('span');
            text.textContent = part;
            chip.appendChild(text);

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'ks-section-chip-remove';
            rm.setAttribute('aria-label', 'Hapus bagian ' + part);
            rm.textContent = '×';
            rm.addEventListener('click', () => {
                const nextParts = parts.filter((_, i) => i !== idx);
                docSection.value = nextParts.join(', ');
                renderDocSectionChips();
                saveActiveDocState();
            });
            chip.appendChild(rm);
            docSectionChips.appendChild(chip);
        });
    }

    if (docSection) {
        docSection.addEventListener('input', () => {
            renderDocSectionChips();
            saveActiveDocState();
        });
    }

    function saveActiveDocState() {
        if (!activeDocId) return;
        const item = selectedDocs.find((d) => d.doc_id === activeDocId);
        if (!item) return;
        item.page = Math.max(1, parseInt((compPageInput && compPageInput.value) || '1', 10) || 1);
        item.section = docSection ? docSection.value.trim() : '';
        item.highlights = collectCurrentHighlights();
        item.quote = (item.highlights.length === 0 && docQuote) ? docQuote.value.trim() : '';
    }

    function renderSelectedDocs() {
        if (!selectedDocsList) return;
        selectedDocsList.innerHTML = '';
        selectedDocsList.hidden = selectedDocs.length === 0;
        selectedDocs.forEach((item) => {
            const chip = document.createElement('div');
            chip.className = 'ks-selected-doc-chip' + (item.doc_id === activeDocId ? ' active' : '');
            chip.setAttribute('data-doc-id', item.doc_id);

            const label = document.createElement('span');
            const hlCount = Array.isArray(item.highlights) ? item.highlights.length : 0;
            label.textContent = item.doc_title + (hlCount > 0 ? ' (' + hlCount + ' sorotan)' : '');
            chip.appendChild(label);

            const rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'ks-selected-doc-remove';
            rm.setAttribute('aria-label', 'Hapus ' + item.doc_title);
            rm.textContent = '×';
            rm.addEventListener('click', (ev) => {
                ev.stopPropagation();
                removeDocSelection(item.doc_id);
            });
            chip.appendChild(rm);

            chip.addEventListener('click', () => activateDoc(item.doc_id));
            selectedDocsList.appendChild(chip);
        });
        syncModeUI();
    }

    async function activateDoc(docId) {
        if (!docId) return;
        if (activeDocId && activeDocId !== docId) {
            saveActiveDocState();
        }
        const item = selectedDocs.find((d) => d.doc_id === docId);
        if (!item) return;
        activeDocId = docId;
        if (docSelect) docSelect.value = docId;
        if (docSection) docSection.value = item.section || '';
        renderDocSectionChips();
        if (docQuote) docQuote.value = item.quote || '';
        await loadComposerDoc(docId);
        composerHighlights = [];
        (item.highlights || []).forEach((h) => {
            if (h && h.page >= 1) {
                composerHighlights.push({ page: h.page, x: h.x, y: h.y, w: h.w, h: h.h, quote: h.quote || '' });
            }
        });
        const targetPage = Math.max(1, item.page || 1);
        activeHighlightIdx = composerHighlights.findIndex((h) => h.page === targetPage);
        if (activeHighlightIdx === -1 && composerHighlights.length > 0) {
            activeHighlightIdx = 0;
        }
        if (composerPdf && targetPage <= composerPdf.numPages) {
            await goComposerPage(targetPage);
        } else {
            syncHighlightState();
            syncQuoteInputFromActiveHighlight();
        }
        renderSelectedDocs();
    }

    function addDocSelection(docId) {
        if (!docId) return;
        if (selectedDocs.some((d) => d.doc_id === docId)) {
            activateDoc(docId);
            return;
        }
        if (selectedDocs.length >= 10) {
            if (typeof window.uiAlert === 'function') {
                window.uiAlert('Maksimal 10 dokumen aturan dapat dipilih dalam satu usulan.');
            }
            return;
        }
        const opt = docSelect ? Array.from(docSelect.options).find((o) => o.value === docId) : null;
        const docTitle = opt ? opt.textContent.trim() : docId;
        saveActiveDocState();
        selectedDocs.push({
            doc_id: docId,
            doc_title: docTitle,
            page: 1,
            section: '',
            quote: '',
            highlights: [],
        });
        activateDoc(docId);
    }

    function removeDocSelection(docId) {
        const idx = selectedDocs.findIndex((d) => d.doc_id === docId);
        if (idx === -1) return;
        selectedDocs.splice(idx, 1);
        if (activeDocId === docId) {
            activeDocId = '';
            if (selectedDocs.length > 0) {
                activateDoc(selectedDocs[0].doc_id);
                return;
            }
            if (docSelect) docSelect.value = '';
            if (docSection) docSection.value = '';
            renderDocSectionChips();
            if (docQuote) docQuote.value = '';
            loadComposerDoc('');
        }
        renderSelectedDocs();
    }

    if (docSelect) {
        docSelect.addEventListener('change', () => {
            if (docSelect.value) {
                addDocSelection(docSelect.value);
            }
        });
        if (typeof window.initSearchableSelect === 'function') {
            window.initSearchableSelect(docSelect);
        }
    }

    async function goComposerPage(num) {
        if (!composerPdf) return;
        const clamped = Math.max(1, Math.min(num, composerPdf.numPages));
        currentComposerPage = clamped;
        const pageRects = composerHighlights.filter((h) => h.page === clamped);
        const curHl = getActiveHighlight();
        if (!curHl || curHl.page !== clamped) {
            activeHighlightIdx = composerHighlights.findIndex((h) => h.page === clamped);
        }
        const activeOnPage = getActiveHighlight();
        await renderPdfPage(
            composerPdf,
            clamped,
            compPdfCanvas,
            compHlCanvas,
            pageRects,
            activeOnPage && activeOnPage.page === clamped ? activeOnPage : null
        );
        if (compPageInput) compPageInput.value = String(clamped);
        syncHighlightState();
        syncQuoteInputFromActiveHighlight();
    }

    if (compPrevBtn) compPrevBtn.addEventListener('click', () => goComposerPage((parseInt(compPageInput.value, 10) || 1) - 1));
    if (compNextBtn) compNextBtn.addEventListener('click', () => goComposerPage((parseInt(compPageInput.value, 10) || 1) + 1));
    if (compPageInput) compPageInput.addEventListener('change', () => goComposerPage(parseInt(compPageInput.value, 10) || 1));
    if (compClearBtn) {
        compClearBtn.addEventListener('click', () => {
            const curHl = getActiveHighlight();
            if (curHl && curHl.page === currentComposerPage) {
                composerHighlights.splice(activeHighlightIdx, 1);
            } else {
                composerHighlights = composerHighlights.filter((h) => h.page !== currentComposerPage);
            }
            activeHighlightIdx = composerHighlights.findIndex((h) => h.page === currentComposerPage);
            syncHighlightState();
            syncQuoteInputFromActiveHighlight();
        });
    }
    if (compClearAllBtn) {
        compClearAllBtn.addEventListener('click', () => {
            composerHighlights = [];
            activeHighlightIdx = -1;
            if (docQuote) docQuote.value = '';
            syncHighlightState();
        });
    }

    async function runPdfSearch() {
        if (!composerPdf || !searchInput) return;
        const q = searchInput.value.trim().toLowerCase();
        if (!q) {
            searchMatches = [];
            searchMatchIdx = -1;
            if (searchPrevBtn) searchPrevBtn.hidden = true;
            if (searchNextBtn) searchNextBtn.hidden = true;
            if (searchStatus) searchStatus.textContent = '';
            return;
        }
        if (searchStatus) searchStatus.textContent = 'Mencari...';
        try {
            const matches = [];
            for (let p = 1; p <= composerPdf.numPages; p++) {
                let text = docTextCache.get(p);
                if (text === undefined) {
                    const page = await composerPdf.getPage(p);
                    const tc = await page.getTextContent();
                    text = tc.items.map((it) => it.str || '').join(' ').toLowerCase();
                    docTextCache.set(p, text);
                }
                if (text.includes(q)) matches.push(p);
            }
            searchMatches = matches;
            if (matches.length === 0) {
                searchMatchIdx = -1;
                if (searchPrevBtn) searchPrevBtn.hidden = true;
                if (searchNextBtn) searchNextBtn.hidden = true;
                if (searchStatus) searchStatus.textContent = 'Tidak ditemukan.';
                return;
            }
            searchMatchIdx = 0;
            const hasMulti = matches.length > 1;
            if (searchPrevBtn) searchPrevBtn.hidden = !hasMulti;
            if (searchNextBtn) searchNextBtn.hidden = !hasMulti;
            if (searchStatus) searchStatus.textContent = 'Ditemukan di ' + matches.length + ' halaman (1/' + matches.length + ') — Hal. ' + matches[0];
            await goComposerPage(matches[0]);
        } catch (err) {
            if (searchStatus) searchStatus.textContent = 'Gagal mencari teks.';
        }
    }

    async function stepPdfSearch(delta) {
        if (searchMatches.length === 0) return;
        searchMatchIdx = (searchMatchIdx + delta + searchMatches.length) % searchMatches.length;
        const pageNum = searchMatches[searchMatchIdx];
        if (searchStatus) {
            searchStatus.textContent = 'Ditemukan di ' + searchMatches.length + ' halaman (' + (searchMatchIdx + 1) + '/' + searchMatches.length + ') — Hal. ' + pageNum;
        }
        await goComposerPage(pageNum);
    }

    if (searchBtn) searchBtn.addEventListener('click', runPdfSearch);
    if (searchPrevBtn) searchPrevBtn.addEventListener('click', () => stepPdfSearch(-1));
    if (searchNextBtn) searchNextBtn.addEventListener('click', () => stepPdfSearch(1));
    if (searchInput) {
        searchInput.addEventListener('keydown', (ev) => {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                if (ev.isComposing || ev.keyCode === 229) return;
                runPdfSearch();
            }
        });
    }

    if (compHlCanvas) {
        let dragging = false;
        let startX = 0;
        let startY = 0;

        const getNormPos = (ev) => {
            const rect = compHlCanvas.getBoundingClientRect();
            const clientX = ev.touches ? ev.touches[0].clientX : ev.clientX;
            const clientY = ev.touches ? ev.touches[0].clientY : ev.clientY;
            return {
                x: Math.max(0, Math.min(1, (clientX - rect.left) / rect.width)),
                y: Math.max(0, Math.min(1, (clientY - rect.top) / rect.height)),
            };
        };

        const onStart = (ev) => {
            if (!composerPdf) return;
            ev.preventDefault();
            dragging = true;
            const p = getNormPos(ev);
            startX = p.x;
            startY = p.y;
        };

        const onMove = (ev) => {
            if (!dragging) return;
            ev.preventDefault();
            const p = getNormPos(ev);
            const rect = {
                x: Math.min(startX, p.x),
                y: Math.min(startY, p.y),
                w: Math.abs(p.x - startX),
                h: Math.abs(p.y - startY),
            };
            drawHighlight(compHlCanvas, rect);
        };

        const onEnd = (ev) => {
            if (!dragging) return;
            dragging = false;
            const p = ev.changedTouches ? (() => {
                const r = compHlCanvas.getBoundingClientRect();
                return {
                    x: Math.max(0, Math.min(1, (ev.changedTouches[0].clientX - r.left) / r.width)),
                    y: Math.max(0, Math.min(1, (ev.changedTouches[0].clientY - r.top) / r.height)),
                };
            })() : getNormPos(ev);
            const rect = {
                x: Math.min(startX, p.x),
                y: Math.min(startY, p.y),
                w: Math.abs(p.x - startX),
                h: Math.abs(p.y - startY),
            };
            if (rect.w > 0.01 && rect.h > 0.01) {
                if (composerHighlights.length >= 200) {
                    if (typeof window.uiAlert === 'function') {
                        window.uiAlert('Maksimal 200 sorotan per dokumen.');
                    }
                    syncHighlightState();
                    return;
                }
                composerHighlights.push({
                    page: currentComposerPage,
                    x: rect.x,
                    y: rect.y,
                    w: rect.w,
                    h: rect.h,
                    quote: '',
                });
                activeHighlightIdx = composerHighlights.length - 1;
            } else {
                const hitIdx = composerHighlights.findIndex((h) =>
                    h.page === currentComposerPage &&
                    p.x >= h.x && p.x <= (h.x + h.w) &&
                    p.y >= h.y && p.y <= (h.y + h.h)
                );
                if (hitIdx !== -1) {
                    activeHighlightIdx = hitIdx;
                }
            }
            syncHighlightState();
            syncQuoteInputFromActiveHighlight();
        };

        compHlCanvas.addEventListener('mousedown', onStart);
        window.addEventListener('mousemove', onMove);
        window.addEventListener('mouseup', onEnd);
        compHlCanvas.addEventListener('touchstart', onStart, { passive: false });
        window.addEventListener('touchmove', onMove, { passive: false });
        window.addEventListener('touchend', onEnd);
    }

    // Voting & Post ownership (browser-based deduplication)
    const initialToken = ensureVoterToken();
    const createVoterInput = document.getElementById('ks-create-voter-token');
    if (createVoterInput) {
        createVoterInput.value = initialToken;
        const createForm = createVoterInput.closest('form');
        if (createForm) {
            createForm.addEventListener('input', saveKsDraft);
            createForm.addEventListener('change', saveKsDraft);
            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'hidden') saveKsDraft();
            });
            window.addEventListener('pagehide', saveKsDraft);
            window.addEventListener('beforeunload', saveKsDraft);
        }
        if (composerCard && !composerCard.hidden) {
            let initialDocs = [];
            if (docRefsJsonInput && docRefsJsonInput.value.trim() !== '') {
                try {
                    const parsed = JSON.parse(docRefsJsonInput.value);
                    if (Array.isArray(parsed)) initialDocs = parsed;
                } catch (_) {}
            }
            if (initialDocs.length > 0) {
                hydrateSelectedDocsFromArray(initialDocs);
            } else if (docSelect && docSelect.value) {
                addDocSelection(docSelect.value);
                syncModeUI();
            } else {
                syncModeUI();
            }
        }
        createForm?.addEventListener('submit', (ev) => {
            createVoterInput.value = ensureVoterToken();
            const isAturan = !postModeInput || postModeInput.value === 'aturan';
            const isSubPost = Boolean(parentPostIdInput && parentPostIdInput.value.trim() !== '');
            if (isAturan) {
                saveActiveDocState();
                if (selectedDocs.length === 0 && docSelect && docSelect.value) {
                    addDocSelection(docSelect.value);
                    saveActiveDocState();
                }
                if (!isSubPost && selectedDocs.length === 0) {
                    ev.preventDefault();
                    if (typeof window.uiAlert === 'function') {
                        window.uiAlert('Dokumen Aturan wajib dipilih terlebih dahulu.');
                    }
                    const focusTarget = docSelect?.parentElement?.querySelector('input, button, [tabindex]') || docSelect;
                    if (focusTarget && typeof focusTarget.focus === 'function') {
                        focusTarget.focus();
                    }
                    return;
                }
                if (!isSubPost || selectedDocs.length > 0) {
                    const missingSection = selectedDocs.find((d) => !d.section || d.section.trim() === '');
                    if (missingSection) {
                        ev.preventDefault();
                        activateDoc(missingSection.doc_id);
                        if (typeof window.uiAlert === 'function') {
                            window.uiAlert('Bagian / Pasal / Ayat pada "' + missingSection.doc_title + '" wajib diisi.');
                        }
                        return;
                    }
                }
                if (docRefsJsonInput) {
                    docRefsJsonInput.value = selectedDocs.length > 0 ? JSON.stringify(selectedDocs) : '';
                }
            } else if (docRefsJsonInput) {
                docRefsJsonInput.value = '';
            }
            fetch('/status?event=saran_submit', { method: 'POST', keepalive: true }).catch(() => {});
        });
    }

    const historyModalEl = document.getElementById('ks-history-modal');
    const historyCloseEl = document.getElementById('ks-history-close');
    if (historyCloseEl && historyModalEl) {
        historyCloseEl.addEventListener('click', () => {
            historyModalEl.close();
        });
    }

    if (!('closedBy' in HTMLDialogElement.prototype)) {
        const outside = (e, dlg) => {
            const r = dlg.getBoundingClientRect();
            return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
        };
        document.querySelectorAll('dialog.ks-modal[closedby="any"]').forEach((dlg) => {
            let pressedOutside = false;
            dlg.addEventListener('pointerdown', (e) => { pressedOutside = outside(e, dlg); });
            dlg.addEventListener('pointerup', (e) => { if (pressedOutside && outside(e, dlg)) dlg.close(); });
        });
    }

    const ksComputeLcsOps = (a, b) => {
        const m = a.length;
        const n = b.length;
        const dp = Array.from({ length: m + 1 }, () => new Int32Array(n + 1));
        for (let i = 1; i <= m; i++) {
            for (let j = 1; j <= n; j++) {
                if (a[i - 1] === b[j - 1]) {
                    dp[i][j] = dp[i - 1][j - 1] + 1;
                } else {
                    dp[i][j] = dp[i - 1][j] >= dp[i][j - 1] ? dp[i - 1][j] : dp[i][j - 1];
                }
            }
        }
        const ops = [];
        let i = m;
        let j = n;
        while (i > 0 || j > 0) {
            if (i > 0 && j > 0 && a[i - 1] === b[j - 1]) {
                ops.push({ type: 'equal', text: a[i - 1] });
                i--;
                j--;
            } else if (j > 0 && (i === 0 || dp[i][j - 1] >= dp[i - 1][j])) {
                ops.push({ type: 'ins', text: b[j - 1] });
                j--;
            } else {
                ops.push({ type: 'del', text: a[i - 1] });
                i--;
            }
        }
        ops.reverse();
        return ops;
    };

    const ksRenderTextDiff = (container, oldStr, newStr) => {
        const oldText = String(oldStr || '');
        const newText = String(newStr || '');
        if (oldText === newText) {
            container.textContent = newText;
            return;
        }
        let a = oldText.match(/\S+|\s+/g) || [];
        let b = newText.match(/\S+|\s+/g) || [];
        if (a.length + b.length > 1200) {
            a = oldText.split(/(\n)/);
            b = newText.split(/(\n)/);
        }
        const ops = ksComputeLcsOps(a, b);
        for (let k = 0; k < ops.length; k++) {
            const op = ops[k];
            if (op.type === 'equal') {
                container.appendChild(document.createTextNode(op.text));
            } else if (op.type === 'del') {
                const del = document.createElement('del');
                del.className = 'ks-diff-del';
                del.textContent = op.text;
                container.appendChild(del);
            } else {
                const ins = document.createElement('ins');
                ins.className = 'ks-diff-ins';
                ins.textContent = op.text;
                container.appendChild(ins);
            }
        }
    };

    const ksDocRefKey = (ref) => {
        if (!ref) return '';
        return (ref.doc_title || '') + '|' + (ref.page || 1) + '|' + (ref.section || '') + '|' + (ref.quote || '');
    };

    const ksAppendDocRef = (container, ref, diffType) => {
        if (!ref) return;
        const docBadge = document.createElement('div');
        docBadge.className = 'ks-doc-badge' + (diffType ? ' ks-diff-' + diffType : '');
        const prefix = diffType === 'del' ? '− ' : (diffType === 'ins' ? '+ ' : '');
        docBadge.textContent = prefix + (ref.doc_title || '') + ' · Hal. ' + (ref.page || 1) + (ref.section ? ' · ' + ref.section : '');
        container.appendChild(docBadge);
        if (ref.quote) {
            const quoteEl = document.createElement('blockquote');
            quoteEl.className = 'ks-quote' + (diffType ? ' ks-diff-' + diffType : '');
            quoteEl.textContent = ref.quote;
            container.appendChild(quoteEl);
        }
    };

    document.addEventListener('click', async (ev) => {
        const historyBtn = ev.target.closest('.ks-history-btn');
        if (historyBtn) {
            const historyModal = document.getElementById('ks-history-modal');
            const historyList = document.getElementById('ks-history-list');
            if (!historyModal || !historyList) return;
            let payload = null;
            try {
                payload = JSON.parse(historyBtn.getAttribute('data-history-json') || '{}');
            } catch (err) {
                return;
            }
            historyList.innerHTML = '';
            const versions = [];
            if (payload && payload.current) {
                versions.push({ ...payload.current, isCurrent: true });
            }
            if (payload && Array.isArray(payload.revisions)) {
                payload.revisions.slice().reverse().forEach((rev) => {
                    versions.push({ ...rev, isCurrent: false });
                });
            }
            if (versions.length > 1) {
                const legend = document.createElement('div');
                legend.className = 'ks-diff-legend';
                const delTag = document.createElement('del');
                delTag.className = 'ks-diff-del';
                delTag.textContent = 'Dihapus';
                const insTag = document.createElement('ins');
                insTag.className = 'ks-diff-ins';
                insTag.textContent = 'Ditambahkan';
                legend.appendChild(delTag);
                legend.appendChild(insTag);
                historyList.appendChild(legend);
            }
            versions.forEach((ver, idx) => {
                const isInitial = idx === versions.length - 1;
                const prev = isInitial ? null : versions[idx + 1];

                const item = document.createElement('article');
                item.className = 'ks-history-item' + (ver.isCurrent ? ' is-current' : '');

                const head = document.createElement('div');
                head.className = 'ks-history-item-head';

                const badge = document.createElement('span');
                badge.className = 'ks-history-ver';
                const labelSuffix = ver.isCurrent ? ' (Terbaru)' : (isInitial ? ' (Awal)' : '');
                badge.textContent = 'v' + (ver.version || 1) + labelSuffix;
                head.appendChild(badge);

                const meta = document.createElement('span');
                const verAuthor = ver.author || 'Anonim';
                const prevAuthor = prev ? (prev.author || 'Anonim') : verAuthor;
                if (prev && prevAuthor !== verAuthor) {
                    const delA = document.createElement('del');
                    delA.className = 'ks-diff-del';
                    delA.textContent = prevAuthor;
                    const insA = document.createElement('ins');
                    insA.className = 'ks-diff-ins';
                    insA.textContent = verAuthor;
                    meta.appendChild(delA);
                    meta.appendChild(document.createTextNode(' → '));
                    meta.appendChild(insA);
                    meta.appendChild(document.createTextNode(' · ' + (ver.edited_at || '-')));
                } else {
                    meta.textContent = verAuthor + ' · ' + (ver.edited_at || '-');
                }
                head.appendChild(meta);
                item.appendChild(head);

                const titleEl = document.createElement('h3');
                titleEl.className = 'ks-history-item-title';
                if (prev) {
                    ksRenderTextDiff(titleEl, prev.title || '', ver.title || '');
                } else {
                    titleEl.textContent = ver.title || '';
                }
                item.appendChild(titleEl);

                const verRefs = Array.isArray(ver.doc_refs) ? ver.doc_refs : [];
                if (prev) {
                    const prevRefs = Array.isArray(prev.doc_refs) ? prev.doc_refs : [];
                    const prevKeys = new Set(prevRefs.map(ksDocRefKey));
                    const verKeys = new Set(verRefs.map(ksDocRefKey));
                    prevRefs.forEach((ref) => {
                        if (ref && !verKeys.has(ksDocRefKey(ref))) {
                            ksAppendDocRef(item, ref, 'del');
                        }
                    });
                    verRefs.forEach((ref) => {
                        if (ref) {
                            ksAppendDocRef(item, ref, prevKeys.has(ksDocRefKey(ref)) ? '' : 'ins');
                        }
                    });
                } else {
                    verRefs.forEach((ref) => ksAppendDocRef(item, ref, ''));
                }

                const bodyEl = document.createElement('div');
                bodyEl.className = 'ks-history-body';
                if (prev) {
                    ksRenderTextDiff(bodyEl, prev.body || '', ver.body || '');
                } else {
                    bodyEl.textContent = ver.body || '';
                }
                item.appendChild(bodyEl);

                historyList.appendChild(item);
            });
            if (typeof historyModal.showModal === 'function') {
                historyModal.showModal();
            } else {
                historyModal.setAttribute('open', '');
            }
            return;
        }

        const addSubBtn = ev.target.closest('.ks-add-subpost-btn');
        if (addSubBtn) {
            const parentId = addSubBtn.getAttribute('data-parent-id') || '';
            const parentTitle = addSubBtn.getAttribute('data-parent-title') || '';
            const parentAuthor = addSubBtn.getAttribute('data-parent-author') || '';
            if (!parentId) return;

            resetComposerToCreateMode();
            if (parentPostIdInput) parentPostIdInput.value = parentId;
            if (parentContextEl) {
                parentContextEl.textContent = 'Menambahkan poin (sub-postingan) di dalam: "' + parentTitle + '" (Dokumen aturan bersifat opsional untuk poin)';
                parentContextEl.hidden = false;
            }
            if (composerTitleEl) composerTitleEl.textContent = 'Tambah Poin di Dalam Postingan';
            if (submitBtnEl) submitBtnEl.textContent = 'Kirim Poin';
            if (postModeInput) postModeInput.value = 'aturan';
            if (authorInput && parentAuthor && parentAuthor !== 'Anonim') {
                authorInput.value = parentAuthor;
            }
            syncModeUI();
            if (typeof window.__ksSetComposerOpen === 'function') {
                window.__ksSetComposerOpen(true, addSubBtn);
            } else if (composerCard) {
                composerCard.hidden = false;
                composerCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            return;
        }

        const editBtn = ev.target.closest('.ks-edit-post-btn');
        if (editBtn) {
            const rawJson = editBtn.getAttribute('data-post-json') || '{}';
            let postData = null;
            try {
                postData = JSON.parse(rawJson);
            } catch (err) {
                return;
            }
            if (!postData || !postData.id) return;

            if (formActionInput) formActionInput.value = 'update_post';
            if (editPostIdInput) editPostIdInput.value = postData.id;
            if (parentPostIdInput) parentPostIdInput.value = postData.parent_id || '';
            if (parentContextEl) {
                if (postData.parent_id) {
                    parentContextEl.textContent = 'Mengedit poin (sub-postingan)';
                    parentContextEl.hidden = false;
                } else {
                    parentContextEl.textContent = '';
                    parentContextEl.hidden = true;
                }
            }
            if (composerTitleEl) composerTitleEl.textContent = postData.parent_id ? 'Edit Poin Postingan' : 'Edit Postingan Kotak Saran';
            if (submitBtnEl) submitBtnEl.textContent = 'Simpan Perubahan';

            const cat = postData.category === 'umum' ? 'umum' : 'aturan';
            if (postModeInput) postModeInput.value = cat;

            if (authorInput) authorInput.value = (postData.author && postData.author !== 'Anonim') ? postData.author : '';
            if (titleInput) titleInput.value = postData.title || '';
            if (bodyInput) bodyInput.value = postData.body || '';

            selectedDocs.length = 0;
            activeDocId = '';
            if (cat === 'aturan' && Array.isArray(postData.doc_refs)) {
                postData.doc_refs.forEach((ref) => {
                    if (!ref || !ref.doc_id) return;
                    const hls = Array.isArray(ref.highlights) ? ref.highlights.slice() : [];
                    if (hls.length === 0 && ref.highlight && typeof ref.highlight === 'object') {
                        hls.push({
                            page: Math.max(1, parseInt(ref.page || 1, 10) || 1),
                            x: ref.highlight.x || 0,
                            y: ref.highlight.y || 0,
                            w: ref.highlight.w || 0,
                            h: ref.highlight.h || 0,
                        });
                    }
                    selectedDocs.push({
                        doc_id: ref.doc_id,
                        doc_title: ref.doc_title || ref.doc_id,
                        page: Math.max(1, parseInt(ref.page || 1, 10) || 1),
                        section: ref.section || '',
                        quote: ref.quote || '',
                        highlights: hls,
                    });
                });
            }
            renderSelectedDocs();
            syncModeUI();
            if (typeof window.__ksSetComposerOpen === 'function') {
                window.__ksSetComposerOpen(true, editBtn);
            } else if (composerCard) {
                composerCard.hidden = false;
                composerCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            if (cat === 'aturan' && selectedDocs.length > 0) {
                await activateDoc(selectedDocs[0].doc_id);
            } else {
                if (docSelect) docSelect.value = '';
                if (docSection) docSection.value = '';
                renderDocSectionChips();
                if (docQuote) docQuote.value = '';
                loadComposerDoc('');
            }
            return;
        }

        const cancelBtn = ev.target.closest('.ks-cancel-post-btn');
        if (!cancelBtn) return;
        const postId = cancelBtn.getAttribute('data-post-id') || '';
        if (!postId) return;
        const confirmed = await window.uiConfirmAsync(
            'Batalkan dan hapus postingan ini? Tindakan ini tidak dapat dibatalkan.',
            { title: 'Batalkan Postingan', okText: 'Ya, Batalkan', danger: true }
        );
        if (!confirmed) return;

        cancelBtn.disabled = true;
        try {
            const body = new URLSearchParams();
            body.set('ks_csrf', window.__KS_CSRF__ || '');
            body.set('action', 'cancel_post');
            body.set('post_id', postId);
            body.set('voter_token', ensureVoterToken());

            const res = await fetch('/faq/kotak-saran', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body,
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                await window.uiAlert(data.error || 'Gagal membatalkan postingan.', { title: 'Gagal' });
                cancelBtn.disabled = false;
                return;
            }
            const card = cancelBtn.closest('.ks-subpost-card, .ks-card');
            if (card) {
                card.classList.add('is-removing');
                setTimeout(() => card.remove(), 220);
            }
        } catch (err) {
            await window.uiAlert('Terjadi kesalahan jaringan saat membatalkan postingan.', { title: 'Kesalahan Jaringan' });
            cancelBtn.disabled = false;
        }
    });

    document.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('.ks-vote-btn');
        if (!btn) return;
        const col = btn.closest('.ks-vote-col');
        if (!col) return;
        const postId = col.getAttribute('data-post-id') || '';
        const dir = btn.getAttribute('data-dir') || '';
        if (!postId || !dir) return;

        btn.disabled = true;
        btn.classList.add('is-voting');
        try {
            const body = new URLSearchParams();
            body.set('ks_csrf', window.__KS_CSRF__ || '');
            body.set('action', 'vote');
            body.set('post_id', postId);
            body.set('direction', dir);
            body.set('voter_token', ensureVoterToken());

            const res = await fetch('/faq/kotak-saran', {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body,
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                await window.uiAlert(data.error || 'Gagal mencatat suara.', { title: 'Gagal' });
                return;
            }
            if (data.voter_token) saveVoterToken(data.voter_token);

            const upCount = col.querySelector('[data-role="up"]');
            const downCount = col.querySelector('[data-role="down"]');
            const scoreEl = col.querySelector('[data-role="score"]');
            const upBtn = col.querySelector('.ks-vote-up');
            const downBtn = col.querySelector('.ks-vote-down');

            if (upCount) upCount.textContent = String(data.upvotes);
            if (downCount) downCount.textContent = String(data.downvotes);
            if (scoreEl) scoreEl.textContent = String(data.score);
            if (upBtn) {
                upBtn.classList.toggle('active', data.my_vote === 'up');
                upBtn.setAttribute('aria-pressed', data.my_vote === 'up' ? 'true' : 'false');
            }
            if (downBtn) {
                downBtn.classList.toggle('active', data.my_vote === 'down');
                downBtn.setAttribute('aria-pressed', data.my_vote === 'down' ? 'true' : 'false');
            }

            const triggerPop = (el, cls) => {
                if (!el) return;
                el.classList.remove(cls);
                void el.offsetWidth;
                el.classList.add(cls);
                const cleanup = () => el.classList.remove(cls);
                el.addEventListener('animationend', cleanup, { once: true });
                setTimeout(cleanup, 450);
            };
            triggerPop(btn, 'is-voted-pop');
            triggerPop(scoreEl, 'is-score-pop');

            const isSubVote = Boolean(col.closest('.ks-subpost-card'));
            const card = isSubVote ? null : col.closest('.ks-card-aturan');
            const feed = card ? card.closest('.ks-feed') : null;
            if (card) {
                card.setAttribute('data-score', String(data.score));
            }
            const sortMode = feed ? feed.getAttribute('data-sort-mode') : '';
            if (feed && (sortMode === 'top' || sortMode === 'lowest')) {
                const cards = Array.from(feed.querySelectorAll('.ks-card-aturan'));
                const beforeTop = new Map(cards.map((el) => [el, el.getBoundingClientRect().top]));
                const sorted = cards.slice().sort((a, b) => {
                    const sa = Number(a.dataset.score || 0);
                    const sb = Number(b.dataset.score || 0);
                    const diff = sortMode === 'lowest' ? (sa - sb) : (sb - sa);
                    if (diff !== 0) return diff;
                    return (b.dataset.created || '').localeCompare(a.dataset.created || '');
                });
                const changed = sorted.some((el, idx) => el !== cards[idx]);
                if (changed) {
                    const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                    sorted.forEach((el) => feed.appendChild(el));
                    if (!reduceMotion) {
                        sorted.forEach((el) => {
                            const dy = (beforeTop.get(el) || 0) - el.getBoundingClientRect().top;
                            if (Math.abs(dy) < 1) return;
                            el.style.transition = 'none';
                            el.style.transform = `translateY(${dy}px)`;
                        });
                        requestAnimationFrame(() => {
                            sorted.forEach((el) => {
                                if (!el.style.transform) return;
                                el.style.transition = 'transform 0.28s cubic-bezier(0.22, 1, 0.36, 1)';
                                el.style.transform = '';
                                el.addEventListener('transitionend', () => {
                                    el.style.transition = '';
                                }, { once: true });
                            });
                        });
                    }
                }
            }
        } catch (err) {
            await window.uiAlert('Terjadi kesalahan jaringan saat mengirim suara.', { title: 'Kesalahan Jaringan' });
        } finally {
            btn.classList.remove('is-voting');
            btn.disabled = false;
        }
    });

    // Live feed search filtering
    const feedSearchInput = document.getElementById('ks-feed-search-input');
    const feedContainer = document.querySelector('.ks-feed');
    const feedSearchEmpty = document.getElementById('ks-search-empty');
    if (feedSearchInput && feedContainer) {
        const filterFeedCards = () => {
            const rawVal = feedSearchInput.value.trim();
            const q = rawVal.toLowerCase();
            const cards = Array.from(feedContainer.querySelectorAll('.ks-card'));
            if (cards.length > 0) {
                let visibleCount = 0;
                cards.forEach((card) => {
                    const text = (card.textContent || '').toLowerCase();
                    const match = !q || text.includes(q);
                    card.hidden = !match;
                    if (match) visibleCount++;
                });
                if (feedSearchEmpty) {
                    feedSearchEmpty.hidden = visibleCount > 0;
                }
            }
            document.querySelectorAll('.ks-sort-links a').forEach((link) => {
                try {
                    const u = new URL(link.href, window.location.origin);
                    if (rawVal) {
                        u.searchParams.set('q', rawVal);
                    } else {
                        u.searchParams.delete('q');
                    }
                    link.href = u.pathname + u.search;
                } catch (_) {}
            });
            try {
                const cur = new URL(window.location.href);
                if (rawVal) {
                    cur.searchParams.set('q', rawVal);
                } else {
                    cur.searchParams.delete('q');
                }
                window.history.replaceState(null, '', cur.pathname + cur.search + cur.hash);
            } catch (_) {}
        };
        feedSearchInput.addEventListener('input', filterFeedCards);
    }

    // Reply form toggles on Umum tab
    document.addEventListener('click', (ev) => {
        const btn = ev.target.closest('.ks-reply-toggle');
        if (!btn) return;
        const targetId = btn.getAttribute('data-reply-target');
        if (!targetId) return;
        const form = document.querySelector('.ks-reply-form[data-parent-id="' + targetId + '"]');
        if (form) form.hidden = !form.hidden;
    });

    // Preview modal for Aturan posts
    const previewModal = document.getElementById('ks-preview-modal');
    const previewClose = document.getElementById('ks-preview-close');
    const previewTitle = document.getElementById('ks-preview-title');
    const previewMeta = document.getElementById('ks-preview-meta');
    const previewQuote = document.getElementById('ks-preview-quote');
    const previewNewTab = document.getElementById('ks-preview-newtab');
    const prevPdfCanvas = document.getElementById('ks-preview-pdf-canvas');
    const prevHlCanvas = document.getElementById('ks-preview-hl-canvas');
    const previewToolbar = document.getElementById('ks-preview-toolbar');
    const previewPrevBtn = document.getElementById('ks-preview-prev');
    const previewNextBtn = document.getElementById('ks-preview-next');
    const previewPageInfo = document.getElementById('ks-preview-page-info');
    const previewHlChips = document.getElementById('ks-preview-hl-chips');

    let previewPdf = null;
    let previewPage = 1;
    let previewHighlights = [];
    let previewFallbackQuote = '';

    async function renderPreviewPage(pageNum) {
        if (!previewPdf) return;
        const clamped = Math.max(1, Math.min(pageNum, previewPdf.numPages));
        previewPage = clamped;
        const pageHls = previewHighlights.filter((h) => Number(h.page) === clamped);
        await renderPdfPage(previewPdf, clamped, prevPdfCanvas, prevHlCanvas, pageHls);
        if (previewQuote) {
            const hasPerHlQuotes = previewHighlights.some((h) => (h.quote || '').trim() !== '');
            const pageQuotes = pageHls.map((h) => (h.quote || '').trim()).filter(Boolean);
            const activeQuote = hasPerHlQuotes ? pageQuotes.join('\n\n') : previewFallbackQuote;
            if (activeQuote) {
                previewQuote.textContent = activeQuote;
                previewQuote.hidden = false;
            } else {
                previewQuote.textContent = '';
                previewQuote.hidden = true;
            }
        }
        if (previewPageInfo) previewPageInfo.textContent = 'Hal. ' + clamped + ' / ' + previewPdf.numPages;
        if (previewPrevBtn) previewPrevBtn.disabled = clamped <= 1;
        if (previewNextBtn) previewNextBtn.disabled = clamped >= previewPdf.numPages;
        if (previewHlChips) {
            Array.from(previewHlChips.querySelectorAll('.ks-hl-chip')).forEach((chip) => {
                chip.classList.toggle('active', Number(chip.dataset.page) === clamped);
            });
        }
    }

    if (previewPrevBtn) previewPrevBtn.addEventListener('click', () => renderPreviewPage(previewPage - 1));
    if (previewNextBtn) previewNextBtn.addEventListener('click', () => renderPreviewPage(previewPage + 1));

    document.addEventListener('click', async (ev) => {
        const btn = ev.target.closest('.ks-preview-btn');
        if (!btn || !previewModal) return;

        const docId = btn.getAttribute('data-doc-id') || '';
        const docTitle = btn.getAttribute('data-doc-title') || 'Dokumen Aturan';
        const docPage = parseInt(btn.getAttribute('data-doc-page') || '1', 10) || 1;
        const docSection = btn.getAttribute('data-doc-section') || '';
        const docQuote = btn.getAttribute('data-doc-quote') || '';
        let highlights = [];
        try {
            const parsedList = JSON.parse(btn.getAttribute('data-doc-highlights') || '[]');
            if (Array.isArray(parsedList)) highlights = parsedList;
        } catch (e) {}
        if (highlights.length === 0) {
            try {
                const single = JSON.parse(btn.getAttribute('data-doc-highlight') || 'null');
                if (single && typeof single === 'object') {
                    highlights = [Object.assign({ page: docPage }, single)];
                }
            } catch (e) {}
        }

        previewHighlights = highlights;
        previewPdf = null;

        if (previewTitle) previewTitle.textContent = docTitle;
        if (previewMeta) previewMeta.textContent = 'Halaman ' + docPage + (docSection ? ' · ' + docSection : '');
        previewFallbackQuote = docQuote || '';
        if (previewQuote) {
            previewQuote.textContent = docQuote;
            previewQuote.hidden = !docQuote;
        }
        if (previewNewTab) previewNewTab.href = '/dokumen?id=' + encodeURIComponent(docId) + '#page=' + docPage;
        if (previewToolbar) previewToolbar.hidden = true;
        if (previewHlChips) {
            previewHlChips.innerHTML = '';
            const uniquePages = Array.from(new Set(highlights.map((h) => Number(h.page) || 1))).sort((a, b) => a - b);
            uniquePages.forEach((p) => {
                const chip = document.createElement('button');
                chip.type = 'button';
                chip.className = 'ks-hl-chip';
                chip.dataset.page = String(p);
                chip.textContent = 'Sorotan Hal. ' + p;
                chip.addEventListener('click', () => renderPreviewPage(p));
                previewHlChips.appendChild(chip);
            });
        }

        if (typeof previewModal.showModal === 'function') {
            previewModal.showModal();
        } else {
            previewModal.setAttribute('open', '');
        }
        try {
            const pdfjsLib = await loadPdfJs();
            previewPdf = await pdfjsLib.getDocument('/dokumen?id=' + encodeURIComponent(docId)).promise;
            if (previewToolbar) previewToolbar.hidden = false;
            await renderPreviewPage(docPage);
        } catch (err) {
            if (previewMeta) previewMeta.textContent = 'Gagal memuat preview PDF.';
        }
    });

    if (previewClose && previewModal) {
        previewClose.addEventListener('click', () => {
            if (typeof previewModal.close === 'function' && previewModal.open) {
                previewModal.close();
            } else {
                previewModal.removeAttribute('open');
            }
        });
    }
})();
</script>
