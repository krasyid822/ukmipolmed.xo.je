<?php
/**
 * waiting.php — Daftar Pendaftar Menunggu (Khusus Mentor)
 * Mentor dapat melihat pendaftar berstatus "Menunggu" dan mengklaim pendaftar
 * untuk dimasukkan ke tim mentoring yang dikelolanya.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Pendaftar Menunggu — Mentoring Agama Islam</title>
    <link rel="icon" type="image/jpeg" href="public/assets/img/favicon.jpeg">
    <meta name="theme-color" content="#0284c7">
    <meta name="description" content="Daftar pendaftar mentoring berstatus menunggu untuk diklaim oleh mentor.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/assets/css/style.css?v=23">
    <link rel="stylesheet" href="public/assets/css/biometric.css?v=11">
    <style>
        .waiting-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .waiting-mentor-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: transparent;
            border: 0;
            color: #bae6fd;
            padding: 0;
            border-radius: 0;
            font-size: 0.86rem;
            font-weight: 600;
        }
        [data-theme="light"] .waiting-mentor-badge {
            color: #0369a1;
        }
        .waiting-link-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: transparent;
            border: none;
            padding: 6px 8px;
            color: #94a3b8;
            font-family: inherit;
            font-size: 0.86rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            transition: color 0.15s;
        }
        .waiting-link-btn:hover {
            color: #e2e8f0;
        }
        .waiting-toolbar {
            display: flex;
            gap: 12px;
            align-items: center;
            flex-wrap: wrap;
            margin-bottom: 18px;
        }
        .waiting-search {
            flex: 1 1 260px;
        }
        .waiting-count {
            font-size: 0.85rem;
            color: var(--text-muted);
            font-weight: 600;
        }
        .waiting-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 16px;
        }
        .waiting-card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            padding: 18px;
            transition: border-color 0.2s;
        }
        .waiting-card:hover {
            border-color: rgba(56, 189, 248, 0.45);
        }
        .waiting-card-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .waiting-profile {
            display: flex;
            align-items: center;
            gap: 14px;
        }
        .waiting-avatar {
            width: 58px;
            height: 58px;
            border-radius: 14px;
            overflow: hidden;
            border: 1px solid var(--card-border);
            background: #0b1120;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            font-weight: 700;
            font-size: 1.3rem;
            color: #38bdf8;
        }
        .waiting-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .waiting-name {
            font-size: 1.08rem;
            font-weight: 700;
            color: #f8fafc;
            margin: 0 0 4px 0;
        }
        .waiting-meta {
            font-size: 0.84rem;
            color: var(--text-muted);
            line-height: 1.45;
        }
        .waiting-details {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 14px;
        }
        .waiting-detail-item {
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 9px 12px;
        }
        .waiting-detail-item.full {
            grid-column: span 2;
        }
        .waiting-detail-label {
            display: block;
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 3px;
        }
        .waiting-detail-value {
            font-size: 0.88rem;
            color: #e2e8f0;
            line-height: 1.45;
            word-break: break-word;
        }
        .waiting-actions {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding-top: 12px;
            border-top: 1px solid #1e293b;
        }
        .waiting-empty {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-muted);
        }
        .btn-claim {
            padding: 9px 18px;
            border: none;
            border-radius: 10px;
            background: linear-gradient(135deg, #0284c7, #0ea5e9);
            color: #fff;
            font-family: inherit;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            transition: transform 0.15s, opacity 0.15s;
        }
        .btn-claim:hover {
            opacity: 0.92;
            transform: translateY(-1px);
        }
        .waiting-card .btn-claim,
        .waiting-card .btn-action,
        .modal-actions .btn-claim,
        .modal-actions .btn-cancel {
            min-height: 38px;
            padding: 8px 14px;
            font-size: 0.86rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: auto;
        }
        .claim-modal-box {
            width: 100%;
            max-width: 460px;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 16px;
            padding: 22px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
        }
        .claim-modal-box h3 {
            font-size: 1.08rem;
            color: #f8fafc;
            margin-bottom: 8px;
        }
        .claim-modal-box p {
            font-size: 0.88rem;
            color: var(--text-muted);
            line-height: 1.5;
            margin-bottom: 14px;
        }
        .claim-single-team-name {
            padding: 10px 12px;
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 10px;
            color: #e2e8f0;
            font-weight: 600;
        }
        [data-theme="light"] .waiting-detail-item {
            background: #f8fafc;
            border-color: rgba(15, 23, 42, 0.14);
        }
        [data-theme="light"] .waiting-detail-value {
            color: #0f172a;
        }
        [data-theme="light"] .claim-modal-box {
            background: #ffffff;
            border-color: rgba(15, 23, 42, 0.14);
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.16);
        }
        [data-theme="light"] .claim-modal-box h3 {
            color: #0f172a;
        }
        [data-theme="light"] .claim-modal-box p {
            color: #475569;
        }
        [data-theme="light"] .claim-single-team-name {
            background: #f8fafc;
            border-color: rgba(15, 23, 42, 0.16);
            color: #0f172a;
        }
        @media (max-width: 600px) {
            .waiting-details {
                grid-template-columns: 1fr;
            }
            .waiting-detail-item.full {
                grid-column: span 1;
            }
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>
<?php mentoring_biometric_gate([
    'title' => 'Verifikasi Akses Mentor',
    'description' => 'Halaman pendaftar menunggu hanya dapat diakses oleh Mentor terverifikasi.',
    'patternDesc' => 'Pilih identitas mentor lalu gambar pola',
    'identitiesLabel' => 'Pilih Identitas Mentor',
]); ?>

<div class="container" style="max-width: 920px;">
    <header class="page-header" style="text-align:left;">
        <h1 class="page-title">Pendaftar Menunggu</h1>
        <p class="page-subtitle">Daftar calon mentee yang masih berstatus <b>Menunggu</b>. Klaim pendaftar untuk dimasukkan ke tim mentoring Anda.</p>
    </header>

    <div class="waiting-topbar">
        <div class="waiting-mentor-badge" id="mentorBadge">
            <span>Biometrik:</span>
            <strong id="mentorNameLabel">-</strong>
        </div>
        <div style="display:flex; gap:12px; flex-wrap:wrap; align-items:center;">
            <a href="./" class="waiting-link-btn">Form Laporan</a>
            <button type="button" id="btnSwitchBiometric" class="waiting-link-btn" style="display:none;">Beralih Biometrik</button>
        </div>
    </div>

    <div class="card" style="margin-bottom: 18px;">
        <div class="waiting-toolbar">
            <input type="search" id="waitingSearch" class="form-control waiting-search" placeholder="Cari nama, NIM, kelas, atau sesi kuliah...">
            <span class="waiting-count" id="waitingCount">Memuat data...</span>
        </div>
        <div id="waitingContainer" class="waiting-grid">
            <div class="waiting-empty">Memuat daftar pendaftar menunggu...</div>
        </div>
    </div>
</div>

<!-- Modal Klaim Pendaftar -->
<div class="modal-overlay" id="claimModal" aria-hidden="true">
    <div class="claim-modal-box" role="dialog" aria-modal="true" aria-labelledby="claimModalTitle">
        <h3 id="claimModalTitle">Klaim Pendaftar</h3>
        <p id="claimModalDesc">Konfirmasi klaim pendaftar ini sebagai calon mentee Anda.</p>
        <form id="claimForm">
            <input type="hidden" id="claimRegistrantId" value="">
            <div class="form-group" id="claimTeamSelectGroup" style="display:none;">
                <label for="claimTeamSelect">Pilih Tim Mentoring Tujuan:</label>
                <select id="claimTeamSelect" class="form-control searchable"></select>
            </div>
            <div class="form-group" id="claimSingleTeamBox" style="display:none;">
                <label>Tim Mentoring Tujuan:</label>
                <div id="claimSingleTeamName" class="claim-single-team-name"></div>
                <input type="hidden" id="claimSingleTeamId" value="">
            </div>
            <div id="claimNoTeamNotice" style="display:none; background:rgba(239,68,68,0.15); border:1px solid #ef4444; color:#fca5a5; padding:10px 12px; border-radius:10px; font-size:0.86rem; margin-bottom:12px;">
                Anda belum memiliki tim mentoring aktif. Hubungi admin terlebih dahulu.
            </div>
            <div class="modal-actions" style="justify-content:flex-end; margin-top:16px;">
                <div class="ui-btn-group" role="group" aria-label="Aksi klaim pendaftar">
                    <button type="button" class="btn-cancel" id="claimCancelBtn">Batal</button>
                    <button type="submit" class="btn-claim" id="claimSubmitBtn">Konfirmasi Klaim</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="public/assets/js/searchable-select.js?v=7"></script>
<script src="public/assets/js/modal.js?v=6"></script>
<script src="public/assets/js/biometric.js?v=20261212-1"></script>
<script src="public/assets/js/biometric-gate.js?v=1"></script>
<script>
(function () {
    const mentorNameLabel = document.getElementById('mentorNameLabel');
    const waitingContainer = document.getElementById('waitingContainer');
    const waitingCount = document.getElementById('waitingCount');
    const waitingSearch = document.getElementById('waitingSearch');

    const claimModal = document.getElementById('claimModal');
    const claimForm = document.getElementById('claimForm');
    const claimModalDesc = document.getElementById('claimModalDesc');
    const claimRegistrantId = document.getElementById('claimRegistrantId');
    const claimTeamSelectGroup = document.getElementById('claimTeamSelectGroup');
    const claimTeamSelect = document.getElementById('claimTeamSelect');
    const claimSingleTeamBox = document.getElementById('claimSingleTeamBox');
    const claimSingleTeamName = document.getElementById('claimSingleTeamName');
    const claimSingleTeamId = document.getElementById('claimSingleTeamId');
    const claimNoTeamNotice = document.getElementById('claimNoTeamNotice');
    const claimCancelBtn = document.getElementById('claimCancelBtn');
    const claimSubmitBtn = document.getElementById('claimSubmitBtn');

    let mentorTeams = [];
    let allRegistrants = [];

    function esc(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function showNotice(title, message, type) {
        if (!window.Modal) return;
        if (type === 'success' && typeof window.Modal.success === 'function') {
            window.Modal.success(message, title);
        } else if (type === 'error' && typeof window.Modal.error === 'function') {
            window.Modal.error(message, title);
        } else if (type === 'warning' && typeof window.Modal.warning === 'function') {
            window.Modal.warning(message, title);
        } else if (typeof window.Modal.alert === 'function') {
            window.Modal.alert(message, title);
        }
    }

    async function loadWaitingList() {
        waitingContainer.innerHTML = '<div class="waiting-empty">Memuat daftar pendaftar menunggu...</div>';
        try {
            const res = await fetch('api?action=waiting_list', { credentials: 'same-origin' });
            const json = await res.json();
            if (!res.ok || !json.success) {
                waitingContainer.innerHTML = '<div class="waiting-empty">' + esc(json.message || 'Gagal memuat data.') + '</div>';
                waitingCount.textContent = '0 pendaftar';
                return;
            }
            const data = json.data || {};
            if (data.mentor?.nama_lengkap) {
                mentorNameLabel.textContent = data.mentor.nama_lengkap;
            }
            mentorTeams = Array.isArray(data.teams) ? data.teams : [];
            allRegistrants = Array.isArray(data.registrants) ? data.registrants : [];
            renderWaitingList();
        } catch (err) {
            waitingContainer.innerHTML = '<div class="waiting-empty">Terjadi kesalahan jaringan saat memuat data.</div>';
            waitingCount.textContent = '0 pendaftar';
        }
    }

    if (waitingContainer) {
        waitingContainer.addEventListener('click', async (e) => {
            const btn = e.target.closest('button[data-copy-wa]');
            if (!btn) return;
            const phone = btn.getAttribute('data-copy-wa') || '';
            if (!phone || !window.WaCopyHelper) return;
            const copied = await window.WaCopyHelper.copyText(phone);
            if (copied) {
                if (!btn._waDefaultHtml) btn._waDefaultHtml = btn.innerHTML;
                btn.textContent = '✓ Disalin';
                clearTimeout(btn._waResetTimer);
                btn._waResetTimer = setTimeout(() => {
                    btn.innerHTML = btn._waDefaultHtml;
                }, 1800);
            }
        });
    }

    function renderWaitingList() {
        const q = (waitingSearch.value || '').trim().toLowerCase();
        const filtered = allRegistrants.filter((r) => {
            if (!q) return true;
            const hay = [
                r.nama_lengkap,
                r.nim,
                r.kelas_tampil,
                r.kelas,
                r.jadwal_kuliah,
                r.preferred_mentor_nama
            ].join(' ').toLowerCase();
            return hay.includes(q);
        });

        waitingCount.textContent = filtered.length + ' pendaftar menunggu';

        if (filtered.length === 0) {
            waitingContainer.innerHTML = '<div class="waiting-empty">Tidak ada pendaftar berstatus <b>Menunggu</b> saat ini.</div>';
            return;
        }

        waitingContainer.innerHTML = filtered.map((r) => {
            const initial = esc((r.nama_lengkap || '?').charAt(0).toUpperCase());
            const avatarHtml = r.foto_url
                ? `<img src="${esc(r.foto_url)}" alt="Foto ${esc(r.nama_lengkap)}">`
                : `<span>${initial}</span>`;
            const kelasInfo = [
                r.nim || '-',
                r.kelas_tampil || r.kelas || '',
                r.semester ? `Sem ${r.semester}` : '',
                r.stambuk ? `Stambuk ${r.stambuk}` : ''
            ].filter(Boolean).join(' • ');
            const waBtn = r.wa_number
                ? (window.WaCopyHelper && window.WaCopyHelper.isDesktop()
                    ? `<button type="button" class="btn-action" data-copy-wa="${esc(r.wa_number)}" title="Salin Nomor WhatsApp" aria-label="Salin Nomor WhatsApp" style="display:inline-flex;align-items:center;justify-content:center;gap:5px;"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38c1.45.79 3.08 1.21 4.74 1.21 5.46 0 9.91-4.45 9.91-9.91C21.95 6.45 17.5 2 12.04 2zm5.82 14.01c-.24.68-1.42 1.3-1.95 1.38-.5.08-1.13.11-1.82-.11-.42-.13-.96-.31-1.65-.61-2.9-1.25-4.79-4.18-4.94-4.38-.14-.2-1.18-1.57-1.18-3s.75-2.13 1.02-2.42c.27-.29.59-.36.79-.36.2 0 .4 0 .57.01.18.01.43-.07.67.51.24.59.84 2.04.91 2.19.07.15.12.32.02.52-.1.2-.15.32-.29.49-.15.17-.31.38-.44.51-.15.15-.3.31-.13.6.17.29.76 1.25 1.63 2.03 1.12.99 2.06 1.3 2.35 1.45.29.15.46.12.63-.07.17-.2.73-.85.92-1.14.2-.29.39-.24.66-.14.27.1 1.71.81 2 .95.29.15.49.22.56.34.07.12.07.7-.17 1.38z"/></svg><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg></button>`
                    : `<a href="https://wa.me/${esc(r.wa_number)}" target="_blank" rel="noopener noreferrer" class="btn-action" style="text-decoration:none;">Hubungi WA ↗</a>`)
                : '';
            return `
                <article class="waiting-card" data-reg-id="${esc(r.id)}">
                    <div class="waiting-card-head">
                        <div class="waiting-profile">
                            <div class="waiting-avatar">${avatarHtml}</div>
                            <div>
                                <h2 class="waiting-name">${esc(r.nama_lengkap)}</h2>
                                <div class="waiting-meta">${esc(r.gender || '-')} • ${esc(kelasInfo)}</div>
                            </div>
                        </div>
                        <span class="badge-status peringatan">Menunggu</span>
                    </div>
                    <div class="waiting-details">
                        <div class="waiting-detail-item">
                            <span class="waiting-detail-label">Sesi Kuliah</span>
                            <span class="waiting-detail-value">${esc(r.jadwal_kuliah || '-')}</span>
                        </div>
                        <div class="waiting-detail-item">
                            <span class="waiting-detail-label">Mentor yang Diminati</span>
                            <span class="waiting-detail-value">${esc(r.preferred_mentor_nama || 'Bebas / Dipilihkan Divisi')}</span>
                        </div>
                        <div class="waiting-detail-item">
                            <span class="waiting-detail-label">Pengalaman Mentoring</span>
                            <span class="waiting-detail-value">${esc(r.pengalaman_mentoring || '-')}</span>
                        </div>
                        <div class="waiting-detail-item">
                            <span class="waiting-detail-label">Kegiatan Utama</span>
                            <span class="waiting-detail-value">${esc(r.kegiatan_utama || '-')}</span>
                        </div>
                        <div class="waiting-detail-item full">
                            <span class="waiting-detail-label">Alasan Mendaftar</span>
                            <span class="waiting-detail-value">${esc(r.alasan_daftar || '-')}</span>
                        </div>
                    </div>
                    <div class="waiting-actions">
                        <div>${waBtn}</div>
                        <button type="button" class="btn-claim" data-claim-id="${esc(r.id)}">Klaim Pendaftar</button>
                    </div>
                </article>
            `;
        }).join('');

        waitingContainer.querySelectorAll('[data-claim-id]').forEach((btn) => {
            btn.addEventListener('click', () => {
                const regId = btn.getAttribute('data-claim-id') || '';
                const reg = allRegistrants.find((item) => item.id === regId);
                if (reg) openClaimModal(reg);
            });
        });
    }

    function openClaimModal(reg) {
        claimRegistrantId.value = reg.id;
        claimModalDesc.innerHTML = `Anda akan mengklaim <b>${esc(reg.nama_lengkap)}</b> (${esc(reg.nim || '-')}) sebagai calon mentee Anda.`;

        claimTeamSelectGroup.style.display = 'none';
        claimSingleTeamBox.style.display = 'none';
        claimNoTeamNotice.style.display = 'none';
        claimSubmitBtn.disabled = false;

        if (mentorTeams.length === 0) {
            claimNoTeamNotice.style.display = 'block';
            claimSubmitBtn.disabled = true;
        } else if (mentorTeams.length === 1) {
            claimSingleTeamBox.style.display = 'block';
            claimSingleTeamName.textContent = mentorTeams[0].nama_tim;
            claimSingleTeamId.value = mentorTeams[0].id;
        } else {
            claimTeamSelectGroup.style.display = 'block';
            claimTeamSelect.innerHTML = '<option value="">-- Pilih Tim Mentoring --</option>' +
                mentorTeams.map((t) => `<option value="${esc(t.id)}">${esc(t.nama_tim)}</option>`).join('');
            if (typeof initSearchableSelect === 'function') {
                initSearchableSelect(claimTeamSelect);
            }
        }

        claimModal.classList.add('active');
        claimModal.setAttribute('aria-hidden', 'false');
    }

    function closeClaimModal() {
        claimModal.classList.remove('active');
        claimModal.setAttribute('aria-hidden', 'true');
    }

    claimCancelBtn.addEventListener('click', closeClaimModal);
    claimModal.addEventListener('click', (e) => {
        if (e.target === claimModal) closeClaimModal();
    });

    claimForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const regId = claimRegistrantId.value;
        const timId = mentorTeams.length === 1 ? claimSingleTeamId.value : claimTeamSelect.value;
        if (!regId || !timId) {
            showNotice('Pilih Tim', 'Silakan pilih tim mentoring tujuan terlebih dahulu.', 'warning');
            return;
        }

        claimSubmitBtn.disabled = true;
        claimSubmitBtn.textContent = 'Menyimpan...';
        if (typeof window.ukmiShowLoadingOverlay === 'function') {
            window.ukmiShowLoadingOverlay('Menyimpan klaim pendaftar...');
        }
        try {
            const res = await fetch('api?action=waiting_claim', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ registrant_id: regId, tim_id: timId })
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                showNotice('Gagal Klaim', json.message || 'Gagal mengklaim pendaftar.', 'error');
                return;
            }
            const claimedReg = allRegistrants.find((item) => item.id === regId);
            const claimedTeam = mentorTeams.find((t) => t.id === timId);
            const regName = claimedReg?.nama_lengkap || 'Pendaftar';
            const teamName = claimedTeam?.nama_tim || 'tim tujuan';

            closeClaimModal();
            allRegistrants = allRegistrants.filter((item) => item.id !== regId);
            renderWaitingList();

            showNotice(
                'Pendaftar Berhasil Diklaim',
                `${regName} berhasil diklaim untuk Tim ${teamName} dan statusnya kini menjadi "Direncanakan". Catatan klaim sudah diteruskan ke Admin Data Master untuk ditinjau dan disetujui sebagai mentee aktif.`,
                'success'
            );
        } catch (err) {
            showNotice('Kesalahan Jaringan', 'Gagal terhubung ke server. Silakan coba lagi.', 'error');
        } finally {
            if (typeof window.ukmiHideLoadingOverlay === 'function') {
                window.ukmiHideLoadingOverlay();
            }
            claimSubmitBtn.disabled = false;
            claimSubmitBtn.textContent = 'Konfirmasi Klaim';
        }
    });

    waitingSearch.addEventListener('input', renderWaitingList);

    document.addEventListener('DOMContentLoaded', () => {
        if (typeof window.initBiometricGate === 'function') {
            window.initBiometricGate({
                apiUrl: 'api',
                allowedEntityTypes: ['mentor'],
                nonAllowedMessage: 'Halaman ini khusus untuk Mentor. Anda terverifikasi sebagai Mentee Perwakilan.',
                onVerified: (verifiedData) => {
                    if (mentorNameLabel && verifiedData?.entity_name) {
                        mentorNameLabel.textContent = verifiedData.entity_name;
                    }
                    loadWaitingList();
                }
            });
        }
    });
})();
</script>
</body>
</html>
