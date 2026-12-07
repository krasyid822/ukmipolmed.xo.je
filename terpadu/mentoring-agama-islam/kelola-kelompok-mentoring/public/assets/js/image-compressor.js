/**
 * image-compressor.js — Client-Side Image & Video Compression & Live Preview
 * - Gambar: kompres via Canvas API (max width 1280px, WebP 0.78 / fallback JPEG 0.80)
 * - Video: ekstrak poster JPEG ke #dokumentasiPosterB64 + kompres via Canvas + MediaRecorder (max 720p, ~900kbps)
 */

class ClientImageCompressor {
    constructor(inputElement, previewContainer, infoElement) {
        this.input = inputElement;
        this.previewContainer = previewContainer;
        this.infoElement = infoElement;
        this.posterInput = document.getElementById('dokumentasiPosterB64');
        this.maxVideoBytes = 15 * 1024 * 1024;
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

    showError(msg) {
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
            videoEl.style.background = '#020617';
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
        this.setPosterValue('');
        const origSizeKB = (file.size / 1024).toFixed(1);
        const reader = new FileReader();

        reader.onload = (event) => {
            const img = new Image();
            img.onload = () => {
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
                    if (!blob) return;
                    const compSizeKB = (blob.size / 1024).toFixed(1);
                    const compFile = new File([blob], file.name.replace(/\.[^/.]+$/, ext), {
                        type: mime,
                        lastModified: Date.now()
                    });

                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(compFile);
                    this.input.files = dataTransfer.files;
                    this.input.dispatchEvent(new CustomEvent('mai:media-processed', {
                        detail: { kind: 'image', file: compFile }
                    }));

                    this.renderPreviewMedia(URL.createObjectURL(blob), false);

                    if (this.infoElement) {
                        this.infoElement.innerHTML = `
                            <span style="color:#10b981; font-weight:600;">&#10003; Foto berhasil dioptimasi:</span> 
                            Ukuran awal: <b>${origSizeKB} KB</b> &rarr; Terkompresi: <b>${compSizeKB} KB</b> (${width}x${height}px)
                        `;
                    }
                };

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
        const origSizeMB = (file.size / (1024 * 1024)).toFixed(2);
        if (this.infoElement) {
            this.infoElement.innerHTML = `<span style="color:#38bdf8; font-weight:600;">Memproses &amp; mengompres video (${origSizeMB} MB)...</span>`;
        }

        const objectUrl = URL.createObjectURL(file);
        const video = document.createElement('video');
        video.muted = true;
        video.playsInline = true;
        video.preload = 'auto';
        video.src = objectUrl;

        try {
            await new Promise((resolve, reject) => {
                video.onloadedmetadata = () => resolve();
                video.onerror = () => reject(new Error('Format video tidak didukung oleh browser.'));
            });

            const duration = Number.isFinite(video.duration) && video.duration > 0 ? video.duration : 1;
            const seekTarget = Math.min(0.5, duration * 0.25);
            await new Promise((resolve) => {
                const onSeeked = () => {
                    video.removeEventListener('seeked', onSeeked);
                    resolve();
                };
                video.addEventListener('seeked', onSeeked);
                video.currentTime = seekTarget;
                setTimeout(resolve, 600);
            });

            // Ekstrak poster frame JPEG (max width 1280px)
            let pW = video.videoWidth || 640;
            let pH = video.videoHeight || 360;
            if (pW > 1280) {
                pH = Math.round((pH * 1280) / pW);
                pW = 1280;
            }
            const posterCanvas = document.createElement('canvas');
            posterCanvas.width = pW;
            posterCanvas.height = pH;
            const pCtx = posterCanvas.getContext('2d');
            pCtx.drawImage(video, 0, 0, pW, pH);
            const posterDataUrl = posterCanvas.toDataURL('image/jpeg', 0.78);
            this.setPosterValue(posterDataUrl);

            // Kompresi video via MediaRecorder jika didukung (max 720p, ~900kbps)
            const recMime = ['video/webm;codecs=vp8', 'video/webm', 'video/mp4'].find(
                (m) => typeof MediaRecorder !== 'undefined' && MediaRecorder.isTypeSupported(m)
            );

            let finalFile = file;
            if (recMime && typeof HTMLCanvasElement.prototype.captureStream === 'function') {
                try {
                    const compressedBlob = await this.compressVideoWithRecorder(video, recMime);
                    if (compressedBlob && compressedBlob.size > 0 && compressedBlob.size < file.size) {
                        const ext = recMime.includes('mp4') ? '.mp4' : '.webm';
                        finalFile = new File([compressedBlob], file.name.replace(/\.[^/.]+$/, ext), {
                            type: recMime.split(';')[0],
                            lastModified: Date.now()
                        });
                    }
                } catch (recErr) {
                    // Fallback ke file asli jika MediaRecorder gagal
                }
            }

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

            const finalSizeMB = (finalFile.size / (1024 * 1024)).toFixed(2);
            if (this.infoElement) {
                const label = finalFile === file ? 'Video siap diunggah' : 'Video berhasil dikompresi';
                this.infoElement.innerHTML = `
                    <span style="color:#10b981; font-weight:600;">&#10003; ${label}:</span>
                    Ukuran awal: <b>${origSizeMB} MB</b> &rarr; Akhir: <b>${finalSizeMB} MB</b>
                `;
            }
            URL.revokeObjectURL(objectUrl);
        } catch (err) {
            URL.revokeObjectURL(objectUrl);
            this.showError(err && err.message ? err.message : 'Video gagal diproses.');
        }
    }

    compressVideoWithRecorder(video, mimeType) {
        return new Promise((resolve, reject) => {
            let width = video.videoWidth || 640;
            let height = video.videoHeight || 360;
            const maxDim = 720;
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

            const stream = canvas.captureStream(24);
            const recorder = new MediaRecorder(stream, {
                mimeType,
                videoBitsPerSecond: 900000
            });
            const chunks = [];
            recorder.ondataavailable = (ev) => {
                if (ev.data && ev.data.size > 0) chunks.push(ev.data);
            };
            recorder.onstop = () => {
                resolve(new Blob(chunks, { type: mimeType.split(';')[0] }));
            };
            recorder.onerror = (ev) => {
                reject(ev.error || new Error('MediaRecorder error'));
            };

            let rafId = 0;
            const drawFrame = () => {
                if (video.paused || video.ended) return;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                rafId = requestAnimationFrame(drawFrame);
            };

            video.currentTime = 0;
            recorder.start(250);
            video.play().then(() => {
                drawFrame();
            }).catch((err) => {
                cancelAnimationFrame(rafId);
                try { recorder.stop(); } catch (e) {}
                reject(err);
            });

            video.onended = () => {
                cancelAnimationFrame(rafId);
                if (recorder.state !== 'inactive') {
                    recorder.stop();
                }
            };
        });
    }
}
