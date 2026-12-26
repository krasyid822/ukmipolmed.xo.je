<?php
require_once __DIR__ . '/html_helper.php';

/**
 * Helper pembersih teks HTML dari API/RSS portal berita.
 */
function palestina_clean_text(string $html, int $maxLen = 0): string
{
	$text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
	$text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';
	if ($maxLen > 0 && strlen($text) > $maxLen) {
		$cut = substr($text, 0, $maxLen);
		if (function_exists('mb_substr')) {
			$cut = mb_substr($text, 0, $maxLen, 'UTF-8');
		}
		$text = rtrim($cut, " \t\n\r.,;:-") . '…';
	}
	return $text;
}

/**
 * Daftar item cadangan ketika API/RSS eksternal gagal dijangkau.
 */
function palestina_fallback_items(): array
{
	$nowIso = gmdate('c');
	$nowTs = time();
	return [
		[
			'title' => 'Liputan Langsung Konflik Israel–Palestina',
			'excerpt' => 'Akses langsung pembaruan berita terkini, analisis lapangan, dan laporan mendalam dari Al Jazeera.',
			'url' => 'https://www.aljazeera.com/tag/israel-palestine-conflict/',
			'source' => 'Al Jazeera',
			'published_at' => $nowIso,
			'timestamp' => $nowTs,
		],
		[
			'title' => 'Situasi Terkini Gaza & Tepi Barat',
			'excerpt' => 'Berita independen dan investigasi seputar perkembangan serangan Israel terbaru.',
			'url' => 'https://www.middleeasteye.net/topics/israel-war-gaza',
			'source' => 'Middle East Eye',
			'published_at' => $nowIso,
			'timestamp' => $nowTs,
		],
		[
			'title' => 'Laporan Jurnalisme Independen Palestina',
			'excerpt' => 'Publikasi daring dari jurnalis Palestina dan Israel mengenai hak asasi manusia dan situasi lapangan.',
			'url' => 'https://www.972mag.com/',
			'source' => '+972 Magazine',
			'published_at' => $nowIso,
			'timestamp' => $nowTs,
		],
		[
			'title' => 'Pembaruan Harian dari Al-Quds, Gaza & Tepi Barat',
			'excerpt' => 'Jaringan berita lapangan Quds News Network untuk memantau perkembangan terbaru.',
			'url' => 'https://qudsnen.co/',
			'source' => 'Quds News Network',
			'published_at' => $nowIso,
			'timestamp' => $nowTs,
		],
		[
			'title' => 'Data Kemanusiaan PBB (OCHA oPt)',
			'excerpt' => 'Laporan resmi situasi kemanusiaan dan kebutuhan darurat warga sipil di wilayah Palestina.',
			'url' => 'https://www.ochaopt.org/',
			'source' => 'OCHA oPt',
			'published_at' => $nowIso,
			'timestamp' => $nowTs,
		],
		[
			'title' => 'Gerakan Boikot Internasional (BDS Movement)',
			'excerpt' => 'Panduan resmi boikot, divestasi, dan sanksi internasional untuk solidaritas Palestina.',
			'url' => 'https://bdsmovement.net/',
			'source' => 'BDS Movement',
			'published_at' => $nowIso,
			'timestamp' => $nowTs,
		],
	];
}

/**
 * Terjemahkan judul & ringkasan item berita secara paralel.
 * Provider utama: clients5.google.com, fallback: api.mymemory.translated.net.
 */
