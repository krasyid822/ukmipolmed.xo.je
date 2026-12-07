<?php
/**
 * src/admin_auth.php — Proteksi Halaman Master dengan Sesi Admin Proyek Utama
 *
 * Modul mentoring berada di dalam direktori proyek utama (mis. /terpadu/mai/mentoring/),
 * sehingga cookie sesi PHP-nya dipakai bersama dengan halaman /admin proyek utama.
 * Guard ini memastikan pengunjung /master benar-benar sudah login sebagai admin
 * (bukan penulis/writer) dan sesinya belum diinvalidasi lewat `session_version`.
 */

declare(strict_types=1);

namespace Mentoring;

class AdminAuth {
    /** Maksimal kedalaman pencarian root proyek utama dari direktori aplikasi. */
    private const MAX_DEPTH = 6;
    private static ?string $cachedRole = null;
    private static array $cachedSessionVersion = [];

    public static function clearCache(): void {
        self::$cachedRole = null;
        self::$cachedSessionVersion = [];
    }

    /**
     * Cari root proyek utama dengan menelusuri direktori induk.
     * Root proyek utama ditandai oleh components/bootstrap.php + data/default.json.
     */
    public static function mainProjectRoot(): ?string {
        $dir = Config::getAppDir();

        for ($i = 0; $i < self::MAX_DEPTH; $i++) {
            $parent = dirname($dir);
            if ($parent === $dir || $parent === '' || $parent === '/') {
                break;
            }
            $dir = $parent;

            if (
                is_file($dir . '/components/bootstrap.php')
                && (is_file($dir . '/data.json') || is_file($dir . '/default.json'))
            ) {
                return $dir;
            }
        }

        return null;
    }

    /**
     * Apakah proteksi diaktifkan? Dapat dimatikan lewat
     * `app.master_requires_admin` = false pada storage_secure/default.json.
     */
    public static function enabled(): bool {
        return (bool)Config::get('app.master_requires_admin', true);
    }

