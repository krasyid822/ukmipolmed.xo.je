<?php
/**
 * router.php — Router lokal untuk PHP Built-in Server
 * Mengarahkan URL tanpa ekstensi .php ke berkas .php yang bersangkutan,
 * serta me-redirect URL yang mengandung .php ke versi bersih.
 */

$rawUri = $_SERVER['REQUEST_URI'];
$parsed = parse_url($rawUri);
$uri = $parsed['path'];
$queryString = isset($parsed['query']) ? '?' . $parsed['query'] : '';

// 1. Bersihkan bila tidak sengaja mengetik /index.php atau /index
if (preg_match('#^(.*/)?index(?:\.php)?$#i', $uri, $matches)) {
    $cleanPath = $matches[1] ?? '/';
    header('Location: ' . $cleanPath . $queryString, true, 301);
    exit;
}

// 2. Bersihkan jika tidak sengaja mengetik ekstensi .php (misal: /view.php -> /view)
if (str_ends_with(strtolower($uri), '.php')) {
    $cleanUri = substr($uri, 0, -4);
    header('Location: ' . $cleanUri . $queryString, true, 301);
    exit;
}

$path = __DIR__ . $uri;

// 3. Pastikan direktori selalu diakses dengan garis miring di akhir
if (is_dir($path) && !str_ends_with($uri, '/')) {
    header('Location: ' . $uri . '/' . $queryString, true, 301);
    exit;
}

// 4. Jika file statis memang ada (CSS, JS, gambar, dll.)
if ($uri !== '/' && file_exists($path) && !is_dir($path)) {
    return false;
}

// 5. Jika ada file .php yang cocok dengan URL bersih
if (file_exists($path . '.php')) {
    require $path . '.php';
    return true;
}

// 6. Jika request root / atau direktori dengan index.php
if (is_dir($path) && file_exists(rtrim($path, '/') . '/index.php')) {
    require rtrim($path, '/') . '/index.php';
    return true;
}

// Fallback 404
http_response_code(404);
$errorPage = dirname(__DIR__, 3) . '/error.php';
if (is_file($errorPage)) {
    $_GET['code'] = '404';
    require $errorPage;
} else {
    echo '404 Not Found';
}
return true;
