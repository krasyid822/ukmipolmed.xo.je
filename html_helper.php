<?php

if (!function_exists('e')) {
    function e($str): string
    {
        return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('h')) {
    function h($str): string
    {
        return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('makeSlug')) {
    function makeSlug($text, string $fallbackPrefix = 'post'): string
    {
        $slug = strtolower(trim((string) $text));
        $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
        $slug = trim((string) $slug, '-');
        if ($slug === '') {
            $slug = $fallbackPrefix . '-' . substr(sha1((string) microtime(true)), 0, 8);
        }
        return $slug;
    }
}
