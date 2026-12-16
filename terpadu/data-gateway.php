<?php
/**
 * data-gateway.php — Gerbang Aliran Data Terpusat Subsistem /terpadu/
 *
 * Mengisolasi seluruh aliran data S3/Blomp setiap subproyek di bawah /terpadu/
 * ke dalam folder tersendiri di bawah prefix `ukmipolmed/terpadu/<subproyek>/`.
 */

declare(strict_types=1);

namespace Terpadu;

require_once dirname(__DIR__) . '/storage_driver.php';

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    require_once dirname(__DIR__) . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Gerbang data tidak dapat diakses langsung melalui HTTP (403)',
    ]);
}

class DataGateway {
    public const ROOT_PREFIX = 'ukmipolmed/terpadu';

    private string $region;
    private string $endpoint;
    private string $accessKey;
    private string $secretKey;
    private string $bucket;
    private string $subprojectSlug;
    private string $prefix;

    /** @var array<string, bool> */
    private array $ensuredFolders = [];

    /** @var array{code:int,error:string} */
    private array $lastError = ['code' => 0, 'error' => ''];

    private function __construct(string $subprojectSlug, array $s3Config) {
        $this->subprojectSlug = self::sanitizePath($subprojectSlug, 'subprojectSlug');
        $this->prefix = self::ROOT_PREFIX . '/' . $this->subprojectSlug . '/';

        $this->region = (string)($s3Config['region'] ?? 'us-east-1');
        $this->endpoint = rtrim((string)($s3Config['endpoint'] ?? 'https://storage.blomp.com'), '/');
        $this->accessKey = (string)($s3Config['access_key'] ?? $s3Config['credentials']['key'] ?? '');
        $this->secretKey = (string)($s3Config['secret_key'] ?? $s3Config['credentials']['secret'] ?? '');
        $this->bucket = (string)($s3Config['bucket'] ?? '');
    }

    /**
     * Buat instance DataGateway untuk subproyek tertentu berdasarkan slug.
     */
    public static function forSubproject(string $subprojectSlug, array $s3Config, array $options = []): self {
        $slug = isset($options['sub_prefix']) && is_string($options['sub_prefix']) && trim($options['sub_prefix'], '/') !== ''
            ? $options['sub_prefix']
            : $subprojectSlug;

        return new self($slug, $s3Config);
    }

    /**
     * Buat instance DataGateway secara otomatis dari direktori subproyek di bawah /terpadu/.
     */
    public static function fromDirectory(string $subprojectDir, array $s3Config, array $options = []): self {
        if (isset($options['sub_prefix']) && is_string($options['sub_prefix']) && trim($options['sub_prefix'], '/') !== '') {
            return new self($options['sub_prefix'], $s3Config);
        }

        $terpaduRoot = rtrim(str_replace('\\', '/', realpath(__DIR__) ?: __DIR__), '/');
        $resolvedDir = rtrim(str_replace('\\', '/', realpath($subprojectDir) ?: $subprojectDir), '/');

        if (!str_starts_with($resolvedDir, $terpaduRoot . '/')) {
            throw new \InvalidArgumentException('Direktori subproyek harus berada di dalam /terpadu/.');
        }

        $relativeSlug = substr($resolvedDir, strlen($terpaduRoot) + 1);
        return new self($relativeSlug, $s3Config);
    }

    public function getRootPrefix(): string {
        return self::ROOT_PREFIX . '/';
    }

    public function getSubprojectSlug(): string {
        return $this->subprojectSlug;
    }

    public function getPrefix(): string {
        return $this->prefix;
    }

    public function getFullKey(string $relativeKey): string {
        $cleanKey = self::sanitizePath($relativeKey, 'relativeKey');
        return $this->prefix . $cleanKey;
    }

    /**
     * Pastikan folder terisolasi di S3 tersedia (0-byte directory marker).
     */
    public function ensureIsolatedFolder(?string $subFolder = null): bool {
        if (!self::isLocalS3Enabled()) {
            return function_exists('storage_driver_mode') && storage_driver_mode() === 'telegram';
        }
        $targetKey = $this->prefix;
        if ($subFolder !== null && trim($subFolder, "/\\ \t\n\r\0\x0B") !== '') {
            $cleanSub = self::sanitizePath($subFolder, 'subFolder');
            $targetKey .= $cleanSub . '/';
        }

        if (isset($this->ensuredFolders[$targetKey])) {
            return true;
        }

        $res = $this->request('PUT', $targetKey, ['content-type' => 'application/x-directory'], '');
        $ok = $res['code'] >= 200 && $res['code'] < 300;
        if ($ok) {
            $this->ensuredFolders[$targetKey] = true;
        }
        return $ok;
    }

