<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['unlock_credential_code'])) {
		$code = trim((string) $_POST['unlock_credential_code']);
		if (ukmi_verify_admin_key((string) ($config['key'] ?? ''), $code)) {
			session_regenerate_id(true);
			$credentialUnlocked = true;
			$_SESSION['credential_unlocked'] = true;
			ukmi_audit_notify('high-access-unlocked', ['scope' => 'credential']);
			$message = 'Mode akses tinggi aktif untuk kredensial admin.';
		} else {
			ukmi_audit_notify('high-access-failed', ['scope' => 'credential'], 300);
			$error = 'Key admin saat ini salah.';
		}
	}

	if ($loggedIn && isset($_POST['update_credentials'])) {
		$newUser = trim((string) ($_POST['new_user'] ?? ''));
		$newKey = (string) ($_POST['new_key'] ?? '');
		$confirm = (string) ($_POST['new_key_confirm'] ?? '');

		if (!$credentialUnlocked) {
			$error = 'Masukkan sandi mode akses tinggi sebelum mengubah user/key.';
		} elseif ($newUser === '' || $newKey === '' || $confirm === '') {
			$error = 'User, key, dan konfirmasi wajib diisi.';
		} elseif ($newKey !== $confirm) {
			$error = 'Konfirmasi key tidak sama.';
		} else {
			$config['user'] = $newUser;
			$config['key'] = password_hash($newKey, PASSWORD_DEFAULT);
			$sessionVersion++;
			$config['session_version'] = $sessionVersion;
			$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
			if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
				$error = 'Gagal menyimpan user dan key baru.';
			} else {
				appendLog($config, $configPath, 'auth-updated', $maxLogs, $archiveLimitDays);
				ukmi_audit_notify('admin-credentials-updated', ['user' => $newUser]);
				session_destroy();
				$_SESSION = [];
				header('Location: /admin?msg=cred-updated');
				exit;
			}
		}
	}

	if ($loggedIn && isset($_POST['create_author'])) {
		require_once __DIR__ . '/../lpj_accounts_helper.php';
		$uname = trim((string) ($_POST['author_username'] ?? ''));
		$pass = (string) ($_POST['author_password'] ?? '');
		if ($uname === '' || $pass === '') {
			$error = 'Username & password penulis wajib diisi.';
		} elseif (authors_find_by_username($uname)) {
			$error = 'Username sudah dipakai.';
		} else {
			$d = authors_load();
			$d['authors'][] = [
				'id' => bin2hex(random_bytes(6)),
				'username' => $uname,
				'password_hash' => password_hash($pass, PASSWORD_DEFAULT),
				'pen_name' => trim((string) ($_POST['author_pen_name'] ?? '')) ?: $uname,
				'bio' => '',
				'avatar' => '',
				'social' => '',
				'features' => array_values(array_merge(
					isset($_POST['feat_assessment']) ? ['assessment'] : [],
					isset($_POST['feat_embed']) ? ['embed'] : []
				)),
				'allow_write' => isset($_POST['allow_write']),
				'allow_appstore' => isset($_POST['allow_appstore']),
				'allow_lpj' => isset($_POST['allow_lpj']),
				'lpj_scope' => lpj_normalize_scope([
					'jenis' => (string) ($_POST['lpj_scope_jenis'] ?? 'mubes'),
					'divisi' => (string) ($_POST['lpj_scope_divisi'] ?? 'MAI'),
					'gender' => (string) ($_POST['lpj_scope_gender'] ?? 'ikhwan'),
					'periode' => (string) ($_POST['lpj_scope_periode'] ?? '2025-2026'),
				]),
				'status' => 'active',
				'created_at' => date('c'),
				'updated_at' => date('c'),
			];
			if (authors_save($d)) {
				authors_sync_appstore_accounts($d);
				appendLog($config, $configPath, 'author-created', $maxLogs, $archiveLimitDays);
				$message = 'Akun dibuat.';
			} else {
				$error = 'Gagal menyimpan akun penulis.';
			}
		}
	}

	if ($loggedIn && isset($_POST['delete_author'])) {
		$did = trim((string) $_POST['delete_author']);
		$d = authors_load();
		$found = false;
		$d['authors'] = array_values(array_filter($d['authors'], function ($a) use ($did, &$found) {
			if ((string) ($a['id'] ?? '') === $did) {
				$found = true;
				return false;
			}
			return true;
		}));
		if ($found && authors_save($d)) {
			authors_sync_appstore_accounts($d);
			appendLog($config, $configPath, 'author-deleted', $maxLogs, $archiveLimitDays);
			$message = 'Akun dihapus.';
		} else {
			$error = 'Gagal menghapus / akun tidak ditemukan.';
		}
	}

	if ($loggedIn && isset($_POST['edit_author'])) {
		require_once __DIR__ . '/../lpj_accounts_helper.php';
		$eid = trim((string) $_POST['edit_author']);
		$nu = trim((string) ($_POST['edit_username'] ?? ''));
		$d = authors_load();
		$idx = -1;
		foreach ($d['authors'] as $i => $a) {
			if ((string) ($a['id'] ?? '') === $eid) { $idx = $i; break; }
		}
		if ($nu === '') {
			$error = 'Username wajib diisi.';
		} elseif ($idx < 0) {
			$error = 'Akun tidak ditemukan.';
		} else {
			$dup = false;
			foreach ($d['authors'] as $j => $b) {
				if ($j !== $idx && strcasecmp((string) ($b['username'] ?? ''), $nu) === 0) { $dup = true; break; }
			}
			if ($dup) {
				$error = 'Username sudah dipakai.';
			} else {
				$d['authors'][$idx]['username'] = $nu;
				$d['authors'][$idx]['pen_name'] = trim((string) ($_POST['edit_pen_name'] ?? '')) ?: $nu;
				$np = (string) ($_POST['edit_password'] ?? '');
				if ($np !== '') { $d['authors'][$idx]['password_hash'] = password_hash($np, PASSWORD_DEFAULT); }
				$d['authors'][$idx]['features'] = array_values(array_merge(
					isset($_POST['edit_feat_assessment']) ? ['assessment'] : [],
					isset($_POST['edit_feat_embed']) ? ['embed'] : []
				));
				$d['authors'][$idx]['allow_write'] = isset($_POST['edit_allow_write']);
				$d['authors'][$idx]['allow_appstore'] = isset($_POST['edit_allow_appstore']);
				$d['authors'][$idx]['allow_lpj'] = isset($_POST['edit_allow_lpj']);
				$d['authors'][$idx]['lpj_scope'] = lpj_normalize_scope([
					'jenis' => (string) ($_POST['edit_lpj_scope_jenis'] ?? 'mubes'),
					'divisi' => (string) ($_POST['edit_lpj_scope_divisi'] ?? 'MAI'),
					'gender' => (string) ($_POST['edit_lpj_scope_gender'] ?? 'ikhwan'),
					'periode' => (string) ($_POST['edit_lpj_scope_periode'] ?? '2025-2026'),
				]);
				$d['authors'][$idx]['updated_at'] = date('c');
				if (authors_save($d)) {
					authors_sync_appstore_accounts($d);
					appendLog($config, $configPath, 'author-updated', $maxLogs, $archiveLimitDays);
					$message = 'Akun diperbarui.';
				} else {
					$error = 'Gagal menyimpan perubahan akun.';
				}
			}
		}
	}

	if ($loggedIn && isset($_POST['save_mentoring_account'])) {
		$scope = strtolower(trim((string) ($_POST['mentoring_scope'] ?? '')));
		$uname = trim((string) ($_POST['mentoring_username'] ?? ''));
		$pass = (string) ($_POST['mentoring_password'] ?? '');
		$accounts = is_array($config['mentoring_accounts'] ?? null) ? $config['mentoring_accounts'] : [];
		$otherScope = $scope === 'ikhwan' ? 'akhwat' : 'ikhwan';
		$existing = is_array($accounts[$scope] ?? null) ? $accounts[$scope] : [];

		if (!in_array($scope, ['ikhwan', 'akhwat'], true)) {
			$error = 'Scope akun mentoring tidak valid.';
		} elseif ($uname === '') {
			$error = 'Username akun mentoring wajib diisi.';
		} elseif (strcasecmp($uname, (string) ($config['user'] ?? '')) === 0) {
			$error = 'Username tidak boleh sama dengan username admin.';
		} elseif (!empty($accounts[$otherScope]['username']) && strcasecmp($uname, (string) $accounts[$otherScope]['username']) === 0) {
			$error = 'Username sudah dipakai oleh akun mentoring ' . $otherScope . '.';
		} elseif (authors_find_by_username($uname)) {
			$error = 'Username sudah dipakai oleh akun penulis.';
		} elseif ($pass === '' && empty($existing['password_hash'])) {
			$error = 'Password wajib diisi saat membuat akun mentoring baru.';
		} else {
			$hash = $pass !== '' ? password_hash($pass, PASSWORD_DEFAULT) : (string) $existing['password_hash'];
			$accounts[$scope] = [
				'username' => $uname,
				'password_hash' => $hash,
				'updated_at' => date('c'),
			];
			$config['mentoring_accounts'] = $accounts;
			if (!store_save_json($configPath, $config)) {
				error_log('[kredensial-admin] Gagal menyimpan kredensial mentoring scope=' . $scope);
				$diagParts = [
					'driver=' . (function_exists('storage_driver_mode') ? storage_driver_mode() : 'unknown'),
					'read_complete=' . (function_exists('store_read_status_complete') ? (store_read_status_complete($configPath) ? '1' : '0') : '?'),
					'index_count=' . (function_exists('storage_index_load') ? count(storage_index_load()['objects'] ?? []) : '?'),
				];
				if (!empty($GLOBALS['UKMI_LAST_STORAGE_ERROR'])) {
					$diagParts[] = 'last_err=' . json_encode($GLOBALS['UKMI_LAST_STORAGE_ERROR'], JSON_UNESCAPED_SLASHES);
				}
				$error = 'Gagal menyimpan kredensial mentoring ' . $scope . '. [diag: ' . implode('; ', $diagParts) . ']';
			} else {
				appendLog($config, $configPath, 'mentoring-cred-updated-' . $scope, $maxLogs, $archiveLimitDays);
				ukmi_audit_notify('mentoring-credentials-updated', ['scope' => $scope]);
				$message = 'Kredensial akses mentoring ' . ucfirst($scope) . ' disimpan.';
			}
		}
	}

	if ($loggedIn && isset($_POST['delete_mentoring_account'])) {
		$scope = strtolower(trim((string) ($_POST['mentoring_scope'] ?? '')));
		$accounts = is_array($config['mentoring_accounts'] ?? null) ? $config['mentoring_accounts'] : [];
		if (in_array($scope, ['ikhwan', 'akhwat'], true) && isset($accounts[$scope])) {
			unset($accounts[$scope]);
			$config['mentoring_accounts'] = $accounts;
			if (!store_save_json($configPath, $config)) {
				error_log('[kredensial-admin] Gagal menghapus kredensial mentoring scope=' . $scope);
				$error = 'Gagal menghapus kredensial mentoring ' . $scope . '.';
			} else {
				appendLog($config, $configPath, 'mentoring-cred-deleted-' . $scope, $maxLogs, $archiveLimitDays);
				$message = 'Kredensial akses mentoring ' . ucfirst($scope) . ' dihapus.';
			}
		} else {
			$error = 'Akun mentoring tidak ditemukan.';
		}
	}

	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Kredensial admin</h2>
		<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
			<span class="cred-badge <?php echo $credentialUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
				<?php echo $credentialUnlocked ? 'Mode Akses Tinggi Aktif' : 'Terkunci'; ?>
			</span>
			<?php if ($credentialUnlocked): ?>
				<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
					<input type="hidden" name="lock_high_access" value="credential_unlocked">
					<button type="submit" class="btn-secondary" style="width:auto; padding:4px 9px; font-size:11px;">Kunci</button>
				</form>
			<?php endif; ?>
		</div>
	</div>
	<?php $hasRecoveryKey = function_exists('admin_recovery_key') && admin_recovery_key($defaultData ?? []) !== ''; ?>
	<div class="cred-toolbar">
		<input type="search" id="cred_main_search" placeholder="Cari pengaturan kredensial..." aria-label="Cari pengaturan kredensial">
		<label class="cred-per-page" for="cred_main_per_page">
			<span>Tampilkan</span>
			<select id="cred_main_per_page">
				<option value="5">5</option>
				<option value="10" selected>10</option>
				<option value="25">25</option>
				<option value="50">50</option>
			</select>
			<span>baris</span>
		</label>
	</div>
	<div class="cred-table-wrap">
		<table class="cred-table" id="cred_main_table">
			<thead>
				<tr>
					<th style="width:44px;">#</th>
					<th>Item</th>
					<th>Detail</th>
					<th>Status</th>
					<th style="width:160px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<tr class="cred-data-row" data-search="akun admin utama user key password <?php echo htmlspecialchars(strtolower((string) ($config['user'] ?? 'admin')), ENT_QUOTES, 'UTF-8'); ?>">
					<td class="cred-row-num muted-text">1</td>
					<td>
						<div style="font-weight:600;">Akun Admin Utama</div>
						<div class="muted-text" style="font-size:12px;">User aktif: <code>@<?php echo htmlspecialchars((string) ($config['user'] ?? 'admin'), ENT_QUOTES, 'UTF-8'); ?></code></div>
					</td>
					<td class="muted-text" style="font-size:12px;">Menyimpan user/key baru akan memaksa logout semua sesi dan tercatat di log.</td>
					<td>
						<span class="cred-badge <?php echo $credentialUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
							<?php echo $credentialUnlocked ? 'Terbuka' : 'Terkunci'; ?>
						</span>
					</td>
					<td>
						<div class="cred-actions">
							<?php if ($credentialUnlocked): ?>
								<button type="button" class="btn-secondary" onclick="window.ukmiOpenCredModal && window.ukmiOpenCredModal('cred_admin_edit_modal')">Ubah User &amp; Key</button>
							<?php else: ?>
								<button type="button" class="btn-secondary" onclick="window.ukmiRequestHighAccess && window.ukmiRequestHighAccess('unlock_credential_code', 'Mode Akses Tinggi — Kredensial Admin', 'Masukkan key admin saat ini untuk mengubah user &amp; key admin.')">Ubah User &amp; Key</button>
							<?php endif; ?>
						</div>
					</td>
				</tr>
				<tr class="cred-data-row" data-search="pemulihan darurat master key default.json recovery">
					<td class="cred-row-num muted-text">2</td>
					<td>
						<div style="font-weight:600;">Pemulihan Darurat (Master Key)</div>
						<div class="muted-text" style="font-size:12px;">Telah digunakan <strong><?php echo (int) ($recoveryCount ?? 0); ?> kali</strong></div>
					</td>
					<td class="muted-text" style="font-size:12px;">
						<?php echo $hasRecoveryKey ? 'Master Key aktif di <code>default.json</code>; dapat dipakai di halaman login &rarr; ikon kunci (<em>Pemulihan darurat</em>) di topbar kanan.' : 'Tambahkan <code>recovery_key</code> di <code>default.json</code> untuk mengaktifkan.'; ?>
					</td>
					<td>
						<span class="cred-badge <?php echo $hasRecoveryKey ? 'cred-badge--active' : 'cred-badge--muted'; ?>">
							<?php echo $hasRecoveryKey ? 'Aktif' : 'Belum diatur'; ?>
						</span>
					</td>
					<td>
						<span class="muted-text" style="font-size:12px;">Via /login</span>
					</td>
				</tr>
				<tr id="cred_main_empty" style="display:none;">
					<td colspan="5" class="muted-text" style="text-align:center; padding:16px;">Tidak ada item yang cocok dengan pencarian.</td>
				</tr>
			</tbody>
		</table>
	</div>
	<div id="cred_main_pagination" class="cred-pagination">
		<span class="muted-text" id="cred_main_page_info" style="font-size:12px;"></span>
		<div id="cred_main_page_controls" class="cred-page-controls">
			<button type="button" id="cred_main_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
			<span id="cred_main_page_numbers" class="cred-page-controls"></span>
			<button type="button" id="cred_main_next" class="btn-secondary cred-page-btn">Berikutnya</button>
		</div>
	</div>
