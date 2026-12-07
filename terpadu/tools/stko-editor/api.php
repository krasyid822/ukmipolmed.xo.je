<?php
declare(strict_types=1);

$securityHelper = dirname(__DIR__, 3) . '/security_helper.php';
if (is_file($securityHelper)) {
    require_once $securityHelper;
}

require_once __DIR__ . '/storage.php';

/**
 * Kirim respons error JSON atau arahkan ke error.php jika dibuka langsung di browser.
 */
function stko_api_error(int $status, string $message): never
{
    if (function_exists('ukmi_is_browser_document_request') && ukmi_is_browser_document_request() && function_exists('ukmi_respond_error')) {
        ukmi_respond_error($status, false, [
            'headline' => 'Kesalahan Permintaan STKO',
            'message' => $message,
        ]);
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $message,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));

if ($method === 'GET') {
    $file = (string)($_GET['file'] ?? STKO_DEFAULT_FILE);
    try {
        $result = stko_load_mmd($file);
        if (!$result['ok']) {
            http_response_code(502);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    } catch (InvalidArgumentException $e) {
        stko_api_error(400, $e->getMessage());
    }
}

if ($method === 'POST') {
    $rawBody = file_get_contents('php://input');
    $payload = is_string($rawBody) ? json_decode($rawBody, true) : null;
    if (!is_array($payload)) {
        stko_api_error(400, 'Body JSON tidak valid.');
    }

    $file = (string)($payload['file'] ?? STKO_DEFAULT_FILE);
    $content = (string)($payload['content'] ?? '');

    if (trim($content) === '') {
        stko_api_error(400, 'Konten .mmd tidak boleh kosong.');
    }

    try {
        $result = stko_save_mmd($file, $content);
        if (!$result['ok']) {
            http_response_code(502);
        }
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    } catch (InvalidArgumentException $e) {
        stko_api_error(400, $e->getMessage());
    }
}

stko_api_error(405, 'Metode HTTP tidak didukung.');
