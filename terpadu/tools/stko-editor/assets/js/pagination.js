/**
 * pagination.js — Auto-layout Mermaid (flowchart TD), skala ISO A4 Landscape,
 * dan auto-pagination dengan simbol penghubung lingkaran (Off-Page Connector).
 */

import { formatNodeDeclaration } from './mermaid-codec.js?v=16';
import { renderStkoSvg } from './svg-renderer.js?v=16';

export const MIN_SCALE = 0.65;

/**
 * Kumpulkan peer koordinasi tanpa jalur komando (tidak punya atasan & bawahan komando)
 * yang terhubung ke satu node jangkar di pohon komando, agar dirender sebagai 1 kotak tabel.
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
 * Bangun sintaks Mermaid untuk satu halaman kanvas dari subset node & konektor penghubung.
 */
export function buildPageMermaidCode(state, pageSpec) {
    const lines = ['flowchart TD'];
    const levels = state.getLevels();
    const { groupedPeerIds } = collectCoordPeerGroups(state, pageSpec);

    const parentOf = new Map();
    for (const edge of pageSpec.commandEdges) {
        parentOf.set(edge.to, edge.from);
    }

    const baseOrderedIds = Array.from(pageSpec.nodeIds)
        .filter((id) => !groupedPeerIds.has(id))
        .sort((a, b) => (levels.get(a) ?? 0) - (levels.get(b) ?? 0));

    for (const nodeId of baseOrderedIds) {
        const node = state.nodes.get(nodeId);
        if (node) lines.push(formatNodeDeclaration(node));
    }

    for (const conn of pageSpec.connectors) {
        lines.push(`    ${conn.id}(("${conn.label}"))`);
    }

    for (const edge of pageSpec.commandEdges) {
        if (groupedPeerIds.has(edge.from) || groupedPeerIds.has(edge.to)) continue;
        lines.push(`    ${edge.from} --- ${edge.to}`);
    }

    return lines.join('\n');
}

function wrapSvgText(text, maxChars = 28) {
    const words = String(text || '').trim().split(/\s+/).filter(Boolean);
    if (words.length === 0) return [];
    const lines = [];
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
    return lines;
}

/**
 * Gambar garis koordinasi putus-putus mendatar (serta kotak tabel peer multi-baris)
 * pada SVG hasil render Mermaid tanpa mengganggu penempatan rank vertikal oleh Dagre.
 */