</div>

<div class="section" style="margin-top: 10px;">
	<?php $authList = authors_load()['authors'] ?? []; ?>
	<div class="cred-section-head">
		<h2>Akun Penulis, AppStore &amp; LPJ</h2>
		<span class="cred-badge cred-badge--accent"><?php echo count($authList); ?> Akun</span>
	</div>

	<details class="cred-create-box">
		<summary>+ Tambah Akun Baru</summary>
		<form method="post" class="field-grid" style="grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); align-items:end; margin-top:10px;"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="create_author" value="1">
			<div><label for="author_username">Username</label><input type="text" id="author_username" name="author_username" required placeholder="penulis1" autocomplete="off"></div>
			<div><label for="author_password">Password</label><input type="password" id="author_password" name="author_password" required placeholder="kata sandi" autocomplete="new-password"></div>
			<div><label for="author_pen_name">Nama pena / Toko</label><input type="text" id="author_pen_name" name="author_pen_name" placeholder="Nama Pena / Toko"></div>
			<div style="grid-column:1/-1; display:flex; gap:16px; flex-wrap:wrap;">
				<label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="allow_write" value="1" checked> Izinkan Menulis (Panel Penulis)</label>
				<label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="allow_appstore" value="1"> Izinkan AppStore (/upload-aplikasi)</label>
				<span style="display:inline-flex; align-items:center; gap:6px;">
					<label style="display:flex; align-items:center; gap:8px; margin:0;"><input type="checkbox" id="create_allow_lpj" name="allow_lpj" value="1"> Izinkan LPJ</label>
					<button type="button" id="create_lpj_scope_btn" class="btn-secondary" title="Atur lingkup LPJ" aria-label="Atur lingkup LPJ" style="width:auto; padding:3px 7px; line-height:1;">&#9881;</button>
				</span>
				<input type="hidden" id="create_lpj_scope_jenis" name="lpj_scope_jenis" value="mubes">
				<input type="hidden" id="create_lpj_scope_divisi" name="lpj_scope_divisi" value="MAI">
				<input type="hidden" id="create_lpj_scope_gender" name="lpj_scope_gender" value="ikhwan">
				<input type="hidden" id="create_lpj_scope_periode" name="lpj_scope_periode" value="2025-2026">
				<label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="feat_assessment" value="1"> Asesmen Excel</label>
				<label style="display:flex; align-items:center; gap:8px;"><input type="checkbox" name="feat_embed" value="1"> Embed Master (GDrive folder + perbaikan IG)</label>
			</div>
			<div><button type="submit">Buat akun</button></div>
		</form>
	</details>

	<?php if (empty($authList)): ?>
		<p class="muted-text" style="margin:10px 0 0;">Belum ada akun penulis/AppStore.</p>
	<?php else: ?>
		<div class="cred-toolbar">
			<input type="search" id="cred_author_search" placeholder="Cari nama pena, username, atau akses..." aria-label="Cari akun penulis atau AppStore">
			<label class="cred-per-page" for="cred_author_per_page">
				<span>Tampilkan</span>
				<select id="cred_author_per_page">
					<option value="5">5</option>
					<option value="10" selected>10</option>
					<option value="25">25</option>
					<option value="50">50</option>
				</select>
				<span>baris</span>
			</label>
		</div>

		<div class="cred-table-wrap">
			<table class="cred-table" id="cred_author_table">
				<thead>
					<tr>
						<th style="width:44px;">#</th>
						<th>Akun</th>
						<th>Hak Akses</th>
						<th>Fitur</th>
						<th>Diperbarui</th>
						<th style="width:130px;">Aksi</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($authList as $idx => $au):
						$auId = (string) ($au['id'] ?? '');
						$auUsername = (string) ($au['username'] ?? '');
						$auPenName = (string) (($au['pen_name'] ?? '') !== '' ? $au['pen_name'] : $auUsername);
						$canWrite = author_can_write($au);
						$canAppstore = author_can_appstore($au);
						$canLpj = author_can_lpj($au);
						$lpjScope = author_lpj_scope($au);
						$lpjLabel = lpj_scope_label($lpjScope);
						$f = is_array($au['features'] ?? null) ? $au['features'] : null;
						$hasAssessment = ($f === null || in_array('assessment', $f, true));
						$hasEmbed = ($f === null || in_array('embed', $f, true));
						$updatedRaw = (string) ($au['updated_at'] ?? $au['created_at'] ?? '');
						$updatedTs = $updatedRaw !== '' ? strtotime($updatedRaw) : false;
						$updatedLabel = $updatedTs !== false ? date('d M Y H:i', $updatedTs) : '-';
						$searchTokens = strtolower(trim($auPenName . ' ' . $auUsername . ' ' . ($canWrite ? 'menulis' : '') . ' ' . ($canAppstore ? 'appstore' : '') . ' ' . ($canLpj ? 'lpj ' . $lpjLabel : '') . ' ' . ($hasAssessment ? 'asesmen' : '') . ' ' . ($hasEmbed ? 'embed' : '')));
					?>
					<tr class="cred-author-row" data-search="<?php echo htmlspecialchars($searchTokens, ENT_QUOTES, 'UTF-8'); ?>">
						<td class="cred-row-num muted-text"><?php echo $idx + 1; ?></td>
						<td>
							<div style="font-weight:600;"><?php echo htmlspecialchars($auPenName, ENT_QUOTES, 'UTF-8'); ?></div>
							<div class="muted-text" style="font-size:12px;">@<?php echo htmlspecialchars($auUsername, ENT_QUOTES, 'UTF-8'); ?></div>
						</td>
						<td>
							<div style="display:flex; gap:4px; flex-wrap:wrap;">
								<?php if ($canWrite): ?><span class="cred-badge cred-badge--accent">Menulis</span><?php endif; ?>
								<?php if ($canAppstore): ?><span class="cred-badge cred-badge--active">AppStore</span><?php endif; ?>
								<?php if ($canLpj): ?><span class="cred-badge cred-badge--muted" title="<?php echo htmlspecialchars($lpjLabel, ENT_QUOTES, 'UTF-8'); ?>">LPJ (<?php echo htmlspecialchars(strtoupper($lpjScope['jenis']) . ' ' . $lpjScope['divisi'] . ' ' . ucfirst($lpjScope['gender']), ENT_QUOTES, 'UTF-8'); ?>)</span><?php endif; ?>
								<?php if (!$canWrite && !$canAppstore && !$canLpj): ?><span class="muted-text">-</span><?php endif; ?>
							</div>
						</td>
						<td>
							<div style="display:flex; gap:4px; flex-wrap:wrap;">
								<?php if ($hasAssessment): ?><span class="cred-badge cred-badge--muted">Asesmen Excel</span><?php endif; ?>
								<?php if ($hasEmbed): ?><span class="cred-badge cred-badge--muted">Embed Master</span><?php endif; ?>
								<?php if (!$hasAssessment && !$hasEmbed): ?><span class="muted-text">-</span><?php endif; ?>
							</div>
						</td>
						<td class="muted-text" style="white-space:nowrap;"><?php echo htmlspecialchars($updatedLabel, ENT_QUOTES, 'UTF-8'); ?></td>
						<td>
							<div class="cred-actions">
								<button
									type="button"
									class="btn-secondary cred-edit-author-btn"
									data-id="<?php echo htmlspecialchars($auId, ENT_QUOTES, 'UTF-8'); ?>"
									data-username="<?php echo htmlspecialchars($auUsername, ENT_QUOTES, 'UTF-8'); ?>"
									data-pen-name="<?php echo htmlspecialchars((string) ($au['pen_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
									data-write="<?php echo $canWrite ? '1' : '0'; ?>"
									data-appstore="<?php echo $canAppstore ? '1' : '0'; ?>"
									data-lpj="<?php echo $canLpj ? '1' : '0'; ?>"
									data-lpj-jenis="<?php echo htmlspecialchars((string) ($lpjScope['jenis'] ?? 'mubes'), ENT_QUOTES, 'UTF-8'); ?>"
									data-lpj-divisi="<?php echo htmlspecialchars((string) ($lpjScope['divisi'] ?? 'MAI'), ENT_QUOTES, 'UTF-8'); ?>"
									data-lpj-gender="<?php echo htmlspecialchars((string) ($lpjScope['gender'] ?? 'ikhwan'), ENT_QUOTES, 'UTF-8'); ?>"
									data-lpj-periode="<?php echo htmlspecialchars((string) ($lpjScope['periode'] ?? '2025-2026'), ENT_QUOTES, 'UTF-8'); ?>"
									data-assessment="<?php echo $hasAssessment ? '1' : '0'; ?>"
									data-embed="<?php echo $hasEmbed ? '1' : '0'; ?>"
								>Edit</button>
								<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Hapus akun ini?');"><?php echo ukmi_csrf_field(); ?>
									<input type="hidden" name="delete_author" value="<?php echo htmlspecialchars($auId, ENT_QUOTES, 'UTF-8'); ?>">
									<button type="submit" class="btn-danger-outline">Hapus</button>
								</form>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
					<tr id="cred_author_empty" style="display:none;">
						<td colspan="6" class="muted-text" style="text-align:center; padding:16px;">Tidak ada akun yang cocok dengan pencarian.</td>
					</tr>
				</tbody>
			</table>
		</div>

		<div id="cred_author_pagination" class="cred-pagination">
			<span class="muted-text" id="cred_author_page_info" style="font-size:12px;"></span>
			<div id="cred_author_page_controls" class="cred-page-controls">
				<button type="button" id="cred_author_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
				<span id="cred_author_page_numbers" class="cred-page-controls"></span>
				<button type="button" id="cred_author_next" class="btn-secondary cred-page-btn">Berikutnya</button>
			</div>
		</div>
	<?php endif; ?>
