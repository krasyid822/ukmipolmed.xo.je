<?php
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/security_helper.php';

ukmi_session_start();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
	$accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
	$xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
	if (str_contains($accept, 'application/json') || $xrw === 'xmlhttprequest') {
		http_response_code(405);
		header('Content-Type: application/json; charset=UTF-8');
		echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
		exit;
	}
	header('Location: /admin', true, 302);
	exit;
}

if (!ukmi_csrf_valid()) {
	ukmi_respond_error(403, false, [
		'headline' => 'Token CSRF Tidak Valid',
		'message' => 'Permintaan keluar tidak valid atau sesi telah kedaluwarsa (403)',
		'subdesc' => 'Muat ulang halaman lalu coba tekan tombol Keluar kembali.',
	]);
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
	$params = session_get_cookie_params();
	@setcookie(session_name(), '', [
		'expires'  => time() - 42000,
		'path'     => $params['path'] ?? '/',
		'domain'   => $params['domain'] ?? '',
		'secure'   => (bool) ($params['secure'] ?? false),
		'httponly' => (bool) ($params['httponly'] ?? true),
		'samesite' => $params['samesite'] ?? 'Lax',
	]);
}

if (session_status() === PHP_SESSION_ACTIVE) {
	@session_destroy();
}

$rawRedirect = (string) ($_POST['redirect'] ?? $_GET['redirect'] ?? '');
$rawRedirect = trim($rawRedirect);
$redirect = '/login';
if (
	$rawRedirect !== ''
	&& str_starts_with($rawRedirect, '/')
	&& !str_starts_with($rawRedirect, '//')
	&& !preg_match('/[\r\n]/', $rawRedirect)
) {
	$redirect = $rawRedirect;
}

$accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
$xrw = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
$wantsJson = str_contains($accept, 'application/json') || $xrw === 'xmlhttprequest';

if ($wantsJson) {
	http_response_code(200);
	header('Content-Type: application/json; charset=UTF-8');
	header('X-Content-Type-Options: nosniff');
	echo json_encode([
		'ok'       => true,
		'redirect' => $redirect,
	], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	exit;
}

header('Location: ' . $redirect, true, 302);
exit;
