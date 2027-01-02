<?php
/**
 * DocxExporter.php — Generator DOCX murni PHP (ZipArchive + XMLWriter).
 */

declare(strict_types=1);

final class LpjDocxExporter
{
    private const POLMED_LOGO_KEY = 'ukmipolmed/uploads/cc5ff12bb15725123611ff26ff4c7a8e733d79cb.webp';

    public static function buildBinary(array $draft): string
    {
        $draft = LpjCalculator::recompute($draft);
        $tmp = tempnam(sys_get_temp_dir(), 'ukmi_lpj_docx_');
        if ($tmp === false) {
            throw new RuntimeException('Gagal membuat berkas sementara DOCX.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::OVERWRITE | ZipArchive::CREATE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('Gagal membuka arsip DOCX.');
        }

        $polmedPng = self::loadPolmedLogoPng();
        $ukmiPng = self::loadUkmiLogoPng();
        $hasPolmed = $polmedPng !== null && $polmedPng !== '';
        $hasUkmi = $ukmiPng !== null && $ukmiPng !== '';

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml($hasPolmed || $hasUkmi));
        $zip->addFromString('_rels/.rels', self::relsXml());
        $zip->addFromString('word/_rels/document.xml.rels', self::documentRelsXml($hasPolmed, $hasUkmi));
        $zip->addFromString('word/styles.xml', self::stylesXml());
        if ($hasPolmed) {
            $zip->addFromString('word/media/logo_polmed.png', $polmedPng);
        }
        if ($hasUkmi) {
            $zip->addFromString('word/media/logo_ukmi.png', $ukmiPng);
        }
        $zip->addFromString('word/document.xml', self::documentXml($draft, $hasPolmed, $hasUkmi));
        $zip->close();

        $bin = (string) @file_get_contents($tmp);
        @unlink($tmp);
        return $bin;
    }

    private static function loadPolmedLogoPng(): ?string
    {
        $raw = null;
        if (function_exists('storage_get') && function_exists('storage_driver_mode') && storage_driver_mode() !== 'none') {
            $res = @storage_get(self::POLMED_LOGO_KEY);
            if (is_array($res) && !empty($res['ok']) && is_string($res['body'] ?? null)) {
                $raw = $res['body'];
            }
        }
        if ($raw === null) {
            $root = dirname(__DIR__, 4);
            $candidates = glob($root . '/.local-s3/*/'. self::POLMED_LOGO_KEY) ?: [];
            foreach ($candidates as $file) {
                if (is_file($file)) {
                    $raw = (string) @file_get_contents($file);
                    break;
                }
            }
        }
        if ($raw === null || $raw === '' || !function_exists('imagecreatefromstring')) {
            return null;
        }
        $im = @imagecreatefromstring($raw);
        if (!$im) {
            return null;
        }
        imagealphablending($im, false);
        imagesavealpha($im, true);
        ob_start();
        imagepng($im);
        $png = (string) ob_get_clean();
        imagedestroy($im);
        return $png !== '' ? $png : null;
    }

    private static function loadUkmiLogoPng(): ?string
    {
        $path = dirname(__DIR__, 4) . '/logo-ukmi.png';
        if (!is_file($path)) {
            return null;
        }
        $bin = @file_get_contents($path);
        return is_string($bin) && $bin !== '' ? $bin : null;
    }

    private static function contentTypesXml(bool $hasImages = false): string
    {
        $png = $hasImages ? '<Default Extension="png" ContentType="image/png"/>' : '';
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . $png
            . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
            . '<Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/>'
            . '</Types>';
    }

