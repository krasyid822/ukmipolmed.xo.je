<?php
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/security_helper.php';

const KS_STORE_SHARD = 'kotak_saran.json';
const KS_VOTER_COOKIE = 'ukmi_ks_voter';
const KS_VOTER_TTL = 365 * 24 * 60 * 60;

function ks_session_start(): void
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        @session_start();
    }
}

function ks_csrf_token(): string
{
    ks_session_start();
    if (empty($_SESSION['ks_csrf']) || !is_string($_SESSION['ks_csrf'])) {
        $_SESSION['ks_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['ks_csrf'];
}

function ks_csrf_valid(): bool
{
    ks_session_start();
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    $sent = (string) ($_POST['ks_csrf'] ?? '');
    $known = (string) ($_SESSION['ks_csrf'] ?? '');
    return $sent !== '' && $known !== '' && hash_equals($known, $sent);
}

function ks_read_store(): array
{
    $data = data_store_shard_read(KS_STORE_SHARD, ['posts' => []]);
    if (!is_array($data)) {
        return ['posts' => []];
    }
    $posts = isset($data['posts']) && is_array($data['posts']) ? array_values(array_filter($data['posts'], 'is_array')) : [];
    return ['posts' => $posts];
}

function ks_write_store(array $data): bool
{
    $normalized = [
        'posts' => isset($data['posts']) && is_array($data['posts']) ? array_values($data['posts']) : [],
        'updated_at' => date('c'),
    ];
    return data_store_shard_write(KS_STORE_SHARD, $normalized, true);
}

function ks_load_regulation_docs(): array
{
    $raw = [];
    if (function_exists('data_store_is_sharded') && data_store_is_sharded()) {
        $extra = data_store_extra_read();
        if (is_array($extra) && isset($extra['regulation_docs']) && is_array($extra['regulation_docs'])) {
            $raw = $extra['regulation_docs'];
        }
    } else {
        $config = store_read_json(__DIR__ . '/data.json', []);
        if (is_array($config) && isset($config['regulation_docs']) && is_array($config['regulation_docs'])) {
            $raw = $config['regulation_docs'];
        }
    }

    $docs = [];
    foreach ($raw as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = trim((string) ($item['id'] ?? ''));
        $title = trim((string) ($item['title'] ?? ''));
        $fileKey = trim((string) ($item['file_key'] ?? ''));
        if ($id === '' || $title === '' || $fileKey === '') {
            continue;
        }
        $docs[] = [
            'id' => $id,
            'title' => $title,
            'period' => trim((string) ($item['period'] ?? '')),
            'description' => trim((string) ($item['description'] ?? '')),
            'file_name' => trim((string) ($item['file_name'] ?? ($id . '.pdf'))),
        ];
    }
    return $docs;
}

function ks_get_post_doc_refs(array $post): array
{
    if (!empty($post['doc_refs']) && is_array($post['doc_refs'])) {
        return array_values(array_filter($post['doc_refs'], 'is_array'));
    }
    if (!empty($post['doc_ref']) && is_array($post['doc_ref'])) {
        return [$post['doc_ref']];
    }
    return [];
}

function ks_valid_voter_token(?string $token): bool
{
    return is_string($token) && preg_match('/^[a-f0-9]{32,64}$/i', $token) === 1;
}

function ks_get_or_create_voter_token(?string $clientToken = null): string
{
    $cookieToken = isset($_COOKIE[KS_VOTER_COOKIE]) ? trim((string) $_COOKIE[KS_VOTER_COOKIE]) : '';
    if (ks_valid_voter_token($cookieToken)) {
        return strtolower($cookieToken);
    }
    if (ks_valid_voter_token($clientToken)) {
        $token = strtolower((string) $clientToken);
    } else {
        $token = bin2hex(random_bytes(16));
    }

    if (!headers_sent()) {
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        setcookie(KS_VOTER_COOKIE, $token, [
            'expires' => time() + KS_VOTER_TTL,
            'path' => '/',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }
    $_COOKIE[KS_VOTER_COOKIE] = $token;
    return $token;
}

function ks_voter_hash(string $token): string
{
    return hash('sha256', strtolower(trim($token)));
}

function ks_str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen($s);
}

function ks_clamp_unit($val): float
{
    $f = (float) $val;
    if (!is_finite($f)) {
        return 0.0;
    }
    return max(0.0, min(1.0, $f));
}

function ks_parse_doc_refs(array $input, array $regulationDocs): array
{
    $rawDocRefsJson = trim((string) ($input['doc_refs_json'] ?? ''));
    $rawDocRefs = [];
    if ($rawDocRefsJson !== '') {
        $decodedRefs = json_decode($rawDocRefsJson, true);
        if (is_array($decodedRefs)) {
            $rawDocRefs = $decodedRefs;
        }
    }

    $docId = trim((string) ($input['doc_id'] ?? ''));
    $docsById = [];
    foreach ($regulationDocs as $doc) {
        $id = (string) ($doc['id'] ?? '');
        if ($id !== '') {
            $docsById[$id] = $doc;
        }
    }

    if (empty($rawDocRefs)) {
        $legacyHighlights = [];
        $rawHighlightsJson = trim((string) ($input['highlights_json'] ?? ''));
        if ($rawHighlightsJson !== '') {
            $decodedHighlights = json_decode($rawHighlightsJson, true);
            if (is_array($decodedHighlights)) {
                $legacyHighlights = $decodedHighlights;
            }
        }
        if (empty($legacyHighlights) && isset($input['highlight_x'], $input['highlight_y'], $input['highlight_w'], $input['highlight_h'])
            && $input['highlight_w'] !== '' && $input['highlight_h'] !== ''
        ) {
            $legacyHighlights[] = [
                'page' => (int) ($input['doc_page'] ?? 1),
                'x' => $input['highlight_x'],
                'y' => $input['highlight_y'],
                'w' => $input['highlight_w'],
                'h' => $input['highlight_h'],
            ];
        }
        $rawDocRefs[] = [
            'doc_id' => $docId,
            'page' => (int) ($input['doc_page'] ?? 0),
            'section' => (string) ($input['doc_section'] ?? ''),
            'quote' => (string) ($input['doc_quote'] ?? ''),
            'highlights' => $legacyHighlights,
        ];
    }

    if (count($rawDocRefs) > 10) {
        return ['ok' => false, 'error' => 'Maksimal 10 dokumen aturan dapat dipilih dalam satu usulan.'];
    }

    $docRefs = [];
    $seenDocIds = [];
    foreach ($rawDocRefs as $item) {
        if (!is_array($item)) {
            continue;
        }
        $itemDocId = trim((string) ($item['doc_id'] ?? ''));
        if ($itemDocId === '' || !isset($docsById[$itemDocId])) {
            return ['ok' => false, 'error' => 'Dokumen aturan yang dipilih tidak ditemukan.'];
        }
        if (isset($seenDocIds[$itemDocId])) {
            continue;
        }
        $seenDocIds[$itemDocId] = true;
        $matchedDoc = $docsById[$itemDocId];

        $docPage = (int) ($item['page'] ?? 0);
        if ($docPage < 1) {
            return ['ok' => false, 'error' => 'Nomor halaman dokumen wajib diisi (minimal halaman 1).'];
        }

        $docSection = trim((string) ($item['section'] ?? ''));
        if ($docSection === '' || ks_str_len($docSection) > 160) {
            return ['ok' => false, 'error' => 'Bagian / Pasal / Ayat pada "' . $matchedDoc['title'] . '" wajib diisi (maksimal 160 karakter).'];
        }

        $docQuote = trim((string) ($item['quote'] ?? ''));
        if (ks_str_len($docQuote) > 3000) {
            return ['ok' => false, 'error' => 'Kutipan teks maksimal 3000 karakter.'];
        }

        $highlights = [];
        $rawHls = isset($item['highlights']) && is_array($item['highlights']) ? $item['highlights'] : [];
        foreach ($rawHls as $hlItem) {
            if (!is_array($hlItem)) {
                continue;
            }
            $hPage = (int) ($hlItem['page'] ?? 0);
            if ($hPage < 1) {
                continue;
            }
            $hx = ks_clamp_unit($hlItem['x'] ?? 0);
            $hy = ks_clamp_unit($hlItem['y'] ?? 0);
            $hw = ks_clamp_unit($hlItem['w'] ?? 0);
            $hh = ks_clamp_unit($hlItem['h'] ?? 0);
            $hQuote = trim((string) ($hlItem['quote'] ?? ''));
            if (ks_str_len($hQuote) > 3000) {
                return ['ok' => false, 'error' => 'Kutipan teks maksimal 3000 karakter.'];
            }
            if ($hw > 0.005 && $hh > 0.005) {
                $highlights[] = [
                    'page' => $hPage,
                    'x' => round($hx, 4),
                    'y' => round($hy, 4),
                    'w' => round(min($hw, 1.0 - $hx), 4),
                    'h' => round(min($hh, 1.0 - $hy), 4),
                    'quote' => $hQuote,
                ];
                if (count($highlights) >= 200) {
                    break;
                }
            }
        }

        if (!empty($highlights)) {
            usort($highlights, static function (array $a, array $b): int {
                return ($a['page'] ?? 0) <=> ($b['page'] ?? 0);
            });
            $docPage = (int) $highlights[0]['page'];
            $highlight = [
                'x' => $highlights[0]['x'],
                'y' => $highlights[0]['y'],
                'w' => $highlights[0]['w'],
                'h' => $highlights[0]['h'],
            ];
        } else {
            $highlight = null;
        }

        $docRefs[] = [
            'doc_id' => $matchedDoc['id'],
            'doc_title' => $matchedDoc['title'],
            'doc_period' => $matchedDoc['period'] ?? '',
            'page' => $docPage,
            'section' => $docSection,
            'quote' => $docQuote,
            'highlight' => $highlight,
            'highlights' => $highlights,
        ];
    }

    if (empty($docRefs)) {
        return ['ok' => false, 'error' => 'Pilih minimal satu dokumen aturan.'];
    }

    return ['ok' => true, 'doc_refs' => $docRefs, 'doc_ref' => $docRefs[0]];
}

function ks_create_post(array $input, array $regulationDocs, ?string $authorToken = null): array
{
    $title = trim((string) ($input['title'] ?? ''));
    $body = trim((string) ($input['body'] ?? ''));
    $author = trim((string) ($input['author'] ?? ''));
    if ($author === '') {
        $author = 'Anonim';
    }

    if (ks_str_len($title) < 3 || ks_str_len($title) > 160) {
        return ['ok' => false, 'error' => 'Judul saran harus antara 3 hingga 160 karakter.'];
    }
    if (ks_str_len($body) < 5 || ks_str_len($body) > 3000) {
        return ['ok' => false, 'error' => 'Isi saran harus antara 5 hingga 3000 karakter.'];
    }
    if (ks_str_len($author) > 60) {
        return ['ok' => false, 'error' => 'Nama pengirim maksimal 60 karakter.'];
    }

    $rawDocRefsJson = trim((string) ($input['doc_refs_json'] ?? ''));
    $docId = trim((string) ($input['doc_id'] ?? ''));
    $parentId = trim((string) ($input['parent_id'] ?? ''));
    $authorHash = ks_valid_voter_token($authorToken) ? ks_voter_hash((string) $authorToken) : '';

    $store = ks_read_store();
    $hasDocInput = ($rawDocRefsJson !== '' && $rawDocRefsJson !== '[]') || $docId !== '';
    $docRef = null;
    $docRefs = [];

    if ($parentId !== '') {
        $parentPost = null;
        foreach ($store['posts'] as $existingPost) {
            if (is_array($existingPost) && ($existingPost['id'] ?? '') === $parentId) {
                $parentPost = $existingPost;
                break;
            }
        }
        if ($parentPost === null) {
            return ['ok' => false, 'error' => 'Postingan induk tidak ditemukan.'];
        }
        if (($parentPost['category'] ?? '') !== 'aturan') {
            return ['ok' => false, 'error' => 'Sub-postingan (poin) hanya tersedia untuk usulan terkait dokumen aturan.'];
        }
        if (trim((string) ($parentPost['parent_id'] ?? '')) !== '') {
            return ['ok' => false, 'error' => 'Sub-postingan hanya dapat dibuat di dalam postingan utama (maksimal 1 tingkat).'];
        }
        if (!ks_is_post_owner($parentPost, $authorHash)) {
            return ['ok' => false, 'error' => 'Hanya pembuat postingan utama yang dapat menambahkan poin (sub-postingan) di dalamnya.'];
        }
        $category = 'aturan';
        if ($hasDocInput) {
            $parsed = ks_parse_doc_refs($input, $regulationDocs);
            if (empty($parsed['ok'])) {
                return $parsed;
            }
            $docRefs = $parsed['doc_refs'];
            $docRef = $parsed['doc_ref'];
        }
    } else {
        $category = $hasDocInput ? 'aturan' : 'umum';
        if ($category === 'aturan') {
            $parsed = ks_parse_doc_refs($input, $regulationDocs);
            if (empty($parsed['ok'])) {
                return $parsed;
            }
            $docRefs = $parsed['doc_refs'];
            $docRef = $parsed['doc_ref'];
        }
    }

    $post = [
        'id' => 'ks_' . bin2hex(random_bytes(6)),
        'parent_id' => $parentId !== '' ? $parentId : null,
        'category' => $category,
        'title' => $title,
        'body' => $body,
        'author' => $author,
        'author_hash' => $authorHash,
        'created_at' => date('c'),
        'doc_ref' => $docRef,
        'doc_refs' => $docRefs,
        'votes' => [],
        'comments' => [],
    ];

    array_unshift($store['posts'], $post);
    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan saran ke penyimpanan.'];
    }

    return ['ok' => true, 'post' => $post];
}

function ks_summarize_votes(array $post, ?string $voterHash): array
{
    $votes = isset($post['votes']) && is_array($post['votes']) ? $post['votes'] : [];
    $up = 0;
    $down = 0;
    foreach ($votes as $dir) {
        if ($dir === 'up') {
            $up++;
        } elseif ($dir === 'down') {
            $down++;
        }
    }
    $myVote = null;
    if ($voterHash !== null && $voterHash !== '' && isset($votes[$voterHash])) {
        $v = $votes[$voterHash];
        if ($v === 'up' || $v === 'down') {
            $myVote = $v;
        }
    }
    return [
        'upvotes' => $up,
        'downvotes' => $down,
        'score' => $up - $down,
        'my_vote' => $myVote,
    ];
}

function ks_vote_post(string $postId, string $direction, string $voterToken): array
{
    if ($direction !== 'up' && $direction !== 'down') {
        return ['ok' => false, 'error' => 'Arah dukungan tidak valid.'];
    }
    if (!ks_valid_voter_token($voterToken)) {
        return ['ok' => false, 'error' => 'Token pemilih tidak valid.'];
    }

    $store = ks_read_store();
    $hash = ks_voter_hash($voterToken);
    $updatedPost = null;

    foreach ($store['posts'] as &$post) {
        if (!is_array($post) || ($post['id'] ?? '') !== $postId) {
            continue;
        }
        if (($post['category'] ?? '') !== 'aturan') {
            return ['ok' => false, 'error' => 'Dukung naik/turun hanya tersedia untuk usulan terkait dokumen aturan.'];
        }
        if (!isset($post['votes']) || !is_array($post['votes'])) {
            $post['votes'] = [];
        }
        $current = $post['votes'][$hash] ?? null;
        if ($current === $direction) {
            unset($post['votes'][$hash]);
        } else {
            $post['votes'][$hash] = $direction;
        }
        $updatedPost = $post;
        break;
    }
    unset($post);

    if ($updatedPost === null) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan suara.'];
    }

    $summary = ks_summarize_votes($updatedPost, $hash);
    $summary['ok'] = true;
    return $summary;
}

function ks_append_reply_recursive(array &$comments, string $parentId, array $newComment): bool
{
    foreach ($comments as &$comment) {
        if (!is_array($comment)) {
            continue;
        }
        if (($comment['id'] ?? '') === $parentId) {
            if (!isset($comment['replies']) || !is_array($comment['replies'])) {
                $comment['replies'] = [];
            }
            $comment['replies'][] = $newComment;
            return true;
        }
        if (!empty($comment['replies']) && is_array($comment['replies'])) {
            if (ks_append_reply_recursive($comment['replies'], $parentId, $newComment)) {
                return true;
            }
        }
    }
    unset($comment);
    return false;
}

function ks_add_comment(string $postId, string $author, string $body, ?string $parentId = null): array
{
    $author = trim($author);
    if ($author === '') {
        $author = 'Anonim';
    }
    $body = trim($body);

    if (ks_str_len($author) > 60) {
        return ['ok' => false, 'error' => 'Nama pengomentar maksimal 60 karakter.'];
    }
    if (ks_str_len($body) < 2 || ks_str_len($body) > 1500) {
        return ['ok' => false, 'error' => 'Komentar harus antara 2 hingga 1500 karakter.'];
    }

    $store = ks_read_store();
    $newComment = [
        'id' => 'ksc_' . bin2hex(random_bytes(5)),
        'author' => $author,
        'body' => $body,
        'created_at' => date('c'),
        'replies' => [],
    ];

    $found = false;
    foreach ($store['posts'] as &$post) {
        if (!is_array($post) || ($post['id'] ?? '') !== $postId) {
            continue;
        }
        if (($post['category'] ?? '') !== 'umum') {
            return ['ok' => false, 'error' => 'Komentar hanya tersedia untuk kategori saran umum.'];
        }
        if (!isset($post['comments']) || !is_array($post['comments'])) {
            $post['comments'] = [];
        }
        if ($parentId !== null && $parentId !== '') {
            if (!ks_append_reply_recursive($post['comments'], $parentId, $newComment)) {
                return ['ok' => false, 'error' => 'Komentar induk tidak ditemukan.'];
            }
        } else {
            $post['comments'][] = $newComment;
        }
        $found = true;
        break;
    }
    unset($post);

    if (!$found) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan komentar.'];
    }

    return ['ok' => true, 'comment' => $newComment];
}

