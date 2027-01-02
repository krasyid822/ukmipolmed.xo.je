<?php
/**
 * router.php — Router lokal URL bersih untuk `terpadu/tools/lpj`.
 */

declare(strict_types=1);

$uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$base = '/terpadu/tools/lpj';
$rel = str_starts_with($uri, $base) ? substr($uri, strlen($base)) : $uri;
$rel = '/' . ltrim($rel, '/');

// Blokir file internal & storage runtime
if (preg_match('#^/(bootstrap\.php|router\.php|AGENTS\.md|REFERENCE-.*\.md|lib/|storage/)#', $rel)) {
    require_once dirname(__DIR__, 3) . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Sumber daya internal tidak dapat diakses langsung.',
    ]);
}

// Layani aset statis
if (str_starts_with($rel, '/assets/')) {
    $file = __DIR__ . $rel;
    if (is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mimes = [
            'css' => 'text/css; charset=UTF-8',
            'js' => 'application/javascript; charset=UTF-8',
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
        ];
        if (isset($mimes[$ext])) {
            header('Content-Type: ' . $mimes[$ext]);
        }
        readfile($file);
        return true;
    }
}

// Redirect 301 hanya untuk GET *.php
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && preg_match('#^/(index|login|logout|api|export|media)\.php$#', $rel, $m)) {
    $target = $m[1] === 'index' ? $base . '/' : $base . '/' . $m[1];
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    header('Location: ' . $target . ($qs !== '' ? '?' . $qs : ''), true, 301);
    exit;
}

if ($rel === '/' || $rel === '') {
    require __DIR__ . '/index.php';
    return true;
}
if ($rel === '/login' || $rel === '/login/' || $rel === '/login.php') {
    header('Location: /login', true, 301);
    return true;
}
if ($rel === '/logout' || $rel === '/logout/') {
    require __DIR__ . '/logout.php';
    return true;
}
if ($rel === '/api' || $rel === '/api/') {
    require __DIR__ . '/api.php';
    return true;
}
if ($rel === '/export' || $rel === '/export/') {
    require __DIR__ . '/export.php';
    return true;
}
if ($rel === '/media' || $rel === '/media/') {
    require __DIR__ . '/media.php';
    return true;
}

require_once dirname(__DIR__, 3) . '/security_helper.php';
ukmi_respond_error(404, false, [
    'headline' => 'Halaman Tidak Ditemukan',
    'message' => 'Halaman Tool LPJ yang Anda cari tidak tersedia.',
]);
return true;
