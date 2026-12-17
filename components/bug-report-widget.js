/**
 * bug-report-widget.js — Pintasan Bug Report lintas halaman (Shadow DOM).
 * Menembus proyek utama dan sub-proyek terisolasi di /terpadu/.
 */
(function () {
    'use strict';

    if (window.__ukmiBugReportLoaded) return;
    window.__ukmiBugReportLoaded = true;

    var REPO = 'krasyid822/ukmipolmed.xo.je';
    var jsErrors = [];

    window.addEventListener('error', function (ev) {
        if (jsErrors.length >= 5) return;
        var msg = (ev && ev.message) ? String(ev.message) : 'Unknown error';
        var src = (ev && ev.filename) ? String(ev.filename) + ':' + (ev.lineno || 0) : '';
        jsErrors.push(src ? msg + ' (' + src + ')' : msg);
    });

    window.addEventListener('unhandledrejection', function (ev) {
        if (jsErrors.length >= 5) return;
        var reason = ev && ev.reason ? (ev.reason.message || String(ev.reason)) : 'Unhandled rejection';
        jsErrors.push('Promise: ' + reason);
    });

    function buildDirectGithubUrl(title, category, description, reporter) {
        var issueTitle = '[' + (category || 'Bug') + '] ' + (title || 'Laporan Bug');
        var body = [
            '### Ringkasan Bug',
            description || '(Jelaskan bug yang terjadi)',
            '',
            '### Detail Laporan',
            '- **Kategori:** ' + (category || 'Lainnya'),
            '- **Pelapor:** ' + (reporter || 'Anonim'),
            '',
            '### Konteks Halaman',
            '- **URL:** ' + window.location.href,
            '- **Judul:** ' + (document.title || '-'),
            '- **Viewport:** ' + window.innerWidth + 'x' + window.innerHeight
        ].join('\n');

        var params = new URLSearchParams({
            title: issueTitle,
            body: body,
            labels: 'bug,user-report'
        });
        return 'https://github.com/' + REPO + '/issues/new?' + params.toString();
    }

    function init() {
        var mountRoot = document.documentElement || document.body;
        if (!mountRoot) return;

        var host = document.createElement('div');
        host.id = 'ukmi-bug-report-host';
        host.style.cssText = 'all:initial;position:fixed;inset:auto;width:0;height:0;overflow:visible;border:0;padding:0;margin:0;background:transparent;z-index:2147483647;pointer-events:none;';
        mountRoot.appendChild(host);

        function promoteToTopLayer() {
            if (typeof host.showPopover !== 'function') return;
            if (host.getAttribute('popover') !== 'manual') {
                host.setAttribute('popover', 'manual');
            }
            try {
                if (host.matches(':popover-open')) {
                    host.hidePopover();
                }
                host.showPopover();
            } catch (e) {}
        }

        promoteToTopLayer();

        if (typeof MutationObserver === 'function' && document.documentElement) {
            var dialogObserver = new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    var target = mutations[i].target;
                    if (target && target.tagName === 'DIALOG' && target.hasAttribute('open')) {
                        promoteToTopLayer();
                        break;
                    }
                }
            });
            dialogObserver.observe(document.documentElement, {
                subtree: true,
                attributes: true,
                attributeFilter: ['open']
            });
        }

        var shadow = host.attachShadow({ mode: 'open' });

        shadow.innerHTML = [
            '<style>',
            ':host{all:initial;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;}',
            '*{box-sizing:border-box;}',
            '.trigger{',
            '  position:fixed;right:10px;bottom:10px;z-index:2147483646;pointer-events:auto;',
            '  width:26px;height:26px;border-radius:999px;',
            '  border:1px solid rgba(148,163,184,0.35);',
            '  background:rgba(15,23,42,0.78);color:#e2e8f0;',
            '  display:flex;align-items:center;justify-content:center;',
            '  cursor:pointer;padding:0;opacity:0.42;',
            '  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);',
            '  box-shadow:0 2px 8px rgba(0,0,0,0.28);',
            '  transition:bottom .22s ease,right .22s ease,left .22s ease,opacity .18s ease,transform .18s ease,background .18s ease,border-color .18s ease;',
            '}',
            '.trigger:hover,.trigger:focus-visible{',
            '  opacity:1;transform:scale(1.08);',
            '  background:rgba(30,41,59,0.96);border-color:rgba(56,189,248,0.65);outline:none;',
            '}',
            '.trigger svg{width:13px;height:13px;display:block;}',
            '.overlay{',
            '  position:fixed;inset:0;z-index:2147483647;',
            '  background:rgba(2,6,23,0.68);',
            '  backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);',
            '  display:none;align-items:center;justify-content:center;padding:16px;',
            '}',
            '.overlay.open{display:flex;pointer-events:auto;}',
            '.modal{',
            '  width:100%;max-width:440px;max-height:92vh;overflow-y:auto;',
            '  background:#0f172a;color:#f1f5f9;',
            '  border:1px solid rgba(148,163,184,0.24);border-radius:14px;',
            '  box-shadow:0 20px 50px rgba(0,0,0,0.55);',
            '  padding:18px 18px 16px;',
            '}',
            '.head{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;}',
            '.title-wrap{display:flex;align-items:center;gap:8px;}',
            '.title{margin:0;font-size:15px;font-weight:700;color:#f8fafc;}',
            '.kbd{font-size:10px;padding:2px 6px;border-radius:5px;background:rgba(148,163,184,0.16);color:#cbd5e1;border:1px solid rgba(148,163,184,0.22);}',
            '.close{',
            '  background:transparent;border:none;color:#94a3b8;font-size:20px;line-height:1;',
            '  cursor:pointer;padding:2px 6px;border-radius:6px;',
            '}',
            '.close:hover{color:#fff;background:rgba(148,163,184,0.16);}',
            '.field{margin-bottom:10px;}',
            'label{display:block;font-size:12px;font-weight:600;color:#cbd5e1;margin-bottom:4px;}',
            'input,select,textarea{',
            '  width:100%;padding:8px 10px;border-radius:8px;',
            '  border:1px solid rgba(148,163,184,0.28);',
            '  background:#1e293b;color:#f8fafc;font-size:13px;font-family:inherit;',
            '}',
            'input:focus,select:focus,textarea:focus{outline:none;border-color:#38bdf8;box-shadow:0 0 0 2px rgba(56,189,248,0.2);}',
            'textarea{min-height:86px;resize:vertical;}',
            '.hp{position:absolute;left:-9999px;opacity:0;pointer-events:none;height:0;width:0;}',
            'details.tech{margin:8px 0 12px;font-size:11.5px;color:#94a3b8;background:rgba(30,41,59,0.55);border:1px solid rgba(148,163,184,0.16);border-radius:8px;padding:7px 10px;}',
            'details.tech summary{cursor:pointer;font-weight:600;color:#cbd5e1;}',
            '.tech-list{margin:6px 0 0;padding-left:16px;word-break:break-all;}',
            '.actions{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:12px;}',
            '.direct-link{font-size:11.5px;color:#38bdf8;text-decoration:none;}',
            '.direct-link:hover{text-decoration:underline;}',
            '.btn{',
            '  background:#0284c7;color:#fff;border:none;border-radius:8px;',
            '  padding:8px 14px;font-size:13px;font-weight:600;cursor:pointer;',
            '}',
            '.btn:hover{background:#0369a1;}',
            '.btn:disabled{opacity:0.6;cursor:not-allowed;}',
            '.status{margin-top:10px;padding:9px 11px;border-radius:8px;font-size:12.5px;display:none;line-height:1.45;}',
            '.status.ok{display:block;background:rgba(16,185,129,0.14);border:1px solid rgba(16,185,129,0.4);color:#a7f3d0;}',
            '.status.err{display:block;background:rgba(239,68,68,0.14);border:1px solid rgba(239,68,68,0.4);color:#fecaca;}',
            '.status a{color:#38bdf8;font-weight:600;}',
            '</style>',
            '<button type="button" class="trigger" aria-label="Laporkan Bug (Ctrl+Alt+B)" title="Laporkan Bug (Ctrl+Alt+B)">',
            '  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">',
            '    <path d="M8 2l1.88 1.88"/><path d="M14.12 3.88L16 2"/>',
            '    <path d="M9 7.13v-1a3.003 3.003 0 1 1 6 0v1"/>',
            '    <path d="M12 20c-3.3 0-6-2.7-6-6v-3a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v3c0 3.3-2.7 6-6 6"/>',
            '    <path d="M12 20v-9"/><path d="M6.53 9C4.6 8.8 3 7.1 3 5"/>',
            '    <path d="M6 13H2"/><path d="M3 21c0-2.1 1.7-3.9 3.8-4"/>',
            '    <path d="M20.97 5c0 2.1-1.6 3.8-3.5 4"/><path d="M22 13h-4"/>',
            '    <path d="M17.2 17c2.1.1 3.8 1.9 3.8 4"/>',
            '  </svg>',
            '</button>',
            '<div class="overlay" role="dialog" aria-modal="true" aria-labelledby="br-title">',
            '  <div class="modal">',
            '    <div class="head">',
            '      <div class="title-wrap">',
            '        <h2 class="title" id="br-title">Laporkan Bug</h2>',
            '        <span class="kbd">Ctrl+Alt+B</span>',
            '      </div>',
            '      <button type="button" class="close" aria-label="Tutup">&times;</button>',
            '    </div>',
            '    <form id="br-form">',
            '      <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off">',
            '      <div class="field">',
            '        <label for="br-judul">Judul Bug *</label>',
            '        <input id="br-judul" name="title" type="text" maxlength="160" required placeholder="Contoh: Tombol simpan tidak merespons">',
            '      </div>',
            '      <div class="field">',
            '        <label for="br-kat">Kategori</label>',
            '        <select id="br-kat" name="category">',
            '          <option value="Tampilan / UI">Tampilan / UI</option>',
            '          <option value="Fungsi / Error">Fungsi / Error</option>',
            '          <option value="Data / Formulir">Data / Formulir</option>',
            '          <option value="Performa">Performa</option>',
            '          <option value="Lainnya">Lainnya</option>',
            '        </select>',
            '      </div>',
            '      <div class="field">',
            '        <label for="br-desc">Deskripsi &amp; Langkah Reproduksi *</label>',
            '        <textarea id="br-desc" name="description" maxlength="4000" required placeholder="Jelaskan apa yang terjadi dan langkah untuk mengulanginya..."></textarea>',
            '      </div>',
            '      <div class="field">',
            '        <label for="br-rep">Nama / Kontak (opsional)</label>',
            '        <input id="br-rep" name="reporter" type="text" maxlength="120" placeholder="Nama atau email/WA">',
            '      </div>',
            '      <details class="tech">',
            '        <summary>Info teknis otomatis</summary>',
            '        <ul class="tech-list" id="br-tech-list"></ul>',
            '      </details>',
            '      <div class="actions">',
            '        <a href="#" class="direct-link" id="br-direct" target="_blank" rel="noopener noreferrer">Atau buat langsung di GitHub</a>',
            '        <button type="submit" class="btn" id="br-submit">Kirim Laporan</button>',
            '      </div>',
            '      <div class="status" id="br-status"></div>',
            '    </form>',
            '  </div>',
            '</div>'
        ].join('');

        var trigger = shadow.querySelector('.trigger');
        var overlay = shadow.querySelector('.overlay');
        var closeBtn = shadow.querySelector('.close');
        var form = shadow.getElementById('br-form');
        var titleInput = shadow.getElementById('br-judul');
        var catSelect = shadow.getElementById('br-kat');
        var descInput = shadow.getElementById('br-desc');
        var repInput = shadow.getElementById('br-rep');
        var hpInput = shadow.querySelector('input[name="website"]');
        var techList = shadow.getElementById('br-tech-list');
        var directLink = shadow.getElementById('br-direct');
        var submitBtn = shadow.getElementById('br-submit');
        var statusBox = shadow.getElementById('br-status');

        function refreshTechInfo() {
            var items = [
                'URL: ' + window.location.href,
                'Viewport: ' + window.innerWidth + 'x' + window.innerHeight,
                'JS Error tertangkap: ' + jsErrors.length
            ];
            techList.replaceChildren();
            items.forEach(function (txt) {
                var li = document.createElement('li');
                li.textContent = txt;
                techList.appendChild(li);
            });
            directLink.href = buildDirectGithubUrl(
                titleInput.value.trim(),
                catSelect.value,
                descInput.value.trim(),
                repInput.value.trim()
            );
        }

        var lastFocusedEl = null;
        var DRAFT_KEY = 'ukmi_bug_report_draft_v1';

        function readDraft() {
            try {
                var raw = localStorage.getItem(DRAFT_KEY);
                if (!raw) return null;
                var parsed = JSON.parse(raw);
                return (parsed && typeof parsed === 'object') ? parsed : null;
            } catch (e) {
                return null;
            }
        }

        function saveDraft() {
            try {
                localStorage.setItem(DRAFT_KEY, JSON.stringify({
                    title: titleInput.value || '',
                    category: catSelect.value || 'Bug',
                    description: descInput.value || '',
                    reporter: repInput.value || ''
                }));
            } catch (e) {}
        }

        function clearDraft() {
            try {
                localStorage.removeItem(DRAFT_KEY);
            } catch (e) {}
        }

        function restoreDraft() {
            var draft = readDraft();
            if (!draft) return;
            if (typeof draft.title === 'string') titleInput.value = draft.title;
            if (typeof draft.category === 'string' && Array.prototype.some.call(catSelect.options, function (o) { return o.value === draft.category; })) {
                catSelect.value = draft.category;
            }
            if (typeof draft.description === 'string') descInput.value = draft.description;
            if (typeof draft.reporter === 'string') repInput.value = draft.reporter;
            directLink.href = buildDirectGithubUrl(
                titleInput.value.trim(),
                catSelect.value,
                descInput.value.trim(),
                repInput.value.trim()
            );
        }

        restoreDraft();

        function openModal() {
            restoreDraft();
            lastFocusedEl = document.activeElement && typeof document.activeElement.focus === 'function'
                ? document.activeElement
                : trigger;
            promoteToTopLayer();
            refreshTechInfo();
            statusBox.className = 'status';
            statusBox.textContent = '';
            overlay.classList.add('open');
            setTimeout(function () { titleInput.focus(); }, 20);
        }

        function closeModal() {
            overlay.classList.remove('open');
            var returnTarget = (lastFocusedEl && lastFocusedEl.isConnected && typeof lastFocusedEl.focus === 'function')
                ? lastFocusedEl
                : trigger;
            lastFocusedEl = null;
            if (returnTarget && typeof returnTarget.focus === 'function') {
                returnTarget.focus();
            }
        }

        trigger.addEventListener('click', openModal);
        closeBtn.addEventListener('click', closeModal);
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) closeModal();
        });

        window.addEventListener('keydown', function (e) {
            if (e.ctrlKey && e.altKey && !e.shiftKey && !e.metaKey && (e.code === 'KeyB' || e.key === 'B' || e.key === 'b')) {
                e.preventDefault();
                if (overlay.classList.contains('open')) closeModal();
                else openModal();
            } else if (e.key === 'Escape' && overlay.classList.contains('open')) {
                closeModal();
            }
        }, true);

        [titleInput, catSelect, descInput, repInput].forEach(function (el) {
            el.addEventListener('input', function () {
                saveDraft();
                directLink.href = buildDirectGithubUrl(
                    titleInput.value.trim(),
                    catSelect.value,
                    descInput.value.trim(),
                    repInput.value.trim()
                );
            });
            el.addEventListener('change', saveDraft);
        });

        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') saveDraft();
        });
        window.addEventListener('pagehide', saveDraft);
        window.addEventListener('beforeunload', saveDraft);

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var title = titleInput.value.trim();
            var description = descInput.value.trim();
            if (!title || !description) return;

            submitBtn.disabled = true;
            submitBtn.textContent = 'Mengirim...';
            statusBox.className = 'status';
            statusBox.textContent = '';

            var payload = {
                title: title,
                category: catSelect.value,
                description: description,
                reporter: repInput.value.trim(),
                website: hpInput.value,
                page_url: window.location.href,
                page_title: document.title || '',
                viewport: window.innerWidth + 'x' + window.innerHeight,
                user_agent: navigator.userAgent || '',
                js_errors: jsErrors.slice(0, 5)
            };

            fetch('/bug-report', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(function (res) { return res.json(); })
            .then(function (data) {
                if (data && data.ok && data.mode === 'api' && data.issue_url) {
                    clearDraft();
                    statusBox.className = 'status ok';
                    statusBox.innerHTML = 'Laporan berhasil dibuat di GitHub: <a href="' +
                        data.issue_url + '" target="_blank" rel="noopener noreferrer">Issue #' +
                        data.issue_number + '</a>';
                    form.reset();
                } else if (data && data.ok && data.fallback_url) {
                    clearDraft();
                    window.open(data.fallback_url, '_blank', 'noopener,noreferrer');
                    statusBox.className = 'status ok';
                    statusBox.innerHTML = 'Formulir GitHub Issue dibuka di tab baru. Jika tidak terbuka, klik <a href="' +
                        data.fallback_url + '" target="_blank" rel="noopener noreferrer">buka GitHub Issue</a>.';
                } else {
                    throw new Error((data && data.error) ? data.error : 'Gagal mengirim laporan.');
                }
            })
            .catch(function (err) {
                var fb = buildDirectGithubUrl(title, catSelect.value, description, repInput.value.trim());
                statusBox.className = 'status err';
                statusBox.innerHTML = (err && err.message ? err.message : 'Koneksi gagal.') +
                    ' <a href="' + fb + '" target="_blank" rel="noopener noreferrer">Kirim manual via GitHub</a>.';
            })
            .finally(function () {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Kirim Laporan';
            });
        });

        var rafId = 0;
        function repositionTrigger() {
            rafId = 0;
            if (!trigger) return;
            var vw = window.innerWidth || document.documentElement.clientWidth || 0;
            var vh = window.innerHeight || document.documentElement.clientHeight || 0;
            if (!vw || !vh) return;
            var size = 26;
            var margin = 10;
            var pad = 6;
            var defRight = vw - margin;
            var defLeft = defRight - size;
            var defBottom = vh - margin;
            var defTop = defBottom - size;

            var candidates = document.querySelectorAll('button, a.button-link, .admin-back-to-top, input[type="submit"], input[type="button"]');
            var minTop = Infinity;
            for (var i = 0; i < candidates.length; i++) {
                var el = candidates[i];
                if (el === host || host.contains(el)) continue;
                var cs = window.getComputedStyle(el);
                if (cs.display === 'none' || cs.visibility === 'hidden' || parseFloat(cs.opacity) === 0) continue;
                var r = el.getBoundingClientRect();
                if (r.width <= 0 || r.height <= 0) continue;
                if (r.right >= defLeft - pad && r.left <= defRight + pad && r.bottom >= defTop - pad && r.top <= defBottom + pad) {
                    if (r.top < minTop) minTop = r.top;
                }
            }

            if (minTop !== Infinity) {
                var newBottom = Math.round(vh - minTop + 10);
                if (newBottom > vh * 0.45) {
                    trigger.style.right = 'auto';
                    trigger.style.left = margin + 'px';
                    trigger.style.bottom = margin + 'px';
                } else {
                    trigger.style.left = 'auto';
                    trigger.style.right = margin + 'px';
                    trigger.style.bottom = newBottom + 'px';
                }
            } else {
                trigger.style.left = 'auto';
                trigger.style.right = margin + 'px';
                trigger.style.bottom = margin + 'px';
            }
        }
        function scheduleReposition() {
            if (!rafId) rafId = window.requestAnimationFrame(repositionTrigger);
        }
        window.addEventListener('scroll', scheduleReposition, { passive: true });
        window.addEventListener('resize', scheduleReposition, { passive: true });
        if (window.MutationObserver && document.body) {
            new MutationObserver(scheduleReposition).observe(document.body, {
                childList: true,
                subtree: true,
                attributes: true,
                attributeFilter: ['class', 'style', 'hidden']
            });
        }
        scheduleReposition();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
