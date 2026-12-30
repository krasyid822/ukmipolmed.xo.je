<?php
// security_helper.php — utilitas sesi, CSRF, rate limit, dan verifikasi key admin.

if (!function_exists('ukmi_is_https')) {
	function ukmi_is_https(): bool
	{
		if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
			return true;
		}
		if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
			return true;
		}
		return false;
	}
}

if (!function_exists('ukmi_session_start')) {
	function ukmi_session_start(): void
	{
		if (session_status() === PHP_SESSION_ACTIVE) {
			return;
		}
		if (headers_sent()) {
			return;
		}
		@session_set_cookie_params([
			'lifetime' => 0,
			'path' => '/',
			'secure' => ukmi_is_https(),
			'httponly' => true,
			'samesite' => 'Lax',
		]);
		@session_start();
	}
}

if (!function_exists('ukmi_csrf_token')) {
	function ukmi_csrf_token(): string
	{
		ukmi_session_start();
		if (session_status() !== PHP_SESSION_ACTIVE) {
			return '';
		}
		if (empty($_SESSION['ukmi_csrf_token']) || !is_string($_SESSION['ukmi_csrf_token'])) {
			try {
				$_SESSION['ukmi_csrf_token'] = bin2hex(random_bytes(32));
			} catch (Throwable $e) {
				$_SESSION['ukmi_csrf_token'] = hash('sha256', uniqid('', true) . (string) mt_rand());
			}
		}
		return (string) $_SESSION['ukmi_csrf_token'];
	}
}

if (!function_exists('ukmi_csrf_field')) {
	function ukmi_csrf_field(): string
	{
		$token = ukmi_csrf_token();
		return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
	}
}

if (!function_exists('ukmi_csrf_valid')) {
	function ukmi_csrf_valid(): bool
	{
		ukmi_session_start();
		if (session_status() !== PHP_SESSION_ACTIVE) {
			return false;
		}
		$known = (string) ($_SESSION['ukmi_csrf_token'] ?? '');
		if ($known === '') {
			return false;
		}
		$sent = (string) ($_POST['csrf_token'] ?? '');
		if ($sent === '' && !empty($_SERVER['HTTP_X_CSRF_TOKEN'])) {
			$sent = (string) $_SERVER['HTTP_X_CSRF_TOKEN'];
		}
		return $sent !== '' && hash_equals($known, $sent);
	}
}

if (!function_exists('ukmi_ip_in_cidr')) {
	function ukmi_ip_in_cidr(string $ip, string $cidr): bool
	{
		if (strpos($cidr, '/') === false) {
			return false;
		}
		[$subnet, $bits] = explode('/', $cidr, 2);
		$ipBin = @inet_pton($ip);
		$subnetBin = @inet_pton($subnet);
		if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
			return false;
		}
		$maxBits = strlen($ipBin) * 8;
		$bits = (int) $bits;
		if ($bits < 0 || $bits > $maxBits) {
			return false;
		}
		$fullBytes = intdiv($bits, 8);
		$remBits = $bits % 8;
		if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
			return false;
		}
		if ($remBits > 0) {
			$mask = (0xFF << (8 - $remBits)) & 0xFF;
			if ((ord($ipBin[$fullBytes]) & $mask) !== (ord($subnetBin[$fullBytes]) & $mask)) {
				return false;
			}
		}
		return true;
	}
}

if (!function_exists('ukmi_is_cloudflare_ip')) {
	function ukmi_is_cloudflare_ip(string $ip): bool
	{
		if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
			return false;
		}
		static $ranges = [
			// IPv4
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			// IPv6
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		];
		foreach ($ranges as $cidr) {
			if (ukmi_ip_in_cidr($ip, $cidr)) {
				return true;
			}
		}
		return false;
	}
}

if (!function_exists('ukmi_client_ip')) {
	function ukmi_client_ip(): string
	{
		$remoteAddr = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
		$candidates = [];
		// Hanya percayai CF-Connecting-IP jika request melewati Cloudflare (CF-Ray ada) dan REMOTE_ADDR milik Cloudflare.
		if (!empty($_SERVER['HTTP_CF_RAY']) && !empty($_SERVER['HTTP_CF_CONNECTING_IP']) && ukmi_is_cloudflare_ip($remoteAddr)) {
			$candidates[] = $_SERVER['HTTP_CF_CONNECTING_IP'];
		}
		$candidates[] = $remoteAddr;
		foreach ($candidates as $candidate) {
			$ip = trim((string) $candidate);
			if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP)) {
				return $ip;
			}
		}
		return 'unknown';
	}
}

