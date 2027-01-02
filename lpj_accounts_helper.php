<?php
/**
 * lpj_accounts_helper.php — Manajemen akun & parameter lingkup (scope) Tool LPJ.
 *
 * Disimpan di `lpj_accounts.json` dengan file locking & atomic write.
 * Setiap akun memiliki parameter scope:
 * - jenis: mubes | progja | muker | sei
 * - divisi: mis. MAI, Syiar, Kaderisasi, dll.
 * - gender: ikhwan | akhwat | semua
 * - periode: mis. 2025-2026
 */

if (PHP_SAPI !== 'cli' && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    require_once __DIR__ . '/security_helper.php';
    ukmi_respond_error(403, false, [
        'headline' => 'Akses Ditolak',
        'message' => 'File helper ini tidak dapat diakses langsung.',
    ]);
}

function lpj_accounts_file_path(): string
{
    return __DIR__ . '/lpj_accounts.json';
}

function lpj_allowed_jenis(): array
{
    return [
        'mubes' => 'MUBES (Musyawarah Besar)',
        'progja' => 'Progja (Program Kerja)',
        'muker' => 'MUKER (Musyawarah Kerja)',
        'sei' => 'SEI (Seksi Kepanitiaan)',
    ];
}

function lpj_allowed_gender(): array
{
    return [
        'ikhwan' => 'Ikhwan',
        'akhwat' => 'Akhwat',
        'semua' => 'Ikhwan & Akhwat',
    ];
}

function lpj_normalize_scope(array $raw): array
{
    $allowedJenis = array_keys(lpj_allowed_jenis());
    $allowedGender = array_keys(lpj_allowed_gender());

    $jenis = strtolower(trim((string) ($raw['jenis'] ?? 'mubes')));
    if (!in_array($jenis, $allowedJenis, true)) {
        $jenis = 'mubes';
    }

    $divisi = strtoupper(trim((string) ($raw['divisi'] ?? 'MAI')));
    $divisi = preg_replace('/[^A-Z0-9_-]/', '', $divisi) ?: 'MAI';

    $gender = strtolower(trim((string) ($raw['gender'] ?? 'ikhwan')));
    if (!in_array($gender, $allowedGender, true)) {
        $gender = 'semua';
    }

    $periode = trim((string) ($raw['periode'] ?? '2025-2026'));
    $periode = preg_replace('/[^0-9A-Za-z._-]/', '-', $periode) ?: '2025-2026';

    return [
        'jenis' => $jenis,
        'divisi' => $divisi,
        'gender' => $gender,
        'periode' => $periode,
    ];
}

function lpj_scope_key(array $scope): string
{
    $s = lpj_normalize_scope($scope);
    return strtolower($s['jenis'] . '_' . $s['divisi'] . '_' . $s['gender'] . '_' . $s['periode']);
}

function lpj_document_key(array $scope): string
{
    $s = lpj_normalize_scope($scope);
    return strtolower($s['jenis'] . '_' . $s['divisi'] . '_' . $s['periode']);
}

function lpj_scope_label(array $scope): string
{
    $s = lpj_normalize_scope($scope);
    $jenisMap = ['mubes' => 'MUBES', 'progja' => 'Progja', 'muker' => 'MUKER', 'sei' => 'SEI'];
    $genderMap = ['ikhwan' => 'Ikhwan', 'akhwat' => 'Akhwat', 'semua' => 'Ikhwan & Akhwat'];
    return ($jenisMap[$s['jenis']] ?? strtoupper($s['jenis']))
        . ' • Divisi ' . $s['divisi']
        . ' • ' . ($genderMap[$s['gender']] ?? ucfirst($s['gender']))
        . ' • ' . $s['periode'];
}

function lpj_accounts_load(): array
{
    $path = lpj_accounts_file_path();
    if (!is_file($path)) {
        return ['version' => 1, 'accounts' => []];
    }
    $fp = @fopen($path, 'rb');
    if (!$fp) {
        return ['version' => 1, 'accounts' => []];
    }
    @flock($fp, LOCK_SH);
    $raw = stream_get_contents($fp);
    @flock($fp, LOCK_UN);
    @fclose($fp);

    $data = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($data)) {
        return ['version' => 1, 'accounts' => []];
    }
    if (!isset($data['accounts']) || !is_array($data['accounts'])) {
        $data['accounts'] = [];
    }
    $data['version'] = (int) ($data['version'] ?? 1);
    return $data;
}

