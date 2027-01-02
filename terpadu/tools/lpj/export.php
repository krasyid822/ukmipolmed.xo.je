<?php
/**
 * export.php — Endpoint ekspor DOCX, PDF (print-ready), dan Diff Progres.
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$user = lpj_require_auth(false);
$scope = $user['scope'];
$docKey = lpj_document_key($scope);
$format = strtolower(trim((string) ($_GET['format'] ?? 'pdf')));
$draft = LpjDraftStore::loadDraft($scope);
$baseName = 'LPJ_' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $docKey);

if ($format === 'docx') {
    $bin = LpjDocxExporter::buildBinary($draft);
    header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
    header('Content-Disposition: attachment; filename="' . $baseName . '.docx"');
    header('Content-Length: ' . strlen($bin));
    echo $bin;
    exit;
}

if ($format === 'pdf') {
    header('Content-Type: text/html; charset=UTF-8');
    echo LpjPdfExporter::renderHtml($draft);
    exit;
}

if ($format === 'diff_json' || $format === 'diff_md') {
    $from = trim((string) ($_GET['from'] ?? ''));
    $before = $from !== ''
        ? (LpjDraftStore::loadRevision($scope, $from) ?? LpjSchema::defaultDraft($scope))
        : LpjSchema::defaultDraft($scope);
    $diff = LpjDiffExporter::diff($before, $draft);
    if ($format === 'diff_json') {
        $out = (string) json_encode($diff, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $baseName . '.lpj-diff.json"');
        echo $out;
        exit;
    }
    $md = LpjDiffExporter::toMarkdown($diff);
    header('Content-Type: text/markdown; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $baseName . '.diff.md"');
    echo $md;
    exit;
}

ukmi_respond_error(400, false, [
    'headline' => 'Format Ekspor Tidak Valid',
    'message' => 'Pilih format yang tersedia: docx, pdf, diff_json, atau diff_md.',
]);