    /**
     * Upload objek ke Blomp S3 di dalam folder terisolasi subproyek.
     */
    public function putObject(string $relativeKey, string $body, string $contentType = 'application/octet-stream', bool $isPublic = false): bool {
        $fullKey = $this->getFullKey($relativeKey);
        if (!self::isLocalS3Enabled()) {
            if (!function_exists('storage_driver_mode') || storage_driver_mode() !== 'telegram') {
                $this->lastError = ['code' => 0, 'error' => 'storage_unavailable'];
                return false;
            }
            $debug = null;
            $ok = storage_put($fullKey, $body, $contentType, $debug);
            if (!$ok) {
                $this->lastError = ['code' => 502, 'error' => is_array($debug) ? (string)($debug['error'] ?? 'telegram_put_failed') : 'telegram_put_failed'];
            } else {
                $this->lastError = ['code' => 200, 'error' => ''];
            }
            return $ok;
        }
        $headers = ['content-type' => $contentType];
        if ($isPublic) {
            $headers['x-amz-acl'] = 'public-read';
        }

        $res = $this->request('PUT', $fullKey, $headers, $body);
        return $res['code'] >= 200 && $res['code'] < 300;
    }

    /**
     * Download objek dari Blomp S3 (signed GET). Null bila gagal.
     */
    public function getObject(string $relativeKey): ?string {
        $fullKey = $this->getFullKey($relativeKey);
        if (!self::isLocalS3Enabled()) {
            if (!function_exists('storage_driver_mode') || storage_driver_mode() !== 'telegram') {
                return null;
            }
            $debug = null;
            $res = storage_get($fullKey, $debug);
            if (is_array($res) && isset($res['body'])) {
                $this->lastError = ['code' => 200, 'error' => ''];
                return (string)$res['body'];
            }
            $this->lastError = ['code' => 404, 'error' => is_array($debug) ? (json_encode($debug) ?: 'not_found') : 'not_found'];
            return null;
        }
        $res = $this->request('GET', $fullKey, [], '');
        if ($res['code'] >= 200 && $res['code'] < 300) {
            return $res['body'];
        }
        return null;
    }

    /**
     * Ambil ukuran objek (bytes) via HEAD request tanpa mengunduh isi.
     */
    public function getObjectSize(string $relativeKey): ?int {
        $fullKey = $this->getFullKey($relativeKey);
        if (!self::isLocalS3Enabled()) {
            if (!function_exists('storage_driver_mode') || storage_driver_mode() !== 'telegram') {
                return null;
            }
            $meta = storage_head($fullKey);
            return is_array($meta) && isset($meta['size']) ? (int)$meta['size'] : null;
        }
        $res = $this->request('HEAD', $fullKey, [], '');
        if ($res['code'] >= 200 && $res['code'] < 300 && ($res['content_length'] ?? -1) >= 0) {
            return (int)$res['content_length'];
        }
        return null;
    }

    /**
     * Cek apakah objek ada di S3 via HEAD request.
     */
    public function exists(string $relativeKey): bool {
        $fullKey = $this->getFullKey($relativeKey);
        if (!self::isLocalS3Enabled()) {
            return function_exists('storage_driver_mode') && storage_driver_mode() === 'telegram' && storage_head($fullKey) !== null;
        }
        $res = $this->request('HEAD', $fullKey, [], '');
        return $res['code'] >= 200 && $res['code'] < 300;
    }

    /**
     * Hapus objek dari Blomp S3 (signed DELETE).
     */
    public function deleteObject(string $relativeKey): bool {
        $fullKey = $this->getFullKey($relativeKey);
        if (!self::isLocalS3Enabled()) {
            return function_exists('storage_driver_mode') && storage_driver_mode() === 'telegram' && storage_delete($fullKey);
        }
        $res = $this->request('DELETE', $fullKey, [], '');
        return ($res['code'] >= 200 && $res['code'] < 300) || $res['code'] === 404;
    }

