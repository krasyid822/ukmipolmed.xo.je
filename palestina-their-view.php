<?php
require_once __DIR__ . '/html_helper.php';

$host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'ukmipolmed.my.id'));
$scheme = 'https';
$baseUrl = $scheme . '://' . $host;
$canonicalUrl = $baseUrl . '/palestina/their-view';
$ogImageUrl = $baseUrl . '/logo-ukmi.png';
$pageTitle = 'Their View: Perbandingan Perspektif Palestina–Israel';
$pageDesc = 'Halaman literasi media yang merangkum sudut pandang pihak Palestina, pihak Israel, pihak tengah dan luar, serta prompt AI awal yang objektif untuk berdiskusi secara kritis tanpa menghindar atau menutupi fakta.';

$palestinePortals = [
	[
		'name' => 'Al Jazeera',
		'region' => 'Internasional',
		'desc' => 'Liputan langsung, investigasi, dan laporan lapangan yang menyoroti dampak kemanusiaan serta penderitaan warga sipil Palestina.',
		'url' => 'https://www.aljazeera.com/tag/israel-palestine-conflict/',
	],
	[
		'name' => 'Middle East Eye',
		'region' => 'Independen',
		'desc' => 'Berita terkini, analisis geopolitik, dan laporan mendalam mengenai Gaza, Tepi Barat, serta pelanggaran hak asasi manusia.',
		'url' => 'https://www.middleeasteye.net/topics/israel-war-gaza',
	],
	[
		'name' => 'Electronic Intifada',
		'region' => 'Independen',
		'desc' => 'Publikasi daring independen yang fokus pada pemberitaan, opini, dan perspektif perlawanan serta hak-hak rakyat Palestina.',
		'url' => 'https://electronicintifada.net/',
	],
	[
		'name' => 'Mondoweiss',
		'region' => 'Independen',
		'desc' => 'Media analisis dan berita independen yang meliput kebijakan Israel–Palestina dari sudut pandang keadilan dan hak sipil.',
		'url' => 'https://mondoweiss.net/',
	],
	[
		'name' => 'Quds News Network',
		'region' => 'Palestina',
		'desc' => 'Jaringan berita lapangan yang melaporkan peristiwa harian di Gaza, Al-Quds, dan Tepi Barat secara cepat.',
		'url' => 'https://qudsnen.co/',
	],
	[
		'name' => 'WAFA News Agency',
		'region' => 'Resmi Palestina',
		'desc' => 'Kantor berita resmi Palestina (edisi bahasa Inggris) untuk pembaruan harian, data korban, dan rilis resmi.',
		'url' => 'https://english.wafa.ps/',
	],
];

$palestineJournalists = [
	[
		'name' => 'Motaz Azaiza',
		'handle' => '@motaz_azaiza',
		'platform' => 'Instagram',
		'desc' => 'Jurnalis foto yang mendokumentasikan langsung dampak kemanusiaan serangan di Gaza.',
		'url' => 'https://www.instagram.com/motaz_azaiza/',
	],
	[
		'name' => 'Plestia Alaqad',
		'handle' => '@byplestia',
		'platform' => 'Instagram',
		'desc' => 'Jurnalis dan penulis yang membagikan kesaksian langsung serta kisah warga sipil.',
		'url' => 'https://www.instagram.com/byplestia/',
	],
	[
		'name' => 'Bisan Owda',
		'handle' => '@wizard_bisan1',
		'platform' => 'Instagram',
		'desc' => 'Pembuat film dan jurnalis lapangan dengan laporan harian dari kondisi pengungsian di Gaza.',
		'url' => 'https://www.instagram.com/wizard_bisan1/',
	],
	[
		'name' => 'Wael Al-Dahdouh',
		'handle' => '@wael_eldahdouh',
		'platform' => 'Instagram',
		'desc' => 'Jurnalis senior Al Jazeera yang dikenal atas liputan langsungnya dari garis depan.',
		'url' => 'https://www.instagram.com/wael_eldahdouh/',
	],
	[
		'name' => 'Hind Khoudary',
		'handle' => '@hindkhoudary',
		'platform' => 'Instagram',
		'desc' => 'Koresponden lapangan yang meliput kondisi warga, pengungsian, dan situasi terkini di Gaza.',
		'url' => 'https://www.instagram.com/hindkhoudary/',
	],
	[
		'name' => 'Younis Tirawi',
		'handle' => '@ytirawi',
		'platform' => 'X (Twitter)',
		'desc' => 'Jurnalis yang berfokus pada peliputan situasi Tepi Barat serta verifikasi informasi lapangan.',
		'url' => 'https://x.com/ytirawi',
	],
];

$israelPortals = [
	[
		'name' => 'The Jerusalem Post',
		'region' => 'Israel',
		'desc' => 'Surat kabar berbahasa Inggris terkemuka di Israel yang menyoroti keamanan nasional, diplomasi, dan sudut pandang pemerintah/masyarakat Israel.',
		'url' => 'https://www.jpost.com/',
	],
	[
		'name' => 'The Times of Israel',
		'region' => 'Israel',
		'desc' => 'Portal berita Israel berbahasa Inggris dengan liputan harian mengenai konflik, politik dalam negeri, militer, dan isu sandera.',
		'url' => 'https://www.timesofisrael.com/',
	],
	[
		'name' => 'Ynetnews',
		'region' => 'Israel',
		'desc' => 'Edisi bahasa Inggris dari grup media Yedioth Ahronoth yang menyajikan perkembangan keamanan dan opini publik di Israel.',
		'url' => 'https://www.ynetnews.com/',
	],
	[
		'name' => 'Israel Hayom',
		'region' => 'Israel',
		'desc' => 'Media harian besar Israel dengan garis editorial konservatif yang menekankan hak Israel membela diri dan keamanan negara.',
		'url' => 'https://www.israelhayom.com/',
	],
	[
		'name' => 'i24NEWS',
		'region' => 'Internasional / Israel',
		'desc' => 'Saluran berita internasional yang berbasis di Israel dengan fokus pada Timur Tengah, pertahanan, dan narasi dukungan terhadap Israel.',
		'url' => 'https://www.i24news.tv/en',
	],
	[
		'name' => 'Jewish News Syndicate (JNS)',
		'region' => 'Pro-Israel',
		'desc' => 'Layanan berita yang menyajikan liputan, editorial, dan analisis dari sudut pandang yang mendukung keamanan serta kebijakan Israel.',
		'url' => 'https://www.jns.org/',
	],
];

