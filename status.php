<?php
// Insight + health dashboard endpoint. Accepts ?event=slug to increment counters, otherwise returns summary.

require_once __DIR__ . '/s3_helper.php';
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/hosting_storage_helper.php';
require_once __DIR__ . '/maintenance_guard.php';
require_once __DIR__ . '/security_helper.php';

if (!defined('SITEMAP_LIBRARY')) {
	define('SITEMAP_LIBRARY', true);
}
require_once __DIR__ . '/sitemap.php';

$start = microtime(true);
$storeFile = __DIR__ . '/insights.json';
$todayKey = date('Y-m-d');
$defaultData = [
	'total' => 0,
	'events' => [],
	'history' => [],
	'updated_at' => date('c'),
];

$viewParam = $_GET['view'] ?? '';
$view = ($viewParam === 'json') ? 'json' : 'ui';

// Retensi analytics: cegah insights.cache.json (dan payload S3-nya) tumbuh
// selamanya karena event unik/harian. Angka ini cukup untuk dashboard 14 hari.
const INSIGHTS_MAX_HISTORY_DAYS = 180;
const INSIGHTS_MAX_EVENT_KEYS = 2000;
const INSIGHTS_MAX_DAY_EVENT_KEYS = 500;

function normalizeInsights(array $events, array $history): array
{
    foreach ($events as $k => $v) $events[$k] = (int) $v;
    if (count($events) > INSIGHTS_MAX_EVENT_KEYS) {
        arsort($events);
        $events = array_slice($events, 0, INSIGHTS_MAX_EVENT_KEYS, true);
    }

    ksort($history);
    if (count($history) > INSIGHTS_MAX_HISTORY_DAYS) {
        $history = array_slice($history, -INSIGHTS_MAX_HISTORY_DAYS, null, true);
    }
    foreach ($history as $day => $row) {
        $dayEvents = is_array($row['events'] ?? null) ? $row['events'] : [];
        foreach ($dayEvents as $k => $v) $dayEvents[$k] = (int) $v;
        if (count($dayEvents) > INSIGHTS_MAX_DAY_EVENT_KEYS) {
            arsort($dayEvents);
            $dayEvents = array_slice($dayEvents, 0, INSIGHTS_MAX_DAY_EVENT_KEYS, true);
        }
        $history[$day] = [
            'total' => (int) ($row['total'] ?? 0),
            'events' => $dayEvents,
        ];
    }
    return [$events, $history];
}

