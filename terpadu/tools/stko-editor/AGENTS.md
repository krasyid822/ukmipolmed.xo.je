# AGENTS.md — STKO Visual Diagram Editor (Mermaid & S3-Backed)

## 1. Project Overview & Core Philosophy
Aplikasi ini adalah editor GUI berbasis web untuk menyusun **STKO (Struktur Tata Kelola Organisasi)** pada kanvas virtual berukuran standar **ISO A4 Landscape**.
- **Pure GUI Experience:** Pengunjung hanya berinteraksi dengan antarmuka kanvas visual (tambah/edit/hapus objek jabatan, tarik relasi, ketik judul, impor/ekspor). Kode mentah Mermaid **tidak ditampilkan** di layar utama.
- **Single Source of Truth (`.mmd` di S3):** Seluruh state aplikasi—termasuk judul header, struktur hierarki, dan relasi—disimpan langsung sebagai satu file teks berekstensi `.mmd` di **S3 Object Storage** secara real-time. Tidak menggunakan database SQL.

---

## 2. Tech Stack & Strict Constraints
- **Backend Language:** Pure Vanilla PHP 8.2+.
- **Zero-Framework & Zero-Composer:** Dilarang keras menggunakan framework pihak ketiga maupun menginstal paket via Composer (`vendor/`). Gunakan hanya fungsi bawaan PHP dan modul internal proyek yang sudah ada.
- **Type Safety (PHP):** Wajib menyertakan `declare(strict_types=1);` di baris paling atas setiap file PHP, lengkap dengan *type hinting* pada parameter dan *return type*.
- **Frontend Stack:** Pure Vanilla JavaScript (ES6+ modular) dan CSS3 murni tanpa *bundler* (Webpack/Vite) atau framework UI (React/Vue).
- **Client Libraries (via CDN/Static Assets):**
  - `mermaid.js`: Khusus sebagai engine *auto-layout* dan generator SVG.
  - `pdf.js` (PDF.js): Khusus untuk membaca teks dan struktur vektor saat fitur **Impor dari PDF** dijalankan di browser.
  - `jspdf` + `svg2pdf.js`: Khusus untuk fitur **Ekspor ke PDF Full Vektor**.

---

## 3. System Architecture & S3 Storage Integration
- **Reuse Existing S3 Handler:** Backend PHP **wajib menggunakan S3 handler/adapter yang sudah tersedia di dalam proyek** untuk membaca (`GET`) dan menulis (`PUT`) objek `.mmd`. Dilarang menulis ulang *client* S3 atau penandatanganan SigV4 baru dari nol.
- **Debounced Auto-Save (Frontend -> PHP -> S3):**
  - Setiap perubahan pada GUI (ketik judul, tambah/ubah/hapus kotak atau garis) wajib memicu sinkronisasi otomatis ke endpoint PHP menggunakan *debounce* **500ms** setelah interaksi terakhir berhenti agar tidak membanjiri API S3 dengan request berlebihan.
- **Key/Filename Security:**
  - PHP wajib memvalidasi parameter nama/key file `.mmd` menggunakan regex ketat `^[a-zA-Z0-9_-]+\.mmd$` sebelum meneruskannya ke S3 handler untuk mencegah *Path/Key Injection*.

---

## 4. STKO Domain & Visual Rules (Strict Constraints)
1. **Objek Jabatan / Unit (Persegi Panjang Siku):**
   - Seluruh entitas jabatan **wajib** direpresentasikan sebagai **persegi panjang bersudut siku 90 derajat (sharp corners)**.
   - Sintaks Mermaid wajib memakai bracket siku: `node_id["<b>Nama Jabatan</b><br/>Nama Pejabat"]`. Dilarang menggunakan bentuk stadium `([...])`, rounded `(...)`, atau belah ketupat `{...}`.
   - Konfigurasi tema dan CSS SVG Mermaid wajib memaksa `rx="0"` dan `ry="0"` pada seluruh elemen `<rect>` node.

2. **Garis Komando (Hierarchical Command Line):**
   - **Visual:** Garis solid/biasa (`-->` atau `---`).
   - **Arah Aliran:** Wajib mengalir **vertikal dari atas ke bawah** (Objek Atasan -> Objek Bawahan).
   - **Validasi GUI:** Satu objek bawahan hanya memiliki satu jalur komando utama dari atasannya.

