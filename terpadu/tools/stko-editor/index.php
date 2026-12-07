<?php
declare(strict_types=1);

require_once __DIR__ . '/storage.php';

$requestedFile = (string)($_GET['file'] ?? STKO_DEFAULT_FILE);
try {
    $activeFile = stko_validate_filename($requestedFile);
} catch (InvalidArgumentException) {
    $activeFile = STKO_DEFAULT_FILE;
}

$loadingOverlayPath = dirname(__DIR__, 3) . '/components/loading-overlay.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>STKO Visual Diagram Editor — ISO A4 Landscape</title>
    <link rel="stylesheet" href="assets/css/style.css?v=16">
    <script src="https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/svg2pdf.js@2.2.4/dist/svg2pdf.umd.min.js" defer></script>
    <script src="https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.min.js" defer></script>
    <script src="/components/bug-report-widget.js" defer></script>
</head>
<body data-active-file="<?= htmlspecialchars($activeFile, ENT_QUOTES, 'UTF-8') ?>">
<?php if (is_file($loadingOverlayPath)) { require_once $loadingOverlayPath; } ?>

    <header class="stko-toolbar" role="toolbar" aria-label="Alat Editor STKO">
        <div class="toolbar-brand">
            <span class="brand-badge">STKO</span>
            <div class="brand-meta">
                <strong>Editor Diagram Tata Kelola</strong>
                <span class="file-pill" id="active-file-label"><?= htmlspecialchars($activeFile, ENT_QUOTES, 'UTF-8') ?></span>
            </div>
        </div>

        <div class="toolbar-actions">
            <span class="save-status" id="save-status" data-state="idle">Memuat...</span>

            <div class="btn-group">
                <button type="button" class="btn btn-secondary btn-icon" id="btn-undo" title="Urungkan (Ctrl+Z)" aria-label="Urungkan" disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M9 14L4 9l5-5"/>
                        <path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5v0a5.5 5.5 0 0 1-5.5 5.5H11"/>
                    </svg>
                </button>
                <button type="button" class="btn btn-secondary btn-icon" id="btn-redo" title="Ulangi (Ctrl+Shift+Z)" aria-label="Ulangi" disabled>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M15 14l5-5-5-5"/>
                        <path d="M20 9H9.5A5.5 5.5 0 0 0 4 14.5v0A5.5 5.5 0 0 0 9.5 20H13"/>
                    </svg>
                </button>
            </div>

            <div class="btn-group">
                <div class="dropdown" id="import-dropdown">
                    <button type="button" class="btn btn-secondary" id="btn-import-toggle" aria-haspopup="true" aria-expanded="false">Impor &#9662;</button>
                    <div class="dropdown-menu hidden" id="import-dropdown-menu" role="menu">
                        <button type="button" class="dropdown-item" id="btn-import-mermaid" role="menuitem">Impor Mermaid (.mmd / Teks)</button>
                        <button type="button" class="dropdown-item" id="btn-import-pdf" role="menuitem">Impor PDF</button>
                    </div>
                </div>
                <button type="button" class="btn btn-accent" id="btn-export-pdf">Ekspor PDF</button>
            </div>
        </div>
    </header>

    <main class="stko-workspace">
        <section class="stko-stage" aria-label="Kanvas ISO A4 Landscape">
            <div class="stage-info-bar">
                <span>Format Kertas Terkunci: <strong>ISO A4 Landscape (297mm × 210mm)</strong></span>
                <span class="stage-zoom-info">Ukuran Diagram: <button type="button" id="btn-zoom-reset" class="zoom-reset-btn" title="Klik atau tekan Shift+0 untuk reset">100%</button> · Geser bebas per kotak · <code>Shift</code> + <code>+</code>/<code>-</code></span>
                <span id="page-count-label">1 Halaman</span>
            </div>
            <div class="canvas-pages" id="canvas-pages"></div>
        </section>
    </main>

    <!-- Context Menu Langsung pada Objek Jabatan -->
    <div class="node-context-menu hidden" id="node-context-menu" role="menu" aria-label="Aksi Jabatan">
        <div class="node-menu-header">
            <strong id="node-menu-title">Jabatan</strong>
            <span class="level-badge" id="node-menu-level">Level 0</span>
        </div>
        <button type="button" class="node-menu-item" data-action="edit" role="menuitem">Edit Jabatan &amp; Pejabat</button>
        <button type="button" class="node-menu-item" data-action="change-level" role="menuitem">Ubah Level</button>
        <button type="button" class="node-menu-item" data-action="add-child" role="menuitem">+ Tambah Bawahan (Komando)</button>
        <button type="button" class="node-menu-item" data-action="coord" role="menuitem">+ Tambah Koordinasi (Setara)</button>
        <button type="button" class="node-menu-item" data-action="link-cmd" role="menuitem">Hubungkan Komando (Objek Ada)</button>
        <button type="button" class="node-menu-item" data-action="link-coord" role="menuitem">Hubungkan Koordinasi (Objek Ada)</button>
        <div class="node-menu-divider"></div>
        <button type="button" class="node-menu-item node-menu-danger" data-action="delete" role="menuitem">Hapus Jabatan</button>
    </div>

    <!-- Hidden file inputs untuk impor -->
    <input type="file" id="file-import-mmd" accept=".mmd,.txt,text/plain" class="hidden">
    <input type="file" id="file-import-pdf" accept=".pdf,application/pdf" class="hidden">

    <!-- Modal UI Terpusat (Pengganti alert/confirm/prompt) -->
    <div class="modal-overlay hidden" id="stko-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="stko-modal-title">
        <div class="modal" id="stko-modal">
            <div class="modal-header">
                <h3 id="stko-modal-title">Judul Modal</h3>
                <button type="button" class="modal-close" id="stko-modal-close" aria-label="Tutup">&times;</button>
            </div>
            <div class="modal-body" id="stko-modal-body"></div>
            <div class="modal-footer" id="stko-modal-footer"></div>
        </div>
    </div>

    <script type="module" src="assets/js/app.js?v=16"></script>
</body>
</html>