function ks_toggle_approve_post(string $postId, bool $approved, string $note = ''): array
{
    $note = trim($note);
    if (ks_str_len($note) > 240) {
        return ['ok' => false, 'error' => 'Catatan persetujuan maksimal 240 karakter.'];
    }

    $store = ks_read_store();
    $found = false;
    foreach ($store['posts'] as &$post) {
        if (!is_array($post) || ($post['id'] ?? '') !== $postId) {
            continue;
        }
        $post['approved'] = $approved;
        $post['approved_at'] = $approved ? date('c') : null;
        $post['approved_note'] = $approved ? $note : '';
        $found = true;
        break;
    }
    unset($post);

    if (!$found) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan status persetujuan.'];
    }

    return ['ok' => true, 'approved' => $approved];
}

function ks_reset_post_votes(string $postId): array
{
    $store = ks_read_store();
    $found = false;
    foreach ($store['posts'] as &$post) {
        if (!is_array($post) || ($post['id'] ?? '') !== $postId) {
            continue;
        }
        if (($post['category'] ?? '') !== 'aturan') {
            return ['ok' => false, 'error' => 'Reset suara hanya berlaku untuk usulan aturan.'];
        }
        $post['votes'] = [];
        $found = true;
        break;
    }
    unset($post);

    if (!$found) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal mereset suara postingan.'];
    }

    return ['ok' => true];
}

