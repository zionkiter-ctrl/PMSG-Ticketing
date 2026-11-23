<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require_once __DIR__ . '/includes/ticket_ui.php';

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
// Employee view: five cards and the latest tickets (staff dashboards are unchanged).
$isEmployee = !$staff && $approvals === null;
$emp     = $isEmployee ? employee_dashboard_counts($me) : [];
$recent  = $isEmployee ? recent_own_tickets($me, 5) : [];
$attentionTotal = $isEmployee ? $emp['waiting'] + $emp['resolved'] : 0;   // waiting for a reply or a look at the fix
$attention = $attentionTotal > 0 ? own_attention_tickets($me, 5) : [];
$noTickets = $isEmployee && $emp['total'] === 0;   // brand-new employee: friendly start instead of zeros
$draftCount = $isEmployee && drafts_available() ? count_own_drafts($me) : null;   // null until migration 008 has run

$page_title = 'Home';
$nav = 'home';
if ($isEmployee) {
    $main_class = 'page dash-page';   // the dashboard grids follow the page width (container queries in style.css)
}
require __DIR__ . '/includes/header.php';
?>
<?php if ($isEmployee): ?>
<div class="page-head dash-head">
  <div>
    <p class="page-eyebrow"><time datetime="<?= e(date('Y-m-d')) ?>"><?= e(date('l, F j')) ?></time></p>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
    <p class="sub">Track your tickets and requests in one place.</p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
</div>
<?php else: ?>
<div class="page-head">
  <div>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
    <p class="sub"><?= e($intro[$me['role']] ?? '') ?></p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> New ticket</a>
</div>
<?php endif; ?>

<?php
// One stat card as in Figma: icon, number, label, optional detail line.
// $tone: '' (team colour), info, progress, ok, warn, bad. Alert = highlighted.
$stat = static function (string $href, int $num, string $label, string $ico, string $tone = '', bool $alert = false,
                         string $detail = ''): string {
    return '<a class="stat stat-link' . ($alert ? ' stat-alert' : '') . '" href="' . e($href) . '">'
         . '<span class="stat-icon' . ($tone ? ' stat-icon-' . $tone : '') . '">' . icon($ico, 20) . '</span>'
         . '<span class="stat-text"><span class="stat-num">' . $num . '</span><span class="stat-label">' . e($label) . '</span>'
         . ($detail !== '' ? '<span class="stat-detail">' . e($detail) . '</span>' : '')
         . '</span></a>';
};
$plural = static fn (int $n, string $word): string => $n . ' ' . $word . ($n === 1 ? '' : 's');
?>
<?php if ($noTickets): ?>
  <section class="panel dash-empty" aria-labelledby="empty-title">
    <span class="dash-empty-icon"><?= icon('ticket', 28) ?></span>
    <h2 id="empty-title">You have no tickets yet</h2>
    <p>When something is broken or you need a service from ITG, CCG, TSG or IMS, create a ticket.
       You can follow every update here.</p>
    <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create your first ticket</a>
    <?php if ($draftCount): ?>
      <p class="dash-empty-drafts">You have <?= (int) $draftCount ?> saved draft<?= $draftCount === 1 ? '' : 's' ?>.
        <a href="<?= e(url_with('tickets/mine.php', ['show' => 'drafts'])) ?>">Continue a draft →</a></p>
    <?php endif; ?>
  </section>
<?php else: ?>
<div class="stats<?= $isEmployee ? ' stats-5' . ($draftCount !== null ? ' stats-6' : '') : '' ?>">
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
  <?= $stat(url_with('tickets/mine.php', ['show' => 'all']), $emp['total'], 'Total', 'ticket', '', false,
            $plural($emp['active'], 'active ticket')) ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'active']), $emp['open'], 'Open', 'inbox', 'info', false,
            $emp['pending_approval'] > 0 ? $emp['pending_approval'] . ' waiting for approval' : 'Not started yet') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'active']), $emp['in_progress'], 'In progress', 'activity', 'progress', false,
            'Being worked on') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'closed']), $emp['rejected'], 'Rejected', 'x-circle', 'bad', false,
            'Not approved') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'resolved']), $emp['resolved'] + $emp['closed'], 'Resolved', 'check-circle', 'ok', false,
            $emp['closed'] . ' closed') ?>
  <?php if ($draftCount !== null): ?>
    <?= $stat(url_with('tickets/mine.php', ['show' => 'drafts']), $draftCount, 'Saved drafts', 'file-pen', 'drafts', false,
              $draftCount === 0 ? 'Nothing saved' : 'Not sent yet') ?>
  <?php endif; ?>
<?php endif; ?>
</div>

<?php if ($isEmployee):
    // Quick access: a card per support team (opens Create New Ticket with that team chosen), Help center, My requests.
    $quickTeams = [
        'ITG' => ['IT Support', 'Devices, systems, access'],
        'CCG' => ['Cost Control Group', 'Rates, vendors, documents'],
        'TSG' => ['Technical Services', 'Drawings, reviews, site support'],
        'IMS' => ['Integrated Management', 'Documents, audits, safety'],
    ];
