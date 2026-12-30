<?php
/**
 * storage_driver.php — Driver penyimpanan terpusat: Telegram Bot API (Primary)
 * + Google Drive via Google Apps Script Web App (Hybrid Mirror & Failover).
 *
 * Pure PHP + cURL, tanpa Composer/SDK eksternal.
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    require_once __DIR__ . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Driver penyimpanan tidak dapat diakses langsung melalui HTTP (403)',
    ]);
}

function storage_config(): ?array
{
    static $cfg = false;
    if ($cfg !== false) {
        return $cfg;
    }
    $path = __DIR__ . '/storage_config.php';
    if (!is_readable($path)) {
        $cfg = null;
        return null;
    }
    $loaded = include $path;
    $cfg = is_array($loaded) ? $loaded : null;
    return $cfg;
}

function storage_driver_mode(): string
{
    $cfg = storage_config();
    if (!is_array($cfg)) {
        return 'none';
    }
    $driver = strtolower(trim((string) ($cfg['driver'] ?? 'telegram')));
    if ($driver !== 'telegram') {
        return 'none';
    }
    $tg = $cfg['telegram'] ?? [];
    $token = trim((string) ($tg['bot_token'] ?? ''));
    $chatId = trim((string) ($tg['chat_id'] ?? ''));
    if ($token === '' || $chatId === '') {
        return 'none';
    }
    return 'telegram';
}

function storage_index_path(): string
{
    $cfg = storage_config();
    $p = is_array($cfg) ? (string) ($cfg['index_path'] ?? '') : '';
    return $p !== '' ? $p : (__DIR__ . '/storage_index.json');
}

function storage_index_lock_path(): string
{
    return storage_index_path() . '.lock';
}

function storage_index_backup_path(): string
{
    return storage_index_path() . '.bak';
}

function storage_mirror_index_path(): string
{
    $cfg = storage_config();
    $p = is_array($cfg) ? (string) ($cfg['mirror_index_path'] ?? '') : '';
    return $p !== '' ? $p : (__DIR__ . '/storage_mirror_index.json');
}

function storage_mirror_index_lock_path(): string
{
    return storage_mirror_index_path() . '.lock';
}

function storage_mirror_index_backup_path(): string
{
    return storage_mirror_index_path() . '.bak';
}

function storage_mirror_index_load(): array
{
    $path = storage_mirror_index_path();
    $bakPath = storage_mirror_index_backup_path();
    $lockFp = @fopen(storage_mirror_index_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_SH);
    }

    $data = storage_index_read_file_raw($path);
    if ($data === null) {
        $bakData = storage_index_read_file_raw($bakPath);
        if ($bakData !== null) {
            error_log('[storage_mirror_index_load] Mirror index missing/corrupt; recovered from backup (' . count($bakData['objects']) . ' objects).');
            $data = $bakData;
        }
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }

    return $data !== null ? $data : ['version' => 1, 'objects' => []];
}

function storage_mirror_index_update(callable $mutator): bool
{
    $path = storage_mirror_index_path();
    $bakPath = storage_mirror_index_backup_path();
    $lockFp = @fopen(storage_mirror_index_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    $idx = storage_index_read_file_raw($path);
    if ($idx === null) {
        $idx = storage_index_read_file_raw($bakPath);
    }
    if ($idx === null) {
        $idx = ['version' => 1, 'objects' => []];
    }

    $next = $mutator($idx);
    if (!is_array($next)) {
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
        return false;
    }

    if (!isset($next['version'])) {
        $next['version'] = 1;
    }
    if (!isset($next['objects']) || !is_array($next['objects'])) {
        $next['objects'] = [];
    }
    $next['updated_at'] = gmdate('c');

    $ok = storage_atomic_write_json($path, $next);
    if ($ok && count($next['objects']) > 0) {
        storage_atomic_write_json($bakPath, $next);
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }

    return $ok;
}

function storage_queue_path(): string
{
    $cfg = storage_config();
    $p = is_array($cfg) ? (string) ($cfg['queue_path'] ?? '') : '';
    return $p !== '' ? $p : (__DIR__ . '/storage_mirror_queue.json');
}

function storage_normalize_key(string $key): string
{
    return ltrim(str_replace('\\', '/', trim($key)), '/');
}

function storage_is_critical_key(string $key): bool
{
    $norm = strtolower(storage_normalize_key($key));
    if ($norm === '') {
        return false;
    }
    $cfg = storage_config();
    $patterns = $cfg['gdrive']['critical_patterns'] ?? [
        'ukmipolmed/data/',
        'ukmipolmed/data_json/',
        'master_json/',
        'laporan_json/',
        'dokumentasi/',
        'pointer',
        '.json',
        '.gz',
        '.enc',
    ];
    foreach ((array) $patterns as $pat) {
        $pat = strtolower((string) $pat);
        if ($pat !== '' && strpos($norm, $pat) !== false) {
            return true;
        }
    }
    return false;
}

function storage_atomic_write_json(string $path, array $data): bool
{
    $dir = dirname($path);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return false;
    }
    $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
    $fp = @fopen($tmp, 'wb');
    if (!$fp) {
        return false;
    }
    $ok = false;
    if (@flock($fp, LOCK_EX)) {
        $written = @fwrite($fp, $json);
        @fflush($fp);
        @flock($fp, LOCK_UN);
        $ok = ($written === strlen($json));
    }
    @fclose($fp);
    if (!$ok) {
        @unlink($tmp);
        return false;
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return false;
    }
    return true;
}

function storage_index_read_file_raw(string $path): ?array
{
    if (!is_readable($path)) {
        return null;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return null;
    }
    $data = json_decode($raw, true);
    if (!is_array($data) || !isset($data['objects']) || !is_array($data['objects'])) {
        return null;
    }
    return $data;
}

function storage_index_load(): array
{
    $path = storage_index_path();
    $bakPath = storage_index_backup_path();
    $lockFp = @fopen(storage_index_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_SH);
    }

    $data = storage_index_read_file_raw($path);
    if ($data === null) {
        $bakData = storage_index_read_file_raw($bakPath);
        if ($bakData !== null) {
            error_log('[storage_index_load] Primary index missing/corrupt; recovered from backup (' . count($bakData['objects']) . ' objects).');
            $data = $bakData;
        } elseif (is_file($path)) {
            error_log('[storage_index_load] Primary index unreadable/corrupt and no valid backup found.');
        }
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }

    return $data !== null ? $data : ['version' => 1, 'objects' => []];
}

function storage_index_save(array $idx, bool $allowShrink = false): bool
{
    if (!isset($idx['version'])) {
        $idx['version'] = 1;
    }
    if (!isset($idx['objects']) || !is_array($idx['objects'])) {
        $idx['objects'] = [];
    }
    $idx['updated_at'] = gmdate('c');

    $path = storage_index_path();
    $bakPath = storage_index_backup_path();
    $lockFp = @fopen(storage_index_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    $existing = storage_index_read_file_raw($path);
    if ($existing === null) {
        $existing = storage_index_read_file_raw($bakPath);
    }
    $existingCount = is_array($existing) ? count($existing['objects']) : 0;
    $newCount = count($idx['objects']);

    if (!$allowShrink && $existingCount >= 20 && $newCount < (int) ($existingCount * 0.5)) {
        error_log("[storage_index_save] BLOCKED catastrophic shrink from {$existingCount} to {$newCount} objects.");
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
        return false;
    }

    $ok = storage_atomic_write_json($path, $idx);
    if ($ok && $newCount > 0) {
        storage_atomic_write_json($bakPath, $idx);
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }

    return $ok;
}

function storage_index_update(callable $mutator, bool $allowShrink = false): bool
{
    $path = storage_index_path();
    $bakPath = storage_index_backup_path();
    $lockFp = @fopen(storage_index_lock_path(), 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    $idx = storage_index_read_file_raw($path);
    if ($idx === null) {
        $idx = storage_index_read_file_raw($bakPath);
    }
    if ($idx === null) {
        $idx = ['version' => 1, 'objects' => []];
    }

    $existingCount = count($idx['objects']);
    $next = $mutator($idx);
    if (!is_array($next)) {
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
        return false;
    }

    if (!isset($next['version'])) {
        $next['version'] = 1;
    }
    if (!isset($next['objects']) || !is_array($next['objects'])) {
        $next['objects'] = [];
    }
    $newCount = count($next['objects']);
    if (!$allowShrink && $existingCount >= 20 && $newCount < (int) ($existingCount * 0.5)) {
        error_log("[storage_index_update] BLOCKED catastrophic shrink from {$existingCount} to {$newCount} objects.");
        if ($lockFp) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }
        return false;
    }

    $next['updated_at'] = gmdate('c');
    $ok = storage_atomic_write_json($path, $next);
    if ($ok && $newCount > 0) {
        storage_atomic_write_json($bakPath, $next);
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }

    return $ok;
}

function storage_queue_load(): array
{
    $path = storage_queue_path();
    if (!is_readable($path)) {
        return [];
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return [];
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function storage_queue_save(array $queue): bool
{
    return storage_atomic_write_json(storage_queue_path(), array_values($queue));
}

function storage_queue_push(string $key, string $op = 'put'): void
{
    $key = storage_normalize_key($key);
    if ($key === '') {
        return;
    }
    $queue = storage_queue_load();
    $filtered = [];
    foreach ($queue as $item) {
        if (!is_array($item)) {
            continue;
        }
        if (($item['key'] ?? '') === $key) {
            continue;
        }
        $filtered[] = $item;
    }
    $filtered[] = [
        'key' => $key,
        'op' => $op,
        'queued_at' => time(),
        'attempts' => 0,
    ];
    storage_queue_save($filtered);
}

function storage_tg_put(string $key, string $bin, string $mime = 'application/octet-stream', &$debug = null): ?array
{
    $cfg = storage_config();
    if (!is_array($cfg) || !function_exists('curl_init')) {
        $debug = ['error' => 'missing_config_or_curl'];
        return null;
    }
    $tg = $cfg['telegram'] ?? [];
    $token = trim((string) ($tg['bot_token'] ?? ''));
    $chatId = trim((string) ($tg['chat_id'] ?? ''));
    $apiBase = rtrim((string) ($tg['api_base'] ?? 'https://api.telegram.org'), '/');
    $maxBytes = (int) ($tg['max_file_bytes'] ?? 20971520);
    $timeout = (int) ($tg['timeout'] ?? 30);

    if (strlen($bin) > $maxBytes) {
        $debug = ['error' => 'file_too_large_for_bot_getfile', 'size' => strlen($bin), 'max' => $maxBytes];
        return null;
    }

    if (strtolower($apiBase) === 'gas' && storage_gdrive_enabled()) {
        $gdRes = storage_gdrive_call('tg_put', [
            'bot_token' => $token,
            'chat_id' => $chatId,
            'key' => $key,
            'mime' => $mime,
            'content_b64' => base64_encode($bin),
        ], $debug);
        if (is_array($gdRes) && !empty($gdRes['ok']) && !empty($gdRes['file_id'])) {
            return [
                'file_id' => (string) $gdRes['file_id'],
                'message_id' => (int) ($gdRes['message_id'] ?? 0),
                'size' => (int) ($gdRes['size'] ?? strlen($bin)),
                'mime' => (string) ($gdRes['mime'] ?? $mime),
            ];
        }
        return null;
    }

    $filename = basename($key);
    if ($filename === '' || $filename === '.' || $filename === '..') {
        $filename = 'object.bin';
    }

    $tmpFile = null;
    if (class_exists('CURLStringFile')) {
        $docField = new CURLStringFile($bin, $filename, $mime);
    } else {
        $tmpFile = tempnam(sys_get_temp_dir(), 'ukmi_tg_');
        if ($tmpFile === false || @file_put_contents($tmpFile, $bin) === false) {
            $debug = ['error' => 'temp_file_failed'];
            return null;
        }
        $docField = new CURLFile($tmpFile, $mime, $filename);
    }

    $url = $apiBase . '/bot' . $token . '/sendDocument';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => [
            'chat_id' => $chatId,
            'caption' => $key,
            'disable_content_type_detection' => 'true',
            'document' => $docField,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 20,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }

    if ($tmpFile !== null) {
        @unlink($tmpFile);
    }

    if (!is_string($resp) || $resp === '') {
        if ($code === 0 && storage_gdrive_enabled()) {
            $gdRes = storage_gdrive_call('tg_put', [
                'bot_token' => $token,
                'chat_id' => $chatId,
                'key' => $key,
                'mime' => $mime,
                'content_b64' => base64_encode($bin),
            ], $debug);
            if (is_array($gdRes) && !empty($gdRes['ok']) && !empty($gdRes['file_id'])) {
                return [
                    'file_id' => (string) $gdRes['file_id'],
                    'message_id' => (int) ($gdRes['message_id'] ?? 0),
                    'size' => (int) ($gdRes['size'] ?? strlen($bin)),
                    'mime' => (string) ($gdRes['mime'] ?? $mime),
                ];
            }
            return null;
        }
        $debug = ['error' => 'telegram_curl_failed', 'code' => $code, 'curl_error' => $err];
        return null;
    }

    $json = json_decode($resp, true);
    $res = is_array($json) ? ($json['result'] ?? null) : null;
    $media = is_array($res)
        ? ($res['document'] ?? $res['sticker'] ?? $res['animation'] ?? $res['video'] ?? $res['audio'] ?? $res['voice'] ?? null)
        : null;
    if (!is_array($json) || empty($json['ok']) || !is_array($media) || empty($media['file_id'])) {
        $retryAfter = (int) ($json['parameters']['retry_after'] ?? 0);
        $debug = [
            'error' => 'telegram_api_error',
            'code' => $code,
            'retry_after' => $retryAfter,
            'response' => $json ?? $resp,
        ];
        return null;
    }

    return [
        'file_id' => (string) $media['file_id'],
        'message_id' => (int) ($res['message_id'] ?? 0),
        'size' => (int) ($media['file_size'] ?? strlen($bin)),
        'mime' => (string) ($media['mime_type'] ?? $mime),
    ];
}

function storage_tg_get(string $fileId, &$debug = null): ?string
{
    $cfg = storage_config();
    if (!is_array($cfg) || !function_exists('curl_init') || $fileId === '') {
        return null;
    }
    $tg = $cfg['telegram'] ?? [];
    $token = trim((string) ($tg['bot_token'] ?? ''));
    $apiBase = rtrim((string) ($tg['api_base'] ?? 'https://api.telegram.org'), '/');
    $timeout = (int) ($tg['timeout'] ?? 20);

    if (strtolower($apiBase) === 'gas' && storage_gdrive_enabled()) {
        $gdRes = storage_gdrive_call('tg_get', [
            'bot_token' => $token,
            'file_id' => $fileId,
        ], $debug);
        if (is_array($gdRes) && isset($gdRes['content_b64'])) {
            $decoded = base64_decode((string) $gdRes['content_b64'], true);
            if (is_string($decoded)) {
                return $decoded;
            }
        }
        return null;
    }

    $ch = curl_init($apiBase . '/bot' . $token . '/getFile?file_id=' . rawurlencode($fileId));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 20,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }

    $json = is_string($resp) ? json_decode($resp, true) : null;
    $filePath = $json['result']['file_path'] ?? '';
    if (!is_array($json) || empty($json['ok']) || $filePath === '') {
        if ($code === 0 && storage_gdrive_enabled()) {
            $gdRes = storage_gdrive_call('tg_get', [
                'bot_token' => $token,
                'file_id' => $fileId,
            ], $debug);
            if (is_array($gdRes) && isset($gdRes['content_b64'])) {
                $decoded = base64_decode((string) $gdRes['content_b64'], true);
                if (is_string($decoded)) {
                    return $decoded;
                }
            }
            return null;
        }
        $debug = ['error' => 'telegram_getfile_failed', 'code' => $code, 'curl_error' => $err];
        return null;
    }

    $dlUrl = $apiBase . '/file/bot' . $token . '/' . ltrim((string) $filePath, '/');
    $ch2 = curl_init($dlUrl);
    curl_setopt_array($ch2, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 20,
    ]);
    $bin = curl_exec($ch2);
    $code2 = (int) curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    $err2 = curl_error($ch2);
    if (PHP_VERSION_ID < 80000) { curl_close($ch2); }

    if (!is_string($bin) || $code2 < 200 || $code2 >= 300) {
        $debug = ['error' => 'telegram_download_failed', 'code' => $code2, 'curl_error' => $err2];
        return null;
    }
    return $bin;
}

function storage_tg_delete(int $messageId): bool
{
    if ($messageId <= 0) {
        return false;
    }
    $cfg = storage_config();
    if (!is_array($cfg) || !function_exists('curl_init')) {
        return false;
    }
    $tg = $cfg['telegram'] ?? [];
    $token = trim((string) ($tg['bot_token'] ?? ''));
    $chatId = trim((string) ($tg['chat_id'] ?? ''));
    $apiBase = rtrim((string) ($tg['api_base'] ?? 'https://api.telegram.org'), '/');

    if (strtolower($apiBase) === 'gas' && storage_gdrive_enabled()) {
        $gdRes = storage_gdrive_call('tg_delete', [
            'bot_token' => $token,
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
        return is_array($gdRes) && !empty($gdRes['ok']);
    }

    $ch = curl_init($apiBase . '/bot' . $token . '/deleteMessage');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $resp = curl_exec($ch);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    $json = is_string($resp) ? json_decode($resp, true) : null;
    return is_array($json) && !empty($json['ok']);
}

function storage_worker_kv_push(string $normKey, string $bin, string $mime, &$debug = null): bool
{
    if (!function_exists('curl_init')) {
        $debug = ['error' => 'no_curl'];
        return false;
    }
    $cfg = storage_config();
    $wk = is_array($cfg['worker_kv'] ?? null) ? $cfg['worker_kv'] : [];
    if (array_key_exists('enabled', $wk) && empty($wk['enabled'])) {
        $debug = ['error' => 'worker_kv_disabled'];
        return false;
    }
    $url = trim((string) ($wk['url'] ?? 'https://laporan-mai.krasyid822.workers.dev/kv-put'));
    $secret = trim((string) ($wk['secret'] ?? ($cfg['gdrive']['gas_secret'] ?? '')));
    if ($url === '' || $secret === '') {
        $debug = ['error' => 'worker_kv_missing_config'];
        return false;
    }
    $payload = json_encode([
        'key' => $normKey,
        'mime' => $mime !== '' ? $mime : 'application/octet-stream',
        'content_b64' => base64_encode($bin),
    ], JSON_UNESCAPED_SLASHES);
    if ($payload === false) {
        $debug = ['error' => 'worker_kv_json_encode_failed'];
        return false;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'X-Cache-Secret: ' . $secret,
        ],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }
    if ($resp === false || $code < 200 || $code >= 300) {
        $debug = ['error' => 'worker_kv_http_error', 'code' => $code, 'curl_error' => $err, 'body' => is_string($resp) ? substr($resp, 0, 300) : ''];
        return false;
    }
    $json = json_decode($resp, true);
    if (!is_array($json) || empty($json['ok'])) {
        $debug = ['error' => 'worker_kv_api_error', 'code' => $code, 'response' => $json ?? substr($resp, 0, 300)];
        return false;
    }
    return true;
}

function storage_gdrive_enabled(): bool
{
    $cfg = storage_config();
    if (!is_array($cfg)) {
        return false;
    }
    $gd = $cfg['gdrive'] ?? [];
    return !empty($gd['enabled'])
        && trim((string) ($gd['gas_url'] ?? '')) !== ''
        && trim((string) ($gd['gas_secret'] ?? '')) !== '';
}

function storage_gdrive_call(string $action, array $payload, &$debug = null): ?array
{
    if (!storage_gdrive_enabled() || !function_exists('curl_init')) {
        $debug = ['error' => 'gdrive_disabled_or_no_curl'];
        return null;
    }
    $cfg = storage_config();
    $gd = $cfg['gdrive'];
    $url = trim((string) $gd['gas_url']);
    $secret = trim((string) $gd['gas_secret']);
    $timeout = (int) ($gd['timeout'] ?? 45);

    $body = json_encode(array_merge($payload, [
        'action' => $action,
        'secret' => $secret,
    ]), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    if ($body === false) {
        $debug = ['error' => 'gdrive_json_encode_failed'];
        return null;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 15,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $redir = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    $err = curl_error($ch);
    if (PHP_VERSION_ID < 80000) { curl_close($ch); }

    // Tangani redirect 301/302/303 GAS secara manual (aman di hosting dengan open_basedir)
    $hops = 0;
    while ($code >= 300 && $code < 400 && $redir !== '' && $hops < 5) {
        $hops++;
        $chR = curl_init($redir);
        curl_setopt_array($chR, [
            CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);
        $resp = curl_exec($chR);
        $code = (int) curl_getinfo($chR, CURLINFO_HTTP_CODE);
        $redir = (string) curl_getinfo($chR, CURLINFO_REDIRECT_URL);
        $err = curl_error($chR);
        if (PHP_VERSION_ID < 80000) { curl_close($chR); }
    }

    if (!is_string($resp) || $resp === '') {
        $debug = ['error' => 'gdrive_curl_failed', 'code' => $code, 'curl_error' => $err];
        return null;
    }

    $json = json_decode($resp, true);
    if (!is_array($json) || empty($json['ok'])) {
        $debug = ['error' => 'gdrive_api_error', 'code' => $code, 'response' => $json ?? substr($resp, 0, 300)];
        return null;
    }
    return $json;
}

function storage_put(string $key, string $bin, string $mime = 'application/octet-stream', &$debug = null, bool $deferMirror = false): bool
{
    $normKey = storage_normalize_key($key);
    if ($normKey === '') {
        $debug = ['error' => 'empty_key'];
        return false;
    }

    $tgRes = storage_tg_put($normKey, $bin, $mime, $debug);
    if ($tgRes === null) {
        if (storage_gdrive_enabled()) {
            $gdDebug = null;
            $gdRes = storage_gdrive_call('put_batch', [
                'items' => [
                    [
                        'key' => $normKey,
                        'mime' => $mime,
                        'content_b64' => base64_encode($bin),
                    ],
                ],
            ], $gdDebug);
            if (is_array($gdRes) && !empty($gdRes['results'][0]['ok'])) {
                $gdFileId = (string) ($gdRes['results'][0]['file_id'] ?? '');
                storage_index_update(function (array $idx) use ($normKey, $bin, $mime, $gdFileId): array {
                    $idx['objects'][$normKey] = [
                        'tg_file_id' => '',
                        'tg_message_id' => 0,
                        'size' => strlen($bin),
                        'mime' => $mime,
                        'sha256' => hash('sha256', $bin),
                        'updated_at' => gmdate('c'),
                        'gdrive_id' => $gdFileId,
                        'gdrive_synced' => true,
                        'critical' => storage_is_critical_key($normKey),
                    ];
                    return $idx;
                });
                $indexJson = @file_get_contents(storage_index_path());
                if (is_string($indexJson) && $indexJson !== '') {
                    storage_gdrive_call('put', [
                        'key' => '_meta/storage_index.json',
                        'mime' => 'application/json',
                        'content_b64' => base64_encode($indexJson),
                    ]);
                }
                return true;
            }
            $debug = ['telegram' => $debug, 'gdrive' => $gdDebug];
        }
        $GLOBALS['UKMI_LAST_STORAGE_ERROR'] = ['op' => 'put', 'key' => $normKey, 'detail' => $debug];
        return false;
    }

    $oldMsgId = 0;
    $isCritical = storage_is_critical_key($normKey);
    storage_index_update(function (array $idx) use ($normKey, $tgRes, $bin, $mime, $isCritical, &$oldMsgId): array {
        $oldMsgId = (int) ($idx['objects'][$normKey]['tg_message_id'] ?? 0);
        $oldGdriveId = (string) ($idx['objects'][$normKey]['gdrive_id'] ?? '');
        $idx['objects'][$normKey] = [
            'tg_file_id' => $tgRes['file_id'],
            'tg_message_id' => $tgRes['message_id'],
            'size' => strlen($bin),
            'mime' => $mime,
            'sha256' => hash('sha256', $bin),
            'updated_at' => gmdate('c'),
            'gdrive_id' => $oldGdriveId,
            'gdrive_synced' => false,
            'critical' => $isCritical,
        ];
        return $idx;
    });

    if ($oldMsgId > 0 && $oldMsgId !== $tgRes['message_id']) {
        storage_tg_delete($oldMsgId);
    }

    // Push langsung og_meta/ dan dokumentasi/ ke Cloudflare KV (tanpa lewat GAS)
    if (strpos($normKey, '/og_meta/') !== false || strpos($normKey, '/dokumentasi/') !== false) {
        $kvDbg = null;
        storage_worker_kv_push($normKey, $bin, $mime, $kvDbg);
    }

    if ($isCritical && !$deferMirror && storage_gdrive_enabled()) {
        $indexJson = @file_get_contents(storage_index_path());
        $items = [
            [
                'key' => $normKey,
                'mime' => $mime,
                'content_b64' => base64_encode($bin),
            ],
        ];
        if (is_string($indexJson) && $indexJson !== '') {
            $items[] = [
                'key' => '_meta/storage_index.json',
                'mime' => 'application/json',
                'content_b64' => base64_encode($indexJson),
            ];
        }
        $gdDebug = null;
        $gdRes = storage_gdrive_call('put_batch', ['items' => $items], $gdDebug);
        if (is_array($gdRes) && !empty($gdRes['results'][0]['ok'])) {
            $gdFileId = (string) ($gdRes['results'][0]['file_id'] ?? '');
            storage_index_update(function (array $idx) use ($normKey, $gdFileId): array {
                if (isset($idx['objects'][$normKey])) {
                    $idx['objects'][$normKey]['gdrive_id'] = $gdFileId;
                    $idx['objects'][$normKey]['gdrive_synced'] = true;
                }
                return $idx;
            });
        } else {
            storage_queue_push($normKey, 'put');
        }
    } elseif (storage_gdrive_enabled()) {
        storage_queue_push($normKey, 'put');
    }

    storage_mirror_maybe_schedule_auto_sync();

    return true;
}

function storage_get(string $key, &$debug = null): ?array
{
    $normKey = storage_normalize_key($key);
    $idx = storage_index_load();
    $meta = $idx['objects'][$normKey] ?? null;
    $inIndex = is_array($meta);

    if ($inIndex) {
        storage_mirror_maybe_schedule_auto_sync();

        $tgDebug = null;
        $fileId = (string) ($meta['tg_file_id'] ?? '');
        if ($fileId !== '') {
            $bin = storage_tg_get($fileId, $tgDebug);
            if (is_string($bin)) {
                return [
                    'body' => $bin,
                    'mime' => (string) ($meta['mime'] ?? 'application/octet-stream'),
                    'size' => strlen($bin),
                    'source' => 'telegram',
                ];
            }
        }
    } else {
        $tgDebug = ['error' => 'not_found_in_index'];
    }

    // Failover ke Google Drive jika tidak ada di indeks atau Telegram gagal/terblokir
    $gdDebug = null;
    $gdriveId = $inIndex ? (string) ($meta['gdrive_id'] ?? '') : '';
    if ($gdriveId === '') {
        $mirrorIdx = storage_mirror_index_load();
        $gdriveId = (string) ($mirrorIdx['objects'][$normKey]['gdrive_id'] ?? '');
    }
    if (storage_gdrive_enabled()) {
        $payload = $gdriveId !== '' ? ['file_id' => $gdriveId] : ['key' => $normKey];
        $gdRes = storage_gdrive_call('get', $payload, $gdDebug);
        if (is_array($gdRes) && isset($gdRes['content_b64'])) {
            $decoded = base64_decode((string) $gdRes['content_b64'], true);
            if (is_string($decoded)) {
                $mime = (string) ($gdRes['mime'] ?? ($inIndex ? ($meta['mime'] ?? 'application/octet-stream') : 'application/octet-stream'));
                if (!$inIndex) {
                    $recoveredGdId = (string) ($gdRes['file_id'] ?? $gdriveId);
                    storage_index_update(function (array $curIdx) use ($normKey, $decoded, $mime, $recoveredGdId): array {
                        $existing = $curIdx['objects'][$normKey] ?? [];
                        $curIdx['objects'][$normKey] = array_merge(is_array($existing) ? $existing : [], [
                            'mime' => $mime,
                            'size' => strlen($decoded),
                            'sha256' => hash('sha256', $decoded),
                            'gdrive_id' => $recoveredGdId,
                            'gdrive_synced' => true,
                            'updated_at' => gmdate('c'),
                        ]);
                        return $curIdx;
                    });
                }
                return [
                    'body' => $decoded,
                    'mime' => $mime,
                    'size' => strlen($decoded),
                    'source' => 'gdrive',
                ];
            }
        }
    }

    $debug = ['telegram' => $tgDebug, 'gdrive' => $gdDebug];
    $GLOBALS['UKMI_LAST_STORAGE_ERROR'] = ['op' => 'get', 'key' => $normKey, 'detail' => $debug];
    return null;
}

function storage_head(string $key): ?array
{
    $normKey = storage_normalize_key($key);
    $idx = storage_index_load();
    $meta = $idx['objects'][$normKey] ?? null;
    return is_array($meta) ? $meta : null;
}

function storage_delete(string $key, &$debug = null): bool
{
    $normKey = storage_normalize_key($key);
    $msgId = 0;
    $found = false;
    storage_index_update(function (array $idx) use ($normKey, &$msgId, &$found): array {
        if (!isset($idx['objects'][$normKey])) {
            return $idx;
        }
        $found = true;
        $msgId = (int) ($idx['objects'][$normKey]['tg_message_id'] ?? 0);
        unset($idx['objects'][$normKey]);
        return $idx;
    });
    if (!$found) {
        return true;
    }

    if ($msgId > 0) {
        storage_tg_delete($msgId);
    }
    if (storage_gdrive_enabled()) {
        storage_queue_push($normKey, 'delete');
    }
    return true;
}

function storage_list(string $prefix = ''): array
{
    $normPrefix = storage_normalize_key($prefix);
    $idx = storage_index_load();
    $out = [];
    foreach ($idx['objects'] as $k => $meta) {
        if ($normPrefix !== '' && strpos((string) $k, $normPrefix) !== 0) {
            continue;
        }
        $out[] = [
            'key' => (string) $k,
            'size' => (int) ($meta['size'] ?? 0),
            'last_modified' => (string) ($meta['updated_at'] ?? ''),
        ];
    }
    return $out;
}

function storage_mirror_process_queue(?int $maxItems = null, ?int $maxBytes = null): array
{
    $cfg = storage_config();
    $maxItems = $maxItems ?? (int) ($cfg['gdrive']['mirror_batch_size'] ?? 2);
    $maxBytes = $maxBytes ?? (int) ($cfg['gdrive']['mirror_batch_max_bytes'] ?? 1048576);

    $queue = storage_queue_load();
    if (empty($queue)) {
        return ['ok' => true, 'processed' => 0, 'synced' => 0, 'failed' => 0, 'remaining' => 0];
    }
    if (!storage_gdrive_enabled()) {
        return ['ok' => false, 'error' => 'gdrive_disabled', 'processed' => 0, 'synced' => 0, 'failed' => 0, 'remaining' => count($queue)];
    }

    $idx = storage_index_load(); // read-only terhadap storage_index.json utama
    $batchPut = [];
    $batchKeys = [];
    $batchMeta = [];
    $deleteKeys = [];
    $remaining = [];
    $totalBytes = 0;
    $processed = 0;

    foreach ($queue as $item) {
        if (!is_array($item) || empty($item['key'])) {
            continue;
        }
        if ($processed >= $maxItems || $totalBytes >= $maxBytes) {
            $remaining[] = $item;
            continue;
        }
        $k = storage_normalize_key((string) $item['key']);
        $op = (string) ($item['op'] ?? 'put');

        if ($op === 'delete') {
            $deleteKeys[] = $k;
            $processed++;
            continue;
        }

        $meta = $idx['objects'][$k] ?? null;
        if (!is_array($meta) || empty($meta['tg_file_id'])) {
            $processed++;
            continue;
        }

        $bin = storage_tg_get((string) $meta['tg_file_id']);
        if (!is_string($bin)) {
            $item['attempts'] = (int) ($item['attempts'] ?? 0) + 1;
            $remaining[] = $item;
            $processed++;
            continue;
        }

        $batchPut[] = [
            'key' => $k,
            'mime' => (string) ($meta['mime'] ?? 'application/octet-stream'),
            'content_b64' => base64_encode($bin),
        ];
        $batchKeys[] = $k;
        $batchMeta[$k] = [
            'sha256' => (string) ($meta['sha256'] ?? hash('sha256', $bin)),
            'size' => strlen($bin),
            'mime' => (string) ($meta['mime'] ?? 'application/octet-stream'),
        ];
        $totalBytes += strlen($bin);
        $processed++;
    }

    $synced = 0;
    $failed = 0;
    $gdDebug = null;

    if (!empty($batchPut)) {
        $mirrorIndexJson = @file_get_contents(storage_mirror_index_path());
        if (is_string($mirrorIndexJson) && $mirrorIndexJson !== '') {
            $batchPut[] = [
                'key' => '_meta/storage_mirror_index.json',
                'mime' => 'application/json',
                'content_b64' => base64_encode($mirrorIndexJson),
            ];
        }
        $res = storage_gdrive_call('put_batch', ['items' => $batchPut], $gdDebug);
        if (is_array($res) && isset($res['results']) && is_array($res['results'])) {
            $syncedUpdates = [];
            foreach ($batchKeys as $i => $bk) {
                $r = $res['results'][$i] ?? null;
                if (is_array($r) && !empty($r['ok'])) {
                    $syncedUpdates[$bk] = [
                        'gdrive_id' => (string) ($r['file_id'] ?? ''),
                        'gdrive_synced' => true,
                        'sha256' => $batchMeta[$bk]['sha256'] ?? '',
                        'size' => $batchMeta[$bk]['size'] ?? 0,
                        'mime' => $batchMeta[$bk]['mime'] ?? 'application/octet-stream',
                        'updated_at' => gmdate('c'),
                    ];
                    $synced++;
                } else {
                    $remaining[] = ['key' => $bk, 'op' => 'put', 'queued_at' => time(), 'attempts' => 1];
                    $failed++;
                }
            }
            if (!empty($syncedUpdates)) {
                // Tulis eksklusif ke storage_mirror_index.json (terisolasi dari storage_index.json utama)
                storage_mirror_index_update(function (array $mirrorIdx) use ($syncedUpdates): array {
                    foreach ($syncedUpdates as $bk => $entry) {
                        $mirrorIdx['objects'][$bk] = $entry;
                    }
                    return $mirrorIdx;
                });
            }
        } else {
            foreach ($batchKeys as $bk) {
                $remaining[] = ['key' => $bk, 'op' => 'put', 'queued_at' => time(), 'attempts' => 1];
                $failed++;
            }
        }
    }

    $deletedFromMirror = [];
    foreach ($deleteKeys as $dk) {
        $res = storage_gdrive_call('delete', ['key' => $dk]);
        if (is_array($res)) {
            $deletedFromMirror[] = $dk;
            $synced++;
        } else {
            $remaining[] = ['key' => $dk, 'op' => 'delete', 'queued_at' => time(), 'attempts' => 1];
            $failed++;
        }
    }
    if (!empty($deletedFromMirror)) {
        storage_mirror_index_update(function (array $mirrorIdx) use ($deletedFromMirror): array {
            foreach ($deletedFromMirror as $dk) {
                unset($mirrorIdx['objects'][$dk]);
            }
            return $mirrorIdx;
        });
    }

    storage_queue_save($remaining);

    $out = [
        'ok' => true,
        'processed' => $processed,
        'synced' => $synced,
        'failed' => $failed,
        'remaining' => count($remaining),
    ];
    if ($failed > 0 && $gdDebug !== null) {
        $out['last_error'] = $gdDebug;
    }
    return $out;
}

function storage_mirror_state_path(): string
{
    $cfg = storage_config();
    $p = is_array($cfg) ? (string) ($cfg['gdrive']['auto_sync_state_path'] ?? '') : '';
    return $p !== '' ? $p : (__DIR__ . '/.storage_mirror_last_sync');
}

function storage_mirror_maybe_schedule_auto_sync(): void
{
    static $scheduled = false;
    if ($scheduled || PHP_SAPI === 'cli') {
        return;
    }
    if (storage_driver_mode() !== 'telegram' || !storage_gdrive_enabled()) {
        return;
    }
    $cfg = storage_config();
    $gd = $cfg['gdrive'] ?? [];
    if (array_key_exists('auto_sync_enabled', $gd) && empty($gd['auto_sync_enabled'])) {
        return;
    }

    $queuePath = storage_queue_path();
    if (!is_file($queuePath) || (int) @filesize($queuePath) <= 2) {
        return;
    }

    $interval = max(30, (int) ($gd['auto_sync_interval_sec'] ?? 300));
    $statePath = storage_mirror_state_path();
    $lastRun = is_file($statePath) ? (int) @file_get_contents($statePath) : 0;
    if ((time() - $lastRun) < $interval) {
        return;
    }

    $scheduled = true;
    @file_put_contents($statePath, (string) time(), LOCK_EX);

    $maxItems = max(1, (int) ($gd['auto_sync_max_items'] ?? 2));
    $maxBytes = max(65536, (int) ($gd['auto_sync_max_bytes'] ?? 2097152));

    register_shutdown_function(static function () use ($maxItems, $maxBytes): void {
        @ignore_user_abort(true);
        if (function_exists('fastcgi_finish_request')) {
            @fastcgi_finish_request();
        }
        storage_mirror_process_queue($maxItems, $maxBytes);
    });
}