function respond(array $data, int $code = 200): void
{
	if ($code >= 400 && function_exists('ukmi_is_browser_document_request') && ukmi_is_browser_document_request()) {
		$msg = (string) ($data['error'] ?? $data['message'] ?? 'Permintaan tidak dapat diproses.');
		ukmi_respond_error($code, false, [
			'headline' => 'Status Layanan',
			'message' => $msg . ' (' . $code . ')',
			'subdesc' => 'Endpoint pemantauan status layanan UKMI POLMED.',
		]);
	}
	http_response_code($code);
	header('Content-Type: application/json');
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

function loadInsights(string $path, array $fallback): array
{
	$data = store_read_json($path);
	if (!is_array($data)) {
		return $fallback;
	}
	$events = $data['events'] ?? [];
	$history = $data['history'] ?? [];
	[$events, $history] = normalizeInsights(
		is_array($events) ? $events : [],
		is_array($history) ? $history : []
	);
	return [
		'total' => (int) ($data['total'] ?? 0),
		'events' => $events,
		'history' => $history,
		'updated_at' => $data['updated_at'] ?? date('c'),
	];
}

function saveInsights(string $path, array $data): bool
{
	return store_save_json($path, $data);
}

function sumPrefixes(array $events, array $prefixes): int
{
	$total = 0;
	foreach ($events as $name => $count) {
		foreach ($prefixes as $prefix) {
			if (strpos($name, $prefix) === 0) {
				$total += (int) $count;
				break;
			}
		}
	}
	return $total;
}

function buildDataFolderTree(): array
{
	$prefix = function_exists('s3_prefix') ? (string) s3_prefix() : '';
	$res = function_exists('s3_list_objects') ? s3_list_objects($prefix) : ['ok' => false, 'objects' => []];
	if (empty($res['ok']) || empty($res['objects'])) {
		$res = function_exists('s3_list_objects') ? s3_list_objects('') : ['ok' => false, 'objects' => []];
		$prefix = '';
	}

	$objects = is_array($res['objects'] ?? null) ? $res['objects'] : [];
	$rootLabel = trim($prefix, '/');
	if ($rootLabel === '') {
		$rootLabel = 'storage';
	}

	$root = [
		'name' => $rootLabel,
		'path' => '',
		'size_bytes' => 0,
		'children' => [],
	];
	$folderPaths = [];
	$totalObjects = 0;
	$largestBytes = 0;
	$downloadLimitBytes = 20971520; // 20 MB (Telegram Bot API getFile limit)
	$uploadLimitBytes = 52428800;   // 50 MB (Telegram Bot API upload limit)
	$overDownloadLimit = 0;

	foreach ($objects as $obj) {
		$key = ltrim(str_replace('\\', '/', (string) ($obj['key'] ?? '')), '/');
		if ($key === '') {
			continue;
		}
		if ($prefix !== '' && strpos($key, $prefix) === 0) {
			$key = ltrim(substr($key, strlen($prefix)), '/');
		}
		$size = max(0, (int) ($obj['size'] ?? 0));
		$root['size_bytes'] += $size;
		$totalObjects++;
		if ($size > $largestBytes) {
			$largestBytes = $size;
		}
		if ($size > $downloadLimitBytes) {
			$overDownloadLimit++;
		}

		$parts = array_values(array_filter(explode('/', $key), static fn($p) => $p !== ''));
		if (count($parts) <= 1) {
			// File langsung di root: hanya dihitung ke total root, tidak ditampilkan sebagai node file.
			continue;
		}
		// Buang segmen terakhir (nama file) sehingga hanya folder yang dibangun.
		array_pop($parts);

		$cursor = &$root;
		$accPath = '';
		foreach ($parts as $folderName) {
			$accPath = $accPath === '' ? $folderName : ($accPath . '/' . $folderName);
			if (!isset($cursor['children'][$folderName])) {
				$cursor['children'][$folderName] = [
					'name' => $folderName,
					'path' => $accPath,
					'size_bytes' => 0,
					'children' => [],
				];
				$folderPaths[$accPath] = true;
			}
			$cursor['children'][$folderName]['size_bytes'] += $size;
			$cursor = &$cursor['children'][$folderName];
		}
		unset($cursor);
	}

	$finalize = static function (array $node) use (&$finalize): array {
		$children = array_values($node['children']);
		usort($children, static function ($a, $b) {
			if ($a['size_bytes'] !== $b['size_bytes']) {
				return $b['size_bytes'] <=> $a['size_bytes'];
			}
			return strcasecmp($a['name'], $b['name']);
		});
		$node['children'] = array_map($finalize, $children);
		return $node;
	};

	$finalRoot = $finalize($root);
	return [
		'tree' => [
			'root' => $finalRoot['name'],
			'total_bytes' => $finalRoot['size_bytes'],
			'folder_count' => count($folderPaths),
			'children' => $finalRoot['children'],
		],
		'fair_use' => [
			'total_objects' => $totalObjects,
			'total_bytes' => $finalRoot['size_bytes'],
			'avg_object_bytes' => $totalObjects > 0 ? (int) round($finalRoot['size_bytes'] / $totalObjects) : 0,
			'largest_object_bytes' => $largestBytes,
			'download_limit_bytes' => $downloadLimitBytes,
			'upload_limit_bytes' => $uploadLimitBytes,
			'objects_over_download_limit' => $overDownloadLimit,
			'status' => $overDownloadLimit === 0 ? 'Wajar' : 'Perlu Perhatian',
		],
	];
}

function fetchDocsBiSummary(): ?array
{
	$cacheFile = function_exists('seo_cache_path') ? seo_cache_path('docs-bi-summary.json') : '';
	if ($cacheFile !== '' && is_readable($cacheFile) && (time() - (int) @filemtime($cacheFile)) < 300) {
		$cached = json_decode((string) @file_get_contents($cacheFile), true);
		if (is_array($cached) && isset($cached['total'], $cached['pages']) && is_array($cached['pages'])) {
			return $cached;
		}
	}

	$url = 'https://docs-bi.ukmipolmed.my.id/summary';
	$raw = false;
	if (function_exists('curl_init')) {
		$ch = @curl_init($url);
		if ($ch) {
			@curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_TIMEOUT => 3,
				CURLOPT_CONNECTTIMEOUT => 2,
				CURLOPT_FOLLOWLOCATION => true,
			]);
			$res = @curl_exec($ch);
			$code = (int) @curl_getinfo($ch, CURLINFO_HTTP_CODE);
			if (PHP_VERSION_ID < 80000) { curl_close($ch); }
			if (is_string($res) && $res !== '' && $code >= 200 && $code < 300) {
				$raw = $res;
			}
		}
	}
	if (!is_string($raw) || $raw === '') {
		$ctx = stream_context_create([
			'http' => [
				'method' => 'GET',
				'timeout' => 2.0,
				'ignore_errors' => true,
			],
		]);
		$raw = @file_get_contents($url, false, $ctx);
	}
	if (!is_string($raw) || $raw === '') {
		return null;
	}
	$decoded = json_decode($raw, true);
	if (!is_array($decoded) || empty($decoded['ok']) || !is_array($decoded['pages'] ?? null)) {
		return null;
	}
	$pages = [];
	foreach ($decoded['pages'] as $slug => $cnt) {
		$clean = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $slug));
		if ($clean !== '') {
			$pages[$clean] = max(0, (int) $cnt);
		}
	}
	arsort($pages);
	$result = [
		'total' => max(0, (int) ($decoded['total'] ?? array_sum($pages))),
		'pages' => $pages,
	];
	if ($cacheFile !== '' && $result['total'] > 0) {
		@file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES), LOCK_EX);
	}
	return $result;
}

