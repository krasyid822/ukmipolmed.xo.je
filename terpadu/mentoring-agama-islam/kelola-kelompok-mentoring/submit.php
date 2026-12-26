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
use Mentoring\ReportRepository;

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
$editId = trim((string)($_POST['edit_id'] ?? ''));
$isEditMode = ($editId !== '');
$existingPointer = null;
$existingReport = null;
$timId = trim($_POST['tim_id'] ?? '');

if ($isEditMode) {
    $existingPointer = Storage::findPointer('laporan', $editId);
    $existingReport = $existingPointer ? ReportRepository::load($editId) : null;
    if (!$existingPointer || !$existingReport) {
        $jsonFail(404, 'not_found', 'Laporan yang akan diedit tidak ditemukan.');
        ukmi_respond_error(404, false, [
            'headline' => 'Laporan Tidak Ditemukan',
            'message' => 'Laporan yang akan diedit tidak ditemukan (404)',
            'subdesc' => 'Periksa kembali tautan laporan Anda.',
            'actions' => [['label' => '← Lihat Kalender Mingguan', 'href' => mentoring_base_path(__DIR__) . 'kalender', 'style' => 'primary']],
        ]);
    }
    $timId = (string)($existingReport['tim_id'] ?? ($existingPointer['tim_id'] ?? $timId));
}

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

