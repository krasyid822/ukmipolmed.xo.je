/**
 * pdf-export.js — Ekspor PDF Full Vektor & Teks (Zero-Rasterization)
 * Menggunakan jsPDF + svg2pdf.js dengan Mermaid htmlLabels: false.
 * Ukuran kertas terkunci pada ISO A4 Landscape (297mm x 210mm).
 */

import { serializeStkoMmd } from './mermaid-codec.js?v=16';
import { renderStkoSvg } from './svg-renderer.js?v=16';

export async function exportStkoVectorPdf(state, pages, activeFile) {
    const jsPdfCtor = window.jspdf?.jsPDF;
    const svg2pdfFn = typeof window.svg2pdf === 'function'
        ? window.svg2pdf
        : (typeof window.svg2pdf?.svg2pdf === 'function' ? window.svg2pdf.svg2pdf : null);

    if (!jsPdfCtor) {
        throw new Error('Library jsPDF belum siap.');
    }

    const doc = new jsPdfCtor({
        orientation: 'landscape',
        unit: 'mm',
        format: 'a4',
        compress: true,
    });

    if (typeof doc.svg !== 'function' && !svg2pdfFn) {
        throw new Error('Library jsPDF atau svg2pdf.js belum siap.');
    }

    // Simpan metadata kanonik .mmd di properti PDF untuk Fast-Path Re-Import
    const canonicalMmd = serializeStkoMmd(state);
    doc.setProperties({
        title: state.titleLines.join(' | '),
        subject: 'STKO Visual Diagram',
        keywords: `STKO_MMD_BASE64:${btoa(unescape(encodeURIComponent(canonicalMmd)))}`,
        creator: 'STKO Visual Diagram Editor',
    });

    const pageW = 297;
    const pageH = 210;
    const marginX = 10;
    const marginY = 10;

    for (let i = 0; i < pages.length; i++) {
        if (i > 0) doc.addPage('a4', 'landscape');

        // 1. Header Judul Kertas (Kapital, Bold, Rata Tengah, Maks 3 Baris)
        doc.setFont('helvetica', 'bold');
        doc.setFontSize(13);
        doc.setTextColor(15, 23, 42);
        let cursorY = marginY + 5;
        for (const line of state.titleLines.slice(0, 3)) {
            doc.text(String(line).toUpperCase(), pageW / 2, cursorY, { align: 'center' });
            cursorY += 5.5;
        }

        // 2. Render SVG Vektor Murni
        if (state.nodes.size > 0) {
            const svgEl = renderStkoSvg(state, pages[i], { scale: 1 });
            const host = document.createElement('div');
            host.style.cssText = 'position:fixed;left:-9999px;top:-9999px;';
            host.appendChild(svgEl);
            document.body.appendChild(host);

            if (svgEl) {

                const availW = pageW - marginX * 2;
                const availH = pageH - cursorY - 22;
                const vb = svgEl.viewBox?.baseVal;
                const rawW = vb && vb.width > 0 ? vb.width : 800;
                const rawH = vb && vb.height > 0 ? vb.height : 500;
                const scale = Math.min(availW / rawW, availH / rawH);
                const drawW = rawW * scale;
                const drawH = rawH * scale;
                const drawX = (pageW - drawW) / 2;
                const drawY = cursorY + 2 + (availH - drawH) / 2;

                if (typeof doc.svg === 'function') {
                    await doc.svg(svgEl, { x: drawX, y: drawY, width: drawW, height: drawH });
                } else {
                    await svg2pdfFn(svgEl, doc, { x: drawX, y: drawY, width: drawW, height: drawH });
                }
            }
            host.remove();
        }

        // 3. Legenda Vektor di Pojok Kanan Bawah
        drawVectorLegend(doc, pageW - 62, pageH - 25, pages.length > 1);

        // Nomor halaman
        doc.setFont('helvetica', 'normal');
        doc.setFontSize(8);
        doc.setTextColor(100, 116, 139);
        doc.text(`Halaman ${i + 1} / ${pages.length}`, marginX, pageH - 6);
    }

    const outName = activeFile.replace(/\.mmd$/i, '') + '.pdf';
    doc.save(outName);
}

function drawVectorLegend(doc, x, y, hasMultiplePages) {
    const boxW = 52;
    const boxH = hasMultiplePages ? 18 : 13.5;

    doc.setFillColor(255, 255, 255);
    doc.setDrawColor(51, 65, 85);
    doc.setLineWidth(0.3);
    doc.rect(x, y, boxW, boxH, 'FD');

    doc.setFont('helvetica', 'bold');
    doc.setFontSize(7);
    doc.setTextColor(15, 23, 42);
    doc.text('LEGENDA', x + 2.5, y + 4);

    doc.setFont('helvetica', 'normal');
    doc.setFontSize(7);

    // Garis Komando (Solid)
    doc.setLineWidth(0.5);
    doc.line(x + 2.5, y + 7.5, x + 11, y + 7.5);
    doc.text('Garis Komando', x + 13, y + 8.3);

    // Garis Koordinasi (Putus-putus)
    doc.setLineDashPattern([1.5, 1.2], 0);
    doc.line(x + 2.5, y + 11.5, x + 11, y + 11.5);
    doc.setLineDashPattern([], 0);
    doc.text('Garis Koordinasi', x + 13, y + 12.3);

    if (hasMultiplePages) {
        doc.circle(x + 6.8, y + 15.3, 1.8, 'S');
        doc.setFontSize(5.5);
        doc.text('1', x + 6.8, y + 15.9, { align: 'center' });
        doc.setFontSize(7);
        doc.text('Simbol Penghubung', x + 13, y + 16.1);
    }
}
