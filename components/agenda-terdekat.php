<?php
if (($adminComponentMode ?? '') === 'handle') {
	$agendaArchive = is_array($config['agenda_archive']) ? $config['agenda_archive'] : [];

	if ($loggedIn && isset($_POST['archive_idx'])) {
		$idx = (int) $_POST['archive_idx'];
		if (isset($agendas[$idx])) {
			$archived = $agendas[$idx];
			$archived['archived_at'] = date('c');
			unset($agendas[$idx]);
			$agendas = array_values($agendas);
			array_unshift($agendaArchive, $archived);
			$agendaArchive = array_slice($agendaArchive, 0, $maxAgendaArchive);
			$config['agendas'] = $agendas;
			$config['agenda_archive'] = $agendaArchive;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal mengarsipkan agenda.';
			} else {
				$primaryAgenda = $agendas[0] ?? $defaults['agenda'];
				$message = 'Agenda diarsipkan.';
				appendLog($config, $configPath, 'agenda-archived', $maxLogs, $archiveLimitDays);
				bumpInsightEvent('agenda_admin_update', $insightPath);
			}
		}
	}

	if ($loggedIn && isset($_POST['delete_idx'])) {
		$idx = (int) $_POST['delete_idx'];
		if (isset($agendas[$idx])) {
			unset($agendas[$idx]);
			$agendas = array_values($agendas);
			$config['agendas'] = $agendas;
			$config['agenda'] = $agendas[0] ?? $defaults['agenda'];
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menghapus agenda.';
			} else {
				$primaryAgenda = $agendas[0] ?? $defaults['agenda'];
				$editingIdx = 0;
				$message = 'Agenda dihapus.';
				appendLog($config, $configPath, 'agenda-deleted', $maxLogs, $archiveLimitDays);
			}
		}
	}

	if ($loggedIn && isset($_POST['move_idx'], $_POST['move_dir'])) {
		$idx = (int) $_POST['move_idx'];
		$dir = $_POST['move_dir'] === 'down' ? 'down' : 'up';
		$maxIdx = count($agendas) - 1;
		if ($idx >= 0 && $idx <= $maxIdx) {
			$target = ($dir === 'up') ? $idx - 1 : $idx + 1;
			if ($target >= 0 && $target <= $maxIdx) {
				$tmp = $agendas[$idx];
				$agendas[$idx] = $agendas[$target];
				$agendas[$target] = $tmp;
				$agendas = array_values($agendas);
				$config['agendas'] = $agendas;
				$config['agenda'] = $agendas[0] ?? $defaults['agenda'];
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal mengubah urutan agenda.';
				} else {
					$primaryAgenda = $agendas[0] ?? $defaults['agenda'];
					$editingIdx = 0;
					$message = 'Urutan agenda diperbarui.';
					appendLog($config, $configPath, 'agenda-reordered', $maxLogs, $archiveLimitDays);
					bumpInsightEvent('agenda_admin_update', $insightPath);
				}
			}
		}
	}

	if ($loggedIn && isset($_POST['restore_archive_idx'])) {
		$idx = (int) $_POST['restore_archive_idx'];
		if (isset($agendaArchive[$idx])) {
			$scList = !empty($config['shortcut_cards']) && is_array($config['shortcut_cards'])
				? array_values($config['shortcut_cards'])
				: (is_array($shortcutCards ?? null) ? array_values($shortcutCards) : []);
			if (count($scList) >= 8) {
				$error = 'Maksimal 8 kartu slide. Hapus atau arsipkan kartu lain terlebih dahulu.';
			} else {
				$restored = $agendaArchive[$idx];
				$restoredSlides = [[
					'tag' => trim((string) ($restored['tag'] ?? '')),
					'title' => trim((string) ($restored['title'] ?? '')),
					'detail' => trim((string) ($restored['detail'] ?? '')),
				]];
				if (!empty($restored['slide2']) && is_array($restored['slide2'])) {
					$restoredSlides[] = [
						'tag' => trim((string) ($restored['slide2']['tag'] ?? '')),
						'title' => trim((string) ($restored['slide2']['title'] ?? '')),
						'detail' => trim((string) ($restored['slide2']['detail'] ?? '')),
					];
				}
				$scList[] = ['slides' => $restoredSlides];
				unset($agendaArchive[$idx]);
				$agendaArchive = array_values($agendaArchive);
				$config['shortcut_cards'] = $scList;
				$config['agenda_archive'] = $agendaArchive;
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal memulihkan kartu slide arsip.';
				} else {
					$shortcutCards = $scList;
					$message = 'Kartu slide dipulihkan dari arsip.';
					appendLog($config, $configPath, 'agenda-restored', $maxLogs, $archiveLimitDays);
					bumpInsightEvent('agenda_admin_update', $insightPath);
				}
			}
		}
	}

	if ($loggedIn && isset($_POST['delete_archive_idx'])) {
		$idx = (int) $_POST['delete_archive_idx'];
		$agendaArchive = is_array($config['agenda_archive'] ?? null) ? $config['agenda_archive'] : [];
		if (isset($agendaArchive[$idx])) {
			unset($agendaArchive[$idx]);
			$config['agenda_archive'] = array_values($agendaArchive);
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menghapus arsip kartu slide.';
			} else {
				$message = 'Arsip kartu slide dihapus.';
				appendLog($config, $configPath, 'agenda-archive-deleted', $maxLogs, $archiveLimitDays);
			}
		}
	}

	if ($loggedIn && isset($_POST['edit_idx'])) {
		$idx = (int) $_POST['edit_idx'];
		if (isset($agendas[$idx])) {
			$editingIdx = $idx;
			$primaryAgenda = $agendas[$idx];
		}
	}

	if ($loggedIn && isset($_POST['agenda_tag'], $_POST['agenda_title'], $_POST['agenda_detail'])) {
		$mode = $_POST['agenda_mode'] ?? 'update';
		$editIdx = isset($_POST['agenda_edit_idx']) ? max(0, (int) $_POST['agenda_edit_idx']) : 0;
		$newAgenda = [
			'tag' => trim((string) $_POST['agenda_tag']) ?: $defaults['agenda']['tag'],
			'title' => trim((string) $_POST['agenda_title']) ?: $defaults['agenda']['title'],
			'detail' => trim((string) $_POST['agenda_detail']) ?: $defaults['agenda']['detail'],
			'start_date' => trim((string) ($_POST['agenda_start_date'] ?? '')),
			'end_date' => trim((string) ($_POST['agenda_end_date'] ?? '')),
		];
		$s2Tag = trim((string) ($_POST['agenda_slide2_tag'] ?? ''));
		$s2Title = trim((string) ($_POST['agenda_slide2_title'] ?? ''));
		$s2Detail = trim((string) ($_POST['agenda_slide2_detail'] ?? ''));
		if ($s2Tag !== '' || $s2Title !== '' || $s2Detail !== '') {
			$newAgenda['slide2'] = ['tag' => $s2Tag, 'title' => $s2Title, 'detail' => $s2Detail];
		}

		if ($mode === 'new' || empty($agendas)) {
			array_unshift($agendas, $newAgenda);
			$editingIdx = 0;
		} else {
			if (isset($agendas[$editIdx])) {
				$agendas[$editIdx] = $newAgenda;
				$editingIdx = $editIdx;
			} else {
				$agendas[0] = $newAgenda;
				$editingIdx = 0;
			}
		}

		$config['agendas'] = $agendas;
		$config['agenda'] = $agendas[0] ?? $newAgenda;
		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan data agenda.';
		} else {
			$primaryAgenda = $agendas[$editingIdx] ?? ($agendas[0] ?? $newAgenda);
			$editingIdx = 0;
			$message = ($mode === 'new') ? 'Agenda baru ditambahkan.' : 'Agenda diperbarui.';
			appendLog($config, $configPath, 'agenda-updated', $maxLogs, $archiveLimitDays);
			bumpInsightEvent('agenda_admin_update', $insightPath);
		}
	}

	return;
}

