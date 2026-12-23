<?php
/**
 * bug-report.php — Endpoint pembuatan GitHub Issue otomatis untuk laporan bug.
 *
 * Menerima POST JSON dari widget bug report, memvalidasi & membatasi rate per IP,
 * lalu membuat issue melalui GitHub REST API (jika token PAT tersedia) atau
 * mengembalikan fallback_url GitHub New Issue yang sudah terisi otomatis.
 */

declare(strict_types=1);

@ini_set('display_errors', '0');

require_once __DIR__ . '/security_helper.php';
if (is_readable(__DIR__ . '/s3_helper.php')) {
    require_once __DIR__ . '/s3_helper.php';
}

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

// Pemeriksaan same-origin ringan untuk mengurangi spam lintas situs.
$host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
$origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
$referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
if ($host !== '' && ($origin !== '' || $referer !== '')) {
    $checkUrl = $origin !== '' ? $origin : $referer;
    $checkHost = strtolower((string) (parse_url($checkUrl, PHP_URL_HOST) ?? ''));
    $expectedHost = strtolower((string) (parse_url('http://' . $host, PHP_URL_HOST) ?? $host));
    if ($checkHost !== '' && $checkHost !== $expectedHost) {
        $bugReportFail(403, 'Origin request tidak diizinkan.');
    }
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
$ip = ukmi_client_ip();
$tmpDir = rtrim(sys_get_temp_dir(), '/\\');
$rateFile = $tmpDir . '/ukmi_bug_rl_' . md5($ip) . '.json';
$now = time();
$window = 600;
$maxReq = 5;

// Kuota harian global: maks 30 laporan per 24 jam
$globalRateFile = $tmpDir . '/ukmi_bug_rl_global.json';
$globalWindow = 86400;
$globalMaxReq = 30;
$globalTimestamps = [];
if (is_file($globalRateFile)) {
    $decodedGlobal = json_decode((string)@file_get_contents($globalRateFile), true);
    if (is_array($decodedGlobal)) {
        $globalTimestamps = array_values(array_filter($decodedGlobal, static function ($ts) use ($now, $globalWindow): bool {
            return is_int($ts) && ($now - $ts) < $globalWindow;
        }));
    }
}
if (count($globalTimestamps) >= $globalMaxReq) {
    $bugReportFail(429, 'Kuota harian laporan bug sedang penuh. Coba lagi nanti.');
}

// Garbage collection probabilistik agar file rate-limit tidak menumpuk inode
if (mt_rand(1, 20) === 1) {
    $oldFiles = @glob($tmpDir . '/ukmi_bug_rl_*.json');
    if (is_array($oldFiles)) {
        foreach ($oldFiles as $oldFile) {
            if (basename($oldFile) === 'ukmi_bug_rl_global.json') {
                continue;
            }
            $mtime = @filemtime($oldFile);
            if ($mtime !== false && ($now - $mtime) > $window) {
                @unlink($oldFile);
            }
        }
    }
}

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
$globalTimestamps[] = $now;
@file_put_contents($globalRateFile, json_encode($globalTimestamps), LOCK_EX);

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

// Muat konfigurasi GitHub dari default.json
$config = [
    'token' => '',
    'repo' => 'krasyid822/ukmipolmed.xo.je',
    'labels' => ['bug', 'user-report'],
    'assets_branch' => 'bug-report-assets',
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
$assetsBranch = trim((string)($config['assets_branch'] ?? 'bug-report-assets'));
if ($assetsBranch === '') {
    $assetsBranch = 'bug-report-assets';
}

$ghRequest = static function (string $method, string $url, string $token, ?array $body = null): array {
    $ch = curl_init($url);
    $headers = [
        'Authorization: Bearer ' . $token,
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
        'User-Agent: ukmipolmed-bug-reporter',
    ];
    $opts = [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_CONNECTTIMEOUT => 5,
    ];
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES);
    }
    $opts[CURLOPT_HTTPHEADER] = $headers;
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    return [$code, is_string($resp) ? json_decode($resp, true) : null];
};

