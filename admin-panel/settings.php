<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/github_updater.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'save_general') {
        set_setting('default_policy', ($_POST['default_policy'] ?? 'allow') === 'block' ? 'block' : 'allow');
        set_setting('offline_mode', ($_POST['offline_mode'] ?? 'block') === 'allow' ? 'allow' : 'block');
        set_setting('log_allowed', !empty($_POST['log_allowed']) ? '1' : '0');
        set_setting('log_retention', (string)max(500, (int)($_POST['log_retention'] ?? 10000)));
        set_setting('bypass_hosts', trim((string)($_POST['bypass_hosts'] ?? '')));
        flash('success', 'General settings saved.');
    } elseif ($op === 'save_email') {
        set_setting('admin_email', trim((string)($_POST['admin_email'] ?? '')));
        set_setting('mail_from', trim((string)($_POST['mail_from'] ?? 'noreply@streamline-filter.local')));
        set_setting('mail_subject', trim((string)($_POST['mail_subject'] ?? 'Streamline Access Request: {{HOST}}')));
        set_setting('smtp_enabled', !empty($_POST['smtp_enabled']) ? '1' : '0');
        set_setting('smtp_host', trim((string)($_POST['smtp_host'] ?? '')));
        set_setting('smtp_port', (string)max(1, (int)($_POST['smtp_port'] ?? 587)));
        set_setting('smtp_user', trim((string)($_POST['smtp_user'] ?? '')));
        if (($_POST['smtp_pass'] ?? '') !== '') {
            set_setting('smtp_pass', (string)$_POST['smtp_pass']);
        }
        set_setting('smtp_encryption', in_array($_POST['smtp_encryption'] ?? '', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_encryption'] : 'tls');
        flash('success', 'Email notification settings saved.');
    } elseif ($op === 'test_email') {
        $to = trim(get_setting('admin_email', ''));
        $res = send_admin_email($to, 'Streamline Test Email', "This is a test notification from your Streamline Internet Filter Admin Panel.\n\nIf you received this, Request Access emails are working!");
        if ($res['ok']) {
            flash('success', "Test email sent to $to.");
        } else {
            flash('error', 'Test email failed: ' . $res['error']);
        }
    } elseif ($op === 'regen_key') {
        set_setting('api_key', bin2hex(random_bytes(24)));
        flash('success', 'New API key generated. Update your Windows 11 Streamline clients with the new key.');
    } elseif ($op === 'save_github') {
        set_setting('github_repo', trim((string)($_POST['github_repo'] ?? 'mossdrive/streamline')));
        set_setting('github_branch', trim((string)($_POST['github_branch'] ?? 'main')) ?: 'main');
        set_setting('github_subdir', trim((string)($_POST['github_subdir'] ?? 'admin-panel')));
        if (($_POST['github_token'] ?? '') !== '') {
            set_setting('github_token', trim((string)$_POST['github_token']));
        } elseif (!empty($_POST['clear_github_token'])) {
            set_setting('github_token', '');
        }
        flash('success', 'GitHub update settings saved.');
    } elseif ($op === 'github_check') {
        $res = github_check_latest(
            get_setting('github_repo', 'mossdrive/streamline'),
            get_setting('github_branch', 'main'),
            get_setting('github_token', '')
        );
        if ($res['ok']) {
            $cur = get_setting('github_last_sha', '');
            $status = ($cur !== '' && $cur === $res['sha']) ? 'Already up to date' : 'Update available';
            $firstLine = strtok($res['message'], "\r\n") ?: '';
            flash('success', "$status — Latest commit: {$res['short_sha']} (\"$firstLine\")");
        } else {
            flash('error', 'GitHub check failed: ' . $res['error']);
        }
    } elseif ($op === 'github_pull') {
        $res = github_pull_update(
            get_setting('github_repo', 'mossdrive/streamline'),
            get_setting('github_branch', 'main'),
            get_setting('github_subdir', 'admin-panel'),
            get_setting('github_token', '')
        );
        if ($res['ok']) {
            flash('success', "Updated {$res['updated']} files from GitHub ({$res['short_sha']}). Your database and uploads were preserved.");
        } else {
            flash('error', 'GitHub pull failed: ' . $res['error']);
        }
    } elseif ($op === 'change_password') {
        $current = (string)($_POST['current_password'] ?? '');
        $new1    = (string)($_POST['new_password'] ?? '');
        $new2    = (string)($_POST['confirm_password'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ?');
        $stmt->execute([$_SESSION['admin_user_id']]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($current, $user['password_hash'])) {
            flash('error', 'Current password is incorrect.');
        } elseif (strlen($new1) < 8) {
            flash('error', 'New password must be at least 8 characters.');
        } elseif ($new1 !== $new2) {
            flash('error', 'New passwords do not match.');
        } else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($new1, PASSWORD_DEFAULT), $user['id']]);
            set_setting('must_change_password', '0');
            flash('success', 'Admin password updated.');
        }
    }

    header('Location: settings.php');
    exit;
}