function palestina_translate_items(array $items, string $targetLang, float $deadlineTs = 0.0): array
{
	if (empty($items) || !preg_match('/^[a-z]{2}$/', $targetLang) || !function_exists('curl_init') || !function_exists('curl_multi_init')) {
		return ['items' => $items, 'translated' => false];
	}
	if ($deadlineTs > 0 && microtime(true) >= $deadlineTs) {
		return ['items' => $items, 'translated' => false];
	}

	$ua = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';
	$pending = [];
	$anyTranslated = false;

	foreach ($items as $i => $item) {
		$srcLang = strtolower(trim((string) ($item['lang'] ?? 'en')));
		if ($srcLang === $targetLang) {
			$items[$i]['translated'] = true;
			$anyTranslated = true;
			continue;
		}
		$title = preg_replace('/\s+/u', ' ', trim((string) ($item['title'] ?? ''))) ?? '';
		$excerpt = preg_replace('/\s+/u', ' ', trim((string) ($item['excerpt'] ?? ''))) ?? '';
		if ($title === '' && $excerpt === '') {
			continue;
		}
		$pending[$i] = ['title' => $title, 'excerpt' => $excerpt, 'src_lang' => $srcLang];
	}

	if (empty($pending)) {
		return ['items' => $items, 'translated' => $anyTranslated];
	}

	// Putaran 1: clients5.google.com
	$mh = curl_multi_init();
	$requests = [];
	foreach ($pending as $i => $p) {
		$joined = $p['excerpt'] !== '' ? ($p['title'] . "\n" . $p['excerpt']) : $p['title'];
		$url = 'https://clients5.google.com/translate_a/t?client=dict-chrome-ex&sl=auto&tl='
			. rawurlencode($targetLang)
			. '&q='
			. rawurlencode($joined);
		$ch = curl_init($url);
		if ($ch === false) {
			continue;
		}
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_TIMEOUT => 4,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_USERAGENT => $ua,
		]);
		curl_multi_add_handle($mh, $ch);
		$requests[$i] = $ch;
	}

	$running = null;
	do {
		$status = curl_multi_exec($mh, $running);
		if ($running > 0) {
			curl_multi_select($mh, 0.5);
		}
	} while ($running > 0 && $status === CURLM_OK);

	$failed = [];
	foreach ($requests as $i => $ch) {
		$body = curl_multi_getcontent($ch);
		$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_multi_remove_handle($mh, $ch);

		$fullText = '';
		if (is_string($body) && $body !== '' && $httpCode >= 200 && $httpCode < 400) {
			$json = json_decode($body, true);
			if (is_array($json)) {
				if (isset($json[0]) && is_array($json[0]) && isset($json[0][0]) && is_string($json[0][0])) {
					$fullText = trim($json[0][0]);
				} elseif (isset($json[0]) && is_string($json[0])) {
					$fullText = trim($json[0]);
				}
			}
		}

		if ($fullText === '') {
			$failed[$i] = $pending[$i];
			continue;
		}

		if ($pending[$i]['excerpt'] !== '') {
			$lines = explode("\n", $fullText, 2);
			if (trim($lines[0] ?? '') !== '') {
				$items[$i]['title'] = trim($lines[0]);
			}
			if (trim($lines[1] ?? '') !== '') {
				$items[$i]['excerpt'] = trim($lines[1]);
			}
		} else {
			$items[$i]['title'] = $fullText;
		}
		$items[$i]['translated'] = true;
		$anyTranslated = true;
	}
	curl_multi_close($mh);

	// Putaran 2 (fallback): MyMemory API untuk item yang gagal di putaran 1
	if (!empty($failed) && ($deadlineTs <= 0 || microtime(true) < $deadlineTs)) {
		$mh2 = curl_multi_init();
		$requests2 = [];
		foreach ($failed as $i => $p) {
			$joined = $p['excerpt'] !== '' ? ($p['title'] . ' || ' . $p['excerpt']) : $p['title'];
			if (strlen($joined) > 480) {
				$joined = substr($joined, 0, 480);
			}
			$pair = ($p['src_lang'] !== '' && $p['src_lang'] !== $targetLang ? $p['src_lang'] : 'en') . '|' . $targetLang;
			$url = 'https://api.mymemory.translated.net/get?q=' . rawurlencode($joined) . '&langpair=' . rawurlencode($pair);
			$ch = curl_init($url);
			if ($ch === false) {
				continue;
			}
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_CONNECTTIMEOUT => 2,
				CURLOPT_TIMEOUT => 4,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_USERAGENT => $ua,
			]);
			curl_multi_add_handle($mh2, $ch);
			$requests2[$i] = $ch;
		}

		$running = null;
		do {
			$status = curl_multi_exec($mh2, $running);
			if ($running > 0) {
				curl_multi_select($mh2, 0.5);
			}
		} while ($running > 0 && $status === CURLM_OK);

		foreach ($requests2 as $i => $ch) {
			$body = curl_multi_getcontent($ch);
			$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_multi_remove_handle($mh2, $ch);

			if (!is_string($body) || $body === '' || $httpCode < 200 || $httpCode >= 400) {
				continue;
			}
			$json = json_decode($body, true);
			if (!is_array($json) || (int) ($json['responseStatus'] ?? 0) !== 200) {
				continue;
			}
			$fullText = trim(html_entity_decode((string) ($json['responseData']['translatedText'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
			if ($fullText === '') {
				continue;
			}
			if ($failed[$i]['excerpt'] !== '' && strpos($fullText, '||') !== false) {
				$parts = explode('||', $fullText, 2);
				if (trim($parts[0]) !== '') {
					$items[$i]['title'] = trim($parts[0]);
				}
				if (trim($parts[1]) !== '') {
					$items[$i]['excerpt'] = trim($parts[1]);
				}
			} else {
				$items[$i]['title'] = $fullText;
			}
			$items[$i]['translated'] = true;
			$anyTranslated = true;
		}
		curl_multi_close($mh2);
	}

	return ['items' => $items, 'translated' => $anyTranslated];
}

/**
 * Endpoint JSON proxy server-side: GET /palestina?api=feed
 * Mengambil berita terbaru secara paralel dari API JSON & RSS portal berita.
 */
if (isset($_GET['api']) && $_GET['api'] === 'feed') {
	@ini_set('display_errors', '0');
	header('Content-Type: application/json; charset=utf-8');
	header('Cache-Control: public, max-age=300');

	$apiStart = microtime(true);
	$targetLang = strtolower(trim((string) ($_GET['lang'] ?? '')));
	if (!preg_match('/^[a-z]{2}$/', $targetLang)) {
		$targetLang = '';
	}

	try {
		$cacheDir = __DIR__ . '/seo-cache';
		if (!is_dir($cacheDir)) {
			@mkdir($cacheDir, 0755, true);
		}
		if (!is_dir($cacheDir) || !is_writable($cacheDir)) {
			$cacheDir = rtrim(sys_get_temp_dir(), '/\\');
		}
		$cacheFile = rtrim($cacheDir, '/\\')
			. '/ukmi_palestina_feed_cache_'
			. ($targetLang !== '' ? $targetLang : 'raw')
			. '.json';
		$cacheTtl = 600;
		$forceRefresh = !empty($_GET['refresh']);

		if (!$forceRefresh && is_readable($cacheFile)) {
			$age = time() - (int) @filemtime($cacheFile);
			if ($age >= 0 && $age < $cacheTtl) {
				$cachedRaw = @file_get_contents($cacheFile);
				$cachedJson = is_string($cachedRaw) ? json_decode($cachedRaw, true) : null;
				if (is_array($cachedJson) && !empty($cachedJson['items'])) {
					$cachedJson['cached'] = true;
					echo json_encode($cachedJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
					exit;
				}
			}
		}

	$sources = [
		[
			'id' => 'aljazeera',
			'name' => 'Al Jazeera',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://www.aljazeera.com/xml/rss/all.xml',
			'filter' => '/palestin|gaza|israel|west bank|rafah|lebanon|idf|hamas|jerusalem/i',
		],
		[
			'id' => 'mee',
			'name' => 'Middle East Eye',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://www.middleeasteye.net/rss',
			'filter' => '/palestin|gaza|israel|west bank|rafah|lebanon|idf|hamas|jerusalem/i',
		],
		[
			'id' => 'ei',
			'name' => 'Electronic Intifada',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://electronicintifada.net/rss.xml',
			'filter' => '',
		],
		[
			'id' => '972mag',
			'name' => '+972 Magazine',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://www.972mag.com/feed/',
			'filter' => '',
		],
		[
			'id' => 'qudsnen',
			'name' => 'Quds News Network',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://qudsnen.co/feed/',
			'filter' => '',
		],
		[
			'id' => 'wafa',
			'name' => 'WAFA News Agency',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://english.wafa.ps/rss.aspx',
			'filter' => '',
		],
		[
			'id' => 'ocha',
			'name' => 'OCHA oPt (PBB)',
			'type' => 'rss',
			'lang' => 'en',
			'url' => 'https://www.ochaopt.org/rss.xml',
			'filter' => '',
		],
		[
			'id' => 'antara',
			'name' => 'Antara News',
			'type' => 'rss',
			'lang' => 'id',
			'url' => 'https://www.antaranews.com/rss/dunia.xml',
			'filter' => '/palestin|gaza|israel|rafah|lebanon|yerusalem/i',
		],
		[
			'id' => 'gnews_id',
			'name' => 'Google News (ID)',
			'type' => 'rss',
			'lang' => 'id',
			'url' => 'https://news.google.com/rss/search?q=Palestina+OR+Gaza+OR+Israel&hl=id&gl=ID&ceid=ID:id',
			'filter' => '',
		],
	];

	$items = [];
	$activeSources = [];

	if (function_exists('curl_init') && function_exists('curl_multi_init')) {
		$mh = curl_multi_init();
		$handles = [];
		foreach ($sources as $idx => $src) {
			$ch = curl_init($src['url']);
			if ($ch === false) {
				continue;
			}
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS => 3,
				CURLOPT_CONNECTTIMEOUT => 3,
				CURLOPT_TIMEOUT => 5,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
				CURLOPT_HTTPHEADER => ['Accept: application/rss+xml, application/xml, text/xml;q=0.9, */*;q=0.8'],
			]);
			curl_multi_add_handle($mh, $ch);
			$handles[$idx] = $ch;
		}

		$running = null;
		do {
			$status = curl_multi_exec($mh, $running);
			if ($running > 0) {
				curl_multi_select($mh, 0.5);
			}
		} while ($running > 0 && $status === CURLM_OK);

		foreach ($handles as $idx => $ch) {
			$src = $sources[$idx];
			$body = curl_multi_getcontent($ch);
			$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_multi_remove_handle($mh, $ch);

			if (!is_string($body) || $body === '' || $httpCode < 200 || $httpCode >= 400) {
				continue;
			}

			$sourceCount = 0;

			if ($src['type'] === 'rss' && function_exists('simplexml_load_string')) {
				$hasLibxml = function_exists('libxml_use_internal_errors');
				$prevUseErrors = $hasLibxml ? libxml_use_internal_errors(true) : false;
				$xml = @simplexml_load_string($body, 'SimpleXMLElement', LIBXML_NOCDATA);
				if ($hasLibxml) {
					libxml_clear_errors();
					libxml_use_internal_errors($prevUseErrors);
				}

				if ($xml !== false && isset($xml->channel->item)) {
					$matched = 0;
					foreach ($xml->channel->item as $entry) {
						if ($matched >= 3) {
							break;
						}
						$title = palestina_clean_text((string) ($entry->title ?? ''));
						$url = trim((string) ($entry->link ?? ''));
						$excerpt = palestina_clean_text((string) ($entry->description ?? ''), 160);
						$pubDate = (string) ($entry->pubDate ?? '');
						$ts = $pubDate !== '' ? (int) strtotime($pubDate) : 0;
						if ($title === '' || $url === '') {
							continue;
						}
						if ($src['filter'] !== '' && !preg_match($src['filter'], $title . ' ' . $excerpt)) {
							continue;
						}
						$items[] = [
							'title' => $title,
							'excerpt' => $excerpt,
							'url' => $url,
							'source' => $src['name'],
							'lang' => $src['lang'] ?? 'en',
							'published_at' => $ts > 0 ? gmdate('c', $ts) : '',
							'timestamp' => $ts,
						];
						$matched++;
						$sourceCount++;
					}
				}
			}

			if ($sourceCount > 0) {
				$activeSources[] = $src['name'];
			}
		}

		curl_multi_close($mh);
	}

	// Deduplikasi berdasarkan URL dan urutkan terbaru lebih dulu.
	$seen = [];
	$deduped = [];
	foreach ($items as $it) {
		$key = strtolower(rtrim($it['url'], '/'));
		if ($key === '' || isset($seen[$key])) {
			continue;
		}
		$seen[$key] = true;
		$deduped[] = $it;
	}
	usort($deduped, static function (array $a, array $b): int {
		return ($b['timestamp'] ?? 0) <=> ($a['timestamp'] ?? 0);
	});
	$deduped = array_slice($deduped, 0, 18);

	$wasTranslated = false;
	if (!empty($deduped) && $targetLang !== '') {
		$trResult = palestina_translate_items($deduped, $targetLang, $apiStart + 10.0);
		$deduped = $trResult['items'];
		$wasTranslated = !empty($trResult['translated']);
	}

	$isFallback = false;
	if (empty($deduped)) {
		$isFallback = true;
		$deduped = palestina_fallback_items();
	}

	$payload = [
		'ok' => true,
		'fetched_at' => gmdate('c'),
		'cached' => false,
		'fallback' => $isFallback,
		'lang' => $targetLang,
		'translated' => $wasTranslated,
		'sources_count' => count(array_unique($activeSources)),
		'sources' => array_values(array_unique($activeSources)),
		'count' => count($deduped),
		'items' => $deduped,
	];

	if (!$isFallback && ($targetLang === '' || $wasTranslated)) {
		@file_put_contents($cacheFile, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
	}

	echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
	} catch (\Throwable $e) {
		$fallbackItems = palestina_fallback_items();
		$payload = [
			'ok' => true,
			'fetched_at' => gmdate('c'),
			'cached' => false,
			'fallback' => true,
			'lang' => $targetLang,
			'translated' => false,
			'sources_count' => 0,
			'sources' => [],
			'count' => count($fallbackItems),
			'items' => $fallbackItems,
		];
		echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}
}

$host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'ukmipolmed.my.id'));
$scheme = 'https';
$baseUrl = $scheme . '://' . $host;
$canonicalUrl = $baseUrl . '/palestina';
$ogImageUrl = $baseUrl . '/logo-ukmi.png';
$pageTitle = 'Pantauan Berita & Jurnalis Palestina Terkini';
$pageDesc = 'Kumpulan tautan portal berita independen, live feed API portal berita, jurnalis lapangan, serta shortcut gerakan boikot internasional (BDS Movement) untuk memantau perkembangan terbaru aktivitas serangan Israel di Palestina.';

