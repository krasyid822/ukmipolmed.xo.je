<?php
/**
 * src/report_repository.php — Layanan Pengelolaan Laporan Mentoring
 * Membaca, memperbarui, menghapus, dan menyusun rekap laporan yang tersimpan
 * pada pointer_laporan.json + Blomp S3 (laporan_json/, og_meta/, dokumentasi/).
 */

declare(strict_types=1);

namespace Mentoring;

class ReportRepository {
    /**
     * Ringkasan seluruh laporan dari pointer lokal (tanpa mengunduh file S3).
     * Dipakai untuk daftar pada tab "Kelola Laporan" agar cepat dirender.
     */
    public static function summaries(): array {
        $pointers = Storage::getPointers('laporan');
        $summaries = [];

        foreach ($pointers as $p) {
            if (!is_array($p) || empty($p['id'])) {
                continue;
            }

            $summaries[] = [
                'id' => (string)$p['id'],
                'tim_id' => (string)($p['tim_id'] ?? ''),
                'nama_tim' => (string)($p['nama_tim'] ?? 'Tanpa Tim'),
                'mentor' => (string)($p['mentor'] ?? ''),
                'tanggal' => (string)($p['tanggal'] ?? ''),
                'jam_mulai' => array_key_exists('jam_mulai', $p) ? (string)$p['jam_mulai'] : null,
                'jam_selesai' => array_key_exists('jam_selesai', $p) ? (string)$p['jam_selesai'] : null,
                'tema' => (string)($p['tema'] ?? ''),
                'dokumentasi_path' => (string)($p['dokumentasi_path'] ?? ''),
                'created_at' => (string)($p['created_at'] ?? ''),
                'hadir_count' => array_key_exists('hadir_count', $p) ? (int)$p['hadir_count'] : null,
                'izin_count' => array_key_exists('izin_count', $p) ? (int)$p['izin_count'] : null,
                'absen_count' => array_key_exists('absen_count', $p) ? (int)$p['absen_count'] : null,
                'edit_count' => (int)($p['edit_count'] ?? 0),
                'last_edited_at' => (string)($p['last_edited_at'] ?? ''),
                'last_edited_by' => (string)($p['last_edited_by'] ?? ''),
            ];
        }

        usort($summaries, static function (array $a, array $b): int {
            $dateA = $a['tanggal'] !== '' ? $a['tanggal'] : substr($a['created_at'], 0, 10);
            $dateB = $b['tanggal'] !== '' ? $b['tanggal'] : substr($b['created_at'], 0, 10);
            return strcmp($dateB, $dateA) ?: strcmp($b['created_at'], $a['created_at']);
        });

        return $summaries;
    }

    /**
     * Daftar tempat pelaksanaan yang paling sering dipakai dari riwayat laporan.
     * Melakukan lazy backfill dari S3 jika pointer lama belum memiliki field `tempat`.
     *
     * @return array<int, array{tempat: string, count: int}>
     */
    public static function frequentPlaces(int $limit = 30): array {
        $pointers = Storage::getPointers('laporan');
        $groups = [];

        foreach ($pointers as $p) {
            if (!is_array($p) || empty($p['id'])) {
                continue;
            }

            if (array_key_exists('tempat', $p)) {
                $rawTempat = (string)$p['tempat'];
            } else {
                $rawTempat = '';
                try {
                    $report = self::load((string)$p['id']);
                    if ($report !== null) {
                        $rawTempat = (string)($report['tempat'] ?? '');
                        Storage::savePointer('laporan', array_merge($p, [
                            'tempat' => trim($rawTempat),
                        ]));
                    }
                } catch (\Throwable $e) {
                    $rawTempat = '';
                }
            }

            $norm = preg_replace('/\s+/', ' ', trim($rawTempat)) ?? '';
            if ($norm === '') {
                continue;
            }

            $key = mb_strtolower($norm);
            $createdAt = (string)($p['created_at'] ?? '');

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'count' => 0,
                    'latest_at' => $createdAt,
                    'variants' => [],
                ];
            }

