(function (window) {
	'use strict';

	function legacyCopy(text) {
		const previousFocus = document.activeElement;
		const field = Object.assign(document.createElement('textarea'), { value: text });
		field.setAttribute('readonly', '');
		field.style.cssText = 'position:fixed;inset-block-start:0;opacity:0';
		document.body.append(field);
		field.select();
		try {
			return document.execCommand('copy');
		} finally {
			field.remove();
			previousFocus?.focus({ preventScroll: true });
		}
	}

	window.copyReport = async function copyReport() {
		const reportEl = document.getElementById('reportText');
		if (!reportEl) return;
		const text = reportEl.innerText;
		if (!text) return;

		try {
			await navigator.clipboard.writeText(text);
		} catch {
			if (!legacyCopy(text)) {
				if (window.Modal && typeof window.Modal.error === 'function') {
					window.Modal.error('Gagal menyalin teks secara otomatis. Silakan salin manual.');
				}
				return;
			}
		}

		const toast = document.getElementById('toast');
		if (toast) {
			toast.style.display = 'block';
			setTimeout(() => {
				toast.style.display = 'none';
			}, 2500);
		}
	};
})(window);
