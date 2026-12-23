<?php
/**
 * regenerate-poster.php — Buat ulang thumbnail (poster) video lama.
 *
 * Khusus Admin penuh. Browser mengambil frame terang dari tiap video
 * (lewat endpoint media) dan mengompresnya langsung di browser menjadi
 * dua format: AVIF/WebP (thumbnail web) dan JPEG (cadangan bot WhatsApp/OG).
 * Server hanya memvalidasi dan menyimpannya ke storage serta memperbarui
 * pointer (tanpa pemrosesan GD di server).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\Config;
use Mentoring\S3Client;
use Mentoring\Storage;

AdminAuth::guardSuperAdmin();

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
$appBase = mentoring_base_path(__DIR__);
$dokFolder = Config::get('storage.folders.dokumentasi', 'dokumentasi/');

$isVideoPointer = static function (array $p): bool {
    $path = trim((string)($p['dokumentasi_path'] ?? ''));
    if ($path === '') return false;
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
    return in_array($ext, ['mp4', 'webm'], true) || (($p['dokumentasi_type'] ?? '') === 'video');
};

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    header('Content-Type: application/json; charset=utf-8');
    @set_time_limit(180);
    @ignore_user_abort(true);
    @ini_set('display_errors', '0');
    register_shutdown_function(static function (): void {
        $e = error_get_last();
        if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
            }
            while (ob_get_level() > 0) @ob_end_clean();
            echo json_encode(['ok' => false, 'error' => 'Fatal: ' . $e['message']]);
        }
    });
    $fail = static function (int $code, string $msg): void {
        http_response_code($code);
        echo json_encode(['ok' => false, 'error' => $msg]);
        exit;
    };
    if (!AdminAuth::verifyCsrfToken()) $fail(403, 'Token CSRF tidak valid.');

    $id = trim((string)($_POST['id'] ?? ''));
    $pointer = $id !== '' ? Storage::findPointer('laporan', $id) : null;
    if ($pointer === null || !$isVideoPointer($pointer)) $fail(404, 'Laporan video tidak ditemukan.');

    $extMap = ['image/avif' => 'avif', 'image/webp' => 'webp', 'image/jpeg' => 'jpg'];
    $decodePoster = static function (string $b64, array $allowedMimes) use ($extMap): ?array {
        $alt = implode('|', array_map(static fn(string $m): string => preg_quote($m, '/'), $allowedMimes));
        if (!preg_match('/^data:(' . $alt . ');base64,(.+)$/', $b64, $m)) {
            return null;
        }
        $mime = $m[1];
        $raw = base64_decode($m[2], true);
        if ($raw === false || $raw === '' || strlen($raw) > 2 * 1024 * 1024) {
            return null;
        }
        $validMagic = match ($mime) {
            'image/jpeg' => str_starts_with($raw, "\xFF\xD8\xFF"),
            'image/webp' => strlen($raw) >= 12 && substr($raw, 0, 4) === 'RIFF' && substr($raw, 8, 4) === 'WEBP',
            'image/avif' => strlen($raw) >= 12 && substr($raw, 4, 4) === 'ftyp',
            default => false,
        };
        if (!$validMagic) {
            return null;
        }
        return ['mime' => $mime, 'ext' => $extMap[$mime], 'raw' => $raw];
    };

    $jpg = $decodePoster((string)($_POST['poster_jpg'] ?? ''), ['image/jpeg']);
    if ($jpg === null) $fail(422, 'Format poster JPEG tidak valid, rusak, atau terlalu besar.');

    $rawPrimary = (string)($_POST['poster'] ?? '');
    $primary = null;
    if ($rawPrimary !== '') {
        $primary = $decodePoster($rawPrimary, ['image/avif', 'image/webp']);
        if ($primary === null) $fail(422, 'Format poster modern tidak valid, rusak, atau terlalu besar.');
    }

    $s3 = new S3Client();
    $jpgPath = $dokFolder . $id . '.jpg';
    if (!$s3->putObject($jpgPath, $jpg['raw'], 'image/jpeg', false)) {
        $fail(500, 'Gagal menyimpan poster JPEG.');
    }
    $posterPath = $jpgPath;
    $format = 'jpg';
    if ($primary !== null) {
        $modernPath = $dokFolder . $id . '.' . $primary['ext'];
        if (!$s3->putObject($modernPath, $primary['raw'], $primary['mime'], false)) {
            $fail(500, 'Gagal menyimpan poster ' . strtoupper($primary['ext']) . '.');
        }
        $posterPath = $modernPath;
        $format = $primary['ext'];
    }

    $saved = Storage::savePointer('laporan', [
        'id' => $id,
        'dokumentasi_poster_path' => $posterPath,
        'updated_at' => (string)($pointer['updated_at'] ?? date('c')),
    ]);
    if (!$saved) $fail(500, 'Gagal memperbarui pointer.');

    echo json_encode(['ok' => true, 'poster' => $posterPath, 'format' => $format]);
    exit;
}

$videos = [];
foreach (Storage::getPointers('laporan') as $p) {
    if (!is_array($p) || empty($p['id']) || !$isVideoPointer($p)) continue;
    $poster = trim((string)($p['dokumentasi_poster_path'] ?? ''));
    $posterExt = strtolower(pathinfo($poster, PATHINFO_EXTENSION));
    $videos[] = [
        'id' => (string)$p['id'],
        'nama_tim' => (string)($p['nama_tim'] ?? ''),
        'tanggal' => (string)($p['tanggal'] ?? ''),
        'src' => $appBase . 'media?key=' . rawurlencode((string)$p['dokumentasi_path']),
        'poster' => $poster,
        'ext' => strtoupper($posterExt),
        'is_modern' => in_array($posterExt, ['avif', 'webp'], true),
    ];
}
$csrf = AdminAuth::csrfToken();
$endpoint = $appBase . 'regenerate-poster';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<script>try{var _t=localStorage.getItem('ukmi-theme');if(_t==='light'||_t==='dark')document.documentElement.setAttribute('data-theme',_t);}catch(e){}</script>
<title>Buat Ulang Thumbnail Video</title>
<style>
body{font-family:sans-serif;background:#0f172a;color:#f8fafc;padding:24px;}
.card{background:#1e293b;border:1px solid #334155;border-radius:12px;padding:24px;max-width:760px;margin:0 auto;}
table{width:100%;border-collapse:collapse;margin:16px 0;font-size:.9rem;}
td,th{padding:8px;border-bottom:1px solid #334155;text-align:left;}
button{background:#0284c7;color:#fff;border:0;border-radius:8px;padding:10px 18px;font-weight:600;cursor:pointer;}
button:disabled{opacity:.5;cursor:default;}
.controls{display:flex;align-items:center;gap:12px;flex-wrap:wrap;}
.mode-toggle{display:inline-flex;border:1px solid #334155;border-radius:8px;overflow:hidden;}
.mode-toggle button{background:transparent;color:#cbd5e1;border-radius:0;padding:8px 14px;font-weight:600;font-size:.85rem;}
.mode-toggle button.active{background:#0284c7;color:#fff;}
.ok{color:#34d399;font-weight:700;} .err{color:#fca5a5;font-weight:700;}
[data-theme="light"] .mode-toggle{border-color:rgba(15,23,42,.18);}
[data-theme="light"] .mode-toggle button{color:#334155;background:transparent;}
[data-theme="light"] .mode-toggle button.active{background:#0369a1;color:#fff;}
[data-theme="light"] body{background:#f1f5f9;color:#0f172a;}
[data-theme="light"] .card{background:#ffffff;border-color:rgba(15,23,42,.14);box-shadow:0 4px 18px rgba(15,23,42,.06);}
[data-theme="light"] td,[data-theme="light"] th{border-bottom-color:rgba(15,23,42,.12);}
[data-theme="light"] th{color:#334155;background:#f8fafc;}
[data-theme="light"] button{background:#0369a1;color:#fff;}
[data-theme="light"] button:hover:not(:disabled){background:#075985;}
[data-theme="light"] .ok{color:#047857;}
[data-theme="light"] .err{color:#b91c1c;}
</style>
</head>
<body>
<div class="card">
    <h2>Buat Ulang Thumbnail Video</h2>
    <p>Ditemukan <b><?= count($videos) ?></b> laporan video. Proses berjalan di browser Anda; biarkan halaman tetap terbuka.</p>
    <table>
        <thead><tr><th>ID Laporan</th><th>Tanggal</th><th>Thumbnail</th><th>Status</th></tr></thead>
        <tbody id="rows">
        <?php foreach ($videos as $v): ?>
            <tr data-id="<?= $h($v['id']) ?>" data-src="<?= $h($v['src']) ?>" data-modern="<?= $v['is_modern'] ? '1' : '0' ?>" data-ext="<?= $h($v['ext']) ?>">
                <td><a href="<?= $h($appBase . 'view?id=' . rawurlencode($v['id'])) ?>" target="_blank" rel="noopener" style="color:inherit;text-decoration:underline;"><?= $h($v['id']) ?></a></td>
                <td><?= $h($v['tanggal']) ?></td>
                <td><?= $v['poster'] === '' ? 'Belum ada' : $h($v['ext']) ?></td>
                <td class="st"><?= $v['is_modern'] ? 'Lewati (sudah ' . $h($v['ext']) . ')' : 'Menunggu' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="controls">
        <button type="button" id="btnRun" <?= $videos === [] ? 'disabled' : '' ?>>Mulai Proses</button>
        <div class="mode-toggle" role="group" aria-label="Filter tampilan tabel">
            <button type="button" class="mode-btn active" data-mode="unprocessed" aria-pressed="true">Unprocessed</button>
            <button type="button" class="mode-btn" data-mode="all" aria-pressed="false">All</button>
        </div>
    </div>
</div>
<script>
(function () {
    var endpoint = <?= json_encode($endpoint) ?>;
    var csrf = <?= json_encode($csrf) ?>;
    var btn = document.getElementById('btnRun');
    var modeBtns = document.querySelectorAll('.mode-btn');
    var mode = 'unprocessed';

    function applyFilter() {
        var rows = document.querySelectorAll('#rows tr');
        for (var i = 0; i < rows.length; i++) {
            var tr = rows[i];
            tr.style.display = (mode === 'unprocessed' && tr.dataset.modern === '1') ? 'none' : '';
        }
    }

    for (var m = 0; m < modeBtns.length; m++) {
        modeBtns[m].addEventListener('click', function () {
            mode = this.dataset.mode;
            for (var j = 0; j < modeBtns.length; j++) {
                var active = modeBtns[j] === this;
                modeBtns[j].classList.toggle('active', active);
                modeBtns[j].setAttribute('aria-pressed', active ? 'true' : 'false');
            }
            applyFilter();
        });
    }
    applyFilter();

    function encodeCanvas(cv) {
        var jpg = cv.toDataURL('image/jpeg', 0.8);
        var primary = '';
        try {
            var avif = cv.toDataURL('image/avif', 0.55);
            if (avif && avif.indexOf('data:image/avif;') === 0) {
                primary = avif;
            } else {
                var webp = cv.toDataURL('image/webp', 0.78);
                if (webp && webp.indexOf('data:image/webp;') === 0) primary = webp;
            }
        } catch (e) {
            try {
                var webpFallback = cv.toDataURL('image/webp', 0.78);
                if (webpFallback && webpFallback.indexOf('data:image/webp;') === 0) primary = webpFallback;
            } catch (e2) {}
        }
        return { primary: primary, jpg: jpg };
    }
    function brightness(canvas) {
        var t = document.createElement('canvas');
        t.width = 32; t.height = 32;
        var c = t.getContext('2d', { willReadFrequently: true });
        c.drawImage(canvas, 0, 0, 32, 32);
        var d = c.getImageData(0, 0, 32, 32).data, s = 0;
        for (var i = 0; i < d.length; i += 4) s += (d[i] + d[i + 1] + d[i + 2]) / 3;
        return s / 1024;
    }
    function once(el, ev, ms) {
        return new Promise(function (res) {
            var done = function () { el.removeEventListener(ev, done); res(); };
            el.addEventListener(ev, done);
            setTimeout(done, ms);
        });
    }
    async function grab(src) {
        var r = await fetch(src, { credentials: 'same-origin' });
        if (!r.ok) throw new Error('Gagal unduh video (HTTP ' + r.status + ')');
        var blob = await r.blob();
        var blobUrl = URL.createObjectURL(blob);
        var v = document.createElement('video');
        v.muted = true; v.playsInline = true; v.preload = 'auto';
        v.style.cssText = 'position:fixed;left:0;top:0;width:320px;height:180px;opacity:.01;pointer-events:none;z-index:-1;';
        v.src = blobUrl;
        document.body.appendChild(v);
        try {
            await new Promise(function (resolve, reject) {
                var done = false;
                var timer = setTimeout(function () {
                    if (done) return;
                    done = true;
                    resolve();
                }, 20000);
                var ok = function () {
                    if (done) return;
                    done = true;
                    clearTimeout(timer);
                    resolve();
                };
                var fail = function () {
                    if (done) return;
                    done = true;
                    clearTimeout(timer);
                    reject(new Error(v.error ? 'Video tidak dapat diputar (kode ' + v.error.code + ')' : 'Video gagal dimuat'));
                };
                v.addEventListener('loadeddata', ok, { once: true });
                v.addEventListener('loadedmetadata', ok, { once: true });
                v.addEventListener('error', fail, { once: true });
            });
            if (!(v.videoWidth > 0 && v.videoHeight > 0)) throw new Error('Metadata video gagal dibaca');
            var w = v.videoWidth || 640, h = v.videoHeight || 360;
            if (w > 960) { h = Math.round(h * 960 / w); w = 960; }
            var cv = document.createElement('canvas');
            cv.width = w; cv.height = h;
            var ctx = cv.getContext('2d', { willReadFrequently: true });
            var best = -1, bestRes = null;
            var hasFiniteDuration = v.duration && isFinite(v.duration) && v.duration > 0;
            var targets = hasFiniteDuration
                ? [0.1, 0.25, 0.4, 0.55, 0.7, 0.85].map(function (f) { return Math.max(v.duration * f, 0.1); })
                : [0.5, 1.5, 3];
            for (var i = 0; i < targets.length; i++) {
                var seek = once(v, 'seeked', 3000);
                try { v.currentTime = targets[i]; } catch (e) {}
                await seek;
                try { await v.play(); } catch (e) {}
                await new Promise(function (res) {
                    if (v.requestVideoFrameCallback) v.requestVideoFrameCallback(function () { res(); });
                    setTimeout(res, 400);
                });
                v.pause();
                ctx.drawImage(v, 0, 0, w, h);
                var b = brightness(cv);
                if (b > best) { best = b; bestRes = encodeCanvas(cv); }
                if (b >= 25) break;
            }
            if (!bestRes) {
                ctx.drawImage(v, 0, 0, w, h);
                bestRes = encodeCanvas(cv);
            }
            return bestRes;
        } finally {
            v.remove();
            URL.revokeObjectURL(blobUrl);
        }
    }

    btn.addEventListener('click', async function () {
        btn.disabled = true;
        try {
            var rows = document.querySelectorAll('#rows tr');
            for (var i = 0; i < rows.length; i++) {
                var tr = rows[i], st = tr.querySelector('.st');
                if (tr.dataset.modern === '1' || tr.dataset.done === '1') continue;
                st.textContent = 'Memproses...';
                try {
                    var res = await grab(tr.dataset.src);
                    var fd = new FormData();
                    fd.append('id', tr.dataset.id);
                    fd.append('_csrf', csrf);
                    if (res.primary) fd.append('poster', res.primary);
                    fd.append('poster_jpg', res.jpg);
                    var resp = await fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
                    var txt = await resp.text();
                    var data;
                    try { data = JSON.parse(txt); } catch (pe) {
                        throw new Error('HTTP ' + resp.status + ' (server timeout/error); klik Mulai Proses lagi untuk melanjutkan');
                    }
                    if (!data.ok) throw new Error(data.error || 'Gagal');
                    tr.dataset.done = '1';
                    tr.dataset.modern = (data.format === 'avif' || data.format === 'webp') ? '1' : '0';
                    tr.dataset.ext = data.format.toUpperCase();
                    st.className = 'st ok';
                    st.textContent = 'Selesai (' + data.format.toUpperCase() + ')';
                } catch (e) {
                    st.className = 'st err';
                    st.textContent = 'Gagal: ' + e.message;
                }
            }
        } finally {
            btn.disabled = false;
        }
    });
})();
</script>
</body>
</html>
