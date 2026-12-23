<?php
/**
 * clear-cache.php — Bersihkan Cache PHP (OPcache) & Asset Browser
 *
 * Akses lewat browser hanya untuk Super Admin yang sudah login
 * (diproteksi oleh AdminAuth::guardSuperAdmin()).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\AdminAuth;

AdminAuth::guardSuperAdmin();

header('Content-Type: text/html; charset=utf-8');

echo '<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"><title>Clear Cache</title>
<style>body{font-family:sans-serif;background:#0f172a;color:#f8fafc;padding:24px;}
.card{background:#1e293b;border:1px solid #334155;border-radius:12px;padding:24px;max-width:600px;margin:0 auto;}
.ok{color:#34d399;font-weight:700;} .err{color:#fca5a5;font-weight:700;}
code{background:#0b1120;padding:2px 6px;border-radius:4px;}</style>
</head><body><div class="card">';

$cleared = [];
$errors = [];

// 1. OPcache reset
if (function_exists('opcache_reset')) {
    try {
        opcache_reset();
        $cleared[] = 'OPcache (bytecode)';
    } catch (\Throwable $e) {
        $errors[] = 'OPcache: ' . $e->getMessage();
    }
} else {
    $cleared[] = 'OPcache (tidak tersedia, dilewati)';
}

// 2. OPcache invalidate semua file yang relevan (jika reset tidak cukup)
$files = glob(__DIR__ . '/*.php') ?: [];
foreach (glob(__DIR__ . '/src/*.php') ?: [] as $f) $files[] = $f;
foreach (glob(__DIR__ . '/master/*.php') ?: [] as $f) $files[] = $f;
foreach (glob(__DIR__ . '/public/assets/js/*.js') ?: [] as $f) $files[] = $f;
foreach (glob(__DIR__ . '/public/assets/css/*.css') ?: [] as $f) $files[] = $f;

if (function_exists('opcache_invalidate')) {
    foreach ($files as $f) {
        try { opcache_invalidate($f, true); } catch (\Throwable $e) {}
    }
    $cleared[] = 'OPcache invalidate (' . count($files) . ' berkas)';
}

// 3. Realpath cache clear (PHP 5.3+)
if (function_exists('realpath_cache_clear')) {
    try {
        realpath_cache_clear();
        $cleared[] = 'Realpath cache';
    } catch (\Throwable $e) {
        $errors[] = 'Realpath cache: ' . $e->getMessage();
    }
}

echo '<h2 class="ok">Cache Dibersihkan</h2>';
echo '<ul>';
foreach ($cleared as $c) echo '<li class="ok">✓ ' . htmlspecialchars($c) . '</li>';
echo '</ul>';

if ($errors) {
    echo '<h3 class="err">Gagal:</h3><ul>';
    foreach ($errors as $e) echo '<li class="err">✕ ' . htmlspecialchars($e) . '</li>';
    echo '</ul>';
}

echo '<p>Saran: Buka halaman aplikasi dalam mode <b>Incognito/Private</b> atau tekan <b>Ctrl + Shift + R</b> (hard refresh) agar CSS/JS browser tidak pakai cache lama.</p>';
echo '<p>Untuk development, tambahkan parameter versi pada file CSS/JS (contoh: <code>style.css?v=2</code>) atau gunakan mode incognito.</p>';
echo '</div></body></html>';
