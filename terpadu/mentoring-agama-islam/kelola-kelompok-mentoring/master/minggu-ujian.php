<?php
/**
 * master/minggu-ujian.php — Subhalaman Pengaturan Minggu Ujian (Masa Tangguh Mentoring)
 * Mendukung penambahan beberapa minggu ujian sekaligus.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\ExamWeeks;

AdminAuth::guard();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    AdminAuth::csrfToken();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');

$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));
$listUrl = $basePath . '?tab=tab-laporan';
$pageUrl = $basePath . 'minggu-ujian';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Minggu Ujian lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Minggu Ujian', 'href' => $pageUrl, 'style' => 'primary']],
        ]);
    }

    $action = (string)($_POST['action'] ?? '');
    if ($action === 'add_exam_weeks') {
        $dates = $_POST['exam_dates'] ?? [];
        $labels = $_POST['exam_labels'] ?? [];
        if (!is_array($dates)) {
            $dates = [$dates];
        }
        if (!is_array($labels)) {
            $labels = [$labels];
        }

        $savedCount = 0;
        try {
            foreach ($dates as $idx => $rawDate) {
                $dateStr = trim((string)$rawDate);
                if ($dateStr === '') {
                    continue;
                }
                $labelStr = trim((string)($labels[$idx] ?? ''));
                ExamWeeks::add($dateStr, $labelStr);
                $savedCount++;
            }
            if ($savedCount === 0) {
                header('Location: ' . $pageUrl . '?error=' . urlencode('Pilih minimal satu tanggal minggu ujian.'), true, 303);
            } else {
                header('Location: ' . $pageUrl . '?msg=added&count=' . $savedCount, true, 303);
            }
        } catch (\Throwable $e) {
            header('Location: ' . $pageUrl . '?error=' . urlencode($e->getMessage()), true, 303);
        }
        exit;
    }

    if ($action === 'delete_exam_week') {
        $examId = trim((string)($_POST['exam_id'] ?? ''));
        ExamWeeks::remove($examId);
        header('Location: ' . $pageUrl . '?msg=deleted', true, 303);
        exit;
    }
}

$examWeeks = ExamWeeks::all();
$msg = (string)($_GET['msg'] ?? '');
$count = max(1, (int)($_GET['count'] ?? 1));
$flashMessage = match ($msg) {
    'added' => $count . ' minggu ujian berhasil ditandai sebagai masa tangguh mentoring.',
    'deleted' => 'Minggu ujian berhasil dihapus.',
    default => '',
};
$errorMessage = trim((string)($_GET['error'] ?? ''));
$csrfToken = AdminAuth::csrfToken();
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Minggu Ujian (Masa Tangguh) — Mentoring MAI</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=23">
    <style>
        .exam-rows { display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px; }
        .exam-row {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            align-items: flex-end;
            padding: 10px;
            background: #0b1120;
            border: 1px solid #1e293b;
            border-radius: 8px;
        }
        .exam-field { display: flex; flex-direction: column; gap: 5px; flex: 1 1 180px; }
        .exam-field label { font-size: 0.75rem; font-weight: 700; color: #94a3b8; text-transform: uppercase; }
        .exam-field input {
            min-height: 40px;
            padding: 8px 10px;
            background: var(--input-bg);
            border: 1px solid var(--input-border);
            border-radius: 8px;
            color: var(--text-main);
            font-family: inherit;
        }
        .exam-actions { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .exam-list { display: flex; flex-direction: column; gap: 8px; margin-top: 12px; }
        .exam-item {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 12px;
            background: #0b1120;
            border: 1px solid #1e293b;
            border-radius: 8px;
        }
        .alert-ok { padding: 10px 14px; border-radius: 8px; background: rgba(16,185,129,0.14); border: 1px solid rgba(16,185,129,0.4); color: #6ee7b7; margin-bottom: 14px; font-size: 0.88rem; }
        .alert-err { padding: 10px 14px; border-radius: 8px; background: rgba(239,68,68,0.14); border: 1px solid rgba(239,68,68,0.4); color: #fca5a5; margin-bottom: 14px; font-size: 0.88rem; }

        [data-theme="light"] .exam-row,
        [data-theme="light"] .exam-item {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.14);
        }
        [data-theme="light"] .exam-field label {
            color: #52615a;
        }
        [data-theme="light"] .alert-ok {
            background: rgba(22, 163, 74, 0.1);
            border-color: rgba(22, 163, 74, 0.35);
            color: #15803d;
        }
        [data-theme="light"] .alert-err {
            background: rgba(220, 38, 38, 0.08);
            border-color: rgba(220, 38, 38, 0.32);
            color: #b91c1c;
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container" style="max-width: 780px;">
    <header class="page-header">
        <h1 class="page-title">Minggu Ujian (Masa Tangguh Mentoring)</h1>
        <p class="page-subtitle">Pekan yang ditandai tidak dihitung sebagai pertimbangan keaktifan dan otomatis terhubung ke Kalender Mingguan Publik serta tabel ekspor vektor.</p>
        <div class="subpage-back">
            <a href="<?= $h($listUrl) ?>">&larr; Kembali ke Kelola Laporan</a>
        </div>
    </header>

    <?php if ($flashMessage !== ''): ?>
        <div class="alert-ok"><?= $h($flashMessage) ?></div>
    <?php endif; ?>
    <?php if ($errorMessage !== ''): ?>
        <div class="alert-err"><?= $h($errorMessage) ?></div>
    <?php endif; ?>

    <div class="card">
        <h3 class="card-title">Tambah Minggu Ujian</h3>
        <form method="post" action="" id="exam-weeks-form">
            <input type="hidden" name="_csrf" value="<?= $h($csrfToken) ?>">
            <input type="hidden" name="action" value="add_exam_weeks">

            <div class="exam-rows" id="exam-rows">
                <div class="exam-row">
                    <div class="exam-field">
                        <label>Tanggal di Pekan Ujian</label>
                        <input type="date" name="exam_dates[]" required>
                    </div>
                    <div class="exam-field" style="flex: 2 1 220px;">
                        <label>Keterangan (Opsional)</label>
                        <input type="text" name="exam_labels[]" maxlength="60" placeholder="Contoh: UTS Semester Ganjil">
                    </div>
                    <button type="button" class="btn-cancel remove-row-btn" style="min-height: 40px; padding: 8px 12px; display: none;">Hapus</button>
                </div>
            </div>

            <div class="exam-actions">
                <button type="button" class="btn-cancel" id="add-exam-row-btn" style="min-height: 40px; padding: 8px 14px;">+ Tambah Baris</button>
                <button type="submit" class="btn-action" style="width: auto; min-height: 40px; padding: 8px 18px;">Simpan Minggu Ujian</button>
            </div>
        </form>
    </div>

    <div class="card" style="margin-top: 16px;">
        <h3 class="card-title">Daftar Minggu Ujian Tersimpan (<?= count($examWeeks) ?>)</h3>
        <?php if ($examWeeks === []): ?>
            <div style="font-size: 0.88rem; color: var(--text-muted);">Belum ada minggu ujian yang ditandai.</div>
        <?php else: ?>
            <div class="exam-list">
                <?php foreach ($examWeeks as $ew): ?>
                    <div class="exam-item">
                        <div>
                            <div style="font-weight: 700; font-size: 0.9rem; color: #f8fafc;"><?= $h($ew['label']) ?></div>
                            <div style="font-size: 0.8rem; color: #94a3b8;"><?= $h($ew['week_start']) ?> s.d. <?= $h($ew['week_end']) ?></div>
                        </div>
                        <button type="button"
                                class="btn-cancel delete-exam-btn"
                                data-id="<?= $h($ew['id']) ?>"
                                data-range="<?= $h($ew['week_start'] . ' s.d. ' . $ew['week_end']) ?>"
                                style="min-height: 34px; padding: 5px 12px; font-size: 0.8rem;">Hapus</button>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal-overlay" id="delete-exam-modal" aria-hidden="true">
    <div class="modal" role="dialog" aria-modal="true" style="max-width: 420px;">
        <div class="modal-header">
            <h3 class="modal-title">Hapus Minggu Ujian</h3>
            <button type="button" class="modal-close" id="close-delete-modal">&times;</button>
        </div>
        <div class="modal-body">
            <p id="delete-modal-text" style="font-size: 0.9rem; color: var(--text-main); margin-bottom: 16px;"></p>
            <form method="post" action="" style="display: flex; gap: 10px; justify-content: flex-end;">
                <input type="hidden" name="_csrf" value="<?= $h($csrfToken) ?>">
                <input type="hidden" name="action" value="delete_exam_week">
                <input type="hidden" name="exam_id" id="delete-exam-id" value="">
                <button type="button" class="btn-cancel" id="cancel-delete-modal">Batal</button>
                <button type="submit" class="btn-action" style="width: auto; background: #dc2626;">Hapus</button>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const rowsWrap = document.getElementById('exam-rows');
    const addBtn = document.getElementById('add-exam-row-btn');

    const syncRemoveButtons = () => {
        const rows = rowsWrap.querySelectorAll('.exam-row');
        rows.forEach(row => {
            const btn = row.querySelector('.remove-row-btn');
            if (btn) btn.style.display = rows.length > 1 ? '' : 'none';
        });
    };

    if (addBtn && rowsWrap) {
        addBtn.addEventListener('click', () => {
            const first = rowsWrap.querySelector('.exam-row');
            if (!first) return;
            const clone = first.cloneNode(true);
            clone.querySelectorAll('input').forEach(inp => { inp.value = ''; });
            rowsWrap.appendChild(clone);
            syncRemoveButtons();
        });

        rowsWrap.addEventListener('click', (e) => {
            const btn = e.target.closest('.remove-row-btn');
            if (!btn) return;
            const row = btn.closest('.exam-row');
            if (row && rowsWrap.querySelectorAll('.exam-row').length > 1) {
                row.remove();
                syncRemoveButtons();
            }
        });
    }

    const delModal = document.getElementById('delete-exam-modal');
    const delText = document.getElementById('delete-modal-text');
    const delIdInput = document.getElementById('delete-exam-id');
    const closeDel = () => {
        delModal.classList.remove('active');
        delModal.setAttribute('aria-hidden', 'true');
    };

    document.querySelectorAll('.delete-exam-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            delIdInput.value = btn.dataset.id || '';
            delText.textContent = `Hapus penandaan minggu ujian ${btn.dataset.range || ''}?`;
            delModal.classList.add('active');
            delModal.setAttribute('aria-hidden', 'false');
        });
    });

    document.getElementById('close-delete-modal')?.addEventListener('click', closeDel);
    document.getElementById('cancel-delete-modal')?.addEventListener('click', closeDel);
    delModal?.addEventListener('click', (e) => {
        if (e.target === delModal) closeDel();
    });
});
</script>
</body>
</html>
