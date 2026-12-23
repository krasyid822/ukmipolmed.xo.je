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
            '.dock{',
            '  position:fixed;right:10px;bottom:10px;z-index:2147483646;pointer-events:none;',
            '  display:flex;flex-direction:column;gap:6px;align-items:center;',
            '  transition:bottom .22s ease,right .22s ease,left .22s ease;',
            '}',
            '.dock-btn{',
            '  pointer-events:auto;',
            '  width:26px;height:26px;border-radius:999px;',
            '  border:1px solid rgba(148,163,184,0.35);',
            '  background:rgba(15,23,42,0.78);color:#e2e8f0;',
            '  display:flex;align-items:center;justify-content:center;',
            '  cursor:pointer;padding:0;opacity:0.42;',
            '  backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);',
            '  box-shadow:0 2px 8px rgba(0,0,0,0.28);',
            '  transition:opacity .18s ease,transform .18s ease,background .18s ease,border-color .18s ease;',
            '}',
            '.dock-btn:hover,.dock-btn:focus-visible{',
            '  opacity:1;transform:scale(1.08);',
            '  background:rgba(30,41,59,0.96);border-color:rgba(56,189,248,0.65);outline:none;',
            '}',
            '@media (min-width:769px){',
            '  .dock{',
            '    gap:0;border-radius:999px;overflow:hidden;',
            '    border:1px solid rgba(148,163,184,0.35);',
            '    background:rgba(15,23,42,0.78);',
            '    backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);',
            '    box-shadow:0 2px 8px rgba(0,0,0,0.28);',
            '    pointer-events:auto;',
            '  }',
            '  .dock-btn{',
            '    border:0;border-radius:0;box-shadow:none;background:transparent;',
            '    backdrop-filter:none;-webkit-backdrop-filter:none;opacity:0.62;',
            '  }',
            '  .dock-btn + .dock-btn{border-top:1px solid rgba(148,163,184,0.25);}',
            '  .dock .theme-trigger.is-morphed + .dock-btn{border-top:0;}',
            '  .dock-btn:hover,.dock-btn:focus-visible{transform:none;background:rgba(30,41,59,0.96);}',
            '}',
            '.dock-btn svg{width:13px;height:13px;display:block;}',
            '.theme-trigger{transition:opacity .22s ease,transform .22s ease,width .22s ease,height .22s ease,border-width .22s ease,background .18s ease,border-color .18s ease;}',
            '.theme-trigger.is-morphed{opacity:0;width:0;height:0;border-width:0;overflow:hidden;pointer-events:none;transform:scale(0.6);}',
            '.theme-morph-ghost{position:fixed;z-index:2147483647;pointer-events:none;border-radius:999px;display:flex;align-items:center;justify-content:center;overflow:hidden;background:rgba(15,23,42,0.88);color:#e2e8f0;border:1px solid rgba(148,163,184,0.45);box-shadow:0 6px 18px rgba(0,0,0,0.28);backdrop-filter:blur(6px);-webkit-backdrop-filter:blur(6px);}',
            '.theme-morph-ghost .morph-plain{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;}',
            '.theme-morph-ghost .morph-plain svg{width:13px;height:13px;display:block;}',
            '.theme-morph-ghost .morph-full{position:absolute;inset:0;display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:0 12px;white-space:nowrap;font-size:12.5px;font-weight:700;letter-spacing:0.01em;}',
            '.theme-morph-ghost .morph-track{position:relative;width:36px;height:20px;border-radius:999px;background:rgba(148,163,184,0.28);flex-shrink:0;}',
            '.theme-morph-ghost .morph-thumb{position:absolute;top:2px;left:2px;width:16px;height:16px;border-radius:999px;background:#0f172a;display:flex;align-items:center;justify-content:center;font-size:10px;line-height:1;}',
            ':host([data-theme="light"]) .theme-morph-ghost .morph-track{background:rgba(30,130,76,0.22);}',
            ':host([data-theme="light"]) .theme-morph-ghost .morph-thumb{left:18px;background:#ffffff;}',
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
            '.shot-box{border:0;border-radius:0;padding:0;background:transparent;transition:border-color .15s ease,background .15s ease;}',
            '.shot-box.is-dragover{outline:1px dashed #38bdf8;outline-offset:4px;border-radius:6px;background:rgba(56,189,248,0.08);}',
            '.shot-actions{display:inline-flex;flex-wrap:wrap;align-items:stretch;gap:0;border-radius:8px;overflow:hidden;border:1px solid rgba(148,163,184,0.32);max-width:100%;}',
            '.shot-btn{background:rgba(148,163,184,0.16);color:#e2e8f0;border:0;border-radius:0;border-right:1px solid rgba(148,163,184,0.28);padding:6px 10px;font-size:12px;font-weight:600;cursor:pointer;font-family:inherit;}',
            '.shot-btn:last-child{border-right:0;}',
            '.shot-btn:hover{background:rgba(56,189,248,0.18);color:#f8fafc;}',
            '.shot-hint{font-size:11px;color:#94a3b8;margin-top:6px;line-height:1.35;}',
            '.shot-msg{font-size:11px;margin-top:6px;color:#fca5a5;min-height:0;}',
            '.shot-msg:empty{display:none;}',
            '.shot-msg.is-ok{color:#86efac;}',
            '.shot-previews{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:8px;}',
            '.shot-previews:empty{display:none;margin-top:0;}',
            '.shot-item{position:relative;border-radius:6px;overflow:hidden;border:1px solid rgba(148,163,184,0.28);background:#020617;aspect-ratio:16/10;}',
            '.shot-item img{width:100%;height:100%;object-fit:cover;display:block;cursor:zoom-in;}',
            '.shot-lightbox{display:none;position:fixed;inset:0;z-index:2147483647;pointer-events:auto;background:rgba(2,6,23,0.92);align-items:center;justify-content:center;padding:24px;}',
            '.shot-lightbox.open{display:flex;}',
            '.shot-lightbox-stage{width:100%;height:100%;display:flex;align-items:center;justify-content:center;overflow:hidden;touch-action:none;}',
            '.shot-lightbox img{max-width:100%;max-height:100%;object-fit:contain;border-radius:8px;box-shadow:0 20px 60px rgba(0,0,0,0.6);transition:transform .12s ease;user-select:none;-webkit-user-drag:none;touch-action:none;cursor:zoom-in;}',
            '.shot-lightbox img.is-zoomed{cursor:grab;}',
            '.shot-lightbox img.is-dragging{cursor:grabbing;transition:none;}',
            '.shot-lightbox-tools{position:fixed;top:16px;right:18px;z-index:2;display:inline-flex;align-items:stretch;gap:0;border-radius:999px;overflow:hidden;border:1px solid rgba(255,255,255,0.28);background:rgba(15,23,42,0.85);backdrop-filter:blur(6px);}',
            '.shot-lightbox-btn{min-width:38px;height:36px;padding:0 12px;border:0;border-right:1px solid rgba(255,255,255,0.18);background:transparent;color:#f8fafc;font-size:15px;font-weight:600;line-height:1;cursor:pointer;display:inline-flex;align-items:center;justify-content:center;font-family:inherit;}',
            '.shot-lightbox-btn:last-child{border-right:0;}',
            '.shot-lightbox-btn:hover{background:rgba(56,189,248,0.22);}',
            '.shot-lightbox-btn.is-close:hover{background:rgba(239,68,68,0.85);}',
            '.shot-lightbox-btn.is-pct{font-size:12px;min-width:54px;font-variant-numeric:tabular-nums;}',
            '.shot-remove{position:absolute;top:3px;right:3px;width:20px;height:20px;border-radius:999px;border:0;background:rgba(15,23,42,0.86);color:#f8fafc;font-size:13px;line-height:1;cursor:pointer;display:flex;align-items:center;justify-content:center;padding:0;}',
            '.shot-remove:hover{background:#ef4444;color:#fff;}',
            '.hp{position:absolute;left:-9999px;opacity:0;pointer-events:none;height:0;width:0;}',
            '.tech{margin:10px 0 12px;font-size:11.5px;color:#94a3b8;background:transparent;border:0;padding:0;}',
            '.tech-title{font-weight:600;color:#cbd5e1;margin-bottom:2px;}',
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
            ':host([data-theme="light"]) .dock-btn{background:rgba(255,255,255,0.88);border-color:rgba(34,40,37,0.18);color:#14201a;box-shadow:0 2px 8px rgba(20,32,26,0.12);}',
            ':host([data-theme="light"]) .dock-btn:hover,:host([data-theme="light"]) .dock-btn:focus-visible{background:#e6efe9;border-color:#1e824c;color:#14201a;}',
            ':host([data-theme="light"]) .dock-btn + .dock-btn{border-top-color:rgba(34,40,37,0.14);}',
            ':host([data-theme="light"]) .theme-morph-ghost{background:rgba(255,255,255,0.94);color:#14201a;border-color:rgba(30,130,76,0.35);box-shadow:0 8px 22px rgba(20,32,26,0.16);}',
            ':host([data-theme="light"]) .overlay{background:rgba(236,238,233,0.72);}',
            ':host([data-theme="light"]) .modal{background:#ffffff;color:#1b2420;border-color:rgba(34,40,37,0.14);box-shadow:0 20px 50px rgba(20,32,26,0.18);}',
            ':host([data-theme="light"]) .title{color:#14201a;}',
            ':host([data-theme="light"]) .kbd{background:#eef2ef;color:#3d4d45;border-color:rgba(34,40,37,0.16);}',
            ':host([data-theme="light"]) .close{color:#52615a;}',
            ':host([data-theme="light"]) .close:hover{color:#14201a;background:rgba(34,40,37,0.08);}',
            ':host([data-theme="light"]) label{color:#2c3a33;}',
            ':host([data-theme="light"]) input,:host([data-theme="light"]) select,:host([data-theme="light"]) textarea{background:#f8faf9;color:#1b2420;border-color:rgba(34,40,37,0.2);}',
            ':host([data-theme="light"]) input:focus,:host([data-theme="light"]) select:focus,:host([data-theme="light"]) textarea:focus{border-color:#1e824c;box-shadow:0 0 0 2px rgba(30,130,76,0.18);}',
            ':host([data-theme="light"]) .shot-box{border:0;background:transparent;}',
            ':host([data-theme="light"]) .shot-box.is-dragover{outline-color:#1e824c;background:rgba(30,130,76,0.06);}',
            ':host([data-theme="light"]) .shot-actions{border-color:rgba(34,40,37,0.22);background:#ffffff;}',
            ':host([data-theme="light"]) .shot-btn{background:#ffffff;color:#1b2420;border-right-color:rgba(34,40,37,0.16);}',
            ':host([data-theme="light"]) .shot-btn:hover{background:#e6efe9;color:#14201a;}',
            ':host([data-theme="light"]) .shot-hint{color:#52615a;}',
            ':host([data-theme="light"]) .shot-msg{color:#b91c1c;}',
            ':host([data-theme="light"]) .shot-msg.is-ok{color:#15803d;}',
            ':host([data-theme="light"]) .shot-item{border-color:rgba(34,40,37,0.18);background:#eef2ef;}',
            ':host([data-theme="light"]) .tech{color:#52615a;background:transparent;border:0;}',
            ':host([data-theme="light"]) .tech-title{color:#1b2420;}',
            ':host([data-theme="light"]) .direct-link{color:#1e824c;}',
            ':host([data-theme="light"]) .btn{background:#1e824c;color:#ffffff;}',
            ':host([data-theme="light"]) .btn:hover{background:#16653a;}',
            ':host([data-theme="light"]) .status.ok{background:#dcfce7;border-color:rgba(22,163,74,0.35);color:#166534;}',
            ':host([data-theme="light"]) .status.err{background:#fee2e2;border-color:rgba(220,38,38,0.35);color:#991b1b;}',
            ':host([data-theme="light"]) .status a{color:#1e824c;}',
            '@media (min-width:769px){:host([data-theme="light"]) .dock{background:rgba(255,255,255,0.88);border-color:rgba(34,40,37,0.18);box-shadow:0 4px 12px rgba(20,32,26,0.12);}:host([data-theme="light"]) .dock-btn{background:transparent;border:0;box-shadow:none;}}',
            '</style>',
            '<div class="dock">',
            '  <button type="button" class="dock-btn theme-trigger" role="switch" aria-checked="false" aria-label="Beralih ke tema terang" title="Beralih ke tema terang">',
            '    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">',
            '      <path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/>',
            '    </svg>',
            '    <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:none">',
            '      <circle cx="12" cy="12" r="4"/>',
            '      <path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/>',
            '    </svg>',
            '  </button>',
            '  <button type="button" class="dock-btn trigger" aria-label="Laporkan Bug (Ctrl+Alt+B)" title="Laporkan Bug (Ctrl+Alt+B)">',
            '    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">',
            '      <path d="M8 2l1.88 1.88"/><path d="M14.12 3.88L16 2"/>',
            '      <path d="M9 7.13v-1a3.003 3.003 0 1 1 6 0v1"/>',
            '      <path d="M12 20c-3.3 0-6-2.7-6-6v-3a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v3c0 3.3-2.7 6-6 6"/>',
            '      <path d="M12 20v-9"/><path d="M6.53 9C4.6 8.8 3 7.1 3 5"/>',
            '      <path d="M6 13H2"/><path d="M3 21c0-2.1 1.7-3.9 3.8-4"/>',
            '      <path d="M20.97 5c0 2.1-1.6 3.8-3.5 4"/><path d="M22 13h-4"/>',
            '      <path d="M17.2 17c2.1.1 3.8 1.9 3.8 4"/>',
            '    </svg>',
            '  </button>',
            '</div>',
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
            '        <label for="br-shot-file">Screenshot (opsional, maks. 3 gambar)</label>',
            '        <div class="shot-box" id="br-shot-box">',
            '          <input id="br-shot-file" type="file" accept="image/png,image/jpeg,image/webp,image/gif" multiple hidden>',
            '          <div class="shot-actions" role="group" aria-label="Aksi screenshot">',
            '            <button type="button" class="shot-btn" id="br-shot-capture">Ambil Screenshot</button>',
            '            <button type="button" class="shot-btn" id="br-shot-pick">Pilih File</button>',
            '            <button type="button" class="shot-btn" id="br-shot-paste">Tempel Clipboard</button>',
            '          </div>',
            '          <div class="shot-hint">Atau tekan <strong>Ctrl+V</strong> / seret gambar ke kotak ini (PNG, JPG, WebP, GIF).</div>',
            '          <div class="shot-msg" id="br-shot-msg" role="status" aria-live="polite"></div>',
            '          <div class="shot-previews" id="br-shot-previews"></div>',
            '        </div>',
            '      </div>',
            '      <div class="field">',
            '        <label for="br-rep">Nama / Kontak (opsional)</label>',
            '        <input id="br-rep" name="reporter" type="text" maxlength="120" placeholder="Nama atau email/WA">',
            '      </div>',
            '      <div class="tech">',
            '        <div class="tech-title">Info teknis otomatis</div>',
            '        <ul class="tech-list" id="br-tech-list"></ul>',
            '      </div>',
            '      <div class="actions">',
            '        <a href="#" class="direct-link" id="br-direct" target="_blank" rel="noopener noreferrer">Atau buat langsung di GitHub</a>',
            '        <button type="submit" class="btn" id="br-submit">Kirim Laporan</button>',
            '      </div>',
            '      <div class="status" id="br-status"></div>',
            '    </form>',
            '  </div>',
            '</div>',
            '<div class="shot-lightbox" id="br-shot-lightbox" aria-hidden="true">',
            '  <div class="shot-lightbox-tools" role="group" aria-label="Kontrol preview gambar">',
            '    <button type="button" class="shot-lightbox-btn" id="br-shot-zoom-out" aria-label="Perkecil" title="Perkecil">&minus;</button>',
            '    <button type="button" class="shot-lightbox-btn is-pct" id="br-shot-zoom-reset" aria-label="Reset zoom" title="Reset zoom">100%</button>',
            '    <button type="button" class="shot-lightbox-btn" id="br-shot-zoom-in" aria-label="Perbesar" title="Perbesar">+</button>',
            '    <button type="button" class="shot-lightbox-btn is-close" id="br-shot-lightbox-close" aria-label="Tutup preview" title="Tutup preview">&times;</button>',
            '  </div>',
            '  <div class="shot-lightbox-stage" id="br-shot-lightbox-stage">',
            '    <img id="br-shot-lightbox-img" alt="Preview screenshot" draggable="false">',
            '  </div>',
            '</div>'
        ].join('');

        var dock = shadow.querySelector('.dock');
        var themeTrigger = shadow.querySelector('.theme-trigger');
        var iconMoon = shadow.querySelector('.icon-moon');
        var iconSun = shadow.querySelector('.icon-sun');
        var trigger = shadow.querySelector('.trigger');

        var THEME_KEY = 'ukmi-theme';
        function getSavedTheme() {
            try {
                return localStorage.getItem(THEME_KEY) === 'light' ? 'light' : 'dark';
            } catch (e) {
                return 'dark';
            }
        }
        function applyTheme(theme) {
            var t = theme === 'light' ? 'light' : 'dark';
            var isLight = t === 'light';
            document.documentElement.setAttribute('data-theme', t);
            if (host) host.setAttribute('data-theme', t);
            var metaTheme = document.querySelector('meta[name="theme-color"]');
            if (metaTheme) metaTheme.setAttribute('content', isLight ? '#1E824C' : '#0f172a');
            if (themeTrigger) {
                var label = isLight ? 'Beralih ke tema gelap' : 'Beralih ke tema terang';
                themeTrigger.setAttribute('aria-checked', isLight ? 'true' : 'false');
                themeTrigger.setAttribute('aria-label', label);
                themeTrigger.title = label;
                if (iconMoon) iconMoon.style.display = isLight ? 'none' : 'block';
                if (iconSun) iconSun.style.display = isLight ? 'block' : 'none';
            }
            var pageToggle = document.getElementById('ukmi-theme-toggle');
            if (pageToggle) {
                pageToggle.setAttribute('aria-checked', isLight ? 'true' : 'false');
                pageToggle.title = isLight ? 'Beralih ke tema gelap' : 'Beralih ke tema terang';
                var thumb = pageToggle.querySelector('.theme-switch-thumb');
                var textLabel = pageToggle.querySelector('.theme-switch-label');
                if (thumb) thumb.textContent = isLight ? '☀️' : '🌙';
                if (textLabel) textLabel.textContent = isLight ? 'Tema Terang' : 'Tema Gelap';
            }
        }
        var activeThemeTransition = null;
        function toggleTheme(originEl) {
            var next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
            var commit = function () {
                try { localStorage.setItem(THEME_KEY, next); } catch (e) {}
                applyTheme(next);
            };
            var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            if (!document.startViewTransition || reduced) {
                commit();
                return;
            }
            if (activeThemeTransition && typeof activeThemeTransition.skipTransition === 'function') {
                try { activeThemeTransition.skipTransition(); } catch (e) {}
                activeThemeTransition = null;
            }
            var anchor = originEl || themeTrigger;
            var rect = anchor ? anchor.getBoundingClientRect() : { left: window.innerWidth - 23, top: window.innerHeight - 55, width: 26, height: 26 };
            var x = rect.left + rect.width / 2;
            var y = rect.top + rect.height / 2;
            var endRadius = Math.hypot(Math.max(x, window.innerWidth - x), Math.max(y, window.innerHeight - y));
            document.documentElement.classList.add('is-theme-transitioning');
            var transition = document.startViewTransition(commit);
            activeThemeTransition = transition;
            transition.ready.then(function () {
                document.documentElement.animate(
                    { clipPath: ['circle(0px at ' + x + 'px ' + y + 'px)', 'circle(' + endRadius + 'px at ' + x + 'px ' + y + 'px)'] },
                    { duration: 340, easing: 'cubic-bezier(0.22, 1, 0.36, 1)', pseudoElement: '::view-transition-new(root)' }
                );
            }).catch(function () {});
            transition.finished.finally(function () {
                if (activeThemeTransition === transition) activeThemeTransition = null;
                document.documentElement.classList.remove('is-theme-transitioning');
            });
        }
        applyTheme(getSavedTheme());
        window.addEventListener('pageshow', function () {
            applyTheme(getSavedTheme());
        });
        window.addEventListener('storage', function (e) {
            if (e && e.key === THEME_KEY) applyTheme(getSavedTheme());
        });
        if (themeTrigger) {
            themeTrigger.addEventListener('click', function () {
                toggleTheme(themeTrigger);
            });
        }

        var pageToggleEl = document.getElementById('ukmi-theme-toggle');
        if (pageToggleEl && themeTrigger) {
            if (!pageToggleEl.dataset.bound) {
                pageToggleEl.dataset.bound = '1';
                pageToggleEl.addEventListener('click', function () {
                    toggleTheme(pageToggleEl);
                });
            }
            var activeMorphRaf = 0;
            var activeMorphGhost = null;
            var hasObservedToggle = false;
            var cancelMorph = function () {
                if (activeMorphRaf) {
                    window.cancelAnimationFrame(activeMorphRaf);
                    activeMorphRaf = 0;
                }
                if (activeMorphGhost && activeMorphGhost.parentNode) {
                    activeMorphGhost.parentNode.removeChild(activeMorphGhost);
                }
                activeMorphGhost = null;
            };
            var runMorph = function (fromRect, getToRect, toFull, onDone) {
                var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                var initialTo = getToRect();
                if (reduced || !fromRect.width || !initialTo.width) {
                    if (onDone) onDone();
                    return;
                }
                cancelMorph();
                var ghost = document.createElement('div');
                ghost.className = 'theme-morph-ghost';
                var isLight = document.documentElement.getAttribute('data-theme') === 'light';
                var plainSvg = isLight
                    ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="4"/><path d="M12 2v2"/><path d="M12 20v2"/><path d="m4.93 4.93 1.41 1.41"/><path d="m17.66 17.66 1.41 1.41"/><path d="M2 12h2"/><path d="M20 12h2"/><path d="m6.34 17.66-1.41 1.41"/><path d="m19.07 4.93-1.41 1.41"/></svg>'
                    : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a6 6 0 0 0 9 9 9 9 0 1 1-9-9Z"/></svg>';
                var fullThumb = isLight ? '☀️' : '🌙';
                var fullLabel = isLight ? 'Tema Terang' : 'Tema Gelap';
                ghost.innerHTML =
                    '<span class="morph-plain">' + plainSvg + '</span>' +
                    '<span class="morph-full"><span class="morph-track"><span class="morph-thumb">' + fullThumb + '</span></span><span>' + fullLabel + '</span></span>';
                var plainLayer = ghost.querySelector('.morph-plain');
                var fullLayer = ghost.querySelector('.morph-full');
                shadow.appendChild(ghost);
                activeMorphGhost = ghost;

                var startTime = performance.now();
                var duration = 520;
                var step = function (now) {
                    var rawT = Math.min(1, Math.max(0, (now - startTime) / duration));
                    var eased = 1 - Math.pow(1 - rawT, 3);
                    var toRect = getToRect();
                    var curLeft = fromRect.left + (toRect.left - fromRect.left) * eased;
                    var curTop = fromRect.top + (toRect.top - fromRect.top) * eased;
                    var curW = fromRect.width + (toRect.width - fromRect.width) * eased;
                    var curH = fromRect.height + (toRect.height - fromRect.height) * eased;
                    ghost.style.left = curLeft + 'px';
                    ghost.style.top = curTop + 'px';
                    ghost.style.width = curW + 'px';
                    ghost.style.height = curH + 'px';

                    if (toFull) {
                        var plainOp = Math.max(0, 1 - eased * 1.9);
                        var fullOp = Math.max(0, Math.min(1, (eased - 0.25) / 0.65));
                        if (plainLayer) plainLayer.style.opacity = String(plainOp);
                        if (fullLayer) fullLayer.style.opacity = String(fullOp);
                    } else {
                        var fullOpBack = Math.max(0, 1 - eased * 1.9);
                        var plainOpBack = Math.max(0, Math.min(1, (eased - 0.25) / 0.65));
                        if (fullLayer) fullLayer.style.opacity = String(fullOpBack);
                        if (plainLayer) plainLayer.style.opacity = String(plainOpBack);
                    }

                    if (rawT < 1) {
                        activeMorphRaf = window.requestAnimationFrame(step);
                    } else {
                        activeMorphRaf = 0;
                        if (ghost.parentNode) ghost.parentNode.removeChild(ghost);
                        activeMorphGhost = null;
                        if (onDone) onDone();
                    }
                };
                activeMorphRaf = window.requestAnimationFrame(step);
            };
            if (typeof IntersectionObserver === 'function') {
                var toggleObserver = new IntersectionObserver(function (entries) {
                    var entry = entries && entries[0];
                    if (!entry) return;
                    var visible = entry.isIntersecting;
                    if (!hasObservedToggle) {
                        hasObservedToggle = true;
                        themeTrigger.classList.toggle('is-morphed', visible);
                        scheduleReposition();
                        return;
                    }
                    if (visible) {
                        var fromRect = themeTrigger.getBoundingClientRect();
                        themeTrigger.classList.add('is-morphed');
                        pageToggleEl.style.opacity = '0';
                        runMorph(fromRect, function () {
                            return pageToggleEl.getBoundingClientRect();
                        }, true, function () {
                            pageToggleEl.style.opacity = '';
                        });
                        scheduleReposition();
                    } else {
                        var rawFrom = pageToggleEl.getBoundingClientRect();
                        var clampedTop = Math.max(8, Math.min(window.innerHeight - rawFrom.height - 8, rawFrom.top));
                        var fromPageRect = { left: rawFrom.left, top: clampedTop, width: rawFrom.width, height: rawFrom.height };
                        themeTrigger.classList.remove('is-morphed');
                        themeTrigger.style.visibility = 'hidden';
                        runMorph(fromPageRect, function () {
                            return themeTrigger.getBoundingClientRect();
                        }, false, function () {
                            themeTrigger.style.visibility = '';
                        });
                        scheduleReposition();
                    }
                }, { threshold: 0.15 });
                toggleObserver.observe(pageToggleEl);
            }
        }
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
        var shotBox = shadow.getElementById('br-shot-box');
        var shotFileInput = shadow.getElementById('br-shot-file');
        var shotCaptureBtn = shadow.getElementById('br-shot-capture');
        var shotPickBtn = shadow.getElementById('br-shot-pick');
        var shotPasteBtn = shadow.getElementById('br-shot-paste');
        var shotMsg = shadow.getElementById('br-shot-msg');
        var shotPreviews = shadow.getElementById('br-shot-previews');
        var shotLightbox = shadow.getElementById('br-shot-lightbox');
        var shotLightboxStage = shadow.getElementById('br-shot-lightbox-stage');
        var shotLightboxImg = shadow.getElementById('br-shot-lightbox-img');
        var shotLightboxClose = shadow.getElementById('br-shot-lightbox-close');
        var shotZoomOut = shadow.getElementById('br-shot-zoom-out');
        var shotZoomIn = shadow.getElementById('br-shot-zoom-in');
        var shotZoomReset = shadow.getElementById('br-shot-zoom-reset');
        var zoomScale = 1, panX = 0, panY = 0, isDragging = false, dragStartX = 0, dragStartY = 0, dragOriginX = 0, dragOriginY = 0;

        function applyShotZoom() {
            if (zoomScale <= 1) { panX = 0; panY = 0; }
            if (shotLightboxImg) {
                shotLightboxImg.style.transform = 'translate(' + panX + 'px,' + panY + 'px) scale(' + zoomScale + ')';
                shotLightboxImg.classList.toggle('is-zoomed', zoomScale > 1);
            }
            if (shotZoomReset) shotZoomReset.textContent = Math.round(zoomScale * 100) + '%';
        }

        function setShotZoom(nextScale) {
            zoomScale = Math.min(4, Math.max(0.5, Math.round(nextScale * 100) / 100));
            applyShotZoom();
        }

        function openShotPreview(src, alt) {
            if (!shotLightbox || !shotLightboxImg) return;
            zoomScale = 1; panX = 0; panY = 0;
            applyShotZoom();
            shotLightboxImg.src = src;
            shotLightboxImg.alt = alt || 'Preview screenshot';
            shotLightbox.classList.add('open');
            shotLightbox.setAttribute('aria-hidden', 'false');
        }

        function closeShotPreview() {
            if (!shotLightbox) return;
            if (shadow.activeElement && shotLightbox.contains(shadow.activeElement)) {
                try { shadow.activeElement.blur(); } catch (e) {}
            }
            shotLightbox.classList.remove('open');
            shotLightbox.setAttribute('aria-hidden', 'true');
            zoomScale = 1; panX = 0; panY = 0; isDragging = false;
            if (shotLightboxImg) {
                shotLightboxImg.classList.remove('is-dragging', 'is-zoomed');
                shotLightboxImg.style.transform = '';
                shotLightboxImg.removeAttribute('src');
            }
        }

        if (shotZoomIn) shotZoomIn.addEventListener('click', function () { setShotZoom(zoomScale + 0.25); });
        if (shotZoomOut) shotZoomOut.addEventListener('click', function () { setShotZoom(zoomScale - 0.25); });
        if (shotZoomReset) shotZoomReset.addEventListener('click', function () { setShotZoom(1); });
        if (shotLightboxClose) shotLightboxClose.addEventListener('click', closeShotPreview);
        if (shotLightbox) {
            shotLightbox.addEventListener('click', function (e) {
                if (e.target === shotLightbox || e.target === shotLightboxStage) closeShotPreview();
            });
            shotLightbox.addEventListener('wheel', function (e) {
                if (!shotLightbox.classList.contains('open')) return;
                e.preventDefault();
                setShotZoom(zoomScale + (e.deltaY < 0 ? 0.25 : -0.25));
            }, { passive: false });
        }
        if (shotLightboxImg) {
            shotLightboxImg.addEventListener('dblclick', function () {
                setShotZoom(zoomScale > 1 ? 1 : 2);
            });
            shotLightboxImg.addEventListener('pointerdown', function (e) {
                if (zoomScale <= 1) return;
                e.preventDefault();
                e.stopPropagation();
                isDragging = true;
                dragStartX = e.clientX;
                dragStartY = e.clientY;
                dragOriginX = panX;
                dragOriginY = panY;
                shotLightboxImg.classList.add('is-dragging');
            });
            window.addEventListener('pointermove', function (e) {
                if (!isDragging) return;
                e.preventDefault();
                panX = dragOriginX + (e.clientX - dragStartX);
                panY = dragOriginY + (e.clientY - dragStartY);
                applyShotZoom();
            });
            var endDrag = function () {
                if (!isDragging) return;
                isDragging = false;
                shotLightboxImg.classList.remove('is-dragging');
            };
            window.addEventListener('pointerup', endDrag);
            window.addEventListener('pointercancel', endDrag);
        }
        var MAX_SHOTS = 3;
        var MAX_SHOT_BYTES = 2.5 * 1024 * 1024;
        var screenshots = [];

        function setShotMsg(text, isOk) {
            if (!shotMsg) return;
            shotMsg.textContent = text || '';
            shotMsg.className = isOk ? 'shot-msg is-ok' : 'shot-msg';
        }

        function renderScreenshots() {
            if (!shotPreviews) return;
            shotPreviews.replaceChildren();
            screenshots.forEach(function (item, idx) {
                var wrap = document.createElement('div');
                wrap.className = 'shot-item';
                var img = document.createElement('img');
                img.src = item.data_uri;
                img.alt = item.name || ('Screenshot ' + (idx + 1));
                img.title = 'Klik untuk memperbesar';
                img.addEventListener('click', function () {
                    openShotPreview(item.data_uri, img.alt);
                });
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'shot-remove';
                rm.setAttribute('aria-label', 'Hapus screenshot ' + (idx + 1));
                rm.textContent = '×';
                rm.addEventListener('click', function () {
                    screenshots.splice(idx, 1);
                    setShotMsg('');
                    renderScreenshots();
                });
                wrap.appendChild(img);
                wrap.appendChild(rm);
                shotPreviews.appendChild(wrap);
            });
        }

        function estimateDataUriBytes(dataUri) {
            var comma = dataUri.indexOf(',');
            if (comma < 0) return 0;
            var b64 = dataUri.slice(comma + 1);
            return Math.floor((b64.length * 3) / 4);
        }

        function fileToDataUri(file) {
            return new Promise(function (resolve, reject) {
                var reader = new FileReader();
                reader.onload = function () { resolve(String(reader.result || '')); };
                reader.onerror = function () { reject(new Error('Gagal membaca file gambar.')); };
                reader.readAsDataURL(file);
            });
        }

        function formatKb(bytes) {
            if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
            return bytes >= 1024 * 1024
                ? (bytes / (1024 * 1024)).toFixed(2) + ' MB'
                : Math.round(bytes / 1024) + ' KB';
        }

        function compressImageFile(file) {
            if (!file || !/^image\/(png|jpeg|jpg|webp|gif)$/i.test(file.type || '')) {
                return Promise.reject(new Error('Format harus PNG, JPG, WebP, atau GIF.'));
            }
            if (/^image\/gif$/i.test(file.type || '')) {
                return fileToDataUri(file).then(function (origUri) {
                    var origBytes = estimateDataUriBytes(origUri);
                    return { data_uri: origUri, orig_bytes: origBytes, final_bytes: origBytes };
                });
            }
            return fileToDataUri(file).then(function (origUri) {
                var origBytes = estimateDataUriBytes(origUri);
                return new Promise(function (resolve) {
                    var img = new Image();
                    img.onload = function () {
                        try {
                            var maxDim = 1280;
                            var w = img.naturalWidth || img.width;
                            var h = img.naturalHeight || img.height;
                            if (!w || !h) {
                                resolve({ data_uri: origUri, orig_bytes: origBytes, final_bytes: origBytes });
                                return;
                            }
                            if (w > maxDim || h > maxDim) {
                                var scale = Math.min(maxDim / w, maxDim / h);
                                w = Math.max(1, Math.round(w * scale));
                                h = Math.max(1, Math.round(h * scale));
                            }
                            var canvas = document.createElement('canvas');
                            canvas.width = w;
                            canvas.height = h;
                            var ctx = canvas.getContext('2d');
                            if (!ctx) {
                                resolve({ data_uri: origUri, orig_bytes: origBytes, final_bytes: origBytes });
                                return;
                            }
                            ctx.imageSmoothingEnabled = true;
                            ctx.imageSmoothingQuality = 'high';
                            ctx.drawImage(img, 0, 0, w, h);

                            var targetMime = 'image/webp';
                            var out = canvas.toDataURL(targetMime, 0.78);
                            if (out.indexOf('data:image/webp') !== 0) {
                                targetMime = 'image/jpeg';
                                ctx.fillStyle = '#ffffff';
                                ctx.fillRect(0, 0, w, h);
                                ctx.drawImage(img, 0, 0, w, h);
                                out = canvas.toDataURL(targetMime, 0.80);
                            }

                            var adaptiveSteps = [0.68, 0.58];
                            for (var s = 0; s < adaptiveSteps.length; s++) {
                                if (estimateDataUriBytes(out) <= 600 * 1024) break;
                                out = canvas.toDataURL(targetMime, adaptiveSteps[s]);
                            }

                            var outBytes = estimateDataUriBytes(out);
                            if (outBytes < origBytes) {
                                resolve({ data_uri: out, orig_bytes: origBytes, final_bytes: outBytes });
                            } else {
                                resolve({ data_uri: origUri, orig_bytes: origBytes, final_bytes: origBytes });
                            }
                        } catch (e) {
                            resolve({ data_uri: origUri, orig_bytes: origBytes, final_bytes: origBytes });
                        }
                    };
                    img.onerror = function () {
                        resolve({ data_uri: origUri, orig_bytes: origBytes, final_bytes: origBytes });
                    };
                    img.src = origUri;
                });
            });
        }

        function addImageFiles(files) {
            if (!files || !files.length) return;
            var list = Array.prototype.slice.call(files);
            var remaining = MAX_SHOTS - screenshots.length;
            if (remaining <= 0) {
                setShotMsg('Maksimal ' + MAX_SHOTS + ' screenshot.', false);
                return;
            }
            var toAdd = list.slice(0, remaining);
            var skipped = list.length > remaining;
            var totalOrig = 0;
            var totalFinal = 0;
            Promise.all(toAdd.map(function (file, i) {
                return compressImageFile(file).then(function (res) {
                    var dataUri = res.data_uri;
                    totalOrig += res.orig_bytes;
                    totalFinal += res.final_bytes;
                    if (estimateDataUriBytes(dataUri) > MAX_SHOT_BYTES) {
                        throw new Error('Ukuran gambar melebihi 2,5 MB setelah kompresi.');
                    }
                    return {
                        name: (file.name && file.name.trim()) ? file.name.trim() : ('screenshot-' + (Date.now() + i) + '.png'),
                        data_uri: dataUri
                    };
                });
            })).then(function (items) {
                items.forEach(function (it) { screenshots.push(it); });
                renderScreenshots();
                var savedPct = totalOrig > 0 ? Math.max(0, Math.round((1 - totalFinal / totalOrig) * 100)) : 0;
                var info = 'Terkompresi: ' + formatKb(totalOrig) + ' → ' + formatKb(totalFinal) + (savedPct > 0 ? ' (Hemat ' + savedPct + '%)' : '');
                if (skipped) {
                    info += ' • Sebagian file dilewati (maks. ' + MAX_SHOTS + ' screenshot).';
                }
                setShotMsg(info, !skipped);
            }).catch(function (err) {
                setShotMsg((err && err.message) ? err.message : 'Gagal menambahkan screenshot.', false);
            });
        }

        function captureCurrentPage() {
            if (screenshots.length >= MAX_SHOTS) {
                setShotMsg('Maksimal ' + MAX_SHOTS + ' screenshot.', false);
                return;
            }
            if (!navigator.mediaDevices || typeof navigator.mediaDevices.getDisplayMedia !== 'function') {
                setShotMsg('Browser tidak mendukung pengambilan screenshot otomatis. Gunakan Pilih File atau Tempel Clipboard.', false);
                return;
            }
            if (shotCaptureBtn) shotCaptureBtn.disabled = true;
            setShotMsg('Pilih tab halaman ini untuk mengambil screenshot...', true);

            navigator.mediaDevices.getDisplayMedia({
                video: { preferCurrentTab: true },
                audio: false,
                preferCurrentTab: true,
                selfBrowserSurface: 'include'
            }).then(function (stream) {
                var video = document.createElement('video');
                video.muted = true;
                video.playsInline = true;
                video.srcObject = stream;
                var prevDisplay = host.style.display;
                var wasOpen = (typeof overlay !== 'undefined' && overlay && overlay.classList) ? overlay.classList.contains('open') : false;
                if (wasOpen) overlay.classList.remove('open');
                host.style.setProperty('display', 'none', 'important');

                function cleanup() {
                    try {
                        stream.getTracks().forEach(function (t) { t.stop(); });
                    } catch (e) {}
                    host.style.display = prevDisplay || '';
                    if (wasOpen) overlay.classList.add('open');
                    if (shotCaptureBtn) shotCaptureBtn.disabled = false;
                }

                function waitCleanFrame() {
                    return new Promise(function (resolve) {
                        requestAnimationFrame(function () {
                            requestAnimationFrame(function () {
                                var done = false;
                                var finish = function () {
                                    if (done) return;
                                    done = true;
                                    resolve();
                                };
                                setTimeout(finish, 450);
                                if (typeof video.requestVideoFrameCallback === 'function') {
                                    video.requestVideoFrameCallback(function () {
                                        video.requestVideoFrameCallback(function () {
                                            setTimeout(finish, 120);
                                        });
                                    });
                                }
                            });
                        });
                    });
                }

                return new Promise(function (resolve, reject) {
                    video.onloadedmetadata = function () {
                        var p = video.play();
                        if (p && typeof p.then === 'function') {
                            p.then(function () { waitCleanFrame().then(resolve); }, function () { waitCleanFrame().then(resolve); });
                        } else {
                            waitCleanFrame().then(resolve);
                        }
                    };
                    video.onerror = function () { reject(new Error('Gagal membaca tangkapan layar.')); };
                }).then(function () {
                    var w = video.videoWidth || window.innerWidth || 1280;
                    var h = video.videoHeight || window.innerHeight || 720;
                    var canvas = document.createElement('canvas');
                    canvas.width = w;
                    canvas.height = h;
                    var ctx = canvas.getContext('2d');
                    ctx.drawImage(video, 0, 0, w, h);
                    cleanup();
                    return new Promise(function (resolve, reject) {
                        canvas.toBlob(function (blob) {
                            if (!blob) {
                                reject(new Error('Gagal mengonversi screenshot ke gambar.'));
                                return;
                            }
                            var file = new File([blob], 'screenshot-halaman-' + Date.now() + '.png', { type: 'image/png' });
                            resolve(file);
                        }, 'image/png');
                    });
                }).then(function (file) {
                    addImageFiles([file]);
                }).catch(function (err) {
                    cleanup();
                    setShotMsg((err && err.message) ? err.message : 'Gagal mengambil screenshot halaman.', false);
                });
            }).catch(function (err) {
                if (shotCaptureBtn) shotCaptureBtn.disabled = false;
                if (err && (err.name === 'NotAllowedError' || err.name === 'AbortError')) {
                    setShotMsg('Pengambilan screenshot dibatalkan.', false);
                } else {
                    setShotMsg((err && err.message) ? err.message : 'Gagal mengambil screenshot halaman.', false);
                }
            });
        }

        if (shotCaptureBtn) {
            shotCaptureBtn.addEventListener('click', captureCurrentPage);
        }

        if (shotPickBtn && shotFileInput) {
            shotPickBtn.addEventListener('click', function () {
                shotFileInput.value = '';
                shotFileInput.click();
            });
            shotFileInput.addEventListener('change', function () {
                if (shotFileInput.files && shotFileInput.files.length) {
                    addImageFiles(shotFileInput.files);
                }
            });
        }

        if (shotPasteBtn) {
            shotPasteBtn.addEventListener('click', function () {
                if (!navigator.clipboard || typeof navigator.clipboard.read !== 'function') {
                    setShotMsg('Clipboard tidak didukung di browser ini. Tekan Ctrl+V untuk menempel gambar.', false);
                    return;
                }
                navigator.clipboard.read().then(function (items) {
                    var found = [];
                    var tasks = [];
                    items.forEach(function (item) {
                        var imgType = (item.types || []).find(function (t) { return /^image\/(png|jpeg|jpg|webp|gif)$/i.test(t); });
                        if (imgType) {
                            tasks.push(item.getType(imgType).then(function (blob) {
                                var ext = imgType.split('/')[1] || 'png';
                                found.push(new File([blob], 'clipboard-' + Date.now() + '.' + ext, { type: imgType }));
                            }));
                        }
                    });
                    return Promise.all(tasks).then(function () {
                        if (!found.length) {
                            setShotMsg('Tidak ada gambar di clipboard.', false);
                            return;
                        }
                        addImageFiles(found);
                    });
                }).catch(function () {
                    setShotMsg('Izin clipboard ditolak. Gunakan pintasan Ctrl+V.', false);
                });
            });
        }

        if (shotBox) {
            ['dragenter', 'dragover'].forEach(function (evName) {
                shotBox.addEventListener(evName, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    shotBox.classList.add('is-dragover');
                });
            });
            ['dragleave', 'drop'].forEach(function (evName) {
                shotBox.addEventListener(evName, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                    shotBox.classList.remove('is-dragover');
                });
            });
            shotBox.addEventListener('drop', function (e) {
                var dt = e.dataTransfer;
                if (dt && dt.files && dt.files.length) {
                    addImageFiles(dt.files);
                }
            });
        }

        window.addEventListener('paste', function (e) {
            if (!overlay.classList.contains('open')) return;
            var cd = e.clipboardData;
            if (!cd || !cd.items) return;
            var imgFiles = [];
            for (var i = 0; i < cd.items.length; i++) {
                var it = cd.items[i];
                if (it && it.kind === 'file' && /^image\/(png|jpeg|jpg|webp|gif)$/i.test(it.type || '')) {
                    var f = it.getAsFile();
                    if (f) imgFiles.push(f);
                }
            }
            if (imgFiles.length) {
                e.preventDefault();
                addImageFiles(imgFiles);
            }
        });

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
            } else if (e.key === 'Escape' && shotLightbox && shotLightbox.classList.contains('open')) {
                closeShotPreview();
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
                js_errors: jsErrors.slice(0, 5),
                screenshots: screenshots.slice(0, MAX_SHOTS)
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
                    screenshots = [];
                    renderScreenshots();
                    setShotMsg('');
                } else if (data && data.ok && data.fallback_url) {
                    clearDraft();
                    window.open(data.fallback_url, '_blank', 'noopener,noreferrer');
                    statusBox.className = 'status ok';
                    statusBox.innerHTML = 'Formulir GitHub Issue dibuka di tab baru. Jika tidak terbuka, klik <a href="' +
                        data.fallback_url + '" target="_blank" rel="noopener noreferrer">buka GitHub Issue</a>.';
                    screenshots = [];
                    renderScreenshots();
                    setShotMsg('');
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
            if (!dock) return;
            var vw = window.innerWidth || document.documentElement.clientWidth || 0;
            var vh = window.innerHeight || document.documentElement.clientHeight || 0;
            if (!vw || !vh) return;
            var size = 26;
            var dockHeight = (themeTrigger && themeTrigger.classList.contains('is-morphed')) ? 26 : 58;
            var margin = 10;
            var pad = 6;
            var defRight = vw - margin;
            var defLeft = defRight - size;
            var defBottom = vh - margin;
            var defTop = defBottom - dockHeight;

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
                    dock.style.right = 'auto';
                    dock.style.left = margin + 'px';
                    dock.style.bottom = margin + 'px';
                } else {
                    dock.style.left = 'auto';
                    dock.style.right = margin + 'px';
                    dock.style.bottom = newBottom + 'px';
                }
            } else {
                dock.style.left = 'auto';
                dock.style.right = margin + 'px';
                dock.style.bottom = margin + 'px';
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
        initUkmiVideoPlayers();
    }

    function initUkmiVideoPlayers() {
        if (window.__ukmiVideoPlayersLoaded) return;
        window.__ukmiVideoPlayersLoaded = true;

        var STYLE_ID = 'ukmi-vplayer-styles';
        if (!document.getElementById(STYLE_ID) && document.head) {
            var st = document.createElement('style');
            st.id = STYLE_ID;
            st.textContent = [
                'html.is-theme-transitioning::view-transition{pointer-events:none;}',
                'html.is-theme-transitioning::view-transition-old(root),html.is-theme-transitioning::view-transition-new(root){animation:none;mix-blend-mode:normal;}',
                '.ukmi-vplayer{position:relative;display:flex;flex-direction:column;align-items:stretch;width:100%;background:transparent;user-select:none;-webkit-user-select:none;touch-action:manipulation;outline:none;}',
                '.ukmi-vplayer:fullscreen,.ukmi-vplayer:-webkit-full-screen{width:100vw;height:100vh;max-height:none;border-radius:0;padding:6px 6px 32px 8px;box-sizing:border-box;background:#020617;}',
                '[data-theme="light"] .ukmi-vplayer:fullscreen,[data-theme="light"] .ukmi-vplayer:-webkit-full-screen{background:#0b1120;}',
                '.ukmi-vp-stage{position:relative;width:100%;padding:7px 7px 0 0;box-sizing:border-box;flex:1 1 auto;min-height:0;display:flex;align-items:center;justify-content:center;}',
                '.ukmi-vp-media{position:relative;width:100%;overflow:hidden;border-radius:10px;background:#020617;}',
                '[data-theme="light"] .ukmi-vp-media{background:#e8ede9;}',
                '.ukmi-vplayer:fullscreen .ukmi-vp-media,.ukmi-vplayer:-webkit-full-screen .ukmi-vp-media{height:100%;border-radius:0;background:transparent;display:flex;align-items:center;justify-content:center;}',
                '.ukmi-vplayer video{display:block;width:100%;max-height:420px;border-radius:inherit;cursor:pointer;}',
                '.ukmi-vplayer:fullscreen video,.ukmi-vplayer:-webkit-full-screen video{width:100%;height:100%;max-height:100%;object-fit:contain;border-radius:0;}',
                '.ukmi-vplayer video::-webkit-media-controls,.ukmi-vplayer video::-webkit-media-controls-enclosure,.ukmi-vplayer video::-webkit-media-controls-panel{display:none!important;-webkit-appearance:none!important;opacity:0!important;pointer-events:none!important;}',
                '.ukmi-vp-edge{position:absolute;inset:0;width:100%;height:100%;pointer-events:none;z-index:4;overflow:visible;}',
                '.ukmi-vp-edge path{fill:none;stroke-linecap:round;stroke-linejoin:round;}',
                '.ukmi-vp-track{stroke:rgba(255,255,255,0.28);stroke-width:4;}',
                '[data-theme="light"] .ukmi-vp-track{stroke:rgba(15,23,42,0.24);}',
                '.ukmi-vp-buffer{stroke:rgba(255,255,255,0.45);stroke-width:4;stroke-dasharray:1000;stroke-dashoffset:1000;}',
                '[data-theme="light"] .ukmi-vp-buffer{stroke:rgba(15,23,42,0.34);}',
                '.ukmi-vp-progress{stroke:#10b981;stroke-width:4;stroke-dasharray:1000;stroke-dashoffset:1000;}',
                '[data-theme="light"] .ukmi-vp-progress{stroke:#1e824c;}',
                '.ukmi-vp-hit-top{position:absolute;top:0;left:0;right:0;height:12px;z-index:6;cursor:pointer;touch-action:none;}',
                '.ukmi-vp-hit-right{position:absolute;top:0;right:0;bottom:0;width:12px;z-index:6;cursor:pointer;touch-action:none;}',
                '.ukmi-vp-center{position:absolute;left:50%;top:50%;transform:translate(-50%,-50%) scale(0.96);width:54px;height:54px;border-radius:999px;border:1px solid rgba(255,255,255,0.32);background:rgba(15,23,42,0.52);color:#fff;display:flex;align-items:center;justify-content:center;pointer-events:none;z-index:3;opacity:1;transition:opacity .2s ease,transform .2s ease;backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px);}',
                '.ukmi-vp-center svg{width:22px;height:22px;display:block;}',
                '.ukmi-vplayer.is-playing .ukmi-vp-center{opacity:0;transform:translate(-50%,-50%) scale(0.88);}',
                '.ukmi-vplayer.is-playing.is-flash .ukmi-vp-center{opacity:0.9;transform:translate(-50%,-50%) scale(1);}',
                '.ukmi-vp-outer-bottom{display:flex;align-items:center;justify-content:space-between;width:100%;margin-top:5px;padding:0 7px 0 2px;box-sizing:border-box;background:transparent;border:0;}',
                '.ukmi-vplayer:fullscreen .ukmi-vp-outer-bottom,.ukmi-vplayer:-webkit-full-screen .ukmi-vp-outer-bottom{position:fixed;left:8px;right:8px;bottom:5px;width:auto;margin-top:0;padding:0 4px 0 2px;z-index:7;}',
                '.ukmi-vp-time{text-align:left;font-size:11.5px;font-weight:700;font-variant-numeric:tabular-nums;line-height:1.2;color:#e2e8f0;letter-spacing:0.01em;opacity:1;}',
                '[data-theme="light"] .ukmi-vp-time{color:#1b2420;}',
                '.ukmi-vplayer:fullscreen .ukmi-vp-time,.ukmi-vplayer:-webkit-full-screen .ukmi-vp-time{color:#f8fafc;}',
                '.ukmi-vp-corner-actions{display:flex;align-items:center;gap:6px;background:transparent;padding:0;margin:0;border:0;}',
                '.ukmi-vp-icon-btn{width:24px;height:24px;border-radius:999px;border:0;padding:0;background:rgba(148,163,184,0.16);color:#e2e8f0;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;opacity:0.9;transition:opacity .16s ease,transform .16s ease,background .16s ease;}',
                '.ukmi-vp-icon-btn:hover,.ukmi-vp-icon-btn:focus-visible{opacity:1;transform:scale(1.08);background:rgba(148,163,184,0.3);outline:none;}',
                '[data-theme="light"] .ukmi-vp-icon-btn{background:rgba(34,40,37,0.1);color:#14201a;}',
                '[data-theme="light"] .ukmi-vp-icon-btn:hover,[data-theme="light"] .ukmi-vp-icon-btn:focus-visible{background:rgba(34,40,37,0.18);}',
                '.ukmi-vplayer:fullscreen .ukmi-vp-icon-btn,.ukmi-vplayer:-webkit-full-screen .ukmi-vp-icon-btn{background:rgba(148,163,184,0.22);color:#f8fafc;}',
                '@media (min-width:769px){.ukmi-vp-corner-actions{gap:0;border-radius:999px;overflow:hidden;border:1px solid rgba(148,163,184,0.25);background:transparent;}.ukmi-vp-corner-actions .ukmi-vp-icon-btn{border-radius:0;}.ukmi-vp-corner-actions .ukmi-vp-icon-btn:hover,.ukmi-vp-corner-actions .ukmi-vp-icon-btn:focus-visible{transform:none;}[data-theme="light"] .ukmi-vp-corner-actions{border-color:rgba(34,40,37,0.16);background:transparent;}}',
                '.ukmi-vp-icon-btn svg{width:13px;height:13px;display:block;}'
            ].join('\n');
            document.head.appendChild(st);
        }

        function fmtTime(sec) {
            if (!isFinite(sec) || sec < 0) return '0:00';
            var s = Math.floor(sec);
            var h = Math.floor(s / 3600);
            var m = Math.floor((s % 3600) / 60);
            var r = s % 60;
            var rs = r < 10 ? '0' + r : String(r);
            if (h > 0) {
                var ms = m < 10 ? '0' + m : String(m);
                return h + ':' + ms + ':' + rs;
            }
            return m + ':' + rs;
        }

        function upgradeVideo(video) {
            if (!video || video.dataset.ukmiVplayer === '1') return;
            if (!video.hasAttribute('controls') && !video.controls) return;
            if (!video.parentNode || !video.isConnected) return;
            video.dataset.ukmiVplayer = '1';
            video.controls = false;
            video.removeAttribute('controls');
            video.playsInline = true;

            var wrap = document.createElement('div');
            wrap.className = 'ukmi-vplayer';
            wrap.tabIndex = 0;

            var radiusMatch = parseFloat(video.style.borderRadius || '') || 10;

            var stage = document.createElement('div');
            stage.className = 'ukmi-vp-stage';
            var mediaBox = document.createElement('div');
            mediaBox.className = 'ukmi-vp-media';
            mediaBox.style.borderRadius = radiusMatch + 'px';

            video.parentNode.insertBefore(wrap, video);
            wrap.appendChild(stage);
            stage.appendChild(mediaBox);
            mediaBox.appendChild(video);
            video.style.background = 'transparent';

            var svgNS = 'http://www.w3.org/2000/svg';
            var svg = document.createElementNS(svgNS, 'svg');
            svg.setAttribute('class', 'ukmi-vp-edge');
            svg.setAttribute('aria-hidden', 'true');
            var track = document.createElementNS(svgNS, 'path');
            track.setAttribute('class', 'ukmi-vp-track');
            track.setAttribute('pathLength', '1000');
            var buffer = document.createElementNS(svgNS, 'path');
            buffer.setAttribute('class', 'ukmi-vp-buffer');
            buffer.setAttribute('pathLength', '1000');
            var progress = document.createElementNS(svgNS, 'path');
            progress.setAttribute('class', 'ukmi-vp-progress');
            progress.setAttribute('pathLength', '1000');
            svg.appendChild(track);
            svg.appendChild(buffer);
            svg.appendChild(progress);
            stage.appendChild(svg);

            var hitTop = document.createElement('div');
            hitTop.className = 'ukmi-vp-hit-top';
            hitTop.title = 'Geser untuk memindahkan waktu';
            var hitRight = document.createElement('div');
            hitRight.className = 'ukmi-vp-hit-right';
            hitRight.title = 'Geser untuk memindahkan waktu';
            stage.appendChild(hitTop);
            stage.appendChild(hitRight);

            var center = document.createElement('div');
            center.className = 'ukmi-vp-center';
            center.setAttribute('aria-hidden', 'true');
            var iconPlay = '<svg viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"/></svg>';
            var iconPause = '<svg viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>';
            center.innerHTML = iconPlay;
            mediaBox.appendChild(center);

            var outerBottom = document.createElement('div');
            outerBottom.className = 'ukmi-vp-outer-bottom';

            var timeEl = document.createElement('div');
            timeEl.className = 'ukmi-vp-time';
            timeEl.textContent = '0:00 / 0:00';
            outerBottom.appendChild(timeEl);

            var actions = document.createElement('div');
            actions.className = 'ukmi-vp-corner-actions';
            var muteBtn = document.createElement('button');
            muteBtn.type = 'button';
            muteBtn.className = 'ukmi-vp-icon-btn';
            var fsBtn = document.createElement('button');
            fsBtn.type = 'button';
            fsBtn.className = 'ukmi-vp-icon-btn';
            fsBtn.setAttribute('aria-label', 'Layar penuh');
            fsBtn.title = 'Layar penuh';
            fsBtn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3H5a2 2 0 0 0-2 2v3"/><path d="M21 8V5a2 2 0 0 0-2-2h-3"/><path d="M3 16v3a2 2 0 0 0 2 2h3"/><path d="M16 21h3a2 2 0 0 0 2-2v-3"/></svg>';
            actions.appendChild(muteBtn);
            actions.appendChild(fsBtn);
            outerBottom.appendChild(actions);
            wrap.appendChild(outerBottom);

            function syncMuteIcon() {
                var muted = video.muted || video.volume === 0;
                muteBtn.setAttribute('aria-label', muted ? 'Nyalakan suara' : 'Bisukan suara');
                muteBtn.title = muted ? 'Nyalakan suara' : 'Bisukan suara';
                muteBtn.innerHTML = muted
                    ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/></svg>'
                    : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/></svg>';
            }
            syncMuteIcon();

            function updatePath() {
                var w = stage.clientWidth;
                var h = stage.clientHeight;
                if (!w || !h) return;
                svg.setAttribute('viewBox', '0 0 ' + w + ' ' + h);
                var strokeInset = 2;
                var isFs = (document.fullscreenElement === wrap || document.webkitFullscreenElement === wrap);
                var r = isFs ? 0 : Math.min(radiusMatch + 5, w * 0.25, h * 0.25);
                var y0 = strokeInset;
                var x1 = w - strokeInset;
                var y1 = h - strokeInset;
                var d = r > 0
                    ? 'M ' + strokeInset + ' ' + y0 + ' L ' + (x1 - r) + ' ' + y0 + ' A ' + r + ' ' + r + ' 0 0 1 ' + x1 + ' ' + (y0 + r) + ' L ' + x1 + ' ' + y1
                    : 'M ' + strokeInset + ' ' + y0 + ' L ' + x1 + ' ' + y0 + ' L ' + x1 + ' ' + y1;
                track.setAttribute('d', d);
                buffer.setAttribute('d', d);
                progress.setAttribute('d', d);
            }

            var rafId = 0;
            function renderProgress() {
                var dur = video.duration;
                var cur = video.currentTime || 0;
                var ratio = (isFinite(dur) && dur > 0) ? Math.max(0, Math.min(1, cur / dur)) : 0;
                progress.style.strokeDashoffset = String(1000 * (1 - ratio));
                if (isFinite(dur) && dur > 0 && video.buffered && video.buffered.length > 0) {
                    var bufEnd = video.buffered.end(video.buffered.length - 1);
                    var bRatio = Math.max(0, Math.min(1, bufEnd / dur));
                    buffer.style.strokeDashoffset = String(1000 * (1 - bRatio));
                }
                timeEl.textContent = fmtTime(cur) + ' / ' + fmtTime(dur);
            }

            function tick() {
                if (!wrap.isConnected) {
                    rafId = 0;
                    return;
                }
                renderProgress();
                if (!video.paused && !video.ended) {
                    rafId = window.requestAnimationFrame(tick);
                } else {
                    rafId = 0;
                }
            }

            function ensureTick() {
                if (!rafId && !video.paused && !video.ended) {
                    rafId = window.requestAnimationFrame(tick);
                }
            }

            var flashTimer = null;
            function flashCenter() {
                wrap.classList.add('is-flash');
                if (flashTimer) clearTimeout(flashTimer);
                flashTimer = setTimeout(function () {
                    wrap.classList.remove('is-flash');
                }, 420);
            }

            function togglePlay() {
                if (video.paused || video.ended) {
                    var p = video.play();
                    if (p && typeof p.catch === 'function') p.catch(function () {});
                } else {
                    video.pause();
                }
                flashCenter();
            }

            function toggleFullscreen() {
                if (document.fullscreenElement === wrap || document.webkitFullscreenElement === wrap) {
                    if (document.exitFullscreen) document.exitFullscreen().catch(function () {});
                    else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
                } else {
                    if (wrap.requestFullscreen) wrap.requestFullscreen().catch(function () {});
                    else if (wrap.webkitRequestFullscreen) wrap.webkitRequestFullscreen();
                    else if (video.webkitEnterFullscreen) video.webkitEnterFullscreen();
                }
            }

            video.addEventListener('click', togglePlay);
            video.addEventListener('dblclick', function (e) {
                e.preventDefault();
                toggleFullscreen();
            });
            video.addEventListener('play', function () {
                wrap.classList.add('is-playing');
                center.innerHTML = iconPause;
                ensureTick();
            });
            video.addEventListener('pause', function () {
                wrap.classList.remove('is-playing');
                center.innerHTML = iconPlay;
                renderProgress();
            });
            video.addEventListener('ended', function () {
                wrap.classList.remove('is-playing');
                center.innerHTML = iconPlay;
                renderProgress();
            });
            video.addEventListener('loadedmetadata', function () {
                updatePath();
                renderProgress();
            });
            video.addEventListener('durationchange', renderProgress);
            video.addEventListener('timeupdate', renderProgress);
            video.addEventListener('progress', renderProgress);
            video.addEventListener('volumechange', syncMuteIcon);

            muteBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                video.muted = !video.muted;
                syncMuteIcon();
            });
            fsBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                toggleFullscreen();
            });

            wrap.addEventListener('keydown', function (e) {
                if (e.code === 'Space' || e.key === 'k' || e.key === 'K') {
                    e.preventDefault();
                    togglePlay();
                } else if (e.key === 'ArrowRight' && isFinite(video.duration)) {
                    e.preventDefault();
                    video.currentTime = Math.min(video.duration, (video.currentTime || 0) + 5);
                } else if (e.key === 'ArrowLeft' && isFinite(video.duration)) {
                    e.preventDefault();
                    video.currentTime = Math.max(0, (video.currentTime || 0) - 5);
                } else if (e.key === 'm' || e.key === 'M') {
                    video.muted = !video.muted;
                } else if (e.key === 'f' || e.key === 'F') {
                    toggleFullscreen();
                }
            });

            function seekFromEvent(ev) {
                var dur = video.duration;
                if (!isFinite(dur) || dur <= 0) return;
                var rect = stage.getBoundingClientRect();
                var w = rect.width;
                var h = rect.height;
                var total = w + h;
                if (total <= 0) return;
                var lx = Math.max(0, Math.min(w, ev.clientX - rect.left));
                var ly = Math.max(0, Math.min(h, ev.clientY - rect.top));
                var dTop = ly;
                var dRight = w - lx;
                var dist = (dTop <= dRight) ? lx : (w + ly);
                var ratio = Math.max(0, Math.min(1, dist / total));
                video.currentTime = ratio * dur;
                renderProgress();
            }

            function bindScrub(zone) {
                var dragging = false;
                zone.addEventListener('pointerdown', function (ev) {
                    ev.stopPropagation();
                    dragging = true;
                    try { zone.setPointerCapture(ev.pointerId); } catch (e) {}
                    seekFromEvent(ev);
                });
                zone.addEventListener('pointermove', function (ev) {
                    if (!dragging) return;
                    seekFromEvent(ev);
                });
                zone.addEventListener('pointerup', function (ev) {
                    if (!dragging) return;
                    dragging = false;
                    try { zone.releasePointerCapture(ev.pointerId); } catch (e) {}
                });
                zone.addEventListener('pointercancel', function () {
                    dragging = false;
                });
            }
            bindScrub(hitTop);
            bindScrub(hitRight);

            var ro = (typeof ResizeObserver === 'function') ? new ResizeObserver(function () {
                if (!wrap.isConnected) {
                    ro.disconnect();
                    return;
                }
                updatePath();
            }) : null;
            if (ro) ro.observe(stage);
            document.addEventListener('fullscreenchange', updatePath);
            document.addEventListener('webkitfullscreenchange', updatePath);

            updatePath();
            renderProgress();
        }

        function scanVideos(root) {
            if (!root || !root.querySelectorAll) return;
            var list = root.querySelectorAll('video');
            for (var i = 0; i < list.length; i++) {
                upgradeVideo(list[i]);
            }
        }

        scanVideos(document);
        if (typeof MutationObserver === 'function' && document.body) {
            new MutationObserver(function (mutations) {
                for (var i = 0; i < mutations.length; i++) {
                    var added = mutations[i].addedNodes;
                    for (var j = 0; j < added.length; j++) {
                        var n = added[j];
                        if (!n || n.nodeType !== 1) continue;
                        if (n.tagName === 'VIDEO') upgradeVideo(n);
                        else scanVideos(n);
                    }
                }
            }).observe(document.body, { childList: true, subtree: true });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
