/**
 * state.js — Manajemen state graf STKO, undo/redo, level hierarki, dan validasi aturan domain.
 */

export class StkoState {
    constructor() {
        this.titleLines = ['STRUKTUR TATA KELOLA ORGANISASI'];
        /** @type {Map<string, {id:string, role:string, person:string}>} */
        this.nodes = new Map();
        /** @type {Array<{from:string, to:string}>} */
        this.commandEdges = [];
        /** @type {Array<{a:string, b:string}>} */
        this.coordEdges = [];
        /** @type {Map<string, number>} */
        this.levelOverrides = new Map();
        /** @type {Map<string, {dx:number, dy:number}>} */
        this.nodeOffsets = new Map();
        this.selectedNodeId = null;

        this._history = [];
        this._future = [];
        this._seq = 1;
    }

    snapshot() {
        return JSON.stringify({
            titleLines: this.titleLines,
            nodes: Array.from(this.nodes.values()),
            commandEdges: this.commandEdges,
            coordEdges: this.coordEdges,
            levelOverrides: Array.from(this.levelOverrides.entries()),
            nodeOffsets: Array.from(this.nodeOffsets.entries()),
        });
    }

    restore(jsonStr) {
        const data = JSON.parse(jsonStr);
        this.titleLines = Array.isArray(data.titleLines) ? data.titleLines.slice(0, 3) : ['STRUKTUR TATA KELOLA ORGANISASI'];
        this.nodes = new Map();
        for (const n of data.nodes || []) {
            this.nodes.set(n.id, { id: n.id, role: n.role, person: n.person || '' });
        }
        this.commandEdges = (data.commandEdges || []).map((e) => ({ from: e.from, to: e.to }));
        this.coordEdges = (data.coordEdges || []).map((e) => ({ a: e.a, b: e.b }));
        this.levelOverrides = new Map(Array.isArray(data.levelOverrides) ? data.levelOverrides : []);
        this.nodeOffsets = new Map(Array.isArray(data.nodeOffsets) ? data.nodeOffsets : []);
        if (this.selectedNodeId && !this.nodes.has(this.selectedNodeId)) {
            this.selectedNodeId = null;
        }
        this._syncSeq();
    }

    pushHistory() {
        const snap = this.snapshot();
        if (this._history[this._history.length - 1] !== snap) {
            this._history.push(snap);
            if (this._history.length > 50) this._history.shift();
            this._future = [];
        }
    }

    canUndo() {
        return this._history.length > 0;
    }

    canRedo() {
        return this._future.length > 0;
    }

    undo() {
        if (!this.canUndo()) return false;
        this._future.push(this.snapshot());
        this.restore(this._history.pop());
        return true;
    }

    redo() {
        if (!this.canRedo()) return false;
        this._history.push(this.snapshot());
        this.restore(this._future.pop());
        return true;
    }

    _syncSeq() {
        let maxId = 0;
        for (const id of this.nodes.keys()) {
            const m = /^node_(\d+)$/.exec(id);
            if (m) maxId = Math.max(maxId, Number(m[1]));
        }
        this._seq = maxId + 1;
    }

    nextNodeId() {
        while (this.nodes.has(`node_${this._seq}`)) {
            this._seq += 1;
        }
        return `node_${this._seq++}`;
    }

    setTitleLines(lines) {
        this.pushHistory();
        const cleaned = lines
            .map((l) => String(l).replace(/\r?\n/g, ' ').trim().toUpperCase())
            .filter((_, idx) => idx < 3);
        this.titleLines = cleaned.length > 0 ? cleaned : ['STRUKTUR TATA KELOLA ORGANISASI'];
    }

