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
	<h2 style="margin:0 0 8px; font-size:16px;">Dokumen Aturan UKMI (FAQ)</h2>
	<p class="muted-text" style="margin:0 0 10px;">Kelola file PDF dokumen aturan UKMI yang berjalan saat ini (mis. AD/ART, STKO, GBHK) untuk dipreview dan diverifikasi isinya oleh pengunjung di halaman FAQ.</p>
	<form method="post" class="stack-sm" style="margin-bottom:12px;"><?php echo ukmi_csrf_field(); ?>
		<div class="inline-actions" style="align-items:center; gap:10px;">
			<label for="unlock_regulation_docs_code" class="sr-only">Key admin saat ini</label>
			<input type="password" id="unlock_regulation_docs_code" name="unlock_regulation_docs_code" placeholder="Masukkan key admin saat ini untuk membuka mode akses tinggi" style="flex:1; padding:12px 14px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);" autocomplete="current-password">
			<button type="submit" style="max-width:180px;">Buka</button>
		</div>
	</form>

	<div style="<?php echo $regulationDocsUnlocked ? '' : 'opacity:0.6; pointer-events:none;'; ?>" <?php echo $regulationDocsUnlocked ? '' : 'inert'; ?>>
		<form method="post" enctype="multipart/form-data" class="stack-sm" id="regulation-docs-form" style="margin-bottom:14px;"><?php echo ukmi_csrf_field(); ?>
			<div id="regulation-doc-list" class="field-grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap:10px;">
				<div class="regulation-doc-card" style="border:1px solid rgba(148,163,184,0.25); padding:10px; border-radius:10px; background: rgba(255,255,255,0.02);">
					<label style="display:block; font-size:13px; color: var(--muted); margin-bottom:4px;">Nama Dokumen</label>
					<input type="text" name="doc_title[]" required placeholder="Contoh: AD/ART UKMI POLMED" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
					<label style="display:block; font-size:13px; color: var(--muted); margin:8px 0 4px;">Periode / Versi (opsional)</label>
					<input type="text" name="doc_period[]" placeholder="Contoh: Periode 2025/2026" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
					<label style="display:block; font-size:13px; color: var(--muted); margin:8px 0 4px;">Deskripsi Singkat (opsional)</label>
					<input type="text" name="doc_description[]" placeholder="Ringkasan isi atau ketetapan dokumen" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
					<label style="display:block; font-size:13px; color: var(--muted); margin:8px 0 4px;">File PDF (maks. 15 MB)</label>
					<input type="file" name="regulation_pdf[]" accept="application/pdf,.pdf" required style="width:100%; padding:8px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
					<input type="hidden" class="doc-ocr-blocked" value="0">
					<div class="doc-extract-status muted-text" style="font-size:12px; margin-top:6px;"></div>
					<div class="doc-ocr-warning" hidden style="margin-top:8px; padding:10px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background: rgba(245,158,11,0.1); font-size:12.5px;">
						<div style="font-weight:600; color:#fcd34d; margin-bottom:4px;">Dokumen terdeteksi sebagai hasil scan (perlu OCR)</div>
						<p style="margin:0 0 8px; color: var(--text); line-height:1.4;">PDF ini tidak memiliki lapisan teks yang cukup untuk dicek otomatis. Pilih dokumen lain, batalkan, atau salin prompt untuk mengekstrak isi dokumen lewat AI yang mendukung upload file lalu tempelkan hasilnya di bawah.</p>
						<div class="inline-actions" style="gap:6px; flex-wrap:wrap; margin-bottom:8px;">
							<button type="button" class="btn-ocr-repick" style="width:auto; padding:6px 10px; font-size:12px; background: rgba(255,255,255,0.08); color: var(--text); border:1px solid rgba(148,163,184,0.3);">Pilih Dokumen Lain</button>
							<button type="button" class="btn-ocr-cancel btn-danger-outline" style="width:auto; padding:6px 10px; font-size:12px;">Batal</button>
							<button type="button" class="btn-ocr-copy-prompt" style="width:auto; padding:6px 10px; font-size:12px; background: rgba(56,189,248,0.18); color: #bae6fd; border:1px solid rgba(56,189,248,0.45);">Salin Prompt untuk AI</button>
						</div>
						<label style="display:block; font-size:12px; color: #fcd34d; margin-bottom:4px;">Tempel hasil ekstraksi teks dari AI di sini:</label>
						<textarea name="doc_extracted_text[]" class="doc-extracted-text" rows="5" placeholder="Tempelkan seluruh teks hasil ekstraksi AI di sini..." style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.6); color: var(--text); font-size:12px; resize:vertical;"></textarea>
					</div>
					<div style="text-align:right; margin-top:8px;">
						<button type="button" class="remove-regulation-doc-card btn-danger-outline" style="min-width:70px; display:none;">Hapus</button>
					</div>
				</div>
			</div>
			<div class="inline-actions" style="margin-top: 6px;">
				<button type="button" id="add-regulation-doc" style="background: rgba(255,255,255,0.08); color: var(--text); box-shadow: none; border: 1px solid rgba(148,163,184,0.25);">Tambah Dokumen</button>
				<button type="submit" name="save_regulation_docs" value="1">Unggah Semua Dokumen</button>
			</div>
		</form>

		<?php if (empty($regulationDocsList)): ?>
			<p class="muted-text" style="margin:0;">Belum ada dokumen aturan UKMI yang diunggah.</p>
		<?php else: ?>
			<div class="stack-sm">
				<?php foreach ($regulationDocsList as $docItem): ?>
					<?php
					if (!is_array($docItem)) continue;
					$dId = (string) ($docItem['id'] ?? '');
					$dTitle = (string) ($docItem['title'] ?? 'Dokumen');
					$dPeriod = (string) ($docItem['period'] ?? '');
					$dDesc = (string) ($docItem['description'] ?? '');
					$dName = (string) ($docItem['file_name'] ?? ($dId . '.pdf'));
					$dSizeKb = max(1, (int) round(((int) ($docItem['file_size'] ?? 0)) / 1024));
					$dHash = (string) ($docItem['sha256'] ?? '');
					?>
					<div style="display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:10px; padding:10px 12px; border:1px solid rgba(148,163,184,0.22); border-radius:10px; background: rgba(255,255,255,0.02);">
						<div style="min-width:200px; flex:1;">
							<div style="font-weight:600; font-size:14px;">
								<?php echo htmlspecialchars($dTitle, ENT_QUOTES, 'UTF-8'); ?>
								<?php if ($dPeriod !== ''): ?>
									<span class="muted-text" style="font-weight:400; font-size:12px;">· <?php echo htmlspecialchars($dPeriod, ENT_QUOTES, 'UTF-8'); ?></span>
								<?php endif; ?>
							</div>
							<?php if ($dDesc !== ''): ?>
								<div class="muted-text" style="font-size:12px; margin-top:2px;"><?php echo htmlspecialchars($dDesc, ENT_QUOTES, 'UTF-8'); ?></div>
							<?php endif; ?>
							<div class="muted-text" style="font-size:12px; margin-top:4px;">
								<?php echo htmlspecialchars($dName, ENT_QUOTES, 'UTF-8'); ?> (<?php echo $dSizeKb; ?> KB)
								<?php if ($dHash !== ''): ?>
									· SHA-256: <code title="<?php echo htmlspecialchars($dHash, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars(substr($dHash, 0, 16) . '...', ENT_QUOTES, 'UTF-8'); ?></code>
								<?php endif; ?>
							</div>
						</div>
						<div class="inline-actions" style="gap:8px; align-items:center;">
							<a class="button-link btn-secondary" href="/dokumen?id=<?php echo rawurlencode($dId); ?>" target="_blank" rel="noopener" style="width:auto; padding:8px 12px;">Preview</a>
							<form method="post" style="margin:0;" onsubmit="return uiConfirm(event, 'Hapus dokumen aturan ini?');"><?php echo ukmi_csrf_field(); ?>
								<input type="hidden" name="doc_id" value="<?php echo htmlspecialchars($dId, ENT_QUOTES, 'UTF-8'); ?>">
								<button type="submit" name="delete_regulation_doc" value="1" class="btn-danger-outline" style="min-width:70px;">Hapus</button>
							</form>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div>
