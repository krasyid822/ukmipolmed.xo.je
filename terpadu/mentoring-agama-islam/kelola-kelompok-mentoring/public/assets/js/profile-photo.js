/**
 * profile-photo.js — Live Preview, Kompresi Persegi & Validasi Foto Selfie
 *
 * - Menampilkan pratinjau langsung sebelum upload.
 * - Memotong gambar menjadi persegi (1:1) 512x512 dan mengompres ke AVIF
 *   (dengan kompresi adaptif ke ukuran minimal optimal + fallback WebP/JPEG).
 * - Memeriksa keberadaan wajah (FaceDetector API) bila peramban mendukung.
 */

class ProfilePhotoPicker {
    constructor(inputElement, previewElement, infoElement, options = {}) {
        this.input = inputElement;
        this.preview = previewElement;
        this.info = infoElement;
        this.size = options.size || 512;
        this.quality = options.quality || 0.80;
        this.targetBytes = options.targetBytes || 40 * 1024;
        this.requireFace = options.requireFace !== false;
        this.crop = options.crop === 'contain' ? 'contain' : 'cover';
        this.maxBytes = options.maxBytes || 8 * 1024 * 1024;
        this.allowClipboard = Boolean(options.allowClipboard);
        this._isInternalChange = false;
        this._processToken = 0;
        this._processStartMs = 0;
        this._confirmingCancel = false;

        if (!this.input) return;

        this.input.addEventListener('change', (e) => {
            if (this._isInternalChange) return;
            const file = e.target.files && e.target.files[0];
            if (!file) {
                this.reset();
                return;
            }
            this.handleFile(file);
        });

        if (this.allowClipboard) {
            this.initClipboardSupport();
        }
    }

    initClipboardSupport() {
        const bar = document.createElement('div');
        bar.className = 'photo-clipboard-bar';

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'photo-clipboard-btn';
        btn.textContent = '📋 Tempel Foto dari Clipboard';

        const hint = document.createElement('span');
        hint.className = 'photo-clipboard-hint';
        hint.textContent = 'atau tekan Ctrl+V / Cmd+V';

        bar.appendChild(btn);
        bar.appendChild(hint);
        this.input.insertAdjacentElement('afterend', bar);

        btn.addEventListener('click', async () => {
            if (!navigator.clipboard || typeof navigator.clipboard.read !== 'function') {
                this.setStatus('Peramban tidak mendukung tombol tempel. Gunakan shortcut <b>Ctrl+V / Cmd+V</b> di halaman ini.', '#fbbf24');
                return;
            }
            try {
                const items = await navigator.clipboard.read();
                for (const item of items) {
                    const imgType = item.types.find((t) => t.startsWith('image/'));
                    if (imgType) {
                        const blob = await item.getType(imgType);
                        const file = new File([blob], 'clipboard-image.png', {
                            type: imgType,
                            lastModified: Date.now()
                        });
                        await this.handleFile(file);
                        return;
                    }
                }
                this.setStatus('✕ Tidak ada gambar di clipboard.', '#f87171');
            } catch (err) {
                this.setStatus('Tidak ada gambar di clipboard atau izin ditolak. Anda juga bisa langsung menekan <b>Ctrl+V / Cmd+V</b> di halaman ini.', '#fbbf24');
            }
        });

        document.addEventListener('paste', (e) => {
            const clipboardData = e.clipboardData;
            if (!clipboardData) return;

            let imageFile = null;
            if (clipboardData.items) {
                for (const item of clipboardData.items) {
                    if (item.type && item.type.startsWith('image/')) {
                        imageFile = item.getAsFile();
                        break;
                    }
                }
            } else if (clipboardData.files) {
                for (const f of clipboardData.files) {
                    if (f.type && f.type.startsWith('image/')) {
                        imageFile = f;
                        break;
                    }
                }
            }

            if (imageFile) {
                e.preventDefault();
                this.handleFile(imageFile);
            }
        });
    }

    reset() {
        this.setProcessingState(false);
        if (this.preview) {
            this.preview.replaceChildren();
            this.preview.style.display = 'none';
        }
    }

