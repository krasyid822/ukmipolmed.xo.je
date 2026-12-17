<?php
require_once __DIR__ . '/blog-komentar.php';

$modAdminPenName = 'Admin UKMI POLMED';
if (function_exists('author_display')) {
	$__modAdmin = author_display('');
	if (!empty($__modAdmin['pen_name'])) $modAdminPenName = (string) $__modAdmin['pen_name'];
}

if (($adminComponentMode ?? '') === 'handle') {
	if (!$loggedIn) return;

	$commentModMsg = trim((string) ($_GET['comment_msg'] ?? ''));
	if ($commentModMsg !== '') {
		$commentModMap = [
			'suspended' => 'Komentar disuspend dan disembunyikan dari pengunjung.',
			'restored' => 'Komentar dipulihkan dan tampil kembali.',
			'updated' => 'Komentar diperbarui. Badge "Diedit oleh ' . $modAdminPenName . '" akan tampil pada komentar.',
			'deleted' => 'Komentar dihapus.',
		];
		if (isset($commentModMap[$commentModMsg])) {
			$message = $commentModMap[$commentModMsg];
		} elseif ($commentModMsg === 'error') {
			$error = 'Aksi moderasi gagal. Coba lagi.';
		}
	}

	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['comment_moderate'])) {
		$modSlug = trim((string) ($_POST['comment_post_slug'] ?? ''));
		$modId = trim((string) ($_POST['comment_id'] ?? ''));
		$modAction = trim((string) ($_POST['comment_action'] ?? ''));

		if (!comment_csrf_valid()) {
			$error = 'Sesi kedaluwarsa. Muat ulang halaman admin lalu coba lagi.';
		} elseif ($modSlug === '' || $modId === '') {
			$error = 'Data komentar tidak lengkap.';
		} else {
			if ($modAction === 'delete') {
				$res = delete_comment($modSlug, $modId);
			} elseif ($modAction === 'suspend') {
				$res = comment_set_status($modSlug, $modId, 'suspended');
			} elseif ($modAction === 'restore') {
				$res = comment_set_status($modSlug, $modId, 'approved');
			} elseif ($modAction === 'edit') {
				$res = comment_update_content(
					$modSlug,
					$modId,
					(string) ($_POST['comment_body'] ?? ''),
					(string) ($_POST['comment_sticker'] ?? ''),
					(string) ($_POST['comment_embed'] ?? ''),
					!empty($_POST['comment_sticker_clear']),
					!empty($_POST['comment_embed_clear'])
				);
			} else {
				$res = ['ok' => false, 'error' => 'Aksi tidak dikenal.'];
			}

			if (!empty($res['ok'])) {
				$flashMap = ['delete' => 'deleted', 'suspend' => 'suspended', 'restore' => 'restored', 'edit' => 'updated'];
				$flashKey = $flashMap[$modAction] ?? $modAction;
				header('Location: /admin?comment_msg=' . urlencode($flashKey));
				exit;
			}
			$error = (string) ($res['error'] ?? 'Aksi moderasi gagal.');
		}
	}
	return;
}

$modCsrf = comment_csrf_token();

// Komentar lama bisa belum punya ID. Normalisasi sekali agar aksi moderasi
// (suspend/pulihkan/edit/hapus) punya target yang valid.
$modNormalizeFailed = false;
$normalizeModComments = function (array &$list) use (&$modNormalizeFailed): void {
	foreach ($list as &$postRow) {
		if (!is_array($postRow)) continue;
		$slug = trim((string) ($postRow['slug'] ?? ''));
		if ($slug === '') continue;
		$comments = isset($postRow['comments']) && is_array($postRow['comments']) ? $postRow['comments'] : null;
		if (!is_array($comments) || empty($comments)) continue;
		if (comment_assign_missing_ids($comments)) {
			if (!comment_persist_ids($slug, $comments)) $modNormalizeFailed = true;
		}
		$postRow['comments'] = $comments;
	}
	unset($postRow);
};
$normalizeModComments($posts);
if (isset($postsArchived) && is_array($postsArchived)) {
	$normalizeModComments($postsArchived);
}

