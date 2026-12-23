<?php
require_once __DIR__ . '/security_helper.php';
require_once __DIR__ . '/authors_helper.php';

$u = isset($_GET['u']) ? trim((string) $_GET['u']) : '';
$isAdmin = (strcasecmp($u, 'admin') === 0 || $u === '');

$configPath = __DIR__ . '/data.json';
$config = store_read_json($configPath);
if (!is_array($config)) $config = [];
$yelYel = (string) ($config['yel_yel'] ?? '');
$all = (!empty($config['posts']) && is_array($config['posts'])) ? $config['posts'] : [];

if ($isAdmin) {
    $author = author_display('', $yelYel);
    $uid = '';
} else {
    $a = authors_find_by_username($u);
    if (!$a) {
        if (function_exists('ukmi_respond_error')) {
            ukmi_respond_error(404, false, [
                'headline' => 'Profil Penulis Tidak Ditemukan',
                'message' => 'Penulis yang kamu cari tidak terdaftar (404)',
                'subdesc' => 'Kembali ke daftar artikel Blog UKMI POLMED untuk menemukan tulisan lainnya.',
                'actions' => [
                    ['label' => '← Jelajahi Blog', 'href' => '/blog', 'style' => 'primary'],
                    ['label' => 'Beranda', 'href' => '/', 'style' => 'secondary'],
                ],
            ]);
        }
        http_response_code(404);
        $author = null;
        $uid = '';
    } else {
        $author = author_display($a['id'] ?? '', $yelYel);
        $uid = (string) ($a['id'] ?? '');
    }
}

$posts = [];
if ($author !== null) {
    if ($isAdmin) {
        foreach ($all as $p) {
            if (trim((string) ($p['author_id'] ?? '')) === '' && empty($p['archived'])) $posts[] = $p;
        }
    } else {
        foreach ($all as $p) {
            if ($uid !== '' && trim((string) ($p['author_id'] ?? '')) === $uid && empty($p['archived'])) $posts[] = $p;
        }
    }
    usort($posts, fn($x, $y) => (strtotime((string) ($y['created_at'] ?? '')) ?: 0) <=> (strtotime((string) ($x['created_at'] ?? '')) ?: 0));
}

$appstoreApps = [];
if ($author !== null && is_file(__DIR__ . '/terpadu/data-gateway.php') && is_dir(__DIR__ . '/terpadu/tools/appstore')) {
    require_once __DIR__ . '/terpadu/data-gateway.php';
    try {
        $s3Cfg = function_exists('ukmi_s3_config') ? (array) ukmi_s3_config() : [];
        $gw = \Terpadu\DataGateway::fromDirectory(__DIR__ . '/terpadu/tools/appstore', $s3Cfg);
        $rawApps = $gw->getObject('apps.json');
        if (is_string($rawApps) && $rawApps !== '') {
            $decodedApps = json_decode($rawApps, true);
            $allApps = [];
            if (is_array($decodedApps)) {
                if (isset($decodedApps['apps']) && is_array($decodedApps['apps'])) {
                    $allApps = $decodedApps['apps'];
                } elseif (array_is_list($decodedApps)) {
                    $allApps = $decodedApps;
                }
            }
            foreach ($allApps as $appItem) {
                if (!is_array($appItem)) continue;
                $appOwnerId = (string) ($appItem['owner_id'] ?? '');
                $appOwnerUser = (string) ($appItem['owner_username'] ?? '');
                $matches = $isAdmin
                    ? ($appOwnerId === 'ukmi-admin' || $appOwnerId === 'admin' || strcasecmp($appOwnerUser, 'admin') === 0)
                    : (($uid !== '' && $appOwnerId === $uid) || ($u !== '' && strcasecmp($appOwnerUser, $u) === 0));
                if ($matches) {
                    $appstoreApps[] = $appItem;
                }
            }
            usort($appstoreApps, static fn(array $a, array $b): int => strcmp((string) ($b['updated_at'] ?? ''), (string) ($a['updated_at'] ?? '')));
        }
    } catch (\Throwable $e) {
        $appstoreApps = [];
    }
}

$requestedTab = strtolower(trim((string) ($_GET['tab'] ?? '')));
if ($requestedTab === 'appstore' || $requestedTab === 'tulisan') {
    $activeTab = $requestedTab;
} else {
    $activeTab = (empty($posts) && !empty($appstoreApps)) ? 'appstore' : 'tulisan';
}

