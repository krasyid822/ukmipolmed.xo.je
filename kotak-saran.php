<?php
require_once __DIR__ . '/kotak_saran_store.php';

function ks_e($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function ks_format_time(?string $value): string
{
    $ts = strtotime((string) $value);
    if ($ts === false) {
        return '-';
    }
    return date('d M Y H:i', $ts) . ' WIB';
}

function ks_wants_json(): bool
{
    $accept = strtolower((string) ($_SERVER['HTTP_ACCEPT'] ?? ''));
    $xhr = strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return strpos($accept, 'application/json') !== false || $xhr === 'xmlhttprequest';
}

function ks_json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$regulationDocs = ks_load_regulation_docs();
$csrfToken = ks_csrf_token();
$flashError = '';
$flashSuccess = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string) ($_POST['action'] ?? ''));

    if (!ks_csrf_valid()) {
        if (ks_wants_json() || $action === 'vote') {
            ks_json_response(['ok' => false, 'error' => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.'], 403);
        }
        $flashError = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
    } elseif ($action === 'create_post') {
        if (function_exists('ukmi_rate_limit') && ukmi_rate_limit('ks_post', 10, 300)) {
            $msg = 'Terlalu banyak kiriman dalam waktu singkat. Coba beberapa menit lagi.';
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 429);
            }
            $flashError = $msg;
        } else {
            $mode = trim((string) ($_POST['post_mode'] ?? 'aturan'));
            $input = [
                'author' => $_POST['author'] ?? '',
                'title' => $_POST['title'] ?? '',
                'body' => $_POST['body'] ?? '',
                'doc_id' => ($mode === 'umum') ? '' : ($_POST['doc_id'] ?? ''),
                'doc_page' => $_POST['doc_page'] ?? 1,
                'doc_section' => $_POST['doc_section'] ?? '',
                'doc_quote' => $_POST['doc_quote'] ?? '',
                'highlight_x' => $_POST['highlight_x'] ?? '',
                'highlight_y' => $_POST['highlight_y'] ?? '',
                'highlight_w' => $_POST['highlight_w'] ?? '',
                'highlight_h' => $_POST['highlight_h'] ?? '',
                'highlights_json' => $_POST['highlights_json'] ?? '',
                'doc_refs_json' => ($mode === 'umum') ? '' : ($_POST['doc_refs_json'] ?? ''),
            ];
            $clientToken = trim((string) ($_POST['voter_token'] ?? ''));
            $authorToken = ks_get_or_create_voter_token($clientToken !== '' ? $clientToken : null);
            $res = ks_create_post($input, $regulationDocs, $authorToken);
            if (!empty($res['ok'])) {
                $cat = $res['post']['category'] ?? 'aturan';
                $redirectUrl = ($cat === 'umum') ? '/faq/kotak-saran/umum' : '/faq/kotak-saran';
                if (ks_wants_json()) {
                    ks_json_response(['ok' => true, 'post' => $res['post'], 'redirect' => $redirectUrl]);
                }
                header('Location: ' . $redirectUrl . '#post-' . rawurlencode((string) $res['post']['id']));
                exit;
            }
            $msg = (string) ($res['error'] ?? 'Gagal membuat postingan.');
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 400);
            }
            $flashError = $msg;
        }
    } elseif ($action === 'update_post') {
        if (function_exists('ukmi_rate_limit') && ukmi_rate_limit('ks_edit_post', 20, 300)) {
            $msg = 'Terlalu banyak permintaan edit dalam waktu singkat. Coba sebentar lagi.';
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 429);
            }
            $flashError = $msg;
        } else {
            $postId = trim((string) ($_POST['post_id'] ?? ''));
            $mode = trim((string) ($_POST['post_mode'] ?? 'aturan'));
            $input = [
                'author' => $_POST['author'] ?? '',
                'title' => $_POST['title'] ?? '',
                'body' => $_POST['body'] ?? '',
                'doc_id' => ($mode === 'umum') ? '' : ($_POST['doc_id'] ?? ''),
                'doc_page' => $_POST['doc_page'] ?? 1,
                'doc_section' => $_POST['doc_section'] ?? '',
                'doc_quote' => $_POST['doc_quote'] ?? '',
                'highlight_x' => $_POST['highlight_x'] ?? '',
                'highlight_y' => $_POST['highlight_y'] ?? '',
                'highlight_w' => $_POST['highlight_w'] ?? '',
                'highlight_h' => $_POST['highlight_h'] ?? '',
                'highlights_json' => $_POST['highlights_json'] ?? '',
                'doc_refs_json' => ($mode === 'umum') ? '' : ($_POST['doc_refs_json'] ?? ''),
            ];
            $clientToken = trim((string) ($_POST['voter_token'] ?? ''));
            $voterToken = ks_get_or_create_voter_token($clientToken !== '' ? $clientToken : null);
            $res = ks_update_own_post($postId, $input, $regulationDocs, $voterToken);
            if (!empty($res['ok'])) {
                $cat = $res['post']['category'] ?? 'aturan';
                $redirectUrl = ($cat === 'umum') ? '/faq/kotak-saran/umum' : '/faq/kotak-saran';
                if (ks_wants_json()) {
                    ks_json_response(['ok' => true, 'post' => $res['post'], 'redirect' => $redirectUrl]);
                }
                header('Location: ' . $redirectUrl . '#post-' . rawurlencode($postId));
                exit;
            }
            $msg = (string) ($res['error'] ?? 'Gagal memperbarui postingan.');
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 400);
            }
            $flashError = $msg;
        }
    } elseif ($action === 'vote') {
        if (function_exists('ukmi_rate_limit') && ukmi_rate_limit('ks_vote', 60, 60)) {
            ks_json_response(['ok' => false, 'error' => 'Terlalu banyak permintaan suara. Coba sebentar lagi.'], 429);
        }
        $postId = trim((string) ($_POST['post_id'] ?? ''));
        $direction = trim((string) ($_POST['direction'] ?? ''));
        $clientToken = trim((string) ($_POST['voter_token'] ?? ''));
        $voterToken = ks_get_or_create_voter_token($clientToken !== '' ? $clientToken : null);
        $res = ks_vote_post($postId, $direction, $voterToken);
        if (!empty($res['ok'])) {
            $res['voter_token'] = $voterToken;
            ks_json_response($res, 200);
        }
        ks_json_response(['ok' => false, 'error' => $res['error'] ?? 'Gagal mencatat suara.'], 400);
    } elseif ($action === 'cancel_post') {
        if (function_exists('ukmi_rate_limit') && ukmi_rate_limit('ks_cancel_post', 20, 300)) {
            $msg = 'Terlalu banyak permintaan pembatalan. Coba sebentar lagi.';
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 429);
            }
            $flashError = $msg;
        } else {
            $postId = trim((string) ($_POST['post_id'] ?? ''));
            $clientToken = trim((string) ($_POST['voter_token'] ?? ''));
            $voterToken = ks_get_or_create_voter_token($clientToken !== '' ? $clientToken : null);
            $res = ks_cancel_own_post($postId, $voterToken);
            if (!empty($res['ok'])) {
                if (ks_wants_json()) {
                    ks_json_response(['ok' => true, 'post_id' => $postId]);
                }
                $redirectUrl = (($_POST['tab'] ?? '') === 'umum') ? '/faq/kotak-saran/umum' : '/faq/kotak-saran';
                header('Location: ' . $redirectUrl);
                exit;
            }
            $msg = (string) ($res['error'] ?? 'Gagal membatalkan postingan.');
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 403);
            }
            $flashError = $msg;
        }
    } elseif ($action === 'add_comment') {
        if (function_exists('ukmi_rate_limit') && ukmi_rate_limit('ks_comment', 20, 300)) {
            $msg = 'Terlalu banyak komentar dalam waktu singkat.';
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 429);
            }
            $flashError = $msg;
        } else {
            $postId = trim((string) ($_POST['post_id'] ?? ''));
            $author = (string) ($_POST['author'] ?? '');
            $body = (string) ($_POST['body'] ?? '');
            $parentId = trim((string) ($_POST['parent_id'] ?? ''));
            $res = ks_add_comment($postId, $author, $body, $parentId !== '' ? $parentId : null);
            if (!empty($res['ok'])) {
                if (ks_wants_json()) {
                    ks_json_response(['ok' => true, 'comment' => $res['comment']]);
                }
                header('Location: /faq/kotak-saran/umum#post-' . rawurlencode($postId));
                exit;
            }
            $msg = (string) ($res['error'] ?? 'Gagal mengirim komentar.');
            if (ks_wants_json()) {
                ks_json_response(['ok' => false, 'error' => $msg], 400);
            }
            $flashError = $msg;
        }
    }
}

