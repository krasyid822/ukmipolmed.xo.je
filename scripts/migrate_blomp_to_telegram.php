<?php
/**
 * scripts/migrate_blomp_to_telegram.php — Migrasi file dari .local-s3/ ke Telegram + antrean GDrive.
 *
 * Penggunaan CLI:
 *   php scripts/migrate_blomp_to_telegram.php [--dry-run] [--limit=N]
 */

if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Skrip ini hanya dapat dijalankan melalui CLI (403)',
    ]);
}

require_once dirname(__DIR__) . '/s3_helper.php';
require_once dirname(__DIR__) . '/storage_driver.php';

$args = $argv ?? [];
$dryRun = in_array('--dry-run', $args, true);
$limit = 0;
foreach ($args as $arg) {
    if (strpos($arg, '--limit=') === 0) {
        $limit = max(0, (int) substr($arg, 8));
    }
}

if (storage_driver_mode() !== 'telegram') {
    fwrite(STDERR, "[FAIL] storage_config.php belum aktif dengan driver 'telegram'.\n");
    exit(1);
}

$bucketDir = s3_local_bucket_dir();
if (!is_dir($bucketDir)) {
    fwrite(STDERR, "[FAIL] Direktori lokal .local-s3 tidak ditemukan: {$bucketDir}\n");
    exit(1);
}

$iter = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($bucketDir, FilesystemIterator::SKIP_DOTS)
);
$rootLen = strlen(rtrim($bucketDir, '/\\')) + 1;
$idx = storage_index_load();

$files = [];
foreach ($iter as $file) {
    if ($file->isFile()) {
        $files[] = $file->getPathname();
    }
}
sort($files);

$total = count($files);
$skipped = 0;
$migrated = 0;
$failed = 0;
$done = 0;

foreach ($files as $path) {
    $done++;
    $relKey = str_replace('\\', '/', substr($path, $rootLen));

    if (strpos($relKey, 'ukmipolmed/') !== 0 || (int) @filesize($path) <= 0 || isset($idx['objects'][$relKey])) {
        $skipped++;
        continue;
    }

    if ($limit > 0 && ($migrated + $failed) >= $limit) {
        break;
    }

    if ($dryRun) {
        echo "[{$done}/{$total}] [DRY-RUN] Akan migrasi: {$relKey} (" . filesize($path) . " bytes)\n";
        continue;
    }

    $bin = @file_get_contents($path);
    if (!is_string($bin)) {
        $failed++;
        fwrite(STDERR, "[{$done}/{$total}] [FAIL] Gagal baca: {$relKey}\n");
        continue;
    }

    $mime = 'application/octet-stream';
    if (function_exists('mime_content_type')) {
        $detected = @mime_content_type($path);
        if (is_string($detected) && $detected !== '') {
            $mime = $detected;
        }
    }

    $ok = false;
    $debug = null;
    for ($attempt = 1; $attempt <= 3; $attempt++) {
        // deferMirror = true agar migrasi fokus ke Telegram; GDrive disinkronkan via mirror_sync.php --all
        if (storage_put($relKey, $bin, $mime, $debug, true)) {
            $ok = true;
            break;
        }
        $retryAfter = (int) ($debug['retry_after'] ?? 0);
        if ($retryAfter > 0) {
            sleep($retryAfter + 1);
        } elseif ($attempt < 3) {
            sleep(2);
        }
    }

    if ($ok) {
        $migrated++;
        echo "[{$done}/{$total}] [OK] {$relKey}\n";
    } else {
        $failed++;
        fwrite(STDERR, "[{$done}/{$total}] [FAIL] {$relKey}: " . json_encode($debug) . "\n");
    }

    usleep(150000);
}

echo json_encode([
    'dry_run' => $dryRun,
    'total' => $total,
    'skipped' => $skipped,
    'migrated' => $migrated,
    'failed' => $failed,
], JSON_PRETTY_PRINT) . "\n";
