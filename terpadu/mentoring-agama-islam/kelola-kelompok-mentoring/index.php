<?php
/**
 * index.php — Formulir Input Pelaporan Mentoring Publik
 * Sesuai AGENTS.md Bagian 4A:
 * - Searchable dropdown pada semua <select>
 * - Live preview gambar & client-side compression
 * - Dynamic loading mentee berdasarkan Tim Mentoring
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';
session_start();

use Mentoring\Biometric;
use Mentoring\BirthdayReminder;
use Mentoring\MasterData;
use Mentoring\ReportRepository;
use Mentoring\Storage;

$editId = trim((string)($_GET['edit'] ?? ''));
$isEditMode = false;
$editReport = null;
$editPrefill = null;
if ($editId !== '') {
    $editPointer = Storage::findPointer('laporan', $editId);
    $editReport = $editPointer ? ReportRepository::load($editId) : null;
    if (!$editPointer || !$editReport) {
        ukmi_respond_error(404, false, [
            'headline' => 'Laporan Tidak Ditemukan',
            'message' => 'Laporan dengan ID tersebut tidak ditemukan. (404)',
            'subdesc' => 'Periksa kembali tautan laporan yang ingin diubah.',
            'actions' => [
                ['label' => 'Lihat Kalender Mingguan', 'href' => mentoring_base_path(__DIR__) . 'kalender', 'style' => 'primary'],
            ],
        ]);
    }
    $editTimId = (string)($editReport['tim_id'] ?? ($editPointer['tim_id'] ?? ''));
    $verified = Biometric::checkVerified($editTimId);
    if (!$verified) {
        $cookieToken = Biometric::getDeviceCookie();
        if ($cookieToken !== '') {
            $verified = Biometric::verifyOfflineToken($cookieToken, $editTimId);
        }
    }
    if (!Biometric::canSubmitterEditReport($verified, $editReport, $editPointer)) {
        ukmi_respond_error(403, false, [
            'headline' => 'Akses Edit Ditolak',
            'message' => 'Mode edit langsung hanya dapat diakses oleh pengisi laporan ini dengan biometrik yang sesuai. (403)',
            'subdesc' => 'Admin dapat mengedit laporan melalui dasbor admin.',
            'actions' => [
                ['label' => 'Kembali ke Laporan', 'href' => mentoring_base_path(__DIR__) . 'view?id=' . rawurlencode($editId), 'style' => 'primary'],
            ],
        ]);
    }
    $isEditMode = true;
    $editPrefill = [
        'id' => $editId,
        'tim_id' => $editTimId,
        'tanggal' => (string)($editReport['tanggal'] ?? date('Y-m-d')),
        'jam_mulai' => (string)($editReport['jam_mulai'] ?? '16:00'),
        'jam_selesai' => (string)($editReport['jam_selesai'] ?? '17:30'),
        'tempat' => (string)($editReport['tempat'] ?? ''),
        'mentor' => (string)($editReport['mentor'] ?? ''),
        'tema' => (string)($editReport['tema'] ?? ''),
        'moderator' => (string)($editReport['moderator'] ?? ''),
        'tilawah' => (string)($editReport['tilawah'] ?? ''),
        'tadabbur_petugas' => (string)($editReport['tadabbur_petugas'] ?? ''),
        'tadabbur_surah_ayat' => (string)($editReport['tadabbur_surah_ayat'] ?? ''),
        'tadabbur_inti' => (string)($editReport['tadabbur_inti'] ?? ''),
        'kultum_petugas' => (string)($editReport['kultum_petugas'] ?? ''),
        'kultum_judul_inti' => (string)($editReport['kultum_judul_inti'] ?? ''),
        'doa_petugas' => (string)($editReport['doa_petugas'] ?? ''),
        'catatan_mode' => ((string)($editReport['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks',
        'catatan_mentoring' => (string)($editReport['catatan_mentoring'] ?? ''),
        'catatan_links' => ReportRepository::formatCatatanLinksForTextarea(is_array($editReport['catatan_links'] ?? null) ? $editReport['catatan_links'] : []),
        'catatan_poin' => ReportRepository::formatCatatanPoinForTextarea(is_array($editReport['catatan_poin'] ?? null) ? $editReport['catatan_poin'] : []),
        'hadir' => array_values(array_map('strval', is_array($editReport['hadir'] ?? null) ? $editReport['hadir'] : [])),
        'izin' => array_values(array_map('strval', is_array($editReport['izin'] ?? null) ? $editReport['izin'] : [])),
        'izin_keterangan' => is_array($editReport['izin_keterangan'] ?? null) ? $editReport['izin_keterangan'] : new \stdClass(),
        'absen' => array_values(array_map('strval', is_array($editReport['absen'] ?? null) ? $editReport['absen'] : [])),
        'tidak_jelas_kabarnya' => array_values(array_map('strval', is_array($editReport['tidak_jelas_kabarnya'] ?? null) ? $editReport['tidak_jelas_kabarnya'] : [])),
    ];
}

$teams = MasterData::getTeamsForForm();
$masterData = MasterData::loadAll();
$todayBirthdays = BirthdayReminder::getTodayBirthdays($masterData);
$frequentPlaces = ReportRepository::frequentPlaces(30);

$mentors = [];
$seenMentorNames = [];
foreach (($masterData['mentors'] ?? []) as $m) {
    $nama = trim((string)($m['nama_lengkap'] ?? ''));
    $status = (string)($m['status'] ?? 'Aktif');
    if ($nama === '' || $status === 'Tidak Aktif') {
        continue;
    }
    $key = mb_strtolower($nama);
    if (isset($seenMentorNames[$key])) {
        continue;
    }
    $seenMentorNames[$key] = true;
    $mentors[] = $nama;
}
usort($mentors, static fn(string $a, string $b): int => strcasecmp($a, $b));

$formError = match ((string)($_GET['error'] ?? '')) {
    'wajib' => 'Data pertemuan belum lengkap. Isi tempat dan tema terlebih dahulu.',
    'foto' => 'Media dokumentasi wajib diunggah dalam format gambar atau video (maksimal 15 MB).',
    'storage' => 'Gagal mengunggah laporan ke penyimpanan S3. Silakan coba lagi.',
    'catatan_link' => 'Link catatan pada poin 5 tidak valid. Gunakan format https://... atau "Label | https://..." (1 link per baris).',
    default => '',
};
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $isEditMode ? 'Edit Laporan Mentoring Agama Islam' : 'Formulir Pelaporan Mentoring Agama Islam' ?></title>
    <link rel="icon" type="image/jpeg" href="public/assets/img/favicon.jpeg">
    <!-- PWA Metadata (Input Laporan) -->
    <link rel="manifest" href="manifest-laporan.webmanifest">
    <meta name="theme-color" content="#0284c7">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="Laporan MAI">
    <link rel="apple-touch-icon" href="public/assets/img/favicon.jpeg">
    <!-- SEO & Metadata -->
    <meta name="description" content="Formulir resmi pelaporan kegiatan mentoring Agama Islam UKMI Politeknik Negeri Medan.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="public/assets/css/style.css?v=27">
    <link rel="stylesheet" href="public/assets/css/biometric.css?v=11">
    <link rel="stylesheet" href="public/assets/css/pwa.css?v=4">
    <style>
        .catatan-link-banner { background: rgba(2, 132, 199, 0.12); border: 1px solid rgba(56, 189, 248, 0.35); color: #bae6fd; padding: 10px 12px; border-radius: 8px; font-size: 0.82rem; margin-bottom: 10px; line-height: 1.5; }
        [data-theme="light"] .catatan-link-banner { background: rgba(2, 132, 199, 0.08); border-color: rgba(2, 132, 199, 0.35); color: #075985; }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>
<?php mentoring_biometric_gate(); ?>

<div class="container container--report">
    <?php if ($formError !== ''): ?>
        <div class="mai-top-alert" style="background: rgba(239, 68, 68, 0.12); border: 1px solid rgba(239, 68, 68, 0.5); color: #fca5a5; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 0.9rem;">
            <?= htmlspecialchars($formError) ?>
        </div>
    <?php endif; ?>

    <header class="page-header">
        <h1 class="page-title"><?= $isEditMode ? 'Edit Laporan Mentoring Agama Islam' : 'Pelaporan Mentoring Agama Islam' ?></h1>
        <p class="page-subtitle">Unit Kegiatan Mahasiswa Islam (UKMI) Politeknik Negeri Medan</p>
    </header>

    <?php if ($isEditMode): ?>
        <div class="mai-top-alert" style="background: rgba(2, 132, 199, 0.12); border: 1px solid rgba(56, 189, 248, 0.45); color: #bae6fd; padding: 12px 16px; border-radius: 10px; margin-bottom: 16px; font-size: 0.9rem; display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
            <span>Mode edit laporan aktif. Perubahan dicatat otomatis oleh sistem.</span>
            <a href="view?id=<?= htmlspecialchars(rawurlencode($editId)) ?>" style="color: #38bdf8; font-weight: 600; text-decoration: none;">← Kembali ke Laporan</a>
        </div>
    <?php endif; ?>

    <?= BirthdayReminder::renderBanner($todayBirthdays, 'ultah') ?>

    <div class="mai-report-layout">
        <aside class="mai-side-rail mai-side-left" aria-label="Status &amp; Kontrol Formulir">
            <!-- PWA Status & Offline Queue -->
            <div id="pwaStatusBar" class="pwa-status-bar">
                <div class="pwa-status-left">
                    <span class="pwa-dot"></span>
                    <span id="pwaStatusText">Memeriksa koneksi...</span>
                </div>
                <div class="pwa-status-actions">
                    <button type="button" id="pwaBtnSyncNow" class="pwa-btn-mini success" style="display:none;">Sinkronkan Sekarang</button>
                    <button type="button" id="btnSwitchBiometric" class="pwa-btn-mini" style="display:none;">Beralih Biometrik</button>
                    <button type="button" id="btnClearForm" class="pwa-btn-mini danger">Bersihkan Form</button>
                </div>
            </div>

            <div id="offlineQueuePanel" class="pwa-queue-panel">
                <div class="pwa-queue-head">
                    <div class="pwa-queue-title">Antrean Laporan Offline</div>
                </div>
                <div id="offlineQueueList" class="pwa-queue-list"></div>
            </div>
        </aside>

        <aside class="mai-side-rail mai-side-right" aria-label="Instalasi &amp; Pemulihan Draft">
            <div id="pwaInstallBanner" class="pwa-install-banner">
                <div class="pwa-install-info">
                    <div class="pwa-install-title">Instal Aplikasi Laporan MAI</div>
                    <div class="pwa-install-desc">Pasang di layar utama untuk akses cepat &amp; pengisian laporan saat offline.</div>
                </div>
                <div class="pwa-install-actions">
                    <button type="button" id="pwaBtnInstall" class="pwa-btn-mini">Instal Aplikasi</button>
                    <button type="button" id="pwaBtnDismissInstall" class="pwa-btn-mini danger">Nanti</button>
                </div>
            </div>

            <div id="pwaIosGuide" class="pwa-ios-guide">
                <div class="pwa-ios-header">
                    <div class="pwa-ios-title">Pasang Aplikasi di iPhone / iPad (Safari)</div>
                    <button type="button" id="pwaBtnDismissIos" class="pwa-btn-mini danger">Tutup</button>
                </div>
                <p class="pwa-ios-note">
                    "Yes, Progressive Web Apps (PWAs) work on iOS, but they are installed manually via the Safari Share menu using the Add to Home Screen option, as iOS does not support automatic install prompts."
                </p>
                <ol class="pwa-ios-steps">
                    <li>Ketuk ikon <b>Share (Bagikan)</b> di bilah bawah/atas Safari.</li>
                    <li>Gulir ke bawah lalu pilih <b>Add to Home Screen (Tambah ke Layar Utama)</b>.</li>
                    <li>Ketuk <b>Add (Tambah)</b> di pojok kanan atas.</li>
                </ol>
            </div>

            <div id="laporanDraftBanner" style="display:none; background: rgba(16, 185, 129, 0.12); border: 1px solid rgba(16, 185, 129, 0.35); color: #6ee7b7; padding: 10px 14px; border-radius: 10px; margin-bottom: 16px; font-size: 0.85rem; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                <span>Progres pengisian laporan terakhir Anda dipulihkan otomatis.</span>
                <button type="button" id="btnDismissDraftBanner" style="background: rgba(16, 185, 129, 0.15); border: 1px solid rgba(16, 185, 129, 0.45); color: #6ee7b7; padding: 4px 10px; border-radius: 7px; font-size: 0.78rem; font-weight: 600; cursor: pointer; font-family: inherit;">Tutup</button>
            </div>
        </aside>

        <form action="submit" method="POST" enctype="multipart/form-data" id="reportForm" class="mai-report-form" novalidate>
        <?php if ($isEditMode): ?>
            <input type="hidden" name="edit_id" value="<?= htmlspecialchars($editId) ?>">
        <?php endif; ?>
        
        <!-- BAGIAN 1: IDENTITAS PERTEMUAN -->
        <div class="card">
            <h2 class="card-title">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"></path></svg>
                1. Data Pertemuan & Kelompok
            </h2>

            <div class="form-grid">
                <div class="form-group col-span-2">
                    <label for="tim_id">Pilih Kelompok Mentoring:</label>
                    <select name="tim_id" id="tim_id" class="form-control searchable" required>
                        <option value="">-- Pilih Kelompok Mentoring --</option>
                        <?php foreach ($teams as $t): ?>
                            <?php $tLevel = strtoupper(trim((string)($t['level'] ?? ''))); ?>
                            <option value="<?= htmlspecialchars($t['id']) ?>">
                                <?= htmlspecialchars($t['nama_tim']) ?><?= $tLevel !== '' ? ' [' . htmlspecialchars($tLevel) . ']' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small id="teamRequiredHint" style="color: #fbbf24; font-size: 0.82rem; margin-top: 6px; display: block;">
                        Pilih Kelompok Mentoring terlebih dahulu untuk mengisi formulir laporan.
                    </small>
                </div>

                <div class="form-group">
                    <label for="tanggal">Tanggal Pertemuan:</label>
                    <input type="date" name="tanggal" id="tanggal" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>

                <div class="form-group">
                    <label>Rentang Waktu:</label>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <input type="time" name="jam_mulai" class="form-control" value="16:00" required>
                        <span>s/d</span>
                        <input type="time" name="jam_selesai" class="form-control" value="17:30" required>
                    </div>
                </div>

                <div class="form-group">
                    <label for="tempat">Tempat Pelaksanaan:</label>
                    <input type="text" name="tempat" id="tempat" class="form-control" placeholder="Contoh: Masjid Al-Ihtida Lantai 2" autocomplete="off" required>
                </div>

                <div class="form-group">
                    <label for="mentor_nama">Nama Pendamping / Mentor:</label>
                    <select name="mentor_nama" id="mentor_nama" class="form-control searchable" required>
                        <option value="">-- Pilih Pendamping / Mentor --</option>
                        <?php foreach ($mentors as $mentorNama): ?>
                            <option value="<?= htmlspecialchars($mentorNama) ?>"><?= htmlspecialchars($mentorNama) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <small style="color: var(--text-muted); font-size: 0.78rem; margin-top: 4px; display: block;">
                        Otomatis terisi sesuai kelompok; dapat diganti jika mentor berhalangan / titip kelompok lain.
                    </small>
                </div>

                <div class="form-group col-span-2">
                    <label for="tema">Tema Pembahasan:</label>
                    <input type="text" name="tema" id="tema" class="form-control" placeholder="Contoh: Urgensi Menuntut Ilmu & Adab Penuntut Ilmu" required>
                </div>
            </div>
        </div>

        <!-- BAGIAN 2: SUSUNAN PETUGAS KEGIATAN -->
        <div class="card">
            <h2 class="card-title">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                2. Petugas Sesi Mentoring
            </h2>

            <div class="form-grid">
                <div class="form-group">
                    <label for="moderator">Moderator:</label>
                    <select name="moderator" id="moderator" class="form-control searchable member-select">
                        <option value="">-- Pilih Moderator --</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="tilawah">Tilawah Al-Qur'an:</label>
                    <input type="text" name="tilawah" id="tilawah" class="form-control" placeholder="Contoh: QS. Al-Baqarah: 1-20 / Juz 1 Hal 1-5">
                </div>

                <div class="form-group">
                    <label for="doa_petugas">Petugas Do'a:</label>
                    <select name="doa_petugas" id="doa_petugas" class="form-control searchable member-select">
                        <option value="">-- Pilih Petugas Do'a --</option>
                    </select>
                </div>

                <!-- 1 Label Baris Mewakili Tadabbur -->
                <div class="form-group col-span-2">
                    <label>Tadabbur Al-Qur'an:</label>
                    <div class="field-stack-group">
                        <div class="field-row-top">
                            <select name="tadabbur_petugas" id="tadabbur_petugas" class="form-control searchable member-select">
                                <option value="">-- Pilih Petugas Tadabbur --</option>
                            </select>
                            <input type="text" name="tadabbur_surah_ayat" id="tadabbur_surah_ayat" class="form-control" placeholder="Surah & Ayat (Contoh: QS. Al-Alaq: 1-5)">
                        </div>
                        <input type="text" name="tadabbur_inti" id="tadabbur_inti" class="form-control" placeholder="Inti pembahasan / pelajaran penting dari tadabbur...">
                    </div>
                </div>

                <!-- 1 Label Baris Mewakili Kultum -->
                <div class="form-group col-span-2">
                    <label>Kultum:</label>
                    <div class="field-stack-group">
                        <select name="kultum_petugas" id="kultum_petugas" class="form-control searchable member-select">
                            <option value="">-- Pilih Petugas Kultum --</option>
                        </select>
                        <input type="text" name="kultum_judul_inti" id="kultum_judul_inti" class="form-control" placeholder="Judul / Inti pembahasan kultum...">
                    </div>
                </div>
            </div>
        </div>

        <!-- BAGIAN 3: PRESENSI KEHADIRAN MENTEE -->
        <div class="card">
            <h2 class="card-title">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                3. Presensi Kehadiran Mentee
            </h2>
            <p style="font-size:0.875rem; color:var(--text-muted); margin-bottom:12px;">
                Tandai kehadiran setiap mentee. Mentee yang absen 3x berturut-turut otomatis berstatus <i>Peringatan</i>. Opsi <i>Tetapkan Tidak Aktif (dikeluarkan)</i> hanya muncul saat mentee berstatus <i>Absen</i> dan membuat statusnya menjadi <i>Tidak Aktif</i>; status pulih ke <i>Aktif</i> saat mentee kembali Hadir/Izin.
            </p>

            <div id="attendanceContainer">
                <div style="text-align:center; padding: 20px; color: var(--text-muted);">
                    Silakan pilih Kelompok Mentoring terlebih dahulu untuk memuat daftar mentee.
                </div>
            </div>
        </div>

        <!-- BAGIAN 4: FOTO DOKUMENTASI DENGAN LIVE PREVIEW & CLIENT COMPRESSION -->
        <div class="card">
            <h2 class="card-title">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                4. Foto Dokumentasi Kegiatan
            </h2>
            <p style="font-size: 0.85rem; color: var(--text-muted); margin: -6px 0 14px; line-height: 1.5;">Foto dan video akan diproses serta dikompres otomatis di browser terlebih dahulu sebelum diunggah untuk menghemat kuota (batas akhir video maks. 15 MB).</p>

            <div class="form-group">
                <label for="dokumentasi">Unggah Foto atau Video Dokumentasi<?= $isEditMode ? ' (Opsional — kosongkan jika tidak mengganti)' : '' ?>:</label>
                <div class="file-picker-wrap">
                    <input type="file" name="dokumentasi" id="dokumentasi" class="file-picker-input" accept="image/*,video/*">
                    <label for="dokumentasi" class="file-picker-btn" id="dokumentasiPickerBtn">Pilih File</label>
                    <span class="file-picker-name" id="dokumentasiFileName">Belum ada file dipilih</span>
                </div>
                <input type="hidden" name="dokumentasi_poster_b64" id="dokumentasiPosterB64" value="">
                <div id="compressionInfo" class="file-info"></div>
                <div id="imagePreviewBox" class="preview-box"></div>
            </div>
        </div>

        <!-- BAGIAN 5: CATATAN MENTEE & MENTOR -->
        <div class="card">
            <h2 class="card-title">
                <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                5. Catatan Mentee &amp; Mentor
            </h2>
            <p style="font-size: 0.85rem; color: var(--text-muted); margin: -6px 0 14px; line-height: 1.5;">
                Pilih <b>Mode Teks</b> untuk menempelkan seluruh catatan mentee &amp; mentor agar diolah admin, atau aktifkan <b>Mode Link</b> untuk menautkan platform luar (misalnya NotebookLM, Google Docs, Notion) agar langsung tampil di halaman publik.
            </p>

            <div class="form-group" style="margin-bottom: 14px;">
                <label style="margin-bottom: 8px; display: block;">Mode Catatan:</label>
                <div style="display: flex; gap: 16px; flex-wrap: wrap;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 500;">
                        <input type="radio" name="catatan_mode" value="teks" id="catatanModeTeks" checked>
                        <span>Mode Teks</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; cursor: pointer; font-weight: 500;">
                        <input type="radio" name="catatan_mode" value="link" id="catatanModeLink">
                        <span>Mode Link</span>
                    </label>
                </div>
            </div>

            <div id="catatanModeTeksBox" class="form-group">
                <label for="catatan_mentoring">Catatan Gabungan (Mentee &amp; Mentor):</label>
                <textarea name="catatan_mentoring" id="catatan_mentoring" class="form-control" rows="6" placeholder="Tempelkan semua catatan mentee dan mentor di sini..."></textarea>
            </div>

            <div id="catatanModeLinkBox" class="form-group" style="display: none;">
                <div class="catatan-link-banner">
                    Mode Link otomatis aktif di laporan berikutnya untuk tim ini hingga mode dimatikan. Anda bisa langsung mengganti atau menambahkan beberapa link sekaligus (1 link per baris).
                </div>
                <label for="catatan_links">Daftar Link Catatan (1 link per baris):</label>
                <textarea name="catatan_links" id="catatan_links" class="form-control" rows="4" placeholder="Tempel 1 atau beberapa link (1 link per baris), contoh:&#10;https://notebooklm.google.com/notebook/...&#10;NotebookLM Sesi 2 | https://notebooklm.google.com/..."></textarea>
                <small style="color: var(--text-muted); font-size: 0.78rem; display: block; margin-top: 6px; margin-bottom: 12px;">
                    Hanya menerima URL valid (<code>http://</code> atau <code>https://</code>). Opsional beri label di depan URL dengan pemisah <code>|</code>.
                </small>
                <label for="catatan_poin">Poin-Poin Catatan (Opsional, 1 kalimat per baris):</label>
                <textarea name="catatan_poin" id="catatan_poin" class="form-control" rows="4" placeholder="Contoh:&#10;Pentingnya menjaga niat sebelum memulai amal.&#10;Konsistensi tilawah minimal satu halaman setiap hari."></textarea>
                <small style="color: var(--text-muted); font-size: 0.78rem; display: block; margin-top: 6px;">
                    Setiap baris adalah satu poin dan hanya boleh berisi <b>satu kalimat</b> (maks. 20 poin).
                </small>
            </div>
        </div>

        <!-- TOMBOL KIRIM LAPORAN -->
        <button type="submit" class="submit-btn" id="btnSubmit">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"></path></svg>
            <?= $isEditMode ? 'Simpan Perubahan Laporan' : 'Kirim & Publikasikan Laporan Mentoring' ?>
        </button>

    </form>
    </div>
</div>

<script src="public/assets/js/searchable-select.js?v=7"></script>
<script src="public/assets/js/image-compressor.js?v=30"></script>
<script src="public/assets/js/modal.js?v=7"></script>
<script src="public/assets/js/biometric.js?v=20261122-1"></script>
<script src="public/assets/js/pwa-offline.js?v=3"></script>
<script>
if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistrations().then(regs => regs.forEach(r => r.update().catch(() => {}))).catch(() => {});
}
document.addEventListener('DOMContentLoaded', () => {
    // 1. Inisialisasi Searchable Select untuk semua select.searchable
    const searchableControllers = new Map();
    document.querySelectorAll('select.searchable').forEach(sel => {
        const ctrl = initSearchableSelect(sel);
        if (ctrl) searchableControllers.set(sel, ctrl);
    });

    // 1b. Inisialisasi Searchable Combobox untuk field tempat
    const tempatInput = document.getElementById('tempat');
    if (tempatInput && typeof initSearchableCombobox === 'function') {
        const frequentPlaces = <?= json_encode(array_map(static fn(array $p): array => [
            'value' => $p['tempat'],
            'count' => $p['count'],
        ], $frequentPlaces), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        initSearchableCombobox(tempatInput, frequentPlaces);
    }

    // 2. Inisialisasi Image Compressor & Live Preview
    const fileInput = document.getElementById('dokumentasi');
    const previewBox = document.getElementById('imagePreviewBox');
    const compressionInfo = document.getElementById('compressionInfo');
    new ClientImageCompressor(fileInput, previewBox, compressionInfo);

    function syncDokumentasiPickerUI(fileOverride) {
        const pickerBtn = document.getElementById('dokumentasiPickerBtn');
        const fileNameEl = document.getElementById('dokumentasiFileName');
        const activeFile = fileOverride || (fileInput && fileInput.files && fileInput.files[0]) || null;
        if (pickerBtn) {
            pickerBtn.textContent = activeFile ? 'Ganti File' : 'Pilih File';
            pickerBtn.classList.toggle('has-file', Boolean(activeFile));
        }
        if (fileNameEl) {
            fileNameEl.textContent = activeFile ? (activeFile.name || 'File terpilih') : 'Belum ada file dipilih';
        }
    }
    window.syncDokumentasiPickerUI = syncDokumentasiPickerUI;
    if (fileInput) {
        fileInput.addEventListener('change', () => syncDokumentasiPickerUI());
    }
    const docPickerFormEl = document.getElementById('reportForm');
    if (docPickerFormEl) {
        docPickerFormEl.addEventListener('reset', () => setTimeout(() => syncDokumentasiPickerUI(), 0));
    }
    syncDokumentasiPickerUI();

    // 3. Dynamic loading saat tim dipilih
    const timSelect = document.getElementById('tim_id');
    const initialTeamOptions = Array.from(timSelect.options)
        .filter(opt => opt.value !== '')
        .map(opt => ({ value: opt.value, text: opt.textContent }));

    function filterTeamsForBiometric(allowedTeamIds) {
        if (!Array.isArray(allowedTeamIds)) return;
        const allowedSet = new Set(allowedTeamIds.map(String));
        const matched = initialTeamOptions.filter(opt => allowedSet.has(String(opt.value)));

        timSelect.replaceChildren();
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = matched.length > 0
            ? '-- Pilih Kelompok Mentoring --'
            : '-- Tidak ada kelompok yang terhubung dengan identitas Anda --';
        timSelect.appendChild(placeholder);

        matched.forEach(opt => {
            const el = document.createElement('option');
            el.value = opt.value;
            el.textContent = opt.text;
            timSelect.appendChild(el);
        });

        if (matched.length === 1) {
            timSelect.value = matched[0].value;
            searchableControllers.get(timSelect)?.update();
            timSelect.dispatchEvent(new Event('change', { bubbles: true }));
        } else {
            timSelect.value = '';
            searchableControllers.get(timSelect)?.update();
            if (matched.length === 0) {
                attendanceContainer.innerHTML = '<div style="text-align:center; padding: 20px; color: #f87171;">Identitas Anda belum terhubung ke kelompok mentoring mana pun.</div>';
            }
        }
    }

    const mentorSelect = document.getElementById('mentor_nama');
    const attendanceContainer = document.getElementById('attendanceContainer');
    const memberSelects = document.querySelectorAll('.member-select');
    const reportFormEl = document.getElementById('reportForm');
    const btnClearForm = document.getElementById('btnClearForm');
    const teamRequiredHint = document.getElementById('teamRequiredHint');
    const draftBannerEl = document.getElementById('laporanDraftBanner');
    const btnDismissDraftBanner = document.getElementById('btnDismissDraftBanner');
    const teamDrafts = new Map();
    let activeTeamId = '';
    const LAPORAN_DRAFT_KEY = 'mai_laporan_draft_v1';
    const COMMON_DRAFT_FIELDS = [
        'tanggal',
        'jam_mulai',
        'jam_selesai',
        'tempat',
        'tema',
        'tilawah',
        'tadabbur_surah_ayat',
        'tadabbur_inti',
        'kultum_judul_inti',
        'catatan_mentoring'
    ];
    let currentDraftOwnerKey = '';
    let isRestoringDraft = false;
    let isLoadingTeam = false;
    let draftSaveTimer = null;

    const DRAFT_MEDIA_DB = 'mai_laporan_draft_db';
    const DRAFT_MEDIA_STORE = 'media';

    function openDraftMediaDb() {
        return new Promise((resolve, reject) => {
            if (typeof indexedDB === 'undefined') {
                reject(new Error('IndexedDB unavailable'));
                return;
            }
            const req = indexedDB.open(DRAFT_MEDIA_DB, 1);
            req.onupgradeneeded = () => {
                const db = req.result;
                if (!db.objectStoreNames.contains(DRAFT_MEDIA_STORE)) {
                    db.createObjectStore(DRAFT_MEDIA_STORE);
                }
            };
            req.onsuccess = () => resolve(req.result);
            req.onerror = () => reject(req.error);
        });
    }

    async function saveDraftMediaToDb(ownerKey, file, posterB64) {
        if (!ownerKey || !file) return;
        try {
            const db = await openDraftMediaDb();
            await new Promise((resolve, reject) => {
                const tx = db.transaction(DRAFT_MEDIA_STORE, 'readwrite');
                tx.objectStore(DRAFT_MEDIA_STORE).put({
                    blob: file,
                    name: file.name,
                    type: file.type,
                    posterB64: posterB64 || ''
                }, ownerKey);
                tx.oncomplete = () => resolve();
                tx.onerror = () => reject(tx.error);
            });
            db.close();
        } catch (err) {}
    }

    async function loadDraftMediaFromDb(ownerKey) {
        if (!ownerKey) return null;
        try {
            const db = await openDraftMediaDb();
            const record = await new Promise((resolve, reject) => {
                const tx = db.transaction(DRAFT_MEDIA_STORE, 'readonly');
                const req = tx.objectStore(DRAFT_MEDIA_STORE).get(ownerKey);
                req.onsuccess = () => resolve(req.result || null);
                req.onerror = () => reject(req.error);
            });
            db.close();
            return record;
        } catch (err) {
            return null;
        }
    }

    async function clearDraftMediaFromDb(ownerKey) {
        try {
            const db = await openDraftMediaDb();
            await new Promise((resolve, reject) => {
                const tx = db.transaction(DRAFT_MEDIA_STORE, 'readwrite');
                const store = tx.objectStore(DRAFT_MEDIA_STORE);
                if (ownerKey) store.delete(ownerKey);
                else store.clear();
                tx.oncomplete = () => resolve();
                tx.onerror = () => reject(tx.error);
            });
            db.close();
        } catch (err) {}
    }

    function resolveDraftOwnerKey(verifiedData) {
        if (!verifiedData || typeof verifiedData !== 'object') return '';
        if (verifiedData.entity_type && verifiedData.entity_id) {
            return `${verifiedData.entity_type}:${verifiedData.entity_id}`;
        }
        return String(verifiedData.offline_token || verifiedData.entity_name || '');
    }

    function readPersistentDraft() {
        try {
            const raw = localStorage.getItem(LAPORAN_DRAFT_KEY);
            if (!raw) return null;
            const parsed = JSON.parse(raw);
            return (parsed && typeof parsed === 'object') ? parsed : null;
        } catch (err) {
            return null;
        }
    }

    function clearPersistentDraft() {
        try {
            localStorage.removeItem(LAPORAN_DRAFT_KEY);
        } catch (err) {}
    }

    function savePersistentDraft() {
        if (!currentDraftOwnerKey || isRestoringDraft || isLoadingTeam || !reportFormEl) return;
        if (activeTeamId) {
            saveTeamDraft(activeTeamId, true);
        }

        const fields = {};
        COMMON_DRAFT_FIELDS.forEach(name => {
            const el = reportFormEl.elements[name];
            if (el) fields[name] = el.value ?? '';
        });

        try {
            localStorage.setItem(LAPORAN_DRAFT_KEY, JSON.stringify({
                ownerKey: currentDraftOwnerKey,
                updatedAt: Date.now(),
                activeTeamId: timSelect.value || '',
                fields,
                teams: Object.fromEntries(teamDrafts)
            }));
        } catch (err) {}
    }

    function scheduleDraftSave() {
        if (!currentDraftOwnerKey || isRestoringDraft || isLoadingTeam) return;
        clearTimeout(draftSaveTimer);
        draftSaveTimer = setTimeout(savePersistentDraft, 200);
    }

    function flushDraftSave() {
        if (draftSaveTimer) {
            clearTimeout(draftSaveTimer);
            draftSaveTimer = null;
        }
        savePersistentDraft();
    }

    if (btnDismissDraftBanner && draftBannerEl) {
        btnDismissDraftBanner.addEventListener('click', () => {
            draftBannerEl.style.display = 'none';
        });
    }

    if (reportFormEl) {
        reportFormEl.addEventListener('input', scheduleDraftSave);
        reportFormEl.addEventListener('change', scheduleDraftSave);
    }

    if (fileInput) {
        fileInput.addEventListener('mai:media-processed', () => {
            const f = fileInput.files && fileInput.files[0];
            if (f && currentDraftOwnerKey) {
                const posterEl = document.getElementById('dokumentasiPosterB64');
                saveDraftMediaToDb(currentDraftOwnerKey, f, posterEl ? posterEl.value : '');
            }
        });
        fileInput.addEventListener('change', () => {
            if (!fileInput.files || fileInput.files.length === 0) {
                if (currentDraftOwnerKey) {
                    clearDraftMediaFromDb(currentDraftOwnerKey);
                }
            }
        });
    }

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            flushDraftSave();
        }
    });
    window.addEventListener('pagehide', flushDraftSave);
    window.addEventListener('beforeunload', flushDraftSave);

    function setFormFieldsLocked(locked) {
        if (!reportFormEl) return;
        const timWrapper = timSelect.nextElementSibling?.classList.contains('searchable-select-wrapper')
            ? timSelect.nextElementSibling
            : null;

        reportFormEl.querySelectorAll('input, select, button, textarea').forEach(el => {
            if (el === timSelect || el === btnClearForm) return;
            if (timWrapper && timWrapper.contains(el)) return;
            el.disabled = locked;
        });

        reportFormEl.querySelectorAll('.searchable-select-wrapper').forEach(wrap => {
            if (wrap === timWrapper) return;
            wrap.style.opacity = locked ? '0.55' : '';
            wrap.style.pointerEvents = locked ? 'none' : '';
        });

        if (teamRequiredHint) {
            teamRequiredHint.style.display = locked ? 'block' : 'none';
        }
    }

    function saveTeamDraft(teamId, skipPersist = false) {
        if (!teamId || isRestoringDraft || isLoadingTeam) return;
        const members = {};
        memberSelects.forEach(sel => {
            members[sel.id] = sel.value || '';
        });

        const attendance = {};
        attendanceContainer.querySelectorAll('input[type="radio"][data-attendance-mentee]:checked').forEach(radio => {
            const menteeId = radio.dataset.attendanceMentee;
            if (!menteeId || attendance[menteeId]) return;
            const noteEl = attendanceContainer.querySelector(`input[data-izin-note="${menteeId}"]`);
            const tidakJelasEl = attendanceContainer.querySelector(`input[data-tidak-jelas="${menteeId}"]`);
            attendance[menteeId] = {
                status: radio.value || 'Hadir',
                izinNote: noteEl ? noteEl.value : '',
                tidakJelas: Boolean(tidakJelasEl && tidakJelasEl.checked)
            };
        });

        teamDrafts.set(teamId, {
            mentor: mentorSelect.value || '',
            members,
            attendance
        });

        if (!skipPersist && !isRestoringDraft && currentDraftOwnerKey) {
            savePersistentDraft();
        }
    }

    mentorSelect.addEventListener('change', () => {
        const currentMentor = mentorSelect.value;
        memberSelects.forEach(sel => {
            const optMentor = sel.querySelector('option[data-role="mentor"]');
            if (!optMentor) return;
            const wasSelected = sel.value === optMentor.value && optMentor.value !== '';
            optMentor.value = currentMentor;
            optMentor.textContent = currentMentor ? `${currentMentor} (Mentor)` : '-- Mentor --';
            if (wasSelected) {
                sel.value = currentMentor;
            }
            searchableControllers.get(sel)?.update();
        });
    });

    // Keterangan izin hanya aktif saat Izin; "Tetapkan Tidak Aktif (dikeluarkan)" hanya saat Absen.
    function syncCatatanKhususColumn() {
        if (!attendanceContainer) return;
        const needed = Array.from(attendanceContainer.querySelectorAll('input[type="radio"][data-attendance-mentee]:checked'))
            .some(r => r.value === 'Izin' || r.value === 'Absen');
        attendanceContainer.querySelectorAll('[data-catatan-col]').forEach(el => {
            el.style.display = needed ? '' : 'none';
        });
    }

    attendanceContainer.addEventListener('change', (e) => {
        const target = e.target;
        if (target.matches('input[type="checkbox"][data-tidak-jelas]')) {
            const mId = target.dataset.tidakJelas;
            if (mId) {
                attendanceContainer.querySelectorAll(`input[type="checkbox"][data-tidak-jelas="${mId}"]`).forEach(other => {
                    if (other !== target) {
                        other.checked = target.checked;
                    }
                });
            }
            return;
        }
        const radio = target;
        if (!radio.matches('input[type="radio"][data-attendance-mentee]')) return;
        const menteeId = radio.dataset.attendanceMentee;
        if (!menteeId) return;

        // Sinkronkan pilihan antara tampilan desktop (kehadiran[]) dan mobile (kehadiran_mobile[])
        attendanceContainer.querySelectorAll(`input[type="radio"][data-attendance-mentee="${menteeId}"]`).forEach(other => {
            if (other !== radio) {
                other.checked = (other.value === radio.value);
            }
        });

        const isIzin = radio.value === 'Izin';
        const isAbsen = radio.value === 'Absen';
        attendanceContainer.querySelectorAll(`input[data-izin-note="${menteeId}"]`).forEach(note => {
            note.style.display = isIzin ? 'block' : 'none';
            note.disabled = !isIzin;
            if (!isIzin) note.value = '';
        });
        attendanceContainer.querySelectorAll(`[data-tidak-jelas-wrap="${menteeId}"]`).forEach(wrap => {
            wrap.style.display = isAbsen ? '' : 'none';
        });
        attendanceContainer.querySelectorAll(`input[data-tidak-jelas="${menteeId}"]`).forEach(box => {
            box.disabled = !isAbsen;
            box.checked = isAbsen && (box.dataset.prevTidakJelas === '1');
        });
        syncCatatanKhususColumn();
    });

    timSelect.addEventListener('change', async (e) => {
        const teamId = e.target.value;
        if (activeTeamId && activeTeamId !== teamId) {
            saveTeamDraft(activeTeamId);
        }

        if (!teamId) {
            activeTeamId = '';
            mentorSelect.value = '';
            searchableControllers.get(mentorSelect)?.update();
            memberSelects.forEach(sel => {
                sel.innerHTML = '<option value="">-- Pilih Anggota --</option>';
                sel.value = '';
                searchableControllers.get(sel)?.update();
            });
            attendanceContainer.innerHTML = '<div style="text-align:center; padding: 20px; color: var(--text-muted);">Silakan pilih Kelompok Mentoring terlebih dahulu.</div>';
            setFormFieldsLocked(true);
            return;
        }

        try {
            isLoadingTeam = true;
            if (typeof window.ukmiShowLoadingOverlay === 'function') {
                window.ukmiShowLoadingOverlay('Memuat anggota kelompok...');
            }
            let team = null;
            try {
                const res = await fetch(`api?action=get_team_members&team_id=${encodeURIComponent(teamId)}`);
                const data = await res.json();
                if (data.success) {
                    team = data.data;
                }
            } catch (netErr) {
                // Abaikan error jaringan; fallback ke cache di bawah
            }
            if (!team && window.MaiPwa) {
                team = await MaiPwa.getCachedTeamById(teamId);
            }
            if (!team) {
                Modal.error('Gagal mengambil data tim. Pastikan perangkat pernah memuat data saat online.');
                return;
            }
            const teamMentorNama = team.mentor_nama || '';
            const draft = teamDrafts.get(teamId) || null;
            if (typeof window.applyTeamCatatanMode === 'function') {
                window.applyTeamCatatanMode(team.catatan_mode || 'teks', team.catatan_links || []);
            }
            if (teamMentorNama && !Array.from(mentorSelect.options).some(o => o.value === teamMentorNama)) {
                const extraOpt = document.createElement('option');
                extraOpt.value = teamMentorNama;
                extraOpt.textContent = teamMentorNama;
                mentorSelect.appendChild(extraOpt);
            }
            const draftMentor = draft?.mentor || '';
            mentorSelect.value = (draftMentor && Array.from(mentorSelect.options).some(o => o.value === draftMentor))
                ? draftMentor
                : teamMentorNama;
            searchableControllers.get(mentorSelect)?.update();

            // Populate member dropdowns (Moderator, Tadabbur, Kultum, Do'a)
            const members = team.mentees || [];
            const prevMemberVals = new Map();
            memberSelects.forEach(sel => {
                prevMemberVals.set(sel, sel.value || '');
                sel.innerHTML = '<option value="">-- Pilih Anggota --</option>';
                const optMentor = document.createElement('option');
                optMentor.dataset.role = 'mentor';
                optMentor.value = mentorSelect.value || teamMentorNama;
                optMentor.textContent = (mentorSelect.value || teamMentorNama) ? `${mentorSelect.value || teamMentorNama} (Mentor)` : '-- Mentor --';
                sel.appendChild(optMentor);

                members.forEach(m => {
                    const opt = document.createElement('option');
                    opt.value = m.nama_lengkap;
                    opt.textContent = m.nama_lengkap;
                    sel.appendChild(opt);
                });

                const draftVal = draft?.members?.[sel.id] || '';
                const prevVal = prevMemberVals.get(sel) || '';
                const targetVal = draftVal || prevVal;
                if (targetVal && Array.from(sel.options).some(o => o.value === targetVal)) {
                    sel.value = targetVal;
                }
                searchableControllers.get(sel)?.update();
            });

            // Render Presensi Kehadiran Mentee (Card Layout untuk Mobile, Table untuk Desktop)
            let html = `
                <div class="attendance-desktop">
                    <table class="attendance-table">
                        <thead>
                            <tr>
                                <th>Nama Mentee</th>
                                <th>Status Keaktifan</th>
                                <th>Presensi Hari Ini</th>
                                <th data-catatan-col="1">Catatan Khusus</th>
                            </tr>
                        </thead>
                        <tbody>
            `;

            members.forEach(m => {
                const statusBadgeClass = (m.status_keaktifan === 'Peringatan') ? 'peringatan' : ((m.status_keaktifan === 'Tidak Aktif') ? 'tidak_aktif' : ((m.status_keaktifan === 'Belum Terukur') ? 'belum_terukur' : 'aktif'));
                const defaultAbsen = Boolean(m.tidak_jelas_kabarnya);
                const metaParts = [m.nim, m.kelas_tampil || m.kelas]
                    .map(v => String(v || '').trim())
                    .filter(v => v !== '' && v !== '-');
                const metaHtml = metaParts.length > 0
                    ? `<br><small style="color:var(--text-muted);">${metaParts.map(v => escapeHtml(v)).join(' &bull; ')}</small>`
                    : '';
                html += `
                    <tr>
                        <td>
                            <b>${escapeHtml(m.nama_lengkap)}</b>${metaHtml}
                        </td>
                        <td>
                            <span class="badge-status ${statusBadgeClass}">${escapeHtml(m.status_keaktifan || 'Aktif')}</span>
                        </td>
                        <td>
                            <div class="attendance-options">
                                <label class="radio-btn-pill">
                                    <input type="radio" name="kehadiran[${m.id}]" data-attendance-mentee="${m.id}" value="Hadir" ${defaultAbsen ? '' : 'checked'}>
                                    <span>Hadir</span>
                                </label>
                                <label class="radio-btn-pill">
                                    <input type="radio" name="kehadiran[${m.id}]" data-attendance-mentee="${m.id}" value="Izin">
                                    <span>Izin</span>
                                </label>
                                <label class="radio-btn-pill">
                                    <input type="radio" name="kehadiran[${m.id}]" data-attendance-mentee="${m.id}" value="Absen" ${defaultAbsen ? 'checked' : ''}>
                                    <span>Absen</span>
                                </label>
                            </div>
                        </td>
                        <td data-catatan-col="1">
                            <input type="text" name="keterangan_izin[${m.id}][]" data-izin-note="${m.id}" class="form-control" placeholder="Keterangan izin (opsional)" style="display:none;" disabled>
                            <label class="checkbox-label" data-tidak-jelas-wrap="${m.id}" style="${defaultAbsen ? '' : 'display:none;'}">
                                <input type="checkbox" name="tidak_jelas[${m.id}]" value="1" data-tidak-jelas="${m.id}" data-prev-tidak-jelas="${defaultAbsen ? '1' : '0'}" ${defaultAbsen ? 'checked' : 'disabled'}> Tetapkan Tidak Aktif (dikeluarkan)
                            </label>
                        </td>
                    </tr>
                `;
            });

            html += `</tbody></table></div>`;

            // Mobile Cards View
            html += `<div class="attendance-mobile">`;
            members.forEach(m => {
                const statusBadgeClass = (m.status_keaktifan === 'Peringatan') ? 'peringatan' : ((m.status_keaktifan === 'Tidak Aktif') ? 'tidak_aktif' : ((m.status_keaktifan === 'Belum Terukur') ? 'belum_terukur' : 'aktif'));
                const defaultAbsen = Boolean(m.tidak_jelas_kabarnya);
                const metaParts = [m.nim, m.kelas_tampil || m.kelas]
                    .map(v => String(v || '').trim())
                    .filter(v => v !== '' && v !== '-');
                const metaMobileHtml = metaParts.length > 0
                    ? `<div class="mentee-card-sub">${metaParts.map(v => escapeHtml(v)).join(' &bull; ')}</div>`
                    : '';
                html += `
                    <div class="mentee-card-mobile">
                        <div class="mentee-card-header">
                            <div>
                                <div class="mentee-card-name">${escapeHtml(m.nama_lengkap)}</div>
                                ${metaMobileHtml}
                            </div>
                            <span class="badge-status ${statusBadgeClass}">${escapeHtml(m.status_keaktifan || 'Aktif')}</span>
                        </div>
                        <div class="mentee-card-body">
                            <div class="attendance-options-mobile">
                                <label class="radio-btn-pill">
                                    <input type="radio" name="kehadiran_mobile[${m.id}]" data-attendance-mentee="${m.id}" value="Hadir" ${defaultAbsen ? '' : 'checked'}>
                                    <span>Hadir</span>
                                </label>
                                <label class="radio-btn-pill">
                                    <input type="radio" name="kehadiran_mobile[${m.id}]" data-attendance-mentee="${m.id}" value="Izin">
                                    <span>Izin</span>
                                </label>
                                <label class="radio-btn-pill">
                                    <input type="radio" name="kehadiran_mobile[${m.id}]" data-attendance-mentee="${m.id}" value="Absen" ${defaultAbsen ? 'checked' : ''}>
                                    <span>Absen</span>
                                </label>
                            </div>
                            <div style="margin-top: 10px;${defaultAbsen ? '' : ' display:none;'}" data-tidak-jelas-wrap="${m.id}">
                                <label class="checkbox-label">
                                    <input type="checkbox" name="tidak_jelas[${m.id}]" value="1" data-tidak-jelas="${m.id}" data-prev-tidak-jelas="${defaultAbsen ? '1' : '0'}" ${defaultAbsen ? 'checked' : 'disabled'}> Tetapkan Tidak Aktif (dikeluarkan)
                                </label>
                            </div>
                            <input type="text" name="keterangan_izin[${m.id}][]" data-izin-note="${m.id}" class="form-control" placeholder="Keterangan izin (opsional)" style="margin-top:8px; display:none;" disabled>
                        </div>
                    </div>
                `;
            });
            html += `</div>`;

            attendanceContainer.innerHTML = html;
            syncCatatanKhususColumn();

            if (draft && draft.attendance) {
                Object.entries(draft.attendance).forEach(([menteeId, state]) => {
                    const status = state.status || 'Hadir';
                    const radios = attendanceContainer.querySelectorAll(`input[type="radio"][data-attendance-mentee="${menteeId}"]`);
                    radios.forEach(r => {
                        r.checked = (r.value === status);
                    });

                    const isIzin = status === 'Izin';
                    const isAbsen = status === 'Absen';
                    attendanceContainer.querySelectorAll(`input[data-izin-note="${menteeId}"]`).forEach(note => {
                        note.style.display = isIzin ? 'block' : 'none';
                        note.disabled = !isIzin;
                        note.value = isIzin ? (state.izinNote || '') : '';
                    });
                    attendanceContainer.querySelectorAll(`[data-tidak-jelas-wrap="${menteeId}"]`).forEach(wrap => {
                        wrap.style.display = isAbsen ? '' : 'none';
                    });
                    attendanceContainer.querySelectorAll(`input[data-tidak-jelas="${menteeId}"]`).forEach(box => {
                        box.disabled = !isAbsen;
                        box.checked = isAbsen && Boolean(state.tidakJelas);
                    });
                });
                syncCatatanKhususColumn();
            }

            activeTeamId = teamId;
            setFormFieldsLocked(false);

        } catch (err) {
            console.error(err);
            Modal.error('Terjadi kesalahan saat memuat data anggota tim.');
        } finally {
            isLoadingTeam = false;
            isRestoringDraft = false;
            if (typeof window.ukmiHideLoadingOverlay === 'function') {
                window.ukmiHideLoadingOverlay();
            }
        }
    });

    function escapeHtml(text) {
        if (!text) return '';
        return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;");
    }

    // --- Biometric Verification Controller ---
    (function () {
        const blocker = document.getElementById('biometricBlocker');
        const modal = document.getElementById('biometricModal');
        const resultBox = document.getElementById('bioResult');
        const btnBack = document.getElementById('bioBtnBack');

        const stateChoice = document.getElementById('bioStateChoice');
        const stateIdentities = document.getElementById('bioStateIdentities');
        const stateMethod = document.getElementById('bioStateMethod');
        const stateMatched = document.getElementById('bioStateMatched');
        const btnChoicePattern = document.getElementById('bioChoicePattern');
        const btnChoiceWebauthn = document.getElementById('bioChoiceWebauthn');
        const badgePattern = document.getElementById('bioBadgePattern');
        const badgeWebauthn = document.getElementById('bioBadgeWebauthn');
        const choiceWebauthnDesc = document.getElementById('bioChoiceWebauthnDesc');
        const hintChoice = document.getElementById('bioChoiceHint');
        const divIdentities = document.getElementById('bioIdentities');
        const hintIdentities = document.getElementById('bioIdentitiesHint');
        const divMethods = document.getElementById('bioMethods');
        const methodLabel = document.getElementById('bioMethodLabel');
        const hintWebauthn = document.getElementById('bioWebauthnHint');
        const matchedName = document.getElementById('bioMatchedName');

        const form = document.getElementById('reportForm');
        const LAST_METHOD_KEY = 'mai_bio_last_method_v1';

        let identities = [];
        let selectedEntity = null;
        let patActive = [];
        let bio = null;
        let currentState = 'bioStateChoice';
        let cameFromIdentities = false;

        function readLastBioMethod() {
            try {
                const raw = localStorage.getItem(LAST_METHOD_KEY);
                if (!raw) return null;
                const parsed = JSON.parse(raw);
                if (!parsed || (parsed.method !== 'pattern' && parsed.method !== 'webauthn')) {
                    return null;
                }
                return parsed;
            } catch (e) {
                return null;
            }
        }

        function saveLastBioMethod(method, who) {
            try {
                localStorage.setItem(LAST_METHOD_KEY, JSON.stringify({
                    method,
                    entity_type: who?.entity_type || '',
                    entity_id: who?.entity_id || ''
                }));
            } catch (e) {}
        }

        function clearLastBioMethod() {
            try {
                localStorage.removeItem(LAST_METHOD_KEY);
            } catch (e) {}
        }

        function resolveValidLastMethod(list) {
            const saved = readLastBioMethod();
            if (!saved) return null;
            if (saved.entity_type && saved.entity_id) {
                const ent = list.find(v => v.entity_type === saved.entity_type && v.entity_id === saved.entity_id);
                if (!ent || !ent.enrolled || ent.method !== saved.method) {
                    clearLastBioMethod();
                    return null;
                }
            }
            const hasMethod = list.some(v => v.enrolled && v.method === saved.method);
            if (!hasMethod) {
                clearLastBioMethod();
                return null;
            }
            return saved.method;
        }

        function show(msg, type) {
            resultBox.style.display = 'block';
            resultBox.className = 'biometric-result ' + type;
            resultBox.textContent = msg;
        }
        function hideResult() { resultBox.style.display = 'none'; }

        function showState(name) {
            if (stateChoice) stateChoice.style.display = 'none';
            stateIdentities.style.display = 'none';
            stateMethod.style.display = 'none';
            stateMatched.style.display = 'none';
            currentState = name;
            const el = document.getElementById(name);
            if (el) el.style.display = 'block';
        }

        async function loadIdentities() {
            try {
                // Proyeksi minimal tanpa data pribadi; status enroll sudah disertakan.
                const res = await fetch('api?action=biometric_identities');
                const data = await res.json();
                if (!data.success) throw new Error(data.message || 'Gagal memuat identitas');
                return data.data || [];
            } catch (err) {
                show('Gagal memuat identitas: ' + err.message, 'error');
                return [];
            }
        }

        function renderIdentities(list) {
            divIdentities.replaceChildren();
                if (list.length === 0) {
                    divIdentities.innerHTML = '<p class="biometric-hint" style="color:#f87171">Tidak ada identitas terdaftar.</p>';
                    hintIdentities.textContent = '';
                    return;
                }

            const label = document.createElement('label');
            label.className = 'biometric-hint';
            label.textContent = 'Cari dan pilih identitas Anda:';

            const select = document.createElement('select');
            select.id = 'bioIdentitySelect';
            select.className = 'form-control searchable';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = '-- Pilih identitas --';
            select.appendChild(placeholder);
            list.forEach((v, index) => {
                const opt = document.createElement('option');
                opt.value = String(index);
                opt.textContent = v.entity_name + ' — ' + v.role + (v.enrolled ? '' : ' (belum terdaftar)');
                select.appendChild(opt);
            });

            divIdentities.appendChild(label);
            divIdentities.appendChild(select);
            initSearchableSelect(select);

            select.addEventListener('change', () => {
                const v = list[Number(select.value)];
                hideResult();
                if (!v) {
                    selectedEntity = null;
                    hintIdentities.textContent = '';
                    return;
                }
                selectedEntity = v;
                if (!v.enrolled) {
                    hintIdentities.textContent = 'Identitas ini belum mendaftarkan biometrik. Minta admin membuatkan link pendaftaran biometrik.';
                    showState('bioStateIdentities');
                    return;
                }
                hintIdentities.textContent = 'Siap verifikasi sebagai ' + v.entity_name + ' (' + v.role + ')';
                btnBack.style.display = 'inline-flex';
                showState('bioStateMethod');
                renderMethodsFor(v);
            });
        }

        function renderMethodsFor(v) {
            divMethods.replaceChildren();
            selectedEntity = v;

            if (v.method === 'webauthn') {
                methodLabel.textContent = 'Verifikasi Sidik Jari / Wajah';
                const waBtn = document.createElement('button');
                waBtn.type = 'button';
                waBtn.className = 'biometric-btn biometric-btn-webauthn';
                waBtn.textContent = 'Aktifkan Sensor (WebAuthn)';
                waBtn.disabled = typeof PublicKeyCredential === 'undefined';
                divMethods.appendChild(waBtn);
                waBtn.addEventListener('click', () => startWebauthnAuth(v));
            } else {
                methodLabel.textContent = 'Verifikasi Pola 3×3';
                patActive = [];
                const patWrap = document.createElement('div');
                patWrap.className = 'biometric-pattern';
                patWrap.innerHTML = '<div class="pattern-grid" id="bioPatternGrid"></div><div class="pattern-value" id="bioPatternValue">Belum ada pola</div><button type="button" class="biometric-btn biometric-btn-verify" id="bioBtnVerifyPattern" style="width:100%;margin-top:8px;" disabled>Verifikasi Pola</button><button type="button" class="biometric-btn-clear" id="bioBtnClearPattern">Hapus Pola</button><p class="biometric-hint">Ketuk atau seret minimal 3 titik (bisa lebih dari 3 titik), lalu tekan Verifikasi Pola.</p>';
                divMethods.appendChild(patWrap);

                const grid = document.getElementById('bioPatternGrid');
                const dots = [];
                for (let i = 1; i <= 9; i++) {
                    const d = document.createElement('div');
                    d.className = 'pattern-dot';
                    d.dataset.index = i;
                    d.innerHTML = '<div class="pattern-index">' + i + '</div>';
                    grid.appendChild(d);
                    dots.push(d);
                }
                let patDrawing = false;
                let patSubmitting = false;
                const patValue = document.getElementById('bioPatternValue');
                const patVerify = document.getElementById('bioBtnVerifyPattern');
                const patClear = document.getElementById('bioBtnClearPattern');
                function patRedraw() {
                    dots.forEach(d => d.classList.toggle('active', patActive.includes(d.dataset.index)));
                    patValue.textContent = patActive.length ? 'Pola: ' + patActive.join('') : 'Belum ada pola';
                    patVerify.disabled = patSubmitting || patActive.length < 3;
                }
                function touchDot(d) {
                    if (patSubmitting) return;
                    const i = d.dataset.index;
                    if (patActive.includes(i)) return;
                    hideResult();
                    patActive.push(i);
                    patRedraw();
                }
                function stopDraw() {
                    patDrawing = false;
                }
                grid.addEventListener('mousedown', e => { if (e.target.closest('.pattern-dot')) { patDrawing = true; touchDot(e.target.closest('.pattern-dot')); } });
                grid.addEventListener('mousemove', e => { if (!patDrawing) return; const d = document.elementFromPoint(e.clientX, e.clientY)?.closest('.pattern-dot'); if (d && d.closest('#bioPatternGrid') === grid) touchDot(d); });
                grid.addEventListener('mouseup', stopDraw);
                grid.addEventListener('mouseleave', stopDraw);
                grid.addEventListener('touchstart', e => { e.preventDefault(); const d = e.target.closest('.pattern-dot'); if (d) { patDrawing = true; touchDot(d); } }, { passive: false });
                grid.addEventListener('touchmove', e => { e.preventDefault(); if (!patDrawing) return; const d = document.elementFromPoint(e.touches[0].clientX, e.touches[0].clientY)?.closest('.pattern-dot'); if (d && d.closest('#bioPatternGrid') === grid) touchDot(d); }, { passive: false });
                grid.addEventListener('touchend', stopDraw);
                grid.addEventListener('touchcancel', stopDraw);
                patVerify.addEventListener('click', () => {
                    if (patSubmitting) return;
                    if (patActive.length < 3) {
                        show('Gambar pola minimal 3 titik', 'error');
                        return;
                    }
                    patSubmitting = true;
                    patRedraw();
                    serverAuthenticatePattern(v, () => {
                        patSubmitting = false;
                        patActive = [];
                        patRedraw();
                    });
                });
                patClear.addEventListener('click', () => { if (patSubmitting) return; patActive = []; hideResult(); patRedraw(); });
                patRedraw();
            }
        }

        async function startWebauthnAuth(v) {
            hintWebauthn.style.display = 'block';
            hintWebauthn.textContent = 'Menunggu respons sensor biometrik perangkat...';
            try {
                const data = await bio.authenticateWebauthn(v);
                if (data.success) {
                    if (window.MaiPwa && data.data) {
                        MaiPwa.saveBioOfflineGrant(data.data);
                    }
                    const who = data.data || {};
                    saveLastBioMethod('webauthn', who);
                    const name = who.entity_name || (v && v.entity_name) || '';
                    const role = who.role || (v && v.role) || '';
                    matchedName.textContent = name + ' (' + role + ')';
                    hideResult();
                    showState('bioStateMatched');
                    setTimeout(() => { unlockForm(who); }, 1200);
                    return true;
                }
                show(data.message || 'Verifikasi biometrik gagal', 'error');
                hintWebauthn.style.display = 'none';
                return false;
            } catch (err) {
                const errName = (err && err.name) ? String(err.name) : '';
                const errMsg = (err && err.message) ? String(err.message).toLowerCase() : '';
                let friendly = 'Verifikasi biometrik gagal. Silakan coba lagi atau gunakan Pola 3×3.';
                if (errName === 'NotAllowedError' || errMsg.includes('timed out') || errMsg.includes('not allowed')) {
                    friendly = 'Verifikasi biometrik dibatalkan atau waktu habis. Silakan coba lagi atau gunakan Pola 3×3.';
                } else if (errName === 'AbortError') {
                    friendly = 'Verifikasi biometrik dibatalkan. Silakan coba lagi.';
                } else if (errName === 'InvalidStateError') {
                    friendly = 'Biometrik perangkat ini belum terdaftar untuk akun Anda.';
                } else if (errName === 'SecurityError' || errName === 'NotSupportedError') {
                    friendly = 'Biometrik perangkat tidak didukung pada browser/koneksi ini. Silakan gunakan Pola 3×3.';
                }
                show(friendly, 'error');
                hintWebauthn.style.display = 'none';
                return false;
            }
        }

        async function serverAuthenticatePattern(v, onFail) {
            show('Memverifikasi pola…', 'info');
            if (typeof window.ukmiShowLoadingOverlay === 'function') {
                window.ukmiShowLoadingOverlay('Memverifikasi pola biometrik...');
            }
            try {
                const res = await fetch('api?action=biometric_authenticate', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        entity_type: v.entity_type,
                        entity_id: v.entity_id,
                        method: 'pattern',
                        pattern: patActive.join('')
                    })
                });
                const data = await res.json();
                if (data.success) {
                    if (window.MaiPwa && data.data) {
                        MaiPwa.saveBioOfflineGrant(data.data);
                    }
                    const who = data.data || {};
                    saveLastBioMethod('pattern', who);
                    const name = who.entity_name || (v && v.entity_name) || '';
                    const role = who.role || (v && v.role) || '';
                    matchedName.textContent = name + ' (' + role + ')';
                    hideResult();
                    showState('bioStateMatched');
                    setTimeout(() => { unlockForm(who); }, 1200);
                } else {
                    show(data.message || 'Verifikasi pola gagal', 'error');
                    if (onFail) onFail();
                }
            } catch (err) {
                show('Verifikasi gagal: ' + err.message, 'error');
                if (onFail) onFail();
            } finally {
                if (typeof window.ukmiHideLoadingOverlay === 'function') {
                    window.ukmiHideLoadingOverlay();
                }
            }
        }

        function unlockForm(verifiedData) {
            hideResult();
            blocker.style.display = 'none';
            modal.setAttribute('aria-hidden', 'true');
            // Form dikunci saat verifikasi biometrik masih berjalan. Setelah
            // verifikasi berhasil, semua kontrol form (termasuk input file
            // dokumentasi) harus diaktifkan kembali.
            if (form) {
                form.querySelectorAll('input, select, button, textarea').forEach(el => {
                    el.disabled = false;
                });
            }

            const ownerKey = resolveDraftOwnerKey(verifiedData);
            currentDraftOwnerKey = ownerKey;
            const saved = readPersistentDraft();
            const savedOwner = saved && typeof saved.ownerKey === 'string' ? saved.ownerKey : '';
            const matchesOwner = Boolean(
                ownerKey && savedOwner && (
                    savedOwner === ownerKey
                    || (verifiedData?.entity_id && savedOwner.endsWith(':' + verifiedData.entity_id))
                    || (verifiedData?.entity_name && savedOwner === String(verifiedData.entity_name))
                )
            );
            const canRestore = Boolean(saved && matchesOwner);
            let restoredSomething = false;
            let triggeredTeamLoad = false;

            if (canRestore) {
                isRestoringDraft = true;
                teamDrafts.clear();
                if (saved.teams && typeof saved.teams === 'object') {
                    Object.entries(saved.teams).forEach(([tid, td]) => {
                        if (td && typeof td === 'object') {
                            teamDrafts.set(String(tid), td);
                            restoredSomething = true;
                        }
                    });
                }
                if (saved.fields && typeof saved.fields === 'object' && reportFormEl) {
                    COMMON_DRAFT_FIELDS.forEach(name => {
                        const el = reportFormEl.elements[name];
                        if (el && typeof saved.fields[name] === 'string' && saved.fields[name] !== '') {
                            if (el.value !== saved.fields[name]) {
                                restoredSomething = true;
                            }
                            el.value = saved.fields[name];
                        }
                    });
                }
            }

            filterTeamsForBiometric(verifiedData?.allowed_team_ids);

            if (canRestore && saved.activeTeamId) {
                const hasTeamOpt = Array.from(timSelect.options).some(o => o.value === String(saved.activeTeamId));
                if (hasTeamOpt && timSelect.value !== String(saved.activeTeamId)) {
                    timSelect.value = String(saved.activeTeamId);
                    searchableControllers.get(timSelect)?.update();
                    triggeredTeamLoad = true;
                    timSelect.dispatchEvent(new Event('change', { bubbles: true }));
                    restoredSomething = true;
                }
            }

            if (canRestore && fileInput) {
                loadDraftMediaFromDb(savedOwner).then((mediaRec) => {
                    if (!mediaRec || !mediaRec.blob) return;
                    const restoredFile = new File([mediaRec.blob], mediaRec.name || 'dokumentasi', {
                        type: mediaRec.type || mediaRec.blob.type || 'application/octet-stream',
                        lastModified: Date.now()
                    });
                    const dt = new DataTransfer();
                    dt.items.add(restoredFile);
                    fileInput.files = dt.files;

                    const posterEl = document.getElementById('dokumentasiPosterB64');
                    if (posterEl && mediaRec.posterB64) {
                        posterEl.value = mediaRec.posterB64;
                    }
                    if (previewBox) {
                        previewBox.replaceChildren();
                        const url = URL.createObjectURL(restoredFile);
                        if (restoredFile.type && restoredFile.type.startsWith('video/')) {
                            const v = document.createElement('video');
                            v.src = url;
                            v.controls = true;
                            v.muted = true;
                            v.playsInline = true;
                            if (mediaRec.posterB64) v.poster = mediaRec.posterB64;
                            v.style.width = '100%';
                            v.style.maxHeight = '320px';
                            v.style.borderRadius = '10px';
                            previewBox.appendChild(v);
                        } else {
                            const img = document.createElement('img');
                            img.src = url;
                            img.style.width = '100%';
                            img.style.maxHeight = '300px';
                            img.style.objectFit = 'cover';
                            img.style.borderRadius = '10px';
                            previewBox.appendChild(img);
                        }
                        previewBox.style.display = 'block';
                    }
                    if (compressionInfo) {
                        const sizeBytes = Number(restoredFile.size || 0);
                        const sizeLabel = sizeBytes >= 1024 * 1024
                            ? (sizeBytes / (1024 * 1024)).toFixed(2) + ' MB'
                            : Math.max(1, Math.round(sizeBytes / 1024)) + ' KB';
                        compressionInfo.innerHTML = '<span style="color:#10b981; font-weight:600;">&#10003; Media dokumentasi sebelumnya dipulihkan (' + sizeLabel + ').</span>';
                    }
                    if (typeof window.syncDokumentasiPickerUI === 'function') {
                        window.syncDokumentasiPickerUI(restoredFile);
                    }
                    if (draftBannerEl) draftBannerEl.style.display = 'flex';
                });
            }

            if (draftBannerEl) {
                draftBannerEl.style.display = (canRestore && restoredSomething) ? 'flex' : 'none';
            }

            if (!triggeredTeamLoad) {
                isRestoringDraft = false;
            }
            setFormFieldsLocked(!timSelect.value);
            const btnSwitchBio = document.getElementById('btnSwitchBiometric');
            if (btnSwitchBio) {
                btnSwitchBio.style.display = 'inline-flex';
                btnSwitchBio.title = verifiedData?.entity_name
                    ? `Verifikasi aktif: ${verifiedData.entity_name}`
                    : 'Beralih akun biometrik';
            }
            form.scrollIntoView({ behavior: 'smooth' });
        }

        const btnSwitchBioEl = document.getElementById('btnSwitchBiometric');
        if (btnSwitchBioEl) {
            btnSwitchBioEl.addEventListener('click', async () => {
                const confirmed = await Modal.confirm(
                    'Beralih ke akun biometrik lain? Perangkat ini akan meminta verifikasi biometrik ulang.',
                    'Beralih Biometrik'
                );
                if (!confirmed) return;
                if (window.MaiPwa && typeof MaiPwa.clearBioOfflineGrant === 'function') {
                    MaiPwa.clearBioOfflineGrant();
                }
                await fetch('api?action=biometric_logout', { method: 'POST' }).catch(() => {});
                window.location.reload();
            });
        }

        // Kontroler ini sudah berjalan di dalam DOMContentLoaded induk,
        // jadi langsung jalankan inisialisasi (jangan daftarkan listener baru).
        (async () => {
            bio = new BiometricClient('api');
            blocker.style.display = 'block';
            modal.setAttribute('aria-hidden', 'false');

            if (form) {
                form.querySelectorAll('input, select, button, textarea').forEach(el => el.disabled = true);
            }

            const offlineGrant = window.MaiPwa ? MaiPwa.getBioOfflineGrant() : null;
            if (!navigator.onLine) {
                if (offlineGrant) {
                    showState('bioStateMatched');
                    matchedName.textContent = `${offlineGrant.entity_name || 'Mentor'} (${offlineGrant.role || 'Offline'})`;
                    show('Mode Offline aktif: menggunakan verifikasi perangkat tersimpan.', 'info');
                    setTimeout(() => { unlockForm(offlineGrant); }, 800);
                    return;
                }
                showState('bioStateIdentities');
                divIdentities.innerHTML = '<p class="biometric-hint" style="color:#f87171">Anda sedang offline dan perangkat ini belum pernah melakukan verifikasi biometrik saat online.</p>';
                hintIdentities.textContent = 'Hubungkan ke internet sekali untuk verifikasi pertama kali agar mode offline aktif.';
                return;
            }

            let deviceResetMessage = '';
            try {
                const verifyRes = await fetch('api?action=biometric_verify_device', {
                    method: 'POST',
                    credentials: 'same-origin'
                });
                if (verifyRes.ok) {
                    const verifyData = await verifyRes.json();
                    if (verifyData && verifyData.success && verifyData.data) {
                        if (window.MaiPwa) {
                            MaiPwa.saveBioOfflineGrant(verifyData.data);
                        }
                        unlockForm(verifyData.data);
                        return;
                    }
                    if (window.MaiPwa && typeof MaiPwa.clearBioOfflineGrant === 'function') {
                        MaiPwa.clearBioOfflineGrant();
                    }
                    if (verifyData && verifyData.reason === 'invalid_or_reset') {
                        deviceResetMessage = verifyData.message
                            || 'Biometrik yang terhubung di perangkat ini telah direset atau dihapus. Silakan verifikasi ulang.';
                    }
                }
            } catch (e) {
                if (offlineGrant) {
                    unlockForm(offlineGrant);
                    return;
                }
            }

            identities = await loadIdentities();
            if (identities.length === 0 && offlineGrant) {
                showState('bioStateMatched');
                matchedName.textContent = `${offlineGrant.entity_name || 'Mentor'} (${offlineGrant.role || 'Offline'})`;
                show('Mode Offline aktif: menggunakan verifikasi perangkat tersimpan.', 'info');
                setTimeout(() => { unlockForm(offlineGrant); }, 800);
                return;
            }
            const anyEnrolled = identities.some(v => v.enrolled);
            const webauthnEnrolled = identities.find(v => v.enrolled && v.method === 'webauthn') || null;
            const webauthnSupported = typeof PublicKeyCredential !== 'undefined';
            const lastMethod = resolveValidLastMethod(identities);

            if (btnChoicePattern && btnChoiceWebauthn) {
                btnChoicePattern.classList.toggle('is-last-used', lastMethod === 'pattern');
                btnChoiceWebauthn.classList.toggle('is-last-used', lastMethod === 'webauthn');
                if (badgePattern) badgePattern.style.display = lastMethod === 'pattern' ? 'inline-block' : 'none';
                if (badgeWebauthn) badgeWebauthn.style.display = lastMethod === 'webauthn' ? 'inline-block' : 'none';

                if (!webauthnSupported) {
                    btnChoiceWebauthn.disabled = true;
                    if (choiceWebauthnDesc) choiceWebauthnDesc.textContent = 'Perangkat tidak mendukung WebAuthn';
                } else if (!webauthnEnrolled) {
                    btnChoiceWebauthn.disabled = true;
                    if (choiceWebauthnDesc) choiceWebauthnDesc.textContent = 'Belum ada biometrik terdaftar';
                }

                showState('bioStateChoice');
                btnBack.style.display = 'none';
                if (hintChoice) {
                    hintChoice.textContent = anyEnrolled
                        ? 'Pilih metode verifikasi yang Anda gunakan saat pendaftaran.'
                        : 'Belum ada data biometrik terdaftar di sistem. Pilih Pola 3×3 untuk melihat daftar identitas.';
                }
                if (deviceResetMessage) {
                    show(deviceResetMessage, 'error');
                }

                btnChoicePattern.addEventListener('click', () => {
                    hideResult();
                    cameFromIdentities = true;
                    showState('bioStateIdentities');
                    renderIdentities(identities);
                    btnBack.style.display = 'inline-flex';
                    hintIdentities.textContent = 'Pilih identitas Anda untuk melanjutkan verifikasi pola 3×3.';
                });

                btnChoiceWebauthn.addEventListener('click', () => {
                    if (!webauthnEnrolled || !webauthnSupported) return;
                    hideResult();
                    cameFromIdentities = false;
                    selectedEntity = null;
                    showState('bioStateMethod');
                    btnBack.style.display = 'inline-flex';
                    methodLabel.textContent = 'Verifikasi Sidik Jari / Wajah';
                    divMethods.replaceChildren();
                    const retryBtn = document.createElement('button');
                    retryBtn.type = 'button';
                    retryBtn.id = 'bioRetryWebauthn';
                    retryBtn.className = 'biometric-btn biometric-btn-webauthn';
                    retryBtn.textContent = 'Pindai Ulang Sensor (WebAuthn)';
                    retryBtn.addEventListener('click', () => startWebauthnAuth(webauthnEnrolled));
                    divMethods.appendChild(retryBtn);
                    startWebauthnAuth(webauthnEnrolled);
                });
            } else {
                showState('bioStateIdentities');
                renderIdentities(identities);
                hintIdentities.textContent = 'Pilih identitas Anda untuk melanjutkan verifikasi.';
            }

            btnBack.addEventListener('click', () => {
                hideResult();
                hintWebauthn.style.display = 'none';
                if (currentState === 'bioStateMethod' && cameFromIdentities) {
                    showState('bioStateIdentities');
                    btnBack.style.display = 'inline-flex';
                } else {
                    showState('bioStateChoice');
                    btnBack.style.display = 'none';
                }
            });

            if (btnChoicePattern && btnChoiceWebauthn) {
                if (lastMethod === 'webauthn' && webauthnEnrolled && webauthnSupported) {
                    btnChoiceWebauthn.click();
                } else if (lastMethod === 'pattern') {
                    const saved = readLastBioMethod();
                    const ent = (saved?.entity_type && saved?.entity_id)
                        ? identities.find(v => v.entity_type === saved.entity_type && v.entity_id === saved.entity_id && v.enrolled && v.method === 'pattern')
                        : null;
                    if (ent) {
                        cameFromIdentities = true;
                        renderIdentities(identities);
                        showState('bioStateMethod');
                        btnBack.style.display = 'inline-flex';
                        renderMethodsFor(ent);
                    } else {
                        btnChoicePattern.click();
                    }
                }
            }
        })();
    })();

    if (btnClearForm && reportFormEl) {
        btnClearForm.addEventListener('click', async () => {
            const confirmed = await Modal.confirm(
                'Yakin ingin membersihkan seluruh isian formulir?',
                'Bersihkan Formulir'
            );
            if (!confirmed) return;

            teamDrafts.clear();
            clearPersistentDraft();
            clearDraftMediaFromDb(currentDraftOwnerKey);
            if (draftBannerEl) draftBannerEl.style.display = 'none';
            activeTeamId = '';
            reportFormEl.reset();
            const posterEl = document.getElementById('dokumentasiPosterB64');
            if (posterEl) posterEl.value = '';
            previewBox.replaceChildren();
            compressionInfo.textContent = '';

            mentorSelect.value = '';
            searchableControllers.get(mentorSelect)?.update();
            memberSelects.forEach(sel => {
                sel.innerHTML = '<option value="">-- Pilih Anggota --</option>';
                sel.value = '';
                searchableControllers.get(sel)?.update();
            });

            const validTeamOptions = Array.from(timSelect.options).filter(o => o.value !== '');
            if (validTeamOptions.length === 1) {
                timSelect.value = validTeamOptions[0].value;
                searchableControllers.get(timSelect)?.update();
                timSelect.dispatchEvent(new Event('change', { bubbles: true }));
            } else {
                timSelect.value = '';
                searchableControllers.get(timSelect)?.update();
                attendanceContainer.innerHTML = '<div style="text-align:center; padding: 20px; color: var(--text-muted);">Silakan pilih Kelompok Mentoring terlebih dahulu untuk memuat daftar mentee.</div>';
                setFormFieldsLocked(true);
            }
        });
    }

    // Toggle Mode Teks vs Mode Link (Poin 5)
    const catatanModeTeksRadio = document.getElementById('catatanModeTeks');
    const catatanModeLinkRadio = document.getElementById('catatanModeLink');
    const catatanModeTeksBox = document.getElementById('catatanModeTeksBox');
    const catatanModeLinkBox = document.getElementById('catatanModeLinkBox');
    const catatanLinksTextarea = document.getElementById('catatan_links');

    function syncCatatanModeUI() {
        const isLink = Boolean(catatanModeLinkRadio && catatanModeLinkRadio.checked);
        if (catatanModeTeksBox) catatanModeTeksBox.style.display = isLink ? 'none' : '';
        if (catatanModeLinkBox) catatanModeLinkBox.style.display = isLink ? '' : 'none';
    }
    if (catatanModeTeksRadio) catatanModeTeksRadio.addEventListener('change', syncCatatanModeUI);
    if (catatanModeLinkRadio) catatanModeLinkRadio.addEventListener('change', syncCatatanModeUI);
    window.applyTeamCatatanMode = (mode, links) => {
        const isLink = mode === 'link';
        if (catatanModeLinkRadio) catatanModeLinkRadio.checked = isLink;
        if (catatanModeTeksRadio) catatanModeTeksRadio.checked = !isLink;
        if (catatanLinksTextarea && Array.isArray(links)) {
            catatanLinksTextarea.value = links
                .filter(it => it && it.url)
                .map(it => it.label ? `${it.label} | ${it.url}` : it.url)
                .join('\n');
        }
        syncCatatanModeUI();
    };
    syncCatatanModeUI();

    if (reportFormEl) {
        reportFormEl.addEventListener('submit', (e) => {
            if (catatanModeLinkRadio && catatanModeLinkRadio.checked) {
                const rawLinks = (catatanLinksTextarea ? catatanLinksTextarea.value : '').split(/\r\n|\r|\n/);
                const nonEmpty = rawLinks.map(s => s.trim()).filter(Boolean);
                if (nonEmpty.length === 0) {
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    Modal.warning('Mode Link aktif. Mohon masukkan minimal 1 URL valid (http:// atau https://).', 'Link Belum Diisi');
                    return;
                }
                for (let i = 0; i < nonEmpty.length; i++) {
                    const line = nonEmpty[i];
                    const urlPart = line.includes('|') ? line.split('|').slice(1).join('|').trim() : line;
                    try {
                        const parsed = new URL(urlPart);
                        if (parsed.protocol !== 'http:' && parsed.protocol !== 'https:') {
                            throw new Error('protocol');
                        }
                    } catch (_) {
                        e.preventDefault();
                        e.stopImmediatePropagation();
                        Modal.warning(`Baris ke-${i + 1} bukan URL http/https yang valid: "${urlPart}".`, 'Format Link Tidak Valid');
                        return;
                    }
                }
            }
            const isEditMode = Boolean(window.__MAI_EDIT_REPORT__ && window.__MAI_EDIT_REPORT__.id);
            const requiredFields = [
                { el: timSelect, label: 'Kelompok Mentoring', isFile: false },
                { el: reportFormEl.elements['tanggal'], label: 'Tanggal Pertemuan', isFile: false },
                { el: reportFormEl.elements['jam_mulai'], label: 'Jam Mulai', isFile: false },
                { el: reportFormEl.elements['jam_selesai'], label: 'Jam Selesai', isFile: false },
                { el: reportFormEl.elements['tempat'], label: 'Tempat Pelaksanaan', isFile: false },
                { el: mentorSelect, label: 'Nama Pendamping / Mentor', isFile: false },
                { el: reportFormEl.elements['tema'], label: 'Tema Pembahasan', isFile: false },
                ...(isEditMode ? [] : [{ el: fileInput, label: 'Media Dokumentasi Kegiatan', isFile: true }])
            ];

            const missing = [];
            let firstMissingEl = null;

            requiredFields.forEach(item => {
                if (!item.el) return;
                const isEmpty = item.isFile
                    ? !(item.el.files && item.el.files.length > 0)
                    : String(item.el.value || '').trim() === '';
                if (isEmpty) {
                    missing.push(item.label);
                    if (!firstMissingEl) firstMissingEl = item.el;
                }
            });

            if (missing.length > 0) {
                e.preventDefault();
                e.stopImmediatePropagation();

                if (firstMissingEl) {
                    const trigger = firstMissingEl.nextElementSibling?.querySelector?.('.searchable-select-trigger');
                    const scrollTarget = trigger || firstMissingEl;
                    scrollTarget.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (typeof scrollTarget.focus === 'function') {
                        scrollTarget.focus({ preventScroll: true });
                    }
                }

                Modal.warning(
                    'Mohon lengkapi field wajib berikut terlebih dahulu: ' + missing.join(', ') + '.',
                    'Data Belum Lengkap'
                );
                return;
            }

            if (!navigator.onLine) {
                return;
            }

            e.preventDefault();
            e.stopImmediatePropagation();

            const submitBtn = document.getElementById('btnSubmit');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.dataset.origText = submitBtn.innerHTML;
                submitBtn.textContent = 'Mengirim laporan...';
            }
            if (typeof window.ukmiShowLoadingOverlay === 'function') {
                window.ukmiShowLoadingOverlay('Mengirim laporan...');
            }

            const formData = new FormData(reportFormEl);
            formData.append('_ajax', '1');

            fetch('submit', {
                method: 'POST',
                credentials: 'same-origin',
                body: formData,
                headers: { Accept: 'application/json' }
            })
            .then(async (res) => {
                const rawText = await res.text();
                let data = null;
                try {
                    data = JSON.parse(rawText);
                } catch (_) {
                    data = null;
                }
                if (res.ok && data && data.success && data.view_url) {
                    teamDrafts.clear();
                    clearPersistentDraft();
                    await clearDraftMediaFromDb(currentDraftOwnerKey);
                    window.location.href = data.view_url;
                    return;
                }
                if (!data) {
                    console.error('Submit non-JSON response:', res.status, rawText.slice(0, 300));
                }
                const errMsg = (data && data.message)
                    ? data.message
                    : `Gagal mengirim laporan (HTTP ${res.status}). Silakan coba lagi.`;
                Modal.error(errMsg, 'Gagal Mengirim');
            })
            .catch(() => {
                Modal.error('Koneksi terganggu saat mengirim laporan. Silakan coba lagi.', 'Gagal Mengirim');
            })
            .finally(() => {
                if (typeof window.ukmiHideLoadingOverlay === 'function') {
                    window.ukmiHideLoadingOverlay();
                }
                if (submitBtn) {
                    submitBtn.disabled = false;
                    if (submitBtn.dataset.origText) submitBtn.innerHTML = submitBtn.dataset.origText;
                }
            });
        });
    }

    if (window.MaiPwa) {
        MaiPwa.init({
            mode: 'laporan',
            formId: 'reportForm',
            submitUrl: 'submit',
            swUrl: './sw.js',
            initialTeams: <?= json_encode($teams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>
        });
    }

    <?php if ($isEditMode && is_array($editPrefill)): ?>
    // Mode Edit: isi otomatis seluruh field dari laporan yang ada
    (function applyEditReportPrefill() {
        const data = window.__MAI_EDIT_REPORT__;
        if (!data || !reportFormEl) return;
        const setVal = (name, val) => {
            const el = reportFormEl.elements[name];
            if (el) el.value = val ?? '';
        };
        setVal('tanggal', data.tanggal);
        setVal('jam_mulai', data.jam_mulai);
        setVal('jam_selesai', data.jam_selesai);
        setVal('tempat', data.tempat);
        setVal('tema', data.tema);
        setVal('tilawah', data.tilawah);
        setVal('tadabbur_surah_ayat', data.tadabbur_surah_ayat);
        setVal('tadabbur_inti', data.tadabbur_inti);
        setVal('kultum_judul_inti', data.kultum_judul_inti);
        setVal('catatan_mentoring', data.catatan_mentoring);
        setVal('catatan_links', data.catatan_links);
        setVal('catatan_poin', data.catatan_poin);
        if (typeof window.applyTeamCatatanMode === 'function') {
            window.applyTeamCatatanMode(data.catatan_mode || 'teks', null);
            setVal('catatan_links', data.catatan_links);
            setVal('catatan_poin', data.catatan_poin);
        }

        const norm = (s) => String(s || '').trim().toLowerCase();
        const hadirSet = new Set((data.hadir || []).map(norm));
        const izinSet = new Set((data.izin || []).map(norm));
        const absenSet = new Set((data.absen || []).map(norm));
        const tdkJelasSet = new Set((data.tidak_jelas_kabarnya || []).map(norm));
        const izinKetMap = {};
        if (data.izin_keterangan && typeof data.izin_keterangan === 'object') {
            Object.entries(data.izin_keterangan).forEach(([k, v]) => {
                izinKetMap[norm(k)] = String(v || '');
            });
        }

        const applyMembersAndAttendance = () => {
            const setSelectVal = (sel, val) => {
                if (!sel || !val) return;
                sel.value = val;
                if (sel.value !== val) {
                    const opt = Array.from(sel.options).find(o => norm(o.value) === norm(val) || norm(o.textContent) === norm(val));
                    if (opt) sel.value = opt.value;
                }
                searchableControllers.get(sel)?.update();
            };
            setSelectVal(mentorSelect, data.mentor);
            setSelectVal(document.getElementById('moderator'), data.moderator);
            setSelectVal(document.getElementById('doa_petugas'), data.doa_petugas);
            setSelectVal(document.getElementById('tadabbur_petugas'), data.tadabbur_petugas);
            setSelectVal(document.getElementById('kultum_petugas'), data.kultum_petugas);

            const radios = attendanceContainer.querySelectorAll('input[type="radio"]');
            radios.forEach((radio) => {
                const row = radio.closest('.attendance-item, .mentee-row, tr, [data-mentee-name]');
                const nameEl = row ? row.querySelector('.mentee-name, [data-name]') : null;
                const mName = norm(radio.dataset.name || (nameEl ? nameEl.textContent : '') || '');
                if (!mName) return;
                const val = norm(radio.value);
                if (izinSet.has(mName) && val === 'izin') {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change', { bubbles: true }));
                    const ketInput = row?.querySelector('input[name^="izin_ket"], input[name^="izin_keterangan"], .izin-ket-input');
                    if (ketInput && izinKetMap[mName]) ketInput.value = izinKetMap[mName];
                } else if (absenSet.has(mName) && val === 'absen') {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change', { bubbles: true }));
                } else if (tdkJelasSet.has(mName) && (val === 'tidak_jelas_kabarnya' || val === 'tidak_jelas' || val === 'tdk_jelas')) {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change', { bubbles: true }));
                } else if (hadirSet.has(mName) && val === 'hadir') {
                    radio.checked = true;
                    radio.dispatchEvent(new Event('change', { bubbles: true }));
                }
            });
        };

        if (timSelect && data.tim_id) {
            timSelect.value = data.tim_id;
            searchableControllers.get(timSelect)?.update();
            const observer = new MutationObserver(() => {
                if (attendanceContainer.querySelector('input[type="radio"]')) {
                    observer.disconnect();
                    setTimeout(applyMembersAndAttendance, 60);
                }
            });
            observer.observe(attendanceContainer, { childList: true, subtree: true });
            timSelect.dispatchEvent(new Event('change', { bubbles: true }));
            setTimeout(() => {
                observer.disconnect();
                applyMembersAndAttendance();
            }, 3500);
        }
    })();
    <?php endif; ?>

    fetch('/status?event=mentoring_view', { method: 'POST', keepalive: true }).catch(() => {});
});
</script>
<?php if ($isEditMode && is_array($editPrefill)): ?>
<script>window.__MAI_EDIT_REPORT__ = <?= json_encode($editPrefill, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;</script>
<?php endif; ?>
</body>
</html>