function ks_count_comments(array $comments): int
{
    $total = 0;
    foreach ($comments as $c) {
        if (!is_array($c)) {
            continue;
        }
        $total++;
        if (!empty($c['replies']) && is_array($c['replies'])) {
            $total += ks_count_comments($c['replies']);
        }
    }
    return $total;
}

function ks_build_feed_url(string $tab, string $sort, string $q = ''): string
{
    $base = ($tab === 'umum') ? '/faq/kotak-saran/umum' : '/faq/kotak-saran';
    $params = ['sort' => $sort];
    if ($q !== '') {
        $params['q'] = $q;
    }
    return $base . '?' . http_build_query($params);
}

function ks_post_matches_query(array $post, string $query): bool
{
    if ($query === '') {
        return true;
    }
    $fields = [
        (string) ($post['title'] ?? ''),
        (string) ($post['body'] ?? ''),
        (string) ($post['author'] ?? ''),
    ];
    foreach (ks_get_post_doc_refs($post) as $ref) {
        $fields[] = (string) ($ref['doc_title'] ?? '');
        $fields[] = (string) ($ref['section'] ?? '');
        $fields[] = (string) ($ref['quote'] ?? '');
    }
    foreach ($fields as $field) {
        if ($field === '') {
            continue;
        }
        $pos = function_exists('mb_stripos') ? mb_stripos($field, $query, 0, 'UTF-8') : stripos($field, $query);
        if ($pos !== false) {
            return true;
        }
    }
    return false;
}

$activeTab = (($_GET['tab'] ?? '') === 'umum') ? 'umum' : 'aturan';
$searchQuery = trim((string) ($_GET['q'] ?? ''));
$rawSort = trim((string) ($_GET['sort'] ?? ''));
if ($activeTab === 'aturan') {
    $allowedSorts = ['top', 'lowest', 'latest', 'oldest'];
    $sortMode = in_array($rawSort, $allowedSorts, true) ? $rawSort : 'top';
} else {
    $allowedSorts = ['latest', 'oldest', 'most_comments', 'least_comments'];
    $sortMode = in_array($rawSort, $allowedSorts, true) ? $rawSort : 'latest';
}

$cookieVoter = isset($_COOKIE[KS_VOTER_COOKIE]) ? trim((string) $_COOKIE[KS_VOTER_COOKIE]) : '';
$voterHash = ks_valid_voter_token($cookieVoter) ? ks_voter_hash($cookieVoter) : null;

$storeData = ks_read_store();
$allPosts = $storeData['posts'] ?? [];
$aturanPosts = [];
$umumPosts = [];

foreach ($allPosts as $p) {
    if (!is_array($p)) {
        continue;
    }
    if (($p['category'] ?? '') === 'umum') {
        $umumPosts[] = $p;
    } else {
        $aturanPosts[] = $p;
    }
}

$aturanTotalCount = count($aturanPosts);
$umumTotalCount = count($umumPosts);

