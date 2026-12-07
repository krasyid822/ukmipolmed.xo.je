<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/data-gateway.php';

use Terpadu\DataGateway;

const STKO_DEFAULT_FILE = 'stko-utama.mmd';

/**
 * Validasi nama file .mmd dengan regex ketat untuk mencegah Path/Key Injection.
 */
function stko_validate_filename(string $file): string
{
    $trimmed = trim($file);
    if (!preg_match('/^[a-zA-Z0-9_-]+\.mmd$/', $trimmed)) {
        throw new InvalidArgumentException('Nama file .mmd tidak valid. Hanya huruf, angka, tanda hubung, dan garis bawah yang diizinkan.');
    }
    return $trimmed;
}

/**
 * Buat instance DataGateway terisolasi untuk subproyek stko-editor.
 */
function stko_get_gateway(): DataGateway
{
    $s3Config = [];
    $s3ConfigFile = dirname(__DIR__, 3) . '/s3_config.php';
    if (is_file($s3ConfigFile)) {
        $loaded = require $s3ConfigFile;
        if (is_array($loaded)) {
            $s3Config = $loaded;
        }
    }

    if (($v = getenv('S3_ENDPOINT')) !== false && $v !== '') $s3Config['endpoint'] = $v;
    if (($v = getenv('S3_REGION')) !== false && $v !== '') $s3Config['region'] = $v;
    if (($v = getenv('S3_BUCKET')) !== false && $v !== '') $s3Config['bucket'] = $v;
    if (($v = getenv('S3_ACCESS_KEY')) !== false && $v !== '') $s3Config['access_key'] = $v;
    if (($v = getenv('S3_SECRET_KEY')) !== false && $v !== '') $s3Config['secret_key'] = $v;

    return DataGateway::fromDirectory(__DIR__, $s3Config);
}

/**
 * Template kanonik awal STKO (kanvas kosong) jika file .mmd belum ada di S3.
 */
function stko_default_mmd(): string
{
    return <<<'MMD'
%% stko_title: STRUKTUR TATA KELOLA ORGANISASI
flowchart TD
    %% 1. Blok Deklarasi Node (Persegi Panjang)

    %% 2. Blok Garis Komando (Vertikal Atas-ke-Bawah)

    %% 3. Blok Garis Koordinasi (Mendatar Setara - Ditulis Paling Bawah)
MMD;
}

/**
 * Muat file .mmd dari S3 melalui DataGateway.
 *
 * @return array{ok:bool,file:string,content:string,exists:bool,storage:string,error?:string}
 */
function stko_load_mmd(string $file): array
{
    $validFile = stko_validate_filename($file);
    $gateway = stko_get_gateway();
    $content = $gateway->getObject($validFile);

    if ($content !== null && trim($content) !== '') {
        return [
            'ok' => true,
            'file' => $validFile,
            'content' => $content,
            'exists' => true,
            'storage' => 's3',
        ];
    }

    $lastErr = $gateway->getLastError();
    if ($lastErr['code'] === 404 || $lastErr['code'] === 403 || $lastErr['code'] === 0) {
        return [
            'ok' => true,
            'file' => $validFile,
            'content' => stko_default_mmd(),
            'exists' => false,
            'storage' => 's3',
        ];
    }

    return [
        'ok' => false,
        'file' => $validFile,
        'content' => stko_default_mmd(),
        'exists' => false,
        'storage' => 's3',
        'error' => 'Gagal membaca file dari S3 (HTTP ' . $lastErr['code'] . ')',
    ];
}

/**
 * Simpan file .mmd ke S3 melalui DataGateway.
 *
 * @return array{ok:bool,file:string,saved_at?:string,storage:string,error?:string}
 */
function stko_save_mmd(string $file, string $content): array
{
    $validFile = stko_validate_filename($file);
    $gateway = stko_get_gateway();
    $gateway->ensureIsolatedFolder();
    $ok = $gateway->putObject($validFile, $content, 'text/plain; charset=utf-8', false);

    if (!$ok) {
        $lastErr = $gateway->getLastError();
        return [
            'ok' => false,
            'file' => $validFile,
            'storage' => 's3',
            'detail' => $lastErr,
            'error' => 'Gagal menyimpan ke S3 (HTTP ' . $lastErr['code'] . '): ' . $lastErr['error'],
        ];
    }

    return [
        'ok' => true,
        'file' => $validFile,
        'saved_at' => gmdate('c'),
        'storage' => 's3',
    ];
}