function buildSummary(array $insights, string $todayKey, string $storeFile, float $start, bool $forceHostingScan = false): array
{
	$top = $insights['events'];
	arsort($top);
	$top = array_slice($top, 0, 10, true);

	$historyDays = array_keys($insights['history']);
	sort($historyDays);
	$recentHistory = [];
	foreach (array_slice($historyDays, -14) as $day) {
		$dayData = $insights['history'][$day] ?? ['total' => 0, 'events' => []];
		$recentHistory[] = [
			'date' => $day,
			'total' => (int) ($dayData['total'] ?? 0),
			'events' => is_array($dayData['events'] ?? null) ? $dayData['events'] : [],
		];
	}

	$docsViewsByPage = [];
	foreach ($insights['events'] as $name => $count) {
		if (strpos($name, 'docs_view_') === 0) {
			$pageKey = substr($name, strlen('docs_view_'));
			if ($pageKey !== '') {
				$docsViewsByPage[$pageKey] = (int) $count;
			}
		}
	}
	arsort($docsViewsByPage);

	$blogViewsBySlug = [];
	foreach ($insights['events'] as $name => $count) {
		if (strpos($name, 'blog_view_') === 0) {
			$slug = substr($name, strlen('blog_view_'));
			if ($slug !== '') {
				$blogViewsBySlug[$slug] = (int) $count;
			}
		}
	}

	$homeViews = sumPrefixes($insights['events'], ['home_view']);
	$ctaDaftarTotal = sumPrefixes($insights['events'], ['cta_daftar', 'cta_daftar_', 'cta_daftar-']);
	$engagement = [
		// CTA non-daftar saja; klik daftar dihitung di panel Conversion agar tidak dobel.
		'cta_clicks' => max(0, sumPrefixes($insights['events'], ['cta_']) - $ctaDaftarTotal),
		'doc_opens' => sumPrefixes($insights['events'], ['doc_']),
		'divisi_opens' => sumPrefixes($insights['events'], ['divisi_']),
		'social_clicks' => sumPrefixes($insights['events'], ['social_']),
		'nav_blog_clicks' => sumPrefixes($insights['events'], ['nav_blog']),
		'blog_comments' => sumPrefixes($insights['events'], ['blog_comment_']),
		'saran_submits' => sumPrefixes($insights['events'], ['saran_submit']),
		'share_clicks' => sumPrefixes($insights['events'], ['share_']),
	];

	$formClicks = sumPrefixes($insights['events'], ['cta_daftar', 'cta_daftar_', 'cta_daftar-', 'form_', 'daftar_', 'daftar-']);
	$conversion = [
		'form_clicks' => $formClicks,
		'nav_daftar' => $insights['events']['nav_daftar'] ?? 0,
		'footer_daftar' => $insights['events']['footer_daftar'] ?? 0,
		'cta_daftar_banner' => $insights['events']['cta_daftar_banner'] ?? 0,
		'conversion_rate_pct' => $homeViews > 0 ? round(($formClicks / $homeViews) * 100, 1) : 0,
	];

	$insightCache = store_cache_actual_file('insights');
	$sizeBytes = store_cache_size('insights');
	$sizeMB = round($sizeBytes / (1024 * 1024), 2);

	// Satu kolam kapasitas: seluruh data runtime mengikuti sisa kuota S3.
	$storagePool = s3_storage_pool(true);

	$sitemapScript = __DIR__ . '/sitemap.php';
	$robotsPath = __DIR__ . '/robots.txt';
	$sitemapUrls = function_exists('sitemap_urls') ? sitemap_urls() : [];
	$sitemapLastmod = '';
	$sitemapPostCount = 0;
	foreach ($sitemapUrls as $u) {
		if (($u['lastmod'] ?? '') > $sitemapLastmod) {
			$sitemapLastmod = $u['lastmod'];
		}
		$loc = rtrim((string) ($u['loc'] ?? ''), '/');
		if (strpos($loc, '/blog/') !== false && substr($loc, -6) !== '/arsip') {
			$sitemapPostCount++;
		}
	}
	$robotsContent = is_readable($robotsPath) ? (string) @file_get_contents($robotsPath) : '';
	$sitemapInfo = [
		'type' => 'dynamic',
		'endpoint' => '/sitemap.xml',
		'script_exists' => file_exists($sitemapScript),
		'script_updated_at' => file_exists($sitemapScript) ? date('c', (int) filemtime($sitemapScript)) : null,
		'url_count' => count($sitemapUrls),
		'blog_post_count' => $sitemapPostCount,
		'lastmod_newest' => $sitemapLastmod !== '' ? $sitemapLastmod : null,
		'legacy_static_xml' => file_exists(__DIR__ . '/sitemap.xml'),
		'declared_in_robots' => (bool) preg_match('~^\s*Sitemap:\s*\S*sitemap\.xml\s*$~mi', $robotsContent),
	];

	$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
		|| (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
		|| (isset($_SERVER['HTTP_CF_VISITOR']) && stripos((string) $_SERVER['HTTP_CF_VISITOR'], 'https') !== false);

	$technical = [
		'insights_file' => [
			'exists' => is_readable(store_cache_actual_file('insights')) || s3_available(),
			'storage' => 's3',
			'writable' => s3_available(),
			'pointer_exists' => file_exists(__DIR__ . '/data.json'),
			'cache_file' => basename($insightCache),
			'cache_compressed' => substr($insightCache, -3) === '.gz',
			'size_bytes' => $sizeBytes,
			'size_mb' => $sizeMB,
		],
		'robots_txt' => file_exists($robotsPath),
		'sitemap' => $sitemapInfo,
		'https' => $isHttps,
		'runtime_ms' => round((microtime(true) - $start) * 1000, 2),
	];

	// data.json lokal hanyalah pointer; payload sebenarnya di S3 (prefix data/).
	$dataJsonPath = __DIR__ . '/data.json';
	$sharded = function_exists('data_store_is_sharded') && data_store_is_sharded();
	$dataCache = $sharded ? '' : store_cache_actual_file('data');
	$dataPayloadBytes = $sharded ? data_store_cache_size() : store_cache_size('data');
	$dataJsonInfo = [
		'exists' => file_exists($dataJsonPath),
		'readable' => is_readable($dataJsonPath),
		'role' => 'pointer',
		'payload_source' => 's3',
		'sharded' => $sharded,
		'payload_key' => $sharded
			? data_store_key('manifest.json')
			: (function_exists('store_key') ? store_key('data') : null),
		'pointer_bytes' => file_exists($dataJsonPath) ? (int) filesize($dataJsonPath) : 0,
		'cache_file' => $dataCache !== '' ? basename($dataCache) : '',
		'cache_compressed' => $dataCache !== '' && substr($dataCache, -3) === '.gz',
		'size_bytes' => $dataPayloadBytes,
		'size_mb' => round($dataPayloadBytes / (1024*1024), 2),
	];

	// Pemakaian komentar & jumlah artikel dibaca dari index pecahan, tanpa memuat semua artikel.
	$commentsInfo = [
		'used_bytes' => 0,
		'used_mb' => 0,
	];
	$blogPublished = 0;
	$blogArchived = 0;
	if ($sharded) {
		$used = 0;
		foreach (data_store_posts_index_read() as $row) {
			$used += max(0, (int) ($row['comments_bytes'] ?? 0));
			if (empty($row['archived'])) {
				$blogPublished++;
			} else {
				$blogArchived++;
			}
		}
		$commentsInfo['used_bytes'] = $used;
		$commentsInfo['used_mb'] = round($used / (1024*1024), 3);
	} else {
		$cfg = store_read_json($dataJsonPath);
		if (is_array($cfg)) {
			if (!empty($cfg['posts']) && is_array($cfg['posts'])) {
				$blogPublished = count($cfg['posts']);
				$all = [];
				foreach ($cfg['posts'] as $p) {
					$all[] = $p['comments'] ?? [];
				}
				$enc = json_encode($all, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
				if ($enc !== false) {
					$used = strlen($enc);
					$commentsInfo['used_bytes'] = $used;
					$commentsInfo['used_mb'] = round($used / (1024*1024), 3);
				}
			}
			if (!empty($cfg['archived_posts']) && is_array($cfg['archived_posts'])) {
				$blogArchived = count($cfg['archived_posts']);
			}
		}
	}

	$uploadsStats = function_exists('s3_uploads_stats') ? s3_uploads_stats() : null;
	$uploadsBytes = $uploadsStats ? (int) $uploadsStats['bytes_used'] : 0;

	$technical['data_json'] = $dataJsonInfo;
	$technical['uploads'] = [
		'storage' => 's3',
		'prefix' => function_exists('s3_prefix') ? s3_prefix() . 'uploads/' : 'uploads/',
		'tracked' => $uploadsStats !== null,
		'file_count' => $uploadsStats ? (int) $uploadsStats['objects'] : 0,
		'size_bytes' => $uploadsBytes,
		'size_mb' => round($uploadsBytes / (1024 * 1024), 2),
		'updated_at' => $uploadsStats['updated_at'] ?? null,
	];
	$technical['comments_storage'] = $commentsInfo;
	if (function_exists('assessments_store_is_sharded') && assessments_store_is_sharded()) {
		$aidx = assessments_store_index_read();
		$responses = 0;
		foreach ($aidx as $a) $responses += max(0, (int) ($a['response_count'] ?? 0));
		$technical['assessments_storage'] = [
			'storage' => 's3',
			'sharded' => true,
			'assessments' => count($aidx),
			'responses' => $responses,
			'cache_bytes' => assessments_store_cache_size(),
		];
	}
	if (function_exists('data_store_shard_read')) {
		$ksData = data_store_shard_read('kotak_saran.json', ['posts' => []]);
		$ksPostsList = is_array($ksData['posts'] ?? null) ? $ksData['posts'] : [];
		$countKsComments = static function (array $list) use (&$countKsComments): int {
			$total = 0;
			foreach ($list as $item) {
				if (!is_array($item)) {
					continue;
				}
				$total++;
				if (!empty($item['replies']) && is_array($item['replies'])) {
					$total += $countKsComments($item['replies']);
				}
			}
			return $total;
		};
		$ksComments = 0;
		foreach ($ksPostsList as $ksPost) {
			if (is_array($ksPost) && !empty($ksPost['comments']) && is_array($ksPost['comments'])) {
				$ksComments += $countKsComments($ksPost['comments']);
			}
		}
		$technical['kotak_saran_storage'] = [
			'storage' => 's3',
			'posts' => count($ksPostsList),
			'comments' => $ksComments,
		];
	}
	$mentoringMode = is_dir(__DIR__ . '/terpadu/mai/mentoring')
		? 'prod'
		: (is_dir(__DIR__ . '/terpadu/mentoring-agama-islam/kelola-kelompok-mentoring') ? 'local' : 'missing');
	$technical['mentoring_module'] = [
		'available' => $mentoringMode !== 'missing',
		'mode' => $mentoringMode,
	];
	$technical['storage_model'] = [
		'data_json_role' => 'pointer',
		'data_json_location' => 's3',
		'data_prefix' => function_exists('s3_prefix') ? s3_prefix() . 'data/' : 'data/',
		'local_cache' => SEO_CACHE_DIR_NAME . '/',
		'local_cache_max_bytes' => function_exists('seo_cache_max_bytes') ? seo_cache_max_bytes() : null,
		'local_cache_max_file_bytes' => function_exists('seo_cache_max_file_bytes') ? seo_cache_max_file_bytes() : null,
		'local_cache_max_files' => function_exists('seo_cache_config') ? (int) (seo_cache_config()['max_files'] ?? 0) : null,
		'media_source' => 's3',
		'media_limit_source' => 's3_remaining',
	];
	$technical['s3_storage'] = $storagePool ? [
		'source' => $storagePool['source'] ?? 'telegram',
		'mode' => $storagePool['mode'] ?? 'fair_use',
		'bytes_used' => $storagePool['used_bytes'],
		'objects' => $storagePool['objects'],
		'updated_at' => $storagePool['updated_at'],
		'limit_bytes' => $storagePool['limit_bytes'],
		'remaining_bytes' => $storagePool['remaining_bytes'],
		'percent_used' => $storagePool['percent_used'],
		'policy' => $storagePool['policy'] ?? null,
	] : null;
	if (session_status() !== PHP_SESSION_ACTIVE) @session_start();
	$isAdminSession = !empty($_SESSION['admin_logged_in']) && ($_SESSION['role'] ?? '') === 'admin';
	$technical['hosting_storage'] = ($isAdminSession && function_exists('hosting_storage_pool'))
		? hosting_storage_pool($forceHostingScan)
		: null;
	$treeAndFairUse = buildDataFolderTree();
	$technical['data_tree'] = $treeAndFairUse['tree'];
	$technical['fair_use'] = $treeAndFairUse['fair_use'];

	$docsBi = fetchDocsBiSummary();
	$docsViewsTotal = $docsBi !== null ? $docsBi['total'] : sumPrefixes($insights['events'], ['docs_view']);
	if ($docsBi !== null) {
		$docsViewsByPage = $docsBi['pages'];
	}

	$orgSpecific = [
		'agenda_updates' => ($insights['events']['agenda_admin_update'] ?? 0) + ($insights['events']['blog_admin_update'] ?? 0),
		'blog_posts_published' => $blogPublished,
		'blog_posts_archived' => $blogArchived,
		'blog_views_total' => array_sum($blogViewsBySlug),
		'blog_views_by_slug' => $blogViewsBySlug,
		'home_views' => $homeViews,
		'faq_views' => sumPrefixes($insights['events'], ['faq_view']),
		'mentoring_views' => sumPrefixes($insights['events'], ['mentoring_view']),
		'docs_views' => $docsViewsTotal,
		'docs_views_by_page' => $docsViewsByPage,
	];

	$traffic = [
		'lifetime_total' => (int) ($insights['total'] ?? 0),
		'today_total' => (int) (($insights['history'][$todayKey]['total'] ?? 0)),
		'top_events' => $top,
	];

	return [
		'ok' => true,
		'meta' => [
			'generated_at' => date('c'),
			'php_version' => PHP_VERSION,
		],
		'traffic' => $traffic,
		'engagement' => $engagement,
		'conversion' => $conversion,
		'technical' => $technical,
		'org_specific' => $orgSpecific,
		'recent_history' => $recentHistory,
		'history_available_days' => array_keys($insights['history']),
	];
}

$eventRaw = $_GET['event'] ?? $_POST['event'] ?? '';
$event = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $eventRaw);

$insights = loadInsights($storeFile, $defaultData);

function isAllowedInsightEvent(string $event): bool
{
	if ($event === '' || strlen($event) > 120) {
		return false;
	}
	$exact = [
		'home_view',
		'faq_view',
		'mentoring_view',
		'docs_view',
		'divisi_open',
		'nav_daftar',
		'footer_daftar',
		'nav_blog',
		'saran_submit',
		'blog_comment_submit',
		'agenda_admin_update',
		'blog_admin_update',
	];
	if (in_array($event, $exact, true)) {
		return true;
	}
	foreach (['blog_view_', 'docs_view_', 'cta_', 'doc_', 'social_', 'share_', 'form_', 'daftar_', 'daftar-'] as $prefix) {
		if (strpos($event, $prefix) === 0 && strlen($event) > strlen($prefix)) {
			return true;
		}
	}
	return false;
}

if ($event !== '') {
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
		respond(['ok' => false, 'error' => 'Method not allowed'], 405);
	}
	if (!isAllowedInsightEvent($event)) {
		respond(['ok' => false, 'error' => 'Invalid event'], 400);
	}
	if (function_exists('ukmi_rate_limit') && ukmi_rate_limit('status_event', 60, 60)) {
		respond(['ok' => false, 'error' => 'Too many requests'], 429);
	}
	$insights['events'][$event] = (int) ($insights['events'][$event] ?? 0) + 1;
	$insights['total'] = (int) ($insights['total'] ?? 0) + 1;
	$insights['updated_at'] = date('c');

	if (!isset($insights['history'][$todayKey])) {
		$insights['history'][$todayKey] = ['total' => 0, 'events' => []];
	}
	$insights['history'][$todayKey]['total'] = (int) ($insights['history'][$todayKey]['total'] ?? 0) + 1;
	$insights['history'][$todayKey]['events'][$event] = (int) ($insights['history'][$todayKey]['events'][$event] ?? 0) + 1;
	$eventCount = (int) $insights['events'][$event];
	[$insights['events'], $insights['history']] = normalizeInsights($insights['events'], $insights['history']);

	if (!saveInsights($storeFile, $insights)) {
		respond(['ok' => false, 'error' => 'Cannot persist insight data'], 500);
	}

	respond([
		'ok' => true,
		'event' => $event,
		'count' => $eventCount,
		'total' => $insights['total'],
		'today' => $insights['history'][$todayKey] ?? ['total' => 0, 'events' => []],
		'updated_at' => $insights['updated_at'],
	]);
}

