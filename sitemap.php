<?php
require_once __DIR__ . '/store.php';
// Sitemap dinamis. Dapat di-include sebagai library (define SITEMAP_LIBRARY)
// agar endpoint BI bisa menghitung isi sitemap tanpa mencetak XML.

const SITEMAP_BASE_URL = 'https://ukmipolmed.my.id';

function sitemap_h($s)
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function sitemap_lastmod($post)
{
    $date = $post['updated_at'] ?? $post['created_at'] ?? '';
    if ($date === '') {
        return date('Y-m-d');
    }
    try {
        return (new DateTime($date))->format('Y-m-d');
    } catch (Throwable $e) {
        return date('Y-m-d');
    }
}

function sitemap_file_lastmod($path, $fallback)
{
    if (is_readable($path) && ($mtime = @filemtime($path)) !== false) {
        return date('Y-m-d', $mtime);
    }
    return $fallback;
}

function sitemap_faq_lastmod($storePath, $fallback)
{
    $latest = sitemap_file_lastmod(__DIR__ . '/faq.php', $fallback);
    $faqSources = [];

    $defaultPath = __DIR__ . '/default.json';
    if (is_readable($defaultPath)) {
        $defaultData = json_decode((string) file_get_contents($defaultPath), true);
        if (is_array($defaultData) && !empty($defaultData['faqs']) && is_array($defaultData['faqs'])) {
            $faqSources[] = $defaultData['faqs'];
        }
    }

    if (function_exists('data_store_is_sharded') && data_store_is_sharded() && function_exists('data_store_faqs_read')) {
        $faqs = data_store_faqs_read();
        if (is_array($faqs) && !empty($faqs)) {
            $faqSources[] = $faqs;
        }
    } elseif (function_exists('store_read_json')) {
        $config = store_read_json($storePath);
        if (is_array($config) && !empty($config['faqs']) && is_array($config['faqs'])) {
            $faqSources[] = $config['faqs'];
        }
    }

    foreach ($faqSources as $faqs) {
        foreach ($faqs as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = trim((string) ($item['updated_at'] ?? $item['written_at'] ?? $item['created_at'] ?? ''));
            if ($date === '') {
                continue;
            }
            $ts = strtotime($date);
            if ($ts === false) {
                continue;
            }
            $ymd = date('Y-m-d', $ts);
            if ($ymd > $latest) {
                $latest = $ymd;
            }
        }
    }

    return $latest;
}

function sitemap_latest_comment_date(array $comments, string $latest): string
{
    foreach ($comments as $c) {
        if (!is_array($c)) {
            continue;
        }
        foreach (['updated_at', 'created_at'] as $field) {
            $date = trim((string) ($c[$field] ?? ''));
            if ($date === '') {
                continue;
            }
            $ts = strtotime($date);
            if ($ts !== false) {
                $ymd = date('Y-m-d', $ts);
                if ($ymd > $latest) {
                    $latest = $ymd;
                }
            }
        }
        if (!empty($c['replies']) && is_array($c['replies'])) {
            $latest = sitemap_latest_comment_date($c['replies'], $latest);
        }
    }
    return $latest;
}

function sitemap_kotak_saran_lastmod($fallback, $tab = null)
{
    $latest = sitemap_file_lastmod(__DIR__ . '/kotak-saran.php', $fallback);

    if (function_exists('data_store_shard_read')) {
        $ksData = data_store_shard_read('kotak_saran.json', []);
        if (is_array($ksData) && !empty($ksData['posts']) && is_array($ksData['posts'])) {
            foreach ($ksData['posts'] as $post) {
                if (!is_array($post)) {
                    continue;
                }
                $category = (string) ($post['category'] ?? '');
                if ($tab === 'umum' && $category !== 'umum') {
                    continue;
                }
                if ($tab === 'regulasi' && $category === 'umum') {
                    continue;
                }
                foreach (['updated_at', 'approved_at', 'created_at'] as $field) {
                    $date = trim((string) ($post[$field] ?? ''));
                    if ($date === '') {
                        continue;
                    }
                    $ts = strtotime($date);
                    if ($ts !== false) {
                        $ymd = date('Y-m-d', $ts);
                        if ($ymd > $latest) {
                            $latest = $ymd;
                        }
                    }
                }
                if (!empty($post['comments']) && is_array($post['comments'])) {
                    $latest = sitemap_latest_comment_date($post['comments'], $latest);
                }
            }
        }
    }

    return $latest;
}

