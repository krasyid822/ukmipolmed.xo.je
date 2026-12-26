<?php
/**
 * kalender.php — Halaman Publik Kalender Mingguan Laporan Mentoring
 * Memetakan laporan mentoring ke dalam kalender mingguan (Senin–Minggu)
 * berdasarkan pointer lokal tanpa memerlukan login admin.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\ExamWeeks;
use Mentoring\ReportRepository;

$tz = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $tz);
$todayStr = $today->format('Y-m-d');

$rawMinggu = trim((string)($_GET['minggu'] ?? ''));
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $rawMinggu)) {
    $parsedDate = DateTimeImmutable::createFromFormat('Y-m-d', $rawMinggu, $tz);
    $anchorDate = $parsedDate !== false ? $parsedDate : $today;
} else {
    $anchorDate = $today;
}

$dayOfWeek = (int)$anchorDate->format('N'); // 1 (Senin) - 7 (Minggu)
$weekStart = $anchorDate->modify('-' . ($dayOfWeek - 1) . ' days');
$weekEnd = $weekStart->modify('+6 days');
$prevWeekStr = $weekStart->modify('-7 days')->format('Y-m-d');
$nextWeekStr = $weekStart->modify('+7 days')->format('Y-m-d');
$thisWeekStartStr = $today->modify('-' . ((int)$today->format('N') - 1) . ' days')->format('Y-m-d');
$weekStartStr = $weekStart->format('Y-m-d');
$weekEndStr = $weekEnd->format('Y-m-d');

$filterGender = (string)($_GET['gender'] ?? '');
if (!in_array($filterGender, ['Ikhwan', 'Akhwat'], true)) {
    $filterGender = '';
}
$filterTim = trim((string)($_GET['tim'] ?? ''));

$summaries = ReportRepository::summaries();
$teamGenders = ReportRepository::teamGenderMap();
$examWeeks = ExamWeeks::all();
$activeExamWeek = ExamWeeks::isDateInExamWeek($weekStartStr);

$exportReports = [];
$earliestReportDate = $todayStr;
foreach ($summaries as $s) {
    $tgl = $s['tanggal'] !== '' ? $s['tanggal'] : substr((string)($s['created_at'] ?? ''), 0, 10);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        continue;
    }
    $timKey = 'nama:' . (string)($s['nama_tim'] ?? 'Tanpa Tim');
    $gender = $teamGenders['tim:' . ($s['tim_id'] ?? '')] ?? $teamGenders[$timKey] ?? '';
    $exportReports[] = [
        'tanggal' => $tgl,
        'gender' => $gender,
    ];
    if (strcmp($tgl, $earliestReportDate) < 0) {
        $earliestReportDate = $tgl;
    }
}

$opsiTim = [];
$matchingSummaries = [];

foreach ($summaries as $s) {
    $namaTim = (string)($s['nama_tim'] ?? 'Tanpa Tim');
    $timKey = 'nama:' . $namaTim;
    $opsiTim[$timKey] = $namaTim;

    $gender = $teamGenders['tim:' . ($s['tim_id'] ?? '')] ?? $teamGenders[$timKey] ?? '';
    if ($filterGender !== '' && $gender !== $filterGender) {
        continue;
    }
    if ($filterTim !== '' && $timKey !== $filterTim) {
        continue;
    }

    $s['_gender'] = $gender;
    $s['_tanggal'] = $s['tanggal'] !== '' ? $s['tanggal'] : substr((string)($s['created_at'] ?? ''), 0, 10);
    $matchingSummaries[] = $s;
}
asort($opsiTim);

$latestReportDate = '';
foreach ($matchingSummaries as $s) {
    if ($s['_tanggal'] !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $s['_tanggal'])) {
        if ($latestReportDate === '' || strcmp($s['_tanggal'], $latestReportDate) > 0) {
            $latestReportDate = $s['_tanggal'];
        }
    }
}

$days = [];
for ($i = 0; $i < 7; $i++) {
    $d = $weekStart->modify('+' . $i . ' days');
    $dStr = $d->format('Y-m-d');
    $days[$dStr] = [
        'date' => $d,
        'date_str' => $dStr,
        'is_today' => $dStr === $todayStr,
        'items' => [],
    ];
}

$totalWeekReports = 0;
$totalWeekHadir = 0;
$activeTeams = [];

foreach ($matchingSummaries as $s) {
    $dStr = $s['_tanggal'];
    if ($dStr >= $weekStartStr && $dStr <= $weekEndStr && isset($days[$dStr])) {
        $days[$dStr]['items'][] = $s;
        $totalWeekReports++;
        $activeTeams[$s['nama_tim']] = true;
        if ($s['hadir_count'] !== null) {
            $totalWeekHadir += (int)$s['hadir_count'];
        }
    }
}

foreach ($days as &$dayInfo) {
    usort($dayInfo['items'], static function (array $a, array $b): int {
        $jamA = (string)($a['jam_mulai'] ?? '');
        $jamB = (string)($b['jam_mulai'] ?? '');
        if ($jamA !== $jamB) {
            if ($jamA === '') return 1;
            if ($jamB === '') return -1;
            return strcmp($jamA, $jamB);
        }
        return strcmp((string)($a['created_at'] ?? ''), (string)($b['created_at'] ?? ''));
    });
}
unset($dayInfo);

$hariIndo = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
$bulanIndo = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];

$formatTanggalPendek = static function (DateTimeImmutable $d) use ($bulanIndo): string {
    return (int)$d->format('j') . ' ' . ($bulanIndo[(int)$d->format('n')] ?? $d->format('M'));
};

if ($weekStart->format('Y-m') === $weekEnd->format('Y-m')) {
    $weekRangeLabel = (int)$weekStart->format('j') . ' – ' . (int)$weekEnd->format('j') . ' ' . ($bulanIndo[(int)$weekEnd->format('n')] ?? '') . ' ' . $weekEnd->format('Y');
} elseif ($weekStart->format('Y') === $weekEnd->format('Y')) {
    $weekRangeLabel = $formatTanggalPendek($weekStart) . ' – ' . $formatTanggalPendek($weekEnd) . ' ' . $weekEnd->format('Y');
} else {
    $weekRangeLabel = $formatTanggalPendek($weekStart) . ' ' . $weekStart->format('Y') . ' – ' . $formatTanggalPendek($weekEnd) . ' ' . $weekEnd->format('Y');
}

$buildUrl = static function (string $mingguDate) use ($filterGender, $filterTim): string {
    $q = ['minggu' => $mingguDate];
    if ($filterGender !== '') {
        $q['gender'] = $filterGender;
    }
    if ($filterTim !== '') {
        $q['tim'] = $filterTim;
    }
    return 'kalender?' . http_build_query($q);
};

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kalender Mingguan Mentoring — <?= $h($weekRangeLabel) ?> | MAI UKMI Polmed</title>
    <meta name="description" content="Kalender mingguan publik laporan kegiatan Mentoring Agama Islam UKMI Polmed untuk pekan <?= $h($weekRangeLabel) ?>.">
    <meta property="og:title" content="Kalender Mingguan Mentoring — <?= $h($weekRangeLabel) ?>">
    <meta property="og:description" content="Pemetaan laporan mentoring mingguan kelompok Ikhwan dan Akhwat UKMI Polmed.">
    <meta property="og:type" content="website">
    <link rel="icon" type="image/jpeg" href="public/assets/img/favicon.jpeg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/assets/css/style.css?v=23">
    <style>
        .cal-container { max-width: 1180px; }
        .cal-controls {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            align-items: flex-end;
            justify-content: space-between;
            margin-bottom: 16px;
        }
        .cal-nav {
            display: inline-flex;
            flex-wrap: wrap;
            align-items: stretch;
        }
        .cal-shortcuts {
            display: inline-flex;
            align-items: stretch;
        }
        .cal-shortcut-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 40px;
            min-height: 38px;
            padding: 8px 12px;
            background: var(--input-bg);
            color: var(--text-main);
            text-decoration: none;
            transition: background 0.2s, color 0.2s;
        }
        .cal-shortcut-btn:hover {
            background: rgba(2, 132, 199, 0.14);
            color: #38bdf8;
        }
        .cal-nav-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 40px;
            padding: 8px 14px;
            border-radius: 8px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            color: var(--text-main);
            font-size: 0.875rem;
            font-weight: 600;
            text-decoration: none;
            transition: border-color 0.2s, background 0.2s, color 0.2s;
        }
        .cal-nav-btn:hover { border-color: var(--primary); background: rgba(2, 132, 199, 0.14); }
        .cal-nav-btn.is-current { border-color: var(--primary); color: #38bdf8; }
        .cal-field .searchable-select-trigger {
            min-height: 40px;
            padding: 8px 10px;
            font-size: 0.875rem;
        }
        .cal-field .searchable-select-panel {
            z-index: 60;
        }

        .cal-filter-form {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: flex-end;
        }
        .cal-field {
            display: flex;
            flex-direction: column;
            gap: 5px;
            min-width: 150px;
        }
        .cal-field label {
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.04em;
            text-transform: uppercase;
            color: #94a3b8;
        }
        .cal-field input[type="date"],
        .cal-field select {
            min-height: 40px;
            padding: 8px 10px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 8px;
            color: var(--text-main);
            font-family: inherit;
            font-size: 0.875rem;
        }

        .cal-summary {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-bottom: 16px;
        }
        .cal-chip {
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 999px;
            padding: 5px 12px;
            font-size: 0.8rem;
            color: #cbd5e1;
        }

        .cal-grid {
            display: grid;
            grid-template-columns: repeat(7, minmax(0, 1fr));
            gap: 10px;
        }
        .cal-day {
            background: #0b1120;
            border: 1px solid #1e293b;
            border-radius: 12px;
            padding: 10px;
            min-height: 220px;
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .cal-day.is-today {
            border-color: var(--primary);
            box-shadow: 0 0 0 1px rgba(2, 132, 199, 0.35);
        }
        .cal-day-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 6px;
            padding-bottom: 8px;
            border-bottom: 1px solid #1e293b;
        }
        .cal-day-name {
            font-size: 0.82rem;
            font-weight: 700;
            color: #e2e8f0;
        }
        .cal-day.is-today .cal-day-name { color: #38bdf8; }
        .cal-day-date {
            font-size: 0.75rem;
            color: #94a3b8;
        }
        .cal-day-empty {
            margin: auto 0;
            text-align: center;
            font-size: 0.78rem;
            color: #475569;
            padding: 16px 4px;
        }

        .cal-item {
            display: block;
            text-decoration: none;
            background: #111c33;
            border: 1px solid #26354f;
            border-radius: 9px;
            padding: 9px;
            color: var(--text-main);
            transition: border-color 0.2s, transform 0.15s;
        }
        .cal-item:hover {
            border-color: #38bdf8;
            transform: translateY(-1px);
        }
        .cal-item-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 4px;
        }
        .cal-time {
            font-size: 0.72rem;
            font-weight: 600;
            color: #38bdf8;
        }
        .cal-badge {
            font-size: 0.66rem;
            font-weight: 700;
            padding: 2px 6px;
            border-radius: 999px;
            text-transform: uppercase;
            letter-spacing: 0.03em;
        }
        .cal-badge-ikhwan { background: rgba(14, 165, 233, 0.18); color: #7dd3fc; }
        .cal-badge-akhwat { background: rgba(236, 72, 153, 0.18); color: #f9a8d4; }
        .cal-team {
            font-size: 0.85rem;
            font-weight: 700;
            color: #f8fafc;
            line-height: 1.3;
            margin-bottom: 3px;
        }
        .cal-mentor {
            font-size: 0.75rem;
            color: #94a3b8;
            margin-bottom: 4px;
        }
        .cal-tema {
            font-size: 0.76rem;
            color: #cbd5e1;
            line-height: 1.35;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }
        .cal-att {
            margin-top: 6px;
            padding-top: 5px;
            border-top: 1px dashed #26354f;
            font-size: 0.7rem;
            color: #94a3b8;
        }

        .cal-empty-banner {
            margin-top: 14px;
            padding: 12px 14px;
            border-radius: 10px;
            background: rgba(2, 132, 199, 0.1);
            border: 1px solid rgba(56, 189, 248, 0.3);
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: 0.85rem;
            color: #cbd5e1;
        }

        @media (max-width: 1024px) {
            .cal-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
            .cal-day { min-height: 160px; }
        }
        @media (max-width: 640px) {
            .cal-grid { grid-template-columns: 1fr; }
            .cal-day { min-height: auto; }
            .cal-field { flex: 1 1 100%; }
        }

        .cal-exam-banner {
            margin-bottom: 14px;
            padding: 11px 14px;
            border-radius: 10px;
            background: rgba(220, 38, 38, 0.12);
            border: 1px solid rgba(248, 113, 113, 0.4);
            color: #fecaca;
            font-size: 0.86rem;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .cal-export-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            min-height: 40px;
            padding: 8px 14px;
            border-radius: 8px;
            background: rgba(16, 185, 129, 0.15);
            border: 1px solid rgba(16, 185, 129, 0.45);
            color: #6ee7b7;
            font-family: inherit;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s;
        }
        .cal-export-btn:hover { background: rgba(16, 185, 129, 0.25); border-color: #34d399; }

        .svg-modal-box { max-width: 860px; width: 96%; max-height: 92vh; overflow-y: auto; }
        .svg-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 12px;
            margin-bottom: 16px;
            border-bottom: 1px solid #1e293b;
        }
        .svg-modal-close {
            width: 34px;
            height: 34px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: #1e293b;
            border: 1px solid #334155;
            color: #cbd5e1;
            font-size: 1.25rem;
            line-height: 1;
            cursor: pointer;
            flex-shrink: 0;
            transition: background 0.2s, color 0.2s, border-color 0.2s;
        }
        .svg-modal-close:hover { background: #334155; color: #ffffff; border-color: #475569; }
        .svg-form-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 14px;
        }
        .svg-form-grid .cal-field { min-width: 0; }
        .svg-form-grid .cal-field input,
        .svg-form-grid .cal-field select {
            width: 100%;
            height: 42px;
            padding: 8px 12px;
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 8px;
            color: #f8fafc;
            font-family: inherit;
            font-size: 0.875rem;
            box-sizing: border-box;
            outline: none;
        }
        .svg-form-grid .cal-field input:focus,
        .svg-form-grid .cal-field select:focus { border-color: #38bdf8; }
        .svg-form-grid .searchable-select-trigger {
            min-height: 42px;
            height: 42px;
            padding: 8px 12px;
            background: #0b1120;
            border-color: #334155;
            color: #f8fafc;
        }
        @media (max-width: 680px) { .svg-form-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        @media (max-width: 440px) { .svg-form-grid { grid-template-columns: 1fr; } }
        .svg-preview-wrap {
            background: #ffffff;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 12px;
            overflow-x: auto;
            margin-bottom: 14px;
            max-height: 44vh;
        }
        .svg-preview-wrap svg { display: block; max-width: 100%; height: auto; }
        .svg-status { font-size: 0.82rem; color: #34d399; min-height: 1.2em; margin-bottom: 8px; }
        .svg-modal-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        .svg-btn-secondary,
        .svg-btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 42px;
            padding: 9px 18px;
            border-radius: 8px;
            font-family: inherit;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.2s, border-color 0.2s, color 0.2s;
        }
        .svg-btn-secondary {
            background: #1e293b;
            border: 1px solid #334155;
            color: #e2e8f0;
        }
        .svg-btn-secondary:hover { background: #273549; border-color: #38bdf8; color: #ffffff; }
        .svg-btn-primary {
            background: #0284c7;
            border: 1px solid #0284c7;
            color: #ffffff;
        }
        .svg-btn-primary:hover { background: #0369a1; border-color: #0369a1; }
        [data-theme="light"] .card {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.14);
        }
        [data-theme="light"] .cal-summary,
        [data-theme="light"] .cal-summary > * {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.14);
            color: #1b2420;
        }
        [data-theme="light"] .cal-controls,
        [data-theme="light"] .cal-control {
            color: #1b2420;
        }
        [data-theme="light"] .cal-controls input,
        [data-theme="light"] .cal-controls select,
        [data-theme="light"] .cal-controls button,
        [data-theme="light"] .cal-control input,
        [data-theme="light"] .cal-control select,
        [data-theme="light"] .cal-control button {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.2);
            color: #1b2420;
        }
        [data-theme="light"] .cal-grid > * {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.14);
            color: #1b2420;
        }
        [data-theme="light"] .cal-nav-btn {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.18);
            color: #1b2420;
        }
        [data-theme="light"] .cal-shortcut-btn {
            background: #f8faf9;
            color: #1b2420;
        }
        [data-theme="light"] .cal-shortcut-btn:hover {
            background: rgba(2, 132, 199, 0.1);
            color: #0284c7;
        }
        [data-theme="light"] .cal-nav-btn:hover {
            background: rgba(2, 132, 199, 0.1);
            border-color: #0284c7;
        }
        [data-theme="light"] .cal-nav-btn.is-current {
            color: #0284c7;
        }
        [data-theme="light"] .cal-field label {
            color: #475569;
        }
        [data-theme="light"] .cal-day-head {
            border-bottom-color: rgba(34, 40, 37, 0.12);
        }
        [data-theme="light"] .cal-day-name {
            color: #1b2420;
        }
        [data-theme="light"] .cal-day.is-today .cal-day-name {
            color: #0284c7;
        }
        [data-theme="light"] .cal-day-date {
            color: #64748b;
        }
        [data-theme="light"] .cal-day-empty {
            color: #94a3b8;
        }
        [data-theme="light"] .cal-item {
            background: #f8fafc;
            border-color: rgba(34, 40, 37, 0.14);
            color: #1b2420;
        }
        [data-theme="light"] .cal-item:hover {
            border-color: #0284c7;
            background: #f0f9ff;
        }
        [data-theme="light"] .cal-time {
            color: #0284c7;
        }
        [data-theme="light"] .cal-badge-ikhwan {
            background: rgba(2, 132, 199, 0.12);
            color: #0369a1;
        }
        [data-theme="light"] .cal-badge-akhwat {
            background: rgba(219, 39, 119, 0.12);
            color: #be185d;
        }
        [data-theme="light"] .cal-team {
            color: #0f172a;
        }
        [data-theme="light"] .cal-mentor {
            color: #475569;
        }
        [data-theme="light"] .cal-tema {
            color: #334155;
        }
        [data-theme="light"] .cal-att {
            border-top-color: rgba(34, 40, 37, 0.12);
            color: #475569;
        }
        [data-theme="light"] .cal-empty-banner {
            background: rgba(2, 132, 199, 0.08);
            border-color: rgba(2, 132, 199, 0.28);
            color: #1e293b;
        }
        [data-theme="light"] .cal-exam-banner {
            background: rgba(220, 38, 38, 0.08);
            border-color: rgba(220, 38, 38, 0.3);
            color: #991b1b;
        }
        [data-theme="light"] .cal-export-btn {
            background: rgba(16, 185, 129, 0.12);
            border-color: rgba(16, 185, 129, 0.4);
            color: #047857;
        }
        [data-theme="light"] .cal-export-btn:hover {
            background: rgba(16, 185, 129, 0.2);
            border-color: #10b981;
        }
        [data-theme="light"] .svg-modal-box {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.16);
            color: #1b2420;
        }
        [data-theme="light"] .svg-modal-header {
            border-bottom-color: rgba(34, 40, 37, 0.14);
        }
        [data-theme="light"] .svg-modal-close {
            background: #f1f5f9;
            border-color: rgba(34, 40, 37, 0.18);
            color: #334155;
        }
        [data-theme="light"] .svg-modal-close:hover {
            background: #e2e8f0;
            color: #0f172a;
        }
        [data-theme="light"] .svg-form-grid .cal-field input,
        [data-theme="light"] .svg-form-grid .cal-field select,
        [data-theme="light"] .svg-form-grid .searchable-select-trigger {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.2);
            color: #1b2420;
        }
        [data-theme="light"] .svg-form-grid .cal-field input:focus,
        [data-theme="light"] .svg-form-grid .cal-field select:focus,
        [data-theme="light"] .svg-form-grid .searchable-select-trigger:focus {
            border-color: #0284c7;
        }
        [data-theme="light"] .svg-preview-wrap {
            border-color: rgba(34, 40, 37, 0.18);
        }
        [data-theme="light"] .svg-status {
            color: #047857;
        }
        [data-theme="light"] .svg-btn-secondary {
            background: #f1f5f9;
            border-color: rgba(34, 40, 37, 0.2);
            color: #1b2420;
        }
        [data-theme="light"] .svg-btn-secondary:hover {
            background: #e2e8f0;
            border-color: #0284c7;
            color: #0f172a;
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container cal-container">
    <header class="page-header">
        <h1 class="page-title">Kalender Mingguan Mentoring</h1>
        <p class="page-subtitle">Pekan <?= $h($weekRangeLabel) ?></p>
        <div class="subpage-back">
            <nav class="ui-btn-group cal-shortcuts" role="group" aria-label="Pintasan halaman publik">
                <a href="/" class="cal-shortcut-btn" title="Beranda UKMI Polmed" aria-label="Beranda UKMI Polmed">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5L12 3l9 7.5"/><path d="M5 10v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V10"/></svg>
                </a>
                <a href="daftar" class="cal-shortcut-btn" title="Pendaftaran Mentoring" aria-label="Pendaftaran Mentoring">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>
                </a>
            </nav>
        </div>
    </header>

    <div class="card">
        <div class="cal-controls">
            <nav class="cal-nav ui-btn-group" role="group" aria-label="Navigasi pekan">
                <a class="cal-nav-btn" href="<?= $h($buildUrl($prevWeekStr)) ?>">&laquo; Pekan Sebelumnya</a>
                <a class="cal-nav-btn <?= $weekStartStr === $thisWeekStartStr ? 'is-current' : '' ?>" href="<?= $h($buildUrl($thisWeekStartStr)) ?>">Pekan Ini</a>
                <a class="cal-nav-btn" href="<?= $h($buildUrl($nextWeekStr)) ?>">Pekan Berikutnya &raquo;</a>
            </nav>

            <form class="cal-filter-form" method="get" action="kalender" id="kalender-filter-form">
                <div class="cal-field">
                    <label for="cal-minggu">Pilih Tanggal</label>
                    <input type="date" id="cal-minggu" name="minggu" value="<?= $h($weekStartStr) ?>">
                </div>
                <div class="cal-field">
                    <label for="cal-gender">Gender</label>
                    <select id="cal-gender" name="gender" data-searchable>
                        <option value="" <?= $filterGender === '' ? 'selected' : '' ?>>Semua Gender</option>
                        <option value="Ikhwan" <?= $filterGender === 'Ikhwan' ? 'selected' : '' ?>>Ikhwan</option>
                        <option value="Akhwat" <?= $filterGender === 'Akhwat' ? 'selected' : '' ?>>Akhwat</option>
                    </select>
                </div>
                <div class="cal-field">
                    <label for="cal-tim">Tim</label>
                    <select id="cal-tim" name="tim" data-searchable>
                        <option value="">Semua Tim</option>
                        <?php foreach ($opsiTim as $timKey => $namaTim): ?>
                            <option value="<?= $h($timKey) ?>" <?= $filterTim === $timKey ? 'selected' : '' ?>><?= $h($namaTim) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" class="cal-export-btn" id="open-svg-export-btn" title="Ekspor tabel ringkas ke gambar vektor SVG">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    <span>Ekspor Kalender</span>
                </button>
            </form>
        </div>

        <?php if ($activeExamWeek !== null): ?>
            <div class="cal-exam-banner" role="status">
                <span><strong>Masa Tangguh Mentoring:</strong> <?= $h($activeExamWeek['label']) ?> (<?= $h($activeExamWeek['week_start']) ?> s.d. <?= $h($activeExamWeek['week_end']) ?>)</span>
                <span>Tidak dihitung sebagai pertimbangan keaktifan</span>
            </div>
        <?php endif; ?>

        <div class="cal-summary">
            <span class="cal-chip">Pekan: <?= $h($weekRangeLabel) ?></span>
            <span class="cal-chip">Total Laporan: <?= $totalWeekReports ?></span>
            <span class="cal-chip">Tim Aktif: <?= count($activeTeams) ?></span>
            <span class="cal-chip">Total Hadir: <?= $totalWeekHadir ?></span>
        </div>

        <div class="cal-grid">
            <?php foreach ($days as $day): ?>
                <?php
                /** @var DateTimeImmutable $dObj */
                $dObj = $day['date'];
                $nDay = (int)$dObj->format('N');
                $dayName = $hariIndo[$nDay] ?? $dObj->format('l');
                $dayDateLabel = $formatTanggalPendek($dObj);
                ?>
                <section class="cal-day <?= $day['is_today'] ? 'is-today' : '' ?>" aria-label="<?= $h($dayName . ', ' . $dayDateLabel) ?>">
                    <div class="cal-day-head">
                        <span class="cal-day-name"><?= $h($dayName) ?></span>
                        <span class="cal-day-date"><?= $h($dayDateLabel) ?></span>
                    </div>

                    <?php if ($day['items'] === []): ?>
                        <div class="cal-day-empty">Tidak ada laporan</div>
                    <?php else: ?>
                        <?php foreach ($day['items'] as $item): ?>
                            <?php
                            $jamMulai = trim((string)($item['jam_mulai'] ?? ''));
                            $jamSelesai = trim((string)($item['jam_selesai'] ?? ''));
                            $jamLabel = $jamMulai !== ''
                                ? ($jamSelesai !== '' ? $jamMulai . ' – ' . $jamSelesai : $jamMulai)
                                : 'Waktu tidak tercatat';
                            $g = (string)($item['_gender'] ?? '');
                            $badgeClass = $g === 'Ikhwan' ? 'cal-badge-ikhwan' : ($g === 'Akhwat' ? 'cal-badge-akhwat' : '');
                            ?>
                            <a class="cal-item" href="view?id=<?= $h(rawurlencode((string)$item['id'])) ?>">
                                <div class="cal-item-top">
                                    <span class="cal-time"><?= $h($jamLabel) ?></span>
                                    <?php if ($g !== ''): ?>
                                        <span class="cal-badge <?= $h($badgeClass) ?>"><?= $h($g) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="cal-team"><?= $h($item['nama_tim']) ?></div>
                                <?php if (($item['mentor'] ?? '') !== ''): ?>
                                    <div class="cal-mentor">Mentor: <?= $h($item['mentor']) ?></div>
                                <?php endif; ?>
                                <?php if (($item['tema'] ?? '') !== ''): ?>
                                    <div class="cal-tema"><?= $h($item['tema']) ?></div>
                                <?php endif; ?>
                                <?php if ($item['hadir_count'] !== null): ?>
                                    <div class="cal-att">
                                        Hadir <?= (int)$item['hadir_count'] ?>
                                        <?php if ($item['izin_count'] !== null): ?> · Izin <?= (int)$item['izin_count'] ?><?php endif; ?>
                                        <?php if ($item['absen_count'] !== null): ?> · Absen <?= (int)$item['absen_count'] ?><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>

        <?php if ($totalWeekReports === 0 && $latestReportDate !== ''): ?>
            <div class="cal-empty-banner">
                <span>Belum ada laporan mentoring pada pekan ini.</span>
                <a class="cal-nav-btn is-current" href="<?= $h($buildUrl($latestReportDate)) ?>">Lompat ke Pekan Laporan Terbaru &raquo;</a>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal-overlay" id="svg-export-modal" aria-hidden="true">
    <div class="modal svg-modal-box" role="dialog" aria-modal="true" aria-labelledby="svg-modal-title">
        <div class="svg-modal-header">
            <h3 class="modal-title" id="svg-modal-title">Ekspor Tabel Mingguan (Vektor SVG)</h3>
            <button type="button" class="svg-modal-close" id="close-svg-export-btn" aria-label="Tutup">&times;</button>
        </div>
        <div class="modal-body">
            <div class="svg-form-grid">
                <div class="cal-field">
                    <label for="svg-start">Dari Tanggal</label>
                    <input type="date" id="svg-start" value="<?= $h($earliestReportDate) ?>">
                </div>
                <div class="cal-field">
                    <label for="svg-end">Sampai Tanggal</label>
                    <input type="date" id="svg-end" value="<?= $h($todayStr) ?>">
                </div>
                <div class="cal-field">
                    <label for="svg-paper">Ukuran Kertas</label>
                    <select id="svg-paper" data-searchable>
                        <option value="A4" selected>A4 (210 × 297 mm)</option>
                        <option value="F4">F4 (215 × 330 mm)</option>
                        <option value="Letter">Letter (216 × 279 mm)</option>
                        <option value="Legal">Legal (216 × 356 mm)</option>
                        <option value="A5">A5 (148 × 210 mm)</option>
                        <option value="Custom">Kustom (Lebar mm)</option>
                    </select>
                </div>
                <div class="cal-field" id="svg-custom-width-wrap" style="display:none;">
                    <label for="svg-custom-width">Lebar Kertas (mm)</label>
                    <input type="number" id="svg-custom-width" min="80" max="600" value="210">
                </div>
                <div class="cal-field">
                    <label for="svg-orient">Orientasi</label>
                    <select id="svg-orient" data-searchable>
                        <option value="portrait">Potret</option>
                        <option value="landscape" selected>Lanskap</option>
                    </select>
                </div>
                <div class="cal-field">
                    <label for="svg-margin-left">Margin Kiri (mm)</label>
                    <input type="number" id="svg-margin-left" min="0" max="80" step="1" value="10">
                </div>
                <div class="cal-field">
                    <label for="svg-margin-right">Margin Kanan (mm)</label>
                    <input type="number" id="svg-margin-right" min="0" max="80" step="1" value="10">
                </div>
                <div class="cal-field">
                    <label for="svg-cols">Kolom / Baris (0 = Otomatis)</label>
                    <input type="number" id="svg-cols" min="0" max="52" value="0">
                </div>
            </div>
            <div class="svg-status" id="svg-export-status"></div>
            <div class="svg-preview-wrap" id="svg-preview-wrap"></div>
            <div class="svg-modal-actions">
                <button type="button" class="svg-btn-secondary" id="copy-svg-btn">Salin Gambar ke Clipboard</button>
                <button type="button" class="svg-btn-primary" id="download-svg-btn">Unduh File (.svg)</button>
            </div>
        </div>
    </div>