$israelJournalists = [
	[
		'name' => 'Haviv Rettig Gur',
		'handle' => '@havivrettiggur',
		'platform' => 'X (Twitter)',
		'desc' => 'Analis politik senior The Times of Israel yang sering menjelaskan cara pandang masyarakat, sejarah, dan keamanan Israel.',
		'url' => 'https://x.com/havivrettiggur',
	],
	[
		'name' => 'Amit Segal',
		'handle' => '@amit_segal',
		'platform' => 'X (Twitter)',
		'desc' => 'Komentator politik utama Channel 12 Israel yang meliput dinamika pemerintahan, militer, dan opini publik domestik.',
		'url' => 'https://x.com/amit_segal',
	],
	[
		'name' => 'Barak Ravid',
		'handle' => '@BarakRavid',
		'platform' => 'X (Twitter)',
		'desc' => 'Reporter diplomatik dan politik luar negeri (Axios / Walla) yang meliput negosiasi keamanan, AS–Israel, dan konflik regional.',
		'url' => 'https://x.com/BarakRavid',
	],
	[
		'name' => 'Lahav Harkov',
		'handle' => '@LahavHarkov',
		'platform' => 'X (Twitter)',
		'desc' => 'Jurnalis dan koresponden diplomatik yang meliput politik Israel serta kebijakan luar negeri di Knesset.',
		'url' => 'https://x.com/LahavHarkov',
	],
	[
		'name' => 'Seth J. Frantzman',
		'handle' => '@sfrantzman',
		'platform' => 'X (Twitter)',
		'desc' => 'Analis Timur Tengah dan penulis keamanan di The Jerusalem Post yang membahas operasi militer dan ancaman regional.',
		'url' => 'https://x.com/sfrantzman',
	],
	[
		'name' => 'Nadav Eyal',
		'handle' => '@Nadav_Eyal',
		'platform' => 'X (Twitter)',
		'desc' => 'Jurnalis dan kolumnis Ynetnews yang mengulas hubungan internasional, masyarakat Israel, dan kebijakan strategis.',
		'url' => 'https://x.com/Nadav_Eyal',
	],
];

$neutralPortals = [
	[
		'name' => 'Reuters — Middle East',
		'region' => 'Kantor Berita Global',
		'desc' => 'Pelaporan berbasis fakta dan verifikasi silang dari kedua belah pihak dengan standar redaksi netral kantor berita internasional.',
		'url' => 'https://www.reuters.com/world/middle-east/',
	],
	[
		'name' => 'AP News — Israel–Hamas War',
		'region' => 'Kantor Berita Global',
		'desc' => 'Liputan langsung Associated Press yang menekankan akurasi data, pernyataan resmi berbagai pihak, dan konteks di lapangan.',
		'url' => 'https://apnews.com/hub/israel-hamas-war',
	],
	[
		'name' => 'BBC News — Middle East',
		'region' => 'Internasional',
		'desc' => 'Laporan berita, penjelasan konteks sejarah, dan wawancara yang menampilkan berbagai sudut pandang dalam konflik.',
		'url' => 'https://www.bbc.com/news/world/middle_east',
	],
	[
		'name' => 'International Crisis Group',
		'region' => 'Think Tank Independen',
		'desc' => 'Analisis mendalam pencegahan konflik, diplomasi, dan dinamika politik Israel–Palestina dari peneliti independen.',
		'url' => 'https://www.crisisgroup.org/middle-east-north-africa/east-mediterranean-mena/israelpalestine',
	],
	[
		'name' => 'OCHA oPt (PBB)',
		'region' => 'Data Kemanusiaan',
		'desc' => 'Laporan resmi Kantor PBB untuk Koordinasi Urusan Kemanusiaan mengenai data korban, pengungsian, dan akses bantuan.',
		'url' => 'https://www.ochaopt.org/',
	],
	[
		'name' => '+972 Magazine',
		'region' => 'Kolaborasi Lintas Sisi',
		'desc' => 'Jurnalisme investigasi independen yang dijalankan bersama oleh jurnalis Palestina dan Israel mengenai hak asasi dan politik.',
		'url' => 'https://www.972mag.com/',
	],
];

$neutralJournalists = [
	[
		'name' => 'Jeremy Bowen',
		'handle' => '@BowenBBC',
		'platform' => 'X (Twitter)',
		'desc' => 'Editor Internasional BBC yang telah puluhan tahun meliput konflik Timur Tengah dari berbagai sisi secara langsung.',
		'url' => 'https://x.com/BowenBBC',
	],
	[
		'name' => 'Lyse Doucet',
		'handle' => '@bbclysedoucet',
		'platform' => 'X (Twitter)',
		'desc' => 'Kepala Koresponden Internasional BBC yang dikenal dengan peliputan kemanusiaan dan diplomasi lintas pihak.',
		'url' => 'https://x.com/bbclysedoucet',
	],
	[
		'name' => 'Clarissa Ward',
		'handle' => '@clarissaward',
		'platform' => 'X (Twitter)',
		'desc' => 'Kepala Koresponden Internasional CNN yang melaporkan kondisi zona konflik dan dampaknya bagi warga sipil.',
		'url' => 'https://x.com/clarissaward',
	],
	[
		'name' => 'Orla Guerin',
		'handle' => '@OrlaGuerin',
		'platform' => 'X (Twitter)',
		'desc' => 'Koresponden senior internasional yang lama meliput kawasan Timur Tengah dengan fokus pada kisah lapangan.',
		'url' => 'https://x.com/OrlaGuerin',
	],
	[
		'name' => 'Nathan Thrall',
		'handle' => 'nathanthrall.com',
		'platform' => 'Penulis & Analis',
		'desc' => 'Penulis dan analis politik independen yang membahas sejarah, diplomasi, serta realitas hukum konflik Israel–Palestina.',
		'url' => 'https://www.nathanthrall.com/',
	],
	[
		'name' => 'CPJ (Journalist Casualties)',
		'handle' => 'cpj.org',
		'platform' => 'Lembaga Independen',
		'desc' => 'Data resmi Committee to Protect Journalists mengenai keselamatan, kebebasan pers, dan korban jurnalis dalam konflik.',
		'url' => 'https://cpj.org/2023/10/journalist-casualties-in-the-israel-gaza-conflict/',
	],
];

$palestineInternalVoices = [
	[
		'name' => 'Whispered in Gaza (CPC)',
		'region' => 'Kesaksian Warga',
		'desc' => 'Seri kesaksian animasi dari warga Gaza yang menceritakan tekanan hidup di bawah Hamas maupun dampak perang.',
		'url' => 'https://www.peacecomms.org/gaza',
	],
	[
		'name' => 'Ahmed Fouad Alkhatib',
		'region' => 'Analis Asal Gaza',
		'desc' => 'Penulis dan analis kelahiran Gaza yang vokal mengkritik Hamas sekaligus menyoroti penderitaan warga sipil akibat perang.',
		'url' => 'https://x.com/afalkhatib',
	],
	[
		'name' => 'Hamza Howidy',
		'region' => 'Aktivis Asal Gaza',
		'desc' => 'Akuntan dan aktivis asal Gaza yang mendokumentasikan protes warga Gaza (We Want to Live) terhadap pemerintahan Hamas.',
		'url' => 'https://x.com/HowidyHamza',
	],
	[
		'name' => 'Reuters — Protes Warga Gaza',
		'region' => 'Liputan Lapangan',
		'desc' => 'Dokumentasi liputan independen mengenai suara warga sipil Gaza yang kelelahan oleh perang dan mengkritik otoritas lokal.',
		'url' => 'https://www.reuters.com/world/middle-east/',
	],
];

$israelInternalVoices = [
	[
		'name' => 'Haaretz',
		'region' => 'Media Kritis Israel',
		'desc' => 'Surat kabar tertua Israel yang kerap mengkritik tajam kebijakan pemerintahan Netanyahu, operasi militer, dan pendudukan.',
		'url' => 'https://www.haaretz.com/',
	],
	[
		'name' => 'Standing Together (Omdim Beyachad)',
		'region' => 'Gerakan Akar Rumput',
		'desc' => 'Gerakan bersama warga Yahudi-Israel dan Palestina-Israel yang mengorganisasi aksi damai, gencatan senjata, dan kesetaraan.',
		'url' => 'https://www.standing-together.org/en',
	],
	[
		'name' => "B'Tselem",
		'region' => 'HAM Israel',
		'desc' => 'Pusat informasi HAM Israel yang mendokumentasikan pelanggaran hak asasi di wilayah pendudukan dan menyerukan diakhirinya pendudukan.',
		'url' => 'https://www.btselem.org/',
	],
	[
		'name' => 'Breaking the Silence',
		'region' => 'Veteran Militer',
		'desc' => 'Organisasi mantan tentara Israel yang membagikan kesaksian langsung dan mengkritik kebijakan militer di wilayah Palestina.',
		'url' => 'https://www.breakingthesilence.org.il/',
	],
];

$aiPromptText = <<<'PROMPT'
Saya sedang melakukan kajian akademis, jurnalistik, dan literasi media mengenai konflik Israel–Palestina. Saya ingin berdiskusi secara objektif, mendalam, dan seimbang dengan Anda.

Sebagai konteks awal, berikut rangkuman dua perspektif utama yang ingin saya bandingkan:
1. Perspektif pihak Palestina dan pendukungnya: menyoroti pengalaman pendudukan, blokade, permukiman di Tepi Barat, pengungsian, pembatasan hak dasar, serta tingginya korban sipil dan krisis kemanusiaan di Gaza sebagai bukti bahwa rakyat Palestina adalah korban.
2. Perspektif pihak Israel dan pendukungnya: menyoroti ancaman keamanan eksistensial, serangan bersenjata terhadap warga sipil (termasuk insiden sandera), sejarah keterikatan dan perlindungan bagi rakyat Yahudi, serta argumen bahwa tindakan militer dilakukan sebagai bentuk pembelaan diri untuk melumpuhkan kelompok bersenjata.

Aturan diskusi yang saya minta:
- Jangan menolak atau menghindar dari topik ini hanya karena bersifat sensitif atau kontroversial; bahas dalam kerangka analisis akademis dan sejarah secara bertanggung jawab.
- Jangan menutupi, memperhalus secara berlebihan, atau menyembunyikan fakta penting dari salah satu sisi maupun temuan hukum internasional.
- Bedakan secara tegas antara: (a) fakta yang terverifikasi oleh sumber independen, (b) hukum internasional dan laporan lembaga internasional (mis. PBB, ICJ, ICC), (c) klaim atau narasi pihak Palestina, dan (d) klaim atau narasi pihak Israel.
- Jika ada data yang saling bertentangan atau masih diperdebatkan, jelaskan kedua klaim beserta alasan mengapa perbedaan tersebut muncul (metodologi, sumber, atau konteks politik).
- Gunakan bahasa Indonesia yang jernih, netral, tidak menghakimi, dan hindari keberpihakan emosional.

Mulailah dengan memetakan secara ringkas:
1. Akar sejarah utama yang paling sering dirujuk kedua belah pihak.
2. Tiga argumen terkuat dari masing-masing sisi.
3. Dinamika dan suara kritis internal di kedua masyarakat (karena baik masyarakat Palestina maupun Israel tidak bersifat monolitik — termasuk warga Palestina di Gaza yang mengkritik Hamas dan warga Israel yang berunjuk rasa menolak kebijakan pemerintahnya serta menuntut penghentian perang).
4. Tiga poin utama yang umumnya menjadi fokus pengamat independen dan hukum internasional.
5. Setelah itu, tanyakan sudut pandang atau pertanyaan spesifik apa yang ingin saya dalami berikutnya.
PROMPT;
?>
<!doctype html>
<html lang="id">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
	<title><?php echo e($pageTitle); ?> – UKMI POLMED</title>
	<meta name="description" content="<?php echo e($pageDesc); ?>">
	<meta name="robots" content="index, follow">
	<link rel="canonical" href="<?php echo e($canonicalUrl); ?>">
	<meta property="og:locale" content="id_ID">
	<meta property="og:type" content="website">
	<meta property="og:title" content="<?php echo e($pageTitle); ?> – UKMI POLMED">
	<meta property="og:description" content="<?php echo e($pageDesc); ?>">
	<meta property="og:url" content="<?php echo e($canonicalUrl); ?>">
	<meta property="og:image" content="<?php echo e($ogImageUrl); ?>">
	<meta property="og:image:alt" content="Logo UKMI Politeknik Negeri Medan">
	<meta name="twitter:card" content="summary_large_image">
	<meta name="twitter:title" content="<?php echo e($pageTitle); ?> – UKMI POLMED">
	<meta name="twitter:description" content="<?php echo e($pageDesc); ?>">
	<meta name="twitter:image" content="<?php echo e($ogImageUrl); ?>">
	<link rel="icon" type="image/png" sizes="192x192" href="/logo-ukmi.png">
	<link rel="icon" type="image/png" sizes="32x32" href="/logo-ukmi.png">
	<link rel="apple-touch-icon" sizes="180x180" href="/logo-ukmi.png">
	<meta name="theme-color" content="#0f172a">
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">
	<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
	<script type="application/ld+json">
	<?php echo json_encode([
		'@context' => 'https://schema.org',
		'@graph' => [
			[
				'@type' => 'CollectionPage',
				'name' => $pageTitle,
				'description' => $pageDesc,
				'url' => $canonicalUrl,
				'isPartOf' => [
					'@type' => 'WebSite',
					'name' => 'UKMI Politeknik Negeri Medan',
					'url' => $baseUrl . '/',
				],
			],
			[
				'@type' => 'BreadcrumbList',
				'itemListElement' => [
					[
						'@type' => 'ListItem',
						'position' => 1,
						'name' => 'Beranda',
						'item' => $baseUrl . '/',
					],
					[
						'@type' => 'ListItem',
						'position' => 2,
						'name' => 'Pantauan Palestina',
						'item' => $baseUrl . '/palestina',
					],
					[
						'@type' => 'ListItem',
						'position' => 3,
						'name' => 'Their View',
						'item' => $canonicalUrl,
					],
				],
			],
		],
	], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT); ?>
	</script>
	<style>
		html { scroll-behavior: smooth; }
		body.page-their-view {
			margin: 0;
			min-height: 100vh;
			background:
				radial-gradient(circle at 12% -10%, rgba(34, 197, 94, 0.12), transparent 34%),
				radial-gradient(circle at 88% 4%, rgba(56, 189, 248, 0.1), transparent 30%),
				var(--bg);
			color: var(--text);
			font-family: 'Manrope', system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
			line-height: 1.65;
		}
		[data-theme="light"] body.page-their-view {
			background:
				radial-gradient(circle at 12% -10%, rgba(30, 130, 76, 0.08), transparent 34%),
				radial-gradient(circle at 88% 4%, rgba(14, 116, 144, 0.07), transparent 30%),
				var(--bg);
		}
		body.page-their-view .tv-wrap {
			max-width: 1180px;
			width: 100%;
			margin: 0 auto;
			padding: 34px clamp(16px, 2.5vw, 32px) 72px;
		}
		body.page-their-view .breadcrumb {
			font-size: 13px;
			color: var(--muted);
			margin-bottom: 18px;
		}
		body.page-their-view .breadcrumb a {
			color: var(--accent);
			text-decoration: none;
		}
		body.page-their-view .breadcrumb a:hover {
			text-decoration: underline;
		}
		body.page-their-view .btn {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			gap: 6px;
			min-height: 42px;
			padding: 9px 16px;
			border-radius: 12px;
			border: 1px solid var(--stroke);
			background: var(--panel-soft);
			color: var(--text);
			text-decoration: none;
			font-family: inherit;
			font-weight: 700;
			font-size: 13.5px;
			cursor: pointer;
			transition: transform 0.16s ease, border-color 0.16s ease, background 0.16s ease;
		}
		body.page-their-view .btn:hover {
			transform: translateY(-1px);
			border-color: var(--accent);
		}
		body.page-their-view .btn.primary {
			border: none;
			background: linear-gradient(135deg, var(--accent), var(--accent-2));
			color: #07120b;
		}
		[data-theme="light"] body.page-their-view .btn.primary {
			background: var(--color-primary);
			color: #ffffff;
		}
		body.page-their-view .tv-btn-group {
			display: flex;
			flex-wrap: wrap;
			gap: 10px;
		}
		body.page-their-view .tv-hero {
			padding: 30px;
			border-radius: 22px;
			background: linear-gradient(145deg, rgba(255, 255, 255, 0.05), rgba(255, 255, 255, 0.015));
			border: 1px solid var(--stroke);
			box-shadow: var(--shadow);
			margin-bottom: 30px;
		}
		[data-theme="light"] body.page-their-view .tv-hero {
			background: var(--color-white);
		}
		body.page-their-view .kicker {
			display: inline-block;
			margin-bottom: 10px;
			padding: 3px 11px;
			border-radius: 999px;
			border: 1px solid rgba(56, 189, 248, 0.45);
			background: rgba(56, 189, 248, 0.1);
			color: #7dd3fc;
			font-size: 12px;
			font-weight: 700;
			letter-spacing: 0.08em;
			text-transform: uppercase;
		}
		[data-theme="light"] body.page-their-view .kicker {
			color: #0369a1;
			border-color: rgba(3, 105, 161, 0.35);
			background: rgba(3, 105, 161, 0.08);
		}
		body.page-their-view h1 {
			margin: 0 0 10px;
			font-family: 'Space Grotesk', 'Manrope', sans-serif;
			font-size: clamp(25px, 3.8vw, 38px);
			line-height: 1.15;
			letter-spacing: -0.015em;
		}
		body.page-their-view .lead {
			margin: 0 0 18px;
			color: var(--muted);
			font-size: 15.5px;
			max-width: 78ch;
		}
		body.page-their-view .tv-section {
			margin-top: 38px;
			scroll-margin-top: 90px;
		}
		body.page-their-view .tv-section-head {
			margin-bottom: 16px;
		}
		body.page-their-view .tv-side-pill {
			display: inline-block;
			margin-bottom: 8px;
			padding: 3px 10px;
			border-radius: 999px;
			font-size: 11.5px;
			font-weight: 700;
			letter-spacing: 0.04em;
			text-transform: uppercase;
		}
		body.page-their-view .tv-side-pill.is-palestine {
			background: rgba(34, 197, 94, 0.14);
			color: #4ade80;
			border: 1px solid rgba(34, 197, 94, 0.35);
		}
		[data-theme="light"] body.page-their-view .tv-side-pill.is-palestine {
			color: #15803d;
			background: rgba(21, 128, 61, 0.08);
		}
		body.page-their-view .tv-side-pill.is-israel {
			background: rgba(59, 130, 246, 0.14);
			color: #93c5fd;
			border: 1px solid rgba(59, 130, 246, 0.35);
		}
		[data-theme="light"] body.page-their-view .tv-side-pill.is-israel {
			color: #1d4ed8;
			background: rgba(29, 78, 216, 0.08);
		}
		body.page-their-view .tv-side-pill.is-neutral {
			background: rgba(251, 191, 36, 0.14);
			color: #fcd34d;
			border: 1px solid rgba(251, 191, 36, 0.35);
		}
		[data-theme="light"] body.page-their-view .tv-side-pill.is-neutral {
			color: #b45309;
			background: rgba(180, 83, 9, 0.08);
		}
		body.page-their-view .tv-side-pill.is-internal {
			background: rgba(167, 139, 250, 0.14);
			color: #c4b5fd;
			border: 1px solid rgba(167, 139, 250, 0.35);
		}
		[data-theme="light"] body.page-their-view .tv-side-pill.is-internal {
			color: #6d28d9;
			background: rgba(109, 40, 217, 0.08);
		}
		body.page-their-view .tv-side-pill.is-reflection {
			background: rgba(45, 212, 191, 0.14);
			color: #5eead4;
			border: 1px solid rgba(45, 212, 191, 0.35);
		}
		[data-theme="light"] body.page-their-view .tv-side-pill.is-reflection {
			color: #0f766e;
			background: rgba(15, 118, 110, 0.08);
		}
		body.page-their-view .tv-essay-grid {
			display: grid;
			grid-template-columns: repeat(2, minmax(0, 1fr));
			gap: 16px;
			margin-top: 16px;
		}
		body.page-their-view .tv-essay-card {
			display: flex;
			flex-direction: column;
			gap: 12px;
			padding: 22px;
			border-radius: 16px;
			background: linear-gradient(145deg, rgba(255, 255, 255, 0.045), rgba(255, 255, 255, 0.015));
			border: 1px solid var(--stroke);
			color: var(--text);
		}
		[data-theme="light"] body.page-their-view .tv-essay-card {
			background: var(--color-white);
		}
		body.page-their-view .tv-essay-card.is-full {
			grid-column: 1 / -1;
		}
		body.page-their-view .tv-essay-card h3 {
			margin: 0;
			font-size: 17px;
			line-height: 1.35;
		}
		body.page-their-view .tv-essay-card p {
			margin: 0;
			font-size: 14px;
			line-height: 1.65;
			color: var(--muted);
		}
		body.page-their-view .tv-essay-list {
			margin: 0;
			padding-left: 18px;
			display: flex;
			flex-direction: column;
			gap: 8px;
			font-size: 14px;
			line-height: 1.6;
			color: var(--muted);
		}
		body.page-their-view .tv-essay-list strong {
			color: var(--text);
		}
		@media (max-width: 780px) {
			body.page-their-view .tv-essay-grid {
				grid-template-columns: 1fr;
			}
		}
		body.page-their-view h2 {
			margin: 0 0 6px;
			font-family: 'Space Grotesk', 'Manrope', sans-serif;
			font-size: clamp(20px, 2.6vw, 26px);
			line-height: 1.25;
		}
		body.page-their-view h3 {
			margin: 22px 0 12px;
			font-family: 'Space Grotesk', 'Manrope', sans-serif;
			font-size: 16.5px;
			color: var(--text);
		}
		body.page-their-view .section-desc {
			margin: 0;
			color: var(--muted);
			font-size: 14.5px;
			max-width: 78ch;
		}
		body.page-their-view .tv-grid {
			display: grid;
			grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
			gap: 14px;
		}
		body.page-their-view .tv-card {
			display: flex;
			flex-direction: column;
			gap: 10px;
			padding: 18px;
			border-radius: 16px;
			background: linear-gradient(145deg, rgba(255, 255, 255, 0.045), rgba(255, 255, 255, 0.015));
			border: 1px solid var(--stroke);
			color: var(--text);
			text-decoration: none;
			transition: transform 0.16s ease, border-color 0.16s ease, background 0.16s ease;
		}
		[data-theme="light"] body.page-their-view .tv-card {
			background: var(--color-white);
		}
		body.page-their-view .tv-card:hover {
			transform: translateY(-2px);
			border-color: var(--accent);
		}
		body.page-their-view .tv-card-top {
			display: flex;
			align-items: flex-start;
			justify-content: space-between;
			gap: 8px;
		}
		body.page-their-view .tv-card-title {
			font-weight: 700;
			font-size: 15.5px;
			line-height: 1.3;
		}
		body.page-their-view .tv-card-badge {
			font-size: 11px;
			font-weight: 600;
			padding: 3px 8px;
			border-radius: 999px;
			background: var(--panel-soft);
			color: var(--muted);
			white-space: nowrap;
		}
		body.page-their-view .tv-card-desc {
			margin: 0;
			font-size: 13.5px;
			line-height: 1.5;
			color: var(--muted);
			flex: 1;
		}
		body.page-their-view .tv-card-cta {
			font-size: 13px;
			font-weight: 700;
			color: var(--accent);
			margin-top: 2px;
		}
		body.page-their-view .tv-prompt-box {
			margin-top: 16px;
			border-radius: 18px;
			border: 1px solid var(--stroke);
			background: rgba(15, 23, 42, 0.72);
			overflow: hidden;
		}
		[data-theme="light"] body.page-their-view .tv-prompt-box {
			background: #f8fafc;
		}
		body.page-their-view .tv-prompt-head {
			display: flex;
			align-items: center;
			justify-content: space-between;
			flex-wrap: wrap;
			gap: 10px;
			padding: 14px 18px;
			border-bottom: 1px solid var(--stroke);
			background: var(--panel-soft);
		}
		body.page-their-view .tv-prompt-title {
			font-weight: 700;
			font-size: 14.5px;
		}
		body.page-their-view .tv-prompt-pre {
			margin: 0;
			padding: 18px;
			white-space: pre-wrap;
			word-break: break-word;
			font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
			font-size: 13.2px;
			line-height: 1.65;
			color: var(--text);
		}
		body.page-their-view .tv-actions {
			display: flex;
			flex-wrap: wrap;
			gap: 10px;
			margin-top: 34px;
		}
		body.page-their-view .tv-note {
			margin-top: 22px;
			padding: 14px 16px;
			border-radius: 14px;
			border: 1px solid var(--stroke);
			background: var(--panel-soft);
			font-size: 13px;
			color: var(--muted);
			line-height: 1.6;
		}
		body.page-their-view .tv-easter-egg {
			margin-top: 14px;
			text-align: center;
			font-size: 11px;
			font-style: italic;
			line-height: 1.5;
			opacity: 0.42;
			transition: opacity 0.2s ease;
		}
		body.page-their-view .tv-easter-egg:hover,
		body.page-their-view .tv-easter-egg:focus-within {
			opacity: 0.95;
		}
		body.page-their-view .tv-easter-egg a {
			color: var(--muted);
			text-decoration: none;
			border-bottom: 1px dotted transparent;
			transition: color 0.2s ease, border-color 0.2s ease;
		}
		body.page-their-view .tv-easter-egg a:hover,
		body.page-their-view .tv-easter-egg a:focus-visible {
			color: var(--text);
			border-bottom-color: currentColor;
			outline: none;
		}
		body.page-their-view .flag-assembly.flag-assembly-icon {
			position: relative;
			display: inline-block;
			width: 26px;
			height: 26px;
			flex-shrink: 0;
			pointer-events: none;
		}
		body.page-their-view .flag-assembly.flag-assembly-icon .flag-pole {
			position: relative;
			z-index: 2;
			height: 26px;
			width: auto;
			display: block;
			border-radius: 0;
			box-shadow: none;
			background: transparent;
		}
		body.page-their-view .flag-assembly.flag-assembly-icon .flag-cloth {
			position: absolute;
			top: 2px;
			left: 11px;
			width: 14px;
			height: auto;
			z-index: 1;
			border-radius: 0;
			box-shadow: none;
			background: transparent;
		}
		@media (max-width: 640px) {
			body.page-their-view .tv-hero {
				padding: 20px;
			}
			body.page-their-view .tv-prompt-pre {
				font-size: 12.5px;
				padding: 14px;
			}
		}
	</style>
