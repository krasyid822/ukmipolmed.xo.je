<?php
/**
 * media.php — Proxy media lampiran LPJ dari Telegram Storage (terlindungi scope).
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = lpj_require_auth(false);
$docKey = lpj_document_key($user['scope']);
$key = trim((string) ($_GET['key'] ?? ''));
$prefix = 'lpj/media/' . $docKey . '/';

if ($key === '' || !str_starts_with($key, $prefix) || str_contains($key, '..')) {
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Media Ditolak',
        'message' => 'Kunci media tidak berada dalam lingkup akun Anda.',
    ]);
}

if (storage_driver_mode() === 'none') {
    ukmi_respond_error(503, false, [
        'headline' => 'Penyimpanan Tidak Tersedia',
        'message' => 'Telegram Storage belum terkonfigurasi.',
    ]);
}

$res = storage_get($key);
if (!is_array($res) || empty($res['ok']) || !isset($res['body'])) {
    ukmi_respond_error(404, false, [
        'headline' => 'Media Tidak Ditemukan',
        'message' => 'Berkas lampiran tidak ditemukan di Telegram Storage.',
    ]);
}

$mime = (string) ($res['content_type'] ?? 'application/octet-stream');
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
echo $res['body'];
