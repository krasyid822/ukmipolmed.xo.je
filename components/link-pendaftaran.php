<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && (isset($_POST['registration_platform']) || isset($_POST['registration_reset']))) {
		$platforms = ['Google Form', 'Website', 'WhatsApp', 'Telegram', 'Typeform', 'Microsoft Forms', 'Notion', 'Custom'];
		if (isset($_POST['registration_reset'])) {
			$registration = $registrationDefaults;
		} else {
			$platform = trim((string) ($_POST['registration_platform'] ?? ''));
			if (!in_array($platform, $platforms, true)) {
				$platform = 'Custom';
			}
			$url = trim((string) ($_POST['registration_url'] ?? ''));
			if ($url === '') {
				$url = $registrationDefaults['url'];
			}
			$registration = [
				'platform' => $platform,
				'url' => $url,
			];
		}

		$config['registration'] = $registration;
		$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
			$error = 'Gagal menyimpan link pendaftaran.';
		} else {
			$message = isset($_POST['registration_reset']) ? 'Link pendaftaran direset ke default.' : 'Link pendaftaran diperbarui.';
			appendLog($config, $configPath, 'registration-updated', $maxLogs, $archiveLimitDays);
		}
	}
	return;
}
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Link form pendaftaran</h2>
		<span class="cred-badge cred-badge--accent"><?php echo htmlspecialchars($registration['platform'] ?? 'Google Form', ENT_QUOTES, 'UTF-8'); ?></span>
	</div>
	<p class="cred-section-desc" style="margin: 4px 0 12px; font-size: 0.88rem; color: var(--muted, #94a3b8);">
		Gunakan bagian ini untuk mengatur tautan formulir pendaftaran event yang sedang berlangsung saat ini, misalnya Oprec, PPI, dan kegiatan lainnya.
	</p>
	<div class="cred-toolbar">
		<input type="search" id="reg_link_search" placeholder="Cari platform atau link pendaftaran..." aria-label="Cari link pendaftaran">
		<label class="cred-per-page" for="reg_link_per_page">
			<span>Tampilkan</span>
			<select id="reg_link_per_page">
				<option value="5">5</option>
				<option value="10" selected>10</option>
				<option value="25">25</option>
				<option value="50">50</option>
			</select>
			<span>baris</span>
		</label>
	</div>
	<div class="cred-table-wrap">
		<table class="cred-table" id="reg_link_table">
			<thead>
				<tr>
					<th style="width:44px;">#</th>
					<th>Platform</th>
					<th>Link Form Aktif</th>
					<th style="width:190px;">Aksi</th>
				</tr>
			</thead>
			<tbody>
				<?php
				$regPlat = (string) ($registration['platform'] ?? 'Google Form');
				$regUrlVal = (string) ($registration['url'] ?? '');
				$regSearch = strtolower(trim($regPlat . ' ' . $regUrlVal));
				?>
				<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($regSearch, ENT_QUOTES, 'UTF-8'); ?>">
					<td class="cred-row-num muted-text">1</td>
					<td><span class="cred-badge cred-badge--accent"><?php echo htmlspecialchars($regPlat, ENT_QUOTES, 'UTF-8'); ?></span></td>
					<td style="max-width:380px; word-break:break-all;">
						<?php if ($regUrlVal !== ''): ?>
							<a href="<?php echo htmlspecialchars($regUrlVal, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" rel="noopener" style="color:var(--accent);"><?php echo htmlspecialchars($regUrlVal, ENT_QUOTES, 'UTF-8'); ?></a>
						<?php else: ?>
							<span class="muted-text">-</span>
						<?php endif; ?>
						<div class="muted-text" style="font-size:11.5px; margin-top:2px;">Dipakai di tombol &ldquo;Daftar sekarang&rdquo; pada halaman utama.</div>
					</td>
					<td>
						<div class="cred-actions">
							<button type="button" class="btn-secondary" onclick="window.ukmiOpenCredModal && window.ukmiOpenCredModal('reg_link_edit_modal')">Edit</button>
							<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Reset link pendaftaran ke default?');"><?php echo ukmi_csrf_field(); ?>
								<button type="submit" name="registration_reset" value="1" class="btn-danger-outline">Reset</button>
							</form>
						</div>
					</td>
				</tr>
				<tr id="reg_link_empty" style="display:none;">
					<td colspan="4" class="muted-text" style="text-align:center; padding:16px;">Tidak ada item yang cocok dengan pencarian.</td>
				</tr>
			</tbody>
		</table>
	</div>
	<div id="reg_link_pagination" class="cred-pagination">
		<span class="muted-text" id="reg_link_page_info" style="font-size:12px;"></span>
		<div id="reg_link_page_controls" class="cred-page-controls">
			<button type="button" id="reg_link_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
			<span id="reg_link_page_numbers" class="cred-page-controls"></span>
			<button type="button" id="reg_link_next" class="btn-secondary cred-page-btn">Berikutnya</button>
		</div>
	</div>