if (!function_exists('ukmi_rate_limit')) {
	function ukmi_rate_limit(string $bucket, int $maxAttempts, int $windowSeconds): bool
	{
		if (PHP_SAPI === 'cli') {
			return false;
		}
		if (!function_exists('seo_cache_path')) {
			return false;
		}
		$cleanBucket = preg_replace('/[^a-zA-Z0-9_-]/', '', $bucket);
		if ($cleanBucket === '') {
			$cleanBucket = 'default';
		}
		$ip = ukmi_client_ip();
		$file = seo_cache_path('rate-' . $cleanBucket . '-' . sha1($ip) . '.json');
		$now = time();
		if (!is_file($file)) {
			$cacheDir = dirname($file);
			$rateFiles = glob($cacheDir . '/rate-*.json') ?: [];
			$maxFiles = 300;
			if (count($rateFiles) >= $maxFiles) {
				$expireBefore = $now - max($windowSeconds, 900);
				$remaining = [];
				foreach ($rateFiles as $rf) {
					$mt = (int) @filemtime($rf);
					if ($mt > 0 && $mt < $expireBefore) {
						@unlink($rf);
					} else {
						$remaining[$rf] = $mt;
					}
				}
				if (count($remaining) >= $maxFiles) {
					asort($remaining);
					$toDelete = count($remaining) - ($maxFiles - 1);
					foreach (array_slice(array_keys($remaining), 0, $toDelete) as $oldRf) {
						@unlink($oldRf);
					}
				}
			}
		}
		$fh = @fopen($file, 'c+');
		if (!$fh) {
			return false;
		}
		if (!@flock($fh, LOCK_EX)) {
			@fclose($fh);
			return false;
		}
		$raw = (string) @stream_get_contents($fh);
		$stamps = json_decode($raw, true);
		if (!is_array($stamps)) {
			$stamps = [];
		}
		$stamps = array_values(array_filter($stamps, function ($t) use ($now, $windowSeconds) {
			return is_int($t) && $t > ($now - $windowSeconds);
		}));
		if (count($stamps) >= $maxAttempts) {
			@flock($fh, LOCK_UN);
			@fclose($fh);
			return true;
		}
		$stamps[] = $now;
		@ftruncate($fh, 0);
		@rewind($fh);
		@fwrite($fh, json_encode($stamps, JSON_UNESCAPED_SLASHES));
		@fflush($fh);
		@flock($fh, LOCK_UN);
		@fclose($fh);
		if (function_exists('seo_cache_gc')) {
			seo_cache_gc(basename($file));
		}
		return false;
	}
}

if (!function_exists('ukmi_is_password_hashed')) {
	function ukmi_is_password_hashed(string $stored): bool
	{
		$info = password_get_info($stored);
		return isset($info['algo']) && $info['algo'] !== null && $info['algo'] !== 0;
	}
}

if (!function_exists('ukmi_verify_admin_key')) {
	function ukmi_verify_admin_key(string $stored, string $provided): bool
	{
		if ($stored === '' || $provided === '') {
			return false;
		}
		if (ukmi_is_password_hashed($stored)) {
			return password_verify($provided, $stored);
		}
		return hash_equals($stored, $provided);
	}
}

if (!function_exists('ukmi_is_browser_document_request')) {
	function ukmi_is_browser_document_request(): bool
	{
		$secFetchDest = strtolower((string) ($_SERVER['HTTP_SEC_FETCH_DEST'] ?? ''));
		$accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
		return $secFetchDest === 'document'
			|| ($secFetchDest === '' && str_contains($accept, 'text/html'));
	}
}

