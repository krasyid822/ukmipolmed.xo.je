<?php
/**
 * bug-report.php — Endpoint pembuatan GitHub Issue otomatis untuk laporan bug.
 *
 * Menerima POST JSON dari widget bug report, memvalidasi & membatasi rate per IP,
 * lalu membuat issue melalui GitHub REST API (jika token PAT tersedia) atau
 * mengembalikan fallback_url GitHub New Issue yang sudah terisi otomatis.
 */

declare(strict_types=1);

require_once __DIR__ . '/security_helper.php';

$bugReportFail = static function (int $status, string $msg): never {
    if (ukmi_is_browser_document_request()) {
        header('Content-Type: text/html; charset=utf-8');
        ukmi_respond_error($status, false, [
            'headline' => 'Endpoint API Bug Report',
            'message' => $msg . ' (' . $status . ')',
            'subdesc' => 'Endpoint ini hanya menerima request API (POST JSON) dari formulir laporan bug di situs UKMI POLMED.',
        ]);
    }
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
};

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    $bugReportFail(405, 'Method not allowed.');
}

$rawBody = file_get_contents('php://input');
$data = json_decode(is_string($rawBody) ? $rawBody : '', true);
if (!is_array($data)) {
    $bugReportFail(400, 'Payload JSON tidak valid.');
}

// Honeypot check: diam-diam tolak bot yang mengisi field tersembunyi
if (trim((string)($data['website'] ?? '')) !== '') {
    echo json_encode(['ok' => true, 'mode' => 'ignored']);
    exit;
}

// Rate limit sederhana per IP: maks 5 laporan per 10 menit
$ip = (string)($_SERVER['HTTP_CF_CONNECTING_IP']
    ?? $_SERVER['HTTP_X_FORWARDED_FOR']
    ?? $_SERVER['REMOTE_ADDR']
    ?? 'unknown');
$ip = trim(explode(',', $ip)[0]);
$rateFile = rtrim(sys_get_temp_dir(), '/\\') . '/ukmi_bug_rl_' . md5($ip) . '.json';
$now = time();
$window = 600;
$maxReq = 5;

$timestamps = [];
if (is_file($rateFile)) {
    $decoded = json_decode((string)@file_get_contents($rateFile), true);
    if (is_array($decoded)) {
        $timestamps = array_values(array_filter($decoded, static function ($ts) use ($now, $window): bool {
            return is_int($ts) && ($now - $ts) < $window;
        }));
    }
}
if (count($timestamps) >= $maxReq) {
    $bugReportFail(429, 'Terlalu banyak laporan dalam waktu singkat. Coba lagi beberapa menit lagi.');
}
$timestamps[] = $now;
@file_put_contents($rateFile, json_encode($timestamps), LOCK_EX);

$cleanStr = static function ($val, int $maxLen): string {
    $s = trim(str_replace("\0", '', (string)$val));
    if (function_exists('mb_substr')) {
        return mb_substr($s, 0, $maxLen, 'UTF-8');
    }
    return substr($s, 0, $maxLen);
};

$title = $cleanStr($data['title'] ?? '', 160);
$category = $cleanStr($data['category'] ?? 'Lainnya', 60);
$description = $cleanStr($data['description'] ?? '', 4000);
$reporter = $cleanStr($data['reporter'] ?? '', 120);
$pageUrl = $cleanStr($data['page_url'] ?? '', 500);
$pageTitle = $cleanStr($data['page_title'] ?? '', 200);
$viewport = $cleanStr($data['viewport'] ?? '', 40);
$userAgent = $cleanStr($data['user_agent'] ?? ($_SERVER['HTTP_USER_AGENT'] ?? ''), 300);

$jsErrors = [];
if (isset($data['js_errors']) && is_array($data['js_errors'])) {
    foreach (array_slice($data['js_errors'], 0, 5) as $err) {
        $line = $cleanStr($err, 300);
        if ($line !== '') {
            $jsErrors[] = $line;
        }
    }
}

if ($title === '' || $description === '') {
    $bugReportFail(422, 'Judul bug dan deskripsi wajib diisi.');
}

// Susun body Markdown untuk GitHub Issue
$dt = new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta'));
$timestampWib = $dt->format('Y-m-d H:i:s') . ' WIB';

