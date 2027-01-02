# AGENTS.md — `/terpadu/tools/`

Direktori ini berisi alat-alat operasional mandiri di bawah proyek terpadu (`/terpadu/`).

## Daftar Sub-Alat
- `appstore/` — Repositori dan toko distribusi aplikasi lintas platform OS (Android, iOS, Windows, macOS, Linux).
- `lpj/` — Tool penyusunan Laporan Pertanggungjawaban (LPJ) configurable dengan akun berlingkup (*scope*), ekspor DOCX/PDF/Diff, cache server PHP, dan sinkronisasi Telegram Storage.

## Pewarisan Aturan (`/terpadu/AGENTS.md`)
Seluruh subproyek di bawah `/terpadu/tools/` wajib mematuhi aturan berikut:
1. **Isolasi Satu Arah:** Dilarang mengakses, merujuk, atau mengubah file/konfigurasi di proyek utama (di atas `/terpadu/`). Proyek utama diperbolehkan mengelola ke arah bawah.
2. **Gerbang Data Terpusat:** Seluruh penyimpanan objek (S3/Blomp) wajib melalui `/terpadu/data-gateway.php` (`Terpadu\DataGateway`) dan tidak boleh menggunakan klien S3 mandiri.
3. **Komponen Bersama Proyek Utama:** Wajib menautkan langsung Loading Overlay (dengan logo `/terpadu/tools/loading-overlay-logo.svg` untuk seluruh sub-alat di bawah `/terpadu/tools/`), Bug Report Overlay (`/components/bug-report-widget.js`), dan halaman error terpusat (`error.php` melalui `ukmi_respond_error()`).
4. **Standar UI & Routing:** Seluruh notifikasi/konfirmasi wajib menggunakan Modal UI (dilarang `alert()`, `confirm()`, `prompt()`), dan seluruh endpoint/tautan internal wajib menggunakan URL bersih tanpa ekstensi `.php`.
5. **Holistic SEO:** Seluruh subproyek wajib menerapkan 4 pilar Holistic SEO (Technical SEO, Content SEO, Authority SEO, dan UX/SXO) sesuai `AGENTS.md` utama, tanpa *thin content*.
