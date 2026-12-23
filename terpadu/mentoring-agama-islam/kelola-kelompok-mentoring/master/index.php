<?php
/**
 * public/master/index.php — Manajemen CRUD Data Master (Mentors, Teams, Mentees)
 * Menyediakan antarmuka pengelolaan master data secara mandiri
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\Academic;
use Mentoring\AdminAuth;
use Mentoring\BirthdayReminder;
use Mentoring\ExamWeeks;
use Mentoring\MasterData;
use Mentoring\MasterDataException;
use Mentoring\MasterSchema;
use Mentoring\Config;
use Mentoring\JsonFile;
use Mentoring\ProfilePhoto;
use Mentoring\ReportRepository;
use Mentoring\Watobot;
use Mentoring\BotQueue;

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

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'rollback_archive') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => $basePath, 'style' => 'primary']],
        ]);
    }

    $jenis = strtolower(trim((string)($_POST['jenis'] ?? '')));
    $id = trim((string)($_POST['id'] ?? ''));

    if (!in_array($jenis, ['mentor', 'mentee'], true) || $id === '') {
        header('Location: ' . $basePath . '?error=notfound&tab=tab-archive#tab-archive', true, 303);
        exit;
    }

    $archiveCol = $jenis === 'mentor' ? 'archived_mentors' : 'archived_mentees';
    $targetCol = $jenis === 'mentor' ? 'mentors' : 'mentees';
    $targetTab = $jenis === 'mentor' ? 'tab-mentors' : 'tab-mentees';

    $result = MasterData::transaction(static function (array $master) use ($jenis, $id, $archiveCol, $targetCol): array {
        $index = null;
        foreach ($master[$archiveCol] ?? [] as $i => $row) {
            if ((string)($row['id'] ?? '') === $id) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            throw new MasterDataException('Data tidak ditemukan di Arsip Purna.', 'notfound');
        }

        $record = $master[$archiveCol][$index];
        if (!AdminAuth::canAccessRecord($master, $jenis, $record)) {
            throw new MasterDataException('Anda tidak memiliki akses ke data ini.', 'notfound');
        }

        foreach ($master[$targetCol] ?? [] as $existing) {
            if ((string)($existing['id'] ?? '') === $id) {
                throw new MasterDataException('ID data sudah ada di daftar aktif.', 'validasi');
            }
        }

        if ($jenis === 'mentee') {
            $timId = (string)($record['tim_id'] ?? '');
            $team = null;
            foreach ($master['teams'] ?? [] as $t) {
                if ((string)($t['id'] ?? '') === $timId) {
                    $team = $t;
                    break;
                }
            }
            if ($team === null) {
                throw new MasterDataException('Tim asal mentee ini sudah tidak ada di daftar tim aktif.', 'relasi');
            }
            $record['mentor_id'] = (string)($team['mentor_id'] ?? '');
        }

        $restored = $record;
        unset($restored['archived_at'], $restored['archive_reason'], $restored['archive_note'], $restored['previous_status']);

        $master[$targetCol][] = $restored;
        $master[$archiveCol] = array_values(array_filter(
            $master[$archiveCol] ?? [],
            static fn(array $row): bool => (string)($row['id'] ?? '') !== $id
        ));

        return $master;
    }, 'arsip-rollback');

    if (!$result['ok']) {
        mentoring_redirect_master_error($basePath . '?tab=tab-archive', $result);
    }

    header('Location: ' . $basePath . '?msg=archive_restored&tab=' . urlencode($targetTab) . '#' . $targetTab, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'reset_manual_status') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => $basePath, 'style' => 'primary']],
        ]);
    }

    $jenis = strtolower(trim((string)($_POST['jenis'] ?? '')));
    $id = trim((string)($_POST['id'] ?? ''));

    $colMap = ['mentor' => 'mentors', 'tim' => 'teams', 'mentee' => 'mentees'];
    $tabMap = ['mentor' => 'tab-mentors', 'tim' => 'tab-teams', 'mentee' => 'tab-mentees'];

    if (!isset($colMap[$jenis]) || $id === '') {
        header('Location: ' . $basePath . '?error=notfound', true, 303);
        exit;
    }

    $col = $colMap[$jenis];
    $targetTab = $tabMap[$jenis];

    $result = MasterData::transaction(static function (array $master) use ($jenis, $id, $col): array {
        $index = null;
        foreach ($master[$col] ?? [] as $i => $row) {
            if ((string)($row['id'] ?? '') === $id) {
                $index = $i;
                break;
            }
        }

        if ($index === null) {
            throw new MasterDataException('Data tidak ditemukan.', 'notfound');
        }

        $record = $master[$col][$index];
        if (!AdminAuth::canAccessRecord($master, $jenis, $record)) {
            throw new MasterDataException('Anda tidak memiliki izin untuk mengubah data ini.', 'forbidden');
        }

        unset(
            $master[$col][$index]['status_manual'],
            $master[$col][$index]['status_reason'],
            $master[$col][$index]['recovery_report_date']
        );

        if ($jenis === 'mentee') {
            if (!empty($record['tidak_jelas_kabarnya'])) {
                $newStatus = 'Tidak Aktif';
            } elseif ((int)($record['consecutive_absent'] ?? 0) >= 3) {
                $newStatus = 'Peringatan';
            } else {
                $newStatus = 'Aktif';
                $master[$col][$index]['consecutive_present'] = 0;
            }
            $master[$col][$index]['status_keaktifan'] = $newStatus;
        } else {
            $master[$col][$index]['status'] = 'Aktif';
        }

        return $master;
    }, 'reset_manual_status');

    if (!$result['ok']) {
        header('Location: ' . $basePath . '?error=simpan&pesan=' . urlencode((string)($result['error'] ?? '')), true, 303);
        exit;
    }

    if ($jenis === 'tim' || $jenis === 'mentor') {
        MasterData::syncInactivityWarnings(null, true);
    }

    header('Location: ' . $basePath . '?msg=status_reset_to_system&tab=' . urlencode($targetTab) . '#' . $targetTab, true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'dismiss_warning') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => $basePath, 'style' => 'primary']],
        ]);
    }

    $jenis = strtolower(trim((string)($_POST['jenis'] ?? '')));
    $id = trim((string)($_POST['id'] ?? ''));

    if (!in_array($jenis, ['mentor', 'tim', 'mentee'], true) || $id === '') {
        header('Location: ' . $basePath . '?error=notfound', true, 303);
        exit;
    }

    $dismissFile = Config::getSecureDir() . '/warning_dismissals.json';
    $dismissals = JsonFile::read($dismissFile, []);
    if (!is_array($dismissals)) {
        $dismissals = [];
    }

    $now = time();
    foreach ($dismissals as $k => $exp) {
        if (!is_numeric($exp) || (int)$exp <= $now) {
            unset($dismissals[$k]);
        }
    }
    $dismissals[$jenis . ':' . $id] = $now + (7 * 86400);
    JsonFile::writeAtomic($dismissFile, $dismissals);

    header('Location: ' . $basePath . '?msg=warning_dismissed', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'merge_duplicate') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => $basePath, 'style' => 'primary']],
        ]);
    }

    $mergeMode = trim((string)($_POST['merge_mode'] ?? 'same_type'));
    $choices = is_array($_POST['choices'] ?? null) ? $_POST['choices'] : [];

    if ($mergeMode === 'link_mentor_mentee') {
        $mentorId = trim((string)($_POST['mentor_id'] ?? ''));
        $menteeId = trim((string)($_POST['mentee_id'] ?? ''));

        if ($mentorId === '' || $menteeId === '') {
            header('Location: ' . $basePath . '?error=notfound', true, 303);
            exit;
        }

        $result = MasterData::transaction(static function (array $master) use ($mentorId, $menteeId, $choices): array {
            $mentorIdx = null;
            foreach ($master['mentors'] ?? [] as $i => $row) {
                if ((string)($row['id'] ?? '') === $mentorId) {
                    $mentorIdx = $i;
                    break;
                }
            }
            $menteeIdx = null;
            foreach ($master['mentees'] ?? [] as $i => $row) {
                if ((string)($row['id'] ?? '') === $menteeId) {
                    $menteeIdx = $i;
                    break;
                }
            }

            if ($mentorIdx === null || $menteeIdx === null) {
                throw new MasterDataException('Data mentor atau mentee tidak ditemukan.', 'notfound');
            }

            $mentor = $master['mentors'][$mentorIdx];
            $mentee = $master['mentees'][$menteeIdx];

            if (!AdminAuth::canAccessRecord($master, 'mentor', $mentor) || !AdminAuth::canAccessRecord($master, 'mentee', $mentee)) {
                throw new MasterDataException('Anda tidak memiliki akses ke data ini.', 'notfound');
            }

            $mentor['source_mentee_id'] = $menteeId;

            $sharedTopFields = ['foto_profil', 'nama_lengkap', 'gender', 'tempat_lahir', 'tanggal_lahir', 'nomor_whatsapp', 'alamat_sekarang', 'alamat_orang_tua', 'amanah_organisasi'];
            foreach ($sharedTopFields as $field) {
                $pick = (string)($choices[$field] ?? 'mentor');
                if ($pick === 'mentee') {
                    $mentor[$field] = $mentee[$field] ?? ($mentor[$field] ?? null);
                } else {
                    $mentee[$field] = $mentor[$field] ?? ($mentee[$field] ?? null);
                }
            }

            if (!isset($mentor['detail_kesibukan']) || !is_array($mentor['detail_kesibukan'])) {
                $mentor['detail_kesibukan'] = [];
            }
            foreach (['nim', 'kelas', 'jadwal_kuliah'] as $kField) {
                $pick = (string)($choices[$kField] ?? 'mentor');
                if ($pick === 'mentee') {
                    $mentor['detail_kesibukan'][$kField] = $mentee[$kField] ?? ($mentor['detail_kesibukan'][$kField] ?? '');
                } else {
                    $mentee[$kField] = $mentor['detail_kesibukan'][$kField] ?? ($mentee[$kField] ?? '');
                }
            }

            $master['mentors'][$mentorIdx] = $mentor;
            $master['mentees'][$menteeIdx] = $mentee;

            return $master;
        }, 'tautkan-mentor-mentee');

        if (!$result['ok']) {
            mentoring_redirect_master_error($basePath, $result);
        }

        header('Location: ' . $basePath . '?msg=duplicate_merged', true, 303);
        exit;
    }

    $entityType = strtolower(trim((string)($_POST['entity_type'] ?? '')));
    $keepId = trim((string)($_POST['keep_id'] ?? ''));
    $deleteId = trim((string)($_POST['delete_id'] ?? ''));

    if (!in_array($entityType, ['mentor', 'mentee', 'team'], true) || $keepId === '' || $deleteId === '' || $keepId === $deleteId) {
        header('Location: ' . $basePath . '?error=notfound', true, 303);
        exit;
    }

    $collection = $entityType === 'mentor' ? 'mentors' : ($entityType === 'team' ? 'teams' : 'mentees');

    $result = MasterData::transaction(static function (array $master) use ($entityType, $collection, $keepId, $deleteId, $choices): array {
        $keepIdx = null;
        $deleteIdx = null;
        foreach ($master[$collection] ?? [] as $i => $row) {
            $rid = (string)($row['id'] ?? '');
            if ($rid === $keepId) {
                $keepIdx = $i;
            } elseif ($rid === $deleteId) {
                $deleteIdx = $i;
            }
        }

        if ($keepIdx === null || $deleteIdx === null) {
            throw new MasterDataException('Salah satu data duplikat tidak ditemukan.', 'notfound');
        }

        $keepRecord = $master[$collection][$keepIdx];
        $deleteRecord = $master[$collection][$deleteIdx];

        if (!AdminAuth::canAccessRecord($master, $entityType, $keepRecord) || !AdminAuth::canAccessRecord($master, $entityType, $deleteRecord)) {
            throw new MasterDataException('Anda tidak memiliki akses ke data ini.', 'notfound');
        }

        if ($entityType === 'mentor') {
            $topFields = ['foto_profil', 'nama_lengkap', 'gender', 'tempat_lahir', 'tanggal_lahir', 'nomor_whatsapp', 'status_kesibukan', 'alamat_sekarang', 'alamat_orang_tua', 'amanah_organisasi', 'status', 'source_mentee_id'];
            foreach ($topFields as $field) {
                if ((string)($choices[$field] ?? 'keep') === 'delete' && array_key_exists($field, $deleteRecord)) {
                    $keepRecord[$field] = $deleteRecord[$field];
                }
            }
            if (empty($keepRecord['biometric']['enrolled']) && !empty($deleteRecord['biometric']['enrolled'])) {
                $keepRecord['biometric'] = $deleteRecord['biometric'];
            }
            if (!isset($keepRecord['detail_kesibukan']) || !is_array($keepRecord['detail_kesibukan'])) {
                $keepRecord['detail_kesibukan'] = [];
            }
            $detailFields = ['nim', 'kelas', 'jadwal_kuliah', 'instansi_perusahaan', 'profesi_jabatan', 'jadwal_kerja'];
            foreach ($detailFields as $dField) {
                if ((string)($choices['detail_kesibukan.' . $dField] ?? 'keep') === 'delete') {
                    $keepRecord['detail_kesibukan'][$dField] = $deleteRecord['detail_kesibukan'][$dField] ?? '';
                }
            }
            foreach (['teams', 'mentees', 'archived_mentees'] as $refCol) {
                foreach ($master[$refCol] ?? [] as $ri => $rRow) {
                    if ((string)($rRow['mentor_id'] ?? '') === $deleteId) {
                        $master[$refCol][$ri]['mentor_id'] = $keepId;
                    }
                }
            }
        } elseif ($entityType === 'mentee') {
            $topFields = ['foto_profil', 'nama_lengkap', 'gender', 'tempat_lahir', 'tanggal_lahir', 'nomor_whatsapp', 'nim', 'kelas', 'jadwal_kuliah', 'tim_id', 'alamat_sekarang', 'alamat_orang_tua', 'amanah_organisasi', 'status_keaktifan'];
            foreach ($topFields as $field) {
                if ((string)($choices[$field] ?? 'keep') === 'delete' && array_key_exists($field, $deleteRecord)) {
                    $keepRecord[$field] = $deleteRecord[$field];
                }
            }
            if (empty($keepRecord['biometric']['enrolled']) && !empty($deleteRecord['biometric']['enrolled'])) {
                $keepRecord['biometric'] = $deleteRecord['biometric'];
            }
            $chosenTimId = (string)($keepRecord['tim_id'] ?? '');
            if ($chosenTimId !== '') {
                foreach ($master['teams'] ?? [] as $tRow) {
                    if ((string)($tRow['id'] ?? '') === $chosenTimId) {
                        $keepRecord['mentor_id'] = (string)($tRow['mentor_id'] ?? '');
                        break;
                    }
                }
            }
            foreach ($master['registrants'] ?? [] as $ri => $rRow) {
                if ((string)($rRow['assigned_mentee_id'] ?? '') === $deleteId) {
                    $master['registrants'][$ri]['assigned_mentee_id'] = $keepId;
                }
            }
            foreach (['mentors', 'archived_mentors'] as $refCol) {
                foreach ($master[$refCol] ?? [] as $ri => $rRow) {
                    if ((string)($rRow['source_mentee_id'] ?? '') === $deleteId) {
                        $master[$refCol][$ri]['source_mentee_id'] = $keepId;
                    }
                }
            }
        } else {
            $topFields = ['foto_profil', 'nama_tim', 'mentor_id', 'status'];
            foreach ($topFields as $field) {
                if ((string)($choices[$field] ?? 'keep') === 'delete' && array_key_exists($field, $deleteRecord)) {
                    $keepRecord[$field] = $deleteRecord[$field];
                    if ($field === 'foto_profil') {
                        $keepRecord['logo_sha256'] = $deleteRecord['logo_sha256'] ?? '';
                        $keepRecord['logo_phash'] = $deleteRecord['logo_phash'] ?? '';
                    }
                }
            }
            $keptMentorId = (string)($keepRecord['mentor_id'] ?? '');
            foreach (['mentees', 'archived_mentees'] as $refCol) {
                foreach ($master[$refCol] ?? [] as $ri => $rRow) {
                    if ((string)($rRow['tim_id'] ?? '') === $deleteId) {
                        $master[$refCol][$ri]['tim_id'] = $keepId;
                        if ($keptMentorId !== '') {
                            $master[$refCol][$ri]['mentor_id'] = $keptMentorId;
                        }
                    }
                }
            }
            foreach ($master['registrants'] ?? [] as $ri => $rRow) {
                if ((string)($rRow['assigned_tim_id'] ?? '') === $deleteId) {
                    $master['registrants'][$ri]['assigned_tim_id'] = $keepId;
                }
            }
        }

        $master[$collection][$keepIdx] = $keepRecord;
        $master[$collection] = array_values(array_filter(
            $master[$collection] ?? [],
            static fn(array $row): bool => (string)($row['id'] ?? '') !== $deleteId
        ));

        return $master;
    }, 'merge-duplikat');

    if (!$result['ok']) {
        mentoring_redirect_master_error($basePath, $result);
    }

    header('Location: ' . $basePath . '?msg=duplicate_merged', true, 303);
    exit;
}

$isSuperAdmin = AdminAuth::isSuperAdmin();
$roleGenderLabel = AdminAuth::allowedGenderLabel();
$allowedExportScope = AdminAuth::allowedExportScope();

$allowedBotChannels = $isSuperAdmin
    ? ['ikhwan', 'akhwat']
    : [($allowedExportScope === 'akhwat' ? 'akhwat' : 'ikhwan')];

// Kesempatan mencoba ulang antrean bot secara otomatis setiap admin
// membuka halaman master (hanya untuk channel yang aktif & sesuai role).
$botChannels = [];
$botQueueItems = [];
$botPendingCount = 0;
$botAnyInvalid = false;
$primaryBotChannel = $allowedBotChannels[0];

foreach ($allowedBotChannels as $ch) {
    $cfg = Watobot::channelConfig($ch);
    $chState = BotQueue::state($ch);
    $chItems = BotQueue::items($ch);
    $botChannels[$ch] = [
        'channel' => $ch,
        'label' => $cfg['label'],
        'enabled' => $cfg['enabled'],
        'group_id' => $cfg['group_id'],
        'has_api_key' => $cfg['api_key'] !== '',
        'state' => $chState,
        'pending_count' => count($chItems),
    ];
    if ($cfg['enabled']) {
        $botQueueItems = array_merge($botQueueItems, $chItems);
        $botPendingCount += count($chItems);
        if (!empty($chState['api_invalid'])) {
            $botAnyInvalid = true;
            $primaryBotChannel = $ch;
        }
    }
}

$botState = $botChannels[$primaryBotChannel]['state'];
$showBotModal = $botAnyInvalid;

MasterData::flushRegistrantQueue(false);
MasterData::syncInactivityWarnings();
$master = AdminAuth::filterMasterData(MasterData::loadAll());
$archivedRows = [];
foreach (($master['archived_mentors'] ?? []) as $row) {
    if (is_array($row)) {
        $archivedRows[] = ['jenis' => 'Mentor', 'row' => $row];
    }
}
foreach (($master['archived_mentees'] ?? []) as $row) {
    if (is_array($row)) {
        $archivedRows[] = ['jenis' => 'Mentee', 'row' => $row];
    }
}
usort($archivedRows, static function (array $a, array $b): int {
    return strcmp((string)($b['row']['archived_at'] ?? ''), (string)($a['row']['archived_at'] ?? ''));
});
$todayBirthdays = BirthdayReminder::getTodayBirthdays($master);
$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));

$message = '';
$msgMap = [
    'mentor_added' => ['Mentor berhasil ditambahkan!', 'tab-mentors'],
    'mentor_updated' => ['Data mentor berhasil diperbarui!', 'tab-mentors'],
    'team_added' => ['Tim berhasil ditambahkan!', 'tab-teams'],
    'team_updated' => ['Data tim berhasil diperbarui!', 'tab-teams'],
    'mentee_added' => ['Mentee berhasil ditambahkan!', 'tab-mentees'],
    'mentee_updated' => ['Data mentee berhasil diperbarui!', 'tab-mentees'],
    'foto_updated' => ['Foto profil berhasil diperbarui!', ''],
    'deleted' => ['Data berhasil dihapus.', ''],
    'archived' => ['Data berhasil dipindahkan ke Arsip Purna.', 'tab-archive'],
    'archive_restored' => ['Data berhasil dikembalikan dari Arsip Purna ke daftar aktif.', ''],
    'duplicate_merged' => ['Data duplikat berhasil digabungkan (merge).', ''],
    'report_updated' => ['Laporan berhasil diperbarui!', 'tab-laporan'],
    'report_deleted' => ['Laporan berhasil dihapus.', 'tab-laporan'],
    'report_sent' => ['Laporan berhasil dikirim ulang ke grup WhatsApp!', 'tab-laporan'],
    'report_send_failed' => ['Laporan tersimpan, tetapi pengiriman ke grup WhatsApp masuk antrean ulang.', 'tab-laporan'],
    'registrant_updated' => ['Data pendaftar berhasil diperbarui!', 'tab-pendaftar'],
    'registrant_approved' => ['Pendaftar berhasil diterima dan ditambahkan ke Daftar Mentee!', 'tab-pendaftar'],
    'registrant_deleted' => ['Data pendaftar berhasil dihapus.', 'tab-pendaftar'],
    'bot_api_saved' => ['API bot berhasil diperbarui.', ''],
    'status_reset_to_system' => ['Flag manual dihapus dan status berhasil ditentukan ulang oleh sistem.', ''],
    'warning_dismissed' => ['Notifikasi disembunyikan selama 7 hari.', ''],
];
$msgKey = $_GET['msg'] ?? '';
$activeTab = 'tab-mentors';
if (isset($msgMap[$msgKey])) {
    $message = $msgMap[$msgKey][0];
    if ($msgMap[$msgKey][1] !== '') {
        $activeTab = $msgMap[$msgKey][1];
    }
}

$errorMessage = '';
$errorKey = $_GET['error'] ?? '';
if ($errorKey === 'foto') {
    $errorMessage = 'Foto gagal diproses. Gunakan foto selfie (JPG/PNG/WEBP) maksimal 8 MB.';
} elseif ($errorKey === 'relasi') {
    $errorMessage = trim((string)($_GET['pesan'] ?? '')) ?: 'Data tidak dapat dihapus karena masih terhubung dengan data lain.';
} elseif ($errorKey === 'hapus') {
    $errorMessage = 'Data gagal dihapus.';
} elseif ($errorKey === 'notfound') {
    $errorMessage = 'Data tidak ditemukan atau sudah dihapus.';
} elseif ($errorKey === 'report_notfound') {
    $errorMessage = 'Laporan tidak ditemukan atau sudah dihapus.';
} elseif ($errorKey === 'simpan' || $errorKey === 'storage' || $errorKey === 'muat') {
    $errorMessage = trim((string)($_GET['pesan'] ?? '')) ?: 'Data gagal disimpan. Data lama tidak diubah.';
} elseif ($errorKey === 'konflik') {
    $errorMessage = 'Data master sudah berubah oleh proses lain. Muat ulang halaman lalu ulangi perubahan.';
} elseif ($errorKey === 'kosong') {
    $errorMessage = 'Penyimpanan dibatalkan karena data master terbaca kosong. Data lama tetap aman.';
} elseif ($errorKey === 'validasi') {
    $errorMessage = trim((string)($_GET['pesan'] ?? '')) ?: 'Data tidak lolos validasi skema master.';
} elseif ($errorKey === 'logo_duplikat') {
    $errorMessage = 'Logo ini sudah dipakai tim lain. Gunakan logo yang berbeda.';
} elseif ($errorKey === 'biometric_reset') {
    $errorMessage = 'Gagal mereset biometrik. Coba lagi.';
}

// Tab yang diminta setelah aksi hapus / unggah foto
$requestedTab = (string)($_GET['tab'] ?? '');
if (in_array($requestedTab, ['tab-mentors', 'tab-teams', 'tab-mentees', 'tab-export', 'tab-archive', 'tab-laporan', 'tab-pendaftar'], true)) {
    $activeTab = $requestedTab;
}

// ---- Data tab Kelola Laporan (daftar + rekap) ----
$laporanAll = ReportRepository::summaries();
$examWeeks = ExamWeeks::all();
if ($roleGenderLabel !== null) {
    $teamGenders = ReportRepository::teamGenderMap();
    $laporanAll = array_values(array_filter($laporanAll, static function (array $s) use ($roleGenderLabel, $teamGenders): bool {
        $g = $teamGenders['tim:' . $s['tim_id']] ?? $teamGenders['nama:' . $s['nama_tim']] ?? '';
        return $g === $roleGenderLabel;
    }));
}
$laporanBulan = (string)($_GET['laporan_bulan'] ?? '');
$laporanTim = (string)($_GET['laporan_tim'] ?? '');
if (!preg_match('/^\d{4}-\d{2}$/', $laporanBulan)) {
    $laporanBulan = '';
}

$laporanFiltered = array_values(array_filter($laporanAll, static function (array $s) use ($laporanBulan, $laporanTim): bool {
    $tanggal = $s['tanggal'] !== '' ? $s['tanggal'] : substr($s['created_at'], 0, 10);
    if ($laporanBulan !== '' && substr($tanggal, 0, 7) !== $laporanBulan) {
        return false;
    }
    if ($laporanTim !== '' && 'nama:' . $s['nama_tim'] !== $laporanTim) {
        return false;
    }
    return true;
}));

$laporanRecap = ReportRepository::recap($laporanFiltered);

$opsiBulan = [];
$opsiTim = [];
foreach ($laporanAll as $s) {
    $tanggal = $s['tanggal'] !== '' ? $s['tanggal'] : substr($s['created_at'], 0, 10);
    if (preg_match('/^(\d{4}-\d{2})/', $tanggal, $m)) {
        $opsiBulan[$m[1]] = true;
    }
    $opsiTim['nama:' . $s['nama_tim']] = $s['nama_tim'];
}
krsort($opsiBulan);
asort($opsiTim);

$bulanIndo = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$formatBulan = static function (string $ym) use ($bulanIndo): string {
    [$y, $m] = array_pad(explode('-', $ym, 2), 2, '');
    return ($bulanIndo[(int)$m] ?? $m) . ' ' . $y;
};

/**
 * Render sel avatar (hanya tampilan; ubah foto dilakukan di halaman pengaturan).
 */
