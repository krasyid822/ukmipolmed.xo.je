# AGENTS.md - folder /terpadu/

## Ruang Lingkup & Isolasi Proyek (Satu Arah)
Direktori ini (proyek terpadu) dan seluruh sub-folder di dalamnya menerapkan **isolasi satu arah** terhadap proyek utama (folder/repository di atasnya):

* **Arah Ke Atas (Dilarang):** Proyek di dalam folder ini tidak diizinkan mengakses, mengubah, atau mengutak-atik proyek di atasnya.
* **Arah Ke Bawah (Diizinkan):** Proyek utama di atas folder ini memiliki hak akses penuh dan diperbolehkan membaca, mengelola, atau memodifikasi isi di dalam direktori proyek terpadu ini.

Sebagai AI coding agent yang bekerja di dalam konteks direktori ini, Anda **WAJIB** mematuhi aturan berikut:
1. **Batas Konteks & Modifikasi:** Jangan membaca, merujuk, mengimpor, atau memodifikasi file, konfigurasi, skema database, maupun dependency yang berada di folder proyek di atas direktori ini tanpa instruksi eksplisit.
2. **Kemandirian Konfigurasi:** Gunakan file konfigurasi lokal (`.json`, dll.) yang ada di dalam sub-direktori proyek masing-masing. Jangan menimpa atau bergantung pada variabel lingkungan milik proyek di atasnya.
3. **Alur Kerja Terpisah:** Anggap setiap sub-proyek di bawah folder ini sebagai entitas mandiri yang tidak berbagi *state*, migrasi database, atau *build pipeline* dengan proyek di atasnya.

---

## Aturan Penyimpanan Objek (S3 / Object Storage)
Jika terdapat proyek di bawah folder ini yang mengimplementasikan penyimpanan berbasis S3 (blomp atau layanan S3-compatible lainnya):

* **Wajib Isolasi Prefix/Direktori:** Seluruh file atau objek yang diunggah **HARUS** ditempatkan di dalam direktori/prefix khusus berikut sebagai root bucket nya:
  ```text
  /ukmipolmed/terpadu/
  ```

---

## PRINSIP PERMANEN — GERBANG DATA TERPUSAT (`data-gateway.php`)

Seluruh aliran data ke penyimpanan objek (S3 / Blomp) untuk setiap subproyek terisolasi di bawah `/terpadu/` **WAJIB** melalui `/terpadu/data-gateway.php` (`Terpadu\DataGateway`):

1. **Dilarang Klien S3 Mandiri:** Subproyek di bawah `/terpadu/` dilarang mengimplementasikan klien S3 sendiri atau mem-bypass `data-gateway.php`.
2. **Isolasi Otomatis per Subproyek:** `data-gateway.php` secara otomatis mengisolasi setiap subproyek ke dalam folder tersendiri di bawah `ukmipolmed/terpadu/<subproyek>/` (baik lewat `DataGateway::forSubproject()` maupun `DataGateway::fromDirectory()`), serta menolak *path traversal* (`..`, `.`, null byte).
3. **Pembuatan Folder Terisolasi Otomatis:** `data-gateway.php` menyediakan `ensureIsolatedFolder()` untuk membuat *directory marker* S3 (`0-byte` objek dengan `Content-Type: application/x-directory`) secara otomatis di bawah `ukmipolmed/terpadu/<subproyek>/`.
4. **Batas Isolasi Satu Arah:** `data-gateway.php` tidak boleh mengakses atau memodifikasi file apa pun di luar `/terpadu/`.

---

## PRINSIP PERMANEN — KOMPONEN BERSAMA PROYEK UTAMA (LOADING OVERLAY, BUG REPORT OVERLAY, & `error.php`)

Sebagai pengecualian eksplisit terhadap isolasi satu arah, seluruh subproyek di bawah `/terpadu/` **WAJIB** menggunakan dan menautkan (*link/require*) langsung komponen berikut dari proyek utama — **dilarang menduplikat/menyalin** kodenya ke dalam subproyek:

1. **Loading Overlay:** Wajib dipakai pada setiap proses *load* (muat/navigasi halaman maupun operasi asinkron). Bagian yang boleh dikustomisasi per subproyek hanyalah **logo**.
2. **Bug Report Overlay:** Wajib dipasang pada setiap subproyek dengan menautkan skrip proyek utama (`/components/bug-report-widget.js`). Bagian yang boleh dikustomisasi per subproyek hanyalah **posisi** tombol/overlay.
3. **Halaman Error Terpusat (`error.php`):** Dilarang membuat halaman error HTML sendiri. Seluruh respons error wajib memanggil `error.php` milik proyek utama (melalui `ukmi_respond_error()` dari `security_helper.php`) dengan kustomisasi melalui `$GLOBALS['UKMI_ERROR_OPTIONS']` (`status`, `headline`, `message`, `subdesc`, `brand`, `badge`, `actions`, `extra_html`).

## PRINSIP PERMANEN — CACHE BUSTING & PEMERIKSAAN FILE SERVER UNTUK SETIAP UPDATE BREAKING CHANGES

- **Setiap perubahan yang menciptakan file baru termasuk dalam kategori *breaking changes***, sehingga wajib memenuhi seluruh ketentuan di bawah ini (cache-busting jika memengaruhi aset statis/Service Worker, pemeriksaan kelengkapan file di server FTP, serta pendaftaran file baru di skrip sinkronisasi).
- Setiap perubahan yang bersifat *breaking changes* atau mengubah perilaku pada aset statis (JS, CSS, Service Worker, dll.) **WAJIB** disertai cache-busting:
  - Naikkan/perbarui query string versi (`?v=...`) pada seluruh referensi `<script>` / `<link>` terkait.
  - Perbarui `CACHE_VERSION` dan daftar aset di `sw.js` apabila aset tersebut di-cache oleh Service Worker.
- Bersamaan dengan cache-busting, **WAJIB** menjalankan pemeriksaan kelengkapan file di server FTP dan memastikan seluruh file baru maupun yang diubah sudah terdaftar di skrip sinkronisasi agar tidak ada file yang tertinggal saat upload.
