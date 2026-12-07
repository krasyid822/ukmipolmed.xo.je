/**
 * app.js — Pengendali utama STKO Visual Diagram Editor (Pure GUI, A4 Landscape).
 */

import { StkoState } from './state.js?v=16';
import { serializeStkoMmd, parseStkoMmd } from './mermaid-codec.js?v=16';
import { paginateStkoGraph } from './pagination.js?v=16';
import { renderStkoSvg } from './svg-renderer.js?v=16';
import { createLegendElement, placeLegendCollisionFree } from './legend.js?v=16';
import { StorageClient } from './storage-client.js?v=16';
import { exportStkoVectorPdf } from './pdf-export.js?v=16';
import { importStkoFromPdf } from './pdf-import.js?v=16';

const state = new StkoState();
const activeFile = document.body.dataset.activeFile || 'stko-utama.mmd';
let currentPages = [];
let diagramScale = 1;

function updateZoomLabel() {
    if (dom.btnZoomReset) {
        dom.btnZoomReset.textContent = `${Math.round(diagramScale * 100)}%`;
    }
}

function setZoom(nextScale) {
    const clamped = Math.min(2.0, Math.max(0.6, Number(nextScale.toFixed(2))));
    if (clamped === diagramScale) return;
    diagramScale = clamped;
    updateZoomLabel();
    renderCanvases().catch((err) => console.error(err));
}

function resetCanvasView() {
    diagramScale = 1;
    updateZoomLabel();
    state.clearNodeOffsets();
    syncAndRender(true);
}

const dom = {
    saveStatus: document.getElementById('save-status'),
    btnUndo: document.getElementById('btn-undo'),
    btnRedo: document.getElementById('btn-redo'),
    btnImportToggle: document.getElementById('btn-import-toggle'),
    importMenu: document.getElementById('import-dropdown-menu'),
    btnImportMermaid: document.getElementById('btn-import-mermaid'),
    btnImportPdf: document.getElementById('btn-import-pdf'),
    btnExportPdf: document.getElementById('btn-export-pdf'),
    fileImportMmd: document.getElementById('file-import-mmd'),
    fileImportPdf: document.getElementById('file-import-pdf'),
    canvasPages: document.getElementById('canvas-pages'),
    btnZoomReset: document.getElementById('btn-zoom-reset'),
    pageCountLabel: document.getElementById('page-count-label'),
    nodeMenu: document.getElementById('node-context-menu'),
    nodeMenuTitle: document.getElementById('node-menu-title'),
    nodeMenuLevel: document.getElementById('node-menu-level'),
    modalOverlay: document.getElementById('stko-modal-overlay'),
    modalTitle: document.getElementById('stko-modal-title'),
    modalBody: document.getElementById('stko-modal-body'),
    modalFooter: document.getElementById('stko-modal-footer'),
    modalClose: document.getElementById('stko-modal-close'),
};

const storage = new StorageClient(activeFile, (status, label) => {
    dom.saveStatus.dataset.state = status;
    dom.saveStatus.textContent = label;
});

function closeModal() {
    dom.modalOverlay.classList.add('hidden');
    dom.modalBody.innerHTML = '';
    dom.modalFooter.innerHTML = '';
}

function showModal({ title, bodyHtml, buttons }) {
    dom.modalTitle.textContent = title;
    dom.modalBody.innerHTML = bodyHtml;
    dom.modalFooter.innerHTML = '';
    for (const btnCfg of buttons) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `btn ${btnCfg.className || 'btn-secondary'}`;
        btn.textContent = btnCfg.label;
        btn.addEventListener('click', () => {
            if (btnCfg.onClick) btnCfg.onClick();
            if (btnCfg.close !== false) closeModal();
        });
        dom.modalFooter.appendChild(btn);
    }
    dom.modalOverlay.classList.remove('hidden');
}

function showAlertModal(title, message) {
    showModal({
        title,
        bodyHtml: `<p>${message}</p>`,
        buttons: [{ label: 'Tutup', className: 'btn-primary' }],
    });
}

