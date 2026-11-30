<?php
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/s3_helper.php';
require_once __DIR__ . '/security_helper.php';

if (ukmi_rate_limit('dokumen', 60, 60)) {
    http_response_code(429);
    header('Retry-After: 60');
    exit;
}

$docId = trim((string) ($_GET['id'] ?? ''));
if ($docId === '' || strpos($docId, "\0") !== false || !preg_match('/^[a-z0-9-]+$/', $docId)) {
    http_response_code(404);
    exit;
}

$docs = [];
if (function_exists('data_store_is_sharded') && data_store_is_sharded()) {
    $extra = data_store_extra_read();
    if (is_array($extra) && isset($extra['regulation_docs']) && is_array($extra['regulation_docs'])) {
        $docs = $extra['regulation_docs'];
    }
} else {
    $data = store_read_json(__DIR__ . '/data.json');
    if (is_array($data) && isset($data['regulation_docs']) && is_array($data['regulation_docs'])) {
        $docs = $data['regulation_docs'];
    }
}

$target = null;
foreach ($docs as $item) {
    if (!is_array($item)) {
        continue;
    }
    if ((string) ($item['id'] ?? '') === $docId) {
        $target = $item;
        break;
    }
}

if ($target === null) {
    http_response_code(404);
    exit;
}

if ((string) ($_GET['text'] ?? '') === '1') {
    $textKey = (string) ($target['text_key'] ?? '');
    $textExt = strtolower((string) pathinfo($textKey, PATHINFO_EXTENSION));
    if (
        $textKey === ''
        || strpos($textKey, "\0") !== false
        || strpos($textKey, '..') !== false
        || $textExt !== 'txt'
    ) {
        http_response_code(404);
        exit;
    }

    $textBody = null;
    $s3Prefix = s3_prefix() . 'regulations/';
    if ($s3Prefix !== 'regulations/' && strpos($textKey, $s3Prefix) === 0) {
        $res = s3_get_object($textKey);
        if (($res['code'] ?? 0) === 200 && ($res['body'] ?? null) !== null) {
            $textBody = (string) $res['body'];
        }
    } elseif (strpos($textKey, 'uploads/regulations/') === 0) {
        $localTextPath = __DIR__ . '/' . $textKey;
        if (is_file($localTextPath) && is_readable($localTextPath)) {
            $raw = @file_get_contents($localTextPath);
            if ($raw !== false) {
                $textBody = $raw;
            }
        }
    }

    if ($textBody === null) {
        http_response_code(404);
        exit;
    }

    header('Content-Type: text/plain; charset=UTF-8');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: public, max-age=3600');
    echo $textBody;
    exit;
}

$fileKey = (string) ($target['file_key'] ?? '');
$ext = strtolower((string) pathinfo($fileKey, PATHINFO_EXTENSION));
if (
    $fileKey === ''
    || strpos($fileKey, "\0") !== false
    || strpos($fileKey, '..') !== false
    || $ext !== 'pdf'
) {
    http_response_code(404);
    exit;
}

$body = null;
$s3Prefix = s3_prefix() . 'regulations/';
if ($s3Prefix !== 'regulations/' && strpos($fileKey, $s3Prefix) === 0) {
    $res = s3_get_object($fileKey);
    if (($res['code'] ?? 0) === 200 && ($res['body'] ?? null) !== null) {
        $body = (string) $res['body'];
    }
} elseif (strpos($fileKey, 'uploads/regulations/') === 0) {
    $localPath = __DIR__ . '/' . $fileKey;
    if (is_file($localPath) && is_readable($localPath)) {
        $raw = @file_get_contents($localPath);
        if ($raw !== false) {
            $body = $raw;
        }
    }
}

if ($body === null || $body === '') {
    http_response_code(404);
    exit;
}

$rawName = (string) ($target['file_name'] ?? ($docId . '.pdf'));
$safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($rawName));
if ($safeName === '' || $safeName === '.' || $safeName === '..') {
    $safeName = $docId . '.pdf';
}
if (strtolower((string) pathinfo($safeName, PATHINFO_EXTENSION)) !== 'pdf') {
    $safeName .= '.pdf';
}

$isDownload = (string) ($_GET['download'] ?? '') === '1';
$disposition = $isDownload ? 'attachment' : 'inline';
$docHash = trim((string) ($target['sha256'] ?? ''));
if ($docHash === '') {
    $docHash = hash('sha256', $body);
}

header('Content-Type: application/pdf');
header('Content-Disposition: ' . $disposition . '; filename="' . $safeName . '"');
header('Content-Length: ' . strlen($body));
header('X-Document-SHA256: ' . $docHash);
header('ETag: "' . $docHash . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=3600');
echo $body;
