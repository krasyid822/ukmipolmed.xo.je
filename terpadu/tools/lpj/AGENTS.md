# AGENTS.md — Tool Penyusunan LPJ (`terpadu/tools/lpj`)

## 1. Tujuan

Membangun tool penyusunan LPJ yang **dapat dikonfigurasi (*programmable* / *configurable*)** untuk:
- Mempermudah proses penyusunan LPJ.
- Mengurangi typo perhitungan dan ketidakkonsistenan data.
- Mendukung berbagai jenis kebutuhan LPJ secara fleksibel: **MUBES**, **progja**, **muker**, khusus **divisi** tertentu, maupun khusus **sei** tertentu.

## 2. Cakupan Fase Awal (MVP)

Pengembangan awal berfokus pada **LPJ MUBES Divisi MAI (Ikhwan dan Akhwat)**.

> **Referensi Lokal Sementara**
> Contoh dokumen yang digunakan pada kepengurusan tahun lalu berada di:
> `/home/rasyidk/Unduhan/LPJ MUBES MAI 2025-2026.pdf`
>
> File ini berada di luar repositori (tidak portabel) dan kondisinya belum sempurna. Perlakukan sebagai **referensi lokal sementara** yang strukturnya **perlu diekstrak** ke dokumen referensi di dalam proyek agar dapat diacu secara konsisten saat pengembangan.

## 3. Model Akses & Parameter Akun

- **Login Terpusat**: Autentikasi Tool LPJ **WAJIB menggunakan halaman `/login` milik proyek utama** (dilarang membuat halaman login terpisah di dalam `terpadu/tools/lpj/`). Rute `/terpadu/tools/lpj/login` diarahkan `301` ke `/login`.
- Tool LPJ **hanya dapat diakses** menggunakan **akun LPJ** yang dikelola oleh admin melalui halaman `/admin` proyek utama.
- Setiap akun dibuat dengan **parameter lingkup (*scope*)** yang ditentukan oleh admin, sehingga satu akun hanya memiliki akses sesuai lingkup yang ditetapkan (misalnya kombinasi: jenis kegiatan `mubes` / `progja` / `muker` / `sei`, divisi, gender `ikhwan` / `akhwat`, dan periode kepengurusan).
- Pada tahap awal, akun dibuat untuk lingkup **LPJ MUBES Divisi MAI Ikhwan** dan **LPJ MUBES Divisi MAI Akhwat**.
- **Dokumen Bersama & Kolaborasi Realtime**: Akun **Ikhwan** dan **Akhwat** pada kombinasi `(jenis, divisi, periode)` yang sama mengarah ke **satu dokumen bersama** (`lpj_document_key`), bukan dokumen terpisah. Pemisahan dilakukan melalui **pembatasan akses edit per bagian/field** (`LpjAccessControl`), disertai **realtime sync** (patch field + heartbeat polling) serta indikator **kehadiran & kursor kolaborator (live cursor)**.

## 4. Format Output & Ekspor

- **Output Final**:
  - **DOCX**
  - **PDF**
- **Ekspor Progres Draf**:
  - Disediakan satu format khusus untuk ekspor progres draf (disarankan berbasis **diff** untuk melacak perubahan antar-revisi).

## 5. Penyimpanan Draf & Media

- **Draf LPJ**: disimpan sebagai **cache cepat di server PHP** selama proses penyusunan, lalu **sesekali disinkronkan ke Telegram Storage** melalui `storage_driver.php`.
- **Lampiran / Media**: wajib menggunakan **Telegram Storage** (`storage_driver.php`), bukan S3.

## 6. Aturan Teknis (Warisan dari Root `AGENTS.md`)

Seluruh implementasi di `terpadu/tools/lpj/` wajib mengikuti prinsip permanen proyek utama:
- **URL bersih** tanpa ekstensi `.php` untuk semua tautan, `<form action>`, `fetch()`, dan endpoint API.
- **Penanganan error HTTP** melalui `ukmi_respond_error()` → `error.php` (bukan `die()` atau halaman error HTML terpisah).
- **Komponen UI bersama**:
  - `components/loading-overlay.php`
  - `components/modal-ui.php` (`window.UkmiModal`) — dilarang menggunakan `alert()`, `confirm()`, atau `prompt()`.
  - `components/bug-report-inject.php` sebelum `</body>`.
- **SEO**: karena tool ini bersifat internal dan memerlukan login, pasang `noindex, nofollow` agar selaras dengan prinsip Holistic SEO situs utama.
- **Deploy & dokumentasi**: daftarkan seluruh file baru di `syn.sh` dan perbarui dokumentasi terkait di `/docs` saat implementasi berjalan.

## 7. Glosarium Istilah

- **mubes** = musyawarah besar
- **muker** = musyawarah kerja
- **lpj** = laporan pertanggungjawaban
- **progja** = program kerja
- **sei** = seksi kepanitiaan
- **mai** = divisi mentoring agama islam
