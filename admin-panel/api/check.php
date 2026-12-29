<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/rules_engine.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON body']);
    exit;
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
$stage       = ($data['stage'] ?? 'request') === 'response' ? 'response' : 'request';
$url         = trim((string)($data['url'] ?? ''));
$method      = trim((string)($data['method'] ?? 'GET'));
$contentType = trim((string)($data['content_type'] ?? ''));
$clientIp    = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? ($_SERVER['REMOTE_ADDR'] ?? '');
if (str_contains($clientIp, ',')) {
    $clientIp = trim(explode(',', $clientIp)[0]);
}

if ($url === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Missing url']);
    exit;
}

$device = upsert_device($deviceId, $hostname, $windowsUser, $clientIp, $version);
$result = evaluate_request($device, $stage, $url, $method, $contentType);

log_request(
    $deviceId,
    $device['hostname'] ?: $hostname,
    $url,
    $method,
    $contentType,
    $stage,
    $result['allow'] ? 'allow' : 'block',
    $result['reason'],
    $result['rule']
);

$response = [
    'allow'          => (bool)$result['allow'],
    'reason'         => $result['reason'],
    'rule'           => $result['rule'],
    'category'       => $result['category'],
    'check_response' => (bool)$result['check_response'],
    'offline_mode'   => get_setting('offline_mode', 'block'),
    'bypass_hosts'   => parse_bypass_hosts(),
];

if (!$result['allow']) {
    $response['block_html'] = render_block_page([
        'url'          => $url,
        'reason'       => $result['reason'],
        'category'     => $result['category'],
        'rule'         => $result['rule'],
        'content_type' => normalize_content_type($contentType),
        'device_id'    => $deviceId,
        'hostname'     => $device['hostname'] ?: $hostname,
    ]);
}

echo json_encode($response, JSON_UNESCAPED_SLASHES);
