<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db.php';

$providedKey = $_SERVER['HTTP_X_API_KEY'] ?? ($_GET['api_key'] ?? '');
$expectedKey = get_setting('api_key', '');
if (!is_string($providedKey) || $expectedKey === '' || !hash_equals($expectedKey, $providedKey)) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$filename = basename(get_setting('client_update_file', ''));
$filePath = dirname(__DIR__) . '/assets/uploads/client/' . $filename;
if ($filename === '' || !is_file($filePath)) {
    http_response_code(404);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'No uploaded client installer available.']);
    exit;
}

header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: no-store');
readfile($filePath);
exit;
