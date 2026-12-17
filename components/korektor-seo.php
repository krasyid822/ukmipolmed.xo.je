<?php
require_once __DIR__ . '/../seo_corrector_helper.php';

if (($adminComponentMode ?? '') === 'handle') {
    if ($loggedIn && isset($_POST['seo_site_quick_fix'])) {
        $fixType = trim((string) ($_POST['fix_type'] ?? ''));
        $fixIdx = (int) ($_POST['fix_index'] ?? -1);
        $fixVal = trim((string) ($_POST['fix_value'] ?? ''));
        if ($fixType === 'hero_alt' && isset($config['hero_cards'][$fixIdx]) && is_array($config['hero_cards'][$fixIdx])) {
            if ($fixVal === '') {
                $error = 'Alt text hero card tidak boleh kosong.';
            } else {
                $config['hero_cards'][$fixIdx]['alt'] = $fixVal;
                $encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
                    $error = 'Gagal menyimpan alt text hero card.';
                } else {
                    $message = 'Alt text Hero card #' . ($fixIdx + 1) . ' diperbarui.';
                    appendLog($config, $configPath, 'seo-site-fix', $maxLogs, $archiveLimitDays);
                }
            }
        } elseif ($fixType === 'agenda_start_date' && isset($config['agendas'][$fixIdx]) && is_array($config['agendas'][$fixIdx])) {
            if ($fixVal === '') {
                $error = 'Tanggal mulai agenda tidak boleh kosong.';
            } else {
                $ts = strtotime($fixVal);
                $config['agendas'][$fixIdx]['start_date'] = $ts ? date('c', $ts) : $fixVal;
                $encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
                    $error = 'Gagal menyimpan tanggal mulai agenda.';
                } else {
                    $message = 'Tanggal mulai Agenda #' . ($fixIdx + 1) . ' diperbarui.';
                    appendLog($config, $configPath, 'seo-site-fix', $maxLogs, $archiveLimitDays);
                }
            }
        }
    }

    if ($loggedIn && isset($_POST['seo_autofix_safe'])) {
        $res = seo_corrector_autofix_safe($configPath, $config);
        if (!empty($res['ok'])) {
            if (!empty($res['changed'])) {
                $archCount = count($res['archived_slugs'] ?? []);
                $h1Count = count($res['fixed_h1'] ?? []);
                $altCount = count($res['fixed_alt'] ?? []);
                $cleanCount = count($res['cleaned_text'] ?? []);
                $sumCount = count($res['fixed_summaries'] ?? []);
                $updCount = count($res['fixed_updated_at'] ?? []);
                $message = "Auto-Fix Holistic SEO selesai: {$archCount} arsip, {$h1Count} H1->H2, {$altCount} alt gambar, {$cleanCount} teks dibersihkan, {$sumCount} summary, {$updCount} updated_at.";
                appendLog($config, $configPath, 'seo-autofix-safe', $maxLogs, $archiveLimitDays);
            } else {
                $message = 'Auto-Fix Holistic SEO: tidak ada masalah P0/summary yang perlu diperbaiki.';
            }
        } else {
            $error = $res['error'] ?? 'Gagal menjalankan Auto-Fix Holistic SEO.';
        }
    }

    if ($loggedIn && isset($_POST['seo_ai_manual_submit'])) {
        $targetSlug = trim((string) ($_POST['seo_ai_slug'] ?? ''));
        $rawResp = (string) ($_POST['seo_ai_raw_response'] ?? '');
        $allPosts = (!empty($config['posts']) && is_array($config['posts'])) ? $config['posts'] : [];
        if (function_exists('data_store_is_sharded') && data_store_is_sharded()) {
            $__fullAi = data_store_read_all();
            if (is_array($__fullAi['posts'] ?? null)) {
                $allPosts = $__fullAi['posts'];
            }
        }
        $targetPost = null;
        foreach ($allPosts as $p) {
            if (is_array($p) && ($p['slug'] ?? '') === $targetSlug) {
                $targetPost = $p;
                break;
            }
        }
        if ($targetPost === null && function_exists('data_store_is_sharded') && data_store_is_sharded()) {
            $targetPost = data_store_post_read($targetSlug, true);
        }
        if (is_array($targetPost)) {
            $aiRes = seo_corrector_parse_manual_ai_response($rawResp, $targetPost);
            if (!empty($aiRes['ok'])) {
                $GLOBALS['__seoAiLastResult'] = ['slug' => $targetSlug, 'res' => $aiRes];
                $message = 'Respon AI untuk /blog/' . $targetSlug . ' berhasil divalidasi dan siap diterapkan.';
            } else {
                $error = $aiRes['error'] ?? 'Respon AI tidak valid.';
            }
        } else {
            $error = 'Artikel tidak ditemukan untuk analisis AI.';
        }
    }

    if ($loggedIn && !empty($_POST['seo_ai_apply_slug'])) {
        $applySlug = trim((string) $_POST['seo_ai_apply_slug']);
        $applyMode = trim((string) ($_POST['seo_ai_apply_mode'] ?? ''));
        $applyRes = seo_corrector_apply_ai_fix($configPath, $config, $applySlug, [
            'mode' => $applyMode,
            'title' => (string) ($_POST['ai_title'] ?? ''),
            'summary' => (string) ($_POST['ai_summary'] ?? ''),
            'body' => (string) ($_POST['ai_body'] ?? ''),
        ]);
        if (!empty($applyRes['ok'])) {
            appendLog($config, $configPath, 'seo-ai-' . $applyMode . ':' . $applySlug, $maxLogs, $archiveLimitDays);
            $message = 'Perubahan AI (' . $applyMode . ') berhasil diterapkan ke /blog/' . $applySlug . '.';
        } else {
            $error = $applyRes['error'] ?? 'Gagal menerapkan perubahan AI.';
        }
    }
    return;
}

