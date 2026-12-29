<?php
/**
 * src/master_data.php — Layanan Master Data (Mentors, Teams, Mentees)
 *
 * Prinsip penyimpanan:
 * - Fail-closed: data yang gagal dimuat tidak boleh ditimpa.
 * - Append-only: setiap penyimpanan membuat objek versi baru di Blomp S3;
 *   versi lama disimpan pada riwayat pointer sehingga bisa di-rollback.
 * - Satu jalur tulis: semua mutasi lewat transaction() dengan kunci eksklusif.
 */

declare(strict_types=1);

namespace Mentoring;

class MasterData {
    private const POINTER_ID = 'master_latest';
    private const DIFF_COLLECTIONS = ['mentors', 'teams', 'mentees', 'archived_mentors', 'archived_mentees', 'registrants'];
    private static ?array $cachedSnapshot = null;

    public static function clearCache(): void {
        self::$cachedSnapshot = null;
    }

    public static function historyLimit(): int {
        return max(1, (int)Config::get('app.master_history_limit', 30));
    }

    private static function getLockFile(): string {
        return Config::getSecureDir() . '/master.lock';
    }

    private static function getRegistrantQueueDir(): string {
        return Config::getSecureDir() . '/registrants_queue';
    }

    /**
     * Baca seluruh pendaftar yang masih berada di antrean lokal (spool).
     *
     * @return array<string, array{record:array,path:string}>
     */
    private static function readQueuedRegistrants(): array {
        $dir = self::getRegistrantQueueDir();
        if (!is_dir($dir)) {
            return [];
        }

        $files = @glob($dir . '/*.json');
        if (!is_array($files) || $files === []) {
            return [];
        }

        sort($files);
        $items = [];
        foreach ($files as $path) {
            $row = JsonFile::read($path);
            if (!is_array($row)) {
                continue;
            }
            $id = (string)($row['id'] ?? '');
            if ($id === '') {
                continue;
            }
            $items[$id] = [
                'record' => $row,
                'path' => $path,
            ];
        }

        return $items;
    }

    /**
     * Gabungkan antrean pendaftar lokal ke dataset master (deduplikasi berdasarkan ID).
     */
    private static function overlayQueuedRegistrants(array $data): array {
        $queued = self::readQueuedRegistrants();
        if ($queued === []) {
            return $data;
        }

        $existingIds = [];
        foreach ($data['registrants'] ?? [] as $row) {
            if (is_array($row) && !empty($row['id'])) {
                $existingIds[(string)$row['id']] = true;
            }
        }

        if (!isset($data['registrants']) || !is_array($data['registrants'])) {
            $data['registrants'] = [];
        }

        foreach ($queued as $id => $item) {
            if (!isset($existingIds[$id])) {
                $data['registrants'][] = $item['record'];
                $existingIds[$id] = true;
            }
        }

        return $data;
    }

