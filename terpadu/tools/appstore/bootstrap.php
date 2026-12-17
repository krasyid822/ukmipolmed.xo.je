<?php
/**
 * bootstrap.php — Konfigurasi inti, keamanan, sesi, dan helper AppStore.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    http_response_code(403);
    exit('Forbidden');
}

$securityHelperPath = dirname(__DIR__, 3) . '/security_helper.php';
if (is_file($securityHelperPath)) {
    require_once $securityHelperPath;
}

require_once dirname(__DIR__, 2) . '/data-gateway.php';

define('APPSTORE_ROOT_DIR', __DIR__);
define('APPSTORE_BASE_URL', '/terpadu/tools/appstore');
define('APPSTORE_ASSET_VER', '1.0.26');
define('APPSTORE_MAX_IMAGE_BYTES', 5242880);    // 5 MB per image
define('APPSTORE_FUP_DAILY_BYTES', 20971520);   // 20 MB / day

const APPSTORE_OS_LABELS = [
    'android' => 'Android',
    'ios'     => 'iOS',
    'windows' => 'Windows',
    'macos'   => 'macOS',
    'linux'   => 'Linux',
];

const APPSTORE_MARKETPLACE_DOMAINS = [
    'play.google.com'    => ['os' => 'android', 'name' => 'Google Play Store'],
    'apps.apple.com'     => ['os' => 'ios',     'name' => 'Apple App Store'],
    'apps.microsoft.com' => ['os' => 'windows', 'name' => 'Microsoft Store'],
    'flathub.org'        => ['os' => 'linux',   'name' => 'Flathub'],
    'snapcraft.io'       => ['os' => 'linux',   'name' => 'Snapcraft'],
];

const APPSTORE_CATEGORIES = [
    'Produktivitas',
    'Utilitas',
    'Pendidikan',
    'Dakwah & Ibadah',
    'Komunikasi',
    'Multimedia',
    'Pengembang',
    'Lainnya',
];

if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    if (function_exists('ukmi_session_start')) {
        ukmi_session_start();
    } else {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
        session_set_cookie_params([
            'lifetime' => 86400 * 7,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }
}

function appstore_gateway(): \Terpadu\DataGateway {
    static $gw = null;
    if ($gw instanceof \Terpadu\DataGateway) {
        return $gw;
    }
    $s3Config = [];
    if (function_exists('ukmi_s3_config')) {
        $s3Config = (array)ukmi_s3_config();
    }
    $gw = \Terpadu\DataGateway::fromDirectory(APPSTORE_ROOT_DIR, $s3Config);
    return $gw;
}

function appstore_e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function appstore_csrf_token(): string {
    if (empty($_SESSION['appstore_csrf']) || !is_string($_SESSION['appstore_csrf'])) {
        $_SESSION['appstore_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['appstore_csrf'];
}

function appstore_verify_csrf(?string $token): bool {
    if (!is_string($token) || $token === '' || empty($_SESSION['appstore_csrf'])) {
        return false;
    }
    return hash_equals((string)$_SESSION['appstore_csrf'], $token);
}

function appstore_device_hash(): string {
    return hash('sha256', ((string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0')) . '|' . ((string)($_SERVER['HTTP_USER_AGENT'] ?? 'ua')));
}

function appstore_reviewer_token(bool $create = false): string {
    $cookie = (string)($_COOKIE['appstore_reviewer_token'] ?? '');
    if (preg_match('/^[a-f0-9]{32,64}$/', $cookie)) {
        return $cookie;
    }
    if (!$create) {
        return '';
    }
    $token = bin2hex(random_bytes(24));
    $_COOKIE['appstore_reviewer_token'] = $token;
    if (!headers_sent()) {
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
        setcookie('appstore_reviewer_token', $token, [
            'expires'  => time() + 86400 * 365,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    return $token;
}

/**
 * @param array<string, mixed> $review
 */
function appstore_is_review_author(array $review): bool {
    if (!empty($review['author_token_hash']) && is_string($review['author_token_hash'])) {
        $token = appstore_reviewer_token(false);
        return $token !== '' && hash_equals($review['author_token_hash'], hash('sha256', $token));
    }
    if (!empty($review['device_hash']) && is_string($review['device_hash'])) {
        return hash_equals($review['device_hash'], appstore_device_hash());
    }
    return false;
}

