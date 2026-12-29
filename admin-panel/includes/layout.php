<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function render_header(string $title, string $activeNav): void
{
    $pendingReqs = (int)db()->query("SELECT COUNT(*) FROM access_requests WHERE status = 'pending'")->fetchColumn();
    $flash = pop_flash();
    $mustChangePw = get_setting('must_change_password', '0') === '1';

    $navItems = [
        ['id' => 'dashboard', 'href' => 'index.php', 'label' => 'Dashboard'],
        ['id' => 'url-rules', 'href' => 'url-rules.php', 'label' => 'URL Rules'],
        ['id' => 'content-rules', 'href' => 'content-rules.php', 'label' => 'Content-Type Rules'],
        ['id' => 'block-page', 'href' => 'block-page.php', 'label' => 'Block Page'],
        ['id' => 'requests', 'href' => 'requests.php', 'label' => 'Access Requests', 'badge' => $pendingReqs],
        ['id' => 'devices', 'href' => 'devices.php', 'label' => 'Devices'],
        ['id' => 'logs', 'href' => 'logs.php', 'label' => 'Request Logs'],
        ['id' => 'settings', 'href' => 'settings.php', 'label' => 'Settings'],
    ];
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> — Streamline Admin</title>
<link rel="icon" type="image/png" href="assets/logo.png">
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <div class="sidebar-brand">
      <img src="assets/logo.png" alt="Streamline" class="brand-logo">
      <div>
        <div class="brand-name">Streamline</div>
        <div class="brand-sub">Internet Filter</div>
      </div>
    </div>
    <nav class="sidebar-nav">
      <?php foreach ($navItems as $item): ?>
        <a href="<?= e($item['href']) ?>" class="nav-link <?= $activeNav === $item['id'] ? 'active' : '' ?>">
          <span><?= e($item['label']) ?></span>
          <?php if (!empty($item['badge'])): ?>
            <span class="nav-badge"><?= (int)$item['badge'] ?></span>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="sidebar-footer">
      <div class="user-pill">Signed in as <strong><?= e($_SESSION['admin_username'] ?? 'admin') ?></strong></div>
      <a href="logout.php" class="logout-link">Sign Out</a>
    </div>
  </aside>
  <main class="main-content">
    <header class="page-header">
      <h1><?= e($title) ?></h1>
    </header>
    <?php if ($mustChangePw && $activeNav !== 'settings'): ?>
      <div class="alert alert-warn">
        Default admin password is still in use. Please <a href="settings.php#password">change your password in Settings</a>.
      </div>
    <?php endif; ?>
    <?php if ($flash): ?>
      <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
    <?php endif; ?>
    <div class="page-body">
<?php
}

function render_footer(): void
{
    ?>
    </div>
  </main>
</div>
</body>
</html>
<?php
}
