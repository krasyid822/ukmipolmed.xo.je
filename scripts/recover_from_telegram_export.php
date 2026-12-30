#!/usr/bin/env php
<?php
/**
 * recover_from_telegram_export.php
 * Skrip interaktif untuk memulihkan file storage yang hilang dari storage_index.json
 * dengan 2 mode:
 *   [1] Telegram Desktop (Export Chat History JSON + Files)
 *   [2] Telegram Web / HP (Download manual 1 file atau 1 folder)
 *
 * Penggunaan:
 *   php scripts/recover_from_telegram_export.php
 *   php scripts/recover_from_telegram_export.php --dry-run
 *   php scripts/recover_from_telegram_export.php --export-dir=/path/ke/ChatExport_xxx
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Skrip ini hanya dapat dijalankan melalui CLI.\n");
}

$repoDir = dirname(__DIR__);
require_once $repoDir . '/storage_driver.php';

$dryRun = false;
$exportDirArg = '';
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--dry-run') {
        $dryRun = true;
    } elseif (str_starts_with($arg, '--export-dir=')) {
        $exportDirArg = trim(substr($arg, strlen('--export-dir=')));
    }
}

function promptLine(string $label, string $default = ''): string
{
    $suffix = $default !== '' ? " [$default]" : '';
    echo $label . $suffix . ': ';
    $line = fgets(STDIN);
    if ($line === false) {
        return $default;
    }
    $val = trim($line);
    return $val !== '' ? $val : $default;
}

function promptYesNo(string $label, bool $defaultYes = false): bool
{
    $hint = $defaultYes ? '[Y/n]' : '[y/N]';
    echo $label . ' ' . $hint . ': ';
    $line = fgets(STDIN);
    if ($line === false) {
        return $defaultYes;
    }
    $val = strtolower(trim($line));
    if ($val === '') {
        return $defaultYes;
    }
    return in_array($val, ['y', 'yes', 'ya'], true);
}

function expandHomePath(string $path): string
{
    $path = trim($path, " \t\n\r\0\x0B\"'");
    if ($path === '~' || str_starts_with($path, '~/')) {
        $home = rtrim((string) (getenv('HOME') ?: ''), '/');
        if ($home !== '') {
            return $home . substr($path, 1);
        }
    }
    return $path;
}

function flattenTelegramText(mixed $textField): string
{
    if (is_string($textField)) {
        return $textField;
    }
    if (!is_array($textField)) {
        return '';
    }
    $out = '';
    foreach ($textField as $part) {
        if (is_string($part)) {
            $out .= $part;
        } elseif (is_array($part) && isset($part['text']) && is_string($part['text'])) {
            $out .= $part['text'];
        }
    }
    return $out;
}

function suggestStorageKeyFromFilename(string $filename): string
{
    if (preg_match('/^rep-.*\.enc$/i', $filename)) {
        return 'ukmipolmed/terpadu/mai/mentoring/laporan_json/' . $filename;
    }
    if (preg_match('/^rep-.*\.json$/i', $filename)) {
        return 'ukmipolmed/terpadu/mai/mentoring/og_meta/' . $filename;
    }
    if (preg_match('/^rep-.*\.(jpg|jpeg|webp|png|mp4|webm)$/i', $filename)) {
        return 'ukmipolmed/terpadu/mai/mentoring/dokumentasi/' . $filename;
    }
    if (preg_match('/^(master|diff)_.*\.enc$/i', $filename)) {
        return 'ukmipolmed/terpadu/mai/mentoring/master_json/' . $filename;
    }
    if (preg_match('/^reg-.*\.webp$/i', $filename)) {
        return 'ukmipolmed/terpadu/mai/mentoring/profil/pendaftar/' . $filename;
    }
    return '';
}

function detectMimeType(string $filePath): string
{
    if (function_exists('finfo_open')) {
        $finfo = @finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo) {
            $mime = @finfo_file($finfo, $filePath);
            finfo_close($finfo);
            if (is_string($mime) && $mime !== '') {
                return $mime;
            }
        }
    }
    $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
    return match ($ext) {
        'json' => 'application/json',
        'webp' => 'image/webp',
        'jpg', 'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
        'mp4' => 'video/mp4',
        'webm' => 'video/webm',
        default => 'application/octet-stream',
    };
}

echo "=== Pemulihan Storage dari Telegram ===\n";
if ($dryRun) {
    echo "(Mode DRY-RUN aktif: tidak ada data yang diunggah)\n";
}
echo "\n";

// ── Pilih mode ──
if ($exportDirArg !== '') {
    $mode = '1';
} else {
    echo "Pilih sumber file dari Telegram:\n";
    echo "  [1] Telegram Desktop  — Export Chat History JSON (banyak file sekaligus)\n";
    echo "  [2] Telegram Web / HP — Download manual 1 file atau 1 folder\n";
    $mode = promptLine('Pilih mode', '1');
    echo "\n";
}

// ── Ambil storage_index.json produksi (opsional) ──
$prodIndex = [];
$tmpProdIdx = '/tmp/recover_prod_idx_' . getmypid() . '.json';
register_shutdown_function(static function () use ($tmpProdIdx): void {
    if (is_file($tmpProdIdx)) {
        @unlink($tmpProdIdx);
    }
});

$fetchProd = !$dryRun ? promptYesNo('Unduh storage_index.json terbaru dari FTP produksi untuk perbandingan?', true) : false;
if ($fetchProd) {
    echo "Mengunduh dari ftpupload.net:/ukmipolmed.xo.je/htdocs/storage_index.json ...\n";
    $cmd = 'lftp -e ' . escapeshellarg(
        'set ftp:ssl-allow yes; set ftp:ssl-protect-data no; set ftp:passive-mode on; '
        . 'set net:timeout 30; set net:max-retries 2; open ftpupload.net; '
        . 'get /ukmipolmed.xo.je/htdocs/storage_index.json -o ' . $tmpProdIdx . '; bye'
    );
    passthru($cmd, $rc);
    if ($rc === 0 && is_file($tmpProdIdx) && filesize($tmpProdIdx) > 0) {
        $decoded = json_decode((string) file_get_contents($tmpProdIdx), true);
        if (is_array($decoded) && is_array($decoded['objects'] ?? null)) {
            $prodIndex = $decoded['objects'];
            echo 'Berhasil memuat ' . count($prodIndex) . " objek dari indeks produksi.\n\n";
        }
    } else {
        echo "Gagal mengunduh dari FTP, memakai storage_index.json lokal.\n\n";
    }
}
if (empty($prodIndex)) {
    $localIdx = storage_index_load();
    $prodIndex = is_array($localIdx['objects'] ?? null) ? $localIdx['objects'] : [];
    echo 'Memakai indeks lokal (' . count($prodIndex) . " objek).\n\n";
}

$foundByKey = [];
$missingOnDisk = 0;

if ($mode === '2') {
    // ── Mode 2: Telegram Web / HP (Manual) ──
    echo "Panduan Mode Telegram Web / HP (Manual):\n";
    echo "  1. Buka channel Telegram Storage di Telegram Web / HP.\n";
    echo "  2. Download file yang hilang (mis. rep-20261228-76aacf62.enc).\n";
    echo "  3. (Opsional) Salin caption key 'ukmipolmed/...' dari pesan Telegram.\n";
    echo "  4. Tempel path file atau folder hasil download di bawah ini.\n\n";

    $inputPath = expandHomePath(promptLine('Path file atau folder hasil download'));
    if ($inputPath === '' || (!is_file($inputPath) && !is_dir($inputPath))) {
        fwrite(STDERR, "ERROR: File atau folder tidak ditemukan: $inputPath\n");
        exit(1);
    }

    $files = [];
    if (is_file($inputPath)) {
        $files[] = $inputPath;
    } else {
        $entries = scandir($inputPath) ?: [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $full = rtrim($inputPath, "/\\") . '/' . $entry;
            if (is_file($full)) {
                $files[] = $full;
            }
        }
        sort($files);
    }

    if (empty($files)) {
        fwrite(STDERR, "ERROR: Tidak ada file yang ditemukan di: $inputPath\n");
        exit(1);
    }

    echo "\nDitemukan " . count($files) . " file.\n";
    echo "Tekan Enter untuk memakai key yang disarankan, atau tempel key dari caption Telegram.\n\n";

    foreach ($files as $fullPath) {
        $basename = basename($fullPath);
        $suggested = suggestStorageKeyFromFilename($basename);
        $keyInput = promptLine("Key untuk $basename", $suggested);
        if ($keyInput === '') {
            echo "  (dilewati karena key kosong)\n";
            continue;
        }
        $normKey = storage_normalize_key($keyInput);
        if ($normKey === '') {
            echo "  (dilewati karena key tidak valid)\n";
            continue;
        }
        $foundByKey[$normKey] = [
            'key' => $normKey,
            'path' => $fullPath,
            'date' => date('Y-m-d\TH:i:s', (int) @filemtime($fullPath)),
        ];
    }
    echo "\n";
} else {
    // ── Mode 1: Telegram Desktop (Export JSON otomatis) ──
    if ($exportDirArg === '') {
        echo "Panduan Mode Telegram Desktop:\n";
        echo "  1. Buka channel Telegram Storage di Telegram Desktop.\n";
        echo "  2. Klik ikon titik tiga (⋮) -> Export chat history.\n";
        echo "  3. Centang 'Files' / 'Documents', pilih rentang tanggal yang hilang.\n";
        echo "  4. Ubah Format ke 'Machine-readable JSON' (menghasilkan result.json).\n\n";
    }

    $exportDir = $exportDirArg;
    if ($exportDir === '') {
        $home = rtrim((string) (getenv('HOME') ?: ''), '/');
        $candidates = [];
        if ($home !== '') {
            foreach ([
                "$home/Downloads/Telegram Desktop/ChatExport_*",
                "$home/Downloads/ChatExport_*",
                "$home/Unduhan/Telegram Desktop/ChatExport_*",
                "$home/Unduhan/ChatExport_*",
            ] as $pattern) {
                $found = glob($pattern, GLOB_ONLYDIR) ?: [];
                foreach ($found as $dir) {
                    $candidates[$dir] = (int) @filemtime($dir);
                }
            }
        }
        arsort($candidates);
        $list = array_keys($candidates);

        if (!empty($list)) {
            echo "Ditemukan folder export Telegram:\n";
            foreach ($list as $idx => $dir) {
                $num = $idx + 1;
                echo "  [$num] $dir\n";
            }
            $choice = promptLine('Pilih nomor folder atau tempel path folder export', '1');
            if (ctype_digit($choice)) {
                $i = (int) $choice - 1;
                $exportDir = $list[$i] ?? '';
            } else {
                $exportDir = $choice;
            }
        } else {
            $exportDir = promptLine('Tempel path folder export Telegram (berisi result.json)');
        }
    }

    $exportDir = rtrim(expandHomePath($exportDir), "/\\");
    if ($exportDir !== '' && is_file($exportDir) && strtolower(pathinfo($exportDir, PATHINFO_EXTENSION)) === 'json') {
        $resultJsonPath = $exportDir;
        $exportDir = dirname($exportDir);
    } else {
        $resultJsonPath = $exportDir . '/result.json';
    }
    if ($exportDir === '' || !is_file($resultJsonPath)) {
        fwrite(STDERR, "ERROR: result.json tidak ditemukan di: $exportDir\n");
        exit(1);
    }
    echo "Menggunakan: $resultJsonPath\n\n";

    $raw = file_get_contents($resultJsonPath);
    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data) || !is_array($data['messages'] ?? null)) {
        fwrite(STDERR, "ERROR: Format result.json tidak valid (tidak ada field 'messages').\n");
        exit(1);
    }

    foreach ($data['messages'] as $msg) {
        if (!is_array($msg)) {
            continue;
        }
        $relFile = (string) ($msg['file'] ?? '');
        if ($relFile === '' || str_starts_with($relFile, '(File not included')) {
            continue;
        }
        $caption = flattenTelegramText($msg['text'] ?? '');
        if (!preg_match('#(ukmipolmed/[^\s\r\n]+)#', $caption, $m)) {
            continue;
        }
        $normKey = storage_normalize_key(trim($m[1]));
        if ($normKey === '') {
            continue;
        }
        $fullPath = $exportDir . '/' . ltrim($relFile, '/');
        if (!is_file($fullPath)) {
            $missingOnDisk++;
            continue;
        }
        $foundByKey[$normKey] = [
            'key' => $normKey,
            'path' => $fullPath,
            'date' => (string) ($msg['date'] ?? ''),
        ];
    }
}

ksort($foundByKey);
$alreadyInIndex = 0;
$toRecover = [];
foreach ($foundByKey as $key => $info) {
    if (isset($prodIndex[$key])) {
        $alreadyInIndex++;
    } else {
        $toRecover[] = $info;
    }
}

echo "=== Ringkasan Pemindaian ===\n";
echo 'Total key unik ditemukan  : ' . count($foundByKey) . "\n";
echo 'Sudah ada di indeks       : ' . $alreadyInIndex . "\n";
echo 'Hilang (siap dipulihkan)  : ' . count($toRecover) . "\n";
if ($mode !== '2') {
    echo 'Tidak ada di disk (skip)  : ' . $missingOnDisk . "\n";
}
echo "\n";

if (empty($toRecover)) {
    echo "Tidak ada file hilang yang perlu dipulihkan.\n";
    exit(0);
}

echo "Contoh file yang akan dipulihkan:\n";
foreach (array_slice($toRecover, 0, 20) as $row) {
    echo '  - ' . $row['key'] . ($row['date'] !== '' ? ' (' . $row['date'] . ')' : '') . "\n";
}
if (count($toRecover) > 20) {
    echo '  ... dan ' . (count($toRecover) - 20) . " file lainnya.\n";
}
echo "\n";

if ($dryRun) {
    echo "Dry-run selesai. Jalankan tanpa --dry-run untuk memulihkan.\n";
    exit(0);
}

if (!promptYesNo('Lanjutkan pemulihan ' . count($toRecover) . ' file ke storage & storage_index.json?', false)) {
    echo "Dibatalkan.\n";
    exit(0);
}

// ── Unggah ulang lewat storage_put() ──
$total = count($toRecover);
$okCount = 0;
$failCount = 0;

foreach ($toRecover as $idx => $item) {
    $num = $idx + 1;
    $bytes = @file_get_contents($item['path']);
    if (!is_string($bytes) || $bytes === '') {
        echo "[$num/$total] SKIP (file kosong/gagal dibaca): {$item['key']}\n";
        $failCount++;
        continue;
    }
    $mime = detectMimeType($item['path']);
    $debug = null;
    $ok = storage_put($item['key'], $bytes, $mime, $debug);
    if ($ok) {
        echo "[$num/$total] OK   {$item['key']}\n";
        $okCount++;
    } else {
        $errText = is_array($debug) ? json_encode($debug) : (string) $debug;
        echo "[$num/$total] FAIL {$item['key']} -> $errText\n";
        $failCount++;
    }
}

echo "\nSelesai: OK=$okCount, FAIL=$failCount\n";

// ── Opsional merge & push ke produksi ──
if ($okCount > 0 && promptYesNo('Jalankan ./scripts/push_storage_runtime.sh untuk merge & push ke produksi?', true)) {
    $pushScript = $repoDir . '/scripts/push_storage_runtime.sh';
    passthru('bash ' . escapeshellarg($pushScript), $pushRc);
    echo $pushRc === 0 ? "Push ke produksi selesai.\n" : "Push ke produksi gagal (exit code $pushRc).\n";
}
