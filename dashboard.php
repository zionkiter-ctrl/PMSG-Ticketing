<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/lib/tickets.php';

$intro = [
    'employee' => 'Report an IT problem or request, then follow it here until it is resolved.',
    'agent'    => 'Pick up tickets from the queue, keep requesters updated and resolve issues.',
    'admin'    => 'Oversee the support workflow, manage people and keep the system configured.',
];

$firstName = explode(' ', trim($me['full_name']))[0];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

$staff = is_staff($me);
$counts = dashboard_counts($me);
$mine = my_ticket_counts($me);

$page_title = 'Home';
$nav = 'home';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
    <p class="sub"><?= e($intro[$me['role']] ?? '') ?></p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>">New ticket</a>
</div>

<?php if ($staff): ?>
  <div class="stats">
    <a class="stat stat-link" href="<?= e(url_with('tickets/queue.php', ['view' => 'unassigned'])) ?>">
      <span class="stat-num"><?= $counts['unassigned'] ?></span><span class="stat-label">Unassigned</span></a>
    <a class="stat stat-link" href="<?= e(url_with('tickets/queue.php', ['view' => 'mine'])) ?>">
      <span class="stat-num"><?= $counts['mine'] ?></span><span class="stat-label">Assigned to me</span></a>
    <a class="stat stat-link" href="<?= e(url_with('tickets/queue.php', ['view' => 'all'])) ?>">
      <span class="stat-num"><?= $counts['active'] ?></span><span class="stat-label">Active tickets</span></a>
    <a class="stat stat-link<?= $counts['overdue'] > 0 ? ' stat-alert' : '' ?>" href="<?= e(url_with('tickets/queue.php', ['view' => 'all'])) ?>">
      <span class="stat-num"><?= $counts['overdue'] ?></span><span class="stat-label">Overdue</span></a>
  </div>
<?php else: ?>
  <div class="stats">
    <a class="stat stat-link" href="<?= e(url_with('tickets/mine.php', ['show' => 'active'])) ?>">
      <span class="stat-num"><?= $counts['in_hand'] ?></span><span class="stat-label">With IT support</span></a>
    <a class="stat stat-link<?= $counts['waiting'] > 0 ? ' stat-alert' : '' ?>" href="<?= e(url_with('tickets/mine.php', ['show' => 'waiting'])) ?>">
      <span class="stat-num"><?= $counts['waiting'] ?></span><span class="stat-label">Waiting on you</span></a>
    <a class="stat stat-link" href="<?= e(url_with('tickets/mine.php', ['show' => 'resolved'])) ?>">
      <span class="stat-num"><?= $counts['resolved'] ?></span><span class="stat-label">Resolved</span></a>
    <a class="stat stat-link" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">
      <span class="stat-num"><?= $counts['total'] ?></span><span class="stat-label">All my tickets</span></a>
  </div>
<?php endif; ?>

<div class="tiles">
  <?php if ($staff): ?>
    <a class="tile" href="<?= e(url('tickets/queue.php')) ?>">
      <h2>Ticket queue</h2>
      <p><?= $counts['unassigned'] === 0 ? 'Nothing is waiting to be picked up.'
             : e($counts['unassigned'] . ' ticket' . ($counts['unassigned'] === 1 ? ' is' : 's are') . ' waiting to be picked up.') ?></p>
      <span class="tile-link">Open the queue →</span>
    </a>
  <?php endif; ?>
  <a class="tile" href="<?= e(url('tickets/new.php')) ?>">
    <h2>New ticket</h2>
    <p>Describe a problem, attach a screenshot and choose how urgent it is.</p>
    <span class="tile-link">Report a problem →</span>
  </a>
  <a class="tile" href="<?= e(url('tickets/mine.php')) ?>">
    <h2>My tickets</h2>
    <p><?= $mine['waiting'] > 0
          ? e('IT support is waiting for your answer on ' . $mine['waiting'] . ' ticket' . ($mine['waiting'] === 1 ? '' : 's') . '.')
          : e($mine['in_hand'] . ' of your tickets ' . ($mine['in_hand'] === 1 ? 'is' : 'are') . ' with IT support.') ?></p>
    <span class="tile-link">See my tickets →</span>
  </a>
  <?php if ($me['role'] === 'admin'): ?>
    <a class="tile" href="<?= e(url('admin/users.php')) ?>">
      <h2>Manage users</h2>
      <p>Create accounts, set roles, reset passwords and deactivate leavers.</p>
      <span class="tile-link">Open users →</span>
    </a>
  <?php endif; ?>
  <a class="tile" href="<?= e(url('change_password.php')) ?>">
    <h2>Account security</h2>
    <p>Signed in as <strong><?= e($me['email']) ?></strong>. Change your password at any time.</p>
    <span class="tile-link">Change password →</span>
  </a>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
