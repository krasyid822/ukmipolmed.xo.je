<?php
/**
 * PresenceStore.php — Penyimpanan status online & posisi kursor kolaborator (realtime).
 */

declare(strict_types=1);

final class LpjPresenceStore
{
    private const TTL_SECONDS = 10;

    public static function pathForDoc(string $docKey): string
    {
        $safe = strtolower(preg_replace('/[^a-z0-9._-]/i', '_', $docKey) ?: 'default');
        return dirname(__DIR__) . '/storage/presence/' . trim($safe, '._-') . '.json';
    }

    public static function colorForGender(string $gender): string
    {
        return match (strtolower(trim($gender))) {
            'akhwat' => '#f472b6',
            'ikhwan' => '#38bdf8',
            default => '#22c55e',
        };
    }

    public static function heartbeat(string $docKey, string $clientId, array $info): array
    {
        $clientId = trim($clientId);
        if ($clientId === '') {
            return [];
        }
        $file = self::pathForDoc($docKey);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }

        $fp = @fopen($file, 'c+');
        if (!$fp) {
            return [];
        }
        @flock($fp, LOCK_EX);
        $raw = stream_get_contents($fp);
        $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        if (!is_array($data)) {
            $data = [];
        }

        $now = microtime(true);
        $gender = strtolower((string) ($info['gender'] ?? 'semua'));
        $data[$clientId] = [
            'client_id' => $clientId,
            'username' => (string) ($info['username'] ?? ''),
            'display_name' => (string) ($info['display_name'] ?? $info['username'] ?? 'User'),
            'gender' => $gender,
            'color' => self::colorForGender($gender),
            'tab' => (string) ($info['tab'] ?? 'kop'),
            'active_field' => (string) ($info['active_field'] ?? ''),
            'cursor_x' => isset($info['cursor_x']) ? (float) $info['cursor_x'] : null,
            'cursor_y' => isset($info['cursor_y']) ? (float) $info['cursor_y'] : null,
            'last_seen' => $now,
        ];

        // Bersihkan peer yang sudah tidak aktif
        $others = [];
        foreach ($data as $cid => $peer) {
            if (!is_array($peer) || ($now - (float) ($peer['last_seen'] ?? 0)) > self::TTL_SECONDS) {
                unset($data[$cid]);
                continue;
            }
            if ($cid !== $clientId) {
                $others[] = $peer;
            }
        }

        ftruncate($fp, 0);
        rewind($fp);
        fwrite($fp, (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        fflush($fp);
        @flock($fp, LOCK_UN);
        fclose($fp);

        return $others;
    }
}
