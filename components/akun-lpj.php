<?php
/**
 * components/akun-lpj.php — Panel manajemen Akun LPJ di halaman /admin.
 *
 * Admin membuat dan mengelola akun LPJ beserta parameter lingkup (scope):
 * - jenis: mubes | progja | muker | sei
 * - divisi: MAI, Syiar, Kaderisasi, dll.
 * - gender: ikhwan | akhwat | semua
 * - periode: mis. 2025-2026
 */
if (!defined('UKMI_ADMIN_BOOTSTRAP') || empty($loggedIn) || ($currentRole ?? '') !== 'admin') {
    return;
}

require_once __DIR__ . '/../lpj_accounts_helper.php';

$lpjMsg = '';
$lpjErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($csrfOk)) {
    $lpjAction = trim((string) ($_POST['lpj_admin_action'] ?? ''));
    if ($lpjAction === 'save') {
        $existingId = trim((string) ($_POST['lpj_account_id'] ?? ''));
        $res = lpj_account_upsert([
            'username' => (string) ($_POST['lpj_username'] ?? ''),
            'display_name' => (string) ($_POST['lpj_display_name'] ?? ''),
            'password' => (string) ($_POST['lpj_password'] ?? ''),
            'active' => !empty($_POST['lpj_active']),
            'scope' => [
                'jenis' => (string) ($_POST['lpj_scope_jenis'] ?? 'mubes'),
                'divisi' => (string) ($_POST['lpj_scope_divisi'] ?? 'MAI'),
                'gender' => (string) ($_POST['lpj_scope_gender'] ?? 'ikhwan'),
                'periode' => (string) ($_POST['lpj_scope_periode'] ?? '2025-2026'),
            ],
        ], $existingId !== '' ? $existingId : null);
        if ($res['ok']) {
            $lpjMsg = $existingId !== '' ? 'Akun LPJ berhasil diperbarui.' : 'Akun LPJ baru berhasil dibuat.';
        } else {
            $lpjErr = (string) ($res['error'] ?? 'Gagal menyimpan akun LPJ.');
        }
    } elseif ($lpjAction === 'delete') {
        $delId = trim((string) ($_POST['lpj_account_id'] ?? ''));
        if (lpj_account_delete($delId)) {
            $lpjMsg = 'Akun LPJ berhasil dihapus.';
        } else {
            $lpjErr = 'Akun LPJ tidak ditemukan atau gagal dihapus.';
        }
    }
}

