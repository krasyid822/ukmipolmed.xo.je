<?php
$customError = is_array($GLOBALS['UKMI_ERROR_OPTIONS'] ?? null) ? $GLOBALS['UKMI_ERROR_OPTIONS'] : [];
unset($GLOBALS['UKMI_ERROR_OPTIONS']);

$code = isset($_GET['code']) ? trim((string) $_GET['code'], "\"' ") : '';
$statusCode = 0;
if (!empty($customError['status']) && (int) $customError['status'] >= 400 && (int) $customError['status'] <= 599) {
	$statusCode = (int) $customError['status'];
} elseif (preg_match('/\((\d{3})\)\s*$/u', $code, $statusMatch)) {
	$statusCode = (int) $statusMatch[1];
} elseif (preg_match('/^(\d{3})$/', $code, $statusMatch)) {
	$statusCode = (int) $statusMatch[1];
} elseif (!empty($_SERVER['REDIRECT_STATUS']) && (int) $_SERVER['REDIRECT_STATUS'] >= 400) {
	$statusCode = (int) $_SERVER['REDIRECT_STATUS'];
} else {
	$currentCode = http_response_code();
	if (is_int($currentCode) && $currentCode >= 400 && $currentCode <= 599) {
		$statusCode = $currentCode;
	}
}

$wireStatus = 0;
if (!empty($customError['wire_status']) && (int) $customError['wire_status'] >= 200) {
	$wireStatus = (int) $customError['wire_status'];
} elseif ($statusCode >= 500 && $statusCode <= 599) {
	// Kirim HTTP 200 di wire untuk error 5xx agar Cloudflare/InfinityFree/browser
	// tidak mengganti halaman diagnostik error.php dengan halaman error bawaan.
	$wireStatus = 200;
} elseif ($statusCode >= 400 && $statusCode <= 599) {
	$wireStatus = $statusCode;
}

if (!headers_sent()) {
	if ($wireStatus >= 200) {
		http_response_code($wireStatus);
	}
	if ($statusCode >= 500 && $statusCode <= 599) {
		header('X-UKMI-Error-Status: ' . $statusCode);
		header('X-Robots-Tag: noindex, nofollow');
	}
	header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
	header('Pragma: no-cache');
}

