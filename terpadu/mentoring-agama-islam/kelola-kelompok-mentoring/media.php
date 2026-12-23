<?php
/**
 * media.php — Penyaji objek publik dari Blomp S3.
 *
 * Blomp menolak GET anonim, sehingga dokumentasi, og_meta, dan foto profil
 * tidak dapat diakses lewat URL publik langsung. Endpoint ini melakukan
 * signed GET di sisi server, tetapi HANYA untuk folder publik yang
 * diizinkan. Objek privat (laporan_json/, master_json/) tidak akan pernah
 * dilayani di sini.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\Biometric;
use Mentoring\Config;
use Mentoring\S3Client;

$key = (string)($_GET['key'] ?? '');

$allowedPrefixes = ['dokumentasi/', 'og_meta/', 'profil/'];
$allowed = false;
foreach ($allowedPrefixes as $prefix) {
    if (str_starts_with($key, $prefix)) {
        $allowed = true;
        break;
    }
}

if (
    $key === ''
    || !$allowed
    || str_contains($key, '..')
    || str_contains($key, "\0")
    || str_starts_with($key, '/')
) {
    ukmi_respond_error(404, true, ['headline' => 'Media Tidak Ditemukan', 'message' => 'Berkas media yang diminta tidak ditemukan (404)']);
}

// Foto profil hanya untuk admin yang login atau mentor/pengguna yang lolos biometrik.
if (str_starts_with($key, 'profil/') && !AdminAuth::isAdmin() && Biometric::checkVerified() === null) {
    ukmi_respond_error(403, true, ['headline' => 'Akses Foto Profil Ditolak', 'message' => 'Foto profil hanya dapat diakses oleh admin yang sudah login (403)']);
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$ext = strtolower(pathinfo($key, PATHINFO_EXTENSION));
$contentTypes = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'webp' => 'image/webp',
    'avif' => 'image/avif',
    'mp4' => 'video/mp4',
    'webm' => 'video/webm',
    'json' => 'application/json',
];
if (!isset($contentTypes[$ext])) {
    ukmi_respond_error(404, true, ['headline' => 'Media Tidak Ditemukan', 'message' => 'Format media tidak didukung (404)']);
}

$cacheableExts = ['avif', 'webp', 'jpg', 'jpeg', 'png', 'json'];
$isCacheable = in_array($ext, $cacheableExts, true);
$cacheDir = Config::getSecureDir() . '/media_cache';
$cacheVersion = trim((string)($_GET['v'] ?? ''));
$cacheFile = $cacheDir . '/' . sha1($key . '|' . $cacheVersion) . '.' . $ext;
$body = null;

if ($isCacheable && is_file($cacheFile)) {
    $cached = @file_get_contents($cacheFile);
    if (is_string($cached)) {
        @touch($cacheFile);
        $body = $cached;
    }
}

if ($body === null) {
    $s3 = new S3Client();
    try {
        $body = $s3->getObject($key);
    } catch (\InvalidArgumentException $e) {
        ukmi_respond_error(404, true, ['headline' => 'Media Tidak Ditemukan', 'message' => 'Berkas media yang diminta tidak ditemukan (404)']);
    }

    if ($body !== null && $isCacheable && strlen($body) <= 5 * 1024 * 1024) {
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0750, true);
        }
        $maxCacheBytes = 20 * 1024 * 1024;
        $files = @glob($cacheDir . '/*.*');
        if (is_array($files)) {
            $entries = [];
            $totalBytes = 0;
            foreach ($files as $f) {
                if (!is_file($f)) {
                    continue;
                }
                $sz = (int)@filesize($f);
                $mt = (int)@filemtime($f);
                $entries[] = ['path' => $f, 'size' => $sz, 'mtime' => $mt];
                $totalBytes += $sz;
            }
            $needed = strlen($body);
            if ($totalBytes + $needed > $maxCacheBytes) {
                usort($entries, static fn(array $a, array $b): int => $a['mtime'] <=> $b['mtime']);
                foreach ($entries as $entry) {
                    if ($totalBytes + $needed <= $maxCacheBytes) {
                        break;
                    }
                    if (@unlink($entry['path'])) {
                        $totalBytes -= $entry['size'];
                    }
                }
            }
        }
        $tmpFile = $cacheFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if (@file_put_contents($tmpFile, $body, LOCK_EX) !== false) {
            @rename($tmpFile, $cacheFile);
        } else {
            @unlink($tmpFile);
        }
    }
}

if ($body === null) {
    if (str_starts_with($key, 'profil/')) {
        header('Cache-Control: private, max-age=120');
    } else {
        header('Cache-Control: public, max-age=120');
    }
    ukmi_respond_error(404, true, ['headline' => 'Media Tidak Ditemukan', 'message' => 'Berkas media tidak ditemukan di penyimpanan (404)']);
}

$isJson = ($ext === 'json');
$isProfile = str_starts_with($key, 'profil/');
$hasVersion = isset($_GET['v']) && trim((string)$_GET['v']) !== '';
$etag = '"' . sha1($body) . '"';

$totalLen = strlen($body);
$isVideo = in_array($ext, ['mp4', 'webm'], true);

header('Content-Type: ' . $contentTypes[$ext]);
if ($isVideo) {
    header('Accept-Ranges: bytes');
}
header('X-Content-Type-Options: nosniff');
header('ETag: ' . $etag);
if ($isProfile) {
    header('Cache-Control: ' . ($hasVersion ? 'private, max-age=2592000, immutable' : 'private, max-age=86400'));
} elseif ($isJson) {
    header('Cache-Control: public, max-age=300');
} else {
    header('Cache-Control: public, max-age=2592000, immutable');
}

if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}

$rangeHeader = trim((string)($_SERVER['HTTP_RANGE'] ?? ''));
if ($isVideo && $rangeHeader !== '' && $totalLen > 0) {
    if (preg_match('/^bytes=(\d*)-(\d*)$/i', $rangeHeader, $m)) {
        $startStr = $m[1];
        $endStr = $m[2];
        if ($startStr === '' && $endStr === '') {
            http_response_code(416);
            header('Content-Range: bytes */' . $totalLen);
            exit;
        }
        if ($startStr === '') {
            $suffixLen = (int)$endStr;
            if ($suffixLen <= 0) {
                http_response_code(416);
                header('Content-Range: bytes */' . $totalLen);
                exit;
            }
            $start = max(0, $totalLen - $suffixLen);
            $end = $totalLen - 1;
        } else {
            $start = (int)$startStr;
            $end = ($endStr !== '') ? min((int)$endStr, $totalLen - 1) : ($totalLen - 1);
        }

        if ($start > $end || $start >= $totalLen) {
            http_response_code(416);
            header('Content-Range: bytes */' . $totalLen);
            exit;
        }

        $chunkLen = $end - $start + 1;
        http_response_code(206);
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $totalLen);
        header('Content-Length: ' . $chunkLen);
        echo substr($body, $start, $chunkLen);
        exit;
    }
}

header('Content-Length: ' . $totalLen);
echo $body;