dom.modalClose.addEventListener('click', closeModal);
dom.modalOverlay.addEventListener('click', (e) => {
    if (e.target === dom.modalOverlay) closeModal();
});

function updateToolbarState() {
    dom.btnUndo.disabled = !state.canUndo();
    dom.btnRedo.disabled = !state.canRedo();
}

function closeNodeMenu() {
    dom.nodeMenu.classList.add('hidden');
}

function closeImportMenu() {
    dom.importMenu.classList.add('hidden');
    dom.btnImportToggle.setAttribute('aria-expanded', 'false');
}

function openNodeMenu(nodeId, clientX, clientY) {
    const node = state.nodes.get(nodeId);
    if (!node) return;
    const levels = state.getLevels();
    dom.nodeMenuTitle.textContent = node.role;
    dom.nodeMenuLevel.textContent = `Level ${levels.get(nodeId) ?? 0}`;

    dom.nodeMenu.classList.remove('hidden');
    const menuW = dom.nodeMenu.offsetWidth || 235;
    const menuH = dom.nodeMenu.offsetHeight || 190;
    const left = Math.min(clientX, window.innerWidth - menuW - 12);
    const top = Math.min(clientY, window.innerHeight - menuH - 12);
    dom.nodeMenu.style.left = `${Math.max(8, left)}px`;
    dom.nodeMenu.style.top = `${Math.max(8, top)}px`;
}

document.addEventListener('click', (e) => {
    if (!dom.nodeMenu.contains(e.target) && !e.target.closest('.node')) {
        closeNodeMenu();
    }
    if (!dom.btnImportToggle.contains(e.target) && !dom.importMenu.contains(e.target)) {
        closeImportMenu();
    }
});

let activeInlineEditor = null;

function closeInlineNodeEditor() {
    if (activeInlineEditor) {
        activeInlineEditor.remove();
        activeInlineEditor = null;
    }
}

function openInlineNodeEditor(nodeId) {
    const node = state.nodes.get(nodeId);
    if (!node) return;
    const nodeEl = dom.canvasPages.querySelector(`.node[data-id="${nodeId}"]`);
    const rectEl = nodeEl?.querySelector('rect') || nodeEl;
    if (!rectEl) return;

    closeInlineNodeEditor();
    closeNodeMenu();

    const rect = rectEl.getBoundingClientRect();
    const width = Math.max(rect.width, 130);
    const height = Math.max(rect.height, 44);
    const left = Math.max(8, Math.min(rect.left + (rect.width - width) / 2, window.innerWidth - width - 8));
    const top = Math.max(8, Math.min(rect.top + (rect.height - height) / 2, window.innerHeight - height - 8));

    const editor = document.createElement('div');
    editor.className = 'inline-node-editor';
    editor.style.left = `${left}px`;
    editor.style.top = `${top}px`;
    editor.style.minWidth = `${width}px`;
    editor.style.minHeight = `${height}px`;

    const autoResize = (el) => {
        el.style.height = 'auto';
        el.style.height = `${el.scrollHeight}px`;
    };

    const roleInput = document.createElement('textarea');
    roleInput.rows = 1;
    roleInput.className = 'inline-node-input is-role';
    roleInput.placeholder = 'Nama Jabatan';
    roleInput.value = node.role;

    const personInput = document.createElement('textarea');
    personInput.rows = 1;
    personInput.className = 'inline-node-input is-person';
    personInput.placeholder = 'Nama Pejabat';
    personInput.value = node.person || '';

    editor.appendChild(roleInput);
    editor.appendChild(personInput);
    document.body.appendChild(editor);
    activeInlineEditor = editor;

    autoResize(roleInput);
    autoResize(personInput);
    roleInput.addEventListener('input', () => autoResize(roleInput));
    personInput.addEventListener('input', () => autoResize(personInput));

    let finished = false;
    const commit = () => {
        if (finished) return;
        finished = true;
        const nextRole = roleInput.value.trim() || node.role;
        const nextPerson = personInput.value.trim();
        closeInlineNodeEditor();
        if (nextRole !== node.role || nextPerson !== (node.person || '')) {
            state.updateNode(nodeId, nextRole, nextPerson);
            syncAndRender(true);
        }
    };

    const cancel = () => {
        if (finished) return;
        finished = true;
        closeInlineNodeEditor();
    };

    roleInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            if (e.shiftKey) {
                setTimeout(() => autoResize(roleInput), 0);
                return;
            }
            e.preventDefault();
            if (e.ctrlKey || e.metaKey) commit();
            else personInput.focus();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            cancel();
        }
    });

    personInput.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            if (e.shiftKey) {
                setTimeout(() => autoResize(personInput), 0);
                return;
            }
            e.preventDefault();
            commit();
        } else if (e.key === 'Escape') {
            e.preventDefault();
            cancel();
        }
    });

    editor.addEventListener('focusout', (e) => {
        if (e.relatedTarget && editor.contains(e.relatedTarget)) return;
        commit();
    });

    roleInput.focus();
    roleInput.select();
}