</div>

<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Akses Pengelola Mentoring (Ikhwan &amp; Akhwat)</h2>
	</div>
	<p class="muted-text" style="margin:0 0 12px; font-size:12px;">
		Akun ini login melalui halaman <code>/login</code> yang sama, tetapi hanya dapat mengakses data master mentoring sesuai gendernya dan tidak dapat mengakses panel admin utama, backup, maupun rollback.
	</p>
	<?php
	$mentoringAccounts = is_array($config['mentoring_accounts'] ?? null) ? $config['mentoring_accounts'] : [];
	$mentoringScopes = [
		'ikhwan' => ['label' => 'Akses Mentoring Ikhwan', 'hint' => 'Hanya mengelola mentor, tim, mentee, laporan, dan pendaftar Ikhwan (Laki-laki).'],
		'akhwat' => ['label' => 'Akses Mentoring Akhwat', 'hint' => 'Hanya mengelola mentor, tim, mentee, laporan, dan pendaftar Akhwat (Perempuan).'],
	];
	?>
	<div class="cred-table-wrap">
		<table class="cred-table">
			<thead>
				<tr>
					<th>Scope</th>
					<th>Status</th>
					<th>Username</th>
					<th>Diperbarui</th>
					<th style="width:150px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($mentoringScopes as $mScope => $mMeta):
					$mAcc = is_array($mentoringAccounts[$mScope] ?? null) ? $mentoringAccounts[$mScope] : null;
					$mHasAcc = $mAcc !== null && !empty($mAcc['username']) && !empty($mAcc['password_hash']);
					$mUpdatedRaw = (string) ($mAcc['updated_at'] ?? '');
					$mUpdatedTs = $mUpdatedRaw !== '' ? strtotime($mUpdatedRaw) : false;
					$mUpdatedLabel = $mUpdatedTs !== false ? date('d M Y H:i', $mUpdatedTs) : '-';
				?>
				<tr>
					<td>
						<div style="font-weight:600;"><?php echo htmlspecialchars($mMeta['label'], ENT_QUOTES, 'UTF-8'); ?></div>
						<div class="muted-text" style="font-size:12px;"><?php echo htmlspecialchars($mMeta['hint'], ENT_QUOTES, 'UTF-8'); ?></div>
					</td>
					<td>
						<span class="cred-badge <?php echo $mHasAcc ? 'cred-badge--active' : 'cred-badge--muted'; ?>">
							<?php echo $mHasAcc ? 'Aktif' : 'Belum diatur'; ?>
						</span>
					</td>
					<td>
						<?php if ($mHasAcc): ?>
							<code>@<?php echo htmlspecialchars((string) $mAcc['username'], ENT_QUOTES, 'UTF-8'); ?></code>
						<?php else: ?>
							<span class="muted-text">-</span>
						<?php endif; ?>
					</td>
					<td class="muted-text" style="white-space:nowrap;"><?php echo htmlspecialchars($mUpdatedLabel, ENT_QUOTES, 'UTF-8'); ?></td>
					<td>
						<div class="cred-actions">
							<button
								type="button"
								class="btn-secondary cred-edit-mentoring-btn"
								data-scope="<?php echo htmlspecialchars($mScope, ENT_QUOTES, 'UTF-8'); ?>"
								data-label="<?php echo htmlspecialchars($mMeta['label'], ENT_QUOTES, 'UTF-8'); ?>"
								data-username="<?php echo htmlspecialchars((string) ($mAcc['username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
								data-active="<?php echo $mHasAcc ? '1' : '0'; ?>"
							><?php echo $mHasAcc ? 'Edit' : 'Atur'; ?></button>
							<?php if ($mHasAcc): ?>
							<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Nonaktifkan dan hapus akun <?php echo htmlspecialchars($mMeta['label'], ENT_QUOTES, 'UTF-8'); ?>?');"><?php echo ukmi_csrf_field(); ?>
								<input type="hidden" name="delete_mentoring_account" value="1">
								<input type="hidden" name="mentoring_scope" value="<?php echo htmlspecialchars($mScope, ENT_QUOTES, 'UTF-8'); ?>">
								<button type="submit" class="btn-danger-outline">Hapus</button>
							</form>
							<?php endif; ?>
						</div>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<!-- Modal Edit Akun Penulis & AppStore -->
