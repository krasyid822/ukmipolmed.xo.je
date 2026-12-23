<?php
/**
 * regenerate-poster.php — Buat ulang thumbnail (poster) video lama.
 *
 * Khusus Admin penuh. Browser mengambil frame terang dari tiap video
 * (lewat endpoint media), lalu server mengompres ke JPEG (cadangan OG)
 * dan AVIF (thumbnail web), menyimpannya ke storage, dan memperbarui pointer.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\Config;
use Mentoring\ImageProcessor;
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

    $b64 = (string)($_POST['poster'] ?? '');
    if (!preg_match('/^data:image\/[a-zA-Z0-9+.-]+;base64,(.+)$/', $b64, $m)) $fail(422, 'Poster tidak valid.');
    $raw = base64_decode($m[1], true);
    if ($raw === false || $raw === '' || strlen($raw) > 4 * 1024 * 1024) $fail(422, 'Poster rusak atau terlalu besar.');

    $src = @imagecreatefromstring($raw);
    if (!$src) $fail(422, 'Gagal memproses poster.');
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw > 1280) {
        $scaled = imagescale($src, 1280);
        if ($scaled) { imagedestroy($src); $src = $scaled; }
    }
    ob_start();
    imagejpeg($src, null, 78);
    $jpg = (string)ob_get_clean();
    if ($jpg === '') $fail(500, 'Kompresi poster gagal.');

    $avif = '';
    if (function_exists('imageavif')) {
        $av = imagesx($src) > 960 ? imagescale($src, 960) : $src;
        ob_start();
        $ok = @imageavif($av, null, 45, 9);
        $out = (string)ob_get_clean();
        if ($ok) $avif = $out;
    }
    imagedestroy($src);

    $s3 = new S3Client();
    $jpgPath = $dokFolder . $id . '.jpg';
    if (!$s3->putObject($jpgPath, $jpg, 'image/jpeg', false)) $fail(500, 'Gagal menyimpan JPEG.');
    $posterPath = $jpgPath;
    if ($avif !== '') {
        $avifPath = $dokFolder . $id . '.avif';
        if ($s3->putObject($avifPath, $avif, 'image/avif', false)) $posterPath = $avifPath;
    }

    $saved = Storage::savePointer('laporan', [
        'id' => $id,
        'dokumentasi_poster_path' => $posterPath,
        'updated_at' => (string)($pointer['updated_at'] ?? date('c')),
    ]);
    if (!$saved) $fail(500, 'Gagal memperbarui pointer.');

    echo json_encode(['ok' => true, 'poster' => $posterPath, 'format' => $posterPath === ($dokFolder . $id . '.avif') ? 'avif' : 'jpg']);
    exit;
}

$videos = [];
foreach (Storage::getPointers('laporan') as $p) {
    if (!is_array($p) || empty($p['id']) || !$isVideoPointer($p)) continue;
    $poster = trim((string)($p['dokumentasi_poster_path'] ?? ''));
    $videos[] = [
        'id' => (string)$p['id'],
        'nama_tim' => (string)($p['nama_tim'] ?? ''),
        'tanggal' => (string)($p['tanggal'] ?? ''),
        'src' => $appBase . 'media?key=' . rawurlencode((string)$p['dokumentasi_path']),
        'poster' => $poster,
        'is_avif' => strtolower(pathinfo($poster, PATHINFO_EXTENSION)) === 'avif',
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
.ok{color:#34d399;font-weight:700;} .err{color:#fca5a5;font-weight:700;}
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
        <thead><tr><th>Tim</th><th>Tanggal</th><th>Thumbnail</th><th>Status</th></tr></thead>
        <tbody id="rows">
        <?php foreach ($videos as $v): ?>
            <tr data-id="<?= $h($v['id']) ?>" data-src="<?= $h($v['src']) ?>">
                <td><?= $h($v['nama_tim']) ?></td>
                <td><?= $h($v['tanggal']) ?></td>
                <td><?= $v['poster'] === '' ? 'Belum ada' : ($v['is_avif'] ? 'AVIF' : 'JPEG') ?></td>
                <td class="st"><?= $v['is_avif'] ? 'Lewati (sudah AVIF)' : 'Menunggu' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <button type="button" id="btnRun" <?= $videos === [] ? 'disabled' : '' ?>>Mulai Proses</button>
</div>
<script>
(function () {
    var endpoint = <?= json_encode($endpoint) ?>;
    var csrf = <?= json_encode($csrf) ?>;
    var btn = document.getElementById('btnRun');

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
        var v = document.createElement('video');
        v.muted = true; v.playsInline = true; v.preload = 'auto';
        v.style.cssText = 'position:fixed;left:0;top:0;width:320px;height:180px;opacity:.01;pointer-events:none;z-index:-1;';
        v.src = src;
        document.body.appendChild(v);
        try {
            await once(v, 'loadedmetadata', 15000);
            if (!v.duration || !isFinite(v.duration)) throw new Error('Metadata video gagal dibaca');
            var w = v.videoWidth || 640, h = v.videoHeight || 360;
            if (w > 1280) { h = Math.round(h * 1280 / w); w = 1280; }
            var cv = document.createElement('canvas');
            cv.width = w; cv.height = h;
            var ctx = cv.getContext('2d', { willReadFrequently: true });
            var best = -1, bestUrl = '';
            var fr = [0.1, 0.25, 0.4, 0.55, 0.7, 0.85];
            for (var i = 0; i < fr.length; i++) {
                var seek = once(v, 'seeked', 3000);
                v.currentTime = Math.max(v.duration * fr[i], 0.1);
                await seek;
                try { await v.play(); } catch (e) {}
                await new Promise(function (r) {
                    if (v.requestVideoFrameCallback) v.requestVideoFrameCallback(function () { r(); });
                    setTimeout(r, 400);
                });
                v.pause();
                ctx.drawImage(v, 0, 0, w, h);
                var b = brightness(cv);
                if (b > best) { best = b; bestUrl = cv.toDataURL('image/jpeg', 0.8); }
                if (b >= 25) break;
            }
            return bestUrl;
        } finally {
            v.remove();
        }
    }

    btn.addEventListener('click', async function () {
        btn.disabled = true;
        var rows = document.querySelectorAll('#rows tr');
        for (var i = 0; i < rows.length; i++) {
            var tr = rows[i], st = tr.querySelector('.st');
            if (st.textContent.indexOf('Lewati') === 0 || st.textContent.indexOf('Selesai') === 0) continue;
            st.textContent = 'Memproses...';
            try {
                var poster = await grab(tr.dataset.src);
                var fd = new FormData();
                fd.append('id', tr.dataset.id);
                fd.append('_csrf', csrf);
                fd.append('poster', poster);
                var resp = await fetch(endpoint, { method: 'POST', body: fd, credentials: 'same-origin' });
                var txt = await resp.text();
                var data;
                try { data = JSON.parse(txt); } catch (pe) {
                    throw new Error('HTTP ' + resp.status + ' (server timeout/error); klik Mulai Proses lagi untuk melanjutkan');
                }
                if (!data.ok) throw new Error(data.error || 'Gagal');
                st.className = 'st ok';
                st.textContent = 'Selesai (' + data.format.toUpperCase() + ')';
            } catch (e) {
                st.className = 'st err';
                st.textContent = 'Gagal: ' + e.message;
            }
        }
        btn.disabled = false;
    });
})();
</script>
</body>
</html>
