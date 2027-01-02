<?php
/**
 * master/laporan.php — Kelola Satu Laporan Mentoring (per laporan)
 * Admin dapat melihat rincian, memperbarui isi laporan, mengirim ulang ke
 * grup WhatsApp, dan menghapus laporan beserta objek S3-nya.
 */

declare(strict_types=1);

require_once __DIR__ . '/../bootstrap.php';

use Mentoring\AdminAuth;
use Mentoring\Config;
use Mentoring\ImageProcessor;
use Mentoring\MasterData;
use Mentoring\ReportRepository;
use Mentoring\Storage;
use Mentoring\Watobot;
use Mentoring\BotQueue;

AdminAuth::guard();
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    AdminAuth::csrfToken();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
}

$basePath = mentoring_base_path(__DIR__);
$appBase = mentoring_base_path(dirname(__DIR__));
$listUrl = $basePath . '?tab=tab-laporan';
$reportId = trim((string)($_POST['id'] ?? $_GET['id'] ?? ''));

if ($reportId === '' || !Storage::findPointer('laporan', $reportId)) {
    header('Location: ' . $basePath . '?error=report_notfound&tab=tab-laporan', true, 303);
    exit;
}

$detailUrl = static function (string $msg = '', string $error = '') use ($basePath, $reportId): string {
    $url = $basePath . 'laporan?id=' . urlencode($reportId);
    if ($msg !== '') {
        $url .= '&msg=' . urlencode($msg);
    }
    if ($error !== '') {
        $url .= '&error=' . urlencode($error);
    }
    return $url;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string)($_POST['action'] ?? '') === 'delete') {
    if (!AdminAuth::verifyCsrfToken()) {
        ukmi_respond_error(403, false, [
            'headline' => 'Token CSRF Tidak Valid',
            'message' => 'Token CSRF tidak valid atau sesi kedaluwarsa (403)',
            'subdesc' => 'Muat ulang halaman Data Master lalu coba kirim ulang formulir.',
            'actions' => [['label' => '← Kembali ke Data Master', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
        ]);
    }
    $deleted = ReportRepository::delete($reportId);
    if (!$deleted) {
        header('Location: ' . $detailUrl('', 'delete_failed'), true, 303);
        exit;
    }
    BotQueue::removeByReportId($reportId);
    header('Location: ' . $basePath . '?msg=report_deleted&tab=tab-laporan', true, 303);
    exit;
}

$report = ReportRepository::load($reportId);
if ($report === null) {
    header('Location: ' . $basePath . '?error=report_notfound&tab=tab-laporan', true, 303);
    exit;
}

$roleGenderLabel = AdminAuth::allowedGenderLabel();
if ($roleGenderLabel !== null) {
    $teamGenders = ReportRepository::teamGenderMap();
    $reportGender = $teamGenders['tim:' . ($report['tim_id'] ?? '')]
        ?? $teamGenders['nama:' . ($report['nama_tim'] ?? '')]
        ?? '';
    if ($reportGender !== $roleGenderLabel) {
        header('Location: ' . $basePath . '?error=report_notfound&tab=tab-laporan', true, 303);
        exit;
    }
}

/**
 * Cari tim dari master data berdasarkan tim_id laporan, atau nama tim sebagai fallback.
 */
$teams = MasterData::getTeamsWithDetails();
$team = null;
foreach ($teams as $candidate) {
    if (($report['tim_id'] ?? '') !== '' && $candidate['id'] === $report['tim_id']) {
        $team = $candidate;
        break;
    }
}
if ($team === null) {
    foreach ($teams as $candidate) {
        if (($candidate['nama_tim'] ?? '') === ($report['nama_tim'] ?? '')) {
            $team = $candidate;
            break;
        }
    }
}

/**
 * Daftar anggota untuk presensi: mentee tim saat ini + nama yang sudah tercatat
 * di laporan (agar mentee lama/keluar tetap bisa dikelola).
 */
$attendanceMembers = [];
$seenNames = [];
$reportIzinNotes = is_array($report['izin_keterangan'] ?? null) ? $report['izin_keterangan'] : [];
$reportIzinNotesByKey = [];
foreach ($reportIzinNotes as $noteName => $noteValue) {
    $noteKey = mb_strtolower(trim((string)$noteName));
    if ($noteKey !== '') {
        $reportIzinNotesByKey[$noteKey] = trim((string)$noteValue);
    }
}
$reportTidakJelasSet = [];
foreach (($report['tidak_jelas_kabarnya'] ?? []) as $tjName) {
    $tjNorm = mb_strtolower(trim((string)$tjName));
    if ($tjNorm !== '') {
        $reportTidakJelasSet[$tjNorm] = true;
    }
}
$addMember = static function (string $key, string $name, string $meta, string $current, string $menteeId = '', bool $tidakJelas = false) use (&$attendanceMembers, &$seenNames, $reportIzinNotesByKey): void {
    $normalized = mb_strtolower(trim($name));
    if ($normalized === '' || isset($seenNames[$normalized])) {
        return;
    }
    $seenNames[$normalized] = true;
    $attendanceMembers[] = [
        'key' => $key,
        'mentee_id' => $menteeId,
        'name' => $name,
        'meta' => $meta,
        'current' => $current,
        'tidak_jelas' => $tidakJelas,
        'note' => $reportIzinNotesByKey[$normalized] ?? '',
    ];
};

foreach ($team['mentees'] ?? [] as $mentee) {
    $menteeName = (string)($mentee['nama_lengkap'] ?? '');
    $menteeId = (string)($mentee['id'] ?? '');
    $current = 'Tidak tercatat';
    foreach (['hadir', 'izin', 'absen'] as $statusKey) {
        foreach (($report[$statusKey] ?? []) as $name) {
            if (mb_strtolower(trim((string)$name)) === mb_strtolower(trim($menteeName))) {
                $current = ucfirst($statusKey);
                break 2;
            }
        }
    }
    $normName = mb_strtolower(trim($menteeName));
    $isTidakJelas = isset($reportTidakJelasSet[$normName])
        || ($current === 'Absen' && !empty($mentee['tidak_jelas_kabarnya']) && (empty($mentee['tidak_jelas_report_id']) || (string)$mentee['tidak_jelas_report_id'] === $reportId));
    $meta = trim((string)($mentee['nim'] ?? '') . ' • ' . (string)($mentee['kelas_tampil'] ?? $mentee['kelas'] ?? ''), ' •');
    $addMember('m:' . ($menteeId !== '' ? $menteeId : $menteeName), $menteeName, $meta, $current, $menteeId, $isTidakJelas);
}

$extraIndex = 0;
foreach (['hadir', 'izin', 'absen'] as $statusKey) {
    foreach (($report[$statusKey] ?? []) as $name) {
        $normalized = mb_strtolower(trim((string)$name));
        if ($normalized === '' || isset($seenNames[$normalized])) {
            continue;
        }
        $addMember('x:' . $extraIndex, (string)$name, 'Di luar daftar tim saat ini', ucfirst($statusKey));
        $extraIndex++;
    }
}

$splitNames = static function (string $raw): array {
    $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
    $names = [];
    foreach ($lines as $line) {
        $name = trim($line);
        if ($name !== '') {
            $names[] = $name;
        }
    }
    return $names;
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
    $oldReportSnapshot = $report;

    if ($action === 'resend') {
        $botChannel = Watobot::resolveChannelForTeam((string)($report['tim_id'] ?? ''), (string)($report['nama_tim'] ?? ''));
        if (!Watobot::isEnabled($botChannel)) {
            header('Location: ' . $detailUrl('', 'bot_disabled'), true, 303);
            exit;
        }
        $message = Watobot::buildMessageText($report);
        $result = Watobot::sendReport($message, [], $botChannel);
        if (empty($result['success'])) {
            BotQueue::enqueue($reportId, $message, [
                'nama_tim' => (string)($report['nama_tim'] ?? ''),
                'tanggal' => (string)($report['tanggal'] ?? ''),
            ], $botChannel);
            if (!empty($result['api_invalid'])) {
                BotQueue::markApiInvalid(
                    (string)($result['failure_reason'] ?? 'API bot kedaluwarsa'),
                    (int)($result['http_code'] ?? 0),
                    $botChannel
                );
            }
        }
        header('Location: ' . $detailUrl($result['success'] ? 'sent' : 'send_queued'), true, 303);
        exit;
    }

    if ($action === 'process_ai_notes') {
        $rawAiResponse = (string)($_POST['ai_response'] ?? '');
        $parsed = ReportRepository::parseAiNotesResponse($rawAiResponse, $reportId);
        if (empty($parsed['ok'])) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                @session_start();
            }
            $_SESSION['ai_notes_error'] = (string)($parsed['error'] ?? 'Format respon AI tidak valid.');
            header('Location: ' . $detailUrl('', 'ai_invalid'), true, 303);
            exit;
        }
        $report['catatan_terolah'] = $parsed['data'];
        $report['updated_at'] = date('c');
        $report = ReportRepository::appendEditHistory($oldReportSnapshot, $report, [
            'entity_type' => 'admin',
            'entity_id' => 'admin',
            'name' => 'Admin',
        ]);
        if (!ReportRepository::save($report)) {
            header('Location: ' . $detailUrl('', 'simpan'), true, 303);
            exit;
        }
        header('Location: ' . $detailUrl('ai_processed'), true, 303);
        exit;
    }

    if ($action === 'clear_ai_notes') {
        unset($report['catatan_terolah']);
        $report['updated_at'] = date('c');
        $report = ReportRepository::appendEditHistory($oldReportSnapshot, $report, [
            'entity_type' => 'admin',
            'entity_id' => 'admin',
            'name' => 'Admin',
        ]);
        if (!ReportRepository::save($report)) {
            header('Location: ' . $detailUrl('', 'simpan'), true, 303);
            exit;
        }
        header('Location: ' . $detailUrl('ai_cleared'), true, 303);
        exit;
    }

    if ($action === 'restore_doc_version') {
        $historyIndex = (int)($_POST['history_index'] ?? -1);
        $ok = ReportRepository::restoreDocumentationVersion($reportId, $historyIndex);
        header('Location: ' . $detailUrl($ok ? 'doc_restored' : '', $ok ? '' : 'doc_restore'), true, 303);
        exit;
    }

    if ($action === 'update') {
        $tanggal = trim((string)($_POST['tanggal'] ?? ''));
        $tanggalValid = DateTime::createFromFormat('Y-m-d', $tanggal);
        if (!$tanggalValid || $tanggalValid->format('Y-m-d') !== $tanggal) {
            header('Location: ' . $detailUrl('', 'tanggal'), true, 303);
            exit;
        }

        // Kehadiran dibentuk ulang dari pilihan admin per mentee.
        $postedAttendance = $_POST['kehadiran'] ?? [];
        $postedTidakJelas = $_POST['tidak_jelas'] ?? [];
        $postedIzinNotes = $_POST['izin_keterangan'] ?? [];
        $hadir = [];
        $izin = [];
        $absen = [];
        $tidakJelasNames = [];
        $tidakJelasByMenteeId = [];
        $izinKeterangan = [];
        foreach ($attendanceMembers as $member) {
            $status = (string)($postedAttendance[$member['key']] ?? 'Tidak tercatat');
            $isTidakJelas = ($status === 'Absen') && !empty($postedTidakJelas[$member['key']]);
            if ($member['mentee_id'] !== '') {
                $tidakJelasByMenteeId[$member['mentee_id']] = $isTidakJelas;
            }
            if ($status === 'Hadir') {
                $hadir[] = $member['name'];
            } elseif ($status === 'Izin') {
                $izin[] = $member['name'];
                $note = trim((string)($postedIzinNotes[$member['key']] ?? ''));
                if ($note !== '') {
                    $izinKeterangan[$member['name']] = $note;
                }
            } elseif ($status === 'Absen') {
                $absen[] = $member['name'];
                if ($isTidakJelas) {
                    $tidakJelasNames[] = $member['name'];
                }
            }
        }

        $oldReportSnapshot = $report;
        $report['tanggal'] = $tanggal;
        $report['jam_mulai'] = trim((string)($_POST['jam_mulai'] ?? '')) ?: '16:00';
        $report['jam_selesai'] = trim((string)($_POST['jam_selesai'] ?? '')) ?: '17:30';
        $report['tempat'] = trim((string)($_POST['tempat'] ?? ''));
        $report['tema'] = trim((string)($_POST['tema'] ?? ''));
        $report['mentor'] = trim((string)($_POST['mentor'] ?? ''));
        $report['moderator'] = trim((string)($_POST['moderator'] ?? ''));
        $report['tilawah'] = trim((string)($_POST['tilawah'] ?? ''));
        $report['tadabbur_petugas'] = trim((string)($_POST['tadabbur_petugas'] ?? ''));
        $report['tadabbur_surah_ayat'] = trim((string)($_POST['tadabbur_surah_ayat'] ?? ''));
        $report['tadabbur_inti'] = trim((string)($_POST['tadabbur_inti'] ?? ''));
        $report['kultum_petugas'] = trim((string)($_POST['kultum_petugas'] ?? ''));
        $report['kultum_judul_inti'] = trim((string)($_POST['kultum_judul_inti'] ?? ''));
        $report['doa_petugas'] = trim((string)($_POST['doa_petugas'] ?? ''));
        $postedCatatanMode = (($_POST['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks';
        $report['catatan_mentoring'] = mb_substr(trim((string)($_POST['catatan_mentoring'] ?? '')), 0, 50000);
        if ($postedCatatanMode === 'link') {
            $parsedLinks = ReportRepository::normalizeCatatanLinks((string)($_POST['catatan_links'] ?? ''));
            if (empty($parsedLinks['ok'])) {
                if (session_status() !== PHP_SESSION_ACTIVE) {
                    @session_start();
                }
                $_SESSION['catatan_link_error'] = (string)($parsedLinks['error'] ?? 'Link catatan tidak valid.');
                header('Location: ' . $detailUrl('', 'catatan_link'), true, 303);
                exit;
            }
            $report['catatan_mode'] = 'link';
            $report['catatan_links'] = $parsedLinks['links'];
            $parsedPoin = ReportRepository::normalizeCatatanPoin((string)($_POST['catatan_poin'] ?? ''));
            if (empty($parsedPoin['ok'])) {
                header('Location: ' . $detailUrl('', 'catatan_poin'), true, 303);
                exit;
            }
            $report['catatan_poin'] = $parsedPoin['points'];
        } else {
            $report['catatan_mode'] = 'teks';
            $report['catatan_links'] = [];
            $report['catatan_poin'] = [];
        }
        $report['hadir'] = $hadir;
        $report['izin'] = $izin;
        $report['izin_keterangan'] = $izinKeterangan;
        $report['absen'] = $absen;
        $report['tidak_jelas_kabarnya'] = $tidakJelasNames;
        $report['updated_at'] = date('c');
        $report = ReportRepository::appendEditHistory($oldReportSnapshot, $report, [
            'entity_type' => 'admin',
            'entity_id' => 'admin',
            'name' => 'Admin',
        ]);

        $compressedImages = null;
        if (isset($_FILES['dokumentasi']) && ($_FILES['dokumentasi']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($_FILES['dokumentasi']['error'] !== UPLOAD_ERR_OK) {
                header('Location: ' . $detailUrl('', 'foto'), true, 303);
                exit;
            }
            try {
                $compressedImages = ImageProcessor::processAndCompressDual($_FILES['dokumentasi']['tmp_name'], 1280, 78);
            } catch (\Throwable $e) {
                error_log('Gagal kompresi foto dokumentasi saat update: ' . $e->getMessage());
                $compressedImages = null;
            }
            if (!$compressedImages || ($compressedImages['webp'] === null && $compressedImages['jpg'] === '')) {
                header('Location: ' . $detailUrl('', 'foto'), true, 303);
                exit;
            }
        }

        if (!ReportRepository::save($report, $compressedImages)) {
            header('Location: ' . $detailUrl('', 'simpan'), true, 303);
            exit;
        }

        if (!empty($report['tim_id'])) {
            if (($report['catatan_mode'] ?? 'teks') === 'link') {
                MasterData::updateTeamCatatanSettings((string)$report['tim_id'], 'link', (array)($report['catatan_links'] ?? []));
            } elseif (($team['catatan_mode'] ?? 'teks') === 'link') {
                MasterData::updateTeamCatatanSettings((string)$report['tim_id'], 'teks', []);
            }
        }

        if ($tidakJelasByMenteeId !== []) {
            MasterData::transaction(static function (array $master) use ($tidakJelasByMenteeId, $reportId): ?array {
                $changed = false;
                foreach ($master['mentees'] as $idx => $me) {
                    $meId = (string)($me['id'] ?? '');
                    if ($meId === '' || !array_key_exists($meId, $tidakJelasByMenteeId)) {
                        continue;
                    }
                    $marked = $tidakJelasByMenteeId[$meId];
                    if ($marked) {
                        if (empty($me['tidak_jelas_kabarnya']) || ($me['status_keaktifan'] ?? '') !== 'Tidak Aktif' || ($me['tidak_jelas_report_id'] ?? '') !== $reportId) {
                            $master['mentees'][$idx]['tidak_jelas_kabarnya'] = true;
                            $master['mentees'][$idx]['status_keaktifan'] = 'Tidak Aktif';
                            $master['mentees'][$idx]['tidak_jelas_report_id'] = $reportId;
                            $changed = true;
                        }
                    } elseif (!empty($me['tidak_jelas_kabarnya']) && (empty($me['tidak_jelas_report_id']) || (string)$me['tidak_jelas_report_id'] === $reportId)) {
                        $master['mentees'][$idx]['tidak_jelas_kabarnya'] = false;
                        unset($master['mentees'][$idx]['tidak_jelas_report_id']);
                        if (($me['status_keaktifan'] ?? '') === 'Tidak Aktif') {
                            $master['mentees'][$idx]['status_keaktifan'] = ((int)($me['consecutive_absent'] ?? 0) >= 3) ? 'Peringatan' : 'Aktif';
                        }
                        $changed = true;
                    }
                }
                return $changed ? $master : null;
            }, 'laporan_tidak_jelas');
        }

        // Kirim ulang ke WhatsApp untuk transparansi setiap kali isi laporan diperbarui (jika bot aktif)
        $botChannel = Watobot::resolveChannelForTeam((string)($report['tim_id'] ?? ''), (string)($report['nama_tim'] ?? ''));
        if (!Watobot::isEnabled($botChannel)) {
            header('Location: ' . $detailUrl('updated'), true, 303);
            exit;
        }
        $updatedMessage = Watobot::buildMessageText($report);
        $botResult = Watobot::sendReport($updatedMessage, [], $botChannel);

        if (empty($botResult['success'])) {
            BotQueue::enqueue($reportId, $updatedMessage, [
                'nama_tim' => (string)($report['nama_tim'] ?? ''),
                'tanggal' => (string)($report['tanggal'] ?? ''),
            ], $botChannel);
            if (!empty($botResult['api_invalid'])) {
                BotQueue::markApiInvalid(
                    (string)($botResult['failure_reason'] ?? 'API bot kedaluwarsa'),
                    (int)($botResult['http_code'] ?? 0),
                    $botChannel
                );
            }
        }

        $msg = $botResult['success'] ? 'updated_sent' : 'updated_queued';
        header('Location: ' . $detailUrl($msg), true, 303);
        exit;
    }
}

$pointer = Storage::findPointer('laporan', $reportId) ?? [];
$dokRelativePath = (string)($pointer['dokumentasi_path'] ?? '');
$dokPosterPath = (string)($pointer['dokumentasi_poster_path'] ?? ($report['dokumentasi_poster_path'] ?? ''));
$mediaType = (string)($pointer['media_type'] ?? ($report['media_type'] ?? ''));
if ($mediaType === '') {
    if (preg_match('/\.(mp4|webm|mov|mkv|3gp)$/i', $dokRelativePath)) {
        $mediaType = 'video';
    } elseif ($dokRelativePath !== '' && !preg_match('/\.(jpe?g|png|webp|gif|avif|bmp|svg)$/i', $dokRelativePath)) {
        $mediaType = 'file';
    } else {
        $mediaType = 'image';
    }
}
$dokVersion = (string)($pointer['updated_at'] ?? '');
$dokUrl = $dokRelativePath !== ''
    ? $appBase . 'media?key=' . rawurlencode($dokRelativePath) . ($dokVersion !== '' ? '&v=' . rawurlencode($dokVersion) : '')
    : '';
$dokPosterUrl = $dokPosterPath !== ''
    ? $appBase . 'media?key=' . rawurlencode($dokPosterPath) . ($dokVersion !== '' ? '&v=' . rawurlencode($dokVersion) : '')
    : '';

$dokHistory = is_array($pointer['dokumentasi_history'] ?? null) ? array_slice($pointer['dokumentasi_history'], 0, 2) : [];

$botText = Watobot::buildMessageText($report, false);

$messages = [
    'updated' => 'Perubahan laporan berhasil disimpan dan file laporan di storage sudah diperbarui.',
    'updated' => 'Perubahan laporan berhasil disimpan (bot WhatsApp sedang dimatikan).',
    'updated_sent' => 'Perubahan laporan berhasil disimpan dan dikirim ulang ke grup WhatsApp.',
    'updated_queued' => 'Perubahan laporan berhasil disimpan. Pengiriman ke grup WhatsApp sedang dalam antrean dan akan dicoba ulang otomatis.',
    'sent' => 'Laporan berhasil dikirim ulang ke grup WhatsApp.',
    'send_queued' => 'Laporan gagal dikirim saat ini, tetapi sudah masuk antrean dan akan dicoba ulang otomatis.',
    'ai_processed' => 'Hasil olahan AI berhasil divalidasi dan disimpan ke laporan.',
    'ai_cleared' => 'Hasil olahan AI berhasil dihapus dari laporan.',
    'doc_restored' => 'Foto dokumentasi berhasil dikembalikan ke versi sebelumnya.',
];
$errors = [
    'tanggal' => 'Tanggal laporan tidak valid. Gunakan format tanggal yang benar.',
    'foto' => 'Foto dokumentasi tidak valid atau gagal diproses. Gunakan format JPG, PNG, atau WEBP.',
    'simpan' => 'Laporan gagal disimpan ke storage. Silakan coba lagi.',
    'bot_disabled' => 'Fitur bot WhatsApp untuk kategori tim ini sedang dimatikan. Aktifkan kembali di tab Kelola Laporan.',
    'ai_invalid' => 'Respon AI ditolak oleh guard validasi.',
    'catatan_link' => 'Link catatan pada poin 5 tidak valid.',
    'doc_restore' => 'Gagal mengembalikan versi foto dokumentasi sebelumnya.',
];

$message = $messages[(string)($_GET['msg'] ?? '')] ?? '';
$errorKey = (string)($_GET['error'] ?? '');
$errorMessage = $errors[$errorKey] ?? '';
if ($errorKey === 'ai_invalid') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (!empty($_SESSION['ai_notes_error'])) {
        $errorMessage = 'Respon AI ditolak: ' . (string)$_SESSION['ai_notes_error'];
        unset($_SESSION['ai_notes_error']);
    }
} elseif ($errorKey === 'catatan_link') {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        @session_start();
    }
    if (!empty($_SESSION['catatan_link_error'])) {
        $errorMessage = 'Link catatan tidak valid: ' . (string)$_SESSION['catatan_link_error'];
        unset($_SESSION['catatan_link_error']);
    }
}

$catatanMode = ((string)($report['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks';
$catatanLinks = is_array($report['catatan_links'] ?? null) ? $report['catatan_links'] : [];
$catatanPoin = is_array($report['catatan_poin'] ?? null) ? $report['catatan_poin'] : [];
$catatanPoinText = ReportRepository::formatCatatanPoinForTextarea($catatanPoin);
$catatanLinksText = ReportRepository::formatCatatanLinksForTextarea($catatanLinks);
$catatanMentoring = (string)($report['catatan_mentoring'] ?? '');
$catatanTerolah = is_array($report['catatan_terolah'] ?? null) ? $report['catatan_terolah'] : null;
$aiNotesPrompt = ReportRepository::buildAiNotesPrompt($report);

// Opsi nama untuk petugas: mentor + mentee + nilai yang sudah tersimpan.
$uniqueNames = static function (array $names): array {
    $result = [];
    $seen = [];
    foreach ($names as $name) {
        $name = trim((string)$name);
        $key = mb_strtolower($name);
        if ($name === '' || isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $result[] = $name;
    }
    return $result;
};

$memberNames = [];
foreach ($team['mentees'] ?? [] as $mentee) {
    $memberNames[] = (string)($mentee['nama_lengkap'] ?? '');
}
$personnelOptions = $uniqueNames(array_merge(
    [(string)($team['mentor_nama'] ?? '')],
    $memberNames,
    [
        (string)($report['moderator'] ?? ''),
        (string)($report['tadabbur_petugas'] ?? ''),
        (string)($report['kultum_petugas'] ?? ''),
        (string)($report['doa_petugas'] ?? ''),
    ]
));

$mentorOptions = [];
foreach ((MasterData::loadAll()['mentors'] ?? []) as $mentor) {
    $mentorOptions[] = (string)($mentor['nama_lengkap'] ?? '');
}
$mentorOptions = $uniqueNames(array_merge($mentorOptions, [(string)($report['mentor'] ?? '')]));

$h = static fn($value): string => htmlspecialchars((string)$value, ENT_QUOTES);
$reportTanggal = (string)($report['tanggal'] ?? '');
$tanggalText = $reportTanggal !== '' ? Watobot::formatTanggalIndonesia($reportTanggal) : '-';
$attendanceRate = ReportRepository::attendanceRate(
    count($report['hadir'] ?? []),
    count($report['izin'] ?? []),
    count($report['absen'] ?? [])
);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Laporan — <?= $h($report['nama_tim'] ?? 'Mentoring') ?></title>
    <link rel="icon" type="image/jpeg" href="../public/assets/img/favicon.jpeg">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $h($appBase) ?>public/assets/css/style.css?v=27">
    <style>
        .catatan-link-info { background: rgba(2, 132, 199, 0.12); border: 1px solid rgba(56, 189, 248, 0.35); color: #bae6fd; padding: 12px 14px; border-radius: 10px; font-size: 0.88rem; margin-bottom: 14px; line-height: 1.55; }
        .catatan-link-item { display: flex; justify-content: space-between; align-items: center; gap: 10px; padding: 10px 14px; background: #0b1120; border: 1px solid #334155; border-radius: 10px; color: #38bdf8; text-decoration: none; font-weight: 600; font-size: 0.88rem; }
        .catatan-link-open { color: #94a3b8; font-size: 0.8rem; white-space: nowrap; }
        [data-theme="light"] .catatan-link-info { background: rgba(2, 132, 199, 0.08); border-color: rgba(2, 132, 199, 0.35); color: #075985; }
        [data-theme="light"] .catatan-link-item { background: #f0f9ff; border-color: rgba(2, 132, 199, 0.3); color: #0369a1; }
        [data-theme="light"] .catatan-link-item:hover { background: #e0f2fe; border-color: #0284c7; }
        [data-theme="light"] .catatan-link-open { color: #475569; }
        .laporan-main-grid { display: grid; grid-template-columns: 1fr; gap: 20px; align-items: start; }
        .laporan-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px 16px; flex-wrap: wrap; margin-bottom: 18px; }
        .laporan-card-head-info { flex: 1; min-width: 220px; }
        .laporan-card-head-info .card-title { margin-bottom: 6px; }
        .laporan-card-head-info p { margin: 0; }
        .laporan-top-actions { margin: 0; align-items: center; flex-wrap: wrap; flex-shrink: 0; }
        .laporan-top-actions .submit-btn { width: auto; min-height: 42px; padding: 10px 18px; margin: 0; }
        @media (min-width: 1024px) {
            .laporan-main-grid { grid-template-columns: minmax(360px, 44%) minmax(0, 1fr); gap: 24px; }
        }
        .laporan-photo { width: 100%; height: 300px; background: var(--input-bg); border: 1px solid var(--card-border); border-radius: 12px; overflow: hidden; margin-bottom: 14px; }
        .laporan-photo img { width: 100%; height: 100%; object-fit: cover; display: block; }
        .laporan-photo-empty { display: flex; align-items: center; justify-content: center; height: 100%; color: var(--text-muted); font-size: 0.9rem; padding: 12px; text-align: center; }
        .detail-meta { display: flex; gap: 8px; flex-wrap: wrap; margin: 14px 0 16px; }
        .detail-chip { background: var(--input-bg); border: 1px solid var(--card-border); border-radius: 999px; padding: 5px 12px; font-size: 0.8rem; color: var(--text-main); }
        .report-box {
            background: var(--input-bg); border: 1px solid var(--card-border); border-radius: 12px; padding: 18px;
            font-family: 'JetBrains Mono', monospace; font-size: 0.84rem; line-height: 1.65;
            white-space: pre-wrap; color: var(--text-main); overflow-x: auto; margin-bottom: 16px;
        }
        .actions-row { display: inline-flex; flex-wrap: wrap; align-items: stretch; gap: 0; border-radius: 10px; overflow: hidden; border: 1px solid var(--card-border); background: var(--input-bg); max-width: 100%; }
        .actions-row form { margin: 0; display: inline-flex; }
        .actions-row > .btn-link,
        .actions-row > form > .btn-link {
            border: 0; border-radius: 0; border-right: 1px solid var(--card-border);
        }
        .actions-row > *:last-child,
        .actions-row > form:last-child > .btn-link {
            border-right: 0;
        }
        .btn-link {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            padding: 10px 16px; border-radius: 10px; border: 1px solid var(--card-border); background: var(--input-bg);
            color: var(--text-main); font-size: 0.88rem; font-weight: 600; font-family: inherit;
            text-decoration: none; cursor: pointer; min-height: 42px; transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .btn-link:hover { border-color: #38bdf8; color: #38bdf8; }
        .btn-link.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        .btn-link.primary:hover { background: var(--primary-hover); color: #fff; }
        .btn-link.danger { background: rgba(239, 68, 68, 0.12); border-color: #7f1d1d; color: #fca5a5; }
        .btn-link.danger:hover { background: rgba(239, 68, 68, 0.22); border-color: #ef4444; color: #fecaca; }
        .btn-icon-only { width: 44px; min-width: 44px; padding: 0; }
        .file-picker-clear {
            margin-left: auto; flex-shrink: 0; width: 30px; height: 30px; border-radius: 999px;
            border: 1px solid rgba(239, 68, 68, 0.35); background: rgba(239, 68, 68, 0.12); color: #fca5a5;
            display: inline-flex; align-items: center; justify-content: center; cursor: pointer; padding: 0;
            transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
        }
        .file-picker-clear:hover { background: rgba(239, 68, 68, 0.25); border-color: #ef4444; color: #fecaca; }
        .file-picker-clear[hidden] { display: none; }
        [data-theme="light"] .file-picker-clear { background: rgba(239, 68, 68, 0.08); border-color: rgba(220, 38, 38, 0.35); color: #b91c1c; }
        [data-theme="light"] .file-picker-clear:hover { background: rgba(239, 68, 68, 0.16); border-color: #dc2626; color: #991b1b; }
        .doc-history-box { margin-top: 10px; padding: 10px 12px; border-radius: 10px; border: 1px solid var(--card-border); background: var(--input-bg); }
        .doc-history-title { font-size: 0.78rem; font-weight: 600; color: var(--text-muted); margin-bottom: 8px; }
        .doc-history-list { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; }
        .doc-history-item { display: flex; align-items: center; gap: 10px; padding: 6px; border-radius: 8px; border: 1px solid var(--card-border); background: var(--card-bg); }
        .doc-history-thumb { width: 52px; height: 40px; object-fit: cover; border-radius: 6px; flex-shrink: 0; background: var(--input-bg); }
        .doc-history-meta { flex: 1; min-width: 0; font-size: 0.74rem; color: var(--text-muted); line-height: 1.3; }
        .doc-history-btn { padding: 5px 10px; font-size: 0.76rem; min-height: 30px; flex-shrink: 0; }
        [data-theme="light"] .doc-history-box { background: #f8fafc; border-color: rgba(15, 23, 42, 0.14); }
        [data-theme="light"] .doc-history-item { background: #ffffff; border-color: rgba(15, 23, 42, 0.12); }
        .attendance-editor-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; margin-top: 4px; }
        .attendance-editor { width: 100%; min-width: 680px; border-collapse: collapse; }
        .attendance-editor th, .attendance-editor td { padding: 10px 12px; border-bottom: 1px solid var(--card-border); text-align: left; vertical-align: middle; }
        .attendance-editor th { background: var(--input-bg); font-size: 0.75rem; color: var(--text-muted); text-transform: uppercase; letter-spacing: 0.04em; }
        .attendance-editor .member-meta { display: block; font-size: 0.75rem; color: var(--text-muted); margin-top: 2px; }
        .attendance-editor .attendance-options { display: grid; grid-template-columns: repeat(4, minmax(max-content, 1fr)); }
        .attendance-editor .attendance-options .radio-btn-pill span { white-space: nowrap; padding: 8px 12px; }
        .ai-result-box { background: var(--input-bg); border: 1px solid var(--card-border); border-radius: 12px; padding: 16px; font-size: 0.88rem; line-height: 1.6; color: var(--text-main); }
        .copy-toast {
            display: none; position: fixed; bottom: 24px; left: 50%; transform: translateX(-50%);
            background: #10b981; color: #fff; padding: 10px 20px; border-radius: 999px;
            font-weight: 600; font-size: 0.9rem; z-index: 1000;
        }
        [data-theme="light"] .laporan-photo { background: #f1f5f9; border-color: rgba(15, 23, 42, 0.14); }
        [data-theme="light"] .detail-chip { background: #f1f5f9; border-color: rgba(15, 23, 42, 0.14); color: #1e293b; }
        [data-theme="light"] .report-box { background: #f8fafc; border-color: rgba(15, 23, 42, 0.14); color: #0f172a; }
        [data-theme="light"] .actions-row { background: #f8fafc; border-color: rgba(15, 23, 42, 0.18); }
        [data-theme="light"] .actions-row > .btn-link,
        [data-theme="light"] .actions-row > form > .btn-link { border-right-color: rgba(15, 23, 42, 0.14); }
        [data-theme="light"] .btn-link { background: #f8fafc; border-color: rgba(15, 23, 42, 0.18); color: #1e293b; }
        [data-theme="light"] .btn-link:hover { background: #e2e8f0; border-color: #0284c7; color: #0369a1; }
        [data-theme="light"] .btn-link.primary { background: var(--primary); border-color: var(--primary); color: #fff; }
        [data-theme="light"] .btn-link.primary:hover { background: var(--primary-hover); color: #fff; }
        [data-theme="light"] .btn-link.danger { background: rgba(239, 68, 68, 0.08); border-color: rgba(220, 38, 38, 0.35); color: #b91c1c; }
        [data-theme="light"] .btn-link.danger:hover { background: rgba(239, 68, 68, 0.16); border-color: #dc2626; color: #991b1b; }
        [data-theme="light"] .attendance-editor th { background: #f1f5f9; color: #475569; border-bottom-color: rgba(15, 23, 42, 0.14); }
        [data-theme="light"] .attendance-editor td { border-bottom-color: rgba(15, 23, 42, 0.1); }
        [data-theme="light"] .ai-result-box { background: #f8fafc; border-color: rgba(15, 23, 42, 0.14); color: #0f172a; }
        .edit-history-item { background: rgba(15, 23, 42, 0.45); border: 1px solid var(--card-border); border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; }
        .edit-history-meta { font-size: 0.82rem; color: var(--text-muted); margin-bottom: 8px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
        .edit-history-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
        .edit-history-table th, .edit-history-table td { text-align: left; padding: 6px 8px; border-top: 1px solid var(--card-border); vertical-align: top; }
        .edit-history-table th { font-size: 0.72rem; text-transform: uppercase; color: var(--text-muted); }
        .edit-diff-old { color: #f87171; }
        .edit-diff-new { color: #34d399; }
        [data-theme="light"] .edit-history-item { background: #f8fafc; border-color: rgba(15, 23, 42, 0.14); }
        [data-theme="light"] .edit-history-table th, [data-theme="light"] .edit-history-table td { border-top-color: rgba(15, 23, 42, 0.1); }
        [data-theme="light"] .edit-diff-old { color: #b91c1c; }
        [data-theme="light"] .edit-diff-new { color: #047857; }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container" style="max-width: 1320px;">
    <header class="page-header">
        <h1 class="page-title">Kelola Laporan Mentoring</h1>
        <p class="page-subtitle">
            <?= $h($report['nama_tim'] ?? 'Tanpa Tim') ?> &bull; <?= $h($tanggalText) ?> &bull; <?= $h($reportId) ?>
            <?php if ((int)($report['edit_count'] ?? 0) > 0): ?>
                &nbsp;<span class="badge-status peringatan">Diedit (<?= (int)$report['edit_count'] ?>&times;)</span>
            <?php endif; ?>
        </p>
        <div class="subpage-back">
            <a href="<?= $h($listUrl) ?>">&larr; Kembali ke Kelola Laporan</a>
        </div>
    </header>

    <?php
    $editHistoryList = is_array($report['edit_history'] ?? null) ? array_slice($report['edit_history'], 0, 2) : [];
    if ($editHistoryList !== []):
    ?>
    <div class="card">
        <h3 class="card-title">Riwayat Perubahan Laporan (2 Tingkat Terakhir)</h3>
        <?php foreach ($editHistoryList as $revIdx => $rev): ?>
            <div class="edit-history-item">
                <div class="edit-history-meta">
                    <span class="badge-status <?= $revIdx === 0 ? 'peringatan' : 'aktif' ?>"><?= $revIdx === 0 ? 'Revisi Terbaru' : 'Revisi Sebelumnya' ?></span>
                    <span>Oleh <strong><?= $h($rev['editor_name'] ?? 'Pengisi Laporan') ?></strong> (<?= $h($rev['editor_type'] ?? '-') ?>)</span>
                    <span>&bull; <?= $h($rev['edited_at'] ?? '-') ?></span>
                </div>
                <?php $revChanges = is_array($rev['changes'] ?? null) ? $rev['changes'] : []; ?>
                <?php if ($revChanges !== []): ?>
                    <table class="edit-history-table">
                        <thead>
                            <tr>
                                <th>Kolom</th>
                                <th>Sebelum</th>
                                <th>Sesudah</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($revChanges as $chg): ?>
                                <tr>
                                    <td><strong><?= $h($chg['label'] ?? $chg['field'] ?? '-') ?></strong></td>
                                    <td class="edit-diff-old"><?= $h(($chg['before'] ?? '') !== '' ? $chg['before'] : '(kosong)') ?></td>
                                    <td class="edit-diff-new"><?= $h(($chg['after'] ?? '') !== '' ? $chg['after'] : '(kosong)') ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <div class="card">
        <h3 class="card-title">Catatan Mentee &amp; Mentor &amp; Olah AI<?= $catatanMode === 'link' ? '' : '' ?></h3>
        <?php if ($catatanMode === 'link'): ?>
            <?php if ($catatanLinks !== []): ?>
                <div style="display: flex; flex-direction: column; gap: 8px; margin-bottom: 18px;">
                    <?php foreach ($catatanLinks as $cl): ?>
                        <?php if (is_array($cl) && !empty($cl['url'])): ?>
                            <a href="<?= $h($cl['url']) ?>" target="_blank" rel="noopener noreferrer"
                               class="catatan-link-item">
                                <span style="overflow-wrap:anywhere;"><?= $h($cl['label'] ?? $cl['url']) ?></span>
                                <span class="catatan-link-open">Buka &nearr;</span>
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p style="color: var(--text-muted); font-size: 0.88rem; margin-bottom: 16px;">Belum ada link aktif yang tersimpan.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($catatanTerolah === null): ?>
        <p style="color: var(--text-muted); font-size: 0.85rem; margin-bottom: 14px; line-height: 1.5;">
            Salin prompt AI di bawah ini ke AI pilihan admin, lalu tempelkan kembali respon AI (JSON terapit marker) untuk divalidasi oleh guard sistem dan disimpan rapi.
        </p>

        <div class="actions-row" role="group" style="margin-bottom:14px;">
            <button type="button" class="btn-link primary" id="btnCopyAiPrompt">Salin Prompt AI</button>
            <button type="button" class="btn-link" id="btnToggleAiPromptPreview">Lihat / Sembunyikan Prompt</button>
        </div>

        <details id="aiPromptDetails" style="margin-bottom: 16px;">
            <summary style="cursor:pointer; font-size:0.85rem; color:#94a3b8; margin-bottom:8px;">Pratinjau Prompt AI</summary>
            <textarea id="aiPromptText" class="form-control" rows="10" readonly style="font-family:'JetBrains Mono', monospace; font-size:0.8rem;"><?= $h($aiNotesPrompt) ?></textarea>
        </details>

        <form method="POST" action="<?= $h($detailUrl()) ?>" id="formProcessAiNotes">
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="id" value="<?= $h($reportId) ?>">
            <input type="hidden" name="action" value="process_ai_notes">
            <div class="form-group">
                <label for="aiResponseInput">Tempel Respon AI di Sini:</label>
                <textarea name="ai_response" id="aiResponseInput" class="form-control" rows="8" style="font-family:'JetBrains Mono', monospace; font-size:0.82rem;" placeholder="Tempelkan respon AI yang mengandung <?= $h(ReportRepository::AI_NOTES_START_MARKER) ?> ... <?= $h(ReportRepository::AI_NOTES_END_MARKER) ?>"></textarea>
            </div>
            <button type="submit" class="btn-link primary">Proses &amp; Simpan Hasil AI</button>
        </form>
        <?php else: ?>
            <?php
            $summaryLines = [
                'Ringkasan Utama: ' . (string)($catatanTerolah['ringkasan_utama'] ?? ''),
            ];
            $appendList = static function (string $label, array $items) use (&$summaryLines): void {
                if ($items === []) return;
                $summaryLines[] = '';
                $summaryLines[] = $label . ':';
                foreach ($items as $it) {
                    $summaryLines[] = '- ' . (string)$it;
                }
            };
            $appendList('Poin Penting', (array)($catatanTerolah['poin_penting'] ?? []));
            $appendList('Catatan Mentor', (array)($catatanTerolah['catatan_mentor'] ?? []));
            if (!empty($catatanTerolah['catatan_mentee'])) {
                $summaryLines[] = '';
                $summaryLines[] = 'Catatan Mentee:';
                foreach ((array)$catatanTerolah['catatan_mentee'] as $cm) {
                    $summaryLines[] = '- ' . (string)($cm['nama'] ?? 'Anonim') . ': ' . (string)($cm['catatan'] ?? '');
                }
            }
            $appendList('Tindak Lanjut', (array)($catatanTerolah['tindak_lanjut'] ?? []));
            $appendList('Doa & Harapan', (array)($catatanTerolah['doa_harapan'] ?? []));
            $processedSummaryText = implode("\n", $summaryLines);
            ?>
            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-bottom:10px;">
                <h4 style="margin:0; font-size:1rem; color:#34d399;">Hasil Catatan Terolah AI</h4>
                <?php if (!empty($catatanTerolah['processed_at'])): ?>
                    <span style="font-size:0.78rem; color:var(--text-muted);">Diproses: <?= $h($catatanTerolah['processed_at']) ?></span>
                <?php endif; ?>
            </div>
            <?php
            $latestEditAt = (string)($editHistoryList[0]['edited_at'] ?? ($report['last_edited_at'] ?? ''));
            $aiProcessedAt = (string)($catatanTerolah['processed_at'] ?? '');
            $aiNotesOutdated = ($latestEditAt !== '' && ($aiProcessedAt === '' || strtotime($latestEditAt) > strtotime($aiProcessedAt)));
            ?>
            <?php if ($aiNotesOutdated): ?>
                <div style="margin-bottom:12px; padding:12px 14px; border-radius:10px; border:1px solid rgba(245,158,11,0.55); background:rgba(245,158,11,0.12); color:#fbbf24; font-size:0.86rem; line-height:1.5;">
                    <strong>Laporan Diperbarui Setelah Olah AI:</strong> Isi laporan telah mengalami pembaruan pada <strong><?= $h($latestEditAt) ?></strong>. Segera klik <strong>Hapus Hasil Olahan AI</strong> di bawah lalu proses ulang prompt AI agar ringkasan sesuai dengan data terbaru.
                </div>
            <?php endif; ?>
            <div id="aiProcessedText" style="display:none;"><?= $h($processedSummaryText) ?></div>
            <div class="ai-result-box">
                <p style="margin-bottom:12px;"><b>Ringkasan Utama:</b><br><?= nl2br($h($catatanTerolah['ringkasan_utama'] ?? '')) ?></p>
                <?php
                $renderSection = static function (string $title, array $items) use ($h): void {
                    if ($items === []) return;
                    echo '<div style="margin-bottom:12px;"><b>' . $h($title) . ':</b><ul style="margin:6px 0 0 18px;">';
                    foreach ($items as $item) {
                        echo '<li>' . $h($item) . '</li>';
                    }
                    echo '</ul></div>';
                };
                $renderSection('Poin Penting', (array)($catatanTerolah['poin_penting'] ?? []));
                $renderSection('Catatan Mentor', (array)($catatanTerolah['catatan_mentor'] ?? []));
                ?>
                <?php if (!empty($catatanTerolah['catatan_mentee'])): ?>
                    <div style="margin-bottom:12px;">
                        <b>Catatan Mentee:</b>
                        <ul style="margin:6px 0 0 18px;">
                            <?php foreach ((array)$catatanTerolah['catatan_mentee'] as $cm): ?>
                                <li><b><?= $h($cm['nama'] ?? 'Anonim') ?>:</b> <?= $h($cm['catatan'] ?? '') ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <?php
                $renderSection('Tindak Lanjut', (array)($catatanTerolah['tindak_lanjut'] ?? []));
                $renderSection('Doa & Harapan', (array)($catatanTerolah['doa_harapan'] ?? []));
                ?>
            </div>
            <div class="actions-row" style="margin-top:12px;">
                <button type="button" class="btn-link" id="btnCopyAiSummary">Salin Ringkasan Terolah</button>
                <form method="POST" action="<?= $h($detailUrl()) ?>">
                    <?= AdminAuth::csrfField() ?>
                    <input type="hidden" name="id" value="<?= $h($reportId) ?>">
                    <input type="hidden" name="action" value="clear_ai_notes">
                    <button type="button" class="btn-link danger" onclick="confirmSubmit(this.closest('form'), 'Hapus hasil olahan AI dari laporan ini?')">Hapus Hasil Olahan AI</button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="laporan-card-head">
            <div class="laporan-card-head-info">
                <h3 class="card-title">Perbarui Isi Laporan</h3>
                <p style="color: var(--text-muted); font-size: 0.85rem;">
                    Pilih nama petugas dan status kehadiran langsung dari data tim. Tidak perlu mengetik ulang nama.
                </p>
            </div>
            <div class="form-actions laporan-top-actions">
                <button type="submit" form="formUpdateLaporan" class="submit-btn">Simpan Perubahan</button>
                <button type="button" class="btn-link danger btn-icon-only" title="Hapus Laporan Permanen" aria-label="Hapus Laporan Permanen" onclick="confirmSubmit(document.getElementById('formDeleteLaporan'), 'Hapus laporan ini secara permanen? Tindakan tidak dapat dibatalkan.')">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6"/><path d="M14 11v6"/><path d="M9 6V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2"/></svg>
                </button>
                <a href="<?= $h($listUrl) ?>" class="btn-cancel">Batal</a>
            </div>
        </div>

        <div class="laporan-main-grid">
            <div class="laporan-col-media">
                <?php if ($dokUrl !== ''): ?>
                    <div class="laporan-photo">
                        <?php if ($mediaType === 'video'): ?>
                            <video src="<?= $h($dokUrl) ?>" <?= $dokPosterUrl !== '' ? 'poster="' . $h($dokPosterUrl) . '"' : '' ?> controls playsinline preload="metadata" style="width:100%;max-height:420px;display:block;"></video>
                            <?php if ($dokPosterUrl === '' && \Mentoring\AdminAuth::isSuperAdmin()): ?>
                                <div style="margin-top:8px;font-size:.85rem;">Thumbnail video belum ada. <a href="<?= $h(mentoring_base_path(dirname(__DIR__)) . 'regenerate-poster') ?>" style="color:#38bdf8;text-decoration:underline;">Buat Thumbnail Video</a></div>
                            <?php endif; ?>
                        <?php elseif ($mediaType !== 'image'): ?>
                            <div class="laporan-photo-empty">
                                Dokumentasi berupa berkas non-gambar. <a href="<?= $h($dokUrl) ?>" target="_blank" rel="noopener" style="color: #38bdf8; text-decoration: underline;">Buka / Unduh Dokumentasi</a>
                            </div>
                        <?php else: ?>
                            <img src="<?= $h($dokUrl) ?>" alt="Dokumentasi <?= $h($report['nama_tim'] ?? '') ?>" onerror="this.parentElement.innerHTML='<div class=&quot;laporan-photo-empty&quot;>Dokumentasi tidak dapat dimuat.</div>'">
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="laporan-photo"><div class="laporan-photo-empty">Belum ada dokumentasi.</div></div>
                <?php endif; ?>

                <div class="form-section-label" style="margin-top: 8px;">Foto Dokumentasi (Opsional)</div>
                <div class="form-group">
                    <label for="dokumentasi">Ganti Foto Dokumentasi (Kosongkan jika tidak ingin mengganti, Max 1280px, Otomatis Dikompres):</label>
                    <div class="file-picker-wrap">
                        <input type="file" name="dokumentasi" id="dokumentasi" form="formUpdateLaporan" class="file-picker-input" accept="image/jpeg,image/png,image/webp">
                        <label for="dokumentasi" class="file-picker-btn" id="dokumentasiPickerBtn">Pilih File</label>
                        <span class="file-picker-name" id="dokumentasiFileName">Belum ada file dipilih</span>
                        <button type="button" class="file-picker-clear" id="dokumentasiClearBtn" title="Batalkan pilihan file" aria-label="Batalkan pilihan file" hidden>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        </button>
                    </div>
                    <div id="compressionInfo" class="file-info"></div>
                    <div id="imagePreviewBox" class="preview-box" style="display:none; margin-top:10px;"></div>
                    <?php if (!empty($dokHistory)): ?>
                        <div class="doc-history-box">
                            <div class="doc-history-title">Versi Foto Sebelumnya (klik Gunakan untuk menukar)</div>
                            <div class="doc-history-list">
                                <?php foreach ($dokHistory as $hIdx => $hItem): ?>
                                    <?php
                                        $hPath = (string)($hItem['path'] ?? '');
                                        if ($hPath === '') continue;
                                        $hSavedAt = (string)($hItem['saved_at'] ?? '');
                                        $hUrl = $appBase . 'media?key=' . rawurlencode($hPath) . ($hSavedAt !== '' ? '&v=' . rawurlencode($hSavedAt) : '');
                                        $hLabel = $hSavedAt !== '' ? date('d/m/Y H:i', strtotime($hSavedAt)) : 'Versi #' . ($hIdx + 1);
                                    ?>
                                    <div class="doc-history-item">
                                        <img src="<?= $h($hUrl) ?>" alt="Versi sebelumnya <?= (int)$hIdx + 1 ?>" class="doc-history-thumb" loading="lazy">
                                        <div class="doc-history-meta">
                                            <div style="font-weight:600; color:var(--text-main);">Versi -<?= (int)$hIdx + 1 ?></div>
                                            <div><?= $h($hLabel) ?></div>
                                        </div>
                                        <button type="button" class="btn-link doc-history-btn" onclick="restoreDocVersion(<?= (int)$hIdx ?>)">Gunakan</button>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="detail-meta">
                    <span class="detail-chip">Hadir: <?= count($report['hadir'] ?? []) ?></span>
                    <span class="detail-chip">Izin: <?= count($report['izin'] ?? []) ?></span>
                    <span class="detail-chip">Absen: <?= count($report['absen'] ?? []) ?></span>
                    <span class="detail-chip">Kehadiran: <?= $h((string)$attendanceRate) ?>%</span>
                </div>

                <div class="form-section-label">Pratinjau Teks WhatsApp</div>
                <div class="report-box" id="reportText"><?= $h($botText) ?></div>

                <div class="actions-row" role="group" aria-label="Aksi pratinjau laporan">
                    <button type="button" class="btn-link" onclick="copyReport()">Salin Teks</button>
                    <a class="btn-link" href="<?= $h($appBase) ?>view?id=<?= urlencode($reportId) ?>" target="_blank" rel="noopener">Lihat Halaman Publik</a>
                    <form method="POST" id="formResend">
                    <?= AdminAuth::csrfField() ?>
                        <input type="hidden" name="id" value="<?= $h($reportId) ?>">
                        <input type="hidden" name="action" value="resend">
                        <button type="button" class="btn-link primary" onclick="confirmSubmit(this.closest('form'), 'Kirim ulang laporan ini ke grup WhatsApp?')">Kirim Ulang ke WhatsApp</button>
                    </form>
                </div>
            </div>

            <div class="laporan-col-fields">
                <form method="POST" action="<?= $h($detailUrl()) ?>" enctype="multipart/form-data" id="formUpdateLaporan">
                    <?= AdminAuth::csrfField() ?>
                    <input type="hidden" name="id" value="<?= $h($reportId) ?>">
                    <input type="hidden" name="action" value="update">

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nama Tim:</label>
                            <input type="text" class="form-control" value="<?= $h($report['nama_tim'] ?? '') ?>" disabled>
                        </div>
                        <div class="form-group">
                            <label>Mentor Pendamping:</label>
                            <select name="mentor" class="form-control" data-searchable>
                                <?php if ($mentorOptions === []): ?>
                                    <option value="">-- Belum ada data mentor --</option>
                                <?php else: ?>
                                    <?php foreach ($mentorOptions as $option): ?>
                                        <option value="<?= $h($option) ?>" <?= ($report['mentor'] ?? '') === $option ? 'selected' : '' ?>><?= $h($option) ?></option>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Tanggal: <span style="color:#f87171">*</span></label>
                            <input type="date" name="tanggal" class="form-control" required value="<?= $h($reportTanggal) ?>">
                        </div>
                        <div class="form-group">
                            <label>Tempat:</label>
                            <input type="text" name="tempat" class="form-control" value="<?= $h($report['tempat'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Jam Mulai:</label>
                            <input type="time" name="jam_mulai" class="form-control" value="<?= $h($report['jam_mulai'] ?? '16:00') ?>">
                        </div>
                        <div class="form-group">
                            <label>Jam Selesai:</label>
                            <input type="time" name="jam_selesai" class="form-control" value="<?= $h($report['jam_selesai'] ?? '17:30') ?>">
                        </div>
                        <div class="form-group col-span-2">
                            <label>Tema:</label>
                            <input type="text" name="tema" class="form-control" value="<?= $h($report['tema'] ?? '') ?>">
                        </div>
                    </div>

                    <div class="form-section-label">Petugas &amp; Materi</div>
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Moderator:</label>
                            <select name="moderator" class="form-control" data-searchable>
                                <option value="">-- Pilih Anggota --</option>
                                <?php foreach ($personnelOptions as $option): ?>
                                    <option value="<?= $h($option) ?>" <?= ($report['moderator'] ?? '') === $option ? 'selected' : '' ?>><?= $h($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Tilawah (progres kelompok):</label>
                            <input type="text" name="tilawah" class="form-control" value="<?= $h($report['tilawah'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Petugas Tadabbur:</label>
                            <select name="tadabbur_petugas" class="form-control" data-searchable>
                                <option value="">-- Pilih Anggota --</option>
                                <?php foreach ($personnelOptions as $option): ?>
                                    <option value="<?= $h($option) ?>" <?= ($report['tadabbur_petugas'] ?? '') === $option ? 'selected' : '' ?>><?= $h($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Surah &amp; Ayat Tadabbur:</label>
                            <input type="text" name="tadabbur_surah_ayat" class="form-control" value="<?= $h($report['tadabbur_surah_ayat'] ?? '') ?>">
                        </div>
                        <div class="form-group col-span-2">
                            <label>Inti Tadabbur:</label>
                            <input type="text" name="tadabbur_inti" class="form-control" value="<?= $h($report['tadabbur_inti'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Petugas Kultum:</label>
                            <select name="kultum_petugas" class="form-control" data-searchable>
                                <option value="">-- Pilih Anggota --</option>
                                <?php foreach ($personnelOptions as $option): ?>
                                    <option value="<?= $h($option) ?>" <?= ($report['kultum_petugas'] ?? '') === $option ? 'selected' : '' ?>><?= $h($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label>Judul / Inti Kultum:</label>
                            <input type="text" name="kultum_judul_inti" class="form-control" value="<?= $h($report['kultum_judul_inti'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label>Petugas Do'a:</label>
                            <select name="doa_petugas" class="form-control" data-searchable>
                                <option value="">-- Pilih Anggota --</option>
                                <?php foreach ($personnelOptions as $option): ?>
                                    <option value="<?= $h($option) ?>" <?= ($report['doa_petugas'] ?? '') === $option ? 'selected' : '' ?>><?= $h($option) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="form-section-label">Presensi Kehadiran</div>
        <?php if ($attendanceMembers === []): ?>
            <div style="padding: 16px; text-align: center; color: var(--text-muted); font-size: 0.88rem;">
                Belum ada anggota tim yang bisa ditampilkan.
            </div>
        <?php else: ?>
            <div class="attendance-editor-wrap">
                <table class="attendance-editor" id="attendanceEditorTable">
                    <thead>
                        <tr><th>Nama Mentee</th><th>Status Presensi</th><th data-catatan-col="1">Keterangan</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendanceMembers as $member): ?>
                            <?php
                                $isIzin = $member['current'] === 'Izin';
                                $isAbsen = $member['current'] === 'Absen';
                            ?>
                            <tr>
                                <td>
                                    <b><?= $h($member['name']) ?></b>
                                    <?php if ($member['meta'] !== ''): ?>
                                        <span class="member-meta"><?= $h($member['meta']) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="attendance-options">
                                        <?php foreach (['Hadir', 'Izin', 'Absen', 'Tidak tercatat'] as $status): ?>
                                            <label class="radio-btn-pill">
                                                <input type="radio" form="formUpdateLaporan" name="kehadiran[<?= $h($member['key']) ?>]" value="<?= $h($status) ?>" <?= $member['current'] === $status ? 'checked' : '' ?>>
                                                <span><?= $h($status) ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                                <td data-catatan-col="1">
                                    <input type="text" form="formUpdateLaporan" name="izin_keterangan[<?= $h($member['key']) ?>]" data-izin-keterangan-key="<?= $h($member['key']) ?>" class="form-control" value="<?= $h($member['note']) ?>" placeholder="Opsional, mis. sakit" style="<?= $isIzin ? '' : 'display:none;' ?>" <?= $isIzin ? '' : 'disabled' ?>>
                                    <?php if ($member['mentee_id'] !== ''): ?>
                                        <label class="checkbox-label" data-tidak-jelas-wrap="<?= $h($member['key']) ?>" style="<?= $isAbsen ? '' : 'display:none;' ?> color: #f87171;">
                                            <input type="checkbox" form="formUpdateLaporan" name="tidak_jelas[<?= $h($member['key']) ?>]" value="1" data-tidak-jelas-key="<?= $h($member['key']) ?>" <?= !empty($member['tidak_jelas']) ? 'checked' : '' ?> <?= $isAbsen ? '' : 'disabled' ?>>
                                            Tetapkan Tidak Aktif (dikeluarkan)
                                        </label>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <div class="form-section-label">Catatan Mentee &amp; Mentor (Opsional)</div>
        <div class="form-group" id="adminCatatanModeTeksBox">
            <label for="catatan_mentoring">Catatan Gabungan (Mentee &amp; Mentor):</label>
            <textarea form="formUpdateLaporan" name="catatan_mentoring" id="catatan_mentoring" class="form-control" rows="12" style="resize: vertical;" placeholder="Tempelkan semua catatan mentee dan mentor di sini..."><?= $h($catatanMentoring) ?></textarea>
        </div>
        <div class="form-group" style="margin-bottom: 12px;">
            <input type="hidden" form="formUpdateLaporan" name="catatan_mode" value="teks">
            <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                <input type="checkbox" form="formUpdateLaporan" name="catatan_mode" value="link" id="adminCatatanModeLink" <?= $catatanMode === 'link' ? 'checked' : '' ?>>
                <span>Aktifkan Mode Link (Platform Luar)</span>
            </label>
        </div>
        <div class="form-group" id="adminCatatanModeLinkBox" style="<?= $catatanMode === 'link' ? '' : 'display:none;' ?>">
            <details id="adminCatatanModeLinkDetails">
                <summary style="cursor: pointer; font-size: 0.88rem; font-weight: 600; color: var(--text-main); margin-bottom: 10px;">
                    Tampilkan / Sembunyikan Pengaturan Link &amp; Poin Catatan
                </summary>
                <label for="catatan_links">Daftar Link Catatan (1 link per baris):</label>
                <textarea form="formUpdateLaporan" name="catatan_links" id="catatan_links" class="form-control" rows="4" placeholder="https://notebooklm.google.com/notebook/...&#10;NotebookLM Sesi 2 | https://notebooklm.google.com/..."><?= $h($catatanLinksText) ?></textarea>
                <label for="catatan_poin" style="margin-top: 12px; display: block;">Poin-Poin Catatan (Opsional, 1 kalimat per baris):</label>
                <textarea form="formUpdateLaporan" name="catatan_poin" id="catatan_poin" class="form-control" rows="4" placeholder="Pentingnya menjaga niat sebelum memulai amal."><?= $h($catatanPoinText) ?></textarea>
                <small style="color: var(--text-muted); font-size: 0.78rem; display: block; margin-top: 6px;">
                    Mode Link langsung tampil di halaman publik tanpa prompt/respon AI dan otomatis aktif di laporan berikutnya untuk tim ini hingga dimatikan.
                </small>
            </details>
        </div>

        <form method="POST" action="<?= $h($detailUrl()) ?>" id="formDeleteLaporan" hidden>
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="id" value="<?= $h($reportId) ?>">
            <input type="hidden" name="action" value="delete">
        </form>
        <form method="POST" action="<?= $h($detailUrl()) ?>" id="formRestoreDocVersion" hidden>
            <?= AdminAuth::csrfField() ?>
            <input type="hidden" name="id" value="<?= $h($reportId) ?>">
            <input type="hidden" name="action" value="restore_doc_version">
            <input type="hidden" name="history_index" id="restoreDocHistoryIndex" value="">
        </form>
    </div>

</div>

<div class="copy-toast" id="toast">✓ Teks laporan berhasil disalin!</div>

<script src="<?= $h($appBase) ?>public/assets/js/searchable-select.js?v=7"></script>
<script src="<?= $h($appBase) ?>public/assets/js/image-compressor.js?v=30"></script>
<script src="<?= $h($appBase) ?>public/assets/js/modal.js?v=7"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    try {
        var u = new URL(window.location.href);
        if (u.searchParams.has('msg') || u.searchParams.has('error')) {
            u.searchParams.delete('msg');
            u.searchParams.delete('error');
            window.history.replaceState(null, '', u.pathname + (u.search || '') + u.hash);
        }
    } catch (e) {}
    <?php if ($message !== ''): ?>if (window.Modal) Modal.success(<?= json_encode($message, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    <?php endif; ?><?php if ($errorMessage !== ''): ?>if (window.Modal) Modal.error(<?= json_encode($errorMessage, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>);
    <?php endif; ?>
});
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('select[data-searchable]').forEach(select => {
        if (typeof initSearchableSelect === 'function') initSearchableSelect(select);
    });

    const fileInput = document.getElementById('dokumentasi');
    const fileNameEl = document.getElementById('dokumentasiFileName');
    const clearFileBtn = document.getElementById('dokumentasiClearBtn');
    const previewBox = document.getElementById('imagePreviewBox');
    const compressionInfo = document.getElementById('compressionInfo');
    if (fileInput && fileNameEl) {
        fileInput.addEventListener('change', () => {
            const f = fileInput.files && fileInput.files[0];
            fileNameEl.textContent = f ? f.name : 'Belum ada file dipilih';
            if (clearFileBtn) clearFileBtn.hidden = !f;
        });
    }
    if (clearFileBtn && fileInput) {
        clearFileBtn.addEventListener('click', () => {
            fileInput.value = '';
            if (fileNameEl) fileNameEl.textContent = 'Belum ada file dipilih';
            if (compressionInfo) compressionInfo.innerHTML = '';
            if (previewBox) {
                previewBox.innerHTML = '';
                previewBox.style.display = 'none';
            }
            clearFileBtn.hidden = true;
        });
    }
    if (fileInput && typeof ClientImageCompressor === 'function') {
        new ClientImageCompressor(fileInput, previewBox, compressionInfo);
    }

    const syncAttendanceConditionalUI = () => {
        const table = document.getElementById('attendanceEditorTable');
        if (!table) return;
        let anyCatatanVisible = false;
        table.querySelectorAll('tbody tr').forEach(tr => {
            const checked = tr.querySelector('input[type="radio"][name^="kehadiran["]:checked');
            const status = checked ? checked.value : '';
            const izinInput = tr.querySelector('input[data-izin-keterangan-key]');
            const tidakJelasWrap = tr.querySelector('[data-tidak-jelas-wrap]');
            const tidakJelasCb = tr.querySelector('input[data-tidak-jelas-key]');

            if (izinInput) {
                const showIzin = status === 'Izin';
                izinInput.disabled = !showIzin;
                izinInput.style.display = showIzin ? '' : 'none';
                if (showIzin) anyCatatanVisible = true;
            }
            if (tidakJelasWrap && tidakJelasCb) {
                const showAbsen = status === 'Absen';
                tidakJelasWrap.style.display = showAbsen ? '' : 'none';
                tidakJelasCb.disabled = !showAbsen;
                if (!showAbsen) tidakJelasCb.checked = false;
                if (showAbsen) anyCatatanVisible = true;
            }
        });
        table.querySelectorAll('[data-catatan-col="1"]').forEach(cell => {
            cell.style.display = anyCatatanVisible ? '' : 'none';
        });
    };

    document.querySelectorAll('input[type="radio"][name^="kehadiran["]').forEach(radio => {
        radio.addEventListener('change', syncAttendanceConditionalUI);
    });
    syncAttendanceConditionalUI();
});
</script>
<script src="../public/assets/js/copy-report.js"></script>
<script>
async function confirmSubmit(form, message) {
    if (await Modal.confirm(message)) {
        if (typeof window.ukmiShowLoadingOverlay === 'function') {
            window.ukmiShowLoadingOverlay('Memproses laporan, mohon tunggu...');
        }
        form.submit();
    }
}

async function restoreDocVersion(index) {
    const form = document.getElementById('formRestoreDocVersion');
    const idxInput = document.getElementById('restoreDocHistoryIndex');
    if (!form || !idxInput) return;
    if (await Modal.confirm('Kembalikan foto dokumentasi ke versi sebelumnya? Foto saat ini akan disimpan ke riwayat agar dapat dikembalikan lagi.')) {
        idxInput.value = String(index);
        if (typeof window.ukmiShowLoadingOverlay === 'function') {
            window.ukmiShowLoadingOverlay('Mengembalikan versi foto, mohon tunggu...');
        }
        form.submit();
    }
}

document.addEventListener('DOMContentLoaded', () => {
    const adminModeLink = document.getElementById('adminCatatanModeLink');
    const adminModeLinkBox = document.getElementById('adminCatatanModeLinkBox');
    const syncAdminCatatanMode = () => {
        const isLink = Boolean(adminModeLink && adminModeLink.checked);
        if (adminModeLinkBox) adminModeLinkBox.style.display = isLink ? '' : 'none';
    };
    if (adminModeLink) adminModeLink.addEventListener('change', syncAdminCatatanMode);

    const startMarker = <?= json_encode(ReportRepository::AI_NOTES_START_MARKER) ?>;
    const endMarker = <?= json_encode(ReportRepository::AI_NOTES_END_MARKER) ?>;
    const expectedReportId = <?= json_encode($reportId) ?>;
    const expectedSchema = <?= json_encode(ReportRepository::AI_NOTES_SCHEMA_VERSION) ?>;
    const hasRawNotes = <?= json_encode(trim($catatanMentoring) !== '') ?>;

    const copyTextWithToast = async (text, msg) => {
        try {
            await navigator.clipboard.writeText(text);
        } catch (e) {
            const ta = document.createElement('textarea');
            ta.value = text;
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            ta.remove();
        }
        const toast = document.getElementById('toast');
        if (toast) {
            toast.textContent = msg;
            toast.style.display = 'block';
            setTimeout(() => { toast.style.display = 'none'; }, 2400);
        }
    };

    const btnCopyPrompt = document.getElementById('btnCopyAiPrompt');
    const promptTextEl = document.getElementById('aiPromptText');
    if (btnCopyPrompt && promptTextEl) {
        btnCopyPrompt.addEventListener('click', async () => {
            if (!hasRawNotes) {
                await Modal.alert('Catatan mentee & mentor (Poin 5) masih kosong. Silakan isi dan simpan perubahan laporan terlebih dahulu sebelum menyalin prompt AI.');
                return;
            }
            await copyTextWithToast(promptTextEl.value, '✓ Prompt AI berhasil disalin!');
        });
    }

    const btnTogglePrompt = document.getElementById('btnToggleAiPromptPreview');
    const promptDetails = document.getElementById('aiPromptDetails');
    if (btnTogglePrompt && promptDetails) {
        btnTogglePrompt.addEventListener('click', () => {
            promptDetails.open = !promptDetails.open;
        });
    }

    const btnCopySummary = document.getElementById('btnCopyAiSummary');
    const summaryEl = document.getElementById('aiProcessedText');
    if (btnCopySummary && summaryEl) {
        btnCopySummary.addEventListener('click', async () => {
            await copyTextWithToast(summaryEl.textContent || '', '✓ Ringkasan terolah AI berhasil disalin!');
        });
    }

    const formAi = document.getElementById('formProcessAiNotes');
    const aiInput = document.getElementById('aiResponseInput');
    if (formAi && aiInput) {
        formAi.addEventListener('submit', async (e) => {
            const raw = (aiInput.value || '').trim();
            if (!raw) {
                e.preventDefault();
                await Modal.alert('Respon AI masih kosong. Tempelkan hasil dari AI terlebih dahulu.');
                return;
            }
            let jsonCandidate = '';
            const sIdx = raw.indexOf(startMarker);
            const eIdx = raw.indexOf(endMarker);
            if (sIdx !== -1 && eIdx !== -1 && eIdx > sIdx) {
                jsonCandidate = raw.slice(sIdx + startMarker.length, eIdx).trim();
            } else {
                const fenceMatch = raw.match(/```(?:json)?\s*(\{[\s\S]*\})\s*```/i);
                if (fenceMatch) {
                    jsonCandidate = fenceMatch[1].trim();
                } else {
                    const first = raw.indexOf('{');
                    const last = raw.lastIndexOf('}');
                    if (first !== -1 && last !== -1 && last > first) {
                        jsonCandidate = raw.slice(first, last + 1).trim();
                    }
                }
            }
            if (!jsonCandidate) {
                e.preventDefault();
                await Modal.alert(`Format JSON tidak ditemukan. Pastikan respon AI diapit marker ${startMarker} dan ${endMarker}.`);
                return;
            }
            let data;
            try {
                data = JSON.parse(jsonCandidate);
            } catch (err) {
                e.preventDefault();
                await Modal.alert('Respon AI bukan JSON yang valid: ' + err.message);
                return;
            }
            if (String(data.schema_version || '') !== expectedSchema) {
                e.preventDefault();
                await Modal.alert(`Versi skema tidak dikenali ("${data.schema_version || ''}"). Wajib "${expectedSchema}".`);
                return;
            }
            if (String(data.report_id || '') !== expectedReportId) {
                e.preventDefault();
                await Modal.alert(`ID laporan tidak cocok ("${data.report_id || ''}"). Wajib "${expectedReportId}".`);
                return;
            }
            if (typeof data.ringkasan_utama !== 'string' || !data.ringkasan_utama.trim()) {
                e.preventDefault();
                await Modal.alert('Field "ringkasan_utama" wajib berupa teks non-kosong.');
                return;
            }
            const requiredArrays = ['poin_penting', 'catatan_mentor', 'catatan_mentee', 'tindak_lanjut', 'doa_harapan'];
            for (const key of requiredArrays) {
                if (!Array.isArray(data[key])) {
                    e.preventDefault();
                    await Modal.alert(`Field "${key}" wajib berupa array.`);
                    return;
                }
            }
        });
    }
});
</script>

</body>
</html>
