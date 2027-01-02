<?php
// Router untuk PHP built-in server (lihat localhost.sh).
// Meniru rewrite di .htaccess: /blog/<slug>, /admin/, /sitemap.xml.

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri = rawurldecode($uri ?: '/');

if (preg_match('#^/blog/arsip/?$#', $uri)) {
    header('Location: /blog', true, 301);
    return true;
}
if (preg_match('#^/blog/([^/]+)/?$#', $uri, $m)) {
    $_GET['slug'] = rawurldecode($m[1]);
    require __DIR__ . '/blog.php';
    return true;
}
if (preg_match('#^/admin/?$#', $uri)) {
    require __DIR__ . '/admin.php';
    return true;
}
if (preg_match('#^/login/?$#', $uri)) {
    require __DIR__ . '/admin.php';
    return true;
}
if (preg_match('#^/logout/?$#', $uri)) {
    require __DIR__ . '/logout.php';
    return true;
}
if (preg_match('#^/menulis/?$#', $uri)) {
    require __DIR__ . '/penulis-panel.php';
    return true;
}
if (preg_match('#^/upload-aplikasi/api/?$#', $uri)) {
    require __DIR__ . '/terpadu/tools/appstore/api.php';
    return true;
}
if (preg_match('#^/upload-aplikasi/([^/]+)/?$#', $uri, $m)) {
    $_GET['app'] = rawurldecode($m[1]);
    require __DIR__ . '/terpadu/tools/appstore/index.php';
    return true;
}
if (preg_match('#^/upload-aplikasi/?$#', $uri)) {
    require __DIR__ . '/terpadu/tools/appstore/index.php';
    return true;
}
if (preg_match('#^/terpadu/tools/appstore(?:/|$)#', $uri)) {
    return (bool) require __DIR__ . '/terpadu/tools/appstore/router.php';
}
if (preg_match('#^/terpadu/tools/lpj(?:/|$)#', $uri)) {
    return (bool) require __DIR__ . '/terpadu/tools/lpj/router.php';
}
if (preg_match('#^/asesmen/?$#', $uri)) {
    require __DIR__ . '/asesmen.php';
    return true;
}
if (preg_match('#^/faq/kotak-saran/umum/?$#', $uri)) {
    $_GET['tab'] = 'umum';
    require __DIR__ . '/kotak-saran.php';
    return true;
}
if (preg_match('#^/faq/kotak-saran/?$#', $uri)) {
    require __DIR__ . '/kotak-saran.php';
    return true;
}
if (preg_match('#^/penulis/?$#', $uri)) {
    $_GET['u'] = 'admin';
    require __DIR__ . '/penulis.php';
    return true;
}
if (preg_match('#^/penulis/([^/]+)/?$#', $uri, $m)) {
    $_GET['u'] = rawurldecode($m[1]);
    require __DIR__ . '/penulis.php';
    return true;
}
if (preg_match('#^/palestina/their-view/?$#', $uri)) {
    require __DIR__ . '/palestina-their-view.php';
    return true;
}
if ($uri === '/sitemap.xml') {
    require __DIR__ . '/sitemap.php';
    return true;
}
if ($uri === '/' || $uri === '') {
    require __DIR__ . '/index.php';
    return true;
}

// Hilangkan ekstensi .php: /index -> /, *.php -> URL tanpa ekstensi.
if (preg_match('#^/index(?:\.php)?/?$#', $uri)) {
    header('Location: /', true, 301);
    return true;
}
if (preg_match('#^/([A-Za-z0-9_-]+)\.php$#', $uri, $m)) {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
        header('Location: /' . $m[1] . ($qs !== '' ? '?' . $qs : ''), true, 301);
        return true;
    }
    if (is_file(__DIR__ . '/' . $m[1] . '.php')) {
        require __DIR__ . '/' . $m[1] . '.php';
        return true;
    }
}

// Petakan URL tanpa ekstensi ke file .php yang sesuai.
if (preg_match('#^/([A-Za-z0-9_-]+)/?$#', $uri, $m) && is_file(__DIR__ . '/' . $m[1] . '.php')) {
    require __DIR__ . '/' . $m[1] . '.php';
    return true;
}

$renderError = static function (int $status, string $message = ''): bool {
    http_response_code($status);
    if ($message !== '') {
        $_GET['code'] = $message;
    } else {
        unset($_GET['code']);
    }
    require __DIR__ . '/error.php';
    return true;
};

// Blokir path internal & sensitif agar meniru .htaccess di server lokal.
if (
    preg_match('#^/(?:\.backups|\.store|seo-cache)(?:/|$)#', $uri)
    || preg_match('#^/components/.*\.php$#i', $uri)
    || preg_match('#^/(store|data_store|assessments_store|kotak_saran_store|s3_helper|s3_gc_helper|hosting_storage_helper|seo_cache|seo_corrector_helper|maintenance_guard|security_helper|authors_helper|assessments_helper|shortcut_migration|biodata_helper)(?:\.php)?/?$#', $uri)
) {
    return $renderError(404, 'Apekah tak de siape siape (404)');
}

if (
    preg_match('#^/(?!\.well-known(?:/|$))\.#', $uri)
    || preg_match('#^/(?:data|insights|kotak_saran|default|authors|assessments)\.json$#i', $uri)
    || preg_match('#^/(?:s3_config\.php|AGENTS\.md|TEMUAN\.txt|readme\.md|router\.php)$#i', $uri)
    || preg_match('#\.sh$#i', $uri)
) {
    return $renderError(403, 'Waduh ga boleh masuk (403)');
}

$path = __DIR__ . $uri;
if (is_file($path)) {
    return false;
}

// Folder modul di subdirektori (mis. /terpadu/.../master/) → index.php.
if (is_dir($path)) {
    $index = rtrim($path, '/') . '/index.php';
    if (is_file($index)) {
        if (!str_ends_with($uri, '/')) {
            header('Location: ' . $uri . '/', true, 301);
            return true;
        }
        require $index;
        return true;
    }
    return $renderError(403, 'Waduh ga boleh masuk (403)');
}

// URL bersih di subdirektori (mis. /terpadu/.../master/tambah-mentor).
if (is_file($path . '.php')) {
    require $path . '.php';
    return true;
}

return $renderError(404, 'Apekah tak de siape siape (404)');