<div id="cred_author_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="cred_author_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="cred_author_modal_title">Edit Akun Penulis &amp; AppStore</h3>
		</div>
		<form method="post" class="stack-sm"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="edit_author" id="modal_edit_author_id" value="">
			<div>
				<label for="modal_edit_username">Username</label>
				<input type="text" id="modal_edit_username" name="edit_username" required>
			</div>
			<div>
				<label for="modal_edit_pen_name">Nama pena / Toko</label>
				<input type="text" id="modal_edit_pen_name" name="edit_pen_name">
			</div>
			<div>
				<label for="modal_edit_password">Password baru (kosongkan = tetap)</label>
				<input type="password" id="modal_edit_password" name="edit_password" placeholder="opsional" autocomplete="new-password">
			</div>
			<div style="display:flex; gap:14px; flex-wrap:wrap; margin-top:6px;">
				<label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="modal_edit_allow_write" name="edit_allow_write" value="1"> Izinkan Menulis</label>
				<label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="modal_edit_allow_appstore" name="edit_allow_appstore" value="1"> Izinkan AppStore</label>
				<span style="display:inline-flex; align-items:center; gap:6px;">
					<label style="display:flex;align-items:center;gap:8px;margin:0;"><input type="checkbox" id="modal_edit_allow_lpj" name="edit_allow_lpj" value="1"> Izinkan LPJ</label>
					<button type="button" id="edit_lpj_scope_btn" class="btn-secondary" title="Atur lingkup LPJ" aria-label="Atur lingkup LPJ" style="width:auto; padding:3px 7px; line-height:1;">&#9881;</button>
				</span>
				<input type="hidden" id="edit_lpj_scope_jenis" name="edit_lpj_scope_jenis" value="mubes">
				<input type="hidden" id="edit_lpj_scope_divisi" name="edit_lpj_scope_divisi" value="MAI">
				<input type="hidden" id="edit_lpj_scope_gender" name="edit_lpj_scope_gender" value="ikhwan">
				<input type="hidden" id="edit_lpj_scope_periode" name="edit_lpj_scope_periode" value="2025-2026">
				<label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="modal_edit_feat_assessment" name="edit_feat_assessment" value="1"> Asesmen Excel</label>
				<label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="modal_edit_feat_embed" name="edit_feat_embed" value="1"> Embed Master</label>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" data-close-modal="cred_author_edit_modal" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>

