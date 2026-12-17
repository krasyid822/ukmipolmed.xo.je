<?php
/**
 * detail.php — Halaman detail aplikasi, unduh/marketplace, rating & komentar, dan JSON-LD SEO.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/Storage.php';
require_once __DIR__ . '/lib/Layout.php';

use AppStore\Layout;
use AppStore\Storage;

$slug = trim((string)($_GET['slug'] ?? ''));
if ($slug === '') {
    $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
    if (preg_match('#/app/([a-zA-Z0-9_-]+)/?$#', $path, $m)) {
        $slug = $m[1];
    }
}
$storage = new Storage();
$app = $slug !== '' ? $storage->findAppBySlug($slug) : null;

if ($app === null) {
    appstore_error(404, 'Aplikasi Tidak Ditemukan', 'Aplikasi yang Anda cari tidak tersedia atau telah dihapus.');
}

$reviews = $storage->getReviews((string)$app['id']);
$owner = appstore_current_owner();
$isOwner = ($owner !== null && ($owner['id'] === ($app['owner_id'] ?? '') || !empty($owner['is_admin'])));
$base = APPSTORE_BASE_URL;
$osKey = strtolower((string)($app['os'] ?? ''));
$osLabel = APPSTORE_OS_LABELS[$osKey] ?? strtoupper($osKey);
$canonical = appstore_absolute_url('/app/' . (string)$app['slug']);
$creatorProfileUrl = appstore_creator_profile_url($app);
$creatorProfileAbsUrl = $creatorProfileUrl !== ''
    ? ((isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'ukmipolmed.my.id') . $creatorProfileUrl)
    : '';

$reviewLd = [];
foreach (array_slice($reviews, 0, 10) as $rev) {
    $reviewLd[] = [
        '@type'         => 'Review',
        'author'        => ['@type' => 'Person', 'name' => (string)$rev['author_name']],
        'datePublished' => (string)$rev['created_at'],
        'reviewBody'    => (string)$rev['comment'],
        'reviewRating'  => [
            '@type'       => 'Rating',
            'ratingValue' => (int)$rev['rating'],
            'bestRating'  => 5,
            'worstRating' => 1,
        ],
    ];
}

$jsonLd = [
    '@context'           => 'https://schema.org',
    '@type'              => in_array($osKey, ['android', 'ios'], true) ? 'MobileApplication' : 'SoftwareApplication',
    'name'               => (string)$app['name'],
    'operatingSystem'    => $osLabel,
    'applicationCategory'=> (string)($app['category'] ?? 'UtilitiesApplication'),
    'softwareVersion'    => (string)$app['version'],
    'description'        => (string)$app['short_desc'],
    'url'                => $canonical,
    'author'             => $creatorProfileAbsUrl !== ''
        ? ['@type' => 'Organization', 'name' => (string)$app['store_name'], 'url' => $creatorProfileAbsUrl]
        : ['@type' => 'Organization', 'name' => (string)$app['store_name']],
    'offers'             => ['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'IDR'],
];
if ((int)($app['rating_count'] ?? 0) > 0) {
    $jsonLd['aggregateRating'] = [
        '@type'       => 'AggregateRating',
        'ratingValue' => (float)$app['rating_avg'],
        'ratingCount' => (int)$app['rating_count'],
        'bestRating'  => 5,
        'worstRating' => 1,
    ];
}
if (!empty($reviewLd)) {
    $jsonLd['review'] = $reviewLd;
}

Layout::header([
    'title'       => (string)$app['name'] . ' (' . $osLabel . ') — AppStore UKMI Polmed',
    'description' => (string)$app['short_desc'],
    'canonical'   => $canonical,
    'og_type'     => 'article',
    'json_ld'     => $jsonLd,
]);

$logoSrc = $base . '/asset?type=logo&key=' . urlencode((string)$app['logo_key']);
$releaseUrl = (string)($app['release_url'] ?? ($app['marketplace_url'] ?? ''));
$sourceLabel = (string)($app['source_label'] ?? ($app['marketplace_name'] ?? 'Rilis Eksternal'));
?>

<nav style="margin-bottom:14px;font-size:0.9rem;">
    <a href="<?= appstore_e($base) ?>/">&larr; Kembali ke Katalog</a>
</nav>

<section class="card">
    <div class="detail-header">
        <img src="<?= appstore_e($logoSrc) ?>" alt="Logo aplikasi <?= appstore_e((string)$app['name']) ?>" class="detail-header__logo" width="80" height="80">
        <div class="detail-title-row">
            <h1><?= appstore_e((string)$app['name']) ?></h1>
            <?php if ($releaseUrl !== ''): ?>
                <a href="<?= appstore_e($releaseUrl) ?>" target="_blank" rel="noopener noreferrer" class="btn btn--icon" aria-label="Unduh via <?= appstore_e($sourceLabel) ?>" title="Unduh via <?= appstore_e($sourceLabel) ?>">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3v12"/>
                        <path d="m7 10 5 5 5-5"/>
                        <path d="M5 20h14"/>
                    </svg>
                </a>
            <?php endif; ?>
        </div>
        <div class="detail-meta">
            Oleh <?php if ($creatorProfileUrl !== ''): ?><a href="<?= appstore_e($creatorProfileUrl) ?>"><strong><?= appstore_e((string)$app['store_name']) ?></strong></a><?php else: ?><strong><?= appstore_e((string)$app['store_name']) ?></strong><?php endif; ?> &bull;
            <span class="badge badge--<?= appstore_e($osKey) ?>"><?= appstore_e($osLabel) ?></span> &bull;
            Versi <?= appstore_e((string)$app['version']) ?>
        </div>
        <div class="detail-meta detail-meta--sub">
            &#9733; <strong><?= number_format((float)($app['rating_avg'] ?? 0), 1) ?></strong> (<?= (int)($app['rating_count'] ?? 0) ?> ulasan)
            &bull; Diperbarui <?= appstore_e(substr((string)($app['updated_at'] ?? ''), 0, 10)) ?>
            &bull; Sumber: <?= appstore_e($sourceLabel) ?>
        </div>
    </div>
</section>

<?php if (!empty($app['screenshot_keys']) && is_array($app['screenshot_keys'])): ?>
<section class="card">
    <h2 style="margin-top:0;">Tangkapan Layar</h2>
    <div class="screenshots-grid">
        <?php foreach ($app['screenshot_keys'] as $idx => $ssKey):
            $ssSrc = $base . '/asset?type=screenshot&key=' . urlencode((string)$ssKey);
        ?>
            <img src="<?= appstore_e($ssSrc) ?>" alt="Screenshot <?= $idx + 1 ?> aplikasi <?= appstore_e((string)$app['name']) ?>" loading="lazy" data-lightbox-src="<?= appstore_e($ssSrc) ?>">
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="card">
    <h2 style="margin-top:0;">Deskripsi Aplikasi</h2>
    <div class="md-content"><?= appstore_render_markdown((string)$app['description']) ?></div>
</section>

<section class="card">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;margin-bottom:16px;">
        <h2 style="margin:0;">Rating &amp; Ulasan (<?= count($reviews) ?>)</h2>
        <button type="button" id="btn-open-review-modal" class="btn btn--sm">+ Buat Ulasan</button>
    </div>

    <?php if (empty($reviews)): ?>
        <p style="color:var(--muted);margin:0;">Belum ada ulasan. Jadilah yang pertama memberikan ulasan!</p>
    <?php else: ?>
        <div class="review-list">
            <?php foreach (array_reverse($reviews) as $rev):
                $isReviewAuthor = appstore_is_review_author($rev);
                $canEditReview = $isReviewAuthor;
                $canDeleteReview = $isReviewAuthor;
            ?>
                <div class="review-item">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                        <div>
                            <strong><?= appstore_e((string)$rev['author_name']) ?></strong>
                            <span style="color:var(--accent);margin-left:6px;">&#9733; <?= (int)$rev['rating'] ?>/5</span>
                            <span style="color:var(--muted);font-size:0.82rem;margin-left:6px;"><?= appstore_e(substr((string)$rev['created_at'], 0, 10)) ?></span>
                        </div>
                        <?php if ($canEditReview || $canDeleteReview): ?>
                            <div class="review-item__actions" style="display:flex;gap:6px;flex-shrink:0;">
                                <?php if ($canEditReview): ?>
                                    <button type="button" class="btn btn--ghost btn--sm"
                                        data-edit-review="<?= appstore_e((string)json_encode([
                                            'app_id'      => $app['id'],
                                            'review_id'   => $rev['id'],
                                            'author_name' => (string)$rev['author_name'],
                                            'rating'      => (int)$rev['rating'],
                                            'comment'     => (string)$rev['comment'],
                                        ])) ?>">
                                        Edit
                                    </button>
                                <?php endif; ?>
                                <?php if ($canDeleteReview): ?>
                                    <button type="button" class="btn btn--danger btn--sm"
                                        data-delete-url="<?= appstore_e($base) ?>/api?action=review-delete"
                                        data-confirm="Hapus ulasan ini?"
                                        data-payload="<?= appstore_e((string)json_encode(['app_id' => $app['id'], 'review_id' => $rev['id']])) ?>">
                                        Hapus
                                    </button>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="md-content md-content--compact" style="margin-top:8px;"><?= appstore_render_markdown((string)$rev['comment']) ?></div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div id="appstore-review-modal" class="modal-overlay" hidden aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="appstore-review-title">
    <div class="modal" role="document">
        <div class="modal__header">
            <h2 id="appstore-review-title" class="modal__title">Buat Ulasan</h2>
            <button type="button" id="appstore-review-close" class="modal__close" aria-label="Tutup">&times;</button>
        </div>
        <form id="appstore-review-form" action="<?= appstore_e($base) ?>/api?action=review-create" method="post" data-ajax-form data-loading-text="Mengirim ulasan...">
            <div class="modal__body">
                <input type="hidden" name="app_id" value="<?= appstore_e((string)$app['id']) ?>">
                <input type="hidden" id="rev-id" name="review_id" value="">
                <div class="form-row">
                    <div class="form-group">
                        <label for="rev-author">Nama Anda</label>
                        <input id="rev-author" type="text" name="author_name" required maxlength="60" placeholder="Nama lengkap atau panggilan">
                    </div>
                    <div class="form-group">
                        <label for="rev-rating">Rating</label>
                        <select id="rev-rating" name="rating" required>
                            <option value="5">5 Bintang — Sangat Bagus</option>
                            <option value="4">4 Bintang — Bagus</option>
                            <option value="3">3 Bintang — Cukup</option>
                            <option value="2">2 Bintang — Kurang</option>
                            <option value="1">1 Bintang — Buruk</option>
                        </select>
                    </div>
                </div>
                <div class="form-group" style="margin-bottom:0;">
                    <label for="rev-comment">Komentar</label>
                    <textarea id="rev-comment" name="comment" rows="3" required maxlength="1000" data-md-editor placeholder="Tulis pengalaman Anda menggunakan aplikasi ini..."></textarea>
                    <small class="form-hint">Mendukung Markdown: **tebal**, *miring*, `kode`, daftar (-), &amp; tautan [teks](https://...).</small>
                </div>
            </div>
            <div class="modal__actions">
                <button type="button" id="appstore-review-cancel" class="btn btn--ghost">Batal</button>
                <button type="submit" id="appstore-review-submit" class="btn">Kirim Ulasan</button>
            </div>
        </form>
    </div>
</div>

<?php Layout::footer();
