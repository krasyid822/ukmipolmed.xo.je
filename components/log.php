<?php
if (($adminComponentMode ?? '') === 'handle') {
	appendLog($config, $configPath, $loggedIn ? 'view-auth' : 'view-guest', $maxLogs, $archiveLimitDays);
	return;
}

if (!function_exists('ukmi_log_event_meta')) {
	function ukmi_log_event_meta(string $event): array {
		$map = [
			'login-success' => ['label' => 'Login Berhasil', 'badge' => 'cred-badge--active'],
			'login-fail' => ['label' => 'Login Gagal', 'badge' => 'cred-badge--warn'],
			'auth-updated' => ['label' => 'Kredensial Diubah', 'badge' => 'cred-badge--warn'],
			'auth-recovered' => ['label' => 'Pemulihan Darurat Berhasil', 'badge' => 'cred-badge--warn'],
			'auth-recovery-fail' => ['label' => 'Pemulihan Darurat Gagal', 'badge' => 'cred-badge--warn'],
			'logout-all' => ['label' => 'Logout Semua Sesi', 'badge' => 'cred-badge--warn'],
			'view-auth' => ['label' => 'Akses Panel Admin', 'badge' => 'cred-badge--accent'],
			'view-guest' => ['label' => 'Kunjungan Halaman Login', 'badge' => 'cred-badge--muted'],
			'blog-updated' => ['label' => 'Blog Diperbarui', 'badge' => 'cred-badge--accent'],
			'blog-deleted' => ['label' => 'Artikel Blog Dihapus', 'badge' => 'cred-badge--warn'],
			'author-created' => ['label' => 'Akun Penulis Dibuat', 'badge' => 'cred-badge--active'],
			'author-updated' => ['label' => 'Akun Penulis Diubah', 'badge' => 'cred-badge--accent'],
			'author-deleted' => ['label' => 'Akun Penulis Dihapus', 'badge' => 'cred-badge--warn'],
			'divisions-updated' => ['label' => 'Divisi Diperbarui', 'badge' => 'cred-badge--accent'],
			'docs-updated' => ['label' => 'Dokumentasi Diperbarui', 'badge' => 'cred-badge--accent'],
			'registration-updated' => ['label' => 'Link Pendaftaran Diubah', 'badge' => 'cred-badge--accent'],
			'hero-cards-updated' => ['label' => 'Header Card Diubah', 'badge' => 'cred-badge--accent'],
			'agenda-updated' => ['label' => 'Agenda Diperbarui', 'badge' => 'cred-badge--accent'],
			'agenda-deleted' => ['label' => 'Agenda Dihapus', 'badge' => 'cred-badge--warn'],
			'agenda-restored' => ['label' => 'Agenda Dipulihkan', 'badge' => 'cred-badge--active'],
			'agenda-reordered' => ['label' => 'Urutan Agenda Diubah', 'badge' => 'cred-badge--accent'],
			'yel-yel-updated' => ['label' => 'Yel-yel Diperbarui', 'badge' => 'cred-badge--accent'],
		];
		if (isset($map[$event])) {
			return $map[$event];
		}
		if (strpos($event, 'mentoring-cred-updated') === 0) {
			return ['label' => 'Akun Mentoring Diubah', 'badge' => 'cred-badge--accent'];
		}
		if (strpos($event, 'mentoring-cred-deleted') === 0) {
			return ['label' => 'Akun Mentoring Dihapus', 'badge' => 'cred-badge--warn'];
		}
		return ['label' => $event !== '' ? $event : '-', 'badge' => 'cred-badge--muted'];
	}
}