    getLevels() {
        const levels = new Map();
        for (const id of this.nodes.keys()) {
            levels.set(id, this.levelOverrides.get(id) ?? 0);
        }

        const maxIter = this.nodes.size + 1;
        for (let iter = 0; iter < maxIter; iter++) {
            let changed = false;
            for (const edge of this.commandEdges) {
                if (!levels.has(edge.from) || !levels.has(edge.to)) continue;
                const nextLvl = levels.get(edge.from) + 1;
                if (nextLvl > levels.get(edge.to)) {
                    levels.set(edge.to, nextLvl);
                    changed = true;
                }
            }
            for (const edge of this.coordEdges) {
                if (!levels.has(edge.a) || !levels.has(edge.b)) continue;
                const maxLvl = Math.max(levels.get(edge.a), levels.get(edge.b));
                if (levels.get(edge.a) !== maxLvl) {
                    levels.set(edge.a, maxLvl);
                    changed = true;
                }
                if (levels.get(edge.b) !== maxLvl) {
                    levels.set(edge.b, maxLvl);
                    changed = true;
                }
            }
            if (!changed) break;
        }

        return levels;
    }

    addNode(role, person = '', parentId = null) {
        this.pushHistory();
        const id = this.nextNodeId();
        this.nodes.set(id, { id, role: role.trim() || 'Jabatan Baru', person: person.trim() });
        if (parentId && this.nodes.has(parentId)) {
            this.commandEdges.push({ from: parentId, to: id });
        }
        this.selectedNodeId = id;
        return id;
    }

    updateNode(id, role, person) {
        const node = this.nodes.get(id);
        if (!node) return;
        this.pushHistory();
        node.role = role.trim() || 'Jabatan';
        node.person = person.trim();
    }

    deleteNode(id) {
        if (!this.nodes.has(id)) return;
        this.pushHistory();

        const toDelete = new Set([id]);
        let added = true;
        while (added) {
            added = false;
            for (const e of this.commandEdges) {
                if (toDelete.has(e.from) && !toDelete.has(e.to)) {
                    toDelete.add(e.to);
                    added = true;
                }
            }
        }

        for (const delId of toDelete) {
            this.nodes.delete(delId);
            this.levelOverrides.delete(delId);
            this.nodeOffsets.delete(delId);
        }
        this.commandEdges = this.commandEdges.filter((e) => !toDelete.has(e.from) && !toDelete.has(e.to));
        this.coordEdges = this.coordEdges.filter((e) => !toDelete.has(e.a) && !toDelete.has(e.b));
        if (toDelete.has(this.selectedNodeId)) {
            this.selectedNodeId = null;
        }
    }

    setNodeOffset(nodeId, dx, dy) {
        if (!this.nodes.has(nodeId)) return;
        const rdx = Math.round(dx);
        const rdy = Math.round(dy);
        if (rdx === 0 && rdy === 0) {
            this.nodeOffsets.delete(nodeId);
        } else {
            this.nodeOffsets.set(nodeId, { dx: rdx, dy: rdy });
        }
    }

    clearNodeOffsets() {
        if (this.nodeOffsets.size === 0) return;
        this.pushHistory();
        this.nodeOffsets.clear();
    }

    setNodeLevel(nodeId, targetLevel) {
        if (!this.nodes.has(nodeId)) {
            return { ok: false, error: 'Jabatan tidak ditemukan.' };
        }
        const lvl = Number(targetLevel);
        if (!Number.isInteger(lvl) || lvl < 0) {
            return { ok: false, error: 'Level tidak valid.' };
        }
        this.pushHistory();
        // Lepas garis komando masuk agar tidak membentuk garis komando baru
        this.commandEdges = this.commandEdges.filter((e) => e.to !== nodeId);
        if (lvl === 0) {
            this.levelOverrides.delete(nodeId);
        } else {
            this.levelOverrides.set(nodeId, lvl);
        }
        const levels = this.getLevels();
        this.coordEdges = this.coordEdges.filter((e) => levels.get(e.a) === levels.get(e.b));
        return { ok: true };
    }

