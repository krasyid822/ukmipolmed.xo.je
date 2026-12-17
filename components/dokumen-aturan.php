<?php
if (($adminComponentMode ?? '') === 'handle') {
	if ($loggedIn && isset($_POST['unlock_regulation_docs_code'])) {
		$code = trim((string) $_POST['unlock_regulation_docs_code']);
		if (ukmi_verify_admin_key((string) ($config['key'] ?? ''), $code)) {
			$regulationDocsUnlocked = true;
			$_SESSION['regulation_docs_unlocked'] = true;
			$message = 'Mode akses tinggi aktif untuk dokumen aturan UKMI.';
		} else {
			$error = 'Key admin saat ini salah.';
		}
	}

	if ($loggedIn && isset($_POST['save_regulation_docs'])) {
		if (!$regulationDocsUnlocked) {
			$error = 'Masukkan sandi mode akses tinggi sebelum mengelola dokumen aturan UKMI.';
		} else {
			$titles = (array) ($_POST['doc_title'] ?? []);
			$periods = (array) ($_POST['doc_period'] ?? []);
			$descriptions = (array) ($_POST['doc_description'] ?? []);
			$extractedTexts = (array) ($_POST['doc_extracted_text'] ?? []);
			$files = $_FILES['regulation_pdf'] ?? [];

			$existingDocs = is_array($config['regulation_docs'] ?? null) ? $config['regulation_docs'] : [];
			$usedIds = [];
			foreach ($existingDocs as $d) {
				if (is_array($d) && !empty($d['id'])) {
					$usedIds[(string) $d['id']] = true;
				}
			}

			$uploadedCount = 0;
			$rowErrors = [];
			$stamp = time();

			foreach ($titles as $i => $titleVal) {
				$docTitle = trim((string) $titleVal);
				$docPeriod = trim((string) ($periods[$i] ?? ''));
				$docDescription = trim((string) ($descriptions[$i] ?? ''));
				$extractedText = trim(str_replace(["\r\n", "\r"], "\n", (string) ($extractedTexts[$i] ?? '')));
				$fileErr = (int) ($files['error'][$i] ?? UPLOAD_ERR_NO_FILE);
				$tmpPath = (string) ($files['tmp_name'][$i] ?? '');
				$origName = (string) ($files['name'][$i] ?? 'dokumen.pdf');
				$fileSize = (int) ($files['size'][$i] ?? 0);

				if ($docTitle === '' && $fileErr === UPLOAD_ERR_NO_FILE) {
					continue;
				}

				$rowLabel = $docTitle !== '' ? ('"' . $docTitle . '"') : ('baris #' . ((int) $i + 1));
				if ($docTitle === '') {
					$rowErrors[] = 'Nama dokumen pada ' . $rowLabel . ' wajib diisi.';
					continue;
				}
				if ($fileErr !== UPLOAD_ERR_OK) {
					$rowErrors[] = 'File PDF pada ' . $rowLabel . ' wajib dipilih dan valid.';
					continue;
				}
				if (strlen($extractedText) < 20) {
					$rowErrors[] = 'Teks dokumen ' . $rowLabel . ' belum tersedia. Jika PDF berupa hasil scan (OCR), tempelkan hasil ekstraksi AI terlebih dahulu.';
					continue;
				}

				$ext = strtolower((string) pathinfo($origName, PATHINFO_EXTENSION));
				$bin = ($tmpPath !== '' && is_uploaded_file($tmpPath)) ? @file_get_contents($tmpPath) : false;

				if ($fileSize <= 0 || $fileSize > 15 * 1024 * 1024) {
					$rowErrors[] = 'Ukuran PDF ' . $rowLabel . ' maksimal 15 MB.';
					continue;
				}
				if ($ext !== 'pdf' || $bin === false || substr($bin, 0, 5) !== '%PDF-') {
					$rowErrors[] = 'File ' . $rowLabel . ' harus berupa PDF yang valid (%PDF-).';
					continue;
				}

				$baseId = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $docTitle), '-'));
				if ($baseId === '') {
					$baseId = 'dokumen-' . substr(sha1((string) microtime(true) . $i), 0, 8);
				}
				$docId = $baseId;
				$suffix = 2;
				while (isset($usedIds[$docId])) {
					$docId = $baseId . '-' . $suffix;
					$suffix++;
				}
				$usedIds[$docId] = true;

				$fileKey = '';
				$textKey = '';
				$savedOk = false;
				if (function_exists('s3_available') && s3_available()) {
					$s3Key = s3_prefix() . 'regulations/' . $docId . '-' . $stamp . '-' . $i . '.pdf';
					$s3TextKey = s3_prefix() . 'regulations/' . $docId . '-' . $stamp . '-' . $i . '.txt';
					$s3Debug = null;
					if (s3_put_binary($bin, $s3Key, 'application/pdf', $s3Debug, false) !== null) {
						$fileKey = $s3Key;
						if (s3_put_binary($extractedText, $s3TextKey, 'text/plain; charset=utf-8', $s3Debug, false) !== null) {
							$textKey = $s3TextKey;
						}
						$savedOk = true;
					}
				} else {
					$relDir = 'uploads/regulations';
					$absDir = __DIR__ . '/../' . $relDir;
					if (!is_dir($absDir)) {
						@mkdir($absDir, 0755, true);
					}
					$relPath = $relDir . '/' . $docId . '-' . $stamp . '-' . $i . '.pdf';
					$relTextPath = $relDir . '/' . $docId . '-' . $stamp . '-' . $i . '.txt';
					if (@file_put_contents(__DIR__ . '/../' . $relPath, $bin) !== false) {
						$fileKey = $relPath;
						if (@file_put_contents(__DIR__ . '/../' . $relTextPath, $extractedText) !== false) {
							$textKey = $relTextPath;
						}
						$savedOk = true;
					}
				}

				if (!$savedOk || $fileKey === '') {
					$rowErrors[] = 'Gagal menyimpan file PDF ' . $rowLabel . ' ke penyimpanan.';
					continue;
				}

				$existingDocs[] = [
					'id' => $docId,
					'title' => $docTitle,
					'period' => $docPeriod,
					'description' => $docDescription,
					'file_key' => $fileKey,
					'text_key' => $textKey,
					'file_name' => basename($origName),
					'file_size' => strlen($bin),
					'sha256' => hash('sha256', $bin),
					'text_sha256' => hash('sha256', $extractedText),
					'updated_at' => date('c'),
				];
				$uploadedCount++;
			}

			if ($uploadedCount > 0) {
				$config['regulation_docs'] = $existingDocs;
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal menyimpan metadata dokumen aturan.';
				} else {
					$message = $uploadedCount . ' dokumen aturan berhasil diunggah.';
					appendLog($config, $configPath, 'regulation-docs-updated', $maxLogs, $archiveLimitDays);
				}
			} elseif (empty($rowErrors)) {
				$error = 'Isi minimal satu dokumen aturan dan pilih file PDF-nya.';
			}

			if (!empty($rowErrors)) {
				$error = implode(' ', $rowErrors);
			}
		}
	}

	if ($loggedIn && isset($_POST['delete_regulation_doc'])) {
		if (!$regulationDocsUnlocked) {
			$error = 'Masukkan sandi mode akses tinggi sebelum menghapus dokumen aturan UKMI.';
		} else {
			$targetId = trim((string) ($_POST['doc_id'] ?? ''));
			$existingDocs = is_array($config['regulation_docs'] ?? null) ? $config['regulation_docs'] : [];
			$nextDocs = [];
			$removed = null;
			foreach ($existingDocs as $d) {
				if (!is_array($d)) continue;
				if ((string) ($d['id'] ?? '') === $targetId && $removed === null) {
					$removed = $d;
					continue;
				}
				$nextDocs[] = $d;
			}
			if ($removed === null) {
				$error = 'Dokumen aturan tidak ditemukan.';
			} else {
				foreach (['file_key', 'text_key'] as $keyField) {
					$objKey = (string) ($removed[$keyField] ?? '');
					if ($objKey !== '' && strpos($objKey, '..') === false) {
						if (function_exists('s3_prefix') && strpos($objKey, s3_prefix() . 'regulations/') === 0) {
							s3_delete_object($objKey);
						} elseif (strpos($objKey, 'uploads/regulations/') === 0) {
							$absFile = __DIR__ . '/../' . $objKey;
							if (is_file($absFile)) {
								@unlink($absFile);
							}
						}
					}
				}
				$config['regulation_docs'] = $nextDocs;
				$encoded = json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
				if ($encoded === false || store_save_raw($configPath, $encoded) === false) {
					$error = 'Gagal memperbarui daftar dokumen aturan.';
				} else {
					$message = 'Dokumen aturan berhasil dihapus.';
					appendLog($config, $configPath, 'regulation-docs-deleted', $maxLogs, $archiveLimitDays);
				}
			}
		}
	}

	return;
}

