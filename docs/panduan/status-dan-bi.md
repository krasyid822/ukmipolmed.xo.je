---
layout: doc
title: "Status Sistem & BI Dashboard"
description: "Panduan lengkap membaca setiap metrik, istilah, angka, dan diagram pada halaman /status (BI & Health Dashboard) UKMI Polmed."
permalink: /panduan/status-dan-bi/
last_modified_at: 2026-12-17
---

Halaman `/status` (**BI & Health Dashboard**) menyajikan ringkasan trafik, interaksi pengunjung, konversi pendaftaran, insight organisasi, kesehatan infrastruktur, dan struktur penyimpanan data website terpadu UKMI Polmed.

## Akses & Mode Endpoint

Endpoint `status.php` (diakses lewat URL bersih `/status`) mendukung tiga mode:

| Mode | URL | Fungsi |
|---|---|---|
| **Dashboard UI** | `/status` | Menampilkan antarmuka visual BI & Health Dashboard. Halaman ini bertanda `noindex, nofollow`. |
| **API JSON** | `/status?view=json` | Mengembalikan seluruh ringkasan metrik dalam format JSON. |
| **Pencatat Event** | `/status?event=<slug>` | Menambah hitungan event tertentu ke penyimpanan insight (`insights.json` di S3). |

---

## Bagian 1: Kartu Metrik Utama

Bagian paling atas pada `/status` terdiri dari 5 blok kartu metrik. Berikut arti setiap istilah dan angka yang tampil di dalamnya.

### 1. Traffic (`Lifetime & Harian`)

| Istilah | Sumber Data | Penjelasan |
|---|---|---|
| **Lifetime events** | `traffic.lifetime_total` | Total akumulasi seluruh event insight yang pernah tercatat sejak awal (termasuk kunjungan halaman, klik interaksi, dan event admin). |
| **Hari ini** | `traffic.today_total` | Jumlah total event yang tercatat pada tanggal hari ini (`Y-m-d`). |

### 2. Engagement (`Interaksi`)

Mengukur interaksi nyata pengunjung di luar tombol utama pendaftaran.

| Istilah | Event yang Dipantau | Penjelasan |
|---|---|---|
| **CTA non-daftar** | `cta_*` selain `cta_daftar*` | Klik tombol ajakan di area pendaftaran yang bukan form daftar, yaitu **Tanya via DM IG** (`cta_dm_ig`) dan **Testimoni** (`cta_testimoni`). |
| **Dokumentasi dibuka** | `doc_*` | Jumlah klik pada kartu dokumentasi kegiatan di beranda (`doc_0`, `doc_1`, dst.). |
| **Modal divisi dibuka** | `divisi_open` | Jumlah pembukaan modal detail divisi & program kerja saat kartu divisi atau menu **Program** diklik. |
| **Klik sosial media** | `social_*` | Jumlah klik tautan sosial media di footer beranda: Instagram (`social_ig`), YouTube (`social_yt`), Facebook (`social_fb`), X (`social_x`), dan LinkedIn (`social_li`). |
| **Klik navigasi blog** | `nav_blog` | Jumlah klik tautan menuju `/blog` dari header maupun footer beranda. |
| **Komentar blog** | `blog_comment_submit` | Jumlah komentar baru yang berhasil dikirim pada artikel blog (tidak termasuk aksi hapus komentar). |
| **Kiriman kotak saran** | `saran_submit` | Jumlah aspirasi/masukan yang dikirim melalui halaman `/kotak-saran`. |
| **Bagikan artikel** | `share_*` | Jumlah klik tombol bagikan pada artikel blog (`share_wa`, `share_fb`, `share_x`, `share_tg`, `share_li`, `share_copy`). |

### 3. Conversion (`Klik Daftar`)

Mengukur efektivitas funnel pendaftaran anggota UKMI Polmed.

| Istilah | Event yang Dipantau | Penjelasan |
|---|---|---|
| **Total CTA daftar** | `cta_daftar*`, `form_*`, `daftar_*` | Total klik pada tombol konversi pendaftaran (saat ini bersumber dari tombol utama **Buka form pendaftaran** `cta_daftar_banner`). |
| **Nav daftar** | `nav_daftar` | Jumlah klik tombol **Daftar sekarang** pada bilah navigasi atas (`header.php`). |
| **Footer daftar** | `footer_daftar` | Jumlah klik tautan **Daftar** pada footer beranda. |
| **Rasio konversi** | `form_clicks / home_views × 100%` | Persentase pengunjung beranda yang mengklik tombol form pendaftaran. |

### 4. Org (`Insight UKMI`)