<!-- Modal Edit Akun Mentoring -->
<div id="cred_mentoring_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="cred_mentoring_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="cred_mentoring_modal_title">Atur Akses Mentoring</h3>
		</div>
		<form method="post" class="stack-sm"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="save_mentoring_account" value="1">
			<input type="hidden" name="mentoring_scope" id="modal_mentoring_scope" value="">
			<div>
				<label for="modal_mentoring_username">Username</label>
				<input type="text" id="modal_mentoring_username" name="mentoring_username" required autocomplete="off">
			</div>
			<div>
				<label for="modal_mentoring_password" id="modal_mentoring_password_label">Password</label>
				<input type="password" id="modal_mentoring_password" name="mentoring_password" autocomplete="new-password" placeholder="kata sandi">
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" data-close-modal="cred_mentoring_edit_modal" style="width:auto;">Batal</button>
				<button type="submit" id="modal_mentoring_submit_btn" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>

<!-- Modal Pengaturan Lingkup (Scope) LPJ -->
<div id="cred_lpj_scope_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="cred_lpj_scope_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="cred_lpj_scope_title">Pengaturan Lingkup Akses LPJ</h3>
		</div>
		<div class="stack-sm">
			<div style="display:flex; gap:8px; flex-wrap:wrap; margin-bottom:6px;">
				<button type="button" class="btn-secondary" id="lpj_preset_ikhwan" style="width:auto;">Preset MAI Ikhwan</button>
				<button type="button" class="btn-secondary" id="lpj_preset_akhwat" style="width:auto;">Preset MAI Akhwat</button>
			</div>
			<div>
				<label for="lpj_modal_jenis">Jenis LPJ</label>
				<select id="lpj_modal_jenis">
					<option value="mubes">MUBES (Musyawarah Besar)</option>
					<option value="progja">Progja (Program Kerja)</option>
					<option value="muker">MUKER (Musyawarah Kerja)</option>
					<option value="sei">SEI (Seksi Kepanitiaan)</option>
				</select>
			</div>
			<div>
				<label for="lpj_modal_divisi">Divisi / Biro</label>
				<input type="text" id="lpj_modal_divisi" value="MAI" placeholder="MAI">
			</div>
			<div>
				<label for="lpj_modal_gender">Gender</label>
				<select id="lpj_modal_gender">
					<option value="ikhwan">Ikhwan</option>
					<option value="akhwat">Akhwat</option>
					<option value="semua">Ikhwan &amp; Akhwat</option>
				</select>
			</div>
			<div>
				<label for="lpj_modal_periode">Periode</label>
				<input type="text" id="lpj_modal_periode" value="2025-2026" placeholder="2025-2026">
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" data-close-modal="cred_lpj_scope_modal" style="width:auto;">Batal</button>
				<button type="button" id="lpj_modal_apply_btn" style="width:auto;">Terapkan</button>
			</div>
		</div>
	</div>