$collectComments = function (array $list, string $postTitle, string $postSlug, int $depth = 0) use (&$collectComments): array {
	$rows = [];
	foreach ($list as $c) {
		if (!is_array($c)) continue;
		$rows[] = [
			'comment' => $c,
			'post_title' => $postTitle,
			'post_slug' => $postSlug,
			'depth' => $depth,
		];
		if (!empty($c['replies']) && is_array($c['replies'])) {
			$rows = array_merge($rows, $collectComments($c['replies'], $postTitle, $postSlug, $depth + 1));
		}
	}
	return $rows;
};

$modRows = [];
$modArchived = (isset($postsArchived) && is_array($postsArchived)) ? $postsArchived : [];
$modAllPosts = array_merge($posts, $modArchived);
foreach ($modAllPosts as $p) {
	if (!is_array($p)) continue;
	$pTitle = trim((string) ($p['title'] ?? 'Tanpa judul'));
	$pSlug = trim((string) ($p['slug'] ?? ''));
	$pComments = !empty($p['comments']) && is_array($p['comments']) ? $p['comments'] : [];
	if (empty($pComments)) continue;
	$modRows = array_merge($modRows, $collectComments($pComments, $pTitle, $pSlug));
}

$modCounts = ['approved' => 0, 'suspended' => 0, 'edited' => 0];
foreach ($modRows as $row) {
	$st = comment_status($row['comment']);
	if (isset($modCounts[$st])) $modCounts[$st]++;
	if (comment_is_edited_by_admin($row['comment'])) $modCounts['edited']++;
}

