<?php
/**
 * src/exam_weeks.php — Layanan Penyimpanan Minggu Ujian (Masa Tangguh Mentoring)
 * Pekan yang ditandai sebagai minggu ujian tidak dihitung dalam pertimbangan keaktifan
 * dan otomatis terhubung ke kalender mingguan publik serta tabel ekspor vektor.
 */

declare(strict_types=1);

namespace Mentoring;

class ExamWeeks
{
    private static function filePath(): string
    {
        return Config::getSecureDir() . '/exam_weeks.json';
    }

    /**
     * @return array<int, array{id: string, week_start: string, week_end: string, label: string, created_at: string}>
     */
    public static function all(): array
    {
        $path = self::filePath();
        if (!is_file($path)) {
            return [];
        }

        $data = JsonFile::read($path);
        if (!is_array($data)) {
            return [];
        }

        $items = array_values(array_filter($data, static function ($row): bool {
            return is_array($row)
                && !empty($row['id'])
                && !empty($row['week_start'])
                && !empty($row['week_end']);
        }));

        usort($items, static fn(array $a, array $b): int => strcmp((string)$b['week_start'], (string)$a['week_start']));
        return $items;
    }

    /**
     * Tandai pekan (Senin–Minggu) dari tanggal yang dipilih sebagai minggu ujian.
     *
     * @return array{id: string, week_start: string, week_end: string, label: string, created_at: string}
     */
    public static function add(string $dateYmd, string $label = ''): array
    {
        $dateYmd = trim($dateYmd);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
            throw new \InvalidArgumentException('Format tanggal minggu ujian tidak valid.');
        }

        $tz = new \DateTimeZone('Asia/Jakarta');
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $dateYmd, $tz);
        if ($dt === false) {
            throw new \InvalidArgumentException('Tanggal minggu ujian tidak valid.');
        }

        $dow = (int)$dt->format('N');
        $weekStart = $dt->modify('-' . ($dow - 1) . ' days')->format('Y-m-d');
        $weekEnd = $dt->modify('+' . (7 - $dow) . ' days')->format('Y-m-d');
        $id = 'ew-' . str_replace('-', '', $weekStart);

        $cleanLabel = trim(preg_replace('/\s+/', ' ', $label) ?? '');
        if ($cleanLabel === '') {
            $cleanLabel = 'Minggu Ujian';
        }

        $record = [
            'id' => $id,
            'week_start' => $weekStart,
            'week_end' => $weekEnd,
            'label' => $cleanLabel,
            'created_at' => (new \DateTimeImmutable('now', $tz))->format(DATE_ATOM),
        ];

        $path = self::filePath();
        JsonFile::withLock($path . '.lock', static function () use ($path, $id, $record): bool {
            $items = self::all();
            $updated = false;
            foreach ($items as $idx => $item) {
                if (($item['id'] ?? '') === $id) {
                    $items[$idx] = $record;
                    $updated = true;
                    break;
                }
            }
            if (!$updated) {
                $items[] = $record;
            }
            usort($items, static fn(array $a, array $b): int => strcmp((string)$b['week_start'], (string)$a['week_start']));
            return JsonFile::writeAtomic($path, $items);
        });

        return $record;
    }

    public static function remove(string $id): bool
    {
        $id = trim($id);
        if ($id === '') {
            return false;
        }

        $path = self::filePath();
        return JsonFile::withLock($path . '.lock', static function () use ($path, $id): bool {
            $items = self::all();
            $filtered = array_values(array_filter(
                $items,
                static fn(array $item): bool => ($item['id'] ?? '') !== $id
            ));
            if (count($filtered) === count($items)) {
                return false;
            }
            return JsonFile::writeAtomic($path, $filtered);
        });
    }

    /**
     * @return array{id: string, week_start: string, week_end: string, label: string, created_at: string}|null
     */
    public static function isDateInExamWeek(string $dateYmd): ?array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateYmd)) {
            return null;
        }
        foreach (self::all() as $item) {
            if ($dateYmd >= $item['week_start'] && $dateYmd <= $item['week_end']) {
                return $item;
            }
        }
        return null;
    }
}
