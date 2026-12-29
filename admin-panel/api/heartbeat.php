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

$deviceId    = trim((string)($data['device_id'] ?? 'unknown'));
$hostname    = trim((string)($data['hostname'] ?? ''));
$windowsUser = trim((string)($data['windows_user'] ?? ''));
$version     = trim((string)($data['client_version'] ?? ''));
$clientIp    = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
if (str_contains($clientIp, ',')) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}

$device = upsert_device($deviceId, $hostname, $windowsUser, $clientIp, $version);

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
], JSON_UNESCAPED_SLASHES);