// Proses lampiran screenshot (opsional, maks. 3 gambar) — unggah langsung ke GitHub Contents API (branch terpisah)
$uploadedScreenshots = [];
if (isset($data['screenshots']) && is_array($data['screenshots']) && count($data['screenshots']) > 0) {
    $branchReady = false;
    $maxShots = 3;
    $maxBytes = 3 * 1024 * 1024;
    $allowedMimes = ['image/png', 'image/jpeg', 'image/jpg', 'image/webp', 'image/gif'];
    foreach (array_slice($data['screenshots'], 0, $maxShots) as $idx => $shot) {
        if (!is_array($shot)) {
            continue;
        }
        $dataUri = (string)($shot['data_uri'] ?? '');
        if (!preg_match('#^data:(image/(?:png|jpeg|jpg|webp|gif));base64,(.*)$#is', $dataUri, $m)) {
            continue;
        }
        $mime = strtolower($m[1]);
        if ($mime === 'image/jpg') {
            $mime = 'image/jpeg';
        }
        if (!in_array($mime, $allowedMimes, true)) {
            continue;
        }
        $bin = base64_decode($m[2], true);
        if ($bin === false || $bin === '' || strlen($bin) > $maxBytes) {
            continue;
        }
        if (@getimagesizefromstring($bin) === false) {
            continue;
        }
        if ($token === '' || !function_exists('curl_init')) {
            http_response_code(500);
            echo json_encode([
                'ok' => false,
                'error' => 'Token GitHub belum dikonfigurasi untuk mengunggah screenshot.',
            ]);
            exit;
        }
        if (!$branchReady) {
            [$refCode] = $ghRequest('GET', 'https://api.github.com/repos/' . $repo . '/git/ref/heads/' . rawurlencode($assetsBranch), $token);
            if ($refCode === 404) {
                [$repoCode, $repoData] = $ghRequest('GET', 'https://api.github.com/repos/' . $repo, $token);
                $defaultBranch = ($repoCode === 200 && is_array($repoData)) ? (string)($repoData['default_branch'] ?? 'main') : 'main';
                [$baseCode, $baseData] = $ghRequest('GET', 'https://api.github.com/repos/' . $repo . '/git/ref/heads/' . rawurlencode($defaultBranch), $token);
                $baseSha = ($baseCode === 200 && is_array($baseData)) ? (string)($baseData['object']['sha'] ?? '') : '';
                if ($baseSha === '') {
                    http_response_code(502);
                    echo json_encode([
                        'ok' => false,
                        'error' => 'Gagal membaca branch utama GitHub untuk membuat branch ' . $assetsBranch . '.',
                    ]);
                    exit;
                }
                [$createCode] = $ghRequest('POST', 'https://api.github.com/repos/' . $repo . '/git/refs', $token, [
                    'ref' => 'refs/heads/' . $assetsBranch,
                    'sha' => $baseSha,
                ]);
                if ($createCode !== 201) {
                    http_response_code(502);
                    echo json_encode([
                        'ok' => false,
                        'error' => 'Gagal membuat branch ' . $assetsBranch . ' (HTTP ' . $createCode . '). Pastikan token GitHub memiliki izin Contents: Read and write.',
                    ]);
                    exit;
                }
            }
            $branchReady = true;
        }
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) && function_exists('s3_optimize_image')) {
            [$bin, $mime] = s3_optimize_image($bin, $mime);
        }
        $ext = function_exists('s3_ext_for_mime') ? s3_ext_for_mime($mime) : 'webp';
        $filename = date('Ymd-His') . '-' . substr(sha1($bin), 0, 12) . '.' . $ext;
        $contentPath = '.github/bug-report-assets/' . $filename;
        $putUrl = 'https://api.github.com/repos/' . $repo . '/contents/' . $contentPath;
        $putBody = [
            'message' => 'chore(bug-report): upload screenshot ' . $filename,
            'content' => base64_encode($bin),
        ];
        if ($assetsBranch !== '') {
            $putBody['branch'] = $assetsBranch;
        }

        $chPut = curl_init($putUrl);
        curl_setopt_array($chPut, [
            CURLOPT_CUSTOMREQUEST => 'PUT',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_POSTFIELDS => json_encode($putBody, JSON_UNESCAPED_SLASHES),
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $token,
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
                'User-Agent: ukmipolmed-bug-reporter',
                'Content-Type: application/json',
            ],
        ]);
        $putResp = curl_exec($chPut);
        $putCode = (int)curl_getinfo($chPut, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) { curl_close($chPut); }

        $putData = is_string($putResp) ? json_decode($putResp, true) : null;
        $downloadUrl = is_array($putData) ? (string)($putData['content']['download_url'] ?? '') : '';
        if (($putCode === 201 || $putCode === 200) && $downloadUrl !== '') {
            $shotName = $cleanStr($shot['name'] ?? ('Screenshot ' . ($idx + 1)), 80);
            $uploadedScreenshots[] = [
                'name' => $shotName !== '' ? $shotName : ('Screenshot ' . ($idx + 1)),
                'url' => $downloadUrl,
            ];
        } else {
            http_response_code(502);
            echo json_encode([
                'ok' => false,
                'error' => 'Gagal mengunggah screenshot ke GitHub (HTTP ' . $putCode . '). Pastikan token GitHub memiliki izin Contents: Read and write.',
            ]);
            exit;
        }
    }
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

if (!empty($uploadedScreenshots)) {
    $bodyLines[] = '';
    $bodyLines[] = '### Screenshot';
    foreach ($uploadedScreenshots as $i => $shot) {
        $label = 'Screenshot ' . ($i + 1);
        $bodyLines[] = '![' . $label . '](' . $shot['url'] . ')';
    }
}

$issueTitle = '[' . ($category !== '' ? $category : 'Bug') . '] ' . $title;
$issueBody = implode("\n", $bodyLines);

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
if (PHP_VERSION_ID < 80000) { curl_close($ch); }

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