$regulationDocsList = is_array($config['regulation_docs'] ?? null) ? $config['regulation_docs'] : [];
?>
<div class="section" style="margin-top: 10px;">
	<div class="cred-section-head">
		<h2>Dokumen Aturan UKMI (FAQ)</h2>
		<div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
			<span class="cred-badge <?php echo $regulationDocsUnlocked ? 'cred-badge--active' : 'cred-badge--warn'; ?>">
				<?php echo $regulationDocsUnlocked ? 'Mode Akses Tinggi Aktif' : 'Terkunci'; ?>
			</span>
			<?php if ($regulationDocsUnlocked): ?>
				<form method="post" style="margin:0;"><?php echo ukmi_csrf_field(); ?>
					<input type="hidden" name="lock_high_access" value="regulation_docs_unlocked">
					<button type="submit" class="btn-secondary" style="width:auto; padding:4px 9px; font-size:11px;">Kunci</button>
				</form>
			<?php else: ?>
				<button type="button" class="btn-secondary" style="width:auto; padding:6px 11px; font-size:12px;" onclick="window.ukmiRequestHighAccess && window.ukmiRequestHighAccess('unlock_regulation_docs_code', 'Mode Akses Tinggi — Dokumen Aturan UKMI', 'Masukkan key admin saat ini untuk mengelola dokumen aturan UKMI.')">Buka Mode Akses Tinggi</button>
			<?php endif; ?>
		</div>
	</div>
	<p class="muted-text" style="margin:0 0 10px;">Kelola file PDF dokumen aturan UKMI yang berjalan saat ini (mis. AD/ART, STKO, GBHK) untuk dipreview dan diverifikasi isinya oleh pengunjung di halaman FAQ.</p>

	<div style="<?php echo $regulationDocsUnlocked ? '' : 'opacity:0.6; pointer-events:none;'; ?>" <?php echo $regulationDocsUnlocked ? '' : 'inert'; ?>>
		<?php if (empty($regulationDocsList)): ?>
			<p class="muted-text" style="margin:0;">Belum ada dokumen aturan UKMI yang diunggah.</p>
		<?php else: ?>
			<div class="cred-toolbar">
				<input type="search" id="reg_doc_search" placeholder="Cari nama dokumen, periode, atau file..." aria-label="Cari dokumen aturan">
				<label class="cred-per-page" for="reg_doc_per_page">
					<span>Tampilkan</span>
					<select id="reg_doc_per_page">
						<option value="5">5</option>
						<option value="10" selected>10</option>
						<option value="25">25</option>
						<option value="50">50</option>
					</select>
					<span>baris</span>
				</label>
			</div>
			<div class="cred-table-wrap">
				<table class="cred-table" id="reg_doc_table">
					<thead>
						<tr>
							<th style="width:44px;">#</th>
							<th>Dokumen</th>
							<th>File &amp; Hash</th>
							<th style="width:150px;">Aksi</th>
						</tr>
					</thead>
					<tbody>
						<?php $regIdx = 0; foreach ($regulationDocsList as $docItem): ?>
							<?php
							if (!is_array($docItem)) continue;
							$regIdx++;
							$dId = (string) ($docItem['id'] ?? '');
							$dTitle = (string) ($docItem['title'] ?? 'Dokumen');
							$dPeriod = (string) ($docItem['period'] ?? '');
							$dDesc = (string) ($docItem['description'] ?? '');
							$dName = (string) ($docItem['file_name'] ?? ($dId . '.pdf'));
							$dSizeKb = max(1, (int) round(((int) ($docItem['file_size'] ?? 0)) / 1024));
							$dHash = (string) ($docItem['sha256'] ?? '');
							$dSearch = strtolower(trim($dTitle . ' ' . $dPeriod . ' ' . $dDesc . ' ' . $dName));
							?>
							<tr class="cred-data-row" data-search="<?php echo htmlspecialchars($dSearch, ENT_QUOTES, 'UTF-8'); ?>">
								<td class="cred-row-num muted-text"><?php echo $regIdx; ?></td>
								<td>
									<div style="font-weight:600;">
										<?php echo htmlspecialchars($dTitle, ENT_QUOTES, 'UTF-8'); ?>
										<?php if ($dPeriod !== ''): ?>
											<span class="cred-badge cred-badge--accent" style="margin-left:4px;"><?php echo htmlspecialchars($dPeriod, ENT_QUOTES, 'UTF-8'); ?></span>
										<?php endif; ?>
									</div>
									<?php if ($dDesc !== ''): ?>
										<div class="muted-text" style="font-size:12px; margin-top:2px;"><?php echo htmlspecialchars($dDesc, ENT_QUOTES, 'UTF-8'); ?></div>
									<?php endif; ?>
								</td>
								<td class="muted-text" style="font-size:12px;">
									<div><?php echo htmlspecialchars($dName, ENT_QUOTES, 'UTF-8'); ?> (<?php echo $dSizeKb; ?> KB)</div>
									<?php if ($dHash !== ''): ?>
										<div>SHA-256: <code title="<?php echo htmlspecialchars($dHash, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(substr($dHash, 0, 16) . '...', ENT_QUOTES, 'UTF-8'); ?></code></div>
									<?php endif; ?>
								</td>
								<td>
									<div class="cred-actions">
										<a class="button-link btn-secondary" href="/dokumen?id=<?php echo rawurlencode($dId); ?>" target="_blank" rel="noopener" style="width:auto; padding:6px 11px; font-size:12px;">Preview</a>
										<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Hapus dokumen aturan ini?');"><?php echo ukmi_csrf_field(); ?>
											<input type="hidden" name="doc_id" value="<?php echo htmlspecialchars($dId, ENT_QUOTES, 'UTF-8'); ?>">
											<button type="submit" name="delete_regulation_doc" value="1" class="btn-danger-outline">Hapus</button>
										</form>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
						<tr id="reg_doc_empty" style="display:none;">
							<td colspan="4" class="muted-text" style="text-align:center; padding:16px;">Tidak ada dokumen yang cocok dengan pencarian.</td>
						</tr>
					</tbody>
				</table>
			</div>
			<div id="reg_doc_pagination" class="cred-pagination">
				<span class="muted-text" id="reg_doc_page_info" style="font-size:12px;"></span>
				<div id="reg_doc_page_controls" class="cred-page-controls">
					<button type="button" id="reg_doc_prev" class="btn-secondary cred-page-btn">Sebelumnya</button>
					<span id="reg_doc_page_numbers" class="cred-page-controls"></span>
					<button type="button" id="reg_doc_next" class="btn-secondary cred-page-btn">Berikutnya</button>
				</div>
			</div>
			<script>
			document.addEventListener('DOMContentLoaded', function () {
				if (window.ukmiInitAdminTable) {
					window.ukmiInitAdminTable({
						tableId: 'reg_doc_table',
						searchId: 'reg_doc_search',
						perPageId: 'reg_doc_per_page',
						emptyRowId: 'reg_doc_empty',
						paginationId: 'reg_doc_pagination',
						pageInfoId: 'reg_doc_page_info',
						pageControlsId: 'reg_doc_page_controls',
						pageNumbersId: 'reg_doc_page_numbers',
						prevId: 'reg_doc_prev',
						nextId: 'reg_doc_next',
						itemLabel: 'dokumen'
					});
				}
			});
			</script>
		<?php endif; ?>
		<div class="inline-actions" style="margin-top:10px;">
			<button type="button" id="open-regulation-doc-modal" class="btn-secondary">Tambah Dokumen</button>
		</div>
	</div>
