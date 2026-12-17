# Panduan Kontributor (`CONTRIBUTING.md`)

Selamat datang! Dokumen ini menjelaskan sistem kerja kolaborasi di repositori **ukmipolmed.xo.je** agar kontributor dapat bekerja paralel tanpa dilema *merge conflict*.

---

## 1. Filosofi Kerja (Pull-Request Driven)

Repositori ini mengikuti pola kerja **Pull-Request Driven** (ala Linus Torvalds):
- Branch `main` **selalu stabil dan terlindungi** (tidak ada *direct push* ke `main`).
- Semua perubahan — sekecil apa pun — masuk melalui **branch fitur pendek** dan **Pull Request (PR)**.
- Maintainer (`@krasyid822`) me-review dan melakukan merge ke `main` setelah lolos pengecekan.

---

## 2. Daftar Slot Kerja Terbuka

Untuk mencegah dua orang mengedit file yang sama secara bersamaan, pekerjaan dibagi menjadi 6 domain (9 slot independen). Saat ini seluruh slot masih **terbuka (kosong)** dan siap diklaim.

| Slot | Area / Domain | Status | Cakupan File Utama |
| :--- | :--- | :--- | :--- |
| **Slot 1** | Publik & SEO | Terbuka (Kosong) | `index.php`, `blog.php`, `faq.php`, `penulis.php`, `sitemap.php`, `seo_cache.php`, `seo_corrector_helper.php`, `components/beranda-*.php`, `components/blog-*.php`, `components/faq-*.php` |
| **Slot 2** | Panel Admin & Penulis | Terbuka (Kosong) | `admin.php`, `penulis-panel.php`, `components/pengelola-*.php`, `components/korektor-seo.php`, `components/kredensial-admin.php`, `components/divisi-kepengurusan.php`, `components/penulis-panel-scripts.php` |
| **Slot 3** | Layanan & Interaksi | Terbuka (Kosong) | `kotak-saran.php`, `kotak_saran_store.php`, `asesmen.php`, `assessments_*.php`, `bug-report.php`, `status.php`, `components/kotak-saran-scripts.php`, `components/kelola-kotak-saran.php`, `components/status-scripts.php`, `components/bug-report-*` |
| **Slot 4A** | Terpadu — Kelola Kelompok Mentoring | Terbuka (Kosong) | `terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/` |
| **Slot 4B** | Terpadu — Kelola Pembentukan Mentor | Terbuka (Mangkrak — butuh dilanjutkan) | `terpadu/mentoring-agama-islam/kelola-pembentukan-mentor/` |
| **Slot 4C** | Terpadu — Tools Operasional | Terbuka (Kosong) | `terpadu/tools/` (selain `appstore/`) |
| **Slot 4D** | Terpadu — AppStore | Terbuka (Kosong) | `terpadu/tools/appstore/` |
| **Slot 5** | Dokumentasi | Terbuka (Kosong) | `docs/` |
| **Slot 6** | UI & Styling | Terbuka (Kosong) | `style.css`, `components/ui-modal.js`, `components/loading-overlay.css`, `components/loading-overlay.php` |
| **Core** | Core & Infrastruktur | Maintainer (`@krasyid822`) | `security_helper.php`, `storage_driver.php`, `s3_helper.php`, `hosting_storage_helper.php`, `.htaccess`, `router.php`, `syn.sh`, `header.php`, `AGENTS.md`, `.github/`, `terpadu/data-gateway.php`, `terpadu/terpadu-syn.sh` |

### Cara Mengklaim Slot
1. Buka **Issue** baru (atau langsung buat **PR**) untuk mendaftarkan username GitHub Anda.
2. Ganti `@krasyid822` pada bagian `# [OPEN SLOT ...]` yang diinginkan di `.github/CODEOWNERS` dengan `@username` Anda.

---

## 3. Alur Git Wajib

1. **Sinkronkan `main` sebelum mulai:**
   ```bash
   git checkout main
   git pull --rebase origin main
   ```
2. **Buat branch baru dengan format penamaan:**
   - Fitur: `feat/<slot>-<ringkas>` (contoh: `feat/slot1-pencarian-blog`)
   - Perbaikan bug: `fix/<slot>-<ringkas>` (contoh: `fix/slot3-filter-saran`)
   - Dokumentasi: `docs/<topik>` (contoh: `docs/panduan-penulis`)
3. **Kerjakan perubahan kecil & fokus:**
   - Jangan mencampur PR fitur dengan *refactor* atau format ulang seluruh file.
   - Pastikan hanya menyentuh file di slot yang Anda kerjakan.
4. **Rebase sebelum push & buat Pull Request:**
   ```bash
   git pull --rebase origin main
   git push -u origin <nama-branch>
   ```
   Lalu buka Pull Request ke `main` dan isi template PR yang tersedia.

---

## 4. Aturan Anti-Merge-Conflict

- **Koordinasi sebelum menyentuh `style.css`:** Jika Anda menambah class CSS di luar Slot 6, beri catatan di PR atau koordinasikan dengan pemilik Slot 6.
- **Jangan sentuh file Core/Infra (`syn.sh`, `.htaccess`, `router.php`, `security_helper.php`)** tanpa diskusi di Issue terlebih dahulu.
- **Jangan commit file runtime atau rahasia:** `data.json`, `default.json`, `storage_config.php`, `storage_index.json`, `.env`, dll. sudah diabaikan oleh `.gitignore`.
- **Patuhi aturan proyek di `AGENTS.md`:** gunakan URL bersih tanpa `.php`, gunakan Modal UI (`.modal-overlay`) untuk alert/konfirmasi, dan arahkan error HTTP ke `error.php` via `ukmi_respond_error()`.

---

## 5. Setup Lingkungan Lokal

1. Salin file contoh konfigurasi:
   ```bash
   cp default.json.example default.json
   cp storage_config.php.example storage_config.php
   ```
2. Jalankan server lokal:
   ```bash
   ./localhost.sh
   ```

---

## 6. Aktivasi Proteksi Branch `main` (Khusus Maintainer)

Untuk mengaktifkan proteksi penuh di GitHub:
1. Buka **Settings → Branches → Add branch protection rule** (atau **Rulesets**).
2. Isi **Branch name pattern**: `main`.
3. Centang opsi berikut:
   - **Require a pull request before merging**
   - **Require review from Code Owners**
   - **Require branches to be up to date before merging**
   - *(Opsional)* **Do not allow bypassing the above settings** (agar maintainer juga wajib lewat PR).
4. Simpan perubahan.
