# AGENTS.md — Panduan Permanen Proyek ukmipolmed.xo.je

## PRINSIP UTAMA — JANGAN PERNAH DILUPAKAN

**HOLISTIC SEO (SEO Holistik / Optimasi Pencarian Menyeluruh)**

Setiap keputusan teknis, konten, dan desain WAJIB berpegang pada prinsip
Holistic SEO — bukan hanya SEO teknis, tetapi menyeluruh atas 4 pilar:

1. **Technical SEO** — schema JSON-LD, canonical, hreflang, URL bersih,
   sitemap/robots, Core Web Vitals, keamanan (HTTPS, headers, blokir file sensitif).
2. **Content SEO** — long tail keyword, content silo, TOFU/MOFU/BOFU, AEO, GEO.
3. **Authority SEO** — E-E-A-T (Experience, Expertise, Authoritativeness,
   Trustworthiness), sameAs ke sosial media, konsistensi brand.
4. **UX / SXO** — Core Web Vitals, mobile-first, alt text, keterbacaan,
   pengalaman pengguna yang baik.

### Aturan yang tidak boleh dilanggar
- Jangan pernah menambah **thin content** atau konten yang membunuh SEO
  (duplikat, keyword stuffing, konten tanpa nilai) demi mengisi halaman.
- Setiap perubahan harus menjaga keseimbangan keempat pilar di atas.
- AEO & GEO adalah bagian dari Holistic SEO (optimasi era AI), bukan terpisah.

Prinsip ini bersifat **PERMANEN** dan tidak boleh dihapus/direset.

## PRINSIP PERMANEN — DIREKTORI ROOT FTP (JANGAN SALAH)

**ROOT FTP PRODUKSI = `ftp://ftpupload.net/ukmipolmed.xo.je/htdocs/`**

- Path dokumen web (docroot) di server adalah `/ukmipolmed.xo.je/htdocs/`.
- **BUKAN** `/htdocs` (itu hanya relatif setelah login).
- Semua operasi tarik/upload/hapus file di FTP (lftp mirror, put, rm) WAJIB
  memakai path ini.
- File aplikasi (index.php, blog.php, data.json, dst.) tinggal langsung di
  bawah `/ukmipolmed.xo.je/htdocs/`.
- Prinsip ini bersifat **PERMANEN** dan tidak boleh diubah/direset.

## PRINSIP PERMANEN — URL BERSIH TANPA EKSTENSI `.php`

- Semua `fetch()`, `<form action>`, tautan internal, dan endpoint API **WAJIB** menggunakan URL bersih tanpa ekstensi `.php` (contoh: `/bug-report`, bukan `/bug-report.php`) agar tidak terkena redirect `301` yang mengubah `POST` menjadi `GET` dan menghilangkan body request.
- Di `.htaccess` maupun `router.php`, redirect `301` untuk menghilangkan `.php` **HARUS** hanya berlaku untuk metode `GET` (`REQUEST_METHOD === 'GET'`). Request non-`GET` (seperti `POST`) wajib diteruskan langsung ke file `.php` terkait tanpa redirect.

## PRINSIP PERMANEN — ISTILAH MODE AKSES TINGGI (HALAMAN ADMIN)

- Di halaman admin, kolom/bagian untuk membuka pengaturan yang memerlukan input ulang kata sandi (kredensial admin, divisi kepengurusan, dan reset insight) disebut **mode akses tinggi** (bukan *superadmin*).

## PRINSIP PERMANEN — MODAL UI UNTUK SEMUA ALERT & KONFIRMASI (WAJIB)

- Seluruh notifikasi, alert, dan dialog konfirmasi **WAJIB** menggunakan komponen **Modal UI bersama** melalui `components/modal-ui.php` (`components/modal-ui.css` + `components/modal-ui.js`) dengan API tunggal `window.UkmiModal` (alias kompatibilitas `window.Modal`).
- **Dilarang** menggunakan dialog bawaan browser (`alert()`, `confirm()`, `prompt()`).

