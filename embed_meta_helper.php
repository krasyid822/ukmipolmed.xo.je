<?php
/**
 * Helper untuk mengekstrak metadata embed HTML & Google Drive folder
 * secara cepat tanpa network request blocking (menjaga Core Web Vitals & SXO).
 */

/**
 * Deteksi nama provider yang ramah pengguna dari URL embed.
 */
function embed_meta_detect_provider(string $url): string
{
	$host = strtolower((string) parse_url($url, PHP_URL_HOST));
	$host = preg_replace('/^www\./', '', $host);
	if ($host === '') return 'Embed';

	if ($host === 'youtube.com' || $host === 'youtu.be' || $host === 'youtube-nocookie.com' || str_ends_with($host, '.youtube.com')) {
		return 'YouTube';
	}
	if ($host === 'instagram.com' || str_ends_with($host, '.instagram.com')) {
		return 'Instagram';
	}
	if ($host === 'drive.google.com') {
		return 'Google Drive';
	}
	if ($host === 'docs.google.com') {
		return 'Google Docs';
	}
	if ($host === 'google.com' || str_ends_with($host, '.google.com')) {
		$path = strtolower((string) parse_url($url, PHP_URL_PATH));
		if (strpos($path, '/maps') !== false) return 'Google Maps';
		return 'Google';
	}
	if ($host === 'canva.com' || str_ends_with($host, '.canva.com')) {
		return 'Canva';
	}
	if ($host === 'open.spotify.com' || $host === 'spotify.com') {
		return 'Spotify';
	}
	if ($host === 'tiktok.com' || str_ends_with($host, '.tiktok.com')) {
		return 'TikTok';
	}
	return $host;
}

/**
 * Label default deskriptif berdasarkan provider.
 */
function embed_meta_default_title(string $provider, string $url = ''): string
{
	switch ($provider) {
		case 'YouTube':
			return 'Video YouTube';
		case 'Instagram':
			return 'Postingan Instagram';
		case 'Google Drive':
			return 'Folder Google Drive';
		case 'Google Docs':
			return 'Dokumen Google';
		case 'Google Maps':
			return 'Peta Lokasi';
		case 'Canva':
			return 'Desain Canva';
		case 'Spotify':
			return 'Audio Spotify';
		case 'TikTok':
			return 'Video TikTok';
		case 'Embed':
			return 'Konten Tersemat';
		default:
			return 'Konten ' . $provider;
	}
}

/**
 * Ekstrak metadata (type, provider, title, url) dari potongan HTML embed.
 */
