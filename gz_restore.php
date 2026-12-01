<?php
// gz_restore.php — Fallback deploy saat FTP throttling.
// Menerima daftar target (relatif docroot). Untuk tiap <target>.gz yang ada:
// dekompres -> tulis ke <target>.tmp -> rename ke <target> (atomik) -> hapus .gz.
// Aman dari 0-byte: target hanya diganti bila decode+write+rename sukses.
header('Content-Type: text/plain; charset=utf-8');
require_once __DIR__ . '/maintenance_guard.php';

if (!maintenance_authorized()) {
    if (function_exists('ukmi_is_browser_document_request') && ukmi_is_browser_document_request()) {
        header('Content-Type: text/html; charset=utf-8');
        ukmi_respond_error(403, false, [
            'headline' => 'Akses Maintenance Ditolak',
            'message' => 'Endpoint pemulihan deploy hanya untuk admin/maintenance terotorisasi (403)',
            'subdesc' => 'Endpoint ini digunakan untuk fallback deploy otomatis dan tidak dapat diakses publik.',
        ]);
    }
    http_response_code(403);
    echo 'forbidden';
    exit;
}

$targets = [];
$raw = (string) ($_REQUEST['targets'] ?? '');
if ($raw !== '') {
    foreach (explode(',', $raw) as $t) {
        $t = trim($t);
        if ($t === '' || strpos($t, '..') !== false) continue;
        $targets[] = $t;
    }
}
if (empty($targets)) {
    $auto = [];
    foreach (array_merge(
        glob(__DIR__ . '/*.gz') ?: [],
        glob(__DIR__ . '/.htaccess.gz') ?: [],
        glob(__DIR__ . '/components/*.gz') ?: []
    ) as $gzFile) {
        $rel = ltrim(str_replace('\\', '/', substr($gzFile, strlen(__DIR__))), '/');
        if (substr($rel, -3) === '.gz') {
            $auto[] = substr($rel, 0, -3);
        }
    }
    $targets = array_values(array_unique($auto));
}

$out = [];
foreach ($targets as $rel) {
    $gz = __DIR__ . '/' . $rel . '.gz';
    $target = __DIR__ . '/' . $rel;
    $tmp = $target . '.tmp';
    if (!is_readable($gz)) {
        $out[] = 'MISS ' . $rel;
        continue;
    }
    $bin = file_get_contents($gz);
    $data = function_exists('gzdecode') ? @gzdecode($bin) : false;
    if ($data === false) {
        $data = @gzuncompress($bin);
    }
    if ($data === false) {
        $out[] = 'DECODE-FAIL ' . $rel;
        continue;
    }
    $m = @file_put_contents($tmp, $data);
    if ($m === false || $m !== strlen($data)) {
        @unlink($tmp);
        $out[] = 'WRITE-FAIL ' . $rel;
        continue;
    }
    if (!@rename($tmp, $target)) {
        @unlink($tmp);
        $out[] = 'RENAME-FAIL ' . $rel;
        continue;
    }
    @unlink($gz);
    $out[] = 'OK ' . $rel . ' = ' . $m;
}
echo implode("\n", $out);
