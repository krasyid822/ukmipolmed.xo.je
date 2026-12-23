(function () {
    'use strict';

    if (window.UkmiModal && window.UkmiModal.__unified) return;

    var overlay = null;
    var modalResolve = null;

    var ICONS = {
        info: 'i',
        success: '✓',
        error: '!',
        warning: '⚠',
        confirm: '?'
    };

    function ensureOverlay() {
        if (overlay && document.body.contains(overlay)) return overlay;
        overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.id = 'ukmi-shared-modal';
        overlay.setAttribute('aria-hidden', 'true');
        overlay.innerHTML =
            '<div class="modal" role="dialog" aria-modal="true" aria-labelledby="ukmi-shared-modal-title">' +
                '<div class="modal-icon info" id="ukmi-shared-modal-icon">i</div>' +
                '<h3 class="modal-title" id="ukmi-shared-modal-title"></h3>' +
                '<p class="modal-message" id="ukmi-shared-modal-message"></p>' +
                '<div class="modal-actions" id="ukmi-shared-modal-actions"></div>' +
            '</div>';
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) closeDynamic(false);
        });
        document.body.appendChild(overlay);
        return overlay;
    }

    function blurInside(el) {
        if (el && document.activeElement && el.contains(document.activeElement)) {
            try { document.activeElement.blur(); } catch (e) {}
        }
    }

    function closeDynamic(value) {
        if (!overlay) return;
        blurInside(overlay);
        overlay.classList.remove('active');
        overlay.setAttribute('aria-hidden', 'true');
        if (modalResolve) {
            var fn = modalResolve;
            modalResolve = null;
            fn(value);
        }
    }

    function show(opts) {
        var el = ensureOverlay();
        var type = opts.type || 'info';
        var iconEl = el.querySelector('#ukmi-shared-modal-icon');
        var titleEl = el.querySelector('#ukmi-shared-modal-title');
        var msgEl = el.querySelector('#ukmi-shared-modal-message');
        var actionsEl = el.querySelector('#ukmi-shared-modal-actions');

        iconEl.className = 'modal-icon ' + type;
        iconEl.textContent = ICONS[type] || 'i';
        titleEl.textContent = opts.title || 'Pemberitahuan';
        msgEl.textContent = opts.message || '';
        actionsEl.replaceChildren();

        var buttons = opts.buttons || [{ text: 'OK', type: 'primary', value: true }];
        var container = actionsEl;
        if (buttons.length > 1) {
            var group = document.createElement('div');
            group.className = 'ui-btn-group';
            group.setAttribute('role', 'group');
            actionsEl.appendChild(group);
            container = group;
        }
        buttons.forEach(function (b) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'modal-btn ' + (b.type || 'primary');
            btn.textContent = b.text || 'OK';
            btn.addEventListener('click', function () { closeDynamic(b.value); });
            container.appendChild(btn);
        });

        el.classList.add('active');
        el.setAttribute('aria-hidden', 'false');
        return new Promise(function (resolve) { modalResolve = resolve; });
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && overlay && overlay.classList.contains('active')) {
            closeDynamic(false);
        }
    });

    var api = {
        __unified: true,
        alert: function (message, title) {
            return show({ type: 'info', title: title || 'Pemberitahuan', message: message, buttons: [{ text: 'OK', type: 'primary', value: true }] });
        },
        success: function (message, title) {
            return show({ type: 'success', title: title || 'Berhasil', message: message, buttons: [{ text: 'OK', type: 'primary', value: true }] });
        },
        error: function (message, title) {
            return show({ type: 'error', title: title || 'Kesalahan', message: message, buttons: [{ text: 'OK', type: 'danger', value: true }] });
        },
        warning: function (message, title) {
            return show({ type: 'warning', title: title || 'Peringatan', message: message, buttons: [{ text: 'OK', type: 'primary', value: true }] });
        },
        confirm: function (message, title, opts) {
            opts = opts || {};
            return show({
                type: opts.danger ? 'warning' : 'confirm',
                title: title || 'Konfirmasi',
                message: message,
                buttons: [
                    { text: opts.cancelText || 'Batal', type: 'secondary', value: false },
                    { text: opts.confirmText || 'Ya', type: opts.danger ? 'danger' : 'primary', value: true }
                ]
            });
        },
        loading: function (text) {
            if (typeof window.ukmiShowLoadingOverlay === 'function') {
                window.ukmiShowLoadingOverlay(text || 'Memproses permintaan, mohon tunggu...');
            }
        },
        hideLoading: function () {
            if (typeof window.ukmiHideLoadingOverlay === 'function') {
                window.ukmiHideLoadingOverlay();
            }
        },
        open: function (id) {
            var target = typeof id === 'string' ? document.getElementById(id) : id;
            if (!target) return;
            target.classList.add('active');
            target.setAttribute('aria-hidden', 'false');
        },
        close: function (id) {
            var target = typeof id === 'string' ? document.getElementById(id) : id;
            if (!target) return;
            blurInside(target);
            target.classList.remove('active');
            target.setAttribute('aria-hidden', 'true');
        }
    };

    window.UkmiModal = api;
    if (!window.Modal) {
        window.Modal = api;
    }
})();
