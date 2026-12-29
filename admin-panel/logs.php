<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'quick_url_rule') {
        $action = ($_POST['action'] ?? 'block') === 'allow' ? 'allow' : 'block';
        $host = trim((string)($_POST['host'] ?? ''));
        if ($host !== '') {
            $pdo->prepare('INSERT INTO url_rules (action, match_type, pattern, category, device_id, enabled, notes) VALUES (?, ?, ?, ?, ?, 1, ?)')
                ->execute([$action, 'domain', $host, '', '', 'Added from Request Logs']);
            flash('success', "Added $action rule for domain $host.");
        }
    } elseif ($op === 'quick_ct_rule') {
        $ct = trim((string)($_POST['content_type'] ?? ''));
        if ($ct !== '') {
            $pdo->prepare('INSERT INTO content_rules (action, mime_pattern, label, device_id, enabled, notes) VALUES (?, ?, ?, ?, 1, ?)')
                ->execute(['block', $ct, $ct, '', 'Added from Request Logs']);
            flash('success', "Added block rule for content type $ct.");
        }
    } elseif ($op === 'clear_logs') {
        $pdo->exec('DELETE FROM request_logs');
        flash('success', 'All request logs cleared.');
    }

    header('Location: logs.php');
    exit;
}

$decision = $_GET['decision'] ?? 'all';
$search   = trim((string)($_GET['q'] ?? ''));
$where = [];
$params = [];

if ($decision === 'block' || $decision === 'allow') {
    $where[] = 'decision = ?';
    $params[] = $decision;
}
if ($search !== '') {
    $where[] = '(url LIKE ? OR host LIKE ? OR hostname LIKE ? OR content_type LIKE ? OR reason LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

$sql = 'SELECT * FROM request_logs' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY id DESC LIMIT 200';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

render_header('Request Logs', 'logs');
?>

<div class="card">
  <form method="get" class="actions-inline" style="justify-content:space-between;">
    <div class="actions-inline" style="flex:1;">
      <select name="decision" class="form-control" style="width:auto;">
        <option value="all" <?= $decision === 'all' ? 'selected' : '' ?>>All Decisions</option>
        <option value="block" <?= $decision === 'block' ? 'selected' : '' ?>>Blocked Only</option>
        <option value="allow" <?= $decision === 'allow' ? 'selected' : '' ?>>Allowed Only</option>
      </select>
      <input type="text" name="q" class="form-control" style="max-width:340px;" placeholder="Search URL, domain, device, or MIME type..." value="<?= e($search) ?>">
      <button type="submit" class="btn">Filter</button>
      <a href="logs.php" class="btn btn-secondary">Reset</a>
    </div>
  </form>
  <form method="post" style="margin-top:12px;" onsubmit="return confirm('Clear all request logs?');">
    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
    <input type="hidden" name="op" value="clear_logs">
    <button type="submit" class="btn btn-sm btn-danger">Clear All Logs</button>
  </form>
</div>

<div class="card">
  <div class="card-title">Latest Requests (showing up to 200)</div>
  <?php if (!$logs): ?>
    <p style="color:var(--muted);">No matching log entries.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Time</th>
            <th>Device</th>
            <th>Decision</th>
            <th>URL</th>
            <th>Content Type</th>
            <th>Reason</th>
            <th>Quick Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($logs as $row): ?>
            <tr>
              <td><?= e(time_ago($row['created_at'])) ?></td>
              <td><?= e($row['hostname'] ?: $row['device_id']) ?></td>
              <td><span class="badge badge-<?= e($row['decision']) ?>"><?= e($row['decision']) ?></span></td>
              <td class="mono truncate" title="<?= e($row['url']) ?>"><?= e($row['url']) ?></td>
              <td class="mono"><?= e($row['content_type'] ?: '—') ?></td>
              <td><?= e($row['reason']) ?></td>
              <td>
                <div class="actions-inline">
                  <?php if ($row['host']): ?>
                    <form method="post" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="op" value="quick_url_rule">
                      <input type="hidden" name="action" value="<?= $row['decision'] === 'block' ? 'allow' : 'block' ?>">
                      <input type="hidden" name="host" value="<?= e($row['host']) ?>">
                      <button type="submit" class="btn btn-sm <?= $row['decision'] === 'block' ? 'btn-success' : 'btn-danger' ?>">
                        <?= $row['decision'] === 'block' ? 'Allow Domain' : 'Block Domain' ?>
                      </button>
                    </form>
                  <?php endif; ?>
                  <?php if ($row['content_type'] && $row['decision'] === 'allow'): ?>
                    <form method="post" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="op" value="quick_ct_rule">
                      <input type="hidden" name="content_type" value="<?= e($row['content_type']) ?>">
                      <button type="submit" class="btn btn-sm btn-secondary">Block MIME</button>
                    </form>
                  <?php endif; ?>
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
