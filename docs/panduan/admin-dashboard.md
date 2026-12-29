---
title: "Panduan Panel Admin"
description: "Panduan pengelolaan konten website, divisi kepengurusan, dan pemantauan insight bagi pengurus berwenang di ukmipolmed.my.id."
permalink: /panduan/admin-dashboard/
last_modified_at: 2026-12-29
category: "Panduan Pengurus & Admin"
order: 5
schema_type: TechArticle
---

**Panel Admin** digunakan oleh pengurus UKMI Polmed yang memiliki kewenangan untuk mengelola konten dan konfigurasi website terpadu.

## Masuk ke Panel Admin

1. Buka halaman admin pada website utama.
2. Masukkan kredensial admin yang sah.
3. Setelah berhasil masuk, dasbor utama akan menampilkan ringkasan konten dan menu pengelolaan.

## Fitur Pengelolaan Utama

- **Manajemen Konten & Blog**: Menambah, menyunting, dan menerbitkan artikel atau informasi kegiatan.
- **Biodata UKM (`/biodata`)**: Mengatur identitas UKM, yel-yel/tagline (dipindahkan dari Kredensial Admin), profil, sejarah, visi & misi, prestasi, makna logo (vektor SVG & original PNG — mendukung input URL maupun unggah file ke Telegram Storage, dengan fallback otomatis ke aset bawaan jika dikosongkan), struktur kepengurusan, program kerja, dokumentasi, dan kontak.
- **Data Kepengurusan**: Memperbarui informasi divisi dan struktur kepengurusan aktif.
- **Pemantauan Insight**: Melihat statistik kunjungan dan aktivitas konten secara ringkas.
- **Akun Penulis & AppStore**: Admin dapat mengatur izin per akun untuk mengakses Panel Penulis (`/menulis`) dan/atau UKMI AppStore (`/upload-aplikasi`). Akun yang sudah login dan membuka `/login` akan melihat halaman Portal Proyek sesuai izin aksesnya. Untuk melepas sesi akun aktif (termasuk dari AppStore), gunakan endpoint `/logout`.

## Notifikasi & Konfirmasi

Seluruh tindakan penting di panel admin (seperti menyimpan perubahan atau menghapus data) menggunakan **Modal UI** sebagai dialog konfirmasi resmi aplikasi.

{% include callout.html type="warning" title="Pengaturan Sensitif" text="Untuk mengubah kredensial admin, divisi kepengurusan, atau mereset insight, Anda wajib mengaktifkan [Mode Akses Tinggi](/panduan/mode-akses-tinggi/)." %}