if (!function_exists('ukmi_respond_error')) {
	function ukmi_respond_error(int $status, bool $documentOnly = true, string|array $options = ''): never
	{
		$isDoc = !$documentOnly || ukmi_is_browser_document_request();
		$hasErrorPage = is_file(__DIR__ . '/error.php');
		// Untuk error 5xx pada dokumen HTML, kirim HTTP 200 di wire agar Cloudflare,
		// InfinityFree (OpenResty), dan browser tidak menimpa halaman error.php kustom.
		// Error 4xx tetap mempertahankan status asli demi SEO (404/403/410).
		$isServerDoc = $isDoc && $hasErrorPage && $status >= 500 && $status <= 599;
		$wireStatus = $isServerDoc ? 200 : $status;
		if (!headers_sent()) {
			http_response_code($wireStatus);
			if ($isServerDoc) {
				header('X-UKMI-Error-Status: ' . $status);
				header('X-Robots-Tag: noindex, nofollow');
				header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
			}
		}
		if ($isDoc && $hasErrorPage) {
			$opts = is_array($options) ? $options : ($options !== '' ? ['message' => $options] : []);
			$opts['status'] = $status;
			$opts['wire_status'] = $wireStatus;
			$GLOBALS['UKMI_ERROR_OPTIONS'] = $opts;
			require __DIR__ . '/error.php';
		}
		exit;
	}
}

if (!function_exists('ukmi_audit_notify')) {
	function ukmi_audit_notify(string $event, array $meta = [], int $cooldownSec = 0): void
	{
		if (PHP_SAPI === 'cli' || !function_exists('curl_init')) {
			return;
		}
		$ip = ukmi_client_ip();
		$host = (string) ($_SERVER['HTTP_HOST'] ?? '-');
		$lines = [
			'[UKMI AUDIT] ' . $event,
			'Waktu: ' . date('Y-m-d H:i:s T'),
			'IP: ' . $ip,
			'Host: ' . $host,
		];
		foreach ($meta as $k => $v) {
			$val = trim(str_replace(["\r", "\n"], ' ', (string) $v));
			if ($val !== '') {
				$lines[] = (string) $k . ': ' . $val;
			}
		}
		// Fallback log lokal append-only agar event audit tetap tercatat jika Telegram gagal/tidak dikonfigurasi.
		$logDir = __DIR__ . '/seo-cache';
		if (!is_dir($logDir)) {
			@mkdir($logDir, 0750, true);
		}
		$logMeta = [];
		foreach ($meta as $k => $v) {
			$val = trim(str_replace(["\r", "\n"], ' ', (string) $v));
			if ($val !== '') {
				$logMeta[] = (string) $k . '=' . $val;
			}
		}
		$logLine = sprintf(
			"[%s] event=%s ip=%s host=%s%s\n",
			date('c'),
			$event,
			$ip,
			$host,
			$logMeta !== [] ? (' ' . implode(' ', $logMeta)) : ''
		);
		$auditLogFile = $logDir . '/security-audit.log';
		if (is_file($auditLogFile) && (int) @filesize($auditLogFile) > 524288) {
			$existingLines = @file($auditLogFile, FILE_IGNORE_NEW_LINES);
			if (is_array($existingLines)) {
				$kept = array_slice($existingLines, -200);
				@file_put_contents($auditLogFile, implode("\n", $kept) . "\n", LOCK_EX);
			}
		}
		@file_put_contents($auditLogFile, $logLine, FILE_APPEND | LOCK_EX);

		$cfg = null;
		if (function_exists('storage_config')) {
			$loaded = storage_config();
			$cfg = is_array($loaded) ? $loaded : null;
		} else {
			$cfgPath = __DIR__ . '/storage_config.php';
			if (is_readable($cfgPath)) {
				$loaded = @include $cfgPath;
				$cfg = is_array($loaded) ? $loaded : null;
			}
		}
		if (!is_array($cfg)) {
			return;
		}
		$tg = is_array($cfg['telegram'] ?? null) ? $cfg['telegram'] : [];
		$token = trim((string) ($tg['bot_token'] ?? ''));
		$chatId = trim((string) ($tg['audit_chat_id'] ?? ''));
		$apiBase = rtrim(trim((string) ($tg['api_base'] ?? 'https://api.telegram.org')), '/');
		if ($token === '' || $chatId === '' || $apiBase === '') {
			return;
		}
		if ($cooldownSec > 0) {
			$cdFile = rtrim(sys_get_temp_dir(), '/\\') . '/ukmi_audit_cd_' . sha1($event . '|' . $ip) . '.ts';
			$now = time();
			$last = is_file($cdFile) ? (int) @file_get_contents($cdFile) : 0;
			if ($last > 0 && ($now - $last) < $cooldownSec) {
				return;
			}
			@file_put_contents($cdFile, (string) $now, LOCK_EX);
		}
		$text = implode("\n", $lines);
		$ch = @curl_init($apiBase . '/bot' . $token . '/sendMessage');
		if (!$ch) {
			return;
		}
		@curl_setopt_array($ch, [
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => [
				'chat_id' => $chatId,
				'text' => $text,
				'disable_web_page_preview' => 'true',
			],
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 2,
			CURLOPT_TIMEOUT => 3,
		]);
		@curl_exec($ch);
		if (PHP_VERSION_ID < 80000) { curl_close($ch); }
	}
}