export function attachHorizontalCoordLines(svgEl, coordEdges, state = null, pageSpec = null) {
    if (!svgEl) return;
    const hasCoordEdges = Array.isArray(coordEdges) && coordEdges.length > 0;
    const { groupsByAnchor, groupedPeerIds } = (state && pageSpec)
        ? collectCoordPeerGroups(state, pageSpec)
        : { groupsByAnchor: new Map(), groupedPeerIds: new Set() };

    if (!hasCoordEdges && groupsByAnchor.size === 0) return;

    const ns = 'http://www.w3.org/2000/svg';
    svgEl.querySelectorAll('.stko-coord-lines, .stko-coord-tables').forEach((el) => el.remove());

    const knownIds = new Set();
    for (const edge of coordEdges || []) {
        if (edge.a) knownIds.add(edge.a);
        if (edge.b) knownIds.add(edge.b);
    }
    for (const anchorId of groupsByAnchor.keys()) {
        knownIds.add(anchorId);
    }

    const extractId = (nodeEl) => {
        const dataId = nodeEl.getAttribute('data-id');
        if (dataId && knownIds.has(dataId)) return dataId;

        const rawId = nodeEl.id || '';
        if (knownIds.has(rawId)) return rawId;

        const m = /^flowchart-([a-zA-Z0-9_-]+?)-\d+$/.exec(rawId);
        if (m && knownIds.has(m[1])) return m[1];

        for (const kid of knownIds) {
            if (rawId.includes(`-${kid}-`) || rawId.startsWith(`${kid}-`)) {
                return kid;
            }
        }
        return dataId || (m ? m[1] : rawId);
    };

    const nodeBoxes = new Map();
    const svgCtm = typeof svgEl.getCTM === 'function' ? svgEl.getCTM() : null;
    const invSvgCtm = svgCtm ? svgCtm.inverse() : null;
    const invScreenCtm = typeof svgEl.getScreenCTM === 'function' ? svgEl.getScreenCTM()?.inverse() : null;

    svgEl.querySelectorAll('.node').forEach((nodeEl, idx) => {
        const id = extractId(nodeEl) || `__node_${idx}`;

        const shapeEl = nodeEl.querySelector('rect, circle, polygon') || nodeEl;
        let box = null;

        if (invSvgCtm && typeof shapeEl.getBBox === 'function' && typeof shapeEl.getCTM === 'function') {
            try {
                const bbox = shapeEl.getBBox();
                const shapeCtm = shapeEl.getCTM();
                if (bbox && bbox.width > 0 && bbox.height > 0 && shapeCtm) {
                    const m = invSvgCtm.multiply(shapeCtm);
                    const pt1 = new DOMPoint(bbox.x, bbox.y).matrixTransform(m);
                    const pt2 = new DOMPoint(bbox.x + bbox.width, bbox.y + bbox.height).matrixTransform(m);
                    box = {
                        left: Math.min(pt1.x, pt2.x),
                        right: Math.max(pt1.x, pt2.x),
                        top: Math.min(pt1.y, pt2.y),
                        bottom: Math.max(pt1.y, pt2.y),
                    };
                }
            } catch {
                box = null;
            }
        }

        if (!box && invScreenCtm) {
            const br = shapeEl.getBoundingClientRect();
            if (br.width > 0 && br.height > 0) {
                const pt1 = new DOMPoint(br.left, br.top).matrixTransform(invScreenCtm);
                const pt2 = new DOMPoint(br.right, br.bottom).matrixTransform(invScreenCtm);
                box = {
                    left: Math.min(pt1.x, pt2.x),
                    right: Math.max(pt1.x, pt2.x),
                    top: Math.min(pt1.y, pt2.y),
                    bottom: Math.max(pt1.y, pt2.y),
                };
            }
        }

        if (box) {
            nodeBoxes.set(id, box);
        }
    });

    const coordGroup = document.createElementNS(ns, 'g');
    coordGroup.setAttribute('class', 'stko-coord-lines');
    coordGroup.setAttribute('pointer-events', 'none');
    const nodesLayer = svgEl.querySelector('.nodes');
    if (nodesLayer && nodesLayer.parentNode === svgEl) {
        svgEl.insertBefore(coordGroup, nodesLayer);
    } else {
        svgEl.appendChild(coordGroup);
    }

    const isYClear = (candidateY, xMin, xMax, excludeA, excludeB) => {
        for (const [id, box] of nodeBoxes.entries()) {
            if (id === excludeA || id === excludeB) continue;
            if (box.right > xMin - 2 && box.left < xMax + 2) {
                if (candidateY >= box.top - 4 && candidateY <= box.bottom + 4) {
                    return false;
                }
            }
        }
        return true;
    };

    let minCoordY = Infinity;
    let maxCoordY = -Infinity;
    let detourCount = 0;

    // Gambar setiap garis koordinasi aktual dari coordEdges (lewati yang sudah masuk kotak tabel)
    const drawnPairs = new Set();
    for (const edge of coordEdges || []) {
        if (!edge.a || !edge.b || edge.a === edge.b) continue;
        if (groupedPeerIds.has(edge.a) || groupedPeerIds.has(edge.b)) continue;
        if (!nodeBoxes.has(edge.a) || !nodeBoxes.has(edge.b)) continue;

        const pairKey = edge.a < edge.b ? `${edge.a}|${edge.b}` : `${edge.b}|${edge.a}`;
        if (drawnPairs.has(pairKey)) continue;
        drawnPairs.add(pairKey);

        const boxA = nodeBoxes.get(edge.a);
        const boxB = nodeBoxes.get(edge.b);
        const [leftId, rightId, leftBox, rightBox] = boxA.left <= boxB.left
            ? [edge.a, edge.b, boxA, boxB]
            : [edge.b, edge.a, boxB, boxA];

        const x1 = leftBox.right;
        const x2 = rightBox.left;
        const leftCenterY = (leftBox.top + leftBox.bottom) / 2;
        const rightCenterY = (rightBox.top + rightBox.bottom) / 2;
        const y = (leftCenterY + rightCenterY) / 2;

        if (Math.abs(leftCenterY - rightCenterY) > 6) {
            // Jalur ortogonal untuk node koordinasi yang ditumpuk vertikal di baris berbeda
            const stub = Math.max(8, Math.min(18, (x2 - x1) / 3));
            const turnX = leftCenterY < rightCenterY ? x2 - stub : x1 + stub;
            const d = `M ${x1} ${leftCenterY} L ${turnX} ${leftCenterY} L ${turnX} ${rightCenterY} L ${x2} ${rightCenterY}`;
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', d);
            path.setAttribute('stroke', '#0f172a');
            path.setAttribute('stroke-width', '1.5');
            path.setAttribute('stroke-dasharray', '6,4');
            path.setAttribute('fill', 'none');
            path.setAttribute('class', 'stko-coord-line');
            path.style.cssText = 'stroke:#0f172a;stroke-width:1.5px;stroke-dasharray:6,4;fill:none;';
            coordGroup.appendChild(path);

            minCoordY = Math.min(minCoordY, leftCenterY, rightCenterY);
            maxCoordY = Math.max(maxCoordY, leftCenterY, rightCenterY);
            continue;
        }

        const obstacles = [];
        for (const [id, box] of nodeBoxes.entries()) {
            if (id === leftId || id === rightId) continue;
            if (box.right > x1 - 2 && box.left < x2 + 2 && y >= box.top - 4 && y <= box.bottom + 4) {
                obstacles.push(box);
            }
        }

        if (obstacles.length === 0) {
            const line = document.createElementNS(ns, 'line');
            line.setAttribute('x1', String(x1));
            line.setAttribute('y1', String(y));
            line.setAttribute('x2', String(x2));
            line.setAttribute('y2', String(y));
            line.setAttribute('stroke', '#0f172a');
            line.setAttribute('stroke-width', '1.5');
            line.setAttribute('stroke-dasharray', '6,4');
            line.setAttribute('class', 'stko-coord-line');
            line.style.cssText = 'stroke:#0f172a;stroke-width:1.5px;stroke-dasharray:6,4;fill:none;';
            coordGroup.appendChild(line);
            minCoordY = Math.min(minCoordY, y);
            maxCoordY = Math.max(maxCoordY, y);
        } else {
            const minTop = Math.min(...obstacles.map((b) => b.top));
            const maxBottom = Math.max(...obstacles.map((b) => b.bottom));
            const firstObsLeft = Math.min(...obstacles.map((b) => b.left));
            const lastObsRight = Math.max(...obstacles.map((b) => b.right));

            const leftStub = Math.max(4, Math.min(14, (firstObsLeft - x1) / 2));
            const rightStub = Math.max(4, Math.min(14, (x2 - lastObsRight) / 2));
            const xStart = x1 + leftStub;
            const xEnd = x2 - rightStub;

            const trackOffset = detourCount * 7;
            detourCount++;

            let detourY = minTop - 12 - trackOffset;
            if (!isYClear(detourY, xStart, xEnd, leftId, rightId)) {
                const bottomCandidate = maxBottom + 12 + trackOffset;
                if (isYClear(bottomCandidate, xStart, xEnd, leftId, rightId)) {
                    detourY = bottomCandidate;
                } else {
                    for (let step = 1; step <= 8; step++) {
                        const up = minTop - 12 - trackOffset - step * 10;
                        if (isYClear(up, xStart, xEnd, leftId, rightId)) {
                            detourY = up;
                            break;
                        }
                        const down = maxBottom + 12 + trackOffset + step * 10;
                        if (isYClear(down, xStart, xEnd, leftId, rightId)) {
                            detourY = down;
                            break;
                        }
                    }
                }
            }

            const d = `M ${x1} ${y} L ${xStart} ${y} L ${xStart} ${detourY} L ${xEnd} ${detourY} L ${xEnd} ${y} L ${x2} ${y}`;
            const path = document.createElementNS(ns, 'path');
            path.setAttribute('d', d);
            path.setAttribute('stroke', '#0f172a');
            path.setAttribute('stroke-width', '1.5');
            path.setAttribute('stroke-dasharray', '6,4');
            path.setAttribute('fill', 'none');
            path.setAttribute('class', 'stko-coord-line');
            path.style.cssText = 'stroke:#0f172a;stroke-width:1.5px;stroke-dasharray:6,4;fill:none;';
            coordGroup.appendChild(path);

            minCoordY = Math.min(minCoordY, y, detourY);
            maxCoordY = Math.max(maxCoordY, y, detourY);
        }
    }

    let minTableX = Infinity;
    let maxTableX = -Infinity;

    // Render kotak tabel multi-baris untuk setiap kelompok peer koordinasi per anchor
    if (groupsByAnchor.size > 0 && state) {
        const tablesGroup = document.createElementNS(ns, 'g');
        tablesGroup.setAttribute('class', 'stko-coord-tables');
        svgEl.appendChild(tablesGroup);

        for (const [anchorId, peerIds] of groupsByAnchor.entries()) {
            const anchorBox = nodeBoxes.get(anchorId);
            if (!anchorBox || peerIds.length === 0) continue;

            const rowSpecs = peerIds.map((peerId) => {
                const node = state.nodes.get(peerId);
                const roleLines = wrapSvgText(node?.role || peerId, 28);
                const personLines = node?.person ? wrapSvgText(node.person, 30) : [];
                const lineCount = roleLines.length + personLines.length;
                const rowHeight = Math.max(36, 16 + lineCount * 14);
                const maxLen = Math.max(
                    ...roleLines.map((l) => l.length),
                    ...personLines.map((l) => l.length),
                    14
                );
                return { peerId, roleLines, personLines, rowHeight, maxLen };
            });

            const rowGap = 10;
            const maxChars = Math.max(...rowSpecs.map((r) => r.maxLen));
            const tableWidth = Math.max(210, Math.min(280, maxChars * 7.2 + 28));
            const totalHeight = rowSpecs.reduce((acc, r) => acc + r.rowHeight, 0) + Math.max(0, rowSpecs.length - 1) * rowGap;
            const anchorCenterY = (anchorBox.top + anchorBox.bottom) / 2;
            const tableTop = anchorCenterY - totalHeight / 2;
            const tableBottom = tableTop + totalHeight;

            let tableLeft = anchorBox.right + 48;
            let shifted = true;
            while (shifted) {
                shifted = false;
                for (const [otherId, box] of nodeBoxes.entries()) {
                    if (otherId === anchorId) continue;
                    const overlapX = box.left < tableLeft + tableWidth + 12 && box.right > tableLeft - 12;
                    const overlapY = box.top < tableBottom + 8 && box.bottom > tableTop - 8;
                    if (overlapX && overlapY) {
                        tableLeft = box.right + 28;
                        shifted = true;
                    }
                }
            }

            const branchX = anchorBox.right + Math.round((tableLeft - anchorBox.right) / 2);
            const createDashedLine = (x1, y1, x2, y2) => {
                const l = document.createElementNS(ns, 'line');
                l.setAttribute('x1', String(x1));
                l.setAttribute('y1', String(y1));
                l.setAttribute('x2', String(x2));
                l.setAttribute('y2', String(y2));
                l.setAttribute('stroke', '#0f172a');
                l.setAttribute('stroke-width', '1.5');
                l.setAttribute('stroke-dasharray', '6,4');
                l.setAttribute('class', 'stko-coord-line');
                l.style.cssText = 'stroke:#0f172a;stroke-width:1.5px;stroke-dasharray:6,4;fill:none;';
                return l;
            };

            // Garis horizontal dari anchor ke titik cabang
            coordGroup.appendChild(createDashedLine(anchorBox.right, anchorCenterY, branchX, anchorCenterY));

            const tableGroup = document.createElementNS(ns, 'g');
            tableGroup.setAttribute('class', 'stko-coord-table');
            tablesGroup.appendChild(tableGroup);

            const rowCentersY = [];
            let cursorY = tableTop;
            for (const row of rowSpecs) {
                const rowCenterY = cursorY + row.rowHeight / 2;
                rowCentersY.push(rowCenterY);

                // Garis horizontal putus-putus dari cabang ke kotak + panah
                coordGroup.appendChild(createDashedLine(branchX, rowCenterY, tableLeft - 6, rowCenterY));
                const arrow = document.createElementNS(ns, 'polygon');
                arrow.setAttribute('points', `${tableLeft},${rowCenterY} ${tableLeft - 7},${rowCenterY - 4} ${tableLeft - 7},${rowCenterY + 4}`);
                arrow.setAttribute('fill', '#0f172a');
                coordGroup.appendChild(arrow);

                const rowGroup = document.createElementNS(ns, 'g');
                rowGroup.setAttribute('class', 'node stko-table-row');
                rowGroup.setAttribute('data-id', row.peerId);
                rowGroup.style.cursor = 'pointer';

                const rect = document.createElementNS(ns, 'rect');
                rect.setAttribute('x', String(tableLeft));
                rect.setAttribute('y', String(cursorY));
                rect.setAttribute('width', String(tableWidth));
                rect.setAttribute('height', String(row.rowHeight));
                rect.setAttribute('rx', '0');
                rect.setAttribute('ry', '0');
                rect.setAttribute('fill', '#ffffff');
                rect.setAttribute('stroke', '#0f172a');
                rect.setAttribute('stroke-width', '1.8');
                rowGroup.appendChild(rect);

                const totalTextLines = row.roleLines.length + row.personLines.length;
                const lineStep = 14;
                const textBlockHeight = totalTextLines * lineStep;
                let textY = cursorY + (row.rowHeight - textBlockHeight) / 2 + 11;
                const centerX = tableLeft + tableWidth / 2;

                const textEl = document.createElementNS(ns, 'text');
                textEl.setAttribute('x', String(centerX));
                textEl.setAttribute('y', String(textY));
                textEl.setAttribute('text-anchor', 'middle');
                textEl.setAttribute('fill', '#0f172a');
                textEl.setAttribute('font-family', 'Helvetica, Arial, sans-serif');
                textEl.setAttribute('font-size', '11');

                for (const line of row.roleLines) {
                    const tspan = document.createElementNS(ns, 'tspan');
                    tspan.setAttribute('x', String(centerX));
                    tspan.setAttribute('y', String(textY));
                    tspan.setAttribute('font-weight', 'bold');
                    tspan.textContent = line;
                    textEl.appendChild(tspan);
                    textY += lineStep;
                }
                for (const line of row.personLines) {
                    const tspan = document.createElementNS(ns, 'tspan');
                    tspan.setAttribute('x', String(centerX));
                    tspan.setAttribute('y', String(textY));
                    tspan.setAttribute('font-weight', 'normal');
                    tspan.textContent = line;
                    textEl.appendChild(tspan);
                    textY += lineStep;
                }

                rowGroup.appendChild(textEl);
                tableGroup.appendChild(rowGroup);
                cursorY += row.rowHeight + rowGap;
            }

            if (rowCentersY.length > 1) {
                const minBranchY = Math.min(anchorCenterY, ...rowCentersY);
                const maxBranchY = Math.max(anchorCenterY, ...rowCentersY);
                coordGroup.appendChild(createDashedLine(branchX, minBranchY, branchX, maxBranchY));
            }

            minTableX = Math.min(minTableX, tableLeft);
            maxTableX = Math.max(maxTableX, tableLeft + tableWidth);
            minCoordY = Math.min(minCoordY, tableTop);
            maxCoordY = Math.max(maxCoordY, tableBottom);
        }
    }

    if (minCoordY < Infinity || maxTableX > -Infinity) {
        expandSvgViewBox(svgEl, {
            left: minTableX < Infinity ? minTableX - 12 : undefined,
            right: maxTableX > -Infinity ? maxTableX + 12 : undefined,
            top: minCoordY < Infinity ? minCoordY - 12 : undefined,
            bottom: maxCoordY > -Infinity ? maxCoordY + 12 : undefined,
        });
    }
}