    private static function relsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
            . '</Relationships>';
    }

    private static function documentRelsXml(bool $hasPolmed = false, bool $hasUkmi = false): string
    {
        $rels = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';
        if ($hasPolmed) {
            $rels .= '<Relationship Id="rIdPolmed" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/logo_polmed.png"/>';
        }
        if ($hasUkmi) {
            $rels .= '<Relationship Id="rIdUkmi" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/logo_ukmi.png"/>';
        }
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $rels . '</Relationships>';
    }

    private static function imageParagraph(string $rId, int $docPrId, string $name, int $emuSize = 914400): string
    {
        return '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:after="0"/></w:pPr><w:r><w:drawing>'
            . '<wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" distT="0" distB="0" distL="0" distR="0">'
            . '<wp:extent cx="' . $emuSize . '" cy="' . $emuSize . '"/>'
            . '<wp:docPr id="' . $docPrId . '" name="' . self::esc($name) . '"/>'
            . '<wp:cNvGraphicFramePr><a:graphicFrameLocks xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" noChangeAspect="1"/></wp:cNvGraphicFramePr>'
            . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
            . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
            . '<pic:nvPicPr><pic:cNvPr id="' . $docPrId . '" name="' . self::esc($name) . '"/><pic:cNvPicPr/></pic:nvPicPr>'
            . '<pic:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="' . $rId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
            . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $emuSize . '" cy="' . $emuSize . '"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
            . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:docDefaults><w:rPrDefault><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="22"/></w:rPr></w:rPrDefault></w:docDefaults>'
            . '</w:styles>';
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function p(string $text, bool $bold = false, bool $center = false, int $size = 22, int $spaceAfter = 100): string
    {
        $jc = $center ? '<w:jc w:val="center"/>' : '';
        $b = $bold ? '<w:b/>' : '';
        return '<w:p><w:pPr>' . $jc . '<w:spacing w:after="' . $spaceAfter . '"/></w:pPr>'
            . '<w:r><w:rPr>' . $b . '<w:sz w:val="' . $size . '"/></w:rPr>'
            . '<w:t xml:space="preserve">' . self::esc($text) . '</w:t></w:r></w:p>';
    }

    private static function pageBreak(): string
    {
        return '<w:p><w:r><w:br w:type="page"/></w:r></w:p>';
    }

    private static function table(array $headers, array $rows): string
    {
        $xml = '<w:tbl><w:tblPr><w:tblW w:w="9360" w:type="dxa"/><w:tblBorders>'
            . '<w:top w:val="single" w:sz="4" w:color="888888"/>'
            . '<w:left w:val="single" w:sz="4" w:color="888888"/>'
            . '<w:bottom w:val="single" w:sz="4" w:color="888888"/>'
            . '<w:right w:val="single" w:sz="4" w:color="888888"/>'
            . '<w:insideH w:val="single" w:sz="4" w:color="AAAAAA"/>'
            . '<w:insideV w:val="single" w:sz="4" w:color="AAAAAA"/>'
            . '</w:tblBorders></w:tblPr>';

        $xml .= '<w:tr>';
        foreach ($headers as $h) {
            $xml .= '<w:tc><w:tcPr><w:shd w:val="clear" w:fill="E2E8F0"/></w:tcPr>' . self::p((string) $h, true, false, 20, 40) . '</w:tc>';
        }
        $xml .= '</w:tr>';

        foreach ($rows as $row) {
            $xml .= '<w:tr>';
            foreach ($row as $cell) {
                $xml .= '<w:tc>' . self::p((string) $cell, false, false, 20, 40) . '</w:tc>';
            }
            $xml .= '</w:tr>';
        }
        $xml .= '</w:tbl>';
        return $xml;
    }

    private static function fmtPct($v): string
    {
        return $v === null ? '-' : number_format((float) $v, 2, ',', '.') . '%';
    }

    private static function fmtRp(float $v): string
    {
        return 'Rp ' . number_format($v, 0, ',', '.');
    }

    private static function documentXml(array $draft, bool $hasPolmed = false, bool $hasUkmi = false): string
    {
        $kop = is_array($draft['kop'] ?? null) ? $draft['kop'] : [];
        $bab1 = is_array($draft['bab1'] ?? null) ? $draft['bab1'] : [];
        $bab2 = is_array($draft['bab2'] ?? null) ? $draft['bab2'] : [];
        $bab3 = is_array($draft['bab3'] ?? null) ? $draft['bab3'] : [];
        $l1 = is_array($draft['lampiran1'] ?? null) ? $draft['lampiran1'] : [];
        $l2 = is_array($draft['lampiran2'] ?? null) ? $draft['lampiran2'] : [];
        $comp = is_array($draft['computed'] ?? null) ? $draft['computed'] : [];

        $body = '';

        // Kop (3 kolom: kiri logo POLMED, tengah teks kop, kanan logo UKMI)
        $leftCell = $hasPolmed ? self::imageParagraph('rIdPolmed', 1, 'Logo POLMED') : self::p('', false, true, 16, 0);
        $rightCell = $hasUkmi ? self::imageParagraph('rIdUkmi', 2, 'Logo UKMI') : self::p('', false, true, 16, 0);
        $centerCell = self::p((string) ($kop['organisasi'] ?? 'UNIT KEGIATAN MAHASISWA ISLAM (UKMI)'), true, true, 24, 20)
            . self::p((string) ($kop['institusi'] ?? 'POLITEKNIK NEGERI MEDAN'), true, true, 22, 20)
            . self::p((string) ($kop['alamat'] ?? ''), false, true, 16, 20)
            . self::p('E-mail: ' . ($kop['email'] ?? '') . ' | Web: ' . ($kop['web'] ?? ''), false, true, 16, 0);
        $body .= '<w:tbl><w:tblPr><w:tblW w:w="9360" w:type="dxa"/><w:tblBorders>'
            . '<w:top w:val="none"/><w:left w:val="none"/><w:right w:val="none"/>'
            . '<w:bottom w:val="double" w:sz="12" w:color="111111"/>'
            . '<w:insideH w:val="none"/><w:insideV w:val="none"/>'
            . '</w:tblBorders></w:tblPr><w:tr>'
            . '<w:tc><w:tcPr><w:tcW w:w="1600" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>' . $leftCell . '</w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="6160" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>' . $centerCell . '</w:tc>'
            . '<w:tc><w:tcPr><w:tcW w:w="1600" w:type="dxa"/><w:vAlign w:val="center"/></w:tcPr>' . $rightCell . '</w:tc>'
            . '</w:tr></w:tbl>';
        $body .= self::p('', false, true, 16, 200);
        $body .= self::p((string) ($kop['judul_sampul'] ?? 'LAPORAN PERTANGGUNGJAWABAN'), true, true, 32, 80);
        $body .= self::p((string) ($kop['subjudul_sampul'] ?? ''), true, true, 26, 80);
        $body .= self::p('PERIODE ' . ($kop['periode'] ?? ''), true, true, 24, 240);
        $body .= self::pageBreak();

        // BAB I
        $body .= self::p('BAB I', true, true, 26, 40);
        $body .= self::p('TUJUAN, FUNGSI, DAN KONDISI', true, true, 24, 160);
        $body .= self::p('1. Tujuan dan Fungsi', true, false, 22, 60);
        $body .= self::p('Tujuan: ' . (string) ($bab1['tujuan'] ?? ''));
        foreach (($bab1['fungsi'] ?? []) as $i => $f) {
            $body .= self::p(($i + 1) . '. ' . (string) $f, false, false, 22, 40);
        }
        $body .= self::p('2. Kondisi Internal', true, false, 22, 60);
        $ka = $bab1['keanggotaan_awal'] ?? [];
        $kk = $bab1['keanggotaan_akhir'] ?? [];
        $body .= self::p('Total Anggota Awal Kepengurusan: ' . (int) ($comp['keanggotaan']['awal_total'] ?? 0) . ' orang');
        $body .= self::p('Kepala Divisi: ' . (string) ($ka['kepala_divisi'] ?? '-') . ' | Sekretaris: ' . (string) ($ka['sekretaris_divisi'] ?? '-'));
        $body .= self::p('Total Anggota Akhir Kepengurusan (Aktif): ' . (int) ($comp['keanggotaan']['akhir_total'] ?? 0) . ' orang');
        if (!empty($kk['catatan_perubahan'])) {
            $body .= self::p('Catatan Perubahan: ' . (string) $kk['catatan_perubahan']);
        }
        $body .= self::p('Sistem Kerja: ' . (string) ($bab1['sistem_kerja'] ?? '-'));
        $body .= self::p('Pendanaan: ' . (string) ($bab1['pendanaan'] ?? '-'));
        $body .= self::p('3. Kondisi Eksternal', true, false, 22, 60);
        $body .= self::p((string) ($bab1['kondisi_eksternal'] ?? '-'));
        $body .= self::pageBreak();

        // BAB II
        $body .= self::p('BAB II', true, true, 26, 40);
        $body .= self::p('PROGRAM KERJA', true, true, 24, 160);
        $scores = $comp['progja_scores'] ?? [];
        $rekapRows = [];
        foreach (($bab2['progja_utama'] ?? []) as $i => $p) {
            if (!is_array($p)) continue;
            $sc = $scores[$i] ?? [];
            $body .= self::p(($i + 1) . '. ' . (string) ($p['nama'] ?? ''), true, false, 22, 60);
            $body .= self::p((string) ($p['deskripsi'] ?? ''));
            $body .= self::table(
                ['Aspek', 'Justifikasi', 'Terealisasi'],
                [
                    ['Waktu', (string) ($p['waktu_justifikasi'] ?? '-'), (string) ($p['waktu_terealisasi'] ?? '-')],
                    ['Tempat', (string) ($p['tempat_justifikasi'] ?? '-'), (string) ($p['tempat_terealisasi'] ?? '-')],
                    ['Peserta', (string) ($p['peserta_target'] ?? 0), (string) ($p['peserta_realisasi'] ?? 0)],
                    ['Biaya', self::fmtRp((float) ($p['dana_target'] ?? 0)), self::fmtRp((float) ($p['dana_realisasi'] ?? 0))],
                ]
            );
            $body .= self::p(
                'Keberhasilan — Peserta: ' . self::fmtPct($sc['peserta_pct'] ?? null)
                . ' | Waktu: ' . self::fmtPct($sc['waktu_pct'] ?? null)
                . ' | Dana: ' . self::fmtPct($sc['dana_pct'] ?? null),
                true, false, 20, 140
            );
            $rekapRows[] = [
                (string) ($i + 1),
                (string) ($p['nama'] ?? ''),
                self::fmtPct($sc['peserta_pct'] ?? null),
                self::fmtPct($sc['waktu_pct'] ?? null),
                self::fmtPct($sc['dana_pct'] ?? null),
            ];
        }
        if (!empty($rekapRows)) {
            $rekap = $comp['rekap_progja'] ?? [];
            $rekapRows[] = [
                '',
                'Rerata (%)',
                self::fmtPct($rekap['peserta_avg'] ?? null),
                self::fmtPct($rekap['waktu_avg'] ?? null),
                self::fmtPct($rekap['dana_avg'] ?? null),
            ];
            $body .= self::p('Rekapitulasi Persentase Keberhasilan Progja Utama', true, false, 22, 60);
            $body .= self::table(['No', 'Nama Progja', 'Peserta', 'Waktu', 'Dana'], $rekapRows);
        }
        $body .= self::pageBreak();

        // BAB III
        $body .= self::p('BAB III', true, true, 26, 40);
        $body .= self::p('PENUTUP', true, true, 24, 160);
        $body .= self::p('Problematika yang Dihadapi', true, false, 22, 60);
        foreach (($bab3['problematika'] ?? []) as $item) {
            $body .= self::p('• ' . (string) $item, false, false, 22, 40);
        }
        $body .= self::p('Pesan dan Saran', true, false, 22, 60);
        foreach (($bab3['pesan_saran'] ?? []) as $i => $item) {
            $body .= self::p(($i + 1) . '. ' . (string) $item, false, false, 22, 40);
        }
        $body .= self::p('Tim Penyusun', true, false, 22, 60);
        foreach (($bab3['tim_penyusun'] ?? []) as $i => $item) {
            $body .= self::p(($i + 1) . '. ' . (string) $item, false, false, 22, 40);
        }
        $body .= self::p((string) ($bab3['tempat_tanggal'] ?? ''), false, false, 22, 40);
        $body .= self::p((string) ($bab3['jabatan_pengesah'] ?? ''), true, false, 22, 160);
        $body .= self::p((string) ($bab3['nama_pengesah'] ?? ''), true, false, 22, 20);
        $body .= self::p('NIM. ' . (string) ($bab3['nim_pengesah'] ?? ''), false, false, 20, 120);
        $body .= self::pageBreak();

        // Lampiran 1 Keuangan
        $keu = $comp['keuangan'] ?? [];
        $body .= self::p('LAMPIRAN 1 — LAPORAN KEUANGAN', true, true, 24, 120);
        $inRows = [];
        foreach (($l1['pemasukan'] ?? []) as $i => $r) {
            $inRows[] = [(string) ($i + 1), (string) ($r['tanggal'] ?? ''), (string) ($r['sumber'] ?? ''), (string) ($r['penerima'] ?? ''), self::fmtRp((float) ($r['jumlah'] ?? 0))];
        }
        if (!empty($inRows)) {
            $body .= self::p('Pemasukan Dana', true, false, 22, 60);
            $body .= self::table(['No', 'Tanggal', 'Sumber Dana', 'Penerima', 'Jumlah'], $inRows);
        }
        $body .= self::p('Total Pemasukan: ' . self::fmtRp((float) ($keu['total_pemasukan'] ?? 0)), true, false, 20, 40);
        $body .= self::p('Total Pengembalian: ' . self::fmtRp((float) ($keu['total_pengembalian'] ?? 0)), true, false, 20, 40);
        $body .= self::p('Total Pengeluaran: ' . self::fmtRp((float) ($keu['total_pengeluaran'] ?? 0)), true, false, 20, 40);
        $body .= self::p('Saldo Akhir: ' . self::fmtRp((float) ($keu['saldo_akhir'] ?? 0)), true, false, 22, 120);

        // Lampiran 2 Dokumentasi
        $body .= self::p('LAMPIRAN 2 — DOKUMENTASI & BUKTI TRANSAKSI', true, true, 24, 120);
        if (!empty($l2['arsip_url'])) {
            $body .= self::p('Tautan Arsip: ' . (string) $l2['arsip_url']);
        }
        foreach (($l2['items'] ?? []) as $i => $it) {
            $body .= self::p(($i + 1) . '. [' . (string) ($it['progja'] ?? '-') . '] ' . (string) ($it['judul'] ?? '') . ' (' . (string) ($it['filename'] ?? '') . ')', false, false, 20, 40);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            . '<w:body>' . $body
            . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr>'
            . '</w:body></w:document>';
    }
}
