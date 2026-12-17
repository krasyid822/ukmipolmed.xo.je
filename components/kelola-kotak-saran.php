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
	<div class="cred-section-head">
		<h2>Kelola Kotak Saran (FAQ)</h2>
		<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
			<span class="cred-badge <?php echo $kotakSaranUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
				<?php echo $kotakSaranUnlocked ? 'Mode Akses Tinggi Aktif' : 'Terkunci'; ?>
			</span>
			<?php if ($kotakSaranUnlocked): ?>
				<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
					<input type="hidden" name="lock_high_access" value="kotak_saran_unlocked">
					<button type="submit" class="btn-secondary" style="width:auto; padding:4px 9px; font-size:11px;">Kunci</button>
				</form>
			<?php else: ?>
				<button type="button" class="btn-secondary" style="width:auto; padding:6px 11px; font-size:12px;" onclick="window.ukmiRequestHighAccess && window.ukmiRequestHighAccess('unlock_kotak_saran_code', 'Mode Akses Tinggi — Kelola Kotak Saran', 'Masukkan key admin saat ini untuk mengelola Kotak Saran.')">Buka Mode Akses Tinggi</button>
			<?php endif; ?>
			<a href="/faq/kotak-saran" target="_blank" rel="noopener" style="font-size:13px;">Buka Kotak Saran &rarr;</a>
		</div>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">Reset suara dukung naik/turun, tandai saran yang sudah disetujui &amp; diterapkan, atau hapus postingan yang tidak relevan. Perlu membuka <strong>mode akses tinggi</strong>.</p>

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
			<div class="cred-toolbar">
				<input type="search" id="ks_admin_search" placeholder="Cari judul, isi, penulis, kategori, atau dokumen..." autocomplete="off" aria-label="Cari postingan Kotak Saran">
				<label class="cred-per-page" for="ks_admin_per_page">
					<span>Tampilkan</span>
					<select id="ks_admin_per_page">
						<option value="5">5</option>
						<option value="10" selected>10</option>
						<option value="25">25</option>
						<option value="50">50</option>
					</select>
					<span>baris</span>
				</label>
			</div>
			<div class="cred-table-wrap">
				<table class="cred-table" id="ks_admin_table">
					<thead>
						<tr>
							<th style="width:44px;">#</th>
							<th>Usulan / Saran</th>
							<th style="width:165px;">Status &amp; Interaksi</th>
							<th style="width:170px;">Aksi</th>
						</tr>
					</thead>
					<tbody>
						<?php $ksIdx = 0; foreach ($ksPosts as $post): ?>
							<?php
							if (!is_array($post)) continue;
							$ksIdx++;
							$pid = (string) ($post['id'] ?? '');
							$cat = (($post['category'] ?? '') === 'umum') ? 'umum' : 'aturan';
							$isApproved = !empty($post['approved']);
							$approvedNote = (string) ($post['approved_note'] ?? '');
							$docRef = is_array($post['doc_ref'] ?? null) ? $post['doc_ref'] : [];
							$voteSummary = ks_summarize_votes($post, null);
							$commentsCount = is_array($post['comments'] ?? null) ? count($post['comments']) : 0;
							$parentId = trim((string) ($post['parent_id'] ?? ''));
							$parentTitle = $parentId !== '' ? ($ksTitleById[$parentId] ?? '') : '';
							$ksSearchBlob = strtolower(implode(' ', array_filter([
								(string) ($post['title'] ?? ''),
								(string) ($post['body'] ?? ''),
								(string) ($post['author'] ?? ''),
								$cat === 'aturan' ? 'Usulan Aturan' : 'Saran Umum',
								$parentId !== '' ? 'sub-postingan poin ' . $parentTitle : '',
								(string) ($docRef['doc_title'] ?? ''),
								(string) ($docRef['section'] ?? ''),
								$approvedNote,
							])));
							?>
							<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($ksSearchBlob, ENT_QUOTES, 'UTF-8'); ?>">
								<td class="cred-row-num muted-text"><?php echo $ksIdx; ?></td>
								<td>
									<div style="font-weight:600;"><?php echo htmlspecialchars((string) ($post['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
									<div style="display:flex; flex-wrap:wrap; align-items:center; gap:4px; margin:3px 0;">
										<span class="cred-badge <?php echo $cat === 'aturan' ? 'cred-badge--accent' : ''; ?>"><?php echo $cat === 'aturan' ? 'Usulan Aturan' : 'Saran Umum'; ?></span>
										<?php if ($parentId !== ''): ?>
											<span class="cred-badge cred-badge--warn">Poin</span>
										<?php endif; ?>
										<span class="muted-text" style="font-size:11.5px;">oleh <strong><?php echo htmlspecialchars((string) ($post['author'] ?? 'Anonim'), ENT_QUOTES, 'UTF-8'); ?></strong></span>
									</div>
									<?php if ($parentId !== '' && $parentTitle !== ''): ?>
										<div class="muted-text" style="font-size:11.5px;">Bagian dari: <strong><?php echo htmlspecialchars($parentTitle, ENT_QUOTES, 'UTF-8'); ?></strong></div>
									<?php endif; ?>
									<?php if ($cat === 'aturan' && !empty($docRef)): ?>
										<div class="muted-text" style="font-size:11.5px;">Dokumen: <strong><?php echo htmlspecialchars((string) ($docRef['doc_title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></strong> &middot; Hal. <?php echo (int) ($docRef['page'] ?? 1); ?></div>
									<?php endif; ?>
									<div class="muted-text" style="font-size:12px; max-width:420px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars((string) ($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
									<?php if ($isApproved && $approvedNote !== ''): ?>
										<div class="muted-text" style="font-size:11.5px; margin-top:2px;">Catatan admin: <?php echo htmlspecialchars($approvedNote, ENT_QUOTES, 'UTF-8'); ?></div>
									<?php endif; ?>
								</td>
								<td style="font-size:12px;">
									<?php if ($isApproved): ?>
										<div style="margin-bottom:4px;"><span class="cred-badge cred-badge--active">&#10003; Disetujui</span></div>
									<?php endif; ?>
									<div class="muted-text">
										<?php if ($cat === 'aturan'): ?>
											&#9650; <?php echo (int) $voteSummary['upvotes']; ?> &middot; &#9660; <?php echo (int) $voteSummary['downvotes']; ?> (Skor <?php echo (int) $voteSummary['score']; ?>)
										<?php else: ?>
											<?php echo $commentsCount; ?> komentar
										<?php endif; ?>
									</div>
								</td>
								<td>
									<div class="cred-actions">
										<?php if ($isApproved): ?>
											<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
												<input type="hidden" name="ks_admin_action" value="toggle_approve">
												<input type="hidden" name="post_id" value="<?php echo htmlspecialchars($pid, ENT_QUOTES, 'UTF-8'); ?>">
												<input type="hidden" name="approved" value="0">
												<button type="submit" class="btn-secondary cred-page-btn">Batal Approve</button>
											</form>
										<?php else: ?>
											<button type="button" class="btn-secondary cred-page-btn ks-open-approve-btn" data-post-id="<?php echo htmlspecialchars($pid, ENT_QUOTES, 'UTF-8'); ?>" data-post-title="<?php echo htmlspecialchars((string) ($post['title'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">Approve</button>
										<?php endif; ?>
										<form method="post" onsubmit="return uiConfirm(event, 'Hapus postingan Kotak Saran ini secara permanen?');" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
											<input type="hidden" name="ks_admin_action" value="delete_post">
											<input type="hidden" name="post_id" value="<?php echo htmlspecialchars($pid, ENT_QUOTES, 'UTF-8'); ?>">
											<button type="submit" class="btn-danger-outline cred-page-btn">Hapus</button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr id="ks_admin_empty" style="display:none;">
							<td colspan="4" class="cred-empty-row">Tidak ada postingan Kotak Saran yang cocok dengan pencarian.</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div id="ks_admin_pagination" class="cred-pagination">
				<span class="muted-text" id="ks_admin_page_info" style="font-size:12px;"></span>
				<div id="ks_admin_page_controls" class="cred-page-controls">
					<button type="button" id="ks_admin_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
					<span id="ks_admin_page_numbers" class="cred-page-controls"></span>
					<button type="button" id="ks_admin_next" class="btn-secondary cred-page-btn">Berikutnya</button>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>

<!-- Modal Approve Kotak Saran -->
<div id="ks_approve_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="ks_approve_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="ks_approve_modal_title">Tandai Approve (Diterapkan)</h3>
		</div>
		<form method="post" class="stack-sm" id="ks_approve_modal_form"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="ks_admin_action" value="toggle_approve">
			<input type="hidden" name="post_id" id="ks_modal_post_id" value="">
			<input type="hidden" name="approved" value="1">
			<p class="muted-text" id="ks_modal_post_label" style="margin:0; font-size:13px;"></p>
			<div>
				<label for="ks_modal_approved_note">Catatan penerapan (opsional)</label>
				<input type="text" name="approved_note" id="ks_modal_approved_note" maxlength="240" placeholder="Mis. Diterapkan pada revisi AD/ART 2026">
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('ks_approve_modal')" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script>
(function () {
	function initKsAdminUI() {
		if (window.ukmiInitAdminTable && document.getElementById('ks_admin_table')) {
			window.ukmiInitAdminTable({
				tableId: 'ks_admin_table',
				searchId: 'ks_admin_search',
				perPageId: 'ks_admin_per_page',
				emptyRowId: 'ks_admin_empty',
				paginationId: 'ks_admin_pagination',
				pageInfoId: 'ks_admin_page_info',
				pageControlsId: 'ks_admin_page_controls',
				pageNumbersId: 'ks_admin_page_numbers',
				prevId: 'ks_admin_prev',
				nextId: 'ks_admin_next',
				emptyMessage: 'Tidak ada postingan Kotak Saran yang cocok dengan pencarian.'
			});
		}

		var modalOverlay = document.getElementById('ks_approve_modal');
		var tableEl = document.getElementById('ks_admin_table');
		if (tableEl) {
			tableEl.addEventListener('click', function (e) {
				var btn = e.target.closest('.ks-open-approve-btn');
				if (!btn) return;
				var pidInp = document.getElementById('ks_modal_post_id');
				var noteInp = document.getElementById('ks_modal_approved_note');
				var labelEl = document.getElementById('ks_modal_post_label');
				if (pidInp) pidInp.value = btn.getAttribute('data-post-id') || '';
				if (noteInp) noteInp.value = '';
				if (labelEl) labelEl.textContent = btn.getAttribute('data-post-title') || '';
				if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('ks_approve_modal');
				if (noteInp) setTimeout(function () { noteInp.focus(); }, 60);
			});
		}
		if (modalOverlay) {
			modalOverlay.addEventListener('click', function (e) {
				if (e.target === modalOverlay && window.ukmiCloseCredModal) window.ukmiCloseCredModal('ks_approve_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && modalOverlay.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('ks_approve_modal');
				}
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initKsAdminUI);
	} else {
		initKsAdminUI();
	}
	document.addEventListener('ukmi:soft-save-done', initKsAdminUI);
})();
</script>
