<?php
/**
 * DraftStore.php — Penyimpanan draf cepat (cache server PHP) + riwayat revisi
 * + sinkronisasi berkala ke Telegram Storage via `storage_driver.php`.
 */

declare(strict_types=1);

final class LpjDraftStore
{
    public static function baseDir(): string
    {
        return dirname(__DIR__) . '/storage';
    }

    private static function safeKey(string $scopeKey): string
    {
        $k = strtolower(preg_replace('/[^a-z0-9._-]/i', '_', $scopeKey) ?: 'default');
        return trim($k, '._-') ?: 'default';
    }

    public static function cachePath(string $scopeKey): string
    {
        return self::baseDir() . '/cache/' . self::safeKey($scopeKey) . '.json';
    }

    public static function revisionsDir(string $scopeKey): string
    {
        return self::baseDir() . '/revisions/' . self::safeKey($scopeKey);
    }

    public static function telegramDraftKey(string $scopeKey): string
    {
        return 'lpj/drafts/' . self::safeKey($scopeKey) . '/latest.json';
    }

    public static function ensureDirs(string $scopeKey): void
    {
        foreach ([self::baseDir() . '/cache', self::revisionsDir($scopeKey)] as $dir) {
            if (!is_dir($dir)) {
                @mkdir($dir, 0750, true);
            }
        }
    }

    public static function loadDraft(array $scope): array
    {
        $docKey = lpj_document_key($scope);
        $cacheFile = self::cachePath($docKey);
        if (is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $bioEmail = LpjSchema::biodataEmail();
                if ($bioEmail !== '' && (empty($decoded['kop']['email']) || $decoded['kop']['email'] === 'ukmipolmed@gmail.com')) {
                    $decoded['kop']['email'] = $bioEmail;
                }
                return LpjCalculator::recompute($decoded);
            }
        }

        // Coba pulihkan dari Telegram Storage jika cache lokal kosong.
        if (function_exists('storage_get') && function_exists('storage_driver_mode') && storage_driver_mode() !== 'none') {
            $res = @storage_get(self::telegramDraftKey($docKey));
            if (is_array($res) && !empty($res['ok']) && is_string($res['body'] ?? null)) {
                $decoded = json_decode($res['body'], true);
                if (is_array($decoded)) {
                    $decoded = LpjCalculator::recompute($decoded);
                    self::writeCache($docKey, $decoded);
                    return $decoded;
                }
            }
        }