    formatEta(seconds) {
        if (!Number.isFinite(seconds) || seconds < 0) return '';
        if (seconds < 10) return `~${seconds.toFixed(1)} dtk`;
        if (seconds < 60) return `~${Math.round(seconds)} dtk`;
        const mins = Math.floor(seconds / 60);
        const secs = Math.round(seconds % 60);
        return `~${mins} mnt ${secs} dtk`;
    }

    setProcessingState(isProcessing, percent = 0, label = '', etaSeconds = null) {
        const pct = Math.max(0, Math.min(100, Math.round(percent)));
        if (isProcessing) {
            if (this._processStartMs === 0) {
                this._processStartMs = performance.now();
            }
        } else {
            this._processStartMs = 0;
        }

        let computedEta = etaSeconds;
        if (isProcessing && computedEta === null && pct > 5 && pct < 100 && this._processStartMs > 0) {
            const elapsedSec = (performance.now() - this._processStartMs) / 1000;
            computedEta = (elapsedSec / pct) * (100 - pct);
        }
        const etaText = (isProcessing && pct < 100 && computedEta !== null) ? this.formatEta(computedEta) : '';
        const pctDisplay = etaText ? `${pct}% • Sisa ${etaText}` : `${pct}%`;
        const form = this.input ? this.input.closest('form') : null;
        if (form) {
            form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((btn) => {
                if (isProcessing) {
                    if (btn.dataset.origText === undefined) {
                        btn.dataset.origText = btn.tagName === 'INPUT' ? btn.value : btn.textContent;
                    }
                    btn.disabled = true;
                    const text = `Memproses foto... ${pct}%`;
                    if (btn.tagName === 'INPUT') btn.value = text;
                    else btn.textContent = text;
                } else if (btn.dataset.origText !== undefined) {
                    btn.disabled = false;
                    if (btn.tagName === 'INPUT') btn.value = btn.dataset.origText;
                    else btn.textContent = btn.dataset.origText;
                    delete btn.dataset.origText;
                }
            });
        }

        if (isProcessing && this.info) {
            const safeLabel = String(label || 'Memproses foto...');
            let root = this.info.querySelector('[data-media-progress-root]');
            if (!root) {
                this.info.innerHTML =
                    `<div data-media-progress-root style="margin-top:4px;">` +
                    `<div style="display:flex;justify-content:space-between;align-items:center;gap:8px;font-size:0.8rem;color:#38bdf8;font-weight:600;margin-bottom:4px;">` +
                    `<span data-progress-label></span>` +
                    `<span style="display:inline-flex;align-items:center;gap:8px;">` +
                    `<span data-progress-pct></span>` +
                    `<button type="button" data-cancel-media title="Batalkan &amp; kosongkan file" aria-label="Batalkan proses" ` +
                    `style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;border-radius:999px;border:1px solid rgba(248,113,113,0.45);background:rgba(248,113,113,0.15);color:#fca5a5;font-size:0.72rem;line-height:1;cursor:pointer;padding:0;">✕</button>` +
                    `</span></div>` +
                    `<div style="width:100%;height:6px;background:rgba(148,163,184,0.2);border-radius:999px;overflow:hidden;">` +
                    `<div data-progress-bar style="width:0%;height:100%;background:linear-gradient(90deg,#0284c7,#38bdf8);transition:width 120ms ease;"></div>` +
                    `</div></div>`;
                root = this.info.querySelector('[data-media-progress-root]');
                const cancelBtn = root ? root.querySelector('[data-cancel-media]') : null;
                if (cancelBtn) {
                    cancelBtn.addEventListener('click', () => this.requestCancelProcessing());
                }
            }
            if (root) {
                const labelEl = root.querySelector('[data-progress-label]');
                const pctEl = root.querySelector('[data-progress-pct]');
                const barEl = root.querySelector('[data-progress-bar]');
                if (labelEl) labelEl.textContent = safeLabel;
                if (pctEl) pctEl.textContent = pctDisplay;
                if (barEl) barEl.style.width = `${pct}%`;
            }
        }
    }

