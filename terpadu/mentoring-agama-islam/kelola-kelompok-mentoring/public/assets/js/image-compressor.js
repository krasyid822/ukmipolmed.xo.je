/**
 * image-compressor.js — Client-Side Image & Video Compression & Live Preview
 * - Gambar: kompres via Canvas API (max width 1280px, WebP 0.78 / fallback JPEG 0.80)
 * - Video: ekstrak poster JPEG ke #dokumentasiPosterB64 + kompres via Canvas + MediaRecorder (max 480p, 18fps, 140-380kbps)
 */

class ClientImageCompressor {
    constructor(inputElement, previewContainer, infoElement) {
        this.input = inputElement;
        this.previewContainer = previewContainer;
        this.infoElement = infoElement;
        this.posterInput = document.getElementById('dokumentasiPosterB64');
        this.maxVideoBytes = 15 * 1024 * 1024;
        this._processToken = 0;
        this._activeReader = null;
        this._cancelActiveVideo = null;
        this._processStartMs = 0;
        this._confirmingCancel = false;
        this.bindEvents();
    }

    bindEvents() {
        if (!this.input) return;

        this.input.addEventListener('change', (e) => {
            const file = e.target.files && e.target.files[0];
            if (!file) return;

            if (file.type && file.type.startsWith('video/')) {
                this.processVideo(file);
            } else {
                this.processImage(file);
            }
        });
    }

