---
title: "Arsitektur & URL Bersih"
description: "Penjelasan struktur website terpadu ukmipolmed.my.id, standar URL bersih tanpa ekstensi .php, dan penanganan error terpusat."
permalink: /panduan/arsitektur-sistem/
last_modified_at: 2026-12-15
category: "Mulai"
order: 2
schema_type: TechArticle
---

Website terpadu **ukmipolmed.my.id** dirancang dengan struktur modular agar setiap layanan—mulai dari portal informasi publik, blog, modul mentoring, hingga panel admin—dapat diakses dengan cepat dan aman.

## Standar URL Bersih

Seluruh tautan internal dan endpoint di website utama menggunakan **URL bersih tanpa ekstensi `.php`**:

- Contoh benar: `/blog`, `/bug-report`, `/admin`
- Contoh yang dihindari: `/blog.php`, `/bug-report.php`

{% include callout.html type="note" title="Mengapa tanpa .php?" text="Penggunaan URL bersih mencegah pengalihan otomatis (redirect 301) yang dapat mengubah permintaan `POST` menjadi `GET` dan menghilangkan data formulir." %}

## Modul Layanan Terpadu

Website terpadu memisahkan layanan berdasarkan peran pengguna:

1. **Portal Publik**: Beranda organisasi, profil UKMI Polmed, serta artikel dan informasi kegiatan.
2. **Modul Mentoring (MAI)**: Sistem pengelolaan kelompok Mentoring Agama Islam di jalur produksi `/terpadu/mai/mentoring`.
3. **Panel Admin**: Antarmuka pengelolaan konten dan pengaturan organisasi bagi pengurus berwenang.

## Penanganan Error Terpusat

Apabila terjadi kesalahan akses atau halaman tidak ditemukan (kode status HTTP `4xx` atau `5xx`), sistem mengarahkan tampilan ke halaman error terpusat (`error.php`) dengan informasi status dan tombol navigasi kembali yang jelas.
