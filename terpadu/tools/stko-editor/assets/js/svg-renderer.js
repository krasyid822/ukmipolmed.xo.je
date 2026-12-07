/**
 * svg-renderer.js — Pure Vanilla JS SVG Org-Chart Renderer untuk STKO.
 * Menggambar bagan organisasi secara deterministik (kotak siku 90°, garis komando bus-bar ortogonal,
 * peer koordinasi samping bercabang, dan teks vektor murni tanpa <foreignObject>).
 */

const SVG_NS = 'http://www.w3.org/2000/svg';

function svgEl(tag, attrs = {}) {
    const el = document.createElementNS(SVG_NS, tag);
    for (const [k, v] of Object.entries(attrs)) {
        if (v !== undefined && v !== null) {
            el.setAttribute(k, String(v));
        }
    }
    return el;
}

function wrapSvgText(text, maxChars = 24) {
    const paragraphs = String(text || '').split(/\r?\n/);
    const lines = [];
    for (const para of paragraphs) {
        const words = para.trim().split(/\s+/).filter(Boolean);
        if (words.length === 0) continue;
        let current = words[0];
        for (let i = 1; i < words.length; i++) {
            if ((current + ' ' + words[i]).length <= maxChars) {
                current += ' ' + words[i];
            } else {
                lines.push(current);
                current = words[i];
            }
        }
        lines.push(current);
    }
    return lines;
}

/**
 * Kumpulkan peer koordinasi tanpa jalur komando (tidak punya atasan & bawahan komando)
 * yang terhubung ke satu node jangkar di pohon komando.
 */
export function collectCoordPeerGroups(state, pageSpec) {
    const parentOf = new Map();
    const cmdChildrenByParent = new Map();
    for (const edge of pageSpec.commandEdges) {
        parentOf.set(edge.to, edge.from);
        if (!cmdChildrenByParent.has(edge.from)) cmdChildrenByParent.set(edge.from, []);
        cmdChildrenByParent.get(edge.from).push(edge.to);
    }

    const adj = new Map();
    for (const edge of pageSpec.coordEdges || []) {
        if (!edge.a || !edge.b || edge.a === edge.b) continue;
        if (!adj.has(edge.a)) adj.set(edge.a, []);
        if (!adj.has(edge.b)) adj.set(edge.b, []);
        adj.get(edge.a).push(edge.b);
        adj.get(edge.b).push(edge.a);
    }

    const isPureCoordPeer = (id) => !parentOf.has(id) && !cmdChildrenByParent.has(id);
    const groupsByAnchor = new Map();
    const groupedPeerIds = new Set();

    for (const nodeId of pageSpec.nodeIds) {
        if (!isPureCoordPeer(nodeId)) continue;
        const visited = new Set([nodeId]);
        const q = [nodeId];
        let anchorId = null;

        while (q.length > 0 && !anchorId) {
            const cur = q.shift();
            for (const nb of adj.get(cur) || []) {
                if (!isPureCoordPeer(nb) && pageSpec.nodeIds.has(nb)) {
                    anchorId = nb;
                    break;
                }
                if (!visited.has(nb)) {
                    visited.add(nb);
                    q.push(nb);
                }
            }
        }

        if (anchorId) {
            if (!groupsByAnchor.has(anchorId)) groupsByAnchor.set(anchorId, []);
            groupsByAnchor.get(anchorId).push(nodeId);
            groupedPeerIds.add(nodeId);
        }
    }

    return { groupsByAnchor, groupedPeerIds };
}

/**
 * Render satu halaman STKO menjadi elemen <svg> vektor murni.
 */
