<?php
// zend.php — phpinfo() hanya untuk admin yang sudah login.
// Sesi diperiksa sama seperti admin.php (components/bootstrap.php):
// harus `admin_logged_in`, `session_version` cocok, dan role `admin`.

declare(strict_types=1);

header('X-Robots-Tag: noindex, nofollow, noarchive');

require_once __DIR__ . '/security_helper.php';
ukmi_session_start();

require_once __DIR__ . '/store.php';

$config = store_read_json(__DIR__ . '/data.json');
$sessionVersion = isset($config['session_version']) ? max(1, (int) $config['session_version']) : 1;
$loggedIn = !empty($_SESSION['admin_logged_in'])
	&& (($_SESSION['session_version'] ?? 0) === $sessionVersion)
	&& (($_SESSION['role'] ?? '') === 'admin');

if (!$loggedIn) {
	http_response_code(403);
	$_GET['code'] = 'Halaman ini hanya untuk admin yang sudah login (403)';
	require __DIR__ . '/error.php';
	exit;
}

phpinfo();
