<?php
require_once __DIR__ . '/store.php';
require_once __DIR__ . '/assessments_store.php';
// assessments_helper.php — store pretest/posttest (terpusat di S3 via assessments_store.php).

function assessments_load()
{
    return assessments_store_read_all();
}

function assessments_save($data)
{
    return assessments_store_write_full($data);
}

function assessments_for_post($slug)
{
    $out = [];
    foreach (assessments_store_index_read() as $a) {
        if ((string) ($a['post_slug'] ?? '') === (string) $slug) $out[] = $a;
    }
    return $out;
}

function assessments_by_author($aid)
{
    $out = [];
    foreach (assessments_store_index_read() as $a) {
        if ((string) ($a['author_id'] ?? '') === (string) $aid) $out[] = $a;
    }
    return $out;
}

function assessment_find($id)
{
    return assessments_store_read_one($id);
}

function assessments_update($id, $mutator)
{
    $a = assessments_store_read_one($id);
    if (!is_array($a)) return false;
    $updated = $mutator($a);
    if (!is_array($updated)) return false;
    return assessments_store_write_one($updated);
}
