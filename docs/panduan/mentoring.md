---
title: "Panduan Modul Mentoring (MAI)"
description: "Panduan penggunaan sistem Mentoring Agama Islam (MAI) untuk peserta dan mentor di website terpadu UKMI Polmed."
permalink: /panduan/mentoring/
last_modified_at: 2027-01-02
category: "Panduan Pengguna"
order: 4
schema_type: TechArticle
---

Modul **Mentoring Agama Islam (MAI)** adalah bagian dari website terpadu UKMI Polmed untuk mengelola kelompok mentoring mahasiswa.

## Alamat Akses Modul

- **Produksi**: `https://ukmipolmed.my.id/terpadu/mai/mentoring`

{% include callout.html type="note" title="Catatan Lingkungan" text="Tautan di portal utama otomatis menyesuaikan jalur modul mentoring pada server produksi." %}

## Alur Penggunaan untuk Peserta & Mentor

1. Buka halaman modul mentoring melalui tautan di portal utama atau langsung ke alamat produksi di atas.
2. Masuk menggunakan akun atau kredensial kelompok mentoring yang telah diberikan oleh panitia/pengurus MAI.
3. Periksa informasi kelompok, jadwal pertemuan, serta materi mentoring yang tersedia.
4. Catat atau perbarui data kehadiran sesuai peran masing-masing (mentor/peserta).
5. Gunakan bagian **5. Catatan Mentee & Mentor** pada formulir laporan untuk menyatukan seluruh catatan mentee dan mentor di satu tempat (opsional).

## Urutan Input Data Master (Mentor, Kelompok, Mentee)

Saat menginput data master pada modul mentoring, ikuti urutan wajib berikut agar relasi data terbentuk dengan benar:

1. Pastikan data **Mentor** sudah ditambahkan terlebih dahulu sebelum menambahkan data **Kelompok** (Tim).
2. Pastikan data **Kelompok** sudah ada terlebih dahulu sebelum menambahkan data **Mentee**.

## Persiapan Petugas Input Laporan

Sebelum menginput laporan mentoring, pastikan prasyarat berikut sudah dipenuhi:

- Sudah ditentukan **satu orang** yang bersangkutan untuk bertugas menginput laporan.
- Orang yang bertugas menginput laporan wajib sudah melakukan **setup biometrik** terlebih dahulu.
- Jika orang yang bertugas menginput laporan berasal dari golongan **mentee**, **admin wajib menyetel terlebih dahulu mentee perwakilan** pada **mentor** yang bersangkutan.

### Cara Mendaftar (Setup) Biometrik

1. Setelah tautan (*link*) pendaftaran biometrik dibuat oleh sistem, **admin wajib menyerahkan link tersebut** kepada orang yang bersangkutan.
2. Orang yang bersangkutan **harus segera membuka link tersebut** untuk menyelesaikan proses setup biometrik.
3. Setelah setup biometrik berhasil, pastikan **admin sudah memberikan link input laporan** kepada orang yang bersangkutan.

### Cara Memakai Biometrik

1. Saat mengakses halaman input laporan, **modal UI verifikasi** akan muncul.
2. Petugas input laporan harus **memilih metode verifikasi yang sama** dengan metode yang dipilih saat mengaktifkan/setup biometrik sebelumnya, lalu menyelesaikan prosesnya.
3. Setelah berhasil, **di lain waktu tidak perlu repot melakukan verifikasi ulang** lagi.

## Tautan Pendaftaran & Waiting List

Untuk kebutuhan pendaftaran peserta mentoring, **link halaman daftar** dan **link waiting list** dapat diambil langsung melalui **tab Pendaftar**.

## Pengolahan Catatan Mentee & Mentor dengan AI (Kelola Laporan)

Di halaman detail **Kelola Laporan Mentoring** (`master/laporan`), admin dapat mengelola catatan mentah Poin 5 sekaligus mengolahnya secara terstruktur menggunakan AI:

1. Pastikan catatan pada bagian **5. Catatan Mentee & Mentor** sudah diisi dan disimpan.
2. Klik **Salin Prompt AI** pada kartu **5. Catatan Mentee & Mentor & Olah AI**, lalu tempelkan ke AI pilihan admin.
3. Salin hasil balasan AI (format JSON valid yang diapit marker `<<<MAI_AI_NOTES_START>>>` dan `<<<MAI_AI_NOTES_END>>>`), tempelkan kembali ke kolom **Tempel Respon AI di Sini**, lalu klik **Proses & Simpan Hasil AI**.
4. Sistem menjalankan *guard* validasi berlapis (di browser dan server) untuk memastikan struktur JSON, `schema_version`, dan `report_id` sesuai sebelum menyimpan hasil terolah.
5. Hasil yang sudah diproses akan tampil pada kartu terpisah di halaman publik laporan (`view`). Jika laporan belum diproses, kartu tersebut tidak ditampilkan dan halaman publik berjalan normal seperti biasa.

