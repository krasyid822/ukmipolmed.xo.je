<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && (isset($_POST['save_faqs']) || isset($_POST['faq_question']) || isset($_POST['faq_answer']))) {
		$questions = (array) ($_POST['faq_question'] ?? []);
		$answers = (array) ($_POST['faq_answer'] ?? []);
		$slugs = (array) ($_POST['faq_slug'] ?? []);
		$writtenAtValues = (array) ($_POST['faq_written_at'] ?? []);
		$updatedAtValues = (array) ($_POST['faq_updated_at'] ?? []);
		$newFaqs = [];
		$usedSlugs = [];
		$existingFaqsBySlug = [];
		foreach ((array) ($config['faqs'] ?? []) as $existingFaq) {
			if (!is_array($existingFaq)) continue;
			$existingSlug = trim((string) ($existingFaq['slug'] ?? ''));
			if ($existingSlug !== '') $existingFaqsBySlug[$existingSlug] = $existingFaq;
		}
		$nowStamp = date('c');
		foreach ($questions as $i => $questionVal) {
			$question = trim((string) $questionVal);
			$answer = trim((string) ($answers[$i] ?? ''));
			$slug = trim((string) ($slugs[$i] ?? ''));
			$writtenAt = trim((string) ($writtenAtValues[$i] ?? ''));
			$updatedAt = trim((string) ($updatedAtValues[$i] ?? ''));
			if ($question === '' && $answer === '') continue;
			if ($slug === '') {
				$slug = normalizeAdminFaqSlug($question !== '' ? $question : $answer);
			} else {
				$slug = normalizeAdminFaqSlug($slug);
			}
			$baseSlug = $slug;
			$counter = 2;
			while (isset($usedSlugs[$slug])) {
				$slug = $baseSlug . '-' . $counter;
				$counter++;
			}
			$usedSlugs[$slug] = true;
			$existingFaq = $existingFaqsBySlug[$slug] ?? null;
			if ($existingFaq === null) {
				$writtenTimestamp = $nowStamp;
				$updatedTimestamp = $nowStamp;
			} else {
				$writtenTimestamp = $writtenAt !== '' ? normalizeAdminFaqTimestamp($writtenAt) : $nowStamp;
				$contentChanged = trim((string) ($existingFaq['question'] ?? '')) !== $question
					|| trim((string) ($existingFaq['answer'] ?? '')) !== $answer;
				if ($contentChanged) {
					$updatedTimestamp = $nowStamp;
				} else {
					$updatedTimestamp = $updatedAt !== '' ? normalizeAdminFaqTimestamp($updatedAt) : $writtenTimestamp;
				}
			}
			$newFaqs[] = [
				'question' => $question ?: 'Pertanyaan',
				'answer' => $answer ?: 'Jawaban',
				'slug' => $slug,
				'written_at' => $writtenTimestamp,
				'updated_at' => $updatedTimestamp,
			];
		}
		$config['faqs'] = $newFaqs;
		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan FAQ.';
		} else {
			$faqs = $newFaqs;
			$message = 'FAQ diperbarui.';
			appendLog($config, $configPath, 'faqs-updated', $maxLogs, $archiveLimitDays);
		}
	}
	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Pengelola FAQ</h2>
		<span class="cred-badge cred-badge--accent" id="faq_count_badge"><?php echo count($faqs ?? []); ?> FAQ</span>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">FAQ yang disimpan di sini akan dipakai halaman FAQ publik. Item bisa ditambah, diedit, diurutkan, atau dihapus dari tabel ini.</p>
	<form method="post" class="stack-sm" id="faq-form" data-autosave-key="faqs"><?php echo ukmi_csrf_field(); ?>
		<div class="cred-toolbar">
			<input type="search" id="faq_search" placeholder="Cari pertanyaan, jawaban, atau slug..." aria-label="Cari FAQ">
			<label class="cred-per-page" for="faq_per_page">
				<span>Tampilkan</span>
				<select id="faq_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>
		<div class="cred-table-wrap">
			<table class="cred-table" id="faq_table">
				<thead>
					<tr>
						<th style="width:44px;">#</th>
						<th>Pertanyaan &amp; Jawaban</th>
						<th style="width:170px;">Waktu</th>
						<th style="width:160px;">Aksi</th>
					</tr>
				</thead>
				<tbody id="faq-list">
					<?php $faqItems = is_array($faqs ?? null) ? $faqs : []; ?>
					<?php foreach ($faqItems as $faqIdx => $faqItem):
						$fQ = (string) ($faqItem['question'] ?? '');
						$fA = (string) ($faqItem['answer'] ?? '');
						$fSlug = (string) ($faqItem['slug'] ?? '');
						$fWritten = (string) ($faqItem['written_at'] ?? '');
						$fUpdated = (string) ($faqItem['updated_at'] ?? '');
						$fSearch = strtolower(trim($fQ . ' ' . $fA . ' ' . $fSlug));
					?>
					<tr class="faq-item cred-data-row" data-search="<?php echo htmlspecialchars($fSearch, ENT_QUOTES, 'UTF-8'); ?>">
						<td class="muted-text">
							<span class="cred-row-num"><?php echo $faqIdx + 1; ?></span>
							<input type="hidden" name="faq_question[]" value="<?php echo htmlspecialchars($fQ, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="faq_answer[]" value="<?php echo htmlspecialchars($fA, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="faq_slug[]" value="<?php echo htmlspecialchars($fSlug, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="faq_written_at[]" value="<?php echo htmlspecialchars($fWritten, ENT_QUOTES, 'UTF-8'); ?>">
							<input type="hidden" name="faq_updated_at[]" value="<?php echo htmlspecialchars($fUpdated, ENT_QUOTES, 'UTF-8'); ?>">
						</td>
						<td>
							<div class="faq-cell-q" style="font-weight:600;"><?php echo htmlspecialchars($fQ !== '' ? $fQ : '-', ENT_QUOTES, 'UTF-8'); ?></div>
							<div class="faq-cell-a muted-text" style="font-size:12px; max-width:420px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($fA !== '' ? $fA : '-', ENT_QUOTES, 'UTF-8'); ?></div>
							<?php if ($fSlug !== ''): ?><div class="faq-cell-slug muted-text" style="font-size:11px;">#<?php echo htmlspecialchars($fSlug, ENT_QUOTES, 'UTF-8'); ?></div><?php endif; ?>
						</td>
						<td style="font-size:11.5px;" class="muted-text">
							<div>Ditulis: <?php if ($fWritten !== ''): ?><time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($fWritten, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($fWritten, ENT_QUOTES, 'UTF-8'); ?></time><?php else: ?>Otomatis saat disimpan<?php endif; ?></div>
							<div>Diupdate: <?php if ($fUpdated !== ''): ?><time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($fUpdated, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($fUpdated, ENT_QUOTES, 'UTF-8'); ?></time><?php else: ?>Otomatis saat disimpan<?php endif; ?></div>
						</td>
						<td>
							<div class="cred-actions">
								<button type="button" class="btn-secondary cred-page-btn faq-move-up" title="Naik">↑</button>
								<button type="button" class="btn-secondary cred-page-btn faq-move-down" title="Turun">↓</button>
								<button type="button" class="btn-secondary cred-page-btn faq-edit-btn">Edit</button>
								<button type="button" class="btn-danger-outline cred-page-btn faq-delete-btn">Hapus</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="faq_empty" style="display:<?php echo empty($faqItems) ? '' : 'none'; ?>;">
						<td colspan="4" class="cred-empty-row">Belum ada FAQ. Klik "Tambah FAQ" untuk menambahkan.</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div id="faq_pagination" class="cred-pagination">
			<span class="muted-text" id="faq_page_info" style="font-size:12px;"></span>
			<div id="faq_page_controls" class="cred-page-controls">
				<button type="button" id="faq_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="faq_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="faq_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
		<div class="inline-actions" style="margin-top: 6px;">
			<button type="button" id="add-faq" class="btn-secondary">Tambah FAQ</button>
			<button type="submit" name="save_faqs" value="1">Simpan</button>
		</div>
		<p class="muted-text" style="margin:4px 0 0;">Slug, Ditulis, dan Diupdate terisi otomatis. Slug dan Ditulis ditetapkan saat kartu pertama kali disimpan, Diupdate ikut berubah saat isi FAQ diedit.</p>
	</form>
</div>

<!-- Modal Edit / Tambah FAQ -->
<div id="faq_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="faq_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="faq_modal_title">Edit FAQ</h3>
		</div>
		<form class="stack-sm" id="faq_modal_form">
			<div>
				<label for="modal_faq_question">Pertanyaan</label>
				<input type="text" id="modal_faq_question" required placeholder="Tulis pertanyaan FAQ">
			</div>
			<div>
				<label for="modal_faq_answer">Jawaban</label>
				<textarea id="modal_faq_answer" rows="5" required placeholder="Tulis jawaban FAQ"></textarea>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('faq_edit_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	function initFaqUI() {
		var form = document.getElementById('faq-form');
		var faqList = document.getElementById('faq-list');
		var addFaq = document.getElementById('add-faq');
		var emptyRow = document.getElementById('faq_empty');
		var countBadge = document.getElementById('faq_count_badge');
		if (!form || !faqList || !addFaq) return;

		var editingRow = null;
		var tableCtrl = null;

		function esc(v) {
			return String(v || '')
				.replace(/&/g, '&amp;')
				.replace(/</g, '&lt;')
				.replace(/>/g, '&gt;')
				.replace(/"/g, '&quot;')
				.replace(/'/g, '&#039;');
		}

		function markDirty() {
			form.dispatchEvent(new Event('input', { bubbles: true }));
		}

		function syncMeta() {
			var rows = Array.prototype.slice.call(faqList.querySelectorAll('tr.cred-data-row'));
			rows.forEach(function (tr, idx) {
				var numEl = tr.querySelector('.cred-row-num');
				if (numEl) numEl.textContent = String(idx + 1);
				var upBtn = tr.querySelector('.faq-move-up');
				var downBtn = tr.querySelector('.faq-move-down');
				if (upBtn) upBtn.disabled = (idx === 0);
				if (downBtn) downBtn.disabled = (idx === rows.length - 1);
			});
			if (emptyRow) emptyRow.style.display = rows.length === 0 ? '' : 'none';
			if (countBadge) countBadge.textContent = rows.length + ' FAQ';
			addFaq.disabled = rows.length >= 50;
			addFaq.title = addFaq.disabled ? 'Maksimal 50 FAQ' : '';
			if (tableCtrl && tableCtrl.refresh) tableCtrl.refresh();
			if (window.ukmiFormatLocalTimes) window.ukmiFormatLocalTimes();
		}

		function smoothSwap(trA, trB, movedRow) {
			var doSwap = function () {
				if (trB.compareDocumentPosition(trA) & Node.DOCUMENT_POSITION_FOLLOWING) {
					faqList.insertBefore(trA, trB);
				} else {
					faqList.insertBefore(trB, trA);
				}
				if (movedRow) movedRow.classList.add('cred-row-pending');
				syncMeta();
				markDirty();
			};
			if (typeof document.startViewTransition === 'function') {
				document.startViewTransition(doSwap);
			} else {
				var rectA = trA.getBoundingClientRect();
				var rectB = trB.getBoundingClientRect();
				doSwap();
				var dyA = rectA.top - trA.getBoundingClientRect().top;
				var dyB = rectB.top - trB.getBoundingClientRect().top;
				[ [trA, dyA], [trB, dyB] ].forEach(function (pair) {
					var el = pair[0], dy = pair[1];
					if (!dy) return;
					el.style.transition = 'none';
					el.style.transform = 'translateY(' + dy + 'px)';
					el.offsetHeight;
					el.style.transition = 'transform 220ms cubic-bezier(0.22, 1, 0.36, 1)';
					el.style.transform = '';
				});
			}
		}

		function createRow(q, a) {
			var tr = document.createElement('tr');
			tr.className = 'faq-item cred-data-row cred-row-pending';
			tr.setAttribute('data-search', (q + ' ' + a).toLowerCase().trim());
			tr.innerHTML =
				'<td class="muted-text">' +
					'<span class="cred-row-num"></span>' +
					'<input type="hidden" name="faq_question[]" value="' + esc(q) + '">' +
					'<input type="hidden" name="faq_answer[]" value="' + esc(a) + '">' +
					'<input type="hidden" name="faq_slug[]" value="">' +
					'<input type="hidden" name="faq_written_at[]" value="">' +
					'<input type="hidden" name="faq_updated_at[]" value="">' +
				'</td>' +
				'<td>' +
					'<div class="faq-cell-q" style="font-weight:600;">' + esc(q || '-') + '</div>' +
					'<div class="faq-cell-a muted-text" style="font-size:12px; max-width:420px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">' + esc(a || '-') + '</div>' +
				'</td>' +
				'<td style="font-size:11.5px;" class="muted-text">' +
					'<div>Ditulis: Otomatis saat disimpan</div>' +
					'<div>Diupdate: Otomatis saat disimpan</div>' +
				'</td>' +
				'<td>' +
					'<div class="cred-actions">' +
						'<button type="button" class="btn-secondary cred-page-btn faq-move-up" title="Naik">↑</button>' +
						'<button type="button" class="btn-secondary cred-page-btn faq-move-down" title="Turun">↓</button>' +
						'<button type="button" class="btn-secondary cred-page-btn faq-edit-btn">Edit</button>' +
						'<button type="button" class="btn-danger-outline cred-page-btn faq-delete-btn">Hapus</button>' +
					'</div>' +
				'</td>';
			return tr;
		}

		function openFaqModal(tr) {
			editingRow = tr || null;
			var titleEl = document.getElementById('faq_modal_title');
			var qEl = document.getElementById('modal_faq_question');
			var aEl = document.getElementById('modal_faq_answer');
			if (titleEl) titleEl.textContent = editingRow ? 'Edit FAQ' : 'Tambah FAQ';
			if (qEl) qEl.value = editingRow ? (editingRow.querySelector('input[name="faq_question[]"]')?.value || '') : '';
			if (aEl) aEl.value = editingRow ? (editingRow.querySelector('input[name="faq_answer[]"]')?.value || '') : '';
			if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('faq_edit_modal');
			if (qEl) setTimeout(function () { qEl.focus(); }, 60);
		}

		faqList.addEventListener('click', function (e) {
			var tr = e.target.closest('tr.cred-data-row');
			if (!tr) return;
			if (e.target.closest('.faq-edit-btn')) {
				openFaqModal(tr);
				return;
			}
			if (e.target.closest('.faq-delete-btn')) {
				tr.remove();
				syncMeta();
				markDirty();
				return;
			}
			if (e.target.closest('.faq-move-up')) {
				var prev = tr.previousElementSibling;
				while (prev && !prev.classList.contains('cred-data-row')) prev = prev.previousElementSibling;
				if (prev) smoothSwap(tr, prev, tr);
				return;
			}
			if (e.target.closest('.faq-move-down')) {
				var next = tr.nextElementSibling;
				while (next && !next.classList.contains('cred-data-row')) next = next.nextElementSibling;
				if (next) smoothSwap(next, tr, tr);
				return;
			}
		});

		addFaq.addEventListener('click', function () {
			if (faqList.querySelectorAll('tr.cred-data-row').length >= 50) return;
			openFaqModal(null);
		});

		var modalForm = document.getElementById('faq_modal_form');
		if (modalForm) {
			modalForm.addEventListener('submit', function (e) {
				e.preventDefault();
				var q = (document.getElementById('modal_faq_question')?.value || '').trim();
				var a = (document.getElementById('modal_faq_answer')?.value || '').trim();
				if (!q && !a) return;
				if (editingRow) {
					var qInp = editingRow.querySelector('input[name="faq_question[]"]');
					var aInp = editingRow.querySelector('input[name="faq_answer[]"]');
					var slugVal = editingRow.querySelector('input[name="faq_slug[]"]')?.value || '';
					if (qInp) qInp.value = q;
					if (aInp) aInp.value = a;
					var qCell = editingRow.querySelector('.faq-cell-q');
					var aCell = editingRow.querySelector('.faq-cell-a');
					if (qCell) qCell.textContent = q || '-';
					if (aCell) aCell.textContent = a || '-';
					editingRow.setAttribute('data-search', (q + ' ' + a + ' ' + slugVal).toLowerCase().trim());
					editingRow.classList.add('cred-row-pending');
				} else {
					var newTr = createRow(q, a);
					if (emptyRow && emptyRow.parentNode === faqList) {
						faqList.insertBefore(newTr, emptyRow);
					} else {
						faqList.appendChild(newTr);
					}
				}
				syncMeta();
				markDirty();
				if (window.ukmiCloseCredModal) window.ukmiCloseCredModal('faq_edit_modal');
			});
		}

		var modalOverlay = document.getElementById('faq_edit_modal');
		if (modalOverlay) {
			modalOverlay.addEventListener('click', function (e) {
				if (e.target === modalOverlay && window.ukmiCloseCredModal) window.ukmiCloseCredModal('faq_edit_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && modalOverlay.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('faq_edit_modal');
				}
			});
		}

		if (window.ukmiInitAdminTable) {
			tableCtrl = window.ukmiInitAdminTable({
				tableId: 'faq_table',
				searchId: 'faq_search',
				perPageId: 'faq_per_page',
				emptyRowId: 'faq_empty',
				paginationId: 'faq_pagination',
				pageInfoId: 'faq_page_info',
				pageControlsId: 'faq_page_controls',
				pageNumbersId: 'faq_page_numbers',
				prevId: 'faq_prev',
				nextId: 'faq_next',
				emptyMessage: 'Belum ada FAQ. Klik "Tambah FAQ" untuk menambahkan.'
			});
		}
		syncMeta();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initFaqUI);
	} else {
		initFaqUI();
	}
	document.addEventListener('ukmi:soft-save-done', initFaqUI);
})();
</script>