function expandSvgViewBox(svgEl, bounds) {
    const vb = svgEl.viewBox?.baseVal;
    if (!vb || vb.width <= 0 || vb.height <= 0) return;
    const vbLeft = vb.x;
    const vbRight = vb.x + vb.width;
    const vbTop = vb.y;
    const vbBottom = vb.y + vb.height;
    const newLeft = bounds.left !== undefined ? Math.min(vbLeft, bounds.left) : vbLeft;
    const newRight = bounds.right !== undefined ? Math.max(vbRight, bounds.right) : vbRight;
    const newTop = bounds.top !== undefined ? Math.min(vbTop, bounds.top) : vbTop;
    const newBottom = bounds.bottom !== undefined ? Math.max(vbBottom, bounds.bottom) : vbBottom;
    if (newLeft < vbLeft || newRight > vbRight || newTop < vbTop || newBottom > vbBottom) {
        const newW = newRight - newLeft;
        const newH = newBottom - newTop;
        svgEl.setAttribute('viewBox', `${newLeft} ${newTop} ${newW} ${newH}`);
        if (svgEl.hasAttribute('width')) svgEl.setAttribute('width', String(newW));
        if (svgEl.hasAttribute('height')) svgEl.setAttribute('height', String(newH));
    }
}

/**
 * Terapkan offset geser manual per kotak jabatan dan perbarui jalur garis komando
 * serta viewBox SVG agar tidak tercrop.
 */