$bodyLines = [
    '### Ringkasan Bug',
    $description,
    '',
    '### Detail Laporan',
    '- **Kategori:** ' . ($category !== '' ? $category : 'Lainnya'),
    '- **Pelapor:** ' . ($reporter !== '' ? $reporter : 'Anonim'),
    '- **Waktu:** ' . $timestampWib,
    '',
    '### Konteks Halaman',
    '- **URL:** ' . ($pageUrl !== '' ? $pageUrl : '-'),
    '- **Judul Halaman:** ' . ($pageTitle !== '' ? $pageTitle : '-'),
    '- **Viewport:** ' . ($viewport !== '' ? $viewport : '-'),
    '- **User-Agent:** `' . ($userAgent !== '' ? $userAgent : '-') . '`',
];

if (!empty($jsErrors)) {
    $bodyLines[] = '';
    $bodyLines[] = '### Error JavaScript Terdeteksi';
    $bodyLines[] = '```text';
    foreach ($jsErrors as $errLine) {
        $bodyLines[] = $errLine;
    }
    $bodyLines[] = '```';
}

$issueTitle = '[' . ($category !== '' ? $category : 'Bug') . '] ' . $title;
$issueBody = implode("\n", $bodyLines);

// Muat konfigurasi GitHub dari default.json
$config = [
    'token' => '',
    'repo' => 'krasyid822/ukmipolmed.xo.je',
    'labels' => ['bug', 'user-report'],
];
$defaultJsonPath = __DIR__ . '/default.json';
if (is_file($defaultJsonPath)) {
    $decodedDefault = json_decode((string)@file_get_contents($defaultJsonPath), true);
    if (is_array($decodedDefault) && isset($decodedDefault['github_bug_report']) && is_array($decodedDefault['github_bug_report'])) {
        $config = array_merge($config, $decodedDefault['github_bug_report']);
    }
}

$token = trim((string)($config['token'] ?? ''));
if ($token === '') {
    $envToken = getenv('GITHUB_BUG_REPORT_TOKEN');
    if (is_string($envToken)) {
        $token = trim($envToken);
    }
}

$repo = trim((string)($config['repo'] ?? 'krasyid822/ukmipolmed.xo.je'));
if (!preg_match('/^[A-Za-z0-9_.-]+\/[A-Za-z0-9_.-]+$/', $repo)) {
    $repo = 'krasyid822/ukmipolmed.xo.je';
}

$labels = array_values(array_filter(array_map('strval', (array)($config['labels'] ?? ['bug', 'user-report']))));

$fallbackUrl = 'https://github.com/' . $repo . '/issues/new?' . http_build_query([
    'title' => $issueTitle,
    'body' => $issueBody,
    'labels' => implode(',', $labels),
], '', '&', PHP_QUERY_RFC3986);

if ($token === '' || !function_exists('curl_init')) {
    echo json_encode([
        'ok' => true,
        'mode' => 'fallback',
        'fallback_url' => $fallbackUrl,
    ]);
    exit;
}

// Kirim ke GitHub REST API
$apiUrl = 'https://api.github.com/repos/' . $repo . '/issues';
$payload = json_encode([
    'title' => $issueTitle,
    'body' => $issueBody,
    'labels' => $labels,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

$ch = curl_init($apiUrl);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_CONNECTTIMEOUT => 5,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Authorization: Bearer ' . $token,
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: ukmipolmed-bug-reporter',
        'Content-Type: application/json',
    ],
]);

$response = curl_exec($ch);
$httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode === 201 && is_string($response)) {
    $resData = json_decode($response, true);
    if (is_array($resData) && isset($resData['html_url'], $resData['number'])) {
        echo json_encode([
            'ok' => true,
            'mode' => 'api',
            'issue_number' => (int)$resData['number'],
            'issue_url' => (string)$resData['html_url'],
        ]);
        exit;
    }
}

// Jika API gagal, kembalikan fallback URL agar pelapor tetap bisa mengirim issue
echo json_encode([
    'ok' => true,
    'mode' => 'fallback',
    'fallback_url' => $fallbackUrl,
    'note' => 'Gagal menghubungi GitHub API otomatis, dialihkan ke formulir GitHub.',
]);