3. **Garis Koordinasi (Horizontal Coordination Line):**
   - **Visual:** Garis putus-putus mendatar (`-.-` atau `<-.->`).
   - **Arah Aliran:** Wajib mengalir **mendatar (horizontal) dan sejajar** antar dua objek yang memiliki kedudukan/level hierarki setara.
   - **Validasi GUI:** Antarmuka editor wajib menolak pembuatan garis koordinasi antar-objek yang berbeda level kedalaman hierarki, serta menolak pembuatan garis komando secara mendatar.

---

## 5. Auto-Layout Integrity & Deterministic Serialization
- **Zero Manual Positioning:** Dilarang menulis logika perhitungan koordinat `(x, y)` manual pada node pasca-rendering. Penempatan kotak dan jalur garis wajib 100% diserahkan kepada engine *auto-layout* Mermaid (`flowchart TD`).
- **Canonical `.mmd` File Format:** Serializer wajib menulis isi file `.mmd` ke S3 dengan urutan blok baku berikut agar parsing dua arah deterministik dan garis koordinasi tetap sejajar mendatar tanpa merusak *rank* vertikal:
  ```mermaid
  %% stko_title: BARIS JUDUL 1 | BARIS JUDUL 2 | BARIS JUDUL 3
  flowchart TD
      %% 1. Blok Deklarasi Node (Persegi Panjang)
      node_1["<b>Direktur Utama</b><br/>Budi Santoso"]
      node_2["<b>Manajer Operasional</b><br/>Siti Aminah"]
      node_3["<b>Manajer Keuangan</b><br/>Andi Wijaya"]

      %% 2. Blok Garis Komando (Vertikal Atas-ke-Bawah)
      node_1 --> node_2
      node_1 --> node_3

      %% 3. Blok Garis Koordinasi (Mendatar Setara - Ditulis Paling Bawah)
      node_2 -.- node_3

    ```

* **No Layout-Breaking Hacks:** Dilarang menyisipkan node bayangan (*spacer nodes*) atau *invisible links* (`~~~`).

---

## 6. Locked ISO A4 Landscape, Auto-Pagination & Off-Page Connectors

1. **Locked Paper Format (ISO A4 Landscape):**
* Ukuran dan orientasi kertas **dikunci permanen pada ISO A4 Landscape (297mm x 210mm)**. Dilarang menyediakan opsi pengubahan ukuran kertas (Letter/Legal/F4) maupun orientasi Portrait.
* Engine rendering pertama-tama melakukan *auto-scale* (`viewBox` scaling) agar seluruh diagram muat dalam **1 lembar ISO A4 Landscape**.


2. **Readability Threshold & Auto-Pagination (Kanvas Baru):**
* Tetapkan batas skala minimum terbaca (`MIN_SCALE = 0.65` atau ukuran font efektif minimal `8pt` pada kertas A4 Landscape).
* Jika dimensi diagram melebihi kapasitas 1 lembar A4 Landscape pada skala minimum tersebut, modul *Pagination Engine* di frontend wajib **memecah subtree yang meluap ke kanvas halaman A4 Landscape berikutnya** secara otomatis.
* **Data Integrity:** Pemecahan halaman dan penambahan simbol penghubung hanya terjadi di lapisan rendering frontend; file `.mmd` di S3 tetap menyimpan satu pohon STKO utuh.


3. **Simbol Penghubung (Off-Page Connector):**
* **Pengecualian Bentuk Node:** Khusus simbol penghubung antar-kanvas, gunakan bentuk **lingkaran kecil** (`conn_out_1(("1"))` dan `conn_in_1(("1"))`).
* **Pasangan Identik:** Cabang yang terpotong dari Kanvas N berhenti di `Parent --> conn_out_1(("1"))`, dan dilanjutkan pada bagian atas Kanvas N+1 dimulai dari `conn_in_1(("1"))` sebagai *root* sementara.
* **Auto-Merge:** Jika penghapusan node membuat diagram kembali muat dalam 1 lembar A4 Landscape, kanvas tambahan dan simbol penghubung otomatis hilang.



---

## 7. Paper Header (Caps + Bold) & Smart Legend Placement

