<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bootstrap.php';

function parse_bypass_hosts(): array
{
    $raw = get_setting('bypass_hosts', '');
    $lines = preg_split('/[\r\n,]+/', $raw) ?: [];
    $hosts = [];
    foreach ($lines as $line) {
        $h = strtolower(trim($line));
        if ($h !== '') {
            $hosts[] = $h;
        }
    }
    // Always include the admin panel host itself so the filter never blocks its own console
    $selfHost = strtolower(trim((string)(parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST) ?? '')));
    if ($selfHost !== '' && !in_array($selfHost, $hosts, true)) {
        $hosts[] = $selfHost;
    }
    return array_values(array_unique($hosts));
}

function normalize_content_type(string $ct): string
{
    $ct = strtolower(trim($ct));
    if (($pos = strpos($ct, ';')) !== false) {
        $ct = trim(substr($ct, 0, $pos));
    }
    return $ct;
}

function match_url_rule(array $rule, string $url, string $host): bool
{
    $pattern = trim((string)$rule['pattern']);
    if ($pattern === '') {
        return false;
    }

    $matchType = $rule['match_type'];
    $urlLower = strtolower($url);
    $hostLower = strtolower($host);
    $patLower = strtolower($pattern);

    switch ($matchType) {
        case 'domain':
            // Strip scheme/path if user typed a full URL into domain field
            if (str_contains($patLower, '://')) {
                $parsed = parse_url($patLower, PHP_URL_HOST);
                if (is_string($parsed) && $parsed !== '') {
                    $patLower = $parsed;
                }
            }
            $patLower = ltrim($patLower, '*.');
            $patLower = rtrim($patLower, '/');
            if ($patLower === '') return false;
            return $hostLower === $patLower || str_ends_with($hostLower, '.' . $patLower);

        case 'wildcard':
            $regex = '#^' . str_replace(['\*', '\?'], ['.*', '.'], preg_quote($patLower, '#')) . '$#i';
            // Match against full URL or host
            return preg_match($regex, $urlLower) === 1 || preg_match($regex, $hostLower) === 1;

        case 'exact':
            return rtrim($urlLower, '/') === rtrim($patLower, '/');

        case 'regex':
            return @preg_match('#' . str_replace('#', '\#', $pattern) . '#i', $url) === 1;

        default:
            return false;
    }
}

function match_mime_rule(string $pattern, string $contentType): bool
{
    $pattern = strtolower(trim($pattern));
    $ct = normalize_content_type($contentType);
    if ($pattern === '' || $ct === '') {
        return false;
    }
    if ($pattern === '*' || $pattern === '*/*') {
        return true;
    }
    if (str_contains($pattern, '*')) {
        $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#i';
        return preg_match($regex, $ct) === 1;
    }
    return $ct === $pattern;
}