$s = get_all_settings(true);
render_header('Settings', 'settings');
?>

<div class="grid-2">
  <div class="card">
    <div class="card-title">General Filter Settings</div>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="save_general">
      <div class="form-group">
        <label>Default Policy</label>
        <select name="default_policy" class="form-control">
          <option value="allow" <?= ($s['default_policy'] ?? 'allow') === 'allow' ? 'selected' : '' ?>>Allow All Except Blocked (Blacklist)</option>
          <option value="block" <?= ($s['default_policy'] ?? '') === 'block' ? 'selected' : '' ?>>Block All Except Allowed (Whitelist)</option>
        </select>
      </div>
      <div class="form-group">
        <label>Offline Behavior (Admin Panel Unreachable)</label>
        <select name="offline_mode" class="form-control">
          <option value="block" <?= ($s['offline_mode'] ?? 'block') === 'block' ? 'selected' : '' ?>>Block Traffic (Strict)</option>
          <option value="allow" <?= ($s['offline_mode'] ?? '') === 'allow' ? 'selected' : '' ?>>Allow Traffic (Fail-Open)</option>
        </select>
      </div>
      <label class="checkbox-row">
        <input type="checkbox" name="log_allowed" value="1" <?= ($s['log_allowed'] ?? '1') === '1' ? 'checked' : '' ?>>
        <span>Log allowed requests as well as blocked requests</span>
      </label>
      <div class="form-group">
        <label>Log Retention (max rows kept)</label>
        <input type="number" name="log_retention" class="form-control" min="500" max="500000" value="<?= e($s['log_retention'] ?? '10000') ?>">
      </div>
      <div class="form-group">
        <label>HTTPS Bypass Hosts (one per line — skipped from TLS inspection)</label>
        <textarea name="bypass_hosts" rows="6" class="form-control mono"><?= e($s['bypass_hosts'] ?? '') ?></textarea>
      </div>
      <button type="submit" class="btn">Save General Settings</button>
    </form>
  </div>

  <div class="card">
    <div class="card-title">Request Access Email Notifications</div>
    <p class="card-sub">When a user clicks "Request Access" on the block page, Streamline sends an email here.</p>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="save_email">
      <div class="form-group">
        <label>Admin Notification Email</label>
        <input type="email" name="admin_email" class="form-control" placeholder="admin@yourdomain.com" value="<?= e($s['admin_email'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>From Email Address</label>
        <input type="email" name="mail_from" class="form-control" value="<?= e($s['mail_from'] ?? '') ?>">
      </div>
      <div class="form-group">
        <label>Email Subject Template</label>
        <input type="text" name="mail_subject" class="form-control" value="<?= e($s['mail_subject'] ?? 'Streamline Access Request: {{HOST}}') ?>">
      </div>
      <label class="checkbox-row">
        <input type="checkbox" name="smtp_enabled" value="1" <?= ($s['smtp_enabled'] ?? '0') === '1' ? 'checked' : '' ?>>
        <span>Use custom SMTP server (leave unchecked to use your web host's default PHP mail)</span>
      </label>
      <div class="form-grid">
        <div class="form-group">
          <label>SMTP Host</label>
          <input type="text" name="smtp_host" class="form-control" placeholder="smtp.gmail.com" value="<?= e($s['smtp_host'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label>SMTP Port</label>
          <input type="number" name="smtp_port" class="form-control" value="<?= e($s['smtp_port'] ?? '587') ?>">
        </div>
        <div class="form-group">
          <label>Encryption</label>
          <select name="smtp_encryption" class="form-control">
            <option value="tls" <?= ($s['smtp_encryption'] ?? 'tls') === 'tls' ? 'selected' : '' ?>>STARTTLS (587)</option>
            <option value="ssl" <?= ($s['smtp_encryption'] ?? '') === 'ssl' ? 'selected' : '' ?>>SSL/TLS (465)</option>
            <option value="none" <?= ($s['smtp_encryption'] ?? '') === 'none' ? 'selected' : '' ?>>None</option>
          </select>
        </div>
      </div>
      <div class="form-grid">
        <div class="form-group">
          <label>SMTP Username</label>
          <input type="text" name="smtp_user" class="form-control" value="<?= e($s['smtp_user'] ?? '') ?>">
        </div>
        <div class="form-group">
          <label>SMTP Password (leave blank to keep current)</label>
          <input type="password" name="smtp_pass" class="form-control" placeholder="<?= !empty($s['smtp_pass']) ? '••••••••' : '' ?>">
        </div>
      </div>
      <button type="submit" class="btn">Save Email Settings</button>
    </form>
    <form method="post" style="margin-top:10px;">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="test_email">
      <button type="submit" class="btn btn-secondary btn-sm">Send Test Email</button>
    </form>
  </div>
</div>

<div class="grid-2">
  <div class="card">
    <div class="card-title">Client API Key</div>
    <p class="card-sub">Shared secret used by Streamline Windows 11 clients to authenticate with this admin console.</p>
    <div class="copy-box" style="margin-bottom:14px;">
      <code id="settings-key"><?= e($s['api_key'] ?? '') ?></code>
      <button type="button" class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('settings-key').textContent)">Copy</button>
    </div>
    <form method="post" onsubmit="return confirm('Regenerate API key? Existing clients will need the new key.');">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="regen_key">
      <button type="submit" class="btn btn-danger btn-sm">Regenerate API Key</button>
    </form>
  </div>

  <div class="card" id="password">
    <div class="card-title">Change Admin Password</div>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="change_password">
      <div class="form-group">
        <label>Current Password</label>
        <input type="password" name="current_password" class="form-control" required>
      </div>
      <div class="form-group">
        <label>New Password (min 8 characters)</label>
        <input type="password" name="new_password" class="form-control" minlength="8" required>
      </div>
      <div class="form-group">
        <label>Confirm New Password</label>
        <input type="password" name="confirm_password" class="form-control" minlength="8" required>
      </div>
      <button type="submit" class="btn">Update Password</button>
    </form>
  </div>
