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
define('APPSTORE_ASSET_VER', '1.0.6');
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
        header('Location: ' . APPSTORE_BASE_URL . '/login');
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