## PRINSIP PERMANEN — PERBEDAAN PATH MODUL MENTORING (LOKAL VS PRODUKSI)

- Path lokal modul mentoring: `terpadu/mentoring-agama-islam/kelola-kelompok-mentoring`
- Path produksi modul mentoring: `terpadu/mai/mentoring`
- **Dilarang** meng-hardcode path lokal di kode proyek utama (HTML, PHP, JS, CSS); selalu gunakan deteksi dinamis (`is_dir(__DIR__ . '/terpadu/mai/mentoring')` dengan fallback ke `/terpadu/mentoring-agama-islam/kelola-kelompok-mentoring`).
- Operasi deploy/FTP modul mentoring tetap mengarah ke `/ukmipolmed.xo.je/htdocs/terpadu/mai/mentoring`.

## PRINSIP PERMANEN — SEMUA ERROR HTTP DIARAHKAN KE `error.php` (DAPAT DIKUSTOM)

- Setiap respons error HTTP (`http_response_code(>= 400)`) maupun penghentian error (`die(...)` / `exit(...)` dengan pesan error) di seluruh file PHP **WAJIB** diarahkan ke `error.php` melalui satu helper terpusat `ukmi_respond_error()` (dari `security_helper.php`), bukan `http_response_code(...); exit;` polos, `die(...)`, atau halaman HTML error terpisah.
- Halaman atau fitur yang memiliki tampilan/halaman error HTML sendiri — meskipun tidak memanggil `http_response_code()` — **WAJIB** dimigrasikan ke `error.php` melalui `ukmi_respond_error()` dengan kustomisasi `$GLOBALS['UKMI_ERROR_OPTIONS']`.
- Pemanggil diberi keleluasaan mengkustom tampilan `error.php` melalui `$GLOBALS['UKMI_ERROR_OPTIONS']` (`status`, `headline`, `message`, `subdesc`, `brand`, `badge`, `actions`, `extra_html`).
- Setiap file PHP yang memanggil `ukmi_respond_error()` atau `ukmi_is_browser_document_request()` **WAJIB** memastikan `security_helper.php` sudah di-`require_once` (baik langsung di file tersebut maupun lewat bootstrap/guard-nya).
- Untuk endpoint media/file/API JSON/maintenance: tetap kirim respons biner/kosong/JSON saat dipanggil oleh `<img>`, `fetch()`, AJAX, atau skrip/CLI, dan tampilkan `error.php` berkustom saat dibuka langsung sebagai dokumen browser (`ukmi_is_browser_document_request()`).
- **Anti-hijack `5xx` pada dokumen HTML browser**: `ukmi_respond_error()` dan `error.php` wajib mengirim status HTTP `200` di wire disertai header `X-UKMI-Error-Status: <status>`, `X-Robots-Tag: noindex, nofollow`, dan `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` agar Cloudflare, InfinityFree (OpenResty), dan browser tidak mengganti halaman `error.php` dengan halaman error bawaan. Error `4xx` dan request non-dokumen/API/CLI tetap mempertahankan status HTTP aslinya demi SEO dan kontrak API.
- **Handler global PHP**: `ukmi_register_error_handlers()` di `security_helper.php` (aktif untuk non-CLI) wajib menangkap *uncaught exception* dan *fatal PHP error* lalu mengarahkannya ke `error.php` dengan ringkasan diagnostik (`extra_html`) agar penyebab error mudah dilacak.

## PRINSIP PERMANEN — CACHE BUSTING & PEMERIKSAAN FILE SERVER UNTUK SETIAP UPDATE BREAKING CHANGES

