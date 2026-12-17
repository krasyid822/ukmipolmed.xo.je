## Slot Kerja
Pilih slot yang dikerjakan pada PR ini:
- [ ] Slot 1: Publik & SEO
- [ ] Slot 2: Panel Admin & Penulis
- [ ] Slot 3: Layanan & Interaksi
- [ ] Slot 4A: Terpadu — Kelola Kelompok Mentoring
- [ ] Slot 4B: Terpadu — Kelola Pembentukan Mentor (mangkrak / butuh dilanjutkan)
- [ ] Slot 4C: Terpadu — Tools Operasional
- [ ] Slot 4D: Terpadu — AppStore
- [ ] Slot 5: Dokumentasi (`docs/`)
- [ ] Slot 6: UI & Styling
- [ ] Core & Infrastruktur (khusus maintainer / koordinasi terlebih dahulu)

## Ringkasan & Alasan
<!-- Jelaskan apa yang diubah dan kenapa perubahan ini diperlukan -->

## Cara Pengujian
<!-- Jelaskan langkah pengujian lokal (misalnya via ./localhost.sh) -->

## Checklist Wajib
- [ ] Branch sudah di-rebase ke `main` terbaru (`git pull --rebase origin main`).
- [ ] Perubahan hanya menyentuh file di slot yang dikerjakan (tidak mencampur refactor dengan fitur).
- [ ] Tidak ada file runtime/rahasia yang ikut ter-commit (`data.json`, `storage_config.php`, `.env`, dll.).
- [ ] Mematuhi `AGENTS.md` (URL bersih tanpa `.php`, Modal UI tanpa `alert()`/`confirm()`, error lewat `ukmi_respond_error()`).
- [ ] Dokumentasi `/docs` sudah diperbarui jika perubahan memengaruhi fitur/alur pengguna.