    /**
     * @return array{code:int,error:string}
     */
    public function getLastError(): array {
        return $this->lastError;
    }

    private static function sanitizePath(string $path, string $label): string {
        if (str_contains($path, "\0")) {
            throw new \InvalidArgumentException("{$label} mengandung null byte.");
        }

        $normalized = trim(str_replace('\\', '/', $path), '/');
        if ($normalized === '') {
            throw new \InvalidArgumentException("{$label} tidak boleh kosong.");
        }

        $segments = explode('/', $normalized);
        foreach ($segments as $seg) {
            if ($seg === '' || $seg === '.' || $seg === '..') {
                throw new \InvalidArgumentException("{$label} mengandung segmen path tidak valid: {$path}");
            }
            if (!preg_match('/^[a-zA-Z0-9._-]+$/', $seg)) {
                throw new \InvalidArgumentException("{$label} mengandung karakter tidak diizinkan: {$seg}");
            }
        }

        return implode('/', $segments);
    }

    /**
     * Kirim request SigV4 path-style.
     *
     * @param array<string,string> $headers Header tambahan (lowercase key).
     * @return array{code:int,body:?string,content_length:int,error:string}
     */
    public static function isLocalS3Enabled(): bool {
        $env = getenv('UKMI_LOCAL_S3');
        if ($env === '1') {
            return true;
        }
        if ($env === '0') {
            return false;
        }
        return PHP_SAPI === 'cli-server';
    }

    private function localObjectPath(string $fullKey): string {
        $bucketDir = $this->bucket !== '' ? preg_replace('/[^a-zA-Z0-9._-]/', '_', $this->bucket) : 'default';
        return dirname(__DIR__) . '/.local-s3/' . $bucketDir . '/' . ltrim($fullKey, '/');
    }

    /**
     * @return array{code:int,body:?string,content_length:int,error:string}
     */
    private function localRequest(string $method, string $fullKey, string $payload): array {
        $path = $this->localObjectPath($fullKey);
        $code = 405;
        $body = null;
        $contentLength = 0;
        $error = '';

        if ($method === 'PUT') {
            if (str_ends_with($fullKey, '/')) {
                $ok = is_dir($path) || @mkdir($path, 0755, true);
            } else {
                $dir = dirname($path);
                $ok = (is_dir($dir) || @mkdir($dir, 0755, true)) && (@file_put_contents($path, $payload, LOCK_EX) !== false);
            }
            $code = $ok ? 200 : 500;
            $body = '';
            if (!$ok) {
                $error = 'Local S3 write failed: ' . $path;
            }
        } elseif ($method === 'GET') {
            if (is_file($path)) {
                $raw = @file_get_contents($path);
                if (is_string($raw)) {
                    $code = 200;
                    $body = $raw;
                    $contentLength = strlen($raw);
                } else {
                    $code = 500;
                    $error = 'Local S3 read failed: ' . $path;
                }
            } else {
                $code = 404;
            }
        } elseif ($method === 'HEAD') {
            if (is_file($path)) {
                $code = 200;
                $body = '';
                $contentLength = (int)@filesize($path);
            } else {
                $code = 404;
            }
        } elseif ($method === 'DELETE') {
            if (is_file($path)) {
                @unlink($path);
            }
            $code = 204;
            $body = '';
        }

        $this->lastError = ['code' => $code, 'error' => $error];
        return [
            'code' => $code,
            'body' => $body,
            'content_length' => $contentLength,
            'error' => $error,
        ];
    }

