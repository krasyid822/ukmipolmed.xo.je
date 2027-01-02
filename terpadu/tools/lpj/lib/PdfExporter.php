<?php
/**
 * PdfExporter.php — Render HTML A4 print-ready untuk ekspor PDF dari browser.
 */

declare(strict_types=1);

final class LpjPdfExporter
{
    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    private static function fmtPct($v): string
    {
        return $v === null ? '-' : number_format((float) $v, 2, ',', '.') . '%';
    }

    private static function fmtRp(float $v): string
    {
        return 'Rp ' . number_format($v, 0, ',', '.');
    }

    public static function renderHtml(array $draft): string
    {
        $draft = LpjCalculator::recompute($draft);
        $kop = $draft['kop'] ?? [];
        $bab1 = $draft['bab1'] ?? [];
        $bab2 = $draft['bab2'] ?? [];
        $bab3 = $draft['bab3'] ?? [];
        $l1 = $draft['lampiran1'] ?? [];
        $l2 = $draft['lampiran2'] ?? [];
        $comp = $draft['computed'] ?? [];
        $scores = $comp['progja_scores'] ?? [];
        $rekap = $comp['rekap_progja'] ?? [];
        $keu = $comp['keuangan'] ?? [];

        ob_start();
        ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="robots" content="noindex, nofollow">
<title><?php echo self::h((string) ($kop['judul_sampul'] ?? 'LPJ')); ?> — <?php echo self::h((string) ($kop['periode'] ?? '')); ?></title>
<style>
  @page { size: A4; margin: 18mm; }
  body { font-family: "Times New Roman", Georgia, serif; color: #111; line-height: 1.45; margin: 0; background: #f1f5f9; }
  .toolbar { position: sticky; top: 0; background: #0f172a; color: #fff; padding: 10px 16px; display: flex; justify-content: space-between; align-items: center; font-family: system-ui, sans-serif; font-size: 14px; }
  .toolbar button { background: #38bdf8; color: #0f172a; border: 0; padding: 8px 14px; border-radius: 6px; font-weight: 600; cursor: pointer; }
  .sheet { max-width: 210mm; margin: 16px auto; background: #fff; padding: 20mm; box-shadow: 0 2px 12px rgba(0,0,0,.1); }
  .kop { display: flex; align-items: center; justify-content: space-between; gap: 14px; border-bottom: 3px double #111; padding-bottom: 10px; margin-bottom: 24px; }
  .kop-logo { width: 92px; height: 92px; object-fit: contain; flex-shrink: 0; }
  .kop-text { flex: 1; text-align: center; }
  .kop h1 { font-size: 16pt; margin: 0; }
  .kop p { margin: 2px 0; font-size: 10pt; }
  .cover { text-align: center; margin: 60px 0; }
  .cover h2 { font-size: 18pt; margin: 8px 0; }
  .page-break { page-break-after: always; }
  h3 { text-align: center; margin: 0 0 12px; font-size: 14pt; }
  h4 { margin: 14px 0 6px; font-size: 11.5pt; }
  .print-layout { width: 100%; border-collapse: collapse; margin: 0; border: 0; }
  .print-head-cell, .print-body-cell { border: 0; padding: 0; }
  .print-head-cell { padding-bottom: 14px; }
  .print-layout thead { display: table-header-group; }
  .print-layout tbody { display: table-row-group; }
  table:not(.print-layout) { width: 100%; border-collapse: collapse; margin: 8px 0 14px; font-size: 10.5pt; }
  table:not(.print-layout) th, table:not(.print-layout) td { border: 1px solid #333; padding: 6px 8px; vertical-align: top; text-align: left; }
  table:not(.print-layout) th { background: #e2e8f0; }
  .sign { margin-top: 28px; width: 260px; margin-left: auto; }
  @media print {
    body { background: #fff; }
    .toolbar { display: none; }
    .sheet { margin: 0; padding: 0; box-shadow: none; max-width: none; }
  }
</style>
</head>
<body>
<div class="toolbar">
  <span>Pratinjau Cetak PDF — <?php echo self::h((string) ($kop['subjudul_sampul'] ?? 'LPJ')); ?></span>
  <button type="button" onclick="window.print()">Cetak / Simpan PDF</button>
</div>
<div class="sheet">
  <table class="print-layout">
    <thead>
      <tr>
        <td class="print-head-cell">
          <div class="kop" style="margin-bottom:0;">
            <img class="kop-logo" src="/foto?key=ukmipolmed%2Fuploads%2Fcc5ff12bb15725123611ff26ff4c7a8e733d79cb.webp" alt="Logo Politeknik Negeri Medan">
            <div class="kop-text">
              <h1><?php echo self::h((string) ($kop['organisasi'] ?? '')); ?></h1>
              <div><strong><?php echo self::h((string) ($kop['institusi'] ?? '')); ?></strong></div>
              <p><?php echo self::h((string) ($kop['alamat'] ?? '')); ?></p>
              <p>E-mail: <?php echo self::h((string) ($kop['email'] ?? '')); ?> | Web: <?php echo self::h((string) ($kop['web'] ?? '')); ?></p>
            </div>
            <img class="kop-logo" src="/logo-ukmi-vector.svg" alt="Logo UKMI Politeknik Negeri Medan">
          </div>
        </td>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td class="print-body-cell">
  <div class="cover">
    <h2><?php echo self::h((string) ($kop['judul_sampul'] ?? 'LAPORAN PERTANGGUNGJAWABAN')); ?></h2>
    <h2><?php echo self::h((string) ($kop['subjudul_sampul'] ?? '')); ?></h2>
    <h3>PERIODE <?php echo self::h((string) ($kop['periode'] ?? '')); ?></h3>
  </div>
  <div class="page-break"></div>

  <h3>BAB I<br>TUJUAN, FUNGSI, DAN KONDISI</h3>
  <h4>1. Tujuan dan Fungsi</h4>
  <p><strong>Tujuan:</strong> <?php echo self::h((string) ($bab1['tujuan'] ?? '')); ?></p>
  <ol><?php foreach (($bab1['fungsi'] ?? []) as $f): ?><li><?php echo self::h((string) $f); ?></li><?php endforeach; ?></ol>
  <h4>2. Kondisi Internal</h4>
  <p>Total anggota awal kepengurusan: <strong><?php echo (int) ($comp['keanggotaan']['awal_total'] ?? 0); ?> orang</strong>. Total anggota aktif akhir kepengurusan: <strong><?php echo (int) ($comp['keanggotaan']['akhir_total'] ?? 0); ?> orang</strong>.</p>
  <p><strong>Sistem Kerja:</strong> <?php echo nl2br(self::h((string) ($bab1['sistem_kerja'] ?? '-'))); ?></p>
  <p><strong>Pendanaan:</strong> <?php echo nl2br(self::h((string) ($bab1['pendanaan'] ?? '-'))); ?></p>
  <h4>3. Kondisi Eksternal</h4>
  <p><?php echo nl2br(self::h((string) ($bab1['kondisi_eksternal'] ?? '-'))); ?></p>
  <div class="page-break"></div>

  <h3>BAB II<br>PROGRAM KERJA</h3>
  <?php foreach (($bab2['progja_utama'] ?? []) as $i => $p):
    if (!is_array($p)) continue;
    $sc = $scores[$i] ?? [];
  ?>
  <h4><?php echo ($i + 1) . '. ' . self::h((string) ($p['nama'] ?? '')); ?></h4>
  <p><?php echo nl2br(self::h((string) ($p['deskripsi'] ?? ''))); ?></p>
  <table>
    <tr><th>Aspek</th><th>Justifikasi</th><th>Terealisasi</th></tr>
    <tr><td>Waktu</td><td><?php echo self::h((string) ($p['waktu_justifikasi'] ?? '-')); ?></td><td><?php echo self::h((string) ($p['waktu_terealisasi'] ?? '-')); ?></td></tr>
    <tr><td>Tempat</td><td><?php echo self::h((string) ($p['tempat_justifikasi'] ?? '-')); ?></td><td><?php echo self::h((string) ($p['tempat_terealisasi'] ?? '-')); ?></td></tr>
    <tr><td>Peserta</td><td><?php echo self::h((string) ($p['peserta_target'] ?? 0)); ?></td><td><?php echo self::h((string) ($p['peserta_realisasi'] ?? 0)); ?></td></tr>
    <tr><td>Biaya</td><td><?php echo self::fmtRp((float) ($p['dana_target'] ?? 0)); ?></td><td><?php echo self::fmtRp((float) ($p['dana_realisasi'] ?? 0)); ?></td></tr>
  </table>
  <p><strong>Persentase Keberhasilan:</strong> Peserta <?php echo self::fmtPct($sc['peserta_pct'] ?? null); ?> | Waktu <?php echo self::fmtPct($sc['waktu_pct'] ?? null); ?> | Dana <?php echo self::fmtPct($sc['dana_pct'] ?? null); ?></p>
  <?php endforeach; ?>

  <h4>Rekapitulasi Persentase Keberhasilan Progja Utama</h4>
  <table>
    <tr><th>No</th><th>Nama Progja</th><th>Peserta</th><th>Waktu</th><th>Dana</th></tr>
    <?php foreach (($bab2['progja_utama'] ?? []) as $i => $p):
      $sc = $scores[$i] ?? [];
    ?>
    <tr>
      <td><?php echo $i + 1; ?></td>
      <td><?php echo self::h((string) ($p['nama'] ?? '')); ?></td>
      <td><?php echo self::fmtPct($sc['peserta_pct'] ?? null); ?></td>
      <td><?php echo self::fmtPct($sc['waktu_pct'] ?? null); ?></td>
      <td><?php echo self::fmtPct($sc['dana_pct'] ?? null); ?></td>
    </tr>
    <?php endforeach; ?>
    <tr>
      <th colspan="2">Rerata (%)</th>
      <th><?php echo self::fmtPct($rekap['peserta_avg'] ?? null); ?></th>
      <th><?php echo self::fmtPct($rekap['waktu_avg'] ?? null); ?></th>
      <th><?php echo self::fmtPct($rekap['dana_avg'] ?? null); ?></th>
    </tr>
  </table>
  <div class="page-break"></div>

  <h3>BAB III<br>PENUTUP</h3>
  <h4>Problematika yang Dihadapi</h4>
  <ul><?php foreach (($bab3['problematika'] ?? []) as $it): ?><li><?php echo self::h((string) $it); ?></li><?php endforeach; ?></ul>
  <h4>Pesan dan Saran</h4>
  <ol><?php foreach (($bab3['pesan_saran'] ?? []) as $it): ?><li><?php echo self::h((string) $it); ?></li><?php endforeach; ?></ol>
  <h4>Tim Penyusun</h4>
  <ol><?php foreach (($bab3['tim_penyusun'] ?? []) as $it): ?><li><?php echo self::h((string) $it); ?></li><?php endforeach; ?></ol>
  <div class="sign">
    <p><?php echo self::h((string) ($bab3['tempat_tanggal'] ?? '')); ?><br><strong><?php echo self::h((string) ($bab3['jabatan_pengesah'] ?? '')); ?></strong></p>
    <br><br>
    <p><strong><?php echo self::h((string) ($bab3['nama_pengesah'] ?? '')); ?></strong><br>NIM. <?php echo self::h((string) ($bab3['nim_pengesah'] ?? '')); ?></p>
  </div>
  <div class="page-break"></div>

  <h3>LAMPIRAN 1 — LAPORAN KEUANGAN</h3>
  <table>
    <tr><th>Ringkasan</th><th>Jumlah</th></tr>
    <tr><td>Total Pemasukan</td><td><?php echo self::fmtRp((float) ($keu['total_pemasukan'] ?? 0)); ?></td></tr>
    <tr><td>Total Pengembalian</td><td><?php echo self::fmtRp((float) ($keu['total_pengembalian'] ?? 0)); ?></td></tr>
    <tr><td>Total Pengeluaran</td><td><?php echo self::fmtRp((float) ($keu['total_pengeluaran'] ?? 0)); ?></td></tr>
    <tr><th>Saldo Akhir</th><th><?php echo self::fmtRp((float) ($keu['saldo_akhir'] ?? 0)); ?></th></tr>
  </table>

  <h3>LAMPIRAN 2 — DOKUMENTASI & BUKTI TRANSAKSI</h3>
  <?php if (!empty($l2['arsip_url'])): ?><p>Tautan Arsip: <?php echo self::h((string) $l2['arsip_url']); ?></p><?php endif; ?>
  <ol><?php foreach (($l2['items'] ?? []) as $it): ?><li>[<?php echo self::h((string) ($it['progja'] ?? '-')); ?>] <?php echo self::h((string) ($it['judul'] ?? '')); ?></li><?php endforeach; ?></ol>
        </td>
      </tr>
    </tbody>
  </table>
</div>
</body>
</html>
        <?php
        return (string) ob_get_clean();
    }
}
