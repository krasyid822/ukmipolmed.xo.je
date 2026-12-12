/**
 * biometric-gate.js — Controller bersama untuk Biometric Gate (#biometricBlocker + #biometricModal).
 */
(function (global) {
    'use strict';

    const LAST_METHOD_KEY = 'mai_bio_last_method_v1';

    function initBiometricGate(options) {
        const opts = options || {};
        const apiUrl = opts.apiUrl || 'api';
        const allowedEntityTypes = Array.isArray(opts.allowedEntityTypes) && opts.allowedEntityTypes.length
            ? opts.allowedEntityTypes
            : ['mentor', 'mentee'];
        const nonAllowedMessage = opts.nonAllowedMessage
            || 'Halaman ini khusus untuk Mentor. Anda terverifikasi sebagai Mentee Perwakilan.';
        const onLock = typeof opts.onLock === 'function' ? opts.onLock : null;
        const onVerified = typeof opts.onVerified === 'function' ? opts.onVerified : null;

        const blocker = document.getElementById('biometricBlocker');
        const modal = document.getElementById('biometricModal');
        const resultBox = document.getElementById('bioResult');
        const btnBack = document.getElementById('bioBtnBack');

        const stateChoice = document.getElementById('bioStateChoice');
        const stateIdentities = document.getElementById('bioStateIdentities');
        const stateMethod = document.getElementById('bioStateMethod');
        const stateMatched = document.getElementById('bioStateMatched');
        const btnChoicePattern = document.getElementById('bioChoicePattern');
        const btnChoiceWebauthn = document.getElementById('bioChoiceWebauthn');
        const badgePattern = document.getElementById('bioBadgePattern');
        const badgeWebauthn = document.getElementById('bioBadgeWebauthn');
        const divIdentities = document.getElementById('bioIdentities');
        const hintIdentities = document.getElementById('bioIdentitiesHint');
        const divMethods = document.getElementById('bioMethods');
        const methodLabel = document.getElementById('bioMethodLabel');
        const hintWebauthn = document.getElementById('bioWebauthnHint');
        const matchedName = document.getElementById('bioMatchedName');
        const btnSwitchBio = document.getElementById('btnSwitchBiometric');

        if (!blocker || !modal) return;

        let identities = [];
        let patActive = [];
        let bio = null;
        let currentState = 'bioStateChoice';
        let cameFromIdentities = false;

        function showResult(msg, type) {
            if (!resultBox) return;
            resultBox.style.display = msg ? 'block' : 'none';
            resultBox.textContent = msg || '';
            resultBox.className = 'biometric-result ' + (type || '');
        }

        function setState(stateId) {
            currentState = stateId;
            if (stateChoice) stateChoice.style.display = stateId === 'bioStateChoice' ? 'block' : 'none';
            if (stateIdentities) stateIdentities.style.display = stateId === 'bioStateIdentities' ? 'block' : 'none';
            if (stateMethod) stateMethod.style.display = stateId === 'bioStateMethod' ? 'block' : 'none';
            if (stateMatched) stateMatched.style.display = stateId === 'bioStateMatched' ? 'block' : 'none';
            if (btnBack) {
                btnBack.style.display = (stateId === 'bioStateIdentities' || stateId === 'bioStateMethod')
                    ? 'inline-flex'
                    : 'none';
            }
        }

        function updateLastMethodBadges() {
            try {
                const raw = localStorage.getItem(LAST_METHOD_KEY);
                const parsed = raw ? JSON.parse(raw) : null;
                if (badgePattern) badgePattern.style.display = parsed?.method === 'pattern' ? 'inline-block' : 'none';
                if (badgeWebauthn) badgeWebauthn.style.display = parsed?.method === 'webauthn' ? 'inline-block' : 'none';
            } catch (e) {}
        }

        function saveLastMethod(method, data) {
            try {
                localStorage.setItem(LAST_METHOD_KEY, JSON.stringify({
                    method: method,
                    entity_type: data?.entity_type || '',
                    entity_id: data?.entity_id || ''
                }));
            } catch (e) {}
        }

        function unlock(verifiedData) {
            blocker.style.display = 'none';
            modal.classList.remove('active');
            modal.setAttribute('aria-hidden', 'true');
            document.body.style.overflow = '';
            if (btnSwitchBio) {
                btnSwitchBio.style.display = 'inline-flex';
                if (verifiedData?.entity_name) {
                    btnSwitchBio.title = `Verifikasi aktif: ${verifiedData.entity_name}`;
                }
            }
            if (onVerified) onVerified(verifiedData);
        }

        function handleVerified(verifiedData) {
            if (!verifiedData || !allowedEntityTypes.includes(verifiedData.entity_type)) {
                showResult(nonAllowedMessage, 'error');
                setState('bioStateChoice');
                if (btnSwitchBio) btnSwitchBio.style.display = 'inline-flex';
                return;
            }
            if (matchedName) {
                const roleLabel = verifiedData.role || (verifiedData.entity_type === 'mentor' ? 'Mentor' : 'Mentee Perwakilan');
                matchedName.textContent = `${verifiedData.entity_name || ''} (${roleLabel})`;
            }
            setState('bioStateMatched');
            setTimeout(() => unlock(verifiedData), 450);
        }

        async function loadIdentities() {
            try {
                const res = await fetch(`${apiUrl}?action=biometric_identities`, { credentials: 'same-origin' });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    throw new Error(json?.message || 'Gagal memuat daftar identitas.');
                }
                const list = Array.isArray(json.data) ? json.data : [];
                identities = list.filter((v) => allowedEntityTypes.includes(v.entity_type));
                return true;
            } catch (err) {
                identities = [];
                showResult('Gagal memuat identitas: ' + (err?.message || 'Kesalahan jaringan'), 'error');
                return false;
            }
        }

        function renderIdentities() {
            if (!divIdentities) return;
            divIdentities.replaceChildren();
            if (identities.length === 0) {
                if (hintIdentities) hintIdentities.textContent = 'Belum ada identitas yang mendaftarkan biometrik.';
                return;
            }
            if (hintIdentities) hintIdentities.textContent = 'Cari dan pilih identitas Anda, lalu gambar pola 3×3.';

            const select = document.createElement('select');
            select.id = 'bioIdentitySelect';
            select.className = 'form-control searchable';
            const placeholder = document.createElement('option');
            placeholder.value = '';
            placeholder.textContent = '-- Pilih identitas --';
            select.appendChild(placeholder);

            identities.forEach((v, index) => {
                const opt = document.createElement('option');
                opt.value = String(index);
                opt.textContent = `${v.entity_name || ''} — ${v.role || ''}${v.enrolled ? '' : ' (Belum daftar)'}`;
                if (!v.enrolled) opt.disabled = true;
                select.appendChild(opt);
            });

            divIdentities.appendChild(select);
            if (typeof global.initSearchableSelect === 'function') {
                global.initSearchableSelect(select);
            }

            select.addEventListener('change', () => {
                const v = identities[Number(select.value)];
                showResult('', '');
                if (!v || !v.enrolled) return;
                cameFromIdentities = true;
                showPatternStep(v);
            });
        }

        function showPatternStep(v) {
            if (!divMethods) return;
            divMethods.replaceChildren();
            if (hintWebauthn) hintWebauthn.style.display = 'none';
            showResult('', '');
            patActive = [];
            if (methodLabel) methodLabel.textContent = `Pola 3×3: ${v.entity_name || ''}`;

            const patWrap = document.createElement('div');
            patWrap.className = 'biometric-pattern';
            patWrap.innerHTML = '<div class="pattern-grid" id="bioPatternGrid"></div><div class="pattern-value" id="bioPatternValue">Belum ada pola</div><button type="button" class="biometric-btn biometric-btn-verify" id="bioBtnVerifyPattern" style="width:100%;margin-top:8px;" disabled>Verifikasi Pola</button><button type="button" class="biometric-btn-clear" id="bioBtnClearPattern">Hapus Pola</button><p class="biometric-hint">Ketuk atau seret minimal 3 titik (bisa lebih dari 3 titik), lalu tekan Verifikasi Pola.</p>';
            divMethods.appendChild(patWrap);

            const grid = document.getElementById('bioPatternGrid');
            const dots = [];
            for (let i = 1; i <= 9; i++) {
                const d = document.createElement('div');
                d.className = 'pattern-dot';
                d.dataset.index = String(i);
                d.innerHTML = '<div class="pattern-index">' + i + '</div>';
                grid.appendChild(d);
                dots.push(d);
            }

            let patDrawing = false;
            let patSubmitting = false;
            const patValue = document.getElementById('bioPatternValue');
            const patVerify = document.getElementById('bioBtnVerifyPattern');
            const patClear = document.getElementById('bioBtnClearPattern');

            function patRedraw() {
                dots.forEach(d => d.classList.toggle('active', patActive.includes(d.dataset.index)));
                patValue.textContent = patActive.length ? 'Pola: ' + patActive.join('') : 'Belum ada pola';
                patVerify.disabled = patSubmitting || patActive.length < 3;
            }
            function touchDot(d) {
                if (patSubmitting) return;
                const idx = d.dataset.index;
                if (patActive.includes(idx)) return;
                showResult('', '');
                patActive.push(idx);
                patRedraw();
            }
            function stopDraw() {
                patDrawing = false;
            }

            grid.addEventListener('mousedown', e => {
                const d = e.target.closest('.pattern-dot');
                if (d) { patDrawing = true; touchDot(d); }
            });
            grid.addEventListener('mousemove', e => {
                if (!patDrawing) return;
                const d = document.elementFromPoint(e.clientX, e.clientY)?.closest('.pattern-dot');
                if (d && d.closest('#bioPatternGrid') === grid) touchDot(d);
            });
            grid.addEventListener('mouseup', stopDraw);
            grid.addEventListener('mouseleave', stopDraw);
            grid.addEventListener('touchstart', e => {
                e.preventDefault();
                const d = e.target.closest('.pattern-dot');
                if (d) { patDrawing = true; touchDot(d); }
            }, { passive: false });
            grid.addEventListener('touchmove', e => {
                e.preventDefault();
                if (!patDrawing) return;
                const d = document.elementFromPoint(e.touches[0].clientX, e.touches[0].clientY)?.closest('.pattern-dot');
                if (d && d.closest('#bioPatternGrid') === grid) touchDot(d);
            }, { passive: false });
            grid.addEventListener('touchend', stopDraw);
            grid.addEventListener('touchcancel', stopDraw);

            patVerify.addEventListener('click', async () => {
                if (patSubmitting) return;
                if (patActive.length < 3) {
                    showResult('Gambar pola minimal 3 titik.', 'error');
                    return;
                }
                patSubmitting = true;
                patRedraw();
                showResult('Memverifikasi pola…', 'info');
                try {
                    const res = await fetch(`${apiUrl}?action=biometric_authenticate`, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        credentials: 'same-origin',
                        body: JSON.stringify({
                            entity_type: v.entity_type,
                            entity_id: v.entity_id,
                            method: 'pattern',
                            pattern: patActive.join('')
                        })
                    });
                    const json = await res.json();
                    if (res.ok && json && json.success) {
                        saveLastMethod('pattern', v);
                        handleVerified(json.data);
                    } else {
                        showResult((json && json.message) || 'Pola salah.', 'error');
                        patSubmitting = false;
                        patActive = [];
                        patRedraw();
                    }
                } catch (err) {
                    showResult(err?.message || 'Pola salah.', 'error');
                    patSubmitting = false;
                    patActive = [];
                    patRedraw();
                }
            });

            patClear.addEventListener('click', () => {
                if (patSubmitting) return;
                patActive = [];
                showResult('', '');
                patRedraw();
            });

            patRedraw();
            setState('bioStateMethod');
        }

        if (btnChoicePattern) {
            btnChoicePattern.addEventListener('click', async () => {
                showResult('', '');
                if (identities.length === 0) {
                    await loadIdentities();
                }
                renderIdentities();
                setState('bioStateIdentities');
            });
        }

        if (btnChoiceWebauthn) {
            btnChoiceWebauthn.addEventListener('click', async () => {
                showResult('', '');
                if (hintWebauthn) hintWebauthn.style.display = 'block';
                setState('bioStateMethod');
                if (methodLabel) methodLabel.textContent = 'Verifikasi Biometrik / Passkey';
                if (divMethods) divMethods.replaceChildren();
                try {
                    const res = await bio.authenticateWebauthn();
                    if (hintWebauthn) hintWebauthn.style.display = 'none';
                    if (res && res.success) {
                        saveLastMethod('webauthn', res.data);
                        handleVerified(res.data);
                    } else {
                        showResult((res && res.message) || 'Verifikasi biometrik gagal.', 'error');
                        setState('bioStateChoice');
                    }
                } catch (err) {
                    if (hintWebauthn) hintWebauthn.style.display = 'none';
                    showResult(err?.message || 'Verifikasi biometrik gagal.', 'error');
                    setState('bioStateChoice');
                }
            });
        }

        if (btnBack) {
            btnBack.addEventListener('click', () => {
                showResult('', '');
                if (currentState === 'bioStateMethod' && cameFromIdentities) {
                    setState('bioStateIdentities');
                } else {
                    setState('bioStateChoice');
                }
            });
        }

        if (btnSwitchBio) {
            btnSwitchBio.addEventListener('click', async () => {
                if (global.Modal && typeof global.Modal.confirm === 'function') {
                    const confirmed = await global.Modal.confirm(
                        'Beralih ke akun biometrik lain? Perangkat ini akan meminta verifikasi biometrik ulang.',
                        'Beralih Biometrik'
                    );
                    if (!confirmed) return;
                }
                if (global.MaiPwa && typeof global.MaiPwa.clearBioOfflineGrant === 'function') {
                    global.MaiPwa.clearBioOfflineGrant();
                }
                await fetch(`${apiUrl}?action=biometric_logout`, { method: 'POST', credentials: 'same-origin' }).catch(() => {});
                global.location.reload();
            });
        }

        (async () => {
            bio = new global.BiometricClient(apiUrl);
            blocker.style.display = 'block';
            modal.classList.add('active');
            modal.setAttribute('aria-hidden', 'false');
            document.body.style.overflow = 'hidden';
            if (onLock) onLock();
            updateLastMethodBadges();

            if (!navigator.onLine) {
                const offlineGrant = global.MaiPwa && typeof global.MaiPwa.getBioOfflineGrant === 'function'
                    ? global.MaiPwa.getBioOfflineGrant()
                    : null;
                if (offlineGrant) {
                    handleVerified(offlineGrant);
                    return;
                }
            }

            try {
                const devRes = await fetch(`${apiUrl}?action=biometric_verify_device`, {
                    method: 'POST',
                    credentials: 'same-origin'
                });
                const devJson = await devRes.json();
                if (devJson && devJson.success && devJson.data) {
                    handleVerified(devJson.data);
                    return;
                }
            } catch (e) {}

            await loadIdentities();
            setState('bioStateChoice');
        })();
    }

    global.initBiometricGate = initBiometricGate;
})(window);
