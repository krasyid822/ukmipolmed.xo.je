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
    http_response_code(400);
    $h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Link Tidak Valid</title>
        <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=4">
    </head>
    <body>
    <?php mentoring_loading_overlay(); ?>
    <div class="container" style="max-width: 480px; margin: 60px auto;">
        <div class="card" style="border-color: #7f1d1d;">
            <h3 class="card-title" style="color: #f87171;">Link Tidak Valid</h3>
            <p style="color: var(--text-muted);">Link pendaftaran biometrik tidak valid, sudah kedaluwarsa, atau sudah digunakan.</p>
            <a href="<?= $h($appBase) ?>" class="btn-action">Kembali ke Form Pelaporan</a>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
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
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=9">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/biometric.css?v=8">
    <style>
        .webauthn-btn { width: 100%; padding: 14px; border-radius: 10px; border: 2px dashed #334155; background: #0b1120; color: #cbd5e1; font-size: 0.9rem; font-weight: 600; font-family: inherit; cursor: pointer; margin-bottom: 10px; transition: all 0.2s; }
        .webauthn-btn:not(:disabled):hover { border-color: #38bdf8; color: #38bdf8; background: rgba(56, 189, 248, 0.08); }
        .webauthn-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .hint { font-size: 0.82rem; color: var(--text-muted); margin-top: 8px; }
        .expires { font-size: 0.78rem; color: #94a3b8; margin-top: 12px; }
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

        <span class="setup-badge">Link sekali pakai • berlaku hingga <?= $h(date('d M Y H:i', strtotime($setup['expires_at']))) ?> WIB</span>

        <div class="card setup-card">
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
                <button type="button" class="submit-btn" id="btnClearPattern" style="padding: 8px 14px; font-size: 0.82rem; margin-top: 8px;">Hapus Pola</button>
                <p class="hint">Gambar pola dengan menggabungkan minimal 3 titik. Pola ini akan dijadikan kunci verifikasi.</p>
                <div style="margin-top: 18px;">
                    <button type="button" class="submit-btn" id="btnDaftar" disabled>
                        Daftarkan Pola 3×3
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="<?= $h($appBase) ?>public/assets/js/modal.js?v=2"></script>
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
