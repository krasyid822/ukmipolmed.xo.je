/**
 * storage-client.js — Klien sinkronisasi .mmd ke backend PHP/S3 dengan debounce 500ms.
 * Wajib menggunakan URL bersih ./api tanpa ekstensi .php.
 */

export class StorageClient {
    constructor(activeFile, onStatusChange) {
        this.activeFile = activeFile;
        this.onStatusChange = onStatusChange;
        this._timer = null;
    }

    async load() {
        this.onStatusChange('saving', 'Memuat dari S3...');
        const res = await fetch(`./api?file=${encodeURIComponent(this.activeFile)}`, {
            method: 'GET',
            headers: { Accept: 'application/json' },
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
            this.onStatusChange('error', data.error || 'Gagal memuat');
            throw new Error(data.error || 'Gagal memuat file .mmd');
        }
        this.onStatusChange('saved', data.storage === 'unconfigured' ? 'Mode Lokal (S3 belum diisi)' : 'Tersinkron');
        return data;
    }

    scheduleSave(mmdContent) {
        if (this._timer) clearTimeout(this._timer);
        this.onStatusChange('saving', 'Menyimpan...');
        this._timer = setTimeout(() => {
            this.saveNow(mmdContent);
        }, 500);
    }

    async saveNow(mmdContent) {
        try {
            const res = await fetch('./api', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify({
                    file: this.activeFile,
                    content: mmdContent,
                }),
            });
            const data = await res.json();
            if (!res.ok || !data.ok) {
                this.onStatusChange('error', data.error || 'Gagal menyimpan');
                return false;
            }
            this.onStatusChange('saved', 'Tersimpan ke S3');
            return true;
        } catch (err) {
            this.onStatusChange('error', 'Koneksi gagal');
            return false;
        }
    }
}