function openChangeLevelModal(nodeId) {
    const node = state.nodes.get(nodeId);
    if (!node) return;
    const levels = state.getLevels();
    const currentLevel = levels.get(nodeId) ?? 0;
    const maxLevel = Math.max(0, ...levels.values()) + 1;

    const options = [];
    for (let lvl = 0; lvl <= maxLevel; lvl++) {
        const sel = lvl === currentLevel ? 'selected' : '';
        options.push(`<option value="${lvl}" ${sel}>Level ${lvl}${lvl === 0 ? ' (Puncak)' : ''}</option>`);
    }

    showModal({
        title: `Ubah Level: ${node.role}`,
        bodyHtml: `
            <label class="field-label" for="level-number-select">Pilih Level Hierarki (Tanpa Garis Komando)</label>
            <select id="level-number-select" class="field-input">${options.join('')}</select>
        `,
        buttons: [
            { label: 'Batal', className: 'btn-secondary' },
            {
                label: 'Simpan Level',
                className: 'btn-primary',
                onClick: () => {
                    const selected = Number(document.getElementById('level-number-select')?.value ?? 0);
                    const res = state.setNodeLevel(nodeId, selected);
                    if (!res.ok) {
                        setTimeout(() => showAlertModal('Gagal Mengubah Level', res.error), 50);
                        return;
                    }
                    syncAndRender(true);
                },
            },
        ],
    });
}

function openLinkCommandModal(nodeId) {
    const ancestors = new Set([nodeId]);
    let cur = state.getParent(nodeId);
    while (cur) {
        ancestors.add(cur);
        cur = state.getParent(cur);
    }

    const candidates = Array.from(state.nodes.values()).filter(
        (n) => !ancestors.has(n.id) && !state.getParent(n.id)
    );

    if (candidates.length === 0) {
        showAlertModal('Tidak Ada Kandidat', 'Semua jabatan lain sudah memiliki atasan atau merupakan atasan dari jabatan ini.');
        return;
    }

    const optionsHtml = candidates
        .map((n) => `<option value="${n.id}">${n.role}${n.person ? ' — ' + n.person : ''}</option>`)
        .join('');

    showModal({
        title: 'Hubungkan Garis Komando (Objek Ada)',
        bodyHtml: `
            <label class="field-label" for="cmd-target-select">Pilih Jabatan Bawahan</label>
            <select id="cmd-target-select" class="field-input">${optionsHtml}</select>
        `,
        buttons: [
            { label: 'Batal', className: 'btn-secondary' },
            {
                label: 'Hubungkan',
                className: 'btn-primary',
                onClick: () => {
                    const targetId = document.getElementById('cmd-target-select')?.value;
                    if (!targetId) return;
                    const res = state.addCommandEdge(nodeId, targetId);
                    if (!res.ok) {
                        setTimeout(() => showAlertModal('Validasi Komando', res.error), 50);
                        return;
                    }
                    syncAndRender(true);
                },
            },
        ],
    });
}

