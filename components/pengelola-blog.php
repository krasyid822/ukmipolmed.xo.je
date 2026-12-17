<?php
require_once __DIR__ . '/../s3_gc_helper.php';
require_once __DIR__ . '/../assessments_store.php';
if (!function_exists('seo_corrector_get_manual_notes')) {
	require_once __DIR__ . '/../seo_corrector_helper.php';
}
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['save_embed_script_allowlist'])) {
		$rawAllow = (string) ($_POST['embed_script_allowlist_custom'] ?? '');
		$lines = preg_split('/[\r\n,]+/', $rawAllow);
		$cleanHosts = [];
		$invalidCount = 0;
		foreach ($lines as $line) {
			$entry = strtolower(trim((string) $line));
			if ($entry === '') continue;
			if (strpos($entry, '*') !== false || preg_match('/\s/', $entry)) {
				$invalidCount++;
				continue;
			}
			if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $entry) || strpos($entry, '//') === 0) {
				$h = (string) parse_url(strpos($entry, '//') === 0 ? 'https:' . $entry : $entry, PHP_URL_HOST);
			} else {
				$h = explode('/', $entry, 2)[0];
				$h = explode(':', $h, 2)[0];
			}
			$h = trim($h, ". \t\n\r\0\x0B");
			if ($h === '' || filter_var($h, FILTER_VALIDATE_IP) !== false || strpos($h, '.') === false || !preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/', $h)) {
				$invalidCount++;
				continue;
			}
			$cleanHosts[$h] = true;
		}
		$config['embed_script_allowlist'] = array_keys($cleanHosts);
		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan allowlist script embed.';
		} else {
			$message = 'Allowlist script embed disimpan (' . count($cleanHosts) . ' domain tambahan' . ($invalidCount > 0 ? ', ' . $invalidCount . ' entri tidak valid diabaikan' : '') . ').';
			appendLog($config, $configPath, 'embed-script-allowlist-updated', $maxLogs, $archiveLimitDays);
		}
	}
	if ($loggedIn && isset($_POST['blog_edit_idx'])) {
		$reqIdx = (int) $_POST['blog_edit_idx'];
		if (isset($posts[$reqIdx])) {
			$blogEditingIdx = $reqIdx;
			$blogDraft = [
				'title' => $posts[$reqIdx]['title'] ?? '',
				'slug' => $posts[$reqIdx]['slug'] ?? '',
				'summary' => $posts[$reqIdx]['summary'] ?? '',
				'body' => $posts[$reqIdx]['body'] ?? '',
				'image' => $posts[$reqIdx]['image'] ?? '',
				'author_id' => $posts[$reqIdx]['author_id'] ?? '',
				'focal_x' => $posts[$reqIdx]['focal_x'] ?? 50,
				'focal_y' => $posts[$reqIdx]['focal_y'] ?? 50,
				'ig_embed_fix' => !empty($posts[$reqIdx]['ig_embed_fix']),
				'gdrive_folder' => $posts[$reqIdx]['gdrive_folder'] ?? '',
				'gdrive_view' => ($posts[$reqIdx]['gdrive_view'] ?? 'grid') === 'list' ? 'list' : 'grid',
				'gdrive_folders' => !empty($posts[$reqIdx]['gdrive_folders']) && is_array($posts[$reqIdx]['gdrive_folders']) ? $posts[$reqIdx]['gdrive_folders'] : [],
				'embeds' => !empty($posts[$reqIdx]['embeds']) && is_array($posts[$reqIdx]['embeds']) ? $posts[$reqIdx]['embeds'] : [],
				'embed_enabled' => !empty($posts[$reqIdx]['embed_enabled']),
			];
		} elseif ($reqIdx === -1) {
			$blogEditingIdx = -1;
			$blogDraft = ['title' => '', 'slug' => '', 'summary' => '', 'body' => '', 'image' => '', 'focal_x' => 50, 'focal_y' => 50, 'ig_embed_fix' => false, 'gdrive_folder' => '', 'gdrive_view' => 'grid', 'author_id' => '', 'embeds' => [], 'embed_enabled' => false];
		}
	}

	if ($loggedIn && isset($_POST['delete_blog_idx'])) {
		$delIdx = (int) $_POST['delete_blog_idx'];
		if (isset($posts[$delIdx])) {
			$oldRefs = [];
			s3_gc_collect_refs($posts[$delIdx], $oldRefs);
			unset($posts[$delIdx]);
			$posts = array_values($posts);
			$config['posts'] = $posts;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menghapus postingan.';
			} else {
				if (!empty($oldRefs)) s3_gc_prune_keys(array_keys($oldRefs));
				$message = 'Postingan dihapus.';
				appendLog($config, $configPath, 'blog-deleted', $maxLogs, $archiveLimitDays);
			}
		}
	}

	if ($loggedIn && isset($_POST['archive_blog_idx'])) {
		$aIdx = (int) $_POST['archive_blog_idx'];
		if (isset($posts[$aIdx])) {
			$archivedItem = $posts[$aIdx];
			$archivedItem['archived'] = true;
			$archivedItem['archived_at'] = gmdate('c');
			$postsArchived = is_array($config['posts_archived'] ?? null) ? array_values($config['posts_archived']) : [];
			$postsArchived = array_slice($postsArchived, 0, $maxPostArchive - 1);
			array_unshift($postsArchived, $archivedItem);
			unset($posts[$aIdx]);
			$posts = array_values($posts);
			$config['posts'] = $posts;
			$config['posts_archived'] = $postsArchived;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal mengarsipkan postingan.';
			} else {
				$message = 'Postingan diarsipkan.';
				appendLog($config, $configPath, 'blog-archived', $maxLogs, $archiveLimitDays);
				bumpInsightEvent('blog_admin_update', $insightPath);
			}
		}
	}

	if ($loggedIn && isset($_POST['restore_post_idx'])) {
		$rIdx = (int) $_POST['restore_post_idx'];
		$rSlug = trim((string) ($_POST['restore_post_slug'] ?? ''));
		$postsArchived = is_array($config['posts_archived'] ?? null) ? array_values($config['posts_archived']) : [];
		if (isset($postsArchived[$rIdx])) {
			$restoreItem = $postsArchived[$rIdx];
			unset($restoreItem['archived'], $restoreItem['archived_at']);
			array_splice($postsArchived, $rIdx, 1);
			array_unshift($posts, $restoreItem);
			$config['posts'] = array_slice(array_values($posts), 0, $maxPosts);
			$config['posts_archived'] = array_values($postsArchived);
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal memulihkan postingan dari arsip.';
			} else {
				$message = 'Postingan dipulihkan dari arsip.';
				appendLog($config, $configPath, 'blog-restored', $maxLogs, $archiveLimitDays);
				bumpInsightEvent('blog_admin_update', $insightPath);
			}
		} elseif ($rSlug !== '') {
			foreach ($postsArchived as $i => $p) {
				if (isset($p['slug']) && (string) $p['slug'] === $rSlug) {
					$restoreItem = $p;
					unset($restoreItem['archived'], $restoreItem['archived_at']);
					array_splice($postsArchived, $i, 1);
					array_unshift($posts, $restoreItem);
					$config['posts'] = array_slice(array_values($posts), 0, $maxPosts);
					$config['posts_archived'] = array_values($postsArchived);
					$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
					if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
						$error = 'Gagal memulihkan postingan dari arsip.';
					} else {
						$message = 'Postingan dipulihkan dari arsip.';
						appendLog($config, $configPath, 'blog-restored', $maxLogs, $archiveLimitDays);
						bumpInsightEvent('blog_admin_update', $insightPath);
					}
					break;
				}
			}
		} else {
			$error = 'Postingan tidak ditemukan atau sudah aktif.';
		}
	}

	if ($loggedIn && isset($_POST['blog_save'])) {
		$title = trim((string) ($_POST['blog_title'] ?? ''));
		$slugInput = trim((string) ($_POST['blog_slug'] ?? ''));
		$summary = trim((string) ($_POST['blog_summary'] ?? ''));
		$body = trim((string) ($_POST['blog_body'] ?? ''));
		$embedEnabled = isset($_POST['blog_embed_enabled']) && $_POST['blog_embed_enabled'] === '1';
		$embedInputs = isset($_POST['blog_embed_html']) ? (array) $_POST['blog_embed_html'] : [];
		$embedList = [];
		foreach ($embedInputs as $emb) {
			$emb = trim((string) $emb);
			if ($emb !== '') $embedList[] = $emb;
		}
		$image = trim((string) ($_POST['blog_image'] ?? ''));
		if (stripos($image, 'data:') === 0 && function_exists('s3_put_data_uri')) {
			$s3url = s3_put_data_uri($image);
			if ($s3url) { $image = $s3url; }
		}
		$authorId = trim((string) ($_POST['blog_author_id'] ?? ''));
		$focalX = isset($_POST['blog_focal_x']) ? max(0, min(100, (float) $_POST['blog_focal_x'])) : 50;
		$focalY = isset($_POST['blog_focal_y']) ? max(0, min(100, (float) $_POST['blog_focal_y'])) : 50;
		$igFix = true;
		$gdriveIds = $_POST['blog_gdrive_id'] ?? [];
		$gdriveViews = $_POST['blog_gdrive_view'] ?? [];
		$gdriveFolders = [];
		if (is_array($gdriveIds)) {
			foreach ($gdriveIds as $gk => $gid) {
				$gid = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $gid);
				if ($gid === '') continue;
				$gv = (is_array($gdriveViews) && isset($gdriveViews[$gk]) && $gdriveViews[$gk] === 'list') ? 'list' : 'grid';
				$gdriveFolders[] = ['id' => $gid, 'view' => $gv];
			}
		}
		$gdriveFolder = $gdriveFolders[0]['id'] ?? '';
		$gdriveView = $gdriveFolders[0]['view'] ?? 'grid';
		$idx = isset($_POST['blog_edit_idx']) ? (int) $_POST['blog_edit_idx'] : -1;
		$now = gmdate('c');
		$created = ($idx >= 0 && isset($posts[$idx])) ? ($posts[$idx]['created_at'] ?? $now) : $now;
		$slug = makeSlug($slugInput !== '' ? $slugInput : $title);

		$existing = $idx >= 0 && isset($posts[$idx]) && is_array($posts[$idx]) ? $posts[$idx] : [];
		$oldRefs = [];
		if (!empty($existing)) s3_gc_collect_refs($existing, $oldRefs);
		$preservedComments = !empty($existing['comments']) && is_array($existing['comments']) ? $existing['comments'] : [];
		$preservedArchived = !empty($existing['archived']);
		$preservedArchivedAt = $existing['archived_at'] ?? null;

		$totalCountDuringSave = count($posts);
		$exceedsLimit = ($idx < 0 && $totalCountDuringSave >= $maxPosts);
		if ($exceedsLimit) {
			$error = 'Penyimpanan postingan penuh (maks ' . $maxPosts . '). Hapus posting lama sebelum menambah baru.';
			$blogDraft = ['title' => $title, 'slug' => $slugInput, 'summary' => $summary, 'body' => $body, 'image' => $image, 'embeds' => $embedList, 'embed_enabled' => $embedEnabled];
			$blogEditingIdx = -1;
		} else {
			$normTitle = strtolower($title);
			$normSlug = strtolower($slug);
			$duplicateFound = false;
			foreach ($posts as $i => $p) {
				$existingTitle = strtolower(trim((string) ($p['title'] ?? '')));
				$existingSlug = strtolower(trim((string) ($p['slug'] ?? '')));
				if ($i !== $idx && ($existingTitle === $normTitle || $existingSlug === $normSlug)) {
					$error = 'Judul atau slug sudah dipakai. Gunakan yang lain.';
					$duplicateFound = true;
					$blogDraft = ['title' => $title, 'slug' => $slugInput, 'summary' => $summary, 'body' => $body, 'image' => $image, 'embeds' => $embedList, 'embed_enabled' => $embedEnabled];
					$blogEditingIdx = $idx;
					break;
				}
			}

			if (!$duplicateFound) {
				if ($summary === '') {
					$tmpSummary = preg_replace('/\s+/', ' ', strip_tags($body));
					$summary = substr($tmpSummary, 0, 180);
					if (strlen($tmpSummary) > 180) $summary .= '...';
					if ($summary === '' && $embedEnabled && !empty($embedList)) $summary = 'Konten tersemat tersedia.';
				}
				$newPost = [
					'title' => $title ?: 'Tanpa judul',
					'slug' => $slug,
					'summary' => $summary,
					'body' => $body,
					'image' => $image,
					'author_id' => $authorId,
					'focal_x' => $focalX,
					'focal_y' => $focalY,
					'ig_embed_fix' => $igFix,
					'gdrive_folder' => $gdriveFolder,
					'gdrive_view' => $gdriveView,
					'gdrive_folders' => $gdriveFolders,
					'embeds' => $embedList,
					'embed_enabled' => $embedEnabled,
					'created_at' => $created,
					'updated_at' => $now,
					'comments' => $preservedComments,
				];
				if ($preservedArchived) $newPost['archived'] = true;
				if ($preservedArchivedAt) $newPost['archived_at'] = $preservedArchivedAt;

				if ($idx >= 0 && isset($posts[$idx])) {
					// Pertahankan status token 0-index lama; jangan set untuk post legacy.
					if (!empty($posts[$idx]['embed_tokens_v2'])) $newPost['embed_tokens_v2'] = true;
					$posts[$idx] = $newPost;
					$blogEditingIdx = $idx;
				} else {
					$newPost['embed_tokens_v2'] = true;
					array_unshift($posts, $newPost);
					$posts = array_slice($posts, 0, $maxPosts);
					$blogEditingIdx = 0;
				}

				$config['posts'] = $posts;
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal menyimpan postingan.';
				} else {
					if (!empty($oldRefs)) s3_gc_prune_keys(array_keys($oldRefs));
					if (isset($_POST['pa_add'])) {
						assessments_save_from_post($slug, $authorId, $title ?: 'Tanpa judul', $now, $_POST);
					}
					$message = 'Postingan disimpan.';
					appendLog($config, $configPath, 'blog-updated', $maxLogs, $archiveLimitDays);
					$blogEditingIdx = -1;
					$blogDraft = ['title' => '', 'slug' => '', 'summary' => '', 'body' => '', 'image' => '', 'embeds' => [], 'embed_enabled' => false];
				}
			}
		}
	}

	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<?php $totalCount = count($posts); $activeCount = count(array_filter($posts, function($p){ return empty($p['archived']); })); $blogLimitReached = ($totalCount >= $maxPosts && $blogEditingIdx === -1); ?>
	<div class="cred-section-head">
		<h2>Blog</h2>
		<span class="cred-badge <?php echo $blogLimitReached ? 'cred-badge--warn' : 'cred-badge--accent'; ?>"><?php echo $totalCount; ?> / <?php echo $maxPosts; ?> Postingan</span>
	</div>
	<p class="muted-text" style="margin:0 0 10px; <?php echo $blogLimitReached ? 'color:#f87171;' : ''; ?>">Maksimal <?php echo $maxPosts; ?> postingan tersimpan. Saat ini tersimpan: <?php echo $totalCount; ?> (aktif: <?php echo $activeCount; ?>)<?php echo $blogLimitReached ? ' · Hapus posting lama sebelum menambah baru.' : ''; ?></p>
	<div class="inline-actions" style="margin:0 0 10px;">
		<button type="button" id="open-blog-editor-modal" class="btn-secondary" <?php echo $blogLimitReached ? 'disabled' : ''; ?>>Tulis Postingan</button>
	</div>
	<div class="admin-box" style="margin-top:10px;">
		<div class="cred-section-head">
			<h3 style="margin:0; font-size:15px;">Daftar postingan</h3>
			<span class="cred-badge cred-badge--accent"><?php echo $activeCount; ?> Aktif</span>
		</div>
		<?php if (empty($posts) || $activeCount === 0): ?>
			<p class="muted-text" style="margin:0;">Belum ada postingan aktif.</p>
		<?php else: ?>
			<div class="cred-toolbar">
				<input type="search" id="blog_post_search" placeholder="Cari judul, slug, atau ringkasan..." autocomplete="off" aria-label="Cari postingan">
				<label class="cred-per-page" for="blog_post_per_page">
					<span>Tampilkan</span>
					<select id="blog_post_per_page">
						<option value="5">5</option>
						<option value="10" selected>10</option>
						<option value="25">25</option>
						<option value="50">50</option>
					</select>
					<span>baris</span>
				</label>
			</div>
			<div class="cred-table-wrap">
				<table class="cred-table" id="blog_post_table">
					<thead>
						<tr>
							<th style="width:44px;">#</th>
							<th>Postingan</th>
							<th style="width:155px;">Dibuat</th>
							<th style="width:185px;">Aksi</th>
						</tr>
					</thead>
					<tbody>
						<?php $bRowNum = 0; foreach ($posts as $pIdx => $post): ?>
							<?php if (!empty($post['archived'])) continue; $bRowNum++; ?>
							<?php $blogSearchBlob = strtolower(trim((string) ($post['title'] ?? '') . ' ' . ($post['slug'] ?? '') . ' ' . ($post['summary'] ?? ''))); ?>
							<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($blogSearchBlob, ENT_QUOTES, 'UTF-8'); ?>">
								<td class="cred-row-num muted-text"><?php echo $bRowNum; ?></td>
								<td>
									<div style="font-weight:600;"><?php echo htmlspecialchars($post['title'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if (!empty($post['slug'])): ?><div class="muted-text" style="font-size:11.5px;">/blog/<?php echo htmlspecialchars($post['slug'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
									<?php if (!empty($post['summary'])): ?><div class="muted-text" style="font-size:12px; max-width:380px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($post['summary'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
									<?php if (!empty($post['embed_enabled'])): ?><span class="cred-badge cred-badge--accent" style="margin-top:2px;">Embed (<?php echo isset($post['embeds']) && is_array($post['embeds']) ? count($post['embeds']) : 0; ?>)</span><?php endif; ?>
								</td>
								<td class="muted-text" style="font-size:12px;">
									<?php if (!empty($post['created_at'])): ?>
										<time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($post['created_at'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($post['created_at'], ENT_QUOTES, 'UTF-8'); ?></time>
									<?php else: ?>
										-
									<?php endif; ?>
								</td>
								<td>
									<div class="cred-actions">
										<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
											<input type="hidden" name="blog_edit_idx" value="<?php echo $pIdx; ?>">
											<button type="submit" class="btn-secondary cred-page-btn">Edit</button>
										</form>
										<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
											<input type="hidden" name="archive_blog_idx" value="<?php echo $pIdx; ?>">
											<button type="submit" class="btn-secondary cred-page-btn">Arsipkan</button>
										</form>
										<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Hapus postingan ini?');"><?php echo ukmi_csrf_field(); ?>
											<input type="hidden" name="delete_blog_idx" value="<?php echo $pIdx; ?>">
											<button type="submit" class="btn-danger-outline cred-page-btn">Hapus</button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr id="blog_post_empty" style="display:none;">
							<td colspan="4" class="cred-empty-row">Tidak ada postingan yang cocok dengan pencarian.</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div id="blog_post_pagination" class="cred-pagination">
				<span class="muted-text" id="blog_post_page_info" style="font-size:12px;"></span>
				<div id="blog_post_page_controls" class="cred-page-controls">
					<button type="button" id="blog_post_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
					<span id="blog_post_page_numbers" class="cred-page-controls"></span>
					<button type="button" id="blog_post_next" class="btn-secondary cred-page-btn">Berikutnya</button>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<div class="admin-box" style="margin-top:10px;">
		<?php
		$archivedEntries = is_array($config['posts_archived'] ?? null) ? array_values($config['posts_archived']) : [];
		?>
		<div class="cred-section-head">
			<h3 style="margin:0; font-size:15px;">Arsip postingan</h3>
			<span class="cred-badge"><?php echo count($archivedEntries); ?> Arsip</span>
		</div>
		<?php if (empty($archivedEntries)): ?>
			<p class="muted-text" style="margin:0;">Belum ada arsip postingan.</p>
		<?php else: ?>
			<div class="cred-toolbar">
				<input type="search" id="blog_archive_search" placeholder="Cari arsip postingan..." autocomplete="off" aria-label="Cari arsip postingan">
				<label class="cred-per-page" for="blog_archive_per_page">
					<span>Tampilkan</span>
					<select id="blog_archive_per_page">
						<option value="5">5</option>
						<option value="10" selected>10</option>
						<option value="25">25</option>
						<option value="50">50</option>
					</select>
					<span>baris</span>
				</label>
			</div>
			<div class="cred-table-wrap">
				<table class="cred-table" id="blog_archive_table">
					<thead>
						<tr>
							<th style="width:44px;">#</th>
							<th>Postingan</th>
							<th style="width:155px;">Diarsipkan</th>
							<th style="width:110px;">Aksi</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($archivedEntries as $idx => $item):
							$archSearch = strtolower(trim((string) ($item['title'] ?? '') . ' ' . ($item['slug'] ?? '')));
						?>
							<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($archSearch, ENT_QUOTES, 'UTF-8'); ?>">
								<td class="cred-row-num muted-text"><?php echo $idx + 1; ?></td>
								<td>
									<div style="font-weight:600;"><?php echo htmlspecialchars($item['title'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if (!empty($item['slug'])): ?><div class="muted-text" style="font-size:11.5px;">/blog/<?php echo htmlspecialchars($item['slug'], ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
								</td>
								<td class="muted-text" style="font-size:12px;">
									<?php if (!empty($item['archived_at'])): ?>
										<time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($item['archived_at'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($item['archived_at'], ENT_QUOTES, 'UTF-8'); ?></time>
									<?php else: ?>
										-
									<?php endif; ?>
								</td>
								<td>
									<div class="cred-actions">
										<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
											<input type="hidden" name="restore_post_idx" value="<?php echo $idx; ?>">
											<?php if (!empty($item['slug'])): ?>
												<input type="hidden" name="restore_post_slug" value="<?php echo htmlspecialchars($item['slug'], ENT_QUOTES, 'UTF-8'); ?>">
											<?php endif; ?>
											<button type="submit" class="btn-secondary cred-page-btn">Pulihkan</button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr id="blog_archive_empty" style="display:none;">
							<td colspan="4" class="cred-empty-row">Tidak ada arsip postingan yang cocok dengan pencarian.</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div id="blog_archive_pagination" class="cred-pagination">
				<span class="muted-text" id="blog_archive_page_info" style="font-size:12px;"></span>
				<div id="blog_archive_page_controls" class="cred-page-controls">
					<button type="button" id="blog_archive_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
					<span id="blog_archive_page_numbers" class="cred-page-controls"></span>
					<button type="button" id="blog_archive_next" class="btn-secondary cred-page-btn">Berikutnya</button>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>

<!-- Modal Tulis / Edit Postingan Blog -->
<?php $blogModalAutoOpen = ($blogEditingIdx >= 0 || !empty($blogDraft['title']) || !empty($blogDraft['body'])); ?>
<div id="blog_editor_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="blog_editor_modal_title" aria-hidden="true" data-auto-open="<?php echo $blogModalAutoOpen ? '1' : '0'; ?>">
	<div class="cred-modal" style="max-width:780px; width:95vw;">
		<div class="cred-modal-head">
			<h3 id="blog_editor_modal_title"><?php echo $blogEditingIdx >= 0 ? 'Edit Postingan' : 'Tulis Postingan Baru'; ?></h3>
		</div>
		<form method="post" class="stack-sm" id="blog-form" data-autosave-key="blog"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="blog_edit_idx" id="blog_edit_idx" value="<?php echo (int) $blogEditingIdx; ?>">
			<?php $__blogManualNotes = ($blogEditingIdx >= 0 && !empty($blogDraft['slug']) && function_exists('seo_corrector_get_manual_notes')) ? seo_corrector_get_manual_notes((string) $blogDraft['slug']) : []; ?>
			<?php if (!empty($__blogManualNotes)): ?>
				<div style="padding:10px 12px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.10); font-size:12.5px;">
					<strong style="color:#fcd34d;">Catatan Manual E-E-A-T (belum terselesaikan di Analisis AI):</strong>
					<ul style="margin:4px 0 0; padding-left:18px;">
						<?php foreach ($__blogManualNotes as $__bmn): ?>
							<li><?php echo htmlspecialchars((string) $__bmn, ENT_QUOTES, 'UTF-8'); ?></li>
						<?php endforeach; ?>
					</ul>
				</div>
			<?php endif; ?>
			<div class="field-grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr));">
				<div>
					<label for="blog_title">Judul</label>
					<input type="text" id="blog_title" name="blog_title" value="<?php echo htmlspecialchars($blogDraft['title'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Judul postingan" required>
				</div>
				<div>
					<label for="blog_slug">Slug (opsional)</label>
					<input type="text" id="blog_slug" name="blog_slug" value="<?php echo htmlspecialchars($blogDraft['slug'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="otomatis dari judul">
					<p class="muted-text" style="margin:4px 0 0;">Dipakai di URL /blog/&lt;slug&gt;</p>
				</div>
				<div>
					<label for="blog_image">Gambar (opsional)</label>
					<input type="text" id="blog_image" name="blog_image" value="<?php echo htmlspecialchars($blogDraft['image'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://...jpg atau data:image/jpeg;base64,...">
					<input type="file" id="blog_image_file" accept="image/*" style="margin-top:6px;">
					<p class="muted-text" style="margin:4px 0 0;">Pilih file untuk diunggah (auto compress <=1MB) atau tempel URL gambar.</p>
					<input type="hidden" id="blog_focal_x" name="blog_focal_x" value="<?php echo htmlspecialchars((string) ($blogDraft['focal_x'] ?? 50), ENT_QUOTES, 'UTF-8'); ?>">
					<input type="hidden" id="blog_focal_y" name="blog_focal_y" value="<?php echo htmlspecialchars((string) ($blogDraft['focal_y'] ?? 50), ENT_QUOTES, 'UTF-8'); ?>">
					<p class="muted-text" id="blog_focal_note" style="margin:4px 0 0;">Titik fokus sampul: otomatis dari deteksi wajah saat unggah.</p>
					<div id="blog_focal_pick" style="position:relative; width:100%; max-width:420px; margin-top:8px; display:none; cursor:crosshair; border:1px solid var(--stroke); border-radius:10px; overflow:hidden;">
						<img id="blog_focal_img" alt="Pratinjau titik fokus sampul" style="display:block; width:100%; height:auto;">
						<span id="blog_focal_marker" style="position:absolute; width:18px; height:18px; border-radius:50%; border:2px solid #fff; background:rgba(56,189,248,0.75); transform:translate(-50%,-50%); pointer-events:none; box-shadow:0 0 0 2px rgba(0,0,0,0.45);"></span>
					</div>
					<p class="muted-text" style="margin:4px 0 0;">Klik pada pratinjau untuk menetapkan titik fokus sampul secara manual (berguna untuk postingan lama).</p>
				</div>
				<div>
					<label for="blog_author_id">Penulis</label>
					<select id="blog_author_id" name="blog_author_id">
						<option value="">Admin UKMI POLMED</option>
						<?php foreach ((authors_load()['authors'] ?? []) as $au): ?>
							<option value="<?php echo htmlspecialchars((string) ($au['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" <?php echo (($blogDraft['author_id'] ?? '') === ($au['id'] ?? '')) ? 'selected' : ''; ?>><?php echo htmlspecialchars((string) (($au['pen_name'] ?? '') !== '' ? $au['pen_name'] : ($au['username'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
				<div class="full">
					<label for="blog_summary">Ringkas</label>
					<textarea id="blog_summary" name="blog_summary" style="min-height:90px;"><?php echo htmlspecialchars($blogDraft['summary'], ENT_QUOTES, 'UTF-8'); ?></textarea>
					<p class="muted-text" style="margin:4px 0 0;">Kosongkan agar diringkas otomatis (180 karakter).</p>
				</div>
				<div class="full">
					<label for="blog_body">Konten</label>
					<textarea id="blog_body" name="blog_body" style="min-height:180px; resize: both;"><?php echo htmlspecialchars($blogDraft['body'], ENT_QUOTES, 'UTF-8'); ?></textarea>
					<div class="inline-actions" style="margin-top:6px; align-items:center;">
						<label class="btn-secondary" style="margin:0; cursor:pointer; width:auto; padding:6px 11px; font-size:12px;">Upload file .md / .docx<input type="file" id="blog_md_file" accept=".md,.markdown,.txt,.docx" style="display:none;"></label>
						<button type="button" id="blog_md_preview_btn" class="btn-secondary" style="width:auto; padding:6px 11px; font-size:12px;">Preview</button>
						<span id="blog_body_info" class="muted-text" style="font-size:12px;"></span>
					</div>
					<div id="blog_md_preview" style="display:none; margin-top:8px; padding:12px; border:1px solid var(--stroke); border-radius:10px; background:var(--panel-soft); max-height:320px; overflow:auto;"></div>
					<p class="muted-text" style="margin:4px 0 0;">Mendukung Markdown sederhana: judul (#), tebal (**bold**), miring (*italic*), kode (`inline`, ```blok```), dan tautan [teks](https://...).</p>
				</div>
			</div>
			<div class="full" style="margin-top:6px;">
				<label style="display:flex; align-items:center; gap:10px;">
					<span>Mode embed HTML</span>
					<label class="toggle">
						<input type="checkbox" id="blog_embed_enabled" name="blog_embed_enabled" value="1" <?php echo !empty($blogDraft['embed_enabled']) ? 'checked' : ''; ?>>
						<span class="slider"></span>
					</label>
				</label>
				<div style="margin-top:10px;">
					<label>Google Drive Folder (bisa lebih dari satu) — token [[GDRIVE0]], [[GDRIVE1]], ...</label>
					<div id="gdrive_list">
						<?php $__gd0 = (array) ($blogDraft['gdrive_folders'] ?? []); if (empty($__gd0) && !empty($blogDraft['gdrive_folder'])) { $__gd0 = [['id' => $blogDraft['gdrive_folder'], 'view' => $blogDraft['gdrive_view'] ?? 'grid']]; } if (empty($__gd0)) { $__gd0 = [['id' => '', 'view' => 'grid']]; } foreach ($__gd0 as $__gd): ?>
						<div class="gdrive-item" style="display:flex; gap:8px; align-items:center; margin-top:6px;">
							<input type="text" name="blog_gdrive_id[]" aria-label="Folder ID Google Drive" value="<?php echo htmlspecialchars((string) ($__gd['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Folder ID" style="flex:1;padding:6px;border-radius:8px;">
							<select name="blog_gdrive_view[]" aria-label="Tampilan Google Drive" style="padding:6px;border-radius:8px;">
								<option value="grid" <?php echo (($__gd['view'] ?? 'grid') === 'grid') ? 'selected' : ''; ?>>Grid</option>
								<option value="list" <?php echo (($__gd['view'] ?? 'grid') === 'list') ? 'selected' : ''; ?>>List</option>
							</select>
							<button type="button" class="remove-gdrive btn-danger-outline" style="border-radius:8px; padding:6px 10px;">Hapus</button>
						</div>
						<?php endforeach; ?>
					</div>
					<button type="button" id="add-gdrive" class="btn-secondary" style="margin-top:6px;">Tambah GDrive</button>
					<p class="muted-text" style="margin:6px 0 0; line-height:1.55;">
						Cara ambil Folder ID: Google Drive → klik kanan folder → <b>Share</b> → <b>General access</b> = <b>Anyone with the link</b> → <b>Copy link</b>; ambil bagian <b>FOLDER-ID</b> dari <code>https://drive.google.com/drive/folders/FOLDER-ID?usp=sharing</code>.
						Tempatkan dengan token <code>[[GDRIVE0]]</code>, <code>[[GDRIVE1]]</code>, dst; tanpa token muncul di akhir.
					</p>
				</div>
				<div id="blog_embed_wrap" style="margin-top:6px; <?php echo !empty($blogDraft['embed_enabled']) ? '' : 'display:none;'; ?>">
					<div style="display:flex; justify-content:space-between; align-items:center; gap:10px; margin-bottom:6px;">
						<label style="margin:0;">Daftar embed (token: [[EMBED0]], [[EMBED1]], ... — Embed 1 memakai [[EMBED0]])</label>
						<button type="button" id="add-embed" class="btn-secondary" style="max-width:180px;">Tambah embed</button>
					</div>
					<div id="blog_embed_list" class="stack-sm">
						<?php
						$embedsDraft = !empty($blogDraft['embeds']) && is_array($blogDraft['embeds']) ? $blogDraft['embeds'] : [];
						if (empty($embedsDraft)) { $embedsDraft = ['']; }
						foreach ($embedsDraft as $idx => $embHtml): ?>
						<div class="embed-item" style="border:1px solid rgba(148,163,184,0.25); padding:10px; border-radius:10px; background: rgba(255,255,255,0.02);">
							<label style="display:block; font-size:13px; color: var(--muted); margin:0 0 4px;">Embed <?php echo $idx + 1; ?></label>
							<textarea name="blog_embed_html[]" aria-label="Kode HTML Embed" style="min-height:120px; font-family: 'SFMono-Regular', Consolas, monospace; width:100%; resize: vertical;" placeholder="&lt;iframe ...&gt;&lt;/iframe&gt;"><?php echo htmlspecialchars($embHtml, ENT_QUOTES, 'UTF-8'); ?></textarea>
							<div style="text-align:right; margin-top:6px;">
								<button type="button" class="remove-embed btn-danger-outline" style="min-width:90px;">Hapus</button>
							</div>
						</div>
						<?php endforeach; ?>
					</div>
					<p class="muted-text" style="margin:4px 0 0;">Letakkan [[EMBED0]], [[EMBED1]], ... di konten sesuai posisi (Embed 1 → [[EMBED0]]). Embed tanpa token muncul di akhir.</p>
				</div>
				<?php $__blogPostAssess = ($blogEditingIdx >= 0 && !empty($blogDraft['slug'])) ? assessments_for_post((string) $blogDraft['slug']) : []; ?>
				<div style="margin-top:12px; border-top:1px dashed var(--stroke); padding-top:10px;">
					<?php if (!empty($__blogPostAssess)): ?>
						<div class="muted-text" style="font-size:12px; margin-bottom:6px;">Pretest/Posttest yang sudah ada:</div>
						<?php foreach ($__blogPostAssess as $as): ?>
							<div style="font-size:12.5px; margin-bottom:4px;"><?php echo htmlspecialchars((string) ($as['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?> (<?php echo count($as['key_cells'] ?? []); ?> sel kunci)</div>
						<?php endforeach; ?>
					<?php endif; ?>
					<label for="blog_pa_xlsx">File Excel tugas &amp; kunci (opsional — beri Fill HITAM pada sel kunci)</label>
					<input type="file" id="blog_pa_xlsx" class="pa_xlsx" accept=".xlsx,.xls,.csv" style="margin-top:6px;">
					<input type="hidden" name="pa_add" value="1">
					<input type="hidden" name="pa_key_cells" class="pa_key_cells" value="">
					<input type="hidden" name="pa_clean_xlsx" class="pa_clean_xlsx" value="">
					<div class="pa_task_preview" style="margin-top:8px;"></div>
				</div>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('blog_editor_modal')" style="width:auto;">Batal</button>
				<button type="button" id="blog_reset" class="btn-secondary" style="width:auto;">Bersihkan formulir</button>
				<button type="submit" name="blog_save" value="1" <?php echo $blogLimitReached ? 'disabled' : ''; ?> style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>

<?php
$defaultAllowlist = [];
$defaultJsonPath = __DIR__ . '/../default.json';
if (is_readable($defaultJsonPath)) {
	$dTmp = json_decode((string) file_get_contents($defaultJsonPath), true);
	if (is_array($dTmp) && !empty($dTmp['embed_script_allowlist']) && is_array($dTmp['embed_script_allowlist'])) {
		$defaultAllowlist = $dTmp['embed_script_allowlist'];
	}
}
$customAllowlist = is_array($config['embed_script_allowlist'] ?? null) ? $config['embed_script_allowlist'] : [];
$activeAllowlistRows = [];
$seenAllowlist = [];
foreach ($customAllowlist as $ch) {
	$chStr = strtolower(trim((string) $ch));
	if ($chStr === '' || isset($seenAllowlist[$chStr])) continue;
	$seenAllowlist[$chStr] = true;
	$activeAllowlistRows[] = ['domain' => $chStr, 'source' => 'Tambahan'];
}
foreach ($defaultAllowlist as $dh) {
	$dhStr = strtolower(trim((string) $dh));
	if ($dhStr === '' || isset($seenAllowlist[$dhStr])) continue;
	$seenAllowlist[$dhStr] = true;
	$activeAllowlistRows[] = ['domain' => $dhStr, 'source' => 'Bawaan'];
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Allowlist Script Embed</h2>
		<span class="cred-badge cred-badge--accent"><?php echo count($activeAllowlistRows); ?> Domain Aktif</span>
	</div>
	<div style="padding:10px 12px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.10); color:#fde68a; font-size:13px; line-height:1.5; margin-bottom:10px;">
		<strong>Peringatan Keamanan:</strong> Mengizinkan domain di daftar ini berarti skrip eksternal (<code>&lt;script src="https://..."&gt;</code>) dari domain tersebut akan dieksekusi di browser pengunjung blog. Hanya tambahkan domain platform terpercaya yang Anda yakini aman. Skrip inline tetap diblokir otomatis.
	</div>
	<div class="cred-toolbar">
		<input type="search" id="allowlist_search" placeholder="Cari domain atau sumber (Tambahan/Bawaan)..." autocomplete="off" aria-label="Cari allowlist domain">
		<label class="cred-per-page" for="allowlist_per_page">
			<span>Tampilkan</span>
			<select id="allowlist_per_page">
				<option value="5">5</option>
				<option value="10" selected>10</option>
				<option value="25">25</option>
				<option value="50">50</option>
			</select>
			<span>baris</span>
		</label>
	</div>
	<div class="cred-table-wrap">
		<table class="cred-table" id="allowlist_table">
			<thead>
				<tr>
					<th style="width:44px;">#</th>
					<th>Domain</th>
					<th style="width:120px;">Sumber</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($activeAllowlistRows as $aIdx => $aRow):
					$aSearch = strtolower($aRow['domain'] . ' ' . $aRow['source']);
				?>
					<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($aSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td class="cred-row-num muted-text"><?php echo $aIdx + 1; ?></td>
						<td><code><?php echo htmlspecialchars($aRow['domain'], ENT_QUOTES, 'UTF-8'); ?></code></td>
						<td>
							<span class="cred-badge <?php echo $aRow['source'] === 'Tambahan' ? 'cred-badge--accent' : ''; ?>"><?php echo htmlspecialchars($aRow['source'], ENT_QUOTES, 'UTF-8'); ?></span>
						</td>
					</tr>
				<?php endforeach; ?>
				<tr id="allowlist_empty" style="display:<?php echo empty($activeAllowlistRows) ? '' : 'none'; ?>;">
					<td colspan="3" class="cred-empty-row">Tidak ada domain yang cocok dengan pencarian.</td>
				</tr>
			</tbody>
		</table>
	</div>
	<div id="allowlist_pagination" class="cred-pagination">
		<span class="muted-text" id="allowlist_page_info" style="font-size:12px;"></span>
		<div id="allowlist_page_controls" class="cred-page-controls">
			<button type="button" id="allowlist_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
			<span id="allowlist_page_numbers" class="cred-page-controls"></span>
			<button type="button" id="allowlist_next" class="btn-secondary cred-page-btn">Berikutnya</button>
		</div>
	</div>
	<div class="inline-actions" style="margin-top:10px;">
		<button type="button" id="open-allowlist-modal" class="btn-secondary">Edit Domain Tambahan</button>
	</div>
</div>

<!-- Modal Edit Allowlist Script Embed -->
<div id="allowlist_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="allowlist_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="allowlist_modal_title">Edit Domain Tambahan Allowlist</h3>
		</div>
		<form method="post" class="stack-sm"><?php echo ukmi_csrf_field(); ?>
			<div>
				<label for="embed_script_allowlist_custom">Domain tambahan admin (satu domain per baris, tanpa <code>https://</code> atau wildcard <code>*</code>)</label>
				<textarea id="embed_script_allowlist_custom" name="embed_script_allowlist_custom" rows="6" placeholder="contoh.com&#10;cdn.contoh.com" style="font-family:'SFMono-Regular', Consolas, monospace;"><?php echo htmlspecialchars(implode("\n", $customAllowlist), ENT_QUOTES, 'UTF-8'); ?></textarea>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('allowlist_edit_modal')" style="width:auto;">Batal</button>
				<button type="submit" name="save_embed_script_allowlist" value="1" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js" integrity="sha384-gzn2n++arkvyhdNLmUf1s6F5NZ8iAbZ7FhIt+Zw7Jlf1n/vNTmZ3+cYr7S4ogyco" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
(function () {
	const blogImageFile = document.getElementById('blog_image_file');
	const blogImageInput = document.getElementById('blog_image');
	const focalXInput = document.getElementById('blog_focal_x');
	const focalYInput = document.getElementById('blog_focal_y');
	const focalNote = document.getElementById('blog_focal_note');
	const focalPick = document.getElementById('blog_focal_pick');
	const focalImg = document.getElementById('blog_focal_img');
	const focalMarker = document.getElementById('blog_focal_marker');
	const blogForm = document.getElementById('blog-form');
	const blogResetBtn = document.getElementById('blog_reset');
	const blogEditIdxInput = document.getElementById('blog_edit_idx');
	const blogEmbedToggle = document.getElementById('blog_embed_enabled');
	const blogEmbedWrap = document.getElementById('blog_embed_wrap');
	const blogEmbedList = document.getElementById('blog_embed_list');
	const blogEmbedAdd = document.getElementById('add-embed');
	if (!blogForm) return;
	const MAX_IMAGE_BYTES = 1000000;
	const dataUrlBytes = (dataUrl) => { const comma = dataUrl.indexOf(','); const base64 = comma === -1 ? dataUrl : dataUrl.slice(comma + 1); return Math.ceil((base64.length * 3) / 4); };
	const loadImageFromFile = (file) => new Promise((resolve, reject) => {
		const reader = new FileReader(); const img = new Image();
		reader.onload = () => { img.onload = () => resolve(img); img.onerror = () => reject(new Error('load')); img.src = reader.result; };
		reader.onerror = () => reject(new Error('read'));
		reader.readAsDataURL(file);
	});
	async function compressImage(file) {
		const img = await loadImageFromFile(file);
		let width = img.naturalWidth || img.width;
		let height = img.naturalHeight || img.height;
		const canvas = document.createElement('canvas');
		const ctx = canvas.getContext('2d');
		const maxDim = 1400;
		if (width > maxDim || height > maxDim) { const s = Math.min(maxDim / width, maxDim / height); width = Math.max(1, Math.round(width * s)); height = Math.max(1, Math.round(height * s)); }
		let quality = 0.9; let dataUrl = '';
		for (let i = 0; i < 6; i++) {
			canvas.width = width; canvas.height = height; ctx.clearRect(0, 0, width, height); ctx.drawImage(img, 0, 0, width, height);
			dataUrl = canvas.toDataURL('image/jpeg', quality);
			if (dataUrlBytes(dataUrl) <= MAX_IMAGE_BYTES) return dataUrl;
			width = Math.max(1, Math.round(width * 0.9)); height = Math.max(1, Math.round(height * 0.9)); quality *= 0.82;
		}
		return dataUrl;
	}
	let faceApiReady = null;
	function ensureFaceApi() {
		if (!window.faceapi) return Promise.reject(new Error('faceapi'));
		if (!faceApiReady) {
			faceApiReady = faceapi.nets.tinyFaceDetector.loadFromUri('https://cdn.jsdelivr.net/gh/justadudewhohacks/face-api.js@0.22.2/weights').then(() => true);
		}
		return faceApiReady;
	}
	function imageFromDataUrl(dataUrl) {
		return new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = () => rej(new Error('img')); i.src = dataUrl; });
	}
	async function autoFocalFromDataUrl(dataUrl) {
		if (!focalXInput || !focalYInput) return;
		try {
			if (focalNote) focalNote.textContent = 'Mendeteksi wajah untuk titik fokus...';
			await ensureFaceApi();
			const img = await imageFromDataUrl(dataUrl);
			const dets = await faceapi.detectAllFaces(img, new faceapi.TinyFaceDetectorOptions({ inputSize: 416, scoreThreshold: 0.4 }));
			const W = img.naturalWidth || img.width, H = img.naturalHeight || img.height;
			if (!dets.length) { focalXInput.value = 50; focalYInput.value = 50; if (focalNote) focalNote.textContent = 'Tidak ada wajah terdeteksi — titik fokus 50%/50%.'; return; }
			let minX = W, maxX = 0, minY = H, maxY = 0;
			dets.forEach((d) => { const b = d.box; minX = Math.min(minX, b.x); maxX = Math.max(maxX, b.x + b.width); minY = Math.min(minY, b.y); maxY = Math.max(maxY, b.y + b.height); });
			const faceCx = (minX + maxX) / 2;
			const faceH = (maxY - minY) || (H * 0.2);
			const bodyTop = minY, bodyBottom = Math.min(maxY + faceH * 2.5, H);
			const fx = Math.max(0, Math.min(100, (faceCx / W) * 100));
			const fy = Math.max(0, Math.min(100, (((bodyTop + bodyBottom) / 2) / H) * 100));
			focalXInput.value = Math.round(fx); focalYInput.value = Math.round(fy);
			if (focalNote) focalNote.textContent = 'Titik fokus sampul: ' + Math.round(fx) + '% / ' + Math.round(fy) + '% (deteksi wajah).';
		} catch (_) {
			if (focalXInput && !focalXInput.value) focalXInput.value = 50;
			if (focalYInput && !focalYInput.value) focalYInput.value = 50;
			if (focalNote) focalNote.textContent = 'Deteksi wajah tidak tersedia — titik fokus 50%/50%.';
		}
	}
	blogImageFile?.addEventListener('change', async (e) => {
		const file = e?.target?.files?.[0]; if (!file) return;
		if (!file.type || !file.type.startsWith('image/')) { uiAlert('File harus berupa gambar.'); e.target.value = ''; return; }
		try {
			const dataUrl = await compressImage(file);
			if (dataUrlBytes(dataUrl) > MAX_IMAGE_BYTES) { uiAlert('Gambar masih di atas 1MB setelah kompres. Pilih file yang lebih kecil.'); }
			else {
				if (blogImageInput) blogImageInput.value = dataUrl;
				await autoFocalFromDataUrl(dataUrl);
				renderFocalPreview();
			}
		} catch (_) { uiAlert('Gagal memproses gambar.'); }
		e.target.value = '';
	});
	function clearBlogForm() {
		if (blogEditIdxInput) blogEditIdxInput.value = -1;
		blogForm.querySelectorAll('input[type="text"], textarea').forEach((el) => { el.value = ''; });
		if (blogImageFile) blogImageFile.value = '';
		if (focalXInput) focalXInput.value = 50;
		if (focalYInput) focalYInput.value = 50;
		if (focalNote) focalNote.textContent = 'Titik fokus sampul: otomatis dari deteksi wajah saat unggah.';
		renderFocalPreview();
		if (blogEmbedToggle) blogEmbedToggle.checked = false;
		syncEmbedVisibility();
		if (blogEmbedList) { blogEmbedList.replaceChildren(); addEmbedItem(''); }
	}
	blogResetBtn?.addEventListener('click', clearBlogForm);
	function syncEmbedVisibility() { if (blogEmbedWrap && blogEmbedToggle) blogEmbedWrap.style.display = blogEmbedToggle.checked ? '' : 'none'; }
	blogEmbedToggle?.addEventListener('change', syncEmbedVisibility);
	syncEmbedVisibility();
	function renumberEmbeds() { blogEmbedList?.querySelectorAll('.embed-item label').forEach((label, idx) => { label.textContent = `Embed ${idx + 1}`; }); }
	function attachEmbedRemoveHandlers() {
		blogEmbedList?.querySelectorAll('.remove-embed').forEach((btn) => {
			btn.onclick = () => {
				const item = btn.closest('.embed-item');
				if (item && blogEmbedList.children.length > 1) { item.remove(); renumberEmbeds(); }
			};
		});
	}
	function addEmbedItem(value = '') {
		if (!blogEmbedList) return;
		const wrapper = document.createElement('div');
		wrapper.className = 'embed-item';
		wrapper.style = 'border:1px solid rgba(148,163,184,0.25); padding:10px; border-radius:10px; background: rgba(255,255,255,0.02);';
		wrapper.innerHTML = `<label style="display:block; font-size:13px; color: var(--muted); margin:0 0 4px;">Embed</label><textarea name="blog_embed_html[]" aria-label="Kode HTML Embed" style="min-height:120px; font-family: 'SFMono-Regular', Consolas, monospace; width:100%; resize: vertical;" placeholder="<iframe ...></iframe>">${String(value).replace(/</g, '&lt;').replace(/>/g, '&gt;')}</textarea><div style="text-align:right; margin-top:6px;"><button type="button" class="remove-embed btn-danger-outline" style="min-width:90px;">Hapus</button></div>`;
		blogEmbedList.appendChild(wrapper);
		renumberEmbeds();
		attachEmbedRemoveHandlers();
	}
	blogEmbedAdd?.addEventListener('click', () => addEmbedItem(''));
	attachEmbedRemoveHandlers();

	var gdriveList = document.getElementById('gdrive_list');
	var gdriveAdd = document.getElementById('add-gdrive');
	function addGdriveItem() {
		if (!gdriveList) return;
		var d = document.createElement('div');
		d.className = 'gdrive-item';
		d.style = 'display:flex; gap:8px; align-items:center; margin-top:6px;';
		d.innerHTML = '<input type="text" name="blog_gdrive_id[]" aria-label="Folder ID Google Drive" placeholder="Folder ID" style="flex:1;padding:6px;border-radius:8px;"><select name="blog_gdrive_view[]" aria-label="Tampilan Google Drive" style="padding:6px;border-radius:8px;"><option value="grid">Grid</option><option value="list">List</option></select><button type="button" class="remove-gdrive btn-danger-outline" style="border-radius:8px; padding:6px 10px;">Hapus</button>';
		gdriveList.appendChild(d);
	}
	gdriveAdd?.addEventListener('click', addGdriveItem);
	gdriveList?.addEventListener('click', function (e) {
		var b = e.target.closest && e.target.closest('.remove-gdrive');
		if (!b) return;
		var it = b.closest('.gdrive-item');
		if (it) it.remove();
	});

	function positionFocalMarker() {
		if (!focalMarker) return;
		const x = parseFloat(focalXInput?.value || '50');
		const y = parseFloat(focalYInput?.value || '50');
		focalMarker.style.left = (isNaN(x) ? 50 : x) + '%';
		focalMarker.style.top = (isNaN(y) ? 50 : y) + '%';
	}
	function renderFocalPreview() {
		if (!focalPick || !focalImg) return;
		const val = (blogImageInput?.value || '').trim();
		if (val.startsWith('data:') || /^https?:\/\//i.test(val)) {
			if (focalImg.getAttribute('src') !== val) focalImg.src = val;
			focalPick.style.display = 'block';
		} else {
			focalPick.style.display = 'none';
		}
		positionFocalMarker();
	}
	focalPick?.addEventListener('click', (e) => {
		const rect = focalPick.getBoundingClientRect();
		if (!rect.width || !rect.height) return;
		const x = Math.max(0, Math.min(100, ((e.clientX - rect.left) / rect.width) * 100));
		const y = Math.max(0, Math.min(100, ((e.clientY - rect.top) / rect.height) * 100));
		if (focalXInput) focalXInput.value = Math.round(x);
		if (focalYInput) focalYInput.value = Math.round(y);
		positionFocalMarker();
		if (focalNote) focalNote.textContent = 'Titik fokus sampul (manual): ' + Math.round(x) + '% / ' + Math.round(y) + '%';
	});
	focalImg?.addEventListener('load', positionFocalMarker);
	renderFocalPreview();
})();
</script>
<script>
(function () {
	function initBlogTables() {
		if (!window.ukmiInitAdminTable) return;
		if (document.getElementById('blog_post_table')) {
			window.ukmiInitAdminTable({
				tableId: 'blog_post_table',
				searchId: 'blog_post_search',
				perPageId: 'blog_post_per_page',
				emptyRowId: 'blog_post_empty',
				paginationId: 'blog_post_pagination',
				pageInfoId: 'blog_post_page_info',
				pageControlsId: 'blog_post_page_controls',
				pageNumbersId: 'blog_post_page_numbers',
				prevId: 'blog_post_prev',
				nextId: 'blog_post_next',
				emptyMessage: 'Tidak ada postingan yang cocok dengan pencarian.'
			});
		}
		if (document.getElementById('blog_archive_table')) {
			window.ukmiInitAdminTable({
				tableId: 'blog_archive_table',
				searchId: 'blog_archive_search',
				perPageId: 'blog_archive_per_page',
				emptyRowId: 'blog_archive_empty',
				paginationId: 'blog_archive_pagination',
				pageInfoId: 'blog_archive_page_info',
				pageControlsId: 'blog_archive_page_controls',
				pageNumbersId: 'blog_archive_page_numbers',
				prevId: 'blog_archive_prev',
				nextId: 'blog_archive_next',
				emptyMessage: 'Tidak ada arsip postingan yang cocok dengan pencarian.'
			});
		}
		if (document.getElementById('allowlist_table')) {
			window.ukmiInitAdminTable({
				tableId: 'allowlist_table',
				searchId: 'allowlist_search',
				perPageId: 'allowlist_per_page',
				emptyRowId: 'allowlist_empty',
				paginationId: 'allowlist_pagination',
				pageInfoId: 'allowlist_page_info',
				pageControlsId: 'allowlist_page_controls',
				pageNumbersId: 'allowlist_page_numbers',
				prevId: 'allowlist_prev',
				nextId: 'allowlist_next',
				emptyMessage: 'Tidak ada domain yang cocok dengan pencarian.'
			});
		}
		var openAllowBtn = document.getElementById('open-allowlist-modal');
		var allowModal = document.getElementById('allowlist_edit_modal');
		if (openAllowBtn) {
			openAllowBtn.onclick = function () {
				if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('allowlist_edit_modal');
				var ta = document.getElementById('embed_script_allowlist_custom');
				if (ta) setTimeout(function () { ta.focus(); }, 60);
			};
		}
		if (allowModal) {
			allowModal.addEventListener('click', function (e) {
				if (e.target === allowModal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('allowlist_edit_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && allowModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('allowlist_edit_modal');
				}
			});
		}
		var openBlogBtn = document.getElementById('open-blog-editor-modal');
		var blogEditorModal = document.getElementById('blog_editor_modal');
		if (openBlogBtn) {
			openBlogBtn.onclick = function () {
				var resetBtn = document.getElementById('blog_reset');
				if (resetBtn) resetBtn.click();
				var modalTitle = document.getElementById('blog_editor_modal_title');
				if (modalTitle) modalTitle.textContent = 'Tulis Postingan Baru';
				if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('blog_editor_modal');
				var titleInp = document.getElementById('blog_title');
				if (titleInp) setTimeout(function () { titleInp.focus(); }, 60);
			};
		}
		if (blogEditorModal) {
			if (blogEditorModal.getAttribute('data-auto-open') === '1' && window.ukmiOpenCredModal) {
				window.ukmiOpenCredModal('blog_editor_modal');
			}
			blogEditorModal.addEventListener('click', function (e) {
				if (e.target === blogEditorModal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('blog_editor_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && blogEditorModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('blog_editor_modal');
				}
			});
		}
		if (window.ukmiFormatLocalTimes) window.ukmiFormatLocalTimes();
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initBlogTables);
	} else {
		initBlogTables();
	}
	document.addEventListener('ukmi:soft-save-done', initBlogTables);
})();
</script>
<script src="https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js" integrity="sha384-Pqp51FUN2/qzfxZxBCtF0stpc9ONI6MYZpVqmo8m20SoaQCzf+arZvACkLkirlPz" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/mammoth@1.8.0/mammoth.browser.min.js" integrity="sha384-/cXAMbzovUIKbBERjPmR3SnPTh8siWr5lsvFYj1Uq4XP0yaJUZJmsh0YXyGv5P0y" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/turndown@7.2.0/dist/turndown.js" integrity="sha384-OGauEFaI5hnS8jXK4qdSGShAUAObMBKoLXgcL1ORhRh7ulx5jPZH35qVpacIEA4Z" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/turndown-plugin-gfm@1.0.2/dist/turndown-plugin-gfm.js" integrity="sha384-2TroN1N6OfLQ+K4qttptnIfMREzUlMa3hW/nZqDZXv7Sm9BkESfGEupDEqCbzyRl" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script src="https://cdn.jsdelivr.net/npm/marked@12.0.2/marked.min.js" integrity="sha384-/TQbtLCAerC3jgaim+N78RZSDYV7ryeoBCVqTuzRrFec2akfBkHS7ACQ3PQhvMVi" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<?php $blogEditorExtrasOnly = true; require_once __DIR__ . '/penulis-panel-scripts.php'; ?>
<script>
(function () {
	function bindAdminBlogExtras() {
		if (window.ukmiInitBlogEditorExtras) {
			window.ukmiInitBlogEditorExtras({
				bodyId: 'blog_body',
				bodyInfoId: 'blog_body_info',
				mdFileId: 'blog_md_file',
				previewBtnId: 'blog_md_preview_btn',
				previewId: 'blog_md_preview',
				embedSelector: 'textarea[name="blog_embed_html[]"]',
				gdriveIdSelector: 'input[name="blog_gdrive_id[]"]',
				gdriveViewSelector: 'select[name="blog_gdrive_view[]"]',
				paXlsxSelector: '#blog_pa_xlsx'
			});
		}
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bindAdminBlogExtras);
	else bindAdminBlogExtras();
	document.addEventListener('ukmi:soft-save-done', bindAdminBlogExtras);
})();
</script>