function ks_reset_all_votes(): array
{
    $store = ks_read_store();
    $resetCount = 0;
    foreach ($store['posts'] as &$post) {
        if (!is_array($post) || ($post['category'] ?? '') !== 'aturan') {
            continue;
        }
        if (!empty($post['votes'])) {
            $resetCount++;
        }
        $post['votes'] = [];
    }
    unset($post);

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal mereset seluruh suara.'];
    }

    return ['ok' => true, 'reset_count' => $resetCount];
}

function ks_is_post_owner(array $post, ?string $voterHash): bool
{
    if ($voterHash === null || $voterHash === '') {
        return false;
    }
    $authorHash = isset($post['author_hash']) && is_string($post['author_hash']) ? $post['author_hash'] : '';
    if ($authorHash === '') {
        return false;
    }
    return hash_equals($authorHash, $voterHash);
}

function ks_update_own_post(string $postId, array $input, array $regulationDocs, string $voterToken): array
{
    if (!ks_valid_voter_token($voterToken)) {
        return ['ok' => false, 'error' => 'Token pengirim tidak valid.'];
    }

    $title = trim((string) ($input['title'] ?? ''));
    $body = trim((string) ($input['body'] ?? ''));
    $author = trim((string) ($input['author'] ?? ''));
    if ($author === '') {
        $author = 'Anonim';
    }

    if (ks_str_len($title) < 3 || ks_str_len($title) > 160) {
        return ['ok' => false, 'error' => 'Judul saran harus antara 3 hingga 160 karakter.'];
    }
    if (ks_str_len($body) < 5 || ks_str_len($body) > 3000) {
        return ['ok' => false, 'error' => 'Isi saran harus antara 5 hingga 3000 karakter.'];
    }
    if (ks_str_len($author) > 60) {
        return ['ok' => false, 'error' => 'Nama pengirim maksimal 60 karakter.'];
    }

    $hash = ks_voter_hash($voterToken);
    $store = ks_read_store();
    $updatedPost = null;
    $found = false;

    foreach ($store['posts'] as &$post) {
        if (!is_array($post) || ($post['id'] ?? '') !== $postId) {
            continue;
        }
        $found = true;
        if (!ks_is_post_owner($post, $hash)) {
            return ['ok' => false, 'error' => 'Kamu hanya dapat mengedit postingan yang kamu buat sendiri dari peramban ini.'];
        }
        $category = (string) ($post['category'] ?? 'umum');
        $isSubPost = trim((string) ($post['parent_id'] ?? '')) !== '';
        if ($category === 'aturan') {
            $rawDocRefsJson = trim((string) ($input['doc_refs_json'] ?? ''));
            $docId = trim((string) ($input['doc_id'] ?? ''));
            $hasDocInput = ($rawDocRefsJson !== '' && $rawDocRefsJson !== '[]') || $docId !== '';
            if (!$isSubPost || $hasDocInput) {
                $parsed = ks_parse_doc_refs($input, $regulationDocs);
                if (empty($parsed['ok'])) {
                    return $parsed;
                }
            } else {
                $parsed = ['ok' => true, 'doc_refs' => [], 'doc_ref' => null];
            }
        }

        if (!isset($post['edit_history']) || !is_array($post['edit_history'])) {
            $post['edit_history'] = [];
        }

        $lastHistory = !empty($post['edit_history']) ? end($post['edit_history']) : null;
        $nextVersion = (is_array($lastHistory) && isset($lastHistory['version']))
            ? ((int) $lastHistory['version'] + 1)
            : (count($post['edit_history']) + 1);

        $oldAuthor = (string) ($post['author'] ?? 'Anonim');
        $oldTitle = (string) ($post['title'] ?? '');
        $oldBody = (string) ($post['body'] ?? '');
        $diff = [
            'version' => $nextVersion,
            'edited_at' => (string) ($post['updated_at'] ?? ($post['created_at'] ?? date('c'))),
            'diff' => true,
        ];
        $hasChanges = false;
        if ($oldAuthor !== $author) {
            $diff['author'] = $oldAuthor;
            $hasChanges = true;
        }
        if ($oldTitle !== $title) {
            $diff['title'] = $oldTitle;
            $hasChanges = true;
        }
        if ($oldBody !== $body) {
            $diff['body'] = $oldBody;
            $hasChanges = true;
        }
        if ($category === 'aturan') {
            $oldDocRefs = ks_get_post_doc_refs($post);
            if (json_encode($oldDocRefs) !== json_encode($parsed['doc_refs'])) {
                $diff['doc_refs'] = $oldDocRefs;
                $hasChanges = true;
            }
            $post['doc_refs'] = $parsed['doc_refs'];
            $post['doc_ref'] = $parsed['doc_ref'];
        }

        if ($hasChanges) {
            $post['edit_history'][] = $diff;
            if (count($post['edit_history']) > 50) {
                $post['edit_history'] = array_slice($post['edit_history'], -50);
            }
            $post['updated_at'] = date('c');
        }

        $post['title'] = $title;
        $post['body'] = $body;
        $post['author'] = $author;
        $updatedPost = $post;
        break;
    }
    unset($post);

    if (!$found) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan perubahan postingan.'];
    }

    return ['ok' => true, 'post' => $updatedPost];
}