</div>

<div class="card" id="github-update">
  <div class="card-title">Update from GitHub</div>
  <p class="card-sub">Pull the latest Admin Panel files directly from GitHub without overwriting your database (<span class="mono">data/</span>) or uploaded logos (<span class="mono">assets/uploads/</span>).</p>
  <?php if (!empty($s['github_last_sha'])): ?>
    <p style="font-size:13px; color:var(--muted); margin-bottom:14px;">
      Last pulled commit: <span class="mono"><strong><?= e(substr($s['github_last_sha'], 0, 7)) ?></strong></span>
      <?php if (!empty($s['github_last_updated'])): ?>
        (<?= e($s['github_last_updated']) ?>)
      <?php endif; ?>
    </p>
  <?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="op" value="save_github">
    <div class="form-grid">
      <div class="form-group">
        <label>GitHub Repository (owner/repo)</label>
        <input type="text" name="github_repo" class="form-control" value="<?= e($s['github_repo'] ?? 'mossdrive/streamline') ?>" required>
      </div>
      <div class="form-group">
        <label>Branch</label>
        <input type="text" name="github_branch" class="form-control" value="<?= e($s['github_branch'] ?? 'main') ?>" required>
      </div>
      <div class="form-group">
        <label>Subfolder in Repo</label>
        <input type="text" name="github_subdir" class="form-control" value="<?= e($s['github_subdir'] ?? 'admin-panel') ?>">
      </div>
      <div class="form-group">
        <label>GitHub Token (only needed for private repos)</label>
        <input type="password" name="github_token" class="form-control" placeholder="<?= !empty($s['github_token']) ? '•••••••• (saved)' : 'Leave blank for public repo' ?>">
      </div>
    </div>
    <?php if (!empty($s['github_token'])): ?>
      <label class="checkbox-row">
        <input type="checkbox" name="clear_github_token" value="1">
        <span>Clear saved GitHub token</span>
      </label>
    <?php endif; ?>
    <div class="actions-inline">
      <button type="submit" class="btn btn-secondary">Save GitHub Settings</button>
    </div>
  </form>
  <div class="actions-inline" style="margin-top:12px;">
    <form method="post" style="display:inline;">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="github_check">
      <button type="submit" class="btn btn-secondary">Check for Updates</button>
    </form>
    <form method="post" style="display:inline;" onsubmit="return confirm('Pull the latest Admin Panel files from GitHub? Your database and settings will be preserved.');">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="github_pull">
      <button type="submit" class="btn btn-success">Pull Latest from GitHub</button>
    </form>
  </div>
</div>

<?php render_footer(); ?>
