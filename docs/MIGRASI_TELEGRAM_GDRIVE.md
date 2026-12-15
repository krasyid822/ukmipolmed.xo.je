# Panduan Setup & Migrasi Storage: Blomp S3 → Telegram + Google Drive Mirror

Arsitektur baru menggunakan **Telegram Bot API** sebagai penyimpanan utama (*primary*) dan **Google Drive** (via Google Apps Script Web App) sebagai *hybrid mirror* + *failover* otomatis.

- **Data Kritis** (`ukmipolmed/data/`, `ukmipolmed/data_json/`, `master_json/`, `laporan_json/`, `pointer*`, `*.json`, `*.gz`, `*.enc`, serta `storage_index.json`): langsung diamankan ke Google Drive saat terjadi perubahan (*write-through*).
- **Media / File Non-Kritis** (`uploads/`, `dokumentasi/`, `profil/`, `assets/`): masuk ke antrean `storage_mirror_queue.json` (nol trafik Google Drive saat user upload) dan disinkronkan secara otomatis oleh **auto-sync *lazy* PHP** (setelah respons HTTP selesai, maksimal 2 item / 2 MB dengan jeda minimal 5 menit) atau manual via `scripts/mirror_sync.php`.

---

## Langkah 1: Siapkan Bot Telegram & Private Channel

1. Buka `@BotFather` di Telegram, jalankan `/newbot`, lalu salin **Bot Token**.
2. Buat **Private Channel** baru di Telegram (khusus penyimpanan data).
3. Tambahkan bot Anda ke channel tersebut sebagai **Administrator** (beri izin *Post Messages* & *Delete Messages*).
4. Dapatkan **Chat ID** channel (format `-100xxxxxxxxxx`):
   - Kirim 1 pesan apa saja di channel tersebut, lalu buka:
     `https://api.telegram.org/bot<BOT_TOKEN>/getUpdates`
   - Cari `"chat":{"id":-100...}` pada respons JSON.

---

## Langkah 2: Deploy Google Apps Script (GAS) Bridge

1. Buka [script.google.com](https://script.google.com) dan buat **New Project**.
2. Salin seluruh isi file `scripts/gdrive_mirror_gas.gs` ke editor GAS.
3. Ubah nilai `MIRROR_SECRET` menjadi string acak yang kuat (minimal 32 karakter).
4. Klik **Deploy → New deployment**:
   - **Type**: Web app
   - **Execute as**: Me
   - **Who has access**: Anyone
5. Klik **Deploy**, beri izin akses Google Drive, lalu salin **Web App URL**.

---

## Langkah 3: Buat `storage_config.php`

1. Salin `storage_config.php.example` menjadi `storage_config.php`.
2. Isi kredensial:
   - `telegram.bot_token`: Token dari `@BotFather`
   - `telegram.chat_id`: ID channel (`-100...`)
   - `gdrive.gas_url`: Web App URL dari GAS
   - `gdrive.gas_secret`: Sama persis dengan `MIRROR_SECRET` di GAS

> **Catatan**: `storage_config.php`, `storage_index.json`, dan `storage_mirror_queue.json` sudah diblokir di `.htaccess` dan di-skip di `.gitignore` serta `syn.sh`.

---

## Langkah 4: Gate Test Koneksi

Jalankan skrip uji sebelum melakukan migrasi:

```bash
php scripts/test_storage_telegram.php
```

Pastikan semua tahap (`Telegram sendDocument/getFile/deleteMessage` dan `GDrive ping/put/get/delete`) berstatus `OK`.

---

## Langkah 5: Migrasi Data & Sinkronisasi Antrean

1. Simulasi migrasi dari `.local-s3/`:
   ```bash
   php scripts/migrate_blomp_to_telegram.php --dry-run
   ```
2. Jalankan migrasi penuh:
   ```bash
   php scripts/migrate_blomp_to_telegram.php
   ```
3. Sinkronkan antrean media ke Google Drive (bisa dijalankan berkala via cron):
   ```bash
   php scripts/mirror_sync.php
   ```

---

## Catatan Tambahan

- **Cloudflare Worker (`terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/cloudflare_worker_redirector.js`)**: Sudah disesuaikan untuk membaca objek dari Google Apps Script (`GAS_URL` + `GAS_SECRET`). Tambahkan secret `GAS_URL` dan `GAS_SECRET` di dashboard Cloudflare Worker → *Settings → Variables and Secrets*, lalu deploy ulang Worker.