if ($activeTab === 'aturan') {
    if ($searchQuery !== '') {
        $aturanPosts = array_values(array_filter($aturanPosts, static function (array $p) use ($searchQuery): bool {
            return ks_post_matches_query($p, $searchQuery);
        }));
    }
    usort($aturanPosts, static function (array $a, array $b) use ($voterHash, $sortMode): int {
        if ($sortMode === 'latest') {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        }
        if ($sortMode === 'oldest') {
            return strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        }
        $sa = ks_summarize_votes($a, $voterHash)['score'];
        $sb = ks_summarize_votes($b, $voterHash)['score'];
        if ($sa !== $sb) {
            return $sortMode === 'lowest' ? ($sa <=> $sb) : ($sb <=> $sa);
        }
        return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
    });
} else {
    if ($searchQuery !== '') {
        $umumPosts = array_values(array_filter($umumPosts, static function (array $p) use ($searchQuery): bool {
            return ks_post_matches_query($p, $searchQuery);
        }));
    }
    usort($umumPosts, static function (array $a, array $b) use ($sortMode): int {
        if ($sortMode === 'oldest') {
            return strcmp((string) ($a['created_at'] ?? ''), (string) ($b['created_at'] ?? ''));
        }
        if ($sortMode === 'most_comments' || $sortMode === 'least_comments') {
            $ca = ks_count_comments(is_array($a['comments'] ?? null) ? $a['comments'] : []);
            $cb = ks_count_comments(is_array($b['comments'] ?? null) ? $b['comments'] : []);
            if ($ca !== $cb) {
                return $sortMode === 'least_comments' ? ($ca <=> $cb) : ($cb <=> $ca);
            }
        }
        return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
    });
}

function ks_render_comments(array $comments, string $postId, string $csrfToken, int $depth = 0): void
{
    foreach ($comments as $comment) {
        if (!is_array($comment)) {
            continue;
        }
        $cid = (string) ($comment['id'] ?? '');
        $author = (string) ($comment['author'] ?? 'Anonim');
        $body = (string) ($comment['body'] ?? '');
        $createdAt = ks_format_time($comment['created_at'] ?? '');
        $replies = (!empty($comment['replies']) && is_array($comment['replies'])) ? $comment['replies'] : [];
        ?>
        <div class="ks-comment<?php echo $depth > 0 ? ' ks-comment-reply' : ''; ?>" id="comment-<?php echo ks_e($cid); ?>">
            <div class="ks-comment-head">
                <strong class="ks-comment-author"><?php echo ks_e($author); ?></strong>
                <span class="ks-comment-time"><?php echo ks_e($createdAt); ?></span>
            </div>
            <div class="ks-comment-body"><?php echo nl2br(ks_e($body)); ?></div>
            <?php if ($depth < 3): ?>
                <div class="ks-comment-actions">
                    <button type="button" class="ks-reply-toggle" data-reply-target="<?php echo ks_e($cid); ?>">Balas</button>
                </div>
                <form class="ks-reply-form" data-ks-comment-form data-parent-id="<?php echo ks_e($cid); ?>" action="/faq/kotak-saran/umum" method="post" hidden>
                    <input type="hidden" name="ks_csrf" value="<?php echo ks_e($csrfToken); ?>">
                    <input type="hidden" name="action" value="add_comment">
                    <input type="hidden" name="post_id" value="<?php echo ks_e($postId); ?>">
                    <input type="hidden" name="parent_id" value="<?php echo ks_e($cid); ?>">
                    <div class="ks-reply-row">
                        <input type="text" name="author" maxlength="60" placeholder="Nama (opsional)">
                        <input type="text" name="body" required minlength="2" maxlength="1500" placeholder="Tulis balasan...">
                        <button type="submit" class="ks-btn ks-btn-primary">Kirim</button>
                    </div>
                </form>
            <?php endif; ?>
            <?php if (!empty($replies)): ?>
                <div class="ks-replies">
                    <?php ks_render_comments($replies, $postId, $csrfToken, $depth + 1); ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
    }
}

