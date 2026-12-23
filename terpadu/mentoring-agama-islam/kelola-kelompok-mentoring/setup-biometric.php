<?php
/**
 * setup-biometric.php — Halaman Pendaftaran Biometrik Satu Pakai
 * Diakses lewat link sekali pakai yang dihasilkan admin melalui
 * Data Master → Pengaturan (mentor atau mentee perwakilan).
 * Token habis digunakan setelah setup berhasil (link hilang).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\Biometric;
use Mentoring\Config;

$appBase = mentoring_request_app_base('setup-biometric');
if ($appBase === null) {
    $appBase = mentoring_base_path(__DIR__);
}
$appBase = rtrim($appBase, '/') . '/';
$basePath = $appBase;

$token = trim((string)($_GET['token'] ?? ''));
$setup = Biometric::validateSetupToken($token);

if ($setup === null) {
    ukmi_respond_error(400, false, [
        'headline' => 'Link Biometrik Tidak Valid',
        'message' => 'Link pendaftaran biometrik tidak valid, kedaluwarsa, atau sudah digunakan (400)',
        'subdesc' => 'Minta link pendaftaran biometrik baru kepada admin.',
        'actions' => [
            ['label' => '← Kembali ke Form Pelaporan', 'href' => $appBase, 'style' => 'primary'],
        ],
    ]);
}

$entityType = (string)($setup['entity_type'] ?? '');
$entityId = (string)($setup['entity_id'] ?? '');
$entity = Biometric::enrollmentStatus($entityType, $entityId);

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendaftaran Biometrik — <?= $h($entity['entity_name']) ?></title>
    <link rel="icon" type="image/jpeg" href="<?= $h($appBase) ?>public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=23">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/biometric.css?v=11">
    <style>
        .webauthn-btn { width: 100%; padding: 14px; border-radius: 10px; border: 2px dashed #334155; background: #0b1120; color: #cbd5e1; font-size: 0.9rem; font-weight: 600; font-family: inherit; cursor: pointer; margin-bottom: 10px; transition: all 0.2s; }
        .webauthn-btn:not(:disabled):hover { border-color: #38bdf8; color: #38bdf8; background: rgba(56, 189, 248, 0.08); }
        .webauthn-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .hint { font-size: 0.82rem; color: var(--text-muted); margin-top: 8px; }
        .expires { font-size: 0.78rem; color: #94a3b8; margin-top: 12px; }
        .setup-expiry-note { font-size: 0.8rem; color: var(--text-muted); margin: 14px 0 0; text-align: center; }
        .submit-btn:disabled { background: #334155; color: #94a3b8; border-color: #475569; opacity: 0.65; cursor: not-allowed; box-shadow: none; transform: none; }
        .submit-btn:disabled:hover { background: #334155; }
        [data-theme="light"] .submit-btn:disabled { background: #cbd5e1; color: #64748b; border-color: #cbd5e1; opacity: 0.8; }
        [data-theme="light"] .submit-btn:disabled:hover { background: #cbd5e1; }
        [data-theme="light"] .biometric-choice-title { color: #0f172a; }
        [data-theme="light"] .biometric-choice-desc { color: #475569; }
        [data-theme="light"] .biometric-choice-badge { background: #e0f2fe; color: #0369a1; }
        [data-theme="light"] .method-label { color: #475569; }
        [data-theme="light"] .webauthn-btn { background: #f8fafc; border-color: rgba(15, 23, 42, 0.22); color: #1e293b; }
        [data-theme="light"] .webauthn-btn:not(:disabled):hover { border-color: #0284c7; color: #0369a1; background: #e0f2fe; }
        .setup-body { padding: 4px 0; }
        .biometric-choice-grid { position: relative; gap: 24px; }
        .biometric-choice-grid::after {
            content: '';
            position: absolute;
            top: 8px;
            bottom: 8px;
            left: 50%;
            width: 1px;
            background: var(--card-border);
            transform: translateX(-50%);
            pointer-events: none;
        }
        [data-theme="light"] .biometric-choice-grid::after {
            background: rgba(15, 23, 42, 0.14);
        }
        @media (min-width: 768px) {
            .container { max-width: 1120px; }
            .setup-page { max-width: 100%; }
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container">
    <div class="setup-page">
        <header class="page-header">
            <h1 class="page-title">Pendaftaran Biometrik</h1>
            <p class="page-subtitle">Buat data biometrik untuk <b><?= $h($entity['entity_name']) ?></b> (<?= $h(ucfirst($entityType)) ?>)</p>
            <div class="subpage-back">
                <a href="<?= $h($basePath) ?>">&larr; Kembali ke Form Pelaporan</a>
            </div>
        </header>

        <div class="setup-body">
            <p style="color: var(--text-muted); font-size: 0.88rem; margin-bottom: 14px;">
                Pilih <b>salah satu</b> metode verifikasi berikut (cukup daftarkan salah satu):
            </p>

            <div class="biometric-choice-grid" style="margin-bottom: 16px;">
                <button type="button" class="biometric-choice-card" id="tabPattern" aria-pressed="false">
                    <span class="biometric-choice-icon">🔢</span>
                    <span class="biometric-choice-title">Pola 3×3</span>
                    <span class="biometric-choice-desc">Gambar pola 3×3 sebagai kunci</span>
                </button>
                <button type="button" class="biometric-choice-card" id="tabWebauthn" aria-pressed="false" disabled>
                    <span class="biometric-choice-icon">👆</span>
                    <span class="biometric-choice-title">Biometrik / Passkey</span>
                    <span class="biometric-choice-desc" id="tabWebauthnDesc">Memeriksa sensor...</span>
                </button>
            </div>

            <div class="method-group" id="panelWebauthn" style="display: none;">
                <span class="method-label">Pendaftaran Biometrik Perangkat</span>
                <button type="button" class="webauthn-btn" id="btnWebauthn" disabled>
                    <span id="webauthn-label">Aktifkan &amp; Daftarkan Sensor (WebAuthn)</span>
                </button>
                <p class="hint">Menggunakan fingerprint atau wajah (WebAuthn) yang tersimpan di perangkat Anda.</p>
            </div>

            <div class="method-group" id="panelPattern" style="display: none;">
                <span class="method-label">Pendaftaran Pola 3×3</span>
                <div class="pattern-grid" id="patternGrid"></div>
                <div class="pattern-value" id="patternValue">Belum ada pola</div>
                <button type="button" class="submit-btn" id="btnClearPattern" title="Hapus Pola" aria-label="Hapus Pola" style="width: 38px; height: 38px; padding: 0; margin: 8px auto 0; display: flex; align-items: center; justify-content: center;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"></path><path d="M10 11v6"></path><path d="M14 11v6"></path><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"></path></svg>
                </button>
                <p class="hint">Gambar pola dengan menggabungkan minimal 3 titik. Pola ini akan dijadikan kunci verifikasi.</p>
                <div style="margin-top: 18px;">
                    <button type="button" class="submit-btn" id="btnDaftar" disabled>
                        Daftarkan Pola 3×3
                    </button>
                </div>
            </div>

            <p class="setup-expiry-note">Link sekali pakai • berlaku hingga <?= $h(date('d M Y H:i', strtotime($setup['expires_at']))) ?> WIB</p>
        </div>
    </div>
</div>

<script src="<?= $h($appBase) ?>public/assets/js/modal.js?v=6"></script>
<script src="<?= $h($appBase) ?>public/assets/js/biometric.js?v=20261122-1"></script>
<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then(regs => regs.forEach(r => r.update())).catch(() => {});
}
if ('caches' in window) {
    caches.keys().then(keys => keys.forEach(k => {
        if ((k.startsWith('app-shell-') || k.startsWith('runtime-')) && !k.endsWith('mai-pwa-v20261122-1')) {
            caches.delete(k);
        }
    })).catch(() => {});
}
document.addEventListener('DOMContentLoaded', () => {
    const entityType = <?= json_encode($entityType) ?>;
    const entityId = <?= json_encode($entityId) ?>;
    const token = <?= json_encode($token) ?>;

    const bio = new BiometricClient('<?= $h($appBase) ?>api');

    const tabPattern = document.getElementById('tabPattern');
    const tabWebauthn = document.getElementById('tabWebauthn');
    const tabWebauthnDesc = document.getElementById('tabWebauthnDesc');
    const panelPattern = document.getElementById('panelPattern');
    const panelWebauthn = document.getElementById('panelWebauthn');

    function selectMethod(method) {
        const isPattern = method === 'pattern';
        const isWebauthn = method === 'webauthn';
        tabPattern.classList.toggle('is-last-used', isPattern);
        tabPattern.setAttribute('aria-pressed', isPattern ? 'true' : 'false');
        tabWebauthn.classList.toggle('is-last-used', isWebauthn);
        tabWebauthn.setAttribute('aria-pressed', isWebauthn ? 'true' : 'false');
        panelPattern.style.display = isPattern ? 'block' : 'none';
        panelWebauthn.style.display = isWebauthn ? 'block' : 'none';
    }

    tabPattern.addEventListener('click', () => selectMethod('pattern'));
    tabWebauthn.addEventListener('click', () => {
        if (!tabWebauthn.disabled) {
            selectMethod('webauthn');
        }
    });

    // Cek ketersediaan WebAuthn
    const btnWebauthn = document.getElementById('btnWebauthn');
    if (typeof PublicKeyCredential !== 'undefined' && PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable) {
        PublicKeyCredential.isUserVerifyingPlatformAuthenticatorAvailable().then(ok => {
            if (ok) {
                tabWebauthn.disabled = false;
                btnWebauthn.disabled = false;
                tabWebauthnDesc.textContent = 'Sidik jari / wajah perangkat';
            } else {
                tabWebauthnDesc.textContent = 'Sensor tidak tersedia di perangkat ini';
            }
        }).catch(() => {
            tabWebauthnDesc.textContent = 'Sensor tidak tersedia di perangkat ini';
        });
    } else {
        tabWebauthnDesc.textContent = 'Sensor tidak tersedia di perangkat ini';
    }

    btnWebauthn.addEventListener('click', async () => {
        btnWebauthn.disabled = true;
        if (typeof window.ukmiShowLoadingOverlay === 'function') {
            window.ukmiShowLoadingOverlay('Mendaftarkan data biometrik...');
        }
        try {
            const res = await bio.registerWebauthn(entityType, entityId, token);
            if (res.success) {
                showResult('success', 'Biometrik perangkat berhasil didaftarkan.');
            } else {
                btnWebauthn.disabled = false;
                showResult('error', res.message || 'Pendaftaran biometrik gagal.');
            }
        } catch (err) {
            btnWebauthn.disabled = false;
            showResult('error', 'Terjadi kesalahan: ' + err.message);
        } finally {
            if (typeof window.ukmiHideLoadingOverlay === 'function') {
                window.ukmiHideLoadingOverlay();
            }
        }
    });

    // Pola 3x3
    const grid = document.getElementById('patternGrid');
    const valueEl = document.getElementById('patternValue');
    const btnClear = document.getElementById('btnClearPattern');
    const btnDaftar = document.getElementById('btnDaftar');

    const dots = [];
    for (let i = 1; i <= 9; i++) {
        const dot = document.createElement('div');
        dot.className = 'pattern-dot';
        dot.dataset.index = i;
        dot.innerHTML = '<div class="pattern-index">' + i + '</div>';
        grid.appendChild(dot);
        dots.push(dot);
    }

    let active = [];
    let drawing = false;

    function redraw() {
        dots.forEach(d => {
            const activeIdx = active.includes(d.dataset.index);
            d.classList.toggle('active', activeIdx);
        });
        valueEl.textContent = active.length ? 'Pola: ' + active.join('') : 'Belum ada pola';
        btnDaftar.disabled = active.length < 3;
    }

    function startDraw(e) {
        if (e.target.closest('.pattern-dot')) {
            drawing = true;
            touchDot(e.target.closest('.pattern-dot'));
        }
    }

    function moveDraw(e) {
        if (!drawing) return;
        const pt = e.touches && e.touches[0] ? e.touches[0] : e;
        const dot = document.elementFromPoint(pt.clientX, pt.clientY)?.closest('.pattern-dot');
        if (dot && dot.closest('#patternGrid') === grid) {
            touchDot(dot);
        }
    }

    function endDraw() { drawing = false; }

    function touchDot(dot) {
        const idx = dot.dataset.index;
        if (active.includes(idx)) return;
        active.push(idx);
        redraw();
    }

    grid.addEventListener('mousedown', startDraw);
    grid.addEventListener('mousemove', moveDraw);
    grid.addEventListener('mouseup', endDraw);
    grid.addEventListener('mouseleave', endDraw);
    grid.addEventListener('touchstart', (e) => { e.preventDefault(); startDraw(e); }, { passive: false });
    grid.addEventListener('touchmove', (e) => { e.preventDefault(); moveDraw(e); }, { passive: false });
    grid.addEventListener('touchend', endDraw);
    grid.addEventListener('touchcancel', endDraw);

    btnClear.addEventListener('click', () => {
        active = [];
        redraw();
    });

    btnDaftar.addEventListener('click', async () => {
        const pattern = active.join('');
        if (pattern.length < 3) return;
        btnDaftar.disabled = true;
        if (typeof window.ukmiShowLoadingOverlay === 'function') {
            window.ukmiShowLoadingOverlay('Mendaftarkan pola biometrik...');
        }
        try {
            const res = await bio.registerPattern(entityType, entityId, pattern, token);
            if (res.success) {
                showResult('success', 'Pola 3×3 berhasil didaftarkan.');
            } else {
                btnDaftar.disabled = false;
                showResult('error', res.message || 'Pendaftaran pola gagal.');
            }
        } catch (err) {
            btnDaftar.disabled = false;
            showResult('error', 'Terjadi kesalahan: ' + err.message);
        } finally {
            if (typeof window.ukmiHideLoadingOverlay === 'function') {
                window.ukmiHideLoadingOverlay();
            }
        }
    });

    function showResult(type, message) {
        if (type === 'success') {
            try { localStorage.removeItem('mai_bio_last_method_v1'); } catch (e) {}
            if (window.Modal && typeof Modal.success === 'function') {
                Modal.success(message, 'Pendaftaran Berhasil').then(() => {
                    window.location.href = '<?= $h($basePath) ?>';
                });
            } else {
                window.location.href = '<?= $h($basePath) ?>';
            }
        } else {
            if (window.Modal && typeof Modal.error === 'function') {
                Modal.error(message, 'Pendaftaran Gagal');
            }
        }
    }
});
</script>

</body>
</html>
