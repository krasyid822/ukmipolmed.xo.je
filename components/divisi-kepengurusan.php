<?php
require_once __DIR__ . '/../s3_gc_helper.php';
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['unlock_division_code'])) {
		$code = trim((string) $_POST['unlock_division_code']);
		if (ukmi_verify_admin_key((string) ($config['key'] ?? ''), $code)) {
			$divisionUnlocked = true;
			$_SESSION['division_unlocked'] = true;
			$message = 'Mode akses tinggi aktif untuk divisi.';
		} else {
			$error = 'Key admin saat ini salah.';
		}
	}

	if ($loggedIn && isset($_POST['division_name'], $_POST['division_desc'])) {
		$names = (array) $_POST['division_name'];
		$descs = (array) $_POST['division_desc'];
		$avatars = (array) ($_POST['division_avatar'] ?? []);
		$programsList = (array) ($_POST['division_programs'] ?? []);
		$submittedDivisions = [];
		foreach ($names as $i => $nameVal) {
			$name = trim((string) $nameVal);
			$desc = trim((string) ($descs[$i] ?? ''));
			$avatar = trim((string) ($avatars[$i] ?? ''));
			if ($divisionUnlocked) {
				if (preg_match('#^data:image/(png|jpe?g|webp|gif);base64,(.+)$#i', $avatar, $mAvif) && function_exists('imageavif') && function_exists('imagecreatefromstring')) {
					$rawBin = base64_decode($mAvif[2], true);
					if ($rawBin !== false) {
						$gdImg = @imagecreatefromstring($rawBin);
						if ($gdImg !== false) {
							if (function_exists('imagepalettetotruecolor')) @imagepalettetotruecolor($gdImg);
							if (function_exists('imagealphablending')) @imagealphablending($gdImg, true);
							if (function_exists('imagesavealpha')) @imagesavealpha($gdImg, true);
							ob_start();
							$okAvif = @imageavif($gdImg, null, 72);
							$avifBin = ob_get_clean();
							if (PHP_VERSION_ID < 80000) { imagedestroy($gdImg); }
							if ($okAvif && is_string($avifBin) && $avifBin !== '') {
								$avatar = 'data:image/avif;base64,' . base64_encode($avifBin);
							}
						}
					}
				}
				if (stripos($avatar, 'data:') === 0 && function_exists('s3_put_data_uri')) {
					$s3url = s3_put_data_uri($avatar);
					if ($s3url) $avatar = $s3url;
				}
				if (function_exists('s3_to_relative_url')) {
					$avatar = s3_to_relative_url($avatar);
				}
			}
			if ($name === '' && $desc === '') continue;
			$rawPrograms = json_decode((string) ($programsList[$i] ?? '[]'), true);
			$programs = [];
			if (is_array($rawPrograms)) {
				foreach ($rawPrograms as $prog) {
					if (!is_array($prog)) continue;
					$pTitle = trim((string) ($prog['title'] ?? ''));
					$pDesc = trim((string) ($prog['description'] ?? ''));
					if ($pTitle === '' && $pDesc === '') continue;
					$programs[] = [
						'title' => $pTitle ?: 'Program Kerja',
						'description' => $pDesc,
					];
					if (count($programs) >= 20) break;
				}
			}
			$submittedDivisions[] = [
				'name' => $name ?: 'Divisi',
				'description' => $desc ?: 'Deskripsi divisi.',
				'avatar' => $avatar,
				'programs' => $programs,
			];
		}

		if (!$divisionUnlocked) {
			if (!empty($submittedDivisions)) {
				$divisions = $submittedDivisions;
			}
			$error = 'Masukkan sandi mode akses tinggi sebelum mengubah divisi.';
		} else {
			$oldRefs = [];
			if (!empty($divisions) && is_array($divisions)) {
				s3_gc_collect_refs($divisions, $oldRefs);
			}
			$newDivisions = !empty($submittedDivisions) ? $submittedDivisions : $divisionDefaults;
			$divisions = $newDivisions;
			$config['divisions'] = $divisions;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menyimpan divisi.';
			} else {
				if (!empty($oldRefs)) s3_gc_prune_keys(array_keys($oldRefs));
				$message = 'Divisi diperbarui.';
				appendLog($config, $configPath, 'divisions-updated', $maxLogs, $archiveLimitDays);
				unset($_SESSION['division_unlocked']);
				$divisionUnlocked = false;
			}
		}
	}

	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Divisi kepengurusan <?php echo htmlspecialchars($divisionYearLabel, ENT_QUOTES, 'UTF-8'); ?></h2>
		<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
			<span class="cred-badge <?php echo $divisionUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
				<?php echo $divisionUnlocked ? 'Mode Akses Tinggi Aktif' : 'Terkunci'; ?>
			</span>
			<?php if ($divisionUnlocked): ?>
				<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
					<input type="hidden" name="lock_high_access" value="division_unlocked">
					<button type="submit" class="btn-secondary" style="width:auto; padding:4px 9px; font-size:11px;">Kunci</button>
				</form>
			<?php else: ?>
				<button type="button" class="btn-secondary" style="width:auto; padding:6px 11px; font-size:12px;" onclick="window.ukmiRequestHighAccess && window.ukmiRequestHighAccess('unlock_division_code', 'Mode Akses Tinggi — Divisi Kepengurusan', 'Masukkan key admin saat ini untuk mengubah data divisi kepengurusan.')">Buka Mode Akses Tinggi</button>
			<?php endif; ?>
		</div>
	</div>
	<form method="post" class="stack-sm" id="divisions-form" data-autosave-key="divisions" style="margin-top:10px; <?php echo $divisionUnlocked ? '' : 'opacity:0.6; pointer-events:none;'; ?>" <?php echo $divisionUnlocked ? '' : 'inert'; ?>><?php echo ukmi_csrf_field(); ?>
		<div class="cred-toolbar">
			<input type="search" id="divisions_search" placeholder="Cari nama divisi, deskripsi, atau program kerja..." aria-label="Cari divisi kepengurusan">
			<label class="cred-per-page" for="divisions_per_page">
				<span>Tampilkan</span>
				<select id="divisions_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>
		<div class="cred-table-wrap">
			<table class="cred-table" id="divisions_table">
				<thead>
					<tr>
						<th style="width:44px;">#</th>
						<th>Divisi</th>
						<th>Program Kerja</th>
						<th style="width:140px;">Aksi</th>
					</tr>
				</thead>
				<tbody id="division-list">
					<?php foreach ($divisions as $idx => $div):
						$divName = (string) ($div['name'] ?? '');
						$divDesc = (string) ($div['description'] ?? '');
						$divisionAvatar = function_exists('s3_to_relative_url') ? s3_to_relative_url($div['avatar'] ?? '') : trim((string) ($div['avatar'] ?? ''));
						$divPrograms = is_array($div['programs'] ?? null) ? $div['programs'] : [];
						$progTitles = [];
						$progSearch = [];
						foreach ($divPrograms as $pr) {
							$pt = trim((string) ($pr['title'] ?? ''));
							if ($pt !== '') $progTitles[] = $pt;
							$progSearch[] = $pt . ' ' . ($pr['description'] ?? '');
						}
						$divSearch = strtolower(trim($divName . ' ' . $divDesc . ' ' . implode(' ', $progSearch)));
					?>
					<tr class="division-item cred-data-row" data-search="<?php echo htmlspecialchars($divSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td class="muted-text">
							<span class="cred-row-num"><?php echo $idx + 1; ?></span>
							<input type="hidden" name="division_name[]" value="<?php echo htmlspecialchars($divName, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="division_desc[]" value="<?php echo htmlspecialchars($divDesc, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="division_avatar[]" value="<?php echo htmlspecialchars($divisionAvatar, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="division_programs[]" class="division-programs-json" value="<?php echo htmlspecialchars(json_encode($divPrograms, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>">
						</td>
						<td>
							<div style="display:flex; align-items:center; gap:10px;">
								<?php if ($divisionAvatar !== ''): ?>
									<img src="<?php echo htmlspecialchars($divisionAvatar, ENT_QUOTES, 'UTF-8'); ?>" alt="" style="width:32px; height:32px; border-radius:50%; object-fit:cover; background:var(--panel); border:1px solid var(--stroke); flex:0 0 auto;">
								<?php endif; ?>
								<div style="min-width:0;">
									<div style="font-weight:600;"><?php echo htmlspecialchars($divName !== '' ? $divName : '-', ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if ($divDesc !== ''): ?>
										<div class="muted-text" style="font-size:12px; max-width:340px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($divDesc, ENT_QUOTES, 'UTF-8'); ?></div>
									<?php endif; ?>
								</div>
							</div>
						</td>
						<td>
							<span class="cred-badge cred-badge--accent"><?php echo count($divPrograms); ?> Program</span>
							<?php if (!empty($progTitles)): ?>
								<div class="muted-text" style="font-size:11.5px; margin-top:3px; max-width:260px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars(implode(', ', $progTitles), ENT_QUOTES, 'UTF-8'); ?></div>
							<?php endif; ?>
						</td>
						<td>
							<div class="cred-actions">
								<button type="button" class="btn-secondary cred-edit-division-btn">Edit</button>
								<button type="button" class="remove-division btn-danger-outline">Hapus</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="divisions_empty" style="display:none;">
						<td colspan="4" class="muted-text" style="text-align:center; padding:16px;">Tidak ada divisi yang cocok dengan pencarian.</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div id="divisions_pagination" class="cred-pagination">
			<span class="muted-text" id="divisions_page_info" style="font-size:12px;"></span>
			<div id="divisions_page_controls" class="cred-page-controls">
				<button type="button" id="divisions_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="divisions_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="divisions_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
		<div class="inline-actions" style="margin-top: 6px;">
			<button type="button" id="add-division" style="background: rgba(255,255,255,0.08); color: var(--text); box-shadow: none; border: 1px solid rgba(148,163,184,0.25);">Tambah divisi</button>
			<button type="submit">Simpan</button>
		</div>
		<p class="muted-text" style="margin:4px 0 0;">Urutan di sini akan ditampilkan di halaman utama. Tahun kepengurusan otomatis: <?php echo htmlspecialchars($divisionYearLabel, ENT_QUOTES, 'UTF-8'); ?>.</p>
	</form>
</div>

<!-- Modal Edit / Tambah Divisi -->
<div id="division_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="division_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="division_modal_title">Edit Divisi</h3>
		</div>
		<form class="stack-sm" id="division_modal_form">
			<div>
				<label for="modal_div_name">Nama divisi</label>
				<input type="text" id="modal_div_name" required placeholder="Nama divisi">
			</div>
			<div>
				<label for="modal_div_desc">Deskripsi</label>
				<textarea id="modal_div_desc" rows="3" placeholder="Deskripsi divisi"></textarea>
			</div>
			<div>
				<label for="modal_div_avatar_file">Logo / Avatar divisi (SVG / Gambar &rarr; AVIF)</label>
				<input type="hidden" id="modal_div_avatar" value="">
				<input type="file" id="modal_div_avatar_file" accept="image/*,.svg" style="margin-bottom:6px; font-size:12px;">
				<div id="modal_div_avatar_preview" style="display:none; align-items:center; gap:8px;">
					<img id="modal_div_avatar_img" src="" alt="Preview avatar" style="width:42px; height:42px; border-radius:50%; object-fit:cover; background:var(--panel); border:1px solid var(--stroke);">
					<button type="button" id="modal_div_clear_avatar" class="btn-danger-outline" style="width:auto; padding:4px 8px; font-size:11px;">Hapus avatar</button>
				</div>
			</div>
			<div>
				<label for="modal_div_program_select">Program Kerja</label>
				<div style="display:flex; gap:6px; align-items:center; margin-top:4px;">
					<select id="modal_div_program_select" style="flex:1; min-width:0;"></select>
					<button type="button" id="modal_div_add_program" class="btn-secondary" style="width:auto; padding:6px 10px; font-size:12px;">+ Tambah</button>
					<button type="button" id="modal_div_remove_program" class="btn-danger-outline" style="width:auto; padding:6px 10px; font-size:12px;">Hapus</button>
				</div>
				<div id="modal_div_program_editor" class="stack-sm" style="margin-top:8px; padding:10px; border:1px dashed var(--stroke); border-radius:8px; display:none;">
					<input type="text" id="modal_div_prog_title" placeholder="Nama program kerja">
					<textarea id="modal_div_prog_desc" placeholder="Deskripsi singkat (opsional)" rows="2"></textarea>
				</div>
				<p id="modal_div_prog_empty" class="muted-text" style="margin:6px 0 0; font-size:12px;">Belum ada program kerja. Klik + Tambah untuk membuat.</p>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('division_edit_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	function initDivisionsUI() {
		var mainForm = document.getElementById('divisions-form');
		var divisionList = document.getElementById('division-list');
		var addDivisionBtn = document.getElementById('add-division');
		var modal = document.getElementById('division_edit_modal');
		var modalForm = document.getElementById('division_modal_form');
		if (!mainForm || !divisionList || !modal || !modalForm) return;

		var activeRow = null;
		var MAX_SVG_BYTES = 300 * 1024;
		var modalPrograms = [];
		var activeProgIdx = -1;

		var progSelect = document.getElementById('modal_div_program_select');
		var progEditor = document.getElementById('modal_div_program_editor');
		var progEmpty = document.getElementById('modal_div_prog_empty');
		var progTitleInput = document.getElementById('modal_div_prog_title');
		var progDescInput = document.getElementById('modal_div_prog_desc');
		var progRemoveBtn = document.getElementById('modal_div_remove_program');

		function renderProgramSelect() {
			if (!progSelect) return;
			progSelect.innerHTML = '';
			modalPrograms.forEach(function (pr, i) {
				var opt = document.createElement('option');
				opt.value = String(i);
				opt.textContent = (i + 1) + '. ' + ((pr.title || '').trim() || '(Tanpa judul)');
				if (i === activeProgIdx) opt.selected = true;
				progSelect.appendChild(opt);
			});
			var hasItems = modalPrograms.length > 0 && activeProgIdx >= 0 && activeProgIdx < modalPrograms.length;
			progSelect.style.display = modalPrograms.length > 0 ? '' : 'none';
			if (progRemoveBtn) progRemoveBtn.style.display = hasItems ? '' : 'none';
			if (progEditor) progEditor.style.display = hasItems ? 'flex' : 'none';
			if (progEmpty) progEmpty.style.display = hasItems ? 'none' : '';
			if (hasItems) {
				progTitleInput.value = modalPrograms[activeProgIdx].title || '';
				progDescInput.value = modalPrograms[activeProgIdx].description || '';
			}
		}

		function syncCurrentProgramInput() {
			if (activeProgIdx >= 0 && activeProgIdx < modalPrograms.length) {
				modalPrograms[activeProgIdx].title = progTitleInput.value;
				modalPrograms[activeProgIdx].description = progDescInput.value;
				var opt = progSelect && progSelect.options[activeProgIdx];
				if (opt) {
					opt.textContent = (activeProgIdx + 1) + '. ' + ((progTitleInput.value || '').trim() || '(Tanpa judul)');
				}
			}
		}

		if (progSelect) {
			progSelect.onchange = function () {
				syncCurrentProgramInput();
				activeProgIdx = parseInt(progSelect.value, 10);
				renderProgramSelect();
			};
		}
		if (progTitleInput) progTitleInput.oninput = syncCurrentProgramInput;
		if (progDescInput) progDescInput.oninput = syncCurrentProgramInput;

		if (progRemoveBtn) {
			progRemoveBtn.onclick = function () {
				if (activeProgIdx < 0 || activeProgIdx >= modalPrograms.length) return;
				modalPrograms.splice(activeProgIdx, 1);
				if (activeProgIdx >= modalPrograms.length) activeProgIdx = modalPrograms.length - 1;
				renderProgramSelect();
			};
		}

		function setModalAvatar(val) {
			var hidden = document.getElementById('modal_div_avatar');
			var prev = document.getElementById('modal_div_avatar_preview');
			var img = document.getElementById('modal_div_avatar_img');
			if (hidden) hidden.value = val || '';
			if (img) img.src = val || '';
			if (prev) prev.style.display = val ? 'flex' : 'none';
		}

		function openDivisionModal(row) {
			activeRow = row;
			document.getElementById('division_modal_title').textContent = row ? 'Edit Divisi' : 'Tambah Divisi';
			var name = row ? (row.querySelector('input[name="division_name[]"]')?.value || '') : '';
			var desc = row ? (row.querySelector('input[name="division_desc[]"]')?.value || '') : '';
			var avatar = row ? (row.querySelector('input[name="division_avatar[]"]')?.value || '') : '';
			var progsRaw = row ? (row.querySelector('input[name="division_programs[]"]')?.value || '[]') : '[]';
			var progs = [];
			try { progs = JSON.parse(progsRaw); if (!Array.isArray(progs)) progs = []; } catch (_) { progs = []; }

			document.getElementById('modal_div_name').value = name;
			document.getElementById('modal_div_desc').value = desc;
			setModalAvatar(avatar);
			modalPrograms = progs.map(function (pr) {
				return { title: String(pr.title || ''), description: String(pr.description || '') };
			});
			activeProgIdx = modalPrograms.length > 0 ? 0 : -1;
			renderProgramSelect();
			if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('division_edit_modal');
		}

		document.getElementById('modal_div_add_program').onclick = function () {
			syncCurrentProgramInput();
			modalPrograms.push({ title: '', description: '' });
			activeProgIdx = modalPrograms.length - 1;
			renderProgramSelect();
			if (progTitleInput) progTitleInput.focus();
		};
		document.getElementById('modal_div_clear_avatar').onclick = function () { setModalAvatar(''); };
		document.getElementById('modal_div_avatar_file').onchange = async function (e) {
			var file = e.target.files && e.target.files[0];
			if (!file) return;
			var isSvg = file.type === 'image/svg+xml' || /\.svg$/i.test(file.name);
			if (isSvg) {
				if (file.size > MAX_SVG_BYTES) {
					if (window.uiAlert) uiAlert('Ukuran SVG maksimal 300KB.');
					e.target.value = '';
					return;
				}
				var svgReader = new FileReader();
				svgReader.onload = function () { setModalAvatar(String(svgReader.result || '')); };
				svgReader.readAsDataURL(file);
				e.target.value = '';
				return;
			}
			if (!file.type || !file.type.startsWith('image/')) {
				if (window.uiAlert) uiAlert('File logo harus berupa gambar atau SVG.');
				e.target.value = '';
				return;
			}
			try {
				var img = await new Promise(function (resolve, reject) {
					var r = new FileReader();
					var im = new Image();
					r.onload = function () {
						im.onload = function () { resolve(im); };
						im.onerror = function () { reject(new Error('Gagal memuat gambar')); };
						im.src = r.result;
					};
					r.onerror = function () { reject(new Error('Gagal membaca file')); };
					r.readAsDataURL(file);
				});
				var maxDim = 512;
				var w = img.naturalWidth || img.width;
				var h = img.naturalHeight || img.height;
				if (w > maxDim || h > maxDim) {
					var scale = Math.min(maxDim / w, maxDim / h);
					w = Math.max(1, Math.round(w * scale));
					h = Math.max(1, Math.round(h * scale));
				}
				var canvas = document.createElement('canvas');
				var ctx = canvas.getContext('2d');
				var dataUrl = '';
				var quality = 0.82;
				for (var attempt = 0; attempt < 5; attempt++) {
					canvas.width = w;
					canvas.height = h;
					ctx.clearRect(0, 0, w, h);
					ctx.drawImage(img, 0, 0, w, h);
					dataUrl = canvas.toDataURL('image/avif', quality);
					if (dataUrl.indexOf('data:image/avif') !== 0) {
						dataUrl = canvas.toDataURL('image/webp', quality);
					}
					var bytes = Math.ceil(((dataUrl.split(',')[1] || '').length * 3) / 4);
					if (bytes <= 250 * 1024) break;
					w = Math.max(64, Math.round(w * 0.85));
					h = Math.max(64, Math.round(h * 0.85));
					quality = Math.max(0.45, quality * 0.82);
				}
				setModalAvatar(dataUrl);
			} catch (_) {
				if (window.uiAlert) uiAlert('Gagal mengoptimasi gambar logo.');
			}
			e.target.value = '';
		};

		if (addDivisionBtn) {
			addDivisionBtn.onclick = function () { openDivisionModal(null); };
		}

		divisionList.querySelectorAll('.cred-edit-division-btn').forEach(function (btn) {
			btn.onclick = function () { openDivisionModal(btn.closest('tr.division-item')); };
		});

		divisionList.querySelectorAll('.remove-division').forEach(function (btn) {
			btn.onclick = function () {
				var row = btn.closest('tr.division-item');
				if (!row) return;
				row.remove();
			};
		});

		modalForm.onsubmit = function (e) {
			e.preventDefault();
			syncCurrentProgramInput();
			var name = document.getElementById('modal_div_name').value.trim();
			var desc = document.getElementById('modal_div_desc').value.trim();
			var avatar = document.getElementById('modal_div_avatar').value.trim();
			var progs = modalPrograms.map(function (pr) {
				return { title: (pr.title || '').trim(), description: (pr.description || '').trim() };
			}).filter(function (pr) {
				return pr.title !== '' || pr.description !== '';
			});
			if (!activeRow) {
				var tbody = document.createElement('tbody');
				tbody.innerHTML = '<tr class="division-item cred-data-row"><td><input type="hidden" name="division_name[]"><input type="hidden" name="division_desc[]"><input type="hidden" name="division_avatar[]"><input type="hidden" name="division_programs[]"></td><td></td><td></td><td></td></tr>';
				activeRow = tbody.firstElementChild;
				divisionList.appendChild(activeRow);
			}
			activeRow.querySelector('input[name="division_name[]"]').value = name;
			activeRow.querySelector('input[name="division_desc[]"]').value = desc;
			activeRow.querySelector('input[name="division_avatar[]"]').value = avatar;
			activeRow.querySelector('input[name="division_programs[]"]').value = JSON.stringify(progs);
			if (window.ukmiCloseCredModal) window.ukmiCloseCredModal('division_edit_modal');
			if (typeof mainForm.requestSubmit === 'function') mainForm.requestSubmit(); else mainForm.submit();
		};

		modal.addEventListener('click', function (e) {
			if (e.target === modal && window.ukmiCloseCredModal) window.ukmiCloseCredModal('division_edit_modal');
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && modal.classList.contains('is-open') && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('division_edit_modal');
			}
		});

		if (window.ukmiInitAdminTable) {
			window.ukmiInitAdminTable({
				tableId: 'divisions_table',
				searchId: 'divisions_search',
				perPageId: 'divisions_per_page',
				emptyRowId: 'divisions_empty',
				paginationId: 'divisions_pagination',
				pageInfoId: 'divisions_page_info',
				pageControlsId: 'divisions_page_controls',
				pageNumbersId: 'divisions_page_numbers',
				prevId: 'divisions_prev',
				nextId: 'divisions_next',
				itemLabel: 'divisi'
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initDivisionsUI);
	} else {
		initDivisionsUI();
	}
})();
</script>