<?php
/**
 * master/pengaturan.php — Subhalaman Pengaturan per Data Master
 * Parameter: tipe=mentor|tim|mentee, id=<id data> (opsional)
 *
 * Saat `id` diisi, halaman menjadi pusat pengaturan satu data:
 * - ganti / unggah foto profil,
 * - ringkasan biodata + tautan ubah biodata,
 * - hapus data (karena kesalahan) atau pindahkan ke Arsip Purna
 *   (mentor/mentee yang sudah dikeluarkan dari UKMI).
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\Academic;
use Mentoring\AdminAuth;
use Mentoring\MasterData;
use Mentoring\MasterDataException;
use Mentoring\ProfilePhoto;
use Mentoring\Biometric;

AdminAuth::guard();

$appBase = mentoring_request_app_base('master/pengaturan');
if ($appBase === null) {
    $appBase = mentoring_base_path(dirname(__DIR__));
}
$appBase = rtrim($appBase, '/') . '/';
$basePath = $appBase . 'master/';
// Link setup dibagikan ke luar browser, jadi wajib absolut.
$shareBase = mentoring_request_origin() . $appBase;

$types = [
    'mentor' => [
        'label' => 'Mentor',
        'collection' => 'mentors',
        'archive' => 'archived_mentors',
        'edit' => 'edit-mentor',
        'add' => 'tambah-mentor',
        'tab' => 'tab-mentors',
        'photo_entity' => 'mentor',
        'is_person' => true,
        'photo_label' => 'Foto Selfie Mentor',
        'photo_hint' => 'Kosongkan bila foto tidak diganti. Maks. 8 MB — foto dipotong persegi dan dikompres otomatis di perangkat Anda.',
    ],
    'tim' => [
        'label' => 'Tim Mentoring',
        'collection' => 'teams',
        'archive' => null,
        'edit' => 'edit-tim',
        'add' => 'tambah-tim',
        'tab' => 'tab-teams',
        'photo_entity' => 'team',
        'is_person' => false,
        'photo_label' => 'Logo Kelompok',
        'photo_hint' => 'Kosongkan bila logo tidak diganti. Maks. 8 MB — gambar dipertahankan utuh lalu dikompres otomatis.',
    ],
    'mentee' => [
        'label' => 'Mentee',
        'collection' => 'mentees',
        'archive' => 'archived_mentees',
        'edit' => 'edit-mentee',
        'add' => 'tambah-mentee',
        'tab' => 'tab-mentees',
        'photo_entity' => 'mentee',
        'is_person' => true,
        'photo_label' => 'Foto Selfie Mentee',
        'photo_hint' => 'Kosongkan bila foto tidak diganti. Maks. 8 MB — foto dipotong persegi dan dikompres otomatis di perangkat Anda.',
    ],
];

$tipe = strtolower(trim((string)($_GET['tipe'] ?? 'mentor')));
if (!isset($types[$tipe])) {
    $tipe = 'mentor';
}
$cfg = $types[$tipe];

// Bila `id` diisi, halaman fokus ke satu data (dari tombol Pengaturan di tabel).
$focusId = trim((string)($_GET['id'] ?? $_POST['id'] ?? ''));
$isSingle = $focusId !== '';
$settingsUrl = $basePath . 'pengaturan?tipe=' . urlencode($tipe)
    . ($isSingle ? '&id=' . urlencode($focusId) : '');

$master = AdminAuth::filterMasterData(MasterData::loadAll());
$recordIndex = null;
foreach ($master[$cfg['collection']] ?? [] as $i => $row) {
    if ((string)($row['id'] ?? '') === $focusId) {
        $recordIndex = $i;
        break;
    }
}
if ($isSingle && $recordIndex !== null && !AdminAuth::canAccessRecord($master, $tipe, $master[$cfg['collection']][$recordIndex])) {
    header('Location: ' . $basePath . '?error=notfound#' . urlencode($cfg['tab']), true, 303);
    exit;
}

/**
 * Cek relasi yang menghalangi penghapusan / pemindahan data.
 */
$findBlocker = static function (array $master, string $tipe, string $id): ?string {
    if ($tipe === 'mentor') {
        foreach ($master['teams'] ?? [] as $team) {
            if (($team['mentor_id'] ?? '') === $id) {
                return 'Mentor masih menjadi pendamping ' . ($team['nama_tim'] ?? 'sebuah tim')
                    . '. Pindahkan mentor pada tim tersebut terlebih dahulu.';
            }
        }
        foreach ($master['mentees'] ?? [] as $mentee) {
            if (($mentee['mentor_id'] ?? '') === $id) {
                return 'Mentor masih terhubung dengan mentee ' . ($mentee['nama_lengkap'] ?? '-') . '.';
            }
        }
    } elseif ($tipe === 'tim') {
        $totalMentee = 0;
        foreach ($master['mentees'] ?? [] as $mentee) {
            if (($mentee['tim_id'] ?? '') === $id) {
                $totalMentee++;
            }
        }
        if ($totalMentee > 0) {
            return 'Tim masih memiliki ' . $totalMentee . ' mentee. Pindahkan atau hapus mentee terlebih dahulu.';
        }
    }

    return null;
};

