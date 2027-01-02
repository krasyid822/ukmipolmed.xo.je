<?php
/**
 * Calculator.php — Mesin perhitungan otomatis LPJ untuk mencegah typo & inkonsistensi.
 */

declare(strict_types=1);

final class LpjCalculator
{
    public static function recompute(array $draft): array
    {
        $keanggotaanAwal = is_array($draft['bab1']['keanggotaan_awal'] ?? null) ? $draft['bab1']['keanggotaan_awal'] : [];
        $keanggotaanAkhir = is_array($draft['bab1']['keanggotaan_akhir'] ?? null) ? $draft['bab1']['keanggotaan_akhir'] : [];

        $countAwal = self::countMembers($keanggotaanAwal);
        $countAkhir = self::countMembers($keanggotaanAkhir);

        $progjaList = is_array($draft['bab2']['progja_utama'] ?? null) ? $draft['bab2']['progja_utama'] : [];
        $progjaScores = [];
        $sumPeserta = 0.0; $nPeserta = 0;
        $sumWaktu = 0.0; $nWaktu = 0;
        $sumDana = 0.0; $nDana = 0;

        foreach ($progjaList as $idx => $p) {
            if (!is_array($p)) {
                continue;
            }
            $score = self::computeProgja($p);
            $progjaScores[$idx] = $score;
            if ($score['peserta_pct'] !== null) {
                $sumPeserta += $score['peserta_pct'];
                $nPeserta++;
            }
            if ($score['waktu_pct'] !== null) {
                $sumWaktu += $score['waktu_pct'];
                $nWaktu++;
            }
            if ($score['dana_pct'] !== null) {
                $sumDana += $score['dana_pct'];
                $nDana++;
            }
        }

        $keuangan = self::computeKeuangan(is_array($draft['lampiran1'] ?? null) ? $draft['lampiran1'] : []);

        $draft['computed'] = [
            'keanggotaan' => [
                'awal_total' => $countAwal,
                'akhir_total' => $countAkhir,
            ],
            'progja_scores' => $progjaScores,
            'rekap_progja' => [
                'peserta_avg' => $nPeserta > 0 ? round($sumPeserta / $nPeserta, 2) : null,
                'waktu_avg' => $nWaktu > 0 ? round($sumWaktu / $nWaktu, 2) : null,
                'dana_avg' => $nDana > 0 ? round($sumDana / $nDana, 2) : null,
            ],
            'keuangan' => $keuangan,
        ];

        return $draft;
    }

    public static function countMembers(array $k): int
    {
        $total = 0;
        if (trim((string) ($k['kepala_divisi'] ?? '')) !== '') {
            $total++;
        }
        if (trim((string) ($k['sekretaris_divisi'] ?? '')) !== '') {
            $total++;
        }
        $ikhwan = is_array($k['anggota_ikhwan'] ?? null) ? $k['anggota_ikhwan'] : [];
        $akhwat = is_array($k['anggota_akhwat'] ?? null) ? $k['anggota_akhwat'] : [];
        foreach ($ikhwan as $m) {
            if (trim((string) $m) !== '') {
                $total++;
            }
        }
        foreach ($akhwat as $m) {
            if (trim((string) $m) !== '') {
                $total++;
            }
        }
        return $total;
    }

    public static function waktuPctByDayDiff(int $dayDiff): float
    {
        $d = abs($dayDiff);
        if ($d <= 5) return 100.0;
        if ($d <= 10) return 90.0;
        if ($d <= 15) return 80.0;
        if ($d <= 20) return 70.0;
        if ($d <= 25) return 60.0;
        if ($d <= 30) return 50.0;
        return 30.0;
    }

    public static function cappedPct(float $realisasi, float $target): ?float
    {
        if ($target <= 0) {
            return null;
        }
        $pct = ($realisasi / $target) * 100.0;
        return round(min(100.0, max(0.0, $pct)), 2);
    }