function openCoordModal(nodeId) {
    const levels = state.getLevels();
    const myLevel = levels.get(nodeId);
    const peers = Array.from(state.nodes.values()).filter(
        (n) => n.id !== nodeId && levels.get(n.id) === myLevel
    );
    const activePartners = state.getCoordPartners(nodeId);

    const activeHtml = activePartners.length === 0
        ? '<li style="color:#64748b;">Belum ada garis koordinasi aktif.</li>'
        : activePartners.map((pId) => {
            const p = state.nodes.get(pId);
            return p ? `<li><span>${p.role}</span><button type="button" class="coord-remove" data-remove-coord="${pId}">×</button></li>` : '';
        }).join('');

    const optionsHtml = peers.length === 0
        ? '<option value="">Tidak ada jabatan setara di level ini</option>'
        : peers.map((p) => `<option value="${p.id}">${p.role}${p.person ? ' — ' + p.person : ''}</option>`).join('');

    showModal({
        title: `Garis Koordinasi (Level ${myLevel})`,
        bodyHtml: `
            <label class="field-label" for="coord-target-select">Hubungkan dengan Jabatan Setara</label>
            <select id="coord-target-select" class="field-input" ${peers.length === 0 ? 'disabled' : ''}>${optionsHtml}</select>
            <div style="margin-top:0.9rem;">
                <strong style="font-size:0.8rem;color:#475569;">GARIS KOORDINASI AKTIF</strong>
                <ul class="coord-list" id="modal-coord-list" style="margin-top:0.4rem;">${activeHtml}</ul>
            </div>
        `,
        buttons: [
            { label: 'Tutup', className: 'btn-secondary' },
            ...(peers.length > 0 ? [{
                label: 'Hubungkan',
                className: 'btn-primary',
                onClick: () => {
                    const targetId = document.getElementById('coord-target-select')?.value;
                    if (!targetId) return;
                    const res = state.addCoordEdge(nodeId, targetId);
                    if (!res.ok) {
                        setTimeout(() => showAlertModal('Validasi Koordinasi', res.error), 50);
                        return;
                    }
                    syncAndRender(true);
                },
            }] : []),
        ],
    });

    dom.modalBody.querySelectorAll('[data-remove-coord]').forEach((btn) => {
        btn.addEventListener('click', () => {
            state.removeCoordEdge(nodeId, btn.dataset.removeCoord);
            closeModal();
            syncAndRender(true);
        });
    });
}

dom.nodeMenu.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-action]');
    if (!btn || !state.selectedNodeId) return;
    const nodeId = state.selectedNodeId;
    const action = btn.dataset.action;
    closeNodeMenu();

    if (action === 'edit') {
        openInlineNodeEditor(nodeId);
    } else if (action === 'change-level') {
        openChangeLevelModal(nodeId);
    } else if (action === 'add-child') {
        const newId = state.addNode('Jabatan Bawahan', 'Nama Pejabat', nodeId);
        syncAndRender(true);
        setTimeout(() => openInlineNodeEditor(newId), 30);
    } else if (action === 'coord') {
        const newId = state.addPeerWithCoord(nodeId, 'Jabatan Setara', 'Nama Pejabat');
        if (newId) {
            syncAndRender(true);
            setTimeout(() => openInlineNodeEditor(newId), 30);
        }
    } else if (action === 'link-cmd') {
        openLinkCommandModal(nodeId);
    } else if (action === 'link-coord') {
        openCoordModal(nodeId);
    } else if (action === 'delete') {
        const node = state.nodes.get(nodeId);
        showModal({
            title: 'Konfirmasi Hapus Jabatan',
            bodyHtml: `<p>Hapus jabatan <strong>${node?.role || ''}</strong> beserta seluruh bawahannya?</p>`,
            buttons: [
                { label: 'Batal', className: 'btn-secondary' },
                {
                    label: 'Hapus',
                    className: 'btn-danger',
                    onClick: () => {
                        state.deleteNode(nodeId);
                        syncAndRender(true);
                    },
                },
            ],
        });
    }
});