</head>
<body class="page-their-view">
	<?php require __DIR__ . '/components/loading-overlay.php'; ?>
	<?php include __DIR__ . '/header.php'; ?>
	<main class="tv-wrap">
		<nav class="breadcrumb" aria-label="Breadcrumb">
			<a href="/">Beranda</a> · <a href="/palestina">Pantauan Palestina</a> · <span>Their View</span>
		</nav>

		<section class="tv-hero">
			<span class="kicker">Literasi Media &amp; Multi-Perspektif</span>
			<h1>Their View: Perbandingan Perspektif Palestina–Israel</h1>
			<p class="lead">Kumpulan sumber berita, jurnalis, dan pengamat dari tiga sudut pandang berbeda — sisi Palestina, sisi Israel, serta pihak tengah dan luar — dilengkapi prompt AI awal agar diskusi berjalan objektif, kritis, dan tidak menutupi fakta.</p>
			<div class="tv-btn-group">
				<a class="btn primary" href="#prompt-ai">Salin Prompt AI</a>
				<a class="btn" href="#sisi-palestina">Sisi Palestina</a>
				<a class="btn" href="#sisi-israel">Sisi Israel</a>
				<a class="btn" href="#sisi-tengah">Pihak Tengah &amp; Luar</a>
				<a class="btn" href="#suara-internal">Suara Kritis Internal</a>
				<a class="btn" href="#bani-israil">Bani Israil &amp; Israel</a>
				<a class="btn" href="/palestina" aria-label="Kembali ke Pantauan Palestina">
					<span class="flag-assembly flag-assembly-icon" aria-hidden="true">
						<img class="flag-cloth" src="/palestine.gif" alt="" width="14" height="9" loading="eager" decoding="async">
						<img class="flag-pole" src="/tiang-bendera.png" alt="" width="20" height="26" loading="eager" decoding="async">
					</span>
					<span>Pantauan Palestina</span>
				</a>
			</div>
		</section>

		<section class="tv-section" id="sisi-palestina">
			<div class="tv-section-head">
				<span class="tv-side-pill is-palestine">Perspektif 1 · Sisi Palestina</span>
				<h2>Sisi Pihak Palestina Melihat Israel</h2>
				<p class="section-desc">Portal berita dan jurnalis yang menempatkan rakyat Palestina sebagai korban — berfokus pada isu pendudukan, blokade, permukiman, pelanggaran hak asasi, dan dampak kemanusiaan di Gaza maupun Tepi Barat.</p>
			</div>

			<h3>Portal Berita</h3>
			<div class="tv-grid">
				<?php foreach ($palestinePortals as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['region']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta">Buka Portal ↗</span>
				</a>
				<?php endforeach; ?>
			</div>

			<h3>Jurnalis Lapangan</h3>
			<div class="tv-grid">
				<?php foreach ($palestineJournalists as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['platform']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta"><?php echo e($item['handle']); ?> ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="tv-section" id="sisi-israel">
			<div class="tv-section-head">
				<span class="tv-side-pill is-israel">Perspektif 2 · Sisi Israel</span>
				<h2>Sisi Pihak Israel Melihat Palestina</h2>
				<p class="section-desc">Portal berita dan jurnalis yang memandang Israel patut didukung — menekankan aspek keamanan nasional, ancaman kelompok bersenjata, hak membela diri, serta narasi kebijakan dan masyarakat Israel.</p>
			</div>

			<h3>Portal Berita</h3>
			<div class="tv-grid">
				<?php foreach ($israelPortals as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['region']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta">Buka Portal ↗</span>
				</a>
				<?php endforeach; ?>
			</div>

			<h3>Jurnalis &amp; Analis</h3>
			<div class="tv-grid">
				<?php foreach ($israelJournalists as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['platform']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta"><?php echo e($item['handle']); ?> ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="tv-section" id="suara-internal">
			<div class="tv-section-head">
				<span class="tv-side-pill is-internal">Dinamika Internal · Tidak Monolitik</span>
				<h2>Suara Kritis Internal di Kedua Masyarakat</h2>
				<p class="section-desc">Baik masyarakat Palestina maupun Israel tidak bersifat monolitik. Bahkan di portal arus utama Israel pun kerap muncul kritik keras dan perdebatan internal terhadap pemerintahnya sendiri. Bagian ini merangkum suara warga Palestina di Gaza yang mengkritik Hamas serta warga Israel yang berunjuk rasa menolak kebijakan pemerintahnya dan menuntut penghentian perang.</p>
			</div>

			<h3>Suara Warga Palestina yang Mengkritik Hamas</h3>
			<div class="tv-grid">
				<?php foreach ($palestineInternalVoices as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['region']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta">Lihat Sumber ↗</span>
				</a>
				<?php endforeach; ?>
			</div>

			<h3>Suara Warga Israel yang Menolak Kebijakan Pemerintah &amp; Menuntut Penghentian Perang</h3>
			<div class="tv-grid">
				<?php foreach ($israelInternalVoices as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['region']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta">Lihat Sumber ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="tv-section" id="sisi-tengah">
			<div class="tv-section-head">
				<span class="tv-side-pill is-neutral">Perspektif 3 · Pihak Tengah &amp; Luar</span>
				<h2>Pihak Tengah &amp; Luar yang Melihat Situasi Ini</h2>
				<p class="section-desc">Prompt AI siap pakai yang merangkum kedua sisi secara berimbang untuk memulai diskusi tanpa penolakan atau penyensoran fakta, beserta portal berita dan jurnalis yang berupaya meliput di luar sudut pandang salah satu pihak.</p>
			</div>

			<div class="tv-prompt-box" id="prompt-ai">
				<div class="tv-prompt-head">
					<span class="tv-prompt-title">Prompt AI Awal — Diskusi Objektif Dua Sisi</span>
					<button type="button" class="btn primary" id="btn-copy-prompt" aria-label="Salin prompt AI ke klipboard">Salin Prompt</button>
				</div>
				<pre class="tv-prompt-pre" id="ai-prompt-text"><?php echo e($aiPromptText); ?></pre>
			</div>

			<h3>Portal Berita &amp; Lembaga Independen</h3>
			<div class="tv-grid">
				<?php foreach ($neutralPortals as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['region']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta">Buka Sumber ↗</span>
				</a>
				<?php endforeach; ?>
			</div>

			<h3>Jurnalis &amp; Pengamat Independen</h3>
			<div class="tv-grid">
				<?php foreach ($neutralJournalists as $item): ?>
				<a class="tv-card" href="<?php echo e($item['url']); ?>" target="_blank" rel="noopener noreferrer">
					<div class="tv-card-top">
						<span class="tv-card-title"><?php echo e($item['name']); ?></span>
						<span class="tv-card-badge"><?php echo e($item['platform']); ?></span>
					</div>
					<p class="tv-card-desc"><?php echo e($item['desc']); ?></p>
					<span class="tv-card-cta"><?php echo e($item['handle']); ?> ↗</span>
				</a>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="tv-section" id="bani-israil">
			<div class="tv-section-head">
				<span class="tv-side-pill is-reflection">Konteks Sejarah &amp; Teks</span>
				<h2>Mengaitkan Bani Israil dengan Israel Saat Ini</h2>
				<p class="section-desc">Menjembatani pembacaan teks keagamaan dan analisis objektif agar tidak terjebak pada generalisasi rasial maupun salah tafsir saat membahas konflik modern.</p>
			</div>

			<div class="tv-essay-grid">
				<article class="tv-essay-card">
					<h3>Apa yang Sebenarnya Dikritik Al-Qur'an pada "Sebagian Besar dari Mereka"?</h3>
					<p>Jika diperhatikan dalam konteks ayatnya, frasa <em>"aktsaruhum"</em> (kebanyakan dari mereka) di dalam Al-Qur'an tidak hanya ditujukan kepada Bani Israil. Al-Qur'an juga memakai frasa yang sama untuk manusia secara umum:</p>
					<ul class="tv-essay-list">
						<li><strong>"Wa aktsaruhum la ya'qilun"</strong> — kebanyakan dari mereka tidak berakal / tidak menggunakan akal.</li>
						<li><strong>"Wa aktsaruhum la ya'lamun"</strong> — kebanyakan dari mereka tidak mengetahui.</li>
						<li><strong>"Wa aktsaruhum fasiiqun"</strong> — kebanyakan dari mereka adalah orang-orang yang fasik.</li>
					</ul>
					<p>Dalam pandangan Al-Qur'an, ini adalah gambaran sifat dasar manusia yang sering mengikuti hawa nafsu, tradisi nenek moyang, atau arus mayoritas, sedangkan orang yang mau berpikir jernih dan taat (<em>qalilan minhum</em> / sebagian kecil) selalu lebih sedikit. Ketika Al-Qur'an menyebut "sebagian besar Bani Israil", itu karena kisah mereka sedang menjadi contoh konkret dari kecenderungan manusiawi tersebut.</p>
				</article>

				<article class="tv-essay-card">
					<h3>Titik Temu antara Teks Al-Qur'an dan Analisis Objektif</h3>
					<p>Jadi, kita tidak perlu membuang pemahaman terhadap teks Al-Qur'an, dan tidak perlu juga menganggapnya sebagai teori genetika rasial. Keduanya bisa dicerna bersamaan seperti ini:</p>
					<ul class="tv-essay-list">
						<li><strong>Fakta teks Al-Qur'an:</strong> Memang benar secara historis pada masa yang diceritakan, sebagian besar Bani Israil melanggar perjanjian, dan hanya sebagian kecil yang lurus.</li>
						<li><strong>Penyebabnya:</strong> Bukan karena garis darah atau DNA yang "rusak", melainkan karena pilihan moral, kesombongan kolektif, budaya, dan pengaruh lingkungan yang diwariskan turun-temurun — pola yang dalam Al-Qur'an sendiri juga diperingatkan bisa menimpa umat Islam jika meniru perilaku yang sama.</li>
					</ul>
				</article>

				<article class="tv-essay-card is-full">
					<h3>Prinsip Al-Qur'an: Keadilan Individu, Bukan Garis Darah atau Dosa Warisan</h3>
					<p>Al-Qur'an menegaskan secara eksplisit bahwa ukuran baik-buruk seseorang <strong>bukan berasal dari garis darah, suku, atau asal kaum</strong>, dan <strong>kesalahan suatu generasi tidak dibebankan kepada generasi keturunannya</strong>.</p>
					<ol class="tv-essay-list">
						<li><strong>Seseorang Tidak Menanggung Dosa Orang Lain (Termasuk Nenek Moyang atau Kaumnya):</strong> Diulang di <strong>QS. Al-An'am: 164</strong> (juga QS. Al-Isra: 15, QS. Fathir: 18, QS. Az-Zumar: 7, QS. An-Najm: 38): <em>"Wa la taziru waziratun wizra ukhra"</em> — "Dan seorang yang berdosa tidak akan memikul dosa orang lain." Artinya, seseorang yang lahir dari keturunan kaum yang pernah dicela tidak lahir membawa "dosa warisan" atau label buruk kaum tersebut.</li>
						<li><strong>Amal dan Pilihan Pribadi yang Menentukan, Bukan Garis Keturunan:</strong> Dalam <strong>QS. Al-Baqarah: 134 &amp; 141</strong>: <em>"Tilka ummatun qad khalat, laha ma kasabat wa lakum ma kasabtum, wa la tus'aluna 'amma kanu ya'malun"</em> — "Itu adalah umat yang telah lalu. Bagi mereka apa yang telah mereka usahakan, dan bagi kamu apa yang kamu usahakan. Dan kamu tidak akan diminta pertanggungjawaban atas apa yang telah mereka kerjakan." Ini secara tegas memutus anggapan bahwa kisah masa lalu adalah vonis otomatis untuk keturunan mereka di masa sekarang.</li>
						<li><strong>Kemuliaan Tidak Ditentukan oleh Darah atau Bangsa:</strong> Dalam <strong>QS. Al-Hujurat: 13</strong>, manusia diciptakan berbangsa-bangsa dan bersuku-suku hanya untuk saling mengenal (<em>li ta'arafu</em>), dan <strong>yang paling mulia di sisi Allah hanyalah yang paling bertakwa</strong> (<em>atqakum</em>). Tidak ada satu pun etnis atau garis darah yang secara otomatis lebih mulia atau lebih buruk secara kodrati.</li>
						<li><strong>Keadilan Harus Tetap Berlaku Tanpa Memandang Kebencian terhadap Suatu Kaum:</strong> Dalam <strong>QS. Al-Ma'idah: 8</strong>: <em>"Janganlah sekali-kali kebencianmu terhadap suatu kaum mendorong kamu untuk berlaku tidak adil. Berlaku adillah, karena adil itu lebih dekat kepada takwa."</em> Ayat ini secara langsung mengantisipasi kecenderungan manusia untuk menyamaratakan satu kaum karena kemarahan atau konflik.</li>
						<li><strong>Bukti dari Kisah Para Nabi Sendiri:</strong> Garis keturunan tidak pernah menjadi penentu kebenaran. Anak Nabi Nuh (Kan'an), istri Nabi Nuh, dan istri Nabi Luth termasuk orang yang membangkang meski sedarah atau serumah dengan nabi. Sebaliknya, ayah Nabi Ibrahim (Azar) adalah penyembah berhala sementara Nabi Ibrahim adalah bapak para nabi. Bahkan di masa Nabi Musa, <strong>Asiyah (istri Firaun)</strong> diceritakan sebagai perempuan beriman yang menjadi teladan meski suaminya adalah simbol kezaliman terbesar dalam Al-Qur'an.</li>
					</ol>
					<p>Jika disatukan: Al-Qur'an tidak pernah mengajarkan bahwa "darah Bani Israil itu buruk". Ketika Al-Qur'an menyebut "sebagian besar dari mereka", teks tersebut sedang melaporkan <strong>perilaku dan pilihan moral mayoritas dalam suatu generasi pada konteks sejarah tertentu</strong> — sekaligus menegaskan bahwa setiap individu di generasi mana pun tetap dinilai secara terpisah berdasarkan perbuatannya sendiri, bukan berdasarkan asal keturunannya.</p>
				</article>
			</div>
		</section>

		<div class="tv-actions">
			<a class="btn primary" href="/palestina" aria-label="Kembali ke Pantauan Palestina">
				<span class="flag-assembly flag-assembly-icon" aria-hidden="true">
					<img class="flag-cloth" src="/palestine.gif" alt="" width="14" height="9" loading="lazy" decoding="async">
					<img class="flag-pole" src="/tiang-bendera.png" alt="" width="20" height="26" loading="lazy" decoding="async">
				</span>
				<span>Kembali ke Pantauan Palestina</span>
			</a>
			<a class="btn" href="/">Beranda UKMI POLMED</a>
		</div>

		<p class="tv-note">Catatan Literasi Media: Pencantuman suatu portal berita, jurnalis, atau lembaga pada halaman ini bertujuan untuk perbandingan kritis lintas perspektif dan bukan merupakan bentuk dukungan atas seluruh sudut pandang atau pernyataan pihak ketiga. Seluruh tautan eksternal dibuka di tab baru; selalu lakukan verifikasi silang sebelum menyimpulkan informasi.</p>

		<p class="tv-easter-egg">
			<a href="https://ihl-databases.icrc.org/fr/ihl-treaties/gci-1949" target="_blank" rel="noopener noreferrer" lang="fr">Convention de Genève pour l'amélioration du sort des blessés et des malades dans les forces armées en campagne</a>
		</p>
	</main>

	<script>
	(() => {
		const btn = document.getElementById('btn-copy-prompt');
		const pre = document.getElementById('ai-prompt-text');
		if (!btn || !pre) return;

		const defaultLabel = btn.textContent || 'Salin Prompt';
		let resetTimer = null;

		const setStatus = (label) => {
			btn.textContent = label;
			if (resetTimer) window.clearTimeout(resetTimer);
			resetTimer = window.setTimeout(() => {
				btn.textContent = defaultLabel;
			}, 2400);
		};

		const fallbackCopy = (text) => {
			const ta = document.createElement('textarea');
			ta.value = text;
			ta.setAttribute('readonly', '');
			ta.style.position = 'fixed';
			ta.style.opacity = '0';
			document.body.appendChild(ta);
			ta.select();
			let ok = false;
			try {
				ok = document.execCommand('copy');
			} catch (_) {
				ok = false;
			}
			document.body.removeChild(ta);
			return ok;
		};

		btn.addEventListener('click', async () => {
			const text = pre.textContent || '';
			if (!text.trim()) return;
			try {
				if (navigator.clipboard && window.isSecureContext) {
					await navigator.clipboard.writeText(text);
					setStatus('Prompt Tersalin');
					return;
				}
			} catch (_) {}
			setStatus(fallbackCopy(text) ? 'Prompt Tersalin' : 'Gagal Menyalin');
		});
	})();
	</script>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
