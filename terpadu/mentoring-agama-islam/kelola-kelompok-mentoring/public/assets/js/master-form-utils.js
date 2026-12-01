(function (window) {
	'use strict';

	const toTitleCase = (val) =>
		val.toLowerCase().replace(/(^|[\s\-'.,\/()])(\S)/g, (_, sep, ch) => sep + ch.toUpperCase());

	function getColContentHeight(col, actions) {
		let height = 0;
		const colTop = col.getBoundingClientRect().top;
		for (const child of col.children) {
			if (child === actions || child.style.display === 'none') continue;
			const rect = child.getBoundingClientRect();
			const bottom = rect.bottom - colTop;
			if (bottom > height) height = bottom;
		}
		return height;
	}

	function relocateFormActions() {
		const split = document.querySelector('.master-form-split');
		const actions = split ? split.querySelector('.form-actions') : null;
		if (!split || !actions) return;
		const cols = split.querySelectorAll('.master-form-col');
		if (cols.length < 2) return;
		const [leftCol, rightCol] = cols;

		if (window.innerWidth < 1024) {
			if (actions.parentElement !== rightCol) rightCol.appendChild(actions);
			return;
		}

		const leftHeight = getColContentHeight(leftCol, actions);
		const rightHeight = getColContentHeight(rightCol, actions);

		if (rightHeight > leftHeight) {
			if (actions.parentElement !== leftCol) leftCol.appendChild(actions);
		} else {
			if (actions.parentElement !== rightCol) rightCol.appendChild(actions);
		}
	}

	function initTitleCaseInputs(names) {
		(names || ['tempat_lahir', 'alamat_sekarang', 'alamat_orang_tua']).forEach((name) => {
			const el = document.querySelector(`input[name="${name}"]`);
			if (!el) return;
			el.addEventListener('input', () => {
				const start = el.selectionStart;
				const end = el.selectionEnd;
				const formatted = toTitleCase(el.value);
				if (el.value !== formatted) {
					el.value = formatted;
					if (start !== null && end !== null) el.setSelectionRange(start, end);
				}
			});
			el.addEventListener('blur', () => {
				el.value = toTitleCase(el.value).replace(/\s+/g, ' ').trim();
			});
		});
	}

	function initConfirmForms() {
		document.querySelectorAll('form[data-confirm]').forEach((form) => {
			if (form.dataset.confirmBound === '1') return;
			form.dataset.confirmBound = '1';
			form.addEventListener('submit', (event) => {
				if (form.dataset.confirmed === '1') return;
				event.preventDefault();
				const message = form.getAttribute('data-confirm') || 'Lanjutkan tindakan ini?';
				const title = form.getAttribute('data-confirm-title') || 'Konfirmasi';
				const proceed = () => {
					form.dataset.confirmed = '1';
					if (typeof window.ukmiShowLoadingOverlay === 'function') {
						window.ukmiShowLoadingOverlay('Memproses data, mohon tunggu...');
					}
					if (typeof form.requestSubmit === 'function') {
						form.requestSubmit();
					} else {
						form.submit();
					}
				};
				if (window.Modal && typeof window.Modal.confirm === 'function') {
					window.Modal.confirm(message, title).then((ok) => {
						if (ok) proceed();
					});
				}
			});
		});
	}

	function toggleDetailKesibukan() {
		const statusEl = document.getElementById('mentor-status-kesibukan');
		const kuliahEl = document.getElementById('detail-kuliah');
		const bekerjaEl = document.getElementById('detail-bekerja');
		if (!statusEl || !kuliahEl || !bekerjaEl) return;
		const val = statusEl.value;
		kuliahEl.style.display = (val === 'Kuliah' || val === 'Kuliah & Bekerja') ? '' : 'none';
		bekerjaEl.style.display = (val === 'Bekerja' || val === 'Kuliah & Bekerja') ? '' : 'none';
		relocateFormActions();
	}

	window.relocateFormActions = relocateFormActions;
	window.initTitleCaseInputs = initTitleCaseInputs;
	window.initConfirmForms = initConfirmForms;
	window.toggleDetailKesibukan = toggleDetailKesibukan;
})(window);
