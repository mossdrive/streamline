<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/rules_engine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data)) {
    $data = [];
}

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? ($data['api_key'] ?? '');
$expectedKey = get_setting('api_key', '');
if (!is_string($providedKey) || $expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$deviceId     = trim((string)($data['device_id'] ?? 'unknown'));
$hostname     = trim((string)($data['hostname'] ?? ''));
$windowsUser  = trim((string)($data['windows_user'] ?? ''));
$version      = trim((string)($data['client_version'] ?? ''));
$updateStatus = trim((string)($data['update_status'] ?? ''));
$clientIp     = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
if (str_contains($clientIp, ',')) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}

$device = upsert_device($deviceId, $hostname, $windowsUser, $clientIp, $version);

$pdo = db();
if ($updateStatus !== '') {
    $clearForce = (str_starts_with($updateStatus, 'Installing') || str_starts_with($updateStatus, 'Updated')) ? ', force_update = 0' : '';
    $pdo->prepare("UPDATE devices SET update_status = ? $clearForce WHERE device_id = ?")
        ->execute([substr($updateStatus, 0, 120), $deviceId]);
    if ($clearForce !== '') {
        $device['force_update'] = 0;
    }
}

// Determine whether a pushed client update is available for this device
$targetVersion = trim(get_setting('client_latest_version', ''));
$uploadedFile  = basename(get_setting('client_update_file', ''));
$externalUrl   = trim(get_setting('client_update_url', ''));
$updateSha256  = trim(get_setting('client_update_sha256', ''));
$forceUpdate   = !empty($device['force_update']);

$downloadUrl = '';
if ($uploadedFile !== '' && is_file(dirname(__DIR__) . '/assets/uploads/client/' . $uploadedFile)) {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $apiDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/heartbeat.php')), '/');
    $downloadUrl = $scheme . '://' . $host . $apiDir . '/client-update.php';
} elseif ($externalUrl !== '') {
    $downloadUrl = $externalUrl;
}

$updateAvailable = false;
if ($downloadUrl !== '' && $targetVersion !== '') {
    if ($forceUpdate) {
        $updateAvailable = true;
    } elseif ($version !== '' && version_compare($targetVersion, $version, '>')) {
        $updateAvailable = true;
    }
}

// Clear stale status if client is now up to date
if (!$updateAvailable && $version !== '' && $targetVersion !== '' && version_compare($version, $targetVersion, '>=')) {
    if (($device['update_status'] ?? '') !== '' && $updateStatus === '') {
        $pdo->prepare("UPDATE devices SET update_status = 'Up to date' WHERE device_id = ?")->execute([$deviceId]);
    }
}

$offlineBlockHtml = render_block_page([
    'url' => '{{URL}}',
    'reason' => 'Filter Admin Server Unreachable (Offline Block Mode)',
    'category' => 'Offline Protection Mode',
    'rule' => 'Offline Fallback Policy',
    'content_type' => '',
    'device_id' => $deviceId,
    'hostname' => $device['hostname'] ?: $hostname,
]);

echo json_encode([
    'ok' => true,
    'device_status' => $device['status'],
    'offline_mode' => get_setting('offline_mode', 'block'),
    'bypass_hosts' => parse_bypass_hosts(),
    'offline_block_html' => $offlineBlockHtml,
    'update' => [
        'available' => $updateAvailable,
        'version' => $targetVersion,
        'download_url' => $updateAvailable ? $downloadUrl : '',
        'sha256' => $updateAvailable ? $updateSha256 : '',
        'force' => $forceUpdate,
    ],
], JSON_UNESCAPED_SLASHES);
