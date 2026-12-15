# AGENTS.md — Panduan Permanen Dokumentasi (`/docs`)

## 1. Tujuan & Domain Publikasi
- Folder `/docs` adalah pusat dokumentasi (*manual book*) untuk seluruh alur penggunaan website terpadu **`ukmipolmed.my.id`**.
- Situs dokumentasi dipublikasikan pada subdomain **`https://docs.ukmipolmed.my.id`** menggunakan mekanisme bawaan **GitHub Pages** (sumber folder `/docs`) dan **Jekyll** untuk merender file Markdown menjadi halaman web.

## 2. Aturan Format File & Mesin Render
- Seluruh **konten dokumentasi wajib murni berbentuk file `.md`** (tanpa konversi manual ke file `.html`).
- File konfigurasi, *layout*, *include*, dan aset pendukung Jekyll diperbolehkan sesuai kebutuhan render, navigasi, pencarian, dan SEO:
  - `_config.yml`, `CNAME` (`docs.ukmipolmed.my.id`), `_layouts/`, `_includes/`, `assets/` (CSS/JS), `llms.txt`, dan `robots.txt`.
- File `AGENTS.md` wajib dimasukkan ke daftar `exclude:` di `_config.yml` agar tidak ikut ter-render dan terpublikasi ke `https://docs.ukmipolmed.my.id`.

## 3. Sistem Anti-Duplikat (*Single Source of Truth*)
- Terapkan prinsip **1 topik = 1 halaman kanonik**.
- Dilarang menyalin-tempel konten yang sama di beberapa halaman.
- Halaman lain yang membutuhkan penjelasan serupa **wajib merujuk** ke halaman kanonik melalui tautan internal, atau menggunakan komponen `_includes/` Jekyll untuk elemen berulang.

## 4. Sumber Kebenaran Asisten AI (AI-Ready / AEO / GEO)
- Dokumentasi dirancang sebagai sumber kebenaran (*source of truth*) bagi asisten AI dan mesin penjawab:
  - Gunakan *front matter* YAML yang konsisten pada setiap file `.md` (minimal: `title`, `description`, `permalink`, `last_modified_at`).
  - Gunakan struktur *heading* (`H1`–`H3`) yang jelas, ringkas, dan faktual.
  - Sediakan serta pelihara file indeks ramah-LLM (`llms.txt`) agar struktur dokumentasi mudah dipindai AI.

## 5. Navigasi & Hotkey Keyboard
- Situs dokumentasi wajib mendukung pencarian manual yang cepat serta navigasi penuh menggunakan keyboard:
  - `/` atau `Ctrl+K` (`Cmd+K` di macOS) untuk membuka/fokus ke kolom pencarian.
  - `Esc` untuk menutup modal/panel pencarian.
  - Panah atas/bawah (`↑`/`↓`) untuk berpindah antar hasil pencarian dan `Enter` untuk membuka halaman terpilih.

## 6. Holistic SEO Maksimal
- Seluruh konten dan struktur `/docs` wajib mematuhi 4 pilar **Holistic SEO** proyek utama:
  1. **Technical SEO**: gunakan `jekyll-seo-tag`, `jekyll-sitemap`, URL bersih, canonical ke `https://docs.ukmipolmed.my.id`, serta data terstruktur JSON-LD (`TechArticle`, `HowTo`, `BreadcrumbList`).
  2. **Content SEO**: struktur topik (*content silo*) yang jelas, *long-tail keyword* relevan, serta optimasi AEO & GEO tanpa *thin content* atau *keyword stuffing*.
  3. **Authority SEO**: jaga konsistensi identitas brand UKMI Polmed, tautan `sameAs` ke kanal resmi, dan kejelasan informasi pemeliharaan (`last_modified_at`).
  4. **UX / SXO**: tampilan *mobile-first*, keterbacaan tinggi, *alt text* deskriptif pada setiap gambar/diagram, serta performa *Core Web Vitals* yang optimal.

## 7. Proteksi Server FTP
- Folder `/docs` **dilarang keras terupload ke server FTP produksi** (`/ukmipolmed.xo.je/htdocs/`).
- Pastikan folder `/docs` dikecualikan secara eksplisit di skrip sinkronisasi (`syn.sh`) karena publikasi dokumentasi sepenuhnya ditangani oleh GitHub Pages.

## 8. Sinkronisasi & Pembaruan Segera
- Setiap perubahan pada aplikasi utama yang memengaruhi informasi yang disampaikan di `/docs` (alur penggunaan, fitur, URL/endpoint, istilah, arsitektur, atau konfigurasi) **wajib segera diikuti pembaruan dokumentasi** pada kesempatan yang sama.
- Setiap pembaruan halaman `.md` wajib turut memperbarui `last_modified_at`, serta menyinkronkan `_data/navigation.yml` dan `llms.txt` apabila terdapat penambahan, penghapusan, atau perubahan struktur/judul halaman.
