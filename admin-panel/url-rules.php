<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'add') {
        $action = ($_POST['action'] ?? 'block') === 'allow' ? 'allow' : 'block';
        $matchType = in_array($_POST['match_type'] ?? '', ['domain', 'wildcard', 'exact', 'regex'], true)
            ? $_POST['match_type'] : 'domain';
        $pattern = trim((string)($_POST['pattern'] ?? ''));
        $category = trim((string)($_POST['category'] ?? ''));
        $deviceId = trim((string)($_POST['device_id'] ?? ''));
        $skipCt = !empty($_POST['skip_content_filter']) ? 1 : 0;
        $notes = trim((string)($_POST['notes'] ?? ''));

        if ($pattern === '') {
            flash('error', 'Please enter a domain or URL pattern.');
        } else {
            $stmt = $pdo->prepare('INSERT INTO url_rules (action, match_type, pattern, category, device_id, skip_content_filter, enabled, notes) VALUES (?, ?, ?, ?, ?, ?, 1, ?)');
            $stmt->execute([$action, $matchType, $pattern, $category, $deviceId, $skipCt, $notes]);
            flash('success', "URL rule added: $action $pattern");
        }
        header('Location: url-rules.php');
        exit;
    }

    if ($op === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE url_rules SET enabled = CASE WHEN enabled = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([$id]);
        header('Location: url-rules.php');
        exit;
    }

    if ($op === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM url_rules WHERE id = ?')->execute([$id]);
        flash('success', 'Rule deleted.');
        header('Location: url-rules.php');
        exit;
    }
}

$devices = $pdo->query('SELECT device_id, hostname FROM devices ORDER BY hostname ASC')->fetchAll();
$rules = $pdo->query('SELECT * FROM url_rules ORDER BY id DESC')->fetchAll();

render_header('URL Rules', 'url-rules');
?>

<div class="card">
  <div class="card-title">Add URL / Domain Rule</div>
  <p class="card-sub">Allow rules take precedence over block rules. Use "Domain" to match a domain and all of its subdomains (e.g. <span class="mono">facebook.com</span> matches <span class="mono">www.facebook.com</span>).</p>
  <form method="post">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="op" value="add">
    <div class="form-grid">
      <div class="form-group">
        <label>Action</label>
        <select name="action" class="form-control">
          <option value="block">Block</option>
          <option value="allow">Allow</option>
        </select>
      </div>
      <div class="form-group">
        <label>Match Type</label>
        <select name="match_type" class="form-control">
          <option value="domain">Domain &amp; Subdomains</option>
          <option value="wildcard">Wildcard (* and ?)</option>
          <option value="exact">Exact URL</option>
          <option value="regex">Regex</option>
        </select>
      </div>
      <div class="form-group">
        <label>Domain or URL Pattern</label>
        <input type="text" name="pattern" class="form-control" placeholder="e.g. facebook.com or *youtube*/shorts*" required>
      </div>
      <div class="form-group">
        <label>Classification / Category (shown on block page)</label>
        <input type="text" name="category" class="form-control" placeholder="e.g. Social Networking">
      </div>
      <div class="form-group">
        <label>Applies To</label>
        <select name="device_id" class="form-control">
          <option value="">All Devices (Global)</option>
          <?php foreach ($devices as $d): ?>
            <option value="<?= e($d['device_id']) ?>"><?= e($d['hostname'] ?: $d['device_id']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label>Notes (optional)</label>
        <input type="text" name="notes" class="form-control" placeholder="Internal note">
      </div>
    </div>
    <label class="checkbox-row">
      <input type="checkbox" name="skip_content_filter" value="1">
      <span>For Allow rules: also bypass Content-Type filtering on matching URLs</span>
    </label>
    <button type="submit" class="btn">Add URL Rule</button>
  </form>
</div>

<div class="card">
  <div class="card-title">Configured URL Rules (<?= count($rules) ?>)</div>
  <?php if (!$rules): ?>
    <p style="color:var(--muted);">No URL rules yet. Add one above to start filtering.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Action</th>
            <th>Match</th>
            <th>Pattern</th>
            <th>Classification</th>
            <th>Scope</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rules as $r): ?>
            <tr>
              <td><span class="badge badge-<?= e($r['action']) ?>"><?= e($r['action']) ?></span></td>
              <td><?= e($r['match_type']) ?></td>
              <td class="mono"><?= e($r['pattern']) ?></td>
              <td><?= e($r['category'] ?: '—') ?></td>
              <td><?= $r['device_id'] === '' ? 'All Devices' : e($r['device_id']) ?></td>
              <td><span class="badge <?= $r['enabled'] ? 'badge-active' : 'badge-muted' ?>"><?= $r['enabled'] ? 'Enabled' : 'Disabled' ?></span></td>
              <td>
                <div class="actions-inline">
                  <form method="post" style="display:inline;">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="op" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-secondary"><?= $r['enabled'] ? 'Disable' : 'Enable' ?></button>
                  </form>
                  <form method="post" style="display:inline;" onsubmit="return confirm('Delete this rule?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php render_footer(); ?>