$boycottLinks = [
	[
		'name' => 'BDS Movement',
		'tag' => 'Gerakan Internasional',
		'desc' => 'Situs resmi gerakan Boikot, Divestasi, dan Sanksi (BDS) internasional untuk kebebasan, keadilan, dan kesetaraan Palestina.',
		'url' => 'https://bdsmovement.net/',
	],
	[
		'name' => 'Panduan Target Boikot Konsumen',
		'tag' => 'Daftar Prioritas BDS',
		'desc' => 'Panduan resmi BDS mengenai produk dan perusahaan prioritas untuk diboikot secara terarah dan efektif.',
		'url' => 'https://bdsmovement.net/get-involved/what-to-boycott',
	],
	[
		'name' => 'Who Profits Research Center',
		'tag' => 'Riset Korporasi',
		'desc' => 'Basis data riset independen yang mendokumentasikan keterlibatan perusahaan dalam industri pendudukan dan militer.',
		'url' => 'https://www.whoprofits.org/',
	],
];

$newsPortals = [
	[
		'name' => 'Al Jazeera',
		'region' => 'Internasional',
		'desc' => 'Liputan langsung, laporan mendalam, dan perkembangan terbaru konflik Israel–Palestina.',
		'url' => 'https://www.aljazeera.com/tag/israel-palestine-conflict/',
	],
	[
		'name' => 'Middle East Eye',
		'region' => 'Independen',
		'desc' => 'Berita terkini, investigasi, dan analisis seputar situasi di Gaza dan Tepi Barat.',
		'url' => 'https://www.middleeasteye.net/topics/israel-war-gaza',
	],
	[
		'name' => 'Electronic Intifada',
		'region' => 'Independen',
		'desc' => 'Publikasi daring independen yang fokus pada pemberitaan dan perspektif Palestina.',
		'url' => 'https://electronicintifada.net/',
	],
	[
		'name' => '+972 Magazine',
		'region' => 'Investigasi',
		'desc' => 'Jurnalisme independen oleh jurnalis Palestina dan Israel mengenai isu hak asasi dan politik.',
		'url' => 'https://www.972mag.com/',
	],
	[
		'name' => 'Quds News Network',
		'region' => 'Palestina',
		'desc' => 'Jaringan berita lapangan yang melaporkan peristiwa harian di Gaza, Al-Quds, dan Tepi Barat.',
		'url' => 'https://qudsnen.co/',
	],
	[
		'name' => 'WAFA News Agency',
		'region' => 'Resmi Palestina',
		'desc' => 'Kantor berita resmi Palestina (edisi bahasa Inggris) untuk pembaruan harian dan rilis resmi.',
		'url' => 'https://english.wafa.ps/',
	],
	[
		'name' => 'Antara News — Palestina',
		'region' => 'Indonesia',
		'desc' => 'Kumpulan berita berbahasa Indonesia dari kantor berita nasional mengenai isu Palestina.',
		'url' => 'https://www.antaranews.com/tag/palestina',
	],
	[
		'name' => 'OCHA oPt (PBB)',
		'region' => 'Data Kemanusiaan',
		'desc' => 'Laporan resmi Kantor PBB untuk Koordinasi Urusan Kemanusiaan mengenai situasi kemanusiaan di wilayah Palestina.',
		'url' => 'https://www.ochaopt.org/',
	],
];

