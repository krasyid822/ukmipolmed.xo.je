<?php
/**
 * index.php — Katalog publik AppStore UKMI Polmed.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/Storage.php';
require_once __DIR__ . '/lib/Layout.php';

use AppStore\Layout;
use AppStore\Storage;

$storage = new Storage();
$allApps = $storage->getApps();

$osFilter = strtolower(trim((string)($_GET['os'] ?? '')));
$catFilter = trim((string)($_GET['category'] ?? ''));
$q = trim((string)($_GET['q'] ?? ''));
$sort = trim((string)($_GET['sort'] ?? 'newest'));

$apps = array_values(array_filter($allApps, static function (array $app) use ($osFilter, $catFilter, $q): bool {
    if ($osFilter !== '' && strtolower((string)($app['os'] ?? '')) !== $osFilter) {
        return false;
    }
    if ($catFilter !== '' && (string)($app['category'] ?? '') !== $catFilter) {
        return false;
    }
    if ($q !== '') {
        $haystack = strtolower(
            (string)($app['name'] ?? '') . ' ' .
            (string)($app['short_desc'] ?? '') . ' ' .
            (string)($app['store_name'] ?? '')
        );
        if (!str_contains($haystack, strtolower($q))) {
            return false;
        }
    }
    return true;
}));

usort($apps, static function (array $a, array $b) use ($sort): int {
    if ($sort === 'rating') {
        return ((float)($b['rating_avg'] ?? 0)) <=> ((float)($a['rating_avg'] ?? 0));
    }
    if ($sort === 'downloads') {
        return ((int)($b['downloads'] ?? 0)) <=> ((int)($a['downloads'] ?? 0));
    }
    return strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? ''));
});

$itemList = [];
foreach (array_slice($apps, 0, 20) as $idx => $app) {
    $itemList[] = [
        '@type'    => 'ListItem',
        'position' => $idx + 1,
        'url'      => appstore_absolute_url('/app/' . (string)$app['slug']),
        'name'     => (string)$app['name'],
    ];
}

$jsonLd = [
    '@context'   => 'https://schema.org',
    '@type'      => 'CollectionPage',
    'name'       => 'AppStore UKMI Polmed',
    'url'        => appstore_absolute_url('/'),
    'mainEntity' => [
        '@type'           => 'ItemList',
        'itemListElement' => $itemList,
    ],
];

Layout::header([
    'title'       => 'AppStore UKMI Polmed — Katalog Aplikasi Lintas Platform',
    'description' => 'Repositori dan toko distribusi aplikasi Android, iOS, Windows, macOS, dan Linux karya pengembang UKMI Polmed.',
    'canonical'   => appstore_absolute_url('/'),
    'json_ld'     => $jsonLd,
]);

$base = APPSTORE_BASE_URL;

$catalogPayload = [];
foreach ($allApps as $item) {
    $itemOsKey = strtolower((string)($item['os'] ?? ''));
    $itemOwnerUsername = trim((string)($item['owner_username'] ?? ''));
    $catalogPayload[] = [
        'slug'                => (string)($item['slug'] ?? ''),
        'name'                => (string)($item['name'] ?? ''),
        'short_desc'          => (string)($item['short_desc'] ?? ''),
        'store_name'          => (string)($item['store_name'] ?? ''),
        'version'             => (string)($item['version'] ?? '1.0'),
        'os'                  => $itemOsKey,
        'os_label'            => APPSTORE_OS_LABELS[$itemOsKey] ?? strtoupper($itemOsKey),
        'category'            => (string)($item['category'] ?? ''),
        'logo_src'            => $base . '/asset?type=logo&key=' . urlencode((string)($item['logo_key'] ?? '')),
        'detail_url'          => $base . '/app/' . urlencode((string)($item['slug'] ?? '')),
        'creator_profile_url' => $itemOwnerUsername !== '' ? '/penulis/' . rawurlencode($itemOwnerUsername) : '',
        'rating_avg'          => (float)($item['rating_avg'] ?? 0),
        'rating_count'        => (int)($item['rating_count'] ?? 0),
        'downloads'           => (int)($item['downloads'] ?? 0),
        'updated_at'          => (string)($item['updated_at'] ?? ''),
    ];
}
?>
<section class="hero">
    <h1>AppStore UKMI Polmed</h1>
    <p>Repositori aplikasi lintas platform OS (Android, iOS, Windows, macOS, Linux) yang aman, terverifikasi, dan siap diunduh.</p>
</section>

<div class="os-pills-wrap">
    <div class="os-pills" role="navigation" aria-label="Filter Sistem Operasi">
        <a href="<?= appstore_e($base) ?>/" class="os-pill <?= $osFilter === '' ? 'is-active' : '' ?>" data-os=""<?= $osFilter === '' ? ' aria-current="page"' : '' ?>>Semua OS</a>
        <?php foreach (APPSTORE_OS_LABELS as $osKey => $osLabel): ?>
            <a href="<?= appstore_e($base) ?>/?os=<?= appstore_e($osKey) ?>" class="os-pill <?= $osFilter === $osKey ? 'is-active' : '' ?>" data-os="<?= appstore_e($osKey) ?>"<?= $osFilter === $osKey ? ' aria-current="page"' : '' ?>><?= appstore_e($osLabel) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<form method="get" action="<?= appstore_e($base) ?>/" class="filter-bar" id="appstore-filter-form">
    <input type="hidden" name="os" value="<?= appstore_e($osFilter) ?>">
    <input type="search" name="q" value="<?= appstore_e($q) ?>" placeholder="Cari nama aplikasi, deskripsi, atau pengembang..." aria-label="Cari aplikasi" autocomplete="off">
    <div class="filter-bar__dropdowns">
        <select name="category" aria-label="Kategori">
            <option value="">Semua Kategori</option>
            <?php foreach (APPSTORE_CATEGORIES as $cat): ?>
                <option value="<?= appstore_e($cat) ?>" <?= $catFilter === $cat ? 'selected' : '' ?>><?= appstore_e($cat) ?></option>
            <?php endforeach; ?>
        </select>
        <select name="sort" aria-label="Urutkan">
            <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Terbaru</option>
            <option value="rating" <?= $sort === 'rating' ? 'selected' : '' ?>>Rating Tertinggi</option>
            <option value="downloads" <?= $sort === 'downloads' ? 'selected' : '' ?>>Paling Banyak Diunduh</option>
        </select>
    </div>
</form>

<div id="appstore-catalog-results" aria-live="polite">
<?php if (empty($apps)): ?>
    <div class="card">
        <p>Belum ada aplikasi yang sesuai dengan filter saat ini.</p>
    </div>
<?php else: ?>
    <section class="app-grid" aria-label="Daftar Aplikasi">
        <?php foreach ($apps as $app):
            $osKey = strtolower((string)($app['os'] ?? ''));
            $osLabel = APPSTORE_OS_LABELS[$osKey] ?? strtoupper($osKey);
            $logoSrc = $base . '/asset?type=logo&key=' . urlencode((string)$app['logo_key']);
            $detailUrl = $base . '/app/' . urlencode((string)$app['slug']);
            $ownerUsername = trim((string)($app['owner_username'] ?? ''));
            $creatorProfileUrl = $ownerUsername !== '' ? '/penulis/' . rawurlencode($ownerUsername) : '';
        ?>
            <article class="app-card">
                <div class="app-card__head">
                    <img src="<?= appstore_e($logoSrc) ?>" alt="Logo aplikasi <?= appstore_e((string)$app['name']) ?>" class="app-card__logo" loading="lazy" width="56" height="56">
                    <div>
                        <h2 class="app-card__title"><a href="<?= appstore_e($detailUrl) ?>"><?= appstore_e((string)$app['name']) ?></a></h2>
                        <div class="app-card__store"><?php if ($creatorProfileUrl !== ''): ?><a href="<?= appstore_e($creatorProfileUrl) ?>"><?= appstore_e((string)($app['store_name'] ?? '')) ?></a><?php else: ?><?= appstore_e((string)($app['store_name'] ?? '')) ?><?php endif; ?> &bull; <?= appstore_e((string)($app['version'] ?? '1.0')) ?></div>
                    </div>
                </div>
                <p class="app-card__desc"><?= appstore_e((string)($app['short_desc'] ?? '')) ?></p>
                <div class="app-card__meta">
                    <span class="badge badge--<?= appstore_e($osKey) ?>"><?= appstore_e($osLabel) ?></span>
                    <span>&#9733; <?= number_format((float)($app['rating_avg'] ?? 0), 1) ?> (<?= (int)($app['rating_count'] ?? 0) ?>)</span>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
</div>

<script id="appstore-catalog-data" type="application/json"><?= json_encode($catalogPayload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>

<?php Layout::footer();
