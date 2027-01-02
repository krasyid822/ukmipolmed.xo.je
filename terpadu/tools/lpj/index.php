<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = lpj_require_auth(false);
$scope = $user['scope'];
$scopeLabel = lpj_scope_label($scope);
$draft = LpjDraftStore::loadDraft($scope);
$revisions = LpjDraftStore::listRevisions($scope);

$ukmiLoadingOverlayConfig = [
    'logoSrc' => '/terpadu/tools/loading-overlay-logo.svg',
    'logoAlt' => 'Logo Tool LPJ UKMI POLMED',
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="robots" content="noindex, nofollow">
  <meta name="csrf-token" content="<?php echo htmlspecialchars(ukmi_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
  <title>Penyusunan LPJ — <?php echo htmlspecialchars($scopeLabel, ENT_QUOTES, 'UTF-8'); ?></title>
  <script>
    (function () {
      try {
        var saved = localStorage.getItem('ukmi_theme');
        var theme = saved === 'light' || saved === 'dark'
          ? saved
          : (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
        document.documentElement.setAttribute('data-theme', theme);
      } catch (e) {}
    })();
  </script>
  <link rel="stylesheet" href="/terpadu/tools/lpj/assets/css/lpj.css?v=3">
  <?php require dirname(__DIR__, 3) . '/components/modal-ui.php'; ?>
</head>
<body>
  <?php require dirname(__DIR__, 3) . '/components/loading-overlay.php'; ?>
  <header class="lpj-topbar">
    <div class="lpj-topbar-left">
      <img src="/terpadu/tools/loading-overlay-logo.svg" alt="Logo LPJ" width="32" height="32">
      <div>
        <strong>Tool Penyusunan LPJ</strong>
        <div class="lpj-scope-pill"><?php echo htmlspecialchars($scopeLabel, ENT_QUOTES, 'UTF-8'); ?></div>
      </div>
    </div>
    <div class="lpj-topbar-actions">
      <div id="lpjPeersBar" class="lpj-peers-bar" aria-label="Kolaborator online"></div>
      <span id="lpjSyncBadge" class="lpj-sync-badge">Cache Server</span>
      <div class="ui-btn-group">
        <button type="button" class="lpj-btn lpj-btn-primary" id="lpjSaveBtn">Simpan Draf</button>
        <button type="button" class="lpj-btn" id="lpjSyncBtn" title="Sinkronkan draf ke Telegram Storage">Sync Telegram</button>
      </div>
      <div class="ui-btn-group">
        <a class="lpj-btn" href="/terpadu/tools/lpj/export?format=docx" download data-no-loading>DOCX</a>
        <a class="lpj-btn" href="/terpadu/tools/lpj/export?format=pdf" target="_blank" rel="noopener">PDF</a>
        <a class="lpj-btn" href="/terpadu/tools/lpj/export?format=diff_md" download data-no-loading title="Unduh progres diff dalam format Markdown">Diff</a>
      </div>
      <button type="button" class="lpj-btn" id="lpjThemeBtn" title="Ganti tema terang/gelap" aria-label="Ganti tema terang atau gelap">Tema</button>
      <a class="lpj-btn lpj-btn-ghost" href="/terpadu/tools/lpj/logout">Keluar</a>
    </div>
  </header>

  <nav class="lpj-tabs" role="tablist">
    <button type="button" class="active" data-tab="kop">Identitas & Kop</button>
    <button type="button" data-tab="bab1">BAB I</button>
    <button type="button" data-tab="bab2">BAB II (Progja)</button>
    <button type="button" data-tab="bab3">BAB III (Penutup)</button>
    <button type="button" data-tab="lampiran1">Lampiran 1 (Keuangan)</button>
    <button type="button" data-tab="lampiran2">Lampiran 2 (Media)</button>
    <button type="button" data-tab="revisi">Revisi & Diff</button>
  </nav>

  <main class="lpj-workspace" id="lpjWorkspace">
    <div id="lpjCursorLayer" class="lpj-cursor-layer" aria-hidden="true"></div>
    <section class="lpj-panel active" id="tab-kop"></section>
    <section class="lpj-panel" id="tab-bab1"></section>
    <section class="lpj-panel" id="tab-bab2"></section>
    <section class="lpj-panel" id="tab-bab3"></section>
    <section class="lpj-panel" id="tab-lampiran1"></section>
    <section class="lpj-panel" id="tab-lampiran2"></section>
    <section class="lpj-panel" id="tab-revisi"></section>
  </main>

  <script>
    window.__LPJ_INITIAL__ = <?php echo json_encode([
        'draft' => $draft,
        'revisions' => $revisions,
        'doc_key' => lpj_document_key($scope),
        'gender' => (string) ($scope['gender'] ?? 'semua'),
        'user' => ['username' => $user['username'], 'display_name' => $user['display_name'] ?? $user['username']],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
  </script>
  <script src="/terpadu/tools/lpj/assets/js/lpj.js?v=5"></script>
  <?php require dirname(__DIR__, 3) . '/components/bug-report-inject.php'; ?>
</body>
</html>
