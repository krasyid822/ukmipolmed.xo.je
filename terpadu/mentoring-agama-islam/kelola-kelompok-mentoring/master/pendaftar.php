<?php
/**
 * master/pendaftar.php — Kelola Satu Data Pendaftar (Waiting List)
 * Admin dapat melihat detail biodata pendaftar, memperbarui status/catatan,
 * menerima & mengonversi pendaftar menjadi Mentee pada Tim Mentoring, atau menghapus.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\Academic;
use Mentoring\AdminAuth;
use Mentoring\MasterData;
use Mentoring\MasterDataException;
use Mentoring\MasterSchema;
use Mentoring\ProfilePhoto;

AdminAuth::guard();

$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));
$regId = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));

MasterData::flushRegistrantQueue(false);
$master = MasterData::loadAll();
$regIndex = null;
foreach ($master['registrants'] ?? [] as $i => $row) {
    if (is_array($row) && (string)($row['id'] ?? '') === $regId) {
        $regIndex = $i;
        break;
    }
}

if ($regIndex === null) {
    header('Location: ' . $basePath . '?error=notfound#tab-pendaftar', true, 303);
    exit;
}

$reg = $master['registrants'][$regIndex];
if (!AdminAuth::canAccessGender($reg['gender'] ?? '')) {
    header('Location: ' . $basePath . '?error=notfound#tab-pendaftar', true, 303);
    exit;
}
$detailUrl = static function (string $msg = '', string $error = '') use ($basePath, $regId): string {
    $url = $basePath . 'pendaftar?id=' . urlencode($regId);
    if ($msg !== '') {
        $url .= '&msg=' . urlencode($msg);
    }
    if ($error !== '') {
        $url .= '&error=' . urlencode($error);
    }
    return $url;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
        ]);
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'delete') {
        $result = MasterData::transaction(static function (array $master) use ($regId): array {
            $before = count($master['registrants'] ?? []);
            $master['registrants'] = array_values(array_filter(
                $master['registrants'] ?? [],
                static fn($r): bool => is_array($r) && (string)($r['id'] ?? '') !== $regId
            ));
            if (count($master['registrants']) === $before) {
                throw new MasterDataException('Data pendaftar tidak ditemukan.', 'notfound');
            }
            return $master;
        }, 'hapus-pendaftar');

        if (!$result['ok']) {
            mentoring_redirect_master_error($detailUrl(), $result);
        }

        header('Location: ' . $basePath . '?msg=registrant_deleted#tab-pendaftar', true, 303);
        exit;
    }

    if ($action === 'update') {
        if (!empty($reg['assigned_mentee_id'])) {
            header('Location: ' . $detailUrl(), true, 303);
            exit;
        }
        $catatan = trim((string)($_POST['catatan_admin'] ?? ''));

        $result = MasterData::transaction(static function (array $master) use ($regId, $catatan): array {
            $idx = null;
            foreach ($master['registrants'] ?? [] as $i => $row) {
                if (is_array($row) && (string)($row['id'] ?? '') === $regId) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === null) {
                throw new MasterDataException('Data pendaftar tidak ditemukan.', 'notfound');
            }

            $row = $master['registrants'][$idx];
            $row['catatan_admin'] = $catatan;
            $row['status_pendaftaran'] = 'Direncanakan';
            $row['alasan_penolakan'] = '';
            $row['updated_at'] = date('c');

            $master['registrants'][$idx] = $row;
            return $master;
        }, 'update-pendaftar');

        if (!$result['ok']) {
            mentoring_redirect_master_error($detailUrl(), $result);
        }

        header('Location: ' . $detailUrl('updated'), true, 303);
        exit;
    }

    if ($action === 'restore_to_cadangan') {
        if (!empty($reg['assigned_mentee_id'])) {
            header('Location: ' . $detailUrl(), true, 303);
            exit;
        }

        $result = MasterData::transaction(static function (array $master) use ($regId): array {
            $idx = null;
            foreach ($master['registrants'] ?? [] as $i => $row) {
                if (is_array($row) && (string)($row['id'] ?? '') === $regId) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === null) {
                throw new MasterDataException('Data pendaftar tidak ditemukan.', 'notfound');
            }

            $row = $master['registrants'][$idx];
            $alasan = (string)($row['alasan_penolakan'] ?? '');
            if ($alasan !== '' && (string)($row['catatan_admin'] ?? '') === $alasan) {
                $row['catatan_admin'] = '';
            }
            $row['status_pendaftaran'] = 'Direncanakan';
            $row['alasan_penolakan'] = '';
            $row['updated_at'] = date('c');

            $master['registrants'][$idx] = $row;
            return $master;
        }, 'pulihkan-pendaftar');

        if (!$result['ok']) {
            mentoring_redirect_master_error($detailUrl(), $result);
        }

        header('Location: ' . $detailUrl('restored'), true, 303);
        exit;
    }

    if ($action === 'reject') {
        if (!empty($reg['assigned_mentee_id'])) {
            header('Location: ' . $detailUrl(), true, 303);
            exit;
        }
        $alasan = trim((string)($_POST['alasan_penolakan'] ?? ''));
        if ($alasan === '') {
            header('Location: ' . $detailUrl('', 'alasan_wajib'), true, 303);
            exit;
        }

        $result = MasterData::transaction(static function (array $master) use ($regId, $alasan): array {
            $idx = null;
            foreach ($master['registrants'] ?? [] as $i => $row) {
                if (is_array($row) && (string)($row['id'] ?? '') === $regId) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === null) {
                throw new MasterDataException('Data pendaftar tidak ditemukan.', 'notfound');
            }

            $row = $master['registrants'][$idx];
            $row['status_pendaftaran'] = 'Ditolak';
            $row['catatan_admin'] = $alasan;
            $row['alasan_penolakan'] = $alasan;
            $row['updated_at'] = date('c');

            $master['registrants'][$idx] = $row;
            return $master;
        }, 'tolak-pendaftar');

        if (!$result['ok']) {
            mentoring_redirect_master_error($detailUrl(), $result);
        }

        header('Location: ' . $detailUrl('rejected'), true, 303);
        exit;
    }

    if ($action === 'promote_to_mentee') {
        $timId = trim((string)($_POST['tim_id'] ?? ''));
        if ($timId === '') {
            header('Location: ' . $detailUrl('', 'tim_wajib'), true, 303);
            exit;
        }

        $result = MasterData::transaction(static function (array $master) use ($regId, $timId): array {
            $idx = null;
            foreach ($master['registrants'] ?? [] as $i => $row) {
                if (is_array($row) && (string)($row['id'] ?? '') === $regId) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === null) {
                throw new MasterDataException('Data pendaftar tidak ditemukan.', 'notfound');
            }

            $mentorId = '';
            $selectedTeam = null;
            foreach ($master['teams'] ?? [] as $team) {
                if (($team['id'] ?? '') === $timId) {
                    $selectedTeam = $team;
                    $mentorId = (string)($team['mentor_id'] ?? '');
                    break;
                }
            }
            if ($mentorId === '' || $selectedTeam === null || !AdminAuth::canAccessRecord($master, 'tim', $selectedTeam)) {
                throw new MasterDataException('Tim tujuan tidak ditemukan, belum memiliki mentor, atau tidak sesuai akses role Anda.', 'notfound');
            }

            $row = $master['registrants'][$idx];
            $existingMenteeId = trim((string)($row['assigned_mentee_id'] ?? ''));
            if ($existingMenteeId !== '') {
                foreach ($master['mentees'] ?? [] as $mRow) {
                    if (is_array($mRow) && (string)($mRow['id'] ?? '') === $existingMenteeId) {
                        throw new MasterDataException('Pendaftar ini sudah terdaftar sebagai mentee.', 'duplikat');
                    }
                }
            }
            $newMenteeId = 'mte-' . substr(bin2hex(random_bytes(3)), 0, 6);
            $newMenteeCandidate = [
                'id' => $newMenteeId,
                'nim' => (string)($row['nim'] ?? ''),
                'nomor_whatsapp' => (string)($row['nomor_whatsapp'] ?? ''),
            ];
            $conflict = \Mentoring\MasterSchema::checkConflict($master, 'mentee', $newMenteeCandidate, null);
            if ($conflict !== null) {
                throw new MasterDataException($conflict, 'duplikat');
            }

            $master['mentees'][] = [
                'id' => $newMenteeId,
                'foto_profil' => $row['foto_profil'] ?? null,
                'nama_lengkap' => (string)($row['nama_lengkap'] ?? ''),
                'gender' => (string)($row['gender'] ?? 'Laki-laki'),
                'tempat_lahir' => (string)($row['tempat_lahir'] ?? ''),
                'tanggal_lahir' => (string)($row['tanggal_lahir'] ?? ''),
                'kelas' => Academic::normalizeClass((string)($row['kelas'] ?? '')),
                'nim' => (string)($row['nim'] ?? ''),
                'nomor_whatsapp' => (string)($row['nomor_whatsapp'] ?? ''),
                'tim_id' => $timId,
                'mentor_id' => $mentorId,
                'jadwal_kuliah' => (string)(($row['jadwal_kuliah'] ?? '') !== '' ? $row['jadwal_kuliah'] : 'Tidak Menentu'),
                'alamat_sekarang' => (string)($row['alamat_sekarang'] ?? ''),
                'alamat_orang_tua' => (string)($row['alamat_orang_tua'] ?? ''),
                'amanah_organisasi' => 'Tidak Ada',
                'status_keaktifan' => 'Belum Terukur',
                'consecutive_absent' => 0,
                'tidak_jelas_kabarnya' => false,
            ];

            $row['status_pendaftaran'] = 'Disetujui';
            $row['assigned_tim_id'] = $timId;
            $row['assigned_mentee_id'] = $newMenteeId;
            $row['updated_at'] = date('c');
            $master['registrants'][$idx] = $row;

            return $master;
        }, 'terima-pendaftar');

        if (!$result['ok']) {
            mentoring_redirect_master_error($detailUrl(), $result);
        }

        header('Location: ' . $basePath . '?msg=registrant_approved#tab-pendaftar', true, 303);
        exit;
    }
}

$h = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES);
$fotoUrl = ProfilePhoto::urlFor($reg['foto_profil'] ?? null);
$kelasTampil = Academic::formatClass($reg['kelas'] ?? '', $reg['nim'] ?? '');
$semester = Academic::semesterFromNim($reg['nim'] ?? '');
$stambuk = Academic::entryYearFromNim($reg['nim'] ?? '');
$waNumber = MasterSchema::normalizePhone((string)($reg['nomor_whatsapp'] ?? ''));

$mentorNames = [];
foreach ($master['mentors'] ?? [] as $m) {
    $mentorNames[$m['id'] ?? ''] = $m['nama_lengkap'] ?? '';
}

$filteredMaster = AdminAuth::filterMasterData($master);
$teams = $filteredMaster['teams'] ?? [];
$assignedMentee = null;
$assignedTeam = null;
$assignedMenteeId = trim((string)($reg['assigned_mentee_id'] ?? ''));
if ($assignedMenteeId !== '') {
    foreach (array_merge($master['mentees'] ?? [], $master['archived_mentees'] ?? []) as $mRow) {
        if (is_array($mRow) && (string)($mRow['id'] ?? '') === $assignedMenteeId) {
            $assignedMentee = $mRow;
            break;
        }
    }
    if ($assignedMentee !== null) {
        $mTimId = (string)($assignedMentee['tim_id'] ?? '');
        foreach ($teams as $tRow) {
            if (is_array($tRow) && (string)($tRow['id'] ?? '') === $mTimId) {
                $assignedTeam = $tRow;
                break;
            }
        }
    }
}
$isApprovedMentee = ($assignedMentee !== null && $assignedTeam !== null);
$prefMentorId = (string)($reg['preferred_mentor_id'] ?? '');
$claimedTimId = trim((string)($reg['claimed_tim_id'] ?? ''));
$mediaList = is_array($reg['media_komunikasi_list'] ?? null) ? $reg['media_komunikasi_list'] : [];
if ($mediaList === [] && !empty($reg['media_komunikasi_lain'])) {
    $mediaList = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string)$reg['media_komunikasi_lain']) ?: [])));
}

$msg = match ((string)($_GET['msg'] ?? '')) {
    'updated' => 'Rencana penempatan pendaftar berhasil disimpan dan status ditandai sebagai Direncanakan.',
    'restored' => 'Status pendaftar berhasil dipulihkan menjadi Direncanakan.',
    'rejected' => 'Pendaftar telah ditandai sebagai Ditolak beserta alasannya.',
    default => '',
};
$err = match ((string)($_GET['error'] ?? '')) {
    'tim_wajib' => 'Pilih Tim Mentoring tujuan terlebih dahulu.',
    'alasan_wajib' => 'Alasan penolakan wajib diisi.',
    default => mentoring_form_error(),
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pendaftar: <?= $h($reg['nama_lengkap'] ?? '-') ?> — Data Master Mentoring</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=27">
    <style>
        .summary-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }
        .summary-item {
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 10px 12px;
        }
        .summary-item.full { grid-column: span 2; }
        .summary-label {
            display: block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 4px;
        }
        .summary-value {
            font-size: 0.92rem;
            color: #e2e8f0;
            word-break: break-word;
            line-height: 1.5;
        }
        .media-chip {
            display: inline-block;
            background: #1e293b;
            border: 1px solid #334155;
            padding: 3px 9px;
            border-radius: 6px;
            font-size: 0.82rem;
            margin: 2px 4px 2px 0;
        }
        .reg-header-profile {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }
        .reg-avatar {
            width: 88px;
            height: 88px;
            border-radius: 16px;
            overflow: hidden;
            border: 1px solid var(--card-border);
            background: #0b1120;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .reg-avatar img { width: 100%; height: 100%; object-fit: cover; }
        .reg-page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 14px;
            text-align: left;
            flex-wrap: wrap;
        }
        .reg-page-header .subpage-back { margin-top: 10px; }
        .modal-box {
            width: 100%;
            max-width: 480px;
            background: #1e293b;
            border: 1px solid #334155;
            border-radius: 16px;
            padding: 22px;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.45);
            max-height: calc(100vh - 36px);
            overflow-y: auto;
        }
        .modal-box h3 {
            font-size: 1.08rem;
            color: #fecaca;
            margin-bottom: 6px;
        }
        .modal-box > p {
            font-size: 0.86rem;
            color: var(--text-muted);
            line-height: 1.55;
            margin-bottom: 14px;
        }
        .danger-btn {
            padding: 10px 18px;
            border: none;
            border-radius: 10px;
            background: #dc2626;
            color: #fff;
            font-family: inherit;
            font-size: 0.88rem;
            font-weight: 700;
            cursor: pointer;
            transition: background 0.2s;
        }
        .danger-btn:hover { background: #b91c1c; }
        @media (max-width: 600px) {
            .summary-grid { grid-template-columns: 1fr; }
            .summary-item.full { grid-column: span 1; }
            .reg-page-header { flex-direction: column; }
        }
        [data-theme="light"] h2 {
            color: #14201a;
        }
        [data-theme="light"] .summary-item {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.14);
            color: #1b2420;
        }
        [data-theme="light"] .reg-avatar {
            background: #eef2ef;
            border-color: rgba(34, 40, 37, 0.16);
            color: #1b2420;
        }
        [data-theme="light"] .pagination-container {
            border-top-color: rgba(34, 40, 37, 0.12);
        }
        [data-theme="light"] .pagination-info {
            color: #52615a;
        }
        [data-theme="light"] .pagination-btn,
        [data-theme="light"] .pagination-controls button {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.2);
            color: #1b2420;
        }
        [data-theme="light"] .pagination-btn.active,
        [data-theme="light"] .pagination-controls button.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
        }
        [data-theme="light"] .summary-label {
            color: #52615a;
        }
        [data-theme="light"] .summary-value {
            color: #1b2420;
        }
        [data-theme="light"] .media-chip {
            background: #eef2ef;
            border-color: rgba(34, 40, 37, 0.16);
            color: #1b2420;
        }
        [data-theme="light"] .modal-box {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.16);
            color: #1b2420;
            box-shadow: 0 24px 60px rgba(20, 32, 26, 0.18);
        }
        [data-theme="light"] .modal-box h3 {
            color: #b91c1c;
        }
        [data-theme="light"] .modal-box > p {
            color: #52615a;
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container" style="max-width: 960px;">
    <header class="page-header reg-page-header">
        <div>
            <h1 class="page-title">Kelola Pendaftar</h1>
            <p class="page-subtitle"><?= $h($reg['nama_lengkap'] ?? '-') ?> &bull; <?= $h($regId) ?></p>
            <div class="subpage-back">
                <a href="<?= $h($basePath) ?>#tab-pendaftar">&larr; Kembali ke Tab Pendaftar</a>
            </div>
        </div>
        <?php if (!$isApprovedMentee && ($reg['status_pendaftaran'] ?? '') === 'Ditolak'): ?>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                <form method="POST" style="margin: 0;">
            <?= AdminAuth::csrfField() ?>
                    <input type="hidden" name="action" value="restore_to_cadangan">
                    <input type="hidden" name="id" value="<?= $h($regId) ?>">
                    <button type="submit" class="btn-action" style="padding: 9px 14px; font-size: 0.83rem;">&#8634; Pulihkan ke Direncanakan</button>
                </form>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($msg !== ''): ?>
        <div style="background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; color: #34d399; padding: 12px; border-radius: 8px; margin-bottom: 16px;">
            <?= $h($msg) ?>
        </div>
    <?php endif; ?>

    <?php if ($err !== ''): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px;">
            <?= $h($err) ?>
        </div>
    <?php endif; ?>

    <!-- RINGKASAN BIODATA PENDAFTAR -->
    <div class="card">
        <div class="reg-header-profile" style="margin-bottom: 18px;">
            <div class="reg-avatar">
                <?php if ($fotoUrl): ?>
                    <img src="<?= $h($fotoUrl) ?>" alt="Foto <?= $h($reg['nama_lengkap'] ?? '') ?>">
                <?php else: ?>
                    <span class="avatar-initial" style="font-size: 1.8rem;"><?= $h(strtoupper(substr((string)($reg['nama_lengkap'] ?? '?'), 0, 1))) ?></span>
                <?php endif; ?>
            </div>
            <div>
                <?php
                    $curStatus = (string)($reg['status_pendaftaran'] ?? 'Menunggu');
                    $curBadgeClass = match ($curStatus) {
                        'Disetujui' => 'aktif',
                        'Ditolak' => 'tidak_aktif',
                        default => 'peringatan',
                    };
                ?>
                <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <h2 style="font-size: 1.25rem;"><?= $h($reg['nama_lengkap'] ?? '-') ?></h2>
                    <span class="badge-status <?= $curBadgeClass ?>"><?= $h($curStatus) ?></span>
                </div>
                <div style="font-size: 0.88rem; color: var(--text-muted); margin-top: 2px;">
                    <?= $h($reg['gender'] ?? '-') ?> &bull; Mendaftar <?= !empty($reg['created_at']) ? $h(date('d M Y H:i', strtotime((string)$reg['created_at']))) : '-' ?>
                </div>
                <?php if ($waNumber !== ''): ?>
                    <div style="margin-top: 8px; display: flex; gap: 8px; flex-wrap: wrap;">
                        <a href="https://wa.me/<?= $h($waNumber) ?>" target="_blank" rel="noopener noreferrer" data-wa-contact="<?= $h($waNumber) ?>" class="btn-action" style="display:inline-flex; padding: 6px 12px; min-height: 0; font-size: 0.8rem;">
                            Hubungi via WhatsApp &nearr;
                        </a>
                        <button type="button" class="btn-action" data-copy-wa="<?= $h($waNumber) ?>" data-wa-copy-secondary="1" title="Salin Nomor WhatsApp" aria-label="Salin Nomor WhatsApp" style="display:inline-flex; align-items:center; justify-content:center; padding: 6px 10px; min-height: 0; font-size: 0.8rem;">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="summary-grid">
            <div class="summary-item">
                <span class="summary-label">NIM &amp; Kelas</span>
                <span class="summary-value">
                    <?= $h($reg['nim'] ?? '-') ?>
                    <?= $kelasTampil !== '' ? ' &bull; ' . $h($kelasTampil) : '' ?>
                    <?= $semester !== null ? ' (Sem ' . $h($semester) . ', Stambuk ' . $h($stambuk) . ')' : '' ?>
                </span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Sesi Kuliah</span>
                <span class="summary-value"><?= $h($reg['jadwal_kuliah'] ?? '-') ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Nomor WhatsApp</span>
                <span class="summary-value"><?= $h($reg['nomor_whatsapp'] ?? '-') ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Email</span>
                <span class="summary-value"><?= ($reg['email'] ?? '') !== '' ? $h($reg['email']) : '-' ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Pengalaman Mentoring</span>
                <span class="summary-value"><?= $h($reg['pengalaman_mentoring'] ?? '-') ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Mentor yang Diminati</span>
                <span class="summary-value"><?= ($reg['preferred_mentor_nama'] ?? '') !== '' ? $h($reg['preferred_mentor_nama']) : 'Bebas / Dipilihkan Divisi' ?></span>
            </div>
            <div class="summary-item full">
                <span class="summary-label">Media Komunikasi Lain</span>
                <span class="summary-value">
                    <?php if ($mediaList === []): ?>
                        -
                    <?php else: ?>
                        <?php foreach ($mediaList as $item): ?>
                            <span class="media-chip"><?= $h($item) ?></span>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </span>
            </div>
            <div class="summary-item full">
                <span class="summary-label">Alasan Mendaftar Mentoring</span>
                <span class="summary-value"><?= ($reg['alasan_daftar'] ?? '') !== '' ? nl2br($h($reg['alasan_daftar'])) : '-' ?></span>
            </div>
            <div class="summary-item full">
                <span class="summary-label">Kegiatan yang Paling Banyak Menghabiskan Waktu Sekarang</span>
                <span class="summary-value"><?= ($reg['kegiatan_utama'] ?? '') !== '' ? $h($reg['kegiatan_utama']) : '-' ?></span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Tempat &amp; Tanggal Lahir</span>
                <span class="summary-value">
                    <?= trim(($reg['tempat_lahir'] ?? '') . ', ' . ($reg['tanggal_lahir'] ?? ''), ', ') ?: '-' ?>
                </span>
            </div>
            <div class="summary-item">
                <span class="summary-label">Alamat Tinggal Sekarang</span>
                <span class="summary-value"><?= ($reg['alamat_sekarang'] ?? '') !== '' ? $h($reg['alamat_sekarang']) : '-' ?></span>
            </div>
            <div class="summary-item full">
                <span class="summary-label">Alamat Orang Tua</span>
                <span class="summary-value"><?= ($reg['alamat_orang_tua'] ?? '') !== '' ? $h($reg['alamat_orang_tua']) : '-' ?></span>
            </div>
            <?php if (!empty($reg['catatan_admin'])): ?>
            <div class="summary-item full">
                <span class="summary-label"><?= ($reg['status_pendaftaran'] ?? '') === 'Ditolak' ? 'Alasan Penolakan' : 'Rencana Penempatan / Catatan Admin' ?></span>
                <span class="summary-value"><?= nl2br($h($reg['catatan_admin'])) ?></span>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TERIMA & KONVERSI KE MENTEE -->
    <?php
    $changeHistory = is_array($reg['change_history'] ?? null) ? array_reverse($reg['change_history']) : [];
    if ($changeHistory !== []):
    ?>
    <div class="card">
        <h3 class="card-title">Histori Perubahan Data (<?= count($changeHistory) ?>)</h3>
        <div style="display: grid; gap: 10px;">
            <?php foreach ($changeHistory as $entry): ?>
                <?php
                $entryAt = trim((string)($entry['at'] ?? ''));
                $entryTime = $entryAt !== '' ? date('d M Y H:i', (int)strtotime($entryAt)) . ' WIB' : '-';
                $matchField = trim((string)($entry['match_field'] ?? ''));
                $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];
                ?>
                <div class="summary-item" style="display: grid; gap: 6px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                        <span class="summary-label" style="margin-bottom: 0;">Merge Pendaftaran<?= $matchField !== '' ? ' • Cocok via ' . $h($matchField) : '' ?></span>
                        <span style="font-size: 0.78rem; color: var(--text-muted);"><?= $h($entryTime) ?></span>
                    </div>
                    <?php if ($changes === []): ?>
                        <div class="summary-value" style="font-size: 0.85rem; color: var(--text-muted);">Tidak ada perubahan nilai field.</div>
                    <?php else: ?>
                        <ul style="margin: 0; padding-left: 18px; font-size: 0.86rem; line-height: 1.55;">
                            <?php foreach ($changes as $ch): ?>
                                <li>
                                    <b><?= $h($ch['field'] ?? '-') ?>:</b>
                                    <span style="color: #94a3b8; text-decoration: line-through;"><?= $h(($ch['old'] ?? '') !== '' ? $ch['old'] : '(kosong)') ?></span>
                                    &rarr;
                                    <span style="color: #10b981; font-weight: 600;"><?= $h(($ch['new'] ?? '') !== '' ? $ch['new'] : '(kosong)') ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="card">
        <h3 class="card-title">Penempatan Kelompok (Konversi ke Mentee)</h3>
        <?php if ($isApprovedMentee): ?>
            <p style="color: #34d399; font-size: 0.9rem;">
                Pendaftar ini sudah diterima dan tercatat sebagai Mentee (ID: <b><?= $h($assignedMentee['id']) ?></b>) pada Tim <b><?= $h($assignedTeam['nama_tim']) ?></b>.
                <a href="<?= $h($basePath) ?>pengaturan?tipe=mentee&id=<?= urlencode((string)$assignedMentee['id']) ?>" style="color: #38bdf8; margin-left: 6px;">Lihat di Pengaturan Mentee &rarr;</a>
            </p>
        <?php else: ?>
            <p style="color: var(--text-muted); font-size: 0.88rem; margin-bottom: 14px;">
                Pilih Tim Mentoring tujuan untuk langsung memindahkan pendaftar ini menjadi <b>Mentee Aktif</b> di Daftar Mentee.
            </p>
            <form method="POST">
            <?= AdminAuth::csrfField() ?>
                <input type="hidden" name="action" value="promote_to_mentee">
                <input type="hidden" name="id" value="<?= $h($regId) ?>">
                <div class="form-group">
                    <label for="tim_id">Pilih Tim Mentoring Tujuan:</label>
                    <select name="tim_id" id="tim_id" class="form-control searchable" required>
                        <option value="">-- Pilih Tim Mentoring --</option>
                        <?php foreach ($teams as $t): ?>
                            <?php
                                $tId = (string)($t['id'] ?? '');
                                $tMentorId = (string)($t['mentor_id'] ?? '');
                                $tMentorName = $mentorNames[$tMentorId] ?? 'Belum ditentukan';
                                $isClaimedTeam = ($claimedTimId !== '' && $tId === $claimedTimId);
                                $isPreferred = ($prefMentorId !== '' && $tMentorId === $prefMentorId);
                                $isSelected = $isClaimedTeam || ($claimedTimId === '' && $isPreferred);
                                $suffix = $isClaimedTeam ? ' ★ (Diklaim Mentor)' : ($isPreferred ? ' ★ (Sesuai Minat)' : '');
                            ?>
                            <option value="<?= $h($t['id']) ?>" <?= $isSelected ? 'selected' : '' ?>>
                                <?= $h($t['nama_tim']) ?> &bull; Mentor: <?= $h($tMentorName) ?><?= $suffix ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="submit-btn" style="width: auto; padding: 10px 20px;">Terima &amp; Masukkan ke Kelompok</button>
            </form>
        <?php endif; ?>
    </div>

    <!-- RENCANA PENEMPATAN -->
    <?php if (!$isApprovedMentee): ?>
    <div class="card">
        <h3 class="card-title">Rencana Penempatan</h3>
        <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 14px;">
            <?php if (($reg['status_pendaftaran'] ?? '') === 'Ditolak'): ?>
                Pendaftar ini berstatus <b>Ditolak</b>. Menyimpan rencana penempatan di bawah ini atau menekan tombol <b>Pulihkan ke Direncanakan</b> akan mengembalikan status pendaftar menjadi <b>Direncanakan</b>.
            <?php else: ?>
                Mengisi atau menyimpan rencana penempatan di bawah ini akan otomatis menandai status pendaftar menjadi <b>Direncanakan</b>.
            <?php endif; ?>
        </p>
        <form method="POST">
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="action" value="update">
            <input type="hidden" name="id" value="<?= $h($regId) ?>">
            <div class="form-group">
                <label for="catatan_admin">Rencana Penempatan / Catatan Divisi Mentoring:</label>
                <textarea name="catatan_admin" id="catatan_admin" class="form-control" rows="7" style="min-height: 150px; line-height: 1.6; resize: vertical;" placeholder="Tuliskan rencana kelompok atau catatan tindak lanjut..."><?= ($reg['status_pendaftaran'] ?? '') === 'Ditolak' ? '' : $h($reg['catatan_admin'] ?? '') ?></textarea>
            </div>
            <div class="form-actions" style="display: flex; flex-wrap: wrap; align-items: center;">
                <button type="submit" class="submit-btn" style="width: auto; padding: 10px 20px;">
                    <?= ($reg['status_pendaftaran'] ?? '') === 'Ditolak' ? 'Simpan Rencana &amp; Pulihkan ke Direncanakan' : 'Simpan Rencana' ?>
                </button>
            </div>
        </form>

        <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--card-border);">
            <div class="ui-btn-group" role="group" aria-label="Aksi pendaftar">
                <?php if (($reg['status_pendaftaran'] ?? '') === 'Ditolak'): ?>
                    <form method="POST" style="margin: 0;">
                <?= AdminAuth::csrfField() ?>
                        <input type="hidden" name="action" value="restore_to_cadangan">
                        <input type="hidden" name="id" value="<?= $h($regId) ?>">
                        <button type="submit" class="btn-action" style="padding: 9px 16px;">&#8634; Pulihkan ke Status Direncanakan</button>
                    </form>
                    <button type="button" class="modal-btn danger" style="width: 40px; height: 40px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" onclick="openRejectModal()" title="Ubah Alasan Tolak" aria-label="Ubah Alasan Tolak">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                <?php else: ?>
                    <button type="button" class="modal-btn danger" style="width: 40px; height: 40px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" onclick="openRejectModal()" title="Tolak Pendaftar" aria-label="Tolak Pendaftar">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                <?php endif; ?>
                <form method="POST" style="margin: 0;"
                      data-confirm="Hapus data pendaftar ini secara permanen?"
                      data-confirm-title="Hapus Data Pendaftar">
                    <?= AdminAuth::csrfField() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="id" value="<?= $h($regId) ?>">
                    <button type="submit" class="modal-btn danger" style="width: 40px; height: 40px; padding: 0; display: inline-flex; align-items: center; justify-content: center;" title="Hapus Data Pendaftar" aria-label="Hapus Data Pendaftar">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- MODAL TOLAK PENDAFTAR -->
    <div class="modal-overlay" id="reject-modal" aria-hidden="true">
        <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="reject-modal-title">
            <h3 id="reject-modal-title">Tolak Pendaftar</h3>
            <p>
                Berikan alasan mengapa pendaftar <b><?= $h($reg['nama_lengkap'] ?? '-') ?></b> ditolak. Status akan berubah menjadi <b>Ditolak</b>.
            </p>
            <form method="POST" id="reject-form">
            <?= AdminAuth::csrfField() ?>
                <input type="hidden" name="action" value="reject">
                <input type="hidden" name="id" value="<?= $h($regId) ?>">
                <div class="form-group" style="margin-bottom: 0;">
                    <label for="alasan_penolakan">Alasan Penolakan: <span style="color:#f87171">*</span></label>
                    <textarea name="alasan_penolakan" id="alasan_penolakan" class="form-control" rows="3" required placeholder="Contoh: Nomor WhatsApp tidak dapat dihubungi / mendaftar ganda..."><?= ($reg['status_pendaftaran'] ?? '') === 'Ditolak' ? $h($reg['catatan_admin'] ?? '') : '' ?></textarea>
                </div>
                <div class="modal-actions" style="margin-top: 16px; justify-content: flex-end;">
                    <button type="button" class="btn-cancel" onclick="closeRejectModal()">Batal</button>
                    <button type="submit" class="danger-btn">Tolak Pendaftar</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<script src="<?= $h($appBase) ?>public/assets/js/searchable-select.js?v=7"></script>
<script src="<?= $h($appBase) ?>public/assets/js/modal.js?v=6"></script>
<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/master-form-utils.js"></script>
<script>
function openRejectModal() {
    const modal = document.getElementById('reject-modal');
    if (!modal) return;
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
    const ta = document.getElementById('alasan_penolakan');
    if (ta) setTimeout(() => ta.focus(), 50);
}

function closeRejectModal() {
    const modal = document.getElementById('reject-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
}

document.addEventListener('DOMContentLoaded', () => {
    const rejectModal = document.getElementById('reject-modal');
    if (rejectModal) {
        rejectModal.addEventListener('click', (event) => {
            if (event.target === rejectModal) closeRejectModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && rejectModal.classList.contains('active')) closeRejectModal();
        });
    }
    if (typeof initConfirmForms === 'function') initConfirmForms();

    document.querySelectorAll('button[data-copy-wa]').forEach((btn) => {
        const defaultIcon = btn.innerHTML;
        const checkIcon = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4ade80" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
        let resetTimer = null;

        btn.addEventListener('click', async () => {
            const phone = btn.getAttribute('data-copy-wa') || '';
            if (!phone) return;

            const copied = window.WaCopyHelper ? await window.WaCopyHelper.copyText(phone) : false;

            if (copied) {
                btn.innerHTML = checkIcon;
                btn.setAttribute('title', 'Tersalin!');
                clearTimeout(resetTimer);
                resetTimer = setTimeout(() => {
                    btn.innerHTML = defaultIcon;
                    btn.setAttribute('title', 'Salin Nomor WhatsApp');
                }, 1800);
            }
        });
    });

    if (window.WaCopyHelper) {
        window.WaCopyHelper.upgradeDesktopLinks();
    }

    document.querySelectorAll('select.form-control').forEach(el => {
        if (typeof initSearchableSelect === 'function') initSearchableSelect(el);
    });
});
</script>
</body>
</html>
