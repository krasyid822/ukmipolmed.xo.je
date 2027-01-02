<?php
/**
 * bootstrap.php — Bootstrap bersama Tool Penyusunan LPJ (`terpadu/tools/lpj`).
 */

declare(strict_types=1);

$__lpjRoot = dirname(__DIR__, 3);

require_once $__lpjRoot . '/security_helper.php';
require_once $__lpjRoot . '/storage_driver.php';
require_once $__lpjRoot . '/biodata_helper.php';
require_once $__lpjRoot . '/lpj_accounts_helper.php';

require_once __DIR__ . '/lib/Schema.php';
require_once __DIR__ . '/lib/AccessControl.php';
require_once __DIR__ . '/lib/Calculator.php';
require_once __DIR__ . '/lib/DraftStore.php';
require_once __DIR__ . '/lib/PresenceStore.php';
require_once __DIR__ . '/lib/DiffExporter.php';
require_once __DIR__ . '/lib/DocxExporter.php';
require_once __DIR__ . '/lib/PdfExporter.php';

ukmi_session_start();

if (!headers_sent()) {
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
}

function lpj_current_user(): ?array
{
    $u = $_SESSION['lpj_user'] ?? null;
    if (!is_array($u) || empty($u['id']) || empty($u['username'])) {
        return null;
    }
    $u['scope'] = lpj_normalize_scope(is_array($u['scope'] ?? null) ? $u['scope'] : []);
    return $u;
}

function lpj_require_auth(bool $json = false): array
{
    $user = lpj_current_user();
    if ($user !== null) {
        return $user;
    }
    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode(['ok' => false, 'error' => 'Sesi berakhir. Silakan masuk kembali.']);
        exit;
    }
    header('Location: /login', true, 302);
    exit;
}

function lpj_json_response(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
