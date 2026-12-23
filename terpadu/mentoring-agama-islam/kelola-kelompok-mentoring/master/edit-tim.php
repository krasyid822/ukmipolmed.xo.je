<?php
/**
 * master/edit-tim.php — Subhalaman Ubah Data Tim Mentoring
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\MasterData;
use Mentoring\MasterDataException;
use Mentoring\MasterSchema;

AdminAuth::guard();

$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));
$teamId = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));

$master = MasterData::loadAll();
$index = null;
foreach ($master['teams'] ?? [] as $i => $team) {
    if (($team['id'] ?? '') === $teamId) {
        $index = $i;
        break;
    }
}

if ($index === null) {
    header('Location: ' . $basePath . '?error=notfound#tab-teams', true, 303);
    exit;
}

$team = $master['teams'][$index];
if (!AdminAuth::canAccessRecord($master, 'tim', $team)) {
    header('Location: ' . $basePath . '?error=notfound#tab-teams', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
        ]);
    }
    $namaTim = trim($_POST['nama_tim'] ?? '');
    $mentorId = trim($_POST['mentor_id'] ?? '');
    $level = strtoupper(trim((string)($_POST['level'] ?? '')));

    $validationError = MasterSchema::validateTeamInput($namaTim, $mentorId, $level, true);
    if ($validationError !== null) {
        header('Location: ' . $basePath . 'edit-tim?id=' . urlencode($teamId) . '&error=validasi&pesan=' . rawurlencode($validationError), true, 303);
        exit;
    }

    $result = MasterData::transaction(static function (array $master) use ($teamId, $namaTim, $mentorId, $level): array {
        $index = null;
        foreach ($master['teams'] ?? [] as $i => $team) {
            if (($team['id'] ?? '') === $teamId) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            throw new MasterDataException('Tim tidak ditemukan atau sudah dihapus.', 'notfound');
        }

        $team = $master['teams'][$index];
        if (!AdminAuth::canAccessRecord($master, 'tim', $team)) {
            throw new MasterDataException('Anda tidak memiliki akses ke tim ini.', 'notfound');
        }
        $selectedMentor = null;
        foreach ($master['mentors'] ?? [] as $mRow) {
            if ((string)($mRow['id'] ?? '') === $mentorId) {
                $selectedMentor = $mRow;
                break;
            }
        }
        if ($selectedMentor === null || !AdminAuth::canAccessGender($selectedMentor['gender'] ?? '')) {
            throw new MasterDataException('Mentor pendamping tidak ditemukan atau tidak sesuai akses role Anda.', 'notfound');
        }
        $team['nama_tim'] = $namaTim;
        $team['level'] = $level;
        $team['mentor_id'] = $mentorId;
        $conflict = MasterSchema::checkConflict($master, 'team', $team, $teamId);
        if ($conflict !== null) {
            throw new MasterDataException($conflict, 'duplikat');
        }
        $master['teams'][$index] = $team;

        // Sinkronkan referensi mentor pada mentee tim ini (mentor mengikuti tim)
        foreach ($master['mentees'] ?? [] as $i => $mentee) {
            if (($mentee['tim_id'] ?? '') === $teamId) {
                $master['mentees'][$i]['mentor_id'] = $mentorId;
            }
        }

        return $master;
    }, 'edit-tim');

    if (!$result['ok']) {
        mentoring_redirect_master_error($basePath . 'edit-tim?id=' . urlencode($teamId), $result);
    }

    MasterData::syncInactivityWarnings(null, true);
    header('Location: ' . $basePath . '?msg=team_updated#tab-teams', true, 303);
    exit;
}

$errorKey = $_GET['error'] ?? '';
$formError = mentoring_form_error();
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
$filteredMaster = AdminAuth::filterMasterData($master);
$mentorIds = array_column($filteredMaster['mentors'] ?? [], 'nama_lengkap', 'id');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ubah Tim — Kelola Data Master Mentoring</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=23">
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container master-subpage" style="max-width: 960px;">
    <header class="page-header">
        <div>
            <h1 class="page-title">Ubah Data Tim Mentoring</h1>
            <p class="page-subtitle">Perbarui nama tim, logo, dan mentor pendampingnya</p>
        </div>
        <div class="subpage-back">
            <a href="<?= $h($basePath) ?>#tab-teams">&larr; Kembali ke Data Master</a>
        </div>
    </header>

    <?php if ($errorKey === 'wajib'): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            Nama tim dan mentor pendamping wajib diisi.
        </div>
    <?php elseif ($formError !== ''): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            <?= htmlspecialchars($formError) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <form method="POST" enctype="multipart/form-data">
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="id" value="<?= $h($teamId) ?>">

            <div class="form-grid">
                <div class="form-group">
                    <label>Nama Tim Mentoring: <span style="color:#f87171">*</span></label>
                    <input type="text" name="nama_tim" class="form-control" required value="<?= $h($team['nama_tim'] ?? '') ?>">
                </div>
                <div class="form-group">
                    <label>Mentor Pendamping: <span style="color:#f87171">*</span></label>
                    <select name="mentor_id" class="form-control" required>
                        <option value="">-- Pilih Mentor --</option>
                        <?php foreach ($mentorIds as $id => $nama): ?>
                            <option value="<?= $h($id) ?>" <?= ($team['mentor_id'] ?? '') === $id ? 'selected' : '' ?>><?= $h($nama) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label>Level Kelompok: <span style="color:#f87171">*</span></label>
                    <?php $currentLevel = strtoupper(trim((string)($team['level'] ?? ''))); ?>
                    <select name="level" class="form-control" required>
                        <option value="">-- Pilih Level Kelompok --</option>
                        <option value="L1" <?= $currentLevel === 'L1' ? 'selected' : '' ?>>L1 — Mentoring Awal (Aktif di Kepengurusan)</option>
                        <option value="L2" <?= $currentLevel === 'L2' ? 'selected' : '' ?>>L2 — Liqo (Lulus Kaderisasi PPI, SIID, &amp; SIIL)</option>
                    </select>
                    <small style="color: var(--text-muted); font-size: 0.78rem; margin-top: 6px; display: block;">
                        <b>L1</b>: Tahap mentoring awal yang juga aktif di kepengurusan. <b>L2</b>: Tahap liqo (sudah mengikuti semua tahap kaderisasi dimulai dari PPI, SIID, dan SIIL).
                    </small>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="submit-btn">Simpan Perubahan</button>
                <a href="<?= $h($basePath) ?>#tab-teams" class="btn-cancel">Batal</a>
            </div>
        </form>
    </div>
</div>

<script src="<?= $h($appBase) ?>public/assets/js/searchable-select.js?v=7"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('select.form-control').forEach(el => {
        if (typeof initSearchableSelect === 'function') initSearchableSelect(el);
    });
});
</script>
</body>
</html>
