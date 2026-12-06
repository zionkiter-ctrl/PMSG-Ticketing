<?php
// My Profile (Figma ProfilePage), every role. READ-ONLY: the IT Manager/Admin manages accounts (admin/users.php).
// Shows who you are in the system (name, email, role, department/team with its colour), links to Change password,
// the light/dark switch, and your own recent account activity from the audit log.
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require_once __DIR__ . '/includes/ticket_ui.php';

$st = db()->prepare('SELECT u.full_name, u.email, u.role, u.support_group, u.created_at, u.last_login_at, u.password_changed_at,
                            d.code AS department_code, d.name AS department_name
                     FROM users u LEFT JOIN departments d ON d.id = u.department_id WHERE u.id = ?');
$st->execute([(int) $me['id']]);
$p = $st->fetch();

$st = db()->prepare('SELECT COUNT(*) FROM tickets WHERE requester_id = ?');
$st->execute([(int) $me['id']]);
$ticketCount = (int) $st->fetchColumn();

// Own recent account activity (sign-ins, password changes): only the person's own entries, no IP addresses shown.
const PROFILE_ACTIVITY = [
    'login_success' => 'Signed in', 'logout' => 'Signed out', 'password_changed' => 'Password changed',
    'password_reset' => 'Password reset', 'password_reset_done' => 'Password reset', 'password_reset_requested' => 'Reset code requested',
    'password_change_failed' => 'Password change failed', 'login_failed' => 'Sign-in failed',
];
$marks = implode(',', array_fill(0, count(PROFILE_ACTIVITY), '?'));
$st = db()->prepare("SELECT action, created_at FROM audit_log
                     WHERE (actor_id = ? OR (target_user_id = ? AND action IN ('password_reset', 'password_reset_done')))
                       AND action IN ({$marks}) ORDER BY id DESC LIMIT 6");
$st->execute(array_merge([(int) $me['id'], (int) $me['id']], array_keys(PROFILE_ACTIVITY)));
$activity = $st->fetchAll();

$isEmployee = $p['role'] === 'employee';
$unitCode = $isEmployee ? $p['department_code'] : ($p['role'] === 'agent' ? $p['support_group'] : null);
// Department / team colour badge. Admins work across all teams: no extra badge (their role badge says it).
$unitBadge = $unitCode && isset(SUPPORT_GROUPS[$unitCode]) ? team_badge($unitCode)
           : ($isEmployee ? '<span class="badge badge-off">Not set</span>' : '');
$unitName = $isEmployee ? ($p['department_name'] ?? 'Not set')
          : ($p['role'] === 'agent' ? ($p['support_group'] ? SUPPORT_GROUPS[$p['support_group']] . ' support team' : 'All support teams')
                                    : 'All teams');
// Support agents: their specialties (auto-assign, migration 015), so each person sees what comes to them directly.
$isAgent = $p['role'] === 'agent';
$specialties = $isAgent && expertise_ready() ? (expertise_names([(int) $me['id']])[(int) $me['id']] ?? []) : [];
$awayUntil = '';
if ($isAgent && away_ready()) {
    $st = db()->prepare('SELECT away_until FROM users WHERE id = ?');
    $st->execute([(int) $me['id']]);
    $awayUntil = (string) ($st->fetchColumn() ?: '');
    if (!is_away(['away_until' => $awayUntil])) { $awayUntil = ''; }   // a date in the past: available again
}
$fmt = static fn(?string $d): string => $d ? fmt_datetime($d) : '—';
$here = (string) ($_SERVER['REQUEST_URI'] ?? '');
$isDark = theme_choice() === 'dark';

$page_title = 'My profile';
$nav = 'profile';
require __DIR__ . '/includes/header.php';
?>
<?php
// Activity icons: what kind of event, at a glance (sign-in, sign-out, password, a failure).
$activityLook = static fn(string $a): array => match (true) {
    $a === 'login_success'                   => ['check-circle', 'ok'],
    $a === 'logout'                          => ['log-out', 'muted'],
    $a === 'password_reset_requested'        => ['mail', 'info'],
    str_ends_with($a, '_failed')             => ['alert-triangle', 'bad'],
    default                                  => ['key', 'info'],
};
$initial = e(mb_strtoupper(mb_substr((string) $p['full_name'], 0, 1)));
?>
<div class="profile-page">
  <?= back_button('dashboard.php') ?>

  <section class="panel profile-hero" aria-labelledby="pc-name">
    <div class="profile-cover" aria-hidden="true"></div>
    <div class="profile-hero-body">
      <span class="profile-avatar" aria-hidden="true"><?= $initial ?></span>
      <p class="eyebrow">My profile</p>
      <h1 id="pc-name"><?= e($p['full_name']) ?></h1>
      <p class="profile-hero-email"><?= icon('mail', 15) ?> <?= email_html((string) $p['email']) ?></p>
      <p class="profile-badges"><span class="badge badge-admin"><?= e(role_label((string) $p['role'])) ?></span> <?= $unitBadge ?>
        <?php if ($specialties): ?>
          <a class="badge badge-specialist" href="#pspec-h"><?= icon('wrench', 12) ?> Specialist · <?= count($specialties) ?> categor<?= count($specialties) === 1 ? 'y' : 'ies' ?></a>
        <?php endif; ?></p>
      <ul class="profile-stats">
        <li>
          <a href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">
            <strong><?= $ticketCount ?></strong><span>Ticket<?= $ticketCount === 1 ? '' : 's' ?> raised</span>
          </a>
        </li>
        <li><strong><?= $p['created_at'] ? e(date('M Y', (int) strtotime((string) $p['created_at']))) : '—' ?></strong><span>Member since</span></li>
        <li><strong><?= $p['last_login_at'] ? time_tag($p['last_login_at']) : '—' ?></strong><span>Last sign-in</span></li>
      </ul>
    </div>
  </section>

  <?php if ($isAgent && expertise_ready()): ?>
  <section class="panel profile-section profile-spec" aria-labelledby="pspec-h">
    <h2 id="pspec-h" class="profile-section-title"><?= icon('wrench', 18) ?> My specialties</h2>
    <?php if ($specialties): ?>
      <p class="profile-spec-intro">New tickets in these categories come straight to you (auto-assign). If more than one
        specialist has the category, it goes to whoever has the fewest open tickets.</p>
      <ul class="spec-chips">
        <?php foreach ($specialties as $s): ?><li><?= e($s) ?></li><?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="profile-spec-intro">No specialties yet. You pick up your team's tickets from <a href="<?= e(url('tickets/queue.php?view=unassigned')) ?>">Available Tickets</a>.</p>
    <?php endif; ?>
    <?php if ($awayUntil !== ''): ?>
      <p class="profile-note"><?= icon('clock', 15) ?> <?= e(away_label($awayUntil)) ?>: new tickets go to another specialist until then.</p>
    <?php endif; ?>
    <p class="profile-note"><?= icon('info', 15) ?> Specialties are set by the IT Manager/Admin in User Management.</p>
  </section>
  <?php endif; ?>

  <div class="profile-grid">
    <section class="panel profile-section" aria-labelledby="pd-h">
      <h2 id="pd-h" class="profile-section-title"><?= icon('user', 18) ?> Account details</h2>
      <ul class="profile-facts">
        <li><span class="fact-icon"><?= icon('user', 16) ?></span><span class="fact-text"><span>Full name</span><strong><?= e($p['full_name']) ?></strong></span></li>
        <li><span class="fact-icon"><?= icon('mail', 16) ?></span><span class="fact-text"><span>Work email</span><strong><?= email_html((string) $p['email']) ?></strong></span></li>
        <li><span class="fact-icon"><?= icon('user-check', 16) ?></span><span class="fact-text"><span>Role</span><strong><?= e(role_label((string) $p['role'])) ?></strong></span></li>
        <li><span class="fact-icon"><?= icon('layers', 16) ?></span><span class="fact-text"><span><?= $isEmployee ? 'Department' : 'Support team' ?></span>
          <strong><?= $unitBadge !== '' ? $unitBadge . ' ' : '' ?><?= e($unitName) ?></strong></span></li>
        <li><span class="fact-icon"><?= icon('clock', 16) ?></span><span class="fact-text"><span>Account created</span><strong><?= e($fmt($p['created_at'])) ?></strong></span></li>
        <li><span class="fact-icon"><?= icon('lock', 16) ?></span><span class="fact-text"><span>Password changed</span><strong><?= e($fmt($p['password_changed_at'])) ?></strong></span></li>
      </ul>
      <p class="profile-note"><?= icon('info', 15) ?> Details are managed by the IT Manager/Admin. Ask them if something is wrong.</p>
    </section>

    <div class="profile-side">
    <section class="panel profile-section" aria-labelledby="ps-h">
      <h2 id="ps-h" class="profile-section-title"><?= icon('key', 18) ?> Security and appearance</h2>
      <div class="setting-row">
        <span class="fact-icon"><?= icon('key', 16) ?></span>
        <div class="setting-text"><strong>Password</strong>
          <p>Change it any time. You stay signed in here; other devices are signed out.</p></div>
        <a class="btn btn-quiet setting-action" href="<?= e(url('change_password.php')) ?>">Change</a>
      </div>
      <div class="setting-row">
        <span class="fact-icon theme-fact"><span class="tf-sun"><?= icon('sun', 16) ?></span><span class="tf-moon"><?= icon('moon-star', 16) ?></span></span>
        <div class="setting-text"><strong id="pf-theme-label" data-theme-label><?= $isDark ? 'Dark mode' : 'Light mode' ?></strong>
          <p>Switch between light and dark. Saved on this device.</p></div>
        <form method="post" action="<?= e(url('theme.php')) ?>" data-theme-toggle-form class="setting-action">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e($here) ?>">
          <button type="submit" name="theme" value="toggle" class="theme-switch" role="switch" data-theme-toggle
                  aria-checked="<?= $isDark ? 'true' : 'false' ?>" aria-labelledby="pf-theme-label">
            <span class="theme-switch-icon theme-switch-sun" aria-hidden="true"><?= icon('sun', 18) ?></span>
            <span class="theme-switch-icon theme-switch-moon" aria-hidden="true"><?= icon('moon-star', 17) ?></span>
            <span class="theme-switch-knob" aria-hidden="true"></span>
          </button>
        </form>
      </div>
      <div class="profile-tip">
        <?= icon('alert-circle', 16) ?>
        <p>Never share your password. The IT Manager/Admin will never ask for it.</p>
      </div>
    </section>
    <section class="panel profile-section" aria-labelledby="pa-h">
      <h2 id="pa-h" class="profile-section-title"><?= icon('activity', 18) ?> Recent account activity</h2>
      <?php if (!$activity): ?>
        <p class="muted profile-empty">No recent activity recorded.</p>
      <?php else: ?>
        <ol class="activity-timeline">
          <?php foreach ($activity as $a): [$aIcon, $aTone] = $activityLook((string) $a['action']); ?>
            <li>
              <span class="activity-dot activity-<?= e($aTone) ?>" aria-hidden="true"><?= icon($aIcon, 14) ?></span>
              <span class="activity-what"><?= e(PROFILE_ACTIVITY[$a['action']] ?? $a['action']) ?></span>
              <span class="activity-when"><?= time_tag($a['created_at']) ?></span>
            </li>
          <?php endforeach; ?>
        </ol>
        <p class="profile-note"><?= icon('info', 15) ?> If you see a sign-in you do not recognise, change your password and tell the IT Manager/Admin.</p>
      <?php endif; ?>
    </section>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