$host = preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'ukmipolmed.my.id'));
$base = (PHP_SAPI === 'cli-server') ? ((ukmi_is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost:8000')) : 'https://ukmipolmed.my.id';
$canonicalUrl = $base . ($isAdmin ? '/penulis/admin' : '/penulis/' . rawurlencode($u));
$title = $author ? ($author['pen_name'] . ' – Penulis Blog UKMI POLMED') : 'Penulis tidak ditemukan';
$metaDesc = $author
    ? (trim((string) ($author['bio'] ?? '')) !== ''
        ? mb_substr(preg_replace('/\s+/u', ' ', trim((string) $author['bio'])), 0, 155, 'UTF-8')
        : 'Profil dan daftar tulisan ' . $author['pen_name'] . ' di Blog UKMI Politeknik Negeri Medan.')
    : 'Profil penulis tidak tersedia.';
$metaRobots = ($author && (!empty($posts) || !empty($appstoreApps))) ? 'index, follow' : 'noindex, follow';
$metaImage = $author ? $author['avatar'] : '/logo-ukmi.png';
$absMetaImage = (strpos($metaImage, 'http') === 0) ? $metaImage : ($base . $metaImage);
?><!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?></title>
<meta name="description" content="<?php echo htmlspecialchars($metaDesc, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="robots" content="<?php echo $metaRobots; ?>">
<?php if ($author !== null): ?>
<link rel="canonical" href="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="alternate" hreflang="id" href="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
<link rel="alternate" hreflang="x-default" href="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
<?php endif; ?>
<meta property="og:locale" content="id_ID">
<meta property="og:site_name" content="UKMI POLMED">
<meta property="og:title" content="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>">
<meta property="og:description" content="<?php echo htmlspecialchars($metaDesc, ENT_QUOTES, 'UTF-8'); ?>">
<meta property="og:type" content="profile">
<meta property="og:url" content="<?php echo htmlspecialchars($canonicalUrl, ENT_QUOTES, 'UTF-8'); ?>">
<meta property="og:image" content="<?php echo htmlspecialchars($absMetaImage, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?php echo htmlspecialchars($title, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="twitter:description" content="<?php echo htmlspecialchars($metaDesc, ENT_QUOTES, 'UTF-8'); ?>">
<meta name="twitter:image" content="<?php echo htmlspecialchars($absMetaImage, ENT_QUOTES, 'UTF-8'); ?>">
<?php if ($author !== null): ?>
<script type="application/ld+json"><?php echo json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'ProfilePage',
    'mainEntity' => [
        '@type' => 'Person',
        'name' => $author['pen_name'],
        'description' => $metaDesc,
        'image' => $absMetaImage,
        'url' => $canonicalUrl,
        'sameAs' => array_values(array_filter((array) ($author['socials'] ?? []), fn($s) => preg_match('#^https?://#i', (string) $s))),
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_PRETTY_PRINT); ?></script>
<script type="application/ld+json"><?php echo json_encode([
    '@context' => 'https://schema.org',
    '@type' => 'BreadcrumbList',
    'itemListElement' => [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => $base . '/'],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $base . '/blog'],
        ['@type' => 'ListItem', 'position' => 3, 'name' => $author['pen_name'], 'item' => $canonicalUrl],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_PRETTY_PRINT); ?></script>
<?php endif; ?>
<link rel="icon" type="image/png" href="/logo-ukmi.png">
<link rel="stylesheet" href="/style.css?v=<?php echo (int) @filemtime(__DIR__ . '/style.css'); ?>">
</head>
<body class="page-penulis">
<?php require __DIR__ . '/components/loading-overlay.php'; ?>
<div class="wrap">
  <div class="top"><a href="/">← Beranda</a><span style="color:var(--muted)">·</span><a href="/blog">Blog</a></div>
  <?php if ($author === null): ?>
    <div class="card"><h1>Penulis tidak ditemukan</h1><p class="bio">Profil penulis tidak tersedia.</p></div>
  <?php else: ?>
    <div class="card">
      <div class="profile">
        <img class="avatar" src="<?php echo htmlspecialchars($author['avatar'], ENT_QUOTES, 'UTF-8'); ?>" alt="Avatar <?php echo htmlspecialchars($author['pen_name'], ENT_QUOTES, 'UTF-8'); ?>" width="72" height="72" decoding="async">
        <div>
          <h1><?php echo htmlspecialchars($author['pen_name'], ENT_QUOTES, 'UTF-8'); ?></h1>
          <?php if (($author['bio'] ?? '') !== ''): ?><p class="bio"><?php echo nl2br(htmlspecialchars($author['bio'], ENT_QUOTES, 'UTF-8')); ?></p><?php endif; ?>
          <?php if (!empty($author['socials'])): ?>
            <div class="social" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:10px;">
              <?php foreach ($author['socials'] as $s): if (!preg_match('#^https?://#i', (string) $s)) continue; $pf = social_platform($s); ?>
                <a href="<?php echo htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener nofollow" title="<?php echo htmlspecialchars($pf, ENT_QUOTES, 'UTF-8'); ?>" aria-label="<?php echo htmlspecialchars($pf, ENT_QUOTES, 'UTF-8'); ?>" style="display:inline-flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:9px;border:1px solid var(--stroke);color:var(--text);text-decoration:none;">
                  <?php echo social_icon_svg($pf); ?>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </div>
    <div class="profile-tabs" role="tablist" aria-label="Konten Publik">
      <a href="?tab=tulisan" role="tab" id="tab-tulisan" aria-controls="panel-tulisan" aria-selected="<?php echo $activeTab === 'tulisan' ? 'true' : 'false'; ?>" class="profile-tab<?php echo $activeTab === 'tulisan' ? ' is-active' : ''; ?>" data-tab="tulisan">
        Tulisan (<?php echo count($posts); ?>)
      </a>
      <a href="?tab=appstore" role="tab" id="tab-appstore" aria-controls="panel-appstore" aria-selected="<?php echo $activeTab === 'appstore' ? 'true' : 'false'; ?>" class="profile-tab<?php echo $activeTab === 'appstore' ? ' is-active' : ''; ?>" data-tab="appstore">
        AppStore (<?php echo count($appstoreApps); ?>)
      </a>
    </div>

    <div id="panel-tulisan" role="tabpanel" aria-labelledby="tab-tulisan" class="posts"<?php echo $activeTab !== 'tulisan' ? ' hidden' : ''; ?>>
      <?php if (empty($posts)): ?>
        <p class="empty">Belum ada tulisan.</p>
      <?php else: foreach ($posts as $p): ?>
        <a class="pcard" href="/blog/<?php echo rawurlencode((string) ($p['slug'] ?? '')); ?>">
          <h3><?php echo htmlspecialchars((string) ($p['title'] ?? 'Tanpa judul'), ENT_QUOTES, 'UTF-8'); ?></h3>
          <div class="m"><?php echo htmlspecialchars((string) (($p['created_at'] ?? '') ?: '-'), ENT_QUOTES, 'UTF-8'); ?></div>
        </a>
      <?php endforeach; endif; ?>
    </div>

    <div id="panel-appstore" role="tabpanel" aria-labelledby="tab-appstore" class="posts"<?php echo $activeTab !== 'appstore' ? ' hidden' : ''; ?>>
      <?php if (empty($appstoreApps)): ?>
        <p class="empty">Belum ada aplikasi di AppStore.</p>
      <?php else: foreach ($appstoreApps as $app):
        $appSlug = (string) ($app['slug'] ?? '');
        $appLogoKey = (string) ($app['logo_key'] ?? '');
        $appLogoSrc = '/terpadu/tools/appstore/asset?type=logo&key=' . rawurlencode($appLogoKey);
        $appUrl = '/terpadu/tools/appstore/app/' . rawurlencode($appSlug);
        $appOs = strtoupper((string) ($app['os'] ?? ''));
        $appVer = (string) ($app['version'] ?? '1.0');
        $appRating = number_format((float) ($app['rating_avg'] ?? 0), 1);
        $appRatingCount = (int) ($app['rating_count'] ?? 0);
        $appUpdated = substr((string) ($app['updated_at'] ?? ''), 0, 10);
      ?>
        <a class="pcard app-pcard" href="<?php echo htmlspecialchars($appUrl, ENT_QUOTES, 'UTF-8'); ?>">
          <?php if ($appLogoKey !== ''): ?>
            <img class="app-pcard__logo" src="<?php echo htmlspecialchars($appLogoSrc, ENT_QUOTES, 'UTF-8'); ?>" alt="Logo <?php echo htmlspecialchars((string) ($app['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" width="48" height="48" loading="lazy">
          <?php endif; ?>
          <div class="app-pcard__body">
            <h3><?php echo htmlspecialchars((string) ($app['name'] ?? 'Tanpa nama'), ENT_QUOTES, 'UTF-8'); ?></h3>
            <?php if (!empty($app['short_desc'])): ?>
              <p class="app-pcard__desc"><?php echo htmlspecialchars((string) $app['short_desc'], ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <div class="m">
              <?php echo htmlspecialchars($appOs, ENT_QUOTES, 'UTF-8'); ?> &bull; <?php echo htmlspecialchars($appVer, ENT_QUOTES, 'UTF-8'); ?>
              &bull; &#9733; <?php echo $appRating; ?> (<?php echo $appRatingCount; ?>)
              <?php if ($appUpdated !== ''): ?>&bull; <?php echo htmlspecialchars($appUpdated, ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
            </div>
          </div>
        </a>
      <?php endforeach; endif; ?>
    </div>

    <script>
    (function () {
      var tabs = document.querySelectorAll('.profile-tab[data-tab]');
      var panels = {
        tulisan: document.getElementById('panel-tulisan'),
        appstore: document.getElementById('panel-appstore')
      };
      if (!tabs.length) return;
      tabs.forEach(function (tab) {
        tab.addEventListener('click', function (e) {
          e.preventDefault();
          var target = tab.getAttribute('data-tab');
          tabs.forEach(function (t) {
            var active = t.getAttribute('data-tab') === target;
            t.classList.toggle('is-active', active);
            t.setAttribute('aria-selected', active ? 'true' : 'false');
          });
          Object.keys(panels).forEach(function (key) {
            if (panels[key]) panels[key].hidden = (key !== target);
          });
          if (window.history && window.history.replaceState) {
            var url = new URL(window.location.href);
            url.searchParams.set('tab', target);
            window.history.replaceState(null, '', url.toString());
          }
        });
      });
    })();
    </script>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/components/bug-report-inject.php'; ?>
</body>
</html>