$errorProfiles = [
	400 => [
		'code_label' => '400',
		'theme_key' => '400',
		'headline' => 'Permintaan Tidak Valid',
		'subdesc' => 'Format permintaan tidak dapat diproses oleh server. Periksa kembali tautan atau data yang kamu kirim.',
		'default_msg' => 'Salah minta nih (400)',
	],
	401 => [
		'code_label' => '401',
		'theme_key' => '401',
		'headline' => 'Autentikasi Diperlukan',
		'subdesc' => 'Kamu perlu masuk atau memiliki kredensial yang sah untuk mengakses halaman ini.',
		'default_msg' => 'Kita ga punya izin bre (401)',
	],
	402 => [
		'code_label' => '402',
		'theme_key' => '401',
		'headline' => 'Pembayaran Diperlukan',
		'subdesc' => 'Akses ke sumber daya ini memerlukan otorisasi atau langganan aktif terlebih dahulu.',
		'default_msg' => 'Butuh akses berbayar nih (402)',
	],
	403 => [
		'code_label' => '403',
		'theme_key' => '403',
		'headline' => 'Akses Ditolak',
		'subdesc' => 'Kamu tidak memiliki izin untuk membuka sumber daya ini. Hubungi pengurus jika merasa ini keliru.',
		'default_msg' => 'Waduh ga boleh masuk (403)',
	],
	404 => [
		'code_label' => '404',
		'theme_key' => '404',
		'headline' => 'Halaman Tidak Ditemukan',
		'subdesc' => 'Halaman yang kamu cari mungkin sudah dipindahkan, dihapus, atau alamatnya keliru.',
		'default_msg' => 'Apekah tak de siape siape (404)',
	],
	405 => [
		'code_label' => '405',
		'theme_key' => '400',
		'headline' => 'Metode Tidak Diizinkan',
		'subdesc' => 'Metode permintaan HTTP yang digunakan tidak didukung oleh endpoint ini.',
		'default_msg' => 'Caranya kurang tepat nih (405)',
	],
	406 => [
		'code_label' => '406',
		'theme_key' => '400',
		'headline' => 'Konten Tidak Dapat Diterima',
		'subdesc' => 'Server tidak dapat menyajikan format respons yang sesuai dengan header permintaan.',
		'default_msg' => 'Formatnya ga cocok nih (406)',
	],
	408 => [
		'code_label' => '408',
		'theme_key' => '503',
		'headline' => 'Waktu Permintaan Habis',
		'subdesc' => 'Koneksi terputus karena server terlalu lama menunggu permintaan selesai dikirim.',
		'default_msg' => 'Kelamaan nungguin kamu nih (408)',
	],
	409 => [
		'code_label' => '409',
		'theme_key' => '400',
		'headline' => 'Terjadi Konflik Data',
		'subdesc' => 'Permintaan tidak dapat diselesaikan karena bentrok dengan status sumber daya saat ini.',
		'default_msg' => 'Waduh datanya bentrok (409)',
	],
	410 => [
		'code_label' => '410',
		'theme_key' => '404',
		'headline' => 'Halaman Sudah Dihapus',
		'subdesc' => 'Sumber daya ini telah dihapus secara permanen dan tidak lagi tersedia.',
		'default_msg' => 'Sudah pindah permanen nih (410)',
	],
	411 => [
		'code_label' => '411',
		'theme_key' => '400',
		'headline' => 'Panjang Konten Diperlukan',
		'subdesc' => 'Server memerlukan header Content-Length yang valid untuk memproses permintaan ini.',
		'default_msg' => 'Ukuran datanya belum dikasih tau (411)',
	],
	412 => [
		'code_label' => '412',
		'theme_key' => '400',
		'headline' => 'Prasyarat Gagal',
		'subdesc' => 'Salah satu kondisi pada header permintaan tidak terpenuhi oleh server.',
		'default_msg' => 'Syaratnya belum terpenuhi nih (412)',
	],
	413 => [
		'code_label' => '413',
		'theme_key' => '400',
		'headline' => 'Ukuran Data Terlalu Besar',
		'subdesc' => 'Berkas atau payload yang dikirim melebihi batas maksimal yang diizinkan server.',
		'default_msg' => 'Kegedean muatannya bre (413)',
	],
	414 => [
		'code_label' => '414',
		'theme_key' => '400',
		'headline' => 'Alamat URL Terlalu Panjang',
		'subdesc' => 'URL yang diminta melebihi batas panjang yang dapat diproses oleh server.',
		'default_msg' => 'Alamatnya kepanjangan nih (414)',
	],
	415 => [
		'code_label' => '415',
		'theme_key' => '400',
		'headline' => 'Tipe Media Tidak Didukung',
		'subdesc' => 'Format data atau berkas yang dikirim tidak didukung oleh server.',
		'default_msg' => 'Format filenya ga didukung (415)',
	],
	418 => [
		'code_label' => '418',
		'theme_key' => '404',
		'headline' => 'Saya Teko Teh',
		'subdesc' => 'Server menolak menyeduh kopi karena ia adalah teko teh.',
		'default_msg' => 'Saya teko teh, bukan mesin kopi (418)',
	],
	422 => [
		'code_label' => '422',
		'theme_key' => '400',
		'headline' => 'Entitas Tidak Dapat Diproses',
		'subdesc' => 'Format permintaan sudah benar, tetapi terdapat kesalahan semantik pada data yang dikirim.',
		'default_msg' => 'Datanya belum valid nih (422)',
	],
	429 => [
		'code_label' => '429',
		'theme_key' => '503',
		'headline' => 'Terlalu Banyak Permintaan',
		'subdesc' => 'Kamu mengirim terlalu banyak permintaan dalam waktu singkat. Tunggu beberapa saat lalu coba lagi.',
		'default_msg' => 'Pelan-pelan bang, kebanyakan request (429)',
	],
	451 => [
		'code_label' => '451',
		'theme_key' => '403',
		'headline' => 'Tidak Tersedia Karena Alasan Hukum',
		'subdesc' => 'Akses ke halaman ini dibatasi berdasarkan ketentuan hukum yang berlaku.',
		'default_msg' => 'Dibatasi karena aturan hukum (451)',
	],
	500 => [
		'code_label' => '500',
		'theme_key' => '500',
		'headline' => 'Gangguan Server Internal',
		'subdesc' => 'Terjadi kendala tak terduga di sisi server kami. Silakan coba beberapa saat lagi.',
		'default_msg' => 'Tidak. Rumah gweh (500)',
	],
	501 => [
		'code_label' => '501',
		'theme_key' => '500',
		'headline' => 'Fitur Belum Diimplementasikan',
		'subdesc' => 'Server belum mendukung fungsi yang diperlukan untuk memenuhi permintaan ini.',
		'default_msg' => 'Fiturnya belum tersedia nih (501)',
	],
	502 => [
		'code_label' => '502',
		'theme_key' => '500',
		'headline' => 'Gerbang Server Bermasalah',
		'subdesc' => 'Server menerima respons yang tidak valid dari server hulu. Silakan coba beberapa saat lagi.',
		'default_msg' => 'Jalur ke server lagi nyangkut (502)',
	],
	503 => [
		'code_label' => '503',
		'theme_key' => '503',
		'headline' => 'Layanan Sedang Pemeliharaan',
		'subdesc' => 'Server sedang sibuk atau dalam pemeliharaan berkala. Kami akan segera kembali.',
		'default_msg' => 'Loh, tadi rumah saya disini (503)',
	],
	504 => [
		'code_label' => '504',
		'theme_key' => '503',
		'headline' => 'Gerbang Server Kehabisan Waktu',
		'subdesc' => 'Server tidak menerima respons tepat waktu dari layanan di belakangnya. Coba muat ulang sebentar lagi.',
		'default_msg' => 'Server hulu kelamaan bales (504)',
	],
];

