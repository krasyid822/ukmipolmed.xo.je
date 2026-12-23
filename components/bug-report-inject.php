<?php
/**
 * bug-report-inject.php — Menyisipkan script widget bug report sekali per request.
 */
if (!defined('UKMI_BUG_REPORT_INJECTED')) {
    define('UKMI_BUG_REPORT_INJECTED', true);
    echo '<script defer src="/components/bug-report-widget.js?v=30"></script>' . "\n";
}
