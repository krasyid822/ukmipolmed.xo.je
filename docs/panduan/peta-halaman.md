---
title: "Peta Halaman (Publik & Privat)"
description: "Peta halaman utama website UKMI Polmed (publik, panel admin, pendaftar, input laporan, data master) dalam format treeview."
permalink: /panduan/peta-halaman/
last_modified_at: 2026-12-29
category: "Mulai"
order: 3
schema_type: TechArticle
---

Halaman ini memetakan seluruh halaman yang tersedia pada website terpadu **ukmipolmed.my.id** beserta status aksesnya dalam bentuk struktur pohon (*treeview*) dengan penamaan yang mudah dikenali.

## Legenda Akses

- **`[Publik]`** — dapat diakses bebas tanpa login.
- **`[Privat]`** — memerlukan login (Admin, Penulis, atau sesi Mentoring).

## Treeview Halaman Utama

```text
ukmipolmed.my.id/
├── Halaman Publik Proyek Utama
│   ├── / ............................ Beranda UKMI Polmed [Publik]
│   ├── /biodata ..................... Biodata, Profil, Logo & Pengurus UKMI Polmed [Publik]
│   ├── /blog ........................ Blog & Artikel [Publik]
│   ├── /penulis ..................... Profil Penulis [Publik]
│   ├── /faq ......................... Pertanyaan Umum (FAQ) [Publik]
│   ├── /dokumen ..................... Dokumen & Aturan Organisasi [Publik]
│   ├── /kotak-saran ................. Kotak Saran & Aspirasi [Publik]
│   ├── /bug-report .................. Lapor Bug & Masukan [Publik]
│   ├── /palestina ................... Pantauan Berita & Jurnalis Palestina + Boikot [Publik]
│   ├── /palestina/their-view ........ Perbandingan Perspektif Palestina–Israel & Prompt AI [Publik]
│   └── /status ...................... Status Sistem & BI Dashboard [Publik]
│
├── /admin ........................... Panel Admin [Privat]
│
└── /terpadu/mai/mentoring/ (Modul Mentoring Agama Islam)
    ├── / ............................ Input Laporan Mentoring [Publik/Terbatas]
    ├── /daftar ...................... Formulir Pendaftaran Peserta [Publik]
    │
    └── /master/ (Panel Data Master) [Privat]
        ├── / ........................ Dashboard Data Master (Tim, Mentor, Mentee, Pendaftar)
        ├── /pendaftar ............... Kelola Pendaftar (penempatan & penolakan)
        ├── /laporan ................. Manajemen Laporan
        └── /rekap-laporan ........... Rekap Laporan
```

## Catatan Teknis

- Semua tautan memakai **URL bersih tanpa `.php`** (lihat [Arsitektur & URL Bersih](/panduan/arsitektur-sistem/)).
- Jalur produksi modul mentoring adalah `/terpadu/mai/mentoring`; di lokal berada di `terpadu/mentoring-agama-islam/kelola-kelompok-mentoring`.