$fallbackTheme = ($statusCode >= 500 && $statusCode <= 599) ? '500' : (($statusCode >= 400 && $statusCode <= 499) ? '400' : 'default');
$profile = $errorProfiles[$statusCode] ?? [
	'code_label' => ($statusCode >= 400 && $statusCode <= 599) ? (string) $statusCode : 'ERR',
	'theme_key' => $fallbackTheme,
	'headline' => ($statusCode >= 500 && $statusCode <= 599) ? 'Gangguan Server' : 'Terjadi Kesalahan',
	'subdesc' => 'Halaman yang kamu cari tidak tersedia atau terjadi kesalahan. Kembali ke beranda UKMI POLMED untuk info open recruitment, agenda, dan dokumentasi kegiatan.',
	'default_msg' => ($statusCode >= 400 && $statusCode <= 599) ? ('Terjadi kesalahan HTTP (' . $statusCode . ')') : 'Ngak tau kenapa nih :(',
];

$themeKey = $profile['theme_key'];
$codeLabel = $profile['code_label'];
$errorHeadline = (isset($customError['headline']) && is_string($customError['headline']) && $customError['headline'] !== '')
	? $customError['headline']
	: $profile['headline'];
$errorSubdesc = (isset($customError['subdesc']) && is_string($customError['subdesc']) && $customError['subdesc'] !== '')
	? $customError['subdesc']
	: $profile['subdesc'];
$errorBrand = (isset($customError['brand']) && is_string($customError['brand']) && $customError['brand'] !== '')
	? $customError['brand']
	: 'UKMI POLMED';
$errorActions = (!empty($customError['actions']) && is_array($customError['actions'])) ? $customError['actions'] : null;
$errorExtraHtml = (isset($customError['extra_html']) && is_string($customError['extra_html']) && $customError['extra_html'] !== '')
	? $customError['extra_html']
	: '';