function appstore_is_api_request(): bool {
    $uri = (string)($_SERVER['REQUEST_URI'] ?? '');
    if (str_contains($uri, '/api/') || str_ends_with($uri, '/api')) {
        return true;
    }
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xrw = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return str_contains($accept, 'application/json') || $xrw === 'xmlhttprequest';
}

function appstore_json(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function appstore_error(int $status, string $headline, string $message, array $extra = []): never {
    if (appstore_is_api_request() || (function_exists('ukmi_is_browser_document_request') && !ukmi_is_browser_document_request())) {
        appstore_json(array_merge([
            'ok'      => false,
            'status'  => $status,
            'error'   => $headline,
            'message' => $message,
        ], $extra), $status);
    }

    if (function_exists('ukmi_respond_error')) {
        ukmi_respond_error($status, true, [
            'headline' => $headline,
            'message'  => $message,
            'brand'    => 'AppStore UKMI Polmed',
            'badge'    => 'HTTP ' . $status,
            'actions'  => [
                ['label' => 'Kembali ke AppStore', 'href' => APPSTORE_BASE_URL . '/'],
            ],
        ]);
    }

    http_response_code($status);
    echo appstore_e($headline . ': ' . $message);
    exit;
}

/**
 * @return array{id:string,username:string,store_name:string,status:string,is_admin?:bool}|null
 */
function appstore_current_owner(): ?array {
    $owner = $_SESSION['appstore_owner'] ?? null;
    if (is_array($owner) && !empty($owner['id']) && !empty($owner['username'])) {
        return $owner;
    }

    $role = (string)($_SESSION['role'] ?? '');
    $isAdminSession = !empty($_SESSION['admin_logged_in'])
        && !in_array($role, ['writer', 'mentoring_ikhwan', 'mentoring_akhwat'], true);

    if ($isAdminSession) {
        return [
            'id'         => 'ukmi-admin',
            'username'   => (string)($_SESSION['admin_username'] ?? 'admin'),
            'store_name' => 'Admin UKMI Polmed',
            'status'     => 'active',
            'is_admin'   => true,
        ];
    }

    return null;
}

/**
 * @return array{id:string,username:string,store_name:string,status:string}
 */
function appstore_require_owner(): array {
    $owner = appstore_current_owner();
    if ($owner === null) {
        if (appstore_is_api_request()) {
            appstore_json(['ok' => false, 'error' => 'Unauthorized', 'message' => 'Silakan login sebagai pemilik toko terlebih dahulu.'], 401);
        }
        header('Location: /login');
        exit;
    }
    return $owner;
}

function appstore_absolute_url(string $path = '/'): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = (string)($_SERVER['HTTP_HOST'] ?? 'localhost');
    $cleanPath = '/' . ltrim($path, '/');
    return $scheme . '://' . $host . APPSTORE_BASE_URL . ($cleanPath === '/' ? '/' : $cleanPath);
}

function appstore_format_bytes(int $bytes): string {
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return round($bytes / 1024, 1) . ' KB';
    }
    if ($bytes < 1073741824) {
        return round($bytes / 1048576, 2) . ' MB';
    }
    return round($bytes / 1073741824, 2) . ' GB';
}

function appstore_slugify(string $text): string {
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'app-' . substr(bin2hex(random_bytes(4)), 0, 8);
}

function appstore_uuid(): string {
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

function appstore_creator_profile_url(array $app): string {
    if (trim((string)($app['owner_id'] ?? '')) === 'ukmi-admin') {
        return '/penulis/';
    }
    $ownerUsername = trim((string)($app['owner_username'] ?? ''));
    return $ownerUsername !== '' ? '/penulis/' . rawurlencode($ownerUsername) : '';
}

function appstore_render_markdown_inline(string $escaped): string {
    $codeTokens = [];
    $escaped = preg_replace_callback('/`([^`\n]+)`/', static function (array $m) use (&$codeTokens): string {
        $key = "\x00CODE" . count($codeTokens) . "\x00";
        $codeTokens[$key] = '<code>' . $m[1] . '</code>';
        return $key;
    }, $escaped) ?? $escaped;

    $escaped = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/i', static function (array $m): string {
        $label = $m[1];
        $url = $m[2];
        return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
    }, $escaped) ?? $escaped;

    $escaped = preg_replace('/\*\*(.+?)\*\*|__(.+?)__/s', '<strong>$1$2</strong>', $escaped) ?? $escaped;
    $escaped = preg_replace('/~~(.+?)~~/s', '<del>$1</del>', $escaped) ?? $escaped;
    $escaped = preg_replace('/(?<!\*)\*([^*\n]+)\*(?!\*)|(?<!_)_([^_\n]+)_(?!_)/', '<em>$1$2</em>', $escaped) ?? $escaped;

    if (!empty($codeTokens)) {
        $escaped = strtr($escaped, $codeTokens);
    }

    return $escaped;
}

