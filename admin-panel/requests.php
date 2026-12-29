<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/layout.php';
require_auth();

$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $op = $_POST['op'] ?? '';
    $id = (int)($_POST['id'] ?? 0);

    $stmt = $pdo->prepare('SELECT * FROM access_requests WHERE id = ?');
    $stmt->execute([$id]);
    $req = $stmt->fetch();

    if ($req) {
        if ($op === 'approve_domain') {
            $domain = $req['host'] ?: $req['url'];
            $pdo->prepare('INSERT INTO url_rules (action, match_type, pattern, category, device_id, skip_content_filter, enabled, notes) VALUES (?, ?, ?, ?, ?, 0, 1, ?)')
                ->execute(['allow', 'domain', $domain, 'Approved Access Request', '', 'Approved from request #' . $id]);
            $pdo->prepare("UPDATE access_requests SET status = 'approved' WHERE id = ?")->execute([$id]);
            flash('success', "Approved and added global allow rule for $domain.");
        } elseif ($op === 'approve_device') {
            $domain = $req['host'] ?: $req['url'];
            $pdo->prepare('INSERT INTO url_rules (action, match_type, pattern, category, device_id, skip_content_filter, enabled, notes) VALUES (?, ?, ?, ?, ?, 0, 1, ?)')
                ->execute(['allow', 'domain', $domain, 'Approved Access Request', $req['device_id'], 'Approved for device from request #' . $id]);
            $pdo->prepare("UPDATE access_requests SET status = 'approved' WHERE id = ?")->execute([$id]);
            flash('success', "Approved $domain for device " . ($req['hostname'] ?: $req['device_id']) . '.');
        } elseif ($op === 'dismiss') {
            $pdo->prepare("UPDATE access_requests SET status = 'dismissed' WHERE id = ?")->execute([$id]);
            flash('success', 'Request dismissed.');
        } elseif ($op === 'delete') {
            $pdo->prepare('DELETE FROM access_requests WHERE id = ?')->execute([$id]);
            flash('success', 'Request deleted.');
        }
    }
    header('Location: requests.php');
    exit;
}

$filter = $_GET['status'] ?? 'pending';
if (!in_array($filter, ['pending', 'approved', 'dismissed', 'all'], true)) {
    $filter = 'pending';
}

if ($filter === 'all') {
    $rows = $pdo->query('SELECT * FROM access_requests ORDER BY id DESC LIMIT 200')->fetchAll();
} else {
    $st = $pdo->prepare('SELECT * FROM access_requests WHERE status = ? ORDER BY id DESC LIMIT 200');
    $st->execute([$filter]);
    $rows = $st->fetchAll();
}

render_header('Access Requests', 'requests');
?>

<div class="card">
  <div class="actions-inline" style="justify-content:space-between; margin-bottom:14px;">
    <div class="card-title" style="margin:0;">User Access Requests</div>
    <div class="actions-inline">
      <a href="requests.php?status=pending" class="btn btn-sm <?= $filter === 'pending' ? '' : 'btn-secondary' ?>">Pending</a>
      <a href="requests.php?status=approved" class="btn btn-sm <?= $filter === 'approved' ? '' : 'btn-secondary' ?>">Approved</a>
      <a href="requests.php?status=dismissed" class="btn btn-sm <?= $filter === 'dismissed' ? '' : 'btn-secondary' ?>">Dismissed</a>
      <a href="requests.php?status=all" class="btn btn-sm <?= $filter === 'all' ? '' : 'btn-secondary' ?>">All</a>
    </div>
  </div>

  <?php if (!$rows): ?>
    <p style="color:var(--muted);">No <?= e($filter) ?> access requests.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>Time</th>
            <th>Device / Requester</th>
            <th>Blocked URL</th>
            <th>Reason &amp; Note</th>
            <th>Email</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr>
              <td><?= e(time_ago($r['created_at'])) ?></td>
              <td>
                <strong><?= e($r['hostname'] ?: $r['device_id']) ?></strong>
                <?php if ($r['requester_name']): ?>
                  <div style="font-size:12px; color:var(--muted);"><?= e($r['requester_name']) ?></div>
                <?php endif; ?>
              </td>
              <td class="mono truncate" title="<?= e($r['url']) ?>"><?= e($r['url']) ?></td>
              <td>
                <div><?= e($r['reason']) ?></div>
                <?php if ($r['requester_note']): ?>
                  <div style="font-size:12px; color:var(--muted); margin-top:3px;">Note: <?= e($r['requester_note']) ?></div>
                <?php endif; ?>
              </td>
              <td><span class="badge <?= $r['email_sent'] ? 'badge-allow' : 'badge-muted' ?>"><?= $r['email_sent'] ? 'Sent' : 'Not Sent' ?></span></td>
              <td><span class="badge badge-<?= e($r['status']) ?>"><?= e($r['status']) ?></span></td>
              <td>
                <div class="actions-inline">
                  <?php if ($r['status'] === 'pending'): ?>
                    <form method="post" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="op" value="approve_domain">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-success" title="Allow domain for all devices">Allow All</button>
                    </form>
                    <form method="post" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="op" value="approve_device">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-secondary" title="Allow domain for this PC only">Allow PC</button>
                    </form>
                    <form method="post" style="display:inline;">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="op" value="dismiss">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-danger">Dismiss</button>
                    </form>
                  <?php else: ?>
                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete this record?');">
                      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                      <input type="hidden" name="op" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-secondary">Delete</button>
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
