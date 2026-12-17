Buatkan mekanisme pembuatan dan pengelolaan **akun pemilik toko aplikasi** untuk subproyek `/terpadu/tools/appstore/` di halaman `/admin`.
  
### Konteks & Arsitektur (Isolasi Satu Arah)
- Proyek utama diperbolehkan mengelola ke arah bawah ke `/terpadu/tools/appstore/`, sedangkan `appstore` tidak boleh mengakses atau mengubah file/konfigurasi proyek utama ke arah atas. 
- Agar `appstore` dapat memverifikasi login pemilik toko secara mandiri tanpa menyentuh file proyek utama, simpan data akun pemilik toko melalui **`/terpadu/data-gateway.php`**         
(`Terpadu\DataGateway`) pada prefix terisolasi `ukmipolmed/terpadu/tools/appstore/` (misalnya objek `accounts.json`).

### Fitur yang Dibutuhkan di `/admin`
1. **Penempatan & Akses:**
    - Tambahkan bagian/tab manajemen **Akun Toko AppStore** di halaman `/admin` (lindungi aksi sensitif seperti pembuatan/reset/hapus akun di bawah **mode akses tinggi** jika sesuai     
    dengan pola pengelolaan kredensial admin yang ada).
2. **Operasi Akun Pemilik Toko:**
    - **Buat akun baru:** input nama toko/pengembang, username (unik, lowercase/alphanumeric), kata sandi (wajib di-hash menggunakan `password_hash()` dengan `PASSWORD_DEFAULT`), dan    
    status (`active`/`suspended`).
    - **Lihat daftar akun:** tampilkan daftar akun toko beserta nama toko, username, status, dan tanggal dibuat/diperbarui.
    - **Kelola akun:** ubah status (aktifkan/nonaktifkan), reset kata sandi, dan hapus akun.
3. **Skema Data Akun (`accounts.json` via `data-gateway.php`):**
    - Simpan struktur yang jelas dan konsisten, misalnya per akun memuat: `id` (UUID/unik), `username`, `store_name`, `password_hash`, `status` (`active` | `suspended`), `created_at`,   
    `updated_at`.
    - Jangan pernah mengembalikan `password_hash` ke respons frontend/API.

### Standar Wajib Proyek Utama
- **URL Bersih:** Seluruh endpoint API, `fetch()`, dan `<form action>` wajib menggunakan URL bersih tanpa ekstensi `.php`.
- **Modal UI & Loading Overlay:** Seluruh notifikasi, alert, dan konfirmasi wajib menggunakan komponen **Modal UI** (dilarang `alert()`, `confirm()`, `prompt()`), serta tampilkan       
**Loading Overlay** saat operasi asinkron.
- **Penanganan Error:** Semua error HTTP diarahkan ke `error.php` melalui `ukmi_respond_error()` (dari `security_helper.php`); untuk endpoint API/AJAX tetap kirim JSON terstruktur.     
- **Keamanan:** Terapkan validasi CSRF, sanitasi input/output, validasi keunikan username, dan proteksi akses hanya untuk admin terautentikasi.
- **Breaking Changes & Sinkronisasi:** Jika menambah file baru atau mengubah aset statis (JS/CSS), lakukan cache-busting (`?v=...`, `sw.js` jika terkait), daftarkan file baru di        
`syn.sh`, dan periksa kelengkapan file FTP `/ukmipolmed.xo.je/htdocs/`.
- **Dokumentasi:** Perbarui dokumentasi terkait di `/docs` (beserta `last_modified_at`, dan `docs/_data/navigation.yml` / `docs/llms.txt` bila ada perubahan struktur). 
    
Setelah selesai, berikan ringkasan endpoint yang dibuat serta struktur pasti objek `accounts.json` agar dapat langsung dipakai oleh sistem login di `/terpadu/tools/appstore/`.

menggunakan akun yang sama dngan akun penulis. menggunakan /upload-aplikasi untuk membuka proyek ini. admin mengatur tiap akun diizinkan menulis, menggunakan appstore atau tidak di pengaturan akunnya dihalaman admin. jika akun sudah diloginkan saat membuka /login akan membuka landing page daftar proyek yang bisa diakses dengan akun itu.
lalu sama seperti sistem komentar biasanya, satu identitas komentar dan rating terikat dengan satu browser.
difitur langsung menambahkan via appstore resmi platform os tambahkan juga fitur untuk mengambil dari github release.