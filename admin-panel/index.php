<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_auth();

$pdo = db();

// Handle quick policy toggle from dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'quick_policy') {
        $dp = ($_POST['default_policy'] ?? 'allow') === 'block' ? 'block' : 'allow';
        $om = ($_POST['offline_mode'] ?? 'block') === 'allow' ? 'allow' : 'block';
        set_setting('default_policy', $dp);
        set_setting('offline_mode', $om);
        flash('success', 'Filter policy updated.');
        header('Location: index.php');
        exit;
    }
}

$totalToday   = (int)$pdo->query("SELECT COUNT(*) FROM request_logs WHERE created_at >= datetime('now', '-1 day')")->fetchColumn();
$blockedToday = (int)$pdo->query("SELECT COUNT(*) FROM request_logs WHERE decision = 'block' AND created_at >= datetime('now', '-1 day')")->fetchColumn();
$deviceCount  = (int)$pdo->query("SELECT COUNT(*) FROM devices")->fetchColumn();
$activeDevices = (int)$pdo->query("SELECT COUNT(*) FROM devices WHERE last_seen >= datetime('now', '-15 minutes')")->fetchColumn();
$urlRuleCount = (int)$pdo->query("SELECT COUNT(*) FROM url_rules WHERE enabled = 1")->fetchColumn();
$ctRuleCount  = (int)$pdo->query("SELECT COUNT(*) FROM content_rules WHERE enabled = 1")->fetchColumn();
$pendingReqs  = (int)$pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'pending'")->fetchColumn();

$recentBlocked = $pdo->query("
    SELECT * FROM request_logs
    WHERE decision = 'block'
    ORDER BY id DESC
    LIMIT 12
")->fetchAll();

$defaultPolicy = get_setting('default_policy', 'allow');
$offlineMode   = get_setting('offline_mode', 'block');

render_header('Dashboard', 'dashboard');
?>

<div class="stats-grid">
  <div class="stat-card">
    <div class="stat-label">Requests (24h)</div>
    <div class="stat-value"><?= number_format($totalToday) ?></div>
    <div class="stat-sub"><?= number_format($blockedToday) ?> blocked</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Active Rules</div>
    <div class="stat-value"><?= $urlRuleCount + $ctRuleCount ?></div>
    <div class="stat-sub"><?= $urlRuleCount ?> URL &middot; <?= $ctRuleCount ?> Content-Type</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Connected Devices</div>
    <div class="stat-value"><?= $deviceCount ?></div>
    <div class="stat-sub"><?= $activeDevices ?> seen in last 15m</div>
  </div>
  <div class="stat-card">
    <div class="stat-label">Access Requests</div>
    <div class="stat-value"><?= $pendingReqs ?></div>
    <div class="stat-sub"><a href="requests.php">Review pending requests</a></div>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-title">Global Filter Policy</div>
    <p class="card-sub">Changes take effect immediately on all Streamline Windows 11 clients.</p>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="action" value="quick_policy">
      <div class="form-group">
        <label for="default_policy">Default Policy (when no URL rule matches)</label>
        <select id="default_policy" name="default_policy" class="form-control">
          <option value="allow" <?= $defaultPolicy === 'allow' ? 'selected' : '' ?>>Allow all except blocked rules (Blacklist Mode)</option>
          <option value="block" <?= $defaultPolicy === 'block' ? 'selected' : '' ?>>Block all except allowed rules (Whitelist Mode)</option>
        </select>
      </div>
      <div class="form-group">
        <label for="offline_mode">If Admin Panel is Unreachable</label>
        <select id="offline_mode" name="offline_mode" class="form-control">
          <option value="block" <?= $offlineMode === 'block' ? 'selected' : '' ?>>Block web traffic (Strict / Fail-Closed)</option>
          <option value="allow" <?= $offlineMode === 'allow' ? 'selected' : '' ?>>Allow web traffic (Fail-Open)</option>
        </select>
      </div>
      <button type="submit" class="btn">Save Policy</button>
    </form>
  </div>

  <div class="card">
    <div class="card-title">Windows 11 Client Setup</div>
    <p class="card-sub">Enter these two values during the Streamline Windows installer wizard.</p>
    <div class="form-group">
      <label>Admin Panel URL</label>
      <div class="copy-box">
        <code id="setup-url"><?= e(current_base_url()) ?></code>
        <button type="button" class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('setup-url').textContent)">Copy</button>
      </div>
    </div>
    <div class="form-group">
      <label>API Key</label>
      <div class="copy-box">
        <code id="setup-key"><?= e(get_setting('api_key')) ?></code>
        <button type="button" class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('setup-key').textContent)">Copy</button>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-title">Recent Blocked Requests</div>
  <?php if (!$recentBlocked): ?>
    <p style="color:var(--muted);">No blocked requests recorded yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Time</th>
            <th>Device</th>
            <th>URL</th>
            <th>Content Type</th>
            <th>Reason</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recentBlocked as $row): ?>
            <tr>
              <td><?= e(time_ago($row['created_at'])) ?></td>
              <td><?= e($row['hostname'] ?: $row['device_id']) ?></td>
              <td class="mono truncate" title="<?= e($row['url']) ?>"><?= e($row['url']) ?></td>
              <td class="mono"><?= e($row['content_type'] ?: '—') ?></td>
              <td><?= e($row['reason']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