$lpjData = lpj_accounts_load();
$lpjAccounts = is_array($lpjData['accounts'] ?? null) ? $lpjData['accounts'] : [];
$lpjJenisList = lpj_allowed_jenis();
$lpjGenderList = lpj_allowed_gender();
?>
<div class="section" id="section-akun-lpj">
	<div style="display:flex; justify-content:space-between; align-items:flex-start; gap:12px; flex-wrap:wrap; margin-bottom:12px;">
		<div>
			<h2 style="margin:0 0 4px 0;">Akun Tool LPJ</h2>
			<p class="muted-text" style="margin:0; font-size:13px;">
				Kelola akun khusus penyusunan LPJ beserta lingkup (<em>scope</em>) aksesnya.
				<a href="/terpadu/tools/lpj/" target="_blank" rel="noopener">Buka Tool LPJ &rarr;</a>
			</p>
		</div>
		<div class="ui-btn-group">
			<button type="button" class="btn-secondary" onclick="window.lpjPresetAccount('mubes','MAI','ikhwan','lpj-mai-ikhwan','LPJ MUBES MAI Ikhwan')">Preset MAI Ikhwan</button>
			<button type="button" class="btn-secondary" onclick="window.lpjPresetAccount('mubes','MAI','akhwat','lpj-mai-akhwat','LPJ MUBES MAI Akhwat')">Preset MAI Akhwat</button>
		</div>
	</div>

	<?php if ($lpjMsg !== ''): ?>
		<div class="status-msg ok" style="margin-bottom:10px;"><?php echo htmlspecialchars($lpjMsg, ENT_QUOTES, 'UTF-8'); ?></div>
	<?php endif; ?>
	<?php if ($lpjErr !== ''): ?>
		<div class="status-msg err" style="margin-bottom:10px;"><?php echo htmlspecialchars($lpjErr, ENT_QUOTES, 'UTF-8'); ?></div>
	<?php endif; ?>

	<form method="post" action="/admin#section-akun-lpj" id="lpjAccountForm" class="stack-sm" style="margin-bottom:16px; padding:12px; border:1px solid rgba(148,163,184,0.22); border-radius:10px;">
		<?php echo ukmi_csrf_field(); ?>
		<input type="hidden" name="lpj_admin_action" value="save">
		<input type="hidden" name="lpj_account_id" id="lpj_account_id" value="">

		<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:10px;">
			<div>
				<label for="lpj_username">Username</label>
				<input type="text" id="lpj_username" name="lpj_username" placeholder="lpj-mai-ikhwan" required>
			</div>
			<div>
				<label for="lpj_display_name">Nama Tampilan</label>
				<input type="text" id="lpj_display_name" name="lpj_display_name" placeholder="LPJ MUBES MAI Ikhwan">
			</div>
			<div>
				<label for="lpj_password">Kata Sandi <span class="muted-text" id="lpj_pw_hint">(min. 6 karakter)</span></label>
				<input type="password" id="lpj_password" name="lpj_password" autocomplete="new-password" placeholder="••••••••">
			</div>
		</div>

		<div style="display:grid; grid-template-columns:repeat(auto-fit,minmax(150px,1fr)); gap:10px;">
			<div>
				<label for="lpj_scope_jenis">Jenis LPJ</label>
				<select id="lpj_scope_jenis" name="lpj_scope_jenis">
					<?php foreach ($lpjJenisList as $k => $lbl): ?>
						<option value="<?php echo htmlspecialchars($k, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8'); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div>
				<label for="lpj_scope_divisi">Divisi / Biro</label>
				<input type="text" id="lpj_scope_divisi" name="lpj_scope_divisi" value="MAI" required>
			</div>
			<div>
				<label for="lpj_scope_gender">Gender</label>
				<select id="lpj_scope_gender" name="lpj_scope_gender">
					<?php foreach ($lpjGenderList as $k => $lbl): ?>
						<option value="<?php echo htmlspecialchars($k, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($lbl, ENT_QUOTES, 'UTF-8'); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div>
				<label for="lpj_scope_periode">Periode</label>
				<input type="text" id="lpj_scope_periode" name="lpj_scope_periode" value="2025-2026" required>
			</div>
		</div>

		<div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap;">
			<label style="display:inline-flex; align-items:center; gap:6px; margin:0;">
				<input type="checkbox" id="lpj_active" name="lpj_active" value="1" checked>
				<span>Akun aktif</span>
			</label>
			<div class="ui-btn-group">
				<button type="submit" class="btn-primary" id="lpj_submit_btn">Simpan Akun LPJ</button>
				<button type="button" class="btn-secondary" onclick="window.lpjResetForm()">Reset Form</button>
			</div>
		</div>
	</form>

	<?php if (empty($lpjAccounts)): ?>
		<p class="muted-text" style="margin:0;">Belum ada akun LPJ. Gunakan tombol preset di atas atau isi formulir untuk menambahkan.</p>
	<?php else: ?>
		<div style="overflow-x:auto;">
			<table style="width:100%; border-collapse:collapse; font-size:13px;">
				<thead>
					<tr>
						<th style="text-align:left; padding:8px; border-bottom:1px solid rgba(148,163,184,0.25);">Username</th>
						<th style="text-align:left; padding:8px; border-bottom:1px solid rgba(148,163,184,0.25);">Nama</th>
						<th style="text-align:left; padding:8px; border-bottom:1px solid rgba(148,163,184,0.25);">Lingkup (Scope)</th>
						<th style="text-align:left; padding:8px; border-bottom:1px solid rgba(148,163,184,0.25);">Status</th>
						<th style="text-align:right; padding:8px; border-bottom:1px solid rgba(148,163,184,0.25);">Aksi</th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ($lpjAccounts as $acc):
						if (!is_array($acc)) continue;
						$sc = lpj_normalize_scope(is_array($acc['scope'] ?? null) ? $acc['scope'] : []);
						$safeJson = htmlspecialchars(json_encode([
							'id' => (string) ($acc['id'] ?? ''),
							'username' => (string) ($acc['username'] ?? ''),
							'display_name' => (string) ($acc['display_name'] ?? ''),
							'active' => !empty($acc['active']),
							'scope' => $sc,
						], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
					?>
					<tr>
						<td style="padding:8px; border-bottom:1px solid rgba(148,163,184,0.15);"><code><?php echo htmlspecialchars((string) ($acc['username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></code></td>
						<td style="padding:8px; border-bottom:1px solid rgba(148,163,184,0.15);"><?php echo htmlspecialchars((string) ($acc['display_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
						<td style="padding:8px; border-bottom:1px solid rgba(148,163,184,0.15);"><?php echo htmlspecialchars(lpj_scope_label($sc), ENT_QUOTES, 'UTF-8'); ?></td>
						<td style="padding:8px; border-bottom:1px solid rgba(148,163,184,0.15);"><?php echo !empty($acc['active']) ? 'Aktif' : 'Nonaktif'; ?></td>
						<td style="padding:8px; border-bottom:1px solid rgba(148,163,184,0.15); text-align:right; white-space:nowrap;">
							<div class="ui-btn-group">
								<button type="button" class="btn-secondary" data-lpj-acc="<?php echo $safeJson; ?>" onclick="window.lpjEditAccount(this)">Edit</button>
								<button type="button" class="btn-danger" onclick="window.lpjConfirmDelete('<?php echo htmlspecialchars((string) ($acc['id'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>', '<?php echo htmlspecialchars((string) ($acc['username'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>')">Hapus</button>
							</div>
						</td>
					</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<form method="post" action="/admin#section-akun-lpj" id="lpjDeleteForm" style="display:none;">
			<?php echo ukmi_csrf_field(); ?>
			<input type="hidden" name="lpj_admin_action" value="delete">
			<input type="hidden" name="lpj_account_id" id="lpj_delete_id" value="">
		</form>
	<?php endif; ?>
</div>
<script>
(function () {
	window.lpjResetForm = function () {
		document.getElementById('lpj_account_id').value = '';
		document.getElementById('lpj_username').value = '';
		document.getElementById('lpj_display_name').value = '';
		document.getElementById('lpj_password').value = '';
		document.getElementById('lpj_scope_jenis').value = 'mubes';
		document.getElementById('lpj_scope_divisi').value = 'MAI';
		document.getElementById('lpj_scope_gender').value = 'ikhwan';
		document.getElementById('lpj_scope_periode').value = '2025-2026';
		document.getElementById('lpj_active').checked = true;
		document.getElementById('lpj_pw_hint').textContent = '(min. 6 karakter)';
		document.getElementById('lpj_submit_btn').textContent = 'Simpan Akun LPJ';
	};
	window.lpjPresetAccount = function (jenis, divisi, gender, username, displayName) {
		window.lpjResetForm();
		document.getElementById('lpj_username').value = username;
		document.getElementById('lpj_display_name').value = displayName;
		document.getElementById('lpj_scope_jenis').value = jenis;
		document.getElementById('lpj_scope_divisi').value = divisi;
		document.getElementById('lpj_scope_gender').value = gender;
		document.getElementById('lpj_password').focus();
	};
	window.lpjEditAccount = function (btn) {
		try {
			var acc = JSON.parse(btn.getAttribute('data-lpj-acc') || '{}');
			document.getElementById('lpj_account_id').value = acc.id || '';
			document.getElementById('lpj_username').value = acc.username || '';
			document.getElementById('lpj_display_name').value = acc.display_name || '';
			document.getElementById('lpj_password').value = '';
			document.getElementById('lpj_scope_jenis').value = (acc.scope && acc.scope.jenis) || 'mubes';
			document.getElementById('lpj_scope_divisi').value = (acc.scope && acc.scope.divisi) || 'MAI';
			document.getElementById('lpj_scope_gender').value = (acc.scope && acc.scope.gender) || 'ikhwan';
			document.getElementById('lpj_scope_periode').value = (acc.scope && acc.scope.periode) || '2025-2026';
			document.getElementById('lpj_active').checked = !!acc.active;
			document.getElementById('lpj_pw_hint').textContent = '(kosongkan jika tidak diubah)';
			document.getElementById('lpj_submit_btn').textContent = 'Perbarui Akun LPJ';
			document.getElementById('lpj_username').focus();
		} catch (e) {}
	};
	window.lpjConfirmDelete = function (id, username) {
		var runDelete = function () {
			document.getElementById('lpj_delete_id').value = id;
			document.getElementById('lpjDeleteForm').submit();
		};
		if (window.UkmiModal && typeof window.UkmiModal.confirm === 'function') {
			window.UkmiModal.confirm(
				'Hapus akun LPJ "' + username + '"? Draf LPJ yang sudah tersimpan tidak ikut terhapus.',
				'Hapus Akun LPJ',
				{ confirmText: 'Hapus', cancelText: 'Batal', danger: true }
			).then(function (ok) { if (ok) runDelete(); });
		}
	};
})();
</script>
