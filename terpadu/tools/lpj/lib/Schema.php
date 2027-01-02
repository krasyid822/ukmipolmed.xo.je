<?php
/**
 * Schema.php — Skema dokumen LPJ yang dapat dikonfigurasi (configurable).
 *
 * Profil default MVP: `mubes_mai` (LPJ MUBES Divisi MAI Ikhwan/Akhwat),
 * diacu dari REFERENCE-LPJ-MUBES-MAI.md.
 */

declare(strict_types=1);

final class LpjSchema
{
    public static function biodataEmail(): string
    {
        $root = dirname(__DIR__, 4);
        if (!function_exists('ukmi_biodata_load')) {
            $helper = $root . '/biodata_helper.php';
            if (is_file($helper)) {
                require_once $helper;
            }
        }
        if (!function_exists('ukmi_biodata_load')) {
            return '';
        }
        $data = [];
        $dataFile = $root . '/data.json';
        if (is_file($dataFile)) {
            $raw = @file_get_contents($dataFile);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
        $bio = ukmi_biodata_load($data);
        return trim((string) ($bio['kontak']['email'] ?? ''));
    }

    public static function defaultDraft(array $scope): array
    {
        $jenis = strtolower((string) ($scope['jenis'] ?? 'mubes'));
        $divisi = strtoupper((string) ($scope['divisi'] ?? 'MAI'));
        $gender = strtolower((string) ($scope['gender'] ?? 'ikhwan'));
        $periode = (string) ($scope['periode'] ?? '2025-2026');

        $genderTitle = $gender === 'akhwat'
            ? 'AKHWAT'
            : ($gender === 'ikhwan' ? 'IKHWAN' : 'IKHWAN & AKHWAT');

        $jenisTitle = match ($jenis) {
            'progja' => 'LAPORAN PERTANGGUNGJAWABAN PROGRAM KERJA',
            'muker' => 'RANCANGAN & LAPORAN MUSYAWARAH KERJA',
            'sei' => 'LAPORAN PERTANGGUNGJAWABAN SEKSI KEPANITIAAN',
            default => 'LAPORAN PERTANGGUNGJAWABAN',
        };

        $divisiFull = $divisi === 'MAI'
            ? 'DIVISI MENTORING AGAMA ISLAM (MAI)'
            : 'DIVISI ' . $divisi;

        return [
            'meta' => [
                'schema_version' => 1,
                'profile' => $jenis . '_' . strtolower($divisi),
                'scope' => $scope,
                'revision' => 0,
                'updated_at' => gmdate('c'),
                'synced_at' => null,
                'sync_status' => 'cache_only',
            ],
            'kop' => [
                'organisasi' => 'UNIT KEGIATAN MAHASISWA ISLAM (UKMI)',
                'institusi' => 'POLITEKNIK NEGERI MEDAN',
                'alamat' => 'Jl. Almameter No.1 Kampus USU Padang Bulan Medan 20155',
                'email' => self::biodataEmail(),
                'web' => 'ukmipolmed.my.id',
                'judul_sampul' => $jenisTitle,
                'subjudul_sampul' => $divisiFull,
                'periode' => $periode,
            ],
            'bab1' => [
                'tujuan' => $divisi === 'MAI'
                    ? 'Mengkoordinir berjalannya mentoring agama islam yang diperuntukan bagi seluruh mahasiswa/i muslim POLMED.'
                    : '',
                'fungsi' => $divisi === 'MAI'
                    ? [
                        'Membuat database kelompok mentoring',
                        'Menyusun nama-nama anggota kelompok mentoring',
                        'Mengevaluasi keaktifan setiap kelompok mentoring',
                        'Pembinaan dan evaluasi mentor',
                    ]
                    : [],
                'keanggotaan_awal' => [
                    'kepala_divisi' => '',
                    'sekretaris_divisi' => '',
                    'anggota_ikhwan' => [],
                    'anggota_akhwat' => [],
                ],
                'keanggotaan_akhir' => [
                    'kepala_divisi' => '',
                    'sekretaris_divisi' => '',
                    'anggota_ikhwan' => [],
                    'anggota_akhwat' => [],
                    'catatan_perubahan' => '',
                ],
                'sistem_kerja' => '',
                'pendanaan' => 'Penggunaan dana bersumber dari RAB, Donasi Perorangan, dan Patungan.',
                'kondisi_eksternal' => '',
            ],
            'bab2' => [
                'progja_utama' => $divisi === 'MAI' ? self::defaultMaiProgjaUtama() : [],
                'progja_tambahan' => [],
            ],
            'bab3' => [
                'problematika' => [],
                'pesan_saran' => [],
                'tim_penyusun' => [],
                'tempat_tanggal' => 'Medan, ' . date('d F Y'),
                'jabatan_pengesah' => $divisi === 'MAI'
                    ? 'Kepala Divisi Mentoring Agama Islam'
                    : 'Penanggung Jawab ' . $divisi,
                'nama_pengesah' => '',
                'nim_pengesah' => '',
            ],
            'lampiran1' => [
                'pemasukan' => [],
                'pengembalian' => [],
                'pengeluaran_grup' => [],
            ],
            'lampiran2' => [
                'arsip_url' => '',
                'items' => [],
            ],
            'computed' => [],
        ];
    }

    private static function defaultMaiProgjaUtama(): array
    {
        return [
            [
                'no' => 'I',
                'nama' => 'DaMAI (Dahsyatnya Mentoring Agama Islam)',
                'deskripsi' => 'Kegiatan bertemu dan berkumpul menjalin silaturahmi antara mentee dengan mentor yang dimulai dengan tilawah Al-Qur\'an, tadabbur ayat, materi, dan sharing.',
                'waktu_justifikasi' => '1 kali seminggu kecuali di minggu ujian',
                'waktu_terealisasi' => '1 kali seminggu (kondisional)',
                'tempat_justifikasi' => 'Kondisional',
                'tempat_terealisasi' => 'WhatsApp Grup, Video Conference, tatap muka (kondisional)',
                'peserta_target' => 80,
                'peserta_realisasi' => 0,
                'dana_target' => 0,
                'dana_realisasi' => 0,
                'waktu_mode' => 'mingguan',
                'waktu_target' => 39,
                'waktu_realisasi' => 0,
                'materi_pemateri' => [],
                'pj_ikhwan' => '',
                'pj_akhwat' => '',
                'kendala' => [],
                'tayang' => [],
                'catatan' => 'Persentase peserta dicapping maksimal 100%.',
            ],
            [
                'no' => 'II',
                'nama' => 'E-KOMEN (Evaluasi Kelompok Mentoring)',
                'deskripsi' => 'Membuat form evaluasi terpisah untuk mentor dan mentee untuk menjaga kuantitas dan kualitas kelompok mentoring.',
                'waktu_justifikasi' => '1 bulan sekali, 8 kali tayang',
                'waktu_terealisasi' => '',
                'tempat_justifikasi' => 'Kondisional',
                'tempat_terealisasi' => 'Google Form via WhatsApp',
                'peserta_target' => 90,
                'peserta_realisasi' => 0,
                'dana_target' => 0,
                'dana_realisasi' => 0,
                'waktu_mode' => 'tayang',
                'waktu_target' => 8,
                'waktu_realisasi' => 0,
                'materi_pemateri' => [],
                'pj_ikhwan' => '',
                'pj_akhwat' => '',
                'kendala' => [],
                'tayang' => [],
                'catatan' => '',
            ],
            [
                'no' => 'III',
                'nama' => 'SEKTOR (Sekolah Mentor)',
                'deskripsi' => 'Sekolah mentor yang terdiri dari kelas besar (materi khusus calon mentor) dan kelas kecil (room qudwah).',
                'waktu_justifikasi' => '2 kali tayang',
                'waktu_terealisasi' => '',
                'tempat_justifikasi' => '',
                'tempat_terealisasi' => '',
                'peserta_target' => 15,
                'peserta_realisasi' => 0,
                'dana_target' => 0,
                'dana_realisasi' => 0,
                'waktu_mode' => 'tayang',
                'waktu_target' => 2,
                'waktu_realisasi' => 0,
                'materi_pemateri' => [],
                'pj_ikhwan' => '',
                'pj_akhwat' => '',
                'kendala' => [],
                'tayang' => [],
                'catatan' => 'Aturan waktu per tayang: H±5=100%, H±10=90%, H±15=80%, H±20=70%, H±25=60%, H±30=50%, >30=30%.',
            ],
        ];
    }
}
