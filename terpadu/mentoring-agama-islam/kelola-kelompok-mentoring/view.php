<?php
/**
 * view.php — Halaman Web Laporan Utuh
 * Sesuai AGENTS.md Bagian 4B:
 * Menampilkan foto dokumentasi di bagian paling atas, diikuti kartu laporan persis format pesan WhatsApp,
 * lengkap dengan tombol Salin Teks Laporan.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\Config;
use Mentoring\Crypto;
use Mentoring\S3Client;
use Mentoring\Storage;
use Mentoring\Watobot;
use Mentoring\Biometric;

Biometric::startSession();

$renderError = static function (int $statusCode, string $title, string $message, string $extraHtml = ''): never {
    $options = [
        'headline' => $title,
        'message' => $message . ' (' . $statusCode . ')',
        'subdesc' => 'Periksa kembali tautan laporan atau lihat kalender mingguan Mentoring Agama Islam.',
        'actions' => [
            ['label' => 'Lihat Kalender Mingguan', 'href' => \mentoring_base_path(__DIR__) . 'kalender', 'style' => 'primary'],
        ],
    ];
    if ($extraHtml !== '') {
        $options['extra_html'] = $extraHtml;
    }
    \ukmi_respond_error($statusCode, false, $options);
};

$id = trim($_GET['id'] ?? '');
if (empty($id)) {
    $renderError(400, 'ID Laporan Tidak Ditentukan', 'Parameter ID laporan tidak ditemukan pada URL.');
}

$pointer = Storage::findPointer('laporan', $id);
if (!$pointer) {
    $renderError(404, 'Laporan Tidak Ditemukan', 'Laporan dengan ID tersebut tidak ditemukan di registry lokal.');
}

// Unduh dan dekripsi data laporan
$s3 = new S3Client();
$encryptedCiphertext = $s3->getObject($pointer['s3_path']);
if (!$encryptedCiphertext) {
    $diagHtml = '<div style="text-align:left;margin:12px auto 0;max-width:600px;padding:12px 14px;border-radius:10px;background:rgba(15,23,42,0.75);border:1px solid rgba(148,163,184,0.28);font-family:monospace;font-size:0.82rem;line-height:1.55;word-break:break-word;">'
        . '<div><strong>ID Laporan:</strong> ' . htmlspecialchars($id, ENT_QUOTES, 'UTF-8') . '</div>'
        . '<div><strong>Object Key:</strong> ' . htmlspecialchars((string)($pointer['s3_path'] ?? '-'), ENT_QUOTES, 'UTF-8') . '</div>'
        . '<div><strong>Gateway Prefix:</strong> ' . htmlspecialchars($s3->getPrefix(), ENT_QUOTES, 'UTF-8') . '</div>'
        . '<div><strong>Status:</strong> S3Client::getObject() mengembalikan kosong/null</div>'
        . '<div><strong>Waktu:</strong> ' . htmlspecialchars(date('Y-m-d H:i:s T'), ENT_QUOTES, 'UTF-8') . '</div>'
        . '</div>';
    $renderError(502, 'Gagal Mengambil Laporan', 'File laporan tidak dapat diambil dari penyimpanan. Silakan coba lagi nanti.', $diagHtml);
}

$report = Crypto::decryptData(
    $encryptedCiphertext,
    $pointer['crypto']['key'],
    $pointer['crypto']['iv'],
    $pointer['crypto']['tag'],
    true
);

if (!$report) {
    $renderError(500, 'Gagal Mendekripsi Laporan', 'Data laporan rusak atau kunci dekripsi tidak cocok.');
}

// Foto dokumentasi disajikan lewat media.php (signed GET; Blomp menolak GET anonim).
// URL absolut diperlukan agar og:image valid saat halaman dibagikan langsung.
$dokRelativePath = (string)($pointer['dokumentasi_path'] ?? '');
$dokPosterPath = (string)($pointer['dokumentasi_poster_path'] ?? ($report['dokumentasi_poster_path'] ?? ''));
$mediaType = (string)($pointer['media_type'] ?? ($report['media_type'] ?? ''));
if ($mediaType === '' && preg_match('/\.(mp4|webm)$/i', $dokRelativePath)) {
    $mediaType = 'video';
}
$dokVersion = (string)($pointer['updated_at'] ?? '');
$absBase = mentoring_absolute_app_base('view');
$dokUrl = $dokRelativePath !== ''
    ? $absBase . 'media?key=' . rawurlencode($dokRelativePath) . ($dokVersion !== '' ? '&v=' . rawurlencode($dokVersion) : '')
    : '';
$dokPosterUrl = $dokPosterPath !== ''
    ? $absBase . 'media?key=' . rawurlencode($dokPosterPath) . ($dokVersion !== '' ? '&v=' . rawurlencode($dokVersion) : '')
    : '';
$ogImageUrl = $dokPosterUrl !== '' ? $dokPosterUrl : $dokUrl;

$botText = Watobot::buildMessageText($report, false);
$catatanMode = ((string)($report['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks';
$catatanLinks = [];
if ($catatanMode === 'link' && is_array($report['catatan_links'] ?? null)) {
    foreach ($report['catatan_links'] as $linkItem) {
        if (!is_array($linkItem)) {
            continue;
        }
        $url = trim((string)($linkItem['url'] ?? ''));
        $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true)) {
            $catatanLinks[] = [
                'label' => trim((string)($linkItem['label'] ?? '')) ?: 'Tautan Catatan',
                'url' => $url,
            ];
        }
    }
}
$catatanPoin = [];
if ($catatanMode === 'link' && is_array($report['catatan_poin'] ?? null)) {
    foreach ($report['catatan_poin'] as $poinItem) {
        if (!is_scalar($poinItem)) {
            continue;
        }
        $poinText = trim((string)$poinItem);
        if ($poinText !== '') {
            $catatanPoin[] = $poinText;
        }
    }
}
$catatanTerolah = ($catatanMode !== 'link' && is_array($report['catatan_terolah'] ?? null) && trim((string)($report['catatan_terolah']['ringkasan_utama'] ?? '')) !== '')
    ? $report['catatan_terolah']
    : null;
$sentStatus = isset($_GET['sent']) ? (bool)$_GET['sent'] : null;
$queuedStatus = !empty($_GET['queued']);
$editedStatus = !empty($_GET['edited']);

// Tentukan apakah pengunjung saat ini adalah pengisi laporan (terverifikasi biometrik)
$canEditReport = false;
$reportTimId = (string)($report['tim_id'] ?? ($pointer['tim_id'] ?? ''));
if ($reportTimId !== '') {
    $verified = Biometric::checkVerified($reportTimId);
    if (!$verified) {
        $cookieToken = Biometric::getDeviceCookie();
        if ($cookieToken !== '') {
            $verified = Biometric::verifyOfflineToken($cookieToken, $reportTimId);
        }
    }
    if ($verified) {
        $canEditReport = Biometric::canSubmitterEditReport($verified, $report, $pointer);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Mentoring - <?= htmlspecialchars($report['nama_tim']) ?></title>
    <link rel="icon" type="image/jpeg" href="public/assets/img/favicon.jpeg">
    <!-- SEO & Open Graph Meta Tags -->
    <meta name="description" content="Laporan kegiatan mentoring kelompok <?= htmlspecialchars($report['nama_tim']) ?> dengan tema <?= htmlspecialchars($report['tema']) ?>.">
    <meta property="og:title" content="Laporan Mentoring - <?= htmlspecialchars($report['nama_tim']) ?>">
    <meta property="og:description" content="Tema: <?= htmlspecialchars($report['tema']) ?> | <?= htmlspecialchars($report['tempat']) ?>">
    <meta property="og:image" content="<?= htmlspecialchars($ogImageUrl) ?>">
    <meta property="og:type" content="article">
    
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #0284c7;
            --primary-dark: #0369a1;
            --bg-color: #0f172a;
            --card-bg: #1e293b;
            --card-border: #334155;
            --text-main: #f8fafc;
            --text-muted: #94a3b8;
            --accent-green: #10b981;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
            background-color: var(--bg-color);
            color: var(--text-main);
            min-height: 100vh;
            padding: 24px 16px;
            display: flex;
            justify-content: center;
        }
        .container {
            width: 100%;
            max-width: 720px;
        }
        .header-card {
            text-align: center;
            margin-bottom: 24px;
        }
        .badge {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 9999px;
            font-size: 0.825rem;
            font-weight: 600;
            background: rgba(2, 132, 199, 0.15);
            color: #38bdf8;
            border: 1px solid rgba(56, 189, 248, 0.3);
            margin-bottom: 12px;
        }
        .alert-success {
            background: rgba(16, 185, 129, 0.12);
            border: 1px solid rgba(16, 185, 129, 0.3);
            color: #34d399;
            padding: 12px 16px;
            border-radius: 10px;
            margin-bottom: 20px;
            font-size: 0.9rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .card {
            background: var(--card-bg);
            border: 1px solid var(--card-border);
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.3);
            margin-bottom: 24px;
        }
        .dok-img-wrapper {
            width: 100%;
            height: 380px;
            background: #090d16;
            position: relative;
            overflow: hidden;
        }
        .dok-img-wrapper img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .dok-caption {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 16px;
            background: linear-gradient(to top, rgba(15, 23, 42, 0.95), transparent);
            font-size: 0.85rem;
            color: var(--text-muted);
        }
        .content-body {
            padding: 24px;
        }
        .title {
            font-size: 1.4rem;
            font-weight: 700;
            margin-bottom: 8px;
            color: #f1f5f9;
        }
        .meta-subtitle {
            font-size: 0.95rem;
            color: var(--text-muted);
            margin-bottom: 20px;
        }
        .report-box {
            background: #0b1120;
            border: 1px solid #1e293b;
            border-radius: 12px;
            padding: 20px;
            font-family: 'JetBrains Mono', monospace;
            font-size: 0.875rem;
            line-height: 1.7;
            white-space: pre-wrap;
            color: #e2e8f0;
            overflow-x: auto;
            margin-bottom: 20px;
        }
        .btn-group {
            display: flex;
            gap: 0;
            border-radius: 10px;
            overflow: hidden;
            border: 1px solid rgba(148, 163, 184, 0.25);
        }
        .btn-group .btn {
            border-radius: 0;
        }
        .btn-group .btn + .btn {
            border-left: 1px solid rgba(148, 163, 184, 0.22);
        }
        [data-theme="light"] .btn-group {
            border-color: rgba(15, 23, 42, 0.16);
        }
        [data-theme="light"] .btn-group .btn + .btn {
            border-left-color: rgba(15, 23, 42, 0.14);
        }
        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.95rem;
            text-decoration: none;
            cursor: pointer;
            border: none;
            transition: all 0.2s;
            flex: 1;
        }
        .btn-primary {
            background: var(--primary);
            color: #ffffff;
        }
        .btn-primary:hover {
            background: var(--primary-dark);
        }
        .btn-secondary {
            background: #334155;
            color: #f1f5f9;
        }
        .btn-secondary:hover {
            background: #475569;
        }
        .copy-toast {
            display: none;
            position: fixed;
            bottom: 24px;
            left: 50%;
            transform: translateX(-50%);
            background: #10b981;
            color: white;
            padding: 10px 20px;
            border-radius: 9999px;
            font-weight: 600;
            font-size: 0.9rem;
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
            z-index: 1000;
        }
        .notes-card-title {
            font-size: 1.1rem;
            font-weight: 700;
            color: #f1f5f9;
            margin-bottom: 14px;
        }
        .notes-section {
            margin-bottom: 14px;
            font-size: 0.92rem;
            line-height: 1.65;
            color: #e2e8f0;
        }
        .notes-section:last-child {
            margin-bottom: 0;
        }
        .notes-section-label {
            font-weight: 700;
            color: #38bdf8;
            margin-bottom: 4px;
            font-size: 0.88rem;
        }
        .notes-list {
            margin: 0;
            padding-left: 20px;
        }
        .notes-list li {
            margin-bottom: 4px;
        }
        [data-theme="light"] {
            --primary: #1e824c;
            --primary-dark: #16653a;
            --bg-color: #f5f6f2;
            --card-bg: #ffffff;
            --card-border: rgba(34, 40, 37, 0.14);
            --text-main: #1b2420;
            --text-muted: #52615a;
        }
        [data-theme="light"] .dok-img-wrapper {
            background: #e6ebe8;
        }
        [data-theme="light"] .dok-caption {
            background: linear-gradient(to top, rgba(20, 32, 26, 0.82), transparent);
            color: #ffffff;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.45);
        }
        [data-theme="light"] .title,
        [data-theme="light"] .notes-card-title {
            color: #14201a;
        }
        [data-theme="light"] .report-box {
            background: #f8faf9;
            border-color: rgba(34, 40, 37, 0.14);
            color: #1b2420;
        }
        [data-theme="light"] .btn-secondary {
            background: #eef2ef;
            color: #1b2420;
        }
        [data-theme="light"] .btn-secondary:hover {
            background: #e2e8e4;
        }
        [data-theme="light"] .notes-section {
            color: #1b2420;
        }
        [data-theme="light"] .notes-section-label {
            color: #1e824c;
        }
        [data-theme="light"] .card a[target="_blank"] {
            background: #f8faf9 !important;
            border-color: rgba(34, 40, 37, 0.16) !important;
            color: #1e824c !important;
        }
    </style>
</head>
<body>
<?php mentoring_loading_overlay(); ?>

<div class="container">
    <div class="header-card">
        <h1 class="title">Laporan Pertemuan Mentoring</h1>
        <p class="meta-subtitle"><?= htmlspecialchars($report['nama_tim']) ?> &bull; <?= htmlspecialchars($report['tanggal']) ?></p>
    </div>

    <?php if ($editedStatus): ?>
        <div class="alert-success">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            Perubahan laporan berhasil disimpan.
        </div>
    <?php elseif ($sentStatus === true): ?>
        <div class="alert-success">
            <svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
            Laporan berhasil disimpan dan pesan telah dikirimkan ke grup WhatsApp via bot!
        </div>
    <?php elseif ($queuedStatus): ?>
        <div id="bot-status-banner" style="background: rgba(245, 158, 11, 0.12); border: 1px solid rgba(245, 158, 11, 0.5); color: #fbbf24; padding: 14px 18px; border-radius: 12px; margin-bottom: 20px; font-size: 0.9rem; line-height: 1.55;">
            Laporan berhasil disimpan dan sedang dikirimkan ke grup WhatsApp di latar belakang...
        </div>
    <?php endif; ?>

    <div class="card">
        <!-- 1. Foto Dokumentasi di Paling Atas Sesuai Bagian 4B -->
        <div class="dok-img-wrapper">
            <?php if ($mediaType === 'video'): ?>
                <video src="<?= htmlspecialchars($dokUrl) ?>" <?= $dokPosterUrl !== '' ? 'poster="' . htmlspecialchars($dokPosterUrl) . '"' : '' ?> controls playsinline preload="metadata" style="width:100%;max-height:420px;display:block;"></video>
            <?php else: ?>
                <img src="<?= htmlspecialchars($dokUrl) ?>" alt="Dokumentasi Mentoring <?= htmlspecialchars($report['nama_tim']) ?>" loading="lazy">
            <?php endif; ?>
            <div class="dok-caption">
                📷 Dokumentasi Kegiatan &bull; <?= htmlspecialchars($report['tempat']) ?>
            </div>
        </div>

        <!-- 2. Rincian Laporan Teks Persis Format Pesan WhatsApp -->
        <div class="content-body">
            <div class="report-box" id="reportText"><?= htmlspecialchars($botText) ?></div>

            <div class="btn-group">
                <button type="button" class="btn btn-primary" onclick="copyReport()">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                    Salin Teks Laporan
                </button>
                <?php if ($canEditReport): ?>
                <a href="./?edit=<?= htmlspecialchars(rawurlencode($id)) ?>" class="btn btn-secondary">
                    <svg width="18" height="18" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg>
                    Edit Laporan
                </a>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if ($catatanMode === 'link' && ($catatanLinks !== [] || $catatanPoin !== [])): ?>
        <div class="card">
            <div class="content-body">
                <h2 class="notes-card-title">Catatan Mentoring</h2>
                <?php if ($catatanPoin !== []): ?>
                    <ul style="margin: 0 0 14px 18px; padding: 0; font-size: 0.92rem; line-height: 1.65; color: var(--text-main);">
                        <?php foreach ($catatanPoin as $poin): ?>
                            <li style="margin-bottom: 6px;"><?= htmlspecialchars($poin, ENT_QUOTES) ?></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($catatanLinks !== []): ?>
                    <p style="font-size: 0.88rem; color: var(--text-muted); margin-bottom: 14px; line-height: 1.55;">
                        Catatan sesi mentoring ini dikelola langsung di platform luar. Buka tautan berikut untuk melihat ringkasan dan materinya:
                    </p>
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <?php foreach ($catatanLinks as $cl): ?>
                            <a href="<?= htmlspecialchars($cl['url'], ENT_QUOTES) ?>" target="_blank" rel="noopener noreferrer"
                               style="display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 14px; background: #0b1120; border: 1px solid #334155; border-radius: 10px; color: #38bdf8; text-decoration: none; font-weight: 600; font-size: 0.92rem;">
                                <span style="overflow-wrap: anywhere;"><?= htmlspecialchars($cl['label'], ENT_QUOTES) ?></span>
                                <span style="font-size: 0.82rem; color: #94a3b8; white-space: nowrap;">Buka &nearr;</span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    <?php elseif ($catatanTerolah !== null): ?>
        <?php
        $esc = static fn($v): string => htmlspecialchars((string)$v, ENT_QUOTES);
        $renderNotesList = static function (string $label, array $items) use ($esc): void {
            $clean = [];
            foreach ($items as $item) {
                $t = trim((string)$item);
                if ($t !== '') {
                    $clean[] = $t;
                }
            }
            if ($clean === []) {
                return;
            }
            echo '<div class="notes-section">';
            echo '<div class="notes-section-label">' . $esc($label) . '</div>';
            echo '<ul class="notes-list">';
            foreach ($clean as $item) {
                echo '<li>' . $esc($item) . '</li>';
            }
            echo '</ul></div>';
        };
        ?>
        <div class="card">
            <div class="content-body">
                <h2 class="notes-card-title">Catatan &amp; Ringkasan Sesi Mentoring</h2>

                <div class="notes-section">
                    <div class="notes-section-label">Ringkasan Utama</div>
                    <p><?= nl2br($esc($catatanTerolah['ringkasan_utama'] ?? '')) ?></p>
                </div>

                <?php
                $renderNotesList('Poin Penting', (array)($catatanTerolah['poin_penting'] ?? []));
                $renderNotesList('Catatan Mentor', (array)($catatanTerolah['catatan_mentor'] ?? []));
                ?>

                <?php if (!empty($catatanTerolah['catatan_mentee']) && is_array($catatanTerolah['catatan_mentee'])): ?>
                    <div class="notes-section">
                        <div class="notes-section-label">Catatan Mentee</div>
                        <ul class="notes-list">
                            <?php foreach ($catatanTerolah['catatan_mentee'] as $cm): ?>
                                <?php if (is_array($cm) && trim((string)($cm['catatan'] ?? '')) !== ''): ?>
                                    <li><strong><?= $esc($cm['nama'] ?? 'Anonim') ?>:</strong> <?= $esc($cm['catatan']) ?></li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php
                $renderNotesList('Tindak Lanjut', (array)($catatanTerolah['tindak_lanjut'] ?? []));
                $renderNotesList('Doa & Harapan', (array)($catatanTerolah['doa_harapan'] ?? []));
                ?>
            </div>
        </div>
    <?php endif; ?>
</div>

<div class="copy-toast" id="toast">✓ Teks laporan berhasil disalin ke clipboard!</div>

<script src="public/assets/js/modal.js?v=6"></script>
<script src="public/assets/js/copy-report.js"></script>
<?php if (!empty($_GET['post'])): ?>
<script>
window.addEventListener('load', () => {
    fetch('api?action=post_submit_process', { method: 'POST', keepalive: true }).catch(() => {});
});
</script>
<?php endif; ?>
<?php if ($queuedStatus): ?>
<script>
window.addEventListener('load', () => {
    fetch('api?action=bot_dispatch_queued', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
            action: 'bot_dispatch_queued',
            report_id: <?= json_encode((string)($report['id'] ?? $id ?? ''), JSON_UNESCAPED_UNICODE) ?>
        })
    })
    .then(r => r.ok ? r.json() : null)
    .then(res => {
        if (res && res.success && res.data && res.data.sent > 0) {
            const banner = document.getElementById('bot-status-banner');
            if (banner) {
                banner.className = 'alert-success';
                banner.removeAttribute('style');
                banner.innerHTML = '<svg width="20" height="20" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg> Laporan berhasil disimpan dan pesan telah dikirimkan ke grup WhatsApp via bot!';
            }
        }
    })
    .catch(() => {});
});
</script>
<?php endif; ?>

</body>
</html>