| Istilah | Sumber / Event | Penjelasan |
|---|---|---|
| **Pembaruan konten (agenda + blog)** | `agenda_admin_update` + `blog_admin_update` | Total aksi pembaruan agenda dan artikel blog oleh admin. |
| **Artikel blog** | Index artikel (`data_store_posts_index_read`) | Jumlah artikel blog berstatus **terbit** dan **arsip**. |
| **Blog dibuka (total)** | `blog_view_*` | Akumulasi pembukaan seluruh artikel blog berdasarkan slug. |
| **Kunjungan halaman utama** | `home_view` | Jumlah pemuatan halaman beranda (`/`). |
| **Kunjungan FAQ** | `faq_view` | Jumlah pemuatan halaman `/faq`. |
| **Kunjungan Mentoring** | `mentoring_view` | Jumlah pemuatan halaman modul Mentoring Agama Islam (`/terpadu/mai/mentoring`). |
| **Kunjungan Docs** | `docs_view` | Jumlah pemuatan halaman dokumentasi pada subdomain `https://docs.ukmipolmed.my.id`. |

### 5. Tech/UX (`Kesehatan & Storage`)

Menampilkan kondisi teknis, kapasitas penyimpanan, dan kesiapan SEO:

- **`insights.json`**: ukuran payload data insight yang tersimpan.
- **`Uploads`**: jumlah file dan total ukuran unggahan media di penyimpanan S3/Telegram.
- **`Assessments`**: jumlah asesmen dan respons yang tersimpan.
- **`Kotak Saran`**: jumlah postingan aspirasi dan tanggapan di Kotak Saran.
- **`data_json` & pointer**: ukuran payload utama data situs beserta ukuran file pointer lokal.
- **`Komentar terpakai`**: total ukuran data komentar pada seluruh artikel blog.
- **`Status Penggunaan Wajar`**, **`Total tersimpan`**, **`File terbesar`**, **`File > 20 MB`**, **`Batas Bot API`**: indikator kepatuhan penyimpanan terhadap batas Telegram Bot API (upload ≤50 MB, download ≤20 MB, ≤20 pesan/menit/chat).
- **`Hosting terpakai`**, **`Inode hosting`**, **`Cache seo-cache`**, **`Scan hosting`**: informasi kuota disk/inode hosting dan cache lokal (khusus tampil saat login sebagai admin).
- **`Modul Mentoring`**: status ketersediaan modul mentoring dan mode path yang aktif (`mai/mentoring` di produksi atau path lokal).
- **`Sitemap`**: status `sitemap.xml` dinamis, jumlah URL, jumlah artikel blog, tanggal `lastmod` terbaru, dan deklarasi di `robots.txt`.
- **`HTTPS`** & **`Waktu respon server`**: status koneksi aman HTTPS dan waktu eksekusi endpoint `/status` dalam milidetik (`ms`).

---

## Bagian 2: Visualisasi Data

Di bawah kartu metrik terdapat 4 diagram interaktif:

1. **Line — Total Harian 14 Hari**: grafik garis volume total event per hari selama 14 hari terakhir.
2. **Donut — Distribusi Interaksi & Konversi**: grafik donat yang membandingkan proporsi interaksi pengunjung dengan konversi pendaftaran.
3. **Bar — Top Events**: grafik batang horizontal 10 event dengan jumlah hit tertinggi.
4. **Fair Use — Penggunaan Wajar Penyimpanan**: perbandingan ukuran file terbesar terhadap batas download 20 MB serta komposisi penyimpanan.

### Rincian Objek pada Donut "Distribusi Interaksi & Konversi"

| Label Irisan di Donut | Field JSON (`status.php`) | Objek UI & Event yang Dipantau |
|---|---|---|
| **CTA Non-Daftar** | `engagement.cta_clicks` | Tombol **Tanya via DM IG** (`cta_dm_ig`) dan **Testimoni** (`cta_testimoni`) di section `#daftar` beranda. |
| **Dokumen** | `engagement.doc_opens` | Kartu dokumentasi kegiatan (`doc_0`, `doc_1`, dst.) di section `#dokumentasi` beranda. |
| **Divisi** | `engagement.divisi_opens` | Modal detail divisi & program kerja (`divisi_open`) saat kartu divisi atau menu **Program** dibuka. |
| **Sosmed** | `engagement.social_clicks` | Tautan Instagram (`social_ig`), YouTube (`social_yt`), Facebook (`social_fb`), X (`social_x`), dan LinkedIn (`social_li`) di footer beranda. |
| **Bagikan** | `engagement.share_clicks` | Tombol bagikan artikel di halaman `/blog` (`share_wa`, `share_fb`, `share_x`, `share_tg`, `share_li`, `share_copy`). |
| **CTA Daftar** | `conversion.form_clicks` | Tombol utama **Buka form pendaftaran** (`cta_daftar_banner`) di section `#daftar` beranda. |

---

## Bagian 3: Struktur Data (Treeview)

Bagian paling bawah menampilkan pohon folder penyimpanan data beserta total ukuran masing-masing folder. Gunakan tombol **Buka Semua** atau **Tutup Semua** untuk memperluas atau meringkas seluruh node folder.
