<?php
/**
 * api.php — Endpoint AJAX untuk Data Tim, Mentee, dan Master Data
 */

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

use Mentoring\MasterData;
use Mentoring\Biometric;
use Mentoring\Config;
use Mentoring\AdminAuth;
use Mentoring\BotQueue;
use Mentoring\Watobot;

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

if (($_GET['action'] ?? '') === 'storage_status') {
    if (!class_exists('\\Terpadu\\DataGateway', false)) {
        require_once dirname(__DIR__, 2) . '/data-gateway.php';
    }
    $status = \Terpadu\DataGateway::getBlompStatus();
    echo json_encode([
        'ok' => true,
        'address_banned' => ($status !== null && ($status['status'] ?? '') === 'address-banned'),
        'status' => $status,
    ]);
    exit;
}

Biometric::startSession();

$action = (string)($_GET['action'] ?? '');
if ($action === '' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string)($_POST['action'] ?? '');
    if ($action === '') {
        $rawBody = (string)file_get_contents('php://input');
        if ($rawBody !== '') {
            $decodedBody = json_decode($rawBody, true);
            if (is_array($decodedBody) && isset($decodedBody['action'])) {
                $action = (string)$decodedBody['action'];
            }
        }
    }
}

if (ukmi_is_browser_document_request()) {
    ob_start();
    register_shutdown_function(static function (): void {
        $code = http_response_code();
        if (!is_int($code) || $code < 400) {
            if (ob_get_level() > 0) {
                ob_end_flush();
            }
            return;
        }
        $raw = ob_get_level() > 0 ? (string) ob_get_clean() : '';
        $decoded = json_decode($raw, true);
        $msg = is_array($decoded) ? (string) ($decoded['message'] ?? $decoded['error'] ?? '') : '';
        if ($msg === '') {
            $msg = 'Permintaan API tidak dapat diproses.';
        }
        if (!headers_sent()) {
            header('Content-Type: text/html; charset=utf-8');
        }
        $errorPage = dirname(__DIR__, 3) . '/error.php';
        if (is_file($errorPage)) {
            $GLOBALS['UKMI_ERROR_OPTIONS'] = [
                'status' => $code,
                'headline' => 'Endpoint API Mentoring',
                'message' => $msg . ' (' . $code . ')',
                'subdesc' => 'Endpoint ini adalah API internal modul Mentoring Agama Islam dan tidak dirancang untuk dibuka langsung di browser.',
                'actions' => [
                    ['label' => '← Buka Modul Mentoring', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary'],
                ],
            ];
            require $errorPage;
        }
    });
}

switch ($action) {
    case 'get_teams':
        $teams = MasterData::getTeamsForForm();
        echo json_encode(['success' => true, 'data' => $teams]);
        break;

    case 'master_health':
        $snapshot = MasterData::loadSnapshot(true);
        if (empty($snapshot['ok'])) {
            http_response_code(503);
            echo json_encode([
                'ok' => false,
                'error' => (string)($snapshot['reason'] ?? 'Data master tidak dapat dimuat.'),
            ], JSON_UNESCAPED_UNICODE);
            break;
        }
        echo json_encode([
            'ok' => true,
            'source' => (string)($snapshot['source'] ?? 'unknown'),
            'revision' => (string)($snapshot['revision'] ?? ''),
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'get_team_members':
        $teamId = $_GET['team_id'] ?? '';
        $teams = MasterData::getTeamsForForm();
        $target = null;
        foreach ($teams as $t) {
            if ($t['id'] === $teamId) {
                $target = $t;
                break;
            }
        }
        if ($target) {
            echo json_encode(['success' => true, 'data' => $target]);
        } else {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Tim tidak ditemukan']);
        }
        break;

    case 'biometric_identities': {
        // Proyeksi minimal untuk modal verifikasi: tanpa data pribadi mentee/mentor.
        $snapshot = MasterData::loadSnapshot();
        if (empty($snapshot['ok'])) {
            error_log('biometric_identities gagal memuat master: ' . (string)($snapshot['reason'] ?? 'unknown'));
            http_response_code(503);
            echo json_encode([
                'success' => false,
                'message' => 'Gagal memuat data identitas dari penyimpanan. Silakan muat ulang halaman.',
            ]);
            break;
        }
        $master = $snapshot['data'];
        $list = [];
        foreach ($master['mentors'] ?? [] as $m) {
            $bio = (array)($m['biometric'] ?? []);
            $list[] = [
                'entity_type' => 'mentor',
                'entity_id' => (string)($m['id'] ?? ''),
                'entity_name' => (string)($m['nama_lengkap'] ?? ''),
                'role' => 'Mentor',
                'enrolled' => !empty($bio['enrolled']),
                'method' => $bio['method'] ?? null,
            ];
        }
        foreach ($master['mentees'] ?? [] as $m) {
            if (empty($m['delegate_for'])) {
                continue;
            }
            $bio = (array)($m['biometric'] ?? []);
            $list[] = [
                'entity_type' => 'mentee',
                'entity_id' => (string)($m['id'] ?? ''),
                'entity_name' => (string)($m['nama_lengkap'] ?? ''),
                'role' => 'Mentee Perwakilan',
                'enrolled' => !empty($bio['enrolled']),
                'method' => $bio['method'] ?? null,
            ];
        }
        echo json_encode(['success' => true, 'data' => $list]);
        break;
    }

    // --- Biometrik ---
    case 'biometric_status': {
        $entityType = (string)($_GET['entity_type'] ?? '');
        $entityId = (string)($_GET['entity_id'] ?? '');
        if (!in_array($entityType, Biometric::ENTITY_TYPES, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Jenis entitas tidak valid']);
            break;
        }
        echo json_encode(['success' => true, 'data' => Biometric::enrollmentStatus($entityType, $entityId)]);
        break;
    }

    case 'biometric_challenge': {
        $challenge = Biometric::generateChallenge();
        echo json_encode(['success' => true, 'challenge' => $challenge]);
        break;
    }

    case 'biometric_register': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }
        $input = json_decode(file_get_contents('php://input'), true);
        $entityType = (string)($input['entity_type'] ?? '');
        $entityId = (string)($input['entity_id'] ?? '');
        $method = (string)($input['method'] ?? '');
        if (($entityType === '' || $entityId === '') && !empty($input['credential_id'])) {
            $matched = Biometric::findEntityByCredentialId((string)$input['credential_id']);
            if ($matched !== null) {
                $entityType = $matched['entity_type'];
                $entityId = $matched['entity_id'];
            }
        }
        if (!in_array($entityType, Biometric::ENTITY_TYPES, true) || !in_array($method, Biometric::METHODS, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Parameter tidak valid']);
            break;
        }
        // Pendaftaran hanya boleh lewat link setup sekali pakai yang valid.
        $setupToken = Biometric::validateSetupToken((string)($input['token'] ?? ''));
        if ($setupToken === null
            || (string)($setupToken['entity_type'] ?? '') !== $entityType
            || (string)($setupToken['entity_id'] ?? '') !== $entityId) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Link pendaftaran tidak valid atau sudah kedaluwarsa']);
            break;
        }
        if ($method === 'webauthn') {
            if (!Biometric::consumeChallenge((string)($input['challenge'] ?? ''))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Challenge tidak valid atau kedaluwarsa']);
                break;
            }
            $pem = null;
            if (!empty($input['public_key_spki'])) {
                $pem = Biometric::pemFromSpki((string)$input['public_key_spki']);
            }
            if ($pem === null && !empty($input['public_key_x']) && !empty($input['public_key_y'])) {
                $pem = Biometric::pemFromCoordinates(
                    (string)$input['public_key_x'],
                    (string)$input['public_key_y']
                );
            }
            if ($pem === null && !empty($input['rsa_n']) && !empty($input['rsa_e'])) {
                $pem = Biometric::pemFromRsaModExp(
                    (string)$input['rsa_n'],
                    (string)$input['rsa_e']
                );
            }
            if ($pem === null && !empty($input['okp_x'])) {
                $pem = Biometric::pemFromEd25519((string)$input['okp_x']);
            }
            if ($pem === null && !empty($input['authenticator_data'])) {
                $pem = Biometric::pemFromAuthData((string)$input['authenticator_data']);
            }
            if ($pem === null && !empty($input['attestation_object'])) {
                $pem = Biometric::pemFromAttestationObject((string)$input['attestation_object']);
            }
            if ($pem === null) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Public key biometrik tidak valid']);
                break;
            }
            $credId = trim((string)($input['credential_id'] ?? '')) ?: null;
            $ok = Biometric::setEnrolled($entityType, $entityId, 'webauthn', $credId, $pem);
        } else {
            $pattern = (string)($input['pattern'] ?? '');
            if (strlen($pattern) < 3) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Pola minimal 3 titik']);
                break;
            }
            $ok = Biometric::setEnrolled($entityType, $entityId, 'pattern', null, null, Biometric::hashPattern($pattern));
        }
        echo json_encode(['success' => (bool)$ok, 'message' => $ok ? 'Berhasil didaftarkan' : 'Gagal menyimpan']);
        break;
    }

    case 'biometric_authenticate': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }
        $input = json_decode(file_get_contents('php://input'), true);
        $entityType = (string)($input['entity_type'] ?? '');
        $entityId = (string)($input['entity_id'] ?? '');
        $method = (string)($input['method'] ?? '');
        if (($entityType === '' || $entityId === '') && !empty($input['credential_id'])) {
            $matched = Biometric::findEntityByCredentialId((string)$input['credential_id']);
            if ($matched !== null) {
                $entityType = $matched['entity_type'];
                $entityId = $matched['entity_id'];
            }
        }
        if (!in_array($entityType, Biometric::ENTITY_TYPES, true) || !in_array($method, Biometric::METHODS, true)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Parameter tidak valid']);
            break;
        }
        $clientIp = (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
        $rateLimit = Biometric::checkRateLimit($entityType, $entityId, $clientIp);
        if (!$rateLimit['allowed']) {
            http_response_code(429);
            echo json_encode([
                'success' => false,
                'message' => 'Terlalu banyak percobaan gagal. Coba lagi dalam ' . ceil($rateLimit['retry_after'] / 60) . ' menit.',
            ]);
            break;
        }
        $ok = false;
        if ($method === 'webauthn') {
            if (!Biometric::consumeChallenge((string)($input['challenge'] ?? ''))) {
                http_response_code(400);
                echo json_encode(['success' => false, 'message' => 'Challenge tidak valid atau kedaluwarsa']);
                break;
            }
            $baseParsed = parse_url((string)Config::get('app.base_url', ''));
            if (is_array($baseParsed) && !empty($baseParsed['scheme']) && !empty($baseParsed['host'])) {
                $origin = $baseParsed['scheme'] . '://' . $baseParsed['host']
                    . (isset($baseParsed['port']) ? ':' . $baseParsed['port'] : '');
            } else {
                $origin = mentoring_request_origin();
            }
            $ok = Biometric::verifyWebauthnAssertion(
                $entityType,
                $entityId,
                (string)($input['challenge'] ?? ''),
                (string)($input['authenticator_data'] ?? ''),
                (string)($input['client_data_json'] ?? ''),
                (string)($input['signature'] ?? ''),
                $origin
            );
        } else {
            $ok = Biometric::verifyPattern($entityType, $entityId, (string)($input['pattern'] ?? ''));
        }
        Biometric::recordAuthAttempt($entityType, $entityId, $clientIp, $ok);

        if ($ok) {
            $teamId = (string)($input['team_id'] ?? '');
            Biometric::storeVerified($entityType, $entityId, $teamId);
            $entity = Biometric::findEntity($entityType, $entityId) ?? [];
            $offlineToken = Biometric::createOfflineToken($entityType, $entityId, $teamId);
            Biometric::setDeviceCookie($offlineToken);
            $allowedTeamIds = Biometric::getAllowedTeamIds($entityType, $entityId);
            echo json_encode([
                'success' => true,
                'message' => 'Verifikasi lulus',
                'data' => [
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'entity_name' => (string)($entity['nama_lengkap'] ?? ''),
                    'role' => $entityType === 'mentor' ? 'Mentor' : 'Mentee Perwakilan',
                    'allowed_team_ids' => $allowedTeamIds,
                ],
            ]);
            break;
        }

        echo json_encode(['success' => false, 'message' => 'Verifikasi gagal']);
        break;
    }

    case 'biometric_verify_device': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        $token = Biometric::getDeviceCookie();
        if ($token === '') {
            echo json_encode([
                'success' => false,
                'reason' => 'no_device_cookie',
                'message' => '',
            ]);
            break;
        }

        $verified = Biometric::verifyOfflineToken($token);
        if ($verified === null) {
            Biometric::clearVerified();
            Biometric::clearDeviceCookie();
            echo json_encode([
                'success' => false,
                'reason' => 'invalid_or_reset',
                'message' => 'Biometrik yang terhubung di perangkat ini telah direset atau dihapus. Silakan verifikasi ulang.',
            ]);
            break;
        }

        $entityType = (string)$verified['entity_type'];
        $entityId = (string)$verified['entity_id'];
        $teamId = (string)$verified['team_id'];
        Biometric::storeVerified($entityType, $entityId, $teamId);

        $entity = Biometric::findEntity($entityType, $entityId);
        $entityName = (string)($entity['nama_lengkap'] ?? '');
        $role = $entityType === 'mentor' ? 'Mentor' : 'Perwakilan Mentee';
        $allowedTeamIds = Biometric::getAllowedTeamIds($entityType, $entityId);
        $freshToken = Biometric::createOfflineToken($entityType, $entityId, $teamId);
        Biometric::setDeviceCookie($freshToken);

        echo json_encode([
            'success' => true,
            'data' => [
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'entity_name' => $entityName,
                'role' => $role,
                'allowed_team_ids' => $allowedTeamIds,
            ],
        ]);
        break;
    }

    case 'biometric_logout': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        Biometric::clearVerified();
        Biometric::clearDeviceCookie();
        echo json_encode(['success' => true]);
        break;
    }

    case 'team_verifiers': {
        $teamId = (string)($_GET['team_id'] ?? '');
        echo json_encode(['success' => true, 'data' => Biometric::getVerifiersForTeam($teamId)]);
        break;
    }

    // --- Antrean Bot WhatsApp (khusus admin) ---
    case 'bot_status': {
        if (!AdminAuth::isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }
        $allowedChannels = AdminAuth::isSuperAdmin()
            ? ['ikhwan', 'akhwat']
            : [(AdminAuth::allowedExportScope() === 'akhwat' ? 'akhwat' : 'ikhwan')];

        $channelsData = [];
        foreach ($allowedChannels as $ch) {
            $cfg = Watobot::channelConfig($ch);
            $chItems = BotQueue::items($ch);
            $channelsData[$ch] = [
                'channel' => $ch,
                'label' => $cfg['label'],
                'enabled' => $cfg['enabled'],
                'has_api_key' => $cfg['api_key'] !== '',
                'group_id' => $cfg['group_id'],
                'state' => BotQueue::state($ch),
                'pending_count' => count($chItems),
            ];
        }

        $primaryCh = $allowedChannels[0];
        echo json_encode([
            'success' => true,
            'data' => [
                'allowed_channels' => $allowedChannels,
                'channels' => $channelsData,
                'state' => $channelsData[$primaryCh]['state'],
                'pending_count' => array_sum(array_column($channelsData, 'pending_count')),
            ],
        ]);
        break;
    }

    case 'bot_save_api': {
        if (!AdminAuth::isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        $allowedChannels = AdminAuth::isSuperAdmin()
            ? ['ikhwan', 'akhwat']
            : [(AdminAuth::allowedExportScope() === 'akhwat' ? 'akhwat' : 'ikhwan')];

        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        if (!AdminAuth::verifyCsrfToken(isset($input['_csrf']) ? (string)$input['_csrf'] : null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid. Muat ulang halaman lalu coba lagi.']);
            break;
        }

        $requestedChannel = trim((string)($input['channel'] ?? $allowedChannels[0]));
        $channel = Watobot::normalizeChannel($requestedChannel);
        if (!in_array($channel, $allowedChannels, true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Anda tidak memiliki akses untuk mengubah bot ' . Watobot::channelLabel($channel)]);
            break;
        }

        $apiKey = trim((string)($input['api_key'] ?? ''));
        $groupIdProvided = array_key_exists('group_id', $input);
        $groupId = $groupIdProvided ? trim((string)$input['group_id']) : null;
        $currentCfg = Watobot::channelConfig($channel);

        if ($apiKey === '' && (!$groupIdProvided || $groupId === '')) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Isi API key baru atau ID grup WhatsApp terlebih dahulu']);
            break;
        }

        $effectiveApiKey = $apiKey !== '' ? $apiKey : $currentCfg['api_key'];
        $effectiveGroupId = $groupIdProvided && $groupId !== '' ? $groupId : $currentCfg['group_id'];

        // Uji kunci baru terhadap antrean channel terkait SEBELUM menimpa kunci lama.
        $pendingBefore = BotQueue::pendingCount($channel);
        $results = ($apiKey !== '' && $pendingBefore > 0 && $currentCfg['enabled'] && $effectiveGroupId !== '')
            ? BotQueue::processDue(10, true, ['api_key' => $effectiveApiKey, 'group_id' => $effectiveGroupId], $channel)
            : [];
        $tested = $results !== [];
        $sent = count(array_filter($results, static fn(array $r): bool => !empty($r['success'])));
        $failed = count($results) - $sent;
        $stateAfterTest = BotQueue::state($channel);

        $allRejected = $tested && $sent === 0 && $results !== []
            && count(array_filter($results, static fn(array $r): bool => empty($r['api_invalid']))) === 0;

        if ($allRejected) {
            $httpCode = (int)($stateAfterTest['last_http_code'] ?? 0);
            $reason = (string)($stateAfterTest['last_error'] ?? 'API key ditolak');
            BotQueue::markApiInvalid(
                'Kunci baru ditolak; kunci lama dipertahankan. ' . $reason,
                $httpCode,
                $channel
            );
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'API key baru ditolak oleh server. Kunci lama tetap dipakai — periksa kembali kunci Anda lalu coba lagi.',
                'data' => [
                    'channel' => $channel,
                    'key_rejected' => true,
                    'sent' => 0,
                    'failed' => $failed,
                    'pending_count' => BotQueue::pendingCount($channel),
                    'state' => BotQueue::state($channel),
                    'results' => $results,
                ],
            ]);
            break;
        }

        $savedOk = true;
        if ($apiKey !== '') {
            $savedOk = $savedOk && Config::set('watobot.channels.' . $channel . '.api_key', $apiKey);
            if ($channel === 'ikhwan') {
                $savedOk = $savedOk && Config::set('watobot.api_key', $apiKey);
            }
        }
        if ($groupIdProvided && $groupId !== '') {
            $savedOk = $savedOk && Config::set('watobot.channels.' . $channel . '.group_id', $groupId);
            if ($channel === 'ikhwan') {
                $savedOk = $savedOk && Config::set('watobot.group_id', $groupId);
            }
        }

        if (!$savedOk) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan konfigurasi. File default.json tidak dapat ditulis.']);
            break;
        }

        $label = Watobot::channelLabel($channel);
        if ($apiKey !== '') {
            if ($sent > 0 || !$tested) {
                BotQueue::markApiOk($channel);
            } else {
                $lastResult = $results[count($results) - 1];
                BotQueue::markKeyUnverified(
                    (string)($lastResult['message'] ?? 'API bot tidak dapat dihubungi'),
                    (int)($lastResult['http_code'] ?? 0),
                    $channel
                );
            }
        }

        if ($apiKey === '') {
            $message = "ID grup WhatsApp bot {$label} berhasil disimpan.";
        } elseif (!$tested) {
            $message = "Pengaturan bot {$label} disimpan. Belum ada pesan di antrean untuk menguji kunci ini.";
        } elseif ($sent > 0 && $failed === 0) {
            $message = "Pengaturan bot {$label} disimpan. {$sent} pesan berhasil dikirim.";
        } elseif ($sent > 0) {
            $message = "Pengaturan bot {$label} disimpan. {$sent} pesan terkirim, {$failed} pesan masih menunggu percobaan ulang.";
        } else {
            $message = "Pengaturan bot {$label} disimpan, tetapi API belum dapat dihubungi saat ini. Antrean akan dicoba ulang otomatis.";
        }

        echo json_encode([
            'success' => true,
            'message' => $message,
            'data' => [
                'channel' => $channel,
                'sent' => $sent,
                'failed' => $failed,
                'pending_count' => BotQueue::pendingCount($channel),
                'state' => BotQueue::state($channel),
                'results' => $results,
            ],
        ]);
        break;
    }

    case 'bot_toggle': {
        if (!AdminAuth::isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        $allowedChannels = AdminAuth::isSuperAdmin()
            ? ['ikhwan', 'akhwat']
            : [(AdminAuth::allowedExportScope() === 'akhwat' ? 'akhwat' : 'ikhwan')];

        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        if (!AdminAuth::verifyCsrfToken(isset($input['_csrf']) ? (string)$input['_csrf'] : null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid. Muat ulang halaman lalu coba lagi.']);
            break;
        }

        $channel = Watobot::normalizeChannel((string)($input['channel'] ?? $allowedChannels[0]));
        if (!in_array($channel, $allowedChannels, true)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak untuk channel ini']);
            break;
        }

        $enabled = !empty($input['enabled']);
        if (!Watobot::setEnabled($channel, $enabled)) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Gagal menyimpan status bot ke storage_secure/bot_feature_status.json']);
            break;
        }

        $label = Watobot::channelLabel($channel);
        echo json_encode([
            'success' => true,
            'message' => $enabled
                ? "Fitur bot {$label} berhasil diaktifkan."
                : "Fitur bot {$label} berhasil dimatikan.",
            'data' => [
                'channel' => $channel,
                'enabled' => $enabled,
            ],
        ]);
        break;
    }

    case 'bot_process_queue': {
        if (!AdminAuth::isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        $allowedChannels = AdminAuth::isSuperAdmin()
            ? ['ikhwan', 'akhwat']
            : [(AdminAuth::allowedExportScope() === 'akhwat' ? 'akhwat' : 'ikhwan')];

        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        if (!AdminAuth::verifyCsrfToken(isset($input['_csrf']) ? (string)$input['_csrf'] : null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid. Muat ulang halaman lalu coba lagi.']);
            break;
        }
        $requestedChannel = trim((string)($input['channel'] ?? ''));
        $targetChannels = $requestedChannel !== ''
            ? [Watobot::normalizeChannel($requestedChannel)]
            : $allowedChannels;

        $force = array_key_exists('force', $input) ? (bool)$input['force'] : true;
        $limit = max(1, min(10, (int)($input['limit'] ?? 10)));

        $results = [];
        foreach ($targetChannels as $ch) {
            if (!in_array($ch, $allowedChannels, true)) {
                continue;
            }
            if (!Watobot::isEnabled($ch)) {
                continue;
            }
            $results = array_merge($results, BotQueue::processDue($limit, $force, [], $ch));
        }

        $sent = count(array_filter($results, static fn(array $r): bool => !empty($r['success'])));
        $pendingCount = 0;
        foreach ($targetChannels as $ch) {
            if (in_array($ch, $allowedChannels, true)) {
                $pendingCount += BotQueue::pendingCount($ch);
            }
        }

        echo json_encode([
            'success' => true,
            'message' => $results === [] ? 'Tidak ada pesan tertunda.' : "{$sent} pesan berhasil dikirim.",
            'data' => [
                'sent' => $sent,
                'results' => $results,
                'pending_count' => $pendingCount,
                'state' => BotQueue::state($targetChannels[0] ?? 'ikhwan'),
            ],
        ]);
        break;
    }

    case 'bot_dispatch_queued': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }
        $isAuthorized = AdminAuth::isAdmin()
            || Biometric::checkVerified() !== null
            || (Biometric::getDeviceCookie() !== '' && Biometric::verifyOfflineToken(Biometric::getDeviceCookie()) !== null);
        if (!$isAuthorized) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }

        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }

        $reportId = trim((string)($input['report_id'] ?? ''));
        $targetChannel = null;

        if ($reportId !== '') {
            $matched = null;
            foreach (BotQueue::items() as $item) {
                if ((string)($item['report_id'] ?? '') === $reportId) {
                    $matched = $item;
                    break;
                }
            }
            if ($matched === null) {
                echo json_encode([
                    'success' => true,
                    'data' => ['sent' => 0, 'queued' => false],
                ]);
                break;
            }
            $targetChannel = Watobot::normalizeChannel($matched['channel'] ?? 'ikhwan');
        }

        $results = BotQueue::processDue(1, false, [], $targetChannel);
        $sent = count(array_filter($results, static fn(array $r): bool => !empty($r['success'])));

        $respData = ['sent' => $sent];
        if (AdminAuth::isAdmin()) {
            $respData['results'] = $results;
        }
        echo json_encode([
            'success' => true,
            'data' => $respData,
        ]);
        break;
    }

    case 'bot_clear_queue': {
        if (!AdminAuth::isAdmin()) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        $allowedChannels = AdminAuth::isSuperAdmin()
            ? ['ikhwan', 'akhwat']
            : [(AdminAuth::allowedExportScope() === 'akhwat' ? 'akhwat' : 'ikhwan')];

        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        if (!AdminAuth::verifyCsrfToken(isset($input['_csrf']) ? (string)$input['_csrf'] : null)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF tidak valid. Muat ulang halaman lalu coba lagi.']);
            break;
        }

        $itemId = trim((string)($input['id'] ?? ''));
        $removed = 0;

        if ($itemId !== '') {
            $foundItem = null;
            foreach (BotQueue::items() as $item) {
                if ((string)($item['id'] ?? '') === $itemId) {
                    $foundItem = $item;
                    break;
                }
            }
            if ($foundItem === null) {
                http_response_code(404);
                echo json_encode(['success' => false, 'message' => 'Item antrean tidak ditemukan.']);
                break;
            }
            $itemChannel = Watobot::normalizeChannel($foundItem['channel'] ?? 'ikhwan');
            if (!in_array($itemChannel, $allowedChannels, true)) {
                http_response_code(403);
                echo json_encode(['success' => false, 'message' => 'Akses ditolak untuk channel ini']);
                break;
            }
            if (BotQueue::remove($itemId)) {
                $removed = 1;
            }
        } else {
            $requestedChannel = trim((string)($input['channel'] ?? ''));
            if ($requestedChannel !== '') {
                $ch = Watobot::normalizeChannel($requestedChannel);
                if (!in_array($ch, $allowedChannels, true)) {
                    http_response_code(403);
                    echo json_encode(['success' => false, 'message' => 'Akses ditolak untuk channel ini']);
                    break;
                }
                $targetChannels = [$ch];
            } else {
                $targetChannels = $allowedChannels;
            }

            foreach ($targetChannels as $ch) {
                $removed += BotQueue::clear($ch);
            }
        }

        $pendingCount = 0;
        foreach ($allowedChannels as $ch) {
            $pendingCount += BotQueue::pendingCount($ch);
        }

        echo json_encode([
            'success' => true,
            'message' => $removed > 0 ? "{$removed} pesan berhasil dihapus dari antrean." : 'Tidak ada antrean yang dihapus.',
            'data' => [
                'removed' => $removed,
                'pending_count' => $pendingCount,
                'state' => BotQueue::state($allowedChannels[0] ?? 'ikhwan'),
            ],
        ]);
        break;
    }

    case 'post_submit_process': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }
        $isAuthorized = AdminAuth::isAdmin()
            || Biometric::checkVerified() !== null
            || (Biometric::getDeviceCookie() !== '' && Biometric::verifyOfflineToken(Biometric::getDeviceCookie()) !== null);
        if (!$isAuthorized) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak']);
            break;
        }
        $postQueueFile = Config::getSecureDir() . '/post_submit_queue.json';
        $postLockFile = Config::getSecureDir() . '/post_submit_queue.lock';
        $lockFp = @fopen($postLockFile, 'c+');
        if ($lockFp !== false) {
            @flock($lockFp, LOCK_EX);
        }
        $queue = \Mentoring\JsonFile::read($postQueueFile, []);
        if (!is_array($queue) || count($queue) === 0) {
            if ($lockFp !== false) {
                @flock($lockFp, LOCK_UN);
                @fclose($lockFp);
            }
            echo json_encode(['success' => true, 'processed' => 0]);
            break;
        }
        \Mentoring\JsonFile::writeAtomic($postQueueFile, []);
        if ($lockFp !== false) {
            @flock($lockFp, LOCK_UN);
            @fclose($lockFp);
        }

        $s3 = new \Mentoring\S3Client();
        $processed = 0;
        $hasMasterUpdate = false;
        $failedJobs = [];
        foreach ($queue as $job) {
            if (!is_array($job)) continue;
            $jobOk = true;
            if (!empty($job['compat_jpg_path']) && !empty($job['compat_jpg_b64'])) {
                $jpgBin = base64_decode((string)$job['compat_jpg_b64'], true);
                if ($jpgBin !== false && $jpgBin !== '') {
                    if (!$s3->putObject((string)$job['compat_jpg_path'], $jpgBin, 'image/jpeg', false)) {
                        $jobOk = false;
                    }
                }
            }
            if (!empty($job['poster_avif_path']) && !empty($job['poster_avif_b64'])) {
                $avifBin = base64_decode((string)$job['poster_avif_b64'], true);
                if ($avifBin !== false && $avifBin !== '') {
                    if (!$s3->putObject((string)$job['poster_avif_path'], $avifBin, 'image/avif', false)) {
                        $jobOk = false;
                    }
                }
            }
            if (!empty($job['og_meta_path']) && !empty($job['og_meta_json'])) {
                if (!$s3->putObject((string)$job['og_meta_path'], (string)$job['og_meta_json'], 'application/json', false)) {
                    $jobOk = false;
                }
            }
            if (!empty($job['tim_id']) && is_array($job['attendance'] ?? null)) {
                try {
                    MasterData::updateMenteeAttendance((string)$job['tim_id'], $job['attendance'], (string)($job['report_id'] ?? ''));
                    $hasMasterUpdate = true;
                } catch (\Throwable $e) {
                    $jobOk = false;
                }
            }
            if ($jobOk) {
                $processed++;
            } else {
                $attempts = (int)($job['attempts'] ?? 0) + 1;
                if ($attempts < 5) {
                    $job['attempts'] = $attempts;
                    $failedJobs[] = $job;
                }
            }
        }
        if ($failedJobs !== []) {
            $retryLockFp = @fopen($postLockFile, 'c+');
            if ($retryLockFp !== false) {
                @flock($retryLockFp, LOCK_EX);
            }
            $currentQueue = \Mentoring\JsonFile::read($postQueueFile, []);
            if (!is_array($currentQueue)) {
                $currentQueue = [];
            }
            \Mentoring\JsonFile::writeAtomic($postQueueFile, array_merge($failedJobs, $currentQueue));
            if ($retryLockFp !== false) {
                @flock($retryLockFp, LOCK_UN);
                @fclose($retryLockFp);
            }
        }
        if ($hasMasterUpdate) {
            MasterData::syncInactivityWarnings(null, true);
        }
        echo json_encode(['success' => true, 'processed' => $processed, 'requeued' => count($failedJobs)]);
        break;
    }

    case 'waiting_list': {
        $verifiedBio = Biometric::checkVerified();
        if ($verifiedBio === null) {
            $deviceCookie = Biometric::getDeviceCookie();
            if ($deviceCookie !== '') {
                $verifiedBio = Biometric::verifyOfflineToken($deviceCookie);
            }
        }
        if ($verifiedBio === null || ($verifiedBio['entity_type'] ?? '') !== 'mentor') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak. Halaman ini khusus untuk Mentor.']);
            break;
        }

        $mentorId = (string)($verifiedBio['entity_id'] ?? '');
        $master = MasterData::loadAll();

        $mentor = null;
        foreach ($master['mentors'] ?? [] as $m) {
            if (is_array($m) && (string)($m['id'] ?? '') === $mentorId && (string)($m['status'] ?? 'Aktif') !== 'Non-aktif') {
                $mentor = $m;
                break;
            }
        }
        if ($mentor === null) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Data mentor tidak ditemukan atau tidak aktif.']);
            break;
        }

        $mentorGender = trim((string)($mentor['gender'] ?? ''));
        $mentorTeams = [];
        foreach ($master['teams'] ?? [] as $t) {
            if (
                is_array($t)
                && (string)($t['mentor_id'] ?? '') === $mentorId
                && (string)($t['status'] ?? 'Aktif') !== 'Non-aktif'
            ) {
                $mentorTeams[] = [
                    'id' => (string)($t['id'] ?? ''),
                    'nama_tim' => (string)($t['nama_tim'] ?? ''),
                ];
            }
        }

        $waitingList = [];
        foreach ($master['registrants'] ?? [] as $reg) {
            if (!is_array($reg)) {
                continue;
            }
            $status = trim((string)($reg['status_pendaftaran'] ?? 'Menunggu'));
            if ($status !== 'Menunggu' || !empty($reg['assigned_mentee_id'])) {
                continue;
            }
            $regGender = trim((string)($reg['gender'] ?? ''));
            if ($mentorGender !== '' && $regGender !== '' && $mentorGender !== $regGender) {
                continue;
            }

            $nim = (string)($reg['nim'] ?? '');
            $kelas = (string)($reg['kelas'] ?? '');
            $waitingList[] = [
                'id' => (string)($reg['id'] ?? ''),
                'nama_lengkap' => (string)($reg['nama_lengkap'] ?? ''),
                'gender' => $regGender,
                'nim' => $nim,
                'kelas' => $kelas,
                'kelas_tampil' => \Mentoring\Academic::formatClass($kelas, $nim),
                'semester' => \Mentoring\Academic::semesterFromNim($nim),
                'stambuk' => \Mentoring\Academic::entryYearFromNim($nim),
                'jadwal_kuliah' => (string)($reg['jadwal_kuliah'] ?? ''),
                'nomor_whatsapp' => (string)($reg['nomor_whatsapp'] ?? ''),
                'wa_number' => \Mentoring\MasterSchema::normalizePhone((string)($reg['nomor_whatsapp'] ?? '')),
                'pengalaman_mentoring' => (string)($reg['pengalaman_mentoring'] ?? ''),
                'preferred_mentor_id' => (string)($reg['preferred_mentor_id'] ?? ''),
                'preferred_mentor_nama' => (string)($reg['preferred_mentor_nama'] ?? ''),
                'alasan_daftar' => (string)($reg['alasan_daftar'] ?? ''),
                'kegiatan_utama' => (string)($reg['kegiatan_utama'] ?? ''),
                'foto_url' => \Mentoring\ProfilePhoto::urlFor($reg['foto_profil'] ?? null),
                'created_at' => (string)($reg['created_at'] ?? ''),
            ];
        }

        usort($waitingList, static fn(array $a, array $b): int => strcmp($a['created_at'], $b['created_at']));

        echo json_encode([
            'success' => true,
            'data' => [
                'mentor' => [
                    'id' => $mentorId,
                    'nama_lengkap' => (string)($mentor['nama_lengkap'] ?? ''),
                    'gender' => $mentorGender,
                ],
                'teams' => $mentorTeams,
                'registrants' => $waitingList,
            ],
        ]);
        break;
    }

    case 'waiting_claim': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            echo json_encode(['success' => false, 'message' => 'Metode tidak valid']);
            break;
        }

        $verifiedBio = Biometric::checkVerified();
        if ($verifiedBio === null) {
            $deviceCookie = Biometric::getDeviceCookie();
            if ($deviceCookie !== '') {
                $verifiedBio = Biometric::verifyOfflineToken($deviceCookie);
            }
        }
        if ($verifiedBio === null || ($verifiedBio['entity_type'] ?? '') !== 'mentor') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Akses ditolak. Halaman ini khusus untuk Mentor.']);
            break;
        }

        $input = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $regId = trim((string)($input['registrant_id'] ?? ''));
        $timId = trim((string)($input['tim_id'] ?? ''));
        if ($regId === '' || $timId === '') {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'Data pendaftar dan tim tujuan wajib diisi.']);
            break;
        }

        $mentorId = (string)($verifiedBio['entity_id'] ?? '');
        $result = MasterData::transaction(static function (array $master) use ($mentorId, $regId, $timId): array {
            $mentor = null;
            foreach ($master['mentors'] ?? [] as $m) {
                if (is_array($m) && (string)($m['id'] ?? '') === $mentorId && (string)($m['status'] ?? 'Aktif') !== 'Non-aktif') {
                    $mentor = $m;
                    break;
                }
            }
            if ($mentor === null) {
                throw new \Mentoring\MasterDataException('Data mentor tidak ditemukan atau tidak aktif.', 'forbidden');
            }

            $team = null;
            foreach ($master['teams'] ?? [] as $t) {
                if (
                    is_array($t)
                    && (string)($t['id'] ?? '') === $timId
                    && (string)($t['mentor_id'] ?? '') === $mentorId
                    && (string)($t['status'] ?? 'Aktif') !== 'Non-aktif'
                ) {
                    $team = $t;
                    break;
                }
            }
            if ($team === null) {
                throw new \Mentoring\MasterDataException('Tim mentoring tidak ditemukan atau bukan tim yang Anda kelola.', 'invalid_team');
            }

            $idx = null;
            foreach ($master['registrants'] ?? [] as $i => $r) {
                if (is_array($r) && (string)($r['id'] ?? '') === $regId) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx === null) {
                throw new \Mentoring\MasterDataException('Data pendaftar tidak ditemukan.', 'notfound');
            }

            $row = $master['registrants'][$idx];
            $status = trim((string)($row['status_pendaftaran'] ?? 'Menunggu'));
            if ($status !== 'Menunggu' || !empty($row['assigned_mentee_id'])) {
                throw new \Mentoring\MasterDataException('Pendaftar ini sudah tidak berstatus Menunggu atau sudah diklaim.', 'already_claimed');
            }

            $mentorGender = trim((string)($mentor['gender'] ?? ''));
            $regGender = trim((string)($row['gender'] ?? ''));
            if ($mentorGender !== '' && $regGender !== '' && $mentorGender !== $regGender) {
                throw new \Mentoring\MasterDataException('Gender pendaftar tidak sesuai dengan mentor.', 'forbidden');
            }

            $mentorNama = (string)($mentor['nama_lengkap'] ?? '');
            $teamNama = (string)($team['nama_tim'] ?? '');
            $claimNote = sprintf(
                'Diklaim oleh Mentor %s untuk dimasukkan ke Tim %s sebagai mentee (%s).',
                $mentorNama,
                $teamNama,
                date('d M Y H:i')
            );

            $existingNote = trim((string)($row['catatan_admin'] ?? ''));
            $row['catatan_admin'] = $existingNote !== '' ? ($existingNote . "\n\n" . $claimNote) : $claimNote;
            $row['status_pendaftaran'] = 'Direncanakan';
            $row['alasan_penolakan'] = '';
            $row['claimed_mentor_id'] = $mentorId;
            $row['claimed_mentor_nama'] = $mentorNama;
            $row['claimed_tim_id'] = $timId;
            $row['claimed_tim_nama'] = $teamNama;
            $row['claimed_at'] = date('c');
            $row['updated_at'] = date('c');

            $master['registrants'][$idx] = $row;
            return $master;
        }, 'klaim-pendaftar');

        if (!$result['ok']) {
            $code = (string)($result['code'] ?? '');
            http_response_code($code === 'forbidden' ? 403 : 400);
            echo json_encode(['success' => false, 'message' => (string)($result['error'] ?? 'Gagal mengklaim pendaftar.')]);
            break;
        }

        echo json_encode([
            'success' => true,
            'message' => 'Pendaftar berhasil diklaim dan dipindahkan ke daftar rencana penempatan (Direncanakan).',
        ]);
        break;
    }

    default:
        if (ukmi_is_browser_document_request()) {
            header('Content-Type: text/html; charset=utf-8');
            ukmi_respond_error(400, false, [
                'headline' => 'Endpoint API Mentoring',
                'message' => 'Aksi API tidak valid atau tidak disertakan (400)',
                'subdesc' => 'Endpoint ini adalah API internal modul Mentoring Agama Islam dan tidak dirancang untuk dibuka langsung di browser.',
                'actions' => [['label' => '← Buka Modul Mentoring', 'href' => mentoring_base_path(__DIR__), 'style' => 'primary']],
            ]);
        }
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Aksi tidak valid']);
        break;
}
exit;
