<?php
/**
 * submit.php — Endpoint Pemrosesan Formulir Laporan Mentoring
 * Mengimplementasikan alur end-to-end sesuai AGENTS.md Bagian 6
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\Config;
use Mentoring\Crypto;
use Mentoring\S3Client;
use Mentoring\Storage;
use Mentoring\MasterData;
use Mentoring\Watobot;
use Mentoring\BotQueue;
use Mentoring\ImageProcessor;
use Mentoring\Biometric;
use Mentoring\JsonFile;

Biometric::startSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ./');
    exit;
}

$isAjax = (($_POST['_ajax'] ?? '') === '1')
    || str_contains(strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? '')), 'application/json');

$jsonFail = static function (int $status, string $errorCode, string $message) use ($isAjax): void {
    if ($isAjax) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => false,
            'error_code' => $errorCode,
            'message' => $message,
        ]);
        exit;
    }
};

// 1. Ekstraksi dan Validasi Input Form
$timId = trim($_POST['tim_id'] ?? '');

// Enforcing verifikasi biometrik sebelum formulir dapat disubmit (sesi atau HttpOnly device cookie).
$verified = Biometric::checkVerified($timId);
if (!$verified) {
    $cookieToken = Biometric::getDeviceCookie();
    if ($cookieToken !== '') {
        $verified = Biometric::verifyOfflineToken($cookieToken, $timId);
    }
}
if (!$verified) {
    $jsonFail(403, 'biometric_required', 'Akses ditolak: verifikasi biometrik belum lulus. Silakan buka formulir dan verifikasi terlebih dahulu.');
    ukmi_respond_error(403, false, [
        'headline' => 'Verifikasi Biometrik Diperlukan',
        'message' => 'Akses ditolak: verifikasi biometrik belum lulus (403)',
        'subdesc' => 'Silakan buka formulir pelaporan dan selesaikan verifikasi biometrik terlebih dahulu.',
        'actions' => [['label' => '← Buka Form Pelaporan', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
    ]);
}

if (!Biometric::isTeamAllowedForEntity((string)($verified['entity_type'] ?? ''), (string)($verified['entity_id'] ?? ''), $timId)) {
    $jsonFail(403, 'team_not_allowed', 'Akses ditolak: Anda tidak memiliki relasi langsung dengan kelompok mentoring yang dipilih.');
    ukmi_respond_error(403, false, [
        'headline' => 'Kelompok Tidak Diizinkan',
        'message' => 'Akses ditolak: Anda tidak memiliki relasi langsung dengan kelompok mentoring yang dipilih (403)',
        'subdesc' => 'Pilih kelompok mentoring yang sesuai dengan akun biometrik Anda.',
        'actions' => [['label' => '← Buka Form Pelaporan', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
    ]);
}

$tanggal = trim($_POST['tanggal'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
    $tanggal = date('Y-m-d');
}
$jamMulai = mb_substr(trim($_POST['jam_mulai'] ?? '16:00'), 0, 10);
$jamSelesai = mb_substr(trim($_POST['jam_selesai'] ?? '17:30'), 0, 10);
$tempat = mb_substr(trim($_POST['tempat'] ?? ''), 0, 250);
$tema = mb_substr(trim($_POST['tema'] ?? ''), 0, 500);

if ($tempat === '' || $tema === '') {
    $jsonFail(422, 'wajib', 'Data pertemuan belum lengkap. Isi tempat dan tema terlebih dahulu.');
    header('Location: ./?error=wajib');
    exit;
}

$mentorNama = trim($_POST['mentor_nama'] ?? '');
$moderator = trim($_POST['moderator'] ?? '');
$tilawah = trim($_POST['tilawah'] ?? '');
$tadabburPetugas = trim($_POST['tadabbur_petugas'] ?? '');
$tadabburSurahAyat = trim($_POST['tadabbur_surah_ayat'] ?? '');
$tadabburInti = trim($_POST['tadabbur_inti'] ?? '');
$kultumPetugas = trim($_POST['kultum_petugas'] ?? '');
$kultumJudulInti = trim($_POST['kultum_judul_inti'] ?? '');
$doaPetugas = trim($_POST['doa_petugas'] ?? '');

// Dapatkan nama tim
$teams = MasterData::getTeamsForForm();
$selectedTeam = null;
foreach ($teams as $t) {
    if ($t['id'] === $timId) {
        $selectedTeam = $t;
        break;
    }
}

if (!$selectedTeam) {
    $jsonFail(422, 'invalid_team', 'Tim mentoring tidak valid.');
    ukmi_respond_error(400, false, [
        'headline' => 'Tim Mentoring Tidak Valid',
        'message' => 'Tim mentoring yang dipilih tidak valid (400)',
        'subdesc' => 'Pilih kelompok mentoring yang valid pada formulir pelaporan.',
        'actions' => [['label' => '← Buka Form Pelaporan', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
    ]);
}

$namaTim = $selectedTeam['nama_tim'];
if (empty($mentorNama)) {
    $mentorNama = $selectedTeam['mentor_nama'];
}

// 2. Pemrosesan Data Kehadiran Mentee
$kehadiranRaw = $_POST['kehadiran'] ?? []; // [mte_id => 'Hadir' | 'Izin' | 'Absen']
$tidakJelasRaw = $_POST['tidak_jelas'] ?? []; // [mte_id => '1']
$keteranganIzinRaw = $_POST['keterangan_izin'] ?? []; // [mte_id => [keterangan]]

$hadirList = [];
$izinList = [];
$absenList = [];
$tidakJelasList = [];
$izinKeterangan = [];
$attendanceForMaster = [];

foreach ($selectedTeam['mentees'] as $m) {
    $mId = $m['id'];
    $mNama = $m['nama_lengkap'];
    $statusK = $kehadiranRaw[$mId] ?? 'Hadir';
    // "Tidak jelas kabarnya" hanya valid bila mentee berstatus Absen.
    $isTidakJelas = ($statusK === 'Absen') && !empty($tidakJelasRaw[$mId]);

    if ($statusK === 'Hadir') {
        $hadirList[] = $mNama;
    } elseif ($statusK === 'Izin') {
        $izinList[] = $mNama;

        $notes = $keteranganIzinRaw[$mId] ?? [];
        if (!is_array($notes)) {
            $notes = [$notes];
        }
        foreach ($notes as $candidate) {
            $candidate = trim((string)$candidate);
            if ($candidate !== '') {
                $izinKeterangan[$mNama] = $candidate;
                break;
            }
        }
    } else {
        $absenList[] = $mNama;
        if ($isTidakJelas) {
            $tidakJelasList[] = $mNama;
        }
    }

    $attendanceForMaster[$mId] = [
        'status' => $statusK,
        'tidak_jelas_kabarnya' => $isTidakJelas,
    ];
}

// 3. Generate ID Laporan Unik (contoh: rep-20261120-xxxx)
$reportId = 'rep-' . date('Ymd') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);

// 4. Validasi & Optimasi Media Dokumentasi (gambar atau video; tidak ada placeholder)
$compressedImages = null;
$videoUpload = null;
$videoPosterJpg = '';
$mediaType = 'image';

if (isset($_FILES['dokumentasi']) && $_FILES['dokumentasi']['error'] === UPLOAD_ERR_OK) {
    $tmpPath = $_FILES['dokumentasi']['tmp_name'];
    $finfo = new \finfo(FILEINFO_MIME_TYPE);
    $detectedMime = (string)($finfo->file($tmpPath) ?: ($_FILES['dokumentasi']['type'] ?? ''));

    $videoMimeToExt = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mp4',
        'video/x-matroska' => 'webm',
        'video/3gpp' => 'mp4',
    ];

    if (isset($videoMimeToExt[$detectedMime])) {
        $maxVideoBytes = 15 * 1024 * 1024;
        $fileSize = (int)($_FILES['dokumentasi']['size'] ?? 0);
        if ($fileSize > 0 && $fileSize <= $maxVideoBytes) {
            $rawVideo = file_get_contents($tmpPath);
            if ($rawVideo !== false && $rawVideo !== '') {
                $mediaType = 'video';
                $videoUpload = [
                    'ext' => $videoMimeToExt[$detectedMime],
                    'mime' => $detectedMime === 'video/webm' || $detectedMime === 'video/x-matroska' ? 'video/webm' : 'video/mp4',
                    'body' => $rawVideo,
                ];
                $posterB64 = trim((string)($_POST['dokumentasi_poster_b64'] ?? ''));
                if (preg_match('/^data:image\/[a-zA-Z0-9+.-]+;base64,(.+)$/', $posterB64, $m)) {
                    $decodedPoster = base64_decode($m[1], true);
                    if ($decodedPoster !== false && $decodedPoster !== '') {
                        $tmpPoster = tempnam(sys_get_temp_dir(), 'mai_poster_');
                        if ($tmpPoster !== false) {
                            file_put_contents($tmpPoster, $decodedPoster);
                            try {
                                $posterRes = ImageProcessor::processAndCompressDual($tmpPoster, 1280, 78);
                                $videoPosterJpg = (string)($posterRes['jpg'] ?? '');
                            } catch (\Throwable $e) {
                                error_log("Gagal kompresi poster video: " . $e->getMessage());
                            }
                            @unlink($tmpPoster);
                        }
                    }
                }
            }
        }
    } else {
        try {
            $compressedImages = ImageProcessor::processAndCompressDual($tmpPath, 1280, 78);
        } catch (\Throwable $e) {
            error_log("Gagal kompresi foto dokumentasi: " . $e->getMessage());
        }
    }
}

$hasValidImage = $compressedImages && ($compressedImages['webp'] !== null || $compressedImages['jpg'] !== '');
$hasValidVideo = $videoUpload !== null;
if (!$hasValidImage && !$hasValidVideo) {
    $jsonFail(422, 'foto', 'Media dokumentasi wajib diunggah dalam format gambar atau video (maksimal 15 MB).');
    header('Location: ./?error=foto');
    exit;
}

// 5. Susun Payload Laporan Lengkap
$dokFolder = Config::get('storage.folders.dokumentasi', 'dokumentasi/');
if ($mediaType === 'video' && $videoUpload !== null) {
    $primaryExt = $videoUpload['ext'];
    $primaryMime = $videoUpload['mime'];
    $primaryBody = $videoUpload['body'];
    $dokS3Path = $dokFolder . $reportId . '.' . $primaryExt;
    $dokPosterPath = $videoPosterJpg !== '' ? ($dokFolder . $reportId . '.jpg') : '';
} else {
    $primaryExt = $compressedImages['webp'] !== null ? 'webp' : 'jpg';
    $primaryMime = $primaryExt === 'webp' ? 'image/webp' : 'image/jpeg';
    $primaryBody = $compressedImages['webp'] ?? $compressedImages['jpg'];
    $dokS3Path = $dokFolder . $reportId . '.' . $primaryExt;
    $dokPosterPath = '';
}

$reportPayload = [
    'id' => $reportId,
    'tim_id' => $timId,
    'nama_tim' => $namaTim,
    'tanggal' => $tanggal,
    'jam_mulai' => $jamMulai,
    'jam_selesai' => $jamSelesai,
    'tempat' => $tempat,
    'tema' => $tema,
    'mentor' => $mentorNama,
    'moderator' => $moderator,
    'tilawah' => $tilawah,
    'tadabbur_petugas' => $tadabburPetugas,
    'tadabbur_surah_ayat' => $tadabburSurahAyat,
    'tadabbur_inti' => $tadabburInti,
    'kultum_petugas' => $kultumPetugas,
    'kultum_judul_inti' => $kultumJudulInti,
    'doa_petugas' => $doaPetugas,
    'hadir' => $hadirList,
    'izin' => $izinList,
    'izin_keterangan' => $izinKeterangan,
    'absen' => $absenList,
    'tidak_jelas_kabarnya' => $tidakJelasList,
    'media_type' => $mediaType,
    'dokumentasi_poster_path' => $dokPosterPath,
    'created_at' => date('c'),
];

// 6. Upload Media Dokumentasi Utama ke S3
$s3 = new S3Client();
$dokUploaded = $s3->putObject($dokS3Path, $primaryBody, $primaryMime, false);

// 7. Enkripsi dan Kompresi Data Laporan Privat
$cryptoResult = Crypto::encryptData($reportPayload);
$laporanFolder = Config::get('storage.folders.laporan_json', 'laporan_json/');
$laporanS3Path = $laporanFolder . $reportId . '.enc';
$laporanUploaded = $dokUploaded && $s3->putObject($laporanS3Path, $cryptoResult['ciphertext_raw'], 'application/octet-stream', false);

if (!$dokUploaded || !$laporanUploaded) {
    $jsonFail(502, 'storage', 'Gagal mengunggah laporan ke penyimpanan S3. Silakan coba lagi.');
    header('Location: ./?error=storage');
    exit;
}

// 8. Update Local Pointer Registry (pointer_laporan.json)
Storage::savePointer('laporan', [
    'id' => $reportId,
    'tim_id' => $timId,
    'nama_tim' => $namaTim,
    'mentor' => (string)($reportPayload['mentor'] ?? ''),
    'tanggal' => $tanggal,
    'jam_mulai' => $jamMulai,
    'jam_selesai' => $jamSelesai,
    'tempat' => $tempat,
    'tema' => $tema,
    'hadir_count' => count($reportPayload['hadir'] ?? []),
    'izin_count' => count($reportPayload['izin'] ?? []),
    'absen_count' => count($reportPayload['absen'] ?? []),
    'media_type' => $mediaType,
    's3_path' => $laporanS3Path,
    'dokumentasi_path' => $dokS3Path,
    'dokumentasi_poster_path' => $dokPosterPath,
    'created_at' => date('c'),
    'crypto' => [
        'key' => $cryptoResult['key_b64'],
        'iv' => $cryptoResult['iv_b64'],
        'tag' => $cryptoResult['tag_b64'],
    ],
]);

// 9. Antrekan tugas sekunder (salinan .jpg, og_meta, dan update status keaktifan) agar submit instan
$ogMetaFolder = Config::get('storage.folders.og_meta', 'og_meta/');
$ogMetaS3Path = $ogMetaFolder . $reportId . '.json';
$ogImageRef = $dokPosterPath !== '' ? $dokPosterPath : $dokS3Path;
$ogMetaPayload = [
    'title' => "Laporan Mentoring {$namaTim}",
    'description' => "Tema: {$tema} | Waktu: " . Watobot::formatTanggalIndonesia($tanggal) . " | Tempat: {$tempat}",
    'image' => $ogImageRef,
    'tim' => $namaTim,
];

$compatJpgBody = '';
if ($mediaType === 'video' && $videoPosterJpg !== '') {
    $compatJpgBody = $videoPosterJpg;
} elseif ($mediaType === 'image' && $primaryExt === 'webp' && !empty($compressedImages['jpg'])) {
    $compatJpgBody = (string)$compressedImages['jpg'];
}

$postQueueFile = Config::getSecureDir() . '/post_submit_queue.json';
$postLockFile = Config::getSecureDir() . '/post_submit_queue.lock';
$lockFp = @fopen($postLockFile, 'c+');
if ($lockFp !== false) {
    @flock($lockFp, LOCK_EX);
}
$postQueue = JsonFile::read($postQueueFile, []);
if (!is_array($postQueue)) {
    $postQueue = [];
}
$postQueue[] = [
    'report_id' => $reportId,
    'tim_id' => $timId,
    'attendance' => $attendanceForMaster,
    'og_meta_path' => $ogMetaS3Path,
    'og_meta_json' => json_encode($ogMetaPayload, JSON_UNESCAPED_SLASHES),
    'compat_jpg_path' => $compatJpgBody !== '' ? ($dokFolder . $reportId . '.jpg') : '',
    'compat_jpg_b64' => $compatJpgBody !== '' ? base64_encode($compatJpgBody) : '',
    'attempts' => 0,
    'created_at' => date('c'),
];
JsonFile::writeAtomic($postQueueFile, $postQueue);
if ($lockFp !== false) {
    @flock($lockFp, LOCK_UN);
    @fclose($lockFp);
}

// 10. Antrekan Laporan ke WhatsApp Group via Watobot API (dikirim di latar belakang).
$botChannel = Watobot::resolveChannelForTeam($timId, $namaTim);
$botMessage = Watobot::buildMessageText($reportPayload);
$botQueued = false;
if (!Watobot::isEnabled($botChannel)) {
    $botResult = ['success' => false, 'disabled' => true];
} else {
    BotQueue::enqueue($reportId, $botMessage, [
        'nama_tim' => $namaTim,
        'tanggal' => $tanggal,
    ], $botChannel);
    $botResult = ['success' => false, 'queued' => true];
    $botQueued = true;
}

// 11. Redirect ke Halaman Laporan Lengkap (view?id=<id_laporan>) atau kembalikan JSON jika AJAX/PWA
$query = 'view?id=' . urlencode($reportId) . '&sent=' . ($botResult['success'] ? '1' : '0') . '&post=1';
if ($botQueued) {
    $query .= '&queued=1';
}
if ($isAjax) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'report_id' => $reportId,
        'view_url' => $query,
        'bot_sent' => !empty($botResult['success']),
        'bot_queued' => $botQueued,
        'message' => 'Laporan berhasil disimpan dan dipublikasikan.',
    ]);
    exit;
}
header('Location: ' . $query);
exit;
