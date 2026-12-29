<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/rules_engine.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$data = json_decode($raw ?: '{}', true);
if (!is_array($data)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
    exit;
}

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? ($data['api_key'] ?? '');
$expectedKey = get_setting('api_key', '');
if (!is_string($providedKey) || $expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Unauthorized']);
    exit;
}

$url           = trim((string)($data['url'] ?? ''));
$deviceId      = trim((string)($data['device_id'] ?? ''));
$hostname      = trim((string)($data['hostname'] ?? ''));
$reason        = trim((string)($data['reason'] ?? ''));
$matchedRule   = trim((string)($data['matched_rule'] ?? ''));
$contentType   = trim((string)($data['content_type'] ?? ''));
$requesterName = trim((string)($data['requester_name'] ?? ''));
$requesterNote = trim((string)($data['requester_note'] ?? ''));

if ($url === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing URL']);
    exit;
}

$host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));

$pdo = db();
$stmt = $pdo->prepare("
    INSERT INTO access_requests (device_id, hostname, url, host, reason, matched_rule, content_type, requester_name, requester_note, status, email_sent)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 0)
");
$stmt->execute([
    $deviceId,
    $hostname,
    substr($url, 0, 2000),
    $host,
    $reason,
    $matchedRule,
    $contentType,
    substr($requesterName, 0, 100),
    substr($requesterNote, 0, 1000),
]);
$reqId = (int)$pdo->lastInsertId();

$adminEmail = trim(get_setting('admin_email', ''));
$emailSent = false;
$emailError = '';

if ($adminEmail !== '') {
    $subjTemplate = get_setting('mail_subject', 'Streamline Access Request: {{HOST}}');
    $subject = strtr($subjTemplate, [
        '{{HOST}}' => $host ?: $url,
        '{{URL}}' => $url,
        '{{DEVICE}}' => $hostname ?: $deviceId,
    ]);
    $panelUrl = current_base_url() . '/requests.php';
    $body = "A user has requested access to a blocked page via Streamline Internet Filter.\n\n"
          . "URL:          $url\n"
          . "Domain:       $host\n"
          . "Device:       " . ($hostname ?: 'Unknown') . ($deviceId ? " ($deviceId)" : '') . "\n"
          . "Block Reason: $reason\n"
          . ($matchedRule !== '' ? "Matched Rule: $matchedRule\n" : '')
          . ($contentType !== '' ? "Content Type: $contentType\n" : '')
          . ($requesterName !== '' ? "Requested By: $requesterName\n" : '')
          . ($requesterNote !== '' ? "User Note:    $requesterNote\n" : '')
          . "Time (UTC):   " . gmdate('Y-m-d H:i:s') . "\n\n"
          . "Review and approve or dismiss this request in your Streamline Admin Panel:\n"
          . "$panelUrl\n";

    $mailRes = send_admin_email($adminEmail, $subject, $body);
    $emailSent = $mailRes['ok'];
    $emailError = $mailRes['error'];
    if ($emailSent) {
        $pdo->prepare('UPDATE access_requests SET email_sent = 1 WHERE id = ?')->execute([$reqId]);
    }
}

echo json_encode([
    'ok' => true,
    'request_id' => $reqId,
    'email_sent' => $emailSent,
    'email_note' => $emailSent ? 'Email sent to administrator' : ($adminEmail === '' ? 'Logged in admin panel (no admin email configured yet)' : $emailError),
], JSON_UNESCAPED_SLASHES);