    /**
     * Baca konfigurasi proyek utama. `data.json` lokal bisa berupa pointer S3,
     * sehingga pembacaan harus lewat store proyek utama agar nilai asli
     * (termasuk `session_version`) yang dipakai.
     */
    private static function readMainConfig(string $root, string $file): ?array {
        $path = $root . '/' . $file;
        if (!is_readable($path)) {
            return null;
        }

        if ($file === 'data.json' && is_file($root . '/store.php')) {
            if (!function_exists('store_read_json')) {
                require_once $root . '/store.php';
            }
            if (function_exists('store_read_json')) {
                $data = @store_read_json($path);
                if (is_array($data)) {
                    return $data;
                }
            }
        }

        $data = json_decode((string)file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }

    /**
     * Baca `session_version` dari konfigurasi proyek utama (data.json, fallback default.json).
     */
    public static function expectedSessionVersion(string $root): int {
        if (isset(self::$cachedSessionVersion[$root])) {
            return self::$cachedSessionVersion[$root];
        }

        foreach (['data.json', 'default.json'] as $file) {
            $data = self::readMainConfig($root, $file);
            if (is_array($data) && isset($data['session_version'])) {
                $ver = max(1, (int)$data['session_version']);
                self::$cachedSessionVersion[$root] = $ver;
                return $ver;
            }
        }

        self::$cachedSessionVersion[$root] = 1;
        return 1;
    }

    /**
     * Kembalikan role sesi saat ini: 'admin', 'mentoring_ikhwan', 'mentoring_akhwat', atau ''.
     */
    public static function role(): string {
        if (self::$cachedRole !== null) {
            return self::$cachedRole;
        }

        if (!self::enabled()) {
            return self::$cachedRole = 'admin';
        }

        self::startSession();

        if (empty($_SESSION['admin_logged_in'])) {
            return self::$cachedRole = '';
        }

        $role = (string)($_SESSION['role'] ?? 'admin');
        if (!in_array($role, ['admin', 'mentoring_ikhwan', 'mentoring_akhwat'], true)) {
            return self::$cachedRole = '';
        }

        $root = self::mainProjectRoot();
        if ($root === null) {
            return self::$cachedRole = '';
        }

        $sessionVersion = (int)($_SESSION['session_version'] ?? 0);
        if ($sessionVersion !== self::expectedSessionVersion($root)) {
            return self::$cachedRole = '';
        }

        return self::$cachedRole = $role;
    }

    /**
     * Apakah permintaan saat ini berasal dari akun yang sah mengakses data master
     * (admin penuh, pengelola ikhwan, atau pengelola akhwat).
     */
    public static function isAdmin(): bool {
        return in_array(self::role(), ['admin', 'mentoring_ikhwan', 'mentoring_akhwat'], true);
    }

    /**
     * Apakah permintaan saat ini berasal dari admin penuh (bukan role ikhwan/akhwat).
     */
    public static function isSuperAdmin(): bool {
        return self::role() === 'admin';
    }

    /**
     * Gender yang diizinkan untuk role saat ini ('Laki-laki' / 'Perempuan'),
     * atau null jika bebas (admin penuh).
     */
    public static function allowedGender(): ?string {
        return match (self::role()) {
            'mentoring_ikhwan' => 'Laki-laki',
            'mentoring_akhwat' => 'Perempuan',
            default => null,
        };
    }

    /**
     * Label gender untuk UI/laporan ('Ikhwan' / 'Akhwat'), atau null jika admin penuh.
     */
    public static function allowedGenderLabel(): ?string {
        return match (self::role()) {
            'mentoring_ikhwan' => 'Ikhwan',
            'mentoring_akhwat' => 'Akhwat',
            default => null,
        };
    }

    /**
     * Scope ekspor Excel yang diizinkan ('ikhwan' / 'akhwat'), atau null jika admin penuh.
     */
    public static function allowedExportScope(): ?string {
        return match (self::role()) {
            'mentoring_ikhwan' => 'ikhwan',
            'mentoring_akhwat' => 'akhwat',
            default => null,
        };
    }

    /**
     * Cek apakah gender tertentu boleh diakses oleh role saat ini.
     */
    public static function canAccessGender(?string $gender): bool {
        $allowed = self::allowedGender();
        if ($allowed === null) {
            return true;
        }
        return trim((string)$gender) === $allowed;
    }

    /**
     * Cek apakah satu record (mentor/tim/mentee/registrant) boleh diakses role saat ini.
     */
    public static function canAccessRecord(array $master, string $type, array $record): bool {
        $allowed = self::allowedGender();
        if ($allowed === null) {
            return true;
        }

        if ($type === 'tim' || $type === 'team') {
            $mentorId = (string)($record['mentor_id'] ?? '');
            foreach ($master['mentors'] ?? [] as $mentor) {
                if ((string)($mentor['id'] ?? '') === $mentorId) {
                    return self::canAccessGender((string)($mentor['gender'] ?? ''));
                }
            }
            $teamId = (string)($record['id'] ?? '');
            foreach ($master['mentees'] ?? [] as $mentee) {
                if ((string)($mentee['tim_id'] ?? '') === $teamId) {
                    return self::canAccessGender((string)($mentee['gender'] ?? ''));
                }
            }
            return false;
        }

        return self::canAccessGender((string)($record['gender'] ?? ''));
    }

    /**
     * Saring seluruh koleksi data master sesuai gender role saat ini.
     */
    public static function filterMasterData(array $master): array {
        $allowed = self::allowedGender();
        if ($allowed === null) {
            return $master;
        }

        $filterByGender = static fn(array $rows): array => array_values(array_filter(
            $rows,
            static fn($row): bool => is_array($row) && trim((string)($row['gender'] ?? '')) === $allowed
        ));

        $mentors = $filterByGender($master['mentors'] ?? []);
        $mentees = $filterByGender($master['mentees'] ?? []);
        $archivedMentors = $filterByGender($master['archived_mentors'] ?? []);
        $archivedMentees = $filterByGender($master['archived_mentees'] ?? []);
        $registrants = $filterByGender($master['registrants'] ?? []);

        $allowedMentorIds = [];
        foreach ($mentors as $m) {
            $allowedMentorIds[(string)($m['id'] ?? '')] = true;
        }
        $allowedTeamIdsFromMentees = [];
        foreach ($mentees as $me) {
            $tid = (string)($me['tim_id'] ?? '');
            if ($tid !== '') {
                $allowedTeamIdsFromMentees[$tid] = true;
            }
        }

        $teams = array_values(array_filter(
            $master['teams'] ?? [],
            static function ($team) use ($allowedMentorIds, $allowedTeamIdsFromMentees): bool {
                if (!is_array($team)) {
                    return false;
                }
                $mentorId = (string)($team['mentor_id'] ?? '');
                if ($mentorId !== '' && isset($allowedMentorIds[$mentorId])) {
                    return true;
                }
                $teamId = (string)($team['id'] ?? '');
                return $teamId !== '' && isset($allowedTeamIdsFromMentees[$teamId]);
            }
        ));

        $master['mentors'] = $mentors;
        $master['teams'] = $teams;
        $master['mentees'] = $mentees;
        $master['archived_mentors'] = $archivedMentors;
        $master['archived_mentees'] = $archivedMentees;
        $master['registrants'] = $registrants;

        return $master;
    }

    /**
     * Hentikan eksekusi halaman bila bukan admin penuh (untuk fitur sensitif seperti Backup & Rollback).
     */
    public static function guardSuperAdmin(): void {
        self::guard();
        if (self::isSuperAdmin()) {
            return;
        }

        $appBase = \mentoring_base_path(Config::getAppDir());
        $masterUrl = rtrim($appBase, '/') . '/master/';
        \ukmi_respond_error(403, false, [
            'headline' => 'Fitur ini khusus Admin penuh',
            'message' => 'Akses Ditolak — Khusus Admin Penuh (403)',
            'subdesc' => 'Fitur Backup Sistem dan Pemulihan / Rollback mempengaruhi seluruh data Ikhwan dan Akhwat, sehingga hanya dapat diakses oleh akun Admin penuh.',
            'actions' => [
                ['label' => '← Kembali ke Data Master', 'href' => $masterUrl, 'style' => 'primary'],
            ],
        ]);
    }

    /**
     * Hentikan eksekusi halaman bila bukan admin (HTTP 403 + tautan login).
     */
    public static function guard(): void {
        if (self::isAdmin()) {
            return;
        }

        $loginUrl = '/login';
        $appRoot = \mentoring_base_path(Config::getAppDir());
        \ukmi_respond_error(403, false, [
            'headline' => 'Halaman ini khusus admin',
            'message' => 'Akses Ditolak — Data Master Mentoring (403)',
            'subdesc' => 'Anda belum login sebagai admin proyek utama, atau sesi Anda sudah berakhir. Silakan login terlebih dahulu di halaman admin proyek utama, lalu buka kembali halaman ini.',
            'actions' => [
                ['label' => 'Login Admin', 'href' => $loginUrl, 'style' => 'primary'],
                ['label' => '← Kembali ke Form Pelaporan', 'href' => $appRoot, 'style' => 'secondary'],
            ],
        ]);
    }

    private static function startSession(): void {
        if (session_status() !== PHP_SESSION_ACTIVE && !headers_sent()) {
            session_start();
        }
    }

    public static function csrfToken(): string {
        self::startSession();
        if (empty($_SESSION['admin_csrf_token']) || !is_string($_SESSION['admin_csrf_token'])) {
            $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['admin_csrf_token'];
    }

    public static function csrfField(): string {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::csrfToken(), ENT_QUOTES) . '">';
    }

    public static function verifyCsrfToken(?string $token = null): bool {
        if (!self::enabled()) {
            return true;
        }
        self::startSession();
        $expected = $_SESSION['admin_csrf_token'] ?? '';
        if (!is_string($expected) || $expected === '') {
            return false;
        }
        $provided = $token ?? ($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!is_string($provided) || $provided === '') {
            return false;
        }
        return hash_equals($expected, $provided);
    }
}