</div>

<!-- Modal Tambah Dokumen Aturan UKMI -->
<div id="regulation_doc_add_modal" class="cred-modal-overlay" role="dialog" aria-modal="true" aria-labelledby="regulation_doc_modal_title" aria-hidden="true">
	<div class="cred-modal">
		<div class="cred-modal-head">
			<h3 id="regulation_doc_modal_title">Tambah Dokumen Aturan UKMI</h3>
		</div>
		<form method="post" enctype="multipart/form-data" class="stack-sm" id="regulation-docs-form"><?php echo ukmi_csrf_field(); ?>
			<div class="regulation-doc-card stack-sm">
				<div>
					<label for="modal_reg_doc_title">Nama Dokumen</label>
					<input type="text" id="modal_reg_doc_title" name="doc_title[]" required placeholder="Contoh: AD/ART UKMI POLMED">
				</div>
				<div>
					<label for="modal_reg_doc_period">Periode / Versi (opsional)</label>
					<input type="text" id="modal_reg_doc_period" name="doc_period[]" placeholder="Contoh: Periode 2025/2026">
				</div>
				<div>
					<label for="modal_reg_doc_desc">Deskripsi Singkat (opsional)</label>
					<input type="text" id="modal_reg_doc_desc" name="doc_description[]" placeholder="Ringkasan isi atau ketetapan dokumen">
				</div>
				<div>
					<label for="modal_reg_doc_file">File PDF (maks. 15 MB)</label>
					<input type="file" id="modal_reg_doc_file" name="regulation_pdf[]" accept="application/pdf,.pdf" required style="width:100%; padding:8px; border-radius:10px; border:1px solid var(--stroke); background:var(--panel-soft); color:var(--text);">
				</div>
				<input type="hidden" class="doc-ocr-blocked" value="0">
				<div class="doc-extract-status muted-text" style="font-size:12px;"></div>
				<div class="doc-ocr-warning" hidden style="padding:10px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background:rgba(245,158,11,0.1); font-size:12.5px;">
					<div style="font-weight:600; color:#fcd34d; margin-bottom:4px;">Dokumen terdeteksi sebagai hasil scan (perlu OCR)</div>
					<p style="margin:0 0 8px; color:var(--text); line-height:1.4;">PDF ini tidak memiliki lapisan teks yang cukup untuk dicek otomatis. Pilih dokumen lain, batalkan, atau salin prompt untuk mengekstrak isi dokumen lewat AI yang mendukung upload file lalu tempelkan hasilnya di bawah.</p>
					<div class="inline-actions" style="gap:6px; flex-wrap:wrap; margin-bottom:8px;">
						<button type="button" class="btn-ocr-repick btn-secondary" style="width:auto; padding:6px 10px; font-size:12px;">Pilih Dokumen Lain</button>
						<button type="button" class="btn-ocr-cancel btn-danger-outline" style="width:auto; padding:6px 10px; font-size:12px;">Batal</button>
						<button type="button" class="btn-ocr-copy-prompt btn-secondary" style="width:auto; padding:6px 10px; font-size:12px;">Salin Prompt untuk AI</button>
					</div>
					<label style="display:block; font-size:12px; color:#fcd34d; margin-bottom:4px;">Tempel hasil ekstraksi teks dari AI di sini:</label>
					<textarea name="doc_extracted_text[]" class="doc-extracted-text" rows="5" placeholder="Tempelkan seluruh teks hasil ekstraksi AI di sini..."></textarea>
				</div>
			</div>
			<div class="inline-actions" style="margin-top:12px; justify-content:flex-end;">
				<button type="button" class="btn-secondary" onclick="window.ukmiCloseCredModal && window.ukmiCloseCredModal('regulation_doc_add_modal')" style="width:auto;">Batal</button>
				<button type="submit" name="save_regulation_docs" value="1" style="width:auto;">Simpan</button>
			</div>
		</form>
	</div>
