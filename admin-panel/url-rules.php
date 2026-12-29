<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/default_filters.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'toggle_category') {
        $cat = trim((string)($_POST['category'] ?? ''));
        $enable = ($_POST['enable'] ?? '1') === '1' ? 1 : 0;
        if ($cat !== '') {
            $pdo->prepare("UPDATE url_rules SET enabled = ? WHERE category = ? AND action = 'block'")->execute([$enable, $cat]);
            flash('success', ($enable ? 'Enabled' : 'Disabled') . " all block rules in category: $cat.");
        }
        header('Location: url-rules.php');
        exit;
    }

    if ($op === 'restore_defaults') {
        $added = seed_default_filters($pdo, true);
        flash('success', "Restored default filter lists ({$added['url']} URL rules added).");
        header('Location: url-rules.php');
        exit;
    }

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
        header('Location: url-rules.php' . (!empty($_POST['return_cat']) ? '?cat=' . urlencode($_POST['return_cat']) : ''));
        exit;
    }

    if ($op === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM url_rules WHERE id = ?')->execute([$id]);
        flash('success', 'Rule deleted.');
        header('Location: url-rules.php' . (!empty($_POST['return_cat']) ? '?cat=' . urlencode($_POST['return_cat']) : ''));
        exit;
    }
}

$devices = $pdo->query('SELECT device_id, hostname FROM devices ORDER BY hostname ASC')->fetchAll();

// Category summary for one-click toggles
$catRows = $pdo->query("
    SELECT category,
           COUNT(*) AS total,
           SUM(CASE WHEN enabled = 1 THEN 1 ELSE 0 END) AS active_count
    FROM url_rules
    WHERE action = 'block' AND category != ''
    GROUP BY category
    ORDER BY category ASC
")->fetchAll();

$filterCat = trim((string)($_GET['cat'] ?? ''));
$search    = trim((string)($_GET['q'] ?? ''));
$where = [];
$params = [];
if ($filterCat !== '') {
    $where[] = 'category = ?';
    $params[] = $filterCat;
}
if ($search !== '') {
    $where[] = '(pattern LIKE ? OR category LIKE ? OR notes LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like);
}
$sql = 'SELECT * FROM url_rules' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY enabled DESC, id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rules = $stmt->fetchAll();

render_header('URL Rules', 'url-rules');
?>

<div class="card">
  <div class="actions-inline" style="justify-content:space-between; margin-bottom:10px;">
    <div>
      <div class="card-title" style="margin-bottom:4px;">Default URL Filter Categories</div>
      <p class="card-sub" style="margin:0;">Turn entire categories of undesirable websites on or off with one click.</p>
    </div>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="restore_defaults">
      <button type="submit" class="btn btn-sm btn-secondary">Restore Missing Defaults</button>
    </form>
  </div>
  <?php if ($catRows): ?>
    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(250px, 1fr)); gap:12px; margin-top:12px;">
      <?php foreach ($catRows as $c): ?>
        <?php $isOn = (int)$c['active_count'] > 0; ?>
        <div style="border:1px solid var(--border); border-radius:8px; padding:12px 14px; background:#f8fafc; display:flex; flex-direction:column; gap:8px;">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
            <a href="url-rules.php?cat=<?= urlencode($c['category']) ?>" style="font-weight:700; color:var(--text); text-decoration:none;"><?= e($c['category']) ?></a>
            <span class="badge <?= $isOn ? 'badge-block' : 'badge-muted' ?>"><?= $isOn ? 'Blocking' : 'Off' ?></span>
          </div>
          <div style="font-size:12px; color:var(--muted);"><?= (int)$c['active_count'] ?> of <?= (int)$c['total'] ?> domains active</div>
          <div class="actions-inline">
            <form method="post" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="op" value="toggle_category">
              <input type="hidden" name="category" value="<?= e($c['category']) ?>">
              <input type="hidden" name="enable" value="<?= $isOn ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm <?= $isOn ? 'btn-secondary' : 'btn-danger' ?>">
                <?= $isOn ? 'Turn Off' : 'Turn On' ?>
              </button>
            </form>
            <a href="url-rules.php?cat=<?= urlencode($c['category']) ?>" class="btn btn-sm btn-secondary">View List</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-title">Add Custom URL / Domain Rule</div>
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
  <div class="actions-inline" style="justify-content:space-between; margin-bottom:14px;">
    <div class="card-title" style="margin:0;">Configured URL Rules (<?= count($rules) ?>)</div>
    <form method="get" class="actions-inline">
      <select name="cat" class="form-control" style="width:auto;">
        <option value="">All Categories</option>
        <?php foreach ($catRows as $c): ?>
          <option value="<?= e($c['category']) ?>" <?= $filterCat === $c['category'] ? 'selected' : '' ?>><?= e($c['category']) ?></option>
        <?php endforeach; ?>
      </select>
      <input type="text" name="q" class="form-control" style="width:200px;" placeholder="Search domain..." value="<?= e($search) ?>">
      <button type="submit" class="btn btn-sm">Filter</button>
      <?php if ($filterCat !== '' || $search !== ''): ?>
        <a href="url-rules.php" class="btn btn-sm btn-secondary">Reset</a>
      <?php endif; ?>
    </form>
  </div>
  <?php if (!$rules): ?>
    <p style="color:var(--muted);">No matching URL rules.</p>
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
                    <input type="hidden" name="return_cat" value="<?= e($filterCat) ?>">
                    <button type="submit" class="btn btn-sm btn-secondary"><?= $r['enabled'] ? 'Disable' : 'Enable' ?></button>
                  </form>
                  <form method="post" style="display:inline;" onsubmit="return confirm('Delete this rule?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <input type="hidden" name="return_cat" value="<?= e($filterCat) ?>">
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