- **Setiap perubahan yang menciptakan file baru termasuk dalam kategori *breaking changes***, sehingga wajib memenuhi seluruh ketentuan di bawah ini (cache-busting jika memengaruhi aset statis/Service Worker, pemeriksaan kelengkapan file di server FTP `/ukmipolmed.xo.je/htdocs/`, serta pendaftaran file baru di skrip sinkronisasi `syn.sh`).
- Setiap perubahan yang bersifat *breaking changes* atau mengubah perilaku pada aset statis (JS, CSS, Service Worker, dll.) **WAJIB** disertai cache-busting:
  - Naikkan/perbarui query string versi (`?v=...`) pada seluruh referensi `<script>` / `<link>` terkait.
  - Perbarui `CACHE_VERSION` dan daftar aset di `sw.js` apabila aset tersebut di-cache oleh Service Worker.
- Bersamaan dengan cache-busting, **WAJIB** menjalankan pemeriksaan kelengkapan file di server FTP (`/ukmipolmed.xo.je/htdocs/`) dan memastikan seluruh file baru maupun yang diubah sudah terdaftar di skrip sinkronisasi (`syn.sh`) agar tidak ada file yang tertinggal saat upload.

## PRINSIP PERMANEN — PEMBARUAN SEGERA DOKUMENTASI (`/docs`)

- Setiap perubahan pada kode, fitur, alur penggunaan, arsitektur, konfigurasi, URL/endpoint, istilah, atau perilaku sistem yang memengaruhi informasi yang disampaikan di folder `/docs` **WAJIB segera diperbarui** pada kesempatan yang sama (tidak ditunda).
- Pembaruan dokumentasi wajib mematuhi ketentuan di `docs/AGENTS.md`:
  - Perbarui halaman kanonik `.md` terkait di `/docs` (prinsip *Single Source of Truth*: 1 topik = 1 halaman kanonik, tanpa duplikasi).
  - Perbarui *front matter* `last_modified_at` pada setiap halaman dokumentasi yang diubah.
  - Jika ada penambahan, penghapusan, atau perubahan struktur/judul topik, turut perbarui navigasi (`docs/_data/navigation.yml`) dan indeks ramah-LLM (`docs/llms.txt`).
- Pastikan folder `/docs` tetap dikecualikan dari upload FTP produksi (`syn.sh`) karena publikasi dokumentasi ditangani oleh GitHub Pages (`https://docs.ukmipolmed.my.id`).

## Rujukan
- Detail audit & temuan lengkap: `TEMUAN.TXT`
- Panduan konsep SEO (AEO, GEO, longtail, schema, E-E-A-T, content silo,
  TOFU/MOFU/BOFU, alt/anchor text) tersedia di `TEMUAN.TXT` Bagian 3.

## PRINSIP PERMANEN — LOADING OVERLAY BERSAMA UNTUK SEMUA SUBPROYEK

- Seluruh halaman pada proyek utama maupun semua subproyek di bawah `/terpadu/` **WAJIB** menggunakan komponen loading overlay bersama `components/loading-overlay.php` (dilarang membuat markup/CSS/JS loading overlay sendiri).
- Bagian yang boleh dikustomisasi per subproyek hanyalah **logo** (`logoSrc`, `logoWebpSrc`, `logoAlt` pada `$ukmiLoadingOverlayConfig`); struktur, animasi, CSS (`/components/loading-overlay.css`), dan skrip tetap mengikuti komponen bersama.

## PRINSIP PERMANEN — OVERLAY LAPOR BUG BERSAMA UNTUK SEMUA HALAMAN

- Setiap halaman web (publik maupun internal) yang merender antarmuka HTML **WAJIB** menyisipkan komponen overlay lapor bug bersama `<?php require __DIR__ . '/components/bug-report-inject.php'; ?>` sebelum tag penutup `</body>`.
- Dilarang membuat tombol/overlay lapor bug terpisah; gunakan `components/bug-report-inject.php` agar tersedia konsisten di seluruh halaman.

## PRINSIP PERMANEN — PENYIMPANAN MEDIA MENGGUNAKAN TELEGRAM STORAGE (BUKAN S3)