    /**
     * Simpan satu pendaftar ke antrean lokal (per-file) tanpa menahan master.lock.
     *
     * @return array{ok:bool,error:?string,queued:bool}
     */
    public static function enqueueRegistrant(array $record): array {
        $id = (string)($record['id'] ?? '');
        $safeId = preg_replace('/[^A-Za-z0-9_-]/', '', $id);
        if ($safeId === '' || $safeId !== $id) {
            return ['ok' => false, 'error' => 'ID pendaftar tidak valid.', 'queued' => false];
        }

        $dir = self::getRegistrantQueueDir();
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'error' => 'Direktori antrean pendaftar tidak dapat dibuat.', 'queued' => false];
        }

        $path = $dir . '/' . $safeId . '.json';
        if (!JsonFile::writeAtomic($path, $record, false)) {
            return ['ok' => false, 'error' => 'Gagal menyimpan data pendaftaran ke antrean.', 'queued' => false];
        }

        self::clearCache();
        return ['ok' => true, 'error' => null, 'queued' => true];
    }

    /**
     * Gabungkan seluruh antrean pendaftar lokal ke MasterData dalam satu transaksi.
     *
     * @return array{ok:bool,flushed:int,skipped?:bool,error:?string}
     */
    public static function flushRegistrantQueue(bool $blocking = false): array {
        $queued = self::readQueuedRegistrants();
        if ($queued === []) {
            return ['ok' => true, 'flushed' => 0];
        }

        if (!$blocking) {
            $lockFile = self::getLockFile();
            $dir = dirname($lockFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            $fh = @fopen($lockFile, 'c+');
            if ($fh !== false) {
                $acquired = @flock($fh, LOCK_EX | LOCK_NB);
                if (!$acquired) {
                    @fclose($fh);
                    return ['ok' => true, 'flushed' => 0, 'skipped' => true];
                }
                @flock($fh, LOCK_UN);
                @fclose($fh);
            }
        }

        $res = self::transaction(static fn(array $m): array => $m, 'flush-pendaftar-queue');
        return [
            'ok' => (bool)$res['ok'],
            'flushed' => !empty($res['ok']) ? count($queued) : 0,
            'error' => $res['error'] ?? null,
        ];
    }

    /**
     * Muat data master untuk kebutuhan baca/tampilan. Bila pemuatan gagal,
     * kembalikan dataset kosong dan catat ke log. JANGAN dipakai sebagai
     * dasar penulisan — gunakan transaction() atau loadSnapshot().
     */
    public static function loadAll(): array {
        $snapshot = self::loadSnapshot();
        if ($snapshot['ok']) {
            return $snapshot['data'];
        }

        error_log('Master data gagal dimuat: ' . $snapshot['reason']);
        return MasterSchema::emptyDataset();
    }

    /**
     * Muat snapshot lengkap beserta status keberhasilannya.
     *
     * @return array{ok:bool,reason:string,data:array,revision:?string,summary:array,source:string}
     */
    public static function loadSnapshot(bool $fresh = false): array {
        if (!$fresh && self::$cachedSnapshot !== null) {
            return self::$cachedSnapshot;
        }

        try {
            $pointer = Storage::findPointer('master', self::POINTER_ID);
        } catch (\Throwable $e) {
            return self::failure('Pointer master tidak dapat dibaca: ' . $e->getMessage());
        }

        if ($pointer === null) {
            $data = self::overlayQueuedRegistrants(MasterSchema::emptyDataset());
            $snapshot = [
                'ok' => true,
                'reason' => '',
                'data' => $data,
                'revision' => null,
                'summary' => self::summarize($data),
                'source' => 'empty',
            ];
            self::$cachedSnapshot = $snapshot;
            return $snapshot;
        }

        $s3Path = (string)($pointer['s3_path'] ?? '');
        $crypto = $pointer['crypto'] ?? null;
        if ($s3Path === '' || !is_array($crypto) || !isset($crypto['key'], $crypto['iv'], $crypto['tag'])) {
            return self::failure('Pointer master tidak lengkap (path atau kunci enkripsi hilang).');
        }

        $cachePath = self::masterCachePath($s3Path);
        $decrypted = null;
        $source = 's3';

        if (!$fresh && is_file($cachePath)) {
            $cachedRaw = @file_get_contents($cachePath);
            if (is_string($cachedRaw) && $cachedRaw !== '') {
                $candidate = Crypto::decryptData(
                    $cachedRaw,
                    (string)$crypto['key'],
                    (string)$crypto['iv'],
                    (string)$crypto['tag'],
                    true
                );
                if (is_array($candidate)) {
                    $decrypted = $candidate;
                    $source = 'cache';
                }
            }
        }

        if (!is_array($decrypted)) {
            $raw = null;
            $s3Error = null;
            try {
                $s3 = new S3Client();
                $raw = $s3->getObject($s3Path);
            } catch (\Throwable $e) {
                $s3Error = $e->getMessage();
            }

            if ($raw === null && is_file($cachePath)) {
                $cachedRaw = @file_get_contents($cachePath);
                if (is_string($cachedRaw) && $cachedRaw !== '') {
                    $candidate = Crypto::decryptData(
                        $cachedRaw,
                        (string)$crypto['key'],
                        (string)$crypto['iv'],
                        (string)$crypto['tag'],
                        true
                    );
                    if (is_array($candidate)) {
                        $decrypted = $candidate;
                        $source = 'cache-fallback';
                    }
                }
            }

            if (!is_array($decrypted)) {
                if ($s3Error !== null) {
                    $fail = self::failure('Gagal mengunduh master: ' . $s3Error);
                    self::$cachedSnapshot = $fail;
                    return $fail;
                }

                if ($raw === null) {
                    $fail = self::failure('Objek master tidak ditemukan atau tidak dapat diunduh: ' . $s3Path);
                    self::$cachedSnapshot = $fail;
                    return $fail;
                }

                $decrypted = Crypto::decryptData(
                    $raw,
                    (string)$crypto['key'],
                    (string)$crypto['iv'],
                    (string)$crypto['tag'],
                    true
                );

                if (!is_array($decrypted)) {
                    return self::failure('Master gagal didekripsi (kunci atau tag tidak cocok).');
                }

                $cacheDir = dirname($cachePath);
                if (!is_dir($cacheDir)) {
                    @mkdir($cacheDir, 0755, true);
                }
                @file_put_contents($cachePath, $raw, LOCK_EX);
            }
        }

        $data = self::overlayQueuedRegistrants(MasterSchema::normalize($decrypted));
        $revision = isset($pointer['revision']) ? (string)$pointer['revision'] : MasterSchema::fingerprint($data);

        $snapshot = [
            'ok' => true,
            'reason' => '',
            'data' => $data,
            'revision' => $revision,
            'summary' => self::summarize($data),
            'source' => $source,
        ];
        self::$cachedSnapshot = $snapshot;
        return $snapshot;
    }

    private static function masterCachePath(string $s3Path): string {
        $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename($s3Path));
        return Config::getSecureDir() . '/cache/master/' . $safeName;
    }

    /**
     * Jalankan mutasi master dalam satu transaksi (baca → ubah → validasi → simpan).
     * Callback mengembalikan array data master yang baru, atau null bila tidak ada
     * perubahan. Callback boleh melempar MasterDataException untuk kesalahan yang
     * ingin ditampilkan ke pengguna.
     *
     * @return array{ok:bool,error:?string,error_key:?string,context:array}
     */
    public static function transaction(callable $fn, string $source = 'transaction'): array {
        try {
            return JsonFile::withLock(self::getLockFile(), static function () use ($fn, $source): array {
                $queuedBefore = self::readQueuedRegistrants();
                $snapshot = self::loadSnapshot(true);
                if (!$snapshot['ok']) {
                    throw new MasterDataException(
                        'Data master tidak dapat dimuat sehingga penyimpanan dibatalkan: ' . $snapshot['reason'],
                        'muat'
                    );
                }

                $updated = $fn($snapshot['data'], $snapshot);
                if ($updated === null) {
                    return ['ok' => true, 'error' => null, 'error_key' => null, 'context' => []];
                }

                if (!is_array($updated)) {
                    throw new \InvalidArgumentException('Callback transaksi wajib mengembalikan array master atau null.');
                }

                self::saveAll($updated, [
                    'expected_revision' => $snapshot['revision'],
                    'source' => $source,
                    'previous_data' => $snapshot['data'],
                ]);

                foreach ($queuedBefore as $item) {
                    if (!empty($item['path']) && is_file($item['path'])) {
                        @unlink($item['path']);
                    }
                }
                self::clearCache();

                return ['ok' => true, 'error' => null, 'error_key' => null, 'context' => []];
            });
        } catch (MasterDataException $e) {
            return [
                'ok' => false,
                'error' => $e->getMessage(),
                'error_key' => $e->errorKey(),
                'context' => $e->context(),
            ];
        } catch (\Throwable $e) {
            error_log('Transaksi master gagal: ' . $e->getMessage());
            return [
                'ok' => false,
                'error' => 'Gagal menyimpan data master. Data lama tidak diubah.',
                'error_key' => 'simpan',
                'context' => [],
            ];
        }
    }

    /**
     * Simpan seluruh master data sebagai versi baru (tidak menimpa versi lama).
     *
     * Opsi:
     * - expected_revision: revision yang dipegang pemanggil (optimistic locking)
     * - allow_empty: izinkan penyimpanan dataset kosong (khusus restore/rollback)
     * - source: penanda asal perubahan untuk riwayat
     */
    public static function saveAll(array $data, array $options = []): bool {
        $expectedRevision = array_key_exists('expected_revision', $options)
            ? ($options['expected_revision'] !== null ? (string)$options['expected_revision'] : null)
            : null;
        $allowEmpty = !empty($options['allow_empty']);
        $source = (string)($options['source'] ?? 'unknown');
        $previousData = (isset($options['previous_data']) && is_array($options['previous_data']))
            ? MasterSchema::normalize($options['previous_data'])
            : null;

        return JsonFile::withLock(self::getLockFile(), static function () use ($data, $expectedRevision, $allowEmpty, $source, $previousData): bool {
            $data = MasterSchema::normalize($data);

            $errors = MasterSchema::validate($data);
            if ($errors !== []) {
                throw new MasterDataException(
                    'Data master tidak lolos validasi: ' . implode(' ', array_slice($errors, 0, 3)),
                    'validasi',
                    ['errors' => $errors]
                );
            }

            try {
                $pointer = Storage::findPointer('master', self::POINTER_ID);
            } catch (\Throwable $e) {
                throw new MasterDataException('Pointer master tidak dapat dibaca: ' . $e->getMessage(), 'storage');
            }

            $currentRevision = is_array($pointer) && isset($pointer['revision'])
                ? (string)$pointer['revision']
                : null;
            $currentSummary = is_array($pointer) && is_array($pointer['summary'] ?? null)
                ? $pointer['summary']
                : ($pointer !== null ? ['total_mentors' => 1] : []);

            if ($expectedRevision !== null && $currentRevision !== null
                && !hash_equals($currentRevision, $expectedRevision)) {
                throw new MasterDataException(
                    'Data master sudah berubah sejak halaman dimuat. Muat ulang halaman lalu ulangi perubahan.',
                    'konflik'
                );
            }

            if (!$allowEmpty && self::isEmptyDataset($data) && !self::isEmptySummary($currentSummary)) {
                throw new MasterDataException(
                    'Penyimpanan dibatalkan: hasil berisi data kosong sedangkan master tersimpan tidak kosong.',
                    'kosong'
                );
            }

            $revision = MasterSchema::fingerprint($data);
            $crypto = Crypto::encryptData($data);
            $s3Path = 'master_json/master_' . gmdate('Ymd\THis\Z') . '_' . bin2hex(random_bytes(3)) . '.enc';
            $summary = self::summarize($data);

            $s3 = new S3Client();
            if (!$s3->putObject($s3Path, $crypto['ciphertext_raw'], 'application/octet-stream', false)) {
                throw new MasterDataException(
                    'Gagal mengunggah versi master baru ke penyimpanan. Data lama tidak diubah.',
                    'storage'
                );
            }

            $history = [];
            if (is_array($pointer['history'] ?? null)) {
                foreach ($pointer['history'] as $entry) {
                    if (is_array($entry)) {
                        $history[] = $entry;
                    }
                }
            }
            if ($pointer !== null && $history === [] && !empty($pointer['s3_path']) && is_array($pointer['crypto'] ?? null)) {
                $history[] = self::historyEntryFromPointer($pointer);
            }

            $replacedSnapshotPath = '';
            if ($history !== [] && ($history[0]['storage_mode'] ?? 'snapshot') === 'snapshot') {
                $prev = $previousData;
                if ($prev === null) {
                    $fetchedPrev = self::fetchVersion($history[0]);
                    if (is_array($fetchedPrev)) {
                        $prev = MasterSchema::normalize($fetchedPrev);
                    }
                }
                if ($prev !== null) {
                    $reverseDiff = self::computeReverseDiff($prev, $data);
                    $diffCrypto = Crypto::encryptData($reverseDiff);
                    $diffPath = 'master_json/diff_' . gmdate('Ymd\THis\Z') . '_' . bin2hex(random_bytes(3)) . '.enc';
                    if ($s3->putObject($diffPath, $diffCrypto['ciphertext_raw'], 'application/octet-stream', false)) {
                        $replacedSnapshotPath = (string)($history[0]['s3_path'] ?? '');
                        $history[0]['s3_path'] = $diffPath;
                        $history[0]['crypto'] = [
                            'key' => $diffCrypto['key_b64'],
                            'iv' => $diffCrypto['iv_b64'],
                            'tag' => $diffCrypto['tag_b64'],
                        ];
                        $history[0]['storage_mode'] = 'reverse_diff';
                        $history[0]['diff_base_revision'] = $revision;
                    }
                }
            }

            array_unshift($history, [
                's3_path' => $s3Path,
                'crypto' => [
                    'key' => $crypto['key_b64'],
                    'iv' => $crypto['iv_b64'],
                    'tag' => $crypto['tag_b64'],
                ],
                'revision' => $revision,
                'summary' => $summary,
                'updated_at' => date('c'),
                'source' => $source,
                'storage_mode' => 'snapshot',
            ]);

            $historyLimit = self::historyLimit();
            $pruned = array_slice($history, $historyLimit);
            $history = array_slice($history, 0, $historyLimit);

            $record = [
                'id' => self::POINTER_ID,
                's3_path' => $s3Path,
                'revision' => $revision,
                'updated_at' => date('c'),
                'source' => $source,
                'schema_version' => MasterSchema::VERSION,
                'crypto' => [
                    'key' => $crypto['key_b64'],
                    'iv' => $crypto['iv_b64'],
                    'tag' => $crypto['tag_b64'],
                ],
                'summary' => $summary,
                'history' => $history,
            ];

            if (!Storage::savePointer('master', $record)) {
                throw new MasterDataException(
                    'Versi baru berhasil diunggah tetapi pointer master gagal diperbarui. Data lama tetap aktif.',
                    'storage'
                );
            }

            $retained = [];
            foreach ($history as $entry) {
                $retained[(string)($entry['s3_path'] ?? '')] = true;
            }
            $toDelete = $pruned;
            if ($replacedSnapshotPath !== '' && !isset($retained[$replacedSnapshotPath]) && $replacedSnapshotPath !== $s3Path) {
                $toDelete[] = ['s3_path' => $replacedSnapshotPath];
            }
            foreach ($toDelete as $entry) {
                $oldPath = (string)($entry['s3_path'] ?? '');
                if ($oldPath === '' || isset($retained[$oldPath]) || $oldPath === $s3Path) {
                    continue;
                }
                try {
                    $s3->deleteObject($oldPath);
                } catch (\Throwable $e) {
                    error_log('Gagal menghapus versi master lama ' . $oldPath . ': ' . $e->getMessage());
                }
            }

            self::$cachedSnapshot = null;

            return true;
        });
    }

    /**
     * Pointer master yang sedang aktif (null bila belum ada).
     */
    public static function currentPointer(): ?array {
        return Storage::findPointer('master', self::POINTER_ID);
    }

    /**
     * Daftar versi master yang tersimpan (terbaru lebih dulu).
     */
    public static function history(): array {        $pointer = Storage::findPointer('master', self::POINTER_ID);
        if ($pointer === null) {
            return [];
        }

        $entries = [];
        if (is_array($pointer['history'] ?? null)) {
            foreach ($pointer['history'] as $entry) {
                if (is_array($entry) && !empty($entry['s3_path'])) {
                    $entry['is_current'] = ($entry['s3_path'] ?? '') === ($pointer['s3_path'] ?? '');
                    $entries[] = $entry;
                }
            }
        }

        if ($entries === [] && !empty($pointer['s3_path'])) {
            $entry = self::historyEntryFromPointer($pointer);
            $entry['is_current'] = true;
            $entries[] = $entry;
        }

        return $entries;
    }

    /**
     * Kembalikan master ke versi tertentu dalam riwayat (membuat versi baru,
     * tidak menghapus apa pun).
     *
     * @return array{ok:bool,error:?string}
     */
    public static function rollbackTo(string $revisionOrPath): array {
        $history = self::history();
        $targetIndex = null;
        foreach ($history as $idx => $candidate) {
            if (($candidate['revision'] ?? '') === $revisionOrPath
                || ($candidate['s3_path'] ?? '') === $revisionOrPath) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex === null) {
            return ['ok' => false, 'error' => 'Versi master yang dipilih tidak ditemukan pada riwayat.'];
        }

        $data = self::reconstructVersion($history, $targetIndex);
        if ($data === null) {
            return ['ok' => false, 'error' => 'Versi master gagal diunduh atau didekripsi.'];
        }

        try {
            self::saveAll($data, ['allow_empty' => true, 'source' => 'rollback']);
            return ['ok' => true, 'error' => null];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Susun bundel backup penuh (pointer + seluruh objek versi + salinan lokal)
     * sebagai array JSON yang bisa dipulihkan tanpa dependensi zip.
     *
     * @return array<string,mixed>
     */
    public static function exportBundle(): array {
        $pointer = Storage::findPointer('master', self::POINTER_ID);
        if ($pointer === null) {
            throw new MasterDataException('Belum ada data master yang tersimpan untuk dibackup.', 'backup_kosong');
        }

        $entries = self::history();
        $s3 = new S3Client();
        $objects = [];
        $missing = [];

        foreach ($entries as $entry) {
            $path = (string)($entry['s3_path'] ?? '');
            if ($path === '' || isset($objects[$path])) {
                continue;
            }
            $raw = $s3->getObject($path);
            if ($raw === null) {
                $missing[] = $path;
                continue;
            }
            $objects[$path] = base64_encode($raw);
        }

        $currentPath = (string)($pointer['s3_path'] ?? '');
        if ($currentPath === '' || !isset($objects[$currentPath])) {
            throw new MasterDataException(
                'Objek master terbaru tidak dapat diunduh; backup dibatalkan agar tidak menghasilkan berkas tidak lengkap.',
                'backup_gagal',
                ['missing' => $missing]
            );
        }

        $checksums = [];
        foreach ($objects as $path => $b64) {
            $checksums[$path] = hash('sha256', (string)base64_decode($b64, true));
        }

        return [
            'format' => 'mentoring-master-backup',
            'format_version' => 1,
            'created_at' => date('c'),
            'schema_version' => MasterSchema::VERSION,
            'pointer' => $pointer,
            'history' => $entries,
            'objects' => $objects,
            'checksums' => $checksums,
            'missing_objects' => $missing,
            'notes' => 'Bundel ini memuat pointer beserta kunci enkripsi dan ciphertext master. '
                . 'Jangan dibagikan. Pulihkan lewat master/restore.php.',
        ];
    }

    /**
     * Pulihkan master dari bundel backup. Data aktif diganti dengan isi bundel
     * melalui jalur simpan normal (versi lama tetap ada di riwayat).
     *
     * @return array{ok:bool,error:?string,revision:?string}
     */
    public static function importBundle(array $bundle): array {
        if (($bundle['format'] ?? '') !== 'mentoring-master-backup') {
            return ['ok' => false, 'error' => 'Berkas bukan bundel backup master yang dikenali.', 'revision' => null];
        }

        $pointer = $bundle['pointer'] ?? null;
        $objects = $bundle['objects'] ?? [];
        if (!is_array($objects)) {
            $objects = [];
        }

        $data = null;
        if (is_array($pointer) && !empty($pointer['s3_path']) && is_array($pointer['crypto'] ?? null)) {
            $path = (string)$pointer['s3_path'];
            $b64 = $objects[$path] ?? null;
            if (is_string($b64)) {
                $raw = base64_decode($b64, true);
                if ($raw === false) {
                    return ['ok' => false, 'error' => 'Objek master pada bundel rusak (base64 tidak valid).', 'revision' => null];
                }

                $expectedSum = $bundle['checksums'][$path] ?? null;
                if (is_string($expectedSum) && !hash_equals($expectedSum, hash('sha256', $raw))) {
                    return ['ok' => false, 'error' => 'Objek master pada bundel gagal verifikasi checksum.', 'revision' => null];
                }

                $data = Crypto::decryptData(
                    $raw,
                    (string)$pointer['crypto']['key'],
                    (string)$pointer['crypto']['iv'],
                    (string)$pointer['crypto']['tag'],
                    true
                );
            }
        }

        if (!is_array($data)) {
            return ['ok' => false, 'error' => 'Bundel tidak memuat data master yang dapat didekripsi.', 'revision' => null];
        }

        // Kasus darurat: pointer lokal rusak/hilang justru alasan utama restore.
        // Tulis ulang pointer dari bundel agar saveAll dapat mencatat versi baru.
        if (is_array($pointer) && !empty($pointer['s3_path'])) {
            try {
                $localPointer = Storage::findPointer('master', self::POINTER_ID);
                $pointerUnreadable = false;
            } catch (\Throwable $e) {
                $localPointer = null;
                $pointerUnreadable = true;
            }

            if ($pointerUnreadable || $localPointer === null) {
                $seed = $pointer;
                $seed['id'] = self::POINTER_ID;
                if (!Storage::overwritePointer('master', $seed)) {
                    return [
                        'ok' => false,
                        'error' => 'Pointer master lokal tidak dapat dipulihkan dari bundel backup.',
                        'revision' => null,
                    ];
                }
            }
        }

        try {
            self::saveAll($data, ['allow_empty' => true, 'source' => 'restore']);
            return ['ok' => true, 'error' => null, 'revision' => MasterSchema::fingerprint(MasterSchema::normalize($data))];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage(), 'revision' => null];
        }
    }

    public static function getTeamsWithDetails(): array {
        $data = self::loadAll();
        $mentorsById = [];
        foreach ($data['mentors'] ?? [] as $m) {
            $mentorsById[$m['id']] = $m;
        }

        $menteesByTeam = [];
        foreach ($data['mentees'] ?? [] as $me) {
            $me['kelas_tampil'] = Academic::formatClass($me['kelas'] ?? '', $me['nim'] ?? '');
            $me['semester'] = Academic::semesterFromNim($me['nim'] ?? '');
            $me['stambuk'] = Academic::entryYearFromNim($me['nim'] ?? '');
            $menteesByTeam[$me['tim_id'] ?? ''][] = $me;
        }

        $result = [];
        foreach ($data['teams'] ?? [] as $t) {
            $mId = $t['mentor_id'] ?? '';
            $mentor = $mentorsById[$mId] ?? null;
            $result[] = [
                'id' => $t['id'],
                'nama_tim' => $t['nama_tim'],
                'level' => (string)($t['level'] ?? ''),
                'mentor_id' => $mId,
                'mentor_nama' => $mentor['nama_lengkap'] ?? 'Belum ditentukan',
                'mentor_wa' => $mentor['nomor_whatsapp'] ?? '',
                'mentees' => $menteesByTeam[$t['id']] ?? [],
                'status' => $t['status'] ?? 'Aktif',
            ];
        }

        return $result;
    }

    /**
     * Proyeksi minimal untuk form publik & endpoint AJAX publik.
     * Hanya memuat data yang memang ditampilkan pada form; data pribadi
     * (WA, alamat, tanggal lahir, NIM mentah, dll.) tidak boleh bocor.
     */
    public static function getTeamsForForm(): array {
        $data = self::loadAll();
        $mentorsById = [];
        foreach ($data['mentors'] ?? [] as $m) {
            if (is_array($m) && isset($m['id'])) {
                $mentorsById[(string)$m['id']] = (string)($m['nama_lengkap'] ?? '');
            }
        }

        $menteesByTeam = [];
        foreach ($data['mentees'] ?? [] as $me) {
            if (!is_array($me)) {
                continue;
            }
            $teamId = (string)($me['tim_id'] ?? '');
            $menteesByTeam[$teamId][] = [
                'id' => (string)($me['id'] ?? ''),
                'nama_lengkap' => (string)($me['nama_lengkap'] ?? ''),
                'nim' => (string)($me['nim'] ?? ''),
                'kelas_tampil' => Academic::formatClass($me['kelas'] ?? '', $me['nim'] ?? ''),
                'status_keaktifan' => (string)($me['status_keaktifan'] ?? 'Aktif'),
                'tidak_jelas_kabarnya' => !empty($me['tidak_jelas_kabarnya']),
            ];
        }

        $result = [];
        foreach ($data['teams'] ?? [] as $t) {
            if (!is_array($t)) {
                continue;
            }
            $teamId = (string)($t['id'] ?? '');
            $mentorId = (string)($t['mentor_id'] ?? '');
            $result[] = [
                'id' => $teamId,
                'nama_tim' => (string)($t['nama_tim'] ?? ''),
                'level' => (string)($t['level'] ?? ''),
                'mentor_nama' => $mentorsById[$mentorId] ?? 'Belum ditentukan',
                'catatan_mode' => ((string)($t['catatan_mode'] ?? 'teks') === 'link') ? 'link' : 'teks',
                'catatan_links' => is_array($t['catatan_links'] ?? null) ? array_values($t['catatan_links']) : [],
                'mentees' => $menteesByTeam[$teamId] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Simpan pengaturan persisten mode catatan (teks / link) pada level tim.
     * Saat mode "link" aktif, link otomatis dipakai di laporan berikutnya hingga dimatikan.
     */
    public static function updateTeamCatatanSettings(string $teamId, string $mode, array $links): bool {
        $teamId = trim($teamId);
        if ($teamId === '') {
            return false;
        }
        $normalizedMode = ($mode === 'link') ? 'link' : 'teks';
        $normalizedLinks = $normalizedMode === 'link' ? array_values($links) : [];

        $result = self::transaction(static function (array $master) use ($teamId, $normalizedMode, $normalizedLinks): ?array {
            $changed = false;
            foreach ($master['teams'] ?? [] as $idx => $team) {
                if ((string)($team['id'] ?? '') !== $teamId) {
                    continue;
                }
                if (($team['catatan_mode'] ?? 'teks') !== $normalizedMode || ($team['catatan_links'] ?? []) !== $normalizedLinks) {
                    $master['teams'][$idx]['catatan_mode'] = $normalizedMode;
                    $master['teams'][$idx]['catatan_links'] = $normalizedLinks;
                    $changed = true;
                }
                break;
            }
            return $changed ? $master : null;
        }, 'team_catatan_settings');

        return (bool)($result['ok'] ?? false);
    }

    /**
     * Proyeksi aman biodata mentor untuk Showcase Form Pendaftaran Publik.
     * Tidak menyertakan data sensitif (nomor WA, NIM mentah, alamat, tanggal lahir).
     */
    public static function getMentorsForShowcase(): array {
        $data = self::loadAll();
        $teamsByMentor = [];
        foreach ($data['teams'] ?? [] as $t) {
            if (!is_array($t) || ($t['status'] ?? 'Aktif') === 'Tidak Aktif') {
                continue;
            }
            $mId = (string)($t['mentor_id'] ?? '');
            if ($mId !== '') {
                $teamsByMentor[$mId][] = (string)($t['nama_tim'] ?? '');
            }
        }

        $result = [];
        foreach ($data['mentors'] ?? [] as $m) {
            if (!is_array($m)) {
                continue;
            }
            $id = (string)($m['id'] ?? '');
            $statusKesibukan = (string)($m['status_kesibukan'] ?? 'Kuliah');
            $detail = is_array($m['detail_kesibukan'] ?? null) ? $m['detail_kesibukan'] : [];

            $ringkasanParts = [];
            if ($statusKesibukan === 'Kuliah' || $statusKesibukan === 'Kuliah & Bekerja') {
                $kelas = Academic::formatClass($detail['kelas'] ?? '', $detail['nim'] ?? '');
                if ($kelas !== '') {
                    $ringkasanParts[] = 'Kelas ' . $kelas;
                }
            }
            if ($statusKesibukan === 'Bekerja' || $statusKesibukan === 'Kuliah & Bekerja') {
                $kerja = trim(($detail['profesi_jabatan'] ?? '') . ' — ' . ($detail['instansi_perusahaan'] ?? ''), ' —');
                if ($kerja !== '') {
                    $ringkasanParts[] = $kerja;
                }
            }

            $timList = $teamsByMentor[$id] ?? [];
            $result[] = [
                'id' => $id,
                'nama_lengkap' => (string)($m['nama_lengkap'] ?? ''),
                'gender' => (string)($m['gender'] ?? 'Laki-laki'),
                'status_kesibukan' => $statusKesibukan,
                'ringkasan_kesibukan' => implode(' • ', $ringkasanParts),
                'amanah_organisasi' => (string)($m['amanah_organisasi'] ?? 'Tidak Ada'),
                'jumlah_tim' => count($timList),
                'nama_tim_list' => $timList,
            ];
        }

        return $result;
    }

    /**
     * Perbarui status keaktifan mentee setelah laporan mentoring disimpan.
     * Aturan AGENTS.md:
     * - Absen 3x berturut-turut -> Peringatan
     * - Ditandai tidak jelas kabarnya -> Tidak Aktif
     * - Hadir/Izin mereset hitungan absen beruntun
     */
    public static function updateMenteeAttendance(string $teamId, array $attendanceList, string $reportId = ''): void {
        $result = self::transaction(static function (array $master) use ($teamId, $attendanceList): ?array {
            $changed = false;

            foreach ($master['mentees'] as $index => $mentee) {
                if (($mentee['tim_id'] ?? '') !== $teamId) {
                    continue;
                }

                $menteeId = (string)($mentee['id'] ?? '');
                if ($menteeId === '' || !isset($attendanceList[$menteeId])) {
                    continue;
                }

                $status = (string)($attendanceList[$menteeId]['status'] ?? 'Hadir');
                $tidakJelas = !empty($attendanceList[$menteeId]['tidak_jelas_kabarnya']);
                // Penanda hanya berlaku saat Absen; Hadir/Izin otomatis membatalkannya.
                if ($tidakJelas && $status !== 'Absen') {
                    $tidakJelas = false;
                }

                $consecutiveAbsent = (int)($mentee['consecutive_absent'] ?? 0);
                $consecutivePresent = (int)($mentee['consecutive_present'] ?? 0);
                $previousStatus = !empty($mentee['team_status_override'])
                    ? (string)($mentee['status_before_team_override'] ?? 'Aktif')
                    : (string)($mentee['status_keaktifan'] ?? 'Aktif');
                if (!empty($mentee['team_status_override'])) {
                    unset(
                        $master['mentees'][$index]['team_status_override'],
                        $master['mentees'][$index]['status_before_team_override']
                    );
                }

                if ($tidakJelas) {
                    $newStatus = 'Tidak Aktif';
                    $newFlag = true;
                    $consecutiveAbsent++;
                    $consecutivePresent = 0;
                } elseif ($status === 'Absen') {
                    $consecutiveAbsent++;
                    $consecutivePresent = 0;
                    $newFlag = false;
                    // Pertahankan Tidak Aktif bila sebelumnya Tidak Aktif (jangan ditimpa ke Peringatan).
                    if ($previousStatus === 'Tidak Aktif') {
                        $newStatus = 'Tidak Aktif';
                    } else {
                        $newStatus = ($consecutiveAbsent >= 3) ? 'Peringatan' : $previousStatus;
                    }
                } else {
                    // Hadir/Izin: pulih bertahap Tidak Aktif -> Peringatan (1x) -> Aktif (>= 2x berturut-turut).
                    $consecutiveAbsent = 0;
                    $newFlag = false;
                    if ($previousStatus === 'Tidak Aktif') {
                        $newStatus = 'Peringatan';
                        $consecutivePresent = 1;
                    } elseif ($previousStatus === 'Peringatan') {
                        $consecutivePresent++;
                        if ($consecutivePresent >= 2) {
                            $newStatus = 'Aktif';
                            $consecutivePresent = 0;
                        } else {
                            $newStatus = 'Peringatan';
                        }
                    } else {
                        $newStatus = 'Aktif';
                        $consecutivePresent = 0;
                    }
                }

                $master['mentees'][$index]['consecutive_absent'] = $consecutiveAbsent;
                $master['mentees'][$index]['consecutive_present'] = $consecutivePresent;
                $master['mentees'][$index]['tidak_jelas_kabarnya'] = $newFlag;
                $master['mentees'][$index]['status_keaktifan'] = $newStatus;
                if ($newFlag && $reportId !== '') {
                    $master['mentees'][$index]['tidak_jelas_report_id'] = $reportId;
                } elseif (!$newFlag) {
                    unset($master['mentees'][$index]['tidak_jelas_report_id']);
                }
                $changed = true;
            }

            return $changed ? $master : null;
        }, 'attendance');

        if (!$result['ok']) {
            error_log('Gagal memperbarui status keaktifan mentee: ' . $result['error']);
        }
    }

    /**
     * Evaluasi dan perbarui status peringatan kelompok mentoring & mentornya:
     * 1. Jika kelompok tidak membuat laporan selama 3 minggu berturut-turut (>= 21 hari),
     *    status kelompok diubah menjadi 'Peringatan' (pulih ke 'Aktif' jika ada laporan < 21 hari).
     * 2. Jika seluruh kelompok (non-'Tidak Aktif') yang dikelola mentor berstatus 'Peringatan',
     *    status mentor diubah menjadi 'Peringatan' (pulih ke 'Aktif' jika ada kelompok 'Aktif').
     * Status 'Tidak Aktif' tidak pernah ditimpa.
     *
     * @return array{ok:bool,changed:bool,teams_warned:array<int,string>,teams_restored:array<int,string>,mentors_warned:array<int,string>,mentors_restored:array<int,string>,error:?string}
     */
    public static function syncInactivityWarnings(?\DateTimeImmutable $now = null, bool $force = false): array {
        $today = ($now ?? new \DateTimeImmutable('today'))->setTime(0, 0, 0);
        $todayStr = $today->format('Y-m-d');
        $stampFile = Config::getSecureDir() . '/inactivity_sync.json';
        $stamp = JsonFile::read($stampFile, []);
        if (!$force) {
            if (is_array($stamp) && (($stamp['last_date'] ?? '') === $todayStr || (int)($stamp['last_failed_at'] ?? 0) > (time() - 300))) {
                return [
                    'ok' => true,
                    'changed' => false,
                    'teams_warned' => [],
                    'teams_restored' => [],
                    'mentors_warned' => [],
                    'mentors_restored' => [],
                    'error' => null,
                ];
            }
        }
        $summaries = ReportRepository::summaries();

        $lastByTeamId = [];
        $lastByTeamName = [];
        $earliestReportDate = null;

        foreach ($summaries as $s) {
            $dateStr = (string)($s['tanggal'] ?? '');
            if ($dateStr === '' && !empty($s['created_at'])) {
                $dateStr = substr((string)$s['created_at'], 0, 10);
            }
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateStr)) {
                continue;
            }

            if ($earliestReportDate === null || strcmp($dateStr, $earliestReportDate) < 0) {
                $earliestReportDate = $dateStr;
            }

            $tid = trim((string)($s['tim_id'] ?? ''));
            if ($tid !== '' && (!isset($lastByTeamId[$tid]) || strcmp($dateStr, $lastByTeamId[$tid]) > 0)) {
                $lastByTeamId[$tid] = $dateStr;
            }

            $tName = mb_strtolower(trim((string)($s['nama_tim'] ?? '')));
            if ($tName !== '' && (!isset($lastByTeamName[$tName]) || strcmp($dateStr, $lastByTeamName[$tName]) > 0)) {
                $lastByTeamName[$tName] = $dateStr;
            }
        }

        $changed = false;
        $teamsWarned = [];
        $teamsRestored = [];
        $mentorsWarned = [];
        $mentorsRestored = [];

        $result = self::transaction(static function (array $master) use (
            $today,
            $lastByTeamId,
            $lastByTeamName,
            $earliestReportDate,
            &$changed,
            &$teamsWarned,
            &$teamsRestored,
            &$mentorsWarned,
            &$mentorsRestored
        ): ?array {
            foreach (['teams', 'mentors', 'mentees'] as $col) {
                foreach ($master[$col] ?? [] as $idx => $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    if (array_key_exists('status_manual', $row)) {
                        unset($master[$col][$idx]['status_manual']);
                        $changed = true;
                    }
                    if (isset($row['status_reason']) && stripos((string)$row['status_reason'], 'manual') !== false) {
                        unset($master[$col][$idx]['status_reason']);
                        $changed = true;
                    }
                }
            }

            foreach ($master['teams'] as $i => $team) {
                if (!is_array($team)) {
                    continue;
                }
                $currentStatus = (string)($team['status'] ?? 'Aktif');

                $teamId = (string)($team['id'] ?? '');
                $teamNameKey = mb_strtolower(trim((string)($team['nama_tim'] ?? '')));
                $lastDateStr = $lastByTeamId[$teamId] ?? ($lastByTeamName[$teamNameKey] ?? '');

                $refDateStr = '';
                if ($lastDateStr !== '') {
                    $refDateStr = $lastDateStr;
                } elseif (!empty($team['created_at'])) {
                    $candidate = substr((string)$team['created_at'], 0, 10);
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $candidate)) {
                        $refDateStr = $candidate;
                    }
                }

                $isOverdue = false;
                if ($refDateStr !== '') {
                    $refDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $refDateStr);
                    if ($refDate !== false) {
                        $days = (int)$refDate->diff($today)->format('%r%a');
                        $isOverdue = $days >= 21;
                    }
                }

                if ($currentStatus === 'Tidak Aktif') {
                    if ($lastDateStr !== '' && !$isOverdue) {
                        $master['teams'][$i]['status'] = 'Peringatan';
                        $master['teams'][$i]['recovery_report_date'] = $lastDateStr;
                        $changed = true;
                        $teamsRestored[] = $teamId;
                    }
                } elseif ($currentStatus === 'Peringatan') {
                    if ($lastDateStr !== '' && !$isOverdue && ($team['recovery_report_date'] ?? '') !== $lastDateStr) {
                        $master['teams'][$i]['status'] = 'Aktif';
                        unset($master['teams'][$i]['recovery_report_date']);
                        $changed = true;
                        $teamsRestored[] = $teamId;
                    } elseif ($lastDateStr === '' && !$isOverdue && empty($team['recovery_report_date'])) {
                        $master['teams'][$i]['status'] = 'Belum Terukur';
                        $changed = true;
                        $teamsRestored[] = $teamId;
                    }
                } elseif ($currentStatus === 'Belum Terukur') {
                    if ($lastDateStr !== '') {
                        if ($isOverdue) {
                            $master['teams'][$i]['status'] = 'Peringatan';
                            $changed = true;
                            $teamsWarned[] = $teamId;
                        } else {
                            $master['teams'][$i]['status'] = 'Aktif';
                            $changed = true;
                            $teamsRestored[] = $teamId;
                        }
                    } elseif ($isOverdue) {
                        $master['teams'][$i]['status'] = 'Peringatan';
                        $changed = true;
                        $teamsWarned[] = $teamId;
                    }
                } elseif ($currentStatus === 'Aktif') {
                    if ($isOverdue) {
                        $master['teams'][$i]['status'] = 'Peringatan';
                        $changed = true;
                        $teamsWarned[] = $teamId;
                    }
                }
            }

            $teamStatusById = [];
            foreach ($master['teams'] as $team) {
                if (!is_array($team) || empty($team['id'])) {
                    continue;
                }
                $teamStatusById[(string)$team['id']] = (string)($team['status'] ?? 'Aktif');
            }

            foreach ($master['mentees'] as $idx => $mentee) {
                if (!is_array($mentee)) {
                    continue;
                }
                $tId = (string)($mentee['tim_id'] ?? '');
                $teamStatus = $teamStatusById[$tId] ?? 'Aktif';
                $currentMenteeStatus = (string)($mentee['status_keaktifan'] ?? 'Aktif');
                $isOverridden = !empty($mentee['team_status_override']);

                if ($teamStatus === 'Peringatan' || $teamStatus === 'Tidak Aktif') {
                    $baseStatus = $isOverridden
                        ? (string)($mentee['status_before_team_override'] ?? $currentMenteeStatus)
                        : $currentMenteeStatus;
                    if (!$isOverridden) {
                        $master['mentees'][$idx]['status_before_team_override'] = $currentMenteeStatus;
                        $master['mentees'][$idx]['team_status_override'] = true;
                        $changed = true;
                    }

                    if ($teamStatus === 'Tidak Aktif') {
                        $targetMenteeStatus = 'Tidak Aktif';
                    } else {
                        $targetMenteeStatus = (!empty($mentee['tidak_jelas_kabarnya']) || $baseStatus === 'Tidak Aktif')
                            ? 'Tidak Aktif'
                            : 'Peringatan';
                    }

                    if ($currentMenteeStatus !== $targetMenteeStatus) {
                        $master['mentees'][$idx]['status_keaktifan'] = $targetMenteeStatus;
                        $changed = true;
                    }
                } elseif ($isOverridden) {
                    $baseStatus = (string)($mentee['status_before_team_override'] ?? 'Aktif');
                    if (!empty($mentee['tidak_jelas_kabarnya'])) {
                        $restoredStatus = 'Tidak Aktif';
                    } elseif ((int)($mentee['consecutive_absent'] ?? 0) >= 3) {
                        $restoredStatus = 'Peringatan';
                    } elseif ($baseStatus === 'Belum Terukur') {
                        $restoredStatus = 'Belum Terukur';
                    } elseif ($baseStatus === 'Tidak Aktif') {
                        $restoredStatus = 'Tidak Aktif';
                    } elseif ($baseStatus === 'Peringatan' && (int)($mentee['consecutive_present'] ?? 0) < 2) {
                        $restoredStatus = 'Peringatan';
                    } else {
                        $restoredStatus = 'Aktif';
                    }

                    $master['mentees'][$idx]['status_keaktifan'] = $restoredStatus;
                    unset(
                        $master['mentees'][$idx]['team_status_override'],
                        $master['mentees'][$idx]['status_before_team_override']
                    );
                    $changed = true;
                }
            }

            $teamsByMentor = [];
            foreach ($master['teams'] as $team) {
                if (!is_array($team)) {
                    continue;
                }
                $mId = (string)($team['mentor_id'] ?? '');
                if ($mId !== '') {
                    $teamsByMentor[$mId][] = $team;
                }
            }

            foreach ($master['mentors'] as $i => $mentor) {
                if (!is_array($mentor)) {
                    continue;
                }
                $currentStatus = (string)($mentor['status'] ?? 'Aktif');

                $mentorId = (string)($mentor['id'] ?? '');
                $managedTeams = $teamsByMentor[$mentorId] ?? [];
                if ($managedTeams === []) {
                    $targetStatus = 'Tidak Membina';
                } else {
                    $hasAktif = false;
                    $hasPeringatan = false;
                    $hasTidakAktif = false;
                    $hasBelumTerukur = false;
                    foreach ($managedTeams as $t) {
                        $tStatus = (string)($t['status'] ?? 'Aktif');
                        if ($tStatus === 'Aktif') {
                            $hasAktif = true;
                        } elseif ($tStatus === 'Peringatan') {
                            $hasPeringatan = true;
                        } elseif ($tStatus === 'Belum Terukur') {
                            $hasBelumTerukur = true;
                        } else {
                            $hasTidakAktif = true;
                        }
                    }

                    if ($hasAktif && !$hasPeringatan && !$hasTidakAktif) {
                        $targetStatus = 'Aktif';
                    } elseif ($hasBelumTerukur && !$hasAktif && !$hasPeringatan && !$hasTidakAktif) {
                        $targetStatus = 'Belum Terukur';
                    } elseif (!$hasAktif && !$hasBelumTerukur) {
                        $targetStatus = 'Tidak Aktif';
                    } else {
                        $targetStatus = 'Peringatan';
                    }
                }

                if ($targetStatus !== $currentStatus) {
                    $master['mentors'][$i]['status'] = $targetStatus;
                    $changed = true;
                    if ($targetStatus === 'Aktif') {
                        $mentorsRestored[] = $mentorId;
                    } else {
                        $mentorsWarned[] = $mentorId;
                    }
                }
            }

            return $changed ? $master : null;
        }, 'inactivity-warning');

        if (!$result['ok']) {
            error_log('Gagal menyinkronkan status peringatan: ' . ($result['error'] ?? 'unknown'));
            JsonFile::writeAtomic($stampFile, [
                'last_date' => is_array($stamp) ? (string)($stamp['last_date'] ?? '') : '',
                'last_failed_at' => time(),
            ]);
        } else {
            JsonFile::writeAtomic($stampFile, [
                'last_date' => $todayStr,
                'synced_at' => date(DATE_ATOM),
            ]);
        }

        return [
            'ok' => $result['ok'],
            'changed' => $changed,
            'teams_warned' => $teamsWarned,
            'teams_restored' => $teamsRestored,
            'mentors_warned' => $mentorsWarned,
            'mentors_restored' => $mentorsRestored,
            'error' => $result['error'] ?? null,
        ];
    }

    private static function fetchVersion(array $entry): ?array {
        $path = (string)($entry['s3_path'] ?? '');
        $crypto = $entry['crypto'] ?? null;
        if ($path === '' || !is_array($crypto) || !isset($crypto['key'], $crypto['iv'], $crypto['tag'])) {
            return null;
        }

        $s3 = new S3Client();
        $raw = $s3->getObject($path);
        if ($raw === null) {
            return null;
        }

        $data = Crypto::decryptData(
            $raw,
            (string)$crypto['key'],
            (string)$crypto['iv'],
            (string)$crypto['tag'],
            true
        );

        return is_array($data) ? $data : null;
    }

    private static function reconstructVersion(array $history, int $targetIndex): ?array {
        $target = $history[$targetIndex] ?? null;
        if (!is_array($target)) {
            return null;
        }
        if (($target['storage_mode'] ?? 'snapshot') !== 'reverse_diff') {
            return self::fetchVersion($target);
        }

        $baseIndex = null;
        for ($i = $targetIndex - 1; $i >= 0; $i--) {
            if (($history[$i]['storage_mode'] ?? 'snapshot') !== 'reverse_diff') {
                $baseIndex = $i;
                break;
            }
        }
        if ($baseIndex === null) {
            return null;
        }

        $state = self::fetchVersion($history[$baseIndex]);
        if (!is_array($state)) {
            return null;
        }
        $state = MasterSchema::normalize($state);

        for ($j = $baseIndex + 1; $j <= $targetIndex; $j++) {
            $entry = $history[$j] ?? null;
            if (!is_array($entry)) {
                return null;
            }
            if (($entry['storage_mode'] ?? 'snapshot') !== 'reverse_diff') {
                $snap = self::fetchVersion($entry);
                if (!is_array($snap)) {
                    return null;
                }
                $state = MasterSchema::normalize($snap);
                continue;
            }
            $diff = self::fetchVersion($entry);
            if (!is_array($diff)) {
                return null;
            }
            $state = self::applyReverseDiff($state, $diff);
        }

        return $state;
    }

    /**
     * Hitung reverse-delta diff untuk merekonstruksi $oldData dari $newData.
     */
    public static function computeReverseDiff(array $oldData, array $newData): array {
        $collections = [];
        $keysSet = [];
        $keysUnset = [];

        foreach (self::DIFF_COLLECTIONS as $col) {
            $oldList = is_array($oldData[$col] ?? null) ? array_values($oldData[$col]) : [];
            $newList = is_array($newData[$col] ?? null) ? array_values($newData[$col]) : [];
            if (json_encode($oldList) === json_encode($newList)) {
                continue;
            }

            $oldById = [];
            $oldOrder = [];
            $canIndexById = true;
            foreach ($oldList as $item) {
                if (!is_array($item) || !isset($item['id']) || !is_string($item['id']) || $item['id'] === '') {
                    $canIndexById = false;
                    break;
                }
                $oldById[$item['id']] = $item;
                $oldOrder[] = $item['id'];
            }

            $newById = [];
            if ($canIndexById) {
                foreach ($newList as $item) {
                    if (!is_array($item) || !isset($item['id']) || !is_string($item['id']) || $item['id'] === '') {
                        $canIndexById = false;
                        break;
                    }
                    $newById[$item['id']] = $item;
                }
            }

            if (!$canIndexById) {
                $keysSet[$col] = $oldList;
                continue;
            }

            $upsert = [];
            foreach ($oldById as $id => $oldItem) {
                if (!array_key_exists($id, $newById) || json_encode($oldItem) !== json_encode($newById[$id])) {
                    $upsert[$id] = $oldItem;
                }
            }

            $remove = [];
            foreach ($newById as $id => $_) {
                if (!array_key_exists($id, $oldById)) {
                    $remove[] = $id;
                }
            }

            $collections[$col] = [
                'upsert' => $upsert,
                'remove' => $remove,
                'order' => $oldOrder,
            ];
        }

        $diffSet = array_flip(self::DIFF_COLLECTIONS);
        foreach ($oldData as $key => $oldVal) {
            if (isset($diffSet[$key])) {
                continue;
            }
            if (!array_key_exists($key, $newData) || json_encode($oldVal) !== json_encode($newData[$key])) {
                $keysSet[$key] = $oldVal;
            }
        }
        foreach ($newData as $key => $_) {
            if (isset($diffSet[$key])) {
                continue;
            }
            if (!array_key_exists($key, $oldData)) {
                $keysUnset[] = $key;
            }
        }

        return [
            'format' => 'master-reverse-diff',
            'version' => 1,
            'collections' => $collections,
            'keys_set' => $keysSet,
            'keys_unset' => $keysUnset,
        ];
    }

    /**
     * Terapkan reverse-delta diff pada $newerData untuk menghasilkan state sebelumnya.
     */
    public static function applyReverseDiff(array $newerData, array $diff): array {
        $result = $newerData;

        if (is_array($diff['collections'] ?? null)) {
            foreach ($diff['collections'] as $col => $colDiff) {
                if (!is_array($colDiff)) {
                    continue;
                }
                $current = is_array($result[$col] ?? null) ? $result[$col] : [];
                $byId = [];
                foreach ($current as $item) {
                    if (is_array($item) && isset($item['id']) && is_string($item['id']) && $item['id'] !== '') {
                        $byId[$item['id']] = $item;
                    }
                }
                foreach ($colDiff['remove'] ?? [] as $removeId) {
                    unset($byId[(string)$removeId]);
                }
                foreach ($colDiff['upsert'] ?? [] as $id => $oldItem) {
                    if (is_array($oldItem)) {
                        $byId[(string)$id] = $oldItem;
                    }
                }

                $ordered = [];
                foreach ($colDiff['order'] ?? [] as $id) {
                    $sid = (string)$id;
                    if (array_key_exists($sid, $byId)) {
                        $ordered[] = $byId[$sid];
                        unset($byId[$sid]);
                    }
                }
                foreach ($byId as $remaining) {
                    $ordered[] = $remaining;
                }
                $result[$col] = $ordered;
            }
        }

        if (is_array($diff['keys_set'] ?? null)) {
            foreach ($diff['keys_set'] as $key => $val) {
                $result[$key] = $val;
            }
        }
        if (is_array($diff['keys_unset'] ?? null)) {
            foreach ($diff['keys_unset'] as $key) {
                unset($result[$key]);
            }
        }

        return MasterSchema::normalize($result);
    }

    private static function historyEntryFromPointer(array $pointer): array {
        return [
            's3_path' => (string)($pointer['s3_path'] ?? ''),
            'crypto' => is_array($pointer['crypto'] ?? null) ? $pointer['crypto'] : [],
            'revision' => isset($pointer['revision']) ? (string)$pointer['revision'] : null,
            'summary' => is_array($pointer['summary'] ?? null) ? $pointer['summary'] : [],
            'updated_at' => (string)($pointer['updated_at'] ?? ''),
            'source' => (string)($pointer['source'] ?? ''),
            'storage_mode' => (string)($pointer['storage_mode'] ?? 'snapshot'),
        ];
    }

    private static function failure(string $reason): array {
        return [
            'ok' => false,
            'reason' => $reason,
            'data' => MasterSchema::emptyDataset(),
            'revision' => null,
            'summary' => [],
            'source' => 'error',
        ];
    }

    private static function summarize(array $data): array {
        return [
            'total_mentors' => is_array($data['mentors'] ?? null) ? count($data['mentors']) : 0,
            'total_teams' => is_array($data['teams'] ?? null) ? count($data['teams']) : 0,
            'total_mentees' => is_array($data['mentees'] ?? null) ? count($data['mentees']) : 0,
            'total_registrants' => is_array($data['registrants'] ?? null) ? count($data['registrants']) : 0,
            'total_archived' => (is_array($data['archived_mentors'] ?? null) ? count($data['archived_mentors']) : 0)
                + (is_array($data['archived_mentees'] ?? null) ? count($data['archived_mentees']) : 0),
        ];
    }

    private static function isEmptyDataset(array $data): bool {
        foreach (['mentors', 'teams', 'mentees', 'archived_mentors', 'archived_mentees', 'registrants'] as $collection) {
            if (!empty($data[$collection])) {
                return false;
            }
        }
        return true;
    }

    private static function isEmptySummary(array $summary): bool {
        foreach (['total_mentors', 'total_teams', 'total_mentees', 'total_registrants'] as $key) {
            if ((int)($summary[$key] ?? 0) > 0) {
                return false;
            }
        }
        return true;
    }
}
