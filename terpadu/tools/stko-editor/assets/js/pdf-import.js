/**
 * pdf-import.js — Rekonstruksi STKO dari file PDF menggunakan PDF.js di browser.
 * Mendukung Fast-Path metadata terstruktur & Heuristic Reconstruction dari koordinat teks.
 */

import { parseStkoMmd } from './mermaid-codec.js';

export async function importStkoFromPdf(file, state) {
    const pdfjsLib = window.pdfjsLib;
    if (!pdfjsLib) {
        throw new Error('Library PDF.js belum siap.');
    }

    if (!pdfjsLib.GlobalWorkerOptions.workerSrc) {
        pdfjsLib.GlobalWorkerOptions.workerSrc =
            'https://cdn.jsdelivr.net/npm/pdfjs-dist@3.11.174/build/pdf.worker.min.js';
    }

    const arrayBuffer = await file.arrayBuffer();
    const pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;

    // 1. Fast-Path: Cek metadata STKO yang disematkan oleh aplikasi ini
    const meta = await pdf.getMetadata().catch(() => null);
    const keywords = String(meta?.info?.Keywords || '');
    const m = /STKO_MMD_BASE64:([A-Za-z0-9+/=]+)/.exec(keywords);
    if (m) {
        const decodedMmd = decodeURIComponent(escape(atob(m[1])));
        state.pushHistory();
        parseStkoMmd(decodedMmd, state);
        return { mode: 'fast-path' };
    }

    // 2. Heuristic Reconstruction dari koordinat teks (x, y)
    const page = await pdf.getPage(1);
    const textContent = await page.getTextContent();
    const items = (textContent.items || [])
        .map((it) => ({
            str: String(it.str || '').trim(),
            x: it.transform?.[4] ?? 0,
            y: it.transform?.[5] ?? 0,
        }))
        .filter((it) => it.str.length > 0);

    if (items.length === 0) {
        throw new Error('Tidak ada teks vektor yang dapat diekstrak dari PDF.');
    }

    // Urutkan dari atas ke bawah (Y terbesar di PDF adalah paling atas)
    items.sort((a, b) => b.y - a.y || a.x - b.x);

    // Kelompokkan item yang berdekatan secara vertikal menjadi baris/level
    const levels = [];
    const yTolerance = 18;
    for (const item of items) {
        let group = levels.find((g) => Math.abs(g.y - item.y) <= yTolerance);
        if (!group) {
            group = { y: item.y, items: [] };
            levels.push(group);
        }
        group.items.push(item);
    }

    state.pushHistory();
    state.nodes.clear();
    state.commandEdges = [];
    state.coordEdges = [];

    // Baris paling atas dianggap judul jika hanya 1 teks panjang di atas
    let startIdx = 0;
    if (levels.length > 1 && levels[0].items.length === 1) {
        state.titleLines = [levels[0].items[0].str.toUpperCase()];
        startIdx = 1;
    }

    let prevLevelIds = [];
    for (let i = startIdx; i < levels.length; i++) {
        const rowItems = levels[i].items.sort((a, b) => a.x - b.x);
        const curIds = [];
        for (const it of rowItems) {
            const id = state.nextNodeId();
            state.nodes.set(id, { id, role: it.str, person: '' });
            if (prevLevelIds.length > 0) {
                state.commandEdges.push({ from: prevLevelIds[0], to: id });
            }
            curIds.push(id);
        }
        prevLevelIds = curIds;
    }

    state.selectedNodeId = null;
    return { mode: 'heuristic', nodeCount: state.nodes.size };
}
