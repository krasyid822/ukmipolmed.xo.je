<?php
/**
 * logout.php — Keluar dari sesi Tool LPJ.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

unset($_SESSION['lpj_user']);
header('Location: /logout', true, 302);
exit;
