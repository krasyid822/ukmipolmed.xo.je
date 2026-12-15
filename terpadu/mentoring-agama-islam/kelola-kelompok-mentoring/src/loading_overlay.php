<?php
/**
 * src/loading_overlay.php — Komponen Loading Overlay
 * Menggunakan komponen bersama components/loading-overlay.php dengan logo Mentoring MAI.
 */
$assetBase = mentoring_base_path(dirname(__DIR__));
$ukmiLoadingOverlayConfig = [
    'gifSrc' => $assetBase . 'public/assets/img/palestine.gif?v=2',
    'logoSrc' => $assetBase . 'public/assets/img/favicon.jpeg?v=2',
    'logoWebpSrc' => $assetBase . 'public/assets/img/favicon.webp?v=2',
    'logoAlt' => 'Logo Mentoring MAI',
    'minVisible' => 420,
    'cssHref' => '/components/loading-overlay.css',
    'statusCheckUrl' => $assetBase . 'api?action=storage_status',
];
require_once dirname(__DIR__, 4) . '/components/loading-overlay.php';