        return LpjCalculator::recompute(LpjSchema::defaultDraft($scope));
    }

    public static function saveDraft(array $scope, array $payload, string $author = '', string $note = ''): array
    {
        $docKey = lpj_document_key($scope);
        self::ensureDirs($docKey);

        $current = self::loadDraft($scope);
        $nextRev = (int) ($current['meta']['revision'] ?? 0) + 1;

        $draft = [
            'meta' => [
                'schema_version' => 1,
                'profile' => (string) ($current['meta']['profile'] ?? ($scope['jenis'] . '_' . strtolower($scope['divisi']))),
                'scope' => $scope,
                'doc_key' => $docKey,
                'revision' => $nextRev,
                'updated_at' => gmdate('c'),
                'updated_by' => $author,
                'note' => $note,
                'synced_at' => $current['meta']['synced_at'] ?? null,
                'sync_status' => 'cache_only',
            ],
            'kop' => is_array($payload['kop'] ?? null) ? $payload['kop'] : ($current['kop'] ?? []),
            'bab1' => is_array($payload['bab1'] ?? null) ? $payload['bab1'] : ($current['bab1'] ?? []),
            'bab2' => is_array($payload['bab2'] ?? null) ? $payload['bab2'] : ($current['bab2'] ?? []),
            'bab3' => is_array($payload['bab3'] ?? null) ? $payload['bab3'] : ($current['bab3'] ?? []),
            'lampiran1' => is_array($payload['lampiran1'] ?? null) ? $payload['lampiran1'] : ($current['lampiran1'] ?? []),
            'lampiran2' => is_array($payload['lampiran2'] ?? null) ? $payload['lampiran2'] : ($current['lampiran2'] ?? []),
            'computed' => [],
        ];

        $draft = LpjAccessControl::mergeAllowed($current, $draft, (string) ($scope['gender'] ?? 'semua'));
        $draft = LpjCalculator::recompute($draft);

        if (!self::writeCache($docKey, $draft)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan cache draf di server.'];
        }

        $revId = sprintf('r%04d_%s', $nextRev, gmdate('Ymd_His'));
        $revFile = self::revisionsDir($docKey) . '/' . $revId . '.json';
        $json = json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json !== false) {
            @file_put_contents($revFile, $json . "\n", LOCK_EX);
        }

        return ['ok' => true, 'revision_id' => $revId, 'draft' => $draft];
    }

    public static function patchField(array $scope, string $path, $value, string $author = ''): array
    {
        $gender = (string) ($scope['gender'] ?? 'semua');
        if (!LpjAccessControl::canEditPath($path, $gender)) {
            return ['ok' => false, 'error' => 'Bagian ini terkunci untuk lingkup akun Anda.'];
        }
        $docKey = lpj_document_key($scope);
        self::ensureDirs($docKey);

        $lockFp = @fopen(self::cachePath($docKey) . '.lock', 'c');
        if ($lockFp) {
            @flock($lockFp, LOCK_EX);
        }

        $current = self::loadDraft($scope);
        $nextRev = (int) ($current['meta']['revision'] ?? 0) + 1;
        LpjAccessControl::setPath($current, $path, $value);
        $current['meta']['doc_key'] = $docKey;
        $current['meta']['revision'] = $nextRev;
        $current['meta']['updated_at'] = gmdate('c');
        $current['meta']['updated_by'] = $author;
        $current['meta']['sync_status'] = 'cache_only';
        $current = LpjCalculator::recompute($current);
        $ok = self::writeCache($docKey, $current);

        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
        if (!$ok) {
            return ['ok' => false, 'error' => 'Gagal menyimpan perubahan realtime.'];
        }
        return ['ok' => true, 'revision' => $nextRev, 'draft' => $current];
    }

    public static function syncToTelegram(array $scope): array
    {
        if (!function_exists('storage_put') || !function_exists('storage_driver_mode') || storage_driver_mode() === 'none') {
            return ['ok' => false, 'error' => 'Telegram Storage belum terkonfigurasi di server ini.'];
        }

        $docKey = lpj_document_key($scope);
        $draft = self::loadDraft($scope);
        $draft['meta']['synced_at'] = gmdate('c');
        $draft['meta']['sync_status'] = 'synced';

        $json = json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return ['ok' => false, 'error' => 'Gagal mengenkode draf JSON.'];
        }

        $put = storage_put(self::telegramDraftKey($docKey), $json, 'application/json');
        if (is_array($put) && empty($put['ok'])) {
            return ['ok' => false, 'error' => (string) ($put['error'] ?? 'Gagal mengunggah draf ke Telegram Storage.')];
        }
        if ($put === false) {
            return ['ok' => false, 'error' => 'Gagal mengunggah draf ke Telegram Storage.'];
        }

        self::writeCache($docKey, $draft);
        return ['ok' => true, 'synced_at' => $draft['meta']['synced_at'], 'draft' => $draft];
    }

    public static function listRevisions(array $scope): array
    {
        $docKey = lpj_document_key($scope);
        $dir = self::revisionsDir($docKey);
        if (!is_dir($dir)) {
            return [];
        }
        $files = glob($dir . '/r*.json') ?: [];
        rsort($files);
        $out = [];
        foreach (array_slice($files, 0, 50) as $f) {
            $id = basename($f, '.json');
            $raw = @file_get_contents($f);
            $d = is_string($raw) ? json_decode($raw, true) : null;
            $out[] = [
                'id' => $id,
                'revision' => (int) ($d['meta']['revision'] ?? 0),
                'updated_at' => (string) ($d['meta']['updated_at'] ?? ''),
                'updated_by' => (string) ($d['meta']['updated_by'] ?? ''),
                'note' => (string) ($d['meta']['note'] ?? ''),
            ];
        }
        return $out;
    }

    public static function loadRevision(array $scope, string $revId): ?array
    {
        $docKey = lpj_document_key($scope);
        $safeRev = preg_replace('/[^a-zA-Z0-9_-]/', '', $revId) ?: '';
        if ($safeRev === '') {
            return null;
        }
        $path = self::revisionsDir($docKey) . '/' . $safeRev . '.json';
        if (!is_file($path)) {
            return null;
        }
        $raw = @file_get_contents($path);
        $d = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($d) ? $d : null;
    }

    private static function writeCache(string $scopeKey, array $draft): bool
    {
        self::ensureDirs($scopeKey);
        $path = self::cachePath($scopeKey);
        $json = json_encode($draft, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return false;
        }
        $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) === false) {
            return false;
        }
        @chmod($tmp, 0640);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            return false;
        }
        return true;
    }
}