function sitemap_urls($baseUrl = SITEMAP_BASE_URL, $storePath = null)
{
    $baseUrl = rtrim((string) $baseUrl, '/');
    $storePath = $storePath ?: __DIR__ . '/data.json';

    $posts = [];
    if (function_exists('data_store_is_sharded') && data_store_is_sharded()) {
        $posts = data_store_posts_index_read();
    } else {
        $config = function_exists('store_read_json') ? store_read_json($storePath) : null;
        if (is_array($config) && !empty($config['posts']) && is_array($config['posts'])) {
            $posts = $config['posts'];
        }
    }

    $postUrls = [];
    $activePostCount = 0;
    $authorHasActivePost = [];
    $latestPostDate = '';
    $authorLatestPostDate = [];

    foreach ($posts as $p) {
        if (!is_array($p)) continue;
        $slug = trim((string) ($p['slug'] ?? ''));
        if ($slug === '' || strlen($slug) < 3 || !preg_match('/^[a-z0-9-]+$/', $slug) || !empty($p['archived'])) {
            continue;
        }
        $bodyRaw = (string) ($p['body'] ?? '');
        if ($bodyRaw === '' && function_exists('data_store_post_read')) {
            $fullPost = data_store_post_read($slug);
            if (is_array($fullPost)) {
                $bodyRaw = (string) ($fullPost['body'] ?? '');
            }
        }
        $wordCount = str_word_count(trim(strip_tags($bodyRaw)));
        if ($wordCount < 20) {
            continue;
        }
        $activePostCount++;
        $aid = trim((string) ($p['author_id'] ?? ''));
        $authorHasActivePost[$aid] = true;
        $lastmod = sitemap_lastmod($p);

        if ($latestPostDate === '' || $lastmod > $latestPostDate) {
            $latestPostDate = $lastmod;
        }
        if (!isset($authorLatestPostDate[$aid]) || $lastmod > $authorLatestPostDate[$aid]) {
            $authorLatestPostDate[$aid] = $lastmod;
        }

        $postUrls[] = [
            'loc' => $baseUrl . '/blog/' . $slug,
            'lastmod' => $lastmod,
        ];
    }

    $fallbackDate = sitemap_file_lastmod(__DIR__ . '/index.php', date('Y-m-d'));
    $latestPostDate = $latestPostDate !== '' ? $latestPostDate : $fallbackDate;
    $homeLastmod = max($latestPostDate, sitemap_file_lastmod(__DIR__ . '/index.php', $latestPostDate));

    $urls = [];
    $urls[] = ['loc' => $baseUrl . '/', 'lastmod' => $homeLastmod];
    $urls[] = ['loc' => $baseUrl . '/biodata', 'lastmod' => sitemap_file_lastmod(__DIR__ . '/biodata.php', $latestPostDate)];
    $urls[] = ['loc' => $baseUrl . '/blog', 'lastmod' => $latestPostDate];

    foreach ($postUrls as $pu) {
        $urls[] = $pu;
    }

    $urls[] = ['loc' => $baseUrl . '/faq', 'lastmod' => sitemap_faq_lastmod($storePath, $latestPostDate)];
    $urls[] = ['loc' => $baseUrl . '/faq/kotak-saran', 'lastmod' => sitemap_kotak_saran_lastmod($latestPostDate, 'regulasi')];
    $urls[] = ['loc' => $baseUrl . '/faq/kotak-saran/umum', 'lastmod' => sitemap_kotak_saran_lastmod($latestPostDate, 'umum')];
    $urls[] = ['loc' => $baseUrl . '/palestina', 'lastmod' => sitemap_file_lastmod(__DIR__ . '/palestina.php', $latestPostDate)];
    $urls[] = ['loc' => $baseUrl . '/palestina/their-view', 'lastmod' => sitemap_file_lastmod(__DIR__ . '/palestina-their-view.php', $latestPostDate)];
    if (!empty($authorHasActivePost[''])) {
        $urls[] = ['loc' => $baseUrl . '/penulis/admin', 'lastmod' => $authorLatestPostDate['']];
    }
    if (is_readable(__DIR__ . '/authors_helper.php')) {
        require_once __DIR__ . '/authors_helper.php';
        if (function_exists('authors_all')) {
            foreach (authors_all() as $a) {
                $uname = trim((string) ($a['username'] ?? ''));
                $aid = trim((string) ($a['id'] ?? ''));
                if ($uname !== '' && $aid !== '' && !empty($authorHasActivePost[$aid])) {
                    $urls[] = ['loc' => $baseUrl . '/penulis/' . rawurlencode($uname), 'lastmod' => $authorLatestPostDate[$aid]];
                }
            }
        }
    }

    return $urls;
}

function sitemap_xml(array $urls)
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $u) {
        $xml .= '  <url>' . "\n";
        $xml .= '    <loc>' . sitemap_h($u['loc']) . '</loc>' . "\n";
        $xml .= '    <lastmod>' . sitemap_h($u['lastmod']) . '</lastmod>' . "\n";
        $xml .= '  </url>' . "\n";
    }
    $xml .= '</urlset>' . "\n";

    return $xml;
}

if (!defined('SITEMAP_LIBRARY')) {
    header('Content-Type: application/xml; charset=utf-8');
    echo sitemap_xml(sitemap_urls(SITEMAP_BASE_URL));
}