    async requestCancelProcessing() {
        if (this._confirmingCancel) return;
        this._confirmingCancel = true;
        try {
            if (window.Modal && typeof window.Modal.confirm === 'function') {
                const ok = await window.Modal.confirm(
                    'Yakin ingin menghentikan proses optimasi foto dan mengosongkan file yang dipilih?',
                    'Batalkan Proses?'
                );
                if (!ok) return;
            }
            this.cancelProcessing();
        } finally {
            this._confirmingCancel = false;
        }
    }

    cancelProcessing() {
        this._processToken += 1;
        this.reset();
        if (this.input) {
            this.input.value = '';
        }
        this.setStatus('<span style="color:#94a3b8;">Proses dibatalkan. File dikosongkan.</span>', '');
    }

    setStatus(html, color) {
        if (!this.info) return;
        this.info.innerHTML = html;
        this.info.style.color = color || '';
    }

    reject(message) {
        this.setProcessingState(false);
        this.reset();
        this.setStatus('✕ ' + message, '#f87171');
        this.input.value = '';
    }

    async handleFile(file) {
        if (!file.type.startsWith('image/')) {
            this.reject('Berkas harus berupa gambar (JPG/PNG/WEBP).');
            return;
        }

        const token = ++this._processToken;
        this.setProcessingState(true, 5, 'Membaca foto...');

        let bitmap;
        try {
            bitmap = await createImageBitmap(file);
        } catch (err) {
            if (token !== this._processToken) return;
            this.reject('Foto tidak dapat dibaca. Coba file lain.');
            return;
        }
        if (token !== this._processToken) {
            if (typeof bitmap.close === 'function') bitmap.close();
            return;
        }

        this.setProcessingState(true, 20, 'Memuat gambar...');

        // Pemeriksaan wajah (opsional, hanya jika peramban mendukung)
        let faceNote = '';
        if (this.requireFace && 'FaceDetector' in window) {
            this.setProcessingState(true, 35, 'Mendeteksi wajah...');
            try {
                const detector = new FaceDetector({ fastMode: true, maxDetectedFaces: 3 });
                const faces = await detector.detect(bitmap);
                if (token !== this._processToken) {
                    if (typeof bitmap.close === 'function') bitmap.close();
                    return;
                }
                if (!faces || faces.length === 0) {
                    if (typeof bitmap.close === 'function') bitmap.close();
                    this.reject('Wajah tidak terdeteksi. Unggah foto selfie yang memperlihatkan wajah dengan jelas.');
                    return;
                }
                faceNote = ` • Wajah terdeteksi: ${faces.length}`;
            } catch (err) {
                if (token !== this._processToken) {
                    if (typeof bitmap.close === 'function') bitmap.close();
                    return;
                }
                // Abaikan kegagalan deteksi, tetap lanjutkan upload
            }
        }

        this.setProcessingState(true, 50, `Memotong & mengubah ukuran ${this.size}×${this.size}...`);
        const origSizeKB = (file.size / 1024).toFixed(1);

        const canvas = document.createElement('canvas');
        canvas.width = this.size;
        canvas.height = this.size;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#ffffff';
        ctx.fillRect(0, 0, this.size, this.size);

        if (this.crop === 'contain') {
            // Logo: seluruh bagian gambar ditampilkan (tidak terpotong)
            const scale = Math.min(this.size / bitmap.width, this.size / bitmap.height);
            const w = Math.max(1, Math.round(bitmap.width * scale));
            const h = Math.max(1, Math.round(bitmap.height * scale));
            ctx.drawImage(bitmap, Math.floor((this.size - w) / 2), Math.floor((this.size - h) / 2), w, h);
        } else {
            // Foto selfie: potong persegi di tengah
            const side = Math.min(bitmap.width, bitmap.height);
            const sx = Math.floor((bitmap.width - side) / 2);
            const sy = Math.floor((bitmap.height - side) / 2);
            ctx.drawImage(bitmap, sx, sy, side, side, 0, 0, this.size, this.size);
        }

        this.setProcessingState(true, 65, 'Mengompres ke AVIF...');
        canvas.toBlob(async (initialBlob) => {
            if (typeof bitmap.close === 'function') {
                bitmap.close();
            }
            if (token !== this._processToken) return;

            const blob = await this.encodeOptimalBlob(canvas, initialBlob, (pct, lbl) => {
                if (token !== this._processToken) return;
                this.setProcessingState(true, pct, lbl);
            });
            if (token !== this._processToken) return;
            if (!blob) {
                this.reject('Gagal mengompres foto.');
                return;
            }
            if (blob.size > this.maxBytes) {
                this.reject('Ukuran foto hasil kompresi melebihi batas maksimal 8 MB.');
                return;
            }

            this.setProcessingState(true, 100, 'Optimasi selesai!');
            this.setProcessingState(false);

            const ext = blob.type === 'image/avif' ? 'avif' : (blob.type === 'image/webp' ? 'webp' : 'jpg');
            const formatLabel = ext.toUpperCase();
            const compSizeKB = (blob.size / 1024).toFixed(1);
            const compFile = new File([blob], `foto-profil.${ext}`, {
                type: blob.type || 'image/jpeg',
                lastModified: Date.now()
            });

            const dt = new DataTransfer();
            dt.items.add(compFile);
            this.input.files = dt.files;
            this._isInternalChange = true;
            this.input.dispatchEvent(new Event('change', { bubbles: true }));
            this._isInternalChange = false;

            if (this.preview) {
                this.preview.replaceChildren();
                const img = document.createElement('img');
                img.src = URL.createObjectURL(blob);
                img.alt = 'Pratinjau foto profil';
                this.preview.appendChild(img);
                this.preview.style.display = 'block';
            }

            this.setStatus(
                `<span style="color:#34d399;font-weight:600;">✓ Foto siap diunggah (${formatLabel}) • 100%:</span> ` +
                `${origSizeKB} KB → <b>${compSizeKB} KB</b> (${this.size}×${this.size}px)${faceNote}`,
                ''
            );
        }, 'image/avif', 0.55);
    }

