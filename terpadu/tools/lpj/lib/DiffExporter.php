<?php
/**
 * DiffExporter.php — Ekspor progres draf berbasis diff (JSON & Markdown).
 */

declare(strict_types=1);

final class LpjDiffExporter
{
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        self::walk($before, $after, '', $changes);
        return [
            'format' => 'ukmi-lpj-diff-v1',
            'generated_at' => gmdate('c'),
            'from_revision' => (int) ($before['meta']['revision'] ?? 0),
            'to_revision' => (int) ($after['meta']['revision'] ?? 0),
            'scope' => $after['meta']['scope'] ?? [],
            'change_count' => count($changes),
            'changes' => $changes,
        ];
    }

    public static function toMarkdown(array $diff): string
    {
        $lines = [
            '# Ekspor Progres Draf LPJ (Diff)',
            '',
            '- **Dari Revisi**: ' . (int) ($diff['from_revision'] ?? 0),
            '- **Ke Revisi**: ' . (int) ($diff['to_revision'] ?? 0),
            '- **Dibuat pada**: ' . (string) ($diff['generated_at'] ?? gmdate('c')),
            '- **Jumlah Perubahan**: ' . (int) ($diff['change_count'] ?? 0),
            '',
        ];

        $changes = is_array($diff['changes'] ?? null) ? $diff['changes'] : [];
        if (empty($changes)) {
            $lines[] = '_Tidak ada perubahan antara kedua revisi._';
            return implode("\n", $lines) . "\n";
        }

        $lines[] = '| Field | Tipe | Sebelum | Sesudah |';
        $lines[] = '| :--- | :--- | :--- | :--- |';
        foreach ($changes as $c) {
            $path = str_replace('|', '\\|', (string) ($c['path'] ?? ''));
            $type = (string) ($c['type'] ?? 'changed');
            $old = self::fmtCell($c['old'] ?? null);
            $new = self::fmtCell($c['new'] ?? null);
            $lines[] = "| `{$path}` | {$type} | {$old} | {$new} |";
        }

        return implode("\n", $lines) . "\n";
    }

    private static function fmtCell($val): string
    {
        if ($val === null) return '-';
        if (is_bool($val)) return $val ? 'true' : 'false';
        $s = is_scalar($val) ? (string) $val : (string) json_encode($val, JSON_UNESCAPED_UNICODE);
        $s = str_replace(["\r", "\n", '|'], [' ', ' ', '\\|'], $s);
        if (mb_strlen($s) > 120) {
            $s = mb_substr($s, 0, 117) . '...';
        }
        return $s === '' ? '""' : $s;
    }

    private static function walk($old, $new, string $path, array &$out): void
    {
        // Abaikan field meta teknis agar diff fokus pada isi LPJ.
        if ($path === 'meta.updated_at' || $path === 'meta.synced_at' || $path === 'meta.sync_status') {
            return;
        }
        if ($old === $new) {
            return;
        }
        if (is_array($old) && is_array($new)) {
            $keys = array_unique(array_merge(array_keys($old), array_keys($new)));
            foreach ($keys as $k) {
                $childPath = $path === '' ? (string) $k : $path . '.' . $k;
                $hasOld = array_key_exists($k, $old);
                $hasNew = array_key_exists($k, $new);
                if (!$hasOld && $hasNew) {
                    $out[] = ['path' => $childPath, 'type' => 'added', 'old' => null, 'new' => $new[$k]];
                } elseif ($hasOld && !$hasNew) {
                    $out[] = ['path' => $childPath, 'type' => 'removed', 'old' => $old[$k], 'new' => null];
                } else {
                    self::walk($old[$k], $new[$k], $childPath, $out);
                }
            }
            return;
        }
        $out[] = ['path' => $path, 'type' => 'changed', 'old' => $old, 'new' => $new];
    }
}