function bindTitleEditor(headerEl) {
    headerEl.contentEditable = 'true';
    headerEl.spellcheck = false;
    headerEl.textContent = state.titleLines.join('\n');

    headerEl.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            const currentLines = headerEl.innerText.split(/\r?\n/);
            if (currentLines.length >= 3) e.preventDefault();
        }
    });

    headerEl.addEventListener('paste', (e) => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text');
        const lines = text.split(/\r?\n/).slice(0, 3).map((l) => l.toUpperCase());
        document.execCommand('insertText', false, lines.join('\n'));
    });

    headerEl.addEventListener('blur', () => {
        const lines = headerEl.innerText
            .split(/\r?\n/)
            .map((l) => l.trim().toUpperCase())
            .filter(Boolean)
            .slice(0, 3);
        state.setTitleLines(lines);
        headerEl.textContent = state.titleLines.join('\n');
        syncAndRender(false);
    });
}

function extractMermaidNodeId(nodeEl) {
    const dataId = nodeEl.getAttribute('data-id');
    if (dataId && state.nodes.has(dataId)) return dataId;

    const rawId = nodeEl.id || '';
    if (state.nodes.has(rawId)) return rawId;

    const match = /^flowchart-([a-zA-Z0-9_-]+?)-\d+$/.exec(rawId);
    if (match && state.nodes.has(match[1])) return match[1];

    for (const id of state.nodes.keys()) {
        if (rawId.includes(`-${id}-`) || rawId.startsWith(`${id}-`)) {
            return id;
        }
    }
    return null;
}

function attachSvgNodeHandlers(svgEl, host, pageSpec) {
    if (!svgEl) return;
    svgEl.querySelectorAll('.node[data-id]').forEach((nodeEl) => {
        const nodeId = nodeEl.getAttribute('data-id');
        if (!nodeId || !state.nodes.has(nodeId)) return;

        const selectAndOpenMenu = (e) => {
            e.preventDefault();
            e.stopPropagation();
            state.selectedNodeId = nodeId;
            dom.canvasPages.querySelectorAll('.node').forEach((n) => n.classList.remove('is-selected'));
            nodeEl.classList.add('is-selected');
            openNodeMenu(nodeId, e.clientX, e.clientY);
        };

        nodeEl.addEventListener('click', selectAndOpenMenu);
        nodeEl.addEventListener('contextmenu', selectAndOpenMenu);
        nodeEl.addEventListener('dblclick', (e) => {
            e.stopPropagation();
            closeNodeMenu();
            openInlineNodeEditor(nodeId);
        });
        bindNodeDrag(nodeEl, nodeId, svgEl, host, pageSpec);
    });
}

async function renderCanvases() {
    dom.canvasPages.innerHTML = '';
    closeNodeMenu();

    const probeW = Math.min(window.innerWidth - 64, 1020);
    const probeH = Math.round(probeW * (210 / 297)) - 90;
    currentPages = await paginateStkoGraph(state, Math.max(probeW, 480), Math.max(probeH, 320), diagramScale);

    dom.pageCountLabel.textContent = `${currentPages.length} Halaman`;

    for (let i = 0; i < currentPages.length; i++) {
        const paper = document.createElement('article');
        paper.className = 'a4-paper';

        const header = document.createElement('div');
        header.className = 'paper-header';
        bindTitleEditor(header);
        paper.appendChild(header);

        const diagramArea = document.createElement('div');
        diagramArea.className = 'paper-diagram-area';

        const host = document.createElement('div');
        host.className = 'mermaid-host';
        if (state.nodes.size === 0) {
            host.innerHTML = '<div class="canvas-empty-hint">Kanvas kosong. Klik di sini untuk menambah jabatan pertama.</div>';
            diagramArea.addEventListener('click', () => addRootAndEdit());
        } else {
            const svgEl = renderStkoSvg(state, currentPages[i], {
                scale: diagramScale,
                selectedNodeId: state.selectedNodeId,
            });
            host.appendChild(svgEl);
            attachSvgNodeHandlers(svgEl, host, currentPages[i]);
        }

        diagramArea.appendChild(host);
        paper.appendChild(diagramArea);

        const legend = createLegendElement(currentPages.length > 1);
        paper.appendChild(legend);

        const pageNum = document.createElement('div');
        pageNum.className = 'paper-page-num';
        pageNum.textContent = `Halaman ${i + 1} / ${currentPages.length}`;
        paper.appendChild(pageNum);

        dom.canvasPages.appendChild(paper);
        placeLegendCollisionFree(paper, diagramArea, legend);
    }

    updateToolbarState();
    updateZoomLabel();
}

