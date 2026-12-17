<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['unlock_insights_code'])) {
		$code = trim((string) $_POST['unlock_insights_code']);
		if (ukmi_verify_admin_key((string) ($config['key'] ?? ''), $code)) {
			$insightsUnlocked = true;
			$_SESSION['insights_unlocked'] = true;
			$message = 'Mode akses tinggi aktif untuk reset insight.';
		} else {
			$error = 'Key admin saat ini salah.';
		}
	}

	if ($loggedIn && isset($_POST['reset_insights'])) {
		if (!$insightsUnlocked) {
			$error = 'Masukkan sandi mode akses tinggi sebelum mereset insight.';
		} else {
			$newData = [
				'total' => 0,
				'events' => [],
				'history' => [],
				'updated_at' => date('c'),
			];
			$encoded = json_encode($newData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($insightPath, $encoded) === false) {
				$error = 'Gagal mereset insights.json.';
			} else {
				$message = 'insights.json berhasil dikosongkan.';
				appendLog($config, $configPath, 'insights-reset', $maxLogs, $archiveLimitDays);
				unset($_SESSION['insights_unlocked']);
				$insightsUnlocked = false;
			}
		}
	}

	return;
}

$insightCache = function_exists('store_cache_actual_file') ? store_cache_actual_file('insights') : '';
$insightSizeBytes = function_exists('store_cache_size') ? store_cache_size('insights') : (($insightCache && is_readable($insightCache)) ? (int) filesize($insightCache) : (file_exists($insightPath) ? (int) filesize($insightPath) : 0));
$insightSizeMB = round($insightSizeBytes / (1024 * 1024), 2);
$storagePool = function_exists('s3_storage_pool') ? s3_storage_pool(false) : null;
$storageRemainingMB = $storagePool ? round((int) $storagePool['remaining_bytes'] / (1024 * 1024), 2) : null;
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Penyimpanan insight</h2>
		<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
			<span class="cred-badge <?php echo $insightsUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
				<?php echo $insightsUnlocked ? 'Mode Akses Tinggi Aktif' : 'Terkunci'; ?>
			</span>
			<?php if ($insightsUnlocked): ?>
				<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
					<input type="hidden" name="lock_high_access" value="insights_unlocked">
					<button type="submit" class="btn-secondary" style="width:auto; padding:4px 9px; font-size:11px;">Kunci</button>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<div class="cred-toolbar">
		<input type="search" id="insight_storage_search" placeholder="Cari penyimpanan insight..." aria-label="Cari penyimpanan insight">
		<label class="cred-per-page" for="insight_storage_per_page">
			<span>Tampilkan</span>
			<select id="insight_storage_per_page">
				<option value="5">5</option>
				<option value="10" selected>10</option>
				<option value="25">25</option>
				<option value="50">50</option>
			</select>
			<span>baris</span>
		</label>
	</div>
	<div class="cred-table-wrap">
		<table class="cred-table" id="insight_storage_table">
			<thead>
				<tr>
					<th style="width:44px;">#</th>
					<th>Item</th>
					<th>Kapasitas</th>
					<th>Status</th>
					<th style="width:200px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<tr class="cred-data-row" data-search="penyimpanan insights.json ukuran kapasitas s3 reset">
					<td class="cred-row-num muted-text">1</td>
					<td>
						<div style="font-weight:600;">Penyimpanan <code>insights.json</code></div>
						<div class="muted-text" style="font-size:12px;">Sebaiknya hanya bersihkan jika terjadi pergantian kepengurusan.</div>
					</td>
					<td class="muted-text" style="font-size:12px;">
						<div>Ukuran: <strong><?php echo htmlspecialchars(number_format($insightSizeMB, 2), ENT_QUOTES, 'UTF-8'); ?> MB</strong></div>
						<div>Batas S3: <?php echo $storageRemainingMB === null ? 'tidak diketahui' : htmlspecialchars(number_format($storageRemainingMB, 2), ENT_QUOTES, 'UTF-8') . ' MB'; ?></div>
					</td>
					<td>
						<span class="cred-badge <?php echo $insightsUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
							<?php echo $insightsUnlocked ? 'Terbuka' : 'Terkunci'; ?>
						</span>
					</td>
					<td>
						<div class="cred-actions">
							<?php if ($insightsUnlocked): ?>
							<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Kosongkan seluruh data insights.json? Aksi ini tidak dapat dibatalkan.');"><?php echo ukmi_csrf_field(); ?>
								<input type="hidden" name="reset_insights" value="1">
								<button type="submit" class="btn-danger-outline">Kosongkan insights.json</button>
							</form>
							<?php else: ?>
							<button type="button" class="btn-danger-outline" onclick="window.ukmiRequestHighAccess && window.ukmiRequestHighAccess('unlock_insights_code', 'Mode Akses Tinggi — Penyimpanan Insight', 'Masukkan key admin saat ini untuk mengosongkan insights.json.')">Kosongkan insights.json</button>
							<?php endif; ?>
						</div>
					</td>
				</tr>
				<tr id="insight_storage_empty" style="display:none;">
					<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada item yang cocok dengan pencarian.</td>
				</tr>
			</tbody>
		</table>
	</div>
	<div id="insight_storage_pagination" class="cred-pagination">
		<span class="muted-text" id="insight_storage_page_info" style="font-size:12px;"></span>
		<div id="insight_storage_page_controls" class="cred-page-controls">
			<button type="button" id="insight_storage_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
			<span id="insight_storage_page_numbers" class="cred-page-controls"></span>
			<button type="button" id="insight_storage_next" class="btn-secondary cred-page-btn">Berikutnya</button>
		</div>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
	if (window.ukmiInitAdminTable) {
		window.ukmiInitAdminTable({
			tableId: 'insight_storage_table',
			searchId: 'insight_storage_search',
			perPageId: 'insight_storage_per_page',
			emptyRowId: 'insight_storage_empty',
			paginationId: 'insight_storage_pagination',
			pageInfoId: 'insight_storage_page_info',
			pageControlsId: 'insight_storage_page_controls',
			pageNumbersId: 'insight_storage_page_numbers',
			prevId: 'insight_storage_prev',
			nextId: 'insight_storage_next',
			itemLabel: 'item'
		});
	}
});
</script>
