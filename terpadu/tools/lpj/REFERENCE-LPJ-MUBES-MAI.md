# Referensi Struktur — LPJ MUBES Divisi MAI (2025–2026)

> Dokumen ini adalah hasil ekstraksi struktur dari referensi lokal sementara:
> `/home/rasyidk/Unduhan/LPJ MUBES MAI 2025-2026.pdf` (28 halaman).
> Digunakan sebagai acuan baku untuk pengembangan profil skema `mubes_mai` pada
> Tool Penyusunan LPJ (`terpadu/tools/lpj`).

## 1. Kop Surat & Halaman Sampul (Hal. 1)

- **Nama Organisasi**: UNIT KEGIATAN MAHASISWA ISLAM (UKMI)
- **Institusi**: POLITEKNIK NEGERI MEDAN
- **Alamat Sekretariat**: Jl. Almameter No.1 Kampus USU Padang Bulan Medan 20155
- **E-mail**: `ukmipolmed@gmail.com`
- **Web**: `ukmipolmed.my.id` (domain resmi di generator; pada dokumen lama 2025–2026 masih tertulis `ukmipolmed.xo.je` / `s.id/ukmipolmed`).
- **Judul Sampul**:
  - `LAPORAN PERTANGGUNGJAWABAN`
  - `DIVISI MENTORING AGAMA ISLAM (MAI)`
  - `UNIT KEGIATAN MAHASISWA ISLAM`
  - `POLITEKNIK NEGERI MEDAN`
  - `PERIODE 2025 – 2026`

## 2. BAB I — Tujuan, Fungsi, dan Kondisi (Hal. 2–3)

1. **Tujuan dan Fungsi**
   - Tujuan (teks paragraf).
   - Daftar Fungsi (numbered list, contoh 4 poin).
2. **Kondisi Divisi/Biro**
   - **A. Kondisi Internal**
     - Keanggotaan **Awal Kepengurusan** (Kepala Divisi, Sekretaris Divisi, daftar anggota Ikhwan, daftar anggota Akhwat, jumlah total dihitung otomatis).
     - Keanggotaan **Akhir Kepengurusan** (Kepala Divisi, Sekretaris Divisi, daftar anggota aktif Ikhwan, daftar anggota aktif Akhwat, catatan yang tidak aktif/mundur, jumlah total dihitung otomatis).
     - Sistem Kerja (narasi perbedaan/alur kerja Ikhwan & Akhwat).
     - Pendanaan (sumber dana: RAB, Donasi Perorangan, Patungan, dll.).
   - **B. Kondisi Eksternal**
     - Narasi hubungan dan kolaborasi dengan divisi/biro lain.

## 3. BAB II — Program Kerja (Hal. 4–13)

### A. Program Kerja Utama (ditetapkan di MUKER)

Setiap progja utama memiliki struktur atribut:
- `no_program` (Romawi: I, II, III, ...)
- `nama_program` & `nama_singkat`
- `divisi_biro` (default: `Mentoring Agama Islam (MAI)`)
- `deskripsi_kegiatan` (paragraf + latar belakang)
- `waktu_justifikasi` & `waktu_terealisasi` (bisa multi-tayang atau berbasis minggu aktif)
- `tempat_justifikasi` & `tempat_terealisasi`
- `peserta_justifikasi` & `peserta_terealisasi`
- `biaya_justifikasi` & `biaya_terealisasi`
- `materi_pemateri` (daftar)
- `penanggung_jawab` (Ikhwan & Akhwat)
- `kendala` (daftar)
- `persentase_keberhasilan`:
  - `peserta` (normalisasi caping 100%)
  - `dana` (`-` bila tidak ada anggaran)
  - `waktu` (berbasis minggu aktif atau selisih hari tayang `H±5=100%`, `H±10=90%`, `H±15=80%`, `H±20=70%`, `H±25=60%`, `H±30=50%`, `>30=30%`)
  - `tayang[]` (opsional, untuk progja multi-tayang seperti E-KOMEN & SEKTOR)
  - `catatan`