export function applyNodeOffsets(svgEl, state, pageSpec) {
    if (!svgEl || !state?.nodeOffsets) return;

    const svgCtm = typeof svgEl.getCTM === 'function' ? svgEl.getCTM() : null;
    const invSvgCtm = svgCtm ? svgCtm.inverse() : null;

    const getSvgBox = (el) => {
        const shapeEl = el.querySelector('rect, circle, polygon') || el;
        if (!invSvgCtm || typeof shapeEl.getBBox !== 'function' || typeof shapeEl.getCTM !== 'function') return null;
        try {
            const bbox = shapeEl.getBBox();
            const shapeCtm = shapeEl.getCTM();
            if (!bbox || bbox.width <= 0 || bbox.height <= 0 || !shapeCtm) return null;
            const m = invSvgCtm.multiply(shapeCtm);
            const pt1 = new DOMPoint(bbox.x, bbox.y).matrixTransform(m);
            const pt2 = new DOMPoint(bbox.x + bbox.width, bbox.y + bbox.height).matrixTransform(m);
            return {
                left: Math.min(pt1.x, pt2.x),
                right: Math.max(pt1.x, pt2.x),
                top: Math.min(pt1.y, pt2.y),
                bottom: Math.max(pt1.y, pt2.y),
            };
        } catch {
            return null;
        }
    };

    const nodeBoxes = new Map();
    let minX = Infinity;
    let maxX = -Infinity;
    let minY = Infinity;
    let maxY = -Infinity;

    svgEl.querySelectorAll('.node').forEach((nodeEl) => {
        const dataId = nodeEl.getAttribute('data-id');
        const rawId = nodeEl.id || '';
        const m = /^flowchart-([a-zA-Z0-9_-]+?)-\d+$/.exec(rawId);
        const nodeId = (dataId && state.nodes.has(dataId))
            ? dataId
            : (state.nodes.has(rawId) ? rawId : (m && state.nodes.has(m[1]) ? m[1] : null));
        if (!nodeId) return;

        if (nodeEl.dataset.baseTransform === undefined) {
            nodeEl.dataset.baseTransform = nodeEl.getAttribute('transform') || '';
        }
        const off = state.nodeOffsets.get(nodeId);
        const base = nodeEl.dataset.baseTransform;
        if (off && (off.dx !== 0 || off.dy !== 0)) {
            nodeEl.setAttribute('transform', `translate(${off.dx}, ${off.dy}) ${base}`.trim());
        } else if (base) {
            nodeEl.setAttribute('transform', base);
        } else {
            nodeEl.removeAttribute('transform');
        }

        const box = getSvgBox(nodeEl);
        if (box) {
            nodeBoxes.set(nodeId, box);
            minX = Math.min(minX, box.left);
            maxX = Math.max(maxX, box.right);
            minY = Math.min(minY, box.top);
            maxY = Math.max(maxY, box.bottom);
        }
    });

    if (pageSpec?.commandEdges?.length) {
        const edgePaths = Array.from(svgEl.querySelectorAll('.edgePath path, path.flowchart-link'));
        for (const edge of pageSpec.commandEdges) {
            const hasOffset = state.nodeOffsets.has(edge.from) || state.nodeOffsets.has(edge.to);
            if (!hasOffset) continue;
            const fromBox = nodeBoxes.get(edge.from);
            const toBox = nodeBoxes.get(edge.to);
            if (!fromBox || !toBox) continue;

            const matchPath = edgePaths.find((p) => {
                const pid = p.id || p.parentElement?.id || '';
                return pid.includes(`${edge.from}`) && pid.includes(`${edge.to}`);
            });
            if (!matchPath) continue;

            const fromX = (fromBox.left + fromBox.right) / 2;
            const fromY = fromBox.bottom;
            const toX = (toBox.left + toBox.right) / 2;
            const toY = toBox.top;
            const midY = (fromY + toY) / 2;
            matchPath.setAttribute('d', `M ${fromX} ${fromY} L ${fromX} ${midY} L ${toX} ${midY} L ${toX} ${toY}`);
        }
    }

    if (minX < Infinity) {
        expandSvgViewBox(svgEl, {
            left: minX - 14,
            right: maxX + 14,
            top: minY - 14,
            bottom: maxY + 14,
        });
    }
}

