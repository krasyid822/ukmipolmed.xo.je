<?php
/**
 * scripts/mirror_sync.php — Sinkronisasi batch antrean mirror ke Google Drive.
 *
 * Penggunaan CLI:
 *   php scripts/mirror_sync.php [--all]
 */

if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Skrip ini hanya dapat dijalankan melalui CLI (403)',
    ]);
}

require_once dirname(__DIR__) . '/storage_driver.php';

if (storage_driver_mode() !== 'telegram') {
    echo json_encode(['ok' => false, 'error' => 'driver_not_telegram'], JSON_PRETTY_PRINT) . "\n";
    exit(1);
}

$syncAll = in_array('--all', $argv ?? [], true);
$batch = 0;
$totalSynced = 0;
$totalFailed = 0;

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
exit(!empty($res['ok']) ? 0 : 1);