- Proyek ini **sudah tidak menggunakan S3 (Blomp S3)** lagi.
- Seluruh penyimpanan file dan media (termasuk lampiran screenshot bug report, foto, dan dokumen) diarahkan ke **Telegram Storage** melalui `storage_driver.php`.
- Nama file/fungsi `s3_*` (`s3_helper.php`, `s3_put_binary()`, `s3_available()`, dll.) hanyalah *wrapper* kompatibilitas lama; jangan menyebut atau mengasumsikan penyimpanan proyek menggunakan S3.
- **`syn.sh` tidak cukup untuk upload media ke Telegram Storage** karena dua penyebab:
  1. `syn.sh` hanya menyinkronkan file kode/statis ke FTP (`/ukmipolmed.xo.je/htdocs/`) dan **tidak** mengunggah media dari `.local-s3/` ke Telegram Storage (`storage_put()`).
  2. `storage_index.json` dan `.local-s3/` sengaja dikecualikan (`--exclude-glob`) oleh `syn.sh` agar sinkronisasi kode tidak menimpa data runtime di produksi. Oleh karena itu, upload media dari lokal **wajib** menggunakan `storage_put()` (dari `storage_driver.php`) lalu mendorong `storage_index.json` ke produksi dengan `./scripts/push_storage_runtime.sh` — **jangan** menyarankan `syn.sh` untuk upload media ke Telegram Storage.

## PRINSIP PERMANEN — UI TOMBOL TERGRUP UNTUK AKSI BERKAITAN

- Beberapa tombol aksi yang saling berkaitan (mis. **Buka Form** + ikon **Salin Link**, atau tombol aksi pada satu baris/kartu) **WAJIB** dibungkus komponen **tombol tergrup** `.ui-btn-group` (didefinisikan di `public/assets/css/style.css`, dengan override tema terang), bukan tombol terpisah dengan jarak antar-tombol.
- Tombol hanya-ikon (mis. salin ke klipboard) wajib memiliki `title` dan `aria-label`.
- Dilarang membuat gaya grup tombol sendiri; gunakan `.ui-btn-group` bersama agar konsisten di tema gelap maupun terang.

## PRINSIP PERMANEN — DROPDOWN KUSTOM (SEARCHABLE SELECT)

- Seluruh elemen `<select>` pada modul mentoring (termasuk halaman admin/pengaturan) **WAJIB** menggunakan komponen dropdown kustom `public/assets/js/searchable-select.js` (atribut `data-searchable` + inisialisasi `initSearchableSelect()`), bukan dropdown bawaan browser polos.

## PRINSIP PERMANEN — HALAMAN KRUSIAL MODUL MENTORING

- Halaman-halaman berikut adalah **halaman krusial** yang wajib selalu berfungsi tanpa error (tidak boleh HTTP 500 atau gagal memuat/menyimpan data):
  1. **Input Laporan Mentoring** (`index.php` + `submit.php`, `/terpadu/mai/mentoring/`)
  2. **Pendaftaran Mentoring** (`daftar.php`, `/terpadu/mai/mentoring/daftar`)
  3. **Kelola Data Master Mentoring** (`master/index.php` + `api.php`, `/terpadu/mai/mentoring/master`)
- Setiap perubahan pada file-file di atas, `MasterData`, `MasterSchema`, `ProfilePhoto`, `bootstrap.php`, routing, maupun aset terkait **WAJIB** diverifikasi menyeluruh:
  - Pemeriksaan sintaks PHP (`php -l`) pada file yang diubah.
  - Memastikan seluruh pemanggilan metode `MasterData` (mis. `loadAll()`, `transaction()`, `enqueueRegistrant()`) dan nama koleksi `MasterSchema` (`registrants`, `mentees`, `mentors`, `teams`) benar dan valid.
  - Uji alur pengiriman form/API (`POST` pendaftaran termasuk validasi, cek duplikat, merge data duplikat, dan simpan baru; `POST` laporan; serta kesiapan halaman/API master data) sebelum dianggap selesai atau di-deploy.
