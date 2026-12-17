<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && (isset($_POST['save_hero_cards']) || isset($_POST['hero_card_type']) || isset($_POST['hero_card_content']))) {
		$types = (array) ($_POST['hero_card_type'] ?? []);
		$titles = (array) ($_POST['hero_card_title'] ?? []);
		$captions = (array) ($_POST['hero_card_caption'] ?? []);
		$contents = (array) ($_POST['hero_card_content'] ?? []);
		$alts = (array) ($_POST['hero_card_alt'] ?? []);
		$lockedFlags = (array) ($_POST['hero_card_locked'] ?? []);
		$newHeroCards = [];
		$protectedDefaultCard = [
			'type' => 'default',
			'title' => 'Kartu bawaan beranda',
			'caption' => 'Kartu ini menampilkan ringkasan utama UKMI dan tidak bisa dihapus.',
			'content' => '__default__',
			'alt' => '',
			'locked' => true,
		];
		$hasDefaultCard = false;
		$rowCount = max(count($types), count($titles), count($captions), count($contents), count($alts), count($lockedFlags));
		for ($i = 0; $i < $rowCount; $i++) {
			$type = strtolower(trim((string) ($types[$i] ?? 'image')));
			if (!in_array($type, ['image', 'embed', 'default'], true)) {
				$type = 'image';
			}
			$isLocked = (($lockedFlags[$i] ?? '0') === '1');
			if ($type === 'default' || $isLocked) {
				if ($hasDefaultCard) continue;
				$newHeroCards[] = $protectedDefaultCard;
				$hasDefaultCard = true;
				continue;
			}
			$title = trim((string) ($titles[$i] ?? ''));
			$caption = trim((string) ($captions[$i] ?? ''));
			$content = trim((string) ($contents[$i] ?? ''));
			$alt = trim((string) ($alts[$i] ?? ''));
			if ($title === '' && $caption === '' && $content === '') continue;
			if ($content === '') continue;
			$newHeroCards[] = [
				'type' => $type,
				'title' => $title,
				'caption' => $caption,
				'content' => $content,
				'alt' => $alt,
				'locked' => false,
			];
		}
		if (!$hasDefaultCard) {
			array_unshift($newHeroCards, $protectedDefaultCard);
		}

		$config['hero_cards'] = $newHeroCards;
		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan header card presentation.';
		} else {
			$heroCards = $newHeroCards;
			$message = 'Header card presentation diperbarui.';
			appendLog($config, $configPath, 'hero-cards-updated', $maxLogs, $archiveLimitDays);
		}
	}
	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Header card presentation</h2>
		<span class="cred-badge cred-badge--accent"><?php echo count($heroCards); ?> Kartu</span>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">Kartu ini tampil di section hero beranda. Bisa digeser swipe ke kanan/kiri atau dipindah lewat tombol panah. Gunakan tombol Naik/Turun untuk menentukan urutan tampil (kartu paling atas akan tampil lebih dulu).</p>
	<form method="post" class="stack-sm" id="hero-cards-form"><?php echo ukmi_csrf_field(); ?>
		<div class="cred-toolbar">
			<input type="search" id="hero_cards_search" placeholder="Cari judul, tipe, atau caption kartu..." aria-label="Cari header card">
			<label class="cred-per-page" for="hero_cards_per_page">
				<span>Tampilkan</span>
				<select id="hero_cards_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>
		<div class="cred-table-wrap">
			<table class="cred-table" id="hero_cards_table" style="min-width:860px;">
				<thead>
					<tr>
						<th style="width:70px;">Urut</th>
						<th style="width:140px;">Tipe</th>
						<th style="min-width:220px;">Judul &amp; Caption</th>
						<th style="min-width:260px;">Konten &amp; Alt</th>
						<th style="width:190px;">Aksi</th>
					</tr>
				</thead>
				<tbody id="hero-card-list">
					<?php foreach ($heroCards as $heroIdx => $heroCard): ?>
					<?php
					$isLockedCard = !empty($heroCard['locked']) || (($heroCard['type'] ?? '') === 'default');
					$hType = (string) ($heroCard['type'] ?? 'image');
					$hTitle = (string) ($heroCard['title'] ?? '');
					$hCaption = (string) ($heroCard['caption'] ?? '');
					$hSearch = strtolower(trim($hType . ' ' . $hTitle . ' ' . $hCaption . ($isLockedCard ? ' bawaan terkunci' : '')));
					?>
					<tr class="hero-card-item cred-data-row" data-locked="<?php echo $isLockedCard ? '1' : '0'; ?>" data-search="<?php echo htmlspecialchars($hSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td>
							<input type="hidden" name="hero_card_locked[]" value="<?php echo $isLockedCard ? '1' : '0'; ?>">
							<strong class="hero-card-index cred-row-num" style="font-size:12px; color:var(--muted);">Kartu <?php echo $heroIdx + 1; ?></strong>
						</td>
						<td>
							<?php if ($isLockedCard): ?>
								<input type="hidden" name="hero_card_type[]" value="default">
								<span class="cred-badge cred-badge--muted">Bawaan (Terkunci)</span>
							<?php else: ?>
								<select name="hero_card_type[]" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
									<option value="image" <?php echo ($hType === 'image') ? 'selected' : ''; ?>>Image</option>
									<option value="embed" <?php echo ($hType === 'embed') ? 'selected' : ''; ?>>HTML Embed</option>
								</select>
							<?php endif; ?>
						</td>
						<td>
							<?php if ($isLockedCard): ?>
								<input type="hidden" name="hero_card_title[]" value="<?php echo htmlspecialchars($hTitle, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="hero_card_caption[]" value="<?php echo htmlspecialchars($hCaption, ENT_QUOTES, 'UTF-8'); ?>">
								<div style="font-weight:600;">Ringkasan Utama UKMI</div>
								<div class="muted-text" style="font-size:12px;">Posisi bisa diatur, tetapi kartunya tidak bisa dihapus.</div>
							<?php else: ?>
								<input type="text" name="hero_card_title[]" value="<?php echo htmlspecialchars($hTitle, ENT_QUOTES, 'UTF-8'); ?>" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); margin-bottom:6px;" placeholder="Judul kartu">
								<textarea name="hero_card_caption[]" style="width:100%; min-height:60px; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); resize: vertical;" placeholder="Keterangan singkat"><?php echo htmlspecialchars($hCaption, ENT_QUOTES, 'UTF-8'); ?></textarea>
							<?php endif; ?>
						</td>
						<td>
							<?php if ($isLockedCard): ?>
								<input type="hidden" name="hero_card_content[]" value="__default__">
								<input type="hidden" name="hero_card_alt[]" value="">
								<span class="muted-text" style="font-size:12px;">Konten bawaan sistem</span>
							<?php else: ?>
								<input type="file" class="hero-image-file" accept="image/*" style="margin-bottom:6px; font-size:12px;">
								<textarea name="hero_card_content[]" style="width:100%; min-height:76px; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); resize: vertical; font-family: 'SFMono-Regular', Consolas, monospace; margin-bottom:6px;" placeholder="URL gambar atau HTML embed"><?php echo htmlspecialchars($heroCard['content'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
								<input type="text" name="hero_card_alt[]" value="<?php echo htmlspecialchars($heroCard['alt'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);" placeholder="Alt gambar jika tipe image">
							<?php endif; ?>
						</td>
						<td>
							<div class="cred-actions">
								<button type="button" class="move-hero-card-up btn-secondary">Naik</button>
								<button type="button" class="move-hero-card-down btn-secondary">Turun</button>
								<?php if (!$isLockedCard): ?>
									<button type="button" class="remove-hero-card btn-danger-outline">Hapus</button>
								<?php endif; ?>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="hero_cards_empty" style="display:none;">
						<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada kartu yang cocok dengan pencarian.</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div id="hero_cards_pagination" class="cred-pagination">
			<span class="muted-text" id="hero_cards_page_info" style="font-size:12px;"></span>
			<div id="hero_cards_page_controls" class="cred-page-controls">
				<button type="button" id="hero_cards_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="hero_cards_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="hero_cards_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
		<div class="inline-actions" style="margin-top: 6px;">
			<button type="button" id="add-hero-card" style="background: rgba(255,255,255,0.08); color: var(--text); box-shadow: none; border: 1px solid rgba(148,163,184,0.25);">Tambah kartu</button>
			<button type="submit" name="save_hero_cards" value="1">Simpan</button>
		</div>
		<p class="muted-text" style="margin:4px 0 0;">Jenis Image memakai URL gambar atau pilih file untuk diunggah (auto compress <=1MB). Jenis Embed menerima HTML embed seperti iframe, Instagram embed, atau video player.</p>
	</form>
</div>

<!-- Modal Tambah Header Card -->
<div id="hero_card_add_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="hero_add_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="hero_add_modal_title">Tambah Header Card</h3>
		</div>
		<form class="stack-sm" id="hero_card_add_form">
			<div>
				<label for="modal_hero_type">Tipe</label>
				<select id="modal_hero_type" style="width:100%;">
					<option value="image">Image</option>
					<option value="embed">HTML Embed</option>
				</select>
			</div>
			<div>
				<label for="modal_hero_title">Judul</label>
				<input type="text" id="modal_hero_title" placeholder="Judul kartu">
			</div>
			<div>
				<label for="modal_hero_caption">Caption</label>
				<textarea id="modal_hero_caption" rows="2" placeholder="Keterangan singkat"></textarea>
			</div>
			<div>
				<label for="modal_hero_content">Content (URL gambar atau HTML embed)</label>
				<input type="file" id="modal_hero_file" accept="image/*" style="margin-bottom:6px; font-size:12px;">
				<textarea id="modal_hero_content" rows="3" placeholder="URL gambar atau HTML embed" style="font-family: 'SFMono-Regular', Consolas, monospace;"></textarea>
			</div>
			<div>
				<label for="modal_hero_alt">Alt text</label>
				<input type="text" id="modal_hero_alt" placeholder="Alt gambar jika tipe image">
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('hero_card_add_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	const heroCardList = document.getElementById('hero-card-list');
	const addHeroCard = document.getElementById('add-hero-card');
	if (!heroCardList) return;
	const MAX_IMAGE_BYTES = 1000000;

	function dataUrlBytes(dataUrl) {
		const comma = dataUrl.indexOf(',');
		if (comma === -1) return dataUrl.length;
		const base64 = dataUrl.slice(comma + 1);
		return Math.ceil((base64.length * 3) / 4);
	}
	const escapeHtml = (value) => (window.ukmiEscapeHtml ? window.ukmiEscapeHtml(value) : String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c])));
	function loadImageFromFile(file) {
		return new Promise((resolve, reject) => {
			const reader = new FileReader();
			const img = new Image();
			reader.onload = () => {
				img.onload = () => resolve(img);
				img.onerror = () => reject(new Error('Gagal memuat gambar'));
				img.src = reader.result;
			};
			reader.onerror = () => reject(new Error('Gagal membaca file'));
			reader.readAsDataURL(file);
		});
	}
	async function compressImage(file) {
		const img = await loadImageFromFile(file);
		let width = img.naturalWidth || img.width;
		let height = img.naturalHeight || img.height;
		const canvas = document.createElement('canvas');
		const ctx = canvas.getContext('2d');
		const maxDim = 1400;
		if (width > maxDim || height > maxDim) {
			const scale = Math.min(maxDim / width, maxDim / height);
			width = Math.max(1, Math.round(width * scale));
			height = Math.max(1, Math.round(height * scale));
		}
		let quality = 0.9;
		let dataUrl = '';
		for (let i = 0; i < 6; i++) {
			canvas.width = width;
			canvas.height = height;
			ctx.clearRect(0, 0, width, height);
			ctx.drawImage(img, 0, 0, width, height);
			dataUrl = canvas.toDataURL('image/jpeg', quality);
			if (dataUrlBytes(dataUrl) <= MAX_IMAGE_BYTES) return dataUrl;
			width = Math.max(1, Math.round(width * 0.9));
			height = Math.max(1, Math.round(height * 0.9));
			quality = quality * 0.82;
		}
		return dataUrl;
	}

	function heroCardTemplate(type = 'image', title = '', caption = '', content = '', alt = '') {
		return `
			<tr class="hero-card-item cred-data-row" data-locked="0" data-search="${escapeHtml((type + ' ' + title + ' ' + caption).toLowerCase())}">
				<td>
					<input type="hidden" name="hero_card_locked[]" value="0">
					<strong class="hero-card-index cred-row-num" style="font-size:12px; color:var(--muted);">Kartu</strong>
				</td>
				<td>
					<select name="hero_card_type[]" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
						<option value="image" ${type === 'image' ? 'selected' : ''}>Image</option>
						<option value="embed" ${type === 'embed' ? 'selected' : ''}>HTML Embed</option>
					</select>
				</td>
				<td>
					<input type="text" name="hero_card_title[]" value="${escapeHtml(title)}" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); margin-bottom:6px;" placeholder="Judul kartu">
					<textarea name="hero_card_caption[]" style="width:100%; min-height:60px; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); resize: vertical;" placeholder="Keterangan singkat">${escapeHtml(caption)}</textarea>
				</td>
				<td>
					<input type="file" class="hero-image-file" accept="image/*" style="margin-bottom:6px; font-size:12px;">
					<textarea name="hero_card_content[]" style="width:100%; min-height:76px; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); resize: vertical; font-family: 'SFMono-Regular', Consolas, monospace; margin-bottom:6px;" placeholder="URL gambar atau HTML embed">${escapeHtml(content)}</textarea>
					<input type="text" name="hero_card_alt[]" value="${escapeHtml(alt)}" style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);" placeholder="Alt gambar jika tipe image">
				</td>
				<td>
					<div class="cred-actions">
						<button type="button" class="move-hero-card-up btn-secondary">Naik</button>
						<button type="button" class="move-hero-card-down btn-secondary">Turun</button>
						<button type="button" class="remove-hero-card btn-danger-outline">Hapus</button>
					</div>
				</td>
			</tr>`;
	}
	function updateHeroMoveButtons() {
		const items = Array.from(heroCardList.querySelectorAll('.hero-card-item'));
		items.forEach((item, idx) => {
			const up = item.querySelector('.move-hero-card-up');
			const down = item.querySelector('.move-hero-card-down');
			if (up) up.disabled = idx === 0;
			if (down) down.disabled = idx === (items.length - 1);
			const remove = item.querySelector('.remove-hero-card');
			if (remove && item.dataset.locked === '1') {
				remove.disabled = true;
			}
		});
	}
	function renumberHeroCards() {
		Array.from(heroCardList.querySelectorAll('.hero-card-item')).forEach((item, idx) => {
			const label = item.querySelector('.hero-card-index');
			if (!label) return;
			if (item.dataset.locked === '1') {
				label.textContent = `Kartu bawaan (urut ${idx + 1})`;
			} else {
				label.textContent = `Kartu ${idx + 1}`;
			}
		});
		updateHeroMoveButtons();
	}
	function updateHeroFileVisibilityForItem(item) {
		const sel = item?.querySelector('select[name="hero_card_type[]"]');
		const file = item?.querySelector('.hero-image-file');
		if (!file) return;
		file.style.display = (sel && sel.value === 'embed') ? 'none' : '';
	}
	function attachHeroTypeChangeHandlers() {
		heroCardList.querySelectorAll('select[name="hero_card_type[]"]').forEach((sel) => {
			sel.onchange = () => updateHeroFileVisibilityForItem(sel.closest('.hero-card-item'));
		});
		heroCardList.querySelectorAll('.hero-card-item').forEach((item) => updateHeroFileVisibilityForItem(item));
	}
	function attachHeroImageFileHandlers() {
		heroCardList.querySelectorAll('.hero-image-file').forEach((input) => {
			input.onchange = async (e) => {
				const file = e?.target?.files?.[0];
				if (!file) return;
				if (!file.type || !file.type.startsWith('image/')) {
					uiAlert('File harus berupa gambar.');
					e.target.value = '';
					return;
				}
				try {
					const dataUrl = await compressImage(file);
					if (dataUrlBytes(dataUrl) > MAX_IMAGE_BYTES) {
						uiAlert('Gambar masih di atas 1MB setelah kompres. Pilih file yang lebih kecil.');
					} else {
						const card = input.closest('.hero-card-item');
						const textarea = card?.querySelector('textarea[name="hero_card_content[]"]');
						if (textarea) textarea.value = dataUrl;
					}
				} catch (_) {
					uiAlert('Gagal memproses gambar.');
				}
				e.target.value = '';
			};
		});
	}
	function attachHeroCardRemoveHandlers() {
		heroCardList.querySelectorAll('.remove-hero-card').forEach((btn) => {
			btn.onclick = () => {
				const item = btn.closest('.hero-card-item');
				if (!item || item.dataset.locked === '1') return;
				item.remove();
				renumberHeroCards();
				attachHeroCardMoveHandlers();
			};
		});
	}
	function animateSwapRows(rowA, rowB, mutateFn) {
		if (!rowA || !rowB) {
			mutateFn();
			return;
		}
		if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
			mutateFn();
			return;
		}
		if (typeof document.startViewTransition === 'function') {
			rowA.style.viewTransitionName = 'hero-swap-a';
			rowB.style.viewTransitionName = 'hero-swap-b';
			const vt = document.startViewTransition(() => {
				mutateFn();
			});
			Promise.resolve(vt.finished).finally(() => {
				rowA.style.viewTransitionName = '';
				rowB.style.viewTransitionName = '';
			});
			return;
		}
		const firstA = rowA.getBoundingClientRect().top;
		const firstB = rowB.getBoundingClientRect().top;
		mutateFn();
		const deltaA = firstA - rowA.getBoundingClientRect().top;
		const deltaB = firstB - rowB.getBoundingClientRect().top;
		const animOpts = { duration: 240, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' };
		if (typeof rowA.animate === 'function') {
			rowA.animate([{ transform: 'translateY(' + deltaA + 'px)' }, { transform: 'translateY(0)' }], animOpts);
			rowB.animate([{ transform: 'translateY(' + deltaB + 'px)' }, { transform: 'translateY(0)' }], animOpts);
		}
	}
	function attachHeroCardMoveHandlers() {
		heroCardList.querySelectorAll('.move-hero-card-up').forEach((btn) => {
			btn.onclick = () => {
				const item = btn.closest('.hero-card-item');
				if (!item) return;
				const prev = item.previousElementSibling;
				if (!prev || !prev.classList.contains('hero-card-item')) return;
				animateSwapRows(item, prev, () => {
					heroCardList.insertBefore(item, prev);
					renumberHeroCards();
				});
			};
		});
		heroCardList.querySelectorAll('.move-hero-card-down').forEach((btn) => {
			btn.onclick = () => {
				const item = btn.closest('.hero-card-item');
				if (!item) return;
				const next = item.nextElementSibling;
				if (!next || !next.classList.contains('hero-card-item')) return;
				animateSwapRows(item, next, () => {
					heroCardList.insertBefore(next, item);
					renumberHeroCards();
				});
			};
		});
	}
	addHeroCard?.addEventListener('click', () => {
		if (window.ukmiOpenCredModal) {
			window.ukmiOpenCredModal('hero_card_add_modal');
		}
	});

	const heroAddForm = document.getElementById('hero_card_add_form');
	const modalHeroType = document.getElementById('modal_hero_type');
	const modalHeroFile = document.getElementById('modal_hero_file');
	const modalHeroContent = document.getElementById('modal_hero_content');
	if (modalHeroType && modalHeroFile) {
		modalHeroType.addEventListener('change', () => {
			modalHeroFile.style.display = modalHeroType.value === 'embed' ? 'none' : '';
		});
	}
	if (modalHeroFile && modalHeroContent) {
		modalHeroFile.addEventListener('change', async (e) => {
			const file = e?.target?.files?.[0];
			if (!file) return;
			if (!file.type || !file.type.startsWith('image/')) {
				uiAlert('File harus berupa gambar.');
				e.target.value = '';
				return;
			}
			try {
				const dataUrl = await compressImage(file);
				if (dataUrlBytes(dataUrl) > MAX_IMAGE_BYTES) {
					uiAlert('Gambar masih di atas 1MB setelah kompres. Pilih file yang lebih kecil.');
				} else {
					modalHeroContent.value = dataUrl;
				}
			} catch (_) {
				uiAlert('Gagal memproses gambar.');
			}
			e.target.value = '';
		});
	}
	if (heroAddForm) {
		heroAddForm.addEventListener('submit', (e) => {
			e.preventDefault();
			const wrapper = document.createElement('tbody');
			wrapper.innerHTML = heroCardTemplate(
				modalHeroType ? modalHeroType.value : 'image',
				document.getElementById('modal_hero_title')?.value || '',
				document.getElementById('modal_hero_caption')?.value || '',
				modalHeroContent ? modalHeroContent.value : '',
				document.getElementById('modal_hero_alt')?.value || ''
			);
			heroCardList.appendChild(wrapper.firstElementChild);
			renumberHeroCards();
			attachHeroCardRemoveHandlers();
			attachHeroCardMoveHandlers();
			attachHeroImageFileHandlers();
			attachHeroTypeChangeHandlers();
			if (window.ukmiCloseCredModal) window.ukmiCloseCredModal('hero_card_add_modal');
			const mainForm = document.getElementById('hero-cards-form');
			if (mainForm) {
				const hiddenSave = document.createElement('input');
				hiddenSave.type = 'hidden';
				hiddenSave.name = 'save_hero_cards';
				hiddenSave.value = '1';
				mainForm.appendChild(hiddenSave);
				if (typeof mainForm.requestSubmit === 'function') mainForm.requestSubmit(); else mainForm.submit();
			}
		});
	}

	attachHeroCardRemoveHandlers();
	attachHeroCardMoveHandlers();
	renumberHeroCards();
	attachHeroImageFileHandlers();
	attachHeroTypeChangeHandlers();

	document.addEventListener('DOMContentLoaded', function () {
		if (window.ukmiInitAdminTable) {
			window.ukmiInitAdminTable({
				tableId: 'hero_cards_table',
				searchId: 'hero_cards_search',
				perPageId: 'hero_cards_per_page',
				emptyRowId: 'hero_cards_empty',
				paginationId: 'hero_cards_pagination',
				pageInfoId: 'hero_cards_page_info',
				pageControlsId: 'hero_cards_page_controls',
				pageNumbersId: 'hero_cards_page_numbers',
				prevId: 'hero_cards_prev',
				nextId: 'hero_cards_next',
				itemLabel: 'kartu'
			});
		}
	});
})();
</script>