</div>

<script id="kalender-export-data" type="application/json"><?= json_encode([
    'reports' => $exportReports,
    'examWeeks' => $examWeeks,
    'calendarUrl' => mentoring_absolute_app_base('kalender') . 'kalender',
], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>

<script src="public/assets/js/searchable-select.js?v=7"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof initSearchableSelect === 'function') {
        document.querySelectorAll('select[data-searchable]').forEach((sel) => {
            initSearchableSelect(sel);
        });
    }

    const form = document.getElementById('kalender-filter-form');
    if (form) {
        form.addEventListener('change', () => {
            form.submit();
        });
    }

    const modal = document.getElementById('svg-export-modal');
    const openBtn = document.getElementById('open-svg-export-btn');
    const closeBtn = document.getElementById('close-svg-export-btn');
    const dataEl = document.getElementById('kalender-export-data');
    if (!modal || !openBtn || !dataEl) return;

    const exportData = JSON.parse(dataEl.textContent || '{"reports":[],"examWeeks":[]}');
    const startInput = document.getElementById('svg-start');
    const endInput = document.getElementById('svg-end');
    const paperSelect = document.getElementById('svg-paper');
    const customWidthWrap = document.getElementById('svg-custom-width-wrap');
    const customWidthInput = document.getElementById('svg-custom-width');
    const orientSelect = document.getElementById('svg-orient');
    const marginLeftInput = document.getElementById('svg-margin-left');
    const marginRightInput = document.getElementById('svg-margin-right');
    const colsInput = document.getElementById('svg-cols');
    const previewWrap = document.getElementById('svg-preview-wrap');
    const statusEl = document.getElementById('svg-export-status');
    const copyBtn = document.getElementById('copy-svg-btn');
    const downloadBtn = document.getElementById('download-svg-btn');

    const PAPER_MM = {
        A4: [210, 297],
        F4: [215, 330],
        Letter: [216, 279],
        Legal: [216, 356],
        A5: [148, 210],
    };

    const BULAN_ID = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
    const fmtDateId = (ymd) => {
        const [y, m, d] = ymd.split('-').map(Number);
        return `${d} ${BULAN_ID[(m || 1) - 1] || m} ${y}`;
    };
    const fmtPct = (num) => {
        const rounded = Math.round(num * 100) / 100;
        return String(rounded).replace('.', ',');
    };
    const escXml = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    const getPaperWidthPx = () => {
        const p = paperSelect.value;
        const orient = orientSelect.value;
        let wMm = 210;
        if (p === 'Custom') {
            wMm = Math.max(80, Math.min(600, Number(customWidthInput.value) || 210));
        } else {
            const dims = PAPER_MM[p] || [210, 297];
            wMm = orient === 'landscape' ? Math.max(dims[0], dims[1]) : Math.min(dims[0], dims[1]);
        }
        const marginLeftMm = Math.max(0, Math.min(80, Number(marginLeftInput.value) || 0));
        const marginRightMm = Math.max(0, Math.min(80, Number(marginRightInput.value) || 0));
        const printableMm = Math.max(40, wMm - marginLeftMm - marginRightMm);
        return Math.round(printableMm * 3.7795);
    };

    const buildWeeklyRecapSvg = () => {
        const startStr = startInput.value;
        const endStr = endInput.value;
        if (!startStr || !endStr || startStr > endStr) {
            return '<svg xmlns="http://www.w3.org/2000/svg" width="520" height="80"><rect width="100%" height="100%" fill="#fff"/><text x="16" y="45" font-family="serif" font-size="16" fill="#dc2626">Rentang tanggal tidak valid.</text></svg>';
        }

        const startMs = Date.parse(startStr + 'T00:00:00Z');
        const endMs = Date.parse(endStr + 'T00:00:00Z');
        const totalDays = Math.floor((endMs - startMs) / 86400000) + 1;
        const fullWeeks = Math.floor(totalDays / 7);
        const remDays = totalDays % 7;
        const weekCount = Math.max(1, Math.ceil(totalDays / 7));

        const weeks = [];
        for (let i = 0; i < weekCount; i++) {
            const wStartMs = startMs + i * 7 * 86400000;
            const wEndMs = Math.min(endMs, wStartMs + 6 * 86400000);
            const wStart = new Date(wStartMs).toISOString().slice(0, 10);
            const wEnd = new Date(wEndMs).toISOString().slice(0, 10);
            const isExam = (exportData.examWeeks || []).some(ew => !(wEnd < ew.week_start || wStart > ew.week_end));
            weeks.push({ num: i + 1, start: wStart, end: wEnd, isExam, ikhwan: false, akhwat: false });
        }

        for (const r of (exportData.reports || [])) {
            if (r.tanggal < startStr || r.tanggal > endStr) continue;
            const rMs = Date.parse(r.tanggal + 'T00:00:00Z');
            const idx = Math.floor((rMs - startMs) / (7 * 86400000));
            if (idx >= 0 && idx < weeks.length) {
                if (r.gender === 'Ikhwan') weeks[idx].ikhwan = true;
                else if (r.gender === 'Akhwat') weeks[idx].akhwat = true;
            }
        }

        const svgW = getPaperWidthPx();
        const padX = 20;
        const innerW = svgW - padX * 2;
        const manualCols = Number(colsInput.value) || 0;
        const cols = manualCols > 0 ? Math.min(weekCount, manualCols) : Math.max(7, Math.min(weekCount, Math.floor(innerW / 32)));
        const cellW = Math.floor(innerW / cols);
        const tableW = cellW * cols;
        const cellH = 44;
        const rowsPerGroup = Math.ceil(weekCount / cols);
        const examCount = weeks.filter(w => w.isExam).length;
        const effectiveWeeks = Math.max(1, weekCount - examCount);

        const renderSection = (title, key, startY) => {
            let y = startY;
            let out = `<text x="${padX}" y="${y}" font-family="Times New Roman, Georgia, serif" font-size="15" fill="#111">${escXml(title)}</text>`;
            y += 10;
            let oCount = 0;

            for (let r = 0; r < rowsPerGroup; r++) {
                const rowY = y + r * cellH;
                for (let c = 0; c < cols; c++) {
                    const idx = r * cols + c;
                    if (idx >= weekCount) break;
                    const w = weeks[idx];
                    const hasReport = !!w[key];
                    if (hasReport) oCount++;
                    const x = padX + c * cellW;
                    const color = w.isExam ? '#dc2626' : '#111111';
                    out += `<rect x="${x}" y="${rowY}" width="${cellW}" height="${cellH}" fill="#ffffff" stroke="#111111" stroke-width="1"/>`;
                    out += `<text x="${x + cellW / 2}" y="${rowY + 16}" text-anchor="middle" font-family="Times New Roman, Georgia, serif" font-size="13" fill="${color}">${w.num}</text>`;
                    out += `<text x="${x + cellW / 2}" y="${rowY + 35}" text-anchor="middle" font-family="Times New Roman, Georgia, serif" font-size="14" fill="${color}">${hasReport ? 'O' : 'X'}</text>`;
                }
            }

            y += rowsPerGroup * cellH + 20;
            const pct = Math.min(100, (oCount / effectiveWeeks) * 100);
            out += `<text x="${padX}" y="${y}" font-family="Times New Roman, Georgia, serif" font-size="14" fill="#111">Jumlah O = ${oCount} dari ${effectiveWeeks}</text>`;
            y += 20;
            out += `<text x="${padX}" y="${y}" font-family="Times New Roman, Georgia, serif" font-size="14" fill="#111">Persentase keberhasilan = ${oCount}/${effectiveWeeks}*100 = <tspan font-weight="bold">${fmtPct(pct)}%</tspan></text>`;
            return { svg: out, nextY: y + 26, pct };
        };

        const durLabel = remDays > 0 ? `(~${fullWeeks} minggu lebih ${remDays} hari)` : `(${fullWeeks} minggu)`;
        let curY = 28;
        let body = `<text x="${padX}" y="${curY}" font-family="Times New Roman, Georgia, serif" font-size="16" font-weight="bold" fill="#111">Terealisasi</text>`;
        curY += 24;
        body += `<text x="${padX}" y="${curY}" font-family="Times New Roman, Georgia, serif" font-size="14" fill="#111">Dari ${escXml(fmtDateId(startStr))} – ${escXml(fmtDateId(endStr))} ${escXml(durLabel)}</text>`;
        curY += 26;

        const ikhwanRes = renderSection('Di Ikhwan,', 'ikhwan', curY);
        body += ikhwanRes.svg;
        const akhwatRes = renderSection('Di Akhwat,', 'akhwat', ikhwanRes.nextY);
        body += akhwatRes.svg;

        const avg = (ikhwanRes.pct + akhwatRes.pct) / 2;
        const avgY = akhwatRes.nextY - 4;
        body += `<text x="${padX}" y="${avgY}" font-family="Times New Roman, Georgia, serif" font-size="14" fill="#111">Rerata = (${fmtPct(ikhwanRes.pct)}+${fmtPct(akhwatRes.pct)})/2 = <tspan font-weight="bold">${fmtPct(avg)}%</tspan></text>`;

        let endY = avgY;
        const calUrl = String(exportData.calendarUrl || '');
        if (calUrl !== '') {
            endY += 22;
            body += `<a href="${escXml(calUrl)}" target="_blank"><text x="${padX}" y="${endY}" font-family="Times New Roman, Georgia, serif" font-size="12" fill="#111" text-decoration="none">Kalender Mingguan: ${escXml(calUrl)}</text></a>`;
        }

        const svgH = endY + 22;
        const finalW = Math.max(svgW, tableW + padX * 2);
        return `<svg xmlns="http://www.w3.org/2000/svg" width="${finalW}" height="${svgH}" viewBox="0 0 ${finalW} ${svgH}"><rect width="100%" height="100%" fill="#ffffff"/>${body}</svg>`;
    };

    const refreshPreview = () => {
        customWidthWrap.style.display = paperSelect.value === 'Custom' ? '' : 'none';
        previewWrap.innerHTML = buildWeeklyRecapSvg();
    };

    openBtn.addEventListener('click', () => {
        statusEl.textContent = '';
        refreshPreview();
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
    });
    closeBtn.addEventListener('click', () => {
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
    });
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeBtn.click();
    });

    [startInput, endInput, paperSelect, customWidthInput, orientSelect, marginLeftInput, marginRightInput, colsInput].forEach(el => {
        el.addEventListener('input', refreshPreview);
        el.addEventListener('change', refreshPreview);
    });

    copyBtn.addEventListener('click', async () => {
        const svgText = buildWeeklyRecapSvg();
        if (typeof ClipboardItem === 'undefined' || !navigator.clipboard || !navigator.clipboard.write) {
            statusEl.textContent = 'Browser tidak mendukung salin gambar ke clipboard. Gunakan tombol Unduh File (.svg).';
            return;
        }
        try {
            const svgBlob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
            const svgUrl = URL.createObjectURL(svgBlob);
            const img = new Image();
            await new Promise((resolve, reject) => {
                img.onload = resolve;
                img.onerror = reject;
                img.src = svgUrl;
            });
            const scale = 2;
            const canvas = document.createElement('canvas');
            canvas.width = Math.max(1, (img.naturalWidth || 800) * scale);
            canvas.height = Math.max(1, (img.naturalHeight || 400) * scale);
            const ctx = canvas.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.scale(scale, scale);
            ctx.drawImage(img, 0, 0);
            URL.revokeObjectURL(svgUrl);

            const pngBlob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png'));
            if (!pngBlob) throw new Error('Gagal membuat gambar PNG.');
            await navigator.clipboard.write([new ClipboardItem({ 'image/png': pngBlob })]);
            statusEl.textContent = 'Gambar berhasil disalin ke clipboard.';
        } catch (err) {
            statusEl.textContent = 'Gagal menyalin gambar ke clipboard. Silakan gunakan tombol Unduh File (.svg).';
        }
    });

    downloadBtn.addEventListener('click', () => {
        const svgText = buildWeeklyRecapSvg();
        const blob = new Blob([svgText], { type: 'image/svg+xml;charset=utf-8' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `rekap-mingguan-${startInput.value || 'awal'}-sd-${endInput.value || 'akhir'}.svg`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        statusEl.textContent = 'File SVG berhasil diunduh.';
    });
});
</script>
</body>
</html>
