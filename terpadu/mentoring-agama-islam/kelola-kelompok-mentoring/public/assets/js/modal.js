/**
 * public/assets/js/modal.js — Modal UI Utility
 * Replaces window.alert/confirm with styled modal dialogs
 */

(function () {
    'use strict';

    let modalOverlay = null;
    let modalResolve = null;
    let previousFocus = null;
    let pressedOutside = false;

    function ensureModal() {
        if (modalOverlay) return modalOverlay;

        modalOverlay = document.createElement('div');
        modalOverlay.className = 'modal-overlay';
        modalOverlay.innerHTML = `
            <div class="modal" role="dialog" aria-modal="true" aria-labelledby="modal-title">
                <div class="modal-icon" id="modal-icon"></div>
                <h3 class="modal-title" id="modal-title"></h3>
                <p class="modal-message" id="modal-message"></p>
                <div class="modal-actions" id="modal-actions"></div>
            </div>
        `;
        document.body.appendChild(modalOverlay);

        modalOverlay.addEventListener('pointerdown', (e) => {
            pressedOutside = e.target === modalOverlay;
        });

        modalOverlay.addEventListener('pointerup', (e) => {
            const shouldClose = pressedOutside && e.target === modalOverlay;
            pressedOutside = false;
            if (shouldClose) {
                closeModal(false);
            }
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && modalOverlay.classList.contains('active')) {
                closeModal(false);
            }
        });

        return modalOverlay;
    }

    function showModal(options) {
        previousFocus = document.activeElement;
        if (typeof window.ukmiHideLoadingOverlay === 'function') {
            window.ukmiHideLoadingOverlay();
        }
        const overlay = ensureModal();
        const iconEl = overlay.querySelector('#modal-icon');
        const titleEl = overlay.querySelector('#modal-title');
        const messageEl = overlay.querySelector('#modal-message');
        const actionsEl = overlay.querySelector('#modal-actions');

        const type = options.type || 'info';
        const iconMap = {
            success: '✓',
            error: '✕',
            warning: '⚠',
            info: 'ℹ',
            confirm: '?'
        };
        const classMap = {
            success: 'success',
            error: 'error',
            warning: 'warning',
            info: 'info',
            confirm: 'info'
        };

        iconEl.textContent = iconMap[type] || 'ℹ';
        iconEl.className = 'modal-icon ' + classMap[type];
        titleEl.textContent = options.title || 'Pemberitahuan';
        messageEl.textContent = options.message || '';

        actionsEl.replaceChildren();

        const buttons = options.buttons || [
            { text: 'OK', type: 'primary', value: true }
        ];

        let safeButton = null;
        buttons.forEach(btn => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'modal-btn ' + (btn.type || 'primary');
            button.textContent = btn.text;
            button.addEventListener('click', () => closeModal(btn.value));
            actionsEl.appendChild(button);
            if (btn.value === false && !safeButton) {
                safeButton = button;
            }
        });

        overlay.classList.add('active');
        const targetFocus = safeButton || actionsEl.querySelector('button');
        if (targetFocus) {
            targetFocus.focus();
        }

        const { promise, resolve } = Promise.withResolvers();
        modalResolve = resolve;
        return promise;
    }

    function closeModal(value) {
        if (!modalOverlay) return;
        modalOverlay.classList.remove('active');
        if (previousFocus && typeof previousFocus.focus === 'function') {
            try { previousFocus.focus(); } catch (_) { /* noop */ }
        }
        previousFocus = null;
        if (modalResolve) {
            modalResolve(value);
            modalResolve = null;
        }
    }

    window.Modal = {
        alert: function (message, title) {
            return showModal({
                type: 'info',
                title: title || 'Pemberitahuan',
                message: message,
                buttons: [{ text: 'OK', type: 'primary', value: true }]
            });
        },

        success: function (message, title) {
            return showModal({
                type: 'success',
                title: title || 'Berhasil',
                message: message,
                buttons: [{ text: 'OK', type: 'primary', value: true }]
            });
        },

        error: function (message, title) {
            return showModal({
                type: 'error',
                title: title || 'Kesalahan',
                message: message,
                buttons: [{ text: 'OK', type: 'danger', value: true }]
            });
        },

        warning: function (message, title) {
            return showModal({
                type: 'warning',
                title: title || 'Peringatan',
                message: message,
                buttons: [{ text: 'OK', type: 'primary', value: true }]
            });
        },

        confirm: function (message, title) {
            return showModal({
                type: 'confirm',
                title: title || 'Konfirmasi',
                message: message,
                buttons: [
                    { text: 'Batal', type: 'secondary', value: false },
                    { text: 'Ya', type: 'primary', value: true }
                ]
            });
        },

        withLoading: async function (promiseOrFn, loadingText) {
            if (typeof window.ukmiShowLoadingOverlay === 'function') {
                window.ukmiShowLoadingOverlay(loadingText || 'Memproses permintaan, mohon tunggu...');
            }
            try {
                return typeof promiseOrFn === 'function' ? await promiseOrFn() : await promiseOrFn;
            } finally {
                if (typeof window.ukmiHideLoadingOverlay === 'function') {
                    window.ukmiHideLoadingOverlay();
                }
            }
        }
    };
    window.WaCopyHelper = {
        isDesktop: function () {
            return Boolean(window.matchMedia && window.matchMedia('(hover: hover) and (pointer: fine)').matches)
                && !/Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent || '');
        },
        copyText: async function (text) {
            if (navigator.clipboard && window.isSecureContext) {
                try {
                    await navigator.clipboard.writeText(text);
                    return true;
                } catch (_) {}
            }
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            let copied = false;
            try {
                copied = document.execCommand('copy');
            } catch (_) {
                copied = false;
            }
            document.body.removeChild(ta);
            return copied;
        },
        upgradeDesktopLinks: function (root) {
            if (!this.isDesktop()) return;
            const scope = root || document;
            scope.querySelectorAll('[data-wa-copy-secondary]').forEach(function (el) {
                el.style.display = 'none';
            });
            const self = this;
            scope.querySelectorAll('a[data-wa-contact]').forEach(function (el) {
                const phone = el.getAttribute('data-wa-contact') || '';
                if (!phone) return;
                const desktopLabel = el.getAttribute('data-desktop-label') || 'Salin Nomor WA';
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = el.className;
                if (el.style.cssText) {
                    btn.style.cssText = el.style.cssText;
                }
                btn.style.cursor = 'pointer';
                btn.setAttribute('title', 'Salin Nomor WhatsApp');
                btn.setAttribute('data-copy-wa', phone);
                btn.textContent = desktopLabel;
                let resetTimer = null;
                btn.addEventListener('click', async function () {
                    const copied = await self.copyText(phone);
                    if (copied) {
                        btn.textContent = 'Nomor Disalin ✓';
                        clearTimeout(resetTimer);
                        resetTimer = setTimeout(function () {
                            btn.textContent = desktopLabel;
                        }, 1800);
                    }
                });
                el.replaceWith(btn);
            });
        }
    };
})();