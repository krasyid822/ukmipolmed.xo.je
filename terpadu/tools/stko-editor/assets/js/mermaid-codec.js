/**
 * mermaid-codec.js — Serializer kanonik .mmd & parser/normalizer STKO dua arah.
 */

function escapeLabel(text) {
    return String(text || '')
        .replace(/"/g, '&quot;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/\r?\n/g, '&#10;')
        .trim();
}

function unescapeLabel(text) {
    return String(text || '')
        .replace(/&#10;/g, '\n')
        .replace(/&quot;/g, '"')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .trim();
}

export function formatNodeDeclaration(node) {
    const role = escapeLabel(node.role || 'Jabatan');
    const person = escapeLabel(node.person || '');
    const label = person ? `<b>${role}</b><br/>${person}` : `<b>${role}</b>`;
    return `    ${node.id}["${label}"]`;
}

/**
 * Serialisasi state STKO ke format kanonik .mmd sesuai AGENTS.md.
 */
export function serializeStkoMmd(state) {
    const titleHeader = state.titleLines
        .slice(0, 3)
        .map((t) => String(t).trim().toUpperCase())
        .filter(Boolean)
        .join(' | ');

    const lines = [
        `%% stko_title: ${titleHeader || 'STRUKTUR TATA KELOLA ORGANISASI'}`,
    ];

    if (state.levelOverrides && state.levelOverrides.size > 0) {
        const lvlPairs = Array.from(state.levelOverrides.entries())
            .map(([id, lvl]) => `${id}=${lvl}`)
            .join(',');
        lines.push(`%% stko_levels: ${lvlPairs}`);
    }

    if (state.nodeOffsets && state.nodeOffsets.size > 0) {
        const offsetPairs = Array.from(state.nodeOffsets.entries())
            .map(([id, off]) => `${id}=${Math.round(off.dx)},${Math.round(off.dy)}`)
            .join(';');
        lines.push(`%% stko_offsets: ${offsetPairs}`);
    }

    lines.push('flowchart TD');
    lines.push('    %% 1. Blok Deklarasi Node (Persegi Panjang)');

    for (const node of state.nodes.values()) {
        lines.push(formatNodeDeclaration(node));
    }

    lines.push('');
    lines.push('    %% 2. Blok Garis Komando (Vertikal Atas-ke-Bawah)');
    for (const edge of state.commandEdges) {
        lines.push(`    ${edge.from} --> ${edge.to}`);
    }

    lines.push('');
    lines.push('    %% 3. Blok Garis Koordinasi (Mendatar Setara - Ditulis Paling Bawah)');
    for (const edge of state.coordEdges) {
        lines.push(`    ${edge.a} -.- ${edge.b}`);
    }

    return lines.join('\n') + '\n';
}

/**
 * Parse & normalisasi kode Mermaid (.mmd/.txt) ke dalam StkoState.
 * Mengonversi bentuk non-persegi panjang menjadi persegi panjang dan memvalidasi relasi.
 */
export function parseStkoMmd(mmdText, targetState) {
    const rawLines = String(mmdText || '').split(/\r?\n/);
    let titleLines = ['STRUKTUR TATA KELOLA ORGANISASI'];
    const levelOverrides = new Map();
    const nodeOffsets = new Map();
    const nodes = new Map();
    const commandEdges = [];
    const coordEdges = [];
    const parentOf = new Map();

    const ensureNode = (id, rawLabel = null) => {
        const cleanId = id.replace(/[^a-zA-Z0-9_-]/g, '_');
        if (!cleanId) return null;
        if (!nodes.has(cleanId)) {
            nodes.set(cleanId, { id: cleanId, role: cleanId, person: '' });
        }
        if (rawLabel !== null) {
            const normalized = rawLabel.replace(/^["']|["']$/g, '');
            const parts = normalized.split(/<br\s*\/?>/i);
            const roleRaw = parts[0].replace(/<\/?b>/gi, '');
            const personRaw = parts.slice(1).join(' ').replace(/<\/?b>/gi, '');
            nodes.set(cleanId, {
                id: cleanId,
                role: unescapeLabel(roleRaw) || cleanId,
                person: unescapeLabel(personRaw),
            });
        }
        return cleanId;
    };

    for (const line of rawLines) {
        const trimmed = line.trim();
        if (!trimmed) continue;

        const titleMatch = /^%%\s*stko_title:\s*(.+)$/i.exec(trimmed);
        if (titleMatch) {
            titleLines = titleMatch[1]
                .split('|')
                .map((s) => s.trim().toUpperCase())
                .filter(Boolean)
                .slice(0, 3);
            continue;
        }

        const levelsMatch = /^%%\s*stko_levels:\s*(.+)$/i.exec(trimmed);
        if (levelsMatch) {
            for (const pair of levelsMatch[1].split(',')) {
                const [id, lvlStr] = pair.split('=').map((s) => s.trim());
                const lvl = Number(lvlStr);
                if (id && Number.isInteger(lvl) && lvl > 0) {
                    levelOverrides.set(id, lvl);
                }
            }
            continue;
        }

        const offsetsMatch = /^%%\s*stko_offsets:\s*(.+)$/i.exec(trimmed);
        if (offsetsMatch) {
            for (const pair of offsetsMatch[1].split(';')) {
                const [id, coords] = pair.split('=').map((s) => s.trim());
                if (!id || !coords) continue;
                const [dxStr, dyStr] = coords.split(',').map((s) => s.trim());
                const dx = Number(dxStr);
                const dy = Number(dyStr);
                if (Number.isFinite(dx) && Number.isFinite(dy)) {
                    nodeOffsets.set(id, { dx: Math.round(dx), dy: Math.round(dy) });
                }
            }
            continue;
        }

        if (trimmed.startsWith('%%') || /^flowchart\s+/i.test(trimmed) || /^graph\s+/i.test(trimmed)) {
            continue;
        }

        // Abaikan invisible link ~~~
        if (trimmed.includes('~~~')) continue;

        // Deteksi garis koordinasi (-.- atau <-.->)
        const coordMatch = /^([a-zA-Z0-9_-]+)\s*(?:-\.-|<-\.->)\s*([a-zA-Z0-9_-]+)$/.exec(trimmed);
        if (coordMatch) {
            const a = ensureNode(coordMatch[1]);
            const b = ensureNode(coordMatch[2]);
            if (a && b && a !== b) coordEdges.push({ a, b });
            continue;
        }

        // Deteksi garis komando (--> atau ---)
        const cmdMatch = /^([a-zA-Z0-9_-]+)(?:\[.*?\]|\(.*?\)|\{.*?\})?\s*(?:-->|---)\s*([a-zA-Z0-9_-]+)(?:\[.*?\]|\(.*?\)|\{.*?\})?$/.exec(trimmed);
        if (cmdMatch) {
            const from = ensureNode(cmdMatch[1]);
            const to = ensureNode(cmdMatch[2]);
            if (from && to && from !== to && !parentOf.has(to)) {
                parentOf.set(to, from);
                commandEdges.push({ from, to });
            }
            continue;
        }

        // Deteksi deklarasi node (normalisasi semua bentuk ke persegi panjang)
        const nodeMatch = /^([a-zA-Z0-9_-]+)\s*(?:\(\((.+)\)\)|\(\[(.+)\]\)|\[(.+)\]|\((.+)\)|\{(.+)\})$/.exec(trimmed);
        if (nodeMatch) {
            const label = nodeMatch[2] ?? nodeMatch[3] ?? nodeMatch[4] ?? nodeMatch[5] ?? nodeMatch[6] ?? '';
            ensureNode(nodeMatch[1], label);
        }
    }

    targetState.titleLines = titleLines.length > 0 ? titleLines : ['STRUKTUR TATA KELOLA ORGANISASI'];
    targetState.nodes = nodes;
    targetState.commandEdges = commandEdges;
    targetState.levelOverrides = levelOverrides;
    targetState.nodeOffsets = nodeOffsets;
    // Set coordEdges sebelum getLevels() agar node koordinasi mewarisi level pasangannya
    targetState.coordEdges = coordEdges;

    const levels = targetState.getLevels();
    targetState.coordEdges = coordEdges.filter((e) => levels.get(e.a) === levels.get(e.b));
    targetState.selectedNodeId = null;
    targetState._syncSeq();
}
