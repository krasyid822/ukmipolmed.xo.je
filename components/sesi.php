<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['logout_all'])) {
		$sessionVersion++;
		$config['session_version'] = $sessionVersion;
		appendLog($config, $configPath, 'logout-all', $maxLogs, $archiveLimitDays);
		session_destroy();
		$_SESSION = [];
		header('Location: /admin?msg=logout-all');
		exit;
	}
	return;
}
?>
<div class="section" style="margin-top: 8px;">
	<div class="cred-section-head">
		<h2>Sesi</h2>
		<span class="cred-badge cred-badge--active">Sesi Aktif</span>
	</div>
	<div class="cred-toolbar">
		<input type="search" id="admin_session_search" placeholder="Cari pengaturan sesi..." aria-label="Cari pengaturan sesi">
		<label class="cred-per-page" for="admin_session_per_page">
			<span>Tampilkan</span>
			<select id="admin_session_per_page">
				<option value="5">5</option>
				<option value="10" selected>10</option>
				<option value="25">25</option>
				<option value="50">50</option>
			</select>
			<span>baris</span>
		</label>
	</div>
	<div class="cred-table-wrap">
		<table class="cred-table" id="admin_session_table">
			<thead>
				<tr>
					<th style="width:44px;">#</th>
					<th>Item</th>
					<th>Keterangan</th>
					<th>Status</th>
					<th style="width:180px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<tr class="cred-data-row" data-search="sesi logout semua perangkat browser keluar log">
					<td class="cred-row-num muted-text">1</td>
					<td><div style="font-weight:600;">Semua Sesi Aktif</div></td>
					<td class="muted-text" style="font-size:12px;">Tombol &ldquo;Keluar&rdquo; di kanan atas hanya mengakhiri sesi ini. &ldquo;Logout semua sesi&rdquo; memaksa semua browser keluar dan dicatat di log.</td>
					<td><span class="cred-badge cred-badge--active">Sesi Aktif</span></td>
					<td>
						<div class="cred-actions">
							<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Logout semua sesi aktif di semua perangkat?');"><?php echo ukmi_csrf_field(); ?>
								<input type="hidden" name="logout_all" value="1">
								<button type="submit" class="btn-danger-outline">Logout semua sesi</button>
							</form>
						</div>
					</td>
				</tr>
				<tr id="admin_session_empty" style="display:none;">
					<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada item yang cocok dengan pencarian.</td>
				</tr>
			</tbody>
		</table>
	</div>
	<div id="admin_session_pagination" class="cred-pagination">
		<span class="muted-text" id="admin_session_page_info" style="font-size:12px;"></span>
		<div id="admin_session_page_controls" class="cred-page-controls">
			<button type="button" id="admin_session_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
			<span id="admin_session_page_numbers" class="cred-page-controls"></span>
			<button type="button" id="admin_session_next" class="btn-secondary cred-page-btn">Berikutnya</button>
		</div>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
	if (window.ukmiInitAdminTable) {
		window.ukmiInitAdminTable({
			tableId: 'admin_session_table',
			searchId: 'admin_session_search',
			perPageId: 'admin_session_per_page',
			emptyRowId: 'admin_session_empty',
			paginationId: 'admin_session_pagination',
			pageInfoId: 'admin_session_page_info',
			pageControlsId: 'admin_session_page_controls',
			pageNumbersId: 'admin_session_page_numbers',
			prevId: 'admin_session_prev',
			nextId: 'admin_session_next',
			itemLabel: 'item'
		});
	}
});
</script>