</div>

<!-- Modal Edit Link Pendaftaran -->
<div id="reg_link_edit_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="reg_link_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="reg_link_modal_title">Edit Link Form Pendaftaran</h3>
		</div>
		<form method="post" class="stack-sm" id="registration-form" data-autosave-key="registration"><?php echo ukmi_csrf_field(); ?>
			<div>
				<label for="registration_platform">Platform</label>
				<select id="registration_platform" name="registration_platform" style="width:100%; padding:12px 14px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
					<?php
					$platformOptions = ['Google Form', 'Website', 'WhatsApp', 'Telegram', 'Typeform', 'Microsoft Forms', 'Notion', 'Custom'];
					foreach ($platformOptions as $opt):
						$selected = ($registration['platform'] === $opt) ? 'selected' : '';
					?>
					<option value="<?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?>" <?php echo $selected; ?>><?php echo htmlspecialchars($opt, ENT_QUOTES, 'UTF-8'); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<div>
				<label for="registration_url">Link form</label>
				<input type="text" id="registration_url" name="registration_url" value="<?php echo htmlspecialchars($registration['url'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://forms.gle/..." style="width:100%; padding:12px 14px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
				<p class="muted-text" style="margin:4px 0 0; font-size:12px;">Kosongkan untuk kembali ke default.</p>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:space-between; flex-wrap:wrap;">
				<button type="button" id="registration_fill_template" class="btn-secondary" style="width:auto;">Tempelkan template</button>
				<div style="display:flex; gap:8px;">
					<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('reg_link_edit_modal')" style="width:auto;">Batal</button>
					<button type="submit" name="registration_save" value="1" style="width:auto;">Simpan</button>
				</div>
			</div>
		</form>
	</div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
	if (window.ukmiInitAdminTable) {
		window.ukmiInitAdminTable({
			tableId: 'reg_link_table',
			searchId: 'reg_link_search',
			perPageId: 'reg_link_per_page',
			emptyRowId: 'reg_link_empty',
			paginationId: 'reg_link_pagination',
			pageInfoId: 'reg_link_page_info',
			pageControlsId: 'reg_link_page_controls',
			pageNumbersId: 'reg_link_page_numbers',
			prevId: 'reg_link_prev',
			nextId: 'reg_link_next',
			itemLabel: 'item'
		});
	}
	var regModal = document.getElementById('reg_link_edit_modal');
	if (regModal) {
		regModal.addEventListener('click', function (e) {
			if (e.target === regModal && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('reg_link_edit_modal');
			}
		});
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && regModal.classList.contains('is-open') && window.ukmiCloseCredModal) {
				window.ukmiCloseCredModal('reg_link_edit_modal');
			}
		});
	}
});
</script>
<script>
(function () {
	const regPlatform = document.getElementById('registration_platform');
	const regUrl = document.getElementById('registration_url');
	const regFill = document.getElementById('registration_fill_template');
	const regTemplates = {
		'Google Form': 'https://forms.gle/xxxxxxxxxxxxxxxxx',
		'Website': 'https://domainkamu.com/daftar',
		'WhatsApp': 'https://wa.me/62XXXXXXXXXX?text=Halo%2C%20saya%20mau%20daftar%20UKMI',
		'Telegram': 'https://t.me/username_ukmi',
		'Typeform': 'https://yourorg.typeform.com/formname',
		'Microsoft Forms': 'https://forms.office.com/r/XXXXXXXX',
		'Notion': 'https://www.notion.so/your-form-page',
		'Custom': 'https://'
	};
	function applyRegPlaceholder() {
		if (!regPlatform || !regUrl) return;
		const tpl = regTemplates[regPlatform.value] || 'https://';
		regUrl.placeholder = tpl;
	}
	applyRegPlaceholder();
	regPlatform?.addEventListener('change', applyRegPlaceholder);
	regFill?.addEventListener('click', () => {
		if (!regPlatform || !regUrl) return;
		const tpl = regTemplates[regPlatform.value] || '';
		if (tpl) regUrl.value = tpl;
	});
})();
</script>