function collectSubtree(rootId, state) {
    const result = new Set([rootId]);
    const queue = [rootId];
    while (queue.length > 0) {
        const cur = queue.shift();
        for (const childId of state.getChildren(cur)) {
            if (!result.has(childId)) {
                result.add(childId);
                queue.push(childId);
            }
        }
    }
    return result;
}

/**
 * Hitung skala efektif SVG terhadap area kanvas A4 Landscape.
 */
export function measureSvgScale(svgEl, containerWidth, containerHeight) {
    const vb = svgEl.viewBox?.baseVal;
    const svgW = vb && vb.width > 0 ? vb.width : Number(svgEl.getAttribute('width')) || 800;
    const svgH = vb && vb.height > 0 ? vb.height : Number(svgEl.getAttribute('height')) || 500;
    if (svgW <= 0 || svgH <= 0) return 1;
    return Math.min(containerWidth / svgW, containerHeight / svgH, 1);
}

/**
 * Pecah graf STKO menjadi halaman-halaman A4 Landscape jika skala di bawah MIN_SCALE.
 */
export async function paginateStkoGraph(state, containerWidth, containerHeight, scale = 1) {
    const allNodeIds = new Set(state.nodes.keys());
    const fullPage = {
        nodeIds: allNodeIds,
        connectors: [],
        commandEdges: [...state.commandEdges],
        coordEdges: [...state.coordEdges],
    };

    if (allNodeIds.size === 0) {
        return [fullPage];
    }

    // Uji render 1 halaman penuh terlebih dahulu menggunakan SVG Org-Chart renderer
    const probeSvg = renderStkoSvg(state, fullPage, { scale });
    const measuredScale = probeSvg ? measureSvgScale(probeSvg, containerWidth, containerHeight) : 1;

    if (measuredScale >= MIN_SCALE) {
        return [fullPage];
    }

    // Pecah subtree anak dari root yang meluap ke kanvas berikutnya dengan Off-Page Connector
    const roots = state.getRoots();
    const overflowCandidates = [];
    for (const r of roots) {
        for (const childId of state.getChildren(r)) {
            overflowCandidates.push({ parentId: r, childId, subtree: collectSubtree(childId, state) });
        }
    }

    if (overflowCandidates.length <= 1) {
        return [fullPage];
    }

    // Pindahkan setengah subtree terakhir ke halaman lanjutan
    const splitIndex = Math.ceil(overflowCandidates.length / 2);
    const moved = overflowCandidates.slice(splitIndex);
    const movedNodes = new Set();
    for (const item of moved) {
        for (const id of item.subtree) movedNodes.add(id);
    }

    const page1Nodes = new Set([...allNodeIds].filter((id) => !movedNodes.has(id)));
    const page1Connectors = [];
    const page1Cmd = state.commandEdges.filter((e) => page1Nodes.has(e.from) && page1Nodes.has(e.to));

    const page2Nodes = new Set(movedNodes);
    const page2Connectors = [];
    const page2Cmd = state.commandEdges.filter((e) => page2Nodes.has(e.from) && page2Nodes.has(e.to));

    moved.forEach((item, idx) => {
        const label = String(idx + 1);
        const outId = `conn_out_${label}`;
        const inId = `conn_in_${label}`;
        page1Connectors.push({ id: outId, label });
        page1Cmd.push({ from: item.parentId, to: outId });

        page2Connectors.push({ id: inId, label });
        page2Cmd.push({ from: inId, to: item.childId });
    });

    const page1Coord = state.coordEdges.filter((e) => page1Nodes.has(e.a) && page1Nodes.has(e.b));
    const page2Coord = state.coordEdges.filter((e) => page2Nodes.has(e.a) && page2Nodes.has(e.b));

    return [
        { nodeIds: page1Nodes, connectors: page1Connectors, commandEdges: page1Cmd, coordEdges: page1Coord },
        { nodeIds: page2Nodes, connectors: page2Connectors, commandEdges: page2Cmd, coordEdges: page2Coord },
    ];
}