    addCommandEdge(fromId, toId) {
        if (!this.nodes.has(fromId) || !this.nodes.has(toId) || fromId === toId) {
            return { ok: false, error: 'Pilih dua jabatan yang berbeda.' };
        }
        if (this.getParent(toId)) {
            return { ok: false, error: 'Jabatan tujuan sudah memiliki atasan langsung.' };
        }
        // Cegah siklus: pastikan fromId bukan keturunan dari toId
        let cur = fromId;
        while (cur) {
            if (cur === toId) {
                return { ok: false, error: 'Tidak dapat menghubungkan: akan membentuk siklus hierarki.' };
            }
            cur = this.getParent(cur);
        }
        this.pushHistory();
        this.commandEdges.push({ from: fromId, to: toId });
        return { ok: true };
    }

    addCoordEdge(a, b) {
        if (!this.nodes.has(a) || !this.nodes.has(b) || a === b) {
            return { ok: false, error: 'Pilih dua jabatan yang berbeda.' };
        }
        const levels = this.getLevels();
        if (levels.get(a) !== levels.get(b)) {
            return {
                ok: false,
                error: 'Garis koordinasi ditolak: kedua jabatan harus berada pada level hierarki yang setara.',
            };
        }
        const exists = this.coordEdges.some(
            (e) => (e.a === a && e.b === b) || (e.a === b && e.b === a)
        );
        if (exists) {
            return { ok: false, error: 'Garis koordinasi antar kedua jabatan tersebut sudah ada.' };
        }
        this.pushHistory();
        this.coordEdges.push({ a, b });
        return { ok: true };
    }

    removeCoordEdge(a, b) {
        this.pushHistory();
        this.coordEdges = this.coordEdges.filter(
            (e) => !((e.a === a && e.b === b) || (e.a === b && e.b === a))
        );
    }

    getCoordPartners(nodeId) {
        const partners = [];
        for (const e of this.coordEdges) {
            if (e.a === nodeId) partners.push(e.b);
            else if (e.b === nodeId) partners.push(e.a);
        }
        return partners;
    }

    getParent(nodeId) {
        return this.commandEdges.find((e) => e.to === nodeId)?.from ?? null;
    }

    addPeerWithCoord(nodeId, role = 'Jabatan Setara', person = '') {
        if (!this.nodes.has(nodeId)) return null;
        this.pushHistory();
        const newId = this.nextNodeId();
        this.nodes.set(newId, { id: newId, role: role.trim() || 'Jabatan Setara', person: person.trim() });

        this.coordEdges.push({ a: nodeId, b: newId });
        this.selectedNodeId = newId;
        return newId;
    }

    getDescendants(nodeId) {
        const desc = new Set();
        const q = [nodeId];
        while (q.length > 0) {
            const cur = q.shift();
            for (const childId of this.getChildren(cur)) {
                if (!desc.has(childId)) {
                    desc.add(childId);
                    q.push(childId);
                }
            }
        }
        return desc;
    }

    setParent(nodeId, newParentId) {
        if (!this.nodes.has(nodeId)) {
            return { ok: false, error: 'Jabatan tidak ditemukan.' };
        }
        if (newParentId) {
            if (!this.nodes.has(newParentId) || newParentId === nodeId) {
                return { ok: false, error: 'Atasan tujuan tidak valid.' };
            }
            if (this.getDescendants(nodeId).has(newParentId)) {
                return { ok: false, error: 'Tidak dapat memindahkan ke bawah keturunannya sendiri.' };
            }
        }
        this.pushHistory();
        this.commandEdges = this.commandEdges.filter((e) => e.to !== nodeId);
        if (newParentId) {
            this.commandEdges.push({ from: newParentId, to: nodeId });
        }
        const levels = this.getLevels();
        this.coordEdges = this.coordEdges.filter((e) => levels.get(e.a) === levels.get(e.b));
        return { ok: true };
    }

    getChildren(nodeId) {
        return this.commandEdges.filter((e) => e.from === nodeId).map((e) => e.to);
    }

    getRoots() {
        const hasParent = new Set(this.commandEdges.map((e) => e.to));
        return Array.from(this.nodes.keys()).filter((id) => !hasParent.has(id));
    }
}
