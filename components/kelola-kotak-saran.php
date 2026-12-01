<?php
require_once dirname(__DIR__) . '/kotak_saran_store.php';

if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['unlock_kotak_saran_code'])) {
		$code = trim((string) $_POST['unlock_kotak_saran_code']);
		if (ukmi_verify_admin_key((string) ($config['key'] ?? ''), $code)) {
			$kotakSaranUnlocked = true;
			$_SESSION['kotak_saran_unlocked'] = true;
			$message = 'Mode akses tinggi aktif untuk mengelola Kotak Saran.';
		} else {
			$error = 'Key admin saat ini salah.';
		}
	}

	if ($loggedIn && isset($_POST['ks_admin_action'])) {
		if (!$kotakSaranUnlocked) {
			$error = 'Masukkan sandi mode akses tinggi sebelum mengelola Kotak Saran.';
		} else {
			$ksAction = trim((string) $_POST['ks_admin_action']);
			$postId = trim((string) ($_POST['post_id'] ?? ''));

			if ($ksAction === 'reset_all_votes') {
				$res = ks_reset_all_votes();
				if (!empty($res['ok'])) {
					$message = 'Seluruh suara dukung naik/turun pada Kotak Saran berhasil direset (' . (int) ($res['reset_count'] ?? 0) . ' usulan terdampak).';
					appendLog($config, $configPath, 'kotak-saran-reset-all-votes', $maxLogs, $archiveLimitDays);
				} else {
					$error = (string) ($res['error'] ?? 'Gagal mereset seluruh suara.');
				}
			} elseif ($ksAction === 'toggle_approve') {
				$approved = ((string) ($_POST['approved'] ?? '0')) === '1';
				$note = trim((string) ($_POST['approved_note'] ?? ''));
				$res = ks_toggle_approve_post($postId, $approved, $note);
				if (!empty($res['ok'])) {
					$message = $approved
						? 'Postingan Kotak Saran ditandai sebagai Disetujui & Diterapkan.'
						: 'Tanda persetujuan pada postingan Kotak Saran dibatalkan.';
					appendLog($config, $configPath, $approved ? 'kotak-saran-approved' : 'kotak-saran-unapproved', $maxLogs, $archiveLimitDays);
				} else {
					$error = (string) ($res['error'] ?? 'Gagal mengubah status persetujuan.');
				}
			} elseif ($ksAction === 'delete_post') {
				$res = ks_delete_post($postId);
				if (!empty($res['ok'])) {
					$message = 'Postingan Kotak Saran berhasil dihapus.';
					appendLog($config, $configPath, 'kotak-saran-deleted', $maxLogs, $archiveLimitDays);
				} else {
					$error = (string) ($res['error'] ?? 'Gagal menghapus postingan.');
				}
			}
		}
	}

	return;
}