    setPosterValue(val) {
        if (!this.posterInput) {
            this.posterInput = document.getElementById('dokumentasiPosterB64');
        }
        if (this.posterInput) {
            this.posterInput.value = val || '';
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
                    const text = `Memproses media... ${pct}%`;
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

        if (isProcessing && this.infoElement) {
            const safeLabel = String(label || 'Memproses media...');
            let root = this.infoElement.querySelector('[data-media-progress-root]');
            if (!root) {
                this.infoElement.innerHTML =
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
                root = this.infoElement.querySelector('[data-media-progress-root]');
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
                    'Yakin ingin menghentikan proses optimasi media dan mengosongkan file yang dipilih?',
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
        if (this._activeReader) {
            try { this._activeReader.abort(); } catch (e) {}
            this._activeReader = null;
        }
        if (this._cancelActiveVideo) {
            try { this._cancelActiveVideo(); } catch (e) {}
            this._cancelActiveVideo = null;
        }
        this.setProcessingState(false);
        this.setPosterValue('');
        if (this.input) {
            this.input.value = '';
        }
        if (this.previewContainer) {
            this.previewContainer.replaceChildren();
            this.previewContainer.style.display = 'none';
        }
        if (this.infoElement) {
            this.infoElement.innerHTML = '<span style="color:#94a3b8;">Proses dibatalkan. File dikosongkan.</span>';
        }
    }

    showError(msg) {
        this.setProcessingState(false);
        if (window.Modal && typeof window.Modal.error === 'function') {
            window.Modal.error(msg, 'Media Tidak Valid');
        }
        if (this.infoElement) {
            this.infoElement.replaceChildren();
            const span = document.createElement('span');
            span.style.color = '#f87171';
            span.style.fontWeight = '600';
            span.textContent = '\u2717 ' + String(msg || '');
            this.infoElement.appendChild(span);
        }
        if (this.previewContainer) {
            this.previewContainer.replaceChildren();
            this.previewContainer.style.display = 'none';
        }
        this.setPosterValue('');
        if (this.input) {
            this.input.value = '';
        }
    }

    renderPreviewMedia(url, isVideo, posterUrl = '') {
        if (!this.previewContainer) return;
        this.previewContainer.replaceChildren();
        if (isVideo) {
            const videoEl = document.createElement('video');
            videoEl.src = url;
            videoEl.controls = true;
            videoEl.muted = true;
            videoEl.playsInline = true;
            if (posterUrl) videoEl.poster = posterUrl;
            videoEl.style.width = '100%';
            videoEl.style.maxHeight = '320px';
            videoEl.style.borderRadius = '10px';
            this.previewContainer.appendChild(videoEl);
        } else {
            const previewImg = document.createElement('img');
            previewImg.src = url;
            previewImg.style.width = '100%';
            previewImg.style.maxHeight = '300px';
            previewImg.style.objectFit = 'cover';
            previewImg.style.borderRadius = '10px';
            this.previewContainer.appendChild(previewImg);
        }
        this.previewContainer.style.display = 'block';
    }

    processImage(file) {
        const token = ++this._processToken;
        this.setPosterValue('');
        this.setProcessingState(true, 5, 'Membaca foto...');
        const origSizeKB = (file.size / 1024).toFixed(1);
        const reader = new FileReader();
        this._activeReader = reader;

        reader.onerror = () => {
            this._activeReader = null;
            if (token !== this._processToken) return;
            this.showError('File gambar gagal dibaca.');
        };

        reader.onload = (event) => {
            this._activeReader = null;
            if (token !== this._processToken) return;
            this.setProcessingState(true, 25, 'Memuat gambar...');
            const img = new Image();
            img.onload = () => {
                if (token !== this._processToken) return;
                this.setProcessingState(true, 55, 'Mengubah ukuran foto...');
                const maxWidth = 1280;
                let width = img.width;
                let height = img.height;

                if (width > maxWidth) {
                    height = Math.round((height * maxWidth) / width);
                    width = maxWidth;
                }

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;

                const ctx = canvas.getContext('2d');
                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, width, height);
                ctx.drawImage(img, 0, 0, width, height);

                const finalizeBlob = (blob, mime, ext) => {
                    if (token !== this._processToken) return;
                    if (!blob) {
                        this.showError('Gagal mengompres foto.');
                        return;
                    }
                    this.setProcessingState(true, 100, 'Optimasi selesai!');
                    this.setProcessingState(false);

                    const compSizeKB = (blob.size / 1024).toFixed(1);
                    const compFile = new File([blob], file.name.replace(/\.[^/.]+$/, ext), {
                        type: mime,
                        lastModified: Date.now()
                    });

                    const useOriginal = file.size > 0 && blob.size >= file.size && /^image\/(jpeg|jpg|png|webp)$/i.test(file.type || '');
                    const finalFile = useOriginal ? file : compFile;

                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(finalFile);
                    this.input.files = dataTransfer.files;
                    this.input.dispatchEvent(new CustomEvent('mai:media-processed', {
                        detail: { kind: 'image', file: finalFile }
                    }));

                    this.renderPreviewMedia(URL.createObjectURL(finalFile), false);

                    if (this.infoElement) {
                        if (useOriginal) {
                            this.infoElement.innerHTML = `
                                <span style="color:#10b981; font-weight:600;">&#10003; File asli sudah optimal &bull; 100%:</span> 
                                Ukuran tetap <b>${origSizeKB} KB</b> (${width}x${height}px)
                            `;
                        } else {
                            this.infoElement.innerHTML = `
                                <span style="color:#10b981; font-weight:600;">&#10003; Foto berhasil dioptimasi &bull; 100%:</span> 
                                Ukuran awal: <b>${origSizeKB} KB</b> &rarr; Terkompresi: <b>${compSizeKB} KB</b> (${width}x${height}px)
                            `;
                        }
                    }
                };

                this.setProcessingState(true, 80, 'Mengompres foto...');
                canvas.toBlob((blob) => {
                    if (blob) {
                        finalizeBlob(blob, 'image/webp', '.webp');
                    } else {
                        canvas.toBlob((jpgBlob) => {
                            finalizeBlob(jpgBlob, 'image/jpeg', '.jpg');
                        }, 'image/jpeg', 0.80);
                    }
                }, 'image/webp', 0.78);
            };
            img.onerror = () => {
                this.showError('File gambar tidak dapat dibaca. Pilih gambar lain.');
            };
            img.src = event.target.result;
        };

        reader.readAsDataURL(file);
    }

    async processVideo(file) {
        const token = ++this._processToken;
        const origSizeMB = (file.size / (1024 * 1024)).toFixed(2);
        this.setProcessingState(true, 5, `Membaca metadata video (${origSizeMB} MB)...`);

        const objectUrl = URL.createObjectURL(file);
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.style.cssText = 'position:fixed;left:0;top:0;width:320px;height:180px;opacity:0.01;pointer-events:none;z-index:-1;';
        video.src = objectUrl;
        if (document.body) {
            document.body.appendChild(video);
        }

        const nameMatch = (file.name || '').toLowerCase().match(/\.([a-z0-9]+)$/);
        const ext = nameMatch ? nameMatch[1] : '';
        const mimeLower = (file.type || '').toLowerCase();
        const isNativeFriendly = ext === 'mp4' || ext === 'webm' || mimeLower === 'video/mp4' || mimeLower === 'video/webm';

        try {
            let duration = 1;
            let posterDataUrl = '';
            let metadataOk = false;
            try {
                await new Promise((resolve, reject) => {
                    video.onloadedmetadata = () => resolve();
                    video.onerror = () => reject(new Error('Format video tidak didukung oleh browser.'));
                });
                metadataOk = true;
            } catch (metaErr) {
                if (isNativeFriendly) {
                    throw metaErr;
                }
            }
            if (token !== this._processToken) {
                return;
            }

            if (metadataOk) {
                duration = Number.isFinite(video.duration) && video.duration > 0 ? video.duration : 1;
                // Pastikan frame sudah ter-decode, lalu cari frame yang tidak gelap/hitam.
                const waitFrame = async () => {
                    if (video.readyState < 2) {
                        await new Promise((resolve) => {
                            const done = () => { video.removeEventListener('loadeddata', done); resolve(); };
                            video.addEventListener('loadeddata', done);
                            setTimeout(done, 1500);
                        });
                    }
                    // Paksa decoder menyajikan frame nyata (seek saja kadang menghasilkan frame kosong).
                    try {
                        const pp = video.play();
                        if (pp && typeof pp.then === 'function') await pp.catch(() => {});
                        await new Promise((resolve) => {
                            if (typeof video.requestVideoFrameCallback === 'function') {
                                video.requestVideoFrameCallback(() => resolve());
                            }
                            setTimeout(resolve, 350);
                        });
                        video.pause();
                    } catch (e) {}
                    if (typeof video.requestVideoFrameCallback === 'function') {
                        await new Promise((resolve) => {
                            video.requestVideoFrameCallback(() => resolve());
                            setTimeout(resolve, 400);
                        });
                    }
                };
                const seekTo = (t) => new Promise((resolve) => {
                    let finished = false;
                    const done = () => {
                        if (finished) return;
                        finished = true;
                        video.removeEventListener('seeked', done);
                        resolve();
                    };
                    video.addEventListener('seeked', done);
                    try { video.currentTime = t; } catch (e) { done(); }
                    setTimeout(done, 1500);
                });
                this.setProcessingState(true, 18, 'Mengekstrak poster video...');
                let pW = video.videoWidth || 640;
                let pH = video.videoHeight || 360;
                if (pW > 1280) {
                    pH = Math.round((pH * 1280) / pW);
                    pW = 1280;
                }
                const posterCanvas = document.createElement('canvas');
                posterCanvas.width = pW;
                posterCanvas.height = pH;
                const pCtx = posterCanvas.getContext('2d', { willReadFrequently: true });
                const frameBrightness = () => {
                    try {
                        const sw = 32, sh = 32;
                        const tmp = document.createElement('canvas');
                        tmp.width = sw; tmp.height = sh;
                        const tctx = tmp.getContext('2d', { willReadFrequently: true });
                        tctx.drawImage(posterCanvas, 0, 0, sw, sh);
                        const d = tctx.getImageData(0, 0, sw, sh).data;
                        let sum = 0;
                        for (let i = 0; i < d.length; i += 4) sum += (d[i] + d[i + 1] + d[i + 2]) / 3;
                        return sum / (sw * sh);
                    } catch (e) {
                        return 255;
                    }
                };
                const fractions = [0.1, 0.25, 0.4, 0.55, 0.7, 0.85];
                let bestBright = -1;
                for (const f of fractions) {
                    await seekTo(Math.min(Math.max(duration * f, 0.1), Math.max(duration - 0.1, 0)));
                    await waitFrame();
                    pCtx.drawImage(video, 0, 0, pW, pH);
                    const br = frameBrightness();
                    if (br > bestBright) {
                        bestBright = br;
                        posterDataUrl = posterCanvas.toDataURL('image/jpeg', 0.78);
                    }
                    if (br >= 25) break;
                }
                this.setPosterValue(posterDataUrl);
            }

            let usedLabel = '';
            let compressedBlob = null;
            let lastErrMsg = '';

            if (isNativeFriendly && metadataOk) {
                // Kompresi video via MediaRecorder (WebM VP9 -> WebM AV1 -> WebM VP8 -> WebM)
                const codecCandidates = [
                    { mime: 'video/webm;codecs=vp9', label: 'WebM VP9' },
                    { mime: 'video/webm;codecs=av01.0.04M.08', label: 'WebM AV1' },
                    { mime: 'video/webm;codecs=av01', label: 'WebM AV1' },
                    { mime: 'video/webm;codecs=vp8', label: 'WebM VP8' },
                    { mime: 'video/webm', label: 'WebM' }
                ];
                const pickedCodec = codecCandidates.find(
                    (c) => typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(c.mime)
                ) || null;

                if (pickedCodec && typeof HTMLCanvasElement.prototype.captureStream === 'function') {
                    // Bitrate adaptif agar hasil kompresi optimal & aman di bawah batas 15 MB
                    const origBitrate = (file.size * 8) / Math.max(1, duration);
                    const maxBudgetBitrate = ((this.maxVideoBytes * 0.85) * 8) / Math.max(1, duration);
                    const targetBitrate = Math.round(Math.max(140000, Math.min(380000, origBitrate * 0.45, maxBudgetBitrate)));

                    usedLabel = pickedCodec.label;
                    this.setProcessingState(true, 25, `Mengompres video (${usedLabel})...`, duration);
                    try {
                        compressedBlob = await this.compressVideoWithRecorder(video, pickedCodec.mime, (ratio, etaSec) => {
                            if (token !== this._processToken) return;
                            const pct = 25 + Math.round(Math.max(0, Math.min(1, ratio)) * 67);
                            this.setProcessingState(true, pct, `Mengompres video (${usedLabel})...`, etaSec);
                        }, targetBitrate);
                    } catch (primaryErr) {
                        lastErrMsg = primaryErr && primaryErr.message ? primaryErr.message : '';
                        compressedBlob = null;
                    }
                    if (token !== this._processToken) {
                        return;
                    }
                }
            }

            if (!compressedBlob || compressedBlob.size <= 0) {
                usedLabel = 'WebM FFmpeg.wasm';
                this.setProcessingState(true, 30, 'Memuat FFmpeg.wasm untuk optimasi...');
                try {
                    compressedBlob = await this.transcodeWithFfmpegWasm(
                        file,
                        (ratio) => {
                            if (token !== this._processToken) return;
                            const pct = 45 + Math.round(Math.max(0, Math.min(1, ratio)) * 50);
                            this.setProcessingState(true, pct, `Mengompres video (${usedLabel})...`);
                        },
                        (pct, stageLabel) => {
                            if (token !== this._processToken) return;
                            this.setProcessingState(true, pct, stageLabel);
                        }
                    );
                } catch (wasmErr) {
                    const wasmMsg = String((wasmErr && wasmErr.message) || wasmErr || '');
                    if (wasmMsg) {
                        lastErrMsg = wasmMsg;
                    }
                    compressedBlob = null;
                }
                if (token !== this._processToken) {
                    return;
                }
            }

            if (!compressedBlob || compressedBlob.size <= 0) {
                const detail = lastErrMsg ? ` (${lastErrMsg})` : '';
                this.showError(
                    `Video gagal dioptimasi ke WebM${detail}. Media mentah tidak diizinkan; pastikan koneksi internet aktif atau konversi ke MP4/WebM terlebih dahulu.`
                );
                return;
            }

            const finalFile = new File([compressedBlob], file.name.replace(/\.[^/.]+$/, '.webm'), {
                type: 'video/webm',
                lastModified: Date.now()
            });

            if (finalFile.size > this.maxVideoBytes) {
                this.showError(`Ukuran video (${(finalFile.size / (1024 * 1024)).toFixed(2)} MB) melebihi batas maksimal 15 MB.`);
                URL.revokeObjectURL(objectUrl);
                return;
            }

            const dt = new DataTransfer();
            dt.items.add(finalFile);
            this.input.files = dt.files;
            this.input.dispatchEvent(new CustomEvent('mai:media-processed', {
                detail: { kind: 'video', file: finalFile, posterB64: posterDataUrl || '' }
            }));

            const finalUrl = URL.createObjectURL(finalFile);
            this.renderPreviewMedia(finalUrl, true, posterDataUrl);

            this.setProcessingState(true, 100, 'Optimasi selesai!');
            this.setProcessingState(false);

            const finalSizeMB = (finalFile.size / (1024 * 1024)).toFixed(2);
            if (this.infoElement) {
                this.infoElement.innerHTML = `
                    <span style="color:#10b981; font-weight:600;">&#10003; Video berhasil dikompresi (${usedLabel}) &bull; 100%:</span>
                    Ukuran awal: <b>${origSizeMB} MB</b> &rarr; Akhir: <b>${finalSizeMB} MB</b>
                `;
            }
        } catch (err) {
            this.showError(err && err.message ? err.message : 'Video gagal diproses.');
        } finally {
            URL.revokeObjectURL(objectUrl);
            if (video.parentNode) {
                video.parentNode.removeChild(video);
            }
        }
    }

    compressVideoWithRecorder(video, mimeType, onProgress = null, targetBitrate = 550000) {
        return new Promise((resolve, reject) => {
            let width = video.videoWidth || 640;
            let height = video.videoHeight || 360;
            const maxDim = 480;
            if (width > maxDim || height > maxDim) {
                if (width >= height) {
                    height = Math.round((height * maxDim) / width);
                    width = maxDim;
                } else {
                    width = Math.round((width * maxDim) / height);
                    height = maxDim;
                }
            }
            width = width % 2 === 0 ? width : width - 1;
            height = height % 2 === 0 ? height : height - 1;

            const canvas = document.createElement('canvas');
            canvas.width = Math.max(2, width);
            canvas.height = Math.max(2, height);
            const ctx = canvas.getContext('2d');

            const stream = canvas.captureStream(18);
            let recorder;
            try {
                recorder = new MediaRecorder(stream, {
                    mimeType,
                    videoBitsPerSecond: targetBitrate
                });
            } catch (optErr) {
                try {
                    recorder = new MediaRecorder(stream, { mimeType });
                } catch (mimeErr) {
                    recorder = new MediaRecorder(stream);
                }
            }
            const chunks = [];
            recorder.ondataavailable = (ev) => {
                if (ev.data && ev.data.size > 0) chunks.push(ev.data);
            };
            recorder.onerror = (ev) => {
                reject(ev.error || new Error('MediaRecorder error'));
            };

            let rafId = 0;
            let cancelled = false;
            let recStartMs = 0;
            const duration = Number.isFinite(video.duration) && video.duration > 0 ? video.duration : 1;
            const drawFrame = () => {
                if (cancelled || video.paused || video.ended) return;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                if (onProgress) {
                    const elapsedSec = recStartMs > 0 ? (performance.now() - recStartMs) / 1000 : 0;
                    const speed = (elapsedSec >= 0.4 && video.currentTime > 0.1) ? (video.currentTime / elapsedSec) : 1;
                    const etaSec = Math.max(0, (duration - video.currentTime) / Math.max(0.2, speed));
                    onProgress(video.currentTime / duration, etaSec);
                }
                rafId = requestAnimationFrame(drawFrame);
            };

            this._cancelActiveVideo = () => {
                cancelled = true;
                cancelAnimationFrame(rafId);
                try { video.pause(); } catch (e) {}
                if (recorder.state !== 'inactive') {
                    try { recorder.stop(); } catch (e) {}
                }
            };

            recorder.onstop = () => {
                this._cancelActiveVideo = null;
                if (cancelled) {
                    resolve(null);
                    return;
                }
                resolve(new Blob(chunks, { type: mimeType.split(';')[0] }));
            };

            const startPlayback = () => {
                if (cancelled) return;
                video.muted = true;
                try {
                    ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                } catch (e) {}
                recStartMs = performance.now();
                recorder.start(250);
                video.play().then(() => {
                    drawFrame();
                }).catch((err) => {
                    cancelAnimationFrame(rafId);
                    try { recorder.stop(); } catch (e) {}
                    reject(err);
                });
            };

            if (video.currentTime > 0.05) {
                const onResetSeek = () => {
                    video.removeEventListener('seeked', onResetSeek);
                    startPlayback();
                };
                video.addEventListener('seeked', onResetSeek);
                video.currentTime = 0;
                setTimeout(() => {
                    video.removeEventListener('seeked', onResetSeek);
                    if (recorder.state === 'inactive' && !cancelled) startPlayback();
                }, 400);
            } else {
                video.currentTime = 0;
                startPlayback();
            }

            video.onended = () => {
                cancelAnimationFrame(rafId);
                if (recorder.state !== 'inactive') {
                    try { recorder.requestData(); } catch (e) {}
                    recorder.stop();
                }
            };
        });
    }

    async fetchAsBlobUrl(url, mimeType) {
        let res = null;
        if (typeof caches !== 'undefined') {
            try {
                const cache = await caches.open('mai-ffmpeg-wasm-v1');
                res = await cache.match(url);
                if (!res) {
                    const netRes = await fetch(url, { mode: 'cors' });
                    if (!netRes.ok) {
                        throw new Error(`Gagal mengunduh ${url} (${netRes.status})`);
                    }
                    await cache.put(url, netRes.clone());
                    res = netRes;
                }
            } catch (cacheErr) {
                res = null;
            }
        }
        if (!res) {
            res = await fetch(url, { mode: 'cors' });
            if (!res.ok) {
                throw new Error(`Gagal mengunduh ${url} (${res.status})`);
            }
        }
        const buf = await res.arrayBuffer();
        return URL.createObjectURL(new Blob([buf], { type: mimeType }));
    }

    loadExternalScript(url) {
        return new Promise((resolve, reject) => {
            if (document.querySelector(`script[src="${url}"]`)) {
                resolve();
                return;
            }
            const s = document.createElement('script');
            s.src = url;
            s.async = true;
            s.crossOrigin = 'anonymous';
            s.onload = () => resolve();
            s.onerror = () => reject(new Error(`Gagal memuat script ${url}`));
            document.head.appendChild(s);
        });
    }

    async transcodeWithFfmpegWasm(file, onProgress = null, onStage = null) {
        const cdnBase = 'https://cdn.jsdelivr.net/npm';
        if (!window.FFmpegWASM || !window.FFmpegWASM.FFmpeg) {
            await this.loadExternalScript(`${cdnBase}/@ffmpeg/ffmpeg@0.12.10/dist/umd/ffmpeg.js`);
        }
        const FFmpeg = window.FFmpegWASM && window.FFmpegWASM.FFmpeg;
        if (!FFmpeg) {
            throw new Error('FFmpeg.wasm tidak tersedia.');
        }

        const ffmpeg = new FFmpeg();
        let terminated = false;
        const blobUrls = [];
        this._cancelActiveVideo = () => {
            terminated = true;
            try { ffmpeg.terminate(); } catch (e) {}
        };

        let lastLog = '';
        ffmpeg.on('log', ({ message }) => {
            if (message) lastLog = String(message);
        });
        if (onProgress) {
            ffmpeg.on('progress', ({ progress }) => {
                if (!terminated && Number.isFinite(progress)) {
                    onProgress(Math.max(0, Math.min(1, progress)));
                }
            });
        }

        try {
            const useMt = Boolean(window.crossOriginIsolated && typeof SharedArrayBuffer !== 'undefined');
            if (onStage) onStage(34, 'Mengunduh worker FFmpeg...');
            const classWorkerURL = await this.fetchAsBlobUrl(
                `${cdnBase}/@ffmpeg/ffmpeg@0.12.10/dist/umd/814.ffmpeg.js`,
                'text/javascript'
            );
            blobUrls.push(classWorkerURL);
            if (terminated) return null;

            if (onStage) onStage(38, 'Mengunduh core FFmpeg.wasm...');
            const corePkg = useMt ? '@ffmpeg/core-mt@0.12.6' : '@ffmpeg/core@0.12.6';
            const coreURL = await this.fetchAsBlobUrl(`${cdnBase}/${corePkg}/dist/esm/ffmpeg-core.js`, 'text/javascript');
            const wasmURL = await this.fetchAsBlobUrl(`${cdnBase}/${corePkg}/dist/esm/ffmpeg-core.wasm`, 'application/wasm');
            blobUrls.push(coreURL, wasmURL);
            if (terminated) return null;

            const loadCfg = { classWorkerURL, coreURL, wasmURL };
            if (useMt) {
                const workerURL = await this.fetchAsBlobUrl(`${cdnBase}/${corePkg}/dist/esm/ffmpeg-core.worker.js`, 'text/javascript');
                blobUrls.push(workerURL);
                loadCfg.workerURL = workerURL;
            }

            if (onStage) onStage(45, 'Menyiapkan FFmpeg.wasm...');
            await Promise.race([
                ffmpeg.load(loadCfg),
                new Promise((_, reject) => setTimeout(() => reject(new Error('Timeout memuat FFmpeg.wasm')), 30000))
            ]);
            if (terminated) return null;

            const extMatch = (file.name || '').match(/\.[a-zA-Z0-9]+$/);
            const inputName = 'input' + (extMatch ? extMatch[0] : '.mkv');
            const buf = new Uint8Array(await file.arrayBuffer());
            await ffmpeg.writeFile(inputName, buf);
            if (terminated) return null;

            const exitCode = await ffmpeg.exec([
                '-i', inputName,
                '-vf', 'scale=480:-2',
                '-r', '18',
                '-c:v', 'libvpx',
                '-deadline', 'realtime',
                '-cpu-used', '4',
                '-b:v', '300k',
                '-an',
                '-f', 'webm',
                'out.webm'
            ]);
            if (terminated) return null;
            if (typeof exitCode === 'number' && exitCode !== 0) {
                throw new Error(`FFmpeg exit ${exitCode}${lastLog ? ': ' + lastLog : ''}`);
            }

            const outData = await ffmpeg.readFile('out.webm');
            return new Blob([outData.buffer], { type: 'video/webm' });
        } finally {
            this._cancelActiveVideo = null;
            try { ffmpeg.terminate(); } catch (e) {}
            blobUrls.forEach((u) => {
                try { URL.revokeObjectURL(u); } catch (e) {}
            });
        }
    }
}
