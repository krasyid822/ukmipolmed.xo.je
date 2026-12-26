<?php
/**
 * edit-laporan.php — Dialihkan ke halaman input laporan mode edit (?edit=<id>).
 */

declare(strict_types=1);

$id = trim((string)($_GET['id'] ?? ''));
if ($id !== '') {
    header('Location: ./?edit=' . rawurlencode($id), true, 302);
    exit;
}

header('Location: ./kalender', true, 302);
exit;
