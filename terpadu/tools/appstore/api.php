<?php
/**
 * api.php — Endpoint API JSON untuk AppStore UKMI Polmed.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/Storage.php';
require_once __DIR__ . '/lib/Media.php';

use AppStore\Media;
use AppStore\Storage;

$action = trim((string)($_GET['action'] ?? ''));
if ($action === '') {
    $path = (string)($_SERVER['PATH_INFO'] ?? parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH));
    if (preg_match('#/api/([a-zA-Z0-9_-]+)/?$#', $path, $m)) {
        $action = $m[1];
    }
}
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$storage = new Storage();

if ($action === 'apps' && $method === 'GET') {
    $apps = $storage->getApps();
    $osFilter = strtolower(trim((string)($_GET['os'] ?? '')));
    $q = strtolower(trim((string)($_GET['q'] ?? '')));
    $cat = trim((string)($_GET['category'] ?? ''));
    $sort = trim((string)($_GET['sort'] ?? 'newest'));

    $filtered = array_values(array_filter($apps, static function (array $app) use ($osFilter, $q, $cat): bool {
        if ($osFilter !== '' && strtolower((string)($app['os'] ?? '')) !== $osFilter) {
            return false;
        }
        if ($cat !== '' && (string)($app['category'] ?? '') !== $cat) {
            return false;
        }
        if ($q !== '') {
            $haystack = strtolower(
                (string)($app['name'] ?? '') . ' ' .
                (string)($app['short_desc'] ?? '') . ' ' .
                (string)($app['store_name'] ?? '')
            );
            if (!str_contains($haystack, $q)) {
                return false;
            }
        }
        return true;
    }));

    usort($filtered, static function (array $a, array $b) use ($sort): int {
        if ($sort === 'rating') {
            return ((float)($b['rating_avg'] ?? 0)) <=> ((float)($a['rating_avg'] ?? 0));
        }
        if ($sort === 'downloads') {
            return ((int)($b['downloads'] ?? 0)) <=> ((int)($a['downloads'] ?? 0));
        }
        return strcmp((string)($b['updated_at'] ?? ''), (string)($a['updated_at'] ?? ''));
    });

    appstore_json(['ok' => true, 'apps' => $filtered]);
}

if ($action === 'app' && $method === 'GET') {
    $slug = trim((string)($_GET['slug'] ?? ''));
    $app = $slug !== '' ? $storage->findAppBySlug($slug) : null;
    if ($app === null) {
        appstore_json(['ok' => false, 'error' => 'Not Found', 'message' => 'Aplikasi tidak ditemukan.'], 404);
    }
    $reviews = $storage->getReviews((string)$app['id']);
    appstore_json(['ok' => true, 'app' => $app, 'reviews' => $reviews]);
}

if ($action === 'logout' && $method === 'POST') {
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }
    unset($_SESSION['appstore_owner']);
    session_regenerate_id(true);
    appstore_json(['ok' => true, 'redirect' => APPSTORE_BASE_URL . '/']);
}

if (($action === 'app-create' || $action === 'app-update') && $method === 'POST') {
    $owner = appstore_require_owner();
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }

    $isUpdate = ($action === 'app-update');
    $appId = $isUpdate ? trim((string)($_POST['id'] ?? '')) : appstore_uuid();
    $apps = $storage->getApps();
    $existingIndex = -1;
    $existingApp = null;

    if ($isUpdate) {
        foreach ($apps as $idx => $item) {
            if (($item['id'] ?? '') === $appId) {
                $existingIndex = $idx;
                $existingApp = $item;
                break;
            }
        }
        if ($existingApp === null) {
            appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Aplikasi tidak ditemukan.'], 404);
        }
        if (($existingApp['owner_id'] ?? '') !== $owner['id'] && empty($owner['is_admin'])) {
            appstore_json(['ok' => false, 'error' => 'Forbidden', 'message' => 'Anda tidak memiliki izin mengubah aplikasi ini.'], 403);
        }
    }

    $name = trim((string)($_POST['name'] ?? ''));
    $version = trim((string)($_POST['version'] ?? ''));
    $category = trim((string)($_POST['category'] ?? 'Lainnya'));
    $shortDesc = trim((string)($_POST['short_desc'] ?? ''));
    $description = trim((string)($_POST['description'] ?? ''));
    $sourceType = trim((string)($_POST['source_type'] ?? 'github')); // github | marketplace | external
    $releaseUrl = trim((string)($_POST['release_url'] ?? ($_POST['marketplace_url'] ?? '')));
    $osInput = strtolower(trim((string)($_POST['os'] ?? '')));

    if ($name === '' || $version === '' || $shortDesc === '' || $description === '' || $releaseUrl === '') {
        appstore_json(['ok' => false, 'error' => 'Validation', 'message' => 'Nama, versi, ringkasan, deskripsi, dan URL rilis wajib diisi.'], 400);
    }
    if (!in_array($category, APPSTORE_CATEGORIES, true)) {
        $category = 'Lainnya';
    }
    if (!in_array($sourceType, ['github', 'marketplace', 'external'], true)) {
        $sourceType = 'external';
    }

    $totalNewBytes = 0;
    $hasLogoUpload = isset($_FILES['logo']) && is_array($_FILES['logo']) && (int)$_FILES['logo']['error'] === UPLOAD_ERR_OK;

    if ($hasLogoUpload) {
        $totalNewBytes += (int)$_FILES['logo']['size'];
    }

    $screenshotUploads = [];
    if (isset($_FILES['screenshots']) && is_array($_FILES['screenshots']['name'] ?? null)) {
        $count = count($_FILES['screenshots']['name']);
        for ($i = 0; $i < min($count, 5); $i++) {
            if ((int)($_FILES['screenshots']['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                $sz = (int)($_FILES['screenshots']['size'][$i] ?? 0);
                if ($sz > APPSTORE_MAX_IMAGE_BYTES) {
                    appstore_json(['ok' => false, 'error' => 'FileTooLarge', 'message' => 'Ukuran setiap screenshot maksimal 5 MB.'], 400);
                }
                $totalNewBytes += $sz;
                $screenshotUploads[] = (string)$_FILES['screenshots']['tmp_name'][$i];
            }
        }
    }

    if (!$storage->canUploadBytes($totalNewBytes)) {
        $fup = $storage->getFupStatus();
        appstore_json([
            'ok'      => false,
            'error'   => 'FupExceeded',
            'message' => 'Kuota unggahan harian server (20 MB/hari) telah tercapai. Sisa kuota hari ini: ' . appstore_format_bytes($fup['remaining_bytes']) . '.',
        ], 429);
    }

    $os = '';
    $sourceLabel = '';
    $finalReleaseUrl = '';

    if ($sourceType === 'marketplace') {
        $validated = Media::validateMarketplaceUrl($releaseUrl);
        if ($validated === null) {
            appstore_json([
                'ok'      => false,
                'error'   => 'InvalidMarketplace',
                'message' => 'URL harus menggunakan HTTPS dari marketplace resmi (Google Play, Apple App Store, Microsoft Store, Flathub, atau Snapcraft).',
            ], 400);
        }
        $os = $validated['os'];
        $sourceLabel = $validated['marketplace'];
        $finalReleaseUrl = $validated['url'];
    } else {
        if (!array_key_exists($osInput, APPSTORE_OS_LABELS)) {
            appstore_json(['ok' => false, 'error' => 'Validation', 'message' => 'Pilih sistem operasi target yang valid.'], 400);
        }
        $validated = Media::validateExternalReleaseUrl($releaseUrl, $sourceType);
        if ($validated === null) {
            $msg = $sourceType === 'github'
                ? 'URL GitHub Release harus menggunakan HTTPS dari domain github.com.'
                : 'URL rilis eksternal harus menggunakan HTTPS yang valid.';
            appstore_json(['ok' => false, 'error' => 'InvalidReleaseUrl', 'message' => $msg], 400);
        }
        $os = $osInput;
        $sourceLabel = $validated['label'];
        $finalReleaseUrl = $validated['url'];
    }

    // Logo handling
    $logoKey = (string)($existingApp['logo_key'] ?? '');
    if ($hasLogoUpload) {
        if ((int)$_FILES['logo']['size'] > APPSTORE_MAX_IMAGE_BYTES) {
            appstore_json(['ok' => false, 'error' => 'FileTooLarge', 'message' => 'Ukuran logo maksimal 5 MB.'], 400);
        }
        $rawLogo = @file_get_contents((string)$_FILES['logo']['tmp_name']);
        $optLogo = is_string($rawLogo) ? Media::optimizeImage($rawLogo, 512, 512, 85) : null;
        if ($optLogo === null) {
            appstore_json(['ok' => false, 'error' => 'InvalidImage', 'message' => 'File logo bukan gambar yang valid.'], 400);
        }
        $newLogoKey = 'logos/' . $appId . '-' . time() . '.' . $optLogo['ext'];
        if (!$storage->putBinary($newLogoKey, $optLogo['data'], $optLogo['mime'])) {
            appstore_json(['ok' => false, 'error' => 'StorageError', 'message' => 'Gagal menyimpan logo aplikasi.'], 502);
        }
        if ($logoKey !== '' && $logoKey !== $newLogoKey) {
            $storage->deleteBinary($logoKey);
        }
        $logoKey = $newLogoKey;
    }

    if ($logoKey === '') {
        appstore_json(['ok' => false, 'error' => 'MissingLogo', 'message' => 'Logo aplikasi wajib diunggah.'], 400);
    }

    // Screenshots handling
    $screenshotKeys = is_array($existingApp['screenshot_keys'] ?? null) ? $existingApp['screenshot_keys'] : [];
    if (!empty($screenshotUploads)) {
        foreach ($screenshotKeys as $oldSs) {
            $storage->deleteBinary((string)$oldSs);
        }
        $screenshotKeys = [];
        foreach ($screenshotUploads as $idx => $tmpSs) {
            $rawSs = @file_get_contents($tmpSs);
            $optSs = is_string($rawSs) ? Media::optimizeImage($rawSs, 1440, 1440, 80) : null;
            if ($optSs !== null) {
                $ssKey = 'screenshots/' . $appId . '-' . time() . '-' . $idx . '.' . $optSs['ext'];
                if ($storage->putBinary($ssKey, $optSs['data'], $optSs['mime'])) {
                    $screenshotKeys[] = $ssKey;
                }
            }
        }
    }

    $slug = $isUpdate ? (string)$existingApp['slug'] : appstore_slugify($name);
    if (!$isUpdate) {
        $baseSlug = $slug;
        $counter = 2;
        while ($storage->findAppBySlug($slug) !== null) {
            $slug = $baseSlug . '-' . $counter++;
        }
    }

    $now = gmdate('c');
    $record = [
        'id'              => $appId,
        'slug'            => $slug,
        'owner_id'        => $owner['id'],
        'owner_username'  => $owner['username'],
        'store_name'      => $owner['store_name'],
        'name'            => $name,
        'version'         => $version,
        'category'        => $category,
        'os'              => $os,
        'source_type'     => $sourceType,
        'release_url'     => $finalReleaseUrl,
        'source_label'    => $sourceLabel,
        'logo_key'        => $logoKey,
        'screenshot_keys' => $screenshotKeys,
        'short_desc'      => $shortDesc,
        'description'     => $description,
        'downloads'       => (int)($existingApp['downloads'] ?? 0),
        'rating_avg'      => (float)($existingApp['rating_avg'] ?? 0.0),
        'rating_count'    => (int)($existingApp['rating_count'] ?? 0),
        'created_at'      => (string)($existingApp['created_at'] ?? $now),
        'updated_at'      => $now,
    ];

    if ($isUpdate && $existingIndex >= 0) {
        $apps[$existingIndex] = $record;
    } else {
        array_unshift($apps, $record);
    }

    if (!$storage->saveApps($apps)) {
        appstore_json(['ok' => false, 'error' => 'SaveFailed', 'message' => 'Gagal menyimpan metadata aplikasi.'], 502);
    }

    $storage->recordUploadBytes($totalNewBytes);

    appstore_json(['ok' => true, 'message' => $isUpdate ? 'Aplikasi berhasil diperbarui.' : 'Aplikasi berhasil ditambahkan.', 'app' => $record]);
}

if ($action === 'app-delete' && $method === 'POST') {
    $owner = appstore_require_owner();
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }
    $appId = trim((string)($_POST['id'] ?? ''));
    $apps = $storage->getApps();
    $target = null;
    $remaining = [];
    foreach ($apps as $item) {
        if (($item['id'] ?? '') === $appId) {
            $target = $item;
        } else {
            $remaining[] = $item;
        }
    }
    if ($target === null) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Aplikasi tidak ditemukan.'], 404);
    }
    if (($target['owner_id'] ?? '') !== $owner['id'] && empty($owner['is_admin'])) {
        appstore_json(['ok' => false, 'error' => 'Forbidden', 'message' => 'Anda tidak memiliki izin menghapus aplikasi ini.'], 403);
    }

    if (!empty($target['logo_key'])) {
        $storage->deleteBinary((string)$target['logo_key']);
    }
    foreach ((array)($target['screenshot_keys'] ?? []) as $ssKey) {
        $storage->deleteBinary((string)$ssKey);
    }
    $storage->deleteReviews($appId);
    $storage->saveApps($remaining);

    appstore_json(['ok' => true, 'message' => 'Aplikasi berhasil dihapus.']);
}

if ($action === 'review-create' && $method === 'POST') {
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }

    $lastReviewAt = (int)($_SESSION['appstore_last_review_at'] ?? 0);
    if (time() - $lastReviewAt < 15) {
        appstore_json(['ok' => false, 'error' => 'RateLimit', 'message' => 'Mohon tunggu beberapa detik sebelum mengirim ulasan lagi.'], 429);
    }

    $appId = trim((string)($_POST['app_id'] ?? ''));
    $author = trim((string)($_POST['author_name'] ?? ''));
    $rating = (int)($_POST['rating'] ?? 0);
    $comment = trim((string)($_POST['comment'] ?? ''));

    if ($appId === '' || $author === '' || $rating < 1 || $rating > 5 || $comment === '') {
        appstore_json(['ok' => false, 'error' => 'Validation', 'message' => 'Nama, rating (1-5), dan komentar wajib diisi.'], 400);
    }

    $apps = $storage->getApps();
    $appIndex = -1;
    foreach ($apps as $idx => $a) {
        if (($a['id'] ?? '') === $appId) {
            $appIndex = $idx;
            break;
        }
    }
    if ($appIndex < 0) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Aplikasi tidak ditemukan.'], 404);
    }

    $deviceHash = appstore_device_hash();
    $reviewerToken = appstore_reviewer_token(true);
    $authorTokenHash = hash('sha256', $reviewerToken);
    $reviews = $storage->getReviews($appId);
    foreach ($reviews as $rev) {
        $sameDevice = ($rev['device_hash'] ?? '') === $deviceHash;
        $sameToken = !empty($rev['author_token_hash']) && hash_equals((string)$rev['author_token_hash'], $authorTokenHash);
        if ($sameDevice || $sameToken) {
            appstore_json(['ok' => false, 'error' => 'DuplicateRating', 'message' => 'Perangkat ini sudah memberikan rating dan ulasan untuk aplikasi ini.'], 409);
        }
    }

    $reviews[] = [
        'id'                => appstore_uuid(),
        'author_name'       => mb_substr($author, 0, 60),
        'rating'            => $rating,
        'comment'           => mb_substr($comment, 0, 1000),
        'device_hash'       => $deviceHash,
        'author_token_hash' => $authorTokenHash,
        'created_at'        => gmdate('c'),
    ];

    $total = 0;
    foreach ($reviews as $rev) {
        $total += (int)($rev['rating'] ?? 0);
    }
    $count = count($reviews);
    $apps[$appIndex]['rating_avg'] = $count > 0 ? round($total / $count, 2) : 0.0;
    $apps[$appIndex]['rating_count'] = $count;

    $storage->saveReviews($appId, $reviews);
    $storage->saveApps($apps);
    $_SESSION['appstore_last_review_at'] = time();

    appstore_json(['ok' => true, 'message' => 'Terima kasih! Ulasan Anda telah ditambahkan.']);
}

if ($action === 'review-update' && $method === 'POST') {
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }

    $appId = trim((string)($_POST['app_id'] ?? ''));
    $reviewId = trim((string)($_POST['review_id'] ?? ''));
    $author = trim((string)($_POST['author_name'] ?? ''));
    $rating = (int)($_POST['rating'] ?? 0);
    $comment = trim((string)($_POST['comment'] ?? ''));

    if ($appId === '' || $reviewId === '' || $author === '' || $rating < 1 || $rating > 5 || $comment === '') {
        appstore_json(['ok' => false, 'error' => 'ValidationError', 'message' => 'Nama, rating (1-5), dan komentar wajib diisi.'], 400);
    }

    $apps = $storage->getApps();
    $appIndex = -1;
    foreach ($apps as $idx => $a) {
        if (($a['id'] ?? '') === $appId) {
            $appIndex = $idx;
            break;
        }
    }
    if ($appIndex < 0) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Aplikasi tidak ditemukan.'], 404);
    }

    $reviews = $storage->getReviews($appId);
    $revIndex = -1;
    foreach ($reviews as $idx => $r) {
        if (($r['id'] ?? '') === $reviewId) {
            $revIndex = $idx;
            break;
        }
    }
    if ($revIndex < 0) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Ulasan tidak ditemukan.'], 404);
    }

    if (!appstore_is_review_author($reviews[$revIndex])) {
        appstore_json(['ok' => false, 'error' => 'Forbidden', 'message' => 'Anda tidak memiliki izin mengubah ulasan ini.'], 403);
    }

    $reviews[$revIndex]['author_name'] = mb_substr($author, 0, 60);
    $reviews[$revIndex]['rating'] = $rating;
    $reviews[$revIndex]['comment'] = mb_substr($comment, 0, 1000);
    $reviews[$revIndex]['updated_at'] = gmdate('c');
    if (empty($reviews[$revIndex]['author_token_hash'])) {
        $reviews[$revIndex]['author_token_hash'] = hash('sha256', appstore_reviewer_token(true));
    }

    $total = 0;
    foreach ($reviews as $rev) {
        $total += (int)($rev['rating'] ?? 0);
    }
    $count = count($reviews);
    $apps[$appIndex]['rating_avg'] = $count > 0 ? round($total / $count, 2) : 0.0;
    $apps[$appIndex]['rating_count'] = $count;

    $storage->saveReviews($appId, $reviews);
    $storage->saveApps($apps);

    appstore_json(['ok' => true, 'message' => 'Ulasan Anda berhasil diperbarui.']);
}

if ($action === 'review-delete' && $method === 'POST') {
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }

    $appId = trim((string)($_POST['app_id'] ?? ''));
    $reviewId = trim((string)($_POST['review_id'] ?? ''));

    $apps = $storage->getApps();
    $appIndex = -1;
    foreach ($apps as $idx => $a) {
        if (($a['id'] ?? '') === $appId) {
            $appIndex = $idx;
            break;
        }
    }
    if ($appIndex < 0) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Aplikasi tidak ditemukan.'], 404);
    }

    $allReviews = $storage->getReviews($appId);
    $targetReview = null;
    foreach ($allReviews as $r) {
        if (($r['id'] ?? '') === $reviewId) {
            $targetReview = $r;
            break;
        }
    }
    if ($targetReview === null) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Ulasan tidak ditemukan.'], 404);
    }

    if (!appstore_is_review_author($targetReview)) {
        appstore_json(['ok' => false, 'error' => 'Forbidden', 'message' => 'Anda tidak memiliki izin menghapus ulasan ini.'], 403);
    }

    $reviews = array_values(array_filter($allReviews, static fn(array $r): bool => ($r['id'] ?? '') !== $reviewId));
    $total = 0;
    foreach ($reviews as $rev) {
        $total += (int)($rev['rating'] ?? 0);
    }
    $count = count($reviews);
    $apps[$appIndex]['rating_avg'] = $count > 0 ? round($total / $count, 2) : 0.0;
    $apps[$appIndex]['rating_count'] = $count;

    $storage->saveReviews($appId, $reviews);
    $storage->saveApps($apps);

    appstore_json(['ok' => true, 'message' => 'Ulasan berhasil dihapus.']);
}

if ($action === 'admin-review-delete' && $method === 'POST') {
    $owner = appstore_require_owner();
    if (!appstore_verify_csrf($_POST['csrf_token'] ?? null)) {
        appstore_json(['ok' => false, 'error' => 'CSRF', 'message' => 'Token keamanan tidak valid.'], 403);
    }
    if (empty($owner['is_admin'])) {
        appstore_json(['ok' => false, 'error' => 'Forbidden', 'message' => 'Hanya Admin UKMI yang memiliki akses moderasi ulasan.'], 403);
    }

    $appId = trim((string)($_POST['app_id'] ?? ''));
    $reviewId = trim((string)($_POST['review_id'] ?? ''));

    $apps = $storage->getApps();
    $appIndex = -1;
    foreach ($apps as $idx => $a) {
        if (($a['id'] ?? '') === $appId) {
            $appIndex = $idx;
            break;
        }
    }
    if ($appIndex < 0) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Aplikasi tidak ditemukan.'], 404);
    }

    $allReviews = $storage->getReviews($appId);
    $found = false;
    $reviews = [];
    foreach ($allReviews as $r) {
        if (($r['id'] ?? '') === $reviewId) {
            $found = true;
            continue;
        }
        $reviews[] = $r;
    }
    if (!$found) {
        appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Ulasan tidak ditemukan.'], 404);
    }

    $total = 0;
    foreach ($reviews as $rev) {
        $total += (int)($rev['rating'] ?? 0);
    }
    $count = count($reviews);
    $apps[$appIndex]['rating_avg'] = $count > 0 ? round($total / $count, 2) : 0.0;
    $apps[$appIndex]['rating_count'] = $count;

    $storage->saveReviews($appId, $reviews);
    $storage->saveApps($apps);

    appstore_json(['ok' => true, 'message' => 'Ulasan berhasil dihapus oleh Admin UKMI.']);
}

appstore_json(['ok' => false, 'error' => 'NotFound', 'message' => 'Endpoint API tidak ditemukan.'], 404);
