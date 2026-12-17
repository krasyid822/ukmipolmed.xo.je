<script>
(function () {
  function cellVal(cell) {
    var v = cell.value;
    if (v != null && typeof v === 'object') {
      if (v.result != null) return String(v.result);
      if (typeof v.formula === 'string') return '=' + v.formula;
      if (v.richText) return v.richText.map(function (t) { return t.text; }).join('');
      if (v instanceof Date) return v.toISOString().slice(0, 10);
      if (v.text != null) return String(v.text);
    }
    return v == null ? '' : String(v);
  }
  function ab2b64(buf) {
    var bytes = new Uint8Array(buf), bin = '';
    for (var i = 0; i < bytes.length; i++) bin += String.fromCharCode(bytes[i]);
    return btoa(bin);
  }
  function setupForm(form) {
    if (!form || form.__excelBound) return;
    form.__excelBound = true;
    var inp = form.querySelector('.a_xlsx') || form.querySelector('.pa_xlsx');
    var keyHid = form.querySelector('.a_key_cells') || form.querySelector('.pa_key_cells');
    var cleanHid = form.querySelector('.a_clean_xlsx') || form.querySelector('.pa_clean_xlsx');
    var prev = form.querySelector('.a_task_preview') || form.querySelector('.pa_task_preview');
    if (!inp) return;
    inp.addEventListener('change', async function (e) {
      var f = e.target.files && e.target.files[0];
      if (!f) return;
      if (typeof ExcelJS === 'undefined') { if (window.uiAlert) uiAlert('Library ExcelJS belum termuat. Muat ulang halaman.'); return; }
      try {
        var wb = new ExcelJS.Workbook();
        await wb.xlsx.load(await f.arrayBuffer());
        var keys = [];
        wb.eachSheet(function (ws) {
          ws.eachRow({ includeEmpty: false }, function (row) {
            row.eachCell({ includeEmpty: false }, function (cell) {
              var isBlack = false;
              var fl = cell.fill;
              if (fl && fl.type === 'pattern' && fl.fgColor) {
                var argb = (fl.fgColor.argb || '').toUpperCase();
                if (argb === 'FF000000') isBlack = true;
                else if (fl.fgColor.theme != null && Number(fl.fgColor.theme) === 1 && !fl.fgColor.rgb) isBlack = true;
              }
              if (isBlack) keys.push({ s: ws.name, addr: cell.address, key: cellVal(cell) });
            });
          });
        });
        keys.forEach(function (k) {
          var ws = wb.getWorksheet(k.s);
          if (ws) { var c = ws.getCell(k.addr); c.value = null; c.fill = { type: 'pattern', pattern: 'none' }; }
        });
        if (keyHid) keyHid.value = JSON.stringify(keys);
        var buf = await wb.xlsx.writeBuffer();
        if (cleanHid) cleanHid.value = ab2b64(buf);
        if (prev) {
          prev.innerHTML = keys.length
            ? '<div class="muted muted-text" style="font-size:12px;">Terdeteksi ' + keys.length + ' sel kunci (hitam): ' + keys.map(function (k) { return k.addr; }).join(', ') + '</div>'
            : '<div class="muted muted-text" style="font-size:12px;">Tidak ada sel berwarna HITAM. Beri fill hitam pada sel kunci, lalu pilih file lagi.</div>';
        }
        if (!keys.length && window.uiAlert) uiAlert('Tidak ada sel berwarna HITAM (kunci). Beri fill hitam pada sel jawaban.');
      } catch (err) { if (window.uiAlert) uiAlert('Gagal membaca Excel: ' + err); }
    });
  }
  window.ukmiSetupExcelKeyForm = setupForm;
  <?php if (empty($blogEditorExtrasOnly)): ?>
  document.querySelectorAll('.assess-form').forEach(setupForm);
  var paInput = document.querySelector('.pa_xlsx');
  if (paInput) { var pf = paInput.closest('form'); if (pf) setupForm(pf); }
  <?php endif; ?>
})();
</script>
<script>
window.ukmiInitBlogEditorExtras = function (cfg) {
  cfg = cfg || {};
  var bodyTA = document.getElementById(cfg.bodyId || 'body');
  var bodyInfo = document.getElementById(cfg.bodyInfoId || 'body_info');
  var bf = document.getElementById(cfg.mdFileId || 'body_md_file');
  var pvBtn = document.getElementById(cfg.previewBtnId || 'md_preview_btn');
  var pv = document.getElementById(cfg.previewId || 'md_preview');
  var embedSel = cfg.embedSelector || 'textarea[name="embeds[]"]';
  var gdriveIdSel = cfg.gdriveIdSelector || 'input[name="gdrive_id[]"]';
  var gdriveViewSel = cfg.gdriveViewSelector || 'select[name="gdrive_view[]"]';

  if (cfg.paXlsxSelector && window.ukmiSetupExcelKeyForm) {
    var paEl = document.querySelector(cfg.paXlsxSelector);
    if (paEl) {
      var pf = paEl.closest('form');
      if (pf) window.ukmiSetupExcelKeyForm(pf);
    }
  }

  function setBody(v) {
    if (bodyTA) {
      bodyTA.value = v;
      bodyTA.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (bodyInfo) bodyInfo.textContent = v ? ('Konten: ' + v.length + ' karakter (Markdown)') : '';
  }
  function validMd(t) { if (!t || !t.trim()) return false; if (/^data:/i.test(t.trim())) return false; if (/<script/i.test(t)) return false; return true; }

  if (bf && !bf.__bound) {
    bf.__bound = true;
    bf.addEventListener('change', function (e) {
      var f = e.target.files && e.target.files[0]; if (!f) return;
      var name = (f.name || '').toLowerCase();
      if (/\.docx$/.test(name)) {
        if (typeof mammoth === 'undefined' || typeof TurndownService === 'undefined') { if (window.uiAlert) uiAlert('Library konversi docx belum termuat.'); e.target.value = ''; return; }
        var fr = new FileReader();
        fr.onload = function () {
          mammoth.convertToHtml({ arrayBuffer: fr.result }).then(function (res) {
            var html = res.value || '';
            try {
              var doc = new DOMParser().parseFromString(html, 'text/html');
              doc.querySelectorAll('table').forEach(function (tbl) {
                tbl.querySelectorAll('td,th').forEach(function (cell) {
                  var h = cell.innerHTML;
                  h = h.replace(/<br\s*\/?>/gi, ' ').replace(/<\/(p|div|li|h[1-6])>/gi, ' ').replace(/<(p|div|li|h[1-6])[^>]*>/gi, ' ').replace(/[ \t\f\v]+/g, ' ').replace(/\s*\n\s*/g, ' ').trim();
                  cell.innerHTML = h;
                });
                var allRows = Array.prototype.slice.call(tbl.querySelectorAll('tr')).filter(function (r) { return r.querySelectorAll('td,th').length > 0; });
                if (!allRows.length) return;
                var thead = doc.createElement('thead');
                var htr = doc.createElement('tr');
                allRows[0].querySelectorAll('td,th').forEach(function (c) { var th = doc.createElement('th'); th.innerHTML = c.innerHTML; htr.appendChild(th); });
                thead.appendChild(htr);
                var tbody = doc.createElement('tbody');
                allRows.slice(1).forEach(function (r) { tbody.appendChild(r); });
                tbl.replaceChildren(); tbl.appendChild(thead); tbl.appendChild(tbody);
              });
              html = doc.body.innerHTML;
            } catch (err) {}
            var td = new TurndownService({ headingStyle: 'atx', codeBlockStyle: 'fenced', bulletListMarker: '-' });
            if (typeof turndownPluginGfm !== 'undefined' && turndownPluginGfm && turndownPluginGfm.gfm) { td.use(turndownPluginGfm.gfm); }
            var md = td.turndown(html).replace(/<\/?(table|thead|tbody|tr|td|th)\b[^>]*>/gi, '').replace(/\n{3,}/g, '\n\n').trim();
            if (validMd(md)) setBody(md); else if (window.uiAlert) uiAlert('Hasil konversi .docx tidak valid.');
          }).catch(function (err) { if (window.uiAlert) uiAlert('Gagal mengonversi .docx: ' + err); });
        };
        fr.readAsArrayBuffer(f);
      } else {
        var rd = new FileReader();
        rd.onload = function () { var t = String(rd.result); if (validMd(t)) setBody(t); else if (window.uiAlert) uiAlert('Berkas bukan Markdown yang valid.'); };
        rd.readAsText(f);
      }
      e.target.value = '';
    });
  }

  function escHtml(s) {
    return String(s || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }
  function detectProvider(url) {
    if (!url) return 'Embed';
    try {
      var u = new URL(url, location.origin);
      var h = (u.hostname || '').toLowerCase().replace(/^www\./, '');
      if (h === 'youtube.com' || h === 'youtu.be' || h === 'youtube-nocookie.com' || h.endsWith('.youtube.com')) return 'YouTube';
      if (h === 'instagram.com' || h.endsWith('.instagram.com')) return 'Instagram';
      if (h === 'drive.google.com') return 'Google Drive';
      if (h === 'docs.google.com') return 'Google Docs';
      if (h === 'google.com' || h.endsWith('.google.com')) return u.pathname.indexOf('/maps') !== -1 ? 'Google Maps' : 'Google';
      if (h === 'canva.com' || h.endsWith('.canva.com')) return 'Canva';
      if (h === 'open.spotify.com' || h === 'spotify.com') return 'Spotify';
      if (h === 'tiktok.com' || h.endsWith('.tiktok.com')) return 'TikTok';
      return h || 'Embed';
    } catch (e) { return 'Embed'; }
  }
  function extractEmbedMeta(html) {
    var doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
    var iframe = doc.querySelector('iframe');
    var bq = doc.querySelector('blockquote');
    var link = doc.querySelector('a[href]');
    var url = (iframe && iframe.getAttribute('src')) || (bq && (bq.getAttribute('data-instgrm-permalink') || bq.getAttribute('cite'))) || (link && link.getAttribute('href')) || '';
    var title = (iframe && (iframe.getAttribute('title') || iframe.getAttribute('aria-label'))) || '';
    if (!title && doc.body) {
      var txt = (doc.body.textContent || '').replace(/\s+/g, ' ').trim();
      if (txt) title = txt.length > 80 ? txt.slice(0, 80).trim() + '...' : txt;
    }
    var provider = detectProvider(url);
    if (!title) title = provider === 'Embed' ? 'Konten Tersemat' : ('Konten ' + provider);
    return { provider: provider, title: title, url: url };
  }
  function buildEmbedPreviewHtml(meta, innerHtml) {
    var urlHtml = meta.url ? '<span class="embed-preview-url">' + escHtml(meta.url) + '</span>' : '';
    return '<div class="embed-preview-card">' +
      '<div class="embed-preview-meta">' +
        '<span class="embed-preview-badge">' + escHtml(meta.provider) + '</span>' +
        '<strong class="embed-preview-title">' + escHtml(meta.title) + '</strong>' +
        urlHtml +
      '</div>' +
      '<div class="embed-preview-body">' + innerHtml + '</div>' +
    '</div>';
  }
  function renderPreview() {
    if (!pv) return;
    var txt = bodyTA ? bodyTA.value : '';
    var html = (typeof marked !== 'undefined') ? marked.parse(txt) : escHtml(txt).replace(/\n/g, '<br>');
    html = html.replace(/\[\[GDRIVE\]\]/g, '[[GDRIVE0]]');
    var embEls = document.querySelectorAll(embedSel);
    var placedE = {};
    for (var i = 0; i < embEls.length; i++) {
      var raw = (embEls[i].value || '').trim();
      if (!raw) continue;
      var card = buildEmbedPreviewHtml(extractEmbedMeta(raw), raw);
      var tok = '[[EMBED' + i + ']]';
      if (html.indexOf(tok) !== -1) { html = html.split(tok).join(card); placedE[i] = true; }
    }
    var gdIds = document.querySelectorAll(gdriveIdSel);
    var gdViews = document.querySelectorAll(gdriveViewSel);
    var placedG = {};
    for (var j = 0; j < gdIds.length; j++) {
      var fid = (gdIds[j].value || '').replace(/[^A-Za-z0-9_-]/g, '');
      if (!fid) continue;
      var view = (gdViews[j] && gdViews[j].value === 'list') ? 'list' : 'grid';
      var gdUrl = 'https://drive.google.com/drive/folders/' + encodeURIComponent(fid);
      var gdSrc = 'https://drive.google.com/embeddedfolderview?id=' + encodeURIComponent(fid) + '#' + view;
      var gdCard = buildEmbedPreviewHtml(
        { provider: 'Google Drive', title: view === 'list' ? 'Daftar Berkas Folder' : 'Galeri Folder', url: gdUrl },
        '<iframe src="' + escHtml(gdSrc) + '" style="width:100%;height:360px;border:0" loading="lazy"></iframe>'
      );
      var gtok = '[[GDRIVE' + j + ']]';
      if (html.indexOf(gtok) !== -1) { html = html.split(gtok).join(gdCard); placedG[j] = true; }
    }
    for (var i2 = 0; i2 < embEls.length; i2++) {
      if (placedE[i2]) continue;
      var raw2 = (embEls[i2].value || '').trim();
      if (raw2) html += buildEmbedPreviewHtml(extractEmbedMeta(raw2), raw2);
    }
    for (var j2 = 0; j2 < gdIds.length; j2++) {
      if (placedG[j2]) continue;
      var fid2 = (gdIds[j2].value || '').replace(/[^A-Za-z0-9_-]/g, '');
      if (!fid2) continue;
      var view2 = (gdViews[j2] && gdViews[j2].value === 'list') ? 'list' : 'grid';
      var gdUrl2 = 'https://drive.google.com/drive/folders/' + encodeURIComponent(fid2);
      var gdSrc2 = 'https://drive.google.com/embeddedfolderview?id=' + encodeURIComponent(fid2) + '#' + view2;
      html += buildEmbedPreviewHtml(
        { provider: 'Google Drive', title: view2 === 'list' ? 'Daftar Berkas Folder' : 'Galeri Folder', url: gdUrl2 },
        '<iframe src="' + escHtml(gdSrc2) + '" style="width:100%;height:360px;border:0" loading="lazy"></iframe>'
      );
    }
    pv.innerHTML = html.replace(/\[\[(?:EMBED|GDRIVE)\d*\]\]/gi, '');
  }
  if (pvBtn && pv && bodyTA && !pvBtn.__bound) {
    pvBtn.__bound = true;
    pvBtn.addEventListener('click', function () {
      if (pv.style.display === 'block') { pv.style.display = 'none'; pvBtn.textContent = 'Preview'; }
      else { renderPreview(); pv.style.display = 'block'; pvBtn.textContent = 'Sembunyikan'; }
    });
    bodyTA.addEventListener('input', function () { if (pv.style.display === 'block') renderPreview(); });
  }
};
</script>
<?php if (empty($blogEditorExtrasOnly)): ?>
<script>
(function () {
  window.ukmiInitBlogEditorExtras();
  var pv = document.getElementById('md_preview');
  var bodyTA = document.getElementById('body');
  var pvBtn = document.getElementById('md_preview_btn');
  var bp = document.getElementById('body_paste');
  if (bp) bp.addEventListener('paste', function (e) {
    var cd = e.clipboardData || window.clipboardData; var t = cd ? cd.getData('text') : '';
    if (!t) return; e.preventDefault();
    if (t.trim() && !/^data:/i.test(t.trim()) && !/<script/i.test(t)) {
      bp.value = '';
      if (bodyTA) bodyTA.value = t;
    } else uiAlert('Clipboard tidak sesuai format Markdown.');
  });

  var imgHid = document.getElementById('image');
  var coverInfo = document.getElementById('cover_info');
  function setImg(v) { if (imgHid) imgHid.value = v; if (coverInfo) coverInfo.textContent = v ? 'Sampul diset.' : ''; renderPick(); }
  function validImg(t) { t = (t || '').trim(); if (/^https?:\/\/\S+$/i.test(t)) return true; if (/^data:image\/[a-z0-9.+-]+;base64,[a-z0-9+/=]+$/i.test(t)) return true; return false; }
  var cf = document.getElementById('cover_file');
  if (cf) cf.addEventListener('change', function (e) {
    var f = e.target.files && e.target.files[0]; if (!f) return;
    if (!/^image\//.test(f.type)) { uiAlert('Berkas harus gambar.'); e.target.value = ''; return; }
    var rd = new FileReader();
    rd.onload = function () { setImg(String(rd.result)); };
    rd.readAsDataURL(f); e.target.value = '';
  });
  var cp = document.getElementById('cover_paste');
  if (cp) cp.addEventListener('paste', function (e) {
    var cd = e.clipboardData || window.clipboardData; var t = cd ? cd.getData('text') : '';
    if (!t) return; e.preventDefault(); t = t.trim();
    if (validImg(t)) { cp.value = ''; setImg(t); } else uiAlert('Clipboard harus URL https://... atau data:image/...;base64,...');
  });

  var postForm = document.getElementById('post_form');
  if (postForm) postForm.addEventListener('submit', function (e) {
    var v = ((imgHid && imgHid.value) || '').trim();
    if (!validImg(v)) {
      e.preventDefault();
      if (coverInfo) coverInfo.textContent = 'Gambar sampul wajib diunggah.';
      uiAlert('Gambar sampul wajib diunggah. Postingan tanpa gambar sampul tidak diizinkan.');
    }
  });

  var fxp = document.getElementById('focal_x');
  var fyp = document.getElementById('focal_y');
  var pickEl = document.getElementById('cover_pick');
  var pickImg = document.getElementById('cover_pick_img');
  var pickMarker = document.getElementById('cover_pick_marker');
  function posMarker() {
    if (!pickMarker) return;
    var x = parseFloat((fxp && fxp.value) || '50');
    var y = parseFloat((fyp && fyp.value) || '50');
    pickMarker.style.left = (isNaN(x) ? 50 : x) + '%';
    pickMarker.style.top = (isNaN(y) ? 50 : y) + '%';
  }
  function renderPick() {
    if (!pickEl || !pickImg) return;
    var v = ((imgHid && imgHid.value) || '').trim();
    if (v.indexOf('data:') === 0 || /^https?:\/\//i.test(v)) {
      if (pickImg.getAttribute('src') !== v) pickImg.src = v;
      pickEl.style.display = 'block';
    } else {
      pickEl.style.display = 'none';
    }
    posMarker();
  }
  if (pickEl) pickEl.addEventListener('click', function (ev) {
    var r = pickEl.getBoundingClientRect();
    if (!r.width || !r.height) return;
    var x = Math.max(0, Math.min(100, ((ev.clientX - r.left) / r.width) * 100));
    var y = Math.max(0, Math.min(100, ((ev.clientY - r.top) / r.height) * 100));
    if (fxp) fxp.value = Math.round(x);
    if (fyp) fyp.value = Math.round(y);
    posMarker();
  });
  if (pickImg) pickImg.addEventListener('load', posMarker);
  renderPick();
})();
</script>
<script>
(function () {
  function bindList(listId, addId, rowClass, removeClass, makeRow) {
    var list = document.getElementById(listId);
    var add = document.getElementById(addId);
    if (!list || !add) return;
    add.addEventListener('click', function () { list.appendChild(makeRow()); });
    list.addEventListener('click', function (e) {
      var btn = e.target.closest && e.target.closest('.' + removeClass);
      if (!btn) return;
      var item = btn.closest('.' + rowClass);
      if (item) item.remove();
    });
  }
  bindList('embed_list', 'add-embed', 'embed-item', 'remove-embed', function () {
    var d = document.createElement('div');
    d.className = 'embed-item';
    d.style.cssText = 'display:flex;gap:8px;align-items:flex-start;margin-top:6px;';
    var ta = document.createElement('textarea');
    ta.name = 'embeds[]'; ta.rows = 3; ta.style.flex = '1'; ta.placeholder = '<iframe ...></iframe>';
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'btn danger remove-embed'; b.style.margin = '0'; b.textContent = 'Hapus';
    d.appendChild(ta); d.appendChild(b);
    return d;
  });
  bindList('gdrive_list', 'add-gdrive', 'gdrive-item', 'remove-gdrive', function () {
    var d = document.createElement('div');
    d.className = 'gdrive-item';
    d.style.cssText = 'display:flex;gap:8px;align-items:center;margin-top:6px;';
    var inp = document.createElement('input');
    inp.type = 'text'; inp.name = 'gdrive_id[]'; inp.placeholder = 'Folder ID'; inp.style.flex = '1';
    var sel = document.createElement('select');
    sel.name = 'gdrive_view[]';
    sel.style.cssText = 'width:110px;padding:9px 11px;border-radius:9px;border:1px solid var(--stroke);background:rgba(15,23,42,.5);color:var(--text);';
    var o1 = document.createElement('option'); o1.value = 'grid'; o1.textContent = 'Grid';
    var o2 = document.createElement('option'); o2.value = 'list'; o2.textContent = 'List';
    sel.appendChild(o1); sel.appendChild(o2);
    var b = document.createElement('button');
    b.type = 'button'; b.className = 'btn danger remove-gdrive'; b.style.margin = '0'; b.textContent = 'Hapus';
    d.appendChild(inp); d.appendChild(sel); d.appendChild(b);
    return d;
  });
})();
</script>
<script>
(function () {
  var search = document.getElementById('my_posts_search');
  var info = document.getElementById('my_posts_search_info');
  var items = Array.prototype.slice.call(document.querySelectorAll('.my-post-item'));
  if (!search || !items.length) return;
  function apply() {
    var q = (search.value || '').toLowerCase().trim();
    var shown = 0;
    items.forEach(function (el) {
      var hay = el.getAttribute('data-search') || '';
      var ok = !q || hay.indexOf(q) >= 0;
      el.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    if (info) info.textContent = q ? ('Menampilkan ' + shown + ' dari ' + items.length + ' tulisan.') : '';
  }
  search.addEventListener('input', apply);
  apply();
})();
</script>
<?php endif; ?>