usort($modRows, function ($a, $b) {
	$ta = strtotime((string) ($a['comment']['created_at'] ?? '')) ?: 0;
	$tb = strtotime((string) ($b['comment']['created_at'] ?? '')) ?: 0;
	return $tb <=> $ta;
});
?>
<div class="section" style="margin-top:10px;">
	<div class="cred-section-head">
		<h2>Moderasi Komentar</h2>
		<span class="cred-badge cred-badge--accent"><?php echo (int) count($modRows); ?> Komentar</span>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">
		<?php echo (int) count($modRows); ?> komentar ·
		<?php echo (int) $modCounts['approved']; ?> tampil ·
		<strong style="color:#f87171;"><?php echo (int) $modCounts['suspended']; ?> disuspend</strong> ·
		<?php echo (int) $modCounts['edited']; ?> pernah diedit admin
	</p>
	<?php if ($modNormalizeFailed): ?>
	<p style="margin:0 0 10px; color:#f87171; font-size:13px;">Sebagian komentar lama gagal dinormalisasi. Muat ulang halaman; jika masih gagal, periksa koneksi penyimpanan.</p>
	<?php endif; ?>
	<p class="muted-text" style="margin:0 0 10px;">Suspend komentar bermasalah agar tidak terlihat pengunjung. Komentar yang diedit admin akan menampilkan badge "Diedit oleh <?php echo htmlspecialchars($modAdminPenName, ENT_QUOTES, 'UTF-8'); ?>" di blog.</p>
	<?php if (!empty($modRows)): ?>
	<div class="cred-toolbar">
		<input type="search" id="comment_mod_search" placeholder="Cari nama, isi komentar, atau judul postingan..." aria-label="Cari komentar" autocomplete="off">
		<select id="comment_mod_status" aria-label="Filter status komentar" style="width:auto; min-width:135px;">
			<option value="">Semua status</option>
			<option value="approved">Tampil</option>
			<option value="suspended">Disuspend</option>
		</select>
		<label class="cred-per-page" for="comment_mod_per_page">
			<span>Tampilkan</span>
			<select id="comment_mod_per_page">
				<option value="5">5</option>
				<option value="10" selected>10</option>
				<option value="25">25</option>
				<option value="50">50</option>
			</select>
			<span>baris</span>
		</label>
	</div>
	<div class="cred-table-wrap">
		<table class="cred-table" id="comment_mod_table">
			<thead>
				<tr>
					<th style="width:44px;">#</th>
					<th>Komentar</th>
					<th style="width:150px;">Waktu</th>
					<th style="width:195px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($modRows as $modRowIdx => $row): ?>
					<?php
					$c = $row['comment'];
					$st = comment_status($c);
					$cId = (string) ($c['id'] ?? '');
					$bodyRaw = (string) ($c['body'] ?? '');
					$bodyText = trim($bodyRaw);
					if ($bodyText === '') {
						if (!empty($c['sticker'])) $bodyText = '[stiker]';
						elseif (!empty($c['embed'])) $bodyText = '[embed]';
					}
					$isSuspended = $st === 'suspended';
					$isEdited = comment_is_edited_by_admin($c);
					$rowSticker = comment_sticker_key($c['sticker'] ?? '');
					$rowStickerUrl = $rowSticker !== '' ? s3_to_relative_url(s3_photo_url($rowSticker)) : '';
					$rowEmbed = (string) ($c['embed'] ?? '');
					$blobRaw = $row['post_title'] . ' ' . (string) ($c['name'] ?? '') . ' ' . $bodyText . ' ' . $rowSticker . ' ' . $rowEmbed;
					$blob = function_exists('mb_strtolower') ? mb_strtolower($blobRaw, 'UTF-8') : strtolower($blobRaw);
					?>
					<tr class="comment-mod-item cred-data-row" data-status="<?php echo htmlspecialchars($st, ENT_QUOTES, 'UTF-8'); ?>" data-search="<?php echo htmlspecialchars($blob, ENT_QUOTES, 'UTF-8'); ?>" style="<?php echo $isSuspended ? 'background:rgba(248,113,113,0.06);' : ''; ?>">
						<td class="cred-row-num muted-text"><?php echo $modRowIdx + 1; ?></td>
						<td>
							<div style="display:flex; gap:6px; align-items:center; flex-wrap:wrap;">
								<strong><?php echo htmlspecialchars((string) ($c['name'] ?? '(tanpa nama)'), ENT_QUOTES, 'UTF-8'); ?></strong>
								<?php if ($isSuspended): ?>
									<span class="cred-badge cred-badge--warn">Disuspend</span>
								<?php endif; ?>
								<?php if ($isEdited): ?>
									<span class="cred-badge cred-badge--accent" title="<?php echo htmlspecialchars((string) ($c['edited_at'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">Diedit oleh <?php echo htmlspecialchars($modAdminPenName, ENT_QUOTES, 'UTF-8'); ?></span>
								<?php endif; ?>
								<?php if (!empty($row['depth'])): ?><span class="muted-text" style="font-size:11px;">balasan level <?php echo (int) $row['depth']; ?></span><?php endif; ?>
							</div>
							<div class="muted-text" style="font-size:11.5px; margin-top:2px;">
								pada <?php if ($row['post_slug'] !== ''): ?><a href="/blog/<?php echo rawurlencode($row['post_slug']); ?>" target="_blank" rel="noopener" style="color:var(--accent);"><?php echo htmlspecialchars($row['post_title'], ENT_QUOTES, 'UTF-8'); ?></a><?php else: ?><?php echo htmlspecialchars($row['post_title'], ENT_QUOTES, 'UTF-8'); ?><?php endif; ?>
							</div>
							<div style="margin-top:4px; font-size:12.5px; max-width:440px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($bodyText, ENT_QUOTES, 'UTF-8'); ?></div>
							<?php if ($rowSticker !== '' || $rowEmbed !== ''): ?>
								<div class="muted-text" style="font-size:11px; margin-top:2px;">
									<?php echo $rowSticker !== '' ? '[Stiker] ' : ''; ?><?php echo $rowEmbed !== '' ? '[Embed HTML]' : ''; ?>
								</div>
							<?php endif; ?>
						</td>
						<td class="muted-text" style="font-size:12px;">
							<?php if (!empty($c['created_at'])): ?>
								<time class="ukmi-local-time" datetime="<?php echo htmlspecialchars((string) $c['created_at'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars((string) $c['created_at'], ENT_QUOTES, 'UTF-8'); ?></time>
							<?php else: ?>
								-
							<?php endif; ?>
						</td>
						<td>
							<div class="cred-actions">
								<?php if ($isSuspended): ?>
									<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
										<input type="hidden" name="comment_moderate" value="1">
										<input type="hidden" name="comment_csrf" value="<?php echo htmlspecialchars($modCsrf, ENT_QUOTES, 'UTF-8'); ?>">
										<input type="hidden" name="comment_post_slug" value="<?php echo htmlspecialchars($row['post_slug'], ENT_QUOTES, 'UTF-8'); ?>">
										<input type="hidden" name="comment_id" value="<?php echo htmlspecialchars($cId, ENT_QUOTES, 'UTF-8'); ?>">
										<input type="hidden" name="comment_action" value="restore">
										<button type="submit" class="btn-secondary cred-page-btn">Pulihkan</button>
									</form>
								<?php else: ?>
									<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
										<input type="hidden" name="comment_moderate" value="1">
										<input type="hidden" name="comment_csrf" value="<?php echo htmlspecialchars($modCsrf, ENT_QUOTES, 'UTF-8'); ?>">
										<input type="hidden" name="comment_post_slug" value="<?php echo htmlspecialchars($row['post_slug'], ENT_QUOTES, 'UTF-8'); ?>">
										<input type="hidden" name="comment_id" value="<?php echo htmlspecialchars($cId, ENT_QUOTES, 'UTF-8'); ?>">
										<input type="hidden" name="comment_action" value="suspend">
										<button type="submit" class="btn-danger-outline cred-page-btn">Suspend</button>
									</form>
								<?php endif; ?>
								<button type="button" class="btn-secondary cred-page-btn comment-mod-edit-btn"
									data-slug="<?php echo htmlspecialchars($row['post_slug'], ENT_QUOTES, 'UTF-8'); ?>"
									data-id="<?php echo htmlspecialchars($cId, ENT_QUOTES, 'UTF-8'); ?>"
									data-body="<?php echo htmlspecialchars($bodyRaw, ENT_QUOTES, 'UTF-8'); ?>"
									data-sticker="<?php echo htmlspecialchars($rowSticker, ENT_QUOTES, 'UTF-8'); ?>"
									data-sticker-url="<?php echo htmlspecialchars($rowStickerUrl, ENT_QUOTES, 'UTF-8'); ?>"
									data-embed="<?php echo htmlspecialchars($rowEmbed, ENT_QUOTES, 'UTF-8'); ?>">Edit</button>
								<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Hapus komentar ini beserta balasannya?');"><?php echo ukmi_csrf_field(); ?>
									<input type="hidden" name="comment_moderate" value="1">
									<input type="hidden" name="comment_csrf" value="<?php echo htmlspecialchars($modCsrf, ENT_QUOTES, 'UTF-8'); ?>">
									<input type="hidden" name="comment_post_slug" value="<?php echo htmlspecialchars($row['post_slug'], ENT_QUOTES, 'UTF-8'); ?>">
									<input type="hidden" name="comment_id" value="<?php echo htmlspecialchars($cId, ENT_QUOTES, 'UTF-8'); ?>">
									<input type="hidden" name="comment_action" value="delete">
									<button type="submit" class="btn-danger-outline cred-page-btn">Hapus</button>
								</form>
							</div>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr id="comment_mod_empty" style="display:none;">
					<td colspan="4" class="cred-empty-row">Tidak ada komentar yang cocok dengan pencarian.</td>
				</tr>
			</tbody>
		</table>
	</div>
	<div id="comment_mod_pagination" class="cred-pagination">
		<span class="muted-text" id="comment_mod_page_info" style="font-size:12px;"></span>
		<div id="comment_mod_page_controls" class="cred-page-controls">
			<button type="button" id="comment_mod_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
			<span id="comment_mod_page_numbers" class="cred-page-controls"></span>
			<button type="button" id="comment_mod_next" class="btn-secondary cred-page-btn">Berikutnya</button>
		</div>
	</div>

	<!-- Modal Edit Komentar -->
	<div id="comment_mod_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="comment_mod_modal_title" aria-hidden="true">
		<div class="cred-modal">
			<div class="cred-modal-head">
				<h3 id="comment_mod_modal_title">Edit Komentar</h3>
			</div>
			<form method="post" class="stack-sm" id="comment_mod_modal_form"><?php echo ukmi_csrf_field(); ?>
				<input type="hidden" name="comment_moderate" value="1">
				<input type="hidden" name="comment_csrf" value="<?php echo htmlspecialchars($modCsrf, ENT_QUOTES, 'UTF-8'); ?>">
				<input type="hidden" name="comment_post_slug" id="mod_modal_slug" value="">
				<input type="hidden" name="comment_id" id="mod_modal_id" value="">
				<input type="hidden" name="comment_action" value="edit">
				<div>
					<label for="mod_modal_body">Isi komentar</label>
					<textarea id="mod_modal_body" name="comment_body" rows="4"></textarea>
				</div>
				<div>
					<label>Stiker</label>
					<input type="hidden" name="comment_sticker" id="mod_modal_sticker_key" value="">
					<div id="mod_modal_sticker_preview" style="margin-top:4px; display:none;">
						<img id="mod_modal_sticker_img" src="" alt="Pratinjau stiker" style="display:block; max-width:120px; max-height:120px; border-radius:8px; border:1px solid var(--stroke);">
					</div>
					<div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-top:6px;">
						<label class="btn-secondary" style="margin:0; cursor:pointer; width:auto; padding:6px 10px; font-size:12px;">
							<input type="file" id="mod_modal_sticker_file" accept="image/gif,image/png,image/webp,image/jpeg" style="display:none;">
							Pilih / unggah stiker
						</label>
						<label id="mod_modal_sticker_clear_wrap" style="display:none; align-items:center; gap:6px; font-size:12px; color:var(--muted);">
							<input type="checkbox" name="comment_sticker_clear" id="mod_modal_sticker_clear" value="1"> Hapus stiker
						</label>
					</div>
					<div class="muted-text" id="mod_modal_sticker_status" style="font-size:11px; margin-top:4px;">Maksimal 2 MB (GIF/PNG/WebP/JPEG).</div>
				</div>
				<div>
					<label for="mod_modal_embed">Embed HTML</label>
					<textarea id="mod_modal_embed" name="comment_embed" rows="3" placeholder="&lt;iframe src=&quot;https://...&quot;&gt;&lt;/iframe&gt;" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace; font-size:12px;"></textarea>
					<label id="mod_modal_embed_clear_wrap" style="display:none; align-items:center; gap:6px; margin-top:4px; font-size:12px; color:var(--muted);">
						<input type="checkbox" name="comment_embed_clear" id="mod_modal_embed_clear" value="1"> Hapus embed
					</label>
				</div>
				<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
					<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('comment_mod_edit_modal')" style="width:auto;">Batal</button>
					<button type="submit" style="width:auto;">Simpan</button>
				</div>
			</form>
		</div>
	</div>
	<script>
	(function () {
		function initCommentModUI() {
			var tableEl = document.getElementById('comment_mod_table');
			var statusSel = document.getElementById('comment_mod_status');
			var tableCtrl = null;

			if (window.ukmiInitAdminTable && tableEl) {
				tableCtrl = window.ukmiInitAdminTable({
					tableId: 'comment_mod_table',
					searchId: 'comment_mod_search',
					perPageId: 'comment_mod_per_page',
					emptyRowId: 'comment_mod_empty',
					paginationId: 'comment_mod_pagination',
					pageInfoId: 'comment_mod_page_info',
					pageControlsId: 'comment_mod_page_controls',
					pageNumbersId: 'comment_mod_page_numbers',
					prevId: 'comment_mod_prev',
					nextId: 'comment_mod_next',
					emptyMessage: 'Tidak ada komentar yang cocok dengan pencarian.'
				});
			}

			if (statusSel && tableEl) {
				statusSel.onchange = function () {
					var val = statusSel.value || '';
					tableEl.querySelectorAll('tbody tr.comment-mod-item').forEach(function (tr) {
						var match = !val || tr.getAttribute('data-status') === val;
						tr.classList.toggle('cred-data-row', match);
						if (!match) tr.style.display = 'none';
					});
					if (tableCtrl && tableCtrl.refresh) tableCtrl.refresh();
				};
			}

			var modalOverlay = document.getElementById('comment_mod_edit_modal');
			if (tableEl) {
				tableEl.addEventListener('click', function (e) {
					var btn = e.target.closest('.comment-mod-edit-btn');
					if (!btn) return;
					var slugInp = document.getElementById('mod_modal_slug');
					var idInp = document.getElementById('mod_modal_id');
					var bodyInp = document.getElementById('mod_modal_body');
					var stKeyInp = document.getElementById('mod_modal_sticker_key');
					var stPrev = document.getElementById('mod_modal_sticker_preview');
					var stImg = document.getElementById('mod_modal_sticker_img');
					var stClearWrap = document.getElementById('mod_modal_sticker_clear_wrap');
					var stClear = document.getElementById('mod_modal_sticker_clear');
					var stStatus = document.getElementById('mod_modal_sticker_status');
					var embInp = document.getElementById('mod_modal_embed');
					var embClearWrap = document.getElementById('mod_modal_embed_clear_wrap');
					var embClear = document.getElementById('mod_modal_embed_clear');

					var stKey = btn.getAttribute('data-sticker') || '';
					var stUrl = btn.getAttribute('data-sticker-url') || '';
					var embVal = btn.getAttribute('data-embed') || '';

					if (slugInp) slugInp.value = btn.getAttribute('data-slug') || '';
					if (idInp) idInp.value = btn.getAttribute('data-id') || '';
					if (bodyInp) bodyInp.value = btn.getAttribute('data-body') || '';
					if (stKeyInp) stKeyInp.value = stKey;
					if (stPrev && stImg) {
						if (stKey && stUrl) {
							stImg.src = stUrl;
							stPrev.style.display = '';
						} else {
							stImg.removeAttribute('src');
							stPrev.style.display = 'none';
						}
					}
					if (stClearWrap) stClearWrap.style.display = stKey ? 'inline-flex' : 'none';
					if (stClear) stClear.checked = false;
					if (stStatus) stStatus.textContent = 'Maksimal 2 MB (GIF/PNG/WebP/JPEG).';
					if (embInp) embInp.value = embVal;
					if (embClearWrap) embClearWrap.style.display = embVal ? 'inline-flex' : 'none';
					if (embClear) embClear.checked = false;

					if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('comment_mod_edit_modal');
					if (bodyInp) setTimeout(function () { bodyInp.focus(); }, 60);
				});
			}

			var stickerFile = document.getElementById('mod_modal_sticker_file');
			if (stickerFile && !stickerFile.__bound) {
				stickerFile.__bound = true;
				stickerFile.addEventListener('change', function () {
					var file = stickerFile.files && stickerFile.files[0];
					stickerFile.value = '';
					if (!file) return;
					var form = document.getElementById('comment_mod_modal_form');
					if (!form) return;
					var statusEl = document.getElementById('mod_modal_sticker_status');
					var keyInput = document.getElementById('mod_modal_sticker_key');
					var preview = document.getElementById('mod_modal_sticker_preview');
					var img = document.getElementById('mod_modal_sticker_img');
					var csrf = form.querySelector('input[name="comment_csrf"]');
					var slug = document.getElementById('mod_modal_slug');
					if (file.size > 2 * 1024 * 1024) {
						if (statusEl) statusEl.textContent = 'Ukuran stiker maksimal 2 MB.';
						return;
					}
					var fd = new FormData();
					fd.append('action', 'upload_sticker');
					fd.append('comment_csrf', csrf ? csrf.value : '');
					fd.append('comment_post_slug', slug ? slug.value : '');
					fd.append('sticker', file, file.name || 'sticker.gif');
					stickerFile.disabled = true;
					if (statusEl) statusEl.textContent = 'Mengunggah stiker...';
					fetch(window.location.pathname + window.location.search, {
						method: 'POST',
						body: fd,
						credentials: 'same-origin',
						headers: { 'X-Requested-With': 'fetch' }
					})
						.then(function (res) { return res.json().catch(function () { throw new Error('Respons server tidak valid.'); }); })
						.then(function (data) {
							if (!data || !data.ok) throw new Error((data && data.error) || 'Gagal mengunggah stiker.');
							if (keyInput) keyInput.value = data.key || '';
							if (preview && img && data.url) {
								img.src = data.url;
								preview.style.display = '';
							}
							var clear = document.getElementById('mod_modal_sticker_clear');
							if (clear) clear.checked = false;
							if (statusEl) statusEl.textContent = 'Stiker siap disimpan.';
						})
						.catch(function (err) {
							if (statusEl) statusEl.textContent = (err && err.message) || 'Gagal mengunggah stiker.';
						})
						.finally(function () {
							stickerFile.disabled = false;
						});
				});
			}

			if (modalOverlay) {
				modalOverlay.addEventListener('click', function (e) {
					if (e.target === modalOverlay && window.ukmiCloseCredModal) window.ukmiCloseCredModal('comment_mod_edit_modal');
				});
				document.addEventListener('keydown', function (e) {
					if (e.key === 'Escape' && modalOverlay.classList.contains('is-open') && window.ukmiCloseCredModal) {
						window.ukmiCloseCredModal('comment_mod_edit_modal');
					}
				});
			}

			if (window.ukmiFormatLocalTimes) window.ukmiFormatLocalTimes();
		}

		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', initCommentModUI);
		} else {
			initCommentModUI();
		}
		document.addEventListener('ukmi:soft-save-done', initCommentModUI);
	})();
	</script>
	<?php else: ?>
		<p class="muted-text" style="margin:0;">Belum ada komentar untuk dimoderasi.</p>
	<?php endif; ?>
</div>