if (!function_exists('ukmi_log_parse_ua')) {
	function ukmi_log_parse_ua(string $ua): array {
		$u = trim($ua);
		if ($u === '' || $u === '-') {
			return ['device' => 'Tidak diketahui', 'os' => '-', 'browser' => '-'];
		}
		$device = 'Desktop';
		if (preg_match('/bot|crawl|spider|slurp|curl|wget|python-requests/i', $u)) {
			$device = 'Bot/CLI';
		} elseif (preg_match('/mobile|android|iphone|ipad|ipod|blackberry|iemobile|opera mini/i', $u)) {
			$device = preg_match('/ipad|tablet/i', $u) ? 'Tablet' : 'Mobile';
		}

		$os = 'Lainnya';
		if (preg_match('/android/i', $u)) $os = 'Android';
		elseif (preg_match('/iphone|ipad|ipod/i', $u)) $os = 'iOS';
		elseif (preg_match('/windows nt/i', $u)) $os = 'Windows';
		elseif (preg_match('/mac os x|macintosh/i', $u)) $os = 'macOS';
		elseif (preg_match('/linux/i', $u)) $os = 'Linux';

		$browser = 'Lainnya';
		if (preg_match('/edg\//i', $u)) $browser = 'Edge';
		elseif (preg_match('/opr\/|opera/i', $u)) $browser = 'Opera';
		elseif (preg_match('/chrome|crios/i', $u)) $browser = 'Chrome';
		elseif (preg_match('/firefox|fxios/i', $u)) $browser = 'Firefox';
		elseif (preg_match('/safari/i', $u)) $browser = 'Safari';
		elseif (preg_match('/curl/i', $u)) $browser = 'cURL';

		return ['device' => $device, 'os' => $os, 'browser' => $browser];
	}
}

if (!function_exists('ukmi_log_format_time')) {
	function ukmi_log_format_time(string $raw): string {
		$raw = trim($raw);
		if ($raw === '' || $raw === '-') return '-';
		$ts = strtotime($raw);
		return $ts !== false ? date('d M Y H:i:s', $ts) : $raw;
	}
}