if (!function_exists('ukmi_register_error_handlers')) {
	function ukmi_register_error_handlers(): void
	{
		static $registered = false;
		if ($registered || PHP_SAPI === 'cli') {
			return;
		}
		$registered = true;

		set_exception_handler(static function (\Throwable $e): void {
			$reqUri = htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? '-'), ENT_QUOTES, 'UTF-8');
			$excClass = htmlspecialchars(get_class($e), ENT_QUOTES, 'UTF-8');
			$excMsg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			$excLoc = htmlspecialchars(basename($e->getFile()) . ':' . $e->getLine(), ENT_QUOTES, 'UTF-8');
			$timeStr = htmlspecialchars(date('Y-m-d H:i:s T'), ENT_QUOTES, 'UTF-8');
			$extraHtml = '<div style="text-align:left;margin:12px auto 0;max-width:600px;padding:12px 14px;border-radius:10px;background:rgba(15,23,42,0.75);border:1px solid rgba(148,163,184,0.28);font-family:monospace;font-size:0.82rem;line-height:1.55;word-break:break-word;">'
				. '<div><strong>Tipe:</strong> ' . $excClass . '</div>'
				. '<div><strong>Pesan:</strong> ' . ($excMsg !== '' ? $excMsg : '-') . '</div>'
				. '<div><strong>Lokasi:</strong> ' . $excLoc . '</div>'
				. '<div><strong>URL:</strong> ' . $reqUri . '</div>'
				. '<div><strong>Waktu:</strong> ' . $timeStr . '</div>'
				. '</div>';

			while (ob_get_level() > 0) {
				@ob_end_clean();
			}
			ukmi_respond_error(500, true, [
				'headline' => 'Kesalahan Aplikasi (Uncaught Exception)',
				'message' => 'Terjadi exception yang tidak tertangani (500)',
				'subdesc' => 'Detail diagnostik ditampilkan di bawah agar penyebab error dapat segera dilacak.',
				'extra_html' => $extraHtml,
			]);
		});

		register_shutdown_function(static function (): void {
			$err = error_get_last();
			if (!$err || !in_array((int) ($err['type'] ?? 0), [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
				return;
			}
			$reqUri = htmlspecialchars((string) ($_SERVER['REQUEST_URI'] ?? '-'), ENT_QUOTES, 'UTF-8');
			$errType = (int) ($err['type'] ?? 0);
			$errMsg = htmlspecialchars((string) ($err['message'] ?? '-'), ENT_QUOTES, 'UTF-8');
			$errLoc = htmlspecialchars(basename((string) ($err['file'] ?? '-')) . ':' . (int) ($err['line'] ?? 0), ENT_QUOTES, 'UTF-8');
			$timeStr = htmlspecialchars(date('Y-m-d H:i:s T'), ENT_QUOTES, 'UTF-8');
			$extraHtml = '<div style="text-align:left;margin:12px auto 0;max-width:600px;padding:12px 14px;border-radius:10px;background:rgba(15,23,42,0.75);border:1px solid rgba(148,163,184,0.28);font-family:monospace;font-size:0.82rem;line-height:1.55;word-break:break-word;">'
				. '<div><strong>Tipe:</strong> Fatal PHP Error (' . $errType . ')</div>'
				. '<div><strong>Pesan:</strong> ' . ($errMsg !== '' ? $errMsg : '-') . '</div>'
				. '<div><strong>Lokasi:</strong> ' . $errLoc . '</div>'
				. '<div><strong>URL:</strong> ' . $reqUri . '</div>'
				. '<div><strong>Waktu:</strong> ' . $timeStr . '</div>'
				. '</div>';

			while (ob_get_level() > 0) {
				@ob_end_clean();
			}
			ukmi_respond_error(500, true, [
				'headline' => 'Kesalahan Fatal PHP',
				'message' => 'Eksekusi skrip berhenti karena error fatal (500)',
				'subdesc' => 'Detail diagnostik ditampilkan di bawah agar penyebab error dapat segera dilacak.',
				'extra_html' => $extraHtml,
			]);
		});
	}
}

ukmi_register_error_handlers();
