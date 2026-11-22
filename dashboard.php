<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require_once __DIR__ . '/lib/tickets.php';

$intro = [
    'employee' => 'Send a request or report a problem to ITG, CCG, TSG or IMS, then follow it here until it is resolved.',
    'agent'    => 'Pick up tickets from the queue, keep requesters updated and resolve issues.',
    'it_manager' => 'Approve or decline requests before they go to the support teams.',
    'admin'    => 'Approve requests, oversee the four support teams, manage people and keep the system configured.',
];

$firstName = explode(' ', trim($me['full_name']))[0];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

$staff = is_staff($me);
$counts = dashboard_counts($me);
$mine = my_ticket_counts($me);
$approvals = is_approver($me) ? approval_counts($me) : null;

$page_title = 'Home';
$nav = 'home';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <div>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
    <p class="sub"><?= e($intro[$me['role']] ?? '') ?></p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> New ticket</a>
</div>

<?php
// One stat card as in Figma: icon, number, label. $tone: '' (team colour), ok, warn, bad. Alert = highlighted.
$stat = static function (string $href, int $num, string $label, string $ico, string $tone = '', bool $alert = false): string {
    return '<a class="stat stat-link' . ($alert ? ' stat-alert' : '') . '" href="' . e($href) . '">'
         . '<span class="stat-icon' . ($tone ? ' stat-icon-' . $tone : '') . '">' . icon($ico, 20) . '</span>'
         . '<span class="stat-text"><span class="stat-num">' . $num . '</span><span class="stat-label">' . e($label) . '</span></span></a>';
};
?>
<div class="stats">
<?php if ($staff): ?>
  <?php if ($approvals !== null): ?>
    <?= $stat(url('tickets/approvals.php'), $approvals['pending'], 'Waiting for approval', 'clipboard-check', 'warn', $approvals['pending'] > 0) ?>
  <?php endif; ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'unassigned']), $counts['unassigned'], 'Unassigned', 'inbox') ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'mine']), $counts['mine'], 'Assigned to me', 'user-check') ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'all']), $counts['active'], 'Active tickets', 'activity', 'ok') ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'all']), $counts['overdue'], 'Overdue', 'alert-triangle', 'bad', $counts['overdue'] > 0) ?>
<?php elseif ($approvals !== null): /* a former IT Manager account not yet converted by migration 007 */ ?>
  <?= $stat(url('tickets/approvals.php'), $approvals['pending'], 'Waiting for approval', 'clipboard-check', 'warn', $approvals['pending'] > 0) ?>
  <?= $stat(url_with('tickets/approvals.php', ['show' => 'all']), $approvals['decided_today'], 'Decided by you today', 'check-circle', 'ok') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'active']), $mine['in_hand'] + $mine['waiting'], 'My active tickets', 'ticket') ?>
<?php else: ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'active']), $counts['in_hand'], 'With the support teams', 'activity') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'waiting']), $counts['waiting'], 'Waiting on you', 'clock', 'warn', $counts['waiting'] > 0) ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'resolved']), $counts['resolved'], 'Resolved', 'check-circle', 'ok') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'all']), $counts['total'], 'All my tickets', 'ticket') ?>
<?php endif; ?>
</div>

<div class="tiles">
  <?php if ($approvals !== null): ?>
    <a class="tile" href="<?= e(url('tickets/approvals.php')) ?>">
      <h2>Approvals</h2>
      <p><?= $approvals['pending'] === 0 ? 'No requests are waiting for approval.'
             : e($approvals['pending'] . ' request' . ($approvals['pending'] === 1 ? ' is' : 's are') . ' waiting for approval.') ?></p>
      <span class="tile-link">Review requests →</span>
    </a>
  <?php endif; ?>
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
    <p>Raise a request for ITG, CCG, TSG or IMS, or report a problem.</p>
    <span class="tile-link">Report a problem →</span>
  </a>
  <a class="tile" href="<?= e(url('tickets/mine.php')) ?>">
    <h2>My tickets</h2>
    <p><?= $mine['waiting'] > 0
          ? e('A support team is waiting for your answer on ' . $mine['waiting'] . ' ticket' . ($mine['waiting'] === 1 ? '' : 's') . '.')
          : e($mine['in_hand'] . ' of your tickets ' . ($mine['in_hand'] === 1 ? 'is' : 'are') . ' with the support teams.') ?></p>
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