function appstore_render_markdown(string $text): string {
    $normalized = str_replace(["\r\n", "\r"], "\n", trim($text));
    if ($normalized === '') {
        return '';
    }

    $escaped = appstore_e($normalized);

    $codeBlocks = [];
    $escaped = preg_replace_callback('/```[a-zA-Z0-9_-]*\n([\s\S]*?)```/', static function (array $m) use (&$codeBlocks): string {
        $key = "\x00BLOCK" . count($codeBlocks) . "\x00";
        $codeBlocks[$key] = '<pre><code>' . rtrim($m[1], "\n") . '</code></pre>';
        return "\n" . $key . "\n";
    }, $escaped) ?? $escaped;

    $lines = explode("\n", $escaped);
    $html = [];
    $inUl = false;
    $inOl = false;
    $inQuote = false;
    $paraLines = [];

    $flushPara = static function () use (&$paraLines, &$html): void {
        if (empty($paraLines)) {
            return;
        }
        $joined = implode("<br>\n", array_map('appstore_render_markdown_inline', $paraLines));
        $html[] = '<p>' . $joined . '</p>';
        $paraLines = [];
    };

    $closeLists = static function () use (&$inUl, &$inOl, &$html): void {
        if ($inUl) {
            $html[] = '</ul>';
            $inUl = false;
        }
        if ($inOl) {
            $html[] = '</ol>';
            $inOl = false;
        }
    };

    $closeQuote = static function () use (&$inQuote, &$html): void {
        if ($inQuote) {
            $html[] = '</blockquote>';
            $inQuote = false;
        }
    };

    foreach ($lines as $line) {
        $trimmed = trim($line);

        if ($trimmed === '') {
            $flushPara();
            $closeLists();
            $closeQuote();
            continue;
        }

        if (isset($codeBlocks[$trimmed])) {
            $flushPara();
            $closeLists();
            $closeQuote();
            $html[] = $codeBlocks[$trimmed];
            continue;
        }

        if (preg_match('/^(?:-{3,}|\*{3,}|_{3,})$/', $trimmed)) {
            $flushPara();
            $closeLists();
            $closeQuote();
            $html[] = '<hr>';
            continue;
        }

        if (preg_match('/^(#{1,4})\s+(.+)$/', $trimmed, $m)) {
            $flushPara();
            $closeLists();
            $closeQuote();
            $level = min(6, strlen($m[1]) + 2);
            $html[] = '<h' . $level . '>' . appstore_render_markdown_inline($m[2]) . '</h' . $level . '>';
            continue;
        }

        if (preg_match('/^&gt;\s?(.*)$/', $trimmed, $m)) {
            $flushPara();
            $closeLists();
            if (!$inQuote) {
                $html[] = '<blockquote>';
                $inQuote = true;
            }
            $html[] = '<p>' . appstore_render_markdown_inline($m[1]) . '</p>';
            continue;
        }
        $closeQuote();

        if (preg_match('/^[-*+]\s+(.+)$/', $trimmed, $m)) {
            $flushPara();
            if ($inOl) {
                $html[] = '</ol>';
                $inOl = false;
            }
            if (!$inUl) {
                $html[] = '<ul>';
                $inUl = true;
            }
            $html[] = '<li>' . appstore_render_markdown_inline($m[1]) . '</li>';
            continue;
        }

        if (preg_match('/^\d+\.\s+(.+)$/', $trimmed, $m)) {
            $flushPara();
            if ($inUl) {
                $html[] = '</ul>';
                $inUl = false;
            }
            if (!$inOl) {
                $html[] = '<ol>';
                $inOl = true;
            }
            $html[] = '<li>' . appstore_render_markdown_inline($m[1]) . '</li>';
            continue;
        }

        $closeLists();
        $paraLines[] = $trimmed;
    }

    $flushPara();
    $closeLists();
    $closeQuote();

    return implode("\n", $html);
}
