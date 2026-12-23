<?php
/**
 * bug-report-inject.php — Menyisipkan script widget bug report sekali per request.
 */
if (!defined('UKMI_BUG_REPORT_INJECTED')) {
    define('UKMI_BUG_REPORT_INJECTED', true);
    $brVer = (int) @filemtime(__DIR__ . '/bug-report-widget.js');
    echo '<script defer src="/components/bug-report-widget.js?v=' . $brVer . '"></script>' . "\n";
}