function embed_meta_extract_html(string $embedHtml): array
{
	$html = trim($embedHtml);
	if ($html === '') return [];

	$url = '';
	$title = '';

	// 1. Cek atribut pada <iframe>
	if (preg_match('/<iframe\b([^>]*)>/i', $html, $m)) {
		$attrs = $m[1];
		if (preg_match('/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attrs, $sm)) {
			$url = html_entity_decode(trim($sm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
		if (preg_match('/\btitle\s*=\s*["\']([^"\']+)["\']/i', $attrs, $tm)) {
			$title = html_entity_decode(trim($tm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		} elseif (preg_match('/\baria-label\s*=\s*["\']([^"\']+)["\']/i', $attrs, $am)) {
			$title = html_entity_decode(trim($am[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
	}

	// 2. Cek blockquote / Instagram permalink / cite / href
	if ($url === '') {
		if (preg_match('/\bdata-instgrm-permalink\s*=\s*["\']([^"\']+)["\']/i', $html, $pm)) {
			$url = html_entity_decode(trim($pm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		} elseif (preg_match('/\bcite\s*=\s*["\']([^"\']+)["\']/i', $html, $cm)) {
			$url = html_entity_decode(trim($cm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		} elseif (preg_match('/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', $html, $hm)) {
			$url = html_entity_decode(trim($hm[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
		}
	}

	// 3. Fallback title dari teks ringkas <blockquote> atau <a>
	if ($title === '') {
		$plain = trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
		if ($plain !== '') {
			$title = function_exists('mb_substr') ? mb_substr($plain, 0, 80, 'UTF-8') : substr($plain, 0, 80);
			if (strlen($plain) > strlen($title)) {
				$title = rtrim($title) . '...';
			}
		}
	}

	$provider = embed_meta_detect_provider($url);
	if ($title === '') {
		$title = embed_meta_default_title($provider, $url);
	}

	return [
		'type' => 'embed',
		'provider' => $provider,
		'title' => $title,
		'url' => $url,
	];
}

/**
 * Ekstrak metadata untuk Google Drive Folder.
 */
function embed_meta_extract_gdrive(string $folderId, string $view = 'grid'): array
{
	$folderId = preg_replace('/[^A-Za-z0-9_-]/', '', $folderId);
	if ($folderId === '') return [];

	$view = ($view === 'list') ? 'list' : 'grid';
	return [
		'type' => 'gdrive',
		'provider' => 'Google Drive',
		'title' => ($view === 'list') ? 'Daftar Berkas Folder' : 'Galeri Folder',
		'url' => 'https://drive.google.com/drive/folders/' . rawurlencode($folderId),
		'view' => $view,
	];
}

/**
 * Kumpulkan metadata seluruh embed & Google Drive pada sebuah post.
 */
function embed_meta_for_post(array $post): array
{
	$embedsMeta = [];
	$rawEmbeds = [];
	if (!empty($post['embeds']) && is_array($post['embeds'])) {
		foreach ($post['embeds'] as $emb) {
			$emb = trim((string) $emb);
			if ($emb !== '') $rawEmbeds[] = $emb;
		}
	} elseif (!empty($post['embed_html'])) {
		$emb = trim((string) $post['embed_html']);
		if ($emb !== '') $rawEmbeds[] = $emb;
	}
	foreach ($rawEmbeds as $emb) {
		$meta = embed_meta_extract_html($emb);
		if (!empty($meta)) $embedsMeta[] = $meta;
	}

	$gdrivesMeta = [];
	if (!empty($post['gdrive_folders']) && is_array($post['gdrive_folders'])) {
		foreach ($post['gdrive_folders'] as $g) {
			if (!is_array($g)) continue;
			$meta = embed_meta_extract_gdrive((string) ($g['id'] ?? ''), (string) ($g['view'] ?? 'grid'));
			if (!empty($meta)) $gdrivesMeta[] = $meta;
		}
	} elseif (!empty($post['gdrive_folder'])) {
		$meta = embed_meta_extract_gdrive((string) $post['gdrive_folder'], (string) ($post['gdrive_view'] ?? 'grid'));
		if (!empty($meta)) $gdrivesMeta[] = $meta;
	}

	return [
		'embeds' => $embedsMeta,
		'gdrives' => $gdrivesMeta,
	];
}

/**
 * Versi datar & ringan untuk disimpan di posts_index.json dan dirender di card.
 */
function embed_meta_for_post_flat(array $post, int $max = 3): array
{
	$all = embed_meta_for_post($post);
	$flat = [];
	foreach (array_merge($all['embeds'], $all['gdrives']) as $item) {
		$flat[] = [
			'type' => (string) ($item['type'] ?? 'embed'),
			'provider' => (string) ($item['provider'] ?? 'Embed'),
			'title' => (string) ($item['title'] ?? 'Konten Tersemat'),
		];
		if (count($flat) >= $max) break;
	}
	return $flat;
}

/**
 * Ganti token [[EMBEDn]] / [[GDRIVEn]] dengan teks metadata bersih
 * agar tidak muncul [[]] di ringkasan, meta description, atau JSON-LD.
 */
function embed_meta_replace_tokens_plain(string $text, array $post): string
{
	if ($text === '') return '';

	if (empty($post['embed_tokens_v2']) && strpos($text, '[[EMBED0]]') === false) {
		$text = (string) preg_replace_callback('/\[\[EMBED(\d+)\]\]/', function ($m) {
			return '[[EMBED' . ((int) $m[1] - 1) . ']]';
		}, $text);
	}
	$text = str_replace('[[GDRIVE]]', '[[GDRIVE0]]', $text);

	$all = embed_meta_for_post($post);
	foreach ($all['embeds'] as $i => $meta) {
		$label = '[' . $meta['provider'] . ': ' . $meta['title'] . ']';
		$text = str_replace('[[EMBED' . $i . ']]', $label, $text);
	}
	foreach ($all['gdrives'] as $j => $meta) {
		$label = '[' . $meta['provider'] . ': ' . $meta['title'] . ']';
		$text = str_replace('[[GDRIVE' . $j . ']]', $label, $text);
	}

	$text = (string) preg_replace('/\[\[(?:EMBED|GDRIVE)\d*\]\]/i', '', $text);
	return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/**
 * Render badge metadata embed untuk di dalam <a class="card"> (tanpa nested <a> / <iframe>).
 */
function embed_meta_render_card_badges(array $items): string
{
	if (empty($items)) return '';
	$out = '<div class="embed-meta-list">';
	foreach ($items as $item) {
		if (!is_array($item)) continue;
		$provider = htmlspecialchars((string) ($item['provider'] ?? 'Embed'), ENT_QUOTES, 'UTF-8');
		$title = htmlspecialchars((string) ($item['title'] ?? 'Konten Tersemat'), ENT_QUOTES, 'UTF-8');
		$out .= '<span class="embed-meta-chip"><strong>' . $provider . '</strong><span>' . $title . '</span></span>';
	}
	$out .= '</div>';
	return $out;
}