// ---------------------------------------------------------------------------
// Aksi POST: unggah foto, hapus permanen, atau pindahkan ke Arsip Purna
// ---------------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $isSingle) {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
        ]);
    }
    $action = (string)($_POST['action'] ?? '');

    if ($action === 'upload_photo') {
        if (empty($_FILES['foto_profil']['name'])) {
            header('Location: ' . $settingsUrl . '&error=foto', true, 303);
            exit;
        }

        try {
            $prepared = ProfilePhoto::prepareFromUpload($cfg['photo_entity'], $_FILES['foto_profil']);
        } catch (\Throwable $e) {
            header('Location: ' . $settingsUrl . '&error=foto', true, 303);
            exit;
        }

        $collection = $cfg['collection'];
        $photoEntity = $cfg['photo_entity'];

        $result = MasterData::transaction(static function (array $master) use ($collection, $photoEntity, $focusId, $prepared): array {
            $index = null;
            foreach ($master[$collection] ?? [] as $i => $row) {
                if ((string)($row['id'] ?? '') === $focusId) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                throw new MasterDataException('Data tidak ditemukan atau sudah dihapus.', 'notfound');
            }

            $record = $master[$collection][$index];
            if (!AdminAuth::canAccessRecord($master, $photoEntity, $record)) {
                throw new MasterDataException('Anda tidak memiliki akses ke data ini.', 'notfound');
            }

            // Kerangka anti-logo-kembar: hanya berlaku untuk logo kelompok
            if ($photoEntity === 'team') {
                $duplicate = ProfilePhoto::findDuplicateLogo(
                    $master['teams'] ?? [],
                    $prepared['sha256'],
                    $prepared['phash'],
                    $focusId
                );
                if ($duplicate !== null) {
                    throw new MasterDataException(
                        'Logo ini sudah dipakai oleh tim lain.',
                        'logo_duplikat',
                        ['tim' => (string)($duplicate['team']['nama_tim'] ?? '')]
                    );
                }
                $record['logo_sha256'] = $prepared['sha256'];
                $record['logo_phash'] = $prepared['phash'];
            }

            $record['foto_profil'] = ProfilePhoto::storePrepared($photoEntity, $focusId, $prepared['binary']);
            $record['foto_profil_updated_at'] = date('c');

            $master[$collection][$index] = $record;
            return $master;
        }, 'pengaturan-foto');

        if (!$result['ok']) {
            mentoring_redirect_master_error($settingsUrl, $result);
        }

        header('Location: ' . $settingsUrl . '&msg=foto_updated', true, 303);
        exit;
    }

    if ($action === 'delete') {
        $reason = (string)($_POST['delete_reason'] ?? 'kesalahan');
        $note = trim((string)($_POST['delete_note'] ?? ''));

        $collection = $cfg['collection'];
        $archiveCollection = $cfg['archive'];
        $wasArchived = $reason === 'dikeluarkan' && $cfg['is_person'] && $archiveCollection !== null;

        $result = MasterData::transaction(static function (array $master) use ($findBlocker, $tipe, $focusId, $collection, $archiveCollection, $wasArchived, $note): array {
            $index = null;
            foreach ($master[$collection] ?? [] as $i => $row) {
                if ((string)($row['id'] ?? '') === $focusId) {
                    $index = $i;
                    break;
                }
            }

            if ($index === null) {
                throw new MasterDataException('Data tidak ditemukan atau sudah dihapus.', 'notfound');
            }

            $record = $master[$collection][$index];
            if (!AdminAuth::canAccessRecord($master, $tipe, $record)) {
                throw new MasterDataException('Anda tidak memiliki akses ke data ini.', 'notfound');
            }

            $blocker = $findBlocker($master, $tipe, $focusId);
            if ($blocker !== null) {
                throw new MasterDataException($blocker, 'relasi');
            }

            if ($wasArchived) {
                // Tempat khusus data yang telah pergi: mentor / mentee dikeluarkan dari UKMI.
                $archived = $record;
                $archived['archived_at'] = date('c');
                $archived['archive_reason'] = 'Dikeluarkan dari UKMI';
                $archived['archive_note'] = $note;
                $archived['previous_status'] = $record['status'] ?? $record['status_keaktifan'] ?? '';

                $master[$archiveCollection][] = $archived;
            }

            $master[$collection] = array_values(array_filter(
                $master[$collection] ?? [],
                static fn(array $row): bool => (string)($row['id'] ?? '') !== $focusId
            ));

            return $master;
        }, 'pengaturan-hapus');

        if (!$result['ok']) {
            mentoring_redirect_master_error($settingsUrl, $result);
        }

        if ($wasArchived) {
            header('Location: ' . $basePath . '?msg=archived#tab-archive', true, 303);
        } else {
            header('Location: ' . $basePath . '?msg=deleted&tab=' . urlencode($cfg['tab']), true, 303);
        }
        exit;
    }

    if ($action === 'delete_biometric' && in_array($tipe, ['mentor', 'mentee'], true)) {
        try {
            Biometric::removeEnrolled($tipe, $focusId);
            header('Location: ' . $settingsUrl . '&open_biometric=1&msg=biometric_deleted', true, 303);
        } catch (\Throwable $e) {
            header('Location: ' . $settingsUrl . '&open_biometric=1&error=biometric_delete', true, 303);
        }
        exit;
    }

    if (in_array($action, ['create_biometric_link', 'reset_biometric'], true) && in_array($tipe, ['mentor', 'mentee'], true)) {
        try {
            Biometric::createSetupToken($tipe, $focusId);
            header('Location: ' . $settingsUrl . '&open_biometric=1&msg=biometric_link_created', true, 303);
        } catch (\Throwable $e) {
            header('Location: ' . $settingsUrl . '&open_biometric=1&error=biometric_reset', true, 303);
        }
        exit;
    }

    if ($action === 'cancel_biometric' && in_array($tipe, ['mentor', 'mentee'], true)) {
        // Batalkan proses pendaftaran: hapus token setup yang belum terpakai
        // agar link yang sudah dibagikan tidak dapat digunakan lagi.
        Biometric::purgeSetupTokens($tipe, $focusId);
        header('Location: ' . $settingsUrl . '&open_biometric=1&msg=biometric_cancelled', true, 303);
        exit;
    }

    if ($action === 'save_delegates' && $tipe === 'mentor') {
        $delegateByTeam = $_POST['delegate_by_team'] ?? [];
        $ok = true;
        if (is_array($delegateByTeam)) {
            $ok = Biometric::setTeamDelegates($focusId, $delegateByTeam);
        }
        $isXhr = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if ($isXhr) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => (bool)$ok]);
            exit;
        }
        header('Location: ' . $settingsUrl . '&msg=delegates_saved', true, 303);
        exit;
    }
}

// ---------------------------------------------------------------------------
// Data untuk render GET
// ---------------------------------------------------------------------------
$master = AdminAuth::filterMasterData(MasterData::loadAll());
$allRows = $master[$cfg['collection']] ?? [];
$rows = array_reverse($allRows);
$record = null;

if ($isSingle) {
    $rows = array_values(array_filter($allRows, static function (array $row) use ($focusId): bool {
        return (string)($row['id'] ?? '') === $focusId;
    }));
    $record = $rows[0] ?? null;
}

$focusName = '';
if ($record !== null) {
    $focusName = (string)($record['nama_lengkap'] ?? $record['nama_tim'] ?? $focusId);
}

$mentorNames = [];
foreach ($master['mentors'] ?? [] as $mentor) {
    $mentorNames[$mentor['id'] ?? ''] = $mentor['nama_lengkap'] ?? '';
}

$teamNames = [];
foreach ($master['teams'] ?? [] as $team) {
    $teamNames[$team['id'] ?? ''] = $team['nama_tim'] ?? '';
}

/**
 * Render avatar bulat (tanpa form unggah) untuk daftar pengaturan.
 */
$renderAvatar = static function (?string $path, string $name): string {
    $url = ProfilePhoto::urlFor($path);
    $trimmed = trim($name);
    $initial = strtoupper(substr($trimmed !== '' ? $trimmed : '?', 0, 1));
    $inner = $url
        ? '<img src="' . htmlspecialchars($url, ENT_QUOTES) . '" alt="Foto ' . htmlspecialchars($name, ENT_QUOTES) . '">'
        : '<span class="avatar-initial">' . htmlspecialchars($initial) . '</span>';

    return '<span class="avatar-wrap" style="cursor: default;">' . $inner . '</span>';
};