if ($isEditMode) {
    if (!Biometric::canSubmitterEditReport($verified, $existingReport, $existingPointer)) {
        $jsonFail(403, 'edit_forbidden', 'Akses ditolak: mode edit langsung hanya dapat diakses oleh pengisi laporan ini dengan biometrik yang sesuai. Admin dapat mengedit lewat dasbor admin.');
        ukmi_respond_error(403, false, [
            'headline' => 'Akses Edit Ditolak',
            'message' => 'Mode edit langsung hanya dapat diakses oleh pengisi laporan ini dengan biometrik yang sesuai. (403)',
            'subdesc' => 'Admin dapat mengedit laporan melalui dasbor admin.',
            'actions' => [['label' => '← Kembali ke Laporan', 'href' => mentoring_base_path(__DIR__) . 'view?id=' . rawurlencode($editId), 'style' => 'primary']],
        ]);
    }
} elseif (!Biometric::isTeamAllowedForEntity((string)($verified['entity_type'] ?? ''), (string)($verified['entity_id'] ?? ''), $timId)) {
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
$catatanMode = (($_POST['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks';
$catatanMentoring = $catatanMode === 'teks'
    ? mb_substr(trim((string)($_POST['catatan_mentoring'] ?? '')), 0, 50000)
    : '';
$catatanLinks = [];
$catatanPoin = [];
if ($catatanMode === 'link') {
    $parsedLinks = ReportRepository::normalizeCatatanLinks((string)($_POST['catatan_links'] ?? ''));
    if (empty($parsedLinks['ok'])) {
        $jsonFail(422, 'catatan_link', (string)($parsedLinks['error'] ?? 'Link catatan tidak valid.'));
        header('Location: ./?error=catatan_link');
        exit;
    }
    $catatanLinks = $parsedLinks['links'];

    $parsedPoin = ReportRepository::normalizeCatatanPoin((string)($_POST['catatan_poin'] ?? ''));
    if (empty($parsedPoin['ok'])) {
        $jsonFail(422, 'catatan_poin', (string)($parsedPoin['error'] ?? 'Poin catatan tidak valid.'));
        header('Location: ./?error=catatan_poin');
        exit;
    }
    $catatanPoin = $parsedPoin['points'];
}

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

// 3. Generate ID Laporan Unik (contoh: rep-20261120-xxxx) atau gunakan ID lama saat mode edit
$reportId = $isEditMode ? $editId : ('rep-' . date('Ymd') . '-' . substr(bin2hex(random_bytes(4)), 0, 8));

if ($isEditMode && is_array($existingReport)) {
    $updated = $existingReport;
    $updated['tim_id'] = $timId;
    $updated['nama_tim'] = $namaTim;
    $updated['tanggal'] = $tanggal;
    $updated['jam_mulai'] = $jamMulai;
    $updated['jam_selesai'] = $jamSelesai;
    $updated['tempat'] = $tempat;
    $updated['tema'] = $tema;
    $updated['mentor'] = $mentorNama;
    $updated['moderator'] = $moderator;
    $updated['tilawah'] = $tilawah;
    $updated['tadabbur_petugas'] = $tadabburPetugas;
    $updated['tadabbur_surah_ayat'] = $tadabburSurahAyat;
    $updated['tadabbur_inti'] = $tadabburInti;
    $updated['kultum_petugas'] = $kultumPetugas;
    $updated['kultum_judul_inti'] = $kultumJudulInti;
    $updated['doa_petugas'] = $doaPetugas;
    $updated['catatan_mode'] = $catatanMode;
    $updated['catatan_links'] = $catatanLinks;
    $updated['catatan_poin'] = $catatanPoin;
    $updated['catatan_mentoring'] = $catatanMentoring;
    $updated['hadir'] = $hadirList;
    $updated['izin'] = $izinList;
    $updated['izin_keterangan'] = $izinKeterangan;
    $updated['absen'] = $absenList;
    $updated['tidak_jelas_kabarnya'] = $tidakJelasList;
    $updated['updated_at'] = date('c');

    $editor = [
        'entity_type' => (string)($verified['entity_type'] ?? 'mentor'),
        'entity_id' => (string)($verified['entity_id'] ?? ''),
        'name' => (string)($verified['name'] ?? $verified['entity_name'] ?? $mentorNama ?: 'Pengisi Laporan'),
    ];
    $updated = ReportRepository::appendEditHistory($existingReport, $updated, $editor);

    if (!ReportRepository::save($updated)) {
        $jsonFail(500, 'save_failed', 'Gagal menyimpan perubahan laporan. Silakan coba lagi.');
        header('Location: ./?edit=' . urlencode($editId) . '&error=storage');
        exit;
    }

    $editViewUrl = 'view?id=' . urlencode($editId) . '&edited=1';
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'report_id' => $editId,
            'view_url' => $editViewUrl,
            'message' => 'Perubahan laporan berhasil disimpan.',
        ]);
        exit;
    }
    header('Location: ' . $editViewUrl, true, 303);
    exit;
}

// 4. Validasi & Optimasi Media Dokumentasi (gambar atau video; tidak ada placeholder)
$compressedImages = null;
$videoUpload = null;
$videoPosterJpg = '';
$videoPosterAvif = '';

/** Rata-rata kecerahan (0-255) dari biner gambar; 255 bila tidak dapat dihitung. */
$posterBrightness = static function (string $bin): float {
    if ($bin === '' || !function_exists('imagecreatefromstring')) return 255.0;
    $im = @imagecreatefromstring($bin);
    if (!$im) return 255.0;
    $tiny = imagecreatetruecolor(16, 16);
    imagecopyresampled($tiny, $im, 0, 0, 0, 0, 16, 16, imagesx($im), imagesy($im));
    $sum = 0;
    for ($y = 0; $y < 16; $y++) {
        for ($x = 0; $x < 16; $x++) {
            $c = imagecolorat($tiny, $x, $y);
            $sum += (($c >> 16) & 255) * 0.299 + (($c >> 8) & 255) * 0.587 + ($c & 255) * 0.114;
        }
    }
    if (PHP_VERSION_ID < 80000) { imagedestroy($im); }
    if (PHP_VERSION_ID < 80000) { imagedestroy($tiny); }
    return $sum / 256;
};

/** Ekstrak frame representatif (bukan hitam) dari video via ffmpeg bila tersedia. */
$posterFromFfmpeg = static function (string $videoPath): string {
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (!function_exists('exec') || !function_exists('shell_exec') || in_array('exec', $disabled, true) || in_array('shell_exec', $disabled, true)) return '';
    $bin = @shell_exec('command -v ffmpeg 2>/dev/null');
    $bin = is_string($bin) ? trim($bin) : '';
    if ($bin === '') return '';
    $out = tempnam(sys_get_temp_dir(), 'mai_pf_') . '.jpg';
    $cmd = escapeshellarg($bin) . ' -v error -y -i ' . escapeshellarg($videoPath)
        . ' -vf ' . escapeshellarg("thumbnail=90,scale='min(1280,iw)':-2")
        . ' -frames:v 1 -q:v 4 ' . escapeshellarg($out) . ' 2>&1';
    @exec($cmd);
    $body = is_file($out) ? (string)file_get_contents($out) : '';
    @unlink($out);
    return $body;
};

/** Konversi JPEG ke AVIF terkompresi (kosong bila GD tidak mendukung AVIF). */
$posterToAvif = static function (string $jpg): string {
    if ($jpg === '' || !function_exists('imageavif') || !function_exists('imagecreatefromstring')) return '';
    $im = @imagecreatefromstring($jpg);
    if (!$im) return '';
    ob_start();
    $ok = @imageavif($im, null, 50, 6);
    $out = (string)ob_get_clean();
    if (PHP_VERSION_ID < 80000) { imagedestroy($im); }
    return $ok ? $out : '';
};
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
                // Poster dari klien kosong/hitam -> ganti dengan frame hasil ffmpeg.
                if ($videoPosterJpg === '' || $posterBrightness($videoPosterJpg) < 18) {
                    $ffJpg = $posterFromFfmpeg($tmpPath);
                    if ($ffJpg !== '' && $posterBrightness($ffJpg) >= $posterBrightness($videoPosterJpg)) {
                        $videoPosterJpg = $ffJpg;
                    }
                }
                if ($videoPosterJpg !== '') {
                    $videoPosterAvif = $posterToAvif($videoPosterJpg);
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
    $dokPosterPath = $videoPosterAvif !== ''
        ? ($dokFolder . $reportId . '.avif')
        : ($videoPosterJpg !== '' ? ($dokFolder . $reportId . '.jpg') : '');
} else {
    $primaryExt = $compressedImages['webp'] !== null ? 'webp' : 'jpg';
    $primaryMime = $primaryExt === 'webp' ? 'image/webp' : 'image/jpeg';
    $primaryBody = $compressedImages['webp'] ?? $compressedImages['jpg'];
    $dokS3Path = $dokFolder . $reportId . '.' . $primaryExt;
    $dokPosterPath = '';
}

$submittedBy = [
    'entity_type' => (string)($verified['entity_type'] ?? ''),
    'entity_id' => (string)($verified['entity_id'] ?? ''),
    'name' => (string)($verified['name'] ?? $verified['entity_name'] ?? $mentorNama),
];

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
    'catatan_mode' => $catatanMode,
    'catatan_links' => $catatanLinks,
    'catatan_poin' => $catatanPoin,
    'catatan_mentoring' => $catatanMentoring,
    'hadir' => $hadirList,
    'izin' => $izinList,
    'izin_keterangan' => $izinKeterangan,
    'absen' => $absenList,
    'tidak_jelas_kabarnya' => $tidakJelasList,
    'media_type' => $mediaType,
    'dokumentasi_poster_path' => $dokPosterPath,
    'submitted_by' => $submittedBy,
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
if ($catatanMode === 'link') {
    MasterData::updateTeamCatatanSettings($timId, 'link', $catatanLinks);
} elseif (($selectedTeam['catatan_mode'] ?? 'teks') === 'link') {
    MasterData::updateTeamCatatanSettings($timId, 'teks', []);
}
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
    'submitted_by' => $submittedBy,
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
$ogImageRef = $videoPosterJpg !== '' ? ($dokFolder . $reportId . '.jpg') : ($dokPosterPath !== '' ? $dokPosterPath : $dokS3Path);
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
    'poster_avif_path' => $videoPosterAvif !== '' ? ($dokFolder . $reportId . '.avif') : '',
    'poster_avif_b64' => $videoPosterAvif !== '' ? base64_encode($videoPosterAvif) : '',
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