1. **Header Judul Kertas (Editable Title Block):**
* **Lokasi & Gaya Permanen:** Tampil di bagian atas **setiap lembar kanvas ISO A4 Landscape**. Gaya teks **terkunci permanen**: rata tengah (`text-align: center`), huruf kapital paksa (`UPPERCASE`), dan **tebal (`font-weight: bold`)**. Pengunjung tidak dapat mengubah font, ukuran, ketebalan, kapitalisasi, maupun perataan teks.
* **Batasan Input:** Pengunjung dapat mengetik langsung (*inline editable*) dan menekan `Enter` untuk turun baris, dengan **batas keras maksimal 3 baris** (baris ke-4 dan seterusnya, termasuk dari *paste*, wajib diblokir/dipotong secara programatis).
* **Sinkronisasi:** Teks judul otomatis dikonversi ke huruf kapital (`toUpperCase()`) dan disimpan di baris pertama file `.mmd` (`%% stko_title: ...`).


2. **Legenda Garis Otomatis (Collision-Free Placement):**
* **Lokasi & Replikasi:** Tampil di **setiap lembar kanvas ISO A4 Landscape**.
* **Isi Legenda:**
* Garis solid (`───`) : **Garis Komando**
* Garis putus-putus (`- - -`) : **Garis Koordinasi**
* Lingkaran penghubung (`( 1 )`) : **Simbol Penghubung** (ditampilkan secara kondisional **hanya jika** diagram terpecah lebih dari 1 halaman A4).


* **Deteksi Ruang Kosong (Anti-Overlap):** Sistem menghitung *bounding box* SVG diagram terhadap batas kertas A4 Landscape dan menempelkan legenda pada area kosong tanpa tabrakan dengan urutan prioritas:
1. Pojok Kanan Bawah kertas.
2. Pojok Kiri Bawah kertas.
3. Pojok Kanan Atas (di bawah area header judul).
4. Jika seluruh sudut terisi diagram, legenda ditempatkan pada slot cadangan bagian bawah kertas dan tinggi area diagram dikurangi secara dinamis agar tidak tumpang tindih.





---

## 8. Import & Vector PDF Export Specifications

1. **Impor Kode Mermaid (File `.mmd`/`.txt` & Clipboard):**
* Menyediakan aksi impor melalui unggah file lokal maupun tempel langsung dari *clipboard* (`navigator.clipboard.readText()` atau modal paste).
* Input kode Mermaid wajib divalidasi dan dinormalisasi oleh parser kanonik STKO: node non-persegi panjang otomatis dikonversi menjadi persegi panjang, relasi divalidasi sesuai aturan komando/koordinasi, lalu langsung di-render ke kanvas GUI dan disimpan ke S3 melalui S3 handler proyek.


2. **Impor dari PDF (Client-Side Reconstruction):**
* Menggunakan `pdf.js` di browser untuk mengekstrak teks beserta koordinat posisi `(x, y)` dan elemen garis vektor dari file PDF yang diunggah.
* **Fast-Path Metadata:** Jika file PDF memiliki metadata/teks terstruktur yang dihasilkan oleh aplikasi ini, rekonstruksi langsung seluruh pohon STKO beserta judul header-nya.
* **Heuristic Reconstruction:** Jika berasal dari PDF eksternal, kelompokkan teks berdasarkan kedekatan koordinat kotak, urutkan hierarki komando berdasarkan sumbu vertikal (Y atas ke bawah), deteksi relasi sejajar (Y setara) sebagai koordinasi, lalu konversi ke state GUI dan simpan ke S3.


3. **Ekspor ke PDF Full Vektor & Teks (Zero-Rasterization):**
* **Larangan Raster:** Dilarang keras menggunakan `html2canvas` atau merender kanvas menjadi gambar bitmap (PNG/JPEG) ke dalam PDF.
* **Pure SVG-to-PDF Pipeline:**
* Khusus saat proses ekspor PDF, Mermaid wajib merender SVG dengan konfigurasi `htmlLabels: false` agar seluruh label jabatan dan nama pejabat dirender sebagai elemen `<text>` SVG murni (bukan `<foreignObject>` HTML), sehingga teks tetap **100% vektor, tajam di segala tingkat zoom, dan dapat diseleksi/dicari (selectable text)** di PDF reader.
* Header judul (kapital, bold, rata tengah), bingkai/garis diagram, simbol penghubung, dan kotak legenda dikonversi langsung menjadi jalur vektor (*vector paths*) dan teks PDF asli berukuran **297mm x 210mm (ISO A4 Landscape)** menggunakan `jsPDF` + `svg2pdf.js`, menghasilkan dokumen multi-halaman sesuai jumlah kanvas aktif.