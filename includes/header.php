<?php
// Shared top of every page.
// Set $page_title before including. Set $bare = true for sign-in style pages (no menu).
// Set $nav to the menu key of the current page ('home', 'users', ...) to highlight it.
// Sign-in pages may set $body_class / $main_class for their own layout, and read the flash
// message themselves (flash_get()) to show it inside their form.
$page_title = $page_title ?? cfg('app_name');
$bare       = $bare ?? false;
$nav        = $nav ?? '';
$me         = $bare ? null : current_user();
$flash      = flash_get();
$body_class = $body_class ?? ($bare ? 'bare' : 'app');
$main_class = $main_class ?? ($bare ? 'card narrow' : 'page');
$theme      = theme_code($me);   // department / team colours, see [data-dept] in style.css

$menu = [
    'home'  => ['label' => 'Home',         'path' => 'dashboard.php',     'roles' => ['employee', 'agent', 'it_manager', 'admin']],
    'approvals' => ['label' => 'Approvals', 'path' => 'tickets/approvals.php', 'roles' => ['it_manager', 'admin']],
    'queue' => ['label' => 'Queue',        'path' => 'tickets/queue.php', 'roles' => ['agent', 'admin']],
    'new'   => ['label' => 'New ticket',   'path' => 'tickets/new.php',   'roles' => ['employee', 'agent', 'it_manager', 'admin']],
    'mine'  => ['label' => 'My tickets',   'path' => 'tickets/mine.php',  'roles' => ['employee', 'agent', 'it_manager', 'admin']],
    'users' => ['label' => 'Users',        'path' => 'admin/users.php',   'roles' => ['admin']],
];
if (mail_test_mode()) {   // only while email is not really being sent
    $menu['mailbox'] = ['label' => 'Test mailbox', 'path' => 'admin/mailbox.php', 'roles' => ['admin']];
}
?><!doctype html>
<html lang="en"<?= $theme ? ' data-dept="' . e($theme) . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="light dark">
<title><?= e($page_title) ?> · <?= e(cfg('app_name')) ?></title>
<link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
<script src="<?= e(url('assets/app.js')) ?>" defer></script>
</head>
<body class="<?= e($body_class) ?>"<?php if ($me): ?>
      data-idle-minutes="<?= (int) cfg('session_idle_minutes') ?>" data-keepalive="<?= e(url('keepalive.php')) ?>"<?php endif; ?>>
<a class="skip-link" href="#main">Skip to content</a>
<?php if (!$bare && $me): ?>
<header class="topbar">
  <a class="brand" href="<?= e(url('dashboard.php')) ?>">
    <span class="logo" aria-hidden="true">P</span><span><?= e(cfg('app_name')) ?></span>
  </a>
  <button type="button" class="menu-toggle" aria-expanded="false" aria-controls="main-nav">Menu</button>
  <nav id="main-nav" aria-label="Main">
    <?php foreach ($menu as $key => $item): if (!in_array($me['role'], $item['roles'], true)) continue; ?>
      <a href="<?= e(url($item['path'])) ?>" <?= $nav === $key ? 'aria-current="page"' : '' ?>><?= e($item['label']) ?></a>
    <?php endforeach; ?>
    <div class="who">
      <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($me['full_name'], 0, 1))) ?></span>
      <span class="who-text"><strong><?= e($me['full_name']) ?></strong><span class="muted small"><?= e(($me['role'] === 'it_manager' ? 'IT Manager' : ucfirst($me['role']))
        . (($me['role'] === 'agent' && !empty($me['support_group'])) ? ' · ' . $me['support_group'] : '')
        . (($me['role'] === 'employee' && !empty($me['department_code'])) ? ' · ' . $me['department_code'] : '')) ?></span></span>
      <a class="btn btn-quiet" href="<?= e(url('change_password.php')) ?>">Change password</a>
      <form method="post" action="<?= e(url('logout.php')) ?>" class="inline">
        <?= csrf_field() ?>
        <button type="submit" class="btn btn-quiet">Sign out</button>
      </form>
    </div>
  </nav>
</header>
<?php endif; ?>
<main id="main" class="<?= e($main_class) ?>" tabindex="-1">
<?php if ($flash): ?>
  <div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
<?php endif; ?>
