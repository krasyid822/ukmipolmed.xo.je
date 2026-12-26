<?php
/**
 * edit-laporan.php — Halaman Edit Laporan Mentoring (Khusus Pengisi Laporan)
 * Perubahan dicatat oleh sistem ke edit_history (maks. 2 tingkat terakhir)
 * sehingga admin dapat melihat indikator dan field yang berubah.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\Biometric;
use Mentoring\ReportRepository;
use Mentoring\Storage;

Biometric::startSession();

$id = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));
if ($id === '') {
    ukmi_respond_error(400, false, [
        'headline' => 'ID Laporan Tidak Ditentukan',
        'message' => 'Parameter ID laporan tidak ditemukan pada URL. (400)',
        'subdesc' => 'Periksa kembali tautan laporan yang ingin diubah.',
        'actions' => [
            ['label' => 'Lihat Kalender Mingguan', 'href' => mentoring_base_path(__DIR__) . 'kalender', 'style' => 'primary'],
        ],
    ]);
}

$pointer = Storage::findPointer('laporan', $id);
$report = $pointer ? ReportRepository::load($id) : null;
if (!$pointer || !$report) {
    ukmi_respond_error(404, false, [
        'headline' => 'Laporan Tidak Ditemukan',
        'message' => 'Laporan dengan ID tersebut tidak ditemukan. (404)',
        'subdesc' => 'Periksa kembali tautan laporan Anda.',
        'actions' => [
            ['label' => 'Lihat Kalender Mingguan', 'href' => mentoring_base_path(__DIR__) . 'kalender', 'style' => 'primary'],
        ],
    ]);
}

$timId = (string)($report['tim_id'] ?? ($pointer['tim_id'] ?? ''));
$verified = Biometric::checkVerified($timId);
if (!$verified) {
    $cookieToken = Biometric::getDeviceCookie();
    if ($cookieToken !== '') {
        $verified = Biometric::verifyOfflineToken($cookieToken, $timId);
    }
}

$canEdit = false;
if ($verified) {
    $submittedBy = $report['submitted_by'] ?? ($pointer['submitted_by'] ?? null);
    if (is_array($submittedBy) && trim((string)($submittedBy['entity_id'] ?? '')) !== '') {
        $canEdit = ((string)($verified['entity_type'] ?? '') === (string)($submittedBy['entity_type'] ?? ''))
            && ((string)($verified['entity_id'] ?? '') === (string)($submittedBy['entity_id'] ?? ''));
    } else {
        $canEdit = Biometric::isTeamAllowedForEntity(
            (string)($verified['entity_type'] ?? ''),
            (string)($verified['entity_id'] ?? ''),
            $timId
        );
    }
}

if (!$canEdit) {
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Edit Ditolak',
        'message' => 'Halaman edit hanya dapat diakses oleh pengisi laporan ini. (403)',
        'subdesc' => 'Silakan verifikasi biometrik dengan akun pengisi laporan terlebih dahulu.',
        'actions' => [
            ['label' => 'Kembali ke Laporan', 'href' => mentoring_base_path(__DIR__) . 'view?id=' . rawurlencode($id), 'style' => 'primary'],
        ],
    ]);
}

$formError = '';
$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES);

$toLines = static function (array $list): string {
    return implode("\n", array_map('strval', $list));
};
$parseLines = static function (string $raw): array {
    $lines = preg_split('/\r?\n/', $raw) ?: [];
    $out = [];
    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed !== '') {
            $out[] = $trimmed;
        }
    }
    return $out;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tanggal = trim((string)($_POST['tanggal'] ?? $report['tanggal'] ?? date('Y-m-d')));
    $jamMulai = mb_substr(trim((string)($_POST['jam_mulai'] ?? '')), 0, 10) ?: '16:00';
    $jamSelesai = mb_substr(trim((string)($_POST['jam_selesai'] ?? '')), 0, 10) ?: '17:30';
    $tempat = mb_substr(trim((string)($_POST['tempat'] ?? '')), 0, 250);
    $tema = mb_substr(trim((string)($_POST['tema'] ?? '')), 0, 500);
    $catatanMode = (($_POST['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks';
    $catatanMentoring = $catatanMode === 'teks'
        ? mb_substr(trim((string)($_POST['catatan_mentoring'] ?? '')), 0, 50000)
        : '';
    $catatanLinks = [];
    $catatanPoin = [];

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $formError = 'Format tanggal tidak valid. Gunakan YYYY-MM-DD.';
    } elseif ($tempat === '' || $tema === '') {
        $formError = 'Tempat dan tema pertemuan wajib diisi.';
    } elseif ($catatanMode === 'link') {
        $parsedLinks = ReportRepository::normalizeCatatanLinks((string)($_POST['catatan_links'] ?? ''));
        if (empty($parsedLinks['ok'])) {
            $formError = (string)($parsedLinks['error'] ?? 'Link catatan tidak valid.');
        } else {
            $catatanLinks = $parsedLinks['links'];
        }
        if ($formError === '') {
            $parsedPoin = ReportRepository::normalizeCatatanPoin((string)($_POST['catatan_poin'] ?? ''));
            if (empty($parsedPoin['ok'])) {
                $formError = (string)($parsedPoin['error'] ?? 'Poin catatan tidak valid.');
            } else {
                $catatanPoin = $parsedPoin['points'];
            }
        }
    }

    if ($formError === '') {
        $updated = $report;
        $updated['tanggal'] = $tanggal;
        $updated['jam_mulai'] = $jamMulai;
        $updated['jam_selesai'] = $jamSelesai;
        $updated['tempat'] = $tempat;
        $updated['tema'] = $tema;
        $updated['mentor'] = trim((string)($_POST['mentor'] ?? ''));
        $updated['moderator'] = trim((string)($_POST['moderator'] ?? ''));
        $updated['tilawah'] = trim((string)($_POST['tilawah'] ?? ''));
        $updated['tadabbur_petugas'] = trim((string)($_POST['tadabbur_petugas'] ?? ''));
        $updated['tadabbur_surah_ayat'] = trim((string)($_POST['tadabbur_surah_ayat'] ?? ''));
        $updated['tadabbur_inti'] = trim((string)($_POST['tadabbur_inti'] ?? ''));
        $updated['kultum_petugas'] = trim((string)($_POST['kultum_petugas'] ?? ''));
        $updated['kultum_judul_inti'] = trim((string)($_POST['kultum_judul_inti'] ?? ''));
        $updated['doa_petugas'] = trim((string)($_POST['doa_petugas'] ?? ''));
        $updated['catatan_mode'] = $catatanMode;
        $updated['catatan_mentoring'] = $catatanMentoring;
        $updated['catatan_links'] = $catatanLinks;
        $updated['catatan_poin'] = $catatanPoin;
        $updated['hadir'] = $parseLines((string)($_POST['hadir'] ?? ''));
        $updated['izin'] = $parseLines((string)($_POST['izin'] ?? ''));
        $updated['absen'] = $parseLines((string)($_POST['absen'] ?? ''));
        $updated['tidak_jelas_kabarnya'] = $parseLines((string)($_POST['tidak_jelas_kabarnya'] ?? ''));
        $updated['updated_at'] = date('c');

        $editor = [
            'entity_type' => (string)($verified['entity_type'] ?? 'mentor'),
            'entity_id' => (string)($verified['entity_id'] ?? ''),
            'name' => (string)($verified['name'] ?? $verified['entity_name'] ?? $updated['mentor'] ?? 'Pengisi Laporan'),
        ];
        $updated = ReportRepository::appendEditHistory($report, $updated, $editor);

        if (ReportRepository::save($updated)) {
            header('Location: view?id=' . rawurlencode($id) . '&edited=1', true, 303);
            exit;
        }
        $formError = 'Gagal menyimpan perubahan laporan. Silakan coba lagi.';
    }
}

$catatanModeVal = ((string)($report['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks';
$catatanLinksText = ReportRepository::formatCatatanLinksForTextarea(is_array($report['catatan_links'] ?? null) ? $report['catatan_links'] : []);
$catatanPoinText = ReportRepository::formatCatatanPoinForTextarea(is_array($report['catatan_poin'] ?? null) ? $report['catatan_poin'] : []);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Laporan — <?= $h($report['nama_tim'] ?? '') ?> | MAI UKMI Polmed</title>
    <link rel="icon" type="image/jpeg" href="public/assets/img/favicon.jpeg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/assets/css/style.css?v=23">
    <style>
        .edit-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
        .edit-field { display: flex; flex-direction: column; gap: 6px; margin-bottom: 14px; }
        .edit-field label { font-size: 0.78rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #94a3b8; }
        .edit-field input, .edit-field select, .edit-field textarea {
            width: 100%; padding: 10px 12px; border-radius: 8px;
            background: var(--input-bg); border: 1px solid var(--input-border);
            color: var(--text-main); font-family: inherit; font-size: 0.92rem; box-sizing: border-box;
        }
        .edit-field textarea { min-height: 92px; resize: vertical; }
        .edit-note { font-size: 0.82rem; color: #94a3b8; margin-bottom: 14px; }
        .edit-error { background: rgba(220, 38, 38, 0.14); border: 1px solid rgba(248, 113, 113, 0.45); color: #fecaca; padding: 10px 14px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem; }
        .edit-actions { display: flex; gap: 10px; flex-wrap: wrap; justify-content: flex-end; margin-top: 8px; }
        @media (max-width: 640px) { .edit-grid { grid-template-columns: 1fr; } }
        [data-theme="light"] .card { background: #ffffff; border-color: rgba(34, 40, 37, 0.14); color: #1b2420; }
        [data-theme="light"] .edit-field label { color: #475569; }
        [data-theme="light"] .edit-field input, [data-theme="light"] .edit-field select, [data-theme="light"] .edit-field textarea { background: #f8faf9; border-color: rgba(34, 40, 37, 0.2); color: #1b2420; }
        [data-theme="light"] .edit-note { color: #475569; }
        [data-theme="light"] .edit-error { background: rgba(220, 38, 38, 0.08); border-color: rgba(220, 38, 38, 0.3); color: #991b1b; }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container">
    <header class="page-header">
        <h1 class="page-title">Edit Laporan Mentoring</h1>
        <p class="page-subtitle"><?= $h($report['nama_tim'] ?? '') ?> &bull; <?= $h($report['tanggal'] ?? '') ?></p>
        <div class="subpage-back">
            <a href="view?id=<?= $h(rawurlencode($id)) ?>">&laquo; Kembali ke Laporan</a>
        </div>
    </header>

    <div class="card">
        <p class="edit-note">Setiap perubahan yang Anda simpan akan tercatat oleh sistem dan dapat dilihat oleh admin.</p>
        <?php if ($formError !== ''): ?>
            <div class="edit-error"><?= $h($formError) ?></div>
        <?php endif; ?>

        <form method="post" action="edit-laporan?id=<?= $h(rawurlencode($id)) ?>">
            <input type="hidden" name="id" value="<?= $h($id) ?>">
            <div class="edit-grid">
                <div class="edit-field">
                    <label for="f-tanggal">Tanggal</label>
                    <input type="date" id="f-tanggal" name="tanggal" value="<?= $h($report['tanggal'] ?? '') ?>" required>
                </div>
                <div class="edit-field">
                    <label for="f-tempat">Tempat</label>
                    <input type="text" id="f-tempat" name="tempat" value="<?= $h($report['tempat'] ?? '') ?>" required>
                </div>
                <div class="edit-field">
                    <label for="f-jam-mulai">Jam Mulai</label>
                    <input type="time" id="f-jam-mulai" name="jam_mulai" value="<?= $h($report['jam_mulai'] ?? '16:00') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-jam-selesai">Jam Selesai</label>
                    <input type="time" id="f-jam-selesai" name="jam_selesai" value="<?= $h($report['jam_selesai'] ?? '17:30') ?>">
                </div>
            </div>

            <div class="edit-field">
                <label for="f-tema">Tema</label>
                <input type="text" id="f-tema" name="tema" value="<?= $h($report['tema'] ?? '') ?>" required>
            </div>

            <div class="edit-grid">
                <div class="edit-field">
                    <label for="f-mentor">Mentor</label>
                    <input type="text" id="f-mentor" name="mentor" value="<?= $h($report['mentor'] ?? '') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-moderator">Moderator</label>
                    <input type="text" id="f-moderator" name="moderator" value="<?= $h($report['moderator'] ?? '') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-tilawah">Tilawah</label>
                    <input type="text" id="f-tilawah" name="tilawah" value="<?= $h($report['tilawah'] ?? '') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-doa">Petugas Doa</label>
                    <input type="text" id="f-doa" name="doa_petugas" value="<?= $h($report['doa_petugas'] ?? '') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-tadabbur-petugas">Petugas Tadabbur</label>
                    <input type="text" id="f-tadabbur-petugas" name="tadabbur_petugas" value="<?= $h($report['tadabbur_petugas'] ?? '') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-tadabbur-surah">Surah / Ayat Tadabbur</label>
                    <input type="text" id="f-tadabbur-surah" name="tadabbur_surah_ayat" value="<?= $h($report['tadabbur_surah_ayat'] ?? '') ?>">
                </div>
            </div>

            <div class="edit-field">
                <label for="f-tadabbur-inti">Inti Tadabbur</label>
                <textarea id="f-tadabbur-inti" name="tadabbur_inti"><?= $h($report['tadabbur_inti'] ?? '') ?></textarea>
            </div>

            <div class="edit-grid">
                <div class="edit-field">
                    <label for="f-kultum-petugas">Petugas Kultum</label>
                    <input type="text" id="f-kultum-petugas" name="kultum_petugas" value="<?= $h($report['kultum_petugas'] ?? '') ?>">
                </div>
                <div class="edit-field">
                    <label for="f-kultum-judul">Judul / Inti Kultum</label>
                    <input type="text" id="f-kultum-judul" name="kultum_judul_inti" value="<?= $h($report['kultum_judul_inti'] ?? '') ?>">
                </div>
            </div>

            <div class="edit-field">
                <label for="f-catatan-mode">Mode Catatan</label>
                <select id="f-catatan-mode" name="catatan_mode" data-searchable>
                    <option value="teks" <?= $catatanModeVal === 'teks' ? 'selected' : '' ?>>Teks Catatan</option>
                    <option value="link" <?= $catatanModeVal === 'link' ? 'selected' : '' ?>>Tautan / Link</option>
                </select>
            </div>

            <div class="edit-field" id="wrap-catatan-teks" <?= $catatanModeVal === 'link' ? 'style="display:none;"' : '' ?>>
                <label for="f-catatan-teks">Catatan Mentoring</label>
                <textarea id="f-catatan-teks" name="catatan_mentoring"><?= $h($report['catatan_mentoring'] ?? '') ?></textarea>
            </div>

            <div class="edit-field" id="wrap-catatan-link" <?= $catatanModeVal === 'teks' ? 'style="display:none;"' : '' ?>>
                <label for="f-catatan-link">Tautan Catatan (satu baris per link, format: Label | URL)</label>
                <textarea id="f-catatan-link" name="catatan_links"><?= $h($catatanLinksText) ?></textarea>
                <label for="f-catatan-poin" style="margin-top: 10px;">Poin-Poin Catatan (Opsional, 1 kalimat per baris)</label>
                <textarea id="f-catatan-poin" name="catatan_poin" placeholder="Contoh: Pentingnya menjaga niat sebelum memulai amal."><?= $h($catatanPoinText) ?></textarea>
            </div>

            <div class="edit-grid">
                <div class="edit-field">
                    <label for="f-hadir">Hadir (satu nama per baris)</label>
                    <textarea id="f-hadir" name="hadir"><?= $h($toLines(is_array($report['hadir'] ?? null) ? $report['hadir'] : [])) ?></textarea>
                </div>
                <div class="edit-field">
                    <label for="f-izin">Izin (satu nama per baris)</label>
                    <textarea id="f-izin" name="izin"><?= $h($toLines(is_array($report['izin'] ?? null) ? $report['izin'] : [])) ?></textarea>
                </div>
                <div class="edit-field">
                    <label for="f-absen">Absen (satu nama per baris)</label>
                    <textarea id="f-absen" name="absen"><?= $h($toLines(is_array($report['absen'] ?? null) ? $report['absen'] : [])) ?></textarea>
                </div>
                <div class="edit-field">
                    <label for="f-tidak-jelas">Tidak Jelas Kabarnya (satu nama per baris)</label>
                    <textarea id="f-tidak-jelas" name="tidak_jelas_kabarnya"><?= $h($toLines(is_array($report['tidak_jelas_kabarnya'] ?? null) ? $report['tidak_jelas_kabarnya'] : [])) ?></textarea>
                </div>
            </div>

            <div class="edit-actions">
                <div class="ui-btn-group" role="group" aria-label="Aksi edit laporan">
                    <a href="view?id=<?= $h(rawurlencode($id)) ?>" class="btn btn-secondary">Batal</a>
                    <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="public/assets/js/searchable-select.js?v=7"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    if (typeof initSearchableSelect === 'function') {
        document.querySelectorAll('select[data-searchable]').forEach(sel => initSearchableSelect(sel));
    }
    const modeSel = document.getElementById('f-catatan-mode');
    const wrapTeks = document.getElementById('wrap-catatan-teks');
    const wrapLink = document.getElementById('wrap-catatan-link');
    if (modeSel && wrapTeks && wrapLink) {
        modeSel.addEventListener('change', () => {
            const isLink = modeSel.value === 'link';
            wrapTeks.style.display = isLink ? 'none' : '';
            wrapLink.style.display = isLink ? '' : 'none';
        });
    }
});
</script>
</body>
</html>