function lpj_accounts_save(array $data): bool
{
    $path = lpj_accounts_file_path();
    $lockPath = $path . '.lock';
    $lockFp = @fopen($lockPath, 'c');
    if ($lockFp) {
        @flock($lockFp, LOCK_EX);
    }

    $data['version'] = 1;
    $data['accounts'] = array_values(is_array($data['accounts'] ?? null) ? $data['accounts'] : []);
    $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ok = false;
    if ($json !== false) {
        $tmp = $path . '.tmp.' . getmypid() . '.' . mt_rand(1000, 9999);
        if (@file_put_contents($tmp, $json . "\n", LOCK_EX) !== false) {
            @chmod($tmp, 0640);
            $ok = @rename($tmp, $path);
            if (!$ok) {
                @unlink($tmp);
            }
        }
    }

    if ($lockFp) {
        @flock($lockFp, LOCK_UN);
        @fclose($lockFp);
    }
    return $ok;
}

function lpj_account_find_by_username(string $username): ?array
{
    $u = strtolower(trim($username));
    if ($u === '') {
        return null;
    }
    $data = lpj_accounts_load();
    foreach ($data['accounts'] as $acc) {
        if (!is_array($acc)) {
            continue;
        }
        if (strtolower(trim((string) ($acc['username'] ?? ''))) === $u) {
            return $acc;
        }
    }
    return null;
}

function lpj_account_upsert(array $input, ?string $existingId = null): array
{
    $username = strtolower(trim((string) ($input['username'] ?? '')));
    if ($username === '' || !preg_match('/^[a-z0-9._-]{3,40}$/', $username)) {
        return ['ok' => false, 'error' => 'Username harus 3–40 karakter (huruf kecil, angka, titik, garis bawah, atau strip).'];
    }

    $displayName = trim((string) ($input['display_name'] ?? ''));
    if ($displayName === '') {
        $displayName = $username;
    }

    $password = (string) ($input['password'] ?? '');
    $active = !isset($input['active']) || !empty($input['active']);
    $scope = lpj_normalize_scope(is_array($input['scope'] ?? null) ? $input['scope'] : []);

    $data = lpj_accounts_load();
    $accounts = $data['accounts'];
    $targetIdx = null;

    foreach ($accounts as $i => $acc) {
        if (!is_array($acc)) {
            continue;
        }
        $accId = (string) ($acc['id'] ?? '');
        $accUser = strtolower(trim((string) ($acc['username'] ?? '')));
        if ($existingId !== null && $existingId !== '' && $accId === $existingId) {
            $targetIdx = $i;
        } elseif ($accUser === $username && ($existingId === null || $existingId === '' || $accId !== $existingId)) {
            return ['ok' => false, 'error' => 'Username "' . $username . '" sudah digunakan.'];
        }
    }

    $now = gmdate('c');
    if ($targetIdx === null) {
        if (strlen($password) < 6) {
            return ['ok' => false, 'error' => 'Kata sandi wajib minimal 6 karakter untuk akun baru.'];
        }
        $record = [
            'id' => 'lpj_' . bin2hex(random_bytes(6)),
            'username' => $username,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'display_name' => $displayName,
            'active' => $active,
            'scope' => $scope,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $accounts[] = $record;
    } else {
        $record = $accounts[$targetIdx];
        $record['username'] = $username;
        $record['display_name'] = $displayName;
        $record['active'] = $active;
        $record['scope'] = $scope;
        $record['updated_at'] = $now;
        if ($password !== '') {
            if (strlen($password) < 6) {
                return ['ok' => false, 'error' => 'Kata sandi baru minimal 6 karakter.'];
            }
            $record['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }
        $accounts[$targetIdx] = $record;
    }

    $data['accounts'] = $accounts;
    if (!lpj_accounts_save($data)) {
        return ['ok' => false, 'error' => 'Gagal menyimpan data akun LPJ ke server.'];
    }

    $safe = $record;
    unset($safe['password_hash']);
    return ['ok' => true, 'account' => $safe];
}

function lpj_account_delete(string $id): bool
{
    $id = trim($id);
    if ($id === '') {
        return false;
    }
    $data = lpj_accounts_load();
    $before = count($data['accounts']);
    $data['accounts'] = array_values(array_filter($data['accounts'], static function ($acc) use ($id) {
        return is_array($acc) && (string) ($acc['id'] ?? '') !== $id;
    }));
    if (count($data['accounts']) === $before) {
        return false;
    }
    return lpj_accounts_save($data);
}

function lpj_account_authenticate(string $username, string $password): ?array
{
    $acc = lpj_account_find_by_username($username);
    if ($acc === null || empty($acc['active'])) {
        return null;
    }
    $hash = (string) ($acc['password_hash'] ?? '');
    if ($hash === '' || !password_verify($password, $hash)) {
        return null;
    }
    $acc['scope'] = lpj_normalize_scope(is_array($acc['scope'] ?? null) ? $acc['scope'] : []);
    unset($acc['password_hash']);
    return $acc;
}