?>
<nav class="quick-grid" aria-label="Quick access">
  <?php foreach ($quickTeams as $qTeam => [$qTitle, $qText]): ?>
    <a class="quick-card quick-<?= e(strtolower($qTeam)) ?>" href="<?= e(url_with('tickets/new.php', ['team' => $qTeam])) ?>">
      <span class="quick-icon"><?= icon('ticket', 22) ?></span>
      <span class="quick-text"><strong><span class="visually-hidden">New ticket for </span><?= e($qTitle) ?></strong><span><?= e($qText) ?></span></span>
      <span class="quick-arrow"><?= icon('arrow-right', 18) ?></span>
    </a>
  <?php endforeach; ?>
  <a class="quick-card quick-tinted quick-help" href="<?= e(url('help.php')) ?>">
    <span class="quick-icon"><?= icon('book-open', 22) ?></span>
    <span class="quick-text"><strong>Help center</strong><span>Browse FAQs and answers</span></span>
    <span class="quick-arrow"><?= icon('arrow-right', 18) ?></span>
  </a>
  <a class="quick-card quick-tinted quick-mine" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">
    <span class="quick-icon"><?= icon('ticket', 22) ?></span>
    <span class="quick-text"><strong>My requests</strong><span>View statuses and updates</span></span>
    <span class="quick-arrow"><?= icon('arrow-right', 18) ?></span>
  </a>
</nav>
<?php endif; ?>

<?php if ($attention): ?>
<section class="attention-panel" aria-labelledby="attention-title">
  <div class="attention-head">
    <span class="attention-icon"><?= icon('alert-circle', 20) ?></span>
    <div>
      <h2 id="attention-title">Needs your attention</h2>
      <p>These requests are waiting for your reply or completion confirmation.</p>
    </div>
  </div>
  <ul class="attention-list">
    <?php foreach ($attention as $t): ?>
      <li>
        <div class="attention-item">
          <strong class="attention-subject"><?= e($t['subject']) ?></strong>
          <span class="attention-meta"><span class="ref"><?= e($t['reference']) ?></span> ·
            <?= $t['status'] === 'waiting'
                ? e('Reply to ' . ($t['support_group'] ?? 'the support team'))
                : 'Review the resolution' ?></span>
        </div>
        <a class="btn attention-btn" href="<?= e(ticket_url($t['reference'])) ?>">Review request<?= icon('arrow-right', 15) ?><span
           class="visually-hidden"> <?= e($t['reference']) ?></span></a>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($attentionTotal > count($attention)): ?>
    <p class="attention-more"><a class="panel-link" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">
      <?= (int) ($attentionTotal - count($attention)) ?> more in My Tickets<?= icon('chevron-right', 15) ?></a></p>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($isEmployee): ?>
<div class="dash-grid">
<section class="panel recent-panel" aria-labelledby="recent-title">
  <div class="panel-head">
    <h2 id="recent-title">My recent tickets</h2>
    <a class="panel-link" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">View all<?= icon('chevron-right', 15) ?></a>
  </div>
  <?php if (!$recent): ?>
    <p class="recent-empty">No tickets yet. <a href="<?= e(url('tickets/new.php')) ?>">Create a ticket →</a></p>
  <?php else: ?>
    <ul class="recent-list">
      <?php foreach ($recent as $t): ?>
        <li>
          <a class="recent-row" href="<?= e(ticket_url($t['reference'])) ?>">
            <span class="recent-ref ref"><?= e($t['reference']) ?></span>
            <span class="recent-subject"><?= e($t['subject']) ?></span>
            <span class="recent-team"><?= team_badge($t['support_group']) ?></span>
            <span class="recent-status"><?= status_badge($t['status'], true) ?></span>
            <span class="recent-time small muted"><span class="visually-hidden">Last update </span><?= time_tag($t['updated_at']) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>

<div class="dash-side">
  <section class="panel ring-panel" aria-labelledby="ring-title">
    <div class="panel-head"><h2 id="ring-title">Ticket status overview</h2></div>
    <?php
    $ringSlices = [
        'open'     => ['Open', $emp['open']],
        'progress' => ['In progress', $emp['in_progress']],
        'waiting'  => ['Waiting on you', $emp['waiting']],
        'resolved' => ['Resolved', $emp['resolved']],
        'rejected' => ['Rejected', $emp['rejected']],
        'closed'   => ['Closed / cancelled', $emp['closed'] + $emp['cancelled']],
    ];
    ?>
    <div class="ring-body">
      <?= status_ring($ringSlices) ?>
      <ul class="ring-legend">
        <?php foreach ($ringSlices as $rKey => [$rLabel, $rCount]): ?>
          <li><span class="ring-key ring-key-<?= e($rKey) ?>" aria-hidden="true"></span>
              <span class="ring-label"><?= e($rLabel) ?></span><span class="ring-count"><?= (int) $rCount ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

</div>
</div>
<?php endif; ?>
<?php endif; /* $noTickets */ ?>

<?php if (!$isEmployee): ?>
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
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
