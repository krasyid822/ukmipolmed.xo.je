<?php
/**
 * data-gateway.php — Gerbang Aliran Data Terpusat Subsistem /terpadu/
 *
 * Mengisolasi seluruh aliran data S3/Blomp setiap subproyek di bawah /terpadu/
 * ke dalam folder tersendiri di bawah prefix `ukmipolmed/terpadu/<subproyek>/`.
 */

declare(strict_types=1);

namespace Terpadu;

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
        $res = $this->request('GET', $this->getFullKey($relativeKey), [], '');
        if ($res['code'] >= 200 && $res['code'] < 300) {
            return $res['body'];
        }
        return null;
    }

    /**
     * Ambil ukuran objek (bytes) via HEAD request tanpa mengunduh isi.
     */
    public function getObjectSize(string $relativeKey): ?int {
        $res = $this->request('HEAD', $this->getFullKey($relativeKey), [], '');
        if ($res['code'] >= 200 && $res['code'] < 300 && ($res['content_length'] ?? -1) >= 0) {
            return (int)$res['content_length'];
        }
        return null;
    }

    /**
     * Cek apakah objek ada di S3 via HEAD request.
     */
    public function exists(string $relativeKey): bool {
        $res = $this->request('HEAD', $this->getFullKey($relativeKey), [], '');
        return $res['code'] >= 200 && $res['code'] < 300;
    }

    /**
     * Hapus objek dari Blomp S3 (signed DELETE).
     */
    public function deleteObject(string $relativeKey): bool {
        $res = $this->request('DELETE', $this->getFullKey($relativeKey), [], '');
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
    private function request(string $method, string $fullKey, array $headers, string $payload): array {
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
        $options = [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $curlHeaders,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => $method === 'PUT' ? 120 : 30,
            CURLOPT_CONNECTTIMEOUT => 10,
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

        $this->lastError = ['code' => $code, 'error' => $error];

        return [
            'code' => $code,
            'body' => is_string($body) ? $body : null,
            'content_length' => $contentLength,
            'error' => $error,
        ];
    }
}
