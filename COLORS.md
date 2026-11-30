# Panduan Sistem Warna UKMI POLMED (`style.css`)

Dokumentasi resmi token warna yang digunakan pada `style.css`. Aplikasi menggunakan **Dark Theme** sebagai tema bawaan (`:root`) dan **Light Theme** melalui atribut `[data-theme="light"]`.

---

## 1. Token Dasar (`:root`)

Token warna utama yang tersedia secara global:

| Token | Nilai | Peran |
| :--- | :--- | :--- |
| `--color-primary` | `#1E824C` | Hijau utama UKMI POLMED |
| `--color-secondary` | `#D8EFE2` | Hijau lembut / permukaan sekunder (light) |
| `--color-background` | `#ECEEE9` | Latar belakang utama (light) |
| `--color-surface` | `#F5F6F2` | Permukaan kartu & panel (light) |
| `--color-foreground` | `#222825` | Warna teks utama (light) |
| `--color-accent` | `#E6A817` | Aksen emas / sorotan |
| `--color-white` | `#FFFFFF` | Putih murni |

---

## 2. Tema Bawaan: Dark Theme (`:root`)

| Variabel | Nilai | Fungsi |
| :--- | :--- | :--- |
| `--bg` | `#070b1a` | Latar belakang halaman |
| `--card` / `--panel` | `rgba(255, 255, 255, 0.06)` | Permukaan kartu & panel |
| `--panel-soft` | `rgba(255, 255, 255, 0.04)` | Panel sekunder lembut |
| `--stroke` / `--line` | `rgba(255, 255, 255, 0.1)` | Garis batas & pemisah |
| `--text` | `#e9eef7` | Teks utama |
| `--muted` | `#c7d1e1` | Teks sekunder / keterangan |
| `--accent` | `#6cf7c5` | Aksen utama (mint) |
| `--accent-2` | `#7cc9ff` | Aksen sekunder (biru) |
| `--accent-soft` | `rgba(108, 247, 197, 0.14)` | Latar aksen transparan |
| `--danger` | `#f87171` | Status error / destruktif |
| `--ok` | `#4ade80` | Status sukses |
| `--gold` | `#e6c15b` | Sorotan emas |
| `--glass` | `rgba(0, 0, 0, 0.55)` | Efek kaca / overlay |
| `--radius` | `14px` | Radius sudut standar |
| `--shadow` | `0 18px 45px rgba(0, 0, 0, 0.45)` | Bayangan kartu |

---

## 3. Light Theme (`[data-theme="light"]`)

| Variabel | Nilai / Referensi | Fungsi |
| :--- | :--- | :--- |
| `--bg` | `var(--color-background)` (`#ECEEE9`) | Latar belakang halaman |
| `--card` / `--panel` | `var(--color-surface)` (`#F5F6F2`) | Permukaan kartu & panel |
| `--panel-soft` | `var(--color-secondary)` (`#D8EFE2`) | Panel sekunder |
| `--stroke` | `rgba(34, 40, 37, 0.12)` | Garis batas |
| `--line` | `rgba(34, 40, 37, 0.14)` | Garis pemisah |
| `--text` | `var(--color-foreground)` (`#222825`) | Teks utama |
| `--muted` | `#4F5D55` | Teks sekunder / keterangan |
| `--accent` | `var(--color-primary)` (`#1E824C`) | Aksen utama |
| `--accent-2` | `var(--color-accent)` (`#E6A817`) | Aksen sekunder |
| `--accent-soft` | `var(--color-secondary)` (`#D8EFE2`) | Latar aksen lembut |
| `--danger` | `#DC2626` | Status error / destruktif |
| `--ok` | `#1E824C` | Status sukses |
| `--gold` | `var(--color-accent)` (`#E6A817`) | Sorotan emas |
| `--glass` | `rgba(245, 246, 242, 0.88)` | Efek kaca / overlay |
| `--shadow` | `0 12px 30px rgba(34, 40, 37, 0.08)` | Bayangan kartu |

---

## 4. Kelas Utilitas Resmi

- `.btn-primary` — latar `var(--color-primary)`, teks `var(--color-white)`
- `.btn-accent` — latar `var(--color-accent)`, teks `var(--color-foreground)`
- `.card-secondary` — latar `var(--color-secondary)`, teks `var(--color-foreground)`
