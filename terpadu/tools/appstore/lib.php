<?php
declare(strict_types=1);

$appstoreProjectRoot = dirname(__DIR__, 3);
require_once $appstoreProjectRoot . '/security_helper.php';
ukmi_session_start();

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Modul internal AppStore tidak dapat diakses langsung (403)',
    ]);
}

require_once $appstoreProjectRoot . '/terpadu/data-gateway.php';
require_once $appstoreProjectRoot . '/authors_helper.php';
require_once $appstoreProjectRoot . '/store.php';

const APPSTORE_FUP_DAILY_LIMIT = 1073741824; // 1 GB per day

function appstore_gateway(): \Terpadu\DataGateway
{
    static $gw = null;
    if ($gw !== null) {
        return $gw;
    }
    $root = dirname(__DIR__, 3);
    $s3Config = [];
    $s3Path = $root . '/s3_config.php';
    if (is_file($s3Path)) {
        $loaded = @include $s3Path;
        if (is_array($loaded)) {
            $s3Config = $loaded;
        }
    }
    $gw = \Terpadu\DataGateway::forSubproject('tools/appstore', $s3Config);
    return $gw;
}

function appstore_local_fallback_dir(): string
{
    $dir = __DIR__ . '/.local-appstore-store';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function appstore_put_object(string $key, string $body, string $contentType = 'application/octet-stream'): bool
{
    $gw = appstore_gateway();
    $gw->ensureIsolatedFolder();
    if ($gw->putObject($key, $body, $contentType)) {
        return true;
    }
    $safe = ltrim(str_replace(['..', '\\'], ['', '/'], $key), '/');
    $path = appstore_local_fallback_dir() . '/' . $safe;
    $parent = dirname($path);
    if (!is_dir($parent)) {
        @mkdir($parent, 0755, true);
    }
    return @file_put_contents($path, $body, LOCK_EX) !== false;
}

function appstore_get_object(string $key): ?string
{
    $gw = appstore_gateway();
    $res = $gw->getObject($key);
    if ($res !== null) {
        return $res;
    }
    $safe = ltrim(str_replace(['..', '\\'], ['', '/'], $key), '/');
    $path = appstore_local_fallback_dir() . '/' . $safe;
    if (is_file($path)) {
        $raw = @file_get_contents($path);
        return $raw !== false ? $raw : null;
    }
    return null;
}

function appstore_delete_object(string $key): bool
{
    $gw = appstore_gateway();
    $ok = $gw->deleteObject($key);
    $safe = ltrim(str_replace(['..', '\\'], ['', '/'], $key), '/');
    $path = appstore_local_fallback_dir() . '/' . $safe;
    if (is_file($path)) {
        @unlink($path);
        $ok = true;
    }
    return $ok;
}

function appstore_read_json(string $key, array $default = []): array
{
    $raw = appstore_get_object($key);
    if ($raw === null || $raw === '') {
        return $default;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $default;
}

function appstore_write_json(string $key, array $data): bool
{
    $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($encoded === false) {
        return false;
    }
    return appstore_put_object($key, $encoded, 'application/json');
}

function appstore_browser_id(): string
{
    $cookieName = 'ukmi_appstore_bid';
    $existing = (string) ($_COOKIE[$cookieName] ?? '');
    if (preg_match('/^[a-f0-9]{32}$/', $existing)) {
        return $existing;
    }
    $bid = bin2hex(random_bytes(16));
    if (!headers_sent()) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        setcookie($cookieName, $bid, [
            'expires' => time() + 31536000,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE[$cookieName] = $bid;
    return $bid;
}

function appstore_current_user(): ?array
{
    $root = dirname(__DIR__, 3);
    $cfg = store_read_json($root . '/data.json');
    $sessionVersion = is_array($cfg) ? (int) ($cfg['session_version'] ?? 1) : 1;

    if (!empty($_SESSION['admin_logged_in']) && (($_SESSION['session_version'] ?? 0) === $sessionVersion)) {
        $role = (string) ($_SESSION['role'] ?? '');
        if ($role === 'admin') {
            return [
                'id' => 'admin',
                'username' => (string) ($_SESSION['admin_user'] ?? $cfg['user'] ?? 'admin'),
                'store_name' => 'Admin UKMI POLMED',
                'is_admin' => true,
            ];
        }
        if ($role === 'writer') {
            $aid = (string) ($_SESSION['author_id'] ?? '');
            $author = authors_find_by_id($aid);
            if (is_array($author) && author_can_appstore($author)) {
                $uname = (string) ($author['username'] ?? '');
                return [
                    'id' => (string) ($author['id'] ?? ''),
                    'username' => $uname,
                    'store_name' => (string) (($author['pen_name'] ?? '') !== '' ? $author['pen_name'] : $uname),
                    'is_admin' => false,
                ];
            }
        }
    }

    if (!empty($_SESSION['appstore_user']) && is_array($_SESSION['appstore_user'])) {
        return [
            'id' => (string) ($_SESSION['appstore_user']['id'] ?? ''),
            'username' => (string) ($_SESSION['appstore_user']['username'] ?? ''),
            'store_name' => (string) ($_SESSION['appstore_user']['store_name'] ?? ''),
            'is_admin' => false,
        ];
    }

    return null;
}

function appstore_verify_gateway_login(string $username, string $password): ?array
{
    $data = appstore_read_json('accounts.json', ['accounts' => []]);
    foreach (($data['accounts'] ?? []) as $acc) {
        if (!is_array($acc)) continue;
        if (strcasecmp((string) ($acc['username'] ?? ''), $username) !== 0) continue;
        if (($acc['status'] ?? 'active') !== 'active') continue;
        $hash = (string) ($acc['password_hash'] ?? '');
        if ($hash !== '' && password_verify($password, $hash)) {
            return [
                'id' => (string) ($acc['id'] ?? ''),
                'username' => (string) ($acc['username'] ?? ''),
                'store_name' => (string) ($acc['store_name'] ?? $acc['username'] ?? ''),
                'is_admin' => false,
            ];
        }
    }
    return null;
}

function appstore_detect_os_from_filename(string $filename): ?string
{
    $lower = strtolower(trim($filename));
    if (str_ends_with($lower, '.tar.gz')) {
        return 'Linux';
    }
    $ext = pathinfo($lower, PATHINFO_EXTENSION);
    return match ($ext) {
        'apk', 'aab' => 'Android',
        'ipa' => 'iOS',
        'exe', 'msi', 'msix', 'zip' => 'Windows',
        'dmg', 'pkg' => 'macOS',
        'deb', 'rpm', 'appimage' => 'Linux',
        default => null,
    };
}

function appstore_validate_external_url(string $url): bool
{
    $parts = parse_url(trim($url));
    return is_array($parts)
        && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
        && !empty($parts['host']);
}

function appstore_detect_marketplace(string $url): ?array
{
    $parts = parse_url(trim($url));
    if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
        return null;
    }
    $host = strtolower((string) ($parts['host'] ?? ''));
    $map = [
        'play.google.com' => ['os' => 'Android', 'store' => 'Google Play Store'],
        'apps.apple.com' => ['os' => 'iOS / macOS', 'store' => 'Apple App Store'],
        'apps.microsoft.com' => ['os' => 'Windows', 'store' => 'Microsoft Store'],
        'flathub.org' => ['os' => 'Linux', 'store' => 'Flathub'],
        'snapcraft.io' => ['os' => 'Linux', 'store' => 'Snapcraft'],
    ];
    foreach ($map as $domain => $info) {
        if ($host === $domain || str_ends_with($host, '.' . $domain)) {
            return $info;
        }
    }
    return null;
}

function appstore_parse_github_repo(string $input): ?string
{
    $s = trim($input);
    if (preg_match('#^https?://github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git|/releases.*|/.*)?$#i', $s, $m)) {
        return $m[1] . '/' . $m[2];
    }
    if (preg_match('#^([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+)$#', $s, $m)) {
        return $m[1] . '/' . $m[2];
    }
    return null;
}

function appstore_fetch_github_release(string $repoInput): array
{
    $repo = appstore_parse_github_repo($repoInput);
    if ($repo === null) {
        return ['ok' => false, 'error' => 'Format repositori GitHub tidak valid. Gunakan owner/repo atau URL https://github.com/owner/repo.'];
    }
    $apiUrl = 'https://api.github.com/repos/' . $repo . '/releases/latest';
    $raw = null;
    $status = 0;

    if (function_exists('curl_init')) {
        $ch = curl_init($apiUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'User-Agent: UKMI-POLMED-AppStore/1.0',
            ],
        ]);
        $resp = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (PHP_VERSION_ID < 80000) { curl_close($ch); }
        if (is_string($resp)) {
            $raw = $resp;
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 15,
                'header' => "Accept: application/vnd.github+json\r\nUser-Agent: UKMI-POLMED-AppStore/1.0\r\n",
                'ignore_errors' => true,
            ],
        ]);
        $resp = @file_get_contents($apiUrl, false, $ctx);
        if (is_string($resp)) {
            $raw = $resp;
            $status = 200;
        }
    }

    if ($raw === null || $status >= 400) {
        return ['ok' => false, 'error' => 'Gagal mengambil rilis terbaru dari GitHub (HTTP ' . $status . ').'];
    }
    $json = json_decode($raw, true);
    if (!is_array($json) || empty($json['tag_name'])) {
        return ['ok' => false, 'error' => 'Rilis GitHub tidak ditemukan atau format respons tidak valid.'];
    }

    $assets = [];
    foreach (($json['assets'] ?? []) as $asset) {
        if (!is_array($asset)) continue;
        $name = (string) ($asset['name'] ?? '');
        $dl = (string) ($asset['browser_download_url'] ?? '');
        if ($name === '' || $dl === '') continue;
        $os = appstore_detect_os_from_filename($name);
        if ($os === null) continue;
        $assets[] = [
            'name' => $name,
            'os' => $os,
            'size' => (int) ($asset['size'] ?? 0),
            'download_url' => $dl,
        ];
    }

    return [
        'ok' => true,
        'repo' => $repo,
        'tag_name' => (string) ($json['tag_name'] ?? ''),
        'release_name' => (string) (($json['name'] ?? '') !== '' ? $json['name'] : ($json['tag_name'] ?? '')),
        'body' => (string) ($json['body'] ?? ''),
        'html_url' => (string) ($json['html_url'] ?? ('https://github.com/' . $repo . '/releases/latest')),
        'published_at' => (string) ($json['published_at'] ?? ''),
        'assets' => $assets,
    ];
}

function appstore_fup_check_and_add(int $bytes, bool $commit = false): array
{
    $today = date('Y-m-d');
    $fup = appstore_read_json('fup.json', ['date' => $today, 'bytes' => 0]);
    if (($fup['date'] ?? '') !== $today) {
        $fup = ['date' => $today, 'bytes' => 0];
    }
    $used = (int) ($fup['bytes'] ?? 0);
    if ($used + $bytes > APPSTORE_FUP_DAILY_LIMIT) {
        return [
            'ok' => false,
            'used' => $used,
            'limit' => APPSTORE_FUP_DAILY_LIMIT,
        ];
    }
    if ($commit && $bytes > 0) {
        $fup['bytes'] = $used + $bytes;
        appstore_write_json('fup.json', $fup);
    }
    return [
        'ok' => true,
        'used' => $used + ($commit ? $bytes : 0),
        'limit' => APPSTORE_FUP_DAILY_LIMIT,
    ];
}

function appstore_slugify(string $name): string
{
    $s = strtolower(trim($name));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?? '';
    $s = trim($s, '-');
    return $s !== '' ? $s : ('app-' . substr(bin2hex(random_bytes(3)), 0, 6));
}
