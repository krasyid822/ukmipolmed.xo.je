(function () {
  'use strict';

  var init = window.__LPJ_INITIAL__ || {};
  var draft = init.draft || {};
  var revisions = init.revisions || [];
  var myGender = String(init.gender || 'semua').toLowerCase();
  var clientId = 'c_' + Math.random().toString(36).slice(2, 10) + '_' + Date.now().toString(36);
  var currentTab = 'kop';
  var activeField = '';
  var cursorX = null;
  var cursorY = null;
  var patchTimers = {};
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

  var IKHWAN_ONLY = [
    'bab1.keanggotaan_awal.kepala_divisi',
    'bab1.keanggotaan_awal.anggota_ikhwan',
    'bab1.keanggotaan_akhir.kepala_divisi',
    'bab1.keanggotaan_akhir.anggota_ikhwan'
  ];
  var AKHWAT_ONLY = [
    'bab1.keanggotaan_awal.sekretaris_divisi',
    'bab1.keanggotaan_awal.anggota_akhwat',
    'bab1.keanggotaan_akhir.sekretaris_divisi',
    'bab1.keanggotaan_akhir.anggota_akhwat'
  ];
  function requiredGender(path) {
    if (IKHWAN_ONLY.indexOf(path) !== -1 || /^bab2\.progja_utama\.\d+\.pj_ikhwan$/.test(path)) return 'ikhwan';
    if (AKHWAT_ONLY.indexOf(path) !== -1 || /^bab2\.progja_utama\.\d+\.pj_akhwat$/.test(path)) return 'akhwat';
    return null;
  }
  function canEditPath(path) {
    if (myGender === 'semua') return true;
    var req = requiredGender(path);
    return !req || req === myGender;
  }
  function lockAttrs(path) {
    return canEditPath(path) ? '' : ' readonly disabled';
  }
  function lockLabel(path) {
    var req = requiredGender(path);
    if (!req || canEditPath(path)) return '';
    return '<span class="lpj-lock-badge">Hanya ' + (req === 'ikhwan' ? 'Ikhwan' : 'Akhwat') + '</span>';
  }

  function alertModal(title, msg) {
    if (window.UkmiModal && typeof window.UkmiModal.alert === 'function') {
      return window.UkmiModal.alert(msg, title);
    }
    return Promise.resolve();
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function fmtRp(n) {
    return 'Rp ' + Number(n || 0).toLocaleString('id-ID');
  }

  function fmtPct(v) {
    return v == null ? '-' : Number(v).toFixed(2).replace('.', ',') + '%';
  }

  function linesToArr(txt) {
    return String(txt || '').split('\n').map(function (s) { return s.trim(); }).filter(Boolean);
  }

  function arrToLines(arr) {
    return Array.isArray(arr) ? arr.join('\n') : '';
  }

  function setPath(obj, path, val) {
    var parts = path.split('.');
    var cur = obj;
    for (var i = 0; i < parts.length - 1; i++) {
      if (!cur[parts[i]] || typeof cur[parts[i]] !== 'object') cur[parts[i]] = {};
      cur = cur[parts[i]];
    }
    cur[parts[parts.length - 1]] = val;
  }

  function updateSyncBadge() {
    var el = document.getElementById('lpjSyncBadge');
    if (!el) return;
    var st = (draft.meta && draft.meta.sync_status) || 'cache_only';
    var rev = (draft.meta && draft.meta.revision) || 0;
    el.textContent = (st === 'synced' ? 'Tersinkron Telegram' : 'Cache Server') + ' • Rev #' + rev;
  }

  function renderKop() {
    var k = draft.kop || {};
    document.getElementById('tab-kop').innerHTML =
      '<div class="lpj-card"><h2>Kop Surat & Halaman Sampul</h2><div class="lpj-grid">' +
      field('Organisasi', 'kop.organisasi', k.organisasi) +
      field('Institusi', 'kop.institusi', k.institusi) +
      field('Email', 'kop.email', k.email) +
      field('Website (konsisten)', 'kop.web', k.web) +
      field('Periode', 'kop.periode', k.periode) +
      '</div>' +
      field('Alamat Sekretariat', 'kop.alamat', k.alamat) +
      '<div class="lpj-grid">' +
      field('Judul Sampul', 'kop.judul_sampul', k.judul_sampul) +
      field('Subjudul Sampul', 'kop.subjudul_sampul', k.subjudul_sampul) +
      '</div></div>';
  }

  function field(label, path, val, type) {
    type = type || 'text';
    var lockedCls = canEditPath(path) ? '' : ' lpj-field-locked';
    return '<label class="lpj-field' + lockedCls + '"><span>' + esc(label) + lockLabel(path) + '</span>' +
      '<input type="' + type + '" data-path="' + esc(path) + '" value="' + esc(val) + '"' + lockAttrs(path) + '></label>';
  }

  function textarea(label, path, val, isLines) {
    var text = isLines ? arrToLines(val) : (val || '');
    var lockedCls = canEditPath(path) ? '' : ' lpj-field-locked';
    return '<label class="lpj-field' + lockedCls + '"><span>' + esc(label) + (isLines ? ' (1 baris = 1 poin)' : '') + lockLabel(path) + '</span>' +
      '<textarea data-path="' + esc(path) + '"' + (isLines ? ' data-lines="1"' : '') + lockAttrs(path) + '>' + esc(text) + '</textarea></label>';
  }

  function renderBab1() {
    var b = draft.bab1 || {};
    var ka = b.keanggotaan_awal || {};
    var kk = b.keanggotaan_akhir || {};
    document.getElementById('tab-bab1').innerHTML =
      '<div class="lpj-card"><h2>BAB I — Tujuan & Fungsi</h2>' +
      textarea('Tujuan', 'bab1.tujuan', b.tujuan, false) +
      textarea('Fungsi', 'bab1.fungsi', b.fungsi, true) +
      '</div>' +
      '<div class="lpj-card"><h2>Kondisi Internal — Keanggotaan Awal</h2><div class="lpj-grid">' +
      field('Kepala Divisi', 'bab1.keanggotaan_awal.kepala_divisi', ka.kepala_divisi) +
      field('Sekretaris Divisi', 'bab1.keanggotaan_awal.sekretaris_divisi', ka.sekretaris_divisi) +
      '</div><div class="lpj-grid">' +
      textarea('Anggota Ikhwan', 'bab1.keanggotaan_awal.anggota_ikhwan', ka.anggota_ikhwan, true) +
      textarea('Anggota Akhwat', 'bab1.keanggotaan_awal.anggota_akhwat', ka.anggota_akhwat, true) +
      '</div></div>' +
      '<div class="lpj-card"><h2>Kondisi Internal — Keanggotaan Akhir (Aktif)</h2><div class="lpj-grid">' +
      field('Kepala Divisi', 'bab1.keanggotaan_akhir.kepala_divisi', kk.kepala_divisi) +
      field('Sekretaris Divisi', 'bab1.keanggotaan_akhir.sekretaris_divisi', kk.sekretaris_divisi) +
      '</div><div class="lpj-grid">' +
      textarea('Anggota Aktif Ikhwan', 'bab1.keanggotaan_akhir.anggota_ikhwan', kk.anggota_ikhwan, true) +
      textarea('Anggota Aktif Akhwat', 'bab1.keanggotaan_akhir.anggota_akhwat', kk.anggota_akhwat, true) +
      '</div>' + textarea('Catatan Perubahan', 'bab1.keanggotaan_akhir.catatan_perubahan', kk.catatan_perubahan, false) +
      '</div>' +
      '<div class="lpj-card"><h2>Sistem Kerja, Pendanaan & Eksternal</h2>' +
      textarea('Sistem Kerja', 'bab1.sistem_kerja', b.sistem_kerja, false) +
      textarea('Pendanaan', 'bab1.pendanaan', b.pendanaan, false) +
      textarea('Kondisi Eksternal', 'bab1.kondisi_eksternal', b.kondisi_eksternal, false) +
      '</div>';
  }

  function renderBab2() {
    var list = (draft.bab2 && draft.bab2.progja_utama) || [];
    var scores = (draft.computed && draft.computed.progja_scores) || [];
    var rekap = (draft.computed && draft.computed.rekap_progja) || {};
    var html = '<div class="lpj-card"><h2>Rekapitulasi Persentase Keberhasilan Progja Utama</h2>' +
      '<div class="lpj-kpi">' +
      '<div class="lpj-kpi-box"><small>Rerata Peserta</small><strong>' + fmtPct(rekap.peserta_avg) + '</strong></div>' +
      '<div class="lpj-kpi-box"><small>Rerata Waktu</small><strong>' + fmtPct(rekap.waktu_avg) + '</strong></div>' +
      '<div class="lpj-kpi-box"><small>Rerata Dana</small><strong>' + fmtPct(rekap.dana_avg) + '</strong></div>' +
      '</div></div>';

    list.forEach(function (p, i) {
      var sc = scores[i] || {};
      html += '<div class="lpj-card"><h3>' + (i + 1) + '. ' + esc(p.nama || 'Progja Baru') +
        ' <span class="lpj-muted">— P:' + fmtPct(sc.peserta_pct) + ' | W:' + fmtPct(sc.waktu_pct) + ' | D:' + fmtPct(sc.dana_pct) + '</span></h3>' +
        '<div class="lpj-grid">' +
        field('Nama Program', 'bab2.progja_utama.' + i + '.nama', p.nama) +
        field('PJ Ikhwan', 'bab2.progja_utama.' + i + '.pj_ikhwan', p.pj_ikhwan) +
        field('PJ Akhwat', 'bab2.progja_utama.' + i + '.pj_akhwat', p.pj_akhwat) +
        '</div>' +
        textarea('Deskripsi Kegiatan', 'bab2.progja_utama.' + i + '.deskripsi', p.deskripsi, false) +
        '<div class="lpj-grid">' +
        field('Waktu Justifikasi', 'bab2.progja_utama.' + i + '.waktu_justifikasi', p.waktu_justifikasi) +
        field('Waktu Terealisasi', 'bab2.progja_utama.' + i + '.waktu_terealisasi', p.waktu_terealisasi) +
        field('Tempat Justifikasi', 'bab2.progja_utama.' + i + '.tempat_justifikasi', p.tempat_justifikasi) +
        field('Tempat Terealisasi', 'bab2.progja_utama.' + i + '.tempat_terealisasi', p.tempat_terealisasi) +
        '</div>' +
        '<div class="lpj-grid">' +
        field('Target Peserta', 'bab2.progja_utama.' + i + '.peserta_target', p.peserta_target, 'number') +
        field('Realisasi Peserta', 'bab2.progja_utama.' + i + '.peserta_realisasi', p.peserta_realisasi, 'number') +
        field('Target Waktu', 'bab2.progja_utama.' + i + '.waktu_target', p.waktu_target, 'number') +
        field('Realisasi Waktu', 'bab2.progja_utama.' + i + '.waktu_realisasi', p.waktu_realisasi, 'number') +
        field('Target Dana (Rp)', 'bab2.progja_utama.' + i + '.dana_target', p.dana_target, 'number') +
        field('Realisasi Dana (Rp)', 'bab2.progja_utama.' + i + '.dana_realisasi', p.dana_realisasi, 'number') +
        '</div>' +
        textarea('Kendala', 'bab2.progja_utama.' + i + '.kendala', p.kendala, true) +
        '<button type="button" class="lpj-btn lpj-btn-danger" data-del-progja="' + i + '">Hapus Progja</button>' +
        '</div>';
    });

    html += '<button type="button" class="lpj-btn lpj-btn-primary" id="lpjAddProgja">+ Tambah Progja Utama</button>';
    document.getElementById('tab-bab2').innerHTML = html;

    var addBtn = document.getElementById('lpjAddProgja');
    if (addBtn) addBtn.onclick = function () {
      draft.bab2 = draft.bab2 || {};
      draft.bab2.progja_utama = draft.bab2.progja_utama || [];
      draft.bab2.progja_utama.push({ nama: 'Progja Baru', peserta_target: 0, peserta_realisasi: 0, waktu_target: 0, waktu_realisasi: 0, dana_target: 0, dana_realisasi: 0, kendala: [] });
      renderBab2();
    };
    document.querySelectorAll('[data-del-progja]').forEach(function (btn) {
      btn.onclick = function () {
        var idx = parseInt(btn.getAttribute('data-del-progja'), 10);
        draft.bab2.progja_utama.splice(idx, 1);
        renderBab2();
      };
    });
  }

  function renderBab3() {
    var b = draft.bab3 || {};
    document.getElementById('tab-bab3').innerHTML =
      '<div class="lpj-card"><h2>BAB III — Penutup & Pengesahan</h2>' +
      textarea('Problematika yang Dihadapi', 'bab3.problematika', b.problematika, true) +
      textarea('Pesan dan Saran', 'bab3.pesan_saran', b.pesan_saran, true) +
      textarea('Tim Penyusun', 'bab3.tim_penyusun', b.tim_penyusun, true) +
      '<div class="lpj-grid">' +
      field('Tempat & Tanggal', 'bab3.tempat_tanggal', b.tempat_tanggal) +
      field('Jabatan Pengesah', 'bab3.jabatan_pengesah', b.jabatan_pengesah) +
      field('Nama Pengesah', 'bab3.nama_pengesah', b.nama_pengesah) +
      field('NIM Pengesah', 'bab3.nim_pengesah', b.nim_pengesah) +
      '</div></div>';
  }

  function renderLampiran1() {
    var l1 = draft.lampiran1 || {};
    var keu = (draft.computed && draft.computed.keuangan) || {};
    var pemasukan = l1.pemasukan || [];
    var pengembalian = l1.pengembalian || [];

    var html = '<div class="lpj-card"><h2>Ringkasan Keuangan (Otomatis)</h2><div class="lpj-kpi">' +
      '<div class="lpj-kpi-box"><small>Total Pemasukan</small><strong>' + fmtRp(keu.total_pemasukan) + '</strong></div>' +
      '<div class="lpj-kpi-box"><small>Total Pengembalian</small><strong>' + fmtRp(keu.total_pengembalian) + '</strong></div>' +
      '<div class="lpj-kpi-box"><small>Total Pengeluaran</small><strong>' + fmtRp(keu.total_pengeluaran) + '</strong></div>' +
      '<div class="lpj-kpi-box"><small>Saldo Akhir</small><strong>' + fmtRp(keu.saldo_akhir) + '</strong></div>' +
      '</div></div>';

    html += '<div class="lpj-card"><h3>Pemasukan Dana</h3>';
    pemasukan.forEach(function (r, i) {
      html += '<div class="lpj-row-card lpj-grid">' +
        field('Tanggal', 'lampiran1.pemasukan.' + i + '.tanggal', r.tanggal, 'date') +
        field('Sumber Dana', 'lampiran1.pemasukan.' + i + '.sumber', r.sumber) +
        field('Penerima', 'lampiran1.pemasukan.' + i + '.penerima', r.penerima) +
        field('Jumlah (Rp)', 'lampiran1.pemasukan.' + i + '.jumlah', r.jumlah, 'number') +
        '</div>';
    });
    html += '<button type="button" class="lpj-btn" id="lpjAddIn">+ Tambah Pemasukan</button></div>';

    html += '<div class="lpj-card"><h3>Pengembalian Dana</h3>';
    pengembalian.forEach(function (r, i) {
      html += '<div class="lpj-row-card lpj-grid">' +
        field('Tanggal', 'lampiran1.pengembalian.' + i + '.tanggal', r.tanggal, 'date') +
        field('Tujuan Dana', 'lampiran1.pengembalian.' + i + '.tujuan', r.tujuan) +
        field('Pengirim', 'lampiran1.pengembalian.' + i + '.pengirim', r.pengirim) +
        field('Jumlah (Rp)', 'lampiran1.pengembalian.' + i + '.jumlah', r.jumlah, 'number') +
        '</div>';
    });
    html += '<button type="button" class="lpj-btn" id="lpjAddRet">+ Tambah Pengembalian</button></div>';

    document.getElementById('tab-lampiran1').innerHTML = html;

    document.getElementById('lpjAddIn').onclick = function () {
      draft.lampiran1.pemasukan = draft.lampiran1.pemasukan || [];
      draft.lampiran1.pemasukan.push({ tanggal: '', sumber: '', penerima: '', jumlah: 0 });
      renderLampiran1();
    };
    document.getElementById('lpjAddRet').onclick = function () {
      draft.lampiran1.pengembalian = draft.lampiran1.pengembalian || [];
      draft.lampiran1.pengembalian.push({ tanggal: '', tujuan: '', pengirim: '', jumlah: 0 });
      renderLampiran1();
    };
  }

  function renderLampiran2() {
    var l2 = draft.lampiran2 || {};
    var items = l2.items || [];
    var html = '<div class="lpj-card"><h2>Lampiran 2 — Dokumentasi & Bukti Transaksi (Telegram Storage)</h2>' +
      field('Tautan Arsip Eksternal (opsional)', 'lampiran2.arsip_url', l2.arsip_url, 'url') +
      '<form id="lpjUploadForm" class="lpj-row-card lpj-grid">' +
      '<label class="lpj-field"><span>Progja / Kategori</span><input type="text" name="progja" placeholder="DaMAI / SEKTOR"></label>' +
      '<label class="lpj-field"><span>Judul Dokumentasi</span><input type="text" name="judul" placeholder="Foto Kegiatan"></label>' +
      '<label class="lpj-field"><span>File (maks. 15 MB)</span><input type="file" name="file" required></label>' +
      '<div style="display:flex; align-items:flex-end;"><button type="submit" class="lpj-btn lpj-btn-primary">Unggah ke Telegram</button></div>' +
      '</form>';

    if (!items.length) {
      html += '<p class="lpj-muted">Belum ada media lampiran yang diunggah.</p>';
    } else {
      items.forEach(function (it, i) {
        var url = '/terpadu/tools/lpj/media?key=' + encodeURIComponent(it.media_key || '');
        html += '<div class="lpj-row-card" style="display:flex; justify-content:space-between; align-items:center; gap:10px;">' +
          '<div><strong>[' + esc(it.progja || 'Umum') + ']</strong> ' + esc(it.judul || it.filename) +
          ' <a href="' + url + '" target="_blank" rel="noopener" style="color:var(--accent); font-size:12px;">Lihat</a></div>' +
          '<button type="button" class="lpj-btn lpj-btn-danger" data-del-media="' + i + '">Hapus</button></div>';
      });
    }
    html += '</div>';
    document.getElementById('tab-lampiran2').innerHTML = html;

    var form = document.getElementById('lpjUploadForm');
    if (form) form.onsubmit = function (e) {
      e.preventDefault();
      var fd = new FormData(form);
      fetch('/terpadu/tools/lpj/api?action=upload_media', {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrf },
        body: fd
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (!res.ok) return alertModal('Gagal Mengunggah', res.error || 'Terjadi kesalahan.');
        draft.lampiran2 = draft.lampiran2 || {};
        draft.lampiran2.items = draft.lampiran2.items || [];
        draft.lampiran2.items.push(res.item);
        renderLampiran2();
        return saveDraft('Tambah lampiran: ' + res.item.judul);
      }).catch(function () { alertModal('Gagal Mengunggah', 'Tidak dapat menghubungi server.'); });
    };

    document.querySelectorAll('[data-del-media]').forEach(function (btn) {
      btn.onclick = function () {
        var idx = parseInt(btn.getAttribute('data-del-media'), 10);
        draft.lampiran2.items.splice(idx, 1);
        renderLampiran2();
      };
    });
  }

  function renderRevisi() {
    var html = '<div class="lpj-card"><h2>Riwayat Revisi & Ekspor Progres (Diff)</h2>' +
      '<div class="ui-btn-group" style="margin-bottom:12px;">' +
      '<a class="lpj-btn" href="/terpadu/tools/lpj/export?format=diff_md" download data-no-loading>Unduh Diff (.md)</a>' +
      '<a class="lpj-btn" href="/terpadu/tools/lpj/export?format=diff_json" download data-no-loading>Unduh Diff (.json)</a>' +
      '</div>';

    if (!revisions.length) {
      html += '<p class="lpj-muted">Belum ada revisi tersimpan.</p>';
    } else {
      revisions.forEach(function (r) {
        html += '<div class="lpj-row-card" style="display:flex; justify-content:space-between; align-items:center; gap:10px;">' +
          '<div><strong>Rev #' + r.revision + '</strong> (' + esc(r.id) + ') — ' + esc(r.updated_by || '-') +
          ' <span class="lpj-muted">' + esc(r.note || '') + '</span></div>' +
          '<button type="button" class="lpj-btn" data-diff-from="' + esc(r.id) + '">Lihat Diff</button></div>';
      });
    }
    html += '<pre class="lpj-diff-pre" id="lpjDiffView">Pilih salah satu revisi untuk melihat perbandingan dengan draf saat ini.</pre></div>';
    document.getElementById('tab-revisi').innerHTML = html;

    document.querySelectorAll('[data-diff-from]').forEach(function (btn) {
      btn.onclick = function () {
        var from = btn.getAttribute('data-diff-from');
        fetch('/terpadu/tools/lpj/api?action=diff&from=' + encodeURIComponent(from))
          .then(function (r) { return r.json(); })
          .then(function (res) {
            document.getElementById('lpjDiffView').textContent = res.ok ? res.markdown : (res.error || 'Gagal memuat diff.');
          });
      };
    });
  }

  function renderAll() {
    updateSyncBadge();
    renderKop();
    renderBab1();
    renderBab2();
    renderBab3();
    renderLampiran1();
    renderLampiran2();
    renderRevisi();
  }

  function saveDraft(note) {
    return fetch('/terpadu/tools/lpj/api?action=save_draft', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({ draft: draft, note: note || '' })
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.ok) return alertModal('Gagal Menyimpan', res.error || 'Terjadi kesalahan.');
      draft = res.draft;
      revisions = res.revisions || revisions;
      renderAll();
      return alertModal('Berhasil', 'Draf tersimpan di cache server (Revisi #' + (draft.meta.revision || 0) + ').');
    }).catch(function () {
      return alertModal('Gagal Menyimpan', 'Tidak dapat menghubungi server.');
    });
  }

  document.addEventListener('input', function (e) {
    var t = e.target;
    if (!t || !t.getAttribute) return;
    var path = t.getAttribute('data-path');
    if (!path || !canEditPath(path)) return;
    var val = t.getAttribute('data-lines') ? linesToArr(t.value) : (t.type === 'number' ? Number(t.value || 0) : t.value);
    setPath(draft, path, val);
    clearTimeout(patchTimers[path]);
    patchTimers[path] = setTimeout(function () {
      fetch('/terpadu/tools/lpj/api?action=patch_field', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ path: path, value: val })
      }).then(function (r) { return r.json(); }).then(function (res) {
        if (res && res.ok && res.draft) {
          draft.meta = res.draft.meta;
          draft.computed = res.draft.computed;
          updateSyncBadge();
        }
      }).catch(function () {});
    }, 450);
  });

  document.addEventListener('focusin', function (e) {
    var t = e.target;
    if (t && t.getAttribute && t.getAttribute('data-path')) {
      activeField = t.getAttribute('data-path');
    }
  });
  document.addEventListener('focusout', function () {
    activeField = '';
  });

  var ws = document.getElementById('lpjWorkspace');
  if (ws) {
    ws.addEventListener('mousemove', function (e) {
      var rect = ws.getBoundingClientRect();
      if (!rect.width) return;
      cursorX = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
      cursorY = Math.max(0, e.clientY - rect.top);
    });
  }

  document.querySelectorAll('.lpj-tabs button').forEach(function (btn) {
    btn.onclick = function () {
      var tab = btn.getAttribute('data-tab');
      currentTab = tab;
      document.querySelectorAll('.lpj-tabs button').forEach(function (b) { b.classList.toggle('active', b === btn); });
      document.querySelectorAll('.lpj-panel').forEach(function (p) { p.classList.toggle('active', p.id === 'tab-' + tab); });
    };
  });

  document.getElementById('lpjSaveBtn').onclick = function () { saveDraft('Simpan manual'); };
  document.getElementById('lpjSyncBtn').onclick = function () {
    fetch('/terpadu/tools/lpj/api?action=sync_telegram', {
      method: 'POST',
      headers: { 'X-CSRF-Token': csrf }
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res.ok) return alertModal('Sync Gagal', res.error || 'Gagal sinkronisasi ke Telegram Storage.');
      draft = res.draft;
      updateSyncBadge();
      return alertModal('Sync Berhasil', 'Draf berhasil disinkronkan ke Telegram Storage.');
    }).catch(function () {
      return alertModal('Sync Gagal', 'Tidak dapat menghubungi server.');
    });
  };

  var themeBtn = document.getElementById('lpjThemeBtn');
  function syncThemeBtn() {
    if (!themeBtn) return;
    var isLight = document.documentElement.getAttribute('data-theme') === 'light';
    themeBtn.textContent = isLight ? '☾ Gelap' : '☀ Terang';
  }
  if (themeBtn) {
    themeBtn.onclick = function () {
      var cur = document.documentElement.getAttribute('data-theme') === 'light' ? 'light' : 'dark';
      var next = cur === 'light' ? 'dark' : 'light';
      document.documentElement.setAttribute('data-theme', next);
      try { localStorage.setItem('ukmi_theme', next); } catch (e) {}
      syncThemeBtn();
    };
    syncThemeBtn();
  }

  function getByPath(obj, path) {
    var parts = path.split('.');
    var cur = obj;
    for (var i = 0; i < parts.length; i++) {
      if (cur == null || typeof cur !== 'object') return undefined;
      cur = cur[parts[i]];
    }
    return cur;
  }

  function applyRemoteDraft(nextDraft) {
    var focused = document.activeElement;
    var focusedPath = focused && focused.getAttribute ? focused.getAttribute('data-path') : '';
    draft = nextDraft;
    updateSyncBadge();
    document.querySelectorAll('[data-path]').forEach(function (el) {
      var p = el.getAttribute('data-path');
      if (!p || p === focusedPath) return;
      var v = getByPath(draft, p);
      if (v === undefined) return;
      var formatted = el.getAttribute('data-lines') ? arrToLines(v) : (v == null ? '' : String(v));
      if (el.value !== formatted) el.value = formatted;
    });
  }

  function renderPeers(peers) {
    var bar = document.getElementById('lpjPeersBar');
    var layer = document.getElementById('lpjCursorLayer');
    document.querySelectorAll('.lpj-peer-focus').forEach(function (el) {
      el.classList.remove('lpj-peer-focus');
      el.style.removeProperty('--peer-color');
    });
    if (bar) {
      bar.innerHTML = peers.map(function (p) {
        return '<span class="lpj-peer-pill" style="color:' + esc(p.color || '#38bdf8') + '">' +
          '<span class="lpj-peer-dot"></span>' + esc(p.display_name || p.username) + '</span>';
      }).join('');
    }
    if (layer) {
      layer.innerHTML = peers.filter(function (p) {
        return p.tab === currentTab && p.cursor_x != null && p.cursor_y != null;
      }).map(function (p) {
        var c = esc(p.color || '#38bdf8');
        return '<div class="lpj-cursor" style="left:' + Number(p.cursor_x) + '%; top:' + Number(p.cursor_y) + 'px;">' +
          '<svg width="16" height="16" viewBox="0 0 16 16" fill="' + c + '"><path d="M1 1l13 5.5-5.8 1.7L6.5 14 1 1z"/></svg>' +
          '<span class="lpj-cursor-tag" style="background:' + c + ';">' + esc(p.display_name || p.username) + '</span></div>';
      }).join('');
    }
    peers.forEach(function (p) {
      if (!p.active_field) return;
      var el = document.querySelector('[data-path="' + p.active_field.replace(/"/g, '') + '"]');
      if (el) {
        el.classList.add('lpj-peer-focus');
        el.style.setProperty('--peer-color', p.color || '#38bdf8');
      }
    });
  }

  setInterval(function () {
    if (document.hidden) return;
    fetch('/terpadu/tools/lpj/api?action=heartbeat', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
      body: JSON.stringify({
        client_id: clientId,
        tab: currentTab,
        active_field: activeField,
        cursor_x: cursorX,
        cursor_y: cursorY,
        known_revision: (draft.meta && draft.meta.revision) || 0
      })
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (!res || !res.ok) return;
      renderPeers(res.peers || []);
      if (res.draft && (!draft.meta || res.revision > (draft.meta.revision || 0))) {
        applyRemoteDraft(res.draft);
      }
    }).catch(function () {});
  }, 1200);

  renderAll();
})();
