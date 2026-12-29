<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_auth();

$pdo = db();

$presets = [
    'video'      => ['label' => 'Videos & Streaming', 'mimes' => ['video/*', 'application/x-mpegurl', 'application/vnd.apple.mpegurl', 'application/dash+xml']],
    'audio'      => ['label' => 'Audio', 'mimes' => ['audio/*']],
    'images'     => ['label' => 'Images', 'mimes' => ['image/*']],
    'exe'        => ['label' => 'Executables & Installers', 'mimes' => ['application/x-msdownload', 'application/x-dosexec', 'application/x-msi', 'application/vnd.microsoft.portable-executable']],
    'archives'   => ['label' => 'Archives (ZIP/RAR/7z)', 'mimes' => ['application/zip', 'application/x-rar-compressed', 'application/x-7z-compressed', 'application/gzip']],
    'pdf'        => ['label' => 'PDF Documents', 'mimes' => ['application/pdf']],
    'octet'      => ['label' => 'Binary Downloads (octet-stream)', 'mimes' => ['application/octet-stream']],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';

    if ($op === 'add_preset') {
        $key = $_POST['preset'] ?? '';
        if (isset($presets[$key])) {
            $stmt = $pdo->prepare('INSERT INTO content_rules (action, mime_pattern, label, device_id, enabled, notes) VALUES (?, ?, ?, ?, 1, ?)');
            foreach ($presets[$key]['mimes'] as $mime) {
                $exists = $pdo->prepare("SELECT COUNT(*) FROM content_rules WHERE mime_pattern = ? AND device_id = '' AND action = 'block'");
                $exists->execute([$mime]);
                if ((int)$exists->fetchColumn() === 0) {
                    $stmt->execute(['block', $mime, $presets[$key]['label'], '', 'Added from preset']);
                }
            }
            flash('success', 'Added block rules for ' . $presets[$key]['label'] . '.');
        }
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
$rules = $pdo->query('SELECT * FROM content_rules ORDER BY id DESC')->fetchAll();

render_header('Content-Type Rules', 'content-rules');
?>

<div class="card">
  <div class="card-title">Quick Category Presets (One-Click Block)</div>
  <p class="card-sub">Click any category to immediately block those MIME types across all devices.</p>
  <div class="preset-grid">
    <?php foreach ($presets as $k => $p): ?>
      <form method="post" style="display:inline;">
        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="op" value="add_preset">
        <input type="hidden" name="preset" value="<?= e($k) ?>">
        <button type="submit" class="btn btn-secondary btn-sm">+ Block <?= e($p['label']) ?></button>
      </form>
    <?php endforeach; ?>
  </div>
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
    <p style="color:var(--muted);">No content-type rules configured yet. Use a preset above or add a custom MIME pattern.</p>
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