$columns = match ($tipe) {
    'mentor' => ['Foto', 'Nama', 'WhatsApp', 'Kesibukan', 'Status', 'Aksi'],
    'tim' => ['Foto', 'Nama Tim', 'Mentor', 'Status', 'Aksi'],
    'mentee' => ['Foto', 'Nama Mentee', 'NIM & Kelas', 'Tim', 'Status Keaktifan', 'Aksi'],
};

$messages = [
    'foto_updated' => 'Foto profil berhasil diperbarui.',
    'deleted' => 'Data berhasil dihapus permanen.',
    'archived' => 'Data berhasil dipindahkan ke Arsip Purna.',
    'biometric_deleted' => 'Biometrik berhasil dihapus.',
    'biometric_link_created' => 'Link pendaftaran biometrik berhasil dibuat.',
    'biometric_cancelled' => 'Proses pendaftaran biometrik dibatalkan. Link pendaftaran tidak dapat digunakan lagi.',
];
$successMessage = $messages[(string)($_GET['msg'] ?? '')] ?? '';

$errorMessage = match ((string)($_GET['error'] ?? '')) {
    'foto' => 'Foto gagal diproses. Gunakan foto (JPG/PNG/WEBP) maksimal 8 MB.',
    'logo_duplikat' => 'Logo ini sudah dipakai'
        . (trim((string)($_GET['tim'] ?? '')) !== '' ? ' oleh ' . trim((string)($_GET['tim'] ?? '')) : ' tim lain')
        . '. Setiap tim harus memakai logo yang berbeda.',
    'relasi' => trim((string)($_GET['pesan'] ?? '')) ?: 'Data tidak dapat dihapus karena masih terhubung dengan data lain.',
    'notfound' => 'Data tidak ditemukan atau sudah dihapus.',
    'biometric_reset' => 'Gagal membuat link pendaftaran biometrik. Coba lagi.',
    'biometric_delete' => 'Gagal menghapus biometrik. Coba lagi.',
    default => '',
};

$fotoUrl = $record !== null ? ProfilePhoto::urlFor($record['foto_profil'] ?? null) : null;
$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);

