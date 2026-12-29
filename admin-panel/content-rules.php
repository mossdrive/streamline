<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/default_filters.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'toggle_group') {
        $label = trim((string)($_POST['label'] ?? ''));
        $enable = ($_POST['enable'] ?? '1') === '1' ? 1 : 0;
        if ($label !== '') {
            $pdo->prepare("UPDATE content_rules SET enabled = ? WHERE label = ? AND action = 'block'")->execute([$enable, $label]);
            flash('success', ($enable ? 'Enabled' : 'Disabled') . " Content-Type filter: $label.");
        }
        header('Location: content-rules.php');
        exit;
    }

    if ($op === 'restore_defaults') {
        $added = seed_default_filters($pdo, true);
        flash('success', "Restored default Content-Type filters ({$added['content']} rules added).");
        header('Location: content-rules.php');
        exit;
    }

    if ($op === 'add') {
        $action = ($_POST['action'] ?? 'block') === 'allow' ? 'allow' : 'block';
        $mime = strtolower(trim((string)($_POST['mime_pattern'] ?? '')));
        $label = trim((string)($_POST['label'] ?? ''));
        $deviceId = trim((string)($_POST['device_id'] ?? ''));
        $notes = trim((string)($_POST['notes'] ?? ''));

        if ($mime === '') {
            flash('error', 'Please enter a MIME content-type pattern (e.g. video/*).');
        } else {
            $stmt = $pdo->prepare('INSERT INTO content_rules (action, mime_pattern, label, device_id, enabled, notes) VALUES (?, ?, ?, ?, 1, ?)');
            $stmt->execute([$action, $mime, $label, $deviceId, $notes]);
            flash('success', "Content-Type rule added: $action $mime");
        }
        header('Location: content-rules.php');
        exit;
    }

    if ($op === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('UPDATE content_rules SET enabled = CASE WHEN enabled = 1 THEN 0 ELSE 1 END WHERE id = ?')->execute([$id]);
        header('Location: content-rules.php');
        exit;
    }

    if ($op === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare('DELETE FROM content_rules WHERE id = ?')->execute([$id]);
        flash('success', 'Content-Type rule deleted.');
        header('Location: content-rules.php');
        exit;
    }
}

$devices = $pdo->query('SELECT device_id, hostname FROM devices ORDER BY hostname ASC')->fetchAll();

$groupRows = $pdo->query("
    SELECT label,
           COUNT(*) AS total,
           SUM(CASE WHEN enabled = 1 THEN 1 ELSE 0 END) AS active_count
    FROM content_rules
    WHERE action = 'block' AND label != ''
    GROUP BY label
    ORDER BY label ASC
")->fetchAll();

$rules = $pdo->query('SELECT * FROM content_rules ORDER BY enabled DESC, label ASC, id DESC')->fetchAll();

render_header('Content-Type Rules', 'content-rules');
?>

<div class="card">
  <div class="actions-inline" style="justify-content:space-between; margin-bottom:10px;">
    <div>
      <div class="card-title" style="margin-bottom:4px;">Default Content-Type Filters</div>
      <p class="card-sub" style="margin:0;">Turn any content category on or off with one click. All default content filters start off until you enable them.</p>
    </div>
    <form method="post">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="op" value="restore_defaults">
      <button type="submit" class="btn btn-sm btn-secondary">Restore Missing Defaults</button>
    </form>
  </div>
  <?php if ($groupRows): ?>
    <div style="display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:12px; margin-top:12px;">
      <?php foreach ($groupRows as $g): ?>
        <?php $isOn = (int)$g['active_count'] > 0; ?>
        <div style="border:1px solid var(--border); border-radius:8px; padding:12px 14px; background:#f8fafc; display:flex; flex-direction:column; gap:8px;">
          <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
            <strong><?= e($g['label']) ?></strong>
            <span class="badge <?= $isOn ? 'badge-block' : 'badge-muted' ?>"><?= $isOn ? 'Blocking' : 'Off' ?></span>
          </div>
          <div style="font-size:12px; color:var(--muted);"><?= (int)$g['active_count'] ?> of <?= (int)$g['total'] ?> MIME rules active</div>
          <div>
            <form method="post" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <input type="hidden" name="op" value="toggle_group">
              <input type="hidden" name="label" value="<?= e($g['label']) ?>">
              <input type="hidden" name="enable" value="<?= $isOn ? '0' : '1' ?>">
              <button type="submit" class="btn btn-sm <?= $isOn ? 'btn-secondary' : 'btn-danger' ?>">
                <?= $isOn ? 'Turn Off' : 'Turn On' ?>
              </button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<div class="card">
  <div class="card-title">Add Custom Content-Type Rule</div>
  <p class="card-sub">Inspects the HTTP <span class="mono">Content-Type</span> response header. Allow rules override block rules (e.g. block <span class="mono">image/*</span> and allow <span class="mono">image/svg+xml</span>).</p>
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
        <label>MIME Type Pattern</label>
        <input type="text" name="mime_pattern" class="form-control" placeholder="e.g. video/*, image/gif, application/pdf" required>
      </div>
      <div class="form-group">
        <label>Friendly Label (shown on block page)</label>
        <input type="text" name="label" class="form-control" placeholder="e.g. Video Streaming">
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
        <label>Notes</label>
        <input type="text" name="notes" class="form-control" placeholder="Optional note">
      </div>
    </div>
    <button type="submit" class="btn">Add Content-Type Rule</button>
  </form>
</div>

<div class="card">
  <div class="card-title">Configured Content-Type Rules (<?= count($rules) ?>)</div>
  <?php if (!$rules): ?>
    <p style="color:var(--muted);">No content-type rules configured yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Action</th>
            <th>MIME Pattern</th>
            <th>Label</th>
            <th>Scope</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rules as $r): ?>
            <tr>
              <td><span class="badge badge-<?= e($r['action']) ?>"><?= e($r['action']) ?></span></td>
              <td class="mono"><?= e($r['mime_pattern']) ?></td>
              <td><?= e($r['label'] ?: '—') ?></td>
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
