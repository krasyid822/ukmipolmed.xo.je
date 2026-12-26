<?php
/**
 * scripts/mirror_sync.php — Sinkronisasi batch antrean mirror ke Google Drive
 * dengan indeks terisolasi (storage_mirror_index.json) dan state pemulihan
 * (storage_mirror_state.json).
 *
 * Penggunaan CLI:
 *   php scripts/mirror_sync.php [--all]
 *   php scripts/mirror_sync.php --check-state
 *   php scripts/mirror_sync.php --recover
 *   php scripts/mirror_sync.php --mark-state=<idle|in_progress|failed> [--error=...]
 */

if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Skrip ini hanya dapat dijalankan melalui CLI (403)',
    ]);
}

require_once dirname(__DIR__) . '/storage_driver.php';

function mirror_state_path(): string
{
    return dirname(__DIR__) . '/storage_mirror_state.json';
}

function mirror_state_load(): array
{
    $path = mirror_state_path();
    $default = [
        'status' => 'idle',
        'run_id' => '',
        'started_at' => '',
        'updated_at' => gmdate('c'),
        'last_error' => '',
        'attempts' => 0,
    ];
    if (!is_readable($path)) {
        return $default;
    }
    $raw = @file_get_contents($path);
    if (!is_string($raw) || $raw === '') {
        return $default;
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        return $default;
    }
    return array_merge($default, $data);
}

function mirror_state_save(array $state): bool
{
    $state['updated_at'] = gmdate('c');
    return storage_atomic_write_json(mirror_state_path(), $state);
}

$args = array_slice($argv ?? [], 1);

if (in_array('--check-state', $args, true)) {
    $state = mirror_state_load();
    $status = (string) ($state['status'] ?? 'idle');
    $needsRecovery = ($status === 'in_progress' || $status === 'failed');
    $state['needs_recovery'] = $needsRecovery;
    echo json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(0);
}

$markState = null;
$errorMsg = '';
foreach ($args as $arg) {
    if (strpos($arg, '--mark-state=') === 0) {
        $markState = substr($arg, strlen('--mark-state='));
    } elseif (strpos($arg, '--error=') === 0) {
        $errorMsg = substr($arg, strlen('--error='));
    }
}

if ($markState !== null) {
    if (!in_array($markState, ['idle', 'in_progress', 'failed'], true)) {
        fwrite(STDERR, "Invalid state: {$markState}\n");
        exit(1);
    }
    $state = mirror_state_load();
    $state['status'] = $markState;
    if ($markState === 'in_progress') {
        $state['run_id'] = (string) (getenv('GITHUB_RUN_ID') ?: ('cli-' . date('YmdHis')));
        $state['started_at'] = gmdate('c');
        $state['last_error'] = '';
        $state['attempts'] = (int) ($state['attempts'] ?? 0) + 1;
    } elseif ($markState === 'failed') {
        $state['last_error'] = $errorMsg !== '' ? $errorMsg : 'sync_or_upload_failed';
    } else {
        $state['last_error'] = '';
        $state['attempts'] = 0;
    }
    $ok = mirror_state_save($state);
    echo json_encode(['ok' => $ok, 'state' => $state], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit($ok ? 0 : 1);
}

if (storage_driver_mode() !== 'telegram') {
    echo json_encode(['ok' => false, 'error' => 'driver_not_telegram'], JSON_PRETTY_PRINT) . "\n";
    exit(1);
}

if (in_array('--recover', $args, true)) {
    // Pulihkan storage_mirror_index.json dari .bak bila korup/kosong
    $mirrorIdx = storage_mirror_index_load();
    $mirrorPath = storage_mirror_index_path();
    if (!is_readable($mirrorPath) || storage_index_read_file_raw($mirrorPath) === null) {
        storage_atomic_write_json($mirrorPath, $mirrorIdx);
    }

    $res = storage_mirror_process_queue();
    $res['recovery'] = true;
    $res['mirror_objects'] = count(storage_mirror_index_load()['objects'] ?? []);
    echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
    exit(!empty($res['ok']) && (int) ($res['failed'] ?? 0) === 0 ? 0 : 1);
}

$syncAll = in_array('--all', $args, true);
$batch = 0;
$totalSynced = 0;
$totalFailed = 0;
$res = ['ok' => false];

do {
    $batch++;
    $res = storage_mirror_process_queue();
    $totalSynced += (int) ($res['synced'] ?? 0);
    $totalFailed += (int) ($res['failed'] ?? 0);

    if ($syncAll) {
        echo "[Batch {$batch}] synced=" . ($res['synced'] ?? 0) . " failed=" . ($res['failed'] ?? 0) . " remaining=" . ($res['remaining'] ?? 0) . "\n";
        if (empty($res['ok']) || (int) ($res['remaining'] ?? 0) <= 0 || (int) ($res['processed'] ?? 0) <= 0) {
            break;
        }
        usleep(500000);
    } else {
        echo json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        break;
    }
} while (true);

if ($syncAll) {
    echo json_encode([
        'ok' => true,
        'batches' => $batch,
        'total_synced' => $totalSynced,
        'total_failed' => $totalFailed,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
}
exit(!empty($res['ok']) && $totalFailed === 0 ? 0 : 1);