    canvasToBlob(canvas, mime, quality) {
        return new Promise((resolve) => {
            canvas.toBlob((blob) => resolve(blob), mime, quality);
        });
    }

    async encodeOptimalBlob(canvas, firstAvifBlob = null, onProgress = null) {
        const target = this.targetBytes;
        const avifQualities = [0.55, 0.48, 0.42, 0.36];
        let bestAvif = null;

        if (firstAvifBlob && firstAvifBlob.type === 'image/avif') {
            bestAvif = firstAvifBlob;
            if (bestAvif.size <= target) {
                return bestAvif;
            }
            for (let i = 1; i < avifQualities.length; i++) {
                if (onProgress) onProgress(65 + i * 8, 'Mengoptimalkan ukuran AVIF...');
                const candidate = await this.canvasToBlob(canvas, 'image/avif', avifQualities[i]);
                if (!candidate || candidate.type !== 'image/avif') break;
                if (!bestAvif || candidate.size < bestAvif.size) {
                    bestAvif = candidate;
                }
                if (candidate.size <= target) {
                    return candidate;
                }
            }
            return bestAvif;
        }

        const webpQualities = [0.72, 0.62, 0.52, 0.44];
        let bestWebp = null;
        for (let i = 0; i < webpQualities.length; i++) {
            if (onProgress) onProgress(68 + i * 6, 'Mengompres ke WebP...');
            const candidate = await this.canvasToBlob(canvas, 'image/webp', webpQualities[i]);
            if (!candidate || candidate.type !== 'image/webp') break;
            if (!bestWebp || candidate.size < bestWebp.size) {
                bestWebp = candidate;
            }
            if (candidate.size <= target) {
                return candidate;
            }
        }
        if (bestWebp) {
            return bestWebp;
        }

        if (onProgress) onProgress(92, 'Mengompres ke JPEG...');
        return this.canvasToBlob(canvas, 'image/jpeg', 0.75);
    }
}

function initProfilePhotoPickers() {
    document.querySelectorAll('[data-profile-photo]').forEach((input) => {
        const preview = document.getElementById(input.dataset.preview || '');
        const info = document.getElementById(input.dataset.info || '');
        new ProfilePhotoPicker(input, preview, info, {
            requireFace: input.dataset.requireFace !== 'false',
            crop: input.dataset.crop === 'contain' ? 'contain' : 'cover',
            allowClipboard: input.dataset.allowClipboard === 'true'
        });
    });
}

document.addEventListener('DOMContentLoaded', initProfilePhotoPickers);