$journalists = [
	[
		'name' => 'Motaz Azaiza',
		'handle' => '@motaz_azaiza',
		'platform' => 'Instagram',
		'desc' => 'Jurnalis foto yang mendokumentasikan dampak kemanusiaan serangan di Gaza.',
		'url' => 'https://www.instagram.com/motaz_azaiza/',
	],
	[
		'name' => 'Plestia Alaqad',
		'handle' => '@byplestia',
		'platform' => 'Instagram',
		'desc' => 'Jurnalis dan penulis yang membagikan laporan langsung serta kisah warga sipil.',
		'url' => 'https://www.instagram.com/byplestia/',
	],
	[
		'name' => 'Bisan Owda',
		'handle' => '@wizard_bisan1',
		'platform' => 'Instagram',
		'desc' => 'Pembuat film dan jurnalis lapangan dengan laporan harian dari Gaza.',
		'url' => 'https://www.instagram.com/wizard_bisan1/',
	],
	[
		'name' => 'Wael Al-Dahdouh',
		'handle' => '@wael_eldahdouh',
		'platform' => 'Instagram',
		'desc' => 'Jurnalis senior Al Jazeera yang dikenal atas liputan langsungnya dari garis depan.',
		'url' => 'https://www.instagram.com/wael_eldahdouh/',
	],
	[
		'name' => 'Hind Khoudary',
		'handle' => '@hindkhoudary',
		'platform' => 'Instagram',
		'desc' => 'Koresponden lapangan yang meliput kondisi pengungsi dan situasi terkini di Gaza.',
		'url' => 'https://www.instagram.com/hindkhoudary/',
	],
	[
		'name' => 'Younis Tirawi',
		'handle' => '@ytirawi',
		'platform' => 'X (Twitter)',
		'desc' => 'Jurnalis yang fokus pada peliputan situasi Tepi Barat dan verifikasi informasi lapangan.',
		'url' => 'https://x.com/ytirawi',
	],
	[
		'name' => 'Muhammad Smiry',
		'handle' => '@MuhammadSmiry',
		'platform' => 'X (Twitter)',
		'desc' => 'Jurnalis dan aktivis yang membagikan pembaruan cepat situasi harian dari Gaza.',
		'url' => 'https://x.com/MuhammadSmiry',
	],
	[
		'name' => 'CPJ (Journalist Casualties)',
		'handle' => 'cpj.org',
		'platform' => 'Laporan Independen',
		'desc' => 'Data resmi Committee to Protect Journalists mengenai keselamatan dan korban jurnalis dalam konflik.',
		'url' => 'https://cpj.org/2023/10/journalist-casualties-in-the-israel-gaza-conflict/',
	],
];
?>
<!doctype html>
<html lang="id">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
	<title><?php echo e($pageTitle); ?> – UKMI POLMED</title>
	<meta name="description" content="<?php echo e($pageDesc); ?>">
	<meta name="robots" content="index, follow">
	<link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
	<meta property="og:locale" content="id_ID">
	<meta property="og:type" content="website">
	<meta property="og:title" content="<?php echo e($pageTitle); ?> – UKMI POLMED">
	<meta property="og:description" content="<?php echo e($pageDesc); ?>">
	<meta property="og:url" content="<?php echo e($canonicalUrl); ?>">
	<meta property="og:image" content="<?php echo e($ogImageUrl); ?>">
	<meta property="og:image:alt" content="Logo UKMI Politeknik Negeri Medan">
	<meta name="twitter:card" content="summary_large_image">
	<meta name="twitter:title" content="<?php echo e($pageTitle); ?> – UKMI POLMED">
	<meta name="twitter:description" content="<?php echo e($pageDesc); ?>">
	<meta name="twitter:image" content="<?php echo e($ogImageUrl); ?>">
	<link rel="icon" type="image/png" sizes="192x192" href="/logo-ukmi.png">
	<link rel="icon" type="image/png" sizes="32x32" href="/logo-ukmi.png">
	<link rel="apple-touch-icon" sizes="180x180" href="/logo-ukmi.png">
	<meta name="theme-color" content="#0f172a">
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
	<script type="application/ld+json">
	<?php echo json_encode([
		'@context' => 'https://schema.org',
		'@graph' => [
			[
				'@type' => 'CollectionPage',
				'name' => $pageTitle,
				'description' => $pageDesc,
				'url' => $canonicalUrl,
				'isPartOf' => [
					'@type' => 'WebSite',
					'name' => 'UKMI Politeknik Negeri Medan',
					'url' => $baseUrl . '/',
				],
			],
			[
				'@type' => 'BreadcrumbList',
				'itemListElement' => [
					[
						'@type' => 'ListItem',
						'position' => 1,
						'name' => 'Beranda',
						'item' => $baseUrl . '/',
					],
					[
						'@type' => 'ListItem',
						'position' => 2,
						'name' => 'Pantauan Palestina',
						'item' => $canonicalUrl,
					],
				],
			],
		],
	], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT); ?>
	</script>
	<style>
		html { scroll-behavior: smooth; }
		body.page-palestina {
			margin: 0;
			min-height: 100vh;
			background:
				radial-gradient(circle at 12% -10%, rgba(34, 197, 94, 0.14), transparent 34%),
				radial-gradient(circle at 88% 4%, rgba(239, 68, 68, 0.1), transparent 30%),
				var(--bg);
			color: var(--text);
			font-family: 'Manrope', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
			line-height: 1.65;
		}
		[data-theme="light"] body.page-palestina {
			background:
				radial-gradient(circle at 12% -10%, rgba(30, 130, 76, 0.08), transparent 34%),
				radial-gradient(circle at 88% 4%, rgba(220, 38, 38, 0.06), transparent 30%),
				var(--bg);
		}
		body.page-palestina .palestina-wrap {
			max-width: 1180px;
			width: 100%;
			margin: 0 auto;
			padding: 34px clamp(16px, 2.5vw, 32px) 72px;
		}
		body.page-palestina .breadcrumb {
			font-size: 13px;
			color: var(--muted);
			margin-bottom: 18px;
		}
		body.page-palestina .breadcrumb a {
			color: var(--accent);
			text-decoration: none;
		}
		body.page-palestina .breadcrumb a:hover {
			text-decoration: underline;
		}
		body.page-palestina .btn {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			gap: 6px;
			min-height: 42px;
			padding: 9px 16px;
			border-radius: 12px;
			border: 1px solid var(--stroke);
			background: var(--panel-soft);
			color: var(--text);
			text-decoration: none;
			font-family: inherit;
			font-weight: 700;
			font-size: 13.5px;
			cursor: pointer;
			transition: transform 0.16s ease, border-color 0.16s ease, background 0.16s ease;
		}
		body.page-palestina .btn:hover {
			transform: translateY(-1px);
			border-color: var(--accent);
		}
		body.page-palestina .btn.primary {
			border: none;
			background: linear-gradient(135deg, var(--accent), var(--accent-2));
			color: #07120b;
		}
		[data-theme="light"] body.page-palestina .btn.primary {
			background: var(--color-primary);
			color: #ffffff;
		}
		body.page-palestina .palestina-btn-group {
			display: flex;
			flex-wrap: wrap;
			gap: 10px;
		}
		body.page-palestina .palestina-hero {
			display: grid;
			grid-template-columns: minmax(0, 1fr) 220px;
			gap: 24px;
			align-items: center;
			padding: 28px;
			border-radius: 22px;
			background: linear-gradient(145deg, rgba(255, 255, 255, 0.05), rgba(255, 255, 255, 0.015));
			border: 1px solid var(--stroke);
			box-shadow: var(--shadow);
			margin-bottom: 28px;
		}
		[data-theme="light"] body.page-palestina .palestina-hero {
			background: var(--color-white);
		}
		body.page-palestina .kicker {
			display: inline-block;
			margin-bottom: 10px;
			padding: 3px 11px;
			border-radius: 999px;
			border: 1px solid rgba(74, 222, 128, 0.4);
			background: rgba(74, 222, 128, 0.1);
			color: var(--ok);
			font-size: 12px;
			font-weight: 700;
			letter-spacing: 0.08em;
			text-transform: uppercase;
		}
		body.page-palestina h1 {
			margin: 0 0 10px;
			font-family: 'Space Grotesk', 'Manrope', sans-serif;
			font-size: clamp(25px, 3.8vw, 38px);
			line-height: 1.15;
			letter-spacing: -0.015em;
		}
		body.page-palestina .lead {
			margin: 0 0 18px;
			color: var(--muted);
			font-size: 15.5px;
			max-width: 68ch;
		}
		body.page-palestina .palestina-hero-media {
			display: flex;
			align-items: center;
			justify-content: center;
			background: transparent;
			border: none;
			box-shadow: none;
			padding: 0;
		}
		body.page-palestina .flag-assembly {
			position: relative;
			width: 220px;
			height: 220px;
		}
		body.page-palestina .flag-assembly .flag-pole {
			position: relative;
			z-index: 2;
			height: 220px;
			width: auto;
			display: block;
			border-radius: 0;
			box-shadow: none;
			background: transparent;
			pointer-events: none;
		}
		body.page-palestina .flag-assembly .flag-cloth {
			position: absolute;
			top: 18px;
			left: 94px;
			width: 118px;
			height: auto;
			z-index: 1;
			border-radius: 0;
			box-shadow: none;
			background: transparent;
		}
		body.page-palestina .palestina-section {
			margin-top: 34px;
		}
		body.page-palestina .palestina-section-head {
			display: flex;
			flex-wrap: wrap;
			align-items: flex-end;
			justify-content: space-between;
			gap: 12px;
			margin-bottom: 14px;
		}
		body.page-palestina .palestina-section h2 {
			margin: 0 0 4px;
			font-family: 'Space Grotesk', 'Manrope', sans-serif;
			font-size: 22px;
			letter-spacing: -0.01em;
		}
		body.page-palestina .section-desc {
			margin: 0;
			color: var(--muted);
			font-size: 14px;
		}
		body.page-palestina .live-status {
			display: inline-flex;
			align-items: center;
			gap: 7px;
			font-size: 12.5px;
			font-weight: 600;
			color: var(--muted);
			margin-top: 6px;
		}
		body.page-palestina .live-dot {
			width: 8px;
			height: 8px;
			border-radius: 50%;
			background: var(--ok);
			box-shadow: 0 0 0 0 rgba(74, 222, 128, 0.55);
			animation: palestinaPulse 1.8s infinite;
		}
		@keyframes palestinaPulse {
			0% { box-shadow: 0 0 0 0 rgba(74, 222, 128, 0.55); }
			70% { box-shadow: 0 0 0 8px rgba(74, 222, 128, 0); }
			100% { box-shadow: 0 0 0 0 rgba(74, 222, 128, 0); }
		}

		/* Live Bento Grid (random size & random order) */
		body.page-palestina .bento-grid {
			display: grid;
			grid-template-columns: repeat(12, minmax(0, 1fr));
			grid-auto-rows: minmax(150px, auto);
			grid-auto-flow: dense;
			gap: 14px;
		}
		body.page-palestina .bento-card {
			display: flex;
			flex-direction: column;
			justify-content: space-between;
			gap: 10px;
			padding: 18px;
			border-radius: 18px;
			border: 1px solid var(--stroke);
			background: rgba(13, 21, 36, 0.78);
			color: var(--text);
			text-decoration: none;
			transition: transform 0.2s ease, border-color 0.2s ease, box-shadow 0.2s ease;
			overflow: hidden;
		}
		[data-theme="light"] body.page-palestina .bento-card {
			background: var(--color-white);
			box-shadow: 0 8px 22px rgba(34, 40, 37, 0.06);
		}
		body.page-palestina .bento-card:hover {
			transform: translateY(-3px);
			border-color: var(--accent);
			box-shadow: 0 14px 30px rgba(0, 0, 0, 0.26);
		}
		body.page-palestina .bento-sm { grid-column: span 3; grid-row: span 1; }
		body.page-palestina .bento-md { grid-column: span 4; grid-row: span 1; }
		body.page-palestina .bento-wide { grid-column: span 6; grid-row: span 1; }
		body.page-palestina .bento-tall { grid-column: span 4; grid-row: span 2; }
		body.page-palestina .bento-hero { grid-column: span 6; grid-row: span 2; }

		body.page-palestina .bento-card.tone-green {
			background: linear-gradient(150deg, rgba(34, 197, 94, 0.14), rgba(13, 21, 36, 0.85));
			border-color: rgba(74, 222, 128, 0.34);
		}
		body.page-palestina .bento-card.tone-red {
			background: linear-gradient(150deg, rgba(248, 113, 113, 0.13), rgba(13, 21, 36, 0.85));
			border-color: rgba(248, 113, 113, 0.34);
		}
		body.page-palestina .bento-card.tone-gold {
			background: linear-gradient(150deg, rgba(230, 193, 91, 0.14), rgba(13, 21, 36, 0.85));
			border-color: rgba(230, 193, 91, 0.34);
		}
		body.page-palestina .bento-card.tone-cyan {
			background: linear-gradient(150deg, rgba(124, 201, 255, 0.14), rgba(13, 21, 36, 0.85));
			border-color: rgba(124, 201, 255, 0.34);
		}
		[data-theme="light"] body.page-palestina .bento-card.tone-green {
			background: linear-gradient(150deg, rgba(30, 130, 76, 0.12), #ffffff);
		}
		[data-theme="light"] body.page-palestina .bento-card.tone-red {
			background: linear-gradient(150deg, rgba(220, 38, 38, 0.09), #ffffff);
		}
		[data-theme="light"] body.page-palestina .bento-card.tone-gold {
			background: linear-gradient(150deg, rgba(230, 168, 23, 0.14), #ffffff);
		}
		[data-theme="light"] body.page-palestina .bento-card.tone-cyan {
			background: linear-gradient(150deg, rgba(14, 165, 233, 0.1), #ffffff);
		}
		body.page-palestina .bento-meta {
			display: flex;
			align-items: center;
			justify-content: space-between;
			gap: 8px;
			flex-wrap: wrap;
		}
		body.page-palestina .bento-source {
			font-size: 11px;
			font-weight: 700;
			padding: 3px 9px;
			border-radius: 999px;
			background: var(--accent-soft);
			color: var(--accent);
			letter-spacing: 0.02em;
		}
		body.page-palestina .bento-time {
			font-size: 11.5px;
			color: var(--muted);
		}
		body.page-palestina .bento-title {
			margin: 8px 0 6px;
			font-family: 'Space Grotesk', 'Manrope', sans-serif;
			font-size: 16.5px;
			line-height: 1.3;
			font-weight: 700;
			color: var(--text);
		}
		body.page-palestina .bento-hero .bento-title {
			font-size: clamp(20px, 2.2vw, 26px);
		}
		body.page-palestina .bento-tall .bento-title {
			font-size: 19px;
		}
		body.page-palestina .bento-excerpt {
			margin: 0;
			font-size: 13.5px;
			line-height: 1.5;
			color: var(--muted);
		}
		body.page-palestina .bento-cta {
			font-size: 12.5px;
			font-weight: 700;
			color: var(--accent);
		}
		body.page-palestina .bento-skeleton {
			position: relative;
			overflow: hidden;
			min-height: 150px;
			border-radius: 18px;
			border: 1px solid var(--stroke);
			background: var(--panel-soft);
		}
		body.page-palestina .bento-skeleton::after {
			content: '';
			position: absolute;
			inset: 0;
			transform: translateX(-100%);
			background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.08), transparent);
			animation: palestinaShimmer 1.4s infinite;
		}
		@keyframes palestinaShimmer {
			100% { transform: translateX(100%); }
		}

		/* Standard Grids */
		body.page-palestina .palestina-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
			gap: 14px;
			margin-top: 14px;
		}
		body.page-palestina .palestina-card {
			display: flex;
			flex-direction: column;
			gap: 8px;
			padding: 18px;
			border-radius: 16px;
			background: rgba(13, 21, 36, 0.72);
			border: 1px solid var(--stroke);
			color: var(--text);
			text-decoration: none;
			transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
		}
		[data-theme="light"] body.page-palestina .palestina-card {
			background: var(--color-white);
			box-shadow: 0 6px 18px rgba(34, 40, 37, 0.06);
		}
		body.page-palestina .palestina-card:hover {
			transform: translateY(-2px);
			border-color: var(--accent);
			box-shadow: 0 10px 24px rgba(0, 0, 0, 0.22);
		}
		body.page-palestina .palestina-card.is-boycott {
			border-color: rgba(74, 222, 128, 0.42);
			background: linear-gradient(140deg, rgba(34, 197, 94, 0.13), rgba(239, 68, 68, 0.07));
		}
		[data-theme="light"] body.page-palestina .palestina-card.is-boycott {
			background: linear-gradient(140deg, rgba(30, 130, 76, 0.1), #ffffff);
		}
		body.page-palestina .palestina-card-top {
			display: flex;
			align-items: flex-start;
			justify-content: space-between;
			gap: 8px;
		}
		body.page-palestina .palestina-card-title {
			font-weight: 700;
			font-size: 15.5px;
			line-height: 1.3;
		}
		body.page-palestina .palestina-card-badge {
			font-size: 11px;
			font-weight: 600;
			padding: 3px 8px;
			border-radius: 999px;
			background: var(--panel-soft);
			color: var(--muted);
			white-space: nowrap;
		}
		body.page-palestina .palestina-card.is-boycott .palestina-card-badge {
			background: var(--accent-soft);
			color: var(--ok);
		}
		body.page-palestina .palestina-card-desc {
			margin: 0;
			font-size: 13.5px;
			line-height: 1.5;
			color: var(--muted);
			flex: 1;
		}
		body.page-palestina .palestina-card-cta {
			font-size: 13px;
			font-weight: 700;
			color: var(--accent);
			margin-top: 2px;
		}
		body.page-palestina .palestina-actions {
			display: flex;
			flex-wrap: wrap;
			gap: 10px;
			margin-top: 32px;
		}
		body.page-palestina .palestina-note {
			margin-top: 22px;
			font-size: 12.5px;
			color: var(--muted);
			line-height: 1.55;
		}

		@media (max-width: 900px) {
			body.page-palestina .bento-grid {
				grid-template-columns: repeat(6, minmax(0, 1fr));
			}
			body.page-palestina .bento-sm { grid-column: span 3; }
			body.page-palestina .bento-md { grid-column: span 3; }
			body.page-palestina .bento-wide { grid-column: span 6; }
			body.page-palestina .bento-tall { grid-column: span 3; grid-row: span 2; }
			body.page-palestina .bento-hero { grid-column: span 6; grid-row: span 2; }
		}
		@media (max-width: 640px) {
			body.page-palestina .palestina-hero {
				grid-template-columns: 1fr;
				padding: 20px;
			}
			body.page-palestina .palestina-hero-media {
				order: -1;
				margin: 0 auto;
			}
			body.page-palestina .flag-assembly {
				width: 180px;
				height: 180px;
			}
			body.page-palestina .flag-assembly .flag-pole {
				height: 180px;
			}
			body.page-palestina .flag-assembly .flag-cloth {
				top: 15px;
				left: 77px;
				width: 96px;
			}
			body.page-palestina .bento-grid {
				grid-template-columns: 1fr;
			}
			body.page-palestina .bento-sm,
			body.page-palestina .bento-md,
			body.page-palestina .bento-wide,
			body.page-palestina .bento-tall,
			body.page-palestina .bento-hero {
				grid-column: span 1;
				grid-row: span 1;
			}
		}
	</style>
</head>
<body class="page-palestina">
	<?php require __DIR__ . '/components/loading-overlay.php'; ?>
	<?php include __DIR__ . '/header.php'; ?>
	<main class="palestina-wrap">
		<nav class="breadcrumb" aria-label="Breadcrumb">
			<a href="/">Beranda</a> · <span>Pantauan Palestina</span>
		</nav>

		<section class="palestina-hero">
			<div>
				<span class="kicker">Solidaritas Kemanusiaan</span>
				<h1>Pantauan Berita &amp; Jurnalis Palestina Terkini</h1>
				<p class="lead">Halaman khusus dengan live feed API portal berita independen (ukuran &amp; posisi kartu acak dinamis), daftar jurnalis lapangan yang meliput aktivitas serangan Israel terbaru, serta shortcut langsung menuju gerakan boikot internasional (BDS Movement).</p>
				<div class="palestina-btn-group">
					<a class="btn primary" href="https://bdsmovement.net/" target="_blank" rel="noopener noreferrer">Gerakan Boikot Internasional (BDS)</a>
					<a class="btn" href="#live-feed">Live Feed API</a>
					<a class="btn" href="#portal-berita">Portal Berita</a>
					<a class="btn" href="/palestina/their-view">Their View (Multi-Perspektif)</a>
				</div>
			</div>
			<div class="palestina-hero-media">
				<div class="flag-assembly">
					<img class="flag-cloth" src="/palestine.gif" alt="Bendera Palestina" width="118" height="79" loading="eager" decoding="async">
					<img class="flag-pole" src="/tiang-bendera.png" alt="Tiang kayu bendera" width="165" height="220" loading="eager" decoding="async">
				</div>
			</div>
		</section>

		<section class="palestina-section" id="live-feed">
			<div class="palestina-section-head">
				<div>
					<h2>Live Feed Berita Terbaru (API Portal)</h2>
					<p class="section-desc">Setiap kartu memiliki ukuran &amp; posisi acak yang terhubung langsung ke API/RSS portal berita internasional dan nasional.</p>
					<div class="live-status" id="live-feed-status">
						<span class="live-dot" aria-hidden="true"></span>
						<span>Menghubungkan ke API portal berita...</span>
					</div>
				</div>
				<div class="palestina-btn-group">
					<button type="button" class="btn" id="btn-shuffle-feed">Acak Posisi &amp; Ukuran</button>
					<button type="button" class="btn" id="btn-refresh-feed">Muat Ulang API</button>
				</div>
			</div>
			<div class="bento-grid" id="palestina-live-grid" aria-live="polite">
				<div class="bento-skeleton bento-hero"></div>
				<div class="bento-skeleton bento-sm"></div>
				<div class="bento-skeleton bento-sm"></div>
				<div class="bento-skeleton bento-md"></div>
				<div class="bento-skeleton bento-wide"></div>
				<div class="bento-skeleton bento-md"></div>
			</div>
		</section>

		<section class="palestina-section" id="gerakan-boikot">
			<h2>Gerakan Boikot Internasional</h2>
			<p class="section-desc">Akses langsung ke situs resmi gerakan boikot, divestasi, dan sanksi internasional serta basis data riset keterlibatan korporasi.</p>
			<div class="palestina-grid">
				<?php foreach ($boycottLinks as $item): ?>
				<a class="palestina-card is-boycott" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="palestina-card-top">
						<span class="palestina-card-title"><?php echo e($item['name']); ?></span>
						<span class="palestina-card-badge"><?php echo e($item['tag']); ?></span>
					</div>
					<p class="palestina-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="palestina-card-cta">Kunjungi Situs ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="palestina-section" id="portal-berita">
			<h2>Portal Berita Terpercaya</h2>
			<p class="section-desc">Kumpulan media internasional, independen, dan nasional untuk memantau perkembangan terbaru aktivitas serangan Israel di Palestina.</p>
			<div class="palestina-grid">
				<?php foreach ($newsPortals as $item): ?>
				<a class="palestina-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="palestina-card-top">
						<span class="palestina-card-title"><?php echo e($item['name']); ?></span>
						<span class="palestina-card-badge"><?php echo e($item['region']); ?></span>
					</div>
					<p class="palestina-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="palestina-card-cta">Buka Portal ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="palestina-section" id="jurnalis">
			<h2>Jurnalis &amp; Koresponden Lapangan</h2>
			<p class="section-desc">Akun jurnalis dan laporan independen yang mendokumentasikan situasi langsung dari Gaza dan Tepi Barat.</p>
			<div class="palestina-grid">
				<?php foreach ($journalists as $item): ?>
				<a class="palestina-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="palestina-card-top">
						<span class="palestina-card-title"><?php echo e($item['name']); ?></span>
						<span class="palestina-card-badge"><?php echo e($item['platform']); ?></span>
					</div>
					<p class="palestina-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="palestina-card-cta"><?php echo e($item['handle']); ?> ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<div class="palestina-actions">
			<a class="btn primary" href="/">Kembali ke Beranda</a>
			<a class="btn" href="/palestina/their-view">Lihat Perbandingan Perspektif (Their View)</a>
			<a class="btn" href="/blog">Baca Blog UKMI POLMED</a>
		</div>

		<p class="palestina-note">Catatan: Seluruh tautan eksternal dibuka di tab baru dan merupakan sumber pihak ketiga. Tetap lakukan verifikasi silang dari berbagai sumber berita terpercaya.</p>
	</main>

	<script>
	(() => {
		const grid = document.getElementById('palestina-live-grid');
		const statusEl = document.getElementById('live-feed-status');
		const shuffleBtn = document.getElementById('btn-shuffle-feed');
		const refreshBtn = document.getElementById('btn-refresh-feed');
		if (!grid || !statusEl) return;

		const sizeClasses = ['bento-sm', 'bento-md', 'bento-wide', 'bento-tall', 'bento-hero'];
		const toneClasses = ['tone-green', 'tone-red', 'tone-gold', 'tone-cyan', ''];
		const rawLang = (navigator.language || (Array.isArray(navigator.languages) && navigator.languages[0]) || 'id').toLowerCase();
		let browserLang = /^[a-z]{2}/.test(rawLang) ? rawLang.slice(0, 2) : 'id';
		try {
			const tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
			if (browserLang === 'en' && /^Asia\/(Jakarta|Makassar|Jayapura|Pontianak)$/.test(tz)) {
				browserLang = 'id';
			}
		} catch (_) {}
		let currentItems = [];
		let isLoading = false;

		const escapeHtml = (str) => String(str || '').replace(/[&<>"']/g, (ch) => ({
			'&': '&amp;',
			'<': '&lt;',
			'>': '&gt;',
			'"': '&quot;',
			"'": '&#39;'
		}[ch]));

		const shuffle = (arr) => {
			const copy = arr.slice();
			for (let i = copy.length - 1; i > 0; i--) {
				const j = Math.floor(Math.random() * (i + 1));
				[copy[i], copy[j]] = [copy[j], copy[i]];
			}
			return copy;
		};

		const formatRelative = (iso) => {
			if (!iso) return 'Terbaru';
			const ts = Date.parse(iso);
			if (Number.isNaN(ts)) return 'Terbaru';
			const diffMin = Math.max(0, Math.floor((Date.now() - ts) / 60000));
			if (diffMin < 1) return 'Baru saja';
			if (diffMin < 60) return diffMin + ' mnt lalu';
			const diffHour = Math.floor(diffMin / 60);
			if (diffHour < 24) return diffHour + ' jam lalu';
			const diffDay = Math.floor(diffHour / 24);
			if (diffDay < 30) return diffDay + ' hari lalu';
			return new Date(ts).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
		};

		const pickSize = (index) => {
			if (index === 0) return Math.random() < 0.65 ? 'bento-hero' : 'bento-wide';
			return sizeClasses[Math.floor(Math.random() * sizeClasses.length)];
		};

		const renderItems = (items) => {
			if (!Array.isArray(items) || items.length === 0) {
				grid.innerHTML = '<div class="bento-card bento-wide"><p class="bento-excerpt">Belum ada berita terbaru yang berhasil dimuat.</p></div>';
				return;
			}
			const randomized = shuffle(items);
			grid.innerHTML = randomized.map((item, idx) => {
				const size = pickSize(idx);
				const tone = toneClasses[Math.floor(Math.random() * toneClasses.length)];
				const excerptHtml = item.excerpt
					? `<p class="bento-excerpt">${escapeHtml(item.excerpt)}</p>`
					: '';
				return `
					<a class="bento-card ${size} ${tone}" href="${escapeHtml(item.url)}" target="_blank" rel="noopener noreferrer">
						<div>
							<div class="bento-meta">
								<span class="bento-source">${escapeHtml(item.source || 'Portal Berita')}</span>
								<span class="bento-time">${escapeHtml(formatRelative(item.published_at))}</span>
							</div>
							<h3 class="bento-title">${escapeHtml(item.title)}</h3>
							${excerptHtml}
						</div>
						<span class="bento-cta">Baca selengkapnya ↗</span>
					</a>
				`;
			}).join('');
		};

		const loadFeed = async (forceRefresh = false) => {
			if (isLoading) return;
			isLoading = true;
			if (refreshBtn) refreshBtn.disabled = true;
			statusEl.innerHTML = '<span class="live-dot" aria-hidden="true"></span><span>Memuat berita dari API portal...</span>';
			try {
				const baseEndpoint = `/palestina?api=feed&lang=${encodeURIComponent(browserLang)}`;
				const endpoint = forceRefresh ? `${baseEndpoint}&refresh=1` : baseEndpoint;
				const res = await fetch(endpoint, { headers: { Accept: 'application/json' } });
				if (!res.ok) throw new Error('HTTP ' + res.status);
				const data = await res.json();
				currentItems = Array.isArray(data.items) ? data.items : [];
				renderItems(currentItems);
				if (data.fallback) {
					statusEl.innerHTML = '<span class="live-dot" aria-hidden="true"></span><span>Menampilkan tautan portal cadangan (API eksternal tidak terjangkau)</span>';
				} else {
					const srcCount = data.sources_count || (Array.isArray(data.sources) ? data.sources.length : 0);
					const cacheNote = data.cached ? ' · cache' : ' · segar';
					const langNote = data.translated ? ` · terjemahan ${browserLang.toUpperCase()}` : ' · bahasa asli';
					statusEl.innerHTML = `<span class="live-dot" aria-hidden="true"></span><span>Live dari ${srcCount} portal berita (${currentItems.length} artikel${langNote}${cacheNote})</span>`;
				}
			} catch (_) {
				statusEl.innerHTML = '<span class="live-dot" aria-hidden="true"></span><span>Gagal terhubung ke API portal berita</span>';
				grid.innerHTML = '<div class="bento-card bento-wide tone-red"><p class="bento-excerpt">Tidak dapat memuat feed saat ini. Silakan klik "Muat Ulang API" atau akses daftar portal berita di bawah.</p></div>';
			} finally {
				isLoading = false;
				if (refreshBtn) refreshBtn.disabled = false;
			}
		};

		if (shuffleBtn) {
			shuffleBtn.addEventListener('click', () => {
				if (currentItems.length > 0) {
					renderItems(currentItems);
				}
			});
		}
		if (refreshBtn) {
			refreshBtn.addEventListener('click', () => loadFeed(true));
		}

		loadFeed(false);
	})();
	</script>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