function ks_reconstruct_edit_history(array $post): array
{
    $history = (!empty($post['edit_history']) && is_array($post['edit_history'])) ? $post['edit_history'] : [];
    if (empty($history)) {
        return [];
    }

    $state = [
        'author' => (string) ($post['author'] ?? 'Anonim'),
        'title' => (string) ($post['title'] ?? ''),
        'body' => (string) ($post['body'] ?? ''),
        'doc_refs' => ks_get_post_doc_refs($post),
    ];

    $reconstructed = [];
    for ($i = count($history) - 1; $i >= 0; $i--) {
        $entry = $history[$i];
        if (!is_array($entry)) {
            continue;
        }
        if (array_key_exists('author', $entry)) {
            $state['author'] = (string) $entry['author'];
        }
        if (array_key_exists('title', $entry)) {
            $state['title'] = (string) $entry['title'];
        }
        if (array_key_exists('body', $entry)) {
            $state['body'] = (string) $entry['body'];
        }
        if (array_key_exists('doc_refs', $entry) && is_array($entry['doc_refs'])) {
            $state['doc_refs'] = $entry['doc_refs'];
        }

        $reconstructed[] = [
            'version' => (int) ($entry['version'] ?? ($i + 1)),
            'edited_at' => (string) ($entry['edited_at'] ?? ''),
            'author' => $state['author'],
            'title' => $state['title'],
            'body' => $state['body'],
            'doc_refs' => $state['doc_refs'],
        ];
    }

    return array_reverse($reconstructed);
}

