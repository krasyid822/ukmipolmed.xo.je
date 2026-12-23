<?php
/**
 * lib/Layout.php — Layout HTML bersama (SEO, Loading Overlay, Modal UI, Bug Report).
 */

declare(strict_types=1);

namespace AppStore;

class Layout {
    /**
     * @param array{title?:string,description?:string,canonical?:string,json_ld?:array<string,mixed>|null,og_type?:string} $meta
     */
    public static function header(array $meta = []): void {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
        $title = (string)($meta['title'] ?? 'AppStore UKMI Polmed — Repositori Aplikasi Lintas Platform');
        $desc = (string)($meta['description'] ?? 'Temukan dan unduh aplikasi Android, iOS, Windows, macOS, dan Linux karya pengembang UKMI Polmed.');
        $canonical = (string)($meta['canonical'] ?? appstore_absolute_url('/'));
        $ogType = (string)($meta['og_type'] ?? 'website');
        $jsonLd = $meta['json_ld'] ?? null;
        $owner = appstore_current_owner();
        $csrf = appstore_csrf_token();
        $base = APPSTORE_BASE_URL;
        $ver = APPSTORE_ASSET_VER;
        $reqPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '');
        $scriptName = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $isDashboard = ($scriptName === 'dashboard.php') || (bool)preg_match('#/dashboard/?$#', $reqPath);
        $isCatalog = !$isDashboard;
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= appstore_e($title) ?></title>
    <meta name="description" content="<?= appstore_e($desc) ?>">
    <link rel="canonical" href="<?= appstore_e($canonical) ?>">
    <meta property="og:title" content="<?= appstore_e($title) ?>">
    <meta property="og:description" content="<?= appstore_e($desc) ?>">
    <meta property="og:type" content="<?= appstore_e($ogType) ?>">
    <meta property="og:url" content="<?= appstore_e($canonical) ?>">
    <meta name="csrf-token" content="<?= appstore_e($csrf) ?>">
    <link rel="icon" type="image/svg+xml" href="<?= appstore_e($base) ?>/assets/logo.svg?v=<?= appstore_e($ver) ?>">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('ukmi-theme') || localStorage.getItem('appstore_theme');
                var theme = (saved === 'dark' || saved === 'light')
                    ? saved
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {}
        })();
    </script>
    <link rel="stylesheet" href="<?= appstore_e($base) ?>/assets/appstore.css?v=<?= appstore_e($ver) ?>">
    <?php if (is_array($jsonLd)): ?>
    <script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
    <?php endif; ?>
</head>
<body data-base-url="<?= appstore_e($base) ?>">
    <?php
    $ukmiLoadingOverlayConfig = [
        'logoSrc' => '/terpadu/tools/loading-overlay-logo.svg?v=' . APPSTORE_ASSET_VER,
        'logoAlt' => 'Logo AppStore UKMI Polmed',
    ];
    $sharedLoadingOverlay = dirname(__DIR__, 4) . '/components/loading-overlay.php';
    if (is_file($sharedLoadingOverlay)) {
        require_once $sharedLoadingOverlay;
    }
    ?>

    <header class="topbar" id="appstore-topbar">
        <div class="container topbar__inner">
            <a href="<?= appstore_e($base) ?>/" class="brand">
                <img src="<?= appstore_e($base) ?>/assets/logo.svg?v=<?= appstore_e($ver) ?>" alt="Logo AppStore UKMI Polmed" class="brand__logo" width="34" height="34">
                <span class="brand__text">AppStore <strong>UKMI Polmed</strong></span>
            </a>
            <button type="button"
                id="btn-menu-toggle"
                class="topbar__burger"
                aria-label="Buka menu navigasi"
                aria-expanded="false"
                aria-controls="appstore-topbar-nav">
                <span class="topbar__burger-line" aria-hidden="true"></span>
                <span class="topbar__burger-line" aria-hidden="true"></span>
                <span class="topbar__burger-line" aria-hidden="true"></span>
            </button>
            <nav id="appstore-topbar-nav" class="topbar__nav" aria-label="Navigasi Utama">
                <a href="<?= appstore_e($base) ?>/" class="nav-link<?= $isCatalog ? ' is-active' : '' ?>"<?= $isCatalog ? ' aria-current="page"' : '' ?>>Katalog</a>
                <?php if ($owner !== null): ?>
                    <a href="<?= appstore_e($base) ?>/dashboard" class="nav-link<?= $isDashboard ? ' is-active' : '' ?>"<?= $isDashboard ? ' aria-current="page"' : '' ?>>Dashboard (<?= appstore_e($owner['store_name']) ?>)</a>
                    <button type="button" id="btn-logout" class="btn btn--ghost btn--sm">Keluar</button>
                <?php else: ?>
                    <a href="/login" class="nav-link">Masuk Pemilik Toko</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container main-content">
        <?php
    }

    public static function footer(): void {
        $base = APPSTORE_BASE_URL;
        $ver = APPSTORE_ASSET_VER;
        $reqPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?? '');
        $scriptName = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $isDashboard = ($scriptName === 'dashboard.php') || (bool)preg_match('#/dashboard/?$#', $reqPath);
        $isCatalog = !$isDashboard;
        ?>
    </main>

    <footer class="site-footer">
        <div class="container site-footer__inner">
            <div class="site-footer__info">
                <p>&copy; <?= date('Y') ?> AppStore UKMI Polmed &mdash; Repositori Aplikasi Lintas Platform OS.</p>
                <p class="site-footer__sub">Mendukung Android, iOS, Windows, macOS, dan Linux.</p>
            </div>
            <button type="button" id="btn-theme-toggle" class="btn btn--ghost btn--sm theme-toggle" aria-label="Ubah tema" title="Ubah tema"></button>
        </div>
    </footer>

    <div id="appstore-modal-overlay" class="modal-overlay" hidden aria-hidden="true" role="dialog" aria-modal="true">
        <div class="modal" role="document">
            <div class="modal__header">
                <h2 id="appstore-modal-title" class="modal__title">Informasi</h2>
                <button type="button" id="appstore-modal-close" class="modal__close" aria-label="Tutup">&times;</button>
            </div>
            <div id="appstore-modal-body" class="modal__body"></div>
            <div id="appstore-modal-actions" class="modal__actions"></div>
        </div>
    </div>

    <script src="<?= appstore_e($base) ?>/assets/appstore.js?v=<?= appstore_e($ver) ?>" defer></script>
    <script src="/components/bug-report-widget.js?v=20" defer></script>
</body>
</html>
        <?php
    }
}