$summaryFields = [];
if ($record !== null) {
    if ($tipe === 'mentor') {
        $detail = is_array($record['detail_kesibukan'] ?? null) ? $record['detail_kesibukan'] : [];
        $kesibukan = (string)($record['status_kesibukan'] ?? '-');
        $detailText = $kesibukan === 'Bekerja'
            ? trim(($detail['profesi_jabatan'] ?? '') . ' — ' . ($detail['instansi_perusahaan'] ?? ''), ' —')
            : trim(($detail['nim'] ?? '') . ' • ' . Academic::formatClass($detail['kelas'] ?? '', $detail['nim'] ?? '') . ' • ' . ($detail['jadwal_kuliah'] ?? ''), ' •');
        $mentorId = (string)($record['id'] ?? '');
        $relatedTeams = [];
        foreach ($master['teams'] ?? [] as $team) {
            if ((string)($team['mentor_id'] ?? '') === $mentorId) {
                $teamName = trim((string)($team['nama_tim'] ?? ''));
                if ($teamName === '') {
                    $teamName = trim((string)($team['id'] ?? ''));
                }
                if ($teamName !== '') {
                    $relatedTeams[] = $teamName;
                }
            }
        }
        $summaryFields = [
            'Nama Lengkap' => $record['nama_lengkap'] ?? '-',
            'Nomor WhatsApp' => $record['nomor_whatsapp'] ?? '-',
            'Gender' => $record['gender'] ?? '-',
            'Kesibukan' => $kesibukan . ($detailText !== '' ? ' — ' . $detailText : ''),
            'Amanah Organisasi' => $record['amanah_organisasi'] ?? '-',
            'Tim yang Didampingi' => $relatedTeams !== [] ? implode(', ', $relatedTeams) : '-',
            'Status' => $record['status'] ?? 'Aktif',
        ];
    } elseif ($tipe === 'tim') {
        $menteeCount = 0;
        $teamId = (string)($record['id'] ?? '');
        foreach ($master['mentees'] ?? [] as $mentee) {
            if ((string)($mentee['tim_id'] ?? '') === $teamId) {
                $menteeCount++;
            }
        }
        $teamLevel = strtoupper(trim((string)($record['level'] ?? '')));
        $teamLevelText = $teamLevel === 'L1'
            ? 'L1 — Mentoring Awal (aktif di kepengurusan)'
            : ($teamLevel === 'L2'
                ? 'L2 — Liqo (lulus kaderisasi PPI, SIID, dan SIIL)'
                : 'Belum diatur');
        $summaryFields = [
            'Nama Tim' => $record['nama_tim'] ?? '-',
            'Level Kelompok' => $teamLevelText,
            'Mentor Pendamping' => $mentorNames[$record['mentor_id'] ?? ''] ?? ($record['mentor_id'] ?? '-'),
            'Jumlah Mentee' => $menteeCount . ' mentee',
            'Status' => $record['status'] ?? 'Aktif',
        ];
    } else {
        $semester = Academic::semesterFromNim($record['nim'] ?? '');
        $stambuk = Academic::entryYearFromNim($record['nim'] ?? '');
        $summaryFields = [
            'Nama Lengkap' => $record['nama_lengkap'] ?? '-',
            'NIM' => $record['nim'] ?? '-',
            'Kelas' => Academic::formatClass($record['kelas'] ?? '', $record['nim'] ?? '') ?: '-',
            'Semester' => $semester !== null
                ? $semester . ($stambuk !== null ? ' (stambuk ' . $stambuk . ')' : '')
                : '-',
            'Tim' => ($teamNames[$record['tim_id'] ?? ''] ?? '') !== '' ? $teamNames[$record['tim_id'] ?? ''] : ($record['tim_id'] ?? '-'),
            'Mentor' => $mentorNames[$record['mentor_id'] ?? ''] ?? ($record['mentor_id'] ?? '-'),
            'Status Keaktifan' => $record['status_keaktifan'] ?? 'Aktif',
        ];
        if (!empty($record['delegate_for'] ?? '')) {
            $delegateMentor = $mentorNames[$record['delegate_for'] ?? ''] ?? ($record['delegate_for'] ?? '-');
            $summaryFields['Perwakilan Mentor'] = $delegateMentor;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isSingle ? 'Pengaturan ' . $h($focusName !== '' ? $focusName : $focusId) : 'Pengaturan Data ' . $h($cfg['label']) ?> — Kelola Data Master Mentoring</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=27">
    <style>
        .settings-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        .settings-head .card-title { margin-bottom: 0; }
        .table-search-bar { margin-bottom: 14px; display: flex; align-items: center; }
        .table-search-input {
            width: 100%;
            max-width: 340px;
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 8px 12px;
            color: #f8fafc;
            font-size: 0.875rem;
            outline: none;
            transition: border-color 0.2s;
        }
        .table-search-input:focus { border-color: var(--primary); }
        .row-action {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 6px;
            border: 1px solid #334155;
            background: #1e293b;
            color: #cbd5e1;
            font-size: 0.78rem;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: all 0.2s;
        }
        .row-action:hover { border-color: #38bdf8; color: #38bdf8; }
        .settings-empty {
            padding: 20px;
            text-align: center;
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        /* Header pengaturan satu data + tombol hapus di pojok kanan atas */
        .settings-page-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 16px;
            text-align: left;
            flex-wrap: wrap;
        }
        .settings-page-header .subpage-back { margin-top: 10px; }
        .btn-delete-top {
            flex: 0 0 auto;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 14px;
            border-radius: 10px;
            border: 1px solid #7f1d1d;
            background: rgba(239, 68, 68, 0.12);
            color: #fca5a5;
            font-family: inherit;
            font-size: 0.83rem;
            font-weight: 700;
            cursor: pointer;
            transition: all 0.2s;
        }
        .btn-delete-top:hover { background: rgba(239, 68, 68, 0.25); border-color: #ef4444; }

        /* Kartu profil */
        .settings-profile {
            display: flex;
            align-items: flex-start;
            gap: 18px;
            flex-wrap: wrap;
        }
        .settings-avatar {
            width: 132px;
            height: 132px;
            border-radius: 20px;
            overflow: hidden;
            border: 1px solid var(--card-border);
            background: #0b1120;
            display: flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
        }
        .settings-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .settings-avatar .avatar-initial { font-size: 2.4rem; }
        [data-theme="light"] .settings-avatar {
            background: #f1f5f9;
            border-color: rgba(15, 23, 42, 0.14);
            color: #334155;
        }
        [data-theme="light"] .settings-avatar .avatar-initial {
            color: #1e293b;
        }
        .settings-profile-body { flex: 1 1 280px; min-width: 0; }
        .settings-profile-body .card-title { margin-bottom: 4px; }
        .settings-profile-body .photo-fields { margin-top: 8px; }
        .settings-save-photo {
            width: auto !important;
            padding: 9px 18px;
            margin-top: 10px;
            font-size: 0.87rem;
            min-height: 40px;
        }

        /* Ringkasan biodata */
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
            min-width: 0;
        }
        .summary-label {
            display: block;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            color: #64748b;
            margin-bottom: 3px;
        }
        .summary-value {
            font-size: 0.92rem;
            color: #e2e8f0;
            word-break: break-word;
        }
        [data-theme="light"] .summary-item {
            background: #f8fafc;
            border-color: rgba(15, 23, 42, 0.14);
        }
        [data-theme="light"] .summary-label {
            color: #64748b;
        }
        [data-theme="light"] .summary-value {
            color: #0f172a;
        }
        .settings-card-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 16px;
        }
        .settings-card-actions .ui-btn-group .btn-action,
        .settings-card-actions .ui-btn-group .btn-cancel {
            width: auto;
            min-height: 40px;
            padding: 8px 14px;
            font-size: 0.88rem;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .bio-btn-on {
            background: rgba(16, 185, 129, 0.14);
            color: #6ee7b7;
        }
        .bio-btn-off {
            background: rgba(148, 163, 184, 0.12);
            color: #cbd5e1;
        }
        [data-theme="light"] .bio-btn-on {
            background: #dcfce7;
            color: #166534;
        }
        [data-theme="light"] .bio-btn-off {
            background: #f1f5f9;
            color: #334155;
        }

        /* Modal konfirmasi hapus */
        .modal-overlay {
            position: fixed;
            inset: 0;
            z-index: 200;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 18px;
            background: rgba(2, 6, 23, 0.72);
            backdrop-filter: blur(2px);
        }
        .modal-overlay.active { display: flex; }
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
        .modal-option {
            display: flex;
            gap: 10px;
            align-items: flex-start;
            padding: 11px 12px;
            border: 1px solid #334155;
            border-radius: 10px;
            margin-bottom: 9px;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.87rem;
            color: #e2e8f0;
            line-height: 1.45;
        }
        .modal-option:has(input:checked) {
            border-color: #ef4444;
            background: rgba(239, 68, 68, 0.08);
        }
        .modal-option input { margin-top: 3px; accent-color: #ef4444; }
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
        [data-theme="light"] .modal-option {
            border-color: rgba(34, 40, 37, 0.16);
            color: #1b2420;
            background: #f8faf9;
        }
        [data-theme="light"] .modal-option:has(input:checked) {
            border-color: #dc2626;
            background: rgba(239, 68, 68, 0.08);
        }
        .modal-option small {
            display: block;
            color: var(--text-muted);
            font-size: 0.78rem;
            font-weight: 400;
            margin-top: 2px;
        }
        .modal-impact {
            font-size: 0.8rem;
            color: #fbbf24;
            background: rgba(245, 158, 11, 0.1);
            border: 1px solid rgba(245, 158, 11, 0.35);
            border-radius: 8px;
            padding: 9px 11px;
            margin: 4px 0 14px;
            line-height: 1.5;
            display: none;
        }
        .modal-actions {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            margin-top: 16px;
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

        /* Modal link pendaftaran biometrik (memakai komponen Modal UI aplikasi) */
        .biometric-modal { max-width: 520px; }
        .biometric-modal .modal-title { color: var(--primary); }
        .biometric-modal .modal-message { text-align: left; }
        .biometric-modal .biometric-field { text-align: left; }
        .biometric-wa-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 0 12px;
            min-height: 40px;
            background: #16a34a;
            color: #fff;
            text-decoration: none;
            border-radius: 8px;
            flex-shrink: 0;
        }
        .biometric-wa-btn:hover { background: #15803d; }

        @media (max-width: 560px) {
            .summary-grid { grid-template-columns: 1fr; }
            .settings-page-header { flex-direction: column; }
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container" style="max-width: 960px;">
    <header class="page-header<?= $isSingle ? ' settings-page-header' : '' ?>">
        <div>
            <h1 class="page-title"><?= $isSingle ? 'Pengaturan ' . $h($focusName !== '' ? $focusName : $focusId) : 'Pengaturan Data ' . $h($cfg['label']) ?></h1>
            <p class="page-subtitle"><?= $isSingle
                ? 'Kelola foto profil dan data ' . $h(strtolower($cfg['label'])) . ' ini.'
                : 'Pilih data ' . $h(strtolower($cfg['label'])) . ' yang ingin diatur.' ?></p>
            <div class="subpage-back">
                <a href="<?= $h($basePath) ?>#<?= $h($cfg['tab']) ?>">&larr; Kembali ke Data Master</a>
            </div>
        </div>
        <?php if ($record !== null): ?>
            <button type="button" class="btn-delete-top" onclick="openDeleteModal()">&#128465; Hapus Data</button>
        <?php endif; ?>
    </header>

    <?php if ($successMessage !== ''): ?>
        <div style="background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; color: #34d399; padding: 12px; border-radius: 8px; margin-bottom: 16px;">
            <?= $h($successMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($errorMessage !== ''): ?>
        <div style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            <?= $h($errorMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($isSingle && $record === null): ?>
        <div class="card">
            <div class="settings-empty">
                Data <?= $h(strtolower($cfg['label'])) ?> dengan ID <?= $h($focusId) ?> tidak ditemukan.
            </div>
        </div>
    <?php elseif ($isSingle): ?>
        <?php
        $isBiometricEnrolled = $cfg['is_person'] && !empty($record['biometric']['enrolled']);
        $biometricMethod = $cfg['is_person'] ? (string)($record['biometric']['method'] ?? '') : '';
        $activeBioToken = $cfg['is_person'] ? Biometric::getActiveSetupToken($tipe, $focusId) : null;
        $hasActiveBioLink = $activeBioToken !== null;
        $activeBioUrl = $hasActiveBioLink ? ($shareBase . 'setup-biometric?token=' . urlencode((string)$activeBioToken['token'])) : '';
        $activeBioExpiresText = ($hasActiveBioLink && !empty($activeBioToken['expires_at']))
            ? date('d M Y H:i', strtotime((string)$activeBioToken['expires_at'])) . ' WIB'
            : '-';
        $waNumber = preg_replace('/\D+/', '', (string)($record['nomor_whatsapp'] ?? ''));
        if (str_starts_with($waNumber, '0')) {
            $waNumber = '62' . substr($waNumber, 1);
        }
        $waShareUrl = '';
        if ($hasActiveBioLink && $waNumber !== '') {
            $waText = "Assalamu'alaikum {$focusName}, berikut link pendaftaran biometrik Mentoring MAI:\n{$activeBioUrl}\n\nLink berlaku hingga {$activeBioExpiresText}.";
            $waShareUrl = 'https://wa.me/' . rawurlencode($waNumber) . '?text=' . rawurlencode($waText);
        }
        $autoOpenBiometricModal = ((string)($_GET['open_biometric'] ?? '') === '1')
            || in_array((string)($_GET['msg'] ?? ''), ['biometric_reset', 'biometric_link_created', 'biometric_deleted', 'biometric_cancelled'], true);
        ?>
        <div class="card">
            <h3 class="card-title">Ringkasan Data</h3>
            <div class="settings-profile" style="margin-bottom: 16px; padding-bottom: 16px; border-bottom: 1px solid var(--card-border);">
                <div class="settings-avatar" id="settings-photo-preview">
                    <?php if ($fotoUrl): ?>
                        <img src="<?= $h($fotoUrl) ?>" alt="Foto <?= $h($focusName) ?>">
                    <?php else: ?>
                        <span class="avatar-initial"><?= $h(strtoupper(substr($focusName !== '' ? $focusName : '?', 0, 1))) ?></span>
                    <?php endif; ?>
                </div>
                <div class="settings-profile-body">
                    <div class="form-section-label" style="margin-top: 0;"><?= $h($cfg['photo_label']) ?></div>
                    <form method="post" enctype="multipart/form-data">
                        <?= AdminAuth::csrfField() ?>
                        <input type="hidden" name="action" value="upload_photo">
                        <input type="hidden" name="tipe" value="<?= $h($tipe) ?>">
                        <input type="hidden" name="id" value="<?= $h($focusId) ?>">
                        <div class="photo-fields">
                            <input type="file" name="foto_profil" accept="image/*"
                                   class="form-control" data-profile-photo
                                   data-allow-clipboard="true"
                                   <?= $tipe === 'tim' ? 'data-require-face="false" data-crop="contain"' : 'capture="user"' ?>
                                   data-preview="settings-photo-preview" data-info="settings-photo-info">
                            <div class="photo-hint" id="settings-photo-info"><?= $h($cfg['photo_hint']) ?></div>
                            <button type="submit" class="submit-btn settings-save-photo">Simpan Foto</button>
                        </div>
                    </form>
                </div>
            </div>
            <div class="summary-grid">
                <?php foreach ($summaryFields as $label => $value): ?>
                    <div class="summary-item">
                        <span class="summary-label"><?= $h($label) ?></span>
                        <span class="summary-value"><?= $h($value !== '' ? $value : '-') ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php
            if ($tipe === 'mentor'):
                $teamsOfMentor = [];
                foreach ($master['teams'] ?? [] as $t) {
                    if ((string)($t['mentor_id'] ?? '') === $focusId) {
                        $teamsOfMentor[] = $t;
                    }
                }
                $menteesByTeam = [];
                $allMenteesById = [];
                $currentDelegatesByTeam = [];
                $mentorTeamIdMap = [];
                foreach ($teamsOfMentor as $t) {
                    $tidKey = (string)($t['id'] ?? '');
                    if ($tidKey !== '') {
                        $mentorTeamIdMap[$tidKey] = true;
                        $menteesByTeam[$tidKey] = [];
                    }
                }
                foreach ($master['mentees'] ?? [] as $m) {
                    $mId = (string)($m['id'] ?? '');
                    if ($mId === '') continue;
                    $mEntry = [
                        'id' => $mId,
                        'nama_lengkap' => (string)($m['nama_lengkap'] ?? ''),
                        'nim' => (string)($m['nim'] ?? '-'),
                    ];
                    $allMenteesById[$mId] = $mEntry;
                    $mTimId = (string)($m['tim_id'] ?? '');
                    if ($mTimId !== '' && isset($mentorTeamIdMap[$mTimId])) {
                        $menteesByTeam[$mTimId][] = $mEntry;
                    }
                    $delegatedTeams = isset($m['delegate_for_teams']) && is_array($m['delegate_for_teams'])
                        ? $m['delegate_for_teams']
                        : ((!empty($m['delegate_for'] ?? '') && !empty($m['tim_id'] ?? '')) ? [(string)$m['tim_id']] : []);
                    foreach ($delegatedTeams as $dtid) {
                        $dtid = (string)$dtid;
                        if (isset($mentorTeamIdMap[$dtid]) && !isset($currentDelegatesByTeam[$dtid])) {
                            $currentDelegatesByTeam[$dtid] = $mId;
                        }
                    }
                }
                foreach ($currentDelegatesByTeam as $dtid => $mId) {
                    if (!isset($allMenteesById[$mId])) continue;
                    $existsInTeam = false;
                    foreach ($menteesByTeam[$dtid] as $me) {
                        if ($me['id'] === $mId) { $existsInTeam = true; break; }
                    }
                    if (!$existsInTeam) {
                        $menteesByTeam[$dtid][] = $allMenteesById[$mId];
                    }
                }
            ?>
            <form method="POST" action="<?= $h($settingsUrl) ?>" id="delegate-form" style="margin-top: 16px; padding-top: 14px; border-top: 1px solid var(--card-border);">
                <?= AdminAuth::csrfField() ?>
                <input type="hidden" name="action" value="save_delegates">
                <div class="form-section-label" style="margin-top: 0;">Mentee Perwakilan (Penginput Laporan)<span id="delegate-save-status" style="margin-left:8px;font-size:0.8rem;font-weight:600;color:var(--text-muted);text-transform:none;letter-spacing:0;"></span></div>
                <?php if ($teamsOfMentor === []): ?>
                    <div class="photo-hint">Mentor ini belum mengelola tim mentoring mana pun. Tambahkan atau tugaskan tim terlebih dahulu untuk mengatur mentee perwakilan.</div>
                <?php else: ?>
                    <div style="margin-top: 8px; overflow: visible;">
                        <table class="attendance-table">
                            <thead>
                                <tr>
                                    <th>Kelompok Mentoring</th>
                                    <th>Mentee Perwakilan</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($teamsOfMentor as $t): ?>
                                    <?php
                                    $tid = (string)($t['id'] ?? '');
                                    $curId = $currentDelegatesByTeam[$tid] ?? '';
                                    ?>
                                    <tr>
                                        <td><b><?= $h($t['nama_tim'] ?? '') ?></b></td>
                                        <td>
                                            <select name="delegate_by_team[<?= $h($tid) ?>]" class="form-control" data-searchable>
                                                <option value="">-- Tidak ada perwakilan --</option>
                                                <?php foreach (($menteesByTeam[$tid] ?? []) as $m): ?>
                                                    <option value="<?= $h($m['id']) ?>" <?= $m['id'] === $curId ? 'selected' : '' ?>>
                                                        <?= $h($m['nama_lengkap']) ?> (<?= $h($m['nim']) ?>)
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </form>
            <?php endif; ?>
            <div class="settings-card-actions">
                <div class="ui-btn-group" role="group" aria-label="Aksi pengaturan">
                    <a class="btn-action" href="<?= $h($basePath . $cfg['edit'] . '?id=' . urlencode($focusId)) ?>">Ubah Biodata</a>
                    <?php if ($cfg['is_person']): ?>
                    <button type="button" class="btn-action <?= $isBiometricEnrolled ? 'bio-btn-on' : 'bio-btn-off' ?>" onclick="openBiometricModal()">
                        <?= $isBiometricEnrolled ? '● Biometrik Terpasang' : '○ Biometrik Belum Terpasang' ?>
                    </button>
                    <?php endif; ?>
                    <a class="btn-cancel" href="<?= $h($basePath) ?>#<?= $h($cfg['tab']) ?>">Kembali</a>
                </div>
            </div>
        </div>

        <?php if ($cfg['is_person']): ?>
        <div class="modal-overlay" id="biometric-modal" aria-hidden="true" data-auto-open="<?= $autoOpenBiometricModal ? '1' : '0' ?>">
            <div class="modal biometric-modal" role="dialog" aria-modal="true" aria-labelledby="biometric-modal-title">
                <div class="modal-icon info">&#128274;</div>
                <h3 class="modal-title" id="biometric-modal-title">Biometrik — <?= $h($focusName) ?></h3>
                <p class="modal-message">
                    Status biometrik:
                    <?php if ($isBiometricEnrolled): ?>
                        <b style="color:#34d399;">Terpasang</b><?= $biometricMethod !== '' ? ' (' . $h($biometricMethod === 'webauthn' ? 'WebAuthn' : 'Pola 3x3') . ')' : '' ?>.
                    <?php else: ?>
                        <b style="color:#94a3b8;">Belum Terpasang</b>.
                    <?php endif; ?>
                </p>
                <?php if ($hasActiveBioLink): ?>
                <div class="form-group biometric-field" style="margin-bottom: 0;">
                    <label>Link Pendaftaran Biometrik Aktif</label>
                    <div class="link-box" style="display:flex;gap:8px;align-items:center;">
                        <input type="text" class="form-control" value="<?= $h($activeBioUrl) ?>" readonly>
                        <button type="button" class="submit-btn biometric-copy-btn" onclick="copyLink(this)" aria-label="Salin ke clipboard" title="Salin ke clipboard" style="padding:0 12px;display:inline-flex;align-items:center;justify-content:center;min-height:40px;">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg>
                        </button>
                        <?php if ($waShareUrl !== ''): ?>
                        <a href="<?= $h($waShareUrl) ?>" target="_blank" rel="noopener noreferrer" class="submit-btn biometric-wa-btn" aria-label="Kirim link ke WhatsApp" title="Kirim link ke WhatsApp">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 2L11 13"></path>
                                <path d="M22 2L15 22l-4-9-9-4 20-7z"></path>
                            </svg>
                        </a>
                        <?php endif; ?>
                    </div>
                    <div class="photo-hint" style="margin-top:6px;">Berlaku hingga <?= $h($activeBioExpiresText) ?>. Link hilang otomatis setelah setup berhasil.</div>
                </div>
                <?php endif; ?>
                <div class="modal-actions" style="flex-wrap:wrap;">
                    <?php if ($isBiometricEnrolled): ?>
                    <form method="post" style="display:inline;"
                          data-confirm="Hapus data biometrik milik <?= $h($focusName) ?>? Pemilik data tidak lagi dapat memverifikasi laporan sampai mendaftar ulang."
                          data-confirm-title="Hapus Biometrik">
                        <?= AdminAuth::csrfField() ?>
                        <input type="hidden" name="action" value="delete_biometric">
                        <input type="hidden" name="tipe" value="<?= $h($tipe) ?>">
                        <input type="hidden" name="id" value="<?= $h($focusId) ?>">
                        <button type="submit" class="modal-btn danger">Hapus</button>
                    </form>
                    <?php endif; ?>
                    <?php if ($hasActiveBioLink): ?>
                    <form method="post" style="display:inline;"
                          data-confirm="Nonaktifkan dan hapus link pendaftaran biometrik yang sedang aktif? Link yang sudah dibagikan tidak dapat digunakan lagi."
                          data-confirm-title="Nonaktifkan Link Pendaftaran">
                        <?= AdminAuth::csrfField() ?>
                        <input type="hidden" name="action" value="cancel_biometric">
                        <input type="hidden" name="tipe" value="<?= $h($tipe) ?>">
                        <input type="hidden" name="id" value="<?= $h($focusId) ?>">
                        <button type="submit" class="modal-btn" style="background:rgba(245,158,11,0.16);border:1px solid rgba(245,158,11,0.4);color:#fbbf24;">Link Aktif • Nonaktifkan</button>
                    </form>
                    <?php else: ?>
                    <form method="post" style="display:inline;"
                          data-confirm="Buat link pendaftaran biometrik untuk <?= $h($focusName) ?>? Link harus dibagikan kepada pemilik data untuk menyiapkan atau mereset biometrik."
                          data-confirm-title="Buat Link/Reset Biometrik">
                        <?= AdminAuth::csrfField() ?>
                        <input type="hidden" name="action" value="create_biometric_link">
                        <input type="hidden" name="tipe" value="<?= $h($tipe) ?>">
                        <input type="hidden" name="id" value="<?= $h($focusId) ?>">
                        <button type="submit" class="modal-btn" style="background:rgba(56,189,248,0.16);border:1px solid rgba(56,189,248,0.4);color:#38bdf8;">Buat Link/Reset</button>
                    </form>
                    <?php endif; ?>
                    <button type="button" class="modal-btn primary" onclick="closeBiometricModal()">Tutup</button>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="modal-overlay" id="delete-modal" aria-hidden="true">
            <div class="modal-box" role="dialog" aria-modal="true" aria-labelledby="delete-modal-title">
                <h3 id="delete-modal-title">Hapus Data <?= $h($cfg['label']) ?></h3>
                <p>
                    Konfirmasi alasan penghapusan <b><?= $h($focusName) ?></b>. Tindakan ini tidak dapat
                    dibatalkan dari halaman ini.
                </p>
                <form method="post" id="delete-form">
            <?= AdminAuth::csrfField() ?>
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="tipe" value="<?= $h($tipe) ?>">
                    <input type="hidden" name="id" value="<?= $h($focusId) ?>">

                    <?php if ($cfg['is_person']): ?>
                        <label class="modal-option">
                            <input type="radio" name="delete_reason" value="kesalahan" checked onchange="updateDeleteImpact()">
                            <span>
                                Ada kesalahan data
                                <small>Data dihapus permanen dan tidak disimpan di arsip.</small>
                            </span>
                        </label>
                        <label class="modal-option">
                            <input type="radio" name="delete_reason" value="dikeluarkan" onchange="updateDeleteImpact()">
                            <span>
                                Sudah dikeluarkan dari UKMI
                                <small>Data dipindahkan ke Arsip Purna sebagai tempat khusus mentor/mentee yang telah pergi.</small>
                            </span>
                        </label>
                    <?php else: ?>
                        <input type="hidden" name="delete_reason" value="kesalahan">
                        <label class="modal-option">
                            <input type="radio" name="delete_reason" value="kesalahan" checked disabled>
                            <span>
                                Ada kesalahan data
                                <small>Tim hanya dapat dihapus permanen.</small>
                            </span>
                        </label>
                    <?php endif; ?>

                    <div class="modal-impact" id="delete-impact">
                        Data akan dipindahkan ke <b>Arsip Purna</b>, bukan dihapus permanen. Riwayat biodata
                        tetap tersimpan untuk mentor/mentee yang telah pergi.
                    </div>

                    <div class="form-group" style="margin-bottom: 0;">
                        <label for="delete-note">Catatan (opsional)</label>
                        <textarea name="delete_note" id="delete-note" class="form-control" rows="2"
                                  placeholder="Mis. dikeluarkan pada sidang organisasi November 2026..."></textarea>
                    </div>

                    <div class="modal-actions">
                        <button type="button" class="btn-cancel" onclick="closeDeleteModal()">Batal</button>
                        <button type="submit" class="danger-btn">Hapus Data</button>
                    </div>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="tab-actions">
            <a href="<?= $h($basePath . $cfg['add']) ?>" class="btn-action">+ Tambah <?= $h($cfg['label']) ?></a>
        </div>

        <div class="card">
            <div class="settings-head">
                <h3 class="card-title">Daftar <?= $h($cfg['label']) ?></h3>
                <span style="color: var(--text-muted); font-size: 0.85rem;"><?= count($rows) ?> data</span>
            </div>

            <?php if ($rows === []): ?>
                <div class="settings-empty">Belum ada data <?= $h(strtolower($cfg['label'])) ?>.</div>
            <?php else: ?>
                <div class="table-search-bar">
                    <input type="text" class="table-search-input" id="settings-search"
                           placeholder="🔍 Cari data <?= $h(strtolower($cfg['label'])) ?>...">
                </div>
                <div class="table-scroll">
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <?php foreach ($columns as $column): ?>
                                    <th><?= $h($column) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody id="settings-tbody">
                            <?php foreach ($rows as $row): ?>
                                <?php
                                $id = (string)($row['id'] ?? '');
                                $openUrl = $basePath . 'pengaturan?tipe=' . urlencode($tipe) . '&id=' . urlencode($id);
                                ?>
                                <tr>
                                    <?php if ($tipe === 'mentor'): ?>
                                        <?= $renderAvatar($row['foto_profil'] ?? null, $row['nama_lengkap'] ?? '') ?>
                                        <td><b><?= $h($row['nama_lengkap'] ?? '-') ?></b><br><small><?= $h($id) ?></small></td>
                                        <td><?= $h($row['nomor_whatsapp'] ?? '-') ?></td>
                                        <td><?= $h($row['status_kesibukan'] ?? '-') ?></td>
                                        <?php
                                        $mStatus = (string)($row['status'] ?? 'Aktif');
                                        $mBadge = $mStatus === 'Peringatan' ? 'peringatan' : ($mStatus === 'Tidak Aktif' ? 'tidak_aktif' : ($mStatus === 'Belum Terukur' ? 'belum_terukur' : ($mStatus === 'Tidak Membina' ? 'tidak_membina' : 'aktif')));
                                        ?>
                                        <td><span class="badge-status <?= $mBadge ?>"><?= $h($mStatus) ?></span></td>
                                    <?php elseif ($tipe === 'tim'): ?>
                                        <?php
                                        $tLevel = strtoupper(trim((string)($row['level'] ?? '')));
                                        $tLevelClass = $tLevel === 'L1' ? 'level-l1' : ($tLevel === 'L2' ? 'level-l2' : 'level-unset');
                                        $tLevelLabel = $tLevel !== '' ? $tLevel : 'Belum diatur';
                                        ?>
                                        <?= $renderAvatar($row['foto_profil'] ?? null, $row['nama_tim'] ?? '') ?>
                                        <td><b><?= $h($row['nama_tim'] ?? '-') ?></b> <span class="badge-level <?= $tLevelClass ?>"><?= $h($tLevelLabel) ?></span><br><small><?= $h($id) ?></small></td>
                                        <td><?= $h($mentorNames[$row['mentor_id'] ?? ''] ?? ($row['mentor_id'] ?? '-')) ?></td>
                                        <?php
                                        $tStatus = (string)($row['status'] ?? 'Aktif');
                                        $tBadge = $tStatus === 'Peringatan' ? 'peringatan' : ($tStatus === 'Tidak Aktif' ? 'tidak_aktif' : ($tStatus === 'Belum Terukur' ? 'belum_terukur' : 'aktif'));
                                        ?>
                                        <td><span class="badge-status <?= $tBadge ?>"><?= $h($tStatus) ?></span></td>
                                    <?php else: ?>
                                        <?php
                                        $statusBadgeClass = ($row['status_keaktifan'] ?? '') === 'Peringatan'
                                            ? 'peringatan'
                                            : ((($row['status_keaktifan'] ?? '') === 'Tidak Aktif')
                                                ? 'tidak_aktif'
                                                : ((($row['status_keaktifan'] ?? '') === 'Belum Terukur') ? 'belum_terukur' : 'aktif'));
                                        ?>
                                        <?= $renderAvatar($row['foto_profil'] ?? null, $row['nama_lengkap'] ?? '') ?>
                                        <td><b><?= $h($row['nama_lengkap'] ?? '-') ?></b><br><small><?= $h($id) ?></small></td>
                                        <?php $kelasArsip = Academic::formatClass($row['kelas'] ?? '', $row['nim'] ?? ''); ?>
                                        <td><?= $h($row['nim'] ?? '-') ?><?= $kelasArsip !== '' ? ' • ' . $h($kelasArsip) : '' ?></td>
                                        <td><?= $h(($teamNames[$row['tim_id'] ?? ''] ?? '') !== '' ? $teamNames[$row['tim_id'] ?? ''] : ($row['tim_id'] ?? '-')) ?></td>
                                        <td><span class="badge-status <?= $statusBadgeClass ?>"><?= $h($row['status_keaktifan'] ?? 'Aktif') ?></span></td>
                                    <?php endif; ?>
                                    <td>
                                        <a class="row-action" href="<?= $h($openUrl) ?>">&#9881; Atur</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script src="<?= $h($appBase) ?>public/assets/js/modal.js?v=6"></script>
<script>
function openDeleteModal() {
    const modal = document.getElementById('delete-modal');
    if (!modal) return;
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
    updateDeleteImpact();
}

function closeDeleteModal() {
    const modal = document.getElementById('delete-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
}

function openBiometricModal() {
    const modal = document.getElementById('biometric-modal');
    if (!modal) return;
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
}

function closeBiometricModal() {
    const modal = document.getElementById('biometric-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
}

function updateDeleteImpact() {
    const impact = document.getElementById('delete-impact');
    if (!impact) return;
    const selected = document.querySelector('input[name="delete_reason"]:checked');
    impact.style.display = (selected && selected.value === 'dikeluarkan') ? 'block' : 'none';
}

document.addEventListener('DOMContentLoaded', () => {
    // Konfirmasi tindakan berisiko memakai Modal UI milik aplikasi,
    // bukan window.confirm bawaan browser.
    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                return;
            }
            event.preventDefault();
            const message = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
            const title = form.getAttribute('data-confirm-title') || 'Konfirmasi';
            const proceed = () => {
                form.dataset.confirmed = '1';
                if (typeof window.ukmiShowLoadingOverlay === 'function') {
                    const actionInput = form.querySelector('input[name="action"]');
                    const actionVal = actionInput ? actionInput.value : '';
                    const msg = (actionVal === 'reset_biometric' || actionVal === 'create_biometric_link')
                        ? 'Menyiapkan link biometrik, mohon tunggu...'
                        : (actionVal === 'delete_biometric'
                            ? 'Menghapus data biometrik, mohon tunggu...'
                            : (actionVal === 'cancel_biometric'
                                ? 'Menonaktifkan link biometrik, mohon tunggu...'
                                : 'Memproses permintaan, mohon tunggu...'));
                    window.ukmiShowLoadingOverlay(msg);
                }
                if (typeof form.requestSubmit === 'function') {
                    form.requestSubmit();
                } else {
                    form.submit();
                }
            };
            if (window.Modal && typeof window.Modal.confirm === 'function') {
                window.Modal.confirm(message, title).then((ok) => {
                    if (ok) proceed();
                });
            }
        });
    });

    const modal = document.getElementById('delete-modal');
    if (modal) {
        modal.addEventListener('click', (event) => {
            if (event.target === modal) closeDeleteModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && modal.classList.contains('active')) closeDeleteModal();
        });
    }

    const bioModal = document.getElementById('biometric-modal');
    if (bioModal) {
        if (bioModal.dataset.autoOpen === '1') {
            openBiometricModal();
        }
        bioModal.addEventListener('click', (event) => {
            if (event.target === bioModal) closeBiometricModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape'
                && bioModal.classList.contains('active')
                && !document.querySelector('.modal-overlay.active:not(#biometric-modal)')) {
                closeBiometricModal();
            }
        });
    }

    if (window.WaCopyHelper && window.WaCopyHelper.isDesktop()) {
        document.querySelectorAll('.biometric-wa-btn').forEach((el) => {
            el.style.display = 'none';
        });
    }

    const input = document.getElementById('settings-search');
    const tbody = document.getElementById('settings-tbody');
    if (!input || !tbody) return;

    const rows = Array.from(tbody.querySelectorAll('tr'));
    input.addEventListener('input', () => {
        const keyword = input.value.toLowerCase().trim();
        rows.forEach(row => {
            row.style.display = row.innerText.toLowerCase().includes(keyword) ? '' : 'none';
        });
    });
});

function copyLink(btn) {
    const input = btn.previousElementSibling;
    if (!input) return;
    if (!btn.dataset.defaultIcon) {
        btn.dataset.defaultIcon = btn.innerHTML;
    }
    const done = () => {
        btn.innerHTML = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
        clearTimeout(btn._copyTimer);
        btn._copyTimer = setTimeout(() => { btn.innerHTML = btn.dataset.defaultIcon; }, 1500);
    };
    const fallback = () => {
        input.select();
        try { document.execCommand('copy'); } catch (e) {}
        done();
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(input.value).then(done).catch(fallback);
    } else {
        fallback();
    }
}
</script>
<?php if ($isSingle): ?>
<script src="<?= $h($appBase) ?>public/assets/js/profile-photo.js?v=9"></script>
<?php endif; ?>

<script src="<?= $h($appBase) ?>public/assets/js/searchable-select.js?v=7"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('select[data-searchable]').forEach(function (sel) {
        if (typeof initSearchableSelect === 'function') initSearchableSelect(sel);
    });
    var delegateForm = document.getElementById('delegate-form');
    var delegateStatus = document.getElementById('delegate-save-status');
    if (delegateForm) {
        var saveTimer = null;
        delegateForm.querySelectorAll('select[name^="delegate_by_team["]').forEach(function (sel) {
            sel.addEventListener('change', function () {
                if (delegateStatus) {
                    delegateStatus.style.color = 'var(--text-muted)';
                    delegateStatus.textContent = 'Menyimpan...';
                }
                fetch(delegateForm.getAttribute('action') || window.location.href, {
                    method: 'POST',
                    body: new FormData(delegateForm),
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (r) { return r.json(); }).then(function (data) {
                    if (delegateStatus) {
                        if (data && data.ok) {
                            delegateStatus.style.color = '#10b981';
                            delegateStatus.textContent = '✓ Tersimpan';
                        } else {
                            delegateStatus.style.color = '#ef4444';
                            delegateStatus.textContent = 'Gagal menyimpan';
                        }
                        clearTimeout(saveTimer);
                        saveTimer = setTimeout(function () { delegateStatus.textContent = ''; }, 2200);
                    }
                }).catch(function () {
                    if (delegateStatus) {
                        delegateStatus.style.color = '#ef4444';
                        delegateStatus.textContent = 'Gagal menyimpan';
                    }
                });
            });
        });
    }
});
</script>
</body>
</html>
