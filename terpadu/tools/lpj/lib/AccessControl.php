<?php
/**
 * AccessControl.php — Pembatasan akses edit per gender pada dokumen LPJ bersama.
 */

declare(strict_types=1);

final class LpjAccessControl
{
    private const IKHWAN_ONLY_PATHS = [
        'bab1.keanggotaan_awal.kepala_divisi',
        'bab1.keanggotaan_awal.anggota_ikhwan',
        'bab1.keanggotaan_akhir.kepala_divisi',
        'bab1.keanggotaan_akhir.anggota_ikhwan',
    ];

    private const AKHWAT_ONLY_PATHS = [
        'bab1.keanggotaan_awal.sekretaris_divisi',
        'bab1.keanggotaan_awal.anggota_akhwat',
        'bab1.keanggotaan_akhir.sekretaris_divisi',
        'bab1.keanggotaan_akhir.anggota_akhwat',
    ];

    public static function requiredGenderForPath(string $path): ?string
    {
        $p = trim($path);
        if (in_array($p, self::IKHWAN_ONLY_PATHS, true) || preg_match('/^bab2\.progja_utama\.\d+\.pj_ikhwan$/', $p)) {
            return 'ikhwan';
        }
        if (in_array($p, self::AKHWAT_ONLY_PATHS, true) || preg_match('/^bab2\.progja_utama\.\d+\.pj_akhwat$/', $p)) {
            return 'akhwat';
        }
        return null;
    }

    public static function canEditPath(string $path, string $gender): bool
    {
        $g = strtolower(trim($gender));
        if ($g === 'semua') {
            return true;
        }
        $req = self::requiredGenderForPath($path);
        if ($req === null) {
            return true;
        }
        return $req === $g;
    }

    public static function setPath(array &$draft, string $path, $value): void
    {
        $parts = explode('.', trim($path));
        if (empty($parts)) {
            return;
        }
        $cur = &$draft;
        $last = count($parts) - 1;
        for ($i = 0; $i < $last; $i++) {
            $k = $parts[$i];
            if (!isset($cur[$k]) || !is_array($cur[$k])) {
                $cur[$k] = [];
            }
            $cur = &$cur[$k];
        }
        $cur[$parts[$last]] = $value;
    }

    public static function mergeAllowed(array $current, array $incoming, string $gender): array
    {
        $g = strtolower(trim($gender));
        if ($g === 'semua') {
            return $incoming;
        }
        $merged = $incoming;
        $allLocked = $g === 'ikhwan' ? self::AKHWAT_ONLY_PATHS : self::IKHWAN_ONLY_PATHS;
        foreach ($allLocked as $path) {
            self::restorePath($current, $merged, $path);
        }
        $pjField = $g === 'ikhwan' ? 'pj_akhwat' : 'pj_ikhwan';
        $curProgja = is_array($current['bab2']['progja_utama'] ?? null) ? $current['bab2']['progja_utama'] : [];
        if (is_array($merged['bab2']['progja_utama'] ?? null)) {
            foreach ($merged['bab2']['progja_utama'] as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                if (isset($curProgja[$idx]) && is_array($curProgja[$idx]) && array_key_exists($pjField, $curProgja[$idx])) {
                    $merged['bab2']['progja_utama'][$idx][$pjField] = $curProgja[$idx][$pjField];
                } elseif (!array_key_exists($pjField, $item)) {
                    $merged['bab2']['progja_utama'][$idx][$pjField] = '';
                }
            }
        }
        return $merged;
    }

    private static function restorePath(array $source, array &$target, string $path): void
    {
        $parts = explode('.', $path);
        $s = $source;
        foreach ($parts as $k) {
            if (!is_array($s) || !array_key_exists($k, $s)) {
                return;
            }
            $s = $s[$k];
        }
        self::setPath($target, $path, $s);
    }
}