    public static function computeProgja(array $p): array
    {
        $tayang = is_array($p['tayang'] ?? null) ? $p['tayang'] : [];
        $tayangDetails = [];

        if (!empty($tayang)) {
            $sp = 0.0; $np = 0;
            $sw = 0.0; $nw = 0;
            $sd = 0.0; $nd = 0;
            foreach ($tayang as $t) {
                if (!is_array($t)) continue;
                $tp = isset($t['peserta_pct']) && $t['peserta_pct'] !== '' && $t['peserta_pct'] !== null
                    ? round(min(100.0, max(0.0, (float) $t['peserta_pct'])), 2)
                    : self::cappedPct((float) ($t['peserta_realisasi'] ?? 0), (float) ($t['peserta_target'] ?? 0));
                $td = isset($t['dana_pct']) && $t['dana_pct'] !== '' && $t['dana_pct'] !== null
                    ? round(max(0.0, (float) $t['dana_pct']), 2)
                    : self::cappedPct((float) ($t['dana_realisasi'] ?? 0), (float) ($t['dana_target'] ?? 0));
                $tw = isset($t['waktu_pct']) && $t['waktu_pct'] !== '' && $t['waktu_pct'] !== null
                    ? round(min(100.0, max(0.0, (float) $t['waktu_pct'])), 2)
                    : (isset($t['selisih_hari']) && $t['selisih_hari'] !== ''
                        ? self::waktuPctByDayDiff((int) $t['selisih_hari'])
                        : null);
                $tayangDetails[] = [
                    'label' => (string) ($t['label'] ?? ''),
                    'peserta_pct' => $tp,
                    'waktu_pct' => $tw,
                    'dana_pct' => $td,
                ];
                if ($tp !== null) { $sp += $tp; $np++; }
                if ($tw !== null) { $sw += $tw; $nw++; }
                if ($td !== null) { $sd += $td; $nd++; }
            }
            return [
                'nama' => (string) ($p['nama'] ?? ''),
                'peserta_pct' => $np > 0 ? round($sp / $np, 2) : null,
                'waktu_pct' => $nw > 0 ? round($sw / $nw, 2) : null,
                'dana_pct' => $nd > 0 ? round($sd / $nd, 2) : null,
                'tayang' => $tayangDetails,
            ];
        }

        $pesertaPct = self::cappedPct((float) ($p['peserta_realisasi'] ?? 0), (float) ($p['peserta_target'] ?? 0));
        $danaPct = self::cappedPct((float) ($p['dana_realisasi'] ?? 0), (float) ($p['dana_target'] ?? 0));
        $waktuPct = self::cappedPct((float) ($p['waktu_realisasi'] ?? 0), (float) ($p['waktu_target'] ?? 0));

        return [
            'nama' => (string) ($p['nama'] ?? ''),
            'peserta_pct' => $pesertaPct,
            'waktu_pct' => $waktuPct,
            'dana_pct' => $danaPct,
            'tayang' => [],
        ];
    }

    public static function computeKeuangan(array $lampiran1): array
    {
        $totalPemasukan = 0.0;
        foreach (($lampiran1['pemasukan'] ?? []) as $row) {
            if (is_array($row)) {
                $totalPemasukan += (float) ($row['jumlah'] ?? 0);
            }
        }

        $totalPengembalian = 0.0;
        foreach (($lampiran1['pengembalian'] ?? []) as $row) {
            if (is_array($row)) {
                $totalPengembalian += (float) ($row['jumlah'] ?? 0);
            }
        }

        $groupSubtotals = [];
        $totalPengeluaran = 0.0;
        foreach (($lampiran1['pengeluaran_grup'] ?? []) as $gIdx => $grup) {
            if (!is_array($grup)) continue;
            $sub = 0.0;
            foreach (($grup['items'] ?? []) as $item) {
                if (!is_array($item)) continue;
                $qty = (float) ($item['jumlah'] ?? 0);
                $price = (float) ($item['harga_satuan'] ?? 0);
                $sub += $qty * $price;
            }
            $groupSubtotals[$gIdx] = [
                'nama' => (string) ($grup['nama'] ?? 'Kelompok ' . ($gIdx + 1)),
                'subtotal' => round($sub, 2),
            ];
            $totalPengeluaran += $sub;
        }

        return [
            'total_pemasukan' => round($totalPemasukan, 2),
            'total_pengembalian' => round($totalPengembalian, 2),
            'total_pengeluaran' => round($totalPengeluaran, 2),
            'saldo_akhir' => round($totalPemasukan - $totalPengembalian - $totalPengeluaran, 2),
            'group_subtotals' => $groupSubtotals,
        ];
    }
}