            $groups[$key]['count']++;
            if ($createdAt !== '' && strcmp($createdAt, $groups[$key]['latest_at']) > 0) {
                $groups[$key]['latest_at'] = $createdAt;
            }
            $groups[$key]['variants'][$norm] = ($groups[$key]['variants'][$norm] ?? 0) + 1;
        }

        $result = [];
        foreach ($groups as $g) {
            arsort($g['variants']);
            $display = (string)array_key_first($g['variants']);
            $result[] = [
                'tempat' => $display,
                'count' => $g['count'],
                'latest_at' => $g['latest_at'],
            ];
        }

        usort($result, static function (array $a, array $b): int {
            return ($b['count'] <=> $a['count'])
                ?: strcmp($b['latest_at'], $a['latest_at'])
                ?: strcasecmp($a['tempat'], $b['tempat']);
        });

        $sliced = array_slice($result, 0, max(1, $limit));
        return array_map(static fn(array $item): array => [
            'tempat' => $item['tempat'],
            'count' => $item['count'],
        ], $sliced);
    }

    /**
     * Unduh & dekripsi satu laporan lengkap berdasarkan ID.
     */
    private static function cacheFilePath(string $id): string {
        $safeId = preg_replace('/[^a-zA-Z0-9._-]/', '_', $id);
        return Config::getSecureDir() . '/cache/laporan/' . $safeId . '.enc';
    }

    public static function load(string $id): ?array {
        $pointer = Storage::findPointer('laporan', $id);
        if (!$pointer || empty($pointer['s3_path']) || empty($pointer['crypto'])) {
            return null;
        }

        $cachePath = self::cacheFilePath($id);
        $report = null;
        if (is_file($cachePath)) {
            $cachedRaw = @file_get_contents($cachePath);
            if (is_string($cachedRaw) && $cachedRaw !== '') {
                $report = Crypto::decryptData(
                    $cachedRaw,
                    (string)($pointer['crypto']['key'] ?? ''),
                    (string)($pointer['crypto']['iv'] ?? ''),
                    (string)($pointer['crypto']['tag'] ?? ''),
                    true
                );
            }
        }

        if (!is_array($report)) {
            $s3 = new S3Client();
            $raw = $s3->getObject((string)$pointer['s3_path']);
            if ($raw === null) {
                return null;
            }

            $report = Crypto::decryptData(
                $raw,
                (string)($pointer['crypto']['key'] ?? ''),
                (string)($pointer['crypto']['iv'] ?? ''),
                (string)($pointer['crypto']['tag'] ?? ''),
                true
            );

            if (!is_array($report)) {
                return null;
            }

            $cacheDir = dirname($cachePath);
            if (!is_dir($cacheDir)) {
                @mkdir($cacheDir, 0755, true);
            }
            @file_put_contents($cachePath, $raw, LOCK_EX);
        }

        $report['id'] = $report['id'] ?? $id;
        $report['nama_tim'] = $report['nama_tim'] ?? ($pointer['nama_tim'] ?? 'Tanpa Tim');
        $report['tanggal'] = $report['tanggal'] ?? ($pointer['tanggal'] ?? '');
        $report['tema'] = $report['tema'] ?? ($pointer['tema'] ?? '');
        $report['hadir'] = array_values($report['hadir'] ?? []);
        $report['izin'] = array_values($report['izin'] ?? []);
        $report['izin_keterangan'] = is_array($report['izin_keterangan'] ?? null) ? $report['izin_keterangan'] : [];
        $report['absen'] = array_values($report['absen'] ?? []);

        return $report;
    }

    /**
     * Simpan ulang laporan hasil pengelolaan admin (enkripsi + og_meta + pointer).
     */
    public static function save(array $report, ?array $compressedImages = null): bool {
        $id = trim((string)($report['id'] ?? ''));
        if ($id === '') {
            return false;
        }

        $pointer = Storage::findPointer('laporan', $id) ?? [];

        $laporanFolder = Config::get('storage.folders.laporan_json', 'laporan_json/');
        $laporanPath = (string)($pointer['s3_path'] ?? ($laporanFolder . $id . '.enc'));

        $dokFolder = Config::get('storage.folders.dokumentasi', 'dokumentasi/');
        $dokPath = (string)($pointer['dokumentasi_path'] ?? ($dokFolder . $id . '.' . ImageProcessor::outputExtension()));
        $dokHistory = is_array($pointer['dokumentasi_history'] ?? null) ? array_values($pointer['dokumentasi_history']) : [];

        $ogFolder = Config::get('storage.folders.og_meta', 'og_meta/');
        $ogPath = $ogFolder . $id . '.json';

        $s3 = new S3Client();

        // 0. Jika ada foto dokumentasi baru, arsipkan versi lama (maks. 2) lalu unggah versi baru
        if ($compressedImages !== null) {
            $primaryExt = ($compressedImages['webp'] ?? null) !== null ? 'webp' : 'jpg';
            $primaryMime = $primaryExt === 'webp' ? 'image/webp' : 'image/jpeg';
            $primaryBody = $compressedImages['webp'] ?? ($compressedImages['jpg'] ?? '');
            if ($primaryBody === '') {
                return false;
            }
            if ($dokPath !== '') {
                $oldBody = $s3->getObject($dokPath);
                if (is_string($oldBody) && $oldBody !== '') {
                    $oldExt = strtolower((string)pathinfo($dokPath, PATHINFO_EXTENSION)) ?: 'jpg';
                    $oldMime = $oldExt === 'webp' ? 'image/webp' : ($oldExt === 'png' ? 'image/png' : 'image/jpeg');
                    $archivePath = $dokFolder . $id . '_prev_' . date('YmdHis') . '.' . $oldExt;
                    if ($s3->putObject($archivePath, $oldBody, $oldMime, false)) {
                        array_unshift($dokHistory, [
                            'path' => $archivePath,
                            'saved_at' => (string)($pointer['updated_at'] ?? date('c')),
                            'media_type' => (string)($pointer['media_type'] ?? 'image'),
                        ]);
                        if (count($dokHistory) > 2) {
                            $dropped = array_slice($dokHistory, 2);
                            $dokHistory = array_slice($dokHistory, 0, 2);
                            foreach ($dropped as $oldEntry) {
                                $oldKey = (string)($oldEntry['path'] ?? '');
                                if ($oldKey !== '') {
                                    $s3->deleteObject($oldKey);
                                }
                            }
                        }
                    }
                }
            }
            $dokPath = $dokFolder . $id . '.' . $primaryExt;
            if (!$s3->putObject($dokPath, $primaryBody, $primaryMime, false)) {
                return false;
            }
            if ($primaryExt === 'webp' && ($compressedImages['jpg'] ?? '') !== '') {
                $s3->putObject($dokFolder . $id . '.jpg', $compressedImages['jpg'], 'image/jpeg', false);
            }
        }

        // 1. Payload privat: enkripsi & kompresi
        $cryptoResult = Crypto::encryptData($report);
        if (!$s3->putObject($laporanPath, $cryptoResult['ciphertext_raw'], 'application/octet-stream', false)) {
            return false;
        }

        // 2. OG meta publik untuk crawler WhatsApp
        $ogMeta = [
            'title' => 'Laporan Mentoring ' . ($report['nama_tim'] ?? ''),
            'description' => 'Tema: ' . ($report['tema'] ?? '') . ' | Waktu: '
                . Watobot::formatTanggalIndonesia((string)($report['tanggal'] ?? date('Y-m-d')))
                . ' | Tempat: ' . ($report['tempat'] ?? ''),
            'image' => $dokPath,
            'tim' => $report['nama_tim'] ?? '',
        ];
        $s3->putObject($ogPath, json_encode($ogMeta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'application/json', true);

        // 3. Perbarui pointer lokal
        @unlink(self::cacheFilePath($id));
        return Storage::savePointer('laporan', [
            'id' => $id,
            'tim_id' => (string)($report['tim_id'] ?? ($pointer['tim_id'] ?? '')),
            'nama_tim' => (string)($report['nama_tim'] ?? ''),
            'mentor' => (string)($report['mentor'] ?? ''),
            'tanggal' => (string)($report['tanggal'] ?? ''),
            'jam_mulai' => (string)($report['jam_mulai'] ?? ''),
            'jam_selesai' => (string)($report['jam_selesai'] ?? ''),
            'tempat' => (string)($report['tempat'] ?? ''),
            'tema' => (string)($report['tema'] ?? ''),
            'hadir_count' => count($report['hadir'] ?? []),
            'izin_count' => count($report['izin'] ?? []),
            'absen_count' => count($report['absen'] ?? []),
            's3_path' => $laporanPath,
            'dokumentasi_path' => $dokPath,
            'dokumentasi_history' => $dokHistory,
            'submitted_by' => $report['submitted_by'] ?? ($pointer['submitted_by'] ?? null),
            'edit_count' => (int)($report['edit_count'] ?? ($pointer['edit_count'] ?? 0)),
            'last_edited_at' => (string)($report['last_edited_at'] ?? ($pointer['last_edited_at'] ?? '')),
            'last_edited_by' => (string)($report['last_edited_by'] ?? ($pointer['last_edited_by'] ?? '')),
            'created_at' => (string)($pointer['created_at'] ?? date('c')),
            'updated_at' => date('c'),
            'crypto' => [
                'key' => $cryptoResult['key_b64'],
                'iv' => $cryptoResult['iv_b64'],
                'tag' => $cryptoResult['tag_b64'],
            ],
        ]);
    }

    /**
     * Pulihkan foto dokumentasi dari riwayat versi sebelumnya (maks. 2 versi).
     * Versi aktif saat ini akan ditukar masuk ke riwayat agar admin bisa bolak-balik.
     */
    public static function restoreDocumentationVersion(string $id, int $historyIndex): bool {
        $pointer = Storage::findPointer('laporan', $id);
        if (!$pointer) {
            return false;
        }
        $dokHistory = is_array($pointer['dokumentasi_history'] ?? null) ? array_values($pointer['dokumentasi_history']) : [];
        if ($historyIndex < 0 || !isset($dokHistory[$historyIndex]) || !is_array($dokHistory[$historyIndex])) {
            return false;
        }
        $target = $dokHistory[$historyIndex];
        $targetPath = (string)($target['path'] ?? '');
        if ($targetPath === '') {
            return false;
        }

        $s3 = new S3Client();
        $targetBody = $s3->getObject($targetPath);
        if (!is_string($targetBody) || $targetBody === '') {
            return false;
        }

        $dokFolder = Config::get('storage.folders.dokumentasi', 'dokumentasi/');
        $currentPath = (string)($pointer['dokumentasi_path'] ?? '');
        $targetExt = strtolower((string)pathinfo($targetPath, PATHINFO_EXTENSION)) ?: 'jpg';
        $targetMime = $targetExt === 'webp' ? 'image/webp' : ($targetExt === 'png' ? 'image/png' : 'image/jpeg');

        // Arsipkan versi aktif saat ini agar dapat dikembalikan lagi
        unset($dokHistory[$historyIndex]);
        $dokHistory = array_values($dokHistory);
        if ($currentPath !== '') {
            $currentBody = $s3->getObject($currentPath);
            if (is_string($currentBody) && $currentBody !== '') {
                $curExt = strtolower((string)pathinfo($currentPath, PATHINFO_EXTENSION)) ?: 'jpg';
                $curMime = $curExt === 'webp' ? 'image/webp' : ($curExt === 'png' ? 'image/png' : 'image/jpeg');
                $archivePath = $dokFolder . $id . '_prev_' . date('YmdHis') . '.' . $curExt;
                if ($s3->putObject($archivePath, $currentBody, $curMime, false)) {
                    array_unshift($dokHistory, [
                        'path' => $archivePath,
                        'saved_at' => (string)($pointer['updated_at'] ?? date('c')),
                        'media_type' => (string)($pointer['media_type'] ?? 'image'),
                    ]);
                }
            }
        }

        // Hapus arsip target yang sudah dipromosikan menjadi aktif
        $s3->deleteObject($targetPath);
        if (count($dokHistory) > 2) {
            $dropped = array_slice($dokHistory, 2);
            $dokHistory = array_slice($dokHistory, 0, 2);
            foreach ($dropped as $oldEntry) {
                $oldKey = (string)($oldEntry['path'] ?? '');
                if ($oldKey !== '') {
                    $s3->deleteObject($oldKey);
                }
            }
        }

        $newDokPath = $dokFolder . $id . '.' . $targetExt;
        if (!$s3->putObject($newDokPath, $targetBody, $targetMime, false)) {
            return false;
        }

        $pointer['dokumentasi_path'] = $newDokPath;
        $pointer['dokumentasi_history'] = $dokHistory;
        $pointer['updated_at'] = date('c');
        @unlink(self::cacheFilePath($id));
        return Storage::savePointer('laporan', $pointer);
    }

    /**
     * Hapus satu laporan beserta objek S3-nya.
     */
    public static function delete(string $id): bool {
        @unlink(self::cacheFilePath($id));
        $pointer = Storage::findPointer('laporan', $id);
        if (!$pointer) {
            return false;
        }
        $s3 = new S3Client();
        foreach ((array)($pointer['dokumentasi_history'] ?? []) as $oldEntry) {
            $oldKey = is_array($oldEntry) ? (string)($oldEntry['path'] ?? '') : '';
            if ($oldKey !== '') {
                $s3->deleteObject($oldKey);
            }
        }

        $s3 = new S3Client();
        $ogFolder = Config::get('storage.folders.og_meta', 'og_meta/');

        $dokFolder = Config::get('storage.folders.dokumentasi', 'dokumentasi/');
        $objects = array_filter([
            (string)($pointer['s3_path'] ?? ''),
            (string)($pointer['dokumentasi_path'] ?? ''),
            $dokFolder . $id . '.webp',
            $dokFolder . $id . '.jpg',
            $ogFolder . $id . '.json',
        ]);

        foreach (array_unique($objects) as $key) {
            // Best effort: pointer tetap dihapus walau objek S3 tidak ditemukan.
            $s3->deleteObject($key);
        }

        return Storage::deletePointer('laporan', $id);
    }

    /**
     * Susun rekap dari daftar ringkasan yang sudah difilter.
     * Mengembalikan total laporan, agregat kehadiran, dan rekap per tim.
     */
    public static function recap(array $summaries): array {
        $recap = [
            'total_laporan' => 0,
            'total_hadir' => 0,
            'total_izin' => 0,
            'total_absen' => 0,
            'teams' => [],
            'rows' => [],
        ];

        $backfillCount = 0;
        $maxBackfillPerRequest = 5;
        $backfillStart = microtime(true);
        $maxBackfillSeconds = 4.0;

        foreach ($summaries as $summary) {
            $id = (string)($summary['id'] ?? '');
            $hasCounts = isset($summary['hadir_count'], $summary['izin_count'], $summary['absen_count'])
                && $summary['hadir_count'] !== null
                && $summary['izin_count'] !== null
                && $summary['absen_count'] !== null;
            $hasJam = isset($summary['jam_mulai'], $summary['jam_selesai'])
                && $summary['jam_mulai'] !== null
                && $summary['jam_selesai'] !== null;

            $hadir = 0;
            $izin = 0;
            $absen = 0;
            $mentor = (string)($summary['mentor'] ?? '');
            $teamKey = (string)($summary['nama_tim'] ?? 'Tanpa Tim');
            $jamMulai = trim((string)($summary['jam_mulai'] ?? ''));
            $jamSelesai = trim((string)($summary['jam_selesai'] ?? ''));

            if ($hasCounts && $hasJam) {
                $hadir = (int)$summary['hadir_count'];
                $izin = (int)$summary['izin_count'];
                $absen = (int)$summary['absen_count'];
            } elseif ($id !== '' && $backfillCount < $maxBackfillPerRequest && (microtime(true) - $backfillStart) < $maxBackfillSeconds) {
                $backfillCount++;
                $report = self::load($id);
                if ($report !== null) {
                    $hadir = count($report['hadir'] ?? []);
                    $izin = count($report['izin'] ?? []);
                    $absen = count($report['absen'] ?? []);
                    $mentor = (string)($report['mentor'] ?? $mentor);
                    $teamKey = (string)($report['nama_tim'] ?? $teamKey);
                    $jamMulai = trim((string)($report['jam_mulai'] ?? ''));
                    $jamSelesai = trim((string)($report['jam_selesai'] ?? ''));

                    $pointer = Storage::findPointer('laporan', $id);
                    if (is_array($pointer)) {
                        Storage::savePointer('laporan', array_merge($pointer, [
                            'mentor' => $mentor,
                            'jam_mulai' => $jamMulai,
                            'jam_selesai' => $jamSelesai,
                            'hadir_count' => $hadir,
                            'izin_count' => $izin,
                            'absen_count' => $absen,
                        ]));
                    }
                }
            } elseif ($hasCounts) {
                $hadir = (int)$summary['hadir_count'];
                $izin = (int)$summary['izin_count'];
                $absen = (int)$summary['absen_count'];
            }

            $recap['total_laporan']++;
            $recap['total_hadir'] += $hadir;
            $recap['total_izin'] += $izin;
            $recap['total_absen'] += $absen;

            $recap['rows'][] = array_merge($summary, [
                'hadir' => $hadir,
                'izin' => $izin,
                'absen' => $absen,
                'mentor' => $mentor,
                'jam_mulai' => $jamMulai,
                'jam_selesai' => $jamSelesai,
            ]);

            if (!isset($recap['teams'][$teamKey])) {
                $recap['teams'][$teamKey] = [
                    'nama_tim' => $teamKey,
                    'laporan' => 0,
                    'hadir' => 0,
                    'izin' => 0,
                    'absen' => 0,
                ];
            }

            $recap['teams'][$teamKey]['laporan']++;
            $recap['teams'][$teamKey]['hadir'] += $hadir;
            $recap['teams'][$teamKey]['izin'] += $izin;
            $recap['teams'][$teamKey]['absen'] += $absen;
        }

        uasort($recap['teams'], static function (array $a, array $b): int {
            $cmpCount = ($b['laporan'] <=> $a['laporan']);
            if ($cmpCount !== 0) {
                return $cmpCount;
            }
            $rateA = self::attendanceRate((int)$a['hadir'], (int)$a['izin'], (int)$a['absen']);
            $rateB = self::attendanceRate((int)$b['hadir'], (int)$b['izin'], (int)$b['absen']);
            $cmpRate = ($rateB <=> $rateA);
            if ($cmpRate !== 0) {
                return $cmpRate;
            }
            return strcmp($a['nama_tim'], $b['nama_tim']);
        });

        return $recap;
    }

    /**
     * Peta gender tim (Ikhwan/Akhwat) dari data master. Kunci berupa
     * `tim:<id>` dan `nama:<nama_tim>` agar laporan lama tanpa tim_id tetap terdeteksi.
     *
     * @return array<string,string>
     */
    public static function teamGenderMap(): array {
        $master = MasterData::loadAll();

        $mentorGender = [];
        foreach ($master['mentors'] ?? [] as $mentor) {
            $gender = (string)($mentor['gender'] ?? '');
            $mentorGender[(string)($mentor['id'] ?? '')] = match ($gender) {
                'Laki-laki' => 'Ikhwan',
                'Perempuan' => 'Akhwat',
                default => '',
            };
        }

        $map = [];
        foreach ($master['teams'] ?? [] as $team) {
            $teamId = (string)($team['id'] ?? '');
            $teamName = (string)($team['nama_tim'] ?? '');
            $gender = $mentorGender[(string)($team['mentor_id'] ?? '')] ?? '';

            if ($gender === '') {
                $ikhwan = 0;
                $akhwat = 0;
                foreach ($master['mentees'] ?? [] as $mentee) {
                    if ((string)($mentee['tim_id'] ?? '') !== $teamId) {
                        continue;
                    }
                    if (($mentee['gender'] ?? '') === 'Laki-laki') {
                        $ikhwan++;
                    } elseif (($mentee['gender'] ?? '') === 'Perempuan') {
                        $akhwat++;
                    }
                }
                if ($ikhwan > $akhwat) {
                    $gender = 'Ikhwan';
                } elseif ($akhwat > $ikhwan) {
                    $gender = 'Akhwat';
                }
            }

            if ($teamId !== '') {
                $map['tim:' . $teamId] = $gender;
            }
            if ($teamName !== '') {
                $map['nama:' . $teamName] = $gender;
            }
        }

        return $map;
    }

    /**
     * Persentase kehadiran dari agregat (0 jika belum ada data).
     */
    public static function attendanceRate(int $hadir, int $izin, int $absen): float {
        $total = $hadir + $izin + $absen;
        if ($total === 0) {
            return 0.0;
        }
        return round(($hadir / $total) * 100, 1);
    }

    /**
     * Pulihkan laporan mentoring beserta og_meta dan dokumentasinya dari bundel backup.
     *
     * @param array<int,array<string,mixed>> $pointers
     * @param array<string,string> $objects Base64-encoded S3 objects keyed by relative S3 path
     * @param array<string,string> $checksums SHA-256 hex keyed by relative S3 path
     * @return array{ok:bool,restored:int,media_restored:int,skipped:array<int,string>,error:?string}
     */
    public static function importFromBackup(array $pointers, array $objects, array $checksums, bool $replaceAll = false): array {
        $s3 = new S3Client();
        $ogFolder = Config::get('storage.folders.og_meta', 'og_meta/');
        $restoredPointers = [];
        $skipped = [];
        $mediaRestored = 0;

        foreach ($pointers as $pointer) {
            if (!is_array($pointer)) {
                continue;
            }
            $id = trim((string)($pointer['id'] ?? ''));
            $s3Path = (string)($pointer['s3_path'] ?? '');
            $crypto = $pointer['crypto'] ?? null;

            if ($id === '' || $s3Path === '' || !is_array($crypto)) {
                $skipped[] = $id !== '' ? $id : '(tanpa-id)';
                continue;
            }

            $b64 = $objects[$s3Path] ?? null;
            if (!is_string($b64) || $b64 === '') {
                $skipped[] = $id;
                continue;
            }

            $raw = base64_decode($b64, true);
            if ($raw === false) {
                $skipped[] = $id;
                continue;
            }

            if (isset($checksums[$s3Path]) && !hash_equals((string)$checksums[$s3Path], hash('sha256', $raw))) {
                $skipped[] = $id . ' (checksum tidak cocok)';
                continue;
            }

            $decrypted = Crypto::decryptData(
                $raw,
                (string)($crypto['key'] ?? ''),
                (string)($crypto['iv'] ?? ''),
                (string)($crypto['tag'] ?? ''),
                true
            );
            if (!is_array($decrypted)) {
                $skipped[] = $id . ' (gagal dekripsi)';
                continue;
            }

            if (!$s3->putObject($s3Path, $raw, 'application/octet-stream', false)) {
                $skipped[] = $id . ' (gagal unggah S3)';
                continue;
            }

            $dokPath = (string)($pointer['dokumentasi_path'] ?? '');
            if ($dokPath !== '' && is_string($objects[$dokPath] ?? null)) {
                $dokRaw = base64_decode($objects[$dokPath], true);
                if ($dokRaw !== false && (!isset($checksums[$dokPath]) || hash_equals((string)$checksums[$dokPath], hash('sha256', $dokRaw)))) {
                    $ext = strtolower(pathinfo($dokPath, PATHINFO_EXTENSION));
                    $mime = match ($ext) {
                        'webp' => 'image/webp',
                        'png' => 'image/png',
                        default => 'image/jpeg',
                    };
                    if ($s3->putObject($dokPath, $dokRaw, $mime, true)) {
                        $mediaRestored++;
                    }
                }
            }

            $ogPath = $ogFolder . $id . '.json';
            $ogRaw = null;
            if (is_string($objects[$ogPath] ?? null)) {
                $decodedOg = base64_decode($objects[$ogPath], true);
                if ($decodedOg !== false && (!isset($checksums[$ogPath]) || hash_equals((string)$checksums[$ogPath], hash('sha256', $decodedOg)))) {
                    $ogRaw = $decodedOg;
                }
            }
            if ($ogRaw === null) {
                $ogMeta = [
                    'title' => 'Laporan Mentoring ' . ($decrypted['nama_tim'] ?? ($pointer['nama_tim'] ?? '')),
                    'description' => 'Tema: ' . ($decrypted['tema'] ?? ($pointer['tema'] ?? '')) . ' | Waktu: '
                        . Watobot::formatTanggalIndonesia((string)($decrypted['tanggal'] ?? ($pointer['tanggal'] ?? date('Y-m-d'))))
                        . ' | Tempat: ' . ($decrypted['tempat'] ?? ''),
                    'image' => $dokPath,
                    'tim' => $decrypted['nama_tim'] ?? ($pointer['nama_tim'] ?? ''),
                ];
                $ogRaw = (string)json_encode($ogMeta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            $s3->putObject($ogPath, $ogRaw, 'application/json', true);

            $restoredPointers[] = $pointer;
        }

        if ($replaceAll) {
            $ok = Storage::replacePointers('laporan', $restoredPointers);
        } else {
            try {
                $existing = Storage::getPointers('laporan');
            } catch (\Throwable $e) {
                $existing = [];
            }

            $byId = [];
            foreach ($existing as $p) {
                if (is_array($p) && !empty($p['id'])) {
                    $byId[(string)$p['id']] = $p;
                }
            }
            foreach ($restoredPointers as $p) {
                $byId[(string)$p['id']] = $p;
            }

            $ok = Storage::replacePointers('laporan', array_values($byId));
        }

        if (!$ok) {
            return [
                'ok' => false,
                'restored' => count($restoredPointers),
                'media_restored' => $mediaRestored,
                'skipped' => $skipped,
                'error' => 'Gagal memperbarui pointer_laporan.json.',
            ];
        }

        return [
            'ok' => true,
            'restored' => count($restoredPointers),
            'media_restored' => $mediaRestored,
            'skipped' => $skipped,
            'error' => null,
        ];
    }

    public const AI_NOTES_START_MARKER = '<<<MAI_AI_NOTES_START>>>';
    public const AI_NOTES_END_MARKER = '<<<MAI_AI_NOTES_END>>>';
    public const AI_NOTES_SCHEMA_VERSION = '1.0';

    /**
     * Menyusun prompt AI terstruktur agar menghasilkan JSON konsisten yang dikenali sistem.
     */
    public static function buildAiNotesPrompt(array $report): string {
        $reportId = trim((string)($report['id'] ?? ''));
        $namaTim = trim((string)($report['nama_tim'] ?? '-'));
        $tanggal = trim((string)($report['tanggal'] ?? '-'));
        $tema = trim((string)($report['tema'] ?? '-'));
        $mentor = trim((string)($report['mentor'] ?? '-'));
        $hadir = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), (array)($report['hadir'] ?? []))));
        $izin = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), (array)($report['izin'] ?? []))));
        $absen = array_values(array_filter(array_map(static fn($v): string => trim((string)$v), (array)($report['absen'] ?? []))));
        $catatanMentah = trim((string)($report['catatan_mentoring'] ?? ''));

        $hadirText = $hadir !== [] ? implode(', ', $hadir) : '-';
        $izinText = $izin !== [] ? implode(', ', $izin) : '-';
        $absenText = $absen !== [] ? implode(', ', $absen) : '-';

        $schemaJson = json_encode([
            'schema_version' => self::AI_NOTES_SCHEMA_VERSION,
            'report_id' => $reportId,
            'ringkasan_utama' => 'Ringkasan padat 2-4 kalimat berdasarkan catatan mentah.',
            'poin_penting' => ['Poin penting 1', 'Poin penting 2'],
            'catatan_mentor' => ['Catatan/arahan mentor 1'],
            'catatan_mentee' => [
                ['nama' => 'Nama Mentee atau Anonim', 'catatan' => 'Inti catatan mentee'],
            ],
            'tindak_lanjut' => ['Action item atau PR pertemuan berikutnya'],
            'doa_harapan' => ['Doa atau harapan yang tertulis di catatan'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return implode("\n", [
            'Tugas: Olah catatan mentah sesi Mentoring Agama Islam di bawah ini menjadi JSON terstruktur yang VALID dan KONSISTEN agar bisa diproses otomatis oleh sistem.',
            '',
            'ATURAN KETAT (WAJIB DIPATUHI):',
            '1. Keluarkan HANYA blok JSON valid yang diapit PERSIS oleh marker:',
            '   ' . self::AI_NOTES_START_MARKER,
            '   { ...JSON valid... }',
            '   ' . self::AI_NOTES_END_MARKER,
            '2. JANGAN menambahkan teks pengantar, penutup, penjelasan, komentar (// atau /* */), atau trailing comma di luar/dalam JSON.',
            '3. Gunakan Bahasa Indonesia yang rapi dan ringkas. JANGAN mengarang fakta di luar catatan mentah.',
            '4. Pertahankan nilai "schema_version" PERSIS "' . self::AI_NOTES_SCHEMA_VERSION . '" dan "report_id" PERSIS "' . $reportId . '".',
            '5. Jika suatu kategori tidak ada di catatan mentah, isi dengan array kosong [].',
            '6. Untuk "catatan_mentee", pertahankan nama mentee bila disebutkan; jika tidak disebutkan gunakan "Anonim".',
            '',
            'DATA KONTEKS LAPORAN:',
            '- report_id: ' . $reportId,
            '- nama_tim: ' . $namaTim,
            '- tanggal: ' . $tanggal,
            '- mentor: ' . $mentor,
            '- tema: ' . $tema,
            '- hadir: ' . $hadirText,
            '- izin: ' . $izinText,
            '- absen: ' . $absenText,
            '',
            'FORMAT JSON WAJIB:',
            self::AI_NOTES_START_MARKER,
            $schemaJson,
            self::AI_NOTES_END_MARKER,
            '',
            'CATATAN MENTAH (MENTEE & MENTOR):',
            '"""',
            $catatanMentah !== '' ? $catatanMentah : '(Belum ada catatan mentah)',
            '"""',
        ]);
    }

    /**
     * Memvalidasi & mem-parse respon AI dengan guard berlapis.
     *
     * @return array{ok: bool, data?: array<string, mixed>, error?: string}
     */
    public static function parseAiNotesResponse(string $rawResponse, string $expectedReportId): array {
        $rawResponse = trim($rawResponse);
        if ($rawResponse === '') {
            return ['ok' => false, 'error' => 'Respon AI masih kosong. Tempelkan hasil dari AI terlebih dahulu.'];
        }
        if (strlen($rawResponse) > 200000) {
            return ['ok' => false, 'error' => 'Ukuran respon AI melebihi batas maksimal 200 KB.'];
        }

        $jsonCandidate = '';
        $startPos = strpos($rawResponse, self::AI_NOTES_START_MARKER);
        $endPos = strpos($rawResponse, self::AI_NOTES_END_MARKER);

        if ($startPos !== false && $endPos !== false && $endPos > $startPos) {
            $offset = $startPos + strlen(self::AI_NOTES_START_MARKER);
            $jsonCandidate = trim(substr($rawResponse, $offset, $endPos - $offset));
        } elseif (preg_match('/```(?:json)?\s*(\{.*\})\s*```/is', $rawResponse, $m)) {
            $jsonCandidate = trim($m[1]);
        } else {
            $firstBrace = strpos($rawResponse, '{');
            $lastBrace = strrpos($rawResponse, '}');
            if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
                $jsonCandidate = trim(substr($rawResponse, $firstBrace, $lastBrace - $firstBrace + 1));
            }
        }

        if ($jsonCandidate === '') {
            return [
                'ok' => false,
                'error' => 'Format JSON tidak ditemukan. Pastikan respon AI mengandung blok di antara ' . self::AI_NOTES_START_MARKER . ' dan ' . self::AI_NOTES_END_MARKER . '.',
            ];
        }

        $decoded = json_decode($jsonCandidate, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return [
                'ok' => false,
                'error' => 'JSON tidak valid: ' . json_last_error_msg() . '.',
            ];
        }

        $schemaVersion = trim((string)($decoded['schema_version'] ?? ''));
        if ($schemaVersion !== self::AI_NOTES_SCHEMA_VERSION) {
            return [
                'ok' => false,
                'error' => 'Versi skema tidak dikenali ("' . $schemaVersion . '"). Wajib "' . self::AI_NOTES_SCHEMA_VERSION . '".',
            ];
        }

        $actualReportId = trim((string)($decoded['report_id'] ?? ''));
        if ($actualReportId !== $expectedReportId) {
            return [
                'ok' => false,
                'error' => 'ID laporan pada respon AI ("' . $actualReportId . '") tidak cocok dengan laporan ini ("' . $expectedReportId . '"). Pastikan Anda tidak menempel hasil dari laporan lain.',
            ];
        }

        $cleanText = static function (string $value, int $maxLen): string {
            $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $value);
            if ($cleaned === null) {
                $cleaned = $value;
            }
            $cleaned = trim($cleaned);
            return mb_substr($cleaned, 0, $maxLen);
        };

        $ringkasan = is_string($decoded['ringkasan_utama'] ?? null)
            ? $cleanText($decoded['ringkasan_utama'], 4000)
            : '';
        if ($ringkasan === '') {
            return ['ok' => false, 'error' => 'Field "ringkasan_utama" wajib berupa teks non-kosong.'];
        }

        $stringListFields = ['poin_penting', 'catatan_mentor', 'tindak_lanjut', 'doa_harapan'];
        $normalizedLists = [];
        foreach ($stringListFields as $field) {
            if (!array_key_exists($field, $decoded) || !is_array($decoded[$field])) {
                return ['ok' => false, 'error' => 'Field "' . $field . '" wajib berupa array string.'];
            }
            $items = [];
            foreach ($decoded[$field] as $item) {
                if (!is_string($item)) {
                    return ['ok' => false, 'error' => 'Semua elemen pada "' . $field . '" harus berupa teks (string).'];
                }
                $txt = $cleanText($item, 1000);
                if ($txt !== '') {
                    $items[] = $txt;
                    if (count($items) >= 50) {
                        break;
                    }
                }
            }
            $normalizedLists[$field] = $items;
        }

        if (!array_key_exists('catatan_mentee', $decoded) || !is_array($decoded['catatan_mentee'])) {
            return ['ok' => false, 'error' => 'Field "catatan_mentee" wajib berupa array objek {nama, catatan}.'];
        }
        $normalizedMenteeNotes = [];
        foreach ($decoded['catatan_mentee'] as $entry) {
            if (!is_array($entry)) {
                return ['ok' => false, 'error' => 'Setiap item pada "catatan_mentee" harus berupa objek {nama, catatan}.'];
            }
            $catatan = is_string($entry['catatan'] ?? null) ? $cleanText($entry['catatan'], 1000) : '';
            if ($catatan === '') {
                continue;
            }
            $nama = is_string($entry['nama'] ?? null) ? $cleanText($entry['nama'], 120) : '';
            $normalizedMenteeNotes[] = [
                'nama' => $nama !== '' ? $nama : 'Anonim',
                'catatan' => $catatan,
            ];
            if (count($normalizedMenteeNotes) >= 100) {
                break;
            }
        }

        return [
            'ok' => true,
            'data' => [
                'schema_version' => self::AI_NOTES_SCHEMA_VERSION,
                'report_id' => $expectedReportId,
                'ringkasan_utama' => $ringkasan,
                'poin_penting' => $normalizedLists['poin_penting'],
                'catatan_mentor' => $normalizedLists['catatan_mentor'],
                'catatan_mentee' => $normalizedMenteeNotes,
                'tindak_lanjut' => $normalizedLists['tindak_lanjut'],
                'doa_harapan' => $normalizedLists['doa_harapan'],
                'processed_at' => date('c'),
            ],
        ];
    }

    /**
     * Memvalidasi & menormalisasi daftar link catatan (platform luar seperti NotebookLM, dll.).
     * Mendukung 1 baris per link dengan format:
     *   - https://contoh.com/...
     *   - Label Kustom | https://contoh.com/...
     *
     * @param string|array $raw
     * @return array{ok: bool, links?: array<int, array{label: string, url: string}>, error?: string}
     */
    public static function normalizeCatatanLinks(string|array $raw): array {
        $lines = is_array($raw)
            ? $raw
            : (preg_split('/\r\n|\r|\n/', $raw) ?: []);

        $knownHosts = [
            'notebooklm.google.com' => 'NotebookLM',
            'docs.google.com' => 'Google Docs',
            'drive.google.com' => 'Google Drive',
            'notion.so' => 'Notion',
            'www.notion.so' => 'Notion',
            'notion.site' => 'Notion',
            'chat.openai.com' => 'ChatGPT',
            'chatgpt.com' => 'ChatGPT',
            'gemini.google.com' => 'Gemini',
            'claude.ai' => 'Claude',
        ];

        $links = [];
        $seen = [];

        foreach ($lines as $idx => $lineRaw) {
            if (is_array($lineRaw)) {
                $label = trim((string)($lineRaw['label'] ?? ''));
                $url = trim((string)($lineRaw['url'] ?? ''));
                if ($url === '' && $label === '') {
                    continue;
                }
            } else {
                $line = trim((string)$lineRaw);
                if ($line === '') {
                    continue;
                }
                if (str_contains($line, '|')) {
                    [$labelPart, $urlPart] = explode('|', $line, 2);
                    $label = trim($labelPart);
                    $url = trim($urlPart);
                } else {
                    $label = '';
                    $url = $line;
                }
            }

            if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
                return [
                    'ok' => false,
                    'error' => 'Baris ke-' . ($idx + 1) . ' bukan URL yang valid. Gunakan format https://... atau "Label | https://...".',
                ];
            }

            $scheme = strtolower((string)(parse_url($url, PHP_URL_SCHEME) ?? ''));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return [
                    'ok' => false,
                    'error' => 'Link pada baris ke-' . ($idx + 1) . ' wajib menggunakan protokol http:// atau https://.',
                ];
            }

            $dedupKey = strtolower($url);
            if (isset($seen[$dedupKey])) {
                continue;
            }
            $seen[$dedupKey] = true;

            if ($label === '') {
                $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
                $label = $knownHosts[$host] ?? ($host !== '' ? preg_replace('/^www\./i', '', $host) : 'Tautan Catatan');
            }
            $label = mb_substr($label, 0, 120);

            $links[] = [
                'label' => $label,
                'url' => $url,
            ];

            if (count($links) >= 20) {
                break;
            }
        }

        if ($links === []) {
            return [
                'ok' => false,
                'error' => 'Mode Link aktif, tetapi belum ada URL valid yang dimasukkan. Isi minimal 1 link https://...',
            ];
        }

        return [
            'ok' => true,
            'links' => $links,
        ];
    }

    /**
     * Format nilai field laporan menjadi teks ringkas untuk perbandingan riwayat perubahan.
     */
    private static function stringifyDiffValue(mixed $value): string {
        if ($value === null || $value === '' || $value === []) {
            return '';
        }
        if (is_array($value)) {
            $isAssoc = array_keys($value) !== range(0, count($value) - 1);
            if ($isAssoc) {
                $parts = [];
                foreach ($value as $k => $v) {
                    $parts[] = (string)$k . ': ' . (is_scalar($v) ? (string)$v : json_encode($v, JSON_UNESCAPED_UNICODE));
                }
                return implode('; ', $parts);
            }
            $parts = [];
            foreach ($value as $item) {
                if (is_array($item)) {
                    $label = trim((string)($item['label'] ?? ''));
                    $url = trim((string)($item['url'] ?? ''));
                    $parts[] = ($label !== '' && $url !== '') ? ($label . ' (' . $url . ')') : ($url !== '' ? $url : json_encode($item, JSON_UNESCAPED_UNICODE));
                } else {
                    $parts[] = trim((string)$item);
                }
            }
            return implode(', ', array_filter($parts, static fn($s) => $s !== ''));
        }
        return trim((string)$value);
    }

    /**
     * Bandingkan dua versi laporan dan kembalikan daftar field konten yang berubah.
     *
     * @return array<int, array{field: string, label: string, before: string, after: string}>
     */
    public static function computeDiff(array $before, array $after): array {
        $fields = [
            'tanggal' => 'Tanggal',
            'jam_mulai' => 'Jam Mulai',
            'jam_selesai' => 'Jam Selesai',
            'tempat' => 'Tempat',
            'tema' => 'Tema',
            'mentor' => 'Mentor',
            'moderator' => 'Moderator',
            'tilawah' => 'Tilawah',
            'tadabbur_petugas' => 'Petugas Tadabbur',
            'tadabbur_surah_ayat' => 'Surah/Ayat Tadabbur',
            'tadabbur_inti' => 'Inti Tadabbur',
            'kultum_petugas' => 'Petugas Kultum',
            'kultum_judul_inti' => 'Judul/Inti Kultum',
            'doa_petugas' => 'Petugas Doa',
            'catatan_mode' => 'Mode Catatan',
            'catatan_mentoring' => 'Catatan Mentoring',
            'catatan_links' => 'Tautan Catatan',
            'catatan_poin' => 'Poin Catatan',
            'hadir' => 'Hadir',
            'izin' => 'Izin',
            'izin_keterangan' => 'Keterangan Izin',
            'absen' => 'Absen',
            'tidak_jelas_kabarnya' => 'Tidak Jelas Kabarnya',
        ];

        $changes = [];
        foreach ($fields as $key => $label) {
            $oldStr = self::stringifyDiffValue($before[$key] ?? '');
            $newStr = self::stringifyDiffValue($after[$key] ?? '');
            if ($oldStr !== $newStr) {
                $changes[] = [
                    'field' => $key,
                    'label' => $label,
                    'before' => $oldStr,
                    'after' => $newStr,
                ];
            }
        }
        return $changes;
    }

    /**
     * Catat perubahan laporan ke riwayat edit (maks. 2 tingkat terakhir).
     *
     * @param array<string, mixed> $editor
     */
    public static function appendEditHistory(array $oldReport, array $newReport, array $editor): array {
        if (!isset($newReport['submitted_by']) && isset($oldReport['submitted_by'])) {
            $newReport['submitted_by'] = $oldReport['submitted_by'];
        }

        $changes = self::computeDiff($oldReport, $newReport);
        if ($changes === []) {
            $newReport['edit_history'] = is_array($oldReport['edit_history'] ?? null) ? array_values($oldReport['edit_history']) : [];
            $newReport['edit_count'] = (int)($oldReport['edit_count'] ?? 0);
            $newReport['last_edited_at'] = (string)($oldReport['last_edited_at'] ?? '');
            $newReport['last_edited_by'] = (string)($oldReport['last_edited_by'] ?? '');
            return $newReport;
        }

        $history = is_array($oldReport['edit_history'] ?? null) ? array_values($oldReport['edit_history']) : [];
        $now = date('c');
        $editorName = trim((string)($editor['name'] ?? '')) ?: 'Pengisi Laporan';
        array_unshift($history, [
            'edited_at' => $now,
            'editor_name' => $editorName,
            'editor_type' => (string)($editor['entity_type'] ?? 'mentor'),
            'editor_id' => (string)($editor['entity_id'] ?? ''),
            'changes' => $changes,
        ]);
        $newReport['edit_history'] = array_slice($history, 0, 2);
        $newReport['edit_count'] = (int)($oldReport['edit_count'] ?? 0) + 1;
        $newReport['last_edited_at'] = $now;
        $newReport['last_edited_by'] = $editorName;
        return $newReport;
    }

    /**
     * Memvalidasi & menormalisasi daftar poin catatan untuk Mode Link.
     * Setiap poin bersifat opsional dan hanya boleh berisi satu kalimat (maks. 20 poin, 300 karakter/poin).
     *
     * @return array{ok: bool, points: array<int, string>, error: string}
     */
    public static function normalizeCatatanPoin(string|array $raw): array {
        $lines = is_array($raw) ? $raw : (preg_split('/\r?\n/', $raw) ?: []);
        $points = [];
        $num = 0;

        foreach ($lines as $line) {
            if (!is_scalar($line)) {
                continue;
            }
            $text = trim((string)$line);
            $text = preg_replace('/^(?:[-*•]\s+|\d+[.)]\s+)/u', '', $text) ?? $text;
            $text = trim($text);
            if ($text === '') {
                continue;
            }
            $num++;
            if (mb_strlen($text) > 300) {
                return [
                    'ok' => false,
                    'points' => [],
                    'error' => "Poin catatan ke-{$num} terlalu panjang (maksimal 300 karakter).",
                ];
            }
            $body = preg_replace('/[.!?]+$/u', '', $text) ?? $text;
            if (preg_match('/[.!?]+\s+\S/u', $body)) {
                return [
                    'ok' => false,
                    'points' => [],
                    'error' => "Setiap poin catatan hanya boleh berisi satu kalimat (poin ke-{$num} memiliki lebih dari satu kalimat).",
                ];
            }
            $points[] = $text;
            if (count($points) > 20) {
                return [
                    'ok' => false,
                    'points' => [],
                    'error' => 'Maksimal 20 poin catatan.',
                ];
            }
        }

        return [
            'ok' => true,
            'points' => $points,
            'error' => '',
        ];
    }

    /**
     * Memformat array poin catatan menjadi teks satu baris per poin untuk textarea.
     *
     * @param array<int, string> $points
     */
    public static function formatCatatanPoinForTextarea(array $points): string {
        $lines = [];
        foreach ($points as $item) {
            if (!is_scalar($item)) {
                continue;
            }
            $text = trim((string)$item);
            if ($text !== '') {
                $lines[] = $text;
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Memformat array link catatan kembali menjadi teks multi-baris untuk textarea.
     *
     * @param array<int, array{label?: string, url?: string}> $links
     */
    public static function formatCatatanLinksForTextarea(array $links): string {
        $lines = [];
        foreach ($links as $item) {
            if (!is_array($item)) {
                continue;
            }
            $url = trim((string)($item['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $label = trim((string)($item['label'] ?? ''));
            $lines[] = $label !== '' ? ($label . ' | ' . $url) : $url;
        }
        return implode("\n", $lines);
    }
}