### Mode Link (Platform Luar)

Pada bagian **5. Catatan Mentee & Mentor**, **Mode Teks** selalu aktif dan dapat digunakan setiap saat untuk mengisi catatan mentee & mentor serta mengolahnya dengan AI. Selain itu, tim dapat mengaktifkan atau menonaktifkan **Mode Link** secara opsional untuk menautkan platform luar (misalnya **NotebookLM**, **Google Docs**, atau **Notion**):

- Mendukung satu atau banyak link sekaligus (1 link per baris, format `https://...` atau `Label | https://...`).
- Hanya menerima URL valid `http://` / `https://`.
- Saat aktif, link langsung tampil pada kartu di halaman publik laporan, sementara catatan teks dan hasil olah AI tetap dapat digunakan berdampingan.
- Pengaturan Mode Link otomatis tersimpan per tim sehingga laporan berikutnya tetap menyimpan dan memuat link sebelumnya secara utuh sampai mode dimatikan atau link diganti.

## Level Kelompok Mentoring (L1 & L2)

Setiap kelompok mentoring dapat ditetapkan levelnya oleh pengurus pada halaman Data Master (Tambah/Ubah Tim):

- **L1 (Mentoring Awal)**: Kelompok tahap mentoring awal yang juga aktif di kepengurusan.
- **L2 (Liqo)**: Kelompok tahap liqo yang anggotanya sudah mengikuti semua tahap kaderisasi dimulai dari **PPI**, **SIID**, dan **SIIL**.

Pada ekspor Excel (`Data-Mentee-*.xlsx`), kelompok **L1** otomatis diurutkan di bagian atas dan kelompok **L2** di bawahnya, disertai tab **Jumlah L1 & L2** yang merangkum jumlah kelompok dan mentee per level.

## Kalender Mingguan Publik

- **Alamat Publik**: `https://ukmipolmed.my.id/terpadu/mai/mentoring/kalender`

Halaman ini dapat diakses tanpa login admin untuk melihat pemetaan laporan mentoring mingguan (Senin–Minggu) lengkap dengan filter pekan, gender, dan tim, serta tautan langsung ke detail masing-masing laporan. Pengurus juga dapat membukanya lewat tombol shortcut **Kalender Mingguan (Publik)** di halaman **Rekap Laporan**.

Fitur tambahan yang terhubung:
- **Ekspor Vektor (SVG)**: Dari Kalender Mingguan Publik, pengguna dapat mengekspor tabel ringkas realisasi mingguan (`O`/`X`) terpisah untuk **Ikhwan** dan **Akhwat** sesuai rentang tanggal, ukuran kertas, dan orientasi (Potret/Lanskap), lalu menyalin kode SVG ke clipboard atau mengunduh file `.svg`.
- **Minggu Ujian (Masa Tangguh Mentoring)**: Pengurus dapat menandai satu atau beberapa pekan ujian sekaligus melalui tombol ikon kalender di sebelah kiri **Lihat Rekap** pada tab **Kelola Laporan** (`master/minggu-ujian`). Pekan yang ditandai tidak dihitung sebagai pertimbangan keaktifan, tampil sebagai banner masa tangguh di Kalender Mingguan Publik, dan ditandai warna merah pada tabel ekspor SVG.

## Dokumentasi Video & Aplikasi Mentoring

### Dasbor Kelola Data Master

Dokumentasi penggunaan:
- **YouTube**: [Playlist Panduan Dasbor Kelola Data Master](https://youtube.com/playlist?list=PLHYWf-vCXDKc&si=4znCZtd9bCGpfh_b)
- **PeerTube**: [Playlist Panduan Dasbor Kelola Data Master](https://peertube.org/w/p/gtEPTzkkmyxYHej3mW12tz)

### Aplikasi Laporan Mentoring

- **Versi APK (Android)**: [Unduh Laporan.MAI.apk](https://github.com/krasyid822/ukmipolmed.xo.je/releases/download/apk/Laporan.MAI.apk)
- **Versi Web**: [https://ukmipolmed.my.id/terpadu/mai/mentoring/](https://ukmipolmed.my.id/terpadu/mai/mentoring/)
- **Dokumentasi penggunaan (YouTube)**: [Playlist Panduan Aplikasi Laporan Mentoring](https://youtube.com/playlist?list=PLeqpLvcNFR7k&si=eAIdMeEUkD3DPhvg)

## Jika Mengalami Kendala Akses

Apabila akun tidak dapat masuk atau data kelompok belum sesuai, hubungi pengurus divisi terkait atau kirim laporan melalui halaman [Lapor Bug & Masukan](/panduan/lapor-bug/).
