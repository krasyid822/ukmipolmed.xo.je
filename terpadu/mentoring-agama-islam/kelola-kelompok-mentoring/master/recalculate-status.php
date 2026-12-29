<?php
/**
 * Skrip sekali jalan (CLI & Web Admin) untuk menghitung ulang status keaktifan mentee
 * berdasarkan riwayat laporan sebenarnya (ReportRepository), serta menyinkronkan
 * status tim & mentor (MasterData::syncInactivityWarnings).
 *
 * Penggunaan CLI:
 *   php master/recalculate-status.php            (mode dry-run, hanya pratinjau)
 *   php master/recalculate-status.php --apply    (terapkan dan simpan perubahan)
 *
 * Penggunaan Production (Browser, wajib login admin):
 *   Buka /terpadu/mai/mentoring/master/recalculate-status
 *   - GET  : pratinjau (dry-run)
 *   - POST : terapkan perubahan (dilindungi CSRF)
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\MasterData;
use Mentoring\ReportRepository;

$isCli = (PHP_SAPI === 'cli');

if (!$isCli) {
    AdminAuth::guard();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403).',
            'subdesc' => 'Muat ulang halaman ini lalu coba tekan tombol Terapkan lagi.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => './', 'style' => 'primary']],
        ]);
    }
    $apply = ($_SERVER['REQUEST_METHOD'] === 'POST');
} else {
    $apply = in_array('--apply', $argv ?? [], true);
}

$computeRecalc = static function (): array {
    $master = MasterData::loadAll();
    $mentees = $master['mentees'] ?? [];
    if (!is_array($mentees) || $mentees === []) {
        return ['total_reports' => 0, 'loaded' => 0, 'failed' => 0, 'warnings' => [], 'changes' => []];
    }

    $normName = static function (string $name): string {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? '');
    };

    $idByTeamAndName = [];
    $idByNameOnly = [];
    $nameCount = [];
    $state = [];

    foreach ($mentees as $me) {
        if (!is_array($me) || empty($me['id'])) {
            continue;
        }
        $id = (string)$me['id'];
        $tid = (string)($me['tim_id'] ?? '');
        $nKey = $normName((string)($me['nama_lengkap'] ?? ''));

        if ($nKey !== '') {
            $idByTeamAndName[$tid . '|' . $nKey] = $id;
            $nameCount[$nKey] = ($nameCount[$nKey] ?? 0) + 1;
            $idByNameOnly[$nKey] = $id;
        }

        $state[$id] = [
            'status_keaktifan' => 'Belum Terukur',
            'consecutive_absent' => 0,
            'consecutive_present' => 0,
            'tidak_jelas_kabarnya' => false,
            'tidak_jelas_report_id' => null,
            'seen_reports' => 0,
        ];
    }

    $summaries = ReportRepository::summaries();
    usort($summaries, static function (array $a, array $b): int {
        $dateA = (string)($a['tanggal'] !== '' ? $a['tanggal'] : substr((string)$a['created_at'], 0, 10));
        $dateB = (string)($b['tanggal'] !== '' ? $b['tanggal'] : substr((string)$b['created_at'], 0, 10));
        return strcmp($dateA, $dateB) ?: strcmp((string)$a['created_at'], (string)$b['created_at']);
    });

    $loadedCount = 0;
    $failedCount = 0;
    $warnings = [];

    foreach ($summaries as $s) {
        $reportId = (string)($s['id'] ?? '');
        if ($reportId === '') {
            continue;
        }

        $report = ReportRepository::load($reportId);
        if (!is_array($report)) {
            $failedCount++;
            $warnings[] = "Gagal memuat laporan: {$reportId}";
            continue;
        }
        $loadedCount++;

        $timId = (string)($report['tim_id'] ?? ($s['tim_id'] ?? ''));
        $resolveMenteeId = static function (string $name) use ($timId, $normName, $idByTeamAndName, $idByNameOnly, $nameCount): ?string {
            $nKey = $normName($name);
            if ($nKey === '') {
                return null;
            }
            $teamKey = $timId . '|' . $nKey;
            if (isset($idByTeamAndName[$teamKey])) {
                return $idByTeamAndName[$teamKey];
            }
            if (($nameCount[$nKey] ?? 0) === 1 && isset($idByNameOnly[$nKey])) {
                return $idByNameOnly[$nKey];
            }
            return null;
        };

        $tidakJelasSet = [];
        foreach ((array)($report['tidak_jelas_kabarnya'] ?? []) as $nm) {
            if (!is_string($nm)) {
                continue;
            }
            $mId = $resolveMenteeId($nm);
            if ($mId !== null) {
                $tidakJelasSet[$mId] = true;
            }
        }

        $attendanceById = [];
        foreach ((array)($report['hadir'] ?? []) as $nm) {
            if (!is_string($nm)) {
                continue;
            }
            $mId = $resolveMenteeId($nm);
            if ($mId !== null) {
                $attendanceById[$mId] = 'Hadir';
            }
        }
        foreach ((array)($report['izin'] ?? []) as $nm) {
            if (!is_string($nm)) {
                continue;
            }
            $mId = $resolveMenteeId($nm);
            if ($mId !== null) {
                $attendanceById[$mId] = 'Izin';
            }
        }
        foreach ((array)($report['absen'] ?? []) as $nm) {
            if (!is_string($nm)) {
                continue;
            }
            $mId = $resolveMenteeId($nm);
            if ($mId !== null) {
                $attendanceById[$mId] = 'Absen';
            }
        }

        foreach ($attendanceById as $mId => $status) {
            $st = &$state[$mId];
            $st['seen_reports']++;
            $tidakJelas = ($status === 'Absen') && !empty($tidakJelasSet[$mId]);

            $previousStatus = $st['status_keaktifan'];
            $consecutiveAbsent = $st['consecutive_absent'];
            $consecutivePresent = $st['consecutive_present'];

            if ($tidakJelas) {
                $newStatus = 'Tidak Aktif';
                $newFlag = true;
                $consecutiveAbsent++;
                $consecutivePresent = 0;
            } elseif ($status === 'Absen') {
                $consecutiveAbsent++;
                $consecutivePresent = 0;
                $newFlag = false;
                if ($previousStatus === 'Tidak Aktif') {
                    $newStatus = 'Tidak Aktif';
                } else {
                    $newStatus = ($consecutiveAbsent >= 3) ? 'Peringatan' : $previousStatus;
                }
            } else {
                $consecutiveAbsent = 0;
                $newFlag = false;
                if ($previousStatus === 'Tidak Aktif') {
                    $newStatus = 'Peringatan';
                    $consecutivePresent = 1;
                } elseif ($previousStatus === 'Peringatan') {
                    $consecutivePresent++;
                    if ($consecutivePresent >= 2) {
                        $newStatus = 'Aktif';
                        $consecutivePresent = 0;
                    } else {
                        $newStatus = 'Peringatan';
                    }
                } else {
                    $newStatus = 'Aktif';
                    $consecutivePresent = 0;
                }
            }

            $st['status_keaktifan'] = $newStatus;
            $st['consecutive_absent'] = $consecutiveAbsent;
            $st['consecutive_present'] = $consecutivePresent;
            $st['tidak_jelas_kabarnya'] = $newFlag;
            $st['tidak_jelas_report_id'] = $newFlag ? $reportId : null;
            unset($st);
        }
    }

    $changes = [];
    foreach ($mentees as $me) {
        if (!is_array($me) || empty($me['id'])) {
            continue;
        }
        $id = (string)$me['id'];
        if (!isset($state[$id]) || $state[$id]['seen_reports'] === 0) {
            continue;
        }
        $new = $state[$id];
        $oldStatus = (string)($me['status_keaktifan'] ?? 'Aktif');
        $oldAbsent = (int)($me['consecutive_absent'] ?? 0);
        $oldPresent = (int)($me['consecutive_present'] ?? 0);
        $oldFlag = !empty($me['tidak_jelas_kabarnya']);

        if (
            $oldStatus !== $new['status_keaktifan']
            || $oldAbsent !== $new['consecutive_absent']
            || $oldPresent !== $new['consecutive_present']
            || $oldFlag !== $new['tidak_jelas_kabarnya']
        ) {
            $changes[$id] = [
                'nama' => (string)($me['nama_lengkap'] ?? $id),
                'old' => "{$oldStatus} (absen={$oldAbsent}, hadir_pulih={$oldPresent}, tidak_jelas=" . ($oldFlag ? 'ya' : 'tidak') . ')',
                'new' => "{$new['status_keaktifan']} (absen={$new['consecutive_absent']}, hadir_pulih={$new['consecutive_present']}, tidak_jelas=" . ($new['tidak_jelas_kabarnya'] ? 'ya' : 'tidak') . ')',
                'data' => $new,
            ];
        }
    }

    return [
        'total_reports' => count($summaries),
        'loaded' => $loadedCount,
        'failed' => $failedCount,
        'warnings' => $warnings,
        'changes' => $changes,
    ];
};

$reportData = $computeRecalc();
$changes = $reportData['changes'];
$applyError = null;
$syncResult = null;
$applied = false;

if ($apply) {
    if ($changes !== []) {
        $res = MasterData::transaction(static function (array $m) use ($changes): array {
            foreach ($m['mentees'] as $idx => $me) {
                if (!is_array($me) || empty($me['id'])) {
                    continue;
                }
                $id = (string)$me['id'];
                if (!isset($changes[$id])) {
                    continue;
                }
                $d = $changes[$id]['data'];
                $m['mentees'][$idx]['status_keaktifan'] = $d['status_keaktifan'];
                $m['mentees'][$idx]['consecutive_absent'] = $d['consecutive_absent'];
                $m['mentees'][$idx]['consecutive_present'] = $d['consecutive_present'];
                $m['mentees'][$idx]['tidak_jelas_kabarnya'] = $d['tidak_jelas_kabarnya'];
                if ($d['tidak_jelas_kabarnya'] && $d['tidak_jelas_report_id'] !== null) {
                    $m['mentees'][$idx]['tidak_jelas_report_id'] = $d['tidak_jelas_report_id'];
                } else {
                    unset($m['mentees'][$idx]['tidak_jelas_report_id']);
                }
                unset($m['mentees'][$idx]['status_manual'], $m['mentees'][$idx]['status_reason']);
            }
            return $m;
        }, 'recalculate_status');

        if (!$res['ok']) {
            $applyError = (string)($res['error'] ?? 'unknown');
        } else {
            $applied = true;
        }
    } else {
        $applied = true;
    }

    if ($applyError === null) {
        $syncResult = MasterData::syncInactivityWarnings(null, true);
        if (!$syncResult['ok']) {
            $applyError = (string)($syncResult['error'] ?? 'syncInactivityWarnings gagal');
        }
    }
}

if ($isCli) {
    echo $apply ? "[MODE: APPLY — perubahan akan disimpan]\n" : "[MODE: DRY-RUN — hanya pratinjau, gunakan --apply untuk menyimpan]\n";
    echo 'Total laporan ditemukan: ' . $reportData['total_reports'] . "\n";
    foreach ($reportData['warnings'] as $w) {
        echo "  [WARN] {$w}\n";
    }
    echo "Laporan berhasil dimuat: {$reportData['loaded']}, gagal: {$reportData['failed']}\n\n";

    if ($changes === []) {
        echo "Tidak ada perubahan status mentee yang diperlukan.\n";
    } else {
        echo 'Mentee yang akan berubah (' . count($changes) . "):\n";
        foreach ($changes as $id => $c) {
            echo "  - [{$id}] {$c['nama']}\n";
            echo "      lama: {$c['old']}\n";
            echo "      baru: {$c['new']}\n";
        }
    }

    if (!$apply) {
        echo "\nDry-run selesai. Jalankan dengan --apply untuk menyimpan perubahan.\n";
        exit(0);
    }

    if ($applyError !== null) {
        echo "\n[ERROR] {$applyError}\n";
        exit(1);
    }

    echo "\n[OK] Perubahan mentee berhasil disimpan.\n";
    if (is_array($syncResult)) {
        echo '[OK] syncInactivityWarnings selesai. ';
        echo 'teams_warned=' . count($syncResult['teams_warned'])
            . ', teams_restored=' . count($syncResult['teams_restored'])
            . ', mentors_warned=' . count($syncResult['mentors_warned'])
            . ', mentors_restored=' . count($syncResult['mentors_restored']) . "\n";
    }
    exit(0);
}

$h = static function (string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hitung Ulang Status Mentoring</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 24px; }
        .wrap { max-width: 960px; margin: 0 auto; background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 24px; }
        h1 { margin: 0 0 8px; font-size: 1.35rem; }
        .meta { color: #94a3b8; font-size: 0.9rem; margin-bottom: 18px; }
        .alert { padding: 12px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 0.92rem; }
        .alert-ok { background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; }
        .alert-err { background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; }
        .alert-warn { background: rgba(245,158,11,0.15); border: 1px solid rgba(245,158,11,0.4); color: #fcd34d; }
        table { width: 100%; border-collapse: collapse; margin: 16px 0; font-size: 0.88rem; }
        th, td { text-align: left; padding: 10px 12px; border-bottom: 1px solid #334155; vertical-align: top; }
        th { color: #94a3b8; font-weight: 600; }
        .actions { display: flex; gap: 10px; align-items: center; margin-top: 18px; flex-wrap: wrap; }
        .btn { display: inline-block; padding: 10px 18px; border-radius: 8px; border: 1px solid transparent; font-size: 0.92rem; font-weight: 600; cursor: pointer; text-decoration: none; }
        .btn-primary { background: #2563eb; color: #fff; }
        .btn-secondary { background: transparent; border-color: #475569; color: #e2e8f0; }
    </style>
</head>
<body>
<div class="wrap">
    <h1>Hitung Ulang Status Mentoring</h1>
    <div class="meta">
        Total laporan: <strong><?= (int)$reportData['total_reports'] ?></strong> |
        Berhasil dimuat: <strong><?= (int)$reportData['loaded'] ?></strong> |
        Gagal: <strong><?= (int)$reportData['failed'] ?></strong>
    </div>

    <?php if ($applyError !== null): ?>
        <div class="alert alert-err">Gagal menerapkan perubahan: <?= $h($applyError) ?></div>
    <?php elseif ($applied && is_array($syncResult)): ?>
        <div class="alert alert-ok">
            Berhasil diperbarui dan disinkronkan.
            (teams_warned=<?= count($syncResult['teams_warned']) ?>,
            teams_restored=<?= count($syncResult['teams_restored']) ?>,
            mentors_warned=<?= count($syncResult['mentors_warned']) ?>,
            mentors_restored=<?= count($syncResult['mentors_restored']) ?>)
        </div>
    <?php else: ?>
        <div class="alert alert-warn">
            Mode pratinjau (<strong>dry-run</strong>). Belum ada data yang diubah.
        </div>
    <?php endif; ?>

    <?php if ($changes === []): ?>
        <p>Tidak ada perubahan status mentee yang diperlukan.</p>
    <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Nama Mentee</th>
                    <th>Status Lama</th>
                    <th>Status Baru</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($changes as $id => $c): ?>
                    <tr>
                        <td><code><?= $h($id) ?></code></td>
                        <td><?= $h($c['nama']) ?></td>
                        <td><?= $h($c['old']) ?></td>
                        <td><strong><?= $h($c['new']) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="actions">
        <?php if (!$applied): ?>
            <form method="POST" action="" style="margin:0;">
                <input type="hidden" name="_csrf" value="<?= $h(AdminAuth::csrfToken()) ?>">
                <button type="submit" class="btn btn-primary">Terapkan Perubahan &amp; Sinkronkan</button>
            </form>
        <?php endif; ?>
        <a href="./" class="btn btn-secondary">&larr; Kembali ke Data Master</a>
    </div>
</div>
</body>
</html>
