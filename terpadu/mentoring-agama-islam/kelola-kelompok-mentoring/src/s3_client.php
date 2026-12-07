<?php
/**
 * src/s3_client.php — Adapter Blomp S3-compatible melalui /terpadu/data-gateway.php.
 *
 * Seluruh aliran data S3 didelegasikan ke \Terpadu\DataGateway agar terisolasi
 * di bawah `ukmipolmed/terpadu/<sub_prefix>/` (mis. `ukmipolmed/terpadu/mai/mentoring/`).
 */

declare(strict_types=1);

namespace Mentoring;

require_once dirname(__DIR__, 3) . '/data-gateway.php';

class S3Client {
    private \Terpadu\DataGateway $gateway;

    public function __construct(?array $customConfig = null) {
        $s3Cfg = $customConfig ?? Config::getS3();
        $subPrefix = trim((string)Config::get('storage.sub_prefix', 'mai/mentoring/'), '/');
        $this->gateway = \Terpadu\DataGateway::forSubproject($subPrefix, $s3Cfg);
    }

    public function getGateway(): \Terpadu\DataGateway {
        return $this->gateway;
    }

    public function getPrefix(): string {
        return $this->gateway->getPrefix();
    }

    public function getFullKey(string $relativeKey): string {
        return $this->gateway->getFullKey($relativeKey);
    }

    public function ensureIsolatedFolder(?string $subFolder = null): bool {
        return $this->gateway->ensureIsolatedFolder($subFolder);
    }

    /**
     * Upload objek ke Blomp S3.
     */
    public function putObject(string $relativeKey, string $body, string $contentType = 'application/octet-stream', bool $isPublic = false): bool {
        return $this->gateway->putObject($relativeKey, $body, $contentType, $isPublic);
    }

    /**
     * Download objek dari Blomp S3 (signed GET). Null bila gagal.
     */
    public function getObject(string $relativeKey): ?string {
        return $this->gateway->getObject($relativeKey);
    }

    /**
     * Ambil ukuran objek (bytes) via HEAD request tanpa mengunduh isi.
     */
    public function getObjectSize(string $relativeKey): ?int {
        return $this->gateway->getObjectSize($relativeKey);
    }

    /**
     * Hapus objek dari Blomp S3 (signed DELETE).
     */
    public function deleteObject(string $relativeKey): bool {
        return $this->gateway->deleteObject($relativeKey);
    }
}
