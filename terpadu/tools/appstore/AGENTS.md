# AGENTS.md — `/terpadu/tools/appstore/`

Subproyek ini adalah repositori dan toko distribusi aplikasi lintas platform OS.

## Peran Pengguna & Alur Utama
1. **Admin Proyek Utama (`/admin`):**
   - Membuat dan mengelola akun pemilik toko aplikasi.
   - Sesuai prinsip isolasi satu arah (`/terpadu/AGENTS.md`), integrasi pembuatan akun dilakukan dari proyek utama ke arah bawah; `appstore` tidak boleh mengubah file atau konfigurasi proyek utama ke arah atas.
2. **Pemilik Akun Toko:**
   - Menambahkan dan memperbarui aplikasi tanpa mengunggah file biner paket ke server (karena batasan Telegram Bot API `getFile` maksimal 20 MB per file), melainkan melalui: **GitHub Release**, tautan **marketplace resmi platform OS**, atau **tautan rilis eksternal HTTPS** (misalnya GitLab, F-Droid, SourceForge).
   - Mengelola logo dan screenshot aplikasi (dikompresi ke AVIF/WebP).
3. **Pengunjung:**
   - Mengunduh aplikasi, memberikan rating, dan menulis komentar.

## Aturan Teknis & Pengelolaan Aset
1. **Penyimpanan Storage (`data-gateway.php`):**
   - Seluruh paket aplikasi, logo, screenshot, dan metadata wajib disimpan melalui `/terpadu/data-gateway.php` agar terisolasi di bawah prefix `ukmipolmed/terpadu/`. Dilarang menulis klien S3 mandiri atau menyimpan file biner permanen di luar gateway.
2. **Optimasi Gambar (AVIF):**
   - Screenshot dan aset gambar lainnya wajib dikompresi dan dioptimasi ke format **AVIF**.
   - Jika PHP/GD/Imagick di server tidak mendukung AVIF, lakukan konversi/kompresi di sisi klien (browser) sebelum unggah atau gunakan fallback otomatis ke **WebP**.
3. **Ekstraksi Logo Otomatis:**
   - Logo aplikasi diambil secara otomatis dari paket aplikasi untuk format yang mendukung ekstraksi (misalnya arsip berbasis ZIP seperti `.apk` dan `.ipa`).
   - Jika ekstraksi gagal atau format paket tidak mendukung, pemilik toko wajib mengunggah logo secara manual.
4. **Multi-OS, Ekstensi yang Diterima, & Badge Otomatis:**
   - Sistem otomatis mendeteksi OS, memberi badge, dan mengkategorikan aplikasi berdasarkan ekstensi paket:
     - **Android:** `.apk`, `.aab`
     - **iOS:** `.ipa`
     - **Windows:** `.exe`, `.msi`, `.msix`, `.zip`
     - **macOS:** `.dmg`, `.pkg`
     - **Linux:** `.deb`, `.rpm`, `.AppImage`, `.tar.gz`
   - Terapkan batas ukuran file maksimal per unggahan sesuai kapasitas server dan storage.
5. **Opsi Tautan Marketplace Resmi:**
   - Selain unggahan paket, sistem mendukung penambahan aplikasi menggunakan URL dari marketplace resmi platform OS dan otomatis mendeteksi OS, badge, serta kategorinya berdasarkan domain:
     - **Android:** Google Play Store (`play.google.com`)
     - **iOS / macOS:** Apple App Store (`apps.apple.com`)
     - **Windows:** Microsoft Store (`apps.microsoft.com`)
     - **Linux:** Flathub (`flathub.org`), Snapcraft (`snapcraft.io`)
   - Validasi ketat URL: wajib `https://` dan hanya menerima *whitelist* domain marketplace resmi di atas untuk mencegah *phishing* atau tautan berbahaya.
   - Aset visual (logo & screenshot) tetap disimpan melalui `/terpadu/data-gateway.php` dan dioptimasi ke AVIF (fallback WebP); pemilik toko mengisi manual jika tidak dapat diambil otomatis dari metadata tautan.
   - Di sisi pengunjung, tombol unduh mengarah langsung ke tautan marketplace resmi dengan atribut keamanan (`target="_blank" rel="noopener noreferrer"`).
6. **Kebijakan Penggunaan Wajar (Fair Usage Policy / FUP):**
   - Total penambahan/unggahan data ke server dibatasi maksimal **20 MB per hari** (mencakup logo dan screenshot).
   - Jika kuota harian terlampaui, sistem wajib menolak unggahan secara otomatis dan menampilkan pesan informatif melalui **Modal UI**.

## Keamanan, Moderasi, & Standar UI/Error
1. **Keamanan Unggahan & Akses:**
   - Validasi ketat ekstensi dan tipe MIME; tolak file skrip atau eksekutabel server (seperti `.php`, `.phtml`, `.sh` di webroot).
   - Cegah IDOR: pemilik toko hanya dapat mengubah atau menghapus aplikasi miliknya sendiri.
2. **Moderasi Rating & Komentar:**
   - Terapkan sanitasi input/output (anti-XSS), rate limiting / anti-spam, pembatasan 1 rating per pengguna/perangkat per aplikasi, serta kemampuan moderasi/hapus komentar oleh pemilik toko atau admin.
3. **Komponen Bersama & Standar UI:**
   - Wajib menggunakan **Loading Overlay** (dengan logo `/terpadu/tools/loading-overlay-logo.svg`), **Bug Report Overlay** (`/components/bug-report-widget.js`), dan **`error.php`** (melalui `ukmi_respond_error()` dari `security_helper.php`).
   - Seluruh alert dan konfirmasi wajib menggunakan **Modal UI** (dilarang `alert()`, `confirm()`, `prompt()`).
   - Seluruh endpoint, form action, dan tautan internal wajib menggunakan URL bersih tanpa ekstensi `.php`.

## Holistic SEO (Wajib)
Setiap halaman publik dan fitur di `appstore` wajib menerapkan 4 pilar Holistic SEO:
1. **Technical SEO:**
   - Sertakan schema JSON-LD (`SoftwareApplication` / `MobileApplication`, `AggregateRating`, `Review`) pada halaman detail aplikasi.
   - Terapkan tag `canonical`, URL bersih tanpa `.php`, optimasi Core Web Vitals (aset AVIF/WebP, *lazy loading* gambar), serta keamanan HTTP dan validasi unggahan.
2. **Content SEO:**
   - Pastikan setiap halaman aplikasi memiliki metadata `<title>` dan `<meta name="description">` yang unik, deskripsi yang informatif dan ramah AEO & GEO, serta bebas dari *thin content* atau duplikasi.
3. **Authority SEO (E-E-A-T):**
   - Tampilkan informasi yang jelas dan tepercaya mengenai pemilik toko/pengembang, versi aplikasi, tanggal pembaruan, ukuran file, dan platform OS yang didukung.
4. **UX / SXO:**
   - Gunakan desain *mobile-first*, `alt` text yang deskriptif pada logo dan seluruh screenshot aplikasi, serta navigasi dan keterbacaan yang baik.
