<?php
/**
 * asset.php — Streaming aset biner (logo, screenshot, paket) dari DataGateway.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/lib/Storage.php';

use AppStore\Storage;

$type = trim((string)($_GET['type'] ?? ''));
$key = trim((string)($_GET['key'] ?? ''));

if ($key === '' || !in_array($type, ['logo', 'screenshot'], true)) {
    appstore_error(400, 'Permintaan Tidak Valid', 'Parameter aset tidak valid.');
}

$storage = new Storage();
$body = $storage->getBinary($key);
if (!is_string($body)) {
    appstore_error(404, 'Aset Tidak Ditemukan', 'File yang diminta tidak tersedia.');
}

header('X-Content-Type-Options: nosniff');

$ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));
$mime = $ext === 'avif' ? 'image/avif' : ($ext === 'webp' ? 'image/webp' : 'image/png');
header('Content-Type: ' . $mime);
header('Cache-Control: public, max-age=86400');
header('Content-Length: ' . strlen($body));
echo $body;
exit;