$forceHostingScan = !empty($_GET['storage_refresh'])
	&& function_exists('maintenance_authorized')
	&& maintenance_authorized();
$summary = buildSummary($insights, $todayKey, $storeFile, $start, $forceHostingScan);

if ($view === 'ui') {
	// Simple BI-style dashboard UI.
	header('Content-Type: text/html; charset=utf-8');
	header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
	header('X-Robots-Tag: noindex, nofollow');
	$sub = (string) ($_GET['sub'] ?? '');
	if ($sub === 'docs') {
		$docsTotal = (int) ($summary['org_specific']['docs_views'] ?? 0);
		$docsPages = is_array($summary['org_specific']['docs_views_by_page'] ?? null) ? $summary['org_specific']['docs_views_by_page'] : [];
		$topDocPage = '-';
		$topDocCount = 0;
		if (!empty($docsPages)) {
			$firstKey = (string) array_key_first($docsPages);
			$topDocPage = $firstKey === 'beranda' ? '/' : '/' . str_replace('_', '/', $firstKey) . '/';
			$topDocCount = (int) $docsPages[$firstKey];
		}
		?><!doctype html>
		<html lang="id">
		<head>
			<meta charset="utf-8">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<meta name="robots" content="noindex, nofollow">
			<title>UKMI POLMED · BI Subdomain Docs</title>
			<link rel="icon" type="image/png" sizes="32x32" href="/logo-ukmi.png">
			<link rel="icon" type="image/png" sizes="16x16" href="/logo-ukmi.png">
			<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
		</head>
		<body class="page-status">
			<main>
				<header class="status-header">
					<div>
						<h1>Pemantauan Subdomain Docs</h1>
						<p class="status-subtitle">Rincian kunjungan seluruh halaman pada <strong>docs.ukmipolmed.my.id</strong>.</p>
					</div>
					<a class="btn-flat" href="/status" style="text-decoration:none;">← Kembali ke Dashboard BI</a>
				</header>

				<section class="status-section">
					<div class="status-metrics-grid">
						<div class="metric-block">
							<h3><span class="pill">Docs</span> Ringkasan</h3>
							<div class="kv">
								<div><span>Total Kunjungan Docs</span><strong id="docs-sub-total"><?php echo number_format($docsTotal, 0, ',', '.'); ?></strong></div>
								<div><span>Halaman Terpantau</span><strong id="docs-sub-count"><?php echo number_format(count($docsPages), 0, ',', '.'); ?></strong></div>
								<div><span>Halaman Terpopuler</span><strong id="docs-sub-top"><?php echo htmlspecialchars($topDocPage, ENT_QUOTES, 'UTF-8'); ?> (<?php echo number_format($topDocCount, 0, ',', '.'); ?>)</strong></div>
							</div>
						</div>
					</div>
				</section>

				<section class="status-section">
					<div class="section-head">
						<h2>Daftar Halaman Subdomain Docs</h2>
						<small>Diurutkan dari jumlah kunjungan tertinggi.</small>
					</div>
					<div id="docs-sub-list">
					<?php if (empty($docsPages)): ?>
						<p style="color:var(--muted);font-size:14px;">Memuat data kunjungan dari Worker Docs...</p>
					<?php else: ?>
						<div class="treeview">
							<?php
							$maxVal = max(1, (int) reset($docsPages));
							foreach ($docsPages as $slug => $cnt):
								$pathUrl = $slug === 'beranda' ? '/' : '/' . str_replace('_', '/', (string) $slug) . '/';
								$fullUrl = 'https://docs.ukmipolmed.my.id' . $pathUrl;
								$pct = round(((int) $cnt / $maxVal) * 100);
							?>
							<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border-bottom:1px solid rgba(148,163,184,0.16);">
								<div style="min-width:0;">
									<a href="<?php echo htmlspecialchars($fullUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" style="color:inherit;text-decoration:none;font-weight:600;"><?php echo htmlspecialchars($pathUrl, ENT_QUOTES, 'UTF-8'); ?></a>
									<div style="font-size:12px;color:var(--muted);">docs_view_<?php echo htmlspecialchars((string) $slug, ENT_QUOTES, 'UTF-8'); ?></div>
								</div>
								<div style="display:flex;align-items:center;gap:10px;min-width:160px;justify-content:flex-end;">
									<span class="tree-bar" style="width:90px;"><span style="width:<?php echo $pct; ?>%"></span></span>
									<strong><?php echo number_format((int) $cnt, 0, ',', '.'); ?></strong>
								</div>
							</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
					</div>
				</section>
			</main>
			<script>
			(() => {
				const fmt = (n) => Number(n || 0).toLocaleString('id-ID');
				const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
				fetch('https://docs-bi.ukmipolmed.my.id/summary')
					.then((r) => r.ok ? r.json() : null)
					.then((d) => {
						if (!d || !d.ok || !d.pages) return;
						const entries = Object.entries(d.pages).sort((a, b) => Number(b[1]) - Number(a[1]));
						const totalEl = document.getElementById('docs-sub-total');
						const countEl = document.getElementById('docs-sub-count');
						const topEl = document.getElementById('docs-sub-top');
						const listEl = document.getElementById('docs-sub-list');
						if (totalEl) totalEl.textContent = fmt(d.total);
						if (countEl) countEl.textContent = fmt(entries.length);
						if (topEl) {
							if (entries.length > 0) {
								const [k, v] = entries[0];
								const p = k === 'beranda' ? '/' : '/' + k.replace(/_/g, '/') + '/';
								topEl.textContent = p + ' (' + fmt(v) + ')';
							} else {
								topEl.textContent = '- (0)';
							}
						}
						if (listEl) {
							if (entries.length === 0) {
								listEl.innerHTML = '<p style="color:var(--muted);font-size:14px;">Belum ada data kunjungan per halaman yang tercatat.</p>';
							} else {
								const maxVal = Math.max(1, Number(entries[0][1]) || 1);
								listEl.innerHTML = '<div class="treeview">' + entries.map(([slug, cnt]) => {
									const pathUrl = slug === 'beranda' ? '/' : '/' + String(slug).replace(/_/g, '/') + '/';
									const fullUrl = 'https://docs.ukmipolmed.my.id' + pathUrl;
									const pct = Math.round((Number(cnt) / maxVal) * 100);
									return `<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;padding:10px 12px;border-bottom:1px solid rgba(148,163,184,0.16);"><div style="min-width:0;"><a href="${esc(fullUrl)}" target="_blank" rel="noopener" style="color:inherit;text-decoration:none;font-weight:600;">${esc(pathUrl)}</a><div style="font-size:12px;color:var(--muted);">docs_view_${esc(slug)}</div></div><div style="display:flex;align-items:center;gap:10px;min-width:160px;justify-content:flex-end;"><span class="tree-bar" style="width:90px;"><span style="width:${pct}%"></span></span><strong>${fmt(cnt)}</strong></div></div>`;
								}).join('') + '</div>';
							}
						}
					})
					.catch(() => {});
			})();
			</script>
		</body>
		</html><?php
		exit;
	}
	?><!doctype html>
	<html lang="id">
	<head>
		<meta charset="utf-8">
		<meta name="viewport" content="width=device-width, initial-scale=1.0">
		<meta name="robots" content="noindex, nofollow">
		<title>UKMI POLMED · BI Dashboard</title>
		<link rel="icon" type="image/png" sizes="32x32" href="/logo-ukmi.png">
		<link rel="icon" type="image/png" sizes="16x16" href="/logo-ukmi.png">
		<link rel="preconnect" href="https://fonts.googleapis.com">
		<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
		<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Manrope:wght@400;500;600&display=swap" rel="stylesheet">
		<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
	</head>
	<body class="page-status">
		<?php require __DIR__ . '/components/loading-overlay.php'; ?>
		<main>
			<header class="status-header">
				<div>
					<h1>BI &amp; Health Dashboard</h1>
					<p class="status-subtitle">Pemantauan trafik, interaksi, kesehatan sistem, dan struktur penyimpanan data.</p>
				</div>
				<small id="status-updated">Memuat data...</small>
			</header>

			<section class="status-section">
				<div class="status-metrics-grid">
					<div class="metric-block">
						<h3><span class="pill">Traffic</span> Lifetime &amp; Harian</h3>
						<div class="kv" id="kv-traffic"></div>
					</div>
					<div class="metric-block">
						<h3><span class="pill">Engagement</span> Interaksi</h3>
						<div class="kv" id="kv-engagement"></div>
					</div>
					<div class="metric-block">
						<h3><span class="pill">Conversion</span> Klik Daftar</h3>
						<div class="kv" id="kv-conv"></div>
					</div>
					<div class="metric-block">
						<h3><span class="pill">Org</span> Insight UKMI</h3>
						<div class="kv" id="kv-org"></div>
					</div>
					<div class="metric-block metric-block-wide">
						<h3><span class="pill">Tech/UX</span> Kesehatan &amp; Storage</h3>
						<div class="kv" id="kv-tech"></div>
					</div>
				</div>
			</section>

			<section class="status-section">
				<div class="section-head">
					<h2>Visualisasi Data</h2>
					<small>4 variasi diagram: tren harian, distribusi interaksi, top events, dan penggunaan wajar.</small>
				</div>
				<div class="status-charts-grid">
					<div class="chart-item">
						<h3><span class="pill">Line</span> Total Harian 14 Hari</h3>
						<div class="chart-wrap"><canvas id="chart-trend"></canvas></div>
						<div class="chart-note">Volume event per hari dari history yang tersimpan.</div>
					</div>
					<div class="chart-item">
						<h3><span class="pill">Donut</span> Distribusi Interaksi &amp; Konversi</h3>
						<div class="chart-wrap"><canvas id="chart-engagement"></canvas></div>
						<div class="chart-note">Proporsi klik CTA, dokumentasi, divisi, sosmed, bagikan, dan daftar.</div>
					</div>
					<div class="chart-item">
						<h3><span class="pill">Bar</span> Top Events</h3>
						<div class="chart-wrap"><canvas id="chart-top-events"></canvas></div>
						<div class="chart-note">Peringkat event dengan jumlah hit tertinggi.</div>
					</div>
					<div class="chart-item">
						<h3><span class="pill">Fair Use</span> Penggunaan Wajar Penyimpanan</h3>
						<div class="chart-wrap"><canvas id="chart-storage"></canvas></div>
						<div class="chart-note">Rasio ukuran file terbesar terhadap batas download 20 MB &amp; komposisi data.</div>
					</div>
				</div>
			</section>

			<section class="status-section">
				<div class="section-head">
					<div>
						<h2>Struktur Data</h2>
						<small id="tree-summary-meta">Hanya menampilkan folder beserta total ukurannya.</small>
					</div>
					<div class="tree-actions">
						<button type="button" class="btn-flat" id="btn-tree-expand">Buka Semua</button>
						<button type="button" class="btn-flat" id="btn-tree-collapse">Tutup Semua</button>
					</div>
				</div>
				<div class="treeview" id="data-treeview"></div>
			</section>
		</main>
		<?php require __DIR__ . '/components/status-scripts.php'; ?>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
	</body>
	</html><?php
	exit;
}

respond($summary);
