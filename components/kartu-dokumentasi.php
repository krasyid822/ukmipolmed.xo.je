<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['doc_speed_mode'])) {
		$tags = (array) ($_POST['doc_tag'] ?? []);
		$titles = (array) ($_POST['doc_title'] ?? []);
		$descs = (array) ($_POST['doc_desc'] ?? []);
		$urls = (array) ($_POST['doc_url'] ?? []);
		$thumbs = (array) ($_POST['doc_thumb'] ?? []);
		$isDefs = (array) ($_POST['doc_is_default'] ?? []);

		$newDocs = [];
		foreach ($titles as $i => $titleVal) {
			$title = trim((string) $titleVal);
			$tag = trim((string) ($tags[$i] ?? 'Dokumentasi'));
			$desc = trim((string) ($descs[$i] ?? ''));
			$url = trim((string) ($urls[$i] ?? ''));
			$thumb = trim((string) ($thumbs[$i] ?? ''));
			if ($title === '' && $desc === '' && $url === '') continue;
			$item = [
				'tag' => $tag ?: 'Dokumentasi',
				'title' => $title ?: 'Judul dokumentasi',
				'description' => $desc ?: 'Deskripsi dokumentasi.',
				'url' => $url ?: '#',
				'thumb' => $thumb,
			];
			if (!empty($isDefs[$i])) {
				$item['is_default'] = 1;
			}
			$newDocs[] = $item;
			if (count($newDocs) >= 10) break;
		}

		$archTags = (array) ($_POST['doc_archive_tag'] ?? []);
		$archTitles = (array) ($_POST['doc_archive_title'] ?? []);
		$archDescs = (array) ($_POST['doc_archive_desc'] ?? []);
		$archUrls = (array) ($_POST['doc_archive_url'] ?? []);
		$archThumbs = (array) ($_POST['doc_archive_thumb'] ?? []);
		$archDefs = (array) ($_POST['doc_archive_default'] ?? []);
		$archAts = (array) ($_POST['doc_archive_at'] ?? []);
		$newArchive = [];
		foreach ($archTitles as $i => $aTitleVal) {
			$aTitle = trim((string) $aTitleVal);
			$aTag = trim((string) ($archTags[$i] ?? 'Dokumentasi'));
			$aDesc = trim((string) ($archDescs[$i] ?? ''));
			$aUrl = trim((string) ($archUrls[$i] ?? ''));
			$aThumb = trim((string) ($archThumbs[$i] ?? ''));
			if ($aTitle === '' && $aDesc === '' && $aUrl === '') continue;
			$aItem = [
				'tag' => $aTag ?: 'Dokumentasi',
				'title' => $aTitle ?: 'Judul dokumentasi',
				'description' => $aDesc ?: 'Deskripsi dokumentasi.',
				'url' => $aUrl ?: '#',
				'thumb' => $aThumb,
				'archived_at' => trim((string) ($archAts[$i] ?? '')) ?: date('c'),
			];
			if (!empty($archDefs[$i])) {
				$aItem['is_default'] = 1;
			}
			$newArchive[] = $aItem;
			if (count($newArchive) >= 50) break;
		}

		$docs = $newDocs;
		$config['docs'] = $docs;
		$config['docs_archive'] = $newArchive;

		$postedSpeedMode = (($_POST['doc_speed_mode'] ?? 'preset') === 'custom') ? 'custom' : 'preset';
		$postedSpeedPreset = in_array($_POST['doc_speed_preset'] ?? 'normal', ['slow', 'normal', 'fast'], true)
			? (string) $_POST['doc_speed_preset']
			: 'normal';
		$postedSpeedCustom = max(10, min(200, (int) ($_POST['doc_speed_custom'] ?? 52)));
		$postedMentoringCount = max(1, min(20, (int) ($_POST['doc_mentoring_count'] ?? 4)));
		$docsSettings = [
			'auto_scroll' => isset($_POST['doc_auto_scroll']),
			'speed_mode' => $postedSpeedMode,
			'speed_preset' => $postedSpeedPreset,
			'speed_custom' => $postedSpeedCustom,
			'mentoring_enabled' => isset($_POST['doc_mentoring_enabled']),
			'mentoring_count' => $postedMentoringCount,
			'mentoring_clickable' => isset($_POST['doc_mentoring_clickable']),
		];
		$config['docs_settings'] = $docsSettings;

		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan dokumentasi.';
		} else {
			$message = 'Kartu dokumentasi diperbarui.';
			appendLog($config, $configPath, 'docs-updated', $maxLogs, $archiveLimitDays);
		}
	}
	return;
}
?>
<form method="post" class="stack-sm" id="docs-form" data-autosave-key="docs"><?php echo ukmi_csrf_field(); ?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Kartu dokumentasi kegiatan (maks 10)</h2>
		<span class="cred-badge cred-badge--accent"><?php echo count($docs); ?> Kartu</span>
	</div>
		<?php
		$dsAutoScroll = !isset($docsSettings) || !empty($docsSettings['auto_scroll']);
		$dsSpeedMode = ($docsSettings['speed_mode'] ?? 'preset') === 'custom' ? 'custom' : 'preset';
		$dsSpeedPreset = in_array($docsSettings['speed_preset'] ?? 'normal', ['slow', 'normal', 'fast'], true) ? $docsSettings['speed_preset'] : 'normal';
		$dsSpeedCustom = max(10, min(200, (int) ($docsSettings['speed_custom'] ?? 52)));
		$dsMentoringEnabled = !empty($docsSettings['mentoring_enabled']);
		$dsMentoringCount = max(1, min(20, (int) ($docsSettings['mentoring_count'] ?? 4)));
		$dsMentoringClickable = !empty($docsSettings['mentoring_clickable']);
		?>
		<div class="cred-toolbar">
			<input type="search" id="docs_card_search" placeholder="Cari tag, judul, deskripsi, atau link..." aria-label="Cari kartu dokumentasi">
			<label class="cred-per-page" for="docs_card_per_page">
				<span>Tampilkan</span>
				<select id="docs_card_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>
		<div class="cred-table-wrap">
			<table class="cred-table" id="docs_card_table">
				<thead>
					<tr>
						<th style="width:44px;">#</th>
						<th>Kartu</th>
						<th>Link</th>
						<th style="width:140px;">Aksi</th>
					</tr>
				</thead>
				<tbody id="doc-list">
					<?php foreach ($docs as $docIdx => $doc):
						$isProtectedDoc = !empty($doc['is_default']) || ($docIdx < count($docDefaults) && ($doc['title'] ?? '') === ($docDefaults[$docIdx]['title'] ?? ''));
						$dTag = (string) ($doc['tag'] ?? '');
						$dTitle = (string) ($doc['title'] ?? '');
						$dDesc = (string) ($doc['description'] ?? '');
						$dUrl = (string) ($doc['url'] ?? '');
						$dThumb = (string) ($doc['thumb'] ?? '');
						$dSearch = strtolower(trim($dTag . ' ' . $dTitle . ' ' . $dDesc . ' ' . $dUrl));
					?>
					<tr class="doc-item cred-data-row" data-search="<?php echo htmlspecialchars($dSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td class="muted-text">
							<span class="cred-row-num"><?php echo $docIdx + 1; ?></span>
							<input type="hidden" name="doc_tag[]" value="<?php echo htmlspecialchars($dTag, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="doc_title[]" value="<?php echo htmlspecialchars($dTitle, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="doc_desc[]" value="<?php echo htmlspecialchars($dDesc, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="doc_url[]" value="<?php echo htmlspecialchars($dUrl, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="doc_thumb[]" value="<?php echo htmlspecialchars($dThumb, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="doc_is_default[]" value="<?php echo $isProtectedDoc ? '1' : '0'; ?>">
						</td>
						<td>
							<div style="font-weight:600;"><?php echo htmlspecialchars($dTitle !== '' ? $dTitle : '-', ENT_QUOTES, 'UTF-8'); ?></div>
							<?php if ($dTag !== ''): ?><div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($dTag, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
							<?php if ($dDesc !== ''): ?><div class="muted-text" style="font-size:12px; max-width:340px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($dDesc, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
						</td>
						<td style="max-width:260px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-size:12px;">
							<?php if ($dUrl !== ''): ?>
								<a href="<?php echo htmlspecialchars($dUrl, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" style="color:var(--accent);"><?php echo htmlspecialchars($dUrl, ENT_QUOTES, 'UTF-8'); ?></a>
							<?php else: ?>
								<span class="muted-text">-</span>
							<?php endif; ?>
						</td>
						<td>
							<div class="cred-actions">
								<?php if (!$isProtectedDoc): ?>
									<button type="button" class="btn-secondary cred-edit-doc-btn">Edit</button>
								<?php endif; ?>
								<button type="button" class="btn-secondary cred-doc-archive-btn">Arsipkan</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="docs_card_empty" style="display:none;">
						<td colspan="4" class="muted-text" style="text-align:center; padding:16px;">Tidak ada kartu yang cocok dengan pencarian.</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div id="docs_card_pagination" class="cred-pagination">
			<span class="muted-text" id="docs_card_page_info" style="font-size:12px;"></span>
			<div id="docs_card_page_controls" class="cred-page-controls">
				<button type="button" id="docs_card_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="docs_card_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="docs_card_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
		<div class="inline-actions" style="margin-top: 6px;">
			<button type="button" id="add-doc" class="btn-secondary">Tambah kartu</button>
			<button type="button" class="btn-secondary" onclick="window.ukmiOpenCredModal && window.ukmiOpenCredModal('docs_settings_modal')" aria-label="Pengaturan gulir &amp; dokumentasi mentoring" title="Pengaturan gulir &amp; dokumentasi mentoring" style="display:inline-flex; align-items:center; justify-content:center; padding:8px 10px;">
				<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="4" y1="21" x2="4" y2="14"/><line x1="4" y1="10" x2="4" y2="3"/><line x1="12" y1="21" x2="12" y2="12"/><line x1="12" y1="8" x2="12" y2="3"/><line x1="20" y1="21" x2="20" y2="16"/><line x1="20" y1="12" x2="20" y2="3"/><line x1="1" y1="14" x2="7" y2="14"/><line x1="9" y1="8" x2="15" y2="8"/><line x1="17" y1="16" x2="23" y2="16"/></svg>
			</button>
			<button type="submit">Simpan</button>
		</div>
		<p class="muted-text" style="margin:4px 0 0;">Maksimal 10 kartu aktif. Kartu bawaan tidak dapat dihapus permanen, tetapi dapat diarsipkan.</p>

		<?php $docsArchive = is_array($config['docs_archive'] ?? null) ? $config['docs_archive'] : []; ?>
		<div class="admin-box" style="margin-top:12px;">
			<div class="cred-section-head">
				<h3 style="margin:0; font-size:14px;">Arsip kartu dokumentasi</h3>
				<span class="cred-badge cred-badge--muted"><?php echo count($docsArchive); ?> Arsip</span>
			</div>
			<div class="cred-toolbar">
				<input type="search" id="docs_archive_search" placeholder="Cari arsip kartu dokumentasi..." aria-label="Cari arsip kartu dokumentasi">
				<label class="cred-per-page" for="docs_archive_per_page">
					<span>Tampilkan</span>
					<select id="docs_archive_per_page">
						<option value="5">5</option>
						<option value="10" selected>10</option>
						<option value="25">25</option>
						<option value="50">50</option>
					</select>
					<span>baris</span>
				</label>
			</div>
			<div class="cred-table-wrap">
				<table class="cred-table" id="docs_archive_table">
					<thead>
						<tr>
							<th style="width:44px;">#</th>
							<th>Kartu</th>
							<th>Diarsipkan</th>
							<th style="width:160px;">Aksi</th>
						</tr>
					</thead>
					<tbody id="doc-archive-list">
						<?php foreach ($docsArchive as $aIdx => $aDoc):
							$aTag = (string) ($aDoc['tag'] ?? '');
							$aTitle = (string) ($aDoc['title'] ?? '');
							$aDesc = (string) ($aDoc['description'] ?? '');
							$aUrl = (string) ($aDoc['url'] ?? '');
							$aThumb = (string) ($aDoc['thumb'] ?? '');
							$aIsDef = !empty($aDoc['is_default']);
							$aAt = (string) ($aDoc['archived_at'] ?? '-');
							$aSearch = strtolower(trim($aTag . ' ' . $aTitle . ' ' . $aDesc . ' ' . $aUrl));
						?>
						<tr class="doc-archive-item cred-data-row" data-search="<?php echo htmlspecialchars($aSearch, ENT_QUOTES, 'UTF-8'); ?>">
							<td class="muted-text">
								<span class="cred-row-num"><?php echo $aIdx + 1; ?></span>
								<input type="hidden" name="doc_archive_tag[]" value="<?php echo htmlspecialchars($aTag, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="doc_archive_title[]" value="<?php echo htmlspecialchars($aTitle, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="doc_archive_desc[]" value="<?php echo htmlspecialchars($aDesc, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="doc_archive_url[]" value="<?php echo htmlspecialchars($aUrl, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="doc_archive_thumb[]" value="<?php echo htmlspecialchars($aThumb, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="doc_archive_default[]" value="<?php echo $aIsDef ? '1' : '0'; ?>">
								<input type="hidden" name="doc_archive_at[]" value="<?php echo htmlspecialchars($aAt, ENT_QUOTES, 'UTF-8'); ?>">
							</td>
							<td>
								<div style="font-weight:600;"><?php echo htmlspecialchars($aTitle !== '' ? $aTitle : '-', ENT_QUOTES, 'UTF-8'); ?></div>
								<?php if ($aTag !== ''): ?><div class="muted-text" style="font-size:11.5px;"><?php echo htmlspecialchars($aTag, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
							</td>
							<td class="muted-text" style="white-space:nowrap; font-size:12px;">
								<?php if ($aAt !== '' && $aAt !== '-'): ?>
									<time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($aAt, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($aAt, ENT_QUOTES, 'UTF-8'); ?></time>
								<?php else: ?>
									-
								<?php endif; ?>
							</td>
							<td>
								<div class="cred-actions">
									<button type="button" class="btn-secondary cred-doc-restore-btn">Pulihkan</button>
									<?php if (!$aIsDef): ?>
										<button type="button" class="btn-danger-outline cred-doc-delete-archive-btn">Hapus</button>
									<?php endif; ?>
								</div>
							</td>
						</tr>
						<?php endforeach; ?>
						<tr id="docs_archive_empty" style="display:<?php echo empty($docsArchive) ? '' : 'none'; ?>;">
							<td colspan="4" class="muted-text" style="text-align:center; padding:16px;">Belum ada arsip kartu dokumentasi.</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div id="docs_archive_pagination" class="cred-pagination">
				<span class="muted-text" id="docs_archive_page_info" style="font-size:12px;"></span>
				<div id="docs_archive_page_controls" class="cred-page-controls">
					<button type="button" id="docs_archive_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
					<span id="docs_archive_page_numbers" class="cred-page-controls"></span>
					<button type="button" id="docs_archive_next" class="btn-secondary cred-page-btn">Berikutnya</button>
				</div>
			</div>
		</div>
</div>

<!-- Modal Pengaturan Gulir & Dokumentasi Mentoring -->
<div id="docs_settings_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="docs_settings_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="docs_settings_modal_title">Pengaturan Gulir &amp; Dokumentasi Mentoring</h3>
		</div>
		<div class="stack-sm">
			<label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
				<input type="checkbox" name="doc_auto_scroll" value="1" <?php echo $dsAutoScroll ? 'checked' : ''; ?>>
				<span>Aktifkan gulir otomatis horizontal (looping)</span>
			</label>
			<div>
				<label>Mode kecepatan gulir</label>
				<input type="hidden" name="doc_speed_mode" id="doc_speed_mode" value="<?php echo htmlspecialchars($dsSpeedMode, ENT_QUOTES, 'UTF-8'); ?>">
				<div class="cred-actions" id="doc_speed_mode_toggle" style="margin-top:4px;">
					<button type="button" class="btn-secondary cred-page-btn<?php echo $dsSpeedMode === 'preset' ? ' is-active' : ''; ?>" data-speed-mode="preset">Preset</button>
					<button type="button" class="btn-secondary cred-page-btn<?php echo $dsSpeedMode === 'custom' ? ' is-active' : ''; ?>" data-speed-mode="custom">Kustom (px/s)</button>
				</div>
			</div>
			<div id="doc-speed-preset-wrap">
				<label>Preset kecepatan</label>
				<input type="hidden" name="doc_speed_preset" id="doc_speed_preset" value="<?php echo htmlspecialchars($dsSpeedPreset, ENT_QUOTES, 'UTF-8'); ?>">
				<div class="cred-actions" id="doc_speed_preset_toggle" style="margin-top:4px;">
					<button type="button" class="btn-secondary cred-page-btn<?php echo $dsSpeedPreset === 'slow' ? ' is-active' : ''; ?>" data-speed-preset="slow">Lambat (28 px/s)</button>
					<button type="button" class="btn-secondary cred-page-btn<?php echo $dsSpeedPreset === 'normal' ? ' is-active' : ''; ?>" data-speed-preset="normal">Sedang (52 px/s)</button>
					<button type="button" class="btn-secondary cred-page-btn<?php echo $dsSpeedPreset === 'fast' ? ' is-active' : ''; ?>" data-speed-preset="fast">Cepat (85 px/s)</button>
				</div>
			</div>
			<div id="doc-speed-custom-wrap">
				<label for="doc_speed_custom">Kecepatan kustom (10–200 px/s)</label>
				<input type="number" id="doc_speed_custom" name="doc_speed_custom" min="10" max="200" value="<?php echo (int) $dsSpeedCustom; ?>">
			</div>
			<hr style="border:0; border-top:1px solid var(--stroke); margin:4px 0;">
			<label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
				<input type="checkbox" name="doc_mentoring_enabled" id="doc_mentoring_enabled" value="1" <?php echo $dsMentoringEnabled ? 'checked' : ''; ?>>
				<span>Tarik foto dokumentasi acak dari projek laporan mentoring</span>
			</label>
			<div id="doc-mentoring-options" class="stack-sm">
				<div>
					<label for="doc_mentoring_count">Jumlah foto mentoring (1–20)</label>
					<input type="number" id="doc_mentoring_count" name="doc_mentoring_count" min="1" max="20" value="<?php echo (int) $dsMentoringCount; ?>">
				</div>
				<label style="display:flex; align-items:center; gap:8px; font-size:13px; cursor:pointer;">
					<input type="checkbox" name="doc_mentoring_clickable" value="1" <?php echo $dsMentoringClickable ? 'checked' : ''; ?>>
					<span>Izinkan kartu mentoring diklik ke detail laporan (view.php)</span>
				</label>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('docs_settings_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</div>
	</div>
</div>
</form>

<!-- Modal Edit / Tambah Kartu Dokumentasi -->
<div id="doc_card_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="doc_card_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="doc_card_modal_title">Edit Kartu Dokumentasi</h3>
		</div>
		<form class="stack-sm" id="doc_card_modal_form">
			<div>
				<label for="modal_doc_tag">Tag</label>
				<input type="text" id="modal_doc_tag" placeholder="Tag">
			</div>
			<div>
				<label for="modal_doc_title">Judul</label>
				<input type="text" id="modal_doc_title" required placeholder="Judul kartu">
			</div>
			<div>
				<label for="modal_doc_desc">Deskripsi</label>
				<textarea id="modal_doc_desc" rows="3" placeholder="Deskripsi singkat"></textarea>
			</div>
			<div>
				<label for="modal_doc_url">Link</label>
				<input type="text" id="modal_doc_url" placeholder="https://...">
			</div>
			<div>
				<label for="modal_doc_thumb">Thumbnail (opsional)</label>
				<input type="text" id="modal_doc_thumb" placeholder="Kosongkan untuk otomatis dari link tujuan">
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('doc_card_edit_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	function initDocsUI() {
		var mainForm = document.getElementById('docs-form');
		var docList = document.getElementById('doc-list');
		var docArchiveList = document.getElementById('doc-archive-list');
		var addDoc = document.getElementById('add-doc');
		var modal = document.getElementById('doc_card_edit_modal');
		var modalForm = document.getElementById('doc_card_modal_form');
		var activeRow = null;

		function updateDocLimitState() {
			if (!addDoc || !docList) return;
			addDoc.disabled = docList.querySelectorAll('tr.doc-item').length >= 10;
			addDoc.title = addDoc.disabled ? 'Maksimal 10 kartu' : '';
		}

		function openDocModal(row) {
			activeRow = row;
			document.getElementById('doc_card_modal_title').textContent = row ? 'Edit Kartu Dokumentasi' : 'Tambah Kartu Dokumentasi';
			document.getElementById('modal_doc_tag').value = row ? (row.querySelector('input[name="doc_tag[]"]')?.value || '') : '';
			document.getElementById('modal_doc_title').value = row ? (row.querySelector('input[name="doc_title[]"]')?.value || '') : '';
			document.getElementById('modal_doc_desc').value = row ? (row.querySelector('input[name="doc_desc[]"]')?.value || '') : '';
			document.getElementById('modal_doc_url').value = row ? (row.querySelector('input[name="doc_url[]"]')?.value || '') : '';
			document.getElementById('modal_doc_thumb').value = row ? (row.querySelector('input[name="doc_thumb[]"]')?.value || '') : '';
			if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('doc_card_edit_modal');
		}

		function bindDocRowButtons() {
			if (docList) {
				docList.querySelectorAll('.cred-edit-doc-btn').forEach(function (btn) {
					btn.onclick = function () { openDocModal(btn.closest('tr.doc-item')); };
				});
				docList.querySelectorAll('.cred-doc-archive-btn').forEach(function (btn) {
					btn.onclick = function () {
						var row = btn.closest('tr.doc-item');
						if (!row || !docArchiveList) return;
						var tag = row.querySelector('input[name="doc_tag[]"]')?.value || '';
						var title = row.querySelector('input[name="doc_title[]"]')?.value || '';
						var desc = row.querySelector('input[name="doc_desc[]"]')?.value || '';
						var url = row.querySelector('input[name="doc_url[]"]')?.value || '';
						var thumb = row.querySelector('input[name="doc_thumb[]"]')?.value || '';
						var isDef = row.querySelector('input[name="doc_is_default[]"]')?.value === '1';
						var nowIso = new Date().toISOString();

						var tb = document.createElement('tbody');
						tb.innerHTML = '<tr class="doc-archive-item cred-data-row cred-row-pending">' +
							'<td class="muted-text"><span class="cred-row-num">1</span>' +
							'<input type="hidden" name="doc_archive_tag[]">' +
							'<input type="hidden" name="doc_archive_title[]">' +
							'<input type="hidden" name="doc_archive_desc[]">' +
							'<input type="hidden" name="doc_archive_url[]">' +
							'<input type="hidden" name="doc_archive_thumb[]">' +
							'<input type="hidden" name="doc_archive_default[]">' +
							'<input type="hidden" name="doc_archive_at[]"></td>' +
							'<td><div style="font-weight:600;"></div><div class="muted-text" style="font-size:11.5px;"></div></td>' +
							'<td class="muted-text" style="white-space:nowrap; font-size:12px;">Baru diarsipkan</td>' +
							'<td><div class="cred-actions"><button type="button" class="btn-secondary cred-doc-restore-btn">Pulihkan</button>' +
							(isDef ? '' : '<button type="button" class="btn-danger-outline cred-doc-delete-archive-btn">Hapus</button>') +
							'</div></td></tr>';
						var newArch = tb.firstElementChild;
						newArch.querySelector('input[name="doc_archive_tag[]"]').value = tag;
						newArch.querySelector('input[name="doc_archive_title[]"]').value = title;
						newArch.querySelector('input[name="doc_archive_desc[]"]').value = desc;
						newArch.querySelector('input[name="doc_archive_url[]"]').value = url;
						newArch.querySelector('input[name="doc_archive_thumb[]"]').value = thumb;
						newArch.querySelector('input[name="doc_archive_default[]"]').value = isDef ? '1' : '0';
						newArch.querySelector('input[name="doc_archive_at[]"]').value = nowIso;
						var c1 = newArch.querySelectorAll('td')[1].children;
						c1[0].textContent = title || '-';
						c1[1].textContent = tag;

						row.remove();
						var emptyArch = document.getElementById('docs_archive_empty');
						if (emptyArch) emptyArch.style.display = 'none';
						docArchiveList.insertBefore(newArch, docArchiveList.firstChild);
						updateDocLimitState();
						bindDocRowButtons();
					};
				});
			}
			if (docArchiveList) {
				docArchiveList.querySelectorAll('.cred-doc-restore-btn').forEach(function (btn) {
					btn.onclick = function () {
						var row = btn.closest('tr.doc-archive-item');
						if (!row || !docList) return;
						if (docList.querySelectorAll('tr.doc-item').length >= 10) {
							if (window.uiAlert) uiAlert('Maksimal 10 kartu aktif.');
							return;
						}
						var tag = row.querySelector('input[name="doc_archive_tag[]"]')?.value || '';
						var title = row.querySelector('input[name="doc_archive_title[]"]')?.value || '';
						var desc = row.querySelector('input[name="doc_archive_desc[]"]')?.value || '';
						var url = row.querySelector('input[name="doc_archive_url[]"]')?.value || '';
						var thumb = row.querySelector('input[name="doc_archive_thumb[]"]')?.value || '';
						var isDef = row.querySelector('input[name="doc_archive_default[]"]')?.value === '1';

						var tb = document.createElement('tbody');
						tb.innerHTML = '<tr class="doc-item cred-data-row cred-row-pending">' +
							'<td class="muted-text"><span class="cred-row-num"></span>' +
							'<input type="hidden" name="doc_tag[]">' +
							'<input type="hidden" name="doc_title[]">' +
							'<input type="hidden" name="doc_desc[]">' +
							'<input type="hidden" name="doc_url[]">' +
							'<input type="hidden" name="doc_thumb[]">' +
							'<input type="hidden" name="doc_is_default[]"></td>' +
							'<td><div style="font-weight:600;"></div><div class="muted-text" style="font-size:11.5px;"></div></td>' +
							'<td class="muted-text" style="font-size:12px;"></td>' +
							'<td><div class="cred-actions">' +
							(isDef ? '' : '<button type="button" class="btn-secondary cred-edit-doc-btn">Edit</button>') +
							'<button type="button" class="btn-secondary cred-doc-archive-btn">Arsipkan</button>' +
							'</div></td></tr>';
						var newAct = tb.firstElementChild;
						newAct.querySelector('input[name="doc_tag[]"]').value = tag;
						newAct.querySelector('input[name="doc_title[]"]').value = title;
						newAct.querySelector('input[name="doc_desc[]"]').value = desc;
						newAct.querySelector('input[name="doc_url[]"]').value = url;
						newAct.querySelector('input[name="doc_thumb[]"]').value = thumb;
						newAct.querySelector('input[name="doc_is_default[]"]').value = isDef ? '1' : '0';
						var c1 = newAct.querySelectorAll('td')[1].children;
						c1[0].textContent = title || '-';
						c1[1].textContent = tag;
						newAct.querySelectorAll('td')[2].textContent = url || '-';

						row.remove();
						var emptyAct = document.getElementById('docs_card_empty');
						if (emptyAct && emptyAct.parentNode === docList) {
							docList.insertBefore(newAct, emptyAct);
						} else {
							docList.appendChild(newAct);
						}
						updateDocLimitState();
						bindDocRowButtons();
					};
				});
				docArchiveList.querySelectorAll('.cred-doc-delete-archive-btn').forEach(function (btn) {
					btn.onclick = function () {
						var row = btn.closest('tr.doc-archive-item');
						if (row) row.remove();
					};
				});
			}
		}
		bindDocRowButtons();

		if (addDoc) {
			addDoc.onclick = function () {
				if (docList && docList.querySelectorAll('tr.doc-item').length >= 10) return;
				openDocModal(null);
			};
		}

		if (modalForm && mainForm && docList) {
			modalForm.onsubmit = function (e) {
				e.preventDefault();
				if (!activeRow) {
					var tbody = document.createElement('tbody');
					tbody.innerHTML = '<tr class="doc-item cred-data-row"><td><input type="hidden" name="doc_tag[]"><input type="hidden" name="doc_title[]"><input type="hidden" name="doc_desc[]"><input type="hidden" name="doc_url[]"><input type="hidden" name="doc_thumb[]"></td><td></td><td></td><td></td></tr>';
					activeRow = tbody.firstElementChild;
					docList.appendChild(activeRow);
				}
				activeRow.querySelector('input[name="doc_tag[]"]').value = document.getElementById('modal_doc_tag').value.trim();
				activeRow.querySelector('input[name="doc_title[]"]').value = document.getElementById('modal_doc_title').value.trim();
				activeRow.querySelector('input[name="doc_desc[]"]').value = document.getElementById('modal_doc_desc').value.trim();
				activeRow.querySelector('input[name="doc_url[]"]').value = document.getElementById('modal_doc_url').value.trim();
				activeRow.querySelector('input[name="doc_thumb[]"]').value = document.getElementById('modal_doc_thumb').value.trim();
				if (window.ukmiCloseCredModal) window.ukmiCloseCredModal('doc_card_edit_modal');
				if (typeof mainForm.requestSubmit === 'function') mainForm.requestSubmit(); else mainForm.submit();
			};
		}

		if (modal) {
			modal.addEventListener('click', function (e) {
				if (e.target === modal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('doc_card_edit_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && modal.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('doc_card_edit_modal');
				}
			});
		}

		updateDocLimitState();

		var speedModeEl = document.getElementById('doc_speed_mode');
		var speedToggleWrap = document.getElementById('doc_speed_mode_toggle');
		var speedPresetWrap = document.getElementById('doc-speed-preset-wrap');
		var speedCustomWrap = document.getElementById('doc-speed-custom-wrap');
		function syncSpeedModeUI() {
			if (!speedModeEl || !speedPresetWrap || !speedCustomWrap) return;
			var isCustom = speedModeEl.value === 'custom';
			speedPresetWrap.style.display = isCustom ? 'none' : '';
			speedCustomWrap.style.display = isCustom ? '' : 'none';
			if (speedToggleWrap) {
				speedToggleWrap.querySelectorAll('[data-speed-mode]').forEach(function (btn) {
					btn.classList.toggle('is-active', btn.getAttribute('data-speed-mode') === speedModeEl.value);
				});
			}
		}
		if (speedModeEl) {
			if (speedToggleWrap) {
				speedToggleWrap.querySelectorAll('[data-speed-mode]').forEach(function (btn) {
					btn.addEventListener('click', function () {
						speedModeEl.value = btn.getAttribute('data-speed-mode') || 'preset';
						speedModeEl.dispatchEvent(new Event('change', { bubbles: true }));
					});
				});
			}
			speedModeEl.addEventListener('change', syncSpeedModeUI);
			syncSpeedModeUI();
		}

		var speedPresetEl = document.getElementById('doc_speed_preset');
		var speedPresetToggleWrap = document.getElementById('doc_speed_preset_toggle');
		if (speedPresetEl && speedPresetToggleWrap) {
			speedPresetToggleWrap.querySelectorAll('[data-speed-preset]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					var val = btn.getAttribute('data-speed-preset') || 'normal';
					speedPresetEl.value = val;
					speedPresetToggleWrap.querySelectorAll('[data-speed-preset]').forEach(function (b) {
						b.classList.toggle('is-active', b === btn);
					});
					speedPresetEl.dispatchEvent(new Event('change', { bubbles: true }));
				});
			});
		}

		var mentoringToggleEl = document.getElementById('doc_mentoring_enabled');
		var mentoringOptsEl = document.getElementById('doc-mentoring-options');
		function syncMentoringUI() {
			if (!mentoringToggleEl || !mentoringOptsEl) return;
			mentoringOptsEl.style.opacity = mentoringToggleEl.checked ? '1' : '0.5';
			mentoringOptsEl.querySelectorAll('input').forEach(function (inp) {
				inp.disabled = !mentoringToggleEl.checked;
			});
		}
		if (mentoringToggleEl) {
			mentoringToggleEl.addEventListener('change', syncMentoringUI);
			syncMentoringUI();
		}

		var settingsModal = document.getElementById('docs_settings_modal');
		if (settingsModal) {
			settingsModal.addEventListener('click', function (e) {
				if (e.target === settingsModal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('docs_settings_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && settingsModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('docs_settings_modal');
				}
			});
		}

		if (window.ukmiInitAdminTable) {
			window.ukmiInitAdminTable({
				tableId: 'docs_card_table',
				searchId: 'docs_card_search',
				perPageId: 'docs_card_per_page',
				emptyRowId: 'docs_card_empty',
				paginationId: 'docs_card_pagination',
				pageInfoId: 'docs_card_page_info',
				pageControlsId: 'docs_card_page_controls',
				pageNumbersId: 'docs_card_page_numbers',
				prevId: 'docs_card_prev',
				nextId: 'docs_card_next',
				itemLabel: 'kartu'
			});
			window.ukmiInitAdminTable({
				tableId: 'docs_archive_table',
				searchId: 'docs_archive_search',
				perPageId: 'docs_archive_per_page',
				emptyRowId: 'docs_archive_empty',
				paginationId: 'docs_archive_pagination',
				pageInfoId: 'docs_archive_page_info',
				pageControlsId: 'docs_archive_page_controls',
				pageNumbersId: 'docs_archive_page_numbers',
				prevId: 'docs_archive_prev',
				nextId: 'docs_archive_next',
				itemLabel: 'arsip'
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initDocsUI);
	} else {
		initDocsUI();
	}
})();
</script>
