<?php
if (!defined('UKMI_MODAL_UI')) {
    define('UKMI_MODAL_UI', true);
    $modalCssVer = (int) @filemtime(__DIR__ . '/modal-ui.css');
    $modalJsVer = (int) @filemtime(__DIR__ . '/modal-ui.js');
    echo '<link rel="stylesheet" href="/components/modal-ui.css?v=' . $modalCssVer . '">' . "\n";
    echo '<script defer src="/components/modal-ui.js?v=' . $modalJsVer . '"></script>' . "\n";
}