$agendaArchive = is_array($config['agenda_archive']) ? $config['agenda_archive'] : [];
$openAgendaModal = isset($_POST['edit_idx']);
?>
<div class="agenda-admin-section">
	<form method="post" id="agenda_action_form" style="display:none;"><?php echo ukmi_csrf_field(); ?>
		<input type="hidden" id="agenda_action_field" name="" value="">
		<input type="hidden" id="agenda_action_dir" name="move_dir" value="" disabled>
	</form>
	<div id="agenda_edit_modal" class="cred-modal-overlay<?php echo $openAgendaModal ? ' is-open' : ''; ?>" role="dialog" aria-modal="true" aria-labelledby="agenda_modal_title" aria-hidden="<?php echo $openAgendaModal ? 'false' : 'true'; ?>">
		<div class="cred-modal">
			<div class="cred-modal-head">
				<h3 id="agenda_modal_title">Edit Agenda</h3>
			</div>
			<form method="post" class="stack-sm" id="agenda-form" data-autosave-key="agenda"><?php echo ukmi_csrf_field(); ?>
				<input type="hidden" name="agenda_edit_idx" value="<?php echo (int) $editingIdx; ?>">
				<?php $agSlide2 = is_array($primaryAgenda['slide2'] ?? null) ? $primaryAgenda['slide2'] : []; ?>
				<div style="font-size:12px; font-weight:700; color:var(--accent);">Slide 1 (Wajib)</div>
				<div>
					<label for="agenda_tag">Tag</label>
					<input type="text" id="agenda_tag" name="agenda_tag" value="<?php echo htmlspecialchars($primaryAgenda['tag'], ENT_QUOTES, 'UTF-8'); ?>" required placeholder="Tag">
				</div>
				<div>
					<label for="agenda_title">Judul</label>
					<input type="text" id="agenda_title" name="agenda_title" value="<?php echo htmlspecialchars($primaryAgenda['title'], ENT_QUOTES, 'UTF-8'); ?>" required placeholder="Judul kartu">
				</div>
				<div>
					<label for="agenda_detail">Detail</label>
					<textarea id="agenda_detail" name="agenda_detail" required style="min-height:80px; resize:vertical;" placeholder="Contoh: Minggu, 25 Februari · Namira School..."><?php echo htmlspecialchars($primaryAgenda['detail'], ENT_QUOTES, 'UTF-8'); ?></textarea>
				</div>
				<details style="margin-top:6px;" <?php echo (!empty($agSlide2['tag']) || !empty($agSlide2['title']) || !empty($agSlide2['detail'])) ? 'open' : ''; ?>>
					<summary style="cursor:pointer; font-size:12px; font-weight:600; color:var(--accent);">+ Slide 2 (Opsional)</summary>
					<div class="stack-sm" style="margin-top:8px;">
						<div>
							<label for="agenda_slide2_tag">Tag</label>
							<input type="text" id="agenda_slide2_tag" name="agenda_slide2_tag" value="<?php echo htmlspecialchars((string) ($agSlide2['tag'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Skill Class">
						</div>
						<div>
							<label for="agenda_slide2_title">Judul</label>
							<input type="text" id="agenda_slide2_title" name="agenda_slide2_title" value="<?php echo htmlspecialchars((string) ($agSlide2['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Judul slide 2">
						</div>
						<div>
							<label for="agenda_slide2_detail">Detail</label>
							<textarea id="agenda_slide2_detail" name="agenda_slide2_detail" rows="2" placeholder="Deskripsi singkat"><?php echo htmlspecialchars((string) ($agSlide2['detail'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
						</div>
					</div>
				</details>
				<input type="hidden" name="agenda_mode" value="update">
				<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
					<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('agenda_edit_modal')" style="width:auto;">Batal</button>
					<button type="submit" style="width:auto;">Simpan</button>
				</div>
			</form>
		</div>
	</div>
	<div class="admin-box" style="margin-top:10px;">
		<div class="cred-section-head">
			<h4 style="margin:0; font-size:14px;">Arsip kartu slide</h4>
			<span class="cred-badge cred-badge--muted"><?php echo count($agendaArchive); ?> Arsip</span>
		</div>
		<?php if (empty($agendaArchive)): ?>
			<p class="muted-text" style="margin:0;">Belum ada arsip kartu slide.</p>
		<?php else: ?>
			<div class="cred-toolbar">
				<input type="search" id="agenda_archive_search" placeholder="Cari arsip kartu slide..." aria-label="Cari arsip kartu slide">
				<label class="cred-per-page" for="agenda_archive_per_page">
					<span>Tampilkan</span>
					<select id="agenda_archive_per_page">
						<option value="5">5</option>
						<option value="10" selected>10</option>
						<option value="25">25</option>
						<option value="50">50</option>
					</select>
					<span>baris</span>
				</label>
			</div>
			<div class="cred-table-wrap">
				<table class="cred-table" id="agenda_archive_table">
					<thead>
						<tr>
							<th style="width:44px;">#</th>
							<th>Kartu</th>
							<th>Detail</th>
							<th>Diarsipkan</th>
							<th style="width:120px;">Aksi</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($agendaArchive as $idx => $item):
							$arTitle = (string) ($item['title'] ?? '-');
							$arTag = (string) ($item['tag'] ?? '-');
							$arDetail = (string) ($item['detail'] ?? '-');
							$arAt = (string) ($item['archived_at'] ?? '-');
							$arSearch = strtolower(trim($arTitle . ' ' . $arTag . ' ' . $arDetail . ' ' . $arAt));
						?>
						<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($arSearch, ENT_QUOTES, 'UTF-8'); ?>">
							<td class="cred-row-num muted-text"><?php echo $idx + 1; ?></td>
							<td>
								<div style="font-weight:600;"><?php echo htmlspecialchars($arTitle, ENT_QUOTES, 'UTF-8'); ?></div>
								<div class="muted-text" style="font-size:12px;"><?php echo htmlspecialchars($arTag, ENT_QUOTES, 'UTF-8'); ?></div>
							</td>
							<td class="muted-text" style="font-size:12.5px; max-width:300px; word-break:break-word;"><?php echo htmlspecialchars($arDetail, ENT_QUOTES, 'UTF-8'); ?></td>
							<td class="muted-text" style="white-space:nowrap; font-size:12px;">
								<?php if ($arAt !== '' && $arAt !== '-'): ?>
									<time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($arAt, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($arAt, ENT_QUOTES, 'UTF-8'); ?></time>
								<?php else: ?>
									-
								<?php endif; ?>
							</td>
							<td>
								<div class="cred-actions">
									<button
										type="button"
										class="btn-secondary cred-archive-preview-btn"
										data-tag="<?php echo htmlspecialchars($arTag, ENT_QUOTES, 'UTF-8'); ?>"
										data-title="<?php echo htmlspecialchars($arTitle, ENT_QUOTES, 'UTF-8'); ?>"
										data-detail="<?php echo htmlspecialchars($arDetail, ENT_QUOTES, 'UTF-8'); ?>"
										data-archived-at="<?php echo htmlspecialchars($arAt !== '' ? $arAt : '-', ENT_QUOTES, 'UTF-8'); ?>"
									>Preview</button>
									<button type="button" class="btn-secondary cred-stage-restore-btn" data-idx="<?php echo $idx; ?>">Pulihkan</button>
									<form method="post" onsubmit="return uiConfirm(event, 'Hapus arsip kartu slide ini secara permanen?');"><?php echo ukmi_csrf_field(); ?>
										<input type="hidden" name="delete_archive_idx" value="<?php echo $idx; ?>">
										<button type="submit" class="btn-danger-outline">Hapus</button>
									</form>
								</div>
							</td>
						</tr>
						<?php endforeach; ?>
						<tr id="agenda_archive_empty" style="display:none;">
							<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada arsip agenda yang cocok dengan pencarian.</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div id="agenda_archive_pagination" class="cred-pagination">
				<span class="muted-text" id="agenda_archive_page_info" style="font-size:12px;"></span>
				<div id="agenda_archive_page_controls" class="cred-page-controls">
					<button type="button" id="agenda_archive_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
					<span id="agenda_archive_page_numbers" class="cred-page-controls"></span>
					<button type="button" id="agenda_archive_next" class="btn-secondary cred-page-btn">Berikutnya</button>
				</div>
			</div>
			<p class="muted-text" style="margin:6px 0 0;">Menampilkan sampai 50 arsip terbaru. Mengarsipkan agenda baru akan memotong yang paling lama.</p>
		<?php endif; ?>
	</div>
</div>

<!-- Modal Preview Arsip Kartu Slide -->
<div id="agenda_archive_preview_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="agenda_archive_preview_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="agenda_archive_preview_title">Preview Arsip Kartu Slide</h3>
		</div>
		<div class="stack-sm">
			<div><span class="cred-badge cred-badge--accent" id="archive_preview_tag"></span></div>
			<div style="font-size:16px; font-weight:700;" id="archive_preview_title"></div>
			<div class="muted-text" style="font-size:13.5px; line-height:1.55; white-space:pre-wrap;" id="archive_preview_detail"></div>
			<div class="muted-text" style="font-size:12px;">Diarsipkan: <span id="archive_preview_time"></span></div>
			<div class="inline-actions" style="margin-top:10px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('agenda_archive_preview_modal')" style="width:auto;">Tutup</button>
			</div>
		</div>
	</div>
</div>
<script>
window.ukmiAgendaAction = function (actionName, idx, dir) {
	var form = document.getElementById('agenda_action_form');
	var field = document.getElementById('agenda_action_field');
	var dirInput = document.getElementById('agenda_action_dir');
	if (!form || !field || !dirInput) return;
	function submitAction() {
		field.name = actionName;
		field.value = String(idx);
		if ((actionName === 'move_idx' || actionName === 'move_shortcut_idx' || actionName === 'move_unified_card_idx') && dir) {
			dirInput.disabled = false;
			dirInput.value = dir;
		} else {
			dirInput.disabled = true;
			dirInput.value = '';
		}
		if (typeof form.requestSubmit === 'function') form.requestSubmit(); else form.submit();
	}
	if ((actionName === 'delete_idx' || actionName === 'delete_shortcut_idx') && typeof window.uiConfirm === 'function') {
		var fakeEv = { preventDefault: function () {} };
		window.uiConfirm(fakeEv, 'Hapus kartu ini?', submitAction);
		return;
	}
	submitAction();
};
document.addEventListener('DOMContentLoaded', function () {
	var agModal = document.getElementById('agenda_edit_modal');
	if (agModal) {
		agModal.addEventListener('click', function (e) {
			if (e.target === agModal && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('agenda_edit_modal');
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && agModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('agenda_edit_modal');
			}
		});
	}
	var agPrevModal = document.getElementById('agenda_archive_preview_modal');
	if (agPrevModal) {
		agPrevModal.addEventListener('click', function (e) {
			if (e.target === agPrevModal && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('agenda_archive_preview_modal');
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && agPrevModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('agenda_archive_preview_modal');
			}
		});
	}
	document.querySelectorAll('.cred-archive-preview-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			document.getElementById('archive_preview_tag').textContent = btn.getAttribute('data-tag') || '-';
			document.getElementById('archive_preview_title').textContent = btn.getAttribute('data-title') || '-';
			document.getElementById('archive_preview_detail').textContent = btn.getAttribute('data-detail') || '-';
			var rawAt = btn.getAttribute('data-archived-at') || '-';
			var timeEl = document.getElementById('archive_preview_time');
			if (timeEl) {
				var displayAt = rawAt;
				try {
					if (rawAt && rawAt !== '-' && typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
						var d = new Date(rawAt);
						if (!isNaN(d.getTime())) {
							displayAt = new Intl.DateTimeFormat('id-ID', {
								day: '2-digit',
								month: 'short',
								year: 'numeric',
								hour: '2-digit',
								minute: '2-digit',
								timeZoneName: 'short'
							}).format(d);
						}
					}
				} catch (_) {}
				timeEl.textContent = displayAt;
				timeEl.title = rawAt;
			}
			if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('agenda_archive_preview_modal');
		});
	});
	document.querySelectorAll('.cred-stage-restore-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var idx = btn.getAttribute('data-idx');
			var mainForm = document.getElementById('shortcut-cards-form');
			var cardList = document.getElementById('shortcut-card-list');
			var srcRow = btn.closest('tr');
			if (!mainForm || !cardList || !srcRow || idx === null) return;

			var prevBtn = srcRow.querySelector('.cred-archive-preview-btn');
			var tag = prevBtn ? (prevBtn.getAttribute('data-tag') || '') : '';
			var title = prevBtn ? (prevBtn.getAttribute('data-title') || '-') : '-';
			var detail = prevBtn ? (prevBtn.getAttribute('data-detail') || '') : '';

			var tbody = document.createElement('tbody');
			tbody.innerHTML = '<tr class="cred-data-row cred-row-pending">' +
				'<td><input type="hidden" name="unified_order[]" value="restore:' + String(idx) + '"><strong class="cred-row-num" style="font-size:13px; color: var(--muted);"></strong></td>' +
				'<td><div style="font-weight:600; font-size:13px;"></div><div class="muted-text" style="font-size:11.5px;"></div><div class="muted-text" style="font-size:12px; margin-top:3px;"></div></td>' +
				'<td><div class="cred-actions">' +
					'<button type="button" class="btn-secondary" disabled title="Simpan terlebih dahulu untuk mengedit">Edit</button>' +
					'<button type="button" class="btn-secondary" disabled title="Simpan terlebih dahulu">Arsipkan</button>' +
					'<button type="button" class="btn-secondary move-unified-up" title="Naikkan urutan">&uarr;</button>' +
					'<button type="button" class="btn-secondary move-unified-down" title="Turunkan urutan" disabled>&darr;</button>' +
				'</div></td>' +
				'</tr>';
			var newRow = tbody.firstElementChild;
			var activeCount = cardList.querySelectorAll('tr.cred-data-row').length;
			newRow.querySelector('.cred-row-num').textContent = String(activeCount + 1);
			var cells = newRow.querySelectorAll('td')[1].children;
			cells[0].textContent = title || '-';
			cells[1].textContent = tag;
			cells[2].textContent = detail;

			function applyMove() {
				srcRow.remove();
				var emptyRow = document.getElementById('shortcut_cards_empty');
				if (emptyRow && emptyRow.parentNode === cardList) {
					cardList.insertBefore(newRow, emptyRow);
				} else {
					cardList.appendChild(newRow);
				}
				if (window.ukmiSyncUnifiedCardRows) window.ukmiSyncUnifiedCardRows();
			}

			var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			if (!reduced && typeof document.startViewTransition === 'function') {
				srcRow.style.viewTransitionName = 'ukmi-restore-row';
				var vt = document.startViewTransition(function () {
					srcRow.style.viewTransitionName = '';
					applyMove();
					newRow.style.viewTransitionName = 'ukmi-restore-row';
				});
				Promise.resolve(vt.finished).finally(function () {
					newRow.style.viewTransitionName = '';
				});
				return;
			}

			var firstTop = srcRow.getBoundingClientRect().top;
			applyMove();
			if (!reduced && typeof newRow.animate === 'function') {
				var deltaY = firstTop - newRow.getBoundingClientRect().top;
				newRow.animate(
					[{ transform: 'translateY(' + deltaY + 'px)', opacity: 0.4 }, { transform: 'translateY(0)', opacity: 1 }],
					{ duration: 300, easing: 'cubic-bezier(0.22, 1, 0.36, 1)' }
				);
			}
		});
	});
	if (window.ukmiInitAdminTable) {
		if (document.getElementById('agenda_active_table')) {
			window.ukmiInitAdminTable({
				tableId: 'agenda_active_table',
				searchId: 'agenda_active_search',
				perPageId: 'agenda_active_per_page',
				emptyRowId: 'agenda_active_empty',
				paginationId: 'agenda_active_pagination',
				pageInfoId: 'agenda_active_page_info',
				pageControlsId: 'agenda_active_page_controls',
				pageNumbersId: 'agenda_active_page_numbers',
				prevId: 'agenda_active_prev',
				nextId: 'agenda_active_next',
				itemLabel: 'agenda'
			});
		}
		if (document.getElementById('agenda_archive_table')) {
			window.ukmiInitAdminTable({
				tableId: 'agenda_archive_table',
				searchId: 'agenda_archive_search',
				perPageId: 'agenda_archive_per_page',
				emptyRowId: 'agenda_archive_empty',
				paginationId: 'agenda_archive_pagination',
				pageInfoId: 'agenda_archive_page_info',
				pageControlsId: 'agenda_archive_page_controls',
				pageNumbersId: 'agenda_archive_page_numbers',
				prevId: 'agenda_archive_prev',
				nextId: 'agenda_archive_next',
				itemLabel: 'arsip'
			});
		}
	}
});
</script>
<script>
(function () {
	const form = document.getElementById('agenda-form');
	if (!form) return;
	const key = 'admin_autosave_agenda';
	const save = () => {
		const payload = {};
		form.querySelectorAll('input, textarea, select').forEach((el) => {
			if (!el.name || el.type === 'hidden' || el.type === 'submit') return;
			if (el.type === 'radio') {
				if (el.checked) payload[el.name] = el.value;
				return;
			}
			payload[el.name] = el.value;
		});
		localStorage.setItem(key, JSON.stringify(payload));
	};
	const raw = localStorage.getItem(key);
	if (raw) {
		try {
			const data = JSON.parse(raw);
			Object.keys(data).forEach((name) => {
				form.querySelectorAll(`[name="${name}"]`).forEach((el) => {
					if (el.type === 'radio') {
						el.checked = String(el.value) === String(data[name]);
					} else if (typeof data[name] === 'string') {
						el.value = data[name];
					}
				});
			});
		} catch (_) {}
	}
	form.addEventListener('input', save);
	form.addEventListener('change', save);
	form.addEventListener('submit', () => localStorage.removeItem(key));
})();
</script>