function upsert_device(string $deviceId, string $hostname, string $windowsUser, string $ip, string $version): array
{
    $pdo = db();
    $stmt = $pdo->prepare('SELECT * FROM devices WHERE device_id = ?');
    $stmt->execute([$deviceId]);
    $existing = $stmt->fetch();

    if ($existing) {
        $upd = $pdo->prepare("
            UPDATE devices
            SET hostname = CASE WHEN ? != '' THEN ? ELSE hostname END,
                windows_user = CASE WHEN ? != '' THEN ? ELSE windows_user END,
                ip_address = ?,
                client_version = CASE WHEN ? != '' THEN ? ELSE client_version END,
                last_seen = datetime('now')
            WHERE device_id = ?
        ");
        $upd->execute([$hostname, $hostname, $windowsUser, $windowsUser, $ip, $version, $version, $deviceId]);
        $stmt->execute([$deviceId]);
        return $stmt->fetch();
    }

    $ins = $pdo->prepare("
        INSERT INTO devices (device_id, hostname, windows_user, ip_address, client_version, status, last_seen)
        VALUES (?, ?, ?, ?, ?, 'active', datetime('now'))
    ");
    $ins->execute([$deviceId, $hostname, $windowsUser, $ip, $version]);
    $stmt->execute([$deviceId]);
    return $stmt->fetch();
}

function has_enabled_content_rules(string $deviceId): bool
{
    $stmt = db()->prepare("SELECT COUNT(*) FROM content_rules WHERE enabled = 1 AND (device_id = '' OR device_id = ?)");
    $stmt->execute([$deviceId]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Evaluate a request (stage = 'request' for URL check, stage = 'response' for Content-Type check).
 */
function evaluate_request(
    array $device,
    string $stage,
    string $url,
    string $method = 'GET',
    string $contentType = ''
): array {
    $deviceId = (string)$device['device_id'];
    $hostname = (string)$device['hostname'];
    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    $ct = normalize_content_type($contentType);

    // Check device status
    if ($device['status'] === 'bypass') {
        return [
            'allow' => true,
            'reason' => 'Device in bypass mode',
            'rule' => '',
            'category' => '',
            'check_response' => false,
        ];
    }

    if ($device['status'] === 'blocked_all') {
        return [
            'allow' => false,
            'reason' => 'Internet access is paused for this device',
            'rule' => 'Device Policy: Block All',
            'category' => 'Device Suspended',
            'check_response' => false,
        ];
    }

    $defaultPolicy = ($device['policy_override'] !== '')
        ? $device['policy_override']
        : get_setting('default_policy', 'allow');

    // Load enabled URL rules (device-specific first, then global; allow rules checked before block rules)
    $urlStmt = db()->prepare("
        SELECT * FROM url_rules
        WHERE enabled = 1 AND (device_id = '' OR device_id = ?)
        ORDER BY CASE WHEN device_id != '' THEN 0 ELSE 1 END,
                 CASE WHEN action = 'allow' THEN 0 ELSE 1 END,
                 id ASC
    ");
    $urlStmt->execute([$deviceId]);
    $urlRules = $urlStmt->fetchAll();

    $matchedAllowUrl = null;
    $matchedBlockUrl = null;
    foreach ($urlRules as $rule) {
        if (match_url_rule($rule, $url, $host)) {
            if ($rule['action'] === 'allow' && $matchedAllowUrl === null) {
                $matchedAllowUrl = $rule;
                break; // Allow takes precedence
            }
            if ($rule['action'] === 'block' && $matchedBlockUrl === null) {
                $matchedBlockUrl = $rule;
            }
        }
    }

    if ($stage === 'request') {
        if ($matchedAllowUrl !== null) {
            $skipCt = ((int)$matchedAllowUrl['skip_content_filter'] === 1);
            return [
                'allow' => true,
                'reason' => 'Allowed by URL rule',
                'rule' => $matchedAllowUrl['pattern'],
                'category' => $matchedAllowUrl['category'] ?: 'Allowed Site',
                'check_response' => !$skipCt && has_enabled_content_rules($deviceId),
            ];
        }

        if ($matchedBlockUrl !== null) {
            $cat = trim((string)$matchedBlockUrl['category']);
            return [
                'allow' => false,
                'reason' => $cat !== '' ? $cat : 'Blocked URL Rule (' . $matchedBlockUrl['pattern'] . ')',
                'rule' => $matchedBlockUrl['pattern'],
                'category' => $cat !== '' ? $cat : 'URL Filter: ' . $matchedBlockUrl['pattern'],
                'check_response' => false,
            ];
        }

        if ($defaultPolicy === 'block') {
            return [
                'allow' => false,
                'reason' => 'Not on allowed list (Default Block Mode)',
                'rule' => 'Default Policy: Block All',
                'category' => 'Unlisted Website (Whitelist Mode)',
                'check_response' => false,
            ];
        }

        return [
            'allow' => true,
            'reason' => 'Allowed by default policy',
            'rule' => '',
            'category' => '',
            'check_response' => has_enabled_content_rules($deviceId),
        ];
    }

    // Stage === 'response': evaluate Content-Type rules
    if ($matchedAllowUrl !== null && (int)$matchedAllowUrl['skip_content_filter'] === 1) {
        return [
            'allow' => true,
            'reason' => 'Content filter bypassed by URL allow rule',
            'rule' => $matchedAllowUrl['pattern'],
            'category' => '',
            'check_response' => false,
        ];
    }

    if ($ct === '') {
        return [
            'allow' => true,
            'reason' => 'No content-type header',
            'rule' => '',
            'category' => '',
            'check_response' => false,
        ];
    }

    $ctStmt = db()->prepare("
        SELECT * FROM content_rules
        WHERE enabled = 1 AND (device_id = '' OR device_id = ?)
        ORDER BY CASE WHEN device_id != '' THEN 0 ELSE 1 END,
                 CASE WHEN action = 'allow' THEN 0 ELSE 1 END,
                 id ASC
    ");
    $ctStmt->execute([$deviceId]);
    $ctRules = $ctStmt->fetchAll();

    foreach ($ctRules as $rule) {
        if (match_mime_rule($rule['mime_pattern'], $ct)) {
            if ($rule['action'] === 'allow') {
                return [
                    'allow' => true,
                    'reason' => 'Allowed by Content-Type rule',
                    'rule' => $rule['mime_pattern'],
                    'category' => $rule['label'] ?: $rule['mime_pattern'],
                    'check_response' => false,
                ];
            }
            $label = trim((string)$rule['label']);
            return [
                'allow' => false,
                'reason' => $label !== '' ? "Blocked Content Type: $label ($ct)" : "Blocked Content Type: $ct",
                'rule' => $rule['mime_pattern'],
                'category' => $label !== '' ? "$label ($ct)" : "Content Type: $ct",
                'check_response' => false,
            ];
        }
    }

    return [
        'allow' => true,
        'reason' => 'Content-Type allowed',
        'rule' => '',
        'category' => '',
        'check_response' => false,
    ];
}

function log_request(
    string $deviceId,
    string $hostname,
    string $url,
    string $method,
    string $contentType,
    string $stage,
    string $decision,
    string $reason,
    string $matchedRule
): void {
    if ($decision === 'allow' && get_setting('log_allowed', '1') !== '1') {
        return;
    }

    $host = strtolower((string)(parse_url($url, PHP_URL_HOST) ?? ''));
    $pdo = db();
    $stmt = $pdo->prepare("
        INSERT INTO request_logs (device_id, hostname, url, host, method, content_type, stage, decision, reason, matched_rule)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([
        $deviceId,
        $hostname,
        substr($url, 0, 2000),
        $host,
        strtoupper(substr($method, 0, 16)),
        normalize_content_type($contentType),
        $stage,
        $decision,
        $reason,
        $matchedRule,
    ]);

    // Periodic lightweight pruning (~1 in 50 writes)
    if (random_int(1, 50) === 1) {
        $retention = max(500, (int)get_setting('log_retention', '10000'));
        $pdo->exec("DELETE FROM request_logs WHERE id NOT IN (SELECT id FROM request_logs ORDER BY id DESC LIMIT $retention)");
    }
}

/**
 * Render the configurable Streamline Block Page HTML.
 */
function render_block_page(array $ctx, ?array $settingsOverride = null, bool $isPreview = false): string
{
    $s = $settingsOverride ?? get_all_settings();

    $url         = (string)($ctx['url'] ?? 'https://www.example.com/');
    $reason      = (string)($ctx['reason'] ?? 'Blocked by policy');
    $category    = (string)($ctx['category'] ?? $reason);
    $rule        = (string)($ctx['rule'] ?? '');
    $contentType = (string)($ctx['content_type'] ?? '');
    $deviceId    = (string)($ctx['device_id'] ?? '');
    $hostname    = (string)($ctx['hostname'] ?? '');
    $timestamp   = gmdate('Y-m-d H:i:s') . ' UTC';

    $logoMode = $s['bp_logo_mode'] ?? 'default';
    $logoSrc = '';
    if ($logoMode === 'default') {
        $logoSrc = embedded_logo_data_uri();
    } elseif ($logoMode === 'url' && !empty($s['bp_logo_url'])) {
        $logoSrc = (string)$s['bp_logo_url'];
    }

    $logoImgTag = $logoSrc !== ''
        ? '<img src="' . e($logoSrc) . '" alt="Streamline" class="sl-logo">'
        : '';
    $footerLogoTag = $logoSrc !== ''
        ? '<img src="' . e($logoSrc) . '" alt="Streamline" class="sl-footer-logo">'
        : '';

    if (($s['bp_mode'] ?? 'visual') === 'custom_html' && trim((string)($s['bp_custom_html'] ?? '')) !== '') {
        $replacements = [
            '{{TITLE}}' => e($s['bp_title'] ?? 'You Are Protected!'),
            '{{TOP_HEADING}}' => e($s['bp_top_heading'] ?? 'You Are Protected!'),
            '{{HEADING}}' => e($s['bp_heading'] ?? ''),
            '{{DESCRIPTION}}' => e($s['bp_description'] ?? ''),
            '{{MESSAGE}}' => nl2br(e($s['bp_message'] ?? '')),
            '{{URL}}' => e($url),
            '{{REASON}}' => e($reason),
            '{{CATEGORY}}' => e($category),
            '{{RULE}}' => e($rule),
            '{{CONTENT_TYPE}}' => e($contentType ?: 'N/A'),
            '{{DEVICE}}' => e($hostname ?: $deviceId),
            '{{DEVICE_ID}}' => e($deviceId),
            '{{TIMESTAMP}}' => e($timestamp),
            '{{ACCENT_COLOR}}' => e($s['bp_accent_color'] ?? '#139e0e'),
            '{{BUTTON_COLOR}}' => e($s['bp_button_color'] ?? '#4cae4c'),
            '{{BG_COLOR}}' => e($s['bp_bg_color'] ?? '#f8f9fa'),
            '{{LOGO_URL}}' => e($logoSrc),
            '{{LOGO_IMG}}' => $logoImgTag,
            '{{FOOTER_BRAND}}' => e($s['bp_footer_brand'] ?? 'Streamline'),
        ];
        return strtr((string)$s['bp_custom_html'], $replacements);
    }

    $title          = e($s['bp_title'] ?? 'You Are Protected! — Streamline');
    $topHeading     = e($s['bp_top_heading'] ?? 'You Are Protected!');
    $heading        = e($s['bp_heading'] ?? 'Content filtering has stopped access to this web page:');
    $description    = e($s['bp_description'] ?? 'This web page has been identified as potentially containing restricted content.');
    $message        = nl2br(e($s['bp_message'] ?? ''));
    $buttonText     = e($s['bp_button_text'] ?? 'Request Access');
    $supportText    = e($s['bp_support_text'] ?? 'If you see this message regularly, we can help!');
    $supportLinkTxt = e($s['bp_support_link_text'] ?? 'Contact Support');
    $supportUrl     = trim((string)($s['bp_support_url'] ?? ''));
    if ($supportUrl === '' || $supportUrl === 'mailto:') {
        $adminEmail = trim((string)($s['admin_email'] ?? ''));
        $supportUrl = $adminEmail !== '' ? 'mailto:' . $adminEmail : '#';
    }
    $supportSuffix  = e($s['bp_support_suffix'] ?? 'for assistance on how to configure access.');
    $footerLabel    = e($s['bp_footer_label'] ?? 'PROTECTION FEATURES PROVIDED BY');
    $footerBrand    = e($s['bp_footer_brand'] ?? 'Streamline');
    $accentColor    = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($s['bp_accent_color'] ?? '')) ? $s['bp_accent_color'] : '#139e0e';
    $buttonColor    = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($s['bp_button_color'] ?? '')) ? $s['bp_button_color'] : '#4cae4c';
    $bgColor        = preg_match('/^#[0-9a-fA-F]{3,8}$/', (string)($s['bp_bg_color'] ?? '')) ? $s['bp_bg_color'] : '#f8f9fa';

    $showUrl        = ($s['bp_show_url'] ?? '1') === '1';
    $showReason     = ($s['bp_show_reason'] ?? '1') === '1';
    $showRequestBtn = ($s['bp_show_request_btn'] ?? '1') === '1';
    $showSupport    = ($s['bp_show_support'] ?? '1') === '1';

    $deviceLine = trim($hostname . ($deviceId !== '' ? ' / ' . strtoupper(substr($deviceId, 0, 12)) : ''));
    if ($deviceLine === '') {
        $deviceLine = 'STREAMLINE CLIENT';
    }

    $urlHtml = $showUrl
        ? '<div class="sl-url-box" title="' . e($url) . '">' . e($url) . '</div>'
        : '';

    $reasonHtml = '';
    if ($showReason) {
        $ctBadge = $contentType !== '' ? ' &middot; <span>' . e($contentType) . '</span>' : '';
        $reasonHtml = '<p class="sl-classification">System Classification: <strong>' . e($category) . '</strong>' . $ctBadge . ' <span class="sl-info-icon" title="' . e($rule ?: $reason) . '">i</span></p>';
    }

    $reqEndpoint = $isPreview ? 'PREVIEW' : '/__streamline__/request-access';
    $payloadJson = json_encode([
        'url' => $url,
        'reason' => $reason,
        'matched_rule' => $rule,
        'content_type' => $contentType,
        'device_id' => $deviceId,
        'hostname' => $hostname,
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

    $requestBtnHtml = '';
    if ($showRequestBtn) {
        $requestBtnHtml = <<<HTML
      <div id="sl-req-container">
        <button type="button" id="sl-req-open-btn" class="sl-btn">{$buttonText}</button>
        <form id="sl-req-form" class="sl-req-form" style="display:none;">
          <input type="text" id="sl-req-name" placeholder="Your name (optional)" maxlength="100">
          <textarea id="sl-req-note" rows="2" placeholder="Why do you need access to this page? (optional)" maxlength="500"></textarea>
          <div class="sl-req-actions">
            <button type="submit" id="sl-req-submit" class="sl-btn sl-btn-sm">Send Request to Admin</button>
            <button type="button" id="sl-req-cancel" class="sl-btn-cancel">Cancel</button>
          </div>
        </form>
        <div id="sl-req-status" class="sl-req-status" style="display:none;"></div>
      </div>
HTML;
    }

    $supportHtml = '';
    if ($showSupport) {
        $supportHtml = <<<HTML
      <div class="sl-support">
        <svg class="sl-warn-icon" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2">
          <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
          <line x1="12" y1="9" x2="12" y2="13"/>
          <line x1="12" y1="17" x2="12.01" y2="17"/>
        </svg>
        <p>{$supportText} <a href="{$supportUrl}">{$supportLinkTxt}</a> {$supportSuffix}</p>
      </div>
HTML;
    }

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>{$title}</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body {
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
    background: {$bgColor};
    color: #1f2937;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 36px 16px 28px;
  }
  .sl-wrap {
    width: 100%;
    max-width: 520px;
    text-align: center;
  }
  .sl-logo {
    width: 56px;
    height: 56px;
    border-radius: 50%;
    object-fit: contain;
    margin-bottom: 12px;
  }
  .sl-top-heading {
    font-size: 28px;
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 30px;
    letter-spacing: -0.02em;
  }
  .sl-card {
    position: relative;
    background: #ffffff;
    border: 3.5px solid {$accentColor};
    border-radius: 10px;
    padding: 40px 28px 26px;
    box-shadow: 0 8px 28px rgba(0, 0, 0, 0.08);
  }
  .sl-shield {
    position: absolute;
    top: -26px;
    left: 50%;
    transform: translateX(-50%);
    width: 52px;
    height: 52px;
    background: #ffffff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 4px;
  }
  .sl-shield svg { width: 42px; height: 42px; }
  .sl-heading {
    font-size: 20px;
    font-weight: 700;
    color: #1f2937;
    line-height: 1.35;
    margin-bottom: 18px;
  }
  .sl-url-box {
    background: #f1f3f5;
    border: 1px solid #e5e7eb;
    border-radius: 6px;
    padding: 12px 14px;
    font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
    font-size: 14px;
    color: #111827;
    margin-bottom: 20px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
  .sl-desc {
    font-size: 15px;
    color: #374151;
    line-height: 1.5;
    margin-bottom: 6px;
  }
  .sl-classification {
    font-size: 15px;
    color: #1f2937;
    line-height: 1.5;
    margin-bottom: 20px;
  }
  .sl-info-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 17px;
    height: 17px;
    border-radius: 50%;
    border: 1.5px solid #4b5563;
    font-size: 11px;
    font-weight: 700;
    font-style: normal;
    color: #4b5563;
    vertical-align: middle;
    margin-left: 3px;
    cursor: help;
  }
  .sl-msg {
    font-size: 14.5px;
    color: #6b7280;
    line-height: 1.55;
    margin-bottom: 22px;
  }
  .sl-btn {
    display: block;
    width: 100%;
    background: {$buttonColor};
    color: #ffffff;
    border: none;
    border-radius: 6px;
    padding: 14px 20px;
    font-size: 16px;
    font-weight: 600;
    cursor: pointer;
    transition: filter 0.15s ease;
  }
  .sl-btn:hover { filter: brightness(0.93); }
  .sl-btn:disabled { opacity: 0.65; cursor: not-allowed; }
  .sl-req-form {
    margin-top: 12px;
    text-align: left;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 14px;
  }
  .sl-req-form input, .sl-req-form textarea {
    width: 100%;
    padding: 9px 11px;
    border: 1px solid #cbd5e1;
    border-radius: 6px;
    font-family: inherit;
    font-size: 14px;
    margin-bottom: 10px;
    background: #ffffff;
  }
  .sl-req-actions { display: flex; gap: 8px; }
  .sl-btn-sm { padding: 10px 14px; font-size: 14px; flex: 1; }
  .sl-btn-cancel {
    background: #e2e8f0;
    color: #334155;
    border: none;
    border-radius: 6px;
    padding: 10px 14px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
  }
  .sl-req-status {
    margin-top: 12px;
    padding: 11px 14px;
    border-radius: 6px;
    font-size: 14px;
    font-weight: 500;
  }
  .sl-req-status.ok { background: #dcfce7; color: #166534; border: 1px solid #86efac; }
  .sl-req-status.err { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
  .sl-support {
    margin-top: 22px;
    padding-top: 16px;
    border-top: 1px solid #f1f5f9;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    text-align: left;
    font-size: 13px;
    color: #6b7280;
    line-height: 1.45;
  }
  .sl-warn-icon { width: 26px; height: 26px; flex-shrink: 0; }
  .sl-support a { color: #1d4ed8; text-decoration: none; font-weight: 500; }
  .sl-support a:hover { text-decoration: underline; }
  .sl-footer {
    margin-top: 22px;
    text-align: center;
    color: #6b7280;
    font-size: 11.5px;
    letter-spacing: 0.04em;
  }
  .sl-footer-row {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    margin-bottom: 6px;
  }
  .sl-footer-logo { width: 22px; height: 22px; border-radius: 50%; vertical-align: middle; }
  .sl-footer-brand { font-size: 16px; font-weight: 700; color: #1e3a8a; letter-spacing: -0.01em; }
  .sl-device-line { font-size: 11.5px; color: #9ca3af; }
</style>
</head>
<body>
  <div class="sl-wrap">
    {$logoImgTag}
    <div class="sl-top-heading">{$topHeading}</div>
    <div class="sl-card">
      <div class="sl-shield">
        <svg viewBox="0 0 24 24" fill="#ffffff" stroke="{$accentColor}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
          <polyline points="9 12 11 14 15 10"/>
        </svg>
      </div>
      <div class="sl-heading">{$heading}</div>
      {$urlHtml}
      <p class="sl-desc">{$description}</p>
      {$reasonHtml}
      <p class="sl-msg">{$message}</p>
      {$requestBtnHtml}
      {$supportHtml}
    </div>
    <div class="sl-footer">
      <div class="sl-footer-row">
        <span>{$footerLabel}</span>
        {$footerLogoTag}
        <span class="sl-footer-brand">{$footerBrand}</span>
      </div>
      <div class="sl-device-line">{$deviceLine}</div>
    </div>
  </div>
  <script>
  (function() {
    var openBtn = document.getElementById('sl-req-open-btn');
    var form = document.getElementById('sl-req-form');
    var cancelBtn = document.getElementById('sl-req-cancel');
    var submitBtn = document.getElementById('sl-req-submit');
    var statusEl = document.getElementById('sl-req-status');
    var endpoint = '{$reqEndpoint}';
    var basePayload = {$payloadJson};
    if (!openBtn || !form) return;

    openBtn.addEventListener('click', function() {
      openBtn.style.display = 'none';
      form.style.display = 'block';
    });
    cancelBtn.addEventListener('click', function() {
      form.style.display = 'none';
      openBtn.style.display = 'block';
    });
    form.addEventListener('submit', function(ev) {
      ev.preventDefault();
      if (endpoint === 'PREVIEW') {
        form.style.display = 'none';
        statusEl.className = 'sl-req-status ok';
        statusEl.textContent = 'Preview mode: In live browsing, this sends an email to your admin and logs the request.';
        statusEl.style.display = 'block';
        return;
      }
      submitBtn.disabled = true;
      submitBtn.textContent = 'Sending...';
      var payload = Object.assign({}, basePayload, {
        requester_name: document.getElementById('sl-req-name').value || '',
        requester_note: document.getElementById('sl-req-note').value || ''
      });
      fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      })
      .then(function(r) { return r.json(); })
      .then(function(data) {
        form.style.display = 'none';
        statusEl.style.display = 'block';
        if (data && data.ok) {
          statusEl.className = 'sl-req-status ok';
          statusEl.textContent = 'Access request submitted. Your administrator has been notified.';
        } else {
          statusEl.className = 'sl-req-status err';
          statusEl.textContent = (data && data.error) ? data.error : 'Could not send request. Please contact your administrator.';
        }
      })
      .catch(function() {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Send Request to Admin';
        statusEl.style.display = 'block';
        statusEl.className = 'sl-req-status err';
        statusEl.textContent = 'Unable to reach the admin server. Please try again later.';
      });
    });
  })();
  </script>
</body>
</html>
HTML;
}