    private function request(string $method, string $fullKey, array $headers, string $payload): array {
        if (self::isLocalS3Enabled()) {
            return $this->localRequest($method, $fullKey, $payload);
        }
        $parsed = parse_url($this->endpoint);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = $parsed['port'] ?? null;
        if ($host === '' || $this->bucket === '' || $this->accessKey === '' || $this->secretKey === '') {
            $this->lastError = ['code' => 0, 'error' => 'Konfigurasi S3 tidak lengkap'];
            return ['code' => 0, 'body' => null, 'content_length' => -1, 'error' => 'Konfigurasi S3 tidak lengkap'];
        }
        $hostHeader = $port ? ($host . ':' . $port) : $host;

        // Canonical URI: /bucket/key, tiap segmen di-encode.
        $trailingSlash = str_ends_with($fullKey, '/') ? '/' : '';
        $segments = explode('/', trim($this->bucket . '/' . $fullKey, '/'));
        $encoded = array_map(static fn(string $seg): string => rawurlencode($seg), $segments);
        $canonicalUri = '/' . implode('/', $encoded) . $trailingSlash;

        $amzDate = gmdate('Ymd\THis\Z');
        $dateStamp = gmdate('Ymd');
        $payloadHash = hash('sha256', $payload);

        $signHeaders = $headers;
        $signHeaders['host'] = $hostHeader;
        $signHeaders['x-amz-content-sha256'] = $payloadHash;
        $signHeaders['x-amz-date'] = $amzDate;
        ksort($signHeaders);

        $canonicalHeaders = '';
        foreach ($signHeaders as $name => $value) {
            $canonicalHeaders .= strtolower($name) . ':' . trim((string)$value) . "\n";
        }
        $signedHeaders = implode(';', array_keys($signHeaders));
        $canonicalRequest = $method . "\n" . $canonicalUri . "\n\n"
            . $canonicalHeaders . "\n" . $signedHeaders . "\n" . $payloadHash;

        $credentialScope = $dateStamp . '/' . $this->region . '/s3/aws4_request';
        $stringToSign = "AWS4-HMAC-SHA256\n" . $amzDate . "\n" . $credentialScope . "\n"
            . hash('sha256', $canonicalRequest);

        $kDate = hash_hmac('sha256', $dateStamp, 'AWS4' . $this->secretKey, true);
        $kRegion = hash_hmac('sha256', $this->region, $kDate, true);
        $kService = hash_hmac('sha256', 's3', $kRegion, true);
        $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
        $signature = hash_hmac('sha256', $stringToSign, $kSigning);

        $authorization = 'AWS4-HMAC-SHA256 Credential=' . $this->accessKey . '/' . $credentialScope
            . ', SignedHeaders=' . $signedHeaders . ', Signature=' . $signature;

        $curlHeaders = [];
        foreach ($headers as $name => $value) {
            $curlHeaders[] = $name . ': ' . $value;
        }
        $curlHeaders[] = 'x-amz-content-sha256: ' . $payloadHash;
        $curlHeaders[] = 'x-amz-date: ' . $amzDate;
        $curlHeaders[] = 'Authorization: ' . $authorization;

        $url = $scheme . '://' . $hostHeader . $canonicalUri;
        $ch = curl_init($url);
        $blompError = '';
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $method === 'PUT' ? 120 : 12,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HEADERFUNCTION => static function ($ch, string $headerLine) use (&$blompError): int {
                if (stripos($headerLine, 'x-blomp-error:') === 0) {
                    $blompError = trim(substr($headerLine, strlen('x-blomp-error:')));
                }
                return strlen($headerLine);
            },
        ];
        if ($method === 'PUT') {
            $options[CURLOPT_POSTFIELDS] = $payload;
        } elseif ($method === 'HEAD') {
            $options[CURLOPT_NOBODY] = true;
        }
        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $contentLength = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD_T);
        if ($contentLength < 0) {
            $contentLength = (int)curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        }
        $error = (string)curl_error($ch);

        $statusFile = self::blompStatusFile();
        if ($code === 403 && (stripos($blompError, 'address-banned') !== false || (is_string($body) && stripos($body, 'address-banned') !== false))) {
            @file_put_contents($statusFile, json_encode([
                'status' => 'address-banned',
                'code' => 403,
                'error' => $blompError !== '' ? $blompError : 'address-banned',
                'at' => time(),
            ]), LOCK_EX);
        } elseif ($code > 0 && is_file($statusFile)) {
            @unlink($statusFile);
        }

        $this->lastError = ['code' => $code, 'error' => $error];

        return [
            'code' => $code,
            'body' => is_string($body) ? $body : null,
            'content_length' => $contentLength,
            'error' => $error,
        ];
    }

    private static function blompStatusFile(): string {
        return sys_get_temp_dir() . '/ukmi_blomp_status.json';
    }

    public static function getBlompStatus(int $maxAgeSeconds = 300): ?array {
        return null;
    }
}