Contoh pada periode 2025–2026:
1. **DaMAI (Dahsyatnya Mentoring Agama Islam)** — No. I
2. **E-KOMEN (Evaluasi Kelompok Mentoring)** — No. II (8 kali tayang)
3. **SEKTOR (Sekolah Mentor)** — No. III (2 kali tayang)

### B. Program Kerja Tambahan (di luar MUKER, disetujui Ketum)

Struktur atribut ringkas: `nama_program`, `deskripsi_kegiatan`, `waktu`, `tempat`, `peserta`, `biaya`, `catatan`.
Contoh:
1. **Mentoring Camp** (Khusus Ikhwan)
2. **Mentoring Champions** (Khusus Ikhwan)

### C. Tabel Rekapitulasi Persentase Keberhasilan Progja Utama (Hal. 13)

Kolom: `No.`, `Nama Progja`, `Rerata Peserta (%)`, `Rerata Waktu (%)`, `Rerata Dana (%)`.
Baris akhir: **Rerata (%)** seluruh progja utama (diabaikan jika nilainya `-`/kosong).

## 4. BAB III — Penutup (Hal. 14)

- **Problematika yang Dihadapi** (bullet list)
- **Pesan dan Saran** (numbered list)
- **Tim Penyusun** (numbered list)
- **Pengesahan / Tanda Tangan**:
  - Tempat & Tanggal (mis. `Medan, 13 Maret 2026`)
  - Nama Divisi & Periode
  - Jabatan (mis. `Kepala Divisi Mentoring Agama Islam`)
  - Nama Lengkap & NIM

## 5. Lampiran 1 — Laporan Keuangan (Hal. 15–16)

1. **Pemasukan Dana**: `No`, `Tanggal`, `Sumber Dana`, `Penerima`, `Jumlah` → `TOTAL` otomatis.
2. **Pengembalian Dana**: `No`, `Tanggal`, `Tujuan Dana`, `Pengirim`, `Jumlah` → `TOTAL` otomatis.
3. **Pengeluaran Dana per Progja/Sesi** (mis. SEKTOR Kelas Besar 1, SEKTOR Kelas Besar 2, Mentoring Champions):
   - `No`, `Jenis Pengeluaran`, `Jumlah`, `Harga Satuan`, `Total` (`Jumlah * Harga Satuan`) → subtotal per kelompok otomatis.
4. **Total Pengeluaran** otomatis & **Saldo Akhir** (`Total Pemasukan - Total Pengembalian - Total Pengeluaran`).

## 6. Lampiran 2 — Dokumentasi, Absensi, dan Bukti Transaksi (Hal. 17–28)

- **Tautan Arsip Utama** (URL arsip eksternal opsional).
- **Item Lampiran per Progja**:
  - `progja` / kategori
  - `judul` / keterangan
  - `media_key` (disimpan di Telegram Storage via `storage_driver.php`)
  - `filename` & `mime`

## 7. Catatan Perbaikan Kalkulasi & Konsistensi dari Dokumen Lama

Pada dokumen referensi 2025–2026 ditemukan beberapa hal yang **wajib dicegah** oleh kalkulator otomatis:
1. Inkonsistensi penulisan web pada kop surat (`ukmipolmed.xo.je` vs `s.id/ukmipolmed`) → gunakan 1 sumber konfigurasi kop.
2. Salah ketik angka di tabel E-KOMEN tayang ke-6 (`74%` tertulis pada rumus rata-rata padahal realisasi Ikhwan 18/24 = `75%`) → seluruh persentase dihitung langsung dari angka realisasi/target.
3. Salah ketik jumlah anggota pada narasi ("7 anggota + 2" vs hitungan otomatis) → jumlah awal/akhir selalu dihitung dari daftar nama.
4. Penomoran item pengeluaran yang melompat/ganda → penomoran tabel selalu otomatis `1..N`.
5. Konsistensi perhitungan `Total = Jumlah * Harga Satuan` serta rekap `Saldo = Pemasukan - Pengembalian - Pengeluaran`.
