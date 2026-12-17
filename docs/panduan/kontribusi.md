---
title: "Panduan Kontributor (Git & Pull Request)"
description: "Panduan pemula untuk ikut berkontribusi di repositori UKMI Polmed melalui jalur Fork maupun Collaborator, termasuk langkah detail membuat branch fitur dan Pull Request."
permalink: /panduan/kontribusi/
last_modified_at: 2026-12-17
category: "Mulai"
order: 3
schema_type: HowTo
---

Halaman ini ditujukan bagi siapa saja yang ingin ikut berkontribusi mengembangkan website **ukmipolmed.my.id** — termasuk Anda yang baru pertama kali menggunakan fitur **Fork**, **Branch**, dan **Pull Request (PR)** di GitHub.

## Konsep Dasar (Istilah Wajib Tahu)

Sebelum mulai, pahami 5 istilah ini secara sederhana:

- **Repository (Repo):** Folder proyek yang disimpan di GitHub (`https://github.com/krasyid822/ukmipolmed.xo.je`).
- **Branch `main`:** Jalur utama kode yang selalu stabil dan siap tayang. Branch ini **dikunci**, sehingga tidak ada yang bisa langsung menimpa isinya sembarangan.
- **Branch Fitur:** Jalur salinan sementara tempat Anda mengerjakan 1 tugas tertentu (misalnya menambah fitur atau memperbaiki bug) tanpa mengganggu `main`.
- **Fork:** Menyalin seluruh repo utama ke akun GitHub pribadi Anda sendiri.
- **Commit & Pull Request (PR):** *Commit* adalah menyimpan catatan perubahan di komputer Anda. *Pull Request* adalah mengajukan perubahan dari branch fitur Anda agar diperiksa (*review*) oleh maintainer sebelum digabungkan ke `main`.

## Mengenal Pembagian Slot Kerja

Agar dua orang tidak mengedit file yang sama di waktu bersamaan (yang menyebabkan *merge conflict*), proyek ini dibagi menjadi **6 domain (9 slot kerja terbuka)** (lihat daftar lengkapnya di `CONTRIBUTING.md` dan `.github/CODEOWNERS`):

1. **Slot 1 — Publik & SEO** (`index.php`, `blog.php`, `faq.php`, `penulis.php`, `sitemap.php`, dll.)
2. **Slot 2 — Panel Admin & Penulis** (`admin.php`, `penulis-panel.php`, `components/pengelola-*.php`, dll.)
3. **Slot 3 — Layanan & Interaksi** (`kotak-saran.php`, `asesmen.php`, `bug-report.php`, `status.php`, dll.)
4. **Slot 4A — Terpadu: Kelola Kelompok Mentoring** (`terpadu/mentoring-agama-islam/kelola-kelompok-mentoring/`)
5. **Slot 4B — Terpadu: Kelola Pembentukan Mentor** (`terpadu/mentoring-agama-islam/kelola-pembentukan-mentor/` — *mangkrak / butuh dilanjutkan*)
6. **Slot 4C — Terpadu: Tools Operasional** (`terpadu/tools/` selain `appstore/`)
7. **Slot 4D — Terpadu: AppStore** (`terpadu/tools/appstore/`)
8. **Slot 5 — Dokumentasi** (`docs/`)
9. **Slot 6 — UI & Styling** (`style.css`, `components/ui-modal.js`, dll.)

## Persiapan Awal di Komputer Lokal

Lakukan langkah ini sekali saja di komputer Anda:

1. Pastikan **Git** sudah terpasang, lalu atur nama dan email Anda:
   ```bash
   git config --global user.name "Nama Anda"
   git config --global user.email "email@anda.com"
   ```
2. Setelah repo berhasil di-*clone* (lihat Jalur 1 atau Jalur 2 di bawah), salin file contoh konfigurasi agar website bisa berjalan di komputer lokal:
   ```bash
   cp default.json.example default.json
   cp storage_config.php.example storage_config.php
   ./localhost.sh
   ```

---

## Jalur 1: Kontributor Baru / Terbuka (Lewat Fork)

Gunakan jalur ini jika Anda **belum di-invite** sebagai Collaborator di repo utama. Branch fitur yang Anda buat hanya akan ada di akun GitHub Anda sendiri.

### Langkah 1: Fork Repo di GitHub
1. Buka `https://github.com/krasyid822/ukmipolmed.xo.je`.
2. Klik tombol **Fork** di pojok kanan atas, lalu klik **Create fork**.
3. Sekarang Anda punya salinan repo di `https://github.com/<USERNAME-ANDA>/ukmipolmed.xo.je`.