$ksStore = ks_read_store();
$ksPosts = is_array($ksStore['posts'] ?? null) ? $ksStore['posts'] : [];
$ksTitleById = [];
foreach ($ksPosts as $ksItem) {
	if (is_array($ksItem) && !empty($ksItem['id'])) {
		$ksTitleById[(string) $ksItem['id']] = (string) ($ksItem['title'] ?? '');
	}
}
?>
<div class="section" style="margin-top: 10px;">
	<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px;">
		<h2 style="margin:0; font-size:16px;">Kelola Kotak Saran (FAQ)</h2>
		<a href="/faq/kotak-saran" target="_blank" rel="noopener" style="font-size:13px;">Buka Kotak Saran &rarr;</a>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">Reset suara dukung naik/turun, tandai saran yang sudah disetujui &amp; diterapkan, atau hapus postingan yang tidak relevan. Perlu membuka <strong>mode akses tinggi</strong>.</p>

	<form method="post" class="stack-sm" style="margin-bottom:12px;"><?php echo ukmi_csrf_field(); ?>
		<div class="inline-actions" style="align-items:center; gap:10px;">
			<label for="unlock_kotak_saran_code" class="sr-only">Key admin saat ini</label>
			<input type="password" id="unlock_kotak_saran_code" name="unlock_kotak_saran_code" placeholder="Masukkan key admin saat ini untuk membuka mode akses tinggi" style="flex:1; padding:12px 14px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);" autocomplete="current-password">
			<button type="submit" style="max-width:180px;">Buka</button>
		</div>
	</form>

	<div style="<?php echo $kotakSaranUnlocked ? '' : 'opacity:0.6; pointer-events:none;'; ?>" <?php echo $kotakSaranUnlocked ? '' : 'inert'; ?>>
		<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.22); background: rgba(255,255,255,0.02); margin-bottom:12px;">
			<span class="muted-text" style="font-size:13px;">Total postingan saat ini: <strong><?php echo count($ksPosts); ?></strong></span>
			<form method="post" onsubmit="return uiConfirm(event, 'Reset semua suara dukung naik dan dukung turun pada seluruh usulan aturan?');" style="margin:0;">
				<?php echo ukmi_csrf_field(); ?>
				<input type="hidden" name="ks_admin_action" value="reset_all_votes">
				<button type="submit" class="btn-danger-outline" style="width:auto; padding:8px 12px; font-size:13px;">Reset Semua Dukung Naik / Turun</button>
			</form>
		</div>

		<?php if (empty($ksPosts)): ?>
			<p class="muted-text" style="margin:0;">Belum ada postingan di Kotak Saran.</p>
		<?php else: ?>
			<div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin-bottom:10px;">
				<label for="ks_admin_search" class="sr-only">Cari postingan Kotak Saran</label>
				<input type="search" id="ks_admin_search" placeholder="Cari judul, isi, penulis, kategori, atau dokumen..." autocomplete="off" style="flex:1 1 260px; min-width:200px; padding:9px 11px; border-radius:9px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
			</div>
			<p class="muted-text" id="ks_admin_search_info" style="margin:0 0 8px; font-size:12px;"></p>
			<p class="muted-text" id="ks_admin_empty" style="margin:0 0 8px; display:none;">Tidak ada postingan Kotak Saran yang cocok dengan pencarian.</p>
			<div id="ks_admin_list" class="stack-sm" style="gap:10px;">
				<?php foreach ($ksPosts as $post): ?>
					<?php
					if (!is_array($post)) continue;
					$pid = (string) ($post['id'] ?? '');
					$cat = (($post['category'] ?? '') === 'umum') ? 'umum' : 'aturan';
					$isApproved = !empty($post['approved']);
					$approvedNote = (string) ($post['approved_note'] ?? '');
					$docRef = is_array($post['doc_ref'] ?? null) ? $post['doc_ref'] : [];
					$voteSummary = ks_summarize_votes($post, null);
					$commentsCount = is_array($post['comments'] ?? null) ? count($post['comments']) : 0;
					$parentId = trim((string) ($post['parent_id'] ?? ''));
					$parentTitle = $parentId !== '' ? ($ksTitleById[$parentId] ?? '') : '';
					$ksSearchBlob = implode(' ', array_filter([
						(string) ($post['title'] ?? ''),
						(string) ($post['body'] ?? ''),
						(string) ($post['author'] ?? ''),
						$cat === 'aturan' ? 'Usulan Aturan' : 'Saran Umum',
						$parentId !== '' ? 'sub-postingan poin ' . $parentTitle : '',
						(string) ($docRef['doc_title'] ?? ''),
						(string) ($docRef['section'] ?? ''),
						$approvedNote,
					]));
					?>
					<div class="ks-admin-item" data-search="<?php echo htmlspecialchars($ksSearchBlob, ENT_QUOTES, 'UTF-8'); ?>" style="border:1px solid rgba(148,163,184,0.25); border-radius:10px; padding:12px; background: rgba(255,255,255,0.02);">
						<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; margin-bottom:6px;">
							<div style="display:flex; flex-wrap:wrap; align-items:center; gap:6px;">
								<span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; background:<?php echo $cat === 'aturan' ? 'rgba(56,189,248,0.16)' : 'rgba(168,85,247,0.16)'; ?>; color:<?php echo $cat === 'aturan' ? '#7dd3fc' : '#d8b4fe'; ?>;">
									<?php echo $cat === 'aturan' ? 'Usulan Aturan' : 'Saran Umum'; ?>
								</span>
								<?php if ($parentId !== ''): ?>
									<span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; background:rgba(250,204,21,0.16); color:#fde047;">Poin / Sub-Postingan</span>
								<?php endif; ?>
								<?php if ($isApproved): ?>
									<span style="font-size:11px; font-weight:700; padding:2px 8px; border-radius:999px; background:rgba(34,197,94,0.18); color:#86efac;">&#10003; Disetujui &amp; Diterapkan</span>
								<?php endif; ?>
								<span class="muted-text" style="font-size:12px;">oleh <strong><?php echo htmlspecialchars((string) ($post['author'] ?? 'Anonim'), ENT_QUOTES, 'UTF-8'); ?></strong></span>
							</div>
							<span class="muted-text" style="font-size:12px;">
								<?php if ($cat === 'aturan'): ?>
									&#9650; <?php echo (int) $voteSummary['upvotes']; ?> &middot; &#9660; <?php echo (int) $voteSummary['downvotes']; ?> (Skor <?php echo (int) $voteSummary['score']; ?>)
								<?php else: ?>
									<?php echo $commentsCount; ?> komentar utama
								<?php endif; ?>
							</span>
						</div>

						<div style="font-weight:700; font-size:14px; margin-bottom:4px;"><?php echo htmlspecialchars((string) ($post['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
						<?php if ($parentId !== '' && $parentTitle !== ''): ?>
							<div class="muted-text" style="font-size:12px; margin-bottom:4px;">Bagian dari: <strong><?php echo htmlspecialchars($parentTitle, ENT_QUOTES, 'UTF-8'); ?></strong></div>
						<?php endif; ?>
						<?php if ($cat === 'aturan' && !empty($docRef)): ?>
							<div class="muted-text" style="font-size:12px; margin-bottom:4px;">
								Dokumen: <strong><?php echo htmlspecialchars((string) ($docRef['doc_title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong> &middot; Hal. <?php echo (int) ($docRef['page'] ?? 1); ?> &middot; <?php echo htmlspecialchars((string) ($docRef['section'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>
							</div>
						<?php endif; ?>
						<p class="muted-text" style="margin:0 0 10px; font-size:13px; white-space:pre-line;"><?php echo htmlspecialchars((string) ($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>

						<div style="display:flex; flex-wrap:wrap; align-items:center; gap:8px;">
							<form method="post" style="display:flex; flex-wrap:wrap; align-items:center; gap:6px; margin:0; flex:1 1 280px;">
								<?php echo ukmi_csrf_field(); ?>
								<input type="hidden" name="ks_admin_action" value="toggle_approve">
								<input type="hidden" name="post_id" value="<?php echo htmlspecialchars($pid, ENT_QUOTES, 'UTF-8'); ?>">
								<input type="hidden" name="approved" value="<?php echo $isApproved ? '0' : '1'; ?>">
								<?php if (!$isApproved): ?>
									<input type="text" name="approved_note" maxlength="240" placeholder="Catatan penerapan (opsional)" style="flex:1; min-width:160px; padding:7px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text); font-size:12px;">
								<?php endif; ?>
								<button type="submit" style="width:auto; padding:7px 12px; font-size:12px; <?php echo $isApproved ? 'background:rgba(148,163,184,0.16); color:var(--text);' : 'background:rgba(34,197,94,0.2); border:1px solid rgba(34,197,94,0.45); color:#86efac;'; ?>">
									<?php echo $isApproved ? 'Batalkan Approve' : 'Tandai Approve (Diterapkan)'; ?>
								</button>
							</form>

							<form method="post" onsubmit="return uiConfirm(event, 'Hapus postingan Kotak Saran ini secara permanen?');" style="margin:0;">
								<?php echo ukmi_csrf_field(); ?>
								<input type="hidden" name="ks_admin_action" value="delete_post">
								<input type="hidden" name="post_id" value="<?php echo htmlspecialchars($pid, ENT_QUOTES, 'UTF-8'); ?>">
								<button type="submit" class="btn-danger-outline" style="width:auto; padding:7px 12px; font-size:12px;">Hapus</button>
							</form>
						</div>
						<?php if ($isApproved && $approvedNote !== ''): ?>
							<div class="muted-text" style="font-size:12px; margin-top:6px;">Catatan admin: <?php echo htmlspecialchars($approvedNote, ENT_QUOTES, 'UTF-8'); ?></div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
			<div id="ks_admin_pagination" style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:8px; margin-top:12px;">
				<span class="muted-text" id="ks_admin_page_info" style="font-size:12px;"></span>
				<div id="ks_admin_page_controls" style="display:flex; flex-wrap:wrap; align-items:center; gap:6px;">
					<button type="button" id="ks_admin_prev" class="btn-secondary" style="width:auto; padding:6px 10px; font-size:12px;">Sebelumnya</button>
					<span id="ks_admin_page_numbers" style="display:flex; flex-wrap:wrap; align-items:center; gap:4px;"></span>
					<button type="button" id="ks_admin_next" class="btn-secondary" style="width:auto; padding:6px 10px; font-size:12px;">Berikutnya</button>
				</div>
			</div>
			<script>
			(function () {
				var PER_PAGE = 5;
				var searchInput = document.getElementById('ks_admin_search');
				var listEl = document.getElementById('ks_admin_list');
				var infoEl = document.getElementById('ks_admin_search_info');
				var emptyEl = document.getElementById('ks_admin_empty');
				var paginationEl = document.getElementById('ks_admin_pagination');
				var pageInfoEl = document.getElementById('ks_admin_page_info');
				var pageControlsEl = document.getElementById('ks_admin_page_controls');
				var pageNumbersEl = document.getElementById('ks_admin_page_numbers');
				var prevBtn = document.getElementById('ks_admin_prev');
				var nextBtn = document.getElementById('ks_admin_next');
				if (!listEl) return;

				var items = Array.prototype.slice.call(listEl.querySelectorAll('.ks-admin-item'));
				var currentPage = 1;

				function getFiltered() {
					var q = (searchInput && searchInput.value ? searchInput.value : '').trim().toLowerCase();
					if (!q) return items;
					return items.filter(function (el) {
						var hay = (el.getAttribute('data-search') || el.textContent || '').toLowerCase();
						return hay.indexOf(q) !== -1;
					});
				}

				function render() {
					var q = (searchInput && searchInput.value ? searchInput.value : '').trim();
					var filtered = getFiltered();
					var total = filtered.length;
					var totalPages = Math.max(1, Math.ceil(total / PER_PAGE));
					if (currentPage > totalPages) currentPage = totalPages;
					if (currentPage < 1) currentPage = 1;

					var startIdx = (currentPage - 1) * PER_PAGE;
					var endIdx = startIdx + PER_PAGE;

					items.forEach(function (el) {
						el.style.display = 'none';
					});
					filtered.slice(startIdx, endIdx).forEach(function (el) {
						el.style.display = '';
					});

					if (infoEl) {
						infoEl.textContent = q === '' ? '' : 'Ditemukan ' + total + ' dari ' + items.length + ' postingan untuk "' + q + '".';
					}
					if (emptyEl) {
						emptyEl.style.display = total === 0 ? '' : 'none';
					}
					if (paginationEl) {
						paginationEl.style.display = total === 0 ? 'none' : 'flex';
					}
					if (pageInfoEl) {
						var from = total === 0 ? 0 : startIdx + 1;
						var to = Math.min(endIdx, total);
						pageInfoEl.textContent = 'Menampilkan ' + from + '\u2013' + to + ' dari ' + total + ' postingan (Hal. ' + currentPage + '/' + totalPages + ')';
					}
					if (pageControlsEl) {
						pageControlsEl.style.display = totalPages <= 1 ? 'none' : 'flex';
					}
					if (prevBtn) prevBtn.disabled = currentPage <= 1;
					if (nextBtn) nextBtn.disabled = currentPage >= totalPages;

					if (pageNumbersEl) {
						pageNumbersEl.innerHTML = '';
						for (var p = 1; p <= totalPages; p++) {
							(function (pageNum) {
								var btn = document.createElement('button');
								btn.type = 'button';
								btn.className = 'btn-secondary';
								btn.textContent = String(pageNum);
								btn.style.width = 'auto';
								btn.style.padding = '6px 10px';
								btn.style.fontSize = '12px';
								if (pageNum === currentPage) {
									btn.style.fontWeight = '700';
									btn.style.borderColor = 'rgba(56,189,248,0.6)';
									btn.style.background = 'rgba(56,189,248,0.18)';
								}
								btn.addEventListener('click', function () {
									currentPage = pageNum;
									render();
								});
								pageNumbersEl.appendChild(btn);
							})(p);
						}
					}
				}

				if (searchInput) {
					searchInput.addEventListener('input', function () {
						currentPage = 1;
						render();
					});
					searchInput.addEventListener('search', function () {
						currentPage = 1;
						render();
					});
				}
				if (prevBtn) {
					prevBtn.addEventListener('click', function () {
						if (currentPage > 1) {
							currentPage--;
							render();
						}
					});
				}
				if (nextBtn) {
					nextBtn.addEventListener('click', function () {
						currentPage++;
						render();
					});
				}

				render();
			})();
			</script>
		<?php endif; ?>
	</div>
</div>
