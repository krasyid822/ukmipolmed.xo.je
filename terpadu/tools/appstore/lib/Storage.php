<?php
/**
 * lib/Storage.php — Abstraksi penyimpanan JSON, biner, dan kuota FUP via DataGateway.
 */

declare(strict_types=1);

namespace AppStore;

use Terpadu\DataGateway;

class Storage {
    private DataGateway $gw;

    public function __construct(?DataGateway $gw = null) {
        $this->gw = $gw ?? appstore_gateway();
    }

    public function gateway(): DataGateway {
        return $this->gw;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAccounts(): array {
        $data = $this->readJson('accounts.json');
        if (isset($data['accounts']) && is_array($data['accounts'])) {
            return array_values($data['accounts']);
        }
        return array_is_list($data) ? $data : [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAccountByUsername(string $username): ?array {
        $target = strtolower(trim($username));
        foreach ($this->getAccounts() as $acc) {
            if (is_array($acc) && strtolower((string)($acc['username'] ?? '')) === $target) {
                return $acc;
            }
        }
        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getApps(): array {
        $data = $this->readJson('apps.json');
        if (isset($data['apps']) && is_array($data['apps'])) {
            return array_values($data['apps']);
        }
        return array_is_list($data) ? $data : [];
    }

    /**
     * @param array<int, array<string, mixed>> $apps
     */
    public function saveApps(array $apps): bool {
        $this->gw->ensureIsolatedFolder();
        return $this->writeJson('apps.json', ['apps' => array_values($apps), 'updated_at' => gmdate('c')]);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAppById(string $id): ?array {
        foreach ($this->getApps() as $app) {
            if (($app['id'] ?? '') === $id) {
                return $app;
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAppBySlug(string $slug): ?array {
        foreach ($this->getApps() as $app) {
            if (($app['slug'] ?? '') === $slug) {
                return $app;
            }
        }
        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getReviews(string $appId): array {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $appId);
        if ($safeId === '') {
            return [];
        }
        $data = $this->readJson('reviews/' . $safeId . '.json');
        if (isset($data['reviews']) && is_array($data['reviews'])) {
            return array_values($data['reviews']);
        }
        return array_is_list($data) ? $data : [];
    }

    /**
     * @param array<int, array<string, mixed>> $reviews
     */
    public function saveReviews(string $appId, array $reviews): bool {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $appId);
        if ($safeId === '') {
            return false;
        }
        $this->gw->ensureIsolatedFolder('reviews');
        return $this->writeJson('reviews/' . $safeId . '.json', ['reviews' => array_values($reviews), 'updated_at' => gmdate('c')]);
    }

    public function deleteReviews(string $appId): bool {
        $safeId = preg_replace('/[^a-zA-Z0-9_-]/', '', $appId);
        if ($safeId === '') {
            return true;
        }
        return $this->gw->deleteObject('reviews/' . $safeId . '.json');
    }

    /**
     * @return array{date:string,used_bytes:int,limit_bytes:int,remaining_bytes:int}
     */
    public function getFupStatus(): array {
        $today = gmdate('Y-m-d');
        $data = $this->readJson('fup.json');
        $used = (($data['date'] ?? '') === $today) ? (int)($data['used_bytes'] ?? 0) : 0;
        $limit = APPSTORE_FUP_DAILY_BYTES;
        return [
            'date'            => $today,
            'used_bytes'      => max(0, $used),
            'limit_bytes'     => $limit,
            'remaining_bytes' => max(0, $limit - $used),
        ];
    }

    public function canUploadBytes(int $bytes): bool {
        $status = $this->getFupStatus();
        return ($status['used_bytes'] + max(0, $bytes)) <= $status['limit_bytes'];
    }

    public function recordUploadBytes(int $bytes): void {
        if ($bytes <= 0) {
            return;
        }
        $status = $this->getFupStatus();
        $this->gw->ensureIsolatedFolder();
        $this->writeJson('fup.json', [
            'date'       => $status['date'],
            'used_bytes' => $status['used_bytes'] + $bytes,
            'updated_at' => gmdate('c'),
        ]);
    }

    public function putBinary(string $relativeKey, string $body, string $contentType): bool {
        $dir = dirname($relativeKey);
        if ($dir !== '.' && $dir !== '') {
            $this->gw->ensureIsolatedFolder($dir);
        } else {
            $this->gw->ensureIsolatedFolder();
        }
        return $this->gw->putObject($relativeKey, $body, $contentType, false);
    }

    public function getBinary(string $relativeKey): ?string {
        return $this->gw->getObject($relativeKey);
    }

    public function deleteBinary(string $relativeKey): bool {
        if ($relativeKey === '') {
            return true;
        }
        return $this->gw->deleteObject($relativeKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function readJson(string $relativeKey): array {
        $raw = $this->gw->getObject($relativeKey);
        if (!is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function writeJson(string $relativeKey, array $payload): bool {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return false;
        }
        return $this->gw->putObject($relativeKey, $json, 'application/json; charset=UTF-8', false);
    }
}