function syncAndRender(shouldRender = true) {
    const mmd = serializeStkoMmd(state);
    storage.scheduleSave(mmd);
    if (shouldRender) {
        renderCanvases().catch((err) => {
            console.error(err);
            showAlertModal('Kesalahan Render', err.message || 'Gagal merender diagram.');
        });
    } else {
        updateToolbarState();
    }
}

function addRootAndEdit() {
    const newId = state.addNode('Jabatan Baru', 'Nama Pejabat', null);
    syncAndRender(true);
    setTimeout(() => openInlineNodeEditor(newId), 30);
}

dom.btnUndo.addEventListener('click', () => {
    if (state.undo()) syncAndRender(true);
});

dom.btnRedo.addEventListener('click', () => {
    if (state.redo()) syncAndRender(true);
});

document.addEventListener('keydown', (e) => {
    const t = e.target;
    if (t && (t.tagName === 'INPUT' || t.tagName === 'TEXTAREA' || t.tagName === 'SELECT' || t.isContentEditable)) {
        return;
    }
    if (e.shiftKey && (e.key === '+' || e.key === '=' || e.code === 'Equal' || e.code === 'NumpadAdd')) {
        e.preventDefault();
        setZoom(diagramScale + 0.1);
        return;
    }
    if (e.shiftKey && (e.key === '-' || e.key === '_' || e.code === 'Minus' || e.code === 'NumpadSubtract')) {
        e.preventDefault();
        setZoom(diagramScale - 0.1);
        return;
    }
    if (e.shiftKey && (e.key === '0' || e.key === ')' || e.code === 'Digit0' || e.code === 'Numpad0')) {
        e.preventDefault();
        resetCanvasView();
        return;
    }
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'z') {
        e.preventDefault();
        if (e.shiftKey) {
            if (state.redo()) syncAndRender(true);
        } else if (state.undo()) {
            syncAndRender(true);
        }
    }
});

if (dom.btnZoomReset) {
    dom.btnZoomReset.addEventListener('click', resetCanvasView);
}

function bindNodeDrag(nodeEl, nodeId, svgEl, host, pageSpec) {
    let pointerDown = false;
    let isDragging = false;
    let didDrag = false;
    let startClientX = 0;
    let startClientY = 0;
    let originDx = 0;
    let originDy = 0;
    let invCtm = null;

    nodeEl.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) return;
        e.stopPropagation();
        pointerDown = true;
        isDragging = false;
        didDrag = false;
        startClientX = e.clientX;
        startClientY = e.clientY;
        const cur = state.nodeOffsets.get(nodeId) || { dx: 0, dy: 0 };
        originDx = cur.dx;
        originDy = cur.dy;
        invCtm = typeof svgEl.getScreenCTM === 'function' ? svgEl.getScreenCTM()?.inverse() : null;
    });

    const onMove = (e) => {
        if (!pointerDown) return;
        const rawDx = e.clientX - startClientX;
        const rawDy = e.clientY - startClientY;
        if (!isDragging && Math.hypot(rawDx, rawDy) > 4) {
            isDragging = true;
            didDrag = true;
            state.pushHistory();
            closeNodeMenu();
        }
        if (isDragging) {
            let svgDx = rawDx;
            let svgDy = rawDy;
            if (invCtm) {
                const p0 = new DOMPoint(startClientX, startClientY).matrixTransform(invCtm);
                const p1 = new DOMPoint(e.clientX, e.clientY).matrixTransform(invCtm);
                svgDx = p1.x - p0.x;
                svgDy = p1.y - p0.y;
            }
            state.setNodeOffset(nodeId, originDx + svgDx, originDy + svgDy);
            const nextSvg = renderStkoSvg(state, pageSpec, {
                scale: diagramScale,
                selectedNodeId: state.selectedNodeId,
            });
            host.innerHTML = '';
            host.appendChild(nextSvg);
        }
    };

    const endDrag = () => {
        if (!pointerDown) return;
        pointerDown = false;
        window.removeEventListener('pointermove', onMove);
        window.removeEventListener('pointerup', endDrag);
        window.removeEventListener('pointercancel', endDrag);
        if (isDragging) {
            isDragging = false;
            const latestSvg = host.querySelector('svg');
            attachSvgNodeHandlers(latestSvg, host, pageSpec);
            syncAndRender(false);
        }
    };

    nodeEl.addEventListener('pointerdown', () => {
        window.addEventListener('pointermove', onMove);
        window.addEventListener('pointerup', endDrag);
        window.addEventListener('pointercancel', endDrag);
    });

    nodeEl.addEventListener('click', (e) => {
        if (didDrag) {
            e.stopPropagation();
            e.preventDefault();
            didDrag = false;
        }
    }, true);
}

