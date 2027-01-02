<?php
define('UKMI_ADMIN_BOOTSTRAP', true);

require_once __DIR__ . '/security_helper.php';
ukmi_session_start();
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

// Validasi murah sebelum output agar kegagalan konfigurasi awal tidak terjadi
// setelah header terkirim.
$__adminDefaultReady = false;
if (is_readable(__DIR__ . '/default.json')) {
	$__adminDefaultRaw = @file_get_contents(__DIR__ . '/default.json');
	$__adminDefaultReady = $__adminDefaultRaw !== false && is_array(json_decode($__adminDefaultRaw, true));
}
unset($__adminDefaultRaw);

$__adminSessionRole = (string) ($_SESSION['role'] ?? '');
$__adminNonPanelRole = in_array($__adminSessionRole, ['writer', 'mentoring_ikhwan', 'mentoring_akhwat', 'lpj'], true);
$__adminSessionAuth = !empty($_SESSION['admin_logged_in']) && !$__adminNonPanelRole;

// Tampilkan loader lebih awal untuk GET agar terlihat saat bootstrap S3
// masih berjalan. Redirect (logout / penulis / mentoring) tetap diproses sebelum output.
$__adminEarlyLoad = ($_SERVER['REQUEST_METHOD'] === 'GET')
	&& empty($_GET['logout'])
	&& !$__adminNonPanelRole
	&& !preg_match('#^/login/?$#', (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'))
	&& $__adminDefaultReady;
if (!$__adminEarlyLoad) {
	require __DIR__ . '/components/bootstrap.php';
}

$__adminBodyClass = $__adminEarlyLoad
	? ($__adminSessionAuth ? 'is-auth' : 'is-guest')
	: ($loggedIn ? 'is-auth' : 'is-guest');
?>
<!DOCTYPE html>
<html lang="id">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="robots" content="noindex, nofollow">
	<title>Halaman Admin</title>
	<link rel="icon" type="image/png" href="/logo-ukmi.png">
	<link rel="apple-touch-icon" href="/logo-ukmi.png">
	<link rel="shortcut icon" href="/logo-ukmi.png">
	<meta name="theme-color" content="#0f172a">
	<meta name="csrf-token" content="<?php echo htmlspecialchars(ukmi_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
	<script src="/components/ui-modal.js?v=<?php echo (int) @filemtime(__DIR__ . '/components/ui-modal.js'); ?>"></script>
	<script>
		(function() {
			const SCROLL_KEY = 'admin_scroll_y';
			const saved = sessionStorage.getItem(SCROLL_KEY);
			if (saved) {
				history.scrollRestoration = 'manual';
				const y = parseInt(saved, 10);
				if (!Number.isNaN(y)) {
					window.__ADMIN_SAVED_SCROLL__ = y;
				}
			}
		})();
	</script>
	<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body class="page-admin <?php echo $__adminBodyClass; ?>">
	<?php
	if ($__adminEarlyLoad) {
		require __DIR__ . '/components/loading-overlay.php';
		while (ob_get_level() > 0) { @ob_end_flush(); }
		@flush();
		require __DIR__ . '/components/bootstrap.php';
		echo '<script>document.body.className = ' . json_encode('page-admin ' . ($loggedIn ? 'is-auth' : 'is-guest')) . ';</script>';
	} else {
		require __DIR__ . '/components/loading-overlay.php';
	}
	?>
	<div class="admin-main">
		<div class="admin-header">
			<div class="admin-topbar-group admin-topbar-brand">
				<span class="admin-topbar-brand-logo"><img src="/logo-ukmi.png" alt="Logo UKMI POLMED"></span>
				<span class="admin-topbar-brand-title">UKMI POLMED &middot; Admin</span>
			</div>
			<div class="admin-header-actions">
				<?php if ($loggedIn): ?>
				<div class="admin-topbar-group">
					<span class="admin-user-badge" title="Akun aktif"><?php echo htmlspecialchars((string) ($_SESSION['admin_user'] ?? $config['user'] ?? 'Admin'), ENT_QUOTES, 'UTF-8'); ?></span>
					<a class="admin-topbar-icon-btn" href="/" target="_blank" rel="noopener" aria-label="Lihat Situs" title="Lihat Situs">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
					<a class="admin-topbar-icon-btn" href="https://github.com/krasyid822/ukmipolmed.xo.je" target="_blank" rel="noopener" aria-label="Repositori GitHub" title="Sisi belakang aplikasi ini!">
						<svg aria-hidden="true" focusable="false" class="octicon octicon-mark-github" viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 1C5.923 1 1 5.923 1 12c0 4.867 3.149 8.979 7.521 10.436.55.096.756-.233.756-.522 0-.262-.013-1.128-.013-2.049-2.764.509-3.479-.674-3.699-1.292-.124-.317-.66-1.293-1.127-1.554-.385-.207-.936-.715-.014-.729.866-.014 1.485.797 1.691 1.128.99 1.663 2.571 1.196 3.204.907.096-.715.385-1.196.701-1.471-2.448-.275-5.005-1.224-5.005-5.432 0-1.196.426-2.186 1.128-2.956-.111-.275-.496-1.402.11-2.915 0 0 .921-.288 3.024 1.128a10.193 10.193 0 0 1 2.75-.371c.936 0 1.871.123 2.75.371 2.104-1.43 3.025-1.128 3.025-1.128.605 1.513.221 2.64.111 2.915.701.77 1.127 1.747 1.127 2.956 0 4.222-2.571 5.157-5.019 5.432.399.344.743 1.004.743 2.035 0 1.471-.014 2.654-.014 3.025 0 .289.206.632.756.522C19.851 20.979 23 16.854 23 12c0-6.077-4.922-11-11-11Z"></path></svg>
					</a>
					<form method="post" action="/logout" style="display:inline;margin:0;">
						<?php echo ukmi_csrf_field(); ?>
						<button type="submit" class="admin-topbar-icon-btn admin-topbar-logout" aria-label="Keluar" title="Keluar" style="cursor:pointer;">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
						</button>
					</form>
				</div>
				<?php else: ?>
				<div class="admin-topbar-group">
					<button type="button" class="admin-topbar-icon-btn" id="admin_recovery_trigger" aria-label="Lupa kredensial / Pemulihan darurat" title="Lupa kredensial / Pemulihan darurat?">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></svg>
					</button>
					<a class="admin-topbar-icon-btn" href="/" target="_blank" rel="noopener" aria-label="Lihat Situs" title="Lihat Situs">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
					</a>
					<a class="admin-topbar-icon-btn" href="https://github.com/krasyid822/ukmipolmed.xo.je" target="_blank" rel="noopener" aria-label="Repositori GitHub" title="Sisi belakang aplikasi ini!">
						<svg aria-hidden="true" focusable="false" class="octicon octicon-mark-github" viewBox="0 0 24 24" width="16" height="16" fill="currentColor"><path d="M12 1C5.923 1 1 5.923 1 12c0 4.867 3.149 8.979 7.521 10.436.55.096.756-.233.756-.522 0-.262-.013-1.128-.013-2.049-2.764.509-3.479-.674-3.699-1.292-.124-.317-.66-1.293-1.127-1.554-.385-.207-.936-.715-.014-.729.866-.014 1.485.797 1.691 1.128.99 1.663 2.571 1.196 3.204.907.096-.715.385-1.196.701-1.471-2.448-.275-5.005-1.224-5.005-5.432 0-1.196.426-2.186 1.128-2.956-.111-.275-.496-1.402.11-2.915 0 0 .921-.288 3.024 1.128a10.193 10.193 0 0 1 2.75-.371c.936 0 1.871.123 2.75.371 2.104-1.43 3.025-1.128 3.025-1.128.605 1.513.221 2.64.111 2.915.701.77 1.127 1.747 1.127 2.956 0 4.222-2.571 5.157-5.019 5.432.399.344.743 1.004.743 2.035 0 1.471-.014 2.654-.014 3.025 0 .289.206.632.756.522C19.851 20.979 23 16.854 23 12c0-6.077-4.922-11-11-11Z"></path></svg>
					</a>
				</div>
				<?php endif; ?>
			</div>
		</div>
		<?php if ($loggedIn && !empty($isLoginPortalRoute)): ?>
			<?php
			$mentoringBaseUrl = is_dir($projectRoot . '/terpadu/mai/mentoring')
				? '/terpadu/mai/mentoring'
				: (is_dir($projectRoot . '/terpadu/mentoring-agama-islam/kelola-kelompok-mentoring')
					? '/terpadu/mentoring-agama-islam/kelola-kelompok-mentoring'
					: '/terpadu/mai/mentoring');
			$mentoringLogoUrl = $mentoringBaseUrl . '/public/assets/img/favicon.jpeg?v=2';
			$portalCards = [];
			if ($currentRole === 'admin') {
				$portalCards[] = ['title' => 'Panel Admin Utama', 'desc' => 'Kelola seluruh konten, akun, SEO, dan pengaturan situs.', 'url' => '/admin', 'badge' => 'Admin', 'logo' => '/logo-ukmi.png', 'logo_alt' => 'Logo Panel Admin Utama UKMI POLMED'];
				$portalCards[] = ['title' => 'UKMI AppStore', 'desc' => 'Unggah, perbarui, dan kelola aplikasi lintas platform OS.', 'url' => '/upload-aplikasi', 'badge' => 'AppStore', 'logo' => '/terpadu/tools/loading-overlay-logo.svg', 'logo_alt' => 'Logo UKMI AppStore'];
				$portalCards[] = ['title' => 'Panel Mentoring', 'desc' => 'Kelola data master mentor, tim, mentee, dan laporan.', 'url' => admin_mentoring_master_url($projectRoot), 'badge' => 'Mentoring', 'logo' => $mentoringLogoUrl, 'logo_alt' => 'Logo Panel Mentoring UKMI POLMED'];
				$portalCards[] = ['title' => 'Tool Penyusunan LPJ', 'desc' => 'Susun, hitung, dan ekspor LPJ (DOCX, PDF, Diff).', 'url' => '/terpadu/tools/lpj/', 'badge' => 'LPJ', 'logo' => '/terpadu/tools/loading-overlay-logo.svg', 'logo_alt' => 'Logo Tool LPJ UKMI POLMED'];
			} elseif ($currentRole === 'writer') {
				$wAcc = authors_find_by_id($currentAuthorId);
				if (is_array($wAcc)) {
					if (author_can_write($wAcc)) {
						$portalCards[] = ['title' => 'Panel Penulis', 'desc' => 'Tulis dan kelola artikel blog.', 'url' => '/menulis', 'badge' => 'Menulis', 'logo' => '/logo-ukmi.png', 'logo_alt' => 'Logo Panel Penulis UKMI POLMED'];
					}
					if (author_can_appstore($wAcc)) {
						$portalCards[] = ['title' => 'UKMI AppStore', 'desc' => 'Unggah, perbarui, dan kelola aplikasi Anda.', 'url' => '/upload-aplikasi', 'badge' => 'AppStore', 'logo' => '/terpadu/tools/loading-overlay-logo.svg', 'logo_alt' => 'Logo UKMI AppStore'];
					}
					if (author_can_lpj($wAcc)) {
						$portalCards[] = ['title' => 'Tool Penyusunan LPJ', 'desc' => 'Susun, hitung, dan ekspor LPJ sesuai lingkup akun Anda.', 'url' => '/terpadu/tools/lpj/', 'badge' => 'LPJ', 'logo' => '/terpadu/tools/loading-overlay-logo.svg', 'logo_alt' => 'Logo Tool LPJ UKMI POLMED'];
					}
				}
			} elseif (in_array($currentRole, ['mentoring_ikhwan', 'mentoring_akhwat'], true)) {
				$portalCards[] = ['title' => 'Panel Mentoring', 'desc' => 'Kelola data master mentoring sesuai cakupan akun Anda.', 'url' => admin_mentoring_master_url($projectRoot), 'badge' => 'Mentoring', 'logo' => $mentoringLogoUrl, 'logo_alt' => 'Logo Panel Mentoring UKMI POLMED'];
			} elseif ($currentRole === 'lpj') {
				$portalCards[] = ['title' => 'Tool Penyusunan LPJ', 'desc' => 'Susun, hitung, dan ekspor LPJ sesuai lingkup akun Anda.', 'url' => '/terpadu/tools/lpj/', 'badge' => 'LPJ', 'logo' => '/terpadu/tools/loading-overlay-logo.svg', 'logo_alt' => 'Logo Tool LPJ UKMI POLMED'];
			}
			?>
			<h1>Portal Proyek</h1>
			<p>Pilih proyek yang dapat diakses oleh akun Anda.</p>
			<?php if (empty($portalCards)): ?>
				<div class="section">
					<p class="muted-text" style="margin:0;">Akun Anda belum memiliki izin akses ke proyek mana pun. Hubungi admin untuk mengaktifkan izin.</p>
				</div>
			<?php else: ?>
				<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap:14px; margin-top:14px;">
					<?php foreach ($portalCards as $pc): ?>
					<a href="<?php echo htmlspecialchars($pc['url'], ENT_QUOTES, 'UTF-8'); ?>" class="section" style="display:block; text-decoration:none; color:inherit; border:1px solid rgba(148,163,184,0.25); transition:transform 0.15s ease;">
						<div style="display:flex; align-items:flex-start; gap:12px;">
							<div style="width:44px; height:44px; flex-shrink:0; border-radius:10px; background:rgba(15,23,42,0.45); border:1px solid rgba(148,163,184,0.2); display:flex; align-items:center; justify-content:center; overflow:hidden; padding:4px;">
								<img src="<?php echo htmlspecialchars((string) ($pc['logo'] ?? '/logo-ukmi.png'), ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars((string) ($pc['logo_alt'] ?? $pc['title']), ENT_QUOTES, 'UTF-8'); ?>" width="36" height="36" loading="lazy" decoding="async" style="width:100%; height:100%; object-fit:contain; border-radius:6px; display:block;" onerror="this.onerror=null;this.src='/logo-ukmi.png';">
							</div>
							<div style="flex:1; min-width:0;">
								<div style="display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:6px;">
									<strong style="font-size:16px;"><?php echo htmlspecialchars($pc['title'], ENT_QUOTES, 'UTF-8'); ?></strong>
									<span style="font-size:11px; padding:2px 8px; border-radius:999px; background:rgba(56,189,248,0.16); color:#38bdf8;"><?php echo htmlspecialchars($pc['badge'], ENT_QUOTES, 'UTF-8'); ?></span>
								</div>
								<p class="muted-text" style="margin:0; font-size:13px;"><?php echo htmlspecialchars($pc['desc'], ENT_QUOTES, 'UTF-8'); ?></p>
							</div>
						</div>
					</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		<?php elseif ($loggedIn): ?>
			<div class="admin-search-bar" role="search">
				<label class="sr-only" for="admin-search-input">Cari modul atau pengaturan admin</label>
				<div class="admin-search-input-wrap">
					<input type="search" id="admin-search-input" class="admin-search-input" placeholder="Cari modul, pengaturan, atau konten admin... (tekan /)" autocomplete="off">
					<button type="button" id="admin-search-clear" class="admin-search-clear btn-secondary" hidden aria-label="Hapus pencarian">✕</button>
				</div>
				<div id="admin-search-status" class="admin-search-status muted-text" role="status" aria-live="polite" hidden></div>
			</div>
			<nav class="admin-quick-nav" id="admin-quick-nav" aria-label="Navigasi cepat modul admin"></nav>
			<div class="section admin-search-empty" id="admin-search-empty" hidden>
				<p class="muted-text" style="margin:0 0 10px;">Tidak ada modul atau pengaturan yang cocok dengan pencarian Anda.</p>
				<button type="button" id="admin-search-reset" class="btn-secondary">Reset pencarian</button>
			</div>
			<div class="admin-feature-block" id="feature-insight-storage" data-feature="insight-storage" data-feature-label="Penyimpanan Insight">
				<?php require __DIR__ . '/components/penyimpanan-insight.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-session" data-feature="session" data-feature-label="Sesi">
				<?php require __DIR__ . '/components/sesi.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-credential" data-feature="credential" data-feature-label="Kredensial Admin">
				<?php require __DIR__ . '/components/kredensial-admin.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-biodata" data-feature="biodata" data-feature-label="Biodata UKM">
				<?php require __DIR__ . '/components/biodata-ukm.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-log" data-feature="log" data-feature-label="Log Akses">
				<?php require __DIR__ . '/components/log.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-registration" data-feature="registration" data-feature-label="Link Pendaftaran">
				<?php require __DIR__ . '/components/link-pendaftaran.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-hero-cards" data-feature="hero-cards" data-feature-label="Header Card Presentation">
				<?php require __DIR__ . '/components/header-card-presentation.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-shortcut-cards" data-feature="shortcut-cards" data-feature-label="Kartu Baca Ini">
				<?php require __DIR__ . '/components/shortcut-cards.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-divisions" data-feature="divisions" data-feature-label="Divisi Kepengurusan">
				<?php require __DIR__ . '/components/divisi-kepengurusan.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-docs" data-feature="docs" data-feature-label="Kartu Dokumentasi">
				<?php require __DIR__ . '/components/kartu-dokumentasi.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-faq" data-feature="faq" data-feature-label="Pengelola FAQ">
				<?php require __DIR__ . '/components/pengelola-faq.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-regulation-docs" data-feature="regulation-docs" data-feature-label="Dokumen Aturan UKMI">
				<?php require __DIR__ . '/components/dokumen-aturan.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-kotak-saran" data-feature="kotak-saran" data-feature-label="Kelola Kotak Saran">
				<?php require __DIR__ . '/components/kelola-kotak-saran.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-blog" data-feature="blog" data-feature-label="Pengelola Blog">
				<?php require __DIR__ . '/components/pengelola-blog.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-comment-moderation" data-feature="comment-moderation" data-feature-label="Moderasi Komentar">
				<?php require __DIR__ . '/components/moderasi-komentar.php'; ?>
			</div>
			<div class="admin-feature-block" id="feature-seo-corrector" data-feature="seo-corrector" data-feature-label="Korektor Holistic SEO">
				<?php require __DIR__ . '/components/korektor-seo.php'; ?>
			</div>
			<button type="button" class="admin-back-to-top btn-secondary" id="admin-back-to-top" aria-label="Kembali ke atas">↑ Ke atas</button>
			<div id="admin_high_access_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="high_access_modal_title" aria-hidden="true">
				<div class="cred-modal">
					<div class="cred-modal-head">
						<h3 id="high_access_modal_title">Mode Akses Tinggi</h3>
					</div>
					<p class="muted-text" id="high_access_modal_desc" style="margin:0 0 12px; font-size:13px;">Masukkan key admin saat ini untuk membuka mode akses tinggi.</p>
					<form method="post" class="stack-sm" id="admin_high_access_form"><?php echo ukmi_csrf_field(); ?>
						<div>
							<label for="high_access_code_input">Key admin saat ini</label>
							<input type="password" id="high_access_code_input" name="unlock_credential_code" required autocomplete="current-password" placeholder="Masukkan key admin saat ini">
						</div>
						<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
							<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('admin_high_access_modal')" style="width:auto;">Batal</button>
							<button type="submit" style="width:auto;">Buka Akses Tinggi</button>
						</div>
					</form>
				</div>
			</div>
		<?php else: ?>
			<h1>Login Admin</h1>
			<p>Masukkan user dan key untuk mengakses halaman admin.</p>
			<form method="post"><?php echo ukmi_csrf_field(); ?>
				<div>
					<label for="user">User</label>
					<input type="text" id="user" name="user" required autocomplete="username">
				</div>
				<div>
					<label for="key">Key</label>
					<input type="password" id="key" name="key" required autocomplete="current-password">
				</div>
				<div class="actions">
					<button type="submit">Masuk</button>
				</div>
			</form>
			<div id="admin_recovery_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="recovery_modal_title" aria-hidden="true">
				<div class="cred-modal">
					<div class="cred-modal-head">
						<h3 id="recovery_modal_title">Pemulihan Darurat</h3>
					</div>
					<p class="muted-text" style="margin:0 0 8px; font-size:13px;">Masukkan <strong>Master Key</strong> (diatur terpusat di <code>default.json</code>) untuk mereset User &amp; Key kembali ke nilai bawaan (<code>default.json</code>) dan mengeluarkan seluruh sesi aktif.</p>
					<p class="muted-text" style="margin:0 0 12px; font-size:13px;">Status: Master key telah digunakan <strong><?php echo (int) ($recoveryCount ?? 0); ?> kali</strong>.</p>
					<form method="post" class="stack-sm" id="admin_recovery_form"><?php echo ukmi_csrf_field(); ?>
						<input type="hidden" name="recover_credentials" value="1">
						<div>
							<label for="recovery_key">Recovery Key Master</label>
							<input type="password" id="recovery_key" name="recovery_key" required autocomplete="off" placeholder="Masukkan recovery key server">
						</div>
						<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
							<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('admin_recovery_modal')" style="width:auto;">Batal</button>
							<button type="submit" class="btn-danger" style="width:auto;">Reset Kredensial ke Default</button>
						</div>
					</form>
				</div>
			</div>
		<?php endif; ?>
	</div>
	<script>
	(function () {
		const SCROLL_KEY = 'admin_scroll_y';
		const savedScroll = window.__ADMIN_SAVED_SCROLL__;
		if (typeof savedScroll === 'number' && Number.isFinite(savedScroll)) {
			const restore = () => window.scrollTo(0, savedScroll);
			requestAnimationFrame(restore);
			setTimeout(restore, 0);
			setTimeout(restore, 120);
			setTimeout(restore, 260);
			sessionStorage.removeItem(SCROLL_KEY);
			window.__ADMIN_SAVED_SCROLL__ = null;
		}

		document.querySelectorAll('form').forEach(form => {
			form.addEventListener('submit', () => {
				sessionStorage.setItem(SCROLL_KEY, String(window.scrollY));
			});
		});

		(function enableAutosave() {
			if (!document.body.classList.contains('is-auth')) return;
			const PREFIX = 'admin_autosave_';
			const forms = document.querySelectorAll('form[data-autosave-key]');

			function serialize(form) {
				const data = {};
				form.querySelectorAll('input, textarea, select').forEach(el => {
					if (!el.name) return;
					const type = (el.type || '').toLowerCase();
					if (['submit', 'button', 'file', 'password', 'hidden'].includes(type)) return;
					if (type === 'checkbox' || type === 'radio') {
						data[el.name] = !!el.checked;
					} else {
						data[el.name] = el.value;
					}
				});
				return data;
			}

			function restore(form, data) {
				form.querySelectorAll('input, textarea, select').forEach(el => {
					if (!el.name) return;
					const type = (el.type || '').toLowerCase();
					if (['submit', 'button', 'file', 'password', 'hidden'].includes(type)) return;
					if (!(el.name in data)) return;
					const val = data[el.name];
					if (type === 'checkbox' || type === 'radio') {
						el.checked = !!val;
					} else if (typeof val === 'string') {
						el.value = val;
					}
				});
			}

			forms.forEach(form => {
				const key = form.getAttribute('data-autosave-key');
				if (!key) return;
				const storageKey = PREFIX + key;
				const initialSerialized = JSON.stringify(serialize(form));
				let saveTimer = null;

				let banner = null;
				const ensureBanner = (text, draftData) => {
					if (!banner) {
						banner = document.createElement('div');
						banner.className = 'autosave-banner';
						const msg = document.createElement('span');
						msg.className = 'autosave-msg';
						const actions = document.createElement('div');
						actions.className = 'autosave-actions';
						const restoreBtn = document.createElement('button');
						restoreBtn.type = 'button';
						restoreBtn.className = 'btn-secondary autosave-clear autosave-restore';
						restoreBtn.textContent = 'Pulihkan draf';
						restoreBtn.hidden = true;
						restoreBtn.addEventListener('click', () => {
							if (banner && banner.__draftData) {
								restore(form, banner.__draftData);
								restoreBtn.hidden = true;
								const msgEl = banner.querySelector('.autosave-msg');
								if (msgEl) msgEl.textContent = 'Draf lokal dipulihkan.';
							}
						});
						const clearBtn = document.createElement('button');
						clearBtn.type = 'button';
						clearBtn.className = 'btn-secondary autosave-clear';
						clearBtn.textContent = 'Buang draf';
						clearBtn.addEventListener('click', () => {
							try { localStorage.removeItem(storageKey); } catch (_) {}
							form.reset();
							if (banner) {
								banner.remove();
								banner = null;
							}
						});
						actions.appendChild(restoreBtn);
						actions.appendChild(clearBtn);
						banner.appendChild(msg);
						banner.appendChild(actions);
						form.prepend(banner);
					}
					const msgEl = banner.querySelector('.autosave-msg');
					if (msgEl) msgEl.textContent = text;
					const restoreBtnEl = banner.querySelector('.autosave-restore');
					if (restoreBtnEl) {
						if (draftData && typeof draftData === 'object') {
							banner.__draftData = draftData;
							restoreBtnEl.hidden = false;
						} else {
							banner.__draftData = null;
							restoreBtnEl.hidden = true;
						}
					}
				};

				const triggerSave = () => {
					clearTimeout(saveTimer);
					saveTimer = setTimeout(() => {
						try {
							localStorage.setItem(storageKey, JSON.stringify(serialize(form)));
							ensureBanner('Draf lokal tersimpan otomatis.');
						} catch (_) {}
					}, 240);
				};

				const raw = localStorage.getItem(storageKey);
				if (raw) {
					try {
						const data = JSON.parse(raw);
						if (data && typeof data === 'object' && JSON.stringify(data) !== initialSerialized) {
							const hasExisting = Array.from(form.querySelectorAll('input, textarea, select')).some(el => {
								const type = (el.type || '').toLowerCase();
								if (['submit', 'button', 'file', 'password', 'hidden'].includes(type)) return false;
								if (!el.name) return false;
								if (type === 'checkbox' || type === 'radio') return el.checked;
								return !!el.value;
							});
							if (!hasExisting) {
								restore(form, data);
								ensureBanner('Draf lokal dipulihkan.');
							} else {
								ensureBanner('Ada draf lokal yang belum disimpan.', data);
							}
						}
					} catch (_) {}
				}

				form.addEventListener('input', triggerSave);
				form.addEventListener('change', triggerSave);
				form.addEventListener('ukmi:softsave-success', () => {
					try { localStorage.removeItem(storageKey); } catch (_) {}
				});
				form.addEventListener('ukmi:softsave-failed', () => {
					clearTimeout(saveTimer);
					try {
						localStorage.setItem(storageKey, JSON.stringify(serialize(form)));
						ensureBanner('Simpan gagal — draf lokal tetap dipertahankan.');
					} catch (_) {}
				});
			});
		})();

		(function enableFeatureVisibilityToggle() {
			if (!document.body.classList.contains('is-auth')) return;
			const blocks = Array.from(document.querySelectorAll('.admin-feature-block[data-feature]'));
			const quickNav = document.getElementById('admin-quick-nav');
			const searchInput = document.getElementById('admin-search-input');
			const searchClear = document.getElementById('admin-search-clear');
			const searchStatus = document.getElementById('admin-search-status');
			const searchEmpty = document.getElementById('admin-search-empty');
			const searchReset = document.getElementById('admin-search-reset');
			if (!blocks.length) return;

			const STORAGE_KEY = 'admin_feature_visibility_v1';
			let state = {};
			try {
				const raw = localStorage.getItem(STORAGE_KEY);
				if (raw) {
					const parsed = JSON.parse(raw);
					if (parsed && typeof parsed === 'object') state = parsed;
				}
			} catch (_) {}

			const hasSaved = blocks.some((b) => Object.prototype.hasOwnProperty.call(state, b.dataset.feature));
			if (!hasSaved && blocks[0]) {
				blocks.forEach((b, idx) => {
					state[b.dataset.feature] = idx === 0;
				});
			}

			function saveState() {
				try {
					localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
				} catch (_) {}
			}

			function applyVisibility() {
				blocks.forEach((block) => {
					const f = block.dataset.feature;
					const visible = !!state[f];
					block.classList.toggle('is-hidden', !visible);
				});
			}

			function syncQuickNav() {
				if (!quickNav) return;
				const searchActive = document.body.classList.contains('has-admin-search');
				quickNav.replaceChildren();
				blocks.forEach((block) => {
					if (searchActive && block.classList.contains('is-search-hidden')) return;
					const feature = block.dataset.feature;
					const label = block.dataset.featureLabel || feature;
					const active = !!state[feature];
					const link = document.createElement('a');
					link.href = '#feature-' + feature;
					link.dataset.feature = feature;
					link.textContent = label;
					link.classList.toggle('is-active', active);
					link.setAttribute('aria-pressed', active ? 'true' : 'false');
					link.addEventListener('click', (e) => {
						e.preventDefault();
						if (document.body.classList.contains('has-admin-search') && searchInput) {
							searchInput.value = '';
							document.body.classList.remove('has-admin-search');
							blocks.forEach((b) => b.classList.remove('is-search-hidden'));
							if (searchClear) searchClear.hidden = true;
							if (searchStatus) { searchStatus.hidden = true; searchStatus.textContent = ''; }
							if (searchEmpty) searchEmpty.hidden = true;
							state[feature] = true;
						} else {
							state[feature] = !state[feature];
						}
						saveState();
						applyVisibility();
						syncQuickNav();
					});
					quickNav.appendChild(link);
				});
			}

			applyVisibility();
			syncQuickNav();

			function applyAdminSearch(rawQuery) {
				const trimmed = String(rawQuery || '').trim();
				const tokens = trimmed.toLowerCase().split(/\s+/).filter(Boolean);
				if (!tokens.length) {
					document.body.classList.remove('has-admin-search');
					blocks.forEach((block) => block.classList.remove('is-search-hidden'));
					if (searchClear) searchClear.hidden = true;
					if (searchStatus) {
						searchStatus.hidden = true;
						searchStatus.textContent = '';
					}
					if (searchEmpty) searchEmpty.hidden = true;
					applyVisibility();
					syncQuickNav();
					return;
				}

				document.body.classList.add('has-admin-search');
				let matchedCount = 0;
				blocks.forEach((block) => {
					const haystack = [
						block.dataset.featureLabel || '',
						block.dataset.feature || '',
						block.textContent || ''
					].join(' ').toLowerCase();
					const matched = tokens.every((token) => haystack.includes(token));
					block.classList.toggle('is-search-hidden', !matched);
					block.classList.toggle('is-hidden', !matched);
					if (matched) matchedCount += 1;
				});

				if (searchClear) searchClear.hidden = false;
				if (searchStatus) {
					searchStatus.hidden = false;
					searchStatus.textContent = matchedCount > 0
						? `Menampilkan ${matchedCount} dari ${blocks.length} modul untuk "${trimmed}"`
						: `Tidak ada modul yang cocok untuk "${trimmed}"`;
				}
				if (searchEmpty) searchEmpty.hidden = matchedCount > 0;
				syncQuickNav();
			}

			if (searchInput) {
				searchInput.addEventListener('input', () => {
					applyAdminSearch(searchInput.value);
				});
				searchInput.addEventListener('keydown', (e) => {
					if (e.key === 'Escape') {
						if (searchInput.value) {
							searchInput.value = '';
							applyAdminSearch('');
						} else {
							searchInput.blur();
						}
					}
				});
			}

			const resetSearch = () => {
				if (searchInput) {
					searchInput.value = '';
					applyAdminSearch('');
					searchInput.focus();
				}
			};
			searchClear?.addEventListener('click', resetSearch);
			searchReset?.addEventListener('click', resetSearch);

			document.addEventListener('keydown', (e) => {
				if (e.key !== '/' || e.ctrlKey || e.metaKey || e.altKey || !searchInput) return;
				const active = document.activeElement;
				const tag = active ? active.tagName : '';
				if (tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (active && active.isContentEditable)) return;
				e.preventDefault();
				searchInput.focus();
				searchInput.select();
			});

			const backToTopBtn = document.getElementById('admin-back-to-top');
			if (backToTopBtn) {
				const syncBackToTop = () => {
					backToTopBtn.classList.toggle('is-visible', window.scrollY > 320);
				};
				window.addEventListener('scroll', syncBackToTop, { passive: true });
				syncBackToTop();
				backToTopBtn.addEventListener('click', () => {
					window.scrollTo({ top: 0, behavior: 'smooth' });
				});
			}
		})();
	})();

	window.ukmiOpenCredModal = function (id) {
		var el = document.getElementById(id);
		if (!el) return;
		el.classList.add('is-open');
		el.setAttribute('aria-hidden', 'false');
		setTimeout(function () {
			el.querySelectorAll('form').forEach(function (f) {
				if (typeof f.__ukmiResetDirty === 'function') {
					f.__ukmiResetDirty();
				}
			});
		}, 0);
	};

	window.ukmiCloseCredModal = function (id) {
		var el = document.getElementById(id);
		if (!el) return;
		el.classList.remove('is-open');
		el.setAttribute('aria-hidden', 'true');
	};

	window.ukmiRequestHighAccess = function (fieldName, title, desc) {
		var input = document.getElementById('high_access_code_input');
		var titleEl = document.getElementById('high_access_modal_title');
		var descEl = document.getElementById('high_access_modal_desc');
		if (!input) return;
		input.name = fieldName || 'unlock_credential_code';
		input.value = '';
		if (titleEl) titleEl.textContent = title || 'Mode Akses Tinggi';
		if (descEl) descEl.textContent = desc || 'Masukkan key admin saat ini untuk membuka mode akses tinggi.';
		window.ukmiOpenCredModal('admin_high_access_modal');
		setTimeout(function () { input.focus(); }, 40);
	};

	(function () {
		var highModal = document.getElementById('admin_high_access_modal');
		if (highModal) {
			highModal.addEventListener('click', function (e) {
				if (e.target === highModal) window.ukmiCloseCredModal('admin_high_access_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && highModal.classList.contains('is-open')) {
					window.ukmiCloseCredModal('admin_high_access_modal');
				}
			});
		}

		var recoveryTrigger = document.getElementById('admin_recovery_trigger');
		var recoveryModal = document.getElementById('admin_recovery_modal');
		if (recoveryTrigger && recoveryModal) {
			recoveryTrigger.addEventListener('click', function () {
				window.ukmiOpenCredModal('admin_recovery_modal');
				var keyInput = document.getElementById('recovery_key');
				if (keyInput) setTimeout(function () { keyInput.focus(); }, 40);
			});
			recoveryModal.addEventListener('click', function (e) {
				if (e.target === recoveryModal) window.ukmiCloseCredModal('admin_recovery_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && recoveryModal.classList.contains('is-open')) {
					window.ukmiCloseCredModal('admin_recovery_modal');
				}
			});
		}
	})();

	window.ukmiInitAdminTable = function (cfg) {
		var table = document.getElementById(cfg.tableId);
		if (!table) return;
		var searchInput = cfg.searchId ? document.getElementById(cfg.searchId) : null;
		var perPageSelect = cfg.perPageId ? document.getElementById(cfg.perPageId) : null;
		var emptyRow = cfg.emptyRowId ? document.getElementById(cfg.emptyRowId) : null;
		var paginationEl = cfg.paginationId ? document.getElementById(cfg.paginationId) : null;
		var pageInfoEl = cfg.pageInfoId ? document.getElementById(cfg.pageInfoId) : null;
		var pageControlsEl = cfg.pageControlsId ? document.getElementById(cfg.pageControlsId) : null;
		var pageNumbersEl = cfg.pageNumbersId ? document.getElementById(cfg.pageNumbersId) : null;
		var prevBtn = cfg.prevId ? document.getElementById(cfg.prevId) : null;
		var nextBtn = cfg.nextId ? document.getElementById(cfg.nextId) : null;
		var itemLabel = cfg.itemLabel || 'item';

		var rows = Array.prototype.slice.call(table.querySelectorAll(cfg.rowSelector || 'tbody tr.cred-data-row'));
		var currentPage = 1;

		if (perPageSelect) {
			var perPageWrap = perPageSelect.closest('.cred-per-page');
			if (perPageWrap && rows.length <= 5) {
				perPageWrap.style.display = 'none';
			}
		}

		function getPerPage() {
			var v = perPageSelect ? parseInt(perPageSelect.value, 10) : 10;
			return isNaN(v) || v < 1 ? 10 : v;
		}

		function getFilteredRows() {
			var q = (searchInput && searchInput.value ? searchInput.value : '').trim().toLowerCase();
			if (!q) return rows;
			return rows.filter(function (tr) {
				var hay = (tr.getAttribute('data-search') || tr.textContent || '').toLowerCase();
				return hay.indexOf(q) !== -1;
			});
		}

		function buildPageList(totalPages, current) {
			if (totalPages <= 7) {
				var list = [];
				for (var i = 1; i <= totalPages; i++) list.push(i);
				return list;
			}
			var pages = [1];
			if (current > 3) pages.push('...');
			var start = Math.max(2, current - 1);
			var end = Math.min(totalPages - 1, current + 1);
			for (var p = start; p <= end; p++) pages.push(p);
			if (current < totalPages - 2) pages.push('...');
			pages.push(totalPages);
			return pages;
		}

		function renderTable() {
			var perPage = getPerPage();
			var filtered = getFilteredRows();
			var total = filtered.length;
			var totalPages = Math.max(1, Math.ceil(total / perPage));
			if (currentPage > totalPages) currentPage = totalPages;
			if (currentPage < 1) currentPage = 1;

			var startIdx = (currentPage - 1) * perPage;
			var endIdx = startIdx + perPage;

			rows.forEach(function (tr) {
				tr.style.display = 'none';
			});
			filtered.slice(startIdx, endIdx).forEach(function (tr, idx) {
				tr.style.display = '';
				var numCell = tr.querySelector('.cred-row-num');
				if (numCell) numCell.textContent = String(startIdx + idx + 1);
			});

			if (emptyRow) emptyRow.style.display = total === 0 ? '' : 'none';
			if (paginationEl) paginationEl.style.display = total === 0 ? 'none' : 'flex';
			if (pageInfoEl) {
				var from = total === 0 ? 0 : startIdx + 1;
				var to = Math.min(endIdx, total);
				pageInfoEl.textContent = 'Menampilkan ' + from + '\u2013' + to + ' dari ' + total + ' ' + itemLabel + ' (Hal. ' + currentPage + '/' + totalPages + ')';
			}
			if (pageControlsEl) pageControlsEl.style.display = totalPages <= 1 ? 'none' : 'flex';
			if (prevBtn) prevBtn.disabled = currentPage <= 1;
			if (nextBtn) nextBtn.disabled = currentPage >= totalPages;

			if (pageNumbersEl) {
				pageNumbersEl.innerHTML = '';
				buildPageList(totalPages, currentPage).forEach(function (item) {
					if (item === '...') {
						var span = document.createElement('span');
						span.className = 'muted-text';
						span.style.padding = '0 4px';
						span.textContent = '...';
						pageNumbersEl.appendChild(span);
						return;
					}
					var btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'btn-secondary cred-page-btn' + (item === currentPage ? ' is-active' : '');
					btn.textContent = String(item);
					btn.addEventListener('click', function () {
						currentPage = item;
						renderTable();
					});
					pageNumbersEl.appendChild(btn);
				});
			}
		}

		if (searchInput) {
			searchInput.addEventListener('input', function () {
				currentPage = 1;
				renderTable();
			});
		}
		if (perPageSelect) {
			perPageSelect.addEventListener('change', function () {
				currentPage = 1;
				renderTable();
			});
		}
		if (prevBtn) {
			prevBtn.addEventListener('click', function () {
				if (currentPage > 1) {
					currentPage--;
					renderTable();
				}
			});
		}
		if (nextBtn) {
			nextBtn.addEventListener('click', function () {
				var totalPages = Math.max(1, Math.ceil(getFilteredRows().length / getPerPage()));
				if (currentPage < totalPages) {
					currentPage++;
					renderTable();
				}
			});
		}

		renderTable();
	};

	window.ukmiFormatLocalTimes = function () {
		try {
			if (typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
				var localFmt = new Intl.DateTimeFormat('id-ID', {
					day: '2-digit',
					month: 'short',
					year: 'numeric',
					hour: '2-digit',
					minute: '2-digit',
					timeZoneName: 'short'
				});
				document.querySelectorAll('time.ukmi-local-time[datetime]').forEach(function (tEl) {
					var raw = tEl.getAttribute('datetime') || '';
					if (!raw || raw === '-') return;
					var d = new Date(raw);
					if (isNaN(d.getTime())) return;
					if (!tEl.title) tEl.title = raw;
					tEl.textContent = localFmt.format(d);
				});
			}
		} catch (_) {}
	};

	document.addEventListener('DOMContentLoaded', function () {
		window.ukmiFormatLocalTimes();

		function syncTopbarMarquee() {
			document.querySelectorAll('.admin-topbar-brand-title, .admin-user-badge').forEach(function (el) {
				var inner = el.querySelector('.admin-topbar-marquee-inner');
				if (!inner) {
					inner = document.createElement('span');
					inner.className = 'admin-topbar-marquee-inner';
					inner.textContent = el.textContent;
					el.textContent = '';
					el.appendChild(inner);
				}
				el.classList.remove('is-marquee');
				var cs = window.getComputedStyle(el);
				var padX = (parseFloat(cs.paddingLeft) || 0) + (parseFloat(cs.paddingRight) || 0);
				var contentWidth = Math.max(0, el.clientWidth - padX);
				var overflow = inner.scrollWidth - contentWidth;
				if (overflow > 2) {
					el.style.setProperty('--marquee-shift', '-' + Math.ceil(overflow + 8) + 'px');
					el.style.setProperty('--marquee-dur', Math.max(4, Math.min(12, Math.round(overflow / 18) + 4)) + 's');
					el.classList.add('is-marquee');
				}
			});
		}
		syncTopbarMarquee();
		window.addEventListener('resize', syncTopbarMarquee, { passive: true });
		window.addEventListener('orientationchange', syncTopbarMarquee);

		function getFormSnapshot(form) {
			var parts = [];
			var els = form.querySelectorAll('input, textarea, select');
			for (var i = 0; i < els.length; i++) {
				var el = els[i];
				if (el.disabled) continue;
				var type = (el.type || '').toLowerCase();
				if (type === 'submit' || type === 'button' || type === 'reset') continue;
				if (el.name === 'csrf_token') continue;
				if (type === 'file') {
					parts.push((el.name || '') + '=file:' + (el.files ? el.files.length : 0));
					continue;
				}
				if (type === 'checkbox' || type === 'radio') {
					parts.push((el.name || '') + '=' + (el.checked ? '1' : '0') + ':' + el.value);
				} else {
					parts.push((el.name || '') + '=' + el.value);
				}
			}
			return parts.join('\u0001');
		}

		window.ukmiInitDirtyForms = function () {
			var forms = document.querySelectorAll('.admin-feature-block form[method="post"], .cred-modal form[method="post"]');
			forms.forEach(function (form) {
				if (form.id === 'admin_high_access_form' || form.__ukmiDirtyBound) return;
				var hasEditable = form.querySelector('input:not([type="hidden"]):not([type="submit"]):not([type="button"]), textarea, select');
				if (!hasEditable) return;

				var saveBtns = Array.prototype.slice.call(
					form.querySelectorAll('button[type="submit"], button:not([type])')
				).filter(function (btn) {
					if (btn.classList.contains('btn-danger') || btn.classList.contains('btn-danger-outline')) return false;
					if (btn.name === 'registration_reset' || btn.name === 'seo_ai_analyze_slug') return false;
					return true;
				});
				if (!saveBtns.length) return;
				form.__ukmiDirtyBound = true;

			var cancelBtn = null;
			if (!form.closest('.cred-modal')) {
				cancelBtn = document.createElement('button');
				cancelBtn.type = 'button';
				cancelBtn.className = 'btn-secondary ukmi-cancel-dirty-btn';
				cancelBtn.textContent = 'Batal';
				cancelBtn.hidden = true;
				saveBtns[0].parentNode.insertBefore(cancelBtn, saveBtns[0]);
				cancelBtn.addEventListener('click', function () {
					form.reset();
					syncSaveButtons();
					if (getFormSnapshot(form) !== initialSnap) {
						window.location.reload();
					}
				});
			}

			var initialSnap = getFormSnapshot(form);
			function syncSaveButtons() {
				var dirty = getFormSnapshot(form) !== initialSnap;
				saveBtns.forEach(function (btn) {
					btn.hidden = !dirty;
				});
				if (cancelBtn) {
					cancelBtn.hidden = !dirty;
				}
			}

			form.__ukmiResetDirty = function () {
				initialSnap = getFormSnapshot(form);
				syncSaveButtons();
			};

			form.addEventListener('input', syncSaveButtons);
			form.addEventListener('change', syncSaveButtons);
			if ('MutationObserver' in window) {
				var mo = new MutationObserver(syncSaveButtons);
				mo.observe(form, { childList: true, subtree: true });
			}
			syncSaveButtons();
		});
		};
		window.ukmiInitDirtyForms();
	});
	</script>
	<?php require __DIR__ . '/components/soft-save.php'; ?>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
