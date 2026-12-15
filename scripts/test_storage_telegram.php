<?php
/**
 * scripts/test_storage_telegram.php — Gate Test koneksi Telegram Bot API & Google Apps Script Mirror.
 *
 * Penggunaan CLI:
 *   php scripts/test_storage_telegram.php
 */

if (PHP_SAPI !== 'cli') {
    require_once dirname(__DIR__) . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'Skrip ini hanya dapat dijalankan melalui CLI (403)',
    ]);
}

require_once dirname(__DIR__) . '/storage_driver.php';

$cfg = storage_config();
if (!is_array($cfg) || storage_driver_mode() !== 'telegram') {
    fwrite(STDERR, "[FAIL] storage_config.php belum siap atau driver bukan 'telegram'.\n");
    exit(1);
}

echo "[1/3] Menguji Telegram Bot API (sendDocument -> getFile -> deleteMessage)...\n";
$testKey = 'ukmipolmed/_gate_test_' . time() . '.txt';
$testBody = 'gate_test_' . gmdate('c');
$debug = null;
$tgPut = storage_tg_put($testKey, $testBody, 'text/plain', $debug);
if ($tgPut === null) {
    fwrite(STDERR, "[FAIL] Telegram sendDocument gagal: " . json_encode($debug) . "\n");
    exit(1);
}
echo "  -> sendDocument OK (message_id={$tgPut['message_id']})\n";

$tgGet = storage_tg_get($tgPut['file_id'], $debug);
if ($tgGet !== $testBody) {
    fwrite(STDERR, "[FAIL] Telegram getFile tidak cocok: " . json_encode($debug) . "\n");
    exit(1);
}
echo "  -> getFile OK\n";
storage_tg_delete((int) $tgPut['message_id']);
echo "  -> deleteMessage OK\n";

echo "[2/3] Menguji Google Apps Script Web App (ping -> put -> get -> delete)...\n";
if (!storage_gdrive_enabled()) {
    echo "  -> [SKIP] GDrive mirror belum diaktifkan di storage_config.php.\n";
} else {
    $ping = storage_gdrive_call('ping', [], $debug);
    if (!is_array($ping)) {
        fwrite(STDERR, "[FAIL] GDrive ping gagal: " . json_encode($debug) . "\n");
        exit(1);
    }
    echo "  -> ping OK (folder_id={$ping['folder_id']})\n";

    $gdPut = storage_gdrive_call('put', [
        'key' => $testKey,
        'mime' => 'text/plain',
        'content_b64' => base64_encode($testBody),
    ], $debug);
    if (!is_array($gdPut)) {
        fwrite(STDERR, "[FAIL] GDrive put gagal: " . json_encode($debug) . "\n");
        exit(1);
    }
    echo "  -> put OK (file_id={$gdPut['file_id']})\n";

    $gdGet = storage_gdrive_call('get', ['file_id' => $gdPut['file_id']], $debug);
    if (!is_array($gdGet) || base64_decode((string) ($gdGet['content_b64'] ?? ''), true) !== $testBody) {
        fwrite(STDERR, "[FAIL] GDrive get gagal: " . json_encode($debug) . "\n");
        exit(1);
    }
    echo "  -> get OK\n";

    storage_gdrive_call('delete', ['file_id' => $gdPut['file_id']], $debug);
    echo "  -> delete OK\n";
}

echo "[3/3] Memverifikasi storage_index.json...\n";
$idx = storage_index_load();
echo "  -> Total objek di index: " . count($idx['objects'] ?? []) . "\n";
echo "[PASS] Semua gate test berhasil!\n";
