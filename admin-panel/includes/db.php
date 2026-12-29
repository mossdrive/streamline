<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dataDir = dirname(__DIR__) . '/data';
    if (!is_dir($dataDir)) {
        mkdir($dataDir, 0755, true);
    }

    $dbPath = $dataDir . '/streamline.sqlite';
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA synchronous = NORMAL;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');
    $pdo->exec('PRAGMA foreign_keys = ON;');

    init_schema($pdo);
    return $pdo;
}

function init_schema(PDO $pdo): void
{
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT NOT NULL
        );

        CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE NOT NULL,
            password_hash TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS devices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            device_id TEXT UNIQUE NOT NULL,
            hostname TEXT NOT NULL DEFAULT '',
            windows_user TEXT NOT NULL DEFAULT '',
            ip_address TEXT NOT NULL DEFAULT '',
            client_version TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'active',
            policy_override TEXT NOT NULL DEFAULT '',
            notes TEXT NOT NULL DEFAULT '',
            last_seen TEXT NOT NULL DEFAULT (datetime('now')),
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS url_rules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action TEXT NOT NULL CHECK(action IN ('allow', 'block')),
            match_type TEXT NOT NULL CHECK(match_type IN ('domain', 'wildcard', 'exact', 'regex')),
            pattern TEXT NOT NULL,
            category TEXT NOT NULL DEFAULT '',
            device_id TEXT NOT NULL DEFAULT '',
            skip_content_filter INTEGER NOT NULL DEFAULT 0,
            enabled INTEGER NOT NULL DEFAULT 1,
            notes TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS content_rules (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            action TEXT NOT NULL CHECK(action IN ('allow', 'block')),
            mime_pattern TEXT NOT NULL,
            label TEXT NOT NULL DEFAULT '',
            device_id TEXT NOT NULL DEFAULT '',
            enabled INTEGER NOT NULL DEFAULT 1,
            notes TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS request_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            device_id TEXT NOT NULL DEFAULT '',
            hostname TEXT NOT NULL DEFAULT '',
            url TEXT NOT NULL,
            host TEXT NOT NULL DEFAULT '',
            method TEXT NOT NULL DEFAULT 'GET',
            content_type TEXT NOT NULL DEFAULT '',
            stage TEXT NOT NULL DEFAULT 'request',
            decision TEXT NOT NULL CHECK(decision IN ('allow', 'block')),
            reason TEXT NOT NULL DEFAULT '',
            matched_rule TEXT NOT NULL DEFAULT '',
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE TABLE IF NOT EXISTS access_requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            device_id TEXT NOT NULL DEFAULT '',
            hostname TEXT NOT NULL DEFAULT '',
            url TEXT NOT NULL,
            host TEXT NOT NULL DEFAULT '',
            reason TEXT NOT NULL DEFAULT '',
            matched_rule TEXT NOT NULL DEFAULT '',
            content_type TEXT NOT NULL DEFAULT '',
            requester_name TEXT NOT NULL DEFAULT '',
            requester_note TEXT NOT NULL DEFAULT '',
            status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('pending', 'approved', 'dismissed')),
            email_sent INTEGER NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL DEFAULT (datetime('now'))
        );

        CREATE INDEX IF NOT EXISTS idx_logs_created ON request_logs(created_at DESC);
        CREATE INDEX IF NOT EXISTS idx_logs_decision ON request_logs(decision);
        CREATE INDEX IF NOT EXISTS idx_logs_device ON request_logs(device_id);
        CREATE INDEX IF NOT EXISTS idx_url_rules_enabled ON url_rules(enabled, device_id);
        CREATE INDEX IF NOT EXISTS idx_content_rules_enabled ON content_rules(enabled, device_id);
        CREATE INDEX IF NOT EXISTS idx_access_requests_status ON access_requests(status, created_at DESC);
    ");

    $userCount = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($userCount === 0) {
        $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
        $stmt->execute(['admin', password_hash('Streamline2026!', PASSWORD_DEFAULT)]);
    }

    $defaults = [
        'api_key' => bin2hex(random_bytes(24)),
        'default_policy' => 'allow',
        'offline_mode' => 'block',
        'log_allowed' => '1',
        'log_retention' => '10000',
        'bypass_hosts' => "localhost\n127.0.0.1\n*.windowsupdate.com\n*.update.microsoft.com\n*.microsoftonline.com\nocsp.digicert.com\ncrl3.digicert.com\nocsp.pki.goog",
        'must_change_password' => '1',

        // Email settings for Request Access notifications
        'admin_email' => '',
        'mail_from' => 'noreply@streamline-filter.local',
        'mail_subject' => 'Streamline Access Request: {{HOST}}',
        'smtp_enabled' => '0',
        'smtp_host' => '',
        'smtp_port' => '587',
        'smtp_user' => '',
        'smtp_pass' => '',
        'smtp_encryption' => 'tls',

        // Configurable Block Page settings (matching Streamline design)
        'bp_mode' => 'visual',
        'bp_title' => 'You Are Protected! — Streamline',
        'bp_top_heading' => 'You Are Protected!',
        'bp_heading' => 'Content filtering has stopped access to this web page:',
        'bp_description' => 'This web page has been identified as potentially containing restricted content.',
        'bp_message' => 'Streamline is helping to shield you while on the internet. You can send a request directly to your Streamline Account Administrator for this web page to be allowed.',
        'bp_button_text' => 'Request Access',
        'bp_support_text' => 'If you see this message regularly, we can help!',
        'bp_support_link_text' => 'Contact Support',
        'bp_support_url' => 'mailto:',
        'bp_support_suffix' => 'for assistance on how to configure access.',
        'bp_footer_brand' => 'Streamline',
        'bp_footer_label' => 'PROTECTION FEATURES PROVIDED BY',
        'bp_accent_color' => '#139e0e',
        'bp_button_color' => '#4cae4c',
        'bp_bg_color' => '#f8f9fa',
        'bp_logo_mode' => 'default',
        'bp_logo_url' => '',
        'bp_show_url' => '1',
        'bp_show_reason' => '1',
        'bp_show_request_btn' => '1',
        'bp_show_support' => '1',
        'bp_custom_html' => '',

        // GitHub Updater settings
        'github_repo' => 'mossdrive/streamline',
        'github_branch' => 'main',
        'github_subdir' => 'admin-panel',
        'github_token' => '',
        'github_last_sha' => '',
        'github_last_updated' => '',

        // Windows Client Push Update settings
        'client_latest_version' => '1.1.0',
        'client_update_url' => '',
        'client_update_file' => '',
        'client_update_sha256' => '',
        'client_update_notes' => '',
        'client_update_pushed_at' => '',
    ];

    $insert = $pdo->prepare('INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)');
    foreach ($defaults as $k => $v) {
        $insert->execute([$k, $v]);
    }

    // Safe migrations for existing databases
    $deviceCols = array_column($pdo->query('PRAGMA table_info(devices)')->fetchAll(), 'name');
    if (!in_array('force_update', $deviceCols, true)) {
        $pdo->exec("ALTER TABLE devices ADD COLUMN force_update INTEGER NOT NULL DEFAULT 0");
    }
    if (!in_array('update_status', $deviceCols, true)) {
        $pdo->exec("ALTER TABLE devices ADD COLUMN update_status TEXT NOT NULL DEFAULT ''");
    }

    // Seed default URL and Content-Type filter catalogs on fresh install
    $seeded = $pdo->query("SELECT value FROM settings WHERE key = 'defaults_seeded'")->fetchColumn();
    if ($seeded !== '1') {
        require_once __DIR__ . '/default_filters.php';
        seed_default_filters($pdo, false);
        $insert->execute(['defaults_seeded', '1']);
    }
}

function get_all_settings(bool $fresh = false): array
{
    static $cache = null;
    if ($cache === null || $fresh) {
        $cache = [];
        $rows = db()->query('SELECT key, value FROM settings')->fetchAll();
        foreach ($rows as $row) {
            $cache[$row['key']] = $row['value'];
        }
    }
    return $cache;
}

function get_setting(string $key, string $default = ''): string
{
    $all = get_all_settings();
    return $all[$key] ?? $default;
}

function set_setting(string $key, string $value): void
{
    $stmt = db()->prepare('INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value');
    $stmt->execute([$key, $value]);
    get_all_settings(true);
}
