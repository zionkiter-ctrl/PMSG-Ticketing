<?php
// Shared top of every page.
// Set $page_title before including. Set $bare = true for sign-in style pages (no menu).
// Set $nav to the menu key of the current page ('home', 'mine', 'queue-all', ...) to highlight it.
// Sign-in pages may set $body_class / $main_class for their own layout, and read the flash
// message themselves (flash_get()) to show it inside their form.
//
// Signed-in pages use the Figma "shell" (Design/figma-export/src/shell.tsx): a left sidebar with the
// menu for the person's role, grouped in sections with icons and counts, and a top bar with the
// breadcrumb, the team chip, search and the profile menu. Works without JavaScript (app.js only adds
// conveniences: folding sections, closing menus on outside click, opening the icon rail on hover, the pin).
//
// This file runs in the page's own scope, so every variable it creates starts with $nav... (or is one of
// the documented ones above) and can never overwrite the page's $counts, $team, $mine, ...
require_once __DIR__ . '/icons.php';

$page_title = $page_title ?? cfg('app_name');
$bare       = $bare ?? false;
$nav        = $nav ?? '';
$viewer     = $bare ? null : current_user();   // not $me: pages keep their own $me
$flash      = flash_get();
$body_class = $body_class ?? ($bare ? 'bare' : 'app');
$main_class = $main_class ?? ($bare ? 'card narrow' : 'page');
$theme      = theme_code($viewer);   // department / team colours, see [data-dept] in style.css
$navThemeChoice = theme_choice();    // light / dark / system (profile menu); set on <html> before the page is drawn
$shell      = !$bare && $viewer;     // footer.php closes the .app-main wrapper when this is true