$renderAvatar = function (string $entity, string $id, ?string $path, string $name): string {
    $url = ProfilePhoto::urlFor($path);
    $trimmed = trim($name);
    $initial = strtoupper(substr($trimmed !== '' ? $trimmed : '?', 0, 1));
    $inner = $url
        ? '<img src="' . htmlspecialchars($url, ENT_QUOTES) . '" alt="Foto ' . htmlspecialchars($name, ENT_QUOTES) . '" loading="lazy" decoding="async">'
        : '<span class="avatar-initial">' . htmlspecialchars($initial) . '</span>';

    return '<td><span class="avatar-wrap" style="cursor: default;">' . $inner . '</span></td>';
};

/**
 * Render kolom aksi: satu tombol Pengaturan (ubah biodata, foto, hapus, arsip
 * semuanya tersedia di subhalaman pengaturan).
 */
$renderActions = function (string $entity, string $editSlug, string $id, bool $hasBiometric = false) use ($basePath): string {
    $settingsType = $entity === 'team' ? 'tim' : $entity;
    $settingsUrl = $basePath . 'pengaturan?tipe=' . urlencode($settingsType) . '&id=' . urlencode($id);

    if ($entity === 'mentor' || $entity === 'mentee') {
        $bioClass = $hasBiometric ? 'bio-on' : 'bio-off';
        $bioLabel = $hasBiometric ? '● Biometrik' : '○ Biometrik';
        $bioTitle = $hasBiometric ? 'Biometrik terpasang — klik untuk kelola' : 'Biometrik belum terpasang — klik untuk atur';
        $bioBtn = '<a class="row-action bio-shortcut ' . $bioClass . '" href="' . htmlspecialchars($settingsUrl . '&open_biometric=1', ENT_QUOTES) . '" title="' . htmlspecialchars($bioTitle, ENT_QUOTES) . '">' . $bioLabel . '</a>';
        return '<td><div class="row-actions">' . $bioBtn . '<a class="row-action settings" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">&#9881; Pengaturan</a></div></td>';
    }

    return '<td><a class="row-action settings" href="' . htmlspecialchars($settingsUrl, ENT_QUOTES) . '">&#9881; Pengaturan</a></td>';
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Data Master Mentoring MAI</title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= htmlspecialchars(mentoring_base_path(dirname(__DIR__))) ?>public/assets/css/style.css?v=23">
    <style>
        .tabs { display: flex; gap: 8px; margin-bottom: 20px; border-bottom: 1px solid var(--card-border); padding-bottom: 12px; overflow-x: auto; -webkit-overflow-scrolling: touch; flex-wrap: nowrap; scrollbar-width: thin; }
        .tab-btn { background: none; border: none; color: var(--text-muted); font-size: 1rem; font-weight: 600; padding: 8px 16px; border-radius: 8px; cursor: pointer; white-space: nowrap; flex: 0 0 auto; }
        .tab-btn:focus-visible { outline: 2px solid #38bdf8; outline-offset: 2px; }
        .tab-btn.active { background: var(--primary); color: #fff; }
        .tab-content { display: none; }
        .tab-content.active { display: block; }

        /* Pagination Styles */
        .pagination-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 16px;
            padding-top: 12px;
            border-top: 1px solid #334155;
            flex-wrap: wrap;
            gap: 10px;
        }
        .pagination-info {
            font-size: 0.85rem;
            color: var(--text-muted);
        }
        .pagination-controls {
            display: flex;
            gap: 6px;
            align-items: center;
            flex-wrap: nowrap;
            max-width: 100%;
            overflow: hidden;
        }
        .page-nav-btn {
            background: #1e293b;
            border: 1px solid #334155;
            color: #cbd5e1;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            white-space: nowrap;
            flex-shrink: 0;
        }
        .page-nav-btn:hover:not(:disabled) {
            background: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
        }
        .page-nav-btn:disabled {
            opacity: 0.4;
            cursor: not-allowed;
        }
        .page-nav-btn.active {
            background: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
            font-weight: 600;
        }
        .page-nav-ellipsis {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            padding: 6px 6px;
            font-size: 0.85rem;
            font-weight: 600;
            user-select: none;
            flex-shrink: 0;
        }

        /* Search input bar on table cards */
        .table-search-bar {
            margin-bottom: 14px;
            display: flex;
            align-items: center;
        }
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
        .table-search-input:focus {
            border-color: var(--primary);
        }

        /* Aksi baris (ubah / hapus) */
        .row-actions {
            display: inline-flex;
            align-items: stretch;
            flex-wrap: nowrap;
            white-space: nowrap;
            gap: 0;
            border-radius: 6px;
            border: 1px solid #334155;
            background: #1e293b;
            overflow: hidden;
            vertical-align: middle;
        }
        .row-actions .row-action {
            display: inline-flex;
            align-items: center;
            flex-shrink: 0;
            border: 0;
            border-radius: 0;
            padding: 5px 9px;
            line-height: 1.2;
        }
        .row-actions .row-action + .row-action {
            border-left: 1px solid #334155;
        }
        .row-actions .row-action.settings:hover,
        .row-actions .row-action.bio-shortcut.bio-off:hover {
            background: rgba(56, 189, 248, 0.12);
            color: #38bdf8;
        }
        .row-action {
            display: inline-block;
            white-space: nowrap;
            padding: 5px 10px;
            border-radius: 6px;
            border: 1px solid #334155;
            background: #1e293b;
            color: #cbd5e1;
            font-size: 0.78rem;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            font-family: inherit;
            transition: all 0.2s;
        }
        .row-action.edit:hover,
        .row-action.settings:hover { border-color: #38bdf8; color: #38bdf8; }
        .row-action.bio-shortcut.bio-on {
            background: rgba(16, 185, 129, 0.14);
            border-color: #065f46;
            color: #6ee7b7;
        }
        .row-action.bio-shortcut.bio-on:hover { background: rgba(16, 185, 129, 0.24); border-color: #10b981; }
        .row-action.bio-shortcut.bio-off {
            background: rgba(148, 163, 184, 0.08);
            border-color: #334155;
            color: #94a3b8;
        }
        .row-action.bio-shortcut.bio-off:hover { border-color: #38bdf8; color: #38bdf8; }
        .row-action.delete {
            background: rgba(239, 68, 68, 0.12);
            border-color: #7f1d1d;
            color: #fca5a5;
        }
        .row-action.delete:hover { background: rgba(239, 68, 68, 0.25); border-color: #ef4444; }

        /* Kolom aksi cukup selebar tombolnya agar tidak turun baris */
        .attendance-table th:last-child,
        .attendance-table td:last-child {
            width: 1%;
            white-space: nowrap;
        }

        .tab-actions { flex-wrap: wrap; }
        .export-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .export-actions .btn-action { width: auto; padding: 9px 14px; min-height: 40px; font-size: 0.85rem; }

        /* Tab Kelola Laporan */
        .laporan-filter {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
            margin-bottom: 14px;
        }
        .filter-field { display: flex; flex-direction: column; gap: 6px; flex: 1 1 160px; min-width: 150px; }
        .filter-field select { min-height: 38px; }
        .laporan-filter .searchable-select-trigger {
            min-height: 38px;
            padding: 7px 12px;
            font-size: 0.875rem;
            border-radius: 8px;
        }
        .laporan-filter .searchable-select-panel {
            min-width: 210px;
            right: 0;
            left: auto;
        }
        .laporan-filter .btn-action { width: auto; min-height: 38px; padding: 7px 14px; }
        .card-toolbar .ui-btn-group .btn-action { width: auto; min-height: 36px; padding: 6px 12px; font-size: 0.84rem; gap: 6px; }
        .card-toolbar .ui-btn-group .btn-action.ui-btn-icon { padding: 6px 10px; }
        .laporan-filter .btn-cancel {
            min-height: 38px;
            padding: 7px 12px;
            font-size: 0.875rem;
            border-radius: 8px;
            display: inline-flex;
            align-items: center;
        }
        .laporan-view-switch {
            display: inline-flex;
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 10px;
            padding: 3px;
            gap: 4px;
        }
        .laporan-view-btn {
            border: none;
            background: transparent;
            color: #94a3b8;
            font-size: 0.82rem;
            font-weight: 600;
            font-family: inherit;
            padding: 6px 12px;
            border-radius: 7px;
            cursor: pointer;
            transition: background 0.15s, color 0.15s;
            white-space: nowrap;
        }
        .laporan-view-btn.active {
            background: var(--primary);
            color: #fff;
        }
        .laporan-team-tabs {
            display: flex;
            flex-wrap: nowrap;
            gap: 8px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            scroll-behavior: smooth;
            padding: 2px 2px 10px;
            margin-bottom: 12px;
            cursor: grab;
        }
        .laporan-team-tabs.is-dragging {
            cursor: grabbing;
            user-select: none;
            scroll-behavior: auto;
        }
        .laporan-team-tab {
            flex: 0 0 auto;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 999px;
            border: 1px solid #334155;
            background: #0b1120;
            color: #cbd5e1;
            font-size: 0.84rem;
            font-weight: 600;
            font-family: inherit;
            cursor: pointer;
            transition: border-color 0.15s, background 0.15s, color 0.15s;
        }
        .laporan-team-tab:hover {
            border-color: #38bdf8;
            color: #e0f2fe;
        }
        .laporan-team-tab.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #fff;
        }
        .laporan-team-tab-count {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 20px;
            height: 20px;
            padding: 0 6px;
            border-radius: 999px;
            background: rgba(148, 163, 184, 0.2);
            color: inherit;
            font-size: 0.72rem;
            font-weight: 700;
        }
        .laporan-team-tab.active .laporan-team-tab-count {
            background: rgba(255, 255, 255, 0.22);
        }
        .laporan-team-panel {
            display: none;
        }
        .laporan-team-panel.active {
            display: block;
        }
        .laporan-kehadiran-badges {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            flex-wrap: nowrap;
            white-space: nowrap;
        }
        #laporanListCard .card-toolbar {
            flex-wrap: wrap;
            gap: 10px 12px;
            max-width: 100%;
        }
        #laporanListCard .card-toolbar > * {
            min-width: 0;
            max-width: 100%;
        }
        #laporanListCard .table-search-bar {
            flex: 1 1 220px;
            min-width: 180px;
            margin-bottom: 0;
        }
        #laporanListCard .table-search-input {
            width: 100%;
        }
        #laporanListCard .laporan-filter {
            margin-bottom: 0;
            flex: 1 1 320px;
        }

        .recap-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 18px; }
        .bot-stat-box { display: flex; flex-direction: column; justify-content: space-between; gap: 8px; }
        .bot-stat-header { display: flex; align-items: center; justify-content: space-between; gap: 6px; }
        .bot-stat-switches { display: flex; flex-direction: column; gap: 6px; }
        .bot-switch { display: flex; align-items: center; justify-content: space-between; gap: 6px; padding: 3px 8px; border-radius: 999px; background: rgba(15, 23, 42, 0.55); border: 1px solid var(--card-border); font-size: 0.76rem; font-weight: 600; color: #cbd5e1; cursor: pointer; user-select: none; }
        .bot-switch input { position: absolute; opacity: 0; width: 0; height: 0; }
        .bot-switch-track { position: relative; width: 28px; height: 15px; border-radius: 999px; background: #475569; transition: background 0.18s ease; flex-shrink: 0; }
        .bot-switch-track::after { content: ''; position: absolute; top: 2px; left: 2px; width: 11px; height: 11px; border-radius: 50%; background: #f8fafc; transition: transform 0.18s ease; }
        .bot-switch input:checked + .bot-switch-track { background: #10b981; }
        .bot-switch input:checked + .bot-switch-track::after { transform: translateX(13px); }
        .bot-switch input:focus-visible + .bot-switch-track { outline: 3px solid #38bdf8; outline-offset: 2px; }
        .bot-switch input:disabled + .bot-switch-track { opacity: 0.6; }
        .bot-gear-btn { display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 6px; background: rgba(15, 23, 42, 0.65); border: 1px solid var(--card-border); color: #cbd5e1; font-size: 0.85rem; cursor: pointer; transition: border-color 0.15s, color 0.15s; flex-shrink: 0; }
        .bot-gear-btn:hover { border-color: #38bdf8; color: #38bdf8; }
        .stat-box { background: #0b1120; border: 1px solid #334155; border-radius: 12px; padding: 14px; }
        .stat-box .stat-label { font-size: 0.75rem; font-weight: 600; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em; }
        .stat-box .stat-value { margin-top: 4px; font-size: 1.45rem; font-weight: 700; color: #f1f5f9; line-height: 1.2; }
        .stat-box .stat-value small { font-size: 0.78rem; font-weight: 600; color: #64748b; }
        .recap-cta { display: flex; justify-content: flex-end; }
        .recap-cta .btn-action { width: auto; min-height: 44px; padding: 10px 18px; font-size: 0.9rem; }
        .row-action.manage { background: rgba(2, 132, 199, 0.14); border-color: #075985; color: #7dd3fc; }
        .row-action.manage:hover { background: rgba(2, 132, 199, 0.28); border-color: #38bdf8; color: #e0f2fe; }

        /* Status & modal bot WhatsApp */
        .bot-status-bar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 16px;
            font-size: 0.88rem;
            background: rgba(2, 132, 199, 0.12);
            border: 1px solid rgba(56, 189, 248, 0.35);
            color: #7dd3fc;
        }
        .bot-status-bar.invalid {
            background: rgba(239, 68, 68, 0.12);
            border-color: rgba(239, 68, 68, 0.45);
            color: #fca5a5;
        }
        .bot-status-bar .bot-status-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .flash-message { transition: opacity 0.35s ease, transform 0.35s ease; }
        .flash-message.hide { opacity: 0; transform: translateY(-4px); pointer-events: none; }
        .modal.bot-modal {
            max-width: 560px;
            max-height: calc(100vh - 32px);
            overflow-y: auto;
        }
        .bot-modal .modal-title,
        .bot-modal .modal-message { text-align: left; }
        .bot-modal .modal-message { margin-bottom: 14px; }
        .bot-modal .modal-icon { margin: 0 0 14px; }
        .bot-queue-list {
            list-style: none;
            margin: 0 0 16px;
            padding: 0;
            display: flex;
            flex-direction: column;
            gap: 8px;
            max-height: 150px;
            overflow-y: auto;
        }
        .bot-queue-list li {
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 8px 10px;
            font-size: 0.8rem;
            color: #cbd5e1;
            line-height: 1.45;
        }
        .bot-queue-list .queue-error { color: #f87171; display: block; margin-top: 2px; }
        .bot-queue-item-row { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
        .bot-queue-item-info { flex: 1; min-width: 0; }
        .bot-queue-del-btn {
            flex-shrink: 0;
            background: rgba(239, 68, 68, 0.14);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.35);
            border-radius: 6px;
            padding: 3px 8px;
            font-size: 0.72rem;
            font-weight: 600;
            cursor: pointer;
        }
        .bot-queue-del-btn:hover { background: rgba(239, 68, 68, 0.28); color: #fecaca; }
        .bot-queue-del-btn:disabled { opacity: 0.5; cursor: not-allowed; }
        .bot-modal .modal-btn.danger { background: #dc2626; color: #fff; border: 1px solid #ef4444; }
        .bot-modal .modal-btn.danger:hover { background: #b91c1c; }
        .bot-modal .form-group { margin-bottom: 12px; text-align: left; }
        .bot-modal .form-group label { display: block; font-size: 0.8rem; font-weight: 600; color: #cbd5e1; margin-bottom: 5px; }
        .bot-modal .form-control {
            width: 100%;
            background: #0b1120;
            border: 1px solid #334155;
            border-radius: 8px;
            padding: 9px 11px;
            color: #f8fafc;
            font-family: inherit;
            font-size: 0.86rem;
            outline: none;
        }
        .bot-modal .form-control:focus { border-color: #38bdf8; }
        .bot-modal .modal-actions { justify-content: flex-end; flex-wrap: wrap; }
        .bot-modal .modal-btn { min-width: 0; padding: 9px 16px; }
        .bot-hint { font-size: 0.76rem; color: #94a3b8; margin-top: 4px; line-height: 1.45; }
        .bot-form-message { font-size: 0.82rem; margin-bottom: 10px; display: none; line-height: 1.45; }
        .bot-form-message.info { display: block; color: #7dd3fc; }
        .bot-form-message.error { display: block; color: #f87171; }
        .bot-form-message.success { display: block; color: #34d399; }

        /* Mobile Hamburger Menu & Drawer */
        .page-header.master-header { display: none; }
        .master-nav-row {
            position: relative;
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-bottom: 14px;
            border-bottom: 1px solid var(--card-border);
            padding-bottom: 10px;
            overflow-x: clip;
        }
        .master-nav-row .tabs {
            flex: 1 1 auto;
            min-width: 0;
            margin-bottom: 0;
            border-bottom: none;
            padding-bottom: 0;
        }
        .mobile-menu-btn {
            flex: 0 0 auto;
            width: 40px;
            height: 40px;
            background: #1e293b;
            border: 1px solid var(--card-border);
            border-radius: 8px;
            color: #f8fafc;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: background 0.15s, border-color 0.15s;
        }
        .mobile-menu-btn:hover,
        .mobile-menu-btn:focus-visible {
            background: #273449;
            border-color: var(--primary);
            outline: none;
        }
        .mobile-drawer-overlay {
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(4px);
            z-index: 9999;
            opacity: 0;
            visibility: hidden;
            transition: opacity 0.2s ease, visibility 0.2s ease;
        }
        .mobile-drawer-overlay.active {
            opacity: 1;
            visibility: visible;
        }
        .mobile-drawer {
            width: min(300px, 85vw);
            height: 100%;
            background: var(--card-bg);
            border-right: 1px solid var(--card-border);
            padding: 20px 16px;
            display: flex;
            flex-direction: column;
            gap: 16px;
            transform: translateX(-100%);
            transition: transform 0.2s ease;
            overflow-y: auto;
        }
        .mobile-drawer-overlay.active .mobile-drawer {
            transform: translateX(0);
        }
        .mobile-drawer-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--card-border);
        }
        .mobile-drawer-title {
            font-size: 1.05rem;
            font-weight: 700;
            color: #f1f5f9;
            line-height: 1.3;
        }
        .mobile-drawer-subtitle {
            font-size: 0.8rem;
            color: var(--text-muted);
            margin-top: 4px;
            line-height: 1.4;
        }
        .mobile-drawer-close {
            flex: 0 0 auto;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: #0b1120;
            border: 1px solid #334155;
            color: #cbd5e1;
            font-size: 1.25rem;
            line-height: 1;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .mobile-drawer-links {
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .mobile-drawer-links a {
            padding: 12px 14px;
            border-radius: 10px;
            background: #0b1120;
            border: 1px solid #334155;
            color: #38bdf8;
            text-decoration: none;
            font-size: 0.92rem;
            font-weight: 600;
            transition: background 0.15s, border-color 0.15s;
        }
        .mobile-drawer-links a:hover {
            background: #172033;
            border-color: var(--primary);
        }
        .mobile-pendaftar-indicator {
            position: absolute;
            right: 0;
            top: 20px;
            transform: translateY(-50%);
            height: 36px;
            min-width: 15px;
            padding: 0 3px 0 5px;
            border-radius: 100% 0 0 100% / 50% 0 0 50%;
            background: rgba(30, 41, 59, 0.94);
            backdrop-filter: blur(4px);
            border: 1px solid rgba(56, 189, 248, 0.45);
            border-right: none;
            box-shadow: -4px 0 12px rgba(0, 0, 0, 0.35);
            color: #7dd3fc;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.65rem;
            font-weight: 700;
            line-height: 1;
            cursor: pointer;
            white-space: nowrap;
            z-index: 20;
            transition: opacity 0.2s ease, transform 0.2s ease;
        }
        .mobile-pendaftar-indicator.is-hidden {
            opacity: 0;
            pointer-events: none;
            transform: translate(100%, -50%);
        }

        @media (max-width: 640px) {
            html, body {
                overflow-x: clip;
            }
            #tab-pendaftar,
            #tab-pendaftar .tab-split-desktop,
            #tab-pendaftar .card,
            #tab-pendaftar .card-toolbar,
            #tab-pendaftar .table-scroll {
                max-width: 100%;
                min-width: 0;
            }
            #tab-pendaftar .card-toolbar {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
            }
            #tab-pendaftar .card-toolbar > * {
                max-width: 100%;
                min-width: 0;
            }
            #tab-pendaftar .tab-actions {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
                margin-bottom: 10px;
            }
            #tab-pendaftar .tab-actions .btn-action {
                min-height: 36px;
                padding: 7px 10px;
                font-size: 0.82rem;
                border-radius: 8px;
                width: 100%;
            }
        }

        @media (min-width: 1024px) {
            .container { max-width: 1280px !important; }
            .mobile-menu-btn,
            .mobile-drawer-overlay,
            .mobile-pendaftar-indicator { display: none !important; }
            .master-nav-row {
                display: block;
                border-bottom: none;
                padding-bottom: 0;
                margin-bottom: 0;
            }
            .master-nav-row .tabs {
                margin-bottom: 14px;
                padding-bottom: 10px;
                border-bottom: 1px solid var(--card-border);
                flex-wrap: wrap;
                overflow-x: visible;
            }
            .page-header.master-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 16px;
                text-align: left;
                margin-bottom: 16px;
            }
            .master-header-links {
                display: flex;
                gap: 16px;
                flex-wrap: wrap;
                align-items: center;
            }
            .tabs { margin-bottom: 14px; padding-bottom: 10px; flex-wrap: wrap; overflow-x: visible; }
            .card-toolbar {
                display: flex;
                align-items: center;
                justify-content: flex-start;
                gap: 16px;
                flex-wrap: nowrap;
                margin-bottom: 14px;
            }
            .card-toolbar .card-title { margin-bottom: 0; flex: 0 0 auto; white-space: nowrap; }
            .card-toolbar .table-search-bar { margin-bottom: 0; flex: 1 1 auto; max-width: none; }
            .card-toolbar .table-search-input { max-width: none; width: 100%; }
            .card-toolbar .tab-actions { margin-bottom: 0; flex: 0 0 auto; }
            .card-toolbar .laporan-filter { margin-bottom: 0; flex: 0 0 auto; flex-wrap: nowrap; }
            .card-toolbar .laporan-filter .filter-field { flex: 0 0 175px; width: 175px; }
            .tab-split-desktop {
                display: grid;
                grid-template-columns: 330px minmax(0, 1fr);
                gap: 18px;
                align-items: start;
            }
            .tab-split-desktop .recap-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        .warning-summary-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }
        .warning-summary-minimize-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 10px;
            border-radius: 8px;
            border: 1px solid rgba(245, 158, 11, 0.35);
            background: rgba(15, 23, 42, 0.65);
            color: #fbbf24;
            font-size: 0.78rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 0.15s ease, border-color 0.15s ease;
        }
        .warning-summary-minimize-btn:hover,
        .warning-summary-minimize-btn:focus-visible {
            background: rgba(245, 158, 11, 0.16);
            border-color: rgba(245, 158, 11, 0.65);
            outline: none;
        }
        .warning-summary-balloon {
            position: fixed;
            right: 20px;
            bottom: 20px;
            z-index: 9500;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            min-width: 56px;
            height: 56px;
            padding: 0 14px;
            border-radius: 999px;
            border: 1.5px solid rgba(245, 158, 11, 0.65);
            background: rgba(15, 23, 42, 0.92);
            color: #fbbf24;
            box-shadow: 0 10px 28px rgba(0, 0, 0, 0.45), 0 0 0 4px rgba(245, 158, 11, 0.14);
            backdrop-filter: blur(8px);
            cursor: grab;
            user-select: none;
            touch-action: none;
            transition: box-shadow 0.15s ease, transform 0.15s ease;
        }
        .warning-summary-balloon[hidden] {
            display: none !important;
        }
        .warning-summary-balloon.is-dragging {
            cursor: grabbing;
            transform: scale(1.05);
            transition: none;
        }
        .warning-summary-balloon-count {
            font-size: 0.85rem;
            font-weight: 800;
            line-height: 1;
        }

        /* ===== Light Mode Overrides (Data Master) ===== */
        [data-theme="light"] .row-action,
        [data-theme="light"] .row-actions .row-action {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.18);
            color: #1b2420;
        }
        [data-theme="light"] .row-action:hover,
        [data-theme="light"] .row-action.edit:hover,
        [data-theme="light"] .row-action.settings:hover,
        [data-theme="light"] .row-actions .row-action.settings:hover,
        [data-theme="light"] .row-action.bio-shortcut.bio-off:hover,
        [data-theme="light"] .row-actions .row-action.bio-shortcut.bio-off:hover {
            border-color: #1e824c;
            color: #1e824c;
            background: #eef7f1;
        }
        [data-theme="light"] .row-action.bio-shortcut.bio-on,
        [data-theme="light"] .row-actions .row-action.bio-shortcut.bio-on {
            background: #dcfce7;
            border-color: rgba(22, 163, 74, 0.45);
            color: #166534;
        }
        [data-theme="light"] .row-action.bio-shortcut.bio-on:hover,
        [data-theme="light"] .row-actions .row-action.bio-shortcut.bio-on:hover {
            background: #bbf7d0;
            border-color: #16a34a;
            color: #14532d;
        }
        [data-theme="light"] .row-action.manage {
            background: rgba(2, 132, 199, 0.1);
            border-color: rgba(2, 132, 199, 0.32);
            color: #0369a1;
        }
        [data-theme="light"] .row-action.manage:hover {
            background: rgba(2, 132, 199, 0.18);
            border-color: #0284c7;
            color: #0c4a6e;
        }
        [data-theme="light"] .row-action.delete {
            background: rgba(220, 38, 38, 0.08);
            border-color: rgba(220, 38, 38, 0.3);
            color: #b91c1c;
        }
        [data-theme="light"] .row-action.delete:hover {
            background: rgba(220, 38, 38, 0.15);
            border-color: #dc2626;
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
        [data-theme="light"] .pagination-btn:hover,
        [data-theme="light"] .pagination-controls button:hover {
            border-color: #1e824c;
            color: #1e824c;
            background: #eef7f1;
        }
        [data-theme="light"] .pagination-btn.active,
        [data-theme="light"] .pagination-controls button.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
        }
        [data-theme="light"] .pagination-btn:disabled,
        [data-theme="light"] .pagination-controls button:disabled {
            opacity: 0.45;
        }

        [data-theme="light"] .mobile-menu-btn {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.2);
            color: #1b2420;
        }
        [data-theme="light"] .mobile-menu-btn:hover,
        [data-theme="light"] .mobile-menu-btn:focus-visible {
            background: #eef7f1;
            border-color: var(--primary);
        }
        [data-theme="light"] .mobile-drawer-overlay {
            background: rgba(15, 23, 42, 0.35);
        }
        [data-theme="light"] .mobile-drawer {
            background: #ffffff;
            border-right-color: rgba(34, 40, 37, 0.14);
        }
        [data-theme="light"] .mobile-drawer-title {
            color: #14201a;
        }
        [data-theme="light"] .mobile-drawer-close {
            background: #f1f5f2;
            border-color: rgba(34, 40, 37, 0.18);
            color: #334155;
        }
        [data-theme="light"] .mobile-drawer-links a {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.16);
            color: #1e824c;
        }
        [data-theme="light"] .mobile-drawer-links a:hover {
            background: #eef7f1;
            border-color: #1e824c;
        }

        [data-theme="light"] .warning-summary-minimize-btn {
            background: #fffbeb;
            border-color: rgba(217, 119, 6, 0.4);
            color: #b45309;
        }
        [data-theme="light"] .warning-summary-minimize-btn:hover,
        [data-theme="light"] .warning-summary-minimize-btn:focus-visible {
            background: #fef3c7;
            border-color: rgba(217, 119, 6, 0.65);
        }
        [data-theme="light"] .warning-summary-balloon {
            background: rgba(255, 251, 235, 0.96);
            border-color: rgba(217, 119, 6, 0.55);
            color: #b45309;
            box-shadow: 0 8px 24px rgba(20, 32, 26, 0.16), 0 0 0 4px rgba(245, 158, 11, 0.14);
        }
        [data-theme="light"] .warning-summary-balloon-count {
            color: #92400e;
        }

        [data-theme="light"] .mobile-pendaftar-indicator {
            background: rgba(255, 255, 255, 0.96);
            border-color: rgba(30, 130, 76, 0.45);
            color: #1e824c;
            box-shadow: -4px 0 12px rgba(20, 32, 26, 0.12);
        }

        [data-theme="light"] .stat-box {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.14);
        }
        [data-theme="light"] .stat-box .stat-label {
            color: #52615a;
        }
        [data-theme="light"] .stat-box .stat-value {
            color: #14201a;
        }
        [data-theme="light"] .stat-box .stat-value small {
            color: #64748b;
        }
        [data-theme="light"] .bot-switch {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.16);
            color: #1b2420;
        }
        [data-theme="light"] .bot-switch-track {
            background: #cbd5e1;
        }
        [data-theme="light"] .bot-gear-btn {
            background: #ffffff;
            border-color: rgba(34, 40, 37, 0.18);
            color: #334155;
        }
        [data-theme="light"] .bot-gear-btn:hover {
            border-color: #1e824c;
            color: #1e824c;
        }

        [data-theme="light"] .laporan-view-switch {
            background: #f1f5f2;
            border-color: rgba(34, 40, 37, 0.16);
        }
        [data-theme="light"] .laporan-view-btn {
            color: #52615a;
        }
        [data-theme="light"] .laporan-view-btn.active {
            background: var(--primary);
            color: #ffffff;
        }

        [data-theme="light"] .laporan-team-tab {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.18);
            color: #1b2420;
        }
        [data-theme="light"] .laporan-team-tab:hover {
            border-color: #1e824c;
            color: #1e824c;
            background: #eef7f1;
        }
        [data-theme="light"] .laporan-team-tab.active {
            background: var(--primary);
            border-color: var(--primary);
            color: #ffffff;
        }
        [data-theme="light"] .laporan-team-tab-count {
            background: rgba(34, 40, 37, 0.08);
        }
        [data-theme="light"] .laporan-team-tab.active .laporan-team-tab-count {
            background: rgba(255, 255, 255, 0.25);
        }

        [data-theme="light"] .bio-badge,
        [data-theme="light"] .bio-chip,
        [data-theme="light"] .biometric-badge {
            background: rgba(22, 163, 74, 0.12);
            border-color: rgba(22, 163, 74, 0.35);
            color: #15803d;
        }
        .warning-summary-title { color: #fbbf24; margin-bottom: 0; }
        .warning-summary-item { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding: 8px 12px; border-radius: 8px; background: rgba(15, 23, 42, 0.55); border: 1px solid rgba(148, 163, 184, 0.18); }
        .warning-summary-type { font-size: 0.75rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(56, 189, 248, 0.14); color: #7dd3fc; }
        .ws-act-wa { text-decoration: none; background: rgba(16, 185, 129, 0.16); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.35); }
        .ws-act-report { text-decoration: none; background: rgba(99, 102, 241, 0.18); color: #a5b4fc; border: 1px solid rgba(99, 102, 241, 0.4); }
        .ws-act-reset { cursor: pointer; background: rgba(56, 189, 248, 0.16); color: #38bdf8; border: 1px solid rgba(56, 189, 248, 0.35); }
        .ws-act-dismiss { cursor: pointer; background: rgba(148, 163, 184, 0.14); color: #cbd5e1; border: 1px solid rgba(148, 163, 184, 0.32); }
        .ws-act-default { text-decoration: none; background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.35); }
        [data-theme="light"] #warning-summary-card,
        [data-theme="light"] .warning-summary-card,
        [data-theme="light"] .duplicate-warning-card,
        [data-theme="light"] .warning-card {
            background: #fffbeb !important;
            border-color: rgba(217, 119, 6, 0.4) !important;
            color: #78350f;
        }
        [data-theme="light"] .warning-summary-title { color: #92400e; }
        [data-theme="light"] .warning-summary-item { background: #ffffff; border-color: rgba(217, 119, 6, 0.28); color: #1e293b; }
        [data-theme="light"] .warning-summary-type { background: #e0f2fe; color: #0369a1; }
        [data-theme="light"] .ws-act-wa { background: #ecfdf5; color: #047857; border-color: rgba(5, 150, 105, 0.35); }
        [data-theme="light"] .ws-act-report { background: #eef2ff; color: #4338ca; border-color: rgba(79, 70, 229, 0.35); }
        [data-theme="light"] .ws-act-reset { background: #e0f2fe; color: #0369a1; border-color: rgba(2, 132, 199, 0.35); }
        [data-theme="light"] .ws-act-dismiss { background: #f1f5f9; color: #475569; border-color: rgba(100, 116, 139, 0.35); }
        [data-theme="light"] .ws-act-default { background: #fef3c7; color: #92400e; border-color: rgba(217, 119, 6, 0.4); }
        [data-theme="light"] #bot-modal .form-control,
        [data-theme="light"] #bot-channel,
        [data-theme="light"] #bot-modal input,
        [data-theme="light"] #bot-modal select,
        [data-theme="light"] #bot-modal textarea {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.2);
            color: #1b2420;
        }
        [data-theme="light"] #bot-modal label {
            color: #2c3a33;
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container" style="max-width: 960px;">
    <header class="page-header master-header">
        <div class="master-header-title">
            <h1 class="page-title">Kelola Data Master Mentoring</h1>
            <p class="page-subtitle">Manajemen Biodata Mentor, Tim Mentoring, dan Mentee</p>
        </div>
        <div class="master-header-links" style="margin-top: 10px; display: flex; gap: 16px; flex-wrap: wrap; align-items: center;">
            <?php if ($roleGenderLabel !== null): ?>
                <span style="padding: 4px 10px; border-radius: 999px; background: rgba(56, 189, 248, 0.14); border: 1px solid rgba(56, 189, 248, 0.35); color: #7dd3fc; font-size: 0.78rem; font-weight: 700;">Akses <?= htmlspecialchars($roleGenderLabel) ?></span>
            <?php endif; ?>
            <?php if ($isSuperAdmin): ?>
                <a href="<?= htmlspecialchars($basePath) ?>backup" style="color: #38bdf8; text-decoration: none; font-size: 0.9rem;">Backup Sistem</a>
                <a href="<?= htmlspecialchars($basePath) ?>restore" style="color: #38bdf8; text-decoration: none; font-size: 0.9rem;">Pulihkan / Rollback</a>
            <?php endif; ?>
            <form method="post" action="/logout" style="display:inline;margin:0;"><?php if (function_exists('ukmi_csrf_field')) { echo ukmi_csrf_field(); } ?><button type="submit" style="background:none;border:0;padding:0;color:#fca5a5;font-size:0.9rem;cursor:pointer;font-family:inherit;">Keluar</button></form>
        </div>
    </header>

    <?php if ($message): ?>
        <div class="flash-message" data-flash style="background: rgba(16, 185, 129, 0.2); border: 1px solid #10b981; color: #34d399; padding: 12px; border-radius: 8px; margin-bottom: 16px;">
            <?= htmlspecialchars($message) ?>
        </div>
        <?php
        $draftClearMap = [
            'mentor_added' => 'mai_master_draft_mentor_v1',
            'team_added' => 'mai_master_draft_tim_v1',
            'mentee_added' => 'mai_master_draft_mentee_v1',
        ];
        if (isset($draftClearMap[$msgKey])):
        ?>
        <script>
        try { localStorage.removeItem(<?= json_encode($draftClearMap[$msgKey]) ?>); } catch (e) {}
        </script>
        <?php endif; ?>
    <?php endif; ?>

    <?php if ($errorMessage): ?>
        <div class="flash-message" data-flash style="background: rgba(239, 68, 68, 0.15); border: 1px solid #ef4444; color: #fca5a5; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.9rem;">
            <?= htmlspecialchars($errorMessage) ?>
        </div>
    <?php endif; ?>

    <?php if ($botPendingCount > 0 || $botAnyInvalid): ?>
        <div class="bot-status-bar <?= $botAnyInvalid ? 'invalid' : '' ?>">
            <span>
                <?php if ($botAnyInvalid): ?>
                    <b>API bot <?= htmlspecialchars($botChannels[$primaryBotChannel]['label']) ?> kedaluwarsa.</b>
                <?php else: ?>
                    <b>Pengiriman bot tertunda.</b>
                <?php endif; ?>
                <?= (int)$botPendingCount ?> pesan menunggu antrean.
            </span>
            <span class="bot-status-actions">
                <button type="button" class="row-action manage" onclick="openBotModal(<?= htmlspecialchars(json_encode($primaryBotChannel), ENT_QUOTES) ?>)">Kelola Bot</button>
            </span>
        </div>
    <?php endif; ?>

    <?= BirthdayReminder::renderBanner($todayBirthdays, $appBase . 'ultah?from=master') ?>

    <?php
    $registrants = array_reverse(array_values(array_filter($master['registrants'] ?? [], 'is_array')));
    $statusPriority = [
        'Menunggu' => 1,
        'Direncanakan' => 2,
        'Ditolak' => 3,
        'Disetujui' => 4,
    ];
    usort($registrants, static function (array $a, array $b) use ($statusPriority): int {
        $stA = (string)($a['status_pendaftaran'] ?? 'Menunggu');
        $stB = (string)($b['status_pendaftaran'] ?? 'Menunggu');
        $prioA = $statusPriority[$stA] ?? 99;
        $prioB = $statusPriority[$stB] ?? 99;
        if ($prioA !== $prioB) {
            return $prioA <=> $prioB;
        }
        return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
    });
    $regStats = ['total' => 0, 'Menunggu' => 0, 'Disetujui' => 0, 'Direncanakan' => 0, 'Ditolak' => 0, 'ikhwan' => 0, 'akhwat' => 0];
    foreach ($registrants as $reg) {
        $st = (string)($reg['status_pendaftaran'] ?? 'Menunggu');
        if (isset($regStats[$st])) {
            $regStats[$st]++;
        }
        if ($st !== 'Disetujui') {
            $regStats['total']++;
            if (($reg['gender'] ?? '') === 'Laki-laki') {
                $regStats['ikhwan']++;
            } elseif (($reg['gender'] ?? '') === 'Perempuan') {
                $regStats['akhwat']++;
            }
        }
    }
    $pendingRegistrantsCount = $regStats['total'];
    $publicDaftarUrl = mentoring_request_origin() . $appBase . 'daftar';

    // Ringkasan status Peringatan & Tidak Aktif (Mentor, Tim, Mentee)
    $lastReportByTeamId = [];
    foreach ($laporanAll as $rep) {
        $tid = trim((string)($rep['tim_id'] ?? ''));
        $tgl = (string)($rep['tanggal'] ?? '');
        if ($tid !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
            if (!isset($lastReportByTeamId[$tid]) || strcmp($tgl, $lastReportByTeamId[$tid]) > 0) {
                $lastReportByTeamId[$tid] = $tgl;
            }
        }
    }
    $todayDt = new \DateTimeImmutable('today');
    $warningSummaryItems = [];

    $mentorById = [];
    foreach ($master['mentors'] as $mRow) {
        if (is_array($mRow) && isset($mRow['id'])) {
            $mentorById[(string)$mRow['id']] = $mRow;
        }
    }
    $normalizeWaDigits = static function (string $rawPhone): ?string {
        $digits = preg_replace('/\D+/', '', $rawPhone);
        if ($digits === '' || $digits === null) {
            return null;
        }
        if (str_starts_with($digits, '0')) {
            $digits = '62' . substr($digits, 1);
        }
        return $digits;
    };
    $buildWaUrl = static function (string $rawPhone, string $text) use ($normalizeWaDigits): ?string {
        $digits = $normalizeWaDigits($rawPhone);
        if ($digits === null) {
            return null;
        }
        return 'https://wa.me/' . $digits . '?text=' . rawurlencode($text);
    };

    $dismissals = JsonFile::read(Config::getSecureDir() . '/warning_dismissals.json', []);
    if (!is_array($dismissals)) {
        $dismissals = [];
    }
    $nowTs = time();
    $isDismissed = static function (string $jenis, string $id) use ($dismissals, $nowTs): bool {
        $key = $jenis . ':' . $id;
        return isset($dismissals[$key]) && is_numeric($dismissals[$key]) && (int)$dismissals[$key] > $nowTs;
    };

    foreach ($master['mentors'] as $m) {
        $st = (string)($m['status'] ?? 'Aktif');
        if (!in_array($st, ['Peringatan', 'Tidak Aktif', 'Non-aktif'], true)) continue;
        $mId = (string)($m['id'] ?? '');
        if ($isDismissed('mentor', $mId)) continue;
        $rawReason = trim((string)($m['status_reason'] ?? ''));
        $isManualMentor = !empty($m['status_manual']) || ($rawReason !== '' && stripos($rawReason, 'manual') !== false);
        $reason = $rawReason;
        if ($reason === '') {
            if ($isManualMentor) {
                $reason = "Diubah manual menjadi {$st}";
            } else {
                $managedCount = 0;
                $latestTeamDate = null;
                foreach ($master['teams'] as $t) {
                    if ((string)($t['mentor_id'] ?? '') === $mId) {
                        $managedCount++;
                        $tDate = $lastReportByTeamId[(string)($t['id'] ?? '')] ?? null;
                        if ($tDate !== null && ($latestTeamDate === null || strcmp($tDate, $latestTeamDate) > 0)) {
                            $latestTeamDate = $tDate;
                        }
                    }
                }
                if ($latestTeamDate !== null) {
                    $days = (int)$todayDt->diff(new \DateTimeImmutable($latestTeamDate))->days;
                    $reason = "Tim binaan belum melapor selama {$days} hari (terakhir: {$latestTeamDate})";
                } elseif ($managedCount > 0) {
                    $reason = 'Tim binaan belum pernah mengirim laporan / tidak ada tim aktif';
                } else {
                    $reason = "Status ditetapkan sistem: {$st}";
                }
            }
        }
        $mName = (string)($m['nama_lengkap'] ?? '');
        $mActions = [];
        $mWa = $buildWaUrl(
            (string)($m['nomor_whatsapp'] ?? ''),
            "Assalamu'alaikum {$mName}, kami dari tim mentoring ingin menindaklanjuti status Anda ({$st}: {$reason})."
        );
        if ($mWa !== null) {
            $mActions[] = ['label' => 'Hubungi Mentor', 'url' => $mWa, 'phone' => $normalizeWaDigits((string)($m['nomor_whatsapp'] ?? '')) ?? '', 'kind' => 'wa'];
        }
        if (in_array($st, ['Tidak Aktif', 'Non-aktif'], true) || $mActions === []) {
            $mActions[] = ['label' => 'Pengaturan', 'url' => $basePath . 'pengaturan?tipe=mentor&id=' . urlencode($mId), 'kind' => 'settings'];
        }
        if ($isManualMentor) {
            $mActions[] = [
                'label' => 'Kembalikan ke Sistem',
                'kind' => 'reset_system',
                'jenis' => 'mentor',
                'id' => $mId,
                'name' => $mName,
            ];
        }
        $mActions[] = [
            'label' => 'Dismiss',
            'kind' => 'dismiss',
            'jenis' => 'mentor',
            'id' => $mId,
            'name' => $mName,
        ];
        $warningSummaryItems[] = [
            'type' => 'Mentor',
            'name' => $mName,
            'status' => $st,
            'reason' => $reason,
            'actions' => $mActions,
        ];
    }

    foreach ($master['teams'] as $t) {
        $st = (string)($t['status'] ?? 'Aktif');
        if (!in_array($st, ['Peringatan', 'Tidak Aktif', 'Non-aktif'], true)) continue;
        $tId = (string)($t['id'] ?? '');
        if ($isDismissed('tim', $tId)) continue;
        $rawReason = trim((string)($t['status_reason'] ?? ''));
        $isManualTeam = !empty($t['status_manual']) || ($rawReason !== '' && stripos($rawReason, 'manual') !== false);
        $reason = $rawReason;
        if ($reason === '') {
            if ($isManualTeam) {
                $reason = "Diubah manual menjadi {$st}";
            } else {
                $tDate = $lastReportByTeamId[$tId] ?? null;
                if ($tDate !== null) {
                    $days = (int)$todayDt->diff(new \DateTimeImmutable($tDate))->days;
                    $reason = "Belum ada laporan selama {$days} hari (terakhir: {$tDate})";
                } else {
                    $reason = 'Belum pernah mengirim laporan';
                }
            }
        }
        $tName = (string)($t['nama_tim'] ?? '');
        $tMentor = $mentorById[(string)($t['mentor_id'] ?? '')] ?? null;
        $tActions = [];
        if (is_array($tMentor)) {
            $tWa = $buildWaUrl(
                (string)($tMentor['nomor_whatsapp'] ?? ''),
                "Assalamu'alaikum " . (string)($tMentor['nama_lengkap'] ?? 'Mentor') . ", mohon konfirmasi progres laporan kelompok {$tName} ({$st}: {$reason})."
            );
            if ($tWa !== null) {
                $tActions[] = ['label' => 'Hubungi Mentor', 'url' => $tWa, 'phone' => $normalizeWaDigits((string)($tMentor['nomor_whatsapp'] ?? '')) ?? '', 'kind' => 'wa'];
            }
        }
        if (in_array($st, ['Tidak Aktif', 'Non-aktif'], true) || $tActions === []) {
            $tActions[] = ['label' => 'Pengaturan', 'url' => $basePath . 'pengaturan?tipe=tim&id=' . urlencode($tId), 'kind' => 'settings'];
        }
        if ($isManualTeam) {
            $tActions[] = [
                'label' => 'Kembalikan ke Sistem',
                'kind' => 'reset_system',
                'jenis' => 'tim',
                'id' => $tId,
                'name' => $tName,
            ];
        }
        $tActions[] = [
            'label' => 'Dismiss',
            'kind' => 'dismiss',
            'jenis' => 'tim',
            'id' => $tId,
            'name' => $tName,
        ];
        $warningSummaryItems[] = [
            'type' => 'Tim',
            'name' => $tName,
            'status' => $st,
            'reason' => $reason,
            'actions' => $tActions,
        ];
    }

    foreach ($master['mentees'] as $me) {
        $st = (string)($me['status_keaktifan'] ?? 'Aktif');
        if (!in_array($st, ['Peringatan', 'Tidak Aktif', 'Non-aktif'], true)) continue;
        $meId = (string)($me['id'] ?? '');
        if ($isDismissed('mentee', $meId)) continue;
        $reason = trim((string)($me['status_reason'] ?? ''));
        if ($reason === '') {
            if ($st === 'Tidak Aktif') {
                $reason = !empty($me['tidak_jelas_kabarnya'])
                    ? 'Ditetapkan Tidak Aktif (dikeluarkan) oleh mentor'
                    : 'Diubah manual menjadi Tidak Aktif';
            } else {
                $abs = (int)($me['consecutive_absent'] ?? 0);
                $reason = $abs > 0
                    ? "Absen tanpa keterangan {$abs}x berturut-turut"
                    : "Diubah manual menjadi {$st}";
            }
        }
        $meName = (string)($me['nama_lengkap'] ?? '');
        $meActions = [];
        $meWa = $buildWaUrl(
            (string)($me['nomor_whatsapp'] ?? ''),
            "Assalamu'alaikum {$meName}, kami dari tim mentoring ingin menanyakan kabar dan keaktifan Anda ({$st}: {$reason})."
        );
        if ($meWa !== null) {
            $meActions[] = ['label' => 'Hubungi Mentee', 'url' => $meWa, 'phone' => $normalizeWaDigits((string)($me['nomor_whatsapp'] ?? '')) ?? '', 'kind' => 'wa'];
        }
        $meMentor = $mentorById[(string)($me['mentor_id'] ?? '')] ?? null;
        if (is_array($meMentor)) {
            $meMentorWa = $buildWaUrl(
                (string)($meMentor['nomor_whatsapp'] ?? ''),
                "Assalamu'alaikum " . (string)($meMentor['nama_lengkap'] ?? 'Mentor') . ", mohon koordinasi terkait mentee {$meName} ({$st}: {$reason})."
            );
            if ($meMentorWa !== null) {
                $meActions[] = ['label' => 'Hubungi Mentor', 'url' => $meMentorWa, 'phone' => $normalizeWaDigits((string)($meMentor['nomor_whatsapp'] ?? '')) ?? '', 'kind' => 'wa'];
            }
        }
        if ($st === 'Tidak Aktif' && !empty($me['tidak_jelas_kabarnya'])) {
            $triggerReportId = trim((string)($me['tidak_jelas_report_id'] ?? ''));
            if ($triggerReportId === '' && !empty($laporanAll)) {
                $meTeamId = (string)($me['tim_id'] ?? '');
                foreach ($laporanAll as $lapRow) {
                    if ((string)($lapRow['tim_id'] ?? '') === $meTeamId && !empty($lapRow['id'])) {
                        $triggerReportId = (string)$lapRow['id'];
                        break;
                    }
                }
            }
            if ($triggerReportId !== '') {
                $meActions[] = [
                    'label' => 'Lihat Laporan',
                    'url' => $basePath . 'laporan?id=' . urlencode($triggerReportId),
                    'kind' => 'report',
                ];
            }
        }
        if (in_array($st, ['Tidak Aktif', 'Non-aktif'], true) || $meActions === []) {
            $meActions[] = ['label' => 'Pengaturan', 'url' => $basePath . 'pengaturan?tipe=mentee&id=' . urlencode((string)($me['id'] ?? '')), 'kind' => 'settings'];
        }
        $isManualMentee = stripos($reason, 'manual') !== false || !empty($me['status_manual']);
        if ($isManualMentee) {
            $meActions[] = [
                'label' => 'Kembalikan ke Sistem',
                'kind' => 'reset_system',
                'jenis' => 'mentee',
                'id' => $meId,
                'name' => $meName,
            ];
        }
        $meActions[] = [
            'label' => 'Dismiss',
            'kind' => 'dismiss',
            'jenis' => 'mentee',
            'id' => $meId,
            'name' => $meName,
        ];
        $warningSummaryItems[] = [
            'type' => 'Mentee',
            'name' => $meName,
            'status' => $st,
            'reason' => $reason,
            'actions' => $meActions,
        ];
    }

    $sortByStatusPriority = static function (array $items, string $field): array {
        $list = array_reverse(array_values($items));
        $prioMap = [
            'Tidak Membina' => 0,
            'Tidak Aktif' => 1,
            'Non-aktif' => 1,
            'Peringatan' => 2,
            'Aktif' => 3,
        ];
        $priorities = [];
        $order = [];
        foreach ($list as $idx => $item) {
            $st = (string)($item[$field] ?? 'Aktif');
            $priorities[] = $prioMap[$st] ?? 3;
            $order[] = $idx;
        }
        array_multisort($priorities, SORT_ASC, $order, SORT_ASC, $list);
        return $list;
    };
    ?>

    <?php $duplicateGroups = MasterSchema::findDuplicates($master); ?>
    <?php if (!empty($duplicateGroups)): ?>
        <?php
        $dupLookup = ['Mentor' => [], 'Mentee' => [], 'Tim' => []];
        $teamNameById = [];
        foreach ($master['teams'] ?? [] as $tRow) {
            $tid = (string)($tRow['id'] ?? '');
            $teamNameById[$tid] = (string)($tRow['nama_tim'] ?? $tid);
            $tCopy = $tRow;
            $tCopy['foto_profil_url'] = ProfilePhoto::urlFor($tRow['foto_profil'] ?? null);
            $dupLookup['Tim'][$tid] = $tCopy;
        }
        $mentorNameById = [];
        foreach ($master['mentors'] ?? [] as $mRow) {
            $mid = (string)($mRow['id'] ?? '');
            $mentorNameById[$mid] = (string)($mRow['nama_lengkap'] ?? $mid);
            $mCopy = $mRow;
            $mCopy['foto_profil_url'] = ProfilePhoto::urlFor($mRow['foto_profil'] ?? null);
            $dupLookup['Mentor'][$mid] = $mCopy;
        }
        foreach ($master['mentees'] ?? [] as $meRow) {
            $meid = (string)($meRow['id'] ?? '');
            $meCopy = $meRow;
            $meCopy['foto_profil_url'] = ProfilePhoto::urlFor($meRow['foto_profil'] ?? null);
            $dupLookup['Mentee'][$meid] = $meCopy;
        }
        $mergePayload = [];
        foreach ($duplicateGroups as $dIdx => $dGroup) {
            $enrichedItems = [];
            foreach ($dGroup['items'] as $it) {
                $itType = (string)($it['type'] ?? '');
                $itId = (string)($it['id'] ?? '');
                $rec = $dupLookup[$itType][$itId] ?? null;
                $enrichedItems[] = [
                    'type' => $itType,
                    'id' => $itId,
                    'name' => (string)($it['name'] ?? ''),
                    'has_biometric' => is_array($rec) && !empty($rec['biometric']['enrolled']),
                    'biometric_method' => is_array($rec) ? (string)($rec['biometric']['method'] ?? '') : '',
                    'record' => $rec,
                ];
            }
            $mergePayload[] = [
                'field' => (string)($dGroup['field'] ?? ''),
                'value' => (string)($dGroup['value'] ?? ''),
                'items' => $enrichedItems,
            ];
        }
        ?>
        <div class="card" style="border-color: rgba(239, 68, 68, 0.45); background: rgba(239, 68, 68, 0.08); margin-bottom: 18px;">
            <h3 class="card-title" style="color: #f87171; margin-bottom: 10px;">Deteksi Duplikasi Data Master (<?= count($duplicateGroups) ?>)</h3>
            <div style="display: grid; gap: 8px;">
                <?php foreach ($duplicateGroups as $dupIdx => $dup): ?>
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; padding: 8px 12px; border-radius: 8px; background: rgba(15, 23, 42, 0.55); border: 1px solid rgba(239, 68, 68, 0.25);">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <span style="font-size: 0.75rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: rgba(239, 68, 68, 0.18); color: #fca5a5;"><?= htmlspecialchars((string)($dup['field'] ?? '')) ?></span>
                            <b><?= htmlspecialchars((string)($dup['value'] ?? '')) ?></b>
                            <span style="color: var(--text-muted); font-size: 0.85rem;">&mdash; ditemukan pada:</span>
                            <?php foreach ($dup['items'] as $dItem): ?>
                                <?php
                                $editSlug = $dItem['type'] === 'Mentor' ? 'edit-mentor' : ($dItem['type'] === 'Tim' ? 'edit-tim' : 'edit-mentee');
                                $editHref = $basePath . $editSlug . '?id=' . urlencode((string)($dItem['id'] ?? ''));
                                ?>
                                <a href="<?= htmlspecialchars($editHref) ?>" class="row-action manage" style="text-decoration: none; font-size: 0.8rem;">
                                    <?= htmlspecialchars((string)($dItem['type'] ?? '') . ': ' . (string)($dItem['name'] ?? '')) ?>
                                </a>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="row-action" onclick="openMergeModal(<?= (int)$dupIdx ?>)" style="background: rgba(56, 189, 248, 0.16); color: #7dd3fc; border: 1px solid rgba(56, 189, 248, 0.35); cursor: pointer;">Merge</button>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <script>
            window.__DUPLICATE_MERGE_DATA__ = <?= json_encode([
                'groups' => $mergePayload,
                'teamNames' => $teamNameById,
                'mentorNames' => $mentorNameById,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
        </script>
    <?php endif; ?>

    <?php if (!empty($warningSummaryItems)): ?>
        <div id="warning-summary-card" class="card" style="border-color: rgba(245, 158, 11, 0.4); background: rgba(245, 158, 11, 0.06); margin-bottom: 18px;">
            <div class="warning-summary-header">
                <h3 class="card-title warning-summary-title">Ringkasan Status Peringatan &amp; Tidak Aktif (<?= count($warningSummaryItems) ?>)</h3>
                <button type="button" id="warning-summary-minimize-btn" class="warning-summary-minimize-btn" aria-label="Minimize Ringkasan Status Peringatan &amp; Tidak Aktif" title="Minimize ke balon overlay">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true">
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    <span>Minimize</span>
                </button>
            </div>
            <div style="display: grid; gap: 8px;">
                <?php foreach ($warningSummaryItems as $wItem): ?>
                    <?php $wBadge = $wItem['status'] === 'Peringatan' ? 'peringatan' : 'tidak_aktif'; ?>
                    <div class="warning-summary-item">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <span class="warning-summary-type"><?= htmlspecialchars($wItem['type']) ?></span>
                            <b><?= htmlspecialchars($wItem['name']) ?></b>
                            <span class="badge-status <?= $wBadge ?>"><?= htmlspecialchars($wItem['status']) ?></span>
                            <span style="color: var(--text-muted); font-size: 0.86rem;">&mdash; <?= htmlspecialchars($wItem['reason']) ?></span>
                        </div>
                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            <?php foreach ($wItem['actions'] as $act): ?>
                                <?php if ($act['kind'] === 'wa'): ?>
                                    <a href="<?= htmlspecialchars($act['url']) ?>" target="_blank" rel="noopener" class="row-action ws-act-wa" data-wa-contact="<?= htmlspecialchars((string)($act['phone'] ?? '')) ?>" data-desktop-label="<?= htmlspecialchars(str_replace('Hubungi ', 'Salin WA ', $act['label'])) ?>"><?= htmlspecialchars($act['label']) ?></a>
                                <?php elseif ($act['kind'] === 'report'): ?>
                                    <a href="<?= htmlspecialchars($act['url']) ?>" class="row-action ws-act-report"><?= htmlspecialchars($act['label']) ?></a>
                                <?php elseif ($act['kind'] === 'reset_system'): ?>
                                    <form method="POST" action="<?= htmlspecialchars($basePath) ?>" class="reset-system-status-form" style="display: inline; margin: 0;">
                                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars(AdminAuth::csrfToken(), ENT_QUOTES) ?>">
                                        <input type="hidden" name="action" value="reset_manual_status">
                                        <input type="hidden" name="jenis" value="<?= htmlspecialchars($act['jenis']) ?>">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($act['id']) ?>">
                                        <button type="submit" class="row-action ws-act-reset" data-target-name="<?= htmlspecialchars($act['name']) ?>"><?= htmlspecialchars($act['label']) ?></button>
                                    </form>
                                <?php elseif ($act['kind'] === 'dismiss'): ?>
                                    <form method="POST" action="<?= htmlspecialchars($basePath) ?>" class="dismiss-warning-form" style="display: inline; margin: 0;">
                                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars(AdminAuth::csrfToken(), ENT_QUOTES) ?>">
                                        <input type="hidden" name="action" value="dismiss_warning">
                                        <input type="hidden" name="jenis" value="<?= htmlspecialchars($act['jenis']) ?>">
                                        <input type="hidden" name="id" value="<?= htmlspecialchars($act['id']) ?>">
                                        <button type="submit" class="row-action ws-act-dismiss" data-target-name="<?= htmlspecialchars($act['name']) ?>"><?= htmlspecialchars($act['label']) ?></button>
                                    </form>
                                <?php else: ?>
                                    <a href="<?= htmlspecialchars($act['url']) ?>" class="row-action ws-act-default"><?= htmlspecialchars($act['label']) ?></a>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
        <button type="button" id="warning-summary-balloon" class="warning-summary-balloon" hidden aria-label="Buka Ringkasan Status Peringatan &amp; Tidak Aktif (<?= count($warningSummaryItems) ?>)" title="Klik untuk membuka ringkasan, geser untuk memindahkan">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
            <span class="warning-summary-balloon-count"><?= count($warningSummaryItems) ?></span>
        </button>
    <?php endif; ?>

    <div class="master-nav-row">
        <button type="button" class="mobile-menu-btn" id="mobile-menu-btn" aria-label="Buka menu" aria-expanded="false" aria-controls="mobile-menu-drawer">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true">
                <line x1="3" y1="6" x2="21" y2="6"></line>
                <line x1="3" y1="12" x2="21" y2="12"></line>
                <line x1="3" y1="18" x2="21" y2="18"></line>
            </svg>
        </button>
        <div class="tabs" role="tablist" aria-label="Navigasi Data Master">
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-mentors' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-mentors' ? 'active' : '' ?>" onclick="switchTab('tab-mentors', this)">Daftar Mentor (<?= count($master['mentors']) ?>)</button>
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-teams' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-teams' ? 'active' : '' ?>" onclick="switchTab('tab-teams', this)">Daftar Tim (<?= count($master['teams']) ?>)</button>
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-mentees' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-mentees' ? 'active' : '' ?>" onclick="switchTab('tab-mentees', this)">Daftar Mentee (<?= count($master['mentees']) ?>)</button>
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-export' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-export' ? 'active' : '' ?>" onclick="switchTab('tab-export', this)">Ekspor Excel</button>
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-archive' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-archive' ? 'active' : '' ?>" onclick="switchTab('tab-archive', this)">Arsip Purna (<?= count($master['archived_mentors'] ?? []) + count($master['archived_mentees'] ?? []) ?>)</button>
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-laporan' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-laporan' ? 'active' : '' ?>" onclick="switchTab('tab-laporan', this)">Kelola Laporan (<?= count($laporanAll) ?>)</button>
            <button type="button" role="tab" aria-selected="<?= $activeTab === 'tab-pendaftar' ? 'true' : 'false' ?>" class="tab-btn <?= $activeTab === 'tab-pendaftar' ? 'active' : '' ?>" onclick="switchTab('tab-pendaftar', this)">Pendaftar (<?= (int)$pendingRegistrantsCount ?>)</button>
        </div>
        <?php if ($pendingRegistrantsCount > 0): ?>
            <button type="button" class="mobile-pendaftar-indicator" id="mobile-pendaftar-indicator" title="Ada <?= (int)$pendingRegistrantsCount ?> pendaftar" aria-label="Buka tab Pendaftar (<?= (int)$pendingRegistrantsCount ?>)">
                <span><?= (int)$pendingRegistrantsCount ?></span>
            </button>
        <?php endif; ?>
    </div>

    <div class="mobile-drawer-overlay" id="mobile-menu-drawer" aria-hidden="true">
        <div class="mobile-drawer" role="dialog" aria-modal="true" aria-labelledby="mobile-drawer-title">
            <div class="mobile-drawer-header">
                <div>
                    <div class="mobile-drawer-title" id="mobile-drawer-title">Kelola Data Master Mentoring</div>
                    <div class="mobile-drawer-subtitle">Manajemen Biodata Mentor, Tim Mentoring, dan Mentee</div>
                </div>
                <button type="button" class="mobile-drawer-close" id="mobile-drawer-close" aria-label="Tutup menu">&times;</button>
            </div>
            <nav class="mobile-drawer-links" aria-label="Navigasi Master">
                <?php if ($roleGenderLabel !== null): ?>
                    <div style="padding: 8px 12px; border-radius: 8px; background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.3); color: #7dd3fc; font-size: 0.82rem; font-weight: 700;">Mode: Akses <?= htmlspecialchars($roleGenderLabel) ?></div>
                <?php endif; ?>
                <?php if ($isSuperAdmin): ?>
                    <a href="<?= htmlspecialchars($basePath) ?>backup">Backup Sistem</a>
                    <a href="<?= htmlspecialchars($basePath) ?>restore">Pulihkan / Rollback</a>
                <?php endif; ?>
                <form method="post" action="/logout" style="display:inline;margin:0;"><?php if (function_exists('ukmi_csrf_field')) { echo ukmi_csrf_field(); } ?><button type="submit" style="background:none;border:0;padding:0;color:#fca5a5;font-size:inherit;cursor:pointer;font-family:inherit;">Keluar</button></form>
            </nav>
        </div>
    </div>

    <!-- TAB 1: MENTOR -->
    <div id="tab-mentors" class="tab-content <?= $activeTab === 'tab-mentors' ? 'active' : '' ?>">
        <div class="card card-paginated">
            <div class="card-toolbar">
                <h3 class="card-title">Daftar Mentor Aktif</h3>
                <div class="table-search-bar">
                    <input type="text" class="table-search-input" placeholder="🔍 Cari nama, ID, WA, kesibukan...">
                </div>
                <div class="tab-actions">
                    <a href="<?= htmlspecialchars($basePath) ?>tambah-mentor" class="btn-action">+ Tambah Mentor</a>
                </div>
            </div>
            <div class="table-scroll">
                <table class="attendance-table">
                    <thead>
                        <tr><th>Foto</th><th>Nama</th><th>WhatsApp</th><th>Status</th><th>Kesibukan</th><th>Aksi</th></tr>
                    </thead>
                    <tbody class="paginated-tbody">
                        <?php foreach ($sortByStatusPriority($master['mentors'], 'status') as $m): ?>
                            <tr>
                                <?= $renderAvatar('mentor', $m['id'], $m['foto_profil'] ?? null, $m['nama_lengkap']) ?>
                                <td><b><?= htmlspecialchars($m['nama_lengkap']) ?></b><br><small><?= htmlspecialchars($m['id']) ?></small></td>
                                <td><?= htmlspecialchars($m['nomor_whatsapp']) ?></td>
                                <?php
                                $mStatus = (string)($m['status'] ?? 'Aktif');
                                $mBadge = $mStatus === 'Peringatan' ? 'peringatan' : ($mStatus === 'Tidak Aktif' ? 'tidak_aktif' : ($mStatus === 'Tidak Membina' ? 'tidak_membina' : 'aktif'));
                                ?>
                                <td><span class="badge-status <?= $mBadge ?>"><?= htmlspecialchars($mStatus) ?></span></td>
                                <td><?= htmlspecialchars($m['status_kesibukan']) ?></td>
                                <?= $renderActions('mentor', 'mentor', $m['id'], !empty($m['biometric']['enrolled'])) ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: TEAMS -->
    <div id="tab-teams" class="tab-content <?= $activeTab === 'tab-teams' ? 'active' : '' ?>">
        <div class="card card-paginated">
            <div class="card-toolbar">
                <h3 class="card-title">Daftar Tim Mentoring</h3>
                <div class="table-search-bar">
                    <input type="text" class="table-search-input" placeholder="🔍 Cari nama tim, level (L1/L2), nama mentor...">
                </div>
                <div class="tab-actions">
                    <a href="<?= htmlspecialchars($basePath) ?>tambah-tim" class="btn-action">+ Tambah Tim</a>
                </div>
            </div>
            <div class="table-scroll">
                <table class="attendance-table">
                    <thead>
                        <tr><th>Foto</th><th>Nama Tim</th><th>Level</th><th>Mentor</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody class="paginated-tbody">
                        <?php
                        $mentorNameById = [];
                        foreach (array_merge($master['archived_mentors'] ?? [], $master['mentors'] ?? []) as $mRow) {
                            if (!empty($mRow['id'])) {
                                $mentorNameById[(string)$mRow['id']] = (string)($mRow['nama_lengkap'] ?? $mRow['id']);
                            }
                        }
                        foreach ($sortByStatusPriority($master['teams'], 'status') as $t): ?>
                            <?php
                            $tLevel = strtoupper(trim((string)($t['level'] ?? '')));
                            $tLevelClass = $tLevel === 'L1' ? 'level-l1' : ($tLevel === 'L2' ? 'level-l2' : 'level-unset');
                            $tLevelTitle = $tLevel === 'L1'
                                ? 'L1: Tahap mentoring awal yang juga aktif di kepengurusan'
                                : ($tLevel === 'L2'
                                    ? 'L2: Tahap liqo (sudah mengikuti semua tahap kaderisasi dimulai dari PPI, SIID, dan SIIL)'
                                    : 'Level kelompok belum diatur');
                            $tLevelLabel = $tLevel !== '' ? $tLevel : 'Belum diatur';
                            ?>
                            <tr>
                                <?= $renderAvatar('team', $t['id'], $t['foto_profil'] ?? null, $t['nama_tim']) ?>
                                <td><b><?= htmlspecialchars($t['nama_tim']) ?></b></td>
                                <td><span class="badge-level <?= $tLevelClass ?>" title="<?= htmlspecialchars($tLevelTitle) ?>"><?= htmlspecialchars($tLevelLabel) ?></span></td>
                                <td><?= htmlspecialchars($mentorNameById[(string)($t['mentor_id'] ?? '')] ?? ($t['mentor_id'] ?? '-')) ?></td>
                                <?php
                                $tStatus = (string)($t['status'] ?? 'Aktif');
                                $tBadge = $tStatus === 'Peringatan' ? 'peringatan' : ($tStatus === 'Tidak Aktif' ? 'tidak_aktif' : 'aktif');
                                ?>
                                <td><span class="badge-status <?= $tBadge ?>"><?= htmlspecialchars($tStatus) ?></span></td>
                                <?= $renderActions('team', 'tim', $t['id']) ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 3: MENTEES -->
    <div id="tab-mentees" class="tab-content <?= $activeTab === 'tab-mentees' ? 'active' : '' ?>">
        <div class="card card-paginated">
            <div class="card-toolbar">
                <h3 class="card-title">Daftar Mentee &amp; Tracking Keaktifan</h3>
                <div class="table-search-bar">
                    <input type="text" class="table-search-input" placeholder="🔍 Cari nama mentee, NIM, kelas, tim...">
                </div>
                <div class="tab-actions">
                    <a href="<?= htmlspecialchars($basePath) ?>tambah-mentee" class="btn-action">+ Tambah Mentee</a>
                </div>
            </div>
            <div class="table-scroll">
                <table class="attendance-table">
                    <thead>
                        <tr><th>Foto</th><th>Nama Mentee</th><th>NIM & Kelas</th><th>Tim</th><th>Status Keaktifan</th><th>Absen Beruntun</th><th>Aksi</th></tr>
                    </thead>
                    <tbody class="paginated-tbody">
                        <?php
                        $teamNameById = [];
                        foreach ($master['teams'] ?? [] as $tRow) {
                            if (!empty($tRow['id'])) {
                                $teamNameById[(string)$tRow['id']] = (string)($tRow['nama_tim'] ?? $tRow['id']);
                            }
                        }
                        $sortedMentees = $sortByStatusPriority($master['mentees'], 'status_keaktifan');
                        foreach ($sortedMentees as $me): ?>
                            <?php 
                                $statusBadgeClass = ($me['status_keaktifan'] === 'Peringatan') ? 'peringatan' : (($me['status_keaktifan'] === 'Tidak Aktif') ? 'tidak_aktif' : 'aktif');
                            ?>
                            <tr>
                                <?= $renderAvatar('mentee', $me['id'], $me['foto_profil'] ?? null, $me['nama_lengkap']) ?>
                                <td><b><?= htmlspecialchars($me['nama_lengkap']) ?></b></td>
                                <?php $kelasTampil = Academic::formatClass($me['kelas'] ?? '', $me['nim'] ?? ''); ?>
                                <td><?= htmlspecialchars($me['nim'] ?? '-') ?><?= $kelasTampil !== '' ? ' • ' . htmlspecialchars($kelasTampil) : '' ?></td>
                                <td><?= htmlspecialchars($teamNameById[(string)($me['tim_id'] ?? '')] ?? ($me['tim_id'] ?? '-')) ?></td>
                                <td><span class="badge-status <?= $statusBadgeClass ?>"><?= htmlspecialchars($me['status_keaktifan'] ?? 'Aktif') ?></span></td>
                                <td><?= (int)($me['consecutive_absent'] ?? 0) ?>x</td>
                                <?= $renderActions('mentee', 'mentee', $me['id'], !empty($me['biometric']['enrolled'])) ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 5: ARSIP PURNA -->
    <div id="tab-archive" class="tab-content <?= $activeTab === 'tab-archive' ? 'active' : '' ?>">
        <div class="card card-paginated">
            <?php if ($archivedRows === []): ?>
                <h3 class="card-title">Arsip Purna — Mentor &amp; Mentee yang Telah Pergi</h3>
                <p style="color: var(--text-muted); font-size: 0.9rem; margin: 0 0 16px;">
                    Tempat khusus data mentor dan mentee yang sudah dikeluarkan dari UKMI. Data di sini
                    tidak lagi muncul pada daftar aktif, tetapi riwayat biodatanya tetap tersimpan.
                </p>
                <div style="padding: 20px; text-align: center; color: var(--text-muted); font-size: 0.9rem;">
                    Belum ada data di Arsip Purna.
                </div>
            <?php else: ?>
                <div class="card-toolbar">
                    <h3 class="card-title">Arsip Purna</h3>
                    <div class="table-search-bar">
                        <input type="text" class="table-search-input" id="archive-search" placeholder="🔍 Cari nama, jenis, atau alasan...">
                    </div>
                </div>
                <div class="table-scroll">
                    <table class="attendance-table">
                        <thead>
                            <tr><th>Foto</th><th>Nama</th><th>Jenis</th><th>Alasan</th><th>Catatan</th><th>Diarsipkan</th><th>Aksi</th></tr>
                        </thead>
                        <tbody id="archive-tbody" class="paginated-tbody">
                            <?php foreach ($archivedRows as $entry): ?>
                                <?php $row = $entry['row']; $nama = $row['nama_lengkap'] ?? $row['nama_tim'] ?? '-'; ?>
                                <tr>
                                    <?= $renderAvatar($entry['jenis'], $row['id'] ?? '', $row['foto_profil'] ?? null, (string)$nama) ?>
                                    <td><b><?= htmlspecialchars((string)$nama) ?></b><br><small><?= htmlspecialchars((string)($row['id'] ?? '')) ?></small></td>
                                    <td><span class="badge-status <?= $entry['jenis'] === 'Mentor' ? 'aktif' : 'peringatan' ?>"><?= htmlspecialchars($entry['jenis']) ?></span></td>
                                    <td><?= htmlspecialchars((string)($row['archive_reason'] ?? 'Dikeluarkan dari UKMI')) ?></td>
                                    <td><?= htmlspecialchars((string)($row['archive_note'] ?? '')) !== '' ? htmlspecialchars((string)$row['archive_note']) : '-' ?></td>
                                    <td>
                                        <?php
                                        $archivedAt = (string)($row['archived_at'] ?? '');
                                        $ts = $archivedAt !== '' ? strtotime($archivedAt) : false;
                                        echo htmlspecialchars($ts ? date('d M Y', $ts) : '-');
                                        ?>
                                    </td>
                                    <td>
                                        <button type="button" class="btn-action" style="padding: 6px 12px; font-size: 0.8rem;"
                                            onclick="openRollbackModal(<?= htmlspecialchars(json_encode(strtolower($entry['jenis'])), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode((string)($row['id'] ?? '')), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode((string)$nama), ENT_QUOTES) ?>, <?= htmlspecialchars(json_encode($entry['jenis']), ENT_QUOTES) ?>)">
                                            Rollback
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- TAB 6: KELOLA LAPORAN -->
    <div id="tab-laporan" class="tab-content <?= $activeTab === 'tab-laporan' ? 'active' : '' ?>">
        <div class="tab-split-desktop">
        <div class="card">
            <h3 class="card-title">Rekap Laporan Mentoring</h3>

            <div class="recap-grid">
                <div class="stat-box">
                    <div class="stat-label">Total Laporan</div>
                    <div class="stat-value"><?= (int)$laporanRecap['total_laporan'] ?> <small>laporan</small></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Total Hadir</div>
                    <div class="stat-value"><?= (int)$laporanRecap['total_hadir'] ?> <small>kehadiran</small></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Total Izin</div>
                    <div class="stat-value"><?= (int)$laporanRecap['total_izin'] ?> <small>izin</small></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Total Absen</div>
                    <div class="stat-value"><?= (int)$laporanRecap['total_absen'] ?> <small>absen</small></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Tingkat Kehadiran</div>
                    <div class="stat-value"><?= htmlspecialchars((string)ReportRepository::attendanceRate((int)$laporanRecap['total_hadir'], (int)$laporanRecap['total_izin'], (int)$laporanRecap['total_absen'])) ?>%</div>
                </div>
                <div class="stat-box bot-stat-box" aria-label="Pengaturan Bot WhatsApp">
                    <div class="stat-label bot-stat-header">
                        <span>Bot WhatsApp</span>
                        <button type="button" class="bot-gear-btn" onclick="openBotModal()" title="Pengaturan API &amp; Grup Bot" aria-label="Pengaturan Bot">&#9881;</button>
                    </div>
                    <div class="bot-stat-switches">
                        <?php foreach ($allowedBotChannels as $ch): ?>
                            <?php
                            $chInfo = $botChannels[$ch];
                            $isBotOn = !empty($chInfo['enabled']);
                            $shortLabel = count($allowedBotChannels) > 1 ? $chInfo['label'] : 'Aktif';
                            ?>
                            <label class="bot-switch" title="<?= $isBotOn ? 'Matikan' : 'Aktifkan' ?> Bot <?= htmlspecialchars($chInfo['label']) ?>">
                                <span><?= htmlspecialchars($shortLabel) ?></span>
                                <input type="checkbox" switch role="switch" autocomplete="off"
                                       data-server-enabled="<?= $isBotOn ? '1' : '0' ?>"
                                       <?= $isBotOn ? 'checked' : '' ?>
                                       onchange="toggleBotFeature(<?= htmlspecialchars(json_encode($ch), ENT_QUOTES) ?>, this.checked, this)">
                                <span class="bot-switch-track" aria-hidden="true"></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <?php
            $rekapQuery = array_filter([
                'laporan_bulan' => $laporanBulan,
                'laporan_tim' => $laporanTim,
            ], static fn(string $value): bool => $value !== '');
            $rekapUrl = $basePath . 'rekap-laporan' . ($rekapQuery !== [] ? '?' . http_build_query($rekapQuery) : '');
            ?>
            <div class="recap-cta" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <a href="<?= htmlspecialchars($basePath . 'minggu-ujian', ENT_QUOTES) ?>"
                   class="btn-cancel"
                   title="Minggu Ujian (Masa Tangguh Mentoring)"
                   aria-label="Minggu Ujian (Masa Tangguh Mentoring)"
                   style="display: inline-flex; align-items: center; gap: 6px; min-height: 40px; padding: 8px 12px;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                    <?php if (count($examWeeks) > 0): ?>
                        <span style="font-size: 0.78rem; font-weight: 700;"><?= count($examWeeks) ?></span>
                    <?php endif; ?>
                </a>
                <?php
                if ($isSuperAdmin) {
                    $missingVideoPosterCount = 0;
                    foreach (\Mentoring\Storage::getPointers('laporan') as $ptr) {
                        if (!is_array($ptr) || empty($ptr['id'])) continue;
                        $dPath = trim((string)($ptr['dokumentasi_path'] ?? ''));
                        if ($dPath === '') continue;
                        $dExt = strtolower(pathinfo($dPath, PATHINFO_EXTENSION));
                        $isVid = in_array($dExt, ['mp4', 'webm'], true) || (($ptr['dokumentasi_type'] ?? '') === 'video');
                        if ($isVid && trim((string)($ptr['dokumentasi_poster_path'] ?? '')) === '') {
                            $missingVideoPosterCount++;
                        }
                    }
                    if ($missingVideoPosterCount > 0):
                ?>
                <a href="<?= htmlspecialchars($appBase . 'regenerate-poster', ENT_QUOTES) ?>" class="btn-cancel">Buat Thumbnail Video (<?= $missingVideoPosterCount ?>)</a>
                <?php
                    endif;
                }
                ?>
                <a href="<?= htmlspecialchars($rekapUrl, ENT_QUOTES) ?>" class="btn-action">Lihat Rekap</a>
            </div>
        </div>

        <?php
        $laporanByTeam = [];
        foreach ($laporanRecap['rows'] as $row) {
            $tName = trim((string)($row['nama_tim'] ?? ''));
            if ($tName === '') {
                $tName = 'Tanpa Tim';
            }
            $laporanByTeam[$tName][] = $row;
        }
        uksort($laporanByTeam, static fn(string $a, string $b): int => strcasecmp($a, $b));
        ?>
        <div class="card card-paginated" id="laporanListCard">
            <div class="card-toolbar">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; flex-shrink: 0;">
                    <h3 class="card-title" style="margin-bottom: 0;">Daftar Laporan Masuk</h3>
                    <div class="laporan-view-switch" role="group" aria-label="Mode tampilan daftar laporan">
                        <button type="button" class="laporan-view-btn active" data-laporan-mode="all">Semua</button>
                        <button type="button" class="laporan-view-btn" data-laporan-mode="by_team">Per Tim</button>
                    </div>
                </div>
                <div class="table-search-bar">
                    <input type="text" class="table-search-input" placeholder="🔍 Cari tim, tema, tanggal, atau ID laporan...">
                </div>
                <form class="laporan-filter" method="get" action="" id="laporan-filter-form">
                    <input type="hidden" name="tab" value="tab-laporan">
                    <div class="filter-field">
                        <select name="laporan_bulan" id="laporan-bulan" data-searchable aria-label="Filter Periode">
                            <option value="">Semua Periode</option>
                            <?php foreach (array_keys($opsiBulan) as $ym): ?>
                                <option value="<?= htmlspecialchars($ym) ?>" <?= $laporanBulan === $ym ? 'selected' : '' ?>><?= htmlspecialchars($formatBulan($ym)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-field">
                        <select name="laporan_tim" id="laporan-tim" data-searchable aria-label="Filter Tim">
                            <option value="">Semua Tim</option>
                            <?php foreach ($opsiTim as $key => $nama): ?>
                                <option value="<?= htmlspecialchars($key) ?>" <?= $laporanTim === $key ? 'selected' : '' ?>><?= htmlspecialchars($nama) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <a class="btn-cancel" href="<?= htmlspecialchars($basePath) ?>?tab=tab-laporan">Reset</a>
                </form>
                <div class="ui-btn-group" role="group" aria-label="Form laporan">
                    <a href="<?= htmlspecialchars($appBase) ?>" target="_blank" rel="noopener noreferrer" class="btn-action secondary">Buka Form &nearr;</a>
                    <button type="button" class="btn-action secondary ui-btn-icon" onclick="copyDaftarLink(<?= htmlspecialchars(json_encode(mentoring_request_origin() . $appBase), ENT_QUOTES) ?>, this)" title="Salin Link Form Laporan" aria-label="Salin Link Form Laporan" style="display:inline-flex; align-items:center; justify-content:center;">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                    </button>
                </div>
            </div>
            <div class="table-scroll" id="laporanFlatView">
                <table class="attendance-table">
                    <thead>
                        <tr><th>Tim</th><th>Tanggal</th><th>Tema</th><th>Kehadiran</th><th>Aksi</th></tr>
                    </thead>
                    <tbody class="paginated-tbody">
                        <?php if ($laporanRecap['rows'] === []): ?>
                            <tr>
                                <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 24px;">
                                    Belum ada laporan masuk pada filter ini.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($laporanRecap['rows'] as $row): ?>
                                <?php
                                    $rowTanggal = (string)($row['tanggal'] !== '' ? $row['tanggal'] : substr((string)$row['created_at'], 0, 10));
                                    $rowTanggalText = $rowTanggal !== '' ? Watobot::formatTanggalIndonesia($rowTanggal) : '-';
                                    $rowJamMulai = trim((string)($row['jam_mulai'] ?? ''));
                                    $rowJamSelesai = trim((string)($row['jam_selesai'] ?? ''));
                                    if ($rowJamMulai !== '' && $rowJamSelesai !== '') {
                                        $rowJamText = $rowJamMulai . ' - ' . $rowJamSelesai . ' WIB';
                                    } elseif ($rowJamMulai !== '') {
                                        $rowJamText = $rowJamMulai . ' WIB';
                                    } elseif ($rowJamSelesai !== '') {
                                        $rowJamText = $rowJamSelesai . ' WIB';
                                    } else {
                                        $rowJamText = '';
                                    }
                                ?>
                                <tr>
                                    <td><b><?= htmlspecialchars((string)$row['nama_tim']) ?></b></td>
                                    <td>
                                        <?= htmlspecialchars($rowTanggalText) ?>
                                        <?php if ($rowJamText !== ''): ?>
                                            <br><small style="color: var(--text-muted);"><?= htmlspecialchars($rowJamText) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars((string)($row['tema'] !== '' ? $row['tema'] : '-')) ?></td>
                                    <td>
                                        <div class="laporan-kehadiran-badges">
                                            <span class="badge-status aktif">H <?= (int)$row['hadir'] ?></span>
                                            <span class="badge-status peringatan">I <?= (int)$row['izin'] ?></span>
                                            <span class="badge-status tidak_aktif">A <?= (int)$row['absen'] ?></span>
                                        </div>
                                    </td>
                                    <td>
                                        <a class="row-action manage" href="<?= htmlspecialchars($basePath) ?>laporan?id=<?= urlencode((string)$row['id']) ?>">&#9881; Kelola</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div id="laporanByTeamView" style="display: none;">
                <?php if ($laporanByTeam === []): ?>
                    <div style="text-align: center; color: var(--text-muted); padding: 24px;">
                        Belum ada laporan masuk pada filter ini.
                    </div>
                <?php else: ?>
                    <div class="laporan-team-tabs" id="laporanTeamTabs" role="tablist" aria-label="Tab kelompok tim">
                        <?php $teamIdx = 0; foreach ($laporanByTeam as $tName => $tRows): ?>
                            <button type="button" role="tab"
                                    class="laporan-team-tab <?= $teamIdx === 0 ? 'active' : '' ?>"
                                    aria-selected="<?= $teamIdx === 0 ? 'true' : 'false' ?>"
                                    data-team-panel="laporan-team-panel-<?= $teamIdx ?>">
                                <span><?= htmlspecialchars($tName) ?></span>
                                <span class="laporan-team-tab-count"><?= count($tRows) ?></span>
                            </button>
                        <?php $teamIdx++; endforeach; ?>
                    </div>

                    <?php $teamIdx = 0; foreach ($laporanByTeam as $tName => $tRows): ?>
                        <div class="laporan-team-panel <?= $teamIdx === 0 ? 'active' : '' ?>" id="laporan-team-panel-<?= $teamIdx ?>" role="tabpanel">
                            <div class="table-scroll">
                                <table class="attendance-table">
                                    <thead>
                                        <tr><th>Tanggal</th><th>Tema</th><th>Kehadiran</th><th>Aksi</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tRows as $row): ?>
                                            <?php
                                                $rowTanggal = (string)($row['tanggal'] !== '' ? $row['tanggal'] : substr((string)$row['created_at'], 0, 10));
                                                $rowTanggalText = $rowTanggal !== '' ? Watobot::formatTanggalIndonesia($rowTanggal) : '-';
                                                $rowJamMulai = trim((string)($row['jam_mulai'] ?? ''));
                                                $rowJamSelesai = trim((string)($row['jam_selesai'] ?? ''));
                                                if ($rowJamMulai !== '' && $rowJamSelesai !== '') {
                                                    $rowJamText = $rowJamMulai . ' - ' . $rowJamSelesai . ' WIB';
                                                } elseif ($rowJamMulai !== '') {
                                                    $rowJamText = $rowJamMulai . ' WIB';
                                                } elseif ($rowJamSelesai !== '') {
                                                    $rowJamText = $rowJamSelesai . ' WIB';
                                                } else {
                                                    $rowJamText = '';
                                                }
                                            ?>
                                            <tr data-team-name="<?= htmlspecialchars($tName, ENT_QUOTES) ?>">
                                                <td>
                                                    <?= htmlspecialchars($rowTanggalText) ?>
                                                    <?php if ($rowJamText !== ''): ?>
                                                        <br><small style="color: var(--text-muted);"><?= htmlspecialchars($rowJamText) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars((string)($row['tema'] !== '' ? $row['tema'] : '-')) ?></td>
                                                <td>
                                                    <div class="laporan-kehadiran-badges">
                                                        <span class="badge-status aktif">H <?= (int)$row['hadir'] ?></span>
                                                        <span class="badge-status peringatan">I <?= (int)$row['izin'] ?></span>
                                                        <span class="badge-status tidak_aktif">A <?= (int)$row['absen'] ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <a class="row-action manage" href="<?= htmlspecialchars($basePath) ?>laporan?id=<?= urlencode((string)$row['id']) ?>">&#9881; Kelola</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php $teamIdx++; endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        </div>
    </div>

    <!-- TAB 7: PENDAFTAR -->
    <div id="tab-pendaftar" class="tab-content <?= $activeTab === 'tab-pendaftar' ? 'active' : '' ?>">
        <div class="tab-split-desktop">
        <div class="card">
            <h3 class="card-title">Ringkasan Pendaftar (Waiting List)</h3>
            <div class="recap-grid" style="margin-bottom: 0;">
                <div class="stat-box">
                    <div class="stat-label">Total Pendaftar</div>
                    <?php if ($roleGenderLabel === null): ?>
                        <div class="stat-value"><?= (int)$regStats['total'] ?> <small>(<?= (int)$regStats['ikhwan'] ?> I / <?= (int)$regStats['akhwat'] ?> A)</small></div>
                    <?php else: ?>
                        <div class="stat-value"><?= (int)$regStats['total'] ?> <small>(<?= htmlspecialchars($roleGenderLabel) ?>)</small></div>
                    <?php endif; ?>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Menunggu</div>
                    <div class="stat-value" style="color: #fbbf24;"><?= (int)$regStats['Menunggu'] ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Direncanakan</div>
                    <div class="stat-value" style="color: #7dd3fc;"><?= (int)$regStats['Direncanakan'] ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Disetujui</div>
                    <div class="stat-value" style="color: #34d399;"><?= (int)$regStats['Disetujui'] ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-label">Ditolak</div>
                    <div class="stat-value" style="color: #f87171;"><?= (int)$regStats['Ditolak'] ?></div>
                </div>
            </div>
        </div>

        <div class="card card-paginated">
            <div class="card-toolbar">
                <h3 class="card-title">Daftar Calon Mentee</h3>
                <div class="table-search-bar">
                    <input type="text" class="table-search-input" placeholder="🔍 Cari nama, NIM, kelas, WA, mentor, atau status...">
                </div>
                <div class="ui-btn-group" role="group" aria-label="Salin tautan pendaftaran">
                    <button type="button" class="btn-action secondary" onclick="copyDaftarLink(<?= htmlspecialchars(json_encode($publicDaftarUrl), ENT_QUOTES) ?>, this)" title="Salin Link Form Pendaftaran" aria-label="Salin Link Form Pendaftaran" style="display:inline-flex; align-items:center; justify-content:center; gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                        <span>Form Pendaftaran</span>
                    </button>
                    <button type="button" class="btn-action secondary" onclick="copyDaftarLink(<?= htmlspecialchars(json_encode(mentoring_request_origin() . $appBase . 'waiting'), ENT_QUOTES) ?>, this)" title="Salin Link Halaman Waiting List" aria-label="Salin Link Halaman Waiting List" style="display:inline-flex; align-items:center; justify-content:center; gap:6px;">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                        <span>Waiting</span>
                    </button>
                </div>
            </div>
            <div class="table-scroll">
                <table class="attendance-table">
                    <thead>
                        <tr><th>Foto</th><th>Nama &amp; Gender</th><th>NIM &amp; Kelas</th><th>WhatsApp</th><th>Preferensi Mentor</th><th>Status</th><th>Aksi</th></tr>
                    </thead>
                    <tbody class="paginated-tbody">
                        <?php if ($registrants === []): ?>
                            <tr>
                                <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 24px;">
                                    Belum ada pendaftar yang masuk. Bagikan link form pendaftaran publik kepada calon peserta.
                                </td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($registrants as $reg): ?>
                                <?php
                                    $regId = (string)($reg['id'] ?? '');
                                    $regStatus = (string)($reg['status_pendaftaran'] ?? 'Menunggu');
                                    $regBadgeClass = match ($regStatus) {
                                        'Disetujui' => 'aktif',
                                        'Ditolak' => 'tidak_aktif',
                                        default => 'peringatan',
                                    };
                                    $regKelas = Academic::formatClass($reg['kelas'] ?? '', $reg['nim'] ?? '');
                                    $regCreated = !empty($reg['created_at']) ? date('d M Y', strtotime((string)$reg['created_at'])) : '-';
                                    $prefMentor = trim((string)($reg['preferred_mentor_nama'] ?? ''));
                                ?>
                                <tr>
                                    <?= $renderAvatar('pendaftar', $regId, $reg['foto_profil'] ?? null, (string)($reg['nama_lengkap'] ?? '')) ?>
                                    <td>
                                        <b><?= htmlspecialchars((string)($reg['nama_lengkap'] ?? '-')) ?></b>
                                        <br><small><?= htmlspecialchars((string)($reg['gender'] ?? '-')) ?> &bull; <?= htmlspecialchars($regCreated) ?></small>
                                    </td>
                                    <td>
                                        <?= htmlspecialchars((string)($reg['nim'] ?? '-')) ?>
                                        <?= $regKelas !== '' ? '<br><small>' . htmlspecialchars($regKelas) . ' (' . htmlspecialchars((string)($reg['jadwal_kuliah'] ?? '-')) . ')</small>' : '' ?>
                                    </td>
                                    <td><?= htmlspecialchars((string)($reg['nomor_whatsapp'] ?? '-')) ?></td>
                                    <td><?= $prefMentor !== '' ? htmlspecialchars($prefMentor) : '<span style="color:var(--text-muted);">Bebas / Divisi</span>' ?></td>
                                    <td><span class="badge-status <?= $regBadgeClass ?>"><?= htmlspecialchars($regStatus) ?></span></td>
                                    <td>
                                        <a class="row-action manage" href="<?= htmlspecialchars($basePath) ?>pendaftar?id=<?= urlencode($regId) ?>">&#9881; Kelola</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div id="laporanByTeamView" style="display: none;">
                <?php if ($laporanByTeam === []): ?>
                    <div style="text-align: center; color: var(--text-muted); padding: 24px;">
                        Belum ada laporan masuk pada filter ini.
                    </div>
                <?php else: ?>
                    <div class="laporan-team-tabs" id="laporanTeamTabs" role="tablist" aria-label="Tab kelompok tim">
                        <?php $teamIdx = 0; foreach ($laporanByTeam as $tName => $tRows): ?>
                            <button type="button" role="tab"
                                    class="laporan-team-tab <?= $teamIdx === 0 ? 'active' : '' ?>"
                                    aria-selected="<?= $teamIdx === 0 ? 'true' : 'false' ?>"
                                    data-team-panel="laporan-team-panel-<?= $teamIdx ?>">
                                <span><?= htmlspecialchars($tName) ?></span>
                                <span class="laporan-team-tab-count"><?= count($tRows) ?></span>
                            </button>
                        <?php $teamIdx++; endforeach; ?>
                    </div>

                    <?php $teamIdx = 0; foreach ($laporanByTeam as $tName => $tRows): ?>
                        <div class="laporan-team-panel <?= $teamIdx === 0 ? 'active' : '' ?>" id="laporan-team-panel-<?= $teamIdx ?>" role="tabpanel">
                            <div class="table-scroll">
                                <table class="attendance-table">
                                    <thead>
                                        <tr><th>Tanggal</th><th>Tema</th><th>Kehadiran</th><th>Aksi</th></tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($tRows as $row): ?>
                                            <?php
                                                $rowTanggal = (string)($row['tanggal'] !== '' ? $row['tanggal'] : substr((string)$row['created_at'], 0, 10));
                                                $rowTanggalText = $rowTanggal !== '' ? Watobot::formatTanggalIndonesia($rowTanggal) : '-';
                                                $rowJamMulai = trim((string)($row['jam_mulai'] ?? ''));
                                                $rowJamSelesai = trim((string)($row['jam_selesai'] ?? ''));
                                                if ($rowJamMulai !== '' && $rowJamSelesai !== '') {
                                                    $rowJamText = $rowJamMulai . ' - ' . $rowJamSelesai . ' WIB';
                                                } elseif ($rowJamMulai !== '') {
                                                    $rowJamText = $rowJamMulai . ' WIB';
                                                } elseif ($rowJamSelesai !== '') {
                                                    $rowJamText = $rowJamSelesai . ' WIB';
                                                } else {
                                                    $rowJamText = '';
                                                }
                                            ?>
                                            <tr data-team-name="<?= htmlspecialchars($tName, ENT_QUOTES) ?>">
                                                <td>
                                                    <?= htmlspecialchars($rowTanggalText) ?>
                                                    <?php if ($rowJamText !== ''): ?>
                                                        <br><small style="color: var(--text-muted);"><?= htmlspecialchars($rowJamText) ?></small>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?= htmlspecialchars((string)($row['tema'] !== '' ? $row['tema'] : '-')) ?></td>
                                                <td>
                                                    <div class="laporan-kehadiran-badges">
                                                        <span class="badge-status aktif">H <?= (int)$row['hadir'] ?></span>
                                                        <span class="badge-status peringatan">I <?= (int)$row['izin'] ?></span>
                                                        <span class="badge-status tidak_aktif">A <?= (int)$row['absen'] ?></span>
                                                    </div>
                                                </td>
                                                <td>
                                                    <a class="row-action manage" href="<?= htmlspecialchars($basePath) ?>laporan?id=<?= urlencode((string)$row['id']) ?>">&#9881; Kelola</a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php $teamIdx++; endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        </div>
    </div>

    <!-- TAB 4: EKSPOR EXCEL -->
    <div id="tab-export" class="tab-content <?= $activeTab === 'tab-export' ? 'active' : '' ?>">
        <div class="card">
            <h3 class="card-title">Ekspor Data Mentee ke Excel</h3>
            <p style="color: var(--text-muted); font-size: 0.9rem; margin: 0 0 16px;">
                Unduh data mentee dalam format <b>.xlsx</b> siap cetak. Setiap tim memakai warna baris
                yang berbeda agar mudah dibaca.
            </p>
            <div class="export-actions">
                <div class="ui-btn-group" role="group" aria-label="Ekspor Excel">
                    <?php if ($isSuperAdmin || $allowedExportScope === 'ikhwan'): ?>
                        <a href="<?= htmlspecialchars($basePath) ?>export?scope=ikhwan" class="btn-action secondary" download data-no-loading>Ekspor Ikhwan</a>
                    <?php endif; ?>
                    <?php if ($isSuperAdmin || $allowedExportScope === 'akhwat'): ?>
                        <a href="<?= htmlspecialchars($basePath) ?>export?scope=akhwat" class="btn-action secondary" download data-no-loading>Ekspor Akhwat</a>
                    <?php endif; ?>
                    <?php if ($isSuperAdmin): ?>
                        <a href="<?= htmlspecialchars($basePath) ?>export?scope=semua" class="btn-action secondary" download data-no-loading>Ekspor Gabungan</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MODAL: MERGE DUPLIKASI DATA MASTER -->
<div class="modal-overlay" id="merge-modal" aria-hidden="true" onclick="if (event.target === this) closeMergeModal();">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="merge-modal-title" style="max-width: 720px; width: 95%; text-align: left;">
        <h3 class="modal-title" id="merge-modal-title" style="margin-bottom: 6px;">Merge Data Duplikat</h3>
        <p class="modal-message" id="merge-modal-subtitle" style="margin-bottom: 14px;"></p>
        <form method="post" action="" id="merge-form">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(AdminAuth::csrfToken(), ENT_QUOTES) ?>">
            <input type="hidden" name="action" value="merge_duplicate">
            <input type="hidden" name="merge_mode" id="merge-mode-input" value="same_type">
            <input type="hidden" name="entity_type" id="merge-entity-type" value="">
            <input type="hidden" name="mentor_id" id="merge-link-mentor-id" value="">
            <input type="hidden" name="mentee_id" id="merge-link-mentee-id" value="">

            <div id="merge-pair-selectors" style="display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 14px;">
                <div>
                    <label for="merge-keep-select" style="display:block; font-size:0.8rem; color:#6ee7b7; font-weight:600; margin-bottom:4px;">Data yang Disimpan (Utama)</label>
                    <select name="keep_id" id="merge-keep-select" class="form-control" onchange="renderMergeDiff()"></select>
                </div>
                <div>
                    <label for="merge-delete-select" style="display:block; font-size:0.8rem; color:#fca5a5; font-weight:600; margin-bottom:4px;">Data yang Dihapus (Digabung)</label>
                    <select name="delete_id" id="merge-delete-select" class="form-control" onchange="renderMergeDiff()"></select>
                </div>
            </div>

            <div id="merge-diff-container" style="max-height: 52vh; overflow-y: auto; display: grid; gap: 8px; margin-bottom: 16px;"></div>

            <div class="modal-actions">
                <button type="button" class="modal-btn secondary" onclick="closeMergeModal()">Batal</button>
                <button type="submit" class="modal-btn primary" id="merge-submit-btn">Simpan &amp; Gabungkan</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const FIELD_DEFS = {
        mentor: [
            ['foto_profil', 'Foto Profil', 'photo'],
            ['nama_lengkap', 'Nama Lengkap', 'text'],
            ['gender', 'Gender', 'text'],
            ['tempat_lahir', 'Tempat Lahir', 'text'],
            ['tanggal_lahir', 'Tanggal Lahir', 'text'],
            ['nomor_whatsapp', 'Nomor WhatsApp', 'text'],
            ['status_kesibukan', 'Status Kesibukan', 'text'],
            ['detail_kesibukan.nim', 'NIM', 'text'],
            ['detail_kesibukan.kelas', 'Kelas', 'text'],
            ['detail_kesibukan.jadwal_kuliah', 'Jadwal Kuliah', 'text'],
            ['detail_kesibukan.instansi_perusahaan', 'Instansi/Perusahaan', 'text'],
            ['detail_kesibukan.profesi_jabatan', 'Profesi/Jabatan', 'text'],
            ['detail_kesibukan.jadwal_kerja', 'Jadwal Kerja', 'text'],
            ['alamat_sekarang', 'Alamat Sekarang', 'text'],
            ['alamat_orang_tua', 'Alamat Orang Tua', 'text'],
            ['amanah_organisasi', 'Amanah Organisasi', 'text'],
            ['status', 'Status', 'text']
        ],
        mentee: [
            ['foto_profil', 'Foto Profil', 'photo'],
            ['nama_lengkap', 'Nama Lengkap', 'text'],
            ['gender', 'Gender', 'text'],
            ['tempat_lahir', 'Tempat Lahir', 'text'],
            ['tanggal_lahir', 'Tanggal Lahir', 'text'],
            ['nomor_whatsapp', 'Nomor WhatsApp', 'text'],
            ['nim', 'NIM', 'text'],
            ['kelas', 'Kelas', 'text'],
            ['jadwal_kuliah', 'Jadwal Kuliah', 'text'],
            ['tim_id', 'Tim Mentoring', 'team'],
            ['alamat_sekarang', 'Alamat Sekarang', 'text'],
            ['alamat_orang_tua', 'Alamat Orang Tua', 'text'],
            ['amanah_organisasi', 'Amanah Organisasi', 'text'],
            ['status_keaktifan', 'Status Keaktifan', 'text']
        ],
        team: [
            ['foto_profil', 'Logo Tim', 'photo'],
            ['nama_tim', 'Nama Tim', 'text'],
            ['mentor_id', 'Mentor Pendamping', 'mentor'],
            ['status', 'Status Tim', 'text']
        ],
        link_mentor_mentee: [
            ['foto_profil', 'Foto Profil', 'photo'],
            ['nama_lengkap', 'Nama Lengkap', 'text'],
            ['gender', 'Gender', 'text'],
            ['tempat_lahir', 'Tempat Lahir', 'text'],
            ['tanggal_lahir', 'Tanggal Lahir', 'text'],
            ['nomor_whatsapp', 'Nomor WhatsApp', 'text'],
            ['nim', 'NIM', 'text'],
            ['kelas', 'Kelas', 'text'],
            ['jadwal_kuliah', 'Jadwal Kuliah', 'text'],
            ['alamat_sekarang', 'Alamat Sekarang', 'text'],
            ['alamat_orang_tua', 'Alamat Orang Tua', 'text'],
            ['amanah_organisasi', 'Amanah Organisasi', 'text']
        ]
    };

    let activeGroup = null;

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, function (c) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
        });
    }

    function getFieldVal(rec, path) {
        if (!rec) return '';
        if (path.indexOf('.') !== -1) {
            const parts = path.split('.');
            return (rec[parts[0]] && rec[parts[0]][parts[1]]) ? String(rec[parts[0]][parts[1]]) : '';
        }
        return rec[path] ? String(rec[path]) : '';
    }

    function getMentorFieldForLink(mentorRec, field) {
        if (field === 'nim' || field === 'kelas' || field === 'jadwal_kuliah') {
            return getFieldVal(mentorRec, 'detail_kesibukan.' + field);
        }
        return getFieldVal(mentorRec, field);
    }

    function renderValHtml(rec, field, kind) {
        const meta = window.__DUPLICATE_MERGE_DATA__ || {};
        if (kind === 'photo') {
            const url = rec && rec.foto_profil_url ? String(rec.foto_profil_url) : '';
            if (!url) return '<span style="color:var(--text-muted);font-size:0.8rem;">Tidak ada foto</span>';
            return '<img src="' + esc(url) + '" alt="Foto" style="width:48px;height:48px;object-fit:cover;border-radius:8px;border:1px solid rgba(148,163,184,0.3);">';
        }
        let val = (rec && rec.__isMentorLink) ? getMentorFieldForLink(rec, field) : getFieldVal(rec, field);
        if (kind === 'team' && val) {
            val = (meta.teamNames && meta.teamNames[val]) ? meta.teamNames[val] : val;
        } else if (kind === 'mentor' && val) {
            val = (meta.mentorNames && meta.mentorNames[val]) ? meta.mentorNames[val] : val;
        }
        return val ? '<span style="font-size:0.85rem;">' + esc(val) + '</span>' : '<span style="color:var(--text-muted);font-size:0.8rem;">(kosong)</span>';
    }

    window.renderMergeDiff = function () {
        if (!activeGroup) return;
        const container = document.getElementById('merge-diff-container');
        const mode = document.getElementById('merge-mode-input').value;

        if (mode === 'link_mentor_mentee') {
            const mentorItem = activeGroup.items.find(it => it.type === 'Mentor');
            const menteeItem = activeGroup.items.find(it => it.type === 'Mentee');
            if (!mentorItem || !menteeItem || !mentorItem.record || !menteeItem.record) return;

            const mentorRec = Object.assign({__isMentorLink: true}, mentorItem.record);
            const menteeRec = menteeItem.record;
            const diffs = FIELD_DEFS.link_mentor_mentee.filter(function (def) {
                return getMentorFieldForLink(mentorRec, def[0]) !== getFieldVal(menteeRec, def[0]);
            });

            if (diffs.length === 0) {
                container.innerHTML = '<div style="padding:12px;border-radius:8px;background:rgba(16,185,129,0.12);color:#6ee7b7;font-size:0.85rem;">Semua nilai biodata sudah sama. Klik simpan untuk menautkan Mentor &amp; Mentee ini sebagai orang yang sama.</div>';
                return;
            }

            container.innerHTML = diffs.map(function (def) {
                const field = def[0], label = def[1], kind = def[2];
                return '<div style="padding:10px;border-radius:8px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.2);">'
                    + '<div style="font-size:0.78rem;font-weight:700;color:#94a3b8;margin-bottom:6px;">' + esc(label) + '</div>'
                    + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">'
                    + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:6px;border-radius:6px;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.25);">'
                    + '<input type="radio" name="choices[' + esc(field) + ']" value="mentor" checked> <div><div style="font-size:0.72rem;color:#6ee7b7;">Pakai Mentor</div>' + renderValHtml(mentorRec, field, kind) + '</div></label>'
                    + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:6px;border-radius:6px;background:rgba(56,189,248,0.08);border:1px solid rgba(56,189,248,0.25);">'
                    + '<input type="radio" name="choices[' + esc(field) + ']" value="mentee"> <div><div style="font-size:0.72rem;color:#7dd3fc;">Pakai Mentee</div>' + renderValHtml(menteeRec, field, kind) + '</div></label>'
                    + '</div></div>';
            }).join('');
            return;
        }

        const keepId = document.getElementById('merge-keep-select').value;
        const deleteId = document.getElementById('merge-delete-select').value;
        const entityType = document.getElementById('merge-entity-type').value;
        const submitBtn = document.getElementById('merge-submit-btn');

        if (!keepId || !deleteId || keepId === deleteId) {
            submitBtn.disabled = true;
            container.innerHTML = '<div style="padding:12px;border-radius:8px;background:rgba(239,68,68,0.12);color:#fca5a5;font-size:0.85rem;">Pilih dua data yang berbeda untuk digabungkan.</div>';
            return;
        }
        submitBtn.disabled = false;

        const keepItem = activeGroup.items.find(it => it.id === keepId);
        const deleteItem = activeGroup.items.find(it => it.id === deleteId);
        const keepRec = keepItem ? keepItem.record : null;
        const deleteRec = deleteItem ? deleteItem.record : null;
        const defs = FIELD_DEFS[entityType] || [];

        const diffs = defs.filter(function (def) {
            return getFieldVal(keepRec, def[0]) !== getFieldVal(deleteRec, def[0]);
        });

        if (diffs.length === 0) {
            container.innerHTML = (deleteItem && deleteItem.has_biometric && !(keepItem && keepItem.has_biometric)
                ? '<div style="padding:10px 12px;border-radius:8px;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.35);color:#fbbf24;font-size:0.82rem;">Data yang akan dihapus memiliki <b>Biometrik Aktif</b>. Kredensial biometriknya akan otomatis dipindahkan ke data utama, atau tukar pilihan agar ID berbiometrik menjadi data utama.</div>'
                : '')
                + '<div style="padding:12px;border-radius:8px;background:rgba(16,185,129,0.12);color:#6ee7b7;font-size:0.85rem;">Semua nilai pada kedua data identik. Klik simpan untuk menggabungkan dan menghapus data duplikat.</div>';
            return;
        }

        const bioWarn = (deleteItem && deleteItem.has_biometric && !(keepItem && keepItem.has_biometric))
            ? '<div style="padding:10px 12px;border-radius:8px;background:rgba(245,158,11,0.12);border:1px solid rgba(245,158,11,0.35);color:#fbbf24;font-size:0.82rem;">Data yang akan dihapus memiliki <b>Biometrik Aktif</b>. Kredensial biometriknya akan otomatis dipindahkan ke data utama, atau tukar pilihan agar ID berbiometrik menjadi data utama.</div>'
            : '';

        container.innerHTML = bioWarn + diffs.map(function (def) {
            const field = def[0], label = def[1], kind = def[2];
            return '<div style="padding:10px;border-radius:8px;background:rgba(15,23,42,0.55);border:1px solid rgba(148,163,184,0.2);">'
                + '<div style="font-size:0.78rem;font-weight:700;color:#94a3b8;margin-bottom:6px;">' + esc(label) + '</div>'
                + '<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">'
                + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:6px;border-radius:6px;background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.25);">'
                + '<input type="radio" name="choices[' + esc(field) + ']" value="keep" checked> <div><div style="font-size:0.72rem;color:#6ee7b7;">Simpan (Utama)</div>' + renderValHtml(keepRec, field, kind) + '</div></label>'
                + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:6px;border-radius:6px;background:rgba(245,158,11,0.08);border:1px solid rgba(245,158,11,0.25);">'
                + '<input type="radio" name="choices[' + esc(field) + ']" value="delete"> <div><div style="font-size:0.72rem;color:#fbbf24;">Ambil dari Dihapus</div>' + renderValHtml(deleteRec, field, kind) + '</div></label>'
                + '</div></div>';
        }).join('');
    };

    window.openMergeModal = function (groupIdx) {
        const data = window.__DUPLICATE_MERGE_DATA__;
        if (!data || !data.groups || !data.groups[groupIdx]) return;
        activeGroup = data.groups[groupIdx];

        const types = activeGroup.items.map(it => it.type);
        const uniqueTypes = Array.from(new Set(types));
        const pairSelectors = document.getElementById('merge-pair-selectors');
        const modeInput = document.getElementById('merge-mode-input');
        const subtitle = document.getElementById('merge-modal-subtitle');
        const submitBtn = document.getElementById('merge-submit-btn');

        if (uniqueTypes.length === 1) {
            const rawType = uniqueTypes[0];
            const entityType = rawType === 'Mentor' ? 'mentor' : (rawType === 'Tim' ? 'team' : 'mentee');
            modeInput.value = 'same_type';
            document.getElementById('merge-entity-type').value = entityType;
            pairSelectors.style.display = 'grid';
            subtitle.textContent = 'Duplikasi ' + activeGroup.field + ' (' + activeGroup.value + ') pada ' + rawType + '. Pilih data utama yang dipertahankan dan selesaikan perbedaan nilai.';
            submitBtn.textContent = 'Simpan & Gabungkan';

            const keepSel = document.getElementById('merge-keep-select');
            const delSel = document.getElementById('merge-delete-select');
            const sortedItems = activeGroup.items.slice().sort(function (a, b) {
                return (b.has_biometric ? 1 : 0) - (a.has_biometric ? 1 : 0);
            });
            const optsHtml = sortedItems.map(function (it) {
                const bioTag = it.has_biometric ? ' [Biometrik Aktif]' : '';
                return '<option value="' + esc(it.id) + '">' + esc(it.name + ' (' + it.id + ')' + bioTag) + '</option>';
            }).join('');
            keepSel.innerHTML = optsHtml;
            delSel.innerHTML = optsHtml;
            if (sortedItems.length > 1) {
                keepSel.selectedIndex = 0;
                delSel.selectedIndex = 1;
            }
        } else {
            const mentorItem = activeGroup.items.find(it => it.type === 'Mentor');
            const menteeItem = activeGroup.items.find(it => it.type === 'Mentee');
            modeInput.value = 'link_mentor_mentee';
            document.getElementById('merge-link-mentor-id').value = mentorItem ? mentorItem.id : '';
            document.getElementById('merge-link-mentee-id').value = menteeItem ? menteeItem.id : '';
            pairSelectors.style.display = 'none';
            subtitle.textContent = 'Tautkan Mentor & Mentee sebagai orang yang sama (' + activeGroup.field + ': ' + activeGroup.value + '). Keduanya tetap disimpan dan perbedaan nilai disinkronkan.';
            submitBtn.textContent = 'Tautkan & Sinkronkan';
            submitBtn.disabled = false;
        }

        window.renderMergeDiff();
        const modal = document.getElementById('merge-modal');
        modal.classList.add('active');
        modal.setAttribute('aria-hidden', 'false');
    };

    window.closeMergeModal = function () {
        const modal = document.getElementById('merge-modal');
        modal.classList.remove('active');
        modal.setAttribute('aria-hidden', 'true');
    };
})();
</script>

<!-- MODAL: KONFIRMASI ROLLBACK ARSIP PURNA -->
<div class="modal-overlay" id="rollback-modal" aria-hidden="true" onclick="if (event.target === this) closeRollbackModal();">
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="rollback-modal-title">
        <div class="modal-icon warning">&#9888;</div>
        <h3 class="modal-title" id="rollback-modal-title">Kembalikan dari Arsip Purna?</h3>
        <p class="modal-message" id="rollback-modal-message">
            Kembalikan <b id="rollback-nama"></b> (<span id="rollback-jenis-label"></span>) dari Arsip Purna ke daftar aktif?
        </p>
        <form method="post" action="" id="rollback-form">
            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(AdminAuth::csrfToken(), ENT_QUOTES) ?>">
            <input type="hidden" name="action" value="rollback_archive">
            <input type="hidden" name="jenis" id="rollback-jenis" value="">
            <input type="hidden" name="id" id="rollback-id" value="">
            <div class="modal-actions">
                <button type="button" class="modal-btn secondary" onclick="closeRollbackModal()">Batal</button>
                <button type="submit" class="modal-btn primary">Ya, Kembalikan</button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL: API BOT KEDALUWARSA / ANTREAN PENGIRIMAN -->
<div class="modal-overlay <?= $showBotModal ? 'active' : '' ?>" id="bot-modal" aria-hidden="<?= $showBotModal ? 'false' : 'true' ?>">
    <div class="modal bot-modal" role="dialog" aria-modal="true" aria-labelledby="bot-modal-title">
        <div class="modal-icon warning">&#9888;</div>
        <h3 class="modal-title" id="bot-modal-title">
            <?= !empty($botState['api_invalid']) ? 'API Bot Kedaluwarsa' : 'Antrean Pengiriman Bot' ?>
        </h3>
        <p class="modal-message">
            <?php if (!empty($botState['api_invalid'])): ?>
                API Watobot menolak pengiriman sehingga <b><?= (int)$botPendingCount ?> laporan</b>
                ditahan di antrean. Masukkan API key terbaru agar laporan dapat dikirim ulang.
                Proses submit tetap berjalan; tidak ada laporan yang hilang.
            <?php else: ?>
                Terdapat <b><?= (int)$botPendingCount ?> pesan</b> dalam antrean yang menunggu jadwal
                pengiriman ulang otomatis.
            <?php endif; ?>
        </p>

        <?php if (!empty($botState['last_error'])): ?>
            <p class="bot-hint" style="margin-bottom: 12px; color: #fca5a5;">
                Pesan terakhir dari API: <?= htmlspecialchars((string)$botState['last_error']) ?>
            </p>
        <?php endif; ?>

        <?php if ($botQueueItems !== []): ?>
            <ul class="bot-queue-list">
                <?php foreach (array_slice($botQueueItems, 0, 5) as $item): ?>
                    <li>
                        <div class="bot-queue-item-row">
                            <div class="bot-queue-item-info">
                                <b><?= htmlspecialchars((string)($item['meta']['nama_tim'] ?? $item['report_id'] ?? '-')) ?></b>
                                &bull; <?= htmlspecialchars((string)($item['report_id'] ?? '-')) ?>
                                &bull; percobaan ke-<?= (int)($item['attempts'] ?? 0) ?>
                                <?php if (!empty($item['last_error'])): ?>
                                    <span class="queue-error"><?= htmlspecialchars((string)$item['last_error']) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($item['id'])): ?>
                                <button type="button" class="bot-queue-del-btn" onclick="deleteBotQueueItem(<?= htmlspecialchars(json_encode((string)$item['id']), ENT_QUOTES) ?>, this)">Hapus</button>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($botPendingCount > 5): ?>
                <p class="bot-hint" style="margin-top: -8px;">&hellip; dan <?= (int)($botPendingCount - 5) ?> pesan lainnya.</p>
            <?php endif; ?>
        <?php endif; ?>

        <div class="bot-form-message" id="bot-form-message"></div>

        <form id="bot-api-form" autocomplete="off">
            <?php if (count($allowedBotChannels) > 1): ?>
                <div class="form-group">
                    <label for="bot-channel">Target Bot Gender</label>
                    <select class="form-control" id="bot-channel" name="channel" onchange="onBotChannelChange()">
                        <?php foreach ($allowedBotChannels as $ch): ?>
                            <option value="<?= htmlspecialchars($ch) ?>" <?= $ch === $primaryBotChannel ? 'selected' : '' ?>>
                                Bot <?= htmlspecialchars($botChannels[$ch]['label']) ?> <?= $botChannels[$ch]['enabled'] ? '(Aktif)' : '(Dimatikan)' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php else: ?>
                <input type="hidden" id="bot-channel" name="channel" value="<?= htmlspecialchars($primaryBotChannel) ?>">
                <div class="form-group">
                    <label>Target Bot Gender</label>
                    <div class="bot-hint" style="margin-top: 0; color: #7dd3fc; font-weight: 700;">
                        Bot <?= htmlspecialchars($botChannels[$primaryBotChannel]['label']) ?>
                        (<?= $botChannels[$primaryBotChannel]['enabled'] ? 'Aktif' : 'Dimatikan' ?>)
                    </div>
                </div>
            <?php endif; ?>

            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 8px; margin-bottom: 5px;">
                    <label for="bot-group-id" style="margin-bottom: 0;">ID Grup WhatsApp</label>
                    <a href="<?= htmlspecialchars($basePath) ?>panduan-grup-wa" target="_blank" rel="noopener noreferrer" style="color: #38bdf8; font-size: 0.78rem; text-decoration: none;">Cara Ambil ID Grup &nearr;</a>
                </div>
                <input type="text" class="form-control" id="bot-group-id" name="group_id"
                       value="<?= htmlspecialchars((string)$botChannels[$primaryBotChannel]['group_id']) ?>"
                       placeholder="Contoh: 120363xxxxxxxxxxxx@g.us">
                <div class="bot-hint">Diperoleh dari daftar grup Watobot untuk nomor pengirim kategori ini.</div>
            </div>

            <div class="form-group">
                <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 8px; margin-bottom: 5px;">
                    <label for="bot-api-key" style="margin-bottom: 0;">API Key Watobot Baru</label>
                    <a href="https://watobot.xyz/dashboard/" target="_blank" rel="noopener noreferrer" style="color: #38bdf8; font-size: 0.78rem; text-decoration: none;">Buka Dasbor Watobot &nearr;</a>
                </div>
                <input type="password" class="form-control" id="bot-api-key" name="api_key"
                       placeholder="Tempel API key terbaru di sini (kosongkan jika hanya ubah ID grup)">
                <div class="bot-hint">API Watobot dapat kedaluwarsa setiap jam. Ambil kunci baru di dasbor Watobot, lalu tempel di sini. Kunci diuji ke antrean terlebih dahulu; bila ditolak, kunci lama tetap dipakai dan pesan tidak hilang.</div>
            </div>
            <div class="modal-actions">
                <button type="button" class="modal-btn secondary" onclick="closeBotModal()">Tutup</button>
                <button type="submit" class="modal-btn primary" id="bot-save-btn">Simpan Pengaturan</button>
            </div>
        </form>
    </div>
</div>

<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/searchable-select.js?v=7"></script>
<script src="<?= htmlspecialchars($appBase) ?>public/assets/js/modal.js?v=6"></script>
<script>
const BOT_API_SAVE_URL = <?= json_encode($appBase . 'api?action=bot_save_api') ?>;
const BOT_API_TOGGLE_URL = <?= json_encode($appBase . 'api?action=bot_toggle') ?>;
const BOT_API_CLEAR_URL = <?= json_encode($appBase . 'api?action=bot_clear_queue') ?>;
const BOT_CSRF_TOKEN = <?= json_encode(AdminAuth::csrfToken()) ?>;
const BOT_CHANNELS_DATA = <?= json_encode($botChannels) ?>;

function onBotChannelChange() {
    const channelEl = document.getElementById('bot-channel');
    const groupEl = document.getElementById('bot-group-id');
    if (!channelEl || !groupEl) return;
    const ch = channelEl.value;
    const info = BOT_CHANNELS_DATA[ch] || {};
    groupEl.value = info.group_id || '';
}

function openRollbackModal(jenis, id, nama, jenisLabel) {
    const modal = document.getElementById('rollback-modal');
    if (!modal) return;
    document.getElementById('rollback-jenis').value = jenis || '';
    document.getElementById('rollback-id').value = id || '';
    document.getElementById('rollback-nama').textContent = nama || '-';
    document.getElementById('rollback-jenis-label').textContent = jenisLabel || '';
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
}

function closeRollbackModal() {
    const modal = document.getElementById('rollback-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
}

document.addEventListener('keydown', function (event) {
    if (event.key === 'Escape') {
        closeRollbackModal();
    }
});

function openBotModal(channel) {
    const modal = document.getElementById('bot-modal');
    if (!modal) return;
    const channelEl = document.getElementById('bot-channel');
    if (channel && channelEl && BOT_CHANNELS_DATA[channel]) {
        channelEl.value = channel;
    }
    onBotChannelChange();
    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
}

function closeBotModal() {
    const modal = document.getElementById('bot-modal');
    if (!modal) return;
    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
}

function showBotFormMessage(text, kind) {
    const el = document.getElementById('bot-form-message');
    if (!el) return;
    el.textContent = text || '';
    el.className = 'bot-form-message' + (kind ? ' ' + kind : '');
}

function reloadMaster() {
    // Notifikasi sukses sudah ditampilkan lewat Modal; jangan bawa param
    // `msg` ke URL agar banner tidak muncul/menempel setelah reload.
    const url = new URL(window.location.href);
    url.searchParams.delete('msg');
    url.searchParams.delete('error');
    url.hash = '';
    window.location.replace(url.toString());
}

async function saveBotApi(event) {
    event.preventDefault();
    const channelEl = document.getElementById('bot-channel');
    const groupEl = document.getElementById('bot-group-id');
    const keyInput = document.getElementById('bot-api-key');
    const saveBtn = document.getElementById('bot-save-btn');
    const channel = channelEl ? (channelEl.value || 'ikhwan') : 'ikhwan';
    const groupId = groupEl ? (groupEl.value || '').trim() : '';
    const apiKey = (keyInput.value || '').trim();

    if (!apiKey && !groupId) {
        showBotFormMessage('Isi API key baru atau ID grup WhatsApp terlebih dahulu.', 'error');
        keyInput.focus();
        return;
    }

    saveBtn.disabled = true;
    saveBtn.textContent = 'Menyimpan...';
    showBotFormMessage('Menyimpan pengaturan bot...', 'info');
    if (typeof window.ukmiShowLoadingOverlay === 'function') {
        window.ukmiShowLoadingOverlay('Menyimpan pengaturan bot...');
    }

    try {
        const response = await fetch(BOT_API_SAVE_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': BOT_CSRF_TOKEN },
            body: JSON.stringify({ channel: channel, api_key: apiKey, group_id: groupId })
        });
        const data = await response.json();

        if (!response.ok || !data.success) {
            showBotFormMessage(data.message || 'Gagal menyimpan pengaturan bot.', 'error');
            if (data.data && data.data.key_rejected) {
                keyInput.select();
            }
            return;
        }

        const state = (data.data && data.data.state) || {};
        const pending = (data.data && data.data.pending_count) || 0;
        if (state.api_invalid) {
            showBotFormMessage('Pengaturan tersimpan, tetapi API masih menolak. ' + pending + ' pesan tetap dalam antrean.', 'error');
            return;
        }

        if (typeof window.Modal !== 'undefined') {
            await window.Modal.success(
                data.message || ('Pengaturan bot disimpan' + (pending > 0 ? ', ' + pending + ' pesan masih dijadwalkan ulang.' : '.')),
                'Pengaturan Bot Diperbarui'
            );
        }
        reloadMaster();
    } catch (error) {
        showBotFormMessage('Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.', 'error');
    } finally {
        if (typeof window.ukmiHideLoadingOverlay === 'function') {
            window.ukmiHideLoadingOverlay();
        }
        saveBtn.disabled = false;
        saveBtn.textContent = 'Simpan Pengaturan';
    }
}

async function toggleBotFeature(channel, enabled, btn) {
    if (btn) btn.disabled = true;
    if (typeof window.ukmiShowLoadingOverlay === 'function') {
        window.ukmiShowLoadingOverlay(enabled ? 'Mengaktifkan fitur bot...' : 'Mematikan fitur bot...');
    }
    try {
        const response = await fetch(BOT_API_TOGGLE_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': BOT_CSRF_TOKEN },
            body: JSON.stringify({ channel: channel, enabled: !!enabled })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            if (btn && typeof btn.checked === 'boolean') btn.checked = !enabled;
            if (typeof window.Modal !== 'undefined') {
                await window.Modal.error(data.message || 'Gagal mengubah status bot.', 'Gagal');
            }
            return;
        }
        if (btn) btn.dataset.serverEnabled = enabled ? '1' : '0';
        if (typeof window.Modal !== 'undefined') {
            await window.Modal.success(data.message || 'Status bot diperbarui.', 'Berhasil');
        }
        reloadMaster();
    } catch (error) {
        if (btn && typeof btn.checked === 'boolean') btn.checked = !enabled;
        if (typeof window.Modal !== 'undefined') {
            await window.Modal.error('Tidak dapat menghubungi server.', 'Gagal');
        }
    } finally {
        if (typeof window.ukmiHideLoadingOverlay === 'function') {
            window.ukmiHideLoadingOverlay();
        }
        if (btn) btn.disabled = false;
    }
}

function syncBotSwitchStates() {
    document.querySelectorAll('.bot-switch input[data-server-enabled]').forEach(function (input) {
        input.checked = input.dataset.serverEnabled === '1';
    });
}

window.addEventListener('DOMContentLoaded', syncBotSwitchStates);
window.addEventListener('pageshow', function (event) {
    if (event.persisted) {
        window.location.reload();
        return;
    }
    syncBotSwitchStates();
});

async function deleteBotQueueItem(itemId, btn) {
    if (typeof window.Modal === 'undefined' || typeof window.Modal.confirm !== 'function') {
        return;
    }
    const confirmed = await window.Modal.confirm('Hapus item ini dari antrean pengiriman bot?', 'Hapus Item Antrean');
    if (!confirmed) return;

    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Menghapus...';
    }
    showBotFormMessage('Menghapus item dari antrean...', 'info');
    if (typeof window.ukmiShowLoadingOverlay === 'function') {
        window.ukmiShowLoadingOverlay('Menghapus item antrean...');
    }

    try {
        const response = await fetch(BOT_API_CLEAR_URL, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': BOT_CSRF_TOKEN },
            body: JSON.stringify({ id: itemId, _csrf: BOT_CSRF_TOKEN })
        });
        const data = await response.json();
        if (!response.ok || !data.success) {
            showBotFormMessage(data.message || 'Gagal menghapus item antrean.', 'error');
            return;
        }
        if (typeof window.Modal !== 'undefined') {
            await window.Modal.success(data.message || 'Item antrean berhasil dihapus.', 'Item Dihapus');
        }
        reloadMaster();
    } catch (error) {
        showBotFormMessage('Tidak dapat menghubungi server. Periksa koneksi lalu coba lagi.', 'error');
    } finally {
        if (typeof window.ukmiHideLoadingOverlay === 'function') {
            window.ukmiHideLoadingOverlay();
        }
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Hapus';
        }
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const botForm = document.getElementById('bot-api-form');
    if (botForm) botForm.addEventListener('submit', saveBotApi);

    const botModal = document.getElementById('bot-modal');
    if (botModal) {
        botModal.addEventListener('click', (event) => {
            if (event.target === botModal) closeBotModal();
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && botModal.classList.contains('active')) closeBotModal();
        });
    }

    // Hapus param msg/error dari URL agar banner tidak muncul lagi saat refresh,
    // lalu sembunyikan banner otomatis setelah beberapa detik.
    const cleanUrl = new URL(window.location.href);
    let urlChanged = false;
    ['msg', 'error'].forEach((key) => {
        if (cleanUrl.searchParams.has(key)) {
            cleanUrl.searchParams.delete(key);
            urlChanged = true;
        }
    });
    if (urlChanged && history.replaceState) {
        history.replaceState(null, '', cleanUrl.pathname + cleanUrl.search + cleanUrl.hash);
    }

    document.querySelectorAll('[data-flash]').forEach((el) => {
        setTimeout(() => {
            el.classList.add('hide');
            setTimeout(() => el.remove(), 400);
        }, 5000);
    });
});

function copyDaftarLink(url, btn) {
    const done = () => {
        const oldHtml = btn.innerHTML;
        const oldTitle = btn.getAttribute('title') || '';
        btn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
        btn.setAttribute('title', 'Link Disalin');
        setTimeout(() => {
            btn.innerHTML = oldHtml;
            btn.setAttribute('title', oldTitle);
        }, 1600);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(url).then(done).catch(() => {});
    } else {
        const tmp = document.createElement('input');
        tmp.value = url;
        document.body.appendChild(tmp);
        tmp.select();
        try { document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(tmp);
        done();
    }
}

function switchTab(tabId, btn) {
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    document.querySelectorAll('.tab-btn').forEach(b => {
        b.classList.remove('active');
        b.setAttribute('aria-selected', 'false');
    });
    document.getElementById(tabId).classList.add('active');
    btn.classList.add('active');
    btn.setAttribute('aria-selected', 'true');
    if (history.replaceState) history.replaceState(null, '', '#' + tabId);
    if (typeof window.recalcAllPaginatedCards === 'function') {
        window.recalcAllPaginatedCards();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const tabListEl = document.querySelector('.tabs[role="tablist"]');
    if (tabListEl) {
        tabListEl.addEventListener('keydown', (e) => {
            const target = e.target && e.target.closest ? e.target.closest('.tab-btn') : null;
            if (!target) return;
            const buttons = Array.from(tabListEl.querySelectorAll('.tab-btn'));
            const idx = buttons.indexOf(target);
            if (idx === -1) return;

            let nextIdx = -1;
            if (e.key === 'Tab' && !e.shiftKey) {
                if (idx < buttons.length - 1) {
                    nextIdx = idx + 1;
                }
            } else if (e.key === 'Tab' && e.shiftKey) {
                if (idx > 0) {
                    nextIdx = idx - 1;
                }
            } else if (e.key === 'ArrowRight') {
                nextIdx = (idx + 1) % buttons.length;
            } else if (e.key === 'ArrowLeft') {
                nextIdx = (idx - 1 + buttons.length) % buttons.length;
            } else if (e.key === 'Home') {
                nextIdx = 0;
            } else if (e.key === 'End') {
                nextIdx = buttons.length - 1;
            }

            if (nextIdx !== -1 && buttons[nextIdx]) {
                e.preventDefault();
                buttons[nextIdx].focus();
                buttons[nextIdx].click();
            }
        });
    }
});

// Inisialisasi Pencarian & Pagination untuk semua card yang memiliki judul "Daftar"
document.addEventListener('DOMContentLoaded', () => {
    const mobileMenuBtn = document.getElementById('mobile-menu-btn');
    const mobileMenuDrawer = document.getElementById('mobile-menu-drawer');
    const mobileDrawerClose = document.getElementById('mobile-drawer-close');
    const setMobileDrawerOpen = (open) => {
        if (!mobileMenuDrawer || !mobileMenuBtn) return;
        mobileMenuDrawer.classList.toggle('active', open);
        mobileMenuDrawer.setAttribute('aria-hidden', open ? 'false' : 'true');
        mobileMenuBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
    };
    if (mobileMenuBtn && mobileMenuDrawer) {
        mobileMenuBtn.addEventListener('click', () => setMobileDrawerOpen(true));
        if (mobileDrawerClose) {
            mobileDrawerClose.addEventListener('click', () => setMobileDrawerOpen(false));
        }
        mobileMenuDrawer.addEventListener('click', (e) => {
            if (e.target === mobileMenuDrawer) setMobileDrawerOpen(false);
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && mobileMenuDrawer.classList.contains('active')) {
                setMobileDrawerOpen(false);
            }
        });
    }

    const mobilePendaftarIndicator = document.getElementById('mobile-pendaftar-indicator');
    const tabsContainer = document.querySelector('.master-nav-row .tabs');
    const pendaftarTabBtn = document.querySelector('.tab-btn[onclick*="tab-pendaftar"]');
    const updatePendaftarIndicatorVisibility = () => {
        if (!mobilePendaftarIndicator || !tabsContainer || !pendaftarTabBtn) return;
        const tabsRect = tabsContainer.getBoundingClientRect();
        const btnRect = pendaftarTabBtn.getBoundingClientRect();
        const isVisible = btnRect.left < tabsRect.right - 24 && btnRect.right > tabsRect.left;
        mobilePendaftarIndicator.classList.toggle('is-hidden', isVisible);
    };
    if (mobilePendaftarIndicator) {
        mobilePendaftarIndicator.addEventListener('click', () => {
            if (pendaftarTabBtn) {
                switchTab('tab-pendaftar', pendaftarTabBtn);
                pendaftarTabBtn.scrollIntoView({ behavior: 'smooth', inline: 'center', block: 'nearest' });
            }
        });
        if (tabsContainer) {
            tabsContainer.addEventListener('scroll', updatePendaftarIndicatorVisibility, { passive: true });
        }
        window.addEventListener('resize', updatePendaftarIndicatorVisibility);
        updatePendaftarIndicatorVisibility();
    }

    // Searchable select untuk filter rekap laporan
    document.querySelectorAll('select[data-searchable]').forEach(select => initSearchableSelect(select));

    // Filter Kelola Laporan langsung diterapkan saat pilihan berubah (tanpa tombol Terapkan).
    const laporanFilterForm = document.getElementById('laporan-filter-form');
    if (laporanFilterForm) {
        laporanFilterForm.addEventListener('change', () => laporanFilterForm.submit());
    }

    // Mode tampilan Daftar Laporan Masuk: Semua vs Per Tim (tab horizontal)
    const laporanListCard = document.getElementById('laporanListCard');
    if (laporanListCard) {
        const modeBtns = laporanListCard.querySelectorAll('[data-laporan-mode]');
        const flatView = laporanListCard.querySelector('#laporanFlatView');
        const byTeamView = document.getElementById('laporanByTeamView');
        const teamTabsWrap = document.getElementById('laporanTeamTabs');
        const teamSearchInput = laporanListCard.querySelector('.table-search-input');
        const MODE_KEY = 'mai_laporan_view_mode';

        const applyLaporanMode = (mode) => {
            const isByTeam = mode === 'by_team';
            modeBtns.forEach(btn => {
                btn.classList.toggle('active', btn.dataset.laporanMode === (isByTeam ? 'by_team' : 'all'));
            });
            if (flatView) flatView.style.display = isByTeam ? 'none' : '';
            if (byTeamView) byTeamView.style.display = isByTeam ? '' : 'none';
            const paginationEl = laporanListCard.querySelector('.pagination-container');
            if (paginationEl) paginationEl.style.display = isByTeam ? 'none' : '';
            try { localStorage.setItem(MODE_KEY, isByTeam ? 'by_team' : 'all'); } catch (_) {}
            if (!isByTeam && typeof window.recalcAllPaginatedCards === 'function') {
                window.recalcAllPaginatedCards();
            }
        };

        modeBtns.forEach(btn => {
            btn.addEventListener('click', () => applyLaporanMode(btn.dataset.laporanMode || 'all'));
        });

        let savedMode = 'all';
        try { savedMode = localStorage.getItem(MODE_KEY) || 'all'; } catch (_) {}
        applyLaporanMode(savedMode === 'by_team' ? 'by_team' : 'all');

        if (teamTabsWrap) {
            const teamTabs = teamTabsWrap.querySelectorAll('.laporan-team-tab');
            const teamPanels = byTeamView ? byTeamView.querySelectorAll('.laporan-team-panel') : [];
            let dragMoved = false;

            teamTabs.forEach(tab => {
                tab.addEventListener('click', (e) => {
                    if (dragMoved) {
                        e.preventDefault();
                        dragMoved = false;
                        return;
                    }
                    const targetId = tab.dataset.teamPanel;
                    teamTabs.forEach(t => {
                        const active = t === tab;
                        t.classList.toggle('active', active);
                        t.setAttribute('aria-selected', active ? 'true' : 'false');
                    });
                    teamPanels.forEach(p => p.classList.toggle('active', p.id === targetId));
                    tab.scrollIntoView({ behavior: 'smooth', inline: 'nearest', block: 'nearest' });
                });
            });

            // Geser horizontal dengan mouse drag
            let isDown = false;
            let startX = 0;
            let scrollStart = 0;
            teamTabsWrap.addEventListener('mousedown', (e) => {
                isDown = true;
                dragMoved = false;
                startX = e.pageX - teamTabsWrap.offsetLeft;
                scrollStart = teamTabsWrap.scrollLeft;
                teamTabsWrap.classList.add('is-dragging');
            });
            window.addEventListener('mouseup', () => {
                isDown = false;
                teamTabsWrap.classList.remove('is-dragging');
            });
            teamTabsWrap.addEventListener('mousemove', (e) => {
                if (!isDown) return;
                const x = e.pageX - teamTabsWrap.offsetLeft;
                const walk = x - startX;
                if (Math.abs(walk) > 5) dragMoved = true;
                teamTabsWrap.scrollLeft = scrollStart - walk;
            });

            // Geser horizontal dengan mouse wheel
            teamTabsWrap.addEventListener('wheel', (e) => {
                if (teamTabsWrap.scrollWidth > teamTabsWrap.clientWidth && Math.abs(e.deltaY) > Math.abs(e.deltaX)) {
                    e.preventDefault();
                    teamTabsWrap.scrollLeft += e.deltaY;
                }
            }, { passive: false });
        }

        if (teamSearchInput && byTeamView) {
            teamSearchInput.addEventListener('input', () => {
                const q = (teamSearchInput.value || '').trim().toLowerCase();
                byTeamView.querySelectorAll('tbody tr').forEach(tr => {
                    const text = (tr.textContent + ' ' + (tr.dataset.teamName || '')).toLowerCase();
                    tr.style.display = (q === '' || text.includes(q)) ? '' : 'none';
                });
            });
        }
    }

    // Buka tab sesuai hash (mis. kembali dari subhalaman pengaturan)
    const hashTab = location.hash.replace('#', '');
    if (hashTab) {
        const target = document.getElementById(hashTab);
        if (target && target.classList.contains('tab-content')) {
            document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
            document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
            target.classList.add('active');
            const btn = document.querySelector('.tab-btn[onclick*="' + hashTab + '"]');
            if (btn) btn.classList.add('active');
        }
    }

    const paginatedRecalcFns = [];
    window.recalcAllPaginatedCards = () => {
        paginatedRecalcFns.forEach(fn => fn());
    };

    function computeAutoPageSize(card, tbody, allRows) {
        const isDesktop = window.innerWidth >= 1024;
        const firstVisibleRow = allRows.find(r => r.offsetHeight > 0);
        const rowHeight = firstVisibleRow ? Math.max(48, firstVisibleRow.offsetHeight) : 64;
        let tbodyTop = tbody.getBoundingClientRect().top;
        if (tbodyTop <= 0) {
            const tabsEl = document.querySelector('.tabs');
            tbodyTop = tabsEl ? (tabsEl.getBoundingClientRect().bottom + 130) : 280;
        }
        const availableHeight = window.innerHeight - tbodyTop - 78 - 24;
        const autoCount = Math.floor(availableHeight / rowHeight);
        return isDesktop ? Math.max(2, Math.min(15, autoCount)) : Math.max(3, Math.min(8, autoCount));
    }

    document.querySelectorAll('.card-paginated').forEach(card => {
        const tbody = card.querySelector('.paginated-tbody');
        const searchInput = card.querySelector('.table-search-input');
        if (!tbody) return;

        const allRows = Array.from(tbody.querySelectorAll('tr'));
        let filteredRows = [...allRows];
        let pageSize = computeAutoPageSize(card, tbody, allRows);
        let totalPages = Math.ceil(filteredRows.length / pageSize) || 1;
        let currentPage = 1;

        // Container pagination
        const paginationContainer = document.createElement('div');
        paginationContainer.className = 'pagination-container';

        const infoSpan = document.createElement('div');
        infoSpan.className = 'pagination-info';

        const controlsDiv = document.createElement('div');
        controlsDiv.className = 'pagination-controls';

        paginationContainer.appendChild(infoSpan);
        paginationContainer.appendChild(controlsDiv);
        card.appendChild(paginationContainer);

        function updatePagination() {
            pageSize = computeAutoPageSize(card, tbody, allRows);
            totalPages = Math.ceil(filteredRows.length / pageSize) || 1;
            if (currentPage > totalPages) currentPage = 1;
            renderPage(currentPage);
        }

        paginatedRecalcFns.push(updatePagination);

        function renderPage(page) {
            currentPage = page;
            const start = (page - 1) * pageSize;
            const end = start + pageSize;

            allRows.forEach(row => row.style.display = 'none');
            filteredRows.forEach((row, idx) => {
                row.style.display = (idx >= start && idx < end) ? '' : 'none';
            });

            const total = filteredRows.length;
            const showingStart = total === 0 ? 0 : start + 1;
            const showingEnd = Math.min(end, total);
            infoSpan.textContent = `Menampilkan ${showingStart}-${showingEnd} dari ${total} data (Halaman ${currentPage}/${totalPages})`;

            renderControls();
        }

        function buildPaginationItems(current, total, maxSlots) {
            if (total <= maxSlots) {
                return Array.from({ length: total }, (_, idx) => idx + 1);
            }
            if (maxSlots <= 1) {
                return [current];
            }
            if (maxSlots === 2) {
                return current > 1 ? ['...', current] : [current, '...'];
            }
            if (maxSlots === 3) {
                if (current === 1 || current === total) {
                    return [1, '...', total];
                }
                return ['...', current, '...'];
            }
            if (maxSlots === 4) {
                if (current <= 2) return [1, 2, '...', total];
                if (current >= total - 1) return [1, '...', total - 1, total];
                return [1, '...', current, '...'];
            }

            if (current <= maxSlots - 2) {
                const items = [];
                for (let i = 1; i <= maxSlots - 2; i++) items.push(i);
                items.push('...', total);
                return items;
            }
            if (current >= total - (maxSlots - 3)) {
                const items = [1, '...'];
                for (let i = total - (maxSlots - 3); i <= total; i++) items.push(i);
                return items;
            }

            const innerCount = maxSlots - 4;
            const half = Math.floor(innerCount / 2);
            let start = current - half;
            let end = start + innerCount - 1;
            if (start < 2) {
                start = 2;
                end = start + innerCount - 1;
            }
            if (end > total - 1) {
                end = total - 1;
                start = end - innerCount + 1;
            }
            const items = [1, '...'];
            for (let i = start; i <= end; i++) items.push(i);
            items.push('...', total);
            return items;
        }

        function getAvailableControlsWidth() {
            const containerWidth = paginationContainer.clientWidth;
            if (containerWidth <= 0) {
                return Math.max(200, (card.clientWidth || window.innerWidth) - 48);
            }
            const infoWidth = infoSpan.offsetWidth || 0;
            if (containerWidth - infoWidth - 16 >= 320) {
                return containerWidth - infoWidth - 16;
            }
            return containerWidth;
        }

        function renderControlsWithSlots(maxSlots) {
            controlsDiv.replaceChildren();

            // Tombol Prev
            const prevBtn = document.createElement('button');
            prevBtn.className = 'page-nav-btn';
            prevBtn.textContent = '« Prev';
            prevBtn.disabled = (currentPage === 1);
            prevBtn.addEventListener('click', () => {
                if (currentPage > 1) renderPage(currentPage - 1);
            });
            controlsDiv.appendChild(prevBtn);

            // Tombol nomor halaman & ellipsis
            const items = buildPaginationItems(currentPage, totalPages, maxSlots);
            items.forEach(item => {
                if (item === '...') {
                    const ellipsis = document.createElement('span');
                    ellipsis.className = 'page-nav-ellipsis';
                    ellipsis.textContent = '...';
                    ellipsis.setAttribute('aria-hidden', 'true');
                    controlsDiv.appendChild(ellipsis);
                } else {
                    const numBtn = document.createElement('button');
                    numBtn.className = 'page-nav-btn' + (item === currentPage ? ' active' : '');
                    numBtn.textContent = item;
                    numBtn.addEventListener('click', () => renderPage(item));
                    controlsDiv.appendChild(numBtn);
                }
            });

            // Tombol Next
            const nextBtn = document.createElement('button');
            nextBtn.className = 'page-nav-btn';
            nextBtn.textContent = 'Next »';
            nextBtn.disabled = (currentPage === totalPages || totalPages === 0);
            nextBtn.addEventListener('click', () => {
                if (currentPage < totalPages) renderPage(currentPage + 1);
            });
            controlsDiv.appendChild(nextBtn);
        }

        function renderControls() {
            const availableWidth = getAvailableControlsWidth();
            let maxSlots = Math.max(1, Math.min(totalPages, Math.floor((availableWidth - 148) / 42)));
            renderControlsWithSlots(maxSlots);

            while (availableWidth > 0 && controlsDiv.scrollWidth > availableWidth && maxSlots > 1) {
                maxSlots -= 1;
                renderControlsWithSlots(maxSlots);
            }
        }

        // Event listener kolom pencarian
        if (searchInput) {
            searchInput.addEventListener('input', (e) => {
                const keyword = e.target.value.toLowerCase().trim();
                filteredRows = allRows.filter(row => {
                    const text = row.innerText.toLowerCase();
                    return text.includes(keyword);
                });
                updatePagination();
            });
        }

        updatePagination();
    });

    let resizeTimer = null;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            if (typeof window.recalcAllPaginatedCards === 'function') {
                window.recalcAllPaginatedCards();
            }
        }, 120);
    });

    document.querySelectorAll('.reset-system-status-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const btn = form.querySelector('button[type="submit"]');
            const targetName = btn ? (btn.getAttribute('data-target-name') || 'data ini') : 'data ini';
            if (typeof window.Modal !== 'undefined' && typeof window.Modal.confirm === 'function') {
                const confirmed = await window.Modal.confirm(
                    'Hapus flag manual untuk ' + targetName + ' dan biarkan sistem menentukan ulang status yang sebenarnya?',
                    'Kembalikan ke Sistem'
                );
                if (!confirmed) return;
            }
            form.submit();
        });
    });

    document.querySelectorAll('.dismiss-warning-form').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const btn = form.querySelector('button[type="submit"]');
            const targetName = btn ? (btn.getAttribute('data-target-name') || 'data ini') : 'data ini';
            if (typeof window.Modal !== 'undefined' && typeof window.Modal.confirm === 'function') {
                const confirmed = await window.Modal.confirm(
                    'Sembunyikan notifikasi untuk ' + targetName + ' selama 7 hari?',
                    'Dismiss Notifikasi'
                );
                if (!confirmed) return;
            }
            form.submit();
        });
    });

    if (window.WaCopyHelper) {
        window.WaCopyHelper.upgradeDesktopLinks();
    }

    (function initWarningSummaryOverlay() {
        const card = document.getElementById('warning-summary-card');
        const minimizeBtn = document.getElementById('warning-summary-minimize-btn');
        const balloon = document.getElementById('warning-summary-balloon');
        if (!card || !minimizeBtn || !balloon) return;

        const STORAGE_MIN_KEY = 'mai_master_warning_minimized';
        const STORAGE_POS_KEY = 'mai_master_warning_balloon_pos';

        const clampBalloonPosition = (x, y) => {
            const rect = balloon.getBoundingClientRect();
            const width = rect.width || 64;
            const height = rect.height || 56;
            const maxLeft = Math.max(8, window.innerWidth - width - 8);
            const maxTop = Math.max(8, window.innerHeight - height - 8);
            const clampedX = Math.min(Math.max(8, x), maxLeft);
            const clampedY = Math.min(Math.max(8, y), maxTop);
            balloon.style.left = clampedX + 'px';
            balloon.style.top = clampedY + 'px';
            balloon.style.right = 'auto';
            balloon.style.bottom = 'auto';
            return { x: clampedX, y: clampedY };
        };

        const restoreSavedPosition = () => {
            try {
                const raw = localStorage.getItem(STORAGE_POS_KEY);
                if (!raw) return;
                const pos = JSON.parse(raw);
                if (pos && typeof pos.x === 'number' && typeof pos.y === 'number') {
                    clampBalloonPosition(pos.x, pos.y);
                }
            } catch (_) {}
        };

        const setMinimized = (minimized) => {
            card.hidden = minimized;
            balloon.hidden = !minimized;
            try {
                localStorage.setItem(STORAGE_MIN_KEY, minimized ? '1' : '0');
            } catch (_) {}
            if (minimized) {
                restoreSavedPosition();
            }
            if (typeof window.recalcAllPaginatedCards === 'function') {
                requestAnimationFrame(() => {
                    window.recalcAllPaginatedCards();
                });
            }
        };

        minimizeBtn.addEventListener('click', () => {
            setMinimized(true);
        });

        let activePointerId = null;
        let startX = 0;
        let startY = 0;
        let startLeft = 0;
        let startTop = 0;
        let hasDragged = false;
        let suppressNextClick = false;

        balloon.addEventListener('pointerdown', (e) => {
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            const rect = balloon.getBoundingClientRect();
            activePointerId = e.pointerId;
            startX = e.clientX;
            startY = e.clientY;
            startLeft = rect.left;
            startTop = rect.top;
            hasDragged = false;
            try {
                balloon.setPointerCapture(e.pointerId);
            } catch (_) {}
        });

        balloon.addEventListener('pointermove', (e) => {
            if (activePointerId !== e.pointerId) return;
            const dx = e.clientX - startX;
            const dy = e.clientY - startY;
            if (!hasDragged && Math.hypot(dx, dy) > 6) {
                hasDragged = true;
                balloon.classList.add('is-dragging');
            }
            if (hasDragged) {
                clampBalloonPosition(startLeft + dx, startTop + dy);
            }
        });

        const endDrag = (e) => {
            if (activePointerId !== e.pointerId) return;
            try {
                balloon.releasePointerCapture(e.pointerId);
            } catch (_) {}
            balloon.classList.remove('is-dragging');
            if (hasDragged) {
                const rect = balloon.getBoundingClientRect();
                const saved = clampBalloonPosition(rect.left, rect.top);
                try {
                    localStorage.setItem(STORAGE_POS_KEY, JSON.stringify(saved));
                } catch (_) {}
                suppressNextClick = true;
            }
            activePointerId = null;
            hasDragged = false;
        };

        balloon.addEventListener('pointerup', endDrag);
        balloon.addEventListener('pointercancel', endDrag);

        balloon.addEventListener('click', () => {
            if (suppressNextClick) {
                suppressNextClick = false;
                return;
            }
            setMinimized(false);
            if (typeof card.scrollIntoView === 'function') {
                card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        });

        window.addEventListener('resize', () => {
            if (!balloon.hidden && balloon.style.left) {
                const currentX = parseFloat(balloon.style.left);
                const currentY = parseFloat(balloon.style.top);
                if (!Number.isNaN(currentX) && !Number.isNaN(currentY)) {
                    clampBalloonPosition(currentX, currentY);
                }
            }
        });

        try {
            if (localStorage.getItem(STORAGE_MIN_KEY) === '1') {
                setMinimized(true);
            }
        } catch (_) {}
    })();

});
<?php if ($botPendingCount > 0): ?>
window.addEventListener('load', () => {
    fetch('<?= htmlspecialchars($appBase . 'api', ENT_QUOTES, 'UTF-8') ?>', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'bot_process_queue',
            _csrf: <?= json_encode(AdminAuth::csrfToken(), JSON_UNESCAPED_UNICODE) ?>,
            force: false,
            limit: 1
        })
    }).catch(() => {});
});
<?php endif; ?>
</script>

</body>
</html>