### Langkah 2: Clone Fork & Hubungkan ke Repo Utama (`upstream`)
Buka terminal di komputer Anda, lalu jalankan:

```bash
# Unduh repo fork milik Anda
git clone https://github.com/<USERNAME-ANDA>/ukmipolmed.xo.je.git
cd ukmipolmed.xo.je

# Hubungkan ke repo utama agar bisa mengambil update terbaru
git remote add upstream https://github.com/krasyid822/ukmipolmed.xo.je.git
```

### Langkah 3: Sinkronkan `main` Sebelum Mulai
Selalu pastikan `main` di komputer Anda sama dengan `main` terbaru di repo utama:

```bash
git checkout main
git pull --rebase upstream main
```

### Langkah 4: Buat Branch Fitur
Buat branch baru khusus untuk tugas yang Anda kerjakan. Gunakan awalan `feat/` untuk fitur baru, `fix/` untuk perbaikan bug, atau `docs/` untuk dokumentasi:

```bash
git checkout -b feat/slot1-pencarian-blog
```

### Langkah 5: Edit Kode, Commit, dan Push ke Fork Anda
Setelah selesai mengedit dan menguji di `./localhost.sh`:

```bash
# Cek file apa saja yang berubah
git status

# Simpan perubahan (commit)
git add .
git commit -m "feat(slot1): tambah pencarian artikel blog"

# Kirim branch fitur ke repo fork milik Anda
git push -u origin feat/slot1-nama-fitur
```

### Langkah 6: Kirim Pull Request (PR)
1. Buka halaman repo fork Anda di GitHub.
2. Klik tombol hijau **Compare & pull request** yang muncul otomatis.
3. Pastikan arah penggabungan sudah benar: **base repository: `krasyid822/ukmipolmed.xo.je` (`main`)** ← **head repository: `<USERNAME-ANDA>/ukmipolmed.xo.je` (`feat/...`)**.
4. Isi template PR (centang slot kerja, jelaskan ringkasan & cara pengujian), lalu klik **Create pull request**.

---

## Jalur 2: Tim Inti / Collaborator (Di-invite ke Repo Utama)

Gunakan jalur ini jika Anda **sudah di-invite** oleh maintainer sebagai Collaborator (akses *Write*). Anda tidak perlu melakukan Fork.

### Langkah 1: Terima Undangan Collaborator
Buka email atau notifikasi GitHub Anda, lalu klik **Accept invitation** untuk bergabung ke repo `krasyid822/ukmipolmed.xo.je`.

### Langkah 2: Clone Langsung Repo Utama
```bash
git clone https://github.com/krasyid822/ukmipolmed.xo.je.git
cd ukmipolmed.xo.je
```

### Langkah 3: Sinkronkan `main` Terbaru
```bash
git checkout main
git pull --rebase origin main
```

### Langkah 4: Buat Branch Fitur
```bash
git checkout -b feat/slot2-filter-penulis
```

Branch fitur ini akan muncul sementara di repo utama selama PR belum di-merge, dan otomatis terhapus setelah PR diterima.

### Langkah 5: Edit Kode, Commit, dan Push Branch Fitur
```bash
git status
git add .
git commit -m "feat(slot2): tambah filter daftar penulis"

# Push ke branch fitur (JANGAN push langsung ke main)
git push -u origin feat/slot2-filter-penulis
```

{% include callout.html type="note" title="Kenapa tidak bisa push ke main?" text="Branch main dilindungi oleh Branch Rulesets. Jika Anda menjalankan git push origin main secara langsung, GitHub akan menolaknya agar kode utama tetap aman." %}

### Langkah 6: Kirim Pull Request (PR)
1. Buka `https://github.com/krasyid822/ukmipolmed.xo.je` di browser.
2. Klik tombol hijau **Compare & pull request**.
3. Isi template PR yang tersedia, lalu klik **Create pull request** dan tunggu review dari maintainer.

---

## Cara Mengklaim Slot Kerja

Jika Anda ingin memegang salah satu slot kerja secara rutin:
1. Buka file `.github/CODEOWNERS` pada branch fitur Anda.
2. Ganti `@krasyid822` pada bagian `# [OPEN SLOT ...]` yang masih kosong dengan `@username` GitHub Anda.
3. Ajukan perubahan tersebut melalui Pull Request.

## Tips Agar Tidak Terkena Merge Conflict

{% include callout.html type="note" title="Aturan Emas Anti-Conflict" text="Selalu jalankan git pull --rebase sebelum membuat branch baru atau sebelum push, kerjakan 1 tujuan per Pull Request, jangan mencampur refactor dengan fitur baru, dan jangan pernah commit file runtime seperti data.json atau storage_config.php." %}
