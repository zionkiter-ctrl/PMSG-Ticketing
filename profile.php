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
$fmt = static fn(?string $d): string => $d ? fmt_datetime($d) : '—';
$here = (string) ($_SERVER['REQUEST_URI'] ?? '');
$isDark = theme_choice() === 'dark';

$page_title = 'My profile';
$nav = 'profile';
require __DIR__ . '/includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head">
  <div>
    <p class="eyebrow">Account</p>
    <h1>My profile</h1>
    <p class="sub">Your account in the ticketing system. To change your name, department or role, ask the IT Manager/Admin.</p>
  </div>
</div>

<div class="profile-layout">
  <section class="panel profile-card" aria-labelledby="pc-name">
    <span class="profile-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr((string) $p['full_name'], 0, 1))) ?></span>
    <h2 id="pc-name"><?= e($p['full_name']) ?></h2>
    <p class="muted"><?= email_html((string) $p['email']) ?></p>
    <p class="profile-badges"><span class="badge badge-admin"><?= e(role_label((string) $p['role'])) ?></span> <?= $unitBadge ?></p>
    <a class="btn btn-quiet" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>"><?= icon('ticket-check', 15) ?>
      <?= $ticketCount ?> ticket<?= $ticketCount === 1 ? '' : 's' ?> raised</a>
  </section>

  <div class="profile-main">
    <section class="panel" aria-labelledby="pd-h">
      <h2 id="pd-h" class="no-top">Account details</h2>
      <dl class="meta">
        <dt>Full name</dt><dd><?= e($p['full_name']) ?></dd>
        <dt>Work email</dt><dd><?= email_html((string) $p['email']) ?></dd>
        <dt>Role</dt><dd><?= e(role_label((string) $p['role'])) ?></dd>
        <dt><?= $isEmployee ? 'Department' : 'Support team' ?></dt><dd><?= $unitBadge !== '' ? $unitBadge . ' ' : '' ?><?= e($unitName) ?></dd>
        <dt>Account created</dt><dd><?= e($fmt($p['created_at'])) ?></dd>
        <dt>Last sign-in</dt><dd><?= e($fmt($p['last_login_at'])) ?></dd>
        <dt>Password changed</dt><dd><?= e($fmt($p['password_changed_at'])) ?></dd>
      </dl>
      <p class="hint">Details are managed by the IT Manager/Admin. Ask them if something is wrong.</p>
    </section>

    <section class="panel" aria-labelledby="ps-h">
      <h2 id="ps-h" class="no-top">Password and appearance</h2>
      <div class="profile-row">
        <div><strong>Password</strong><p class="muted small">Change it any time; you stay signed in here and other devices are signed out.</p></div>
        <a class="btn btn-quiet" href="<?= e(url('change_password.php')) ?>"><?= icon('key', 15) ?> Change password</a>
      </div>
      <div class="profile-row">
        <div><strong id="pf-theme-label" data-theme-label><?= $isDark ? 'Dark mode' : 'Light mode' ?></strong>
          <p class="muted small">Switch between light and dark. Saved on this device.</p></div>
        <form method="post" action="<?= e(url('theme.php')) ?>" data-theme-toggle-form>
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
    </section>

    <section class="panel" aria-labelledby="pa-h">
      <h2 id="pa-h" class="no-top">Recent account activity</h2>
      <?php if (!$activity): ?>
        <p class="muted">No recent activity recorded.</p>
      <?php else: ?>
        <ul class="activity-list">
          <?php foreach ($activity as $a): ?>
            <li><span><?= e(PROFILE_ACTIVITY[$a['action']] ?? $a['action']) ?></span><?= time_tag($a['created_at']) ?></li>
          <?php endforeach; ?>
        </ul>
        <p class="hint">If you see a sign-in you do not recognise, change your password and tell the IT Manager/Admin.</p>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
