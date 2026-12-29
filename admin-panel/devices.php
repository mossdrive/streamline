<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    if ($op === 'update_device') {
        $status = in_array($_POST['status'] ?? '', ['active', 'bypass', 'blocked_all'], true)
            ? $_POST['status'] : 'active';
        $policy = in_array($_POST['policy_override'] ?? '', ['', 'allow', 'block'], true)
            ? $_POST['policy_override'] : '';
        $notes = trim((string)($_POST['notes'] ?? ''));

        $pdo->prepare('UPDATE devices SET status = ?, policy_override = ?, notes = ? WHERE id = ?')
            ->execute([$status, $policy, $notes, $id]);
        flash('success', 'Device updated.');
    } elseif ($op === 'push_update') {
        $hasPkg = (get_setting('client_update_file', '') !== '' && is_file(__DIR__ . '/assets/uploads/client/' . basename(get_setting('client_update_file', ''))))
            || get_setting('client_update_url', '') !== '';
        if (!$hasPkg) {
            flash('error', 'No client update package configured yet. Upload an installer or set a URL under Settings → Push Update to Installed Windows Clients.');
        } else {
            $pdo->prepare("UPDATE devices SET force_update = 1, update_status = 'Update queued' WHERE id = ?")
                ->execute([$id]);
            flash('success', 'Client update queued for this PC. It will install automatically on its next check-in (~60s).');
        }
    } elseif ($op === 'delete') {
        $pdo->prepare('DELETE FROM devices WHERE id = ?')->execute([$id]);
        flash('success', 'Device removed.');
    }

    header('Location: devices.php');
    exit;
}

$devices = $pdo->query('SELECT * FROM devices ORDER BY last_seen DESC')->fetchAll();
render_header('Devices', 'devices');
?>

<div class="card">
  <div class="card-title">Connect a Windows 11 PC</div>
  <p class="card-sub">Run <span class="mono">StreamlineSetup.exe</span> on the Windows 11 computer and enter these details. The PC will appear automatically below as soon as it connects.</p>
  <div class="grid-2">
    <div class="form-group" style="margin:0;">
      <label>Admin Panel URL</label>
      <div class="copy-box">
        <code id="dev-url"><?= e(current_base_url()) ?></code>
        <button type="button" class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('dev-url').textContent)">Copy</button>
      </div>
    </div>
    <div class="form-group" style="margin:0;">
      <label>API Key</label>
      <div class="copy-box">
        <code id="dev-key"><?= e(get_setting('api_key')) ?></code>
        <button type="button" class="btn btn-sm btn-secondary" onclick="navigator.clipboard.writeText(document.getElementById('dev-key').textContent)">Copy</button>
      </div>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-title">Registered Windows 11 Clients (<?= count($devices) ?>)</div>
  <?php if (!$devices): ?>
    <p style="color:var(--muted);">No devices have connected yet.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Hostname / ID</th>
            <th>User / IP</th>
            <th>Last Seen</th>
            <th>Status &amp; Policy</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($devices as $d): ?>
            <tr>
              <td>
                <strong><?= e($d['hostname'] ?: 'Unnamed PC') ?></strong>
                <div class="mono" style="font-size:11.5px; color:var(--muted);"><?= e($d['device_id']) ?></div>
              </td>
              <td>
                <div><?= e($d['windows_user'] ?: '—') ?></div>
                <div class="mono" style="font-size:11.5px; color:var(--muted);"><?= e($d['ip_address']) ?> <?= $d['client_version'] ? '· v' . e($d['client_version']) : '' ?></div>
                <?php if (!empty($d['update_status'])): ?>
                  <div style="font-size:11.5px; margin-top:2px; color:<?= str_starts_with($d['update_status'], 'Error') ? '#dc2626' : '#139e0e' ?>;"><?= e($d['update_status']) ?></div>
                <?php endif; ?>
              </td>
              <td><?= e(time_ago($d['last_seen'])) ?></td>
              <td>
                <form method="post" class="actions-inline">
                  <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                  <input type="hidden" name="op" value="update_device">
                  <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <select name="status" class="form-control" style="width:auto; padding:5px 8px; font-size:12.5px;">
                    <option value="active" <?= $d['status'] === 'active' ? 'selected' : '' ?>>Active Filtering</option>
                    <option value="bypass" <?= $d['status'] === 'bypass' ? 'selected' : '' ?>>Bypass (Unfiltered)</option>
                    <option value="blocked_all" <?= $d['status'] === 'blocked_all' ? 'selected' : '' ?>>Pause Internet (Block All)</option>
                  </select>
                  <select name="policy_override" class="form-control" style="width:auto; padding:5px 8px; font-size:12.5px;">
                    <option value="" <?= $d['policy_override'] === '' ? 'selected' : '' ?>>Global Policy</option>
                    <option value="allow" <?= $d['policy_override'] === 'allow' ? 'selected' : '' ?>>Default Allow</option>
                    <option value="block" <?= $d['policy_override'] === 'block' ? 'selected' : '' ?>>Default Block</option>
                  </select>
                  <input type="hidden" name="notes" value="<?= e($d['notes']) ?>">
                  <button type="submit" class="btn btn-sm">Save</button>
                </form>
              </td>
              <td>
                <div class="actions-inline">
                  <form method="post" style="display:inline;" onsubmit="return confirm('Push the configured client update to this PC now?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="op" value="push_update">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-secondary">Push Update</button>
                  </form>
                  <form method="post" style="display:inline;" onsubmit="return confirm('Remove this device?');">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="op" value="delete">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-danger">Remove</button>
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