<script>
(function () {
	const form = document.getElementById('regulation-docs-form');
	const list = document.getElementById('regulation-doc-list');
	const addBtn = document.getElementById('add-regulation-doc');
	if (!form || !list || !addBtn) return;

	const AI_OCR_PROMPT = 'Ekstrak seluruh isi teks dari dokumen PDF yang saya lampirkan secara utuh, presisi, dan apa adanya. Pertahankan urutan halaman, bab, pasal, ayat, dan paragraf. Jangan meringkas, jangan mengubah kata, dan jangan menambahkan komentar pembuka atau penutup.';

	let pdfJsPromise = null;
	const loadPdfJs = () => {
		if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
		if (pdfJsPromise) return pdfJsPromise;
		pdfJsPromise = new Promise((resolve, reject) => {
			const script = document.createElement('script');
			script.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
			script.onload = () => {
				if (window.pdfjsLib) {
					window.pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
					resolve(window.pdfjsLib);
				} else {
					reject(new Error('pdf.js gagal dimuat'));
				}
			};
			script.onerror = () => reject(new Error('Gagal memuat pdf.js'));
			document.head.appendChild(script);
		});
		return pdfJsPromise;
	};

	const extractPdfText = async (file) => {
		const pdfjsLib = await loadPdfJs();
		const buf = await file.arrayBuffer();
		const pdf = await pdfjsLib.getDocument({ data: buf }).promise;
		const pages = [];
		for (let p = 1; p <= pdf.numPages; p++) {
			const page = await pdf.getPage(p);
			const content = await page.getTextContent();
			const pageText = content.items.map((item) => item.str || '').join(' ').replace(/\s+/g, ' ').trim();
			if (pageText) pages.push(pageText);
		}
		return {
			numPages: pdf.numPages,
			text: pages.join('\n'),
		};
	};

	const bindCard = (card) => {
		const fileInput = card.querySelector('input[name="regulation_pdf[]"]');
		const statusEl = card.querySelector('.doc-extract-status');
		const ocrBox = card.querySelector('.doc-ocr-warning');
		const ocrFlag = card.querySelector('.doc-ocr-blocked');
		const textArea = card.querySelector('.doc-extracted-text');
		const repickBtn = card.querySelector('.btn-ocr-repick');
		const cancelBtn = card.querySelector('.btn-ocr-cancel');
		const copyPromptBtn = card.querySelector('.btn-ocr-copy-prompt');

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
			fileInput.addEventListener('change', async () => {
				const file = fileInput.files && fileInput.files[0];
				if (!file) return;
				if (statusEl) statusEl.textContent = 'Mengekstrak teks PDF...';
				if (ocrBox) ocrBox.hidden = true;
				if (ocrFlag) ocrFlag.value = '0';
				if (textArea) textArea.value = '';

				try {
					const res = await extractPdfText(file);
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
			});
		}
	};

	const cardTemplate = () => `
		<div class="regulation-doc-card" style="border:1px solid rgba(148,163,184,0.25); padding:10px; border-radius:10px; background: rgba(255,255,255,0.02);">
			<label style="display:block; font-size:13px; color: var(--muted); margin-bottom:4px;">Nama Dokumen</label>
			<input type="text" name="doc_title[]" required placeholder="Contoh: STKO / GBHK UKMI POLMED" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
			<label style="display:block; font-size:13px; color: var(--muted); margin:8px 0 4px;">Periode / Versi (opsional)</label>
			<input type="text" name="doc_period[]" placeholder="Contoh: Periode 2025/2026" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
			<label style="display:block; font-size:13px; color: var(--muted); margin:8px 0 4px;">Deskripsi Singkat (opsional)</label>
			<input type="text" name="doc_description[]" placeholder="Ringkasan isi atau ketetapan dokumen" style="width:100%; padding:10px 12px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
			<label style="display:block; font-size:13px; color: var(--muted); margin:8px 0 4px;">File PDF (maks. 15 MB)</label>
			<input type="file" name="regulation_pdf[]" accept="application/pdf,.pdf" required style="width:100%; padding:8px; border-radius:10px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.4); color: var(--text);">
			<input type="hidden" class="doc-ocr-blocked" value="0">
			<div class="doc-extract-status muted-text" style="font-size:12px; margin-top:6px;"></div>
			<div class="doc-ocr-warning" hidden style="margin-top:8px; padding:10px; border-radius:10px; border:1px solid rgba(245,158,11,0.45); background: rgba(245,158,11,0.1); font-size:12.5px;">
				<div style="font-weight:600; color:#fcd34d; margin-bottom:4px;">Dokumen terdeteksi sebagai hasil scan (perlu OCR)</div>
				<p style="margin:0 0 8px; color: var(--text); line-height:1.4;">PDF ini tidak memiliki lapisan teks yang cukup untuk dicek otomatis. Pilih dokumen lain, batalkan, atau salin prompt untuk mengekstrak isi dokumen lewat AI yang mendukung upload file lalu tempelkan hasilnya di bawah.</p>
				<div class="inline-actions" style="gap:6px; flex-wrap:wrap; margin-bottom:8px;">
					<button type="button" class="btn-ocr-repick" style="width:auto; padding:6px 10px; font-size:12px; background: rgba(255,255,255,0.08); color: var(--text); border:1px solid rgba(148,163,184,0.3);">Pilih Dokumen Lain</button>
					<button type="button" class="btn-ocr-cancel btn-danger-outline" style="width:auto; padding:6px 10px; font-size:12px;">Batal</button>
					<button type="button" class="btn-ocr-copy-prompt" style="width:auto; padding:6px 10px; font-size:12px; background: rgba(56,189,248,0.18); color: #bae6fd; border:1px solid rgba(56,189,248,0.45);">Salin Prompt untuk AI</button>
				</div>
				<label style="display:block; font-size:12px; color: #fcd34d; margin-bottom:4px;">Tempel hasil ekstraksi teks dari AI di sini:</label>
				<textarea name="doc_extracted_text[]" class="doc-extracted-text" rows="5" placeholder="Tempelkan seluruh teks hasil ekstraksi AI di sini..." style="width:100%; padding:8px 10px; border-radius:8px; border:1px solid rgba(148,163,184,0.3); background: rgba(15,23,42,0.6); color: var(--text); font-size:12px; resize:vertical;"></textarea>
			</div>
			<div style="text-align:right; margin-top:8px;">
				<button type="button" class="remove-regulation-doc-card btn-danger-outline" style="min-width:70px;">Hapus</button>
			</div>
		</div>`;

	const syncState = () => {
		const cards = list.querySelectorAll('.regulation-doc-card');
		cards.forEach((card) => {
			const rm = card.querySelector('.remove-regulation-doc-card');
			if (rm) {
				rm.style.display = cards.length > 1 ? '' : 'none';
				rm.onclick = () => {
					if (list.children.length > 1) {
						card.remove();
						syncState();
					}
				};
			}
		});
		addBtn.disabled = cards.length >= 20;
		addBtn.title = addBtn.disabled ? 'Maksimal 20 dokumen sekaligus' : '';
	};

	list.querySelectorAll('.regulation-doc-card').forEach(bindCard);

	addBtn.addEventListener('click', () => {
		if (list.children.length >= 20) return;
		const wrapper = document.createElement('div');
		wrapper.innerHTML = cardTemplate();
		const newCard = wrapper.firstElementChild;
		list.appendChild(newCard);
		bindCard(newCard);
		syncState();
	});

	form.addEventListener('submit', (e) => {
		const cards = Array.from(list.querySelectorAll('.regulation-doc-card'));
		for (const card of cards) {
			const blocked = card.querySelector('.doc-ocr-blocked')?.value === '1';
			const textVal = (card.querySelector('.doc-extracted-text')?.value || '').trim();
			if (blocked && textVal.length < 20) {
				e.preventDefault();
				if (window.ukmiNotify) {
					window.ukmiNotify('Ada dokumen scan (OCR) yang belum ditempelkan hasil ekstraksi teksnya.', 'danger');
				}
				return;
			}
		}
	});

	syncState();
})();
</script>