if (($_GET['source'] ?? '') === 'loading-timeout') {
	if ($statusCode < 400) {
		$statusCode = 504;
	}
	if (empty($customError['headline'])) {
		$errorHeadline = 'Halaman Terlalu Lama Dimuat';
	}
	if (empty($customError['subdesc'])) {
		$errorSubdesc = 'Proses pemuatan melebihi 60 detik. Hasil troubleshooting otomatis:';
	}
	$rawDiag = trim((string) ($_GET['diag'] ?? ''));
	if ($rawDiag !== '') {
		$rawDiag = mb_substr($rawDiag, 0, 400, 'UTF-8');
		$diagItems = array_values(array_filter(array_map('trim', explode('|', $rawDiag)), static function ($v) {
			return $v !== '';
		}));
		if (!empty($diagItems)) {
			$liHtml = '';
			foreach ($diagItems as $dItem) {
				$liHtml .= '<li>' . htmlspecialchars($dItem, ENT_QUOTES, 'UTF-8') . '</li>';
			}
			$errorExtraHtml .= '<ul style="text-align:left;margin:12px auto 0;max-width:520px;padding-left:20px;font-size:0.92rem;line-height:1.5;">' . $liHtml . '</ul>';
		}
	}
	$fromRaw = trim((string) ($_GET['from'] ?? ''));
	if ($fromRaw !== '' && strpos($fromRaw, '/') === 0 && strpos($fromRaw, '//') !== 0 && $errorActions === null) {
		$errorActions = [
			['label' => 'Coba Muat Ulang', 'href' => $fromRaw, 'primary' => true],
			['label' => 'Ke Beranda', 'href' => '/', 'primary' => false],
		];
	}
} elseif (($_GET['source'] ?? '') === 'soft-save') {
	if ($statusCode < 400) {
		$statusCode = 500;
	}
	if (empty($customError['headline'])) {
		$errorHeadline = 'Gagal Menyimpan Perubahan';
	}
	if (empty($customError['subdesc'])) {
		$errorSubdesc = 'Terjadi kesalahan saat menyimpan data. Salin log error di bawah ini untuk pemeriksaan:';
	}
	$rawLog = trim((string) ($_GET['diag'] ?? ''));
	if ($rawLog !== '') {
		$rawLog = mb_substr($rawLog, 0, 1500, 'UTF-8');
		$escapedLog = htmlspecialchars($rawLog, ENT_QUOTES, 'UTF-8');
		$errorExtraHtml .= '<div style="position:relative;margin:14px auto 0;max-width:560px;text-align:left;background:rgba(15,23,42,0.85);border:1px solid rgba(248,113,113,0.45);border-radius:10px;padding:12px 44px 12px 14px;">'
			. '<pre id="ukmi-error-log" style="margin:0;white-space:pre-wrap;word-break:break-word;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:0.82rem;line-height:1.45;color:#fecaca;">' . $escapedLog . '</pre>'
			. '<button type="button" id="ukmi-copy-error-btn" title="Salin log error" aria-label="Salin log error" style="position:absolute;top:8px;right:8px;display:inline-flex;align-items:center;justify-content:center;width:30px;height:30px;border-radius:7px;border:1px solid rgba(255,255,255,0.2);background:rgba(255,255,255,0.08);color:#f8fafc;cursor:pointer;">'
			. '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>'
			. '</button>'
			. '</div>'
			. '<script>(function(){var b=document.getElementById("ukmi-copy-error-btn"),p=document.getElementById("ukmi-error-log");if(!b||!p)return;b.addEventListener("click",function(){var t=p.textContent||"";function done(){b.style.borderColor="#4ade80";b.style.color="#4ade80";b.title="Tersalin!";setTimeout(function(){b.style.borderColor="rgba(255,255,255,0.2)";b.style.color="#f8fafc";b.title="Salin log error";},1800);}if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done).catch(function(){});}else{var ta=document.createElement("textarea");ta.value=t;document.body.appendChild(ta);ta.select();try{document.execCommand("copy");done();}catch(e){}document.body.removeChild(ta);}});})();</script>';
	}
	$fromRaw = trim((string) ($_GET['from'] ?? ''));
	if ($fromRaw !== '' && strpos($fromRaw, '/') === 0 && strpos($fromRaw, '//') !== 0 && $errorActions === null) {
		$errorActions = [
			['label' => 'Kembali', 'href' => $fromRaw, 'primary' => true],
			['label' => 'Ke Beranda', 'href' => '/', 'primary' => false],
		];
	}
}