$canonicalHost = preg_replace('/:\\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'ukmipolmed.my.id'));
$canonicalBase = 'https://' . $canonicalHost;
$indexUrl = $canonicalBase . '/';
$faqUrl = $canonicalBase . '/faq';
$ksUrl = $canonicalBase . '/faq/kotak-saran' . ($activeTab === 'umum' ? '/umum' : '');
$logoUrl = $canonicalBase . '/logo-ukmi.png';

$pageTitle = $activeTab === 'umum'
    ? 'Kotak Saran Umum — FAQ UKMI POLMED'
    : 'Kotak Saran Aturan — FAQ UKMI POLMED';
$pageDescription = $activeTab === 'umum'
    ? 'Sampaikan saran umum dan berdiskusi melalui komentar serta balasan seputar kegiatan dan organisasi UKMI POLMED.'
    : 'Sampaikan usulan perubahan atau komentar terkait dokumen aturan UKMI POLMED dengan penanda halaman dan sorotan dokumen, serta dukung naik/turun.';

$breadcrumbSchema = [
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => $indexUrl],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'FAQ UKMI POLMED', 'item' => $faqUrl],
        ['@type' => 'ListItem', 'position' => 3, 'name' => 'Kotak Saran', 'item' => $ksUrl],
    ],
];
?>
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=5.0">
    <meta name="theme-color" content="#0f172a">
    <script>
    (() => {
        const THEME_KEY = 'ukmi-theme';
        const metaTheme = document.querySelector('meta[name="theme-color"]');
        const applyTheme = (theme) => {
            const t = theme === 'light' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-theme', t);
            if (metaTheme) metaTheme.setAttribute('content', t === 'light' ? '#1E824C' : '#0f172a');
        };
        let savedTheme = 'dark';
        try { savedTheme = localStorage.getItem(THEME_KEY) || 'dark'; } catch (_) {}
        applyTheme(savedTheme);
        window.addEventListener('storage', (event) => {
            if (event.key === THEME_KEY) {
                applyTheme(event.newValue || 'dark');
            }
        });
    })();
    </script>
    <title><?php echo ks_e($pageTitle); ?></title>
    <link rel="icon" type="image/png" href="/logo-ukmi.png">
    <meta name="description" content="<?php echo ks_e($pageDescription); ?>">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo ks_e($ksUrl); ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="UKMI POLMED">
    <meta property="og:title" content="<?php echo ks_e($pageTitle); ?>">
    <meta property="og:description" content="<?php echo ks_e($pageDescription); ?>">
    <meta property="og:url" content="<?php echo ks_e($ksUrl); ?>">
    <meta property="og:image" content="<?php echo ks_e($logoUrl); ?>">
    <script src="/components/ui-modal.js"></script>
    <script type="application/ld+json"><?php echo json_encode($breadcrumbSchema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT); ?></script>
    <link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body class="page-faq page-kotak-saran">
    <?php require __DIR__ . '/components/loading-overlay.php'; ?>
    <div class="wrap">
        <div class="topbar">
            <a href="/">Beranda</a>
            <a href="/faq">Kembali ke FAQ</a>
            <a href="/blog">Blog</a>
        </div>

        <div class="panel ks-shell">
            <header class="ks-header">
                <div>
                    <h1>Kotak Saran UKMI POLMED</h1>
                    <p class="ks-subtitle">Saluran aspirasi terbuka untuk meninjau dokumen aturan UKMI yang sedang berlaku maupun menyampaikan saran umum.</p>
                </div>
                <button type="button" id="ks-toggle-composer" class="ks-btn ks-btn-primary">+ Buat Postingan</button>
            </header>

            <nav class="ks-tabs" aria-label="Kategori Kotak Saran">
                <a href="/faq/kotak-saran" class="ks-tab<?php echo $activeTab === 'aturan' ? ' active' : ''; ?>">
                    Usulan Aturan (Dukung Naik / Turun)
                    <span class="ks-tab-count"><?php echo $aturanTotalCount; ?></span>
                </a>
                <a href="/faq/kotak-saran/umum" class="ks-tab<?php echo $activeTab === 'umum' ? ' active' : ''; ?>">
                    Saran Umum (Diskusi &amp; Komentar)
                    <span class="ks-tab-count"><?php echo $umumTotalCount; ?></span>
                </a>
            </nav>

            <?php if ($flashError !== ''): ?>
                <div class="ks-alert ks-alert-error" role="alert"><?php echo ks_e($flashError); ?></div>
            <?php endif; ?>
            <?php if ($flashSuccess !== ''): ?>
                <div class="ks-alert ks-alert-success" role="status"><?php echo ks_e($flashSuccess); ?></div>
            <?php endif; ?>

            <section id="ks-composer-card" class="ks-composer" hidden>
                <h2 id="ks-composer-title">Buat Postingan Kotak Saran</h2>
                <form id="ks-post-form" action="/faq/kotak-saran" method="post">
                    <input type="hidden" name="ks_csrf" value="<?php echo ks_e($csrfToken); ?>">
                    <input type="hidden" name="action" id="ks-form-action" value="create_post">
                    <input type="hidden" name="post_id" id="ks-edit-post-id" value="">
                    <input type="hidden" name="voter_token" id="ks-create-voter-token" value="">
                    <input type="hidden" name="highlight_x" id="ks-hl-x" value="">
                    <input type="hidden" name="highlight_y" id="ks-hl-y" value="">
                    <input type="hidden" name="highlight_w" id="ks-hl-w" value="">
                    <input type="hidden" name="highlight_h" id="ks-hl-h" value="">
                    <input type="hidden" name="highlights_json" id="ks-highlights-json" value="">

                    <div class="ks-mode-switch" role="radiogroup" aria-label="Jenis Postingan">
                        <label class="ks-mode-option">
                            <input type="radio" name="post_mode" value="aturan" <?php echo $activeTab === 'aturan' ? 'checked' : ''; ?>>
                            <span><strong>Terkait Dokumen Aturan</strong> (Dukung Naik / Turun + Sorotan PDF)</span>
                        </label>
                        <label class="ks-mode-option">
                            <input type="radio" name="post_mode" value="umum" <?php echo $activeTab === 'umum' ? 'checked' : ''; ?>>
                            <span><strong>Saran Umum</strong> (Tanpa Dokumen — Diskusi &amp; Komentar)</span>
                        </label>
                    </div>

                    <div class="ks-form-grid">
                        <div class="ks-field">
                            <label for="ks-author">Nama (opsional)</label>
                            <input type="text" id="ks-author" name="author" maxlength="60" placeholder="Kosongkan untuk Anonim">
                        </div>
                        <div class="ks-field">
                            <label for="ks-title">Judul Usulan / Saran *</label>
                            <input type="text" id="ks-title" name="title" required minlength="3" maxlength="160" placeholder="Ringkasan singkat usulan atau saranmu">
                        </div>
                    </div>

                    <div id="ks-doc-fields" class="ks-doc-fields" <?php echo $activeTab === 'umum' ? 'hidden' : ''; ?>>
                        <?php if (empty($regulationDocs)): ?>
                            <div class="ks-alert ks-alert-error">Belum ada dokumen aturan UKMI yang diunggah oleh admin. Kamu tetap bisa mengirim Saran Umum.</div>
                        <?php else: ?>
                            <div class="ks-form-grid">
                                <div class="ks-field">
                                    <label for="ks-doc-select">Dokumen Aturan * (bisa pilih lebih dari satu)</label>
                                    <select id="ks-doc-select" name="doc_id">
                                        <option value="">-- Pilih Dokumen Aturan --</option>
                                        <?php foreach ($regulationDocs as $doc): ?>
                                            <option value="<?php echo ks_e($doc['id']); ?>">
                                                <?php echo ks_e($doc['title'] . ($doc['period'] !== '' ? ' (' . $doc['period'] . ')' : '')); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <div id="ks-selected-docs-list" class="ks-selected-docs-list" hidden></div>
                                    <input type="hidden" id="ks-doc-refs-json" name="doc_refs_json" value="">
                                </div>
                                <div class="ks-field">
                                    <label for="ks-doc-section">Bagian / Pasal / Ayat *</label>
                                    <input type="text" id="ks-doc-section" name="doc_section" maxlength="160" placeholder="Contoh: Bab III Pasal 7 Ayat 2">
                                </div>
                            </div>

                            <div class="ks-pdf-picker" id="ks-pdf-picker" hidden>
                                <div class="ks-pdf-toolbar">
                                    <div class="ks-pdf-nav">
                                        <button type="button" id="ks-pdf-prev" class="ks-btn">Sebelumnya</button>
                                        <label class="ks-page-label">
                                            Halaman
                                            <input type="number" id="ks-doc-page" name="doc_page" min="1" value="1">
                                            <span id="ks-pdf-total">/ 1</span>
                                        </label>
                                        <button type="button" id="ks-pdf-next" class="ks-btn">Berikutnya</button>
                                    </div>
                                    <button type="button" id="ks-hl-clear" class="ks-btn">Hapus Sorotan Halaman Ini</button>
                                    <button type="button" id="ks-hl-clear-all" class="ks-btn" hidden>Hapus Semua</button>
                                </div>
                                <div class="ks-pdf-search">
                                    <input type="search" id="ks-pdf-search-input" aria-label="Cari kata atau pasal di dokumen PDF" placeholder="Cari kata/pasal di dokumen..." autocomplete="off">
                                    <button type="button" id="ks-pdf-search-btn" class="ks-btn">Cari</button>
                                    <button type="button" id="ks-pdf-search-prev" class="ks-btn" hidden aria-label="Hasil sebelumnya">&lsaquo;</button>
                                    <button type="button" id="ks-pdf-search-next" class="ks-btn" hidden aria-label="Hasil berikutnya">&rsaquo;</button>
                                    <span id="ks-pdf-search-status" class="ks-pdf-search-status"></span>
                                </div>
                                <p class="ks-pdf-hint">Seret (klik &amp; geser) di atas halaman PDF untuk menyorot bagian yang ingin dikomentari atau diubah. Anda dapat menyorot beberapa halaman.</p>
                                <div class="ks-pdf-stage" id="ks-composer-stage">
                                    <canvas id="ks-composer-pdf-canvas"></canvas>
                                    <canvas id="ks-composer-hl-canvas" class="ks-hl-overlay"></canvas>
                                </div>
                                <div class="ks-hl-status-row">
                                    <div id="ks-hl-status" class="ks-hl-status">Belum ada sorotan dipilih (opsional, namun sangat membantu).</div>
                                    <div id="ks-hl-chips" class="ks-hl-chips"></div>
                                </div>
                            </div>

                            <div class="ks-field">
                                <label for="ks-doc-quote" id="ks-doc-quote-label">Kutipan Teks yang Dimaksud (opsional)</label>
                                <textarea id="ks-doc-quote" name="doc_quote" rows="2" maxlength="3000" placeholder="Salin kalimat dari pasal/bagian tersebut jika perlu"></textarea>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="ks-field">
                        <label for="ks-body">Isi Usulan / Alasan Perubahan *</label>
                        <textarea id="ks-body" name="body" rows="4" required minlength="5" maxlength="3000" placeholder="Jelaskan saran, alasan, atau usulan perbaikan secara jelas"></textarea>
                    </div>

                    <div class="ks-form-actions">
                        <button type="button" id="ks-cancel-composer" class="ks-btn">Batal</button>
                        <button type="submit" id="ks-submit-btn" class="ks-btn ks-btn-primary">Kirim Postingan</button>
                    </div>
                </form>
            </section>

            <form class="ks-search-bar" action="<?php echo $activeTab === 'umum' ? '/faq/kotak-saran/umum' : '/faq/kotak-saran'; ?>" method="get" role="search" aria-label="Cari di Kotak Saran">
                <input type="hidden" name="sort" value="<?php echo ks_e($sortMode); ?>">
                <input type="search" id="ks-feed-search-input" name="q" aria-label="Cari postingan Kotak Saran" value="<?php echo ks_e($searchQuery); ?>" placeholder="Cari judul, isi, penulis<?php echo $activeTab === 'aturan' ? ', atau dokumen aturan' : ''; ?>..." autocomplete="off">
                <?php if ($searchQuery !== ''): ?>
                    <a href="<?php echo ks_e(ks_build_feed_url($activeTab, $sortMode)); ?>" class="ks-btn">Reset</a>
                <?php endif; ?>
            </form>

            <?php if ($activeTab === 'aturan'): ?>
                <div class="ks-feed-controls">
                    <span class="ks-feed-info">Menampilkan usulan terkait dokumen aturan. Gunakan Dukung Naik / Turun untuk menyuarakan dukunganmu.</span>
                    <div class="ks-sort-links">
                        <a href="<?php echo ks_e(ks_build_feed_url('aturan', 'latest', $searchQuery)); ?>" class="<?php echo $sortMode === 'latest' ? 'active' : ''; ?>">Terbaru</a>
                        <a href="<?php echo ks_e(ks_build_feed_url('aturan', 'oldest', $searchQuery)); ?>" class="<?php echo $sortMode === 'oldest' ? 'active' : ''; ?>">Terlama</a>
                        <a href="<?php echo ks_e(ks_build_feed_url('aturan', 'top', $searchQuery)); ?>" class="<?php echo $sortMode === 'top' ? 'active' : ''; ?>">Dukungan Tertinggi</a>
                        <a href="<?php echo ks_e(ks_build_feed_url('aturan', 'lowest', $searchQuery)); ?>" class="<?php echo $sortMode === 'lowest' ? 'active' : ''; ?>">Dukungan Terendah</a>
                    </div>
                </div>

                <div class="ks-feed" data-sort-mode="<?php echo ks_e($sortMode); ?>">
                    <?php if (empty($aturanPosts)): ?>
                        <div class="ks-empty">
                            <?php if ($searchQuery !== ''): ?>
                                Tidak ada usulan aturan yang cocok dengan pencarian "<?php echo ks_e($searchQuery); ?>".
                            <?php else: ?>
                                Belum ada usulan terkait dokumen aturan. Jadilah yang pertama mengusulkan!
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="ks-empty" id="ks-search-empty" hidden>Tidak ada postingan yang cocok dengan pencarianmu.</div>
                        <?php foreach ($aturanPosts as $post): ?>
                            <?php
                            $pid = (string) ($post['id'] ?? '');
                            $docRefs = ks_get_post_doc_refs($post);
                            $summary = ks_summarize_votes($post, $voterHash);
                            $isOwner = ks_is_post_owner($post, $voterHash);
                            $multiDoc = count($docRefs) > 1;
                            ?>
                            <article class="ks-card ks-card-aturan" id="post-<?php echo ks_e($pid); ?>" data-score="<?php echo (int) $summary['score']; ?>" data-created="<?php echo ks_e($post['created_at'] ?? ''); ?>">
                                <div class="ks-vote-col" data-post-id="<?php echo ks_e($pid); ?>">
                                    <button type="button" class="ks-vote-btn ks-vote-up<?php echo $summary['my_vote'] === 'up' ? ' active' : ''; ?>" data-dir="up" aria-label="Dukung Naik" title="Dukung Naik">
                                        <span aria-hidden="true">&#9650;</span>
                                        <span class="ks-vote-count" data-role="up"><?php echo (int) $summary['upvotes']; ?></span>
                                    </button>
                                    <div class="ks-vote-score" data-role="score" title="Skor bersih"><?php echo (int) $summary['score']; ?></div>
                                    <button type="button" class="ks-vote-btn ks-vote-down<?php echo $summary['my_vote'] === 'down' ? ' active' : ''; ?>" data-dir="down" aria-label="Dukung Turun" title="Dukung Turun">
                                        <span aria-hidden="true">&#9660;</span>
                                        <span class="ks-vote-count" data-role="down"><?php echo (int) $summary['downvotes']; ?></span>
                                    </button>
                                </div>
                                <div class="ks-card-main">
                                    <div class="ks-card-meta">
                                        <span class="ks-author"><?php echo ks_e($post['author'] ?? 'Anonim'); ?></span>
                                        <span>&middot;</span>
                                        <time><?php echo ks_e(ks_format_time($post['created_at'] ?? '')); ?></time>
                                        <?php
                                        $editHistory = (!empty($post['edit_history']) && is_array($post['edit_history'])) ? $post['edit_history'] : [];
                                        ?>
                                        <?php if (!empty($editHistory)): ?>
                                            <?php
                                            $historyPayload = [
                                                'current' => [
                                                    'version' => count($editHistory) + 1,
                                                    'edited_at' => ks_format_time($post['updated_at'] ?? ($post['created_at'] ?? '')),
                                                    'author' => (string) ($post['author'] ?? 'Anonim'),
                                                    'title' => (string) ($post['title'] ?? ''),
                                                    'body' => (string) ($post['body'] ?? ''),
                                                    'doc_refs' => $docRefs,
                                                ],
                                                'revisions' => array_map(static function (array $rev): array {
                                                    return [
                                                        'version' => (int) ($rev['version'] ?? 1),
                                                        'edited_at' => ks_format_time($rev['edited_at'] ?? ''),
                                                        'author' => (string) ($rev['author'] ?? 'Anonim'),
                                                        'title' => (string) ($rev['title'] ?? ''),
                                                        'body' => (string) ($rev['body'] ?? ''),
                                                        'doc_refs' => (!empty($rev['doc_refs']) && is_array($rev['doc_refs'])) ? $rev['doc_refs'] : [],
                                                    ];
                                                }, ks_reconstruct_edit_history($post)),
                                            ];
                                            ?>
                                            <button type="button" class="ks-edited-badge ks-history-btn" data-history-json="<?php echo ks_e(json_encode($historyPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'); ?>">(diedit &middot; <?php echo count($editHistory); ?> riwayat)</button>
                                        <?php elseif (!empty($post['updated_at'])): ?>
                                            <span class="ks-edited-badge">(diedit)</span>
                                        <?php endif; ?>
                                        <?php if (!empty($post['approved'])): ?>
                                            <span class="ks-approved-badge">&#10003; Disetujui &amp; Diterapkan</span>
                                        <?php endif; ?>
                                        <?php if ($isOwner): ?>
                                            <?php
                                            $editPayload = [
                                                'id' => $pid,
                                                'category' => 'aturan',
                                                'author' => (string) ($post['author'] ?? ''),
                                                'title' => (string) ($post['title'] ?? ''),
                                                'body' => (string) ($post['body'] ?? ''),
                                                'doc_refs' => $docRefs,
                                            ];
                                            ?>
                                            <button type="button" class="ks-btn ks-edit-post-btn" data-post-id="<?php echo ks_e($pid); ?>" data-post-json="<?php echo ks_e(json_encode($editPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'); ?>">Edit</button>
                                            <button type="button" class="ks-btn ks-cancel-post-btn" data-post-id="<?php echo ks_e($pid); ?>">Batalkan</button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($post['approved']) && !empty($post['approved_note'])): ?>
                                        <div class="ks-approved-note">Catatan admin: <?php echo ks_e($post['approved_note']); ?></div>
                                    <?php endif; ?>
                                    <h2 class="ks-card-title"><?php echo ks_e($post['title'] ?? ''); ?></h2>
                                    <?php foreach ($docRefs as $docRef): ?>
                                        <?php
                                        $highlightsList = [];
                                        if (!empty($docRef['highlights']) && is_array($docRef['highlights'])) {
                                            $highlightsList = $docRef['highlights'];
                                        } elseif (!empty($docRef['highlight']) && is_array($docRef['highlight'])) {
                                            $highlightsList = [array_merge(['page' => (int) ($docRef['page'] ?? 1)], $docRef['highlight'])];
                                        }
                                        $hlPages = array_values(array_unique(array_map(static function (array $h): int {
                                            return (int) ($h['page'] ?? 1);
                                        }, $highlightsList)));
                                        sort($hlPages);
                                        $pageLabel = !empty($hlPages) ? implode(', ', $hlPages) : (string) ((int) ($docRef['page'] ?? 1));
                                        ?>
                                        <div class="ks-doc-badge">
                                            <span><strong><?php echo ks_e($docRef['doc_title'] ?? ''); ?></strong></span>
                                            <span>&middot; Hal. <?php echo ks_e($pageLabel); ?></span>
                                            <span>&middot; <?php echo ks_e($docRef['section'] ?? ''); ?></span>
                                        </div>
                                        <?php
                                        $hlQuotes = array_values(array_filter($highlightsList, static function (array $h): bool {
                                            return trim((string) ($h['quote'] ?? '')) !== '';
                                        }));
                                        ?>
                                        <?php if (!empty($hlQuotes)): ?>
                                            <?php foreach ($hlQuotes as $hq): ?>
                                                <blockquote class="ks-quote"><strong>Hal. <?php echo (int) ($hq['page'] ?? 1); ?>:</strong> <?php echo ks_e($hq['quote']); ?></blockquote>
                                            <?php endforeach; ?>
                                        <?php elseif (!empty($docRef['quote'])): ?>
                                            <blockquote class="ks-quote"><?php echo ks_e($docRef['quote']); ?></blockquote>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                    <div class="ks-card-body"><?php echo nl2br(ks_e($post['body'] ?? '')); ?></div>
                                    <?php
                                    $previewRefs = array_values(array_filter($docRefs, static function (array $r): bool {
                                        return !empty($r['doc_id']);
                                    }));
                                    ?>
                                    <?php if (!empty($previewRefs)): ?>
                                        <div class="ks-card-footer">
                                            <?php foreach ($previewRefs as $docRef): ?>
                                                <?php
                                                $hlJson = json_encode($docRef['highlight'] ?? null, JSON_UNESCAPED_SLASHES);
                                                $highlightsList = [];
                                                if (!empty($docRef['highlights']) && is_array($docRef['highlights'])) {
                                                    $highlightsList = $docRef['highlights'];
                                                } elseif (!empty($docRef['highlight']) && is_array($docRef['highlight'])) {
                                                    $highlightsList = [array_merge(['page' => (int) ($docRef['page'] ?? 1)], $docRef['highlight'])];
                                                }
                                                $hlsJson = json_encode($highlightsList, JSON_UNESCAPED_SLASHES);
                                                ?>
                                                <button
                                                    type="button"
                                                    class="ks-btn ks-preview-btn"
                                                    data-doc-id="<?php echo ks_e($docRef['doc_id']); ?>"
                                                    data-doc-title="<?php echo ks_e($docRef['doc_title'] ?? ''); ?>"
                                                    data-doc-page="<?php echo (int) ($docRef['page'] ?? 1); ?>"
                                                    data-doc-section="<?php echo ks_e($docRef['section'] ?? ''); ?>"
                                                    data-doc-quote="<?php echo ks_e($docRef['quote'] ?? ''); ?>"
                                                    data-doc-highlight="<?php echo ks_e($hlJson ?: 'null'); ?>"
                                                    data-doc-highlights="<?php echo ks_e($hlsJson ?: '[]'); ?>"
                                                >
                                                    Preview <?php echo $multiDoc ? ks_e($docRef['doc_title'] ?? 'Dokumen') : 'Dokumen &amp; Sorotan'; ?>
                                                </button>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <div class="ks-feed-controls">
                    <span class="ks-feed-info">Saran umum yang tidak terkait dokumen aturan. Kamu dapat berdiskusi melalui komentar dan balasan.</span>
                    <div class="ks-sort-links">
                        <a href="<?php echo ks_e(ks_build_feed_url('umum', 'latest', $searchQuery)); ?>" class="<?php echo $sortMode === 'latest' ? 'active' : ''; ?>">Terbaru</a>
                        <a href="<?php echo ks_e(ks_build_feed_url('umum', 'oldest', $searchQuery)); ?>" class="<?php echo $sortMode === 'oldest' ? 'active' : ''; ?>">Terlama</a>
                        <a href="<?php echo ks_e(ks_build_feed_url('umum', 'most_comments', $searchQuery)); ?>" class="<?php echo $sortMode === 'most_comments' ? 'active' : ''; ?>">Komentar Terbanyak</a>
                        <a href="<?php echo ks_e(ks_build_feed_url('umum', 'least_comments', $searchQuery)); ?>" class="<?php echo $sortMode === 'least_comments' ? 'active' : ''; ?>">Komentar Tersedikit</a>
                    </div>
                </div>

                <div class="ks-feed" data-sort-mode="<?php echo ks_e($sortMode); ?>">
                    <?php if (empty($umumPosts)): ?>
                        <div class="ks-empty">
                            <?php if ($searchQuery !== ''): ?>
                                Tidak ada saran umum yang cocok dengan pencarian "<?php echo ks_e($searchQuery); ?>".
                            <?php else: ?>
                                Belum ada saran umum. Buat postingan baru untuk memulai diskusi!
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="ks-empty" id="ks-search-empty" hidden>Tidak ada postingan yang cocok dengan pencarianmu.</div>
                        <?php foreach ($umumPosts as $post): ?>
                            <?php
                            $pid = (string) ($post['id'] ?? '');
                            $comments = (!empty($post['comments']) && is_array($post['comments'])) ? $post['comments'] : [];
                            $commentCount = ks_count_comments($comments);
                            $isOwner = ks_is_post_owner($post, $voterHash);
                            ?>
                            <article class="ks-card ks-card-umum" id="post-<?php echo ks_e($pid); ?>">
                                <div class="ks-card-main">
                                    <div class="ks-card-meta">
                                        <span class="ks-author"><?php echo ks_e($post['author'] ?? 'Anonim'); ?></span>
                                        <span>&middot;</span>
                                        <time><?php echo ks_e(ks_format_time($post['created_at'] ?? '')); ?></time>
                                        <span>&middot;</span>
                                        <span><?php echo $commentCount; ?> komentar</span>
                                        <?php
                                        $editHistory = (!empty($post['edit_history']) && is_array($post['edit_history'])) ? $post['edit_history'] : [];
                                        ?>
                                        <?php if (!empty($editHistory)): ?>
                                            <?php
                                            $historyPayload = [
                                                'current' => [
                                                    'version' => count($editHistory) + 1,
                                                    'edited_at' => ks_format_time($post['updated_at'] ?? ($post['created_at'] ?? '')),
                                                    'author' => (string) ($post['author'] ?? 'Anonim'),
                                                    'title' => (string) ($post['title'] ?? ''),
                                                    'body' => (string) ($post['body'] ?? ''),
                                                    'doc_refs' => [],
                                                ],
                                                'revisions' => array_map(static function (array $rev): array {
                                                    return [
                                                        'version' => (int) ($rev['version'] ?? 1),
                                                        'edited_at' => ks_format_time($rev['edited_at'] ?? ''),
                                                        'author' => (string) ($rev['author'] ?? 'Anonim'),
                                                        'title' => (string) ($rev['title'] ?? ''),
                                                        'body' => (string) ($rev['body'] ?? ''),
                                                        'doc_refs' => [],
                                                    ];
                                                }, ks_reconstruct_edit_history($post)),
                                            ];
                                            ?>
                                            <button type="button" class="ks-edited-badge ks-history-btn" data-history-json="<?php echo ks_e(json_encode($historyPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'); ?>">(diedit &middot; <?php echo count($editHistory); ?> riwayat)</button>
                                        <?php elseif (!empty($post['updated_at'])): ?>
                                            <span class="ks-edited-badge">(diedit)</span>
                                        <?php endif; ?>
                                        <?php if (!empty($post['approved'])): ?>
                                            <span class="ks-approved-badge">&#10003; Disetujui &amp; Diterapkan</span>
                                        <?php endif; ?>
                                        <?php if ($isOwner): ?>
                                            <?php
                                            $editPayload = [
                                                'id' => $pid,
                                                'category' => 'umum',
                                                'author' => (string) ($post['author'] ?? ''),
                                                'title' => (string) ($post['title'] ?? ''),
                                                'body' => (string) ($post['body'] ?? ''),
                                                'doc_refs' => [],
                                            ];
                                            ?>
                                            <button type="button" class="ks-btn ks-edit-post-btn" data-post-id="<?php echo ks_e($pid); ?>" data-post-json="<?php echo ks_e(json_encode($editPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'); ?>">Edit</button>
                                            <button type="button" class="ks-btn ks-cancel-post-btn" data-post-id="<?php echo ks_e($pid); ?>">Batalkan</button>
                                        <?php endif; ?>
                                    </div>
                                    <?php if (!empty($post['approved']) && !empty($post['approved_note'])): ?>
                                        <div class="ks-approved-note">Catatan admin: <?php echo ks_e($post['approved_note']); ?></div>
                                    <?php endif; ?>
                                    <h2 class="ks-card-title"><?php echo ks_e($post['title'] ?? ''); ?></h2>
                                    <div class="ks-card-body"><?php echo nl2br(ks_e($post['body'] ?? '')); ?></div>

                                    <section class="ks-comments-section" aria-label="Komentar">
                                        <h3>Komentar (<?php echo $commentCount; ?>)</h3>
                                        <form class="ks-comment-form" data-ks-comment-form action="/faq/kotak-saran/umum" method="post">
                                            <input type="hidden" name="ks_csrf" value="<?php echo ks_e($csrfToken); ?>">
                                            <input type="hidden" name="action" value="add_comment">
                                            <input type="hidden" name="post_id" value="<?php echo ks_e($pid); ?>">
                                            <div class="ks-comment-inputs">
                                                <input type="text" name="author" maxlength="60" placeholder="Nama (opsional)">
                                                <input type="text" name="body" required minlength="2" maxlength="1500" placeholder="Tulis komentar untuk saran ini...">
                                                <button type="submit" class="ks-btn ks-btn-primary">Komentari</button>
                                            </div>
                                        </form>

                                        <div class="ks-comments-list">
                                            <?php if (empty($comments)): ?>
                                                <p class="ks-no-comments">Belum ada komentar. Jadilah yang pertama berkomentar.</p>
                                            <?php else: ?>
                                                <?php ks_render_comments($comments, $pid, $csrfToken); ?>
                                            <?php endif; ?>
                                        </div>
                                    </section>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <dialog class="ks-modal" id="ks-preview-modal" closedby="any" aria-labelledby="ks-preview-title">
        <div class="ks-modal-dialog">
            <div class="ks-modal-header">
                <div>
                    <h2 id="ks-preview-title">Preview Dokumen &amp; Sorotan</h2>
                    <p id="ks-preview-meta" class="ks-preview-meta"></p>
                </div>
                <div class="ks-modal-actions">
                    <a id="ks-preview-newtab" href="#" target="_blank" rel="noopener" class="ks-btn">Buka PDF</a>
                    <button type="button" id="ks-preview-close" class="ks-modal-close" aria-label="Tutup preview">&times;</button>
                </div>
            </div>
            <blockquote id="ks-preview-quote" class="ks-quote" hidden></blockquote>
            <div class="ks-preview-toolbar" id="ks-preview-toolbar" hidden>
                <div class="ks-pdf-nav">
                    <button type="button" id="ks-preview-prev" class="ks-btn">Sebelumnya</button>
                    <span id="ks-preview-page-info" class="ks-preview-page-info">Hal. 1 / 1</span>
                    <button type="button" id="ks-preview-next" class="ks-btn">Berikutnya</button>
                </div>
                <div id="ks-preview-hl-chips" class="ks-hl-chips"></div>
            </div>
            <div class="ks-modal-body">
                <div class="ks-pdf-stage" id="ks-preview-stage">
                    <canvas id="ks-preview-pdf-canvas"></canvas>
                    <canvas id="ks-preview-hl-canvas" class="ks-hl-overlay"></canvas>
                </div>
            </div>
        </div>
    </dialog>

    <dialog class="ks-modal" id="ks-history-modal" closedby="any" aria-labelledby="ks-history-title">
        <div class="ks-modal-dialog">
            <div class="ks-modal-header">
                <div>
                    <h2 id="ks-history-title">Riwayat Perubahan Postingan</h2>
                    <p class="ks-preview-meta">Seluruh versi yang pernah disimpan untuk postingan ini.</p>
                </div>
                <div class="ks-modal-actions">
                    <button type="button" id="ks-history-close" class="ks-modal-close" aria-label="Tutup riwayat">&times;</button>
                </div>
            </div>
            <div class="ks-modal-body">
                <div id="ks-history-list" class="ks-history-list"></div>
            </div>
        </div>
    </dialog>

    <script>
        window.__KS_CSRF__ = <?php echo json_encode($csrfToken); ?>;
    </script>
    <?php
    $mentoringBaseUrl = is_dir(__DIR__ . '/terpadu/mai/mentoring')
        ? '/terpadu/mai/mentoring'
        : '/terpadu/mentoring-agama-islam/kelola-kelompok-mentoring';
    ?>
    <script src="<?php echo htmlspecialchars($mentoringBaseUrl, ENT_QUOTES, 'UTF-8'); ?>/public/assets/js/searchable-select.js"></script>
    <?php require __DIR__ . '/components/kotak-saran-scripts.php'; ?>
    <?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
