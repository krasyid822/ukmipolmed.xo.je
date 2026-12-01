(function (window) {
	'use strict';

	let pdfJsPromise = null;

	window.ukmiLoadPdfJs = function ukmiLoadPdfJs() {
		if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
		if (pdfJsPromise) return pdfJsPromise;
		pdfJsPromise = new Promise((resolve, reject) => {
			const script = document.createElement('script');
			script.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
			script.onload = () => {
				if (window.pdfjsLib) {
					window.pdfjsLib.GlobalWorkerOptions.workerSrc =
						'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
					resolve(window.pdfjsLib);
				} else {
					pdfJsPromise = null;
					reject(new Error('pdf.js gagal dimuat'));
				}
			};
			script.onerror = () => {
				pdfJsPromise = null;
				reject(new Error('Gagal memuat pdf.js'));
			};
			document.head.appendChild(script);
		});
		return pdfJsPromise;
	};

	window.ukmiExtractPdfText = async function ukmiExtractPdfText(arrayBuffer) {
		const pdfjsLib = await window.ukmiLoadPdfJs();
		const pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
		const pages = [];
		for (let p = 1; p <= pdf.numPages; p++) {
			const page = await pdf.getPage(p);
			const content = await page.getTextContent();
			const pageText = content.items
				.map((item) => item.str || '')
				.join(' ')
				.replace(/\s+/g, ' ')
				.trim();
			if (pageText) pages.push(pageText);
		}
		return {
			numPages: pdf.numPages,
			text: pages.join('\n'),
		};
	};
})(window);