dom.btnImportToggle.addEventListener('click', (e) => {
    e.stopPropagation();
    const isHidden = dom.importMenu.classList.toggle('hidden');
    dom.btnImportToggle.setAttribute('aria-expanded', String(!isHidden));
});

dom.btnImportMermaid.addEventListener('click', () => {
    showModal({
        title: 'Impor Kode Mermaid STKO',
        bodyHtml: `
            <p>Pilih file <code>.mmd</code> / <code>.txt</code> atau tempel kode Mermaid di bawah ini:</p>
            <textarea id="mmd-paste-area" class="field-textarea" rows="8" placeholder="flowchart TD&#10;  node_1[&quot;Ketua&quot;]"></textarea>
        `,
        buttons: [
            { label: 'Batal', className: 'btn-secondary' },
            {
                label: 'Pilih File (.mmd/.txt)',
                className: 'btn-secondary',
                onClick: () => dom.fileImportMmd.click(),
            },
            {
                label: 'Impor Teks',
                className: 'btn-primary',
                onClick: () => {
                    const text = document.getElementById('mmd-paste-area')?.value || '';
                    if (!text.trim()) return;
                    state.pushHistory();
                    parseStkoMmd(text, state);
                    syncAndRender(true);
                },
            },
        ],
    });
});

dom.fileImportMmd.addEventListener('change', async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    const text = await file.text();
    state.pushHistory();
    parseStkoMmd(text, state);
    syncAndRender(true);
    e.target.value = '';
});

dom.btnImportPdf.addEventListener('click', () => {
    dom.fileImportPdf.click();
});

dom.fileImportPdf.addEventListener('change', async (e) => {
    const file = e.target.files?.[0];
    if (!file) return;
    try {
        const res = await importStkoFromPdf(file, state);
        syncAndRender(true);
        showAlertModal(
            'Impor PDF Berhasil',
            res.mode === 'fast-path'
                ? 'Struktur STKO berhasil direkonstruksi penuh dari metadata PDF.'
                : `Rekonstruksi heuristik selesai (${res.nodeCount} jabatan terdeteksi).`
        );
    } catch (err) {
        showAlertModal('Gagal Impor PDF', err.message || 'File PDF tidak dapat diproses.');
    } finally {
        e.target.value = '';
    }
});

dom.btnExportPdf.addEventListener('click', async () => {
    try {
        dom.btnExportPdf.disabled = true;
        dom.btnExportPdf.textContent = 'Menyiapkan PDF...';
        await exportStkoVectorPdf(state, currentPages, activeFile);
    } catch (err) {
        showAlertModal('Gagal Ekspor PDF', err.message || 'Terjadi kesalahan saat membuat PDF vektor.');
    } finally {
        dom.btnExportPdf.disabled = false;
        dom.btnExportPdf.textContent = 'Ekspor PDF';
    }
});

window.addEventListener('DOMContentLoaded', async () => {
    updateZoomLabel();
    try {
        const data = await storage.load();
        parseStkoMmd(data.content, state);
        await renderCanvases();
    } catch (err) {
        showAlertModal('Gagal Memuat STKO', err.message || 'Tidak dapat memuat data awal.');
    } finally {
        if (window.ukmiLoadingOverlay?.hide) {
            window.ukmiLoadingOverlay.hide();
        }
    }
});
