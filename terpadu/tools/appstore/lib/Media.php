<?php
/**
 * lib/Media.php — Optimasi gambar (AVIF/WebP), ekstraksi logo APK/IPA,
 * deteksi OS, dan validasi URL marketplace resmi.
 */

declare(strict_types=1);

namespace AppStore;

class Media {
    /**
     * Kompres dan konversi gambar biner ke AVIF (prioritas) atau WebP (fallback).
     *
     * @return array{data:string,mime:string,ext:string}|null
     */
    public static function optimizeImage(string $binary, int $maxWidth = 1280, int $maxHeight = 1280, int $quality = 80): ?array {
        if ($binary === '' || !function_exists('imagecreatefromstring')) {
            return null;
        }

        $src = @imagecreatefromstring($binary);
        if (!$src) {
            return null;
        }

        $origW = imagesx($src);
        $origH = imagesy($src);
        if ($origW <= 0 || $origH <= 0) {
            if (PHP_VERSION_ID < 80000) { imagedestroy($src); }
            return null;
        }

        $scale = min(1.0, $maxWidth / $origW, $maxHeight / $origH);
        $newW = max(1, (int)round($origW * $scale));
        $newH = max(1, (int)round($origH * $scale));

        $dst = imagecreatetruecolor($newW, $newH);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $newW, $newH, $transparent);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
        if (PHP_VERSION_ID < 80000) { imagedestroy($src); }

        $data = null;
        $mime = '';
        $ext = '';

        if (function_exists('imageavif')) {
            ob_start();
            $ok = @imageavif($dst, null, $quality);
            $buf = ob_get_clean();
            if ($ok && is_string($buf) && $buf !== '') {
                $data = $buf;
                $mime = 'image/avif';
                $ext = 'avif';
            }
        }

        if ($data === null && function_exists('imagewebp')) {
            ob_start();
            $ok = @imagewebp($dst, null, $quality);
            $buf = ob_get_clean();
            if ($ok && is_string($buf) && $buf !== '') {
                $data = $buf;
                $mime = 'image/webp';
                $ext = 'webp';
            }
        }

        if (PHP_VERSION_ID < 80000) { imagedestroy($dst); }

        if ($data === null) {
            return null;
        }

        return ['data' => $data, 'mime' => $mime, 'ext' => $ext];
    }

    /**
     * Validasi URL rilis eksternal (GitHub Release / GitLab / F-Droid / SourceForge / HTTPS).
     *
     * @return array{url:string,label:string}|null
     */
    public static function validateExternalReleaseUrl(string $url, string $sourceType): ?array {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https') {
            return null;
        }
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '') {
            return null;
        }

        if ($sourceType === 'github') {
            if ($host !== 'github.com' && !str_ends_with($host, '.github.com')) {
                return null;
            }
            return ['url' => $url, 'label' => 'GitHub Release'];
        }

        if (str_contains($host, 'gitlab.com')) {
            return ['url' => $url, 'label' => 'GitLab Release'];
        }
        if ($host === 'f-droid.org' || str_ends_with($host, '.f-droid.org')) {
            return ['url' => $url, 'label' => 'F-Droid'];
        }
        if (str_contains($host, 'sourceforge.net')) {
            return ['url' => $url, 'label' => 'SourceForge'];
        }
        return ['url' => $url, 'label' => 'Rilis Eksternal'];
    }

    /**
     * Validasi URL marketplace resmi (wajib HTTPS dan domain whitelist).
     *
     * @return array{url:string,os:string,marketplace:string}|null
     */
    public static function validateMarketplaceUrl(string $url): ?array {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }
        $parts = parse_url($url);
        if (!is_array($parts) || strtolower((string)($parts['scheme'] ?? '')) !== 'https') {
            return null;
        }
        $host = strtolower((string)($parts['host'] ?? ''));
        if ($host === '') {
            return null;
        }

        foreach (APPSTORE_MARKETPLACE_DOMAINS as $domain => $info) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return [
                    'url'         => $url,
                    'os'          => $info['os'],
                    'marketplace' => $info['name'],
                ];
            }
        }

        return null;
    }
}