</div>

<script>
(function () {
	var table = document.getElementById('cred_author_table');
	if (table) {
		var searchInput = document.getElementById('cred_author_search');
		var perPageSelect = document.getElementById('cred_author_per_page');
		var emptyRow = document.getElementById('cred_author_empty');
		var paginationEl = document.getElementById('cred_author_pagination');
		var pageInfoEl = document.getElementById('cred_author_page_info');
		var pageControlsEl = document.getElementById('cred_author_page_controls');
		var pageNumbersEl = document.getElementById('cred_author_page_numbers');
		var prevBtn = document.getElementById('cred_author_prev');
		var nextBtn = document.getElementById('cred_author_next');

		var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr.cred-author-row'));
		var currentPage = 1;

		if (perPageSelect) {
			var perPageWrap = perPageSelect.closest('.cred-per-page');
			if (perPageWrap && rows.length <= 5) {
				perPageWrap.style.display = 'none';
			}
		}

		function getPerPage() {
			var v = perPageSelect ? parseInt(perPageSelect.value, 10) : 10;
			return isNaN(v) || v < 1 ? 10 : v;
		}

		function getFilteredRows() {
			var q = (searchInput && searchInput.value ? searchInput.value : '').trim().toLowerCase();
			if (!q) return rows;
			return rows.filter(function (tr) {
				var hay = (tr.getAttribute('data-search') || tr.textContent || '').toLowerCase();
				return hay.indexOf(q) !== -1;
			});
		}

		function buildPageList(totalPages, current) {
			if (totalPages <= 7) {
				var list = [];
				for (var i = 1; i <= totalPages; i++) list.push(i);
				return list;
			}
			var pages = [1];
			if (current > 3) pages.push('...');
			var start = Math.max(2, current - 1);
			var end = Math.min(totalPages - 1, current + 1);
			for (var p = start; p <= end; p++) pages.push(p);
			if (current < totalPages - 2) pages.push('...');
			pages.push(totalPages);
			return pages;
		}

		function renderTable() {
			var perPage = getPerPage();
			var filtered = getFilteredRows();
			var total = filtered.length;
			var totalPages = Math.max(1, Math.ceil(total / perPage));
			if (currentPage > totalPages) currentPage = totalPages;
			if (currentPage < 1) currentPage = 1;

			var startIdx = (currentPage - 1) * perPage;
			var endIdx = startIdx + perPage;

			rows.forEach(function (tr) {
				tr.style.display = 'none';
			});
			filtered.slice(startIdx, endIdx).forEach(function (tr, idx) {
				tr.style.display = '';
				var numCell = tr.querySelector('.cred-row-num');
				if (numCell) numCell.textContent = String(startIdx + idx + 1);
			});

			if (emptyRow) emptyRow.style.display = total === 0 ? '' : 'none';
			if (paginationEl) paginationEl.style.display = total === 0 ? 'none' : 'flex';
			if (pageInfoEl) {
				var from = total === 0 ? 0 : startIdx + 1;
				var to = Math.min(endIdx, total);
				pageInfoEl.textContent = 'Menampilkan ' + from + '\u2013' + to + ' dari ' + total + ' akun (Hal. ' + currentPage + '/' + totalPages + ')';
			}
			if (pageControlsEl) pageControlsEl.style.display = totalPages <= 1 ? 'none' : 'flex';
			if (prevBtn) prevBtn.disabled = currentPage <= 1;
			if (nextBtn) nextBtn.disabled = currentPage >= totalPages;

			if (pageNumbersEl) {
				pageNumbersEl.innerHTML = '';
				buildPageList(totalPages, currentPage).forEach(function (item) {
					if (item === '...') {
						var span = document.createElement('span');
						span.className = 'muted-text';
						span.style.padding = '0 4px';
						span.textContent = '...';
						pageNumbersEl.appendChild(span);
						return;
					}
					var btn = document.createElement('button');
					btn.type = 'button';
					btn.className = 'btn-secondary cred-page-btn' + (item === currentPage ? ' is-active' : '');
					btn.textContent = String(item);
					btn.addEventListener('click', function () {
						currentPage = item;
						renderTable();
					});
					pageNumbersEl.appendChild(btn);
				});
			}
		}

		if (searchInput) {
			searchInput.addEventListener('input', function () {
				currentPage = 1;
				renderTable();
			});
		}
		if (perPageSelect) {
			perPageSelect.addEventListener('change', function () {
				currentPage = 1;
				renderTable();
			});
		}
		if (prevBtn) {
			prevBtn.addEventListener('click', function () {
				if (currentPage > 1) {
					currentPage--;
					renderTable();
				}
			});
		}
		if (nextBtn) {
			nextBtn.addEventListener('click', function () {
				var totalPages = Math.max(1, Math.ceil(getFilteredRows().length / getPerPage()));
				if (currentPage < totalPages) {
					currentPage++;
					renderTable();
				}
			});
		}

		renderTable();
	}

	function openModal(id) {
		var el = document.getElementById(id);
		if (!el) return;
		el.classList.add('is-open');
		el.setAttribute('aria-hidden', 'false');
	}

	function closeModal(id) {
		var el = document.getElementById(id);
		if (!el) return;
		el.classList.remove('is-open');
		el.setAttribute('aria-hidden', 'true');
	}

	document.querySelectorAll('.cred-edit-author-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			document.getElementById('modal_edit_author_id').value = btn.getAttribute('data-id') || '';
			document.getElementById('modal_edit_username').value = btn.getAttribute('data-username') || '';
			document.getElementById('modal_edit_pen_name').value = btn.getAttribute('data-pen-name') || '';
			document.getElementById('modal_edit_password').value = '';
			document.getElementById('modal_edit_allow_write').checked = btn.getAttribute('data-write') === '1';
			document.getElementById('modal_edit_allow_appstore').checked = btn.getAttribute('data-appstore') === '1';
			document.getElementById('modal_edit_allow_lpj').checked = btn.getAttribute('data-lpj') === '1';
			document.getElementById('edit_lpj_scope_jenis').value = btn.getAttribute('data-lpj-jenis') || 'mubes';
			document.getElementById('edit_lpj_scope_divisi').value = btn.getAttribute('data-lpj-divisi') || 'MAI';
			document.getElementById('edit_lpj_scope_gender').value = btn.getAttribute('data-lpj-gender') || 'ikhwan';
			document.getElementById('edit_lpj_scope_periode').value = btn.getAttribute('data-lpj-periode') || '2025-2026';
			document.getElementById('modal_edit_feat_assessment').checked = btn.getAttribute('data-assessment') === '1';
			document.getElementById('modal_edit_feat_embed').checked = btn.getAttribute('data-embed') === '1';
			openModal('cred_author_edit_modal');
		});
	});

	document.querySelectorAll('.cred-edit-mentoring-btn').forEach(function (btn) {
		btn.addEventListener('click', function () {
			var scope = btn.getAttribute('data-scope') || '';
			var label = btn.getAttribute('data-label') || 'Akses Mentoring';
			var active = btn.getAttribute('data-active') === '1';
			var passInput = document.getElementById('modal_mentoring_password');
			var passLabel = document.getElementById('modal_mentoring_password_label');
			var submitBtn = document.getElementById('modal_mentoring_submit_btn');

			document.getElementById('cred_mentoring_modal_title').textContent = label;
			document.getElementById('modal_mentoring_scope').value = scope;
			document.getElementById('modal_mentoring_username').value = btn.getAttribute('data-username') || '';
			document.getElementById('modal_mentoring_username').placeholder = 'mentoring_' + scope;
			passInput.value = '';
			passInput.required = !active;
			passInput.placeholder = active ? '********' : 'kata sandi';
			passLabel.textContent = active ? 'Password (kosongkan jika tetap)' : 'Password';
			submitBtn.textContent = active ? 'Perbarui' : 'Aktifkan';
			openModal('cred_mentoring_edit_modal');
		});
	});

	document.querySelectorAll('[data-close-modal]').forEach(function (btn) {
		btn.addEventListener('click', function () {
			closeModal(btn.getAttribute('data-close-modal'));
		});
	});

	document.querySelectorAll('.cred-modal-overlay').forEach(function (overlay) {
		overlay.addEventListener('click', function (e) {
			if (e.target === overlay) {
				closeModal(overlay.id);
			}
		});
	});

	document.addEventListener('keydown', function (e) {
		if (e.key === 'Escape') {
			document.querySelectorAll('.cred-modal-overlay.is-open').forEach(function (overlay) {
				closeModal(overlay.id);
			});
		}
	});

	document.addEventListener('DOMContentLoaded', function () {
		if (window.ukmiInitAdminTable) {
			window.ukmiInitAdminTable({
				tableId: 'cred_main_table',
				searchId: 'cred_main_search',
				perPageId: 'cred_main_per_page',
				emptyRowId: 'cred_main_empty',
				paginationId: 'cred_main_pagination',
				pageInfoId: 'cred_main_page_info',
				pageControlsId: 'cred_main_page_controls',
				pageNumbersId: 'cred_main_page_numbers',
				prevId: 'cred_main_prev',
				nextId: 'cred_main_next',
				itemLabel: 'item'
			});
		}
	});
})();
</script>
<script>
(function () {
	var mode = 'create';
	var modal = document.getElementById('cred_lpj_scope_modal');
	function prefix() { return mode === 'edit' ? 'edit_lpj_scope_' : 'create_lpj_scope_'; }
	function openScopeModal(m) {
		mode = m;
		var p = prefix();
		document.getElementById('lpj_modal_jenis').value = (document.getElementById(p + 'jenis') || {}).value || 'mubes';
		document.getElementById('lpj_modal_divisi').value = (document.getElementById(p + 'divisi') || {}).value || 'MAI';
		document.getElementById('lpj_modal_gender').value = (document.getElementById(p + 'gender') || {}).value || 'ikhwan';
		document.getElementById('lpj_modal_periode').value = (document.getElementById(p + 'periode') || {}).value || '2025-2026';
		if (modal) {
			modal.classList.add('is-open');
			modal.setAttribute('aria-hidden', 'false');
		}
	}
	function closeScopeModal() {
		if (modal) {
			modal.classList.remove('is-open');
			modal.setAttribute('aria-hidden', 'true');
		}
	}
	var createChk = document.getElementById('create_allow_lpj');
	var editChk = document.getElementById('modal_edit_allow_lpj');
	var createBtn = document.getElementById('create_lpj_scope_btn');
	var editBtn = document.getElementById('edit_lpj_scope_btn');
	if (createChk) createChk.addEventListener('change', function () { if (this.checked) openScopeModal('create'); });
	if (editChk) editChk.addEventListener('change', function () { if (this.checked) openScopeModal('edit'); });
	if (createBtn) createBtn.addEventListener('click', function () { openScopeModal('create'); });
	if (editBtn) editBtn.addEventListener('click', function () { openScopeModal('edit'); });

	var pI = document.getElementById('lpj_preset_ikhwan');
	var pA = document.getElementById('lpj_preset_akhwat');
	if (pI) pI.addEventListener('click', function () {
		document.getElementById('lpj_modal_jenis').value = 'mubes';
		document.getElementById('lpj_modal_divisi').value = 'MAI';
		document.getElementById('lpj_modal_gender').value = 'ikhwan';
	});
	if (pA) pA.addEventListener('click', function () {
		document.getElementById('lpj_modal_jenis').value = 'mubes';
		document.getElementById('lpj_modal_divisi').value = 'MAI';
		document.getElementById('lpj_modal_gender').value = 'akhwat';
	});
	var applyBtn = document.getElementById('lpj_modal_apply_btn');
	if (applyBtn) applyBtn.addEventListener('click', function () {
		var p = prefix();
		document.getElementById(p + 'jenis').value = document.getElementById('lpj_modal_jenis').value || 'mubes';
		document.getElementById(p + 'divisi').value = document.getElementById('lpj_modal_divisi').value || 'MAI';
		document.getElementById(p + 'gender').value = document.getElementById('lpj_modal_gender').value || 'ikhwan';
		document.getElementById(p + 'periode').value = document.getElementById('lpj_modal_periode').value || '2025-2026';
		var chk = mode === 'edit' ? editChk : createChk;
		if (chk) chk.checked = true;
		closeScopeModal();
	});
})();
</script>

<!-- Modal Edit Kredensial Admin -->
<div id="cred_admin_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="cred_admin_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="cred_admin_modal_title">Ubah User &amp; Key Admin</h3>
		</div>
		<form method="post" class="stack-sm"><?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="update_credentials" value="1">
			<div>
				<label for="new_user">User baru</label>
				<input type="text" id="new_user" name="new_user" required placeholder="admin">
			</div>
			<div>
				<label for="new_key">Key baru</label>
				<input type="password" id="new_key" name="new_key" required autocomplete="new-password" placeholder="********">
			</div>
			<div>
				<label for="new_key_confirm">Konfirmasi key</label>
				<input type="password" id="new_key_confirm" name="new_key_confirm" required autocomplete="new-password" placeholder="ulang key">
			</div>
			<p class="muted-text" style="margin:4px 0 0; font-size:12px;">Menyimpan akan mengganti user/key, memaksa logout semua sesi, dan tercatat di log.</p>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" data-close-modal="cred_admin_edit_modal" style="width:auto;">Batal</button>
				<button type="submit" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>