if ($shell) {
    require_once __DIR__ . '/../lib/tickets.php';
    // Desktop: the sidebar is an icon rail that opens on hover; the pin keeps it open. The pin is remembered
    // in a plain preference cookie set by app.js (no personal data), read here so the page is drawn right away.
    $navPinned = ($_COOKIE['pmsg_sidebar_pin'] ?? '') === '1';
    if ($navPinned) {
        $body_class .= ' sidebar-pinned';
    }
    $navRole    = in_array($viewer['role'], ['admin', 'it_manager'], true) ? 'admin' : $viewer['role'];
    $navIsStaff = is_staff($viewer);
    $navCounts  = dashboard_counts($viewer);
    $navPending = can_see_approvals($viewer) ? approval_counts($viewer)['pending'] : 0;
    $navMyCounts = my_ticket_counts($viewer);
    $navCan = static fn(string $perm): bool => user_can($viewer, $perm);   // Roles & permissions boxes

    // [section title ('' = none) => [key => [label, path, icon, badge]]]
    $navMine = ($navCan('tickets.view') ? ['mine' => ['My Tickets', 'tickets/mine.php', 'ticket-check', $navMyCounts['waiting']]] : [])
             + ($navCan('tickets.create') ? ['new' => ['Create New Ticket', 'tickets/new.php', 'file-plus', 0]] : []);
    $navAccount = ['profile'  => ['My Profile', 'profile.php', 'user', 0]]
                + ($navCan('faq.view') ? ['help' => ['FAQs', 'help.php', 'book-open', 0]] : [])   // help.php: answers to common questions
                + ['password' => ['Change Password', 'change_password.php', 'key', 0]];
    // Admin pages a Roles & permissions box opened up for an employee or agent (admins have their own menu below).
    $navApprovals = can_see_approvals($viewer) ? ['approvals' => ['Ticket Approvals', 'tickets/approvals.php', 'clipboard-check', $navPending]] : [];
    // Same order as the admin menu below.
    $navExtra = array_filter([
        'knowledge'   => kb_ready() && $navCan('faq.manage') ? ['Knowledge Base', 'admin/knowledge.php', 'book-open', 0] : null,
        'assets'      => kb_ready() && $navCan('assets.view') ? ['Assets', 'admin/assets.php', 'monitor', 0] : null,
        'reports'     => $navCan('reports.view') ? ['Reports', 'admin/reports.php', 'bar-chart', 0] : null,
        'audit'       => $navCan('audit.view') ? ['Audit Log', 'admin/audit.php', 'shield-check', 0] : null,
        'users'       => $navCan('users.view') ? ['User Management', 'admin/users.php', 'users', 0] : null,
        'departments' => $navCan('departments.view') ? ['Departments', 'admin/departments.php', 'building', 0] : null,
        'categories'  => $navCan('categories.view') ? ['Categories', 'admin/categories.php', 'list-tree', 0] : null,
        'service'     => phase4_ready() && $navCan('sla.view') ? ['Service Levels', 'admin/service_levels.php', 'clock', 0] : null,
        'settings'    => phase4_ready() && settings_ready() && $navCan('settings.view') ? ['Settings', 'admin/settings.php', 'sliders', 0] : null,
        'backups'     => $navCan('backups.view') ? ['Backups', 'admin/backups.php', 'database', 0] : null,
    ]);
    // Test mailbox (admins, email in test mode): emails saved since they last opened it (lib/mailer.php).
    $navMail = null;
    if ($navRole === 'admin' && mail_test_mode()) {
        require_once __DIR__ . '/../lib/mailer.php';
        $navMail = mailbox_unread((int) $viewer['id']);
    }
    $navMenu = match ($navRole) {
        // Admin menu, by task (2026-12-02): daily ticket work first (what needs a decision, then what has no owner,
        // then your own), your own requests, then knowledge and assets, reports, people, how the service desk is set
        // up, and system upkeep last.
        'admin' => [
            'Overview' => ['home' => ['Dashboard', 'dashboard.php', 'dashboard', 0]],
            'Ticket Management' => [
                'approvals'        => ['Ticket Approvals', 'tickets/approvals.php', 'clipboard-check', $navPending],
                'queue-unassigned' => ['Unassigned Tickets', 'tickets/queue.php?view=unassigned', 'inbox', $navCounts['unassigned']],
                'queue-mine'       => ['Assigned to Me', 'tickets/queue.php?view=mine', 'user-check', 0],
                'queue-all'        => ['All Tickets', 'tickets/queue.php?view=all', 'ticket', 0],
            ] + (merge_ready() ? ['canned' => ['Saved Replies', 'tickets/canned.php', 'message', 0]] : []),
            'My Requests' => $navMine,
            'Knowledge & Assets' => kb_ready() ? ['knowledge' => ['Knowledge Base', 'admin/knowledge.php', 'book-open', 0],
                                                  'assets'    => ['Assets', 'admin/assets.php', 'monitor', 0]] : [],
            'Reports & Analytics' => ['reports' => ['Reports', 'admin/reports.php', 'bar-chart', 0],
                                      'audit'   => ['Audit Log', 'admin/audit.php', 'shield-check', 0]],
            'Users & Organization' => ['users'       => ['User Management', 'admin/users.php', 'users', 0]]
                + (permissions_ready() ? ['roles' => ['Roles & Permissions', 'admin/roles.php', 'key', 0]] : [])
                + ['departments' => ['Departments', 'admin/departments.php', 'building', 0]],
            'Service Configuration' => ['categories' => ['Categories', 'admin/categories.php', 'list-tree', 0]]
                + (phase4_ready() ? ['service' => ['Service Levels', 'admin/service_levels.php', 'clock', 0]] : [])
                + (phase4_ready() && settings_ready() ? ['settings' => ['Settings', 'admin/settings.php', 'sliders', 0]] : []),
            'System' => ['backups' => ['Backups', 'admin/backups.php', 'database', 0]]
                + (mail_test_mode() ? ['mailbox' => ['Test Mailbox', 'admin/mailbox.php', 'mail', (int) ($navMail['count'] ?? 0)]] : []),
            'Account' => $navAccount,
        ],
        'agent' => [
            '' => ['home' => ['Dashboard', 'dashboard.php', 'dashboard', 0]],
            'Ticket Management' => ($navCan('tickets.view') ? [
                'queue-mine'       => ['My Assigned Tickets', 'tickets/queue.php?view=mine', 'user-check', $navCounts['mine']],
                'queue-unassigned' => ['Available Tickets', 'tickets/queue.php?view=unassigned', 'inbox', $navCounts['unassigned']],
                'queue-all'        => ['All Team Tickets', 'tickets/queue.php?view=all', 'layers', 0],
            ] : []) + $navApprovals
              + (merge_ready() && $navCan('canned.view') ? ['canned' => ['Saved Replies', 'tickets/canned.php', 'message', 0]] : []),
            'Administration' => $navExtra,
            'My Requests' => $navMine,
            'Account' => $navAccount,
        ],
        // Employees: FAQs sit under Create New Ticket; Change Password is reached from My Profile / the profile menu.
        default => [
            '' => ['home' => ['Dashboard', 'dashboard.php', 'dashboard', 0]] + $navMine
                + (isset($navAccount['help']) ? ['help' => $navAccount['help']] : []) + $navApprovals,
            'Administration' => $navExtra,
            'Account' => ['profile' => $navAccount['profile']],
        ],
    };
    $navMenu = array_filter($navMenu);   // drop empty sections

    $navPortal = match ($navRole) {
        'admin' => ['IT Manager/Admin Console', 'Full administration'],
        'agent' => ['Support Workspace', 'Assigned work' . (!empty($viewer['support_group']) ? ' · ' . $viewer['support_group'] : ' · all teams')],
        default => ['Employee Portal', 'Self-service'],
    };
    $navTeam = match ($navRole) {
        'employee' => $viewer['department_code'] ?? null,
        'agent'    => $viewer['support_group'] ?? null,
        default    => null,
    };
    $navTeamColour = ['ITG' => 'Blue', 'CCG' => 'Teal', 'TSG' => 'Purple', 'IMS' => 'Orange'][$navTeam] ?? null;
    $navTeamName = $navTeam !== null ? (SUPPORT_GROUPS[$navTeam] ?? $navTeam) : null;

    $navActive = $nav === 'queue' ? 'queue-all' : $nav;   // ticket pages opened from the queue
    $navCrumb = $page_title;
    foreach ($navMenu as $navItems) {
        if (isset($navItems[$navActive])) {
            $navCrumb = $navItems[$navActive][0];
        }
    }
    // Search: staff search the queue (all their tickets), everyone else their own tickets.
    // (No search box for someone whose ticket lists were switched off on Roles & permissions.)
    $navSearch       = $navCan('tickets.view');
    $navSearchAction = $navIsStaff ? 'tickets/queue.php' : 'tickets/mine.php';
    $navSearchKeep   = $navIsStaff ? ['view' => 'all', 'status' => 'any'] : ['show' => 'all'];
    // Bell (Phase 3): unread count and the latest 5. Read after the page's own work, so a ticket the page
    // just marked read is already counted as read.
    require_once __DIR__ . '/notification_ui.php';
    $navLastNote = latest_notification_id((int) $viewer['id']);   // first: the live bell pops up only what comes after
    $navUnread = unread_notification_count((int) $viewer['id']);
    $navNotes  = own_notifications((int) $viewer['id'], false, 1, 5);
    $navHere   = (string) ($_SERVER['REQUEST_URI'] ?? '');
    $navRoleLabel = role_label($viewer['role']);
    $navInitial = mb_strtoupper(mb_substr($viewer['full_name'], 0, 1));
}
?><!doctype html>
<html lang="en"<?= $theme ? ' data-dept="' . e($theme) . '"' : '' ?><?= $navThemeChoice !== 'system' ? ' data-theme="' . e($navThemeChoice) . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="color-scheme" content="<?= $navThemeChoice === 'system' ? 'light dark' : e($navThemeChoice) ?>">
<title><?= e($page_title) ?> · <?= e(cfg('app_name')) ?></title>
<link rel="icon" href="<?= e(url('assets/img/favicon.svg')) ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?= e(asset_url('assets/style.css')) ?>">
<script src="<?= e(asset_url('assets/app.js')) ?>" defer></script>
</head>
<body class="<?= e($body_class) ?>"<?php if ($viewer): ?>
      data-idle-minutes="<?= (int) cfg('session_idle_minutes') ?>" data-keepalive="<?= e(url('keepalive.php')) ?>"
      data-home="<?= e(url(home_for($viewer))) ?>"<?php endif; ?>>