if (isset($customError['message']) && is_string($customError['message']) && $customError['message'] !== '') {
	$errorText = htmlspecialchars($customError['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
} else {
	$errorText = $code === ''
		? htmlspecialchars($profile['default_msg'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
		: htmlspecialchars($code, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$errorTitle = $statusCode >= 400 ? ($codeLabel . ' – ' . $errorHeadline) : $errorHeadline;
$errorDesc = $errorSubdesc;

$canonicalHost = preg_replace('/:\\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'ukmipolmed.my.id'));
$canonicalBase = 'https://' . $canonicalHost;
$canonicalUrl = $canonicalBase . '/';
$logoAbsoluteUrl = $canonicalBase . '/logo-ukmi.png';

require_once __DIR__ . '/html_helper.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
	<title><?php echo e($errorTitle); ?> – UKMI POLMED</title>
	<meta name="description" content="<?php echo e($errorDesc); ?>">
	<meta name="robots" content="noindex, follow">
	<link rel="icon" type="image/png" sizes="192x192" href="/logo-ukmi.png">
	<link rel="icon" type="image/png" sizes="32x32" href="/logo-ukmi.png">
	<link rel="apple-touch-icon" sizes="180x180" href="/logo-ukmi.png">
	<meta name="theme-color" content="#070b1a">
	<meta property="og:locale" content="id_ID">
	<meta property="og:type" content="website">
	<meta property="og:title" content="<?php echo e($errorTitle); ?> – UKMI POLMED">
	<meta property="og:description" content="<?php echo e($errorDesc); ?>">
	<meta property="og:url" content="<?php echo e($canonicalUrl); ?>">
	<meta property="og:image" content="<?php echo e($logoAbsoluteUrl); ?>">
	<meta property="og:site_name" content="UKMI POLMED">
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body class="page-error">
<?php require __DIR__ . '/components/loading-overlay.php'; ?>
	<div class="error-stage" id="error-stage" data-error-code="<?php echo e($themeKey); ?>">
		<div class="error-backdrop" aria-hidden="true">
			<div class="error-mesh"></div>
			<svg class="error-graphic" viewBox="0 0 1440 900" preserveAspectRatio="xMidYMid slice" focusable="false">
				<defs>
					<radialGradient id="errGlow" cx="50%" cy="50%" r="55%">
						<stop offset="0%" stop-color="var(--err-a)" stop-opacity="0.34"/>
						<stop offset="55%" stop-color="var(--err-b)" stop-opacity="0.14"/>
						<stop offset="100%" stop-color="var(--err-c)" stop-opacity="0"/>
					</radialGradient>
					<linearGradient id="errStroke" x1="0%" y1="0%" x2="100%" y2="100%">
						<stop offset="0%" stop-color="var(--err-a)" stop-opacity="0.72"/>
						<stop offset="50%" stop-color="var(--err-b)" stop-opacity="0.52"/>
						<stop offset="100%" stop-color="var(--err-c)" stop-opacity="0.25"/>
					</linearGradient>
				</defs>
				<circle cx="720" cy="450" r="520" fill="url(#errGlow)"/>

				<?php if ($themeKey === '404'): ?>
					<g class="motif-orbit">
						<circle cx="720" cy="450" r="390" fill="none" stroke="url(#errStroke)" stroke-width="1.5" stroke-dasharray="10 14"/>
						<circle cx="720" cy="450" r="270" fill="none" stroke="url(#errStroke)" stroke-width="2" stroke-dasharray="24 12"/>
						<circle cx="720" cy="450" r="150" fill="none" stroke="var(--err-a)" stroke-width="1.5" stroke-opacity="0.45"/>
						<circle cx="1110" cy="450" r="10" fill="var(--err-a)"/>
						<circle cx="450" cy="450" r="7" fill="var(--err-b)"/>
					</g>
					<g class="motif-drift">
						<path d="M 160 720 Q 480 540 720 450 T 1280 180" fill="none" stroke="url(#errStroke)" stroke-width="1.5" stroke-opacity="0.55"/>
						<polygon points="720,165 734,205 720,195 706,205" fill="var(--err-a)" fill-opacity="0.7"/>
					</g>
				<?php elseif ($themeKey === '403'): ?>
					<g class="motif-pulse">
						<polygon points="720,110 1015,280 1015,620 720,790 425,620 425,280" fill="none" stroke="url(#errStroke)" stroke-width="2"/>
						<polygon points="720,190 945,320 945,580 720,710 495,580 495,320" fill="none" stroke="var(--err-a)" stroke-width="1.5" stroke-opacity="0.55"/>
						<polygon points="720,270 875,360 875,540 720,630 565,540 565,360" fill="none" stroke="var(--err-b)" stroke-width="1.5" stroke-opacity="0.4"/>
					</g>
					<g class="motif-drift">
						<line x1="180" y1="180" x2="1260" y2="720" stroke="var(--err-a)" stroke-width="1.2" stroke-opacity="0.3" stroke-dasharray="14 14"/>
						<line x1="1260" y1="180" x2="180" y2="720" stroke="var(--err-b)" stroke-width="1.2" stroke-opacity="0.25" stroke-dasharray="14 14"/>
					</g>
				<?php elseif ($themeKey === '401'): ?>
					<g class="motif-orbit">
						<circle cx="720" cy="450" r="340" fill="none" stroke="url(#errStroke)" stroke-width="2" stroke-dasharray="60 28 16 28"/>
						<circle cx="720" cy="450" r="245" fill="none" stroke="var(--err-b)" stroke-width="1.5" stroke-dasharray="6 14"/>
						<circle cx="720" cy="450" r="145" fill="none" stroke="var(--err-a)" stroke-width="2" stroke-opacity="0.6"/>
					</g>
					<g class="motif-pulse">
						<circle cx="720" cy="390" r="36" fill="none" stroke="var(--err-a)" stroke-width="2.5" stroke-opacity="0.65"/>
						<path d="M 696 424 L 744 424 L 754 520 L 686 520 Z" fill="none" stroke="var(--err-b)" stroke-width="2" stroke-opacity="0.55"/>
					</g>
				<?php elseif ($themeKey === '400'): ?>
					<g class="motif-drift">
						<polygon points="240,220 580,140 460,460" fill="none" stroke="var(--err-a)" stroke-width="1.8" stroke-opacity="0.55"/>
						<polygon points="880,170 1220,270 1010,540" fill="none" stroke="var(--err-b)" stroke-width="1.8" stroke-opacity="0.5"/>
						<polygon points="480,520 820,440 700,770" fill="none" stroke="url(#errStroke)" stroke-width="2"/>
					</g>
					<g class="motif-pulse">
						<path d="M 100 450 L 420 450 L 490 360 L 570 540 L 650 410 L 740 450 L 1340 450" fill="none" stroke="url(#errStroke)" stroke-width="2" stroke-opacity="0.6"/>
					</g>
				<?php elseif ($themeKey === '500'): ?>
					<g class="motif-pulse">
						<circle cx="720" cy="450" r="410" fill="none" stroke="var(--err-a)" stroke-width="1.5" stroke-opacity="0.35" stroke-dasharray="18 10"/>
						<circle cx="720" cy="450" r="290" fill="none" stroke="var(--err-b)" stroke-width="2" stroke-opacity="0.5"/>
						<circle cx="720" cy="450" r="170" fill="none" stroke="var(--err-a)" stroke-width="2.5" stroke-opacity="0.65"/>
					</g>
					<g class="motif-drift">
						<path d="M 80 640 C 320 560, 480 720, 720 450 C 960 180, 1120 340, 1360 260" fill="none" stroke="url(#errStroke)" stroke-width="2"/>
						<path d="M 80 280 C 340 360, 520 200, 720 450 C 920 700, 1100 540, 1360 620" fill="none" stroke="var(--err-b)" stroke-width="1.4" stroke-opacity="0.45"/>
					</g>
				<?php elseif ($themeKey === '503'): ?>
					<g class="motif-drift">
						<path d="M -80 320 Q 320 220 720 320 T 1520 320" fill="none" stroke="var(--err-a)" stroke-width="2" stroke-opacity="0.55"/>
						<path d="M -80 450 Q 320 350 720 450 T 1520 450" fill="none" stroke="url(#errStroke)" stroke-width="2.2" stroke-opacity="0.65"/>
						<path d="M -80 580 Q 320 480 720 580 T 1520 580" fill="none" stroke="var(--err-b)" stroke-width="2" stroke-opacity="0.5"/>
					</g>
					<g class="motif-orbit">
						<circle cx="720" cy="450" r="230" fill="none" stroke="url(#errStroke)" stroke-width="1.5" stroke-dasharray="12 18"/>
					</g>
				<?php else: ?>
					<g class="motif-orbit">
						<circle cx="720" cy="450" r="360" fill="none" stroke="url(#errStroke)" stroke-width="1.6" stroke-dasharray="14 14"/>
						<circle cx="720" cy="450" r="220" fill="none" stroke="var(--err-a)" stroke-width="1.8" stroke-opacity="0.5"/>
					</g>
					<g class="motif-drift">
						<path d="M 0 600 Q 360 460 720 560 T 1440 440" fill="none" stroke="url(#errStroke)" stroke-width="2" stroke-opacity="0.55"/>
					</g>
				<?php endif; ?>
			</svg>
			<span class="error-watermark"><?php echo e($codeLabel); ?></span>
		</div>

		<main class="error-card">
			<div class="error-brand">
				<img class="error-logo" src="/logo-ukmi.png" alt="Logo UKMI POLMED" width="48" height="48">
				<span class="error-brand-name"><?php echo e($errorBrand); ?></span>
			</div>

			<p class="error-code-display" aria-hidden="true"><?php echo e($codeLabel); ?></p>
			<h1 class="error-heading"><?php echo e($errorHeadline); ?></h1>
			<p class="error-message"><?php echo $errorText; ?></p>
			<p class="error-subdesc"><?php echo e($errorSubdesc); ?></p>
			<?php if ($errorExtraHtml !== ''): ?>
				<style>
					.error-detail-wrap { position: relative; max-width: 600px; margin: 12px auto 0; }
					.error-detail-content > div { padding-right: 44px !important; }
					.error-copy-btn {
						position: absolute;
						top: 8px;
						right: 8px;
						z-index: 2;
						width: 30px;
						height: 30px;
						display: inline-flex;
						align-items: center;
						justify-content: center;
						border-radius: 7px;
						border: 1px solid rgba(148, 163, 184, 0.35);
						background: rgba(15, 23, 42, 0.72);
						color: #e2e8f0;
						cursor: pointer;
						transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;
					}
					.error-copy-btn:hover { background: rgba(30, 41, 59, 0.92); border-color: rgba(148, 163, 184, 0.6); }
					.error-copy-btn[data-copied="1"] { background: rgba(16, 185, 129, 0.22); border-color: rgba(16, 185, 129, 0.6); color: #6ee7b7; }
				</style>
				<div class="error-detail-wrap">
					<button type="button" class="error-copy-btn" id="ukmiErrorCopyBtn" title="Salin detail error" aria-label="Salin detail error">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
					</button>
					<div class="error-detail-content" id="ukmiErrorDetailContent"><?php echo $errorExtraHtml; ?></div>
				</div>
				<script>
				(function () {
					var btn = document.getElementById('ukmiErrorCopyBtn');
					var box = document.getElementById('ukmiErrorDetailContent');
					if (!btn || !box) return;
					var copyIcon = btn.innerHTML;
					var checkIcon = '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>';
					var timer = null;
					function done() {
						btn.setAttribute('data-copied', '1');
						btn.title = 'Tersalin!';
						btn.innerHTML = checkIcon;
						if (timer) clearTimeout(timer);
						timer = setTimeout(function () {
							btn.removeAttribute('data-copied');
							btn.title = 'Salin detail error';
							btn.innerHTML = copyIcon;
						}, 1800);
					}
					btn.addEventListener('click', function () {
						var text = (box.innerText || box.textContent || '').trim();
						if (!text) return;
						if (navigator.clipboard && navigator.clipboard.writeText) {
							navigator.clipboard.writeText(text).then(done).catch(fallback);
						} else {
							fallback();
						}
						function fallback() {
							var ta = document.createElement('textarea');
							ta.value = text;
							ta.style.position = 'fixed';
							ta.style.opacity = '0';
							document.body.appendChild(ta);
							ta.select();
							try { document.execCommand('copy'); done(); } catch (e) {}
							document.body.removeChild(ta);
						}
					});
				})();
				</script>
			<?php endif; ?>

			<div class="error-actions">
				<?php if ($errorActions !== null): ?>
					<?php foreach ($errorActions as $act): ?>
						<?php
						if (!is_array($act)) continue;
						$actLabel = trim((string) ($act['label'] ?? ''));
						$actHref = trim((string) ($act['href'] ?? '/'));
						$actStyle = (($act['style'] ?? 'secondary') === 'primary') ? 'error-btn-primary' : 'error-btn-secondary';
						if ($actLabel === '') continue;
						?>
						<a class="error-btn <?php echo $actStyle; ?>" href="<?php echo e($actHref); ?>"><?php echo e($actLabel); ?></a>
					<?php endforeach; ?>
				<?php else: ?>
					<a class="error-btn error-btn-primary" href="/">← Kembali ke Beranda</a>
					<a class="error-btn error-btn-secondary" href="/blog">Baca Blog</a>
				<?php endif; ?>
			</div>

			<div class="social-row">
				<a href="https://www.instagram.com/ukmipolmed/" target="_blank" rel="noopener" aria-label="Instagram" title="Instagram">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
				</a>
				<a href="https://www.youtube.com/@UKMIPolmedTV" target="_blank" rel="noopener" aria-label="YouTube" title="YouTube">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/></svg>
				</a>
				<a href="https://web.facebook.com/ukmipolmedmedan/" target="_blank" rel="noopener" aria-label="Facebook" title="Facebook">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
				</a>
				<a href="https://x.com/ukmipolmed" target="_blank" rel="noopener" aria-label="X" title="X">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
				</a>
				<a href="https://www.linkedin.com/company/unit-kegiatan-mahasiswa-islam-ukmi-politeknik-negeri-medan" target="_blank" rel="noopener" aria-label="LinkedIn" title="LinkedIn">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433c-1.144 0-2.063-.926-2.063-2.065 0-1.138.92-2.063 2.063-2.063 1.14 0 2.064.925 2.064 2.063 0 1.139-.925 2.065-2.064 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z"/></svg>
				</a>
			</div>
		</main>
	</div>

<script>
(function () {
	document.querySelectorAll('.error-actions .error-btn').forEach(function (btn) {
		btn.addEventListener('click', function (event) {
			if (event.defaultPrevented || event.button !== 0) return;
			if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
			var target = btn.getAttribute('target');
			if (target && target !== '_self') return;
			var href = (btn.getAttribute('href') || '').trim();
			if (!href || href.charAt(0) === '#' || /^(javascript|mailto|tel|blob|data):/i.test(href)) return;
			if (typeof window.ukmiShowLoadingOverlay === 'function') {
				window.ukmiShowLoadingOverlay('Memuat halaman, mohon tunggu...', {
					kind: 'navigation',
					target: href
				});
			}
		});
	});
})();
</script>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