</div>
<script src="/components/pdfjs-loader.js"></script>
<script>
(function () {
	const AI_OCR_PROMPT = 'Ekstrak seluruh isi teks dari dokumen PDF yang saya lampirkan secara utuh, presisi, dan apa adanya. Pertahankan urutan halaman, bab, pasal, ayat, dan paragraf. Jangan meringkas, jangan mengubah kata, dan jangan menambahkan komentar pembuka atau penutup.';

	function initRegulationDocsUI() {
		const form = document.getElementById('regulation-docs-form');
		const openBtn = document.getElementById('open-regulation-doc-modal');
		const modalOverlay = document.getElementById('regulation_doc_add_modal');
		if (!form) return;

		const card = form.querySelector('.regulation-doc-card');
		const fileInput = card ? card.querySelector('input[name="regulation_pdf[]"]') : null;
		const statusEl = card ? card.querySelector('.doc-extract-status') : null;
		const ocrBox = card ? card.querySelector('.doc-ocr-warning') : null;
		const ocrFlag = card ? card.querySelector('.doc-ocr-blocked') : null;
		const textArea = card ? card.querySelector('.doc-extracted-text') : null;
		const repickBtn = card ? card.querySelector('.btn-ocr-repick') : null;
		const cancelBtn = card ? card.querySelector('.btn-ocr-cancel') : null;
		const copyPromptBtn = card ? card.querySelector('.btn-ocr-copy-prompt') : null;

		function resetModalForm() {
			form.reset();
			if (ocrFlag) ocrFlag.value = '0';
			if (ocrBox) ocrBox.hidden = true;
			if (statusEl) statusEl.textContent = '';
			if (textArea) textArea.value = '';
		}

		if (openBtn) {
			openBtn.onclick = function () {
				resetModalForm();
				if (window.ukmiOpenCredModal) window.ukmiOpenCredModal('regulation_doc_add_modal');
				const titleInp = document.getElementById('modal_reg_doc_title');
				if (titleInp) setTimeout(function () { titleInp.focus(); }, 60);
			};
		}

		if (modalOverlay) {
			modalOverlay.addEventListener('click', function (e) {
				if (e.target === modalOverlay && window.ukmiCloseCredModal) window.ukmiCloseCredModal('regulation_doc_add_modal');
			});
			document.addEventListener('keydown', function (e) {
				if (e.key === 'Escape' && modalOverlay.classList.contains('is-open') && window.ukmiCloseCredModal) {
					window.ukmiCloseCredModal('regulation_doc_add_modal');
				}
			});
		}

		if (repickBtn && fileInput) {
			repickBtn.onclick = () => fileInput.click();
		}
		if (cancelBtn) {
			cancelBtn.onclick = () => {
				if (fileInput) fileInput.value = '';
				if (textArea) textArea.value = '';
				if (ocrFlag) ocrFlag.value = '0';
				if (ocrBox) ocrBox.hidden = true;
				if (statusEl) statusEl.textContent = 'Pemilihan file dibatalkan.';
			};
		}
		if (copyPromptBtn) {
			copyPromptBtn.onclick = async () => {
				try {
					await navigator.clipboard.writeText(AI_OCR_PROMPT);
					if (window.ukmiNotify) window.ukmiNotify('Prompt ekstraksi AI disalin ke clipboard.', 'success');
				} catch (e) {
					if (window.ukmiNotify) window.ukmiNotify('Gagal menyalin otomatis. Salin manual: ' + AI_OCR_PROMPT, 'info');
				}
			};
		}

		if (fileInput) {
			fileInput.onchange = async () => {
				const file = fileInput.files && fileInput.files[0];
				if (!file) return;
				if (statusEl) statusEl.textContent = 'Mengekstrak teks PDF...';
				if (ocrBox) ocrBox.hidden = true;
				if (ocrFlag) ocrFlag.value = '0';
				if (textArea) textArea.value = '';

				try {
					const res = await window.ukmiExtractPdfText(await file.arrayBuffer());
					const nonSpaceLen = res.text.replace(/\s+/g, '').length;
					const avgPerPage = res.numPages > 0 ? (nonSpaceLen / res.numPages) : 0;
					if (nonSpaceLen < 50 || avgPerPage < 30) {
						if (ocrFlag) ocrFlag.value = '1';
						if (ocrBox) ocrBox.hidden = false;
						if (statusEl) statusEl.textContent = 'Teks PDF terlalu sedikit (' + nonSpaceLen + ' karakter) — terdeteksi sebagai scan/OCR.';
					} else {
						if (textArea) textArea.value = res.text;
						if (ocrFlag) ocrFlag.value = '0';
						if (ocrBox) ocrBox.hidden = true;
						if (statusEl) statusEl.textContent = 'Teks berhasil diekstrak otomatis (' + res.numPages + ' halaman, ' + nonSpaceLen + ' karakter).';
					}
				} catch (err) {
					if (ocrFlag) ocrFlag.value = '1';
					if (ocrBox) ocrBox.hidden = false;
					if (statusEl) statusEl.textContent = 'Gagal mengekstrak teks otomatis. Gunakan opsi tempel hasil AI di bawah.';
				}
			};
		}

		form.onsubmit = function (e) {
			const blocked = ocrFlag && ocrFlag.value === '1';
			const textVal = (textArea ? textArea.value : '').trim();
			if (blocked && textVal.length < 20) {
				e.preventDefault();
				if (window.ukmiNotify) {
					window.ukmiNotify('Dokumen scan (OCR) belum ditempelkan hasil ekstraksi teksnya.', 'danger');
				}
			}
		};
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initRegulationDocsUI);
	} else {
		initRegulationDocsUI();
	}
	document.addEventListener('ukmi:soft-save-done', initRegulationDocsUI);
})();
</script>
