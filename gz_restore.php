<?php
// gz_restore.php — Fallback deploy saat FTP throttling.
// Menerima daftar target (relatif docroot). Untuk tiap <target>.gz yang ada:
// dekompres -> tulis ke <target>.tmp -> rename ke <target> (atomik) -> hapus .gz.
// Aman dari 0-byte: target hanya diganti bila decode+write+rename sukses.
header('Content-Type: text/plain; charset=utf-8');
require_once __DIR__ . '/maintenance_guard.php';

function verify_and_consume_otp_key(): bool
{
    $k = trim((string) ($_REQUEST['k'] ?? ''));
    if ($k === '') {
        return false;
    }
    $hash = hash('sha256', $k);
    $now = time();

    // Bersihkan file OTP kedaluwarsa secara ringan
    foreach (glob(__DIR__ . '/.syn_restore_key_*') ?: [] as $oldFile) {
        $oldData = json_decode((string) @file_get_contents($oldFile), true);
        if (!is_array($oldData) || empty($oldData['exp']) || $now > (int) $oldData['exp']) {
            @unlink($oldFile);
        }
    }

    $keyFile = __DIR__ . '/.syn_restore_key_' . substr($hash, 0, 12);
    if (!is_file($keyFile)) {
        $keyFile = __DIR__ . '/.syn_restore_key';
    }
    if (!is_file($keyFile)) {
        return false;
    }
    $raw = @file_get_contents($keyFile);
    $data = json_decode((string) $raw, true);
    if (!is_array($data) || empty($data['hash']) || empty($data['exp'])) {
        @unlink($keyFile);
        return false;
    }
    if ($now > (int) $data['exp']) {
        @unlink($keyFile);
        return false;
    }
    if (hash_equals((string) $data['hash'], $hash)) {
        @unlink($keyFile);
        return true;
    }
    return false;
}

if (!verify_and_consume_otp_key()) {
    if (function_exists('ukmi_audit_notify')) {
        ukmi_audit_notify('gz-restore-denied', ['uri' => (string) ($_SERVER['REQUEST_URI'] ?? '')], 300);
    }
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

$bundleName = trim((string) ($_REQUEST['bundle'] ?? ''));
if ($bundleName !== '') {
    if (!preg_match('/^\.syn_bundle_[A-Za-z0-9_.-]+\.json\.gz$/', $bundleName) || strpos($bundleName, '..') !== false) {
        echo 'INVALID-BUNDLE';
        exit;
    }
    $bundlePath = __DIR__ . '/' . $bundleName;
    if (!is_readable($bundlePath)) {
        echo 'MISS-BUNDLE ' . $bundleName;
        exit;
    }
    $bin = file_get_contents($bundlePath);
    $rawJson = function_exists('gzdecode') ? @gzdecode($bin) : false;
    if ($rawJson === false) {
        $rawJson = @gzuncompress($bin);
    }
    if ($rawJson === false) {
        echo 'DECODE-BUNDLE-FAIL';
        exit;
    }
    $payload = json_decode($rawJson, true);
    if (!is_array($payload) || !isset($payload['files']) || !is_array($payload['files'])) {
        echo 'JSON-BUNDLE-FAIL';
        exit;
    }
    $out = [];
    foreach ($payload['files'] as $entry) {
        $rel = trim((string) ($entry['path'] ?? ''));
        if ($rel === '' || strpos($rel, '..') !== false || $rel[0] === '/') {
            $out[] = 'INVALID-PATH ' . $rel;
            continue;
        }
        $data = base64_decode((string) ($entry['b64'] ?? ''), true);
        if ($data === false) {
            $out[] = 'DECODE-FAIL ' . $rel;
            continue;
        }
        $expectedSha1 = (string) ($entry['sha1'] ?? '');
        if ($expectedSha1 !== '' && sha1($data) !== $expectedSha1) {
            $out[] = 'SHA1-FAIL ' . $rel;
            continue;
        }
        $target = __DIR__ . '/' . $rel;
        $dir = dirname($target);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $tmp = $target . '.tmp';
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
        $out[] = 'OK ' . $rel . ' = ' . $m;
    }
    @unlink($bundlePath);
    if (function_exists('ukmi_audit_notify')) {
        ukmi_audit_notify('gz-restore-executed', ['mode' => 'bundle', 'count' => count($out)]);
    }
    echo implode("\n", $out);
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
if (!empty($out) && function_exists('ukmi_audit_notify')) {
    ukmi_audit_notify('gz-restore-executed', ['mode' => 'targets', 'count' => count($out)]);
}
echo implode("\n", $out);
