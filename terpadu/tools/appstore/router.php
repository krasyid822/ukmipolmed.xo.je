<?php
/**
 * router.php — Router lokal untuk `php -S` (pengujian URL bersih).
 */

declare(strict_types=1);

$uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$base = '/terpadu/tools/appstore';

if (str_starts_with($uri, $base)) {
    $rel = substr($uri, strlen($base));
} else {
    $rel = $uri;
}
$rel = '/' . ltrim($rel, '/');

// Blokir file internal
if (preg_match('#^/(bootstrap\.php|router\.php|AGENTS\.md|FOR-MAIN-PROJECT\.md|lib/)#', $rel)) {
    http_response_code(403);
    exit('Forbidden');
}

// Layani file statis di /assets/
if (str_starts_with($rel, '/assets/')) {
    $file = __DIR__ . $rel;
    if (is_file($file)) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mimes = ['css' => 'text/css; charset=UTF-8', 'js' => 'application/javascript; charset=UTF-8', 'svg' => 'image/svg+xml'];
        if (isset($mimes[$ext])) {
            header('Content-Type: ' . $mimes[$ext]);
        }
        readfile($file);
        return true;
    }
}

// Redirect 301 untuk GET *.php
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && preg_match('#^/(index|detail|dashboard|api|asset)\.php$#', $rel, $m)) {
    $target = $m[1] === 'index' ? $base . '/' : $base . '/' . $m[1];
    header('Location: ' . $target, true, 301);
    exit;
}

if ($rel === '/' || $rel === '') {
    require __DIR__ . '/index.php';
    return true;
}
if ($rel === '/login' || $rel === '/login/' || $rel === '/login.php') {
    header('Location: /login', true, 301);
    exit;
}
if ($rel === '/dashboard' || $rel === '/dashboard/') {
    require __DIR__ . '/dashboard.php';
    return true;
}
if ($rel === '/asset' || $rel === '/asset/') {
    require __DIR__ . '/asset.php';
    return true;
}
if ($rel === '/api' || $rel === '/api/') {
    require __DIR__ . '/api.php';
    return true;
}
if (preg_match('#^/app/([a-zA-Z0-9_-]+)/?$#', $rel, $m)) {
    $_GET['slug'] = $m[1];
    require __DIR__ . '/detail.php';
    return true;
}
if (preg_match('#^/api/([a-zA-Z0-9_-]+)/?$#', $rel, $m)) {
    $_GET['action'] = $m[1];
    require __DIR__ . '/api.php';
    return true;
}

http_response_code(404);
echo 'Not Found';
return true;