$__seoPosts = (!empty($config['posts']) && is_array($config['posts'])) ? $config['posts'] : [];
if (function_exists('data_store_is_sharded') && data_store_is_sharded()) {
    $__full = data_store_read_all();
    if (is_array($__full['posts'] ?? null)) {
        $__seoPosts = $__full['posts'];
    }
}
$__seoAudit = seo_corrector_audit_site($config, $__seoPosts);
$__seoManualNotes = seo_corrector_load_manual_notes();
$__aiLast = $GLOBALS['__seoAiLastResult'] ?? null;
$__seoPromptsMap = [];
foreach ($__seoPosts as $__sp) {
    if (!is_array($__sp) || !empty($__sp['archived'])) continue;
    $__spSlug = trim((string) ($__sp['slug'] ?? ''));
    if ($__spSlug !== '') {
        $__seoPromptsMap[$__spSlug] = seo_corrector_build_ai_prompt($__sp, $__seoPosts);
    }
}
?>
<section class="card" id="korektor-seo">
    <div style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
        <div>
            <h2 style="margin:0 0 4px;">Korektor Holistic SEO Otomatis</h2>
            <p class="muted" style="margin:0;font-size:13px;">
                Skor rata-rata: <strong><?php echo (int) $__seoAudit['avg_score']; ?>/100</strong> ·
                P0: <strong><?php echo (int) $__seoAudit['p0_count']; ?></strong> ·
                P1: <strong><?php echo (int) $__seoAudit['p1_count']; ?></strong>
            </p>
        </div>
        <form method="post" style="margin:0;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(ukmi_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
            <button type="submit" name="seo_autofix_safe" value="1" class="btn" title="Perbaiki otomatis H1 ke H2, alt gambar kosong, ringkasan kosong, format teks, timestamp, dan arsip P0 tanpa mengubah makna tulisan">Perbaiki SEO Otomatis</button>
        </form>
    </div>

    <?php if (!empty($__seoAudit['site_issues'])): ?>
        <div style="margin-top:12px;padding:10px 12px;border-radius:10px;border:1px solid rgba(251,191,36,.35);background:rgba(251,191,36,.08);font-size:13px;">
            <strong>Audit Elemen Situs Non-Blog:</strong>
            <div class="stack-sm" style="margin-top:8px; gap:6px;">
                <?php foreach ($__seoAudit['site_issues'] as $si):
                    $siType = (string) ($si['type'] ?? '');
                    $siIdx = isset($si['index']) ? (int) $si['index'] : -1;
                    $siTitle = (string) ($si['title'] ?? '');
                ?>
                    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; padding:6px 8px; border-radius:8px; background:rgba(0,0,0,0.12);">
                        <span>[<?php echo htmlspecialchars($si['level'], ENT_QUOTES, 'UTF-8'); ?>] <?php echo htmlspecialchars($si['msg'], ENT_QUOTES, 'UTF-8'); ?></span>
                        <div class="cred-actions">
                            <?php if ($siType === 'hero_card' && $siIdx >= 0): ?>
                                <button type="button" class="btn-secondary cred-page-btn seo-site-fix-btn" data-fix-type="hero_alt" data-fix-index="<?php echo $siIdx; ?>" data-fix-label="<?php echo htmlspecialchars($siTitle, ENT_QUOTES, 'UTF-8'); ?>">Isi Alt</button>
                            <?php elseif ($siType === 'agenda' && $siIdx >= 0): ?>
                                <button type="button" class="btn-secondary cred-page-btn seo-site-fix-btn" data-fix-type="agenda_start_date" data-fix-index="<?php echo $siIdx; ?>" data-fix-label="<?php echo htmlspecialchars('Agenda #' . ($siIdx + 1) . ' (' . $siTitle . ')', ENT_QUOTES, 'UTF-8'); ?>">Isi Tanggal</button>
                            <?php elseif ($siType === 'faq'): ?>
                                <button type="button" class="btn-secondary cred-page-btn seo-jump-faq-btn">Tambah FAQ</button>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="cred-toolbar">
        <input type="search" id="seo_audit_search" placeholder="Cari judul, slug, skor, atau temuan SEO..." aria-label="Cari hasil audit SEO">
        <label class="cred-per-page" for="seo_audit_per_page">
            <span>Tampilkan</span>
            <select id="seo_audit_per_page">
                <option value="5">5</option>
                <option value="10" selected>10</option>
                <option value="25">25</option>
                <option value="50">50</option>
            </select>
            <span>baris</span>
        </label>
    </div>

    <div class="cred-table-wrap">
        <table class="cred-table" id="seo_audit_table">
            <thead>
                <tr>
                    <th style="width:44px;">#</th>
                    <th>Artikel</th>
                    <th>Skor</th>
                    <th>Temuan</th>
                    <th>Aksi AI</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($__seoAudit['posts'] as $idx => $row):
                    $seoSearch = strtolower(($row['title'] ?? '') . ' ' . ($row['slug'] ?? '') . ' ' . (int) ($row['score'] ?? 0));
                ?>
                <tr class="cred-data-row" data-search="<?php echo htmlspecialchars($seoSearch, ENT_QUOTES, 'UTF-8'); ?>">
                    <td class="cred-row-num muted-text"><?php echo $idx + 1; ?></td>
                    <td>
                        <strong><?php echo htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8'); ?></strong><br>
                        <small class="muted">/blog/<?php echo htmlspecialchars($row['slug'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo (int) $row['word_count']; ?> kata)</small>
                    </td>
                    <td><span class="cred-badge <?php echo ((int) $row['score'] >= 80) ? 'cred-badge--active' : (((int) $row['score'] >= 60) ? 'cred-badge--warn' : 'cred-badge--muted'); ?>"><?php echo (int) $row['score']; ?></span></td>
                    <td>
                        <?php if (empty($row['issues'])): ?>
                            <span class="cred-badge cred-badge--active">Optimal</span>
                        <?php else: foreach ($row['issues'] as $iss): ?>
                            <div>[<?php echo htmlspecialchars($iss['level'], ENT_QUOTES, 'UTF-8'); ?>] <?php echo htmlspecialchars($iss['msg'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <?php endforeach; endif; ?>
                        <?php $__rowManualItems = $__seoManualNotes[$row['slug']]['items'] ?? []; ?>
                        <?php if (!empty($__rowManualItems)): ?>
                            <div style="margin-top:6px; padding:6px 8px; border-radius:8px; border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.10); font-size:12px;">
                                <strong style="color:#fcd34d;">Catatan Manual E-E-A-T:</strong>
                                <ul style="margin:4px 0 0; padding-left:16px;">
                                    <?php foreach ($__rowManualItems as $__mi): ?>
                                        <li><?php echo htmlspecialchars((string) $__mi, ENT_QUOTES, 'UTF-8'); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td>
                        <div class="cred-actions">
                            <button type="button" class="btn-secondary cred-page-btn seo-ai-prompt-btn" data-slug="<?php echo htmlspecialchars($row['slug'], ENT_QUOTES, 'UTF-8'); ?>" data-title="<?php echo htmlspecialchars($row['title'], ENT_QUOTES, 'UTF-8'); ?>">Analisis AI</button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                <tr id="seo_audit_empty" style="display:none;">
                    <td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada artikel yang cocok dengan pencarian.</td>
                </tr>
            </tbody>
        </table>
    </div>
    <div id="seo_audit_pagination" class="cred-pagination">
        <span class="muted-text" id="seo_audit_page_info" style="font-size:12px;"></span>
        <div id="seo_audit_page_controls" class="cred-page-controls">
            <button type="button" id="seo_audit_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
            <span id="seo_audit_page_numbers" class="cred-page-controls"></span>
            <button type="button" id="seo_audit_next" class="btn-secondary cred-page-btn">Berikutnya</button>
        </div>
    </div>
    <script type="application/json" id="seo_ai_prompts_data"><?php echo json_encode($__seoPromptsMap, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
    <script type="application/json" id="seo_ai_manual_notes_data"><?php echo json_encode($__seoManualNotes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>

    <!-- Modal Analisis AI (Salin Prompt -> Tempel Respon) -->
    <div id="seo_ai_prompt_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="seo_ai_modal_title" aria-hidden="true">
        <div class="cred-modal" style="max-width:720px; width:95vw;">
            <div class="cred-modal-head">
                <h3 id="seo_ai_modal_title">Analisis AI Holistic SEO</h3>
            </div>
            <p class="muted-text" id="seo_ai_modal_subtitle" style="margin:0 0 10px; font-size:13px;"></p>

            <div id="seo_ai_step_prompt" class="stack-sm">
                <div id="seo_ai_manual_answers_wrap" class="stack-sm" style="display:none; padding:10px 12px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.08); margin-bottom:8px;">
                    <strong style="color:#fcd34d; font-size:13px;">Lengkapi Fakta Manual (E-E-A-T) — Prompt diperbarui otomatis:</strong>
                    <div id="seo_ai_manual_answers_list" class="stack-sm" style="gap:8px;"></div>
                </div>
                <label for="seo_ai_prompt_text">1. Salin prompt terformat ini lalu tempelkan ke AI pilihan Anda:</label>
                <textarea id="seo_ai_prompt_text" rows="12" readonly style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:12px;"></textarea>
                <div class="inline-actions" style="margin-top:8px; justify-content:flex-end;">
                    <button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('seo_ai_prompt_modal')" style="width:auto;">Batal</button>
                    <button type="button" id="seo_ai_skip_to_paste_btn" class="btn-secondary" style="width:auto;">Langsung Tempel Respon</button>
                    <button type="button" id="seo_ai_copy_next_btn" style="width:auto;">Salin Prompt &amp; Lanjut</button>
                </div>
            </div>

            <form method="post" id="seo_ai_step_response" class="stack-sm" style="display:none;"><?php echo ukmi_csrf_field(); ?>
                <input type="hidden" name="seo_ai_manual_submit" value="1">
                <input type="hidden" name="seo_ai_slug" id="seo_ai_modal_slug" value="">
                <div>
                    <label for="seo_ai_raw_response">2. Tempelkan respon JSON dari AI di sini:</label>
                    <textarea name="seo_ai_raw_response" id="seo_ai_raw_response" rows="12" required placeholder="{ &quot;suggested_title&quot;: &quot;...&quot;, ... }" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:12px;"></textarea>
                    <div id="seo_ai_guard_msg" class="muted-text" style="font-size:12px; margin-top:4px;">Hanya menerima JSON valid sesuai skema prompt (tanpa skrip berbahaya).</div>
                </div>
                <div class="inline-actions" style="margin-top:8px; justify-content:flex-end;">
                    <button type="button" id="seo_ai_back_prompt_btn" class="btn-secondary" style="width:auto;">Kembali ke Prompt</button>
                    <button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('seo_ai_prompt_modal')" style="width:auto;">Batal</button>
                    <button type="submit" style="width:auto;">Proses Respon AI</button>
                </div>
            </form>
        </div>
    </div>

    <?php if (is_array($__aiLast) && !empty($__aiLast['res']['ok'])): $dm = $__aiLast['res']['data'] ?? []; ?>
    <!-- Modal Hasil Pengolahan AI -->
    <div id="seo_ai_result_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="seo_ai_result_modal_title" aria-hidden="true" data-auto-open="1">
        <div class="cred-modal" style="max-width:780px; width:95vw; max-height:90vh; display:flex; flex-direction:column; overflow:hidden;">
            <div class="cred-modal-head" style="flex-shrink:0;">
                <h3 id="seo_ai_result_modal_title" style="margin:0;">
                    Hasil Pengolahan AI (/blog/<?php echo htmlspecialchars($__aiLast['slug'], ENT_QUOTES, 'UTF-8'); ?>)
                </h3>
            </div>
            <div style="flex:1 1 auto; overflow-y:auto; min-height:0; padding-right:4px;">
            <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin:6px 0 10px;">
                <?php if (!empty($dm['is_off_topic'])): ?><span style="color:#f87171;font-weight:600;font-size:13px;">[Off-Topic]</span><?php endif; ?>
                <?php if (!empty($dm['editorial_action'])): ?><span class="muted" style="font-size:12px;">Rekomendasi: <strong><?php echo htmlspecialchars((string) $dm['editorial_action'], ENT_QUOTES, 'UTF-8'); ?></strong></span><?php endif; ?>
            </div>
            <?php if (!empty($dm['off_topic_reason'])): ?>
                <div style="font-size:13px;margin-bottom:10px;"><strong>Alasan Relevansi:</strong> <?php echo htmlspecialchars((string) $dm['off_topic_reason'], ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>

            <form method="post" id="seo_ai_result_apply_form" style="display:grid;gap:8px;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(ukmi_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                <input type="hidden" name="seo_ai_apply_slug" value="<?php echo htmlspecialchars($__aiLast['slug'], ENT_QUOTES, 'UTF-8'); ?>">
                <label style="font-size:12px;"><span style="display:inline-block;padding:1px 6px;border-radius:4px;background:rgba(56,189,248,0.18);color:#7dd3fc;font-weight:700;margin-right:4px;">Title</span> Judul (30-65 karakter):
                    <input type="text" name="ai_title" value="<?php echo htmlspecialchars((string) ($dm['suggested_title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" style="width:100%;margin-top:2px;">
                </label>
                <label style="font-size:12px;"><span style="display:inline-block;padding:1px 6px;border-radius:4px;background:rgba(56,189,248,0.18);color:#7dd3fc;font-weight:700;margin-right:4px;">Meta</span> Meta Description (maks 155 karakter):
                    <input type="text" name="ai_summary" value="<?php echo htmlspecialchars((string) ($dm['suggested_meta_description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" style="width:100%;margin-top:2px;">
                </label>
                <label style="font-size:12px;"><span style="display:inline-block;padding:1px 6px;border-radius:4px;background:rgba(16,185,129,0.18);color:#6ee7b7;font-weight:700;margin-right:4px;">Body</span> Naskah Markdown Lengkap (AEO/GEO + H2 + Internal Link):
                    <textarea name="ai_body" rows="8" style="width:100%;margin-top:2px;font-family:monospace;font-size:12px;"><?php echo htmlspecialchars((string) ($dm['suggested_body'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                </label>
            </form>

            <?php if (!empty($dm['aeo_opening_paragraph'])): ?>
                <div style="margin-top:12px;font-size:13px;"><strong>Paragraf Pembuka AEO:</strong> <?php echo htmlspecialchars((string) $dm['aeo_opening_paragraph'], ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if (!empty($dm['suggested_h2_outline']) && is_array($dm['suggested_h2_outline'])): ?>
                <div style="margin-top:8px;font-size:13px;"><strong>Outline H2:</strong> <?php echo htmlspecialchars(implode(' | ', $dm['suggested_h2_outline']), ENT_QUOTES, 'UTF-8'); ?></div>
            <?php endif; ?>
            <?php if (!empty($dm['suggested_internal_links']) && is_array($dm['suggested_internal_links'])): ?>
                <div style="margin-top:8px;font-size:13px;">
                    <strong>Saran Internal Link:</strong>
                    <ul style="margin:4px 0 0;padding-left:18px;">
                        <?php foreach ($dm['suggested_internal_links'] as $il): if (!is_array($il)) continue; ?>
                            <li><code><?php echo htmlspecialchars((string) ($il['anchor'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code> &rarr; <code><?php echo htmlspecialchars((string) ($il['url'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code> (<?php echo htmlspecialchars((string) ($il['reason'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>)</li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if (!empty($dm['content_improvement_tips']) && is_array($dm['content_improvement_tips'])): ?>
                <div style="margin-top:8px;font-size:13px;">
                    <strong>Tips Konten:</strong>
                    <ul style="margin:4px 0 0;padding-left:18px;">
                        <?php foreach ($dm['content_improvement_tips'] as $tip): ?>
                            <li><?php echo htmlspecialchars((string) $tip, ENT_QUOTES, 'UTF-8'); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if (!empty($dm['eeat_checklist']) && is_array($dm['eeat_checklist'])): ?>
                <div id="seo_ai_result_manual_wrap" class="stack-sm" style="margin-top:12px; padding:10px 12px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.08);">
                    <strong style="color:#fcd34d; font-size:13px;">Lengkapi Fakta Manual (E-E-A-T) — Jawab langsung lalu salin prompt lanjutan:</strong>
                    <div class="stack-sm" style="gap:8px;">
                        <?php foreach ($dm['eeat_checklist'] as $idx => $chk): $chkStr = (string) $chk; ?>
                            <div>
                                <label style="font-size:12px;"><?php echo ($idx + 1) . '. ' . htmlspecialchars($chkStr, ENT_QUOTES, 'UTF-8'); ?></label>
                                <input type="text" class="seo-result-manual-answer-input" data-question="<?php echo htmlspecialchars($chkStr, ENT_QUOTES, 'UTF-8'); ?>" placeholder="Isi fakta/jawaban resmi (opsional)...">
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
            </div>
            <div class="inline-actions" style="flex-shrink:0; margin-top:12px; padding-top:10px; border-top:1px solid rgba(148,163,184,0.2); justify-content:flex-end; flex-wrap:wrap; gap:8px;">
                <button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('seo_ai_result_modal')" style="width:auto;">Tutup</button>
                <?php if (!empty($dm['eeat_checklist']) && is_array($dm['eeat_checklist'])): ?>
                    <button type="button" id="seo_ai_result_copy_next_btn" class="btn-secondary" data-slug="<?php echo htmlspecialchars($__aiLast['slug'], ENT_QUOTES, 'UTF-8'); ?>" style="width:auto;display:none;">Salin Prompt Lanjutan &amp; Lanjut</button>
                <?php endif; ?>
                <button type="submit" form="seo_ai_result_apply_form" name="seo_ai_apply_mode" value="apply_meta" class="btn ghost" style="width:auto;">Terapkan Title &amp; Meta</button>
                <button type="submit" form="seo_ai_result_apply_form" name="seo_ai_apply_mode" value="apply_all" class="btn" style="width:auto;">Terapkan Semua (Title + Meta + Body)</button>
                <?php if (!empty($dm['is_off_topic']) || ($dm['editorial_action'] ?? '') === 'archive'): ?>
                    <button type="submit" form="seo_ai_result_apply_form" name="seo_ai_apply_mode" value="archive" class="btn" style="width:auto;background:#dc2626;border-color:#dc2626;color:#ffffff;">Arsipkan Artikel (Off-Topic)</button>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Modal Perbaikan Cepat Elemen Situs Non-Blog -->
    <div id="seo_site_fix_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="seo_site_fix_title" aria-hidden="true">
        <div class="cred-modal">
            <div class="cred-modal-head">
                <h3 id="seo_site_fix_title">Perbaiki Elemen Situs</h3>
            </div>
            <form method="post" class="stack-sm" id="seo_site_fix_form"><?php echo ukmi_csrf_field(); ?>
                <input type="hidden" name="seo_site_quick_fix" value="1">
                <input type="hidden" name="fix_type" id="seo_fix_type" value="">
                <input type="hidden" name="fix_index" id="seo_fix_index" value="">
                <p class="muted-text" id="seo_fix_desc" style="margin:0; font-size:13px;"></p>
                <div>
                    <label for="seo_fix_value" id="seo_fix_label">Nilai</label>
                    <input type="text" name="fix_value" id="seo_fix_value" required placeholder="">
                </div>
                <div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
                    <button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('seo_site_fix_modal')" style="width:auto;">Batal</button>
                    <button type="submit" style="width:auto;">Simpan</button>
                </div>
            </form>
        </div>
    </div>
    <script>
    (function () {
        function initSeoAuditUI() {
            if (window.ukmiInitAdminTable && document.getElementById('seo_audit_table')) {
                window.ukmiInitAdminTable({
                    tableId: 'seo_audit_table',
                    searchId: 'seo_audit_search',
                    perPageId: 'seo_audit_per_page',
                    emptyRowId: 'seo_audit_empty',
                    paginationId: 'seo_audit_pagination',
                    pageInfoId: 'seo_audit_page_info',
                    pageControlsId: 'seo_audit_page_controls',
                    pageNumbersId: 'seo_audit_page_numbers',
                    prevId: 'seo_audit_prev',
                    nextId: 'seo_audit_next',
                    itemLabel: 'artikel'
                });
            }

            var aiModal = document.getElementById('seo_ai_prompt_modal');
            var stepPrompt = document.getElementById('seo_ai_step_prompt');
            var stepResp = document.getElementById('seo_ai_step_response');
            var promptTA = document.getElementById('seo_ai_prompt_text');
            var respTA = document.getElementById('seo_ai_raw_response');
            var guardMsg = document.getElementById('seo_ai_guard_msg');
            var copyNextBtn = document.getElementById('seo_ai_copy_next_btn');
            var skipPasteBtn = document.getElementById('seo_ai_skip_to_paste_btn');
            var backPromptBtn = document.getElementById('seo_ai_back_prompt_btn');
            var manualWrap = document.getElementById('seo_ai_manual_answers_wrap');
            var manualList = document.getElementById('seo_ai_manual_answers_list');
            var currentBasePrompt = '';

            function rebuildPromptWithAnswers() {
                if (!promptTA) return;
                var extra = [];
                if (manualList) {
                    manualList.querySelectorAll('.seo-manual-answer-input').forEach(function (inp) {
                        var ans = (inp.value || '').trim();
                        var q = inp.getAttribute('data-question') || '';
                        if (ans !== '' && q !== '') {
                            extra.push('- Pertanyaan/Checklist: ' + q + '\n  Jawaban Resmi Admin: ' + ans);
                        }
                    });
                }
                if (extra.length > 0) {
                    promptTA.value = currentBasePrompt + '\n\nFAKTA TAMBAHAN TERVERIFIKASI DARI ADMIN (WAJIB DIMASUKKAN KE NASKAH & HAPUS ITEM YANG SUDAH TERJAWAB DARI eeat_checklist):\n' + extra.join('\n');
                } else {
                    promptTA.value = currentBasePrompt;
                }
            }

            function showAiStep(step) {
                if (stepPrompt) stepPrompt.style.display = (step === 'prompt') ? '' : 'none';
                if (stepResp) stepResp.style.display = (step === 'response') ? '' : 'none';
                if (step === 'response' && respTA) setTimeout(function () { respTA.focus(); }, 60);
            }

            document.querySelectorAll('.seo-ai-prompt-btn').forEach(function (btn) {
                if (btn.__bound) return;
                btn.__bound = true;
                btn.addEventListener('click', function () {
                    var slug = btn.getAttribute('data-slug') || '';
                    var title = btn.getAttribute('data-title') || slug;
                    var promptsMap = {};
                    var notesMap = {};
                    try {
                        var dataEl = document.getElementById('seo_ai_prompts_data');
                        if (dataEl) promptsMap = JSON.parse(dataEl.textContent || '{}');
                        var notesEl = document.getElementById('seo_ai_manual_notes_data');
                        if (notesEl) notesMap = JSON.parse(notesEl.textContent || '{}');
                    } catch (e) {}
                    var subEl = document.getElementById('seo_ai_modal_subtitle');
                    var slugEl = document.getElementById('seo_ai_modal_slug');
                    if (subEl) subEl.textContent = 'Artikel: ' + title + ' (/blog/' + slug + ')';
                    if (slugEl) slugEl.value = slug;
                    currentBasePrompt = promptsMap[slug] || '';
                    if (manualList && manualWrap) {
                        manualList.innerHTML = '';
                        var items = (notesMap[slug] && Array.isArray(notesMap[slug].items)) ? notesMap[slug].items : [];
                        if (items.length > 0) {
                            manualWrap.style.display = '';
                            items.forEach(function (qText, i) {
                                var rowDiv = document.createElement('div');
                                var lbl = document.createElement('label');
                                lbl.style.fontSize = '12px';
                                lbl.textContent = (i + 1) + '. ' + qText;
                                var inp = document.createElement('input');
                                inp.type = 'text';
                                inp.className = 'seo-manual-answer-input';
                                inp.setAttribute('data-question', qText);
                                inp.placeholder = 'Isi fakta/jawaban resmi (opsional)...';
                                inp.addEventListener('input', rebuildPromptWithAnswers);
                                rowDiv.appendChild(lbl);
                                rowDiv.appendChild(inp);
                                manualList.appendChild(rowDiv);
                            });
                        } else {
                            manualWrap.style.display = 'none';
                        }
                    }
                    rebuildPromptWithAnswers();
                    if (respTA) respTA.value = '';
                    if (guardMsg) {
                        guardMsg.textContent = 'Hanya menerima JSON valid sesuai skema prompt (tanpa skrip berbahaya).';
                        guardMsg.style.color = '';
                    }
                    showAiStep('prompt');
                    if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('seo_ai_prompt_modal');
                });
            });

            if (copyNextBtn && !copyNextBtn.__bound) {
                copyNextBtn.__bound = true;
                copyNextBtn.addEventListener('click', async function () {
                    var txt = promptTA ? promptTA.value : '';
                    try {
                        await navigator.clipboard.writeText(txt);
                        if (window.ukmiNotify) window.ukmiNotify('Prompt AI disalin ke clipboard. Tempelkan ke AI Anda lalu paste responnya di sini.', 'success');
                    } catch (e) {
                        if (promptTA) { promptTA.select(); document.execCommand('copy'); }
                        if (window.ukmiNotify) window.ukmiNotify('Prompt disalin. Tempelkan respon AI di langkah berikutnya.', 'info');
                    }
                    showAiStep('response');
                });
            }
            if (skipPasteBtn && !skipPasteBtn.__bound) {
                skipPasteBtn.__bound = true;
                skipPasteBtn.addEventListener('click', function () { showAiStep('response'); });
            }
            if (backPromptBtn && !backPromptBtn.__bound) {
                backPromptBtn.__bound = true;
                backPromptBtn.addEventListener('click', function () { showAiStep('prompt'); });
            }
            if (stepResp && !stepResp.__bound) {
                stepResp.__bound = true;
                stepResp.addEventListener('submit', function (e) {
                    var raw = (respTA ? respTA.value : '').trim();
                    if (!raw || raw.indexOf('{') === -1 || raw.indexOf('}') === -1 || /<\s*script\b|javascript\s*:/i.test(raw)) {
                        e.preventDefault();
                        if (guardMsg) {
                            guardMsg.textContent = 'Ditolak guard: respon harus berupa objek JSON valid tanpa tag <script>.';
                            guardMsg.style.color = '#f87171';
                        }
                        if (window.ukmiNotify) window.ukmiNotify('Respon AI tidak valid. Pastikan Anda menempelkan JSON sesuai format.', 'danger');
                    }
                });
            }
            if (aiModal && !aiModal.__bound) {
                aiModal.__bound = true;
                aiModal.addEventListener('click', function (e) {
                    if (e.target === aiModal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('seo_ai_prompt_modal');
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && aiModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
                        window.ukmiCloseCredModal('seo_ai_prompt_modal');
                    }
                });
            }

            var fixModal = document.getElementById('seo_site_fix_modal');
            document.querySelectorAll('.seo-site-fix-btn').forEach(function (btn) {
                if (btn.__bound) return;
                btn.__bound = true;
                btn.addEventListener('click', function () {
                    var type = btn.getAttribute('data-fix-type') || '';
                    var idx = btn.getAttribute('data-fix-index') || '';
                    var label = btn.getAttribute('data-fix-label') || '';
                    var typeEl = document.getElementById('seo_fix_type');
                    var idxEl = document.getElementById('seo_fix_index');
                    var descEl = document.getElementById('seo_fix_desc');
                    var lblEl = document.getElementById('seo_fix_label');
                    var valEl = document.getElementById('seo_fix_value');
                    var titleEl = document.getElementById('seo_site_fix_title');
                    if (typeEl) typeEl.value = type;
                    if (idxEl) idxEl.value = idx;
                    if (descEl) descEl.textContent = label;
                    if (valEl) {
                        valEl.value = '';
                        if (type === 'agenda_start_date') {
                            if (titleEl) titleEl.textContent = 'Isi Tanggal Mulai Agenda';
                            if (lblEl) lblEl.textContent = 'Tanggal & Waktu Mulai (start_date)';
                            valEl.type = 'datetime-local';
                            valEl.placeholder = '';
                        } else {
                            if (titleEl) titleEl.textContent = 'Isi Alt Text Hero Card';
                            if (lblEl) lblEl.textContent = 'Alt Text Gambar';
                            valEl.type = 'text';
                            valEl.placeholder = 'Contoh: Dokumentasi kegiatan UKMI POLMED';
                        }
                    }
                    if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('seo_site_fix_modal');
                    if (valEl) setTimeout(function () { valEl.focus(); }, 60);
                });
            });

            document.querySelectorAll('.seo-jump-faq-btn').forEach(function (btn) {
                if (btn.__bound) return;
                btn.__bound = true;
                btn.addEventListener('click', function () {
                    var faqForm = document.getElementById('faq-form');
                    if (faqForm) {
                        var sec = faqForm.closest('.section');
                        if (sec && sec.style.display === 'none') {
                            var navBtn = document.querySelector('#admin-quick-nav [data-cat="faq"]');
                            if (navBtn) navBtn.click();
                        }
                        faqForm.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        var addFaqBtn = document.getElementById('add-faq');
                        if (addFaqBtn && !addFaqBtn.disabled) setTimeout(function () { addFaqBtn.click(); }, 350);
                    }
                });
            });

            if (fixModal && !fixModal.__bound) {
                fixModal.__bound = true;
                fixModal.addEventListener('click', function (e) {
                    if (e.target === fixModal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('seo_site_fix_modal');
                });
                document.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && fixModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
                        window.ukmiCloseCredModal('seo_site_fix_modal');
                    }
                });
            }

            var resultModal = document.getElementById('seo_ai_result_modal');
            if (resultModal) {
                if (!resultModal.__bound) {
                    resultModal.__bound = true;
                    resultModal.addEventListener('click', function (e) {
                        if (e.target === resultModal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('seo_ai_result_modal');
                    });
                    document.addEventListener('keydown', function (e) {
                        if (e.key === 'Escape' && resultModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
                            window.ukmiCloseCredModal('seo_ai_result_modal');
                        }
                    });
                }
                if (resultModal.getAttribute('data-auto-open') === '1' && window.ukmiOpenCredModal) {
                    resultModal.setAttribute('data-auto-open', '0');
                    window.ukmiOpenCredModal('seo_ai_result_modal');
                }
                var resultCopyNextBtn = document.getElementById('seo_ai_result_copy_next_btn');
                function syncResultCopyNextVisibility() {
                    if (!resultCopyNextBtn) return;
                    var hasAnswer = false;
                    resultModal.querySelectorAll('.seo-result-manual-answer-input').forEach(function (inp) {
                        if ((inp.value || '').trim() !== '') hasAnswer = true;
                    });
                    resultCopyNextBtn.style.display = hasAnswer ? '' : 'none';
                }
                resultModal.querySelectorAll('.seo-result-manual-answer-input').forEach(function (inp) {
                    if (inp.__bound) return;
                    inp.__bound = true;
                    inp.addEventListener('input', syncResultCopyNextVisibility);
                });
                syncResultCopyNextVisibility();
                if (resultCopyNextBtn && !resultCopyNextBtn.__bound) {
                    resultCopyNextBtn.__bound = true;
                    resultCopyNextBtn.addEventListener('click', async function () {
                        var slug = resultCopyNextBtn.getAttribute('data-slug') || '';
                        var promptsMap = {};
                        try {
                            var dataEl = document.getElementById('seo_ai_prompts_data');
                            if (dataEl) promptsMap = JSON.parse(dataEl.textContent || '{}');
                        } catch (e) {}
                        currentBasePrompt = promptsMap[slug] || '';
                        var subEl = document.getElementById('seo_ai_modal_subtitle');
                        var slugEl = document.getElementById('seo_ai_modal_slug');
                        if (subEl) subEl.textContent = 'Artikel: /blog/' + slug;
                        if (slugEl) slugEl.value = slug;
                        if (manualList && manualWrap) {
                            manualList.innerHTML = '';
                            var resultInputs = resultModal.querySelectorAll('.seo-result-manual-answer-input');
                            if (resultInputs.length > 0) {
                                manualWrap.style.display = '';
                                resultInputs.forEach(function (srcInp, i) {
                                    var qText = srcInp.getAttribute('data-question') || '';
                                    var rowDiv = document.createElement('div');
                                    var lbl = document.createElement('label');
                                    lbl.style.fontSize = '12px';
                                    lbl.textContent = (i + 1) + '. ' + qText;
                                    var inp = document.createElement('input');
                                    inp.type = 'text';
                                    inp.className = 'seo-manual-answer-input';
                                    inp.setAttribute('data-question', qText);
                                    inp.placeholder = 'Isi fakta/jawaban resmi (opsional)...';
                                    inp.value = srcInp.value || '';
                                    inp.addEventListener('input', rebuildPromptWithAnswers);
                                    rowDiv.appendChild(lbl);
                                    rowDiv.appendChild(inp);
                                    manualList.appendChild(rowDiv);
                                });
                            } else {
                                manualWrap.style.display = 'none';
                            }
                        }
                        rebuildPromptWithAnswers();
                        var txt = promptTA ? promptTA.value : '';
                        try {
                            await navigator.clipboard.writeText(txt);
                            if (window.ukmiNotify) window.ukmiNotify('Prompt lanjutan AI disalin ke clipboard. Tempelkan ke AI Anda lalu paste responnya di sini.', 'success');
                        } catch (e) {
                            if (promptTA) { promptTA.select(); document.execCommand('copy'); }
                            if (window.ukmiNotify) window.ukmiNotify('Prompt lanjutan disalin. Tempelkan respon AI di langkah berikutnya.', 'info');
                        }
                        if (respTA) respTA.value = '';
                        if (window.ukmiCloseCredModal) window.ukmiCloseCredModal('seo_ai_result_modal');
                        showAiStep('response');
                        if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('seo_ai_prompt_modal');
                    });
                }
            }
        }

        if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initSeoAuditUI);
        else initSeoAuditUI();
        document.addEventListener('ukmi:soft-save-done', initSeoAuditUI);
    })();
    </script>
</section>