<a class="skip-link" href="#main">Skip to content</a>
<?php if ($shell): ?>
<aside class="sidebar" id="app-sidebar" aria-label="Main navigation">
  <div class="sidebar-brand">
    <a class="brand-link" href="<?= e(url('dashboard.php')) ?>">
      <span class="brand-mark" aria-hidden="true">P</span>
      <span class="brand-text"><b>PMSG</b><span>TICKETING SYSTEM</span></span>
    </a>
    <a class="sidebar-close" href="#main" aria-label="Close menu" data-sidebar-close><?= icon('x', 18) ?></a>
  </div>

  <div class="sidebar-role">
    <?php if ($navTeam !== null && $navTeamColour !== null): ?>
      <span class="unit-badge" title="<?= e((string) $navTeamName) ?>"><i aria-hidden="true"></i><?= e($navTeam . ' · ' . $navTeamColour) ?></span>
    <?php endif; ?>
    <span class="portal-name"><?= e($navPortal[0]) ?></span>
    <small><?= e($navPortal[1]) ?></small>
  </div>

  <nav class="sidebar-nav">
    <?php foreach ($navMenu as $navSection => $navItems): $navSid = 'nav-' . substr(md5((string) $navSection), 0, 6); ?>
      <div class="nav-group" data-nav-group="<?= e($navSid) ?>">
        <?php if ($navSection !== ''): ?>
          <button type="button" class="nav-group-title" aria-expanded="true" aria-controls="<?= e($navSid) ?>">
            <span><?= e((string) $navSection) ?></span><?= icon('chevron-down', 13) ?></button>
        <?php endif; ?>
        <ul class="nav-items" id="<?= e($navSid) ?>">
          <?php foreach ($navItems as $navKey => [$navLabel, $navPath, $navIcon, $navBadge]): ?>
            <li><a class="nav-item" href="<?= e(url($navPath)) ?>" title="<?= e($navLabel) ?>"
                   <?= $navActive === $navKey ? 'aria-current="page"' : '' ?>>
              <?= icon($navIcon, 18) ?><span class="nav-label"><?= e($navLabel) ?></span>
              <?php if ($navKey === 'mailbox'): /* app.js keeps it up to date (live bell) */ ?>
                <span class="nav-badge" data-mail-badge<?= $navBadge > 0 ? '' : ' hidden' ?>><span data-mail-count><?= $navBadge >= 99 ? '99+' : (int) $navBadge ?></span><span class="visually-hidden"> new</span></span>
              <?php elseif ($navBadge > 0): ?><span class="nav-badge"><?= (int) $navBadge ?><span class="visually-hidden"> waiting</span></span><?php endif; ?>
            </a></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </nav>

  <div class="sidebar-foot">
    <button type="button" class="nav-item sidebar-pin" data-sidebar-pin aria-pressed="<?= $navPinned ? 'true' : 'false' ?>"
            title="<?= $navPinned ? 'Let the menu fold away' : 'Keep the menu open' ?>"><?= icon('pin', 18) ?><span
            class="nav-label sidebar-pin-label"><?= $navPinned ? 'Menu kept open' : 'Keep menu open' ?></span></button>
    <form method="post" action="<?= e(url('logout.php')) ?>" class="sidebar-logout">
      <?= csrf_field() ?>
      <button type="submit" class="nav-item nav-item-logout" title="Logout"><?= icon('log-out', 18) ?><span class="nav-label">Logout</span></button>
    </form>
  </div>
