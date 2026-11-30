    <script>
    (function () {
        const links = Array.from(document.querySelectorAll('.faq-link'));
        const items = Array.from(document.querySelectorAll('.faq-item'));
        const searchInput = document.getElementById('faq-search');
        const emptyState = document.getElementById('empty-state');

        const getItem = (slug) => document.getElementById('faq-item-' + slug);
        const nav = document.getElementById('faq-nav');

        const visibleLinks = () => links.filter((link) => !link.classList.contains('hidden'));
        const visibleItems = () => items.filter((item) => !item.classList.contains('hidden'));

        const activate = (slug, updateHash = true) => {
            if (!slug) return;
            const target = getItem(slug);
            if (!target || target.classList.contains('hidden')) return;

            items.forEach((item) => item.classList.toggle('active', item.dataset.slug === slug));
            links.forEach((link) => link.classList.toggle('active', link.dataset.slug === slug));

            const activeLink = links.find((link) => link.dataset.slug === slug);
            if (activeLink) {
                activeLink.scrollIntoView({ block: 'nearest' });
            }
            target.scrollIntoView({ block: 'start', behavior: 'smooth' });

            if (updateHash) {
                history.replaceState(null, '', '#' + encodeURIComponent(slug));
            }
        };

        const filterFaq = (query) => {
            const q = (query || '').toLowerCase().trim();
            links.forEach((link) => {
                const searchable = (link.dataset.search || '').toLowerCase();
                const match = q === '' || searchable.indexOf(q) !== -1;
                link.classList.toggle('hidden', !match);
            });

            items.forEach((item) => {
                const searchable = (item.dataset.search || '').toLowerCase();
                const match = q === '' || searchable.indexOf(q) !== -1;
                item.classList.toggle('hidden', !match);
            });

            const hasVisible = visibleItems().length > 0;
            emptyState.style.display = hasVisible ? 'none' : 'block';

            const currentActive = document.querySelector('.faq-item.active:not(.hidden)');
            if (!currentActive && hasVisible) {
                const first = visibleLinks()[0];
                if (first) activate(first.dataset.slug, false);
            }
        };

        if (nav) {
            nav.addEventListener('click', (event) => {
                const link = event.target.closest('.faq-link');
                if (!link || !nav.contains(link) || link.classList.contains('hidden')) return;
                event.preventDefault();
                activate(link.dataset.slug, true);
            });
        }

        if (searchInput) {
            searchInput.addEventListener('input', () => {
                filterFaq(searchInput.value);
            });
        }

        const hash = decodeURIComponent((location.hash || '').replace(/^#/, ''));
        filterFaq('');
        if (hash && getItem(hash)) {
            activate(hash, false);
        } else if (links.length > 0) {
            activate(links[0].dataset.slug, false);
        }

        const openDocsBtn = document.getElementById('open-regulation-docs-btn');
        const closeDocsBtn = document.getElementById('close-regulation-docs-btn');
        const docsModal = document.getElementById('regulation-docs-modal');
        const docsFrame = document.getElementById('regulation-docs-frame');
        const docsTitle = document.getElementById('regulation-doc-active-title');
        const docsNewTab = document.getElementById('regulation-doc-newtab');
        const docsDownload = document.getElementById('regulation-doc-download');
        const docsSha256El = document.getElementById('regulation-doc-sha256');
        const docsVerifyInput = document.getElementById('regulation-doc-verify-input');
        const docsVerifyResult = document.getElementById('regulation-doc-verify-result');
        const docsDiffEl = document.getElementById('regulation-doc-diff');
        const docItems = Array.from(document.querySelectorAll('.faq-doc-item'));
        let activeDocSha256 = '';
        let activeDocTextUrl = '';

        const setVerifyResult = (type, text) => {
            if (!docsVerifyResult) return;
            docsVerifyResult.className = 'faq-verify-result' + (type ? (' ' + type) : '');
            docsVerifyResult.textContent = text;
            docsVerifyResult.hidden = !text;
        };

        const clearDiff = () => {
            if (!docsDiffEl) return;
            docsDiffEl.innerHTML = '';
            docsDiffEl.hidden = true;
        };

        let pdfJsPromise = null;
        const loadPdfJs = () => {
            if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
            if (pdfJsPromise) return pdfJsPromise;
            pdfJsPromise = new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
                script.onload = () => {
                    if (window.pdfjsLib) {
                        window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                        resolve(window.pdfjsLib);
                    } else {
                        reject(new Error('pdf.js gagal dimuat'));
                    }
                };
                script.onerror = () => reject(new Error('Gagal memuat pdf.js'));
                document.head.appendChild(script);
            });
            return pdfJsPromise;
        };

        const extractPdfTextFromBuffer = async (buf) => {
            const pdfjsLib = await loadPdfJs();
            const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
            const pages = [];
            for (let p = 1; p <= pdf.numPages; p++) {
                const page = await pdf.getPage(p);
                const content = await page.getTextContent();
                const pageText = content.items.map((item) => item.str || '').join(' ').replace(/\s+/g, ' ').trim();
                if (pageText) pages.push(pageText);
            }
            return pages.join('\n');
        };

        const normalizeCompareText = (txt) => String(txt || '').replace(/\r\n?/g, '\n').replace(/[ \t]+/g, ' ').trim();

        const renderTextDiff = (officialText, userText) => {
            if (!docsDiffEl) return;
            const offLines = normalizeCompareText(officialText).split('\n').map((l) => l.trim()).filter(Boolean);
            const usrLines = normalizeCompareText(userText).split('\n').map((l) => l.trim()).filter(Boolean);
            const offSet = new Set(offLines);
            const usrSet = new Set(usrLines);

            const diffs = [];
            offLines.forEach((line, idx) => {
                if (!usrSet.has(line)) {
                    diffs.push({ type: 'removed', text: '[Resmi hal/baris ' + (idx + 1) + '] ' + line });
                }
            });
            usrLines.forEach((line, idx) => {
                if (!offSet.has(line)) {
                    diffs.push({ type: 'added', text: '[File Anda hal/baris ' + (idx + 1) + '] ' + line });
                }
            });

            if (diffs.length === 0) {
                clearDiff();
                return;
            }

            docsDiffEl.innerHTML = '';
            const meta = document.createElement('div');
            meta.className = 'faq-diff-meta';
            meta.textContent = 'Ditemukan ' + diffs.length + ' bagian berbeda (menampilkan maksimal 30):';
            docsDiffEl.appendChild(meta);

            diffs.slice(0, 30).forEach((d) => {
                const row = document.createElement('div');
                row.className = 'faq-diff-line ' + (d.type === 'removed' ? 'is-removed' : 'is-added');
                row.textContent = (d.type === 'removed' ? '- ' : '+ ') + d.text;
                docsDiffEl.appendChild(row);
            });
            docsDiffEl.hidden = false;
        };

        const selectDoc = (btn) => {
            if (!btn) return;
            docItems.forEach((el) => el.classList.toggle('active', el === btn));
            const url = btn.dataset.docUrl || '';
            const dlUrl = btn.dataset.docDownload || url;
            const title = btn.dataset.docTitle || 'Preview Dokumen';
            activeDocSha256 = (btn.dataset.docSha256 || '').toLowerCase().trim();
            activeDocTextUrl = btn.dataset.docTextUrl || '';
            if (docsTitle) docsTitle.textContent = title;
            if (docsNewTab) docsNewTab.href = url;
            if (docsDownload) docsDownload.href = dlUrl;
            if (docsSha256El) {
                docsSha256El.textContent = activeDocSha256 || 'Belum tersedia (unggah ulang di admin)';
            }
            if (docsVerifyInput) docsVerifyInput.value = '';
            setVerifyResult('', '');
            clearDiff();
            if (docsFrame && url) {
                docsFrame.src = url;
            }
        };

        const openDocsModal = () => {
            if (!docsModal) return;
            docsModal.hidden = false;
            document.body.style.overflow = 'hidden';
            const active = docItems.find((el) => el.classList.contains('active')) || docItems[0];
            if (active) selectDoc(active);
        };

        const closeDocsModal = () => {
            if (!docsModal) return;
            docsModal.hidden = true;
            document.body.style.overflow = '';
        };

        if (openDocsBtn && docsModal) {
            openDocsBtn.addEventListener('click', openDocsModal);
        }
        if (closeDocsBtn) {
            closeDocsBtn.addEventListener('click', closeDocsModal);
        }
        if (docsModal) {
            docsModal.addEventListener('click', (event) => {
                if (event.target === docsModal) closeDocsModal();
            });
        }
        docItems.forEach((btn) => {
            btn.addEventListener('click', () => selectDoc(btn));
        });
        if (docsVerifyInput) {
            docsVerifyInput.addEventListener('change', async () => {
                const file = docsVerifyInput.files && docsVerifyInput.files[0];
                if (!file) return;
                if (!window.crypto || !window.crypto.subtle) {
                    setVerifyResult('is-info', 'Verifikasi SHA-256 membutuhkan browser modern dengan koneksi HTTPS.');
                    return;
                }
                setVerifyResult('is-info', 'Menghitung sidik jari SHA-256 file...');
                try {
                    const buf = await file.arrayBuffer();
                    const digest = await window.crypto.subtle.digest('SHA-256', buf);
                    const fileHash = Array.from(new Uint8Array(digest))
                        .map((b) => b.toString(16).padStart(2, '0'))
                        .join('');

                    if (activeDocSha256 && fileHash === activeDocSha256) {
                        clearDiff();
                        setVerifyResult('is-valid', 'Cocok (Asli): File PDF identik 100% dengan dokumen resmi yang berlaku saat ini.');
                        return;
                    }

                    const otherMatch = docItems.find((el) => (el.dataset.docSha256 || '').toLowerCase().trim() === fileHash);
                    if (otherMatch) {
                        clearDiff();
                        setVerifyResult('is-info', 'File ini bukan dokumen yang sedang dipilih, melainkan cocok 100% dengan dokumen resmi: ' + (otherMatch.dataset.docTitle || 'Dokumen UKMI') + '.');
                        return;
                    }

                    if (activeDocTextUrl) {
                        setVerifyResult('is-info', 'Hash file berbeda. Membandingkan isi teks dengan dokumen resmi...');
                        const [offRes, usrText] = await Promise.all([
                            fetch(activeDocTextUrl).then((r) => (r.ok ? r.text() : '')),
                            extractPdfTextFromBuffer(buf).catch(() => ''),
                        ]);

                        if (usrText.replace(/\s+/g, '').length < 20) {
                            clearDiff();
                            setVerifyResult('is-invalid', 'Tidak Cocok: Hash berbeda dan file PDF Anda tidak memiliki lapisan teks (hasil scan), sehingga isi teks tidak dapat dibandingkan otomatis.');
                            return;
                        }

                        if (normalizeCompareText(offRes) === normalizeCompareText(usrText)) {
                            clearDiff();
                            setVerifyResult('is-valid', 'Isi Teks Identik 100% (Hash File Berbeda): Seluruh isi teks sama persis dengan dokumen resmi; perbedaan hash kemungkinan hanya karena kompresi/simpan ulang.');
                            return;
                        }

                        renderTextDiff(offRes, usrText);
                        setVerifyResult('is-invalid', 'Tidak Cocok: Hash dan isi teks berbeda dari dokumen resmi saat ini. Lihat rincian perbedaan di bawah.');
                        return;
                    }

                    clearDiff();
                    setVerifyResult('is-invalid', 'Tidak Cocok: Sidik jari SHA-256 file (' + fileHash.slice(0, 16) + '...) tidak sama dengan dokumen resmi saat ini. Kemungkinan: (1) dokumen telah diubah/dipalsukan, (2) file mengalami kompresi/simpan ulang, atau (3) dokumen ini versi lama / admin belum memperbarui versi terbaru.');
                } catch (err) {
                    setVerifyResult('is-invalid', 'Gagal membaca file PDF untuk verifikasi.');
                }
            });
        }
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && docsModal && !docsModal.hidden) {
                closeDocsModal();
            }
        });
    })();
    </script>