function ks_cancel_own_post(string $postId, string $voterToken): array
{
    if (!ks_valid_voter_token($voterToken)) {
        return ['ok' => false, 'error' => 'Token pengirim tidak valid.'];
    }

    $hash = ks_voter_hash($voterToken);
    $store = ks_read_store();
    $foundPost = null;
    foreach ($store['posts'] as $post) {
        if (is_array($post) && ($post['id'] ?? '') === $postId) {
            $foundPost = $post;
            break;
        }
    }

    if ($foundPost === null) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_is_post_owner($foundPost, $hash)) {
        return ['ok' => false, 'error' => 'Kamu hanya dapat membatalkan postingan yang kamu buat sendiri dari peramban ini.'];
    }

    $store['posts'] = array_values(array_filter($store['posts'], static function ($post) use ($postId): bool {
        if (!is_array($post)) {
            return false;
        }
        return ($post['id'] ?? '') !== $postId && trim((string) ($post['parent_id'] ?? '')) !== $postId;
    }));

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal membatalkan postingan.'];
    }

    return ['ok' => true];
}

function ks_delete_post(string $postId): array
{
    $store = ks_read_store();
    $before = count($store['posts']);
    $store['posts'] = array_values(array_filter($store['posts'], static function ($post) use ($postId): bool {
        if (!is_array($post)) {
            return false;
        }
        return ($post['id'] ?? '') !== $postId && trim((string) ($post['parent_id'] ?? '')) !== $postId;
    }));

    if (count($store['posts']) === $before) {
        return ['ok' => false, 'error' => 'Postingan tidak ditemukan.'];
    }

    if (!ks_write_store($store)) {
        return ['ok' => false, 'error' => 'Gagal menghapus postingan.'];
    }

    return ['ok' => true];
}