$recentLogs = is_array($config['logs'] ?? null) ? $config['logs'] : [];
$uniqueEvents = [];
foreach ($recentLogs as $rl) {
	$ev = (string) ($rl['event'] ?? '');
	if ($ev !== '' && !in_array($ev, $uniqueEvents, true)) {
		$uniqueEvents[] = $ev;
	}
}
sort($uniqueEvents);
?>
<div class="section" style="margin-top:10px;">
	<div class="cred-section-head">
		<h2>Log akses terbaru</h2>
		<span class="cred-badge cred-badge--accent"><?php echo count($recentLogs); ?> Aktivitas</span>
	</div>
	<?php if (empty($recentLogs)): ?>
		<p class="muted-text" style="margin:0;">Belum ada log akses.</p>
	<?php else: ?>
		<div class="cred-toolbar">
			<input type="search" id="admin_log_search" placeholder="Cari aktivitas, waktu, IP, OS, atau browser..." aria-label="Cari log akses">
			<select id="admin_log_event" aria-label="Filter jenis aktivitas">
				<option value="">Semua aktivitas</option>
				<?php foreach ($uniqueEvents as $evOpt): ?>
					<option value="<?php echo htmlspecialchars($evOpt, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($evOpt, ENT_QUOTES, 'UTF-8'); ?></option>
				<?php endforeach; ?>
			</select>
			<label class="cred-per-page" for="admin_log_per_page">
				<span>Tampilkan</span>
				<select id="admin_log_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>
		<div class="cred-table-wrap">
			<table class="cred-table" id="admin_log_table">
				<thead>
					<tr>
						<th style="width:44px;">#</th>
						<th>Aktivitas</th>
						<th>Waktu</th>
						<th>Alamat IP</th>
						<th>Perangkat &amp; Browser</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($recentLogs as $idx => $log):
						$ev = (string) ($log['event'] ?? '-');
						$meta = ukmi_log_event_meta($ev);
						$tmRaw = (string) ($log['time'] ?? '-');
						$tmFmt = ukmi_log_format_time($tmRaw);
						$ip = (string) ($log['ip'] ?? '-');
						$ua = (string) ($log['ua'] ?? '-');
						$uaInfo = ukmi_log_parse_ua($ua);
						$searchTxt = strtolower($ev . ' ' . $meta['label'] . ' ' . $tmRaw . ' ' . $tmFmt . ' ' . $ip . ' ' . $uaInfo['device'] . ' ' . $uaInfo['os'] . ' ' . $uaInfo['browser'] . ' ' . $ua);
					?>
					<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($searchTxt, ENT_QUOTES, 'UTF-8'); ?>">
						<td class="cred-row-num muted-text"><?php echo $idx + 1; ?></td>
						<td>
							<span class="cred-badge <?php echo htmlspecialchars($meta['badge'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?></span>
							<div class="muted-text" style="font-size:11px; margin-top:2px;"><code><?php echo htmlspecialchars($ev, ENT_QUOTES, 'UTF-8'); ?></code></div>
						</td>
						<td class="muted-text" style="white-space:nowrap;" title="<?php echo htmlspecialchars($tmRaw, ENT_QUOTES, 'UTF-8'); ?>"><time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($tmRaw, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($tmFmt, ENT_QUOTES, 'UTF-8'); ?></time></td>
						<td><code><?php echo htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'); ?></code></td>
						<td title="<?php echo htmlspecialchars($ua, ENT_QUOTES, 'UTF-8'); ?>">
							<div style="font-weight:600; font-size:12.5px;"><?php echo htmlspecialchars($uaInfo['os'] . ' · ' . $uaInfo['browser'], ENT_QUOTES, 'UTF-8'); ?> <span class="cred-badge cred-badge--muted" style="margin-left:4px;"><?php echo htmlspecialchars($uaInfo['device'], ENT_QUOTES, 'UTF-8'); ?></span></div>
							<div class="muted-text" style="font-size:11px; max-width:300px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($ua, ENT_QUOTES, 'UTF-8'); ?></div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="admin_log_empty" style="display:none;">
						<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada log yang cocok dengan pencarian.</td>
					</tr>
				</tbody>
			</table>
		</div>
		<div id="admin_log_pagination" class="cred-pagination">
			<span class="muted-text" id="admin_log_page_info" style="font-size:12px;"></span>
			<div id="admin_log_page_controls" class="cred-page-controls">
				<button type="button" id="admin_log_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="admin_log_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="admin_log_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
	<?php endif; ?>

	<hr style="border: 0; border-top: 1px solid rgba(148,163,184,0.25); margin: 16px 0 12px;">
	<div class="cred-section-head">
		<h3 style="margin:0; font-size:15px;">Arsip (&gt;1 hari)</h3>
	</div>
	<?php
	$archiveDates = array_keys(is_array($config['logs_archive'] ?? null) ? $config['logs_archive'] : []);
	rsort($archiveDates);
	$archiveDates = array_slice($archiveDates, 0, 12);
	?>
	<?php if (empty($archiveDates)): ?>
		<p class="muted-text" style="margin:0;">Belum ada arsip.</p>
	<?php else: ?>
		<div class="archive-grid">
			<?php foreach ($archiveDates as $aIdx => $day):
				$targetId = 'archive-' . $aIdx;
				$dayEntries = is_array($config['logs_archive'][$day] ?? null) ? $config['logs_archive'][$day] : [];
				$archTableId = 'admin_log_arch_table_' . $aIdx;
			?>
				<button type="button" class="archive-day" data-target="<?php echo htmlspecialchars($targetId, ENT_QUOTES, 'UTF-8'); ?>">
					<strong><?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?></strong><br>
					<small style="color: var(--muted);">Log: <?php echo count($dayEntries); ?></small>
				</button>
				<div class="archive-entries" id="<?php echo htmlspecialchars($targetId, ENT_QUOTES, 'UTF-8'); ?>">
					<div class="cred-toolbar" style="margin-top:8px;">
						<input type="search" id="<?php echo $archTableId; ?>_search" placeholder="Cari arsip <?php echo htmlspecialchars($day, ENT_QUOTES, 'UTF-8'); ?>..." aria-label="Cari arsip log">
						<label class="cred-per-page" for="<?php echo $archTableId; ?>_per_page">
							<span>Tampilkan</span>
							<select id="<?php echo $archTableId; ?>_per_page">
								<option value="5">5</option>
								<option value="10" selected>10</option>
								<option value="25">25</option>
								<option value="50">50</option>
							</select>
							<span>baris</span>
						</label>
					</div>
					<div class="cred-table-wrap">
						<table class="cred-table" id="<?php echo $archTableId; ?>">
							<thead>
								<tr>
									<th style="width:44px;">#</th>
									<th>Aktivitas</th>
									<th>Waktu</th>
									<th>Alamat IP</th>
									<th>Perangkat &amp; Browser</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ($dayEntries as $eIdx => $log):
									$ev = (string) ($log['event'] ?? '-');
									$meta = ukmi_log_event_meta($ev);
									$tmRaw = (string) ($log['time'] ?? '-');
									$tmFmt = ukmi_log_format_time($tmRaw);
									$ip = (string) ($log['ip'] ?? '-');
									$ua = (string) ($log['ua'] ?? '-');
									$uaInfo = ukmi_log_parse_ua($ua);
									$searchTxt = strtolower($ev . ' ' . $meta['label'] . ' ' . $tmRaw . ' ' . $tmFmt . ' ' . $ip . ' ' . $uaInfo['device'] . ' ' . $uaInfo['os'] . ' ' . $uaInfo['browser'] . ' ' . $ua);
								?>
								<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($searchTxt, ENT_QUOTES, 'UTF-8'); ?>">
									<td class="cred-row-num muted-text"><?php echo $eIdx + 1; ?></td>
									<td>
										<span class="cred-badge <?php echo htmlspecialchars($meta['badge'], ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?></span>
										<div class="muted-text" style="font-size:11px; margin-top:2px;"><code><?php echo htmlspecialchars($ev, ENT_QUOTES, 'UTF-8'); ?></code></div>
									</td>
									<td class="muted-text" style="white-space:nowrap;" title="<?php echo htmlspecialchars($tmRaw, ENT_QUOTES, 'UTF-8'); ?>"><time class="ukmi-local-time" datetime="<?php echo htmlspecialchars($tmRaw, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($tmFmt, ENT_QUOTES, 'UTF-8'); ?></time></td>
									<td><code><?php echo htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'); ?></code></td>
									<td title="<?php echo htmlspecialchars($ua, ENT_QUOTES, 'UTF-8'); ?>">
										<div style="font-weight:600; font-size:12.5px;"><?php echo htmlspecialchars($uaInfo['os'] . ' · ' . $uaInfo['browser'], ENT_QUOTES, 'UTF-8'); ?> <span class="cred-badge cred-badge--muted" style="margin-left:4px;"><?php echo htmlspecialchars($uaInfo['device'], ENT_QUOTES, 'UTF-8'); ?></span></div>
										<div class="muted-text" style="font-size:11px; max-width:300px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;"><?php echo htmlspecialchars($ua, ENT_QUOTES, 'UTF-8'); ?></div>
									</td>
								</tr>
								<?php endforeach; ?>
								<tr id="<?php echo $archTableId; ?>_empty" style="display:none;">
									<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada log arsip yang cocok.</td>
								</tr>
							</tbody>
						</table>
					</div>
					<div id="<?php echo $archTableId; ?>_pagination" class="cred-pagination">
						<span class="muted-text" id="<?php echo $archTableId; ?>_page_info" style="font-size:12px;"></span>
						<div id="<?php echo $archTableId; ?>_page_controls" class="cred-page-controls">
							<button type="button" id="<?php echo $archTableId; ?>_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
							<span id="<?php echo $archTableId; ?>_page_numbers" class="cred-page-controls"></span>
							<button type="button" id="<?php echo $archTableId; ?>_next" class="btn-secondary cred-page-btn">Berikutnya</button>
						</div>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
	document.querySelectorAll('.archive-day').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var target = document.getElementById(btn.getAttribute('data-target'));
			if (target) target.classList.toggle('open');
		});
	});

	var eventSelect = document.getElementById('admin_log_event');
	var searchInput = document.getElementById('admin_log_search');
	if (eventSelect && searchInput) {
		eventSelect.addEventListener('change', function () {
			searchInput.value = eventSelect.value;
			searchInput.dispatchEvent(new Event('input', { bubbles: true }));
		});
	}

	if (window.ukmiInitAdminTable) {
		if (document.getElementById('admin_log_table')) {
			window.ukmiInitAdminTable({
				tableId: 'admin_log_table',
				searchId: 'admin_log_search',
				perPageId: 'admin_log_per_page',
				emptyRowId: 'admin_log_empty',
				paginationId: 'admin_log_pagination',
				pageInfoId: 'admin_log_page_info',
				pageControlsId: 'admin_log_page_controls',
				pageNumbersId: 'admin_log_page_numbers',
				prevId: 'admin_log_prev',
				nextId: 'admin_log_next',
				itemLabel: 'log'
			});
		}
		document.querySelectorAll('[id^="admin_log_arch_table_"]').forEach(function (tbl) {
			if (tbl.tagName !== 'TABLE') return;
			var id = tbl.id;
			window.ukmiInitAdminTable({
				tableId: id,
				searchId: id + '_search',
				perPageId: id + '_per_page',
				emptyRowId: id + '_empty',
				paginationId: id + '_pagination',
				pageInfoId: id + '_page_info',
				pageControlsId: id + '_page_controls',
				pageNumbersId: id + '_page_numbers',
				prevId: id + '_prev',
				nextId: id + '_next',
				itemLabel: 'log'
			});
		});
	}
});
</script>