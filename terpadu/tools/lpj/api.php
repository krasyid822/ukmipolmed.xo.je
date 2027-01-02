<?php
/**
 * api.php — Endpoint JSON Tool Penyusunan LPJ.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = lpj_require_auth(true);
$scope = $user['scope'];
$docKey = lpj_document_key($scope);
$action = trim((string) ($_GET['action'] ?? $_POST['action'] ?? ''));

$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
if ($isPost) {
    if (!ukmi_csrf_valid()) {
        lpj_json_response(['ok' => false, 'error' => 'Token CSRF tidak valid. Muat ulang halaman.'], 403);
    }
}

if ($action === 'get_draft') {
    $draft = LpjDraftStore::loadDraft($scope);
    lpj_json_response([
        'ok' => true,
        'doc_key' => $docKey,
        'scope_label' => lpj_scope_label($scope),
        'draft' => $draft,
        'revisions' => LpjDraftStore::listRevisions($scope),
    ]);
}

if ($action === 'patch_field' && $isPost) {
    $raw = (string) file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!is_array($body) || !isset($body['path'])) {
        lpj_json_response(['ok' => false, 'error' => 'Payload patch tidak valid.'], 400);
    }
    $res = LpjDraftStore::patchField($scope, (string) $body['path'], $body['value'] ?? '', (string) $user['username']);
    lpj_json_response($res, $res['ok'] ? 200 : 403);
}

if ($action === 'heartbeat' && $isPost) {
    $raw = (string) file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        lpj_json_response(['ok' => false, 'error' => 'Payload heartbeat tidak valid.'], 400);
    }
    $clientId = (string) ($body['client_id'] ?? '');
    $peers = LpjPresenceStore::heartbeat($docKey, $clientId, [
        'username' => (string) ($user['username'] ?? ''),
        'display_name' => (string) ($user['display_name'] ?? $user['username'] ?? 'User'),
        'gender' => (string) ($scope['gender'] ?? 'semua'),
        'tab' => (string) ($body['tab'] ?? 'kop'),
        'active_field' => (string) ($body['active_field'] ?? ''),
        'cursor_x' => $body['cursor_x'] ?? null,
        'cursor_y' => $body['cursor_y'] ?? null,
    ]);
    $knownRev = (int) ($body['known_revision'] ?? -1);
    $draft = LpjDraftStore::loadDraft($scope);
    $serverRev = (int) ($draft['meta']['revision'] ?? 0);
    $resp = [
        'ok' => true,
        'revision' => $serverRev,
        'peers' => $peers,
    ];
    if ($serverRev > $knownRev) {
        $resp['draft'] = $draft;
    }
    lpj_json_response($resp);
}

if ($action === 'save_draft' && $isPost) {
    $raw = (string) file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        lpj_json_response(['ok' => false, 'error' => 'Payload JSON tidak valid.'], 400);
    }
    $draftPayload = is_array($body['draft'] ?? null) ? $body['draft'] : $body;
    $note = trim((string) ($body['note'] ?? ''));
    $res = LpjDraftStore::saveDraft($scope, $draftPayload, (string) $user['username'], $note);
    if (!$res['ok']) {
        lpj_json_response($res, 500);
    }
    $res['revisions'] = LpjDraftStore::listRevisions($scope);
    lpj_json_response($res);
}

if ($action === 'sync_telegram' && $isPost) {
    $res = LpjDraftStore::syncToTelegram($scope);
    lpj_json_response($res, $res['ok'] ? 200 : 500);
}

if ($action === 'revisions') {
    lpj_json_response([
        'ok' => true,
        'revisions' => LpjDraftStore::listRevisions($scope),
    ]);
}

if ($action === 'diff') {
    $from = trim((string) ($_GET['from'] ?? ''));
    $to = trim((string) ($_GET['to'] ?? ''));
    $after = $to !== '' ? LpjDraftStore::loadRevision($scope, $to) : LpjDraftStore::loadDraft($scope);
    if (!is_array($after)) {
        lpj_json_response(['ok' => false, 'error' => 'Revisi tujuan tidak ditemukan.'], 404);
    }
    $before = $from !== ''
        ? LpjDraftStore::loadRevision($scope, $from)
        : LpjSchema::defaultDraft($scope);
    if (!is_array($before)) {
        lpj_json_response(['ok' => false, 'error' => 'Revisi pembanding tidak ditemukan.'], 404);
    }
    $diff = LpjDiffExporter::diff($before, $after);
    lpj_json_response(['ok' => true, 'diff' => $diff, 'markdown' => LpjDiffExporter::toMarkdown($diff)]);
}

if ($action === 'upload_media' && $isPost) {
    if (!isset($_FILES['file']) || !is_array($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        lpj_json_response(['ok' => false, 'error' => 'Berkas tidak ditemukan atau gagal diunggah.'], 400);
    }
    $file = $_FILES['file'];
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 15 * 1024 * 1024) {
        lpj_json_response(['ok' => false, 'error' => 'Ukuran berkas maksimal 15 MB.'], 400);
    }
    $origName = basename((string) ($file['name'] ?? 'lampiran'));
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName) ?: 'lampiran';
    $mime = function_exists('mime_content_type') ? (string) @mime_content_type($file['tmp_name']) : (string) ($file['type'] ?? 'application/octet-stream');
    $bin = (string) @file_get_contents($file['tmp_name']);
    $key = 'lpj/media/' . $docKey . '/' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '_' . $safeName;

    if (storage_driver_mode() === 'none') {
        lpj_json_response(['ok' => false, 'error' => 'Telegram Storage belum aktif di server ini.'], 503);
    }
    $put = storage_put($key, $bin, $mime ?: 'application/octet-stream');
    if ($put === false || (is_array($put) && empty($put['ok']))) {
        lpj_json_response(['ok' => false, 'error' => 'Gagal mengunggah media ke Telegram Storage.'], 500);
    }

    lpj_json_response([
        'ok' => true,
        'item' => [
            'progja' => trim((string) ($_POST['progja'] ?? 'Umum')),
            'judul' => trim((string) ($_POST['judul'] ?? $origName)),
            'filename' => $origName,
            'mime' => $mime,
            'size' => $size,
            'media_key' => $key,
            'uploaded_at' => gmdate('c'),
        ],
    ]);
}

lpj_json_response(['ok' => false, 'error' => 'Aksi API tidak dikenali.'], 400);