export function renderStkoSvg(state, pageSpec, options = {}) {
    const scale = Number(options.scale) > 0 ? Number(options.scale) : 1;
    const selectedNodeId = options.selectedNodeId || null;

    const roleFontSize = Math.round(13 * scale);
    const personFontSize = Math.round(11 * scale);
    const lineStep = Math.round(16 * scale);
    const padX = Math.round(14 * scale);
    const padY = Math.round(10 * scale);
    const hGap = Math.round(20 * scale);
    const vGap = Math.round(44 * scale);
    const sideGap = Math.round(36 * scale);
    const rowGap = Math.round(10 * scale);
    const connRadius = Math.round(18 * scale);

    const { groupsByAnchor, groupedPeerIds } = collectCoordPeerGroups(state, pageSpec);

    const connectorMap = new Map();
    for (const conn of pageSpec.connectors || []) {
        connectorMap.set(conn.id, conn);
    }

    // 1. Ukur dimensi tiap node
    const metrics = new Map();
    const measureNode = (id) => {
        if (connectorMap.has(id)) {
            const d = connRadius * 2;
            return { id, isConnector: true, label: connectorMap.get(id).label, w: d, h: d, roleLines: [], personLines: [] };
        }
        const node = state.nodes.get(id);
        const roleLines = wrapSvgText(node?.role || id, 22);
        const personLines = node?.person ? wrapSvgText(node.person, 24) : [];
        const maxRoleLen = Math.max(0, ...roleLines.map((l) => l.length));
        const maxPersonLen = Math.max(0, ...personLines.map((l) => l.length));
        const textW = Math.max(maxRoleLen * roleFontSize * 0.62, maxPersonLen * personFontSize * 0.56);
        const w = Math.max(Math.round(110 * scale), Math.round(textW + padX * 2));
        const totalLines = Math.max(1, roleLines.length + personLines.length);
        const h = Math.max(Math.round(40 * scale), Math.round(totalLines * lineStep + padY * 2));
        return { id, isConnector: false, roleLines, personLines, w, h };
    };

    for (const id of pageSpec.nodeIds) {
        metrics.set(id, measureNode(id));
    }
    for (const conn of pageSpec.connectors || []) {
        metrics.set(conn.id, measureNode(conn.id));
    }

    // 2. Bangun pohon komando (tanpa peer samping)
    const childrenOf = new Map();
    const parentOf = new Map();
    for (const edge of pageSpec.commandEdges) {
        if (groupedPeerIds.has(edge.from) || groupedPeerIds.has(edge.to)) continue;
        if (!metrics.has(edge.from) || !metrics.has(edge.to)) continue;
        if (!childrenOf.has(edge.from)) childrenOf.set(edge.from, []);
        childrenOf.get(edge.from).push(edge.to);
        parentOf.set(edge.to, edge.from);
    }

    const treeIds = Array.from(metrics.keys()).filter((id) => !groupedPeerIds.has(id));
    const roots = treeIds.filter((id) => !parentOf.has(id));
    if (roots.length === 0 && treeIds.length > 0) {
        roots.push(treeIds[0]);
    }

    // Hitung lebar subtree secara rekursif
    const subtreeWidths = new Map();
    const calcSubtreeWidth = (id, visited = new Set()) => {
        if (visited.has(id)) return metrics.get(id).w;
        visited.add(id);
        const kids = childrenOf.get(id) || [];
        const selfW = metrics.get(id).w;
        if (kids.length === 0) {
            subtreeWidths.set(id, selfW);
            return selfW;
        }
        let kidsTotalW = 0;
        kids.forEach((cid, idx) => {
            kidsTotalW += calcSubtreeWidth(cid, visited);
            if (idx > 0) kidsTotalW += hGap;
        });
        const w = Math.max(selfW, kidsTotalW);
        subtreeWidths.set(id, w);
        return w;
    };
    for (const r of roots) calcSubtreeWidth(r);

    // Hitung tinggi maksimum per level agar baris sejajar rapi
    const levels = state.getLevels();
    const levelMaxH = new Map();
    const assignDepth = (id, depth, visited = new Set()) => {
        if (visited.has(id)) return;
        visited.add(id);
        const effLevel = state.levelOverrides?.has(id) ? state.levelOverrides.get(id) : depth;
        const h = metrics.get(id).h;
        levelMaxH.set(effLevel, Math.max(levelMaxH.get(effLevel) || 0, h));
        for (const cid of childrenOf.get(id) || []) {
            assignDepth(cid, effLevel + 1, visited);
        }
    };
    for (const r of roots) assignDepth(r, levels.get(r) ?? 0);

    const sortedLevels = Array.from(levelMaxH.keys()).sort((a, b) => a - b);
    const levelY = new Map();
    let curY = 20;
    for (const lvl of sortedLevels) {
        levelY.set(lvl, curY);
        curY += levelMaxH.get(lvl) + vGap;
    }

    // Tempatkan node pohon
    const boxes = new Map();
    const placeSubtree = (id, leftX, depth, visited = new Set()) => {
        if (visited.has(id)) return;
        visited.add(id);
        const m = metrics.get(id);
        const subW = subtreeWidths.get(id) || m.w;
        const effLevel = state.levelOverrides?.has(id) ? state.levelOverrides.get(id) : depth;
        const y = levelY.get(effLevel) ?? (20 + effLevel * (m.h + vGap));

        const kids = childrenOf.get(id) || [];
        if (kids.length === 0) {
            const x = leftX + (subW - m.w) / 2;
            boxes.set(id, { x, y, w: m.w, h: m.h });
            return;
        }

        let kidsTotalW = 0;
        kids.forEach((cid, idx) => {
            kidsTotalW += subtreeWidths.get(cid) || metrics.get(cid).w;
            if (idx > 0) kidsTotalW += hGap;
        });

        let kidCursorX = leftX + (subW - kidsTotalW) / 2;
        for (const cid of kids) {
            const cw = subtreeWidths.get(cid) || metrics.get(cid).w;
            placeSubtree(cid, kidCursorX, effLevel + 1, visited);
            kidCursorX += cw + hGap;
        }

        const firstKidBox = boxes.get(kids[0]);
        const lastKidBox = boxes.get(kids[kids.length - 1]);
        const kidsCenter = (firstKidBox.x + firstKidBox.w / 2 + lastKidBox.x + lastKidBox.w / 2) / 2;
        const x = kidsCenter - m.w / 2;
        boxes.set(id, { x, y, w: m.w, h: m.h });
    };

    let rootCursorX = 20;
    for (const r of roots) {
        const rw = subtreeWidths.get(r) || metrics.get(r).w;
        placeSubtree(r, rootCursorX, levels.get(r) ?? 0);
        rootCursorX += rw + hGap * 2;
    }

    // 3. Tempatkan kelompok peer koordinasi samping (di kanan anchor)
    const peerGroupPlacements = [];
    for (const [anchorId, peerIds] of groupsByAnchor.entries()) {
        const anchorBox = boxes.get(anchorId);
        if (!anchorBox || peerIds.length === 0) continue;

        const maxPeerW = Math.max(...peerIds.map((pid) => metrics.get(pid).w));
        const totalH = peerIds.reduce((acc, pid) => acc + metrics.get(pid).h, 0) + (peerIds.length - 1) * rowGap;
        const anchorCenterY = anchorBox.y + anchorBox.h / 2;
        const groupTop = anchorCenterY - totalH / 2;
        const groupBottom = groupTop + totalH;

        let groupLeft = anchorBox.x + anchorBox.w + sideGap;
        let shifted = true;
        while (shifted) {
            shifted = false;
            for (const [otherId, ob] of boxes.entries()) {
                if (otherId === anchorId) continue;
                const overlapX = ob.x < groupLeft + maxPeerW + 12 && ob.x + ob.w > groupLeft - 12;
                const overlapY = ob.y < groupBottom + 8 && ob.y + ob.h > groupTop - 8;
                if (overlapX && overlapY) {
                    groupLeft = ob.x + ob.w + 24;
                    shifted = true;
                }
            }
        }

        let py = groupTop;
        for (const pid of peerIds) {
            const pm = metrics.get(pid);
            boxes.set(pid, { x: groupLeft, y: py, w: maxPeerW, h: pm.h });
            py += pm.h + rowGap;
        }
        peerGroupPlacements.push({ anchorId, peerIds, groupLeft });
    }

    // 4. Terapkan offset geser manual per kotak dari state.nodeOffsets
    if (state.nodeOffsets) {
        for (const [id, off] of state.nodeOffsets.entries()) {
            const b = boxes.get(id);
            if (b && off) {
                b.x += off.dx || 0;
                b.y += off.dy || 0;
            }
        }
    }

    // 5. Bangun elemen SVG
    const svg = svgEl('svg', {
        xmlns: SVG_NS,
        class: 'stko-svg',
        preserveAspectRatio: 'xMidYMid meet',
    });

    const edgesLayer = svgEl('g', { class: 'stko-edges' });
    const coordLayer = svgEl('g', { class: 'stko-coord-lines' });
    const nodesLayer = svgEl('g', { class: 'nodes' });
    svg.appendChild(edgesLayer);
    svg.appendChild(coordLayer);
    svg.appendChild(nodesLayer);

    // 5a. Garis komando ortogonal (bus bar 90° tanpa panah)
    for (const [parentId, kids] of childrenOf.entries()) {
        const pBox = boxes.get(parentId);
        if (!pBox || kids.length === 0) continue;
        const pCenterX = pBox.x + pBox.w / 2;
        const pBottom = pBox.y + pBox.h;

        const kidCenters = kids
            .map((cid) => boxes.get(cid))
            .filter(Boolean)
            .map((b) => ({ cx: b.x + b.w / 2, top: b.y }));
        if (kidCenters.length === 0) continue;

        const minKidTop = Math.min(...kidCenters.map((k) => k.top));
        const busY = pBottom + Math.max(12, (minKidTop - pBottom) / 2);

        const addCmdLine = (x1, y1, x2, y2) => {
            edgesLayer.appendChild(svgEl('line', {
                x1, y1, x2, y2,
                stroke: '#0f172a',
                'stroke-width': '1.8',
                'stroke-linecap': 'square',
            }));
        };

        addCmdLine(pCenterX, pBottom, pCenterX, busY);
        const minX = Math.min(pCenterX, ...kidCenters.map((k) => k.cx));
        const maxX = Math.max(pCenterX, ...kidCenters.map((k) => k.cx));
        if (maxX > minX) {
            addCmdLine(minX, busY, maxX, busY);
        }
        for (const k of kidCenters) {
            addCmdLine(k.cx, busY, k.cx, k.top);
        }
    }

    // 5b. Garis koordinasi samping (bercabang + panah)
    const addDashedLine = (x1, y1, x2, y2) => {
        coordLayer.appendChild(svgEl('line', {
            x1, y1, x2, y2,
            stroke: '#0f172a',
            'stroke-width': '1.5',
            'stroke-dasharray': '6,4',
        }));
    };

    for (const grp of peerGroupPlacements) {
        const anchorBox = boxes.get(grp.anchorId);
        if (!anchorBox) continue;
        const anchorCenterY = anchorBox.y + anchorBox.h / 2;
        const anchorRight = anchorBox.x + anchorBox.w;
        const firstPeerBox = boxes.get(grp.peerIds[0]);
        const targetLeft = firstPeerBox ? firstPeerBox.x : grp.groupLeft;
        const branchX = anchorRight + Math.round((targetLeft - anchorRight) / 2);

        addDashedLine(anchorRight, anchorCenterY, branchX, anchorCenterY);

        const rowCentersY = [];
        for (const pid of grp.peerIds) {
            const pb = boxes.get(pid);
            if (!pb) continue;
            const rcy = pb.y + pb.h / 2;
            rowCentersY.push(rcy);
            addDashedLine(branchX, rcy, pb.x - 6, rcy);
            coordLayer.appendChild(svgEl('polygon', {
                points: `${pb.x},${rcy} ${pb.x - 7},${rcy - 4} ${pb.x - 7},${rcy + 4}`,
                fill: '#0f172a',
            }));
        }

        if (rowCentersY.length > 0) {
            const minBY = Math.min(anchorCenterY, ...rowCentersY);
            const maxBY = Math.max(anchorCenterY, ...rowCentersY);
            if (maxBY > minBY) {
                addDashedLine(branchX, minBY, branchX, maxBY);
            }
        }
    }

    // 5c. Garis koordinasi antar-node non-peer-samping
    const drawnPairs = new Set();
    for (const edge of pageSpec.coordEdges || []) {
        if (!edge.a || !edge.b || edge.a === edge.b) continue;
        if (groupedPeerIds.has(edge.a) || groupedPeerIds.has(edge.b)) continue;
        const boxA = boxes.get(edge.a);
        const boxB = boxes.get(edge.b);
        if (!boxA || !boxB) continue;

        const pairKey = edge.a < edge.b ? `${edge.a}|${edge.b}` : `${edge.b}|${edge.a}`;
        if (drawnPairs.has(pairKey)) continue;
        drawnPairs.add(pairKey);

        const [leftBox, rightBox] = boxA.x <= boxB.x ? [boxA, boxB] : [boxB, boxA];
        const x1 = leftBox.x + leftBox.w;
        const x2 = rightBox.x;
        const y1 = leftBox.y + leftBox.h / 2;
        const y2 = rightBox.y + rightBox.h / 2;

        if (Math.abs(y1 - y2) <= 6) {
            addDashedLine(x1, (y1 + y2) / 2, x2, (y1 + y2) / 2);
        } else {
            const midX = (x1 + x2) / 2;
            coordLayer.appendChild(svgEl('path', {
                d: `M ${x1} ${y1} L ${midX} ${y1} L ${midX} ${y2} L ${x2} ${y2}`,
                stroke: '#0f172a',
                'stroke-width': '1.5',
                'stroke-dasharray': '6,4',
                fill: 'none',
            }));
        }
    }

    // 5d. Render kotak jabatan & konektor
    let minX = Infinity;
    let minY = Infinity;
    let maxX = -Infinity;
    let maxY = -Infinity;

    for (const [id, box] of boxes.entries()) {
        minX = Math.min(minX, box.x);
        minY = Math.min(minY, box.y);
        maxX = Math.max(maxX, box.x + box.w);
        maxY = Math.max(maxY, box.y + box.h);

        const m = metrics.get(id);
        const g = svgEl('g', {
            class: `node${id === selectedNodeId ? ' is-selected' : ''}`,
            'data-id': id,
        });

        if (m.isConnector) {
            const cx = box.x + box.w / 2;
            const cy = box.y + box.h / 2;
            g.appendChild(svgEl('circle', {
                cx, cy, r: box.w / 2,
                fill: '#f8fafc',
                stroke: '#0f172a',
                'stroke-width': '1.8',
            }));
            const txt = svgEl('text', {
                x: cx,
                y: cy + Math.round(roleFontSize * 0.35),
                'text-anchor': 'middle',
                fill: '#0f172a',
                'font-family': 'Helvetica, Arial, sans-serif',
                'font-size': roleFontSize,
                'font-weight': 'bold',
            });
            txt.textContent = m.label;
            g.appendChild(txt);
        } else {
            g.appendChild(svgEl('rect', {
                x: box.x,
                y: box.y,
                width: box.w,
                height: box.h,
                rx: '0',
                ry: '0',
                fill: '#ffffff',
                stroke: '#0f172a',
                'stroke-width': '1.8',
            }));

            const totalLines = m.roleLines.length + m.personLines.length;
            const textBlockH = totalLines * lineStep;
            let textY = box.y + (box.h - textBlockH) / 2 + Math.round(roleFontSize * 0.9);
            const centerX = box.x + box.w / 2;

            const textEl = svgEl('text', {
                x: centerX,
                y: textY,
                'text-anchor': 'middle',
                fill: '#0f172a',
                'font-family': 'Helvetica, Arial, sans-serif',
            });

            for (const line of m.roleLines) {
                const tspan = svgEl('tspan', {
                    x: centerX,
                    y: textY,
                    'font-size': roleFontSize,
                    'font-weight': 'bold',
                });
                tspan.textContent = line;
                textEl.appendChild(tspan);
                textY += lineStep;
            }
            for (const line of m.personLines) {
                const tspan = svgEl('tspan', {
                    x: centerX,
                    y: textY,
                    'font-size': personFontSize,
                    'font-weight': 'normal',
                });
                tspan.textContent = line;
                textEl.appendChild(tspan);
                textY += lineStep;
            }
            g.appendChild(textEl);
        }

        nodesLayer.appendChild(g);
    }

    const pad = 16;
    const vbX = minX < Infinity ? Math.floor(minX - pad) : 0;
    const vbY = minY < Infinity ? Math.floor(minY - pad) : 0;
    const vbW = maxX > -Infinity ? Math.ceil(maxX - minX + pad * 2) : 400;
    const vbH = maxY > -Infinity ? Math.ceil(maxY - minY + pad * 2) : 240;

    svg.setAttribute('viewBox', `${vbX} ${vbY} ${vbW} ${vbH}`);
    svg.setAttribute('width', String(vbW));
    svg.setAttribute('height', String(vbH));

    return svg;
}