</aside>
<a class="drawer-overlay" href="#main" aria-label="Close menu" data-sidebar-close tabindex="-1"></a>

<div class="app-main">
<header class="topbar">
  <a class="icon-btn topbar-menu" href="#app-sidebar" aria-label="Open menu" aria-controls="app-sidebar" aria-expanded="false"
     data-sidebar-open><?= icon('menu', 20) ?></a>
  <?php if ($navTeam !== null): ?>
    <span class="unit-chip" title="<?= e((string) $navTeamName) ?>"><i aria-hidden="true"></i><?= e($navTeam) ?></span>
  <?php endif; ?>
  <nav class="crumbs" aria-label="Breadcrumb">
    <span><?= e($navPortal[0]) ?></span><?= icon('chevron-right', 13) ?><b aria-current="page"><?= e($navCrumb) ?></b>
  </nav>
  <?php /* Phones (≤ 820px): only this icon shows; it opens the search box below the top bar (app.js).
           Without JavaScript it goes to the ticket list, which has its own search box. */ ?>
  <?php if ($navSearch): ?>
  <a class="icon-btn gsearch-toggle" href="<?= e(url_with($navSearchAction, $navSearchKeep)) ?>" data-search-toggle
     aria-label="Search tickets" aria-controls="gsearch" aria-expanded="false"><?= icon('search', 18) ?></a>
  <form class="gsearch" id="gsearch" method="get" action="<?= e(url($navSearchAction)) ?>" role="search">
    <?php foreach ($navSearchKeep as $navK => $navV): ?><input type="hidden" name="<?= e($navK) ?>" value="<?= e($navV) ?>"><?php endforeach; ?>
    <?= icon('search', 16) ?>
    <label for="gsearch-q" class="visually-hidden">Search tickets</label>
    <input id="gsearch-q" type="search" name="q" maxlength="100"
           placeholder="<?= $navIsStaff ? 'Search tickets by subject, reference or person…' : 'Search my tickets…' ?>">
  </form>
  <?php endif; ?>
  <?php /* Bell: a <details> drop-down like the profile menu (opens without JavaScript too). */ ?>
  <?php /* Live (module 3): app.js refreshes the count, the list and the tab title every ~30 s (notifications_poll.php). */ ?>
  <details class="bell-menu" data-dropdown data-bell data-bell-poll="<?= e(url('notifications_poll.php')) ?>" data-bell-since="<?= (int) $navLastNote ?>" data-bell-unread="<?= (int) $navUnread ?>"<?= $navMail !== null ? ' data-mail-since="' . e($navMail['newest']) . '" data-mail-url="' . e(url('admin/mailbox.php')) . '"' : '' ?>>
    <summary class="icon-btn bell-btn" aria-label="Notifications, <?= (int) $navUnread ?> unread" data-bell-label>
      <?= icon('bell', 18) ?>
      <span class="bell-count" aria-hidden="true" data-bell-count<?= $navUnread > 0 ? '' : ' hidden' ?>><?= $navUnread > 9 ? '9+' : (int) $navUnread ?></span>
    </summary>
    <div class="bell-panel">
      <div class="bell-head">
        <strong>Notifications</strong>
        <span class="bell-head-actions">
          <a class="link-btn" href="<?= e(url('notifications.php')) ?>">View all</a>
          <span data-bell-readall><?php if ($navUnread > 0): ?><?= notification_read_all_form($navHere) ?><?php endif; ?></span>
        </span>
      </div>
      <div data-bell-body><?= bell_list_html($navNotes) ?></div>
    </div>
  </details>
  <details class="profile-menu" data-dropdown>
    <summary aria-label="Account menu for <?= e($viewer['full_name']) ?>">
      <span class="avatar" aria-hidden="true"><?= e($navInitial) ?></span>
      <span class="profile-text"><strong><?= e($viewer['full_name']) ?></strong><small><?= e($navRoleLabel . ($navTeam ? ' · ' . $navTeam : '')) ?></small></span>
      <?= icon('chevron-down', 14) ?>
    </summary>
    <div class="profile-panel">
      <p class="profile-email"><?= e($viewer['email']) ?></p>
      <a href="<?= e(url('profile.php')) ?>"><?= icon('user', 15) ?> My profile</a>
      <a href="<?= e(url('notifications.php')) ?>"><?= icon('bell', 15) ?> Notifications<span class="profile-count" data-unread-badge<?= $navUnread > 0 ? '' : ' hidden' ?>><?= (int) $navUnread ?></span></a>
      <a href="<?= e(url('change_password.php')) ?>"><?= icon('key', 15) ?> Change password</a>
      <?php /* One Light/Dark switch. Before the first switch the page follows the device; app.js then sets the
               switch to match. Without JavaScript the button posts "toggle" to theme.php. */ ?>
      <form method="post" action="<?= e(url('theme.php')) ?>" class="theme-row" data-theme-toggle-form>
        <?= csrf_field() ?>
        <input type="hidden" name="back" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>">
        <span class="theme-row-label" id="theme-label" data-theme-label><?= $navThemeChoice === 'dark' ? 'Dark mode' : 'Light mode' ?></span>
        <button type="submit" name="theme" value="toggle" class="theme-switch" role="switch" data-theme-toggle
                aria-checked="<?= $navThemeChoice === 'dark' ? 'true' : 'false' ?>" aria-label="Dark mode">
          <span class="theme-switch-icon theme-switch-sun" aria-hidden="true"><?= icon('sun', 18) ?></span>
          <span class="theme-switch-icon theme-switch-moon" aria-hidden="true"><?= icon('moon-star', 17) ?></span>
          <span class="theme-switch-knob" aria-hidden="true"></span>
        </button>
      </form>
      <form method="post" action="<?= e(url('logout.php')) ?>" class="profile-signout">
        <?= csrf_field() ?>
        <button type="submit"><?= icon('log-out', 15) ?> Sign out</button>
      </form>
    </div>
  </details>
</header>
<?php endif; ?>
<main id="main" class="<?= e($main_class) ?>" tabindex="-1">
<?php if ($flash && $shell): ?>
  <?php /* Pop-up message (Figma toast, UI-REVIEW item 4). CSS fades it out after 6 s and pauses while the mouse or
           keyboard focus is on it; errors stay until closed. Without JavaScript it still shows (no close button). */
        $navToastError = $flash['type'] === 'error'; ?>
  <div class="toasts">
    <div class="toast toast-<?= e($flash['type']) ?><?= $navToastError ? ' toast-sticky' : '' ?>" role="<?= $navToastError ? 'alert' : 'status' ?>" data-toast>
      <?= icon($navToastError ? 'alert-circle' : ($flash['type'] === 'ok' ? 'check-circle' : 'info'), 18) ?>
      <span class="toast-msg"><?= e($flash['message']) ?></span>
      <button type="button" class="toast-close" aria-label="Dismiss message" data-toast-close hidden><?= icon('x', 15) ?></button>
    </div>
  </div>
<?php elseif ($flash): ?>
  <div class="notice notice-<?= e($flash['type']) ?>" role="status"><?= e($flash['message']) ?></div>
<?php endif; ?>
