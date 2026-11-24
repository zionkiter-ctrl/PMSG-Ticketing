<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require_once __DIR__ . '/includes/ticket_ui.php';

// One short line under the greeting, per role.
$intro = [
    'employee'   => 'Track your tickets and requests in one place.',
    'agent'      => 'Pick up tickets, keep requesters updated and resolve issues.',
    'it_manager' => 'Requests waiting for your decision, at a glance.',
    'admin'      => 'Approvals, the support teams and people, at a glance.',
];

$firstName = explode(' ', trim($me['full_name']))[0];
$hour = (int) date('G');
$greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

$staff = is_staff($me);
$counts = dashboard_counts($me);
$mine = my_ticket_counts($me);
$approvals = is_approver($me) ? approval_counts($me) : null;
// Employee view: stat cards, quick access, "Needs your attention", recent tickets and the status chart.
// Staff views: the same card style with their own counts and quick access.
$isEmployee = !$staff && $approvals === null;
$emp     = $isEmployee ? employee_dashboard_counts($me) : [];
$recent  = $isEmployee ? recent_own_tickets($me, 7) : [];
// "Needs your attention" (always shown, with "You're all caught up" when empty). Rows: [subject, reference, what to do].
$attentionRows = [];
if ($isEmployee) {
    // Tickets waiting for the employee's reply or a look at the resolution.
    $attentionTotal = $emp['waiting'] + $emp['resolved'];
    foreach ($attentionTotal > 0 ? own_attention_tickets($me, 5) : [] as $t) {
        $attentionRows[] = [$t['subject'], $t['reference'],
            $t['status'] === 'waiting' ? 'Reply to ' . ($t['support_group'] ?? 'the support team') : 'Review the resolution'];
    }
} elseif ($staff) {
    // Tickets assigned to them where the requester replied, and overdue tickets (theirs or nobody's).
    $staffAttention = staff_attention_tickets($me);
    $attentionTotal = count($staffAttention);
    foreach (array_slice($staffAttention, 0, 5) as $t) {
        $attentionRows[] = [$t['subject'], $t['reference'],
            ($t['reason'] === 'replied' ? $t['requester_name'] . ' replied' : 'Overdue, was due ' . time_ago($t['due_resolution_at']))
            . ($t['assignee_id'] === null ? ' · Unassigned' : '')];
    }
} else {
    $attentionTotal = 0;
}
$noTickets = $isEmployee && $emp['total'] === 0;   // brand-new employee: friendly start instead of zeros
$draftCount = $isEmployee && drafts_available() ? count_own_drafts($me) : null;   // null until migration 008 has run

$page_title = 'Home';
$nav = 'home';
$main_class = 'page dash-page';   // the dashboard grids follow the page width (container queries in style.css)
$staffTeam = $staff ? user_group($me) : null;   // agents of one team: 'ITG' ...; null = every team
require __DIR__ . '/includes/header.php';
?>
<div class="page-head dash-head">
  <div>
    <p class="page-eyebrow"><time datetime="<?= e(date('Y-m-d')) ?>"><?= e(date('l, F j')) ?></time></p>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
    <p class="sub"><?= e($intro[$me['role']] ?? '') ?></p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
</div>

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
<?php
$statCols = $isEmployee ? ($draftCount !== null ? 6 : 5) : ($staff ? ($approvals !== null ? 5 : 4) : 3);
?>
<div class="stats stats-5 stats-cols-<?= (int) $statCols ?>">
<?php if ($staff): ?>
  <?php if ($approvals !== null): ?>
    <?= $stat(url('tickets/approvals.php'), $approvals['pending'], 'Waiting for approval', 'clipboard-check', 'warn', $approvals['pending'] > 0,
              $approvals['pending'] > 0 ? 'Need your decision' : 'Nothing to decide') ?>
  <?php endif; ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'unassigned']), $counts['unassigned'], 'Unassigned', 'inbox', 'info', false,
            'Waiting to be picked up') ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'mine']), $counts['mine'], 'Assigned to me', 'user-check', '', false,
            'In your hands') ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'all']), $counts['active'], 'Active tickets', 'activity', 'ok', false,
            $staffTeam ? 'Across ' . $staffTeam : 'Across all teams') ?>
  <?= $stat(url_with('tickets/queue.php', ['view' => 'all']), $counts['overdue'], 'Overdue', 'alert-triangle', 'bad', $counts['overdue'] > 0,
            $counts['overdue'] > 0 ? 'Past the due time' : 'All on time') ?>
<?php elseif ($approvals !== null): /* a former IT Manager account not yet converted by migration 007 */ ?>
  <?= $stat(url('tickets/approvals.php'), $approvals['pending'], 'Waiting for approval', 'clipboard-check', 'warn', $approvals['pending'] > 0,
            'Need your decision') ?>
  <?= $stat(url_with('tickets/approvals.php', ['show' => 'all']), $approvals['decided_today'], 'Decided today', 'check-circle', 'ok', false,
            'By you') ?>
  <?= $stat(url_with('tickets/mine.php', ['show' => 'active']), $mine['in_hand'] + $mine['waiting'], 'My active tickets', 'ticket', '', false,
            'Your own requests') ?>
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
    // Option B (layout system, 2026-11-24): stats -> 8/4 (attention + recent | start a request + status) -> 6/6.
    $quickTeams = [
        'ITG' => ['IT Support', 'Devices, systems, access'],
        'CCG' => ['Cost Control Group', 'Rates, vendors, documents'],
        'TSG' => ['Technical Services', 'Drawings, reviews, site support'],
        'IMS' => ['Integrated Management', 'Documents, audits, safety'],
    ];
    require_once __DIR__ . '/includes/notification_ui.php';
    $dashNotes = own_notifications((int) $me['id'], false, 1, 4);
    $ringSlices = [
        'open'     => ['Open', $emp['open']],
        'progress' => ['In progress', $emp['in_progress']],
        'waiting'  => ['Waiting on you', $emp['waiting']],
        'resolved' => ['Resolved', $emp['resolved']],
        'rejected' => ['Rejected', $emp['rejected']],
        'closed'   => ['Closed / cancelled', $emp['closed'] + $emp['cancelled']],
    ];
?>
<div class="split-8-4 dash-main">
  <div class="stack">
    <?php require __DIR__ . '/includes/attention_panel.php'; ?>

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
  </div>

  <div class="stack">
    <nav class="panel" aria-labelledby="start-title">
      <div class="panel-head"><h2 id="start-title">Start a request</h2></div>
      <ul class="link-list">
        <?php foreach ($quickTeams as $qTeam => [$qTitle, $qText]): ?>
          <li><a class="link-row quick-<?= e(strtolower($qTeam)) ?>" href="<?= e(url_with('tickets/new.php', ['team' => $qTeam])) ?>">
            <span class="link-icon"><?= icon('ticket', 18) ?></span>
            <span class="link-text"><strong><span class="visually-hidden">New ticket for </span><?= e($qTitle) ?></strong><span><?= e($qText) ?></span></span>
            <span class="link-arrow"><?= icon('chevron-right', 16) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <section class="panel ring-panel" aria-labelledby="ring-title">
      <div class="panel-head"><h2 id="ring-title">Ticket status overview</h2></div>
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

<div class="split-6-6">
  <section class="panel notes-dash" aria-labelledby="notes-title">
    <div class="panel-head">
      <h2 id="notes-title">Recent notifications</h2>
      <a class="panel-link" href="<?= e(url('notifications.php')) ?>">View all<?= icon('chevron-right', 15) ?></a>
    </div>
    <?php if (!$dashNotes): ?>
      <p class="recent-empty">No notifications yet. Updates on your tickets will appear here.</p>
    <?php else: ?>
      <div class="notes-dash-list">
        <?php foreach ($dashNotes as $dNote): ?><?= notification_item($dNote, true) ?><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>

  <nav class="panel" aria-labelledby="help-title">
    <div class="panel-head"><h2 id="help-title">Help &amp; shortcuts</h2></div>
    <ul class="link-list">
      <li><a class="link-row quick-help" href="<?= e(url('help.php')) ?>"><span class="link-icon"><?= icon('book-open', 18) ?></span>
        <span class="link-text"><strong>FAQs</strong><span>Answers to common questions</span></span><span class="link-arrow"><?= icon('chevron-right', 16) ?></span></a></li>
      <li><a class="link-row quick-mine" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>"><span class="link-icon"><?= icon('ticket-check', 18) ?></span>
        <span class="link-text"><strong>My requests</strong><span>All your tickets and their status</span></span><span class="link-arrow"><?= icon('chevron-right', 16) ?></span></a></li>
      <?php if ($draftCount !== null): ?>
      <li><a class="link-row quick-brand" href="<?= e(url_with('tickets/mine.php', ['show' => 'drafts'])) ?>"><span class="link-icon"><?= icon('file-pen', 18) ?></span>
        <span class="link-text"><strong>Saved drafts</strong><span><?= $draftCount === 0 ? 'Nothing saved' : $plural($draftCount, 'draft') . ' not sent yet' ?></span></span><span class="link-arrow"><?= icon('chevron-right', 16) ?></span></a></li>
      <?php endif; ?>
      <li><a class="link-row quick-ok" href="<?= e(url('profile.php')) ?>"><span class="link-icon"><?= icon('user', 18) ?></span>
        <span class="link-text"><strong>My profile</strong><span>Your details, password and appearance</span></span><span class="link-arrow"><?= icon('chevron-right', 16) ?></span></a></li>
    </ul>
  </nav>
</div>
<?php endif; ?>
<?php endif; /* $noTickets */ ?>

<?php if (!$isEmployee):
    // Staff quick access: [colour class, icon, title, one line, link]
    $quick = [];
    if ($approvals !== null) {
        $quick[] = ['quick-warn', 'clipboard-check', 'Ticket approvals',
                    $approvals['pending'] > 0 ? $approvals['pending'] . ' waiting for a decision' : 'Nothing waiting', url('tickets/approvals.php')];
    }
    if ($staff) {
        $quick[] = ['quick-help', 'inbox', $me['role'] === 'admin' ? 'Unassigned tickets' : 'Available tickets',
                    $counts['unassigned'] > 0 ? $counts['unassigned'] . ' to pick up' : 'Nothing to pick up',
                    url_with('tickets/queue.php', ['view' => 'unassigned'])];
        $quick[] = ['quick-brand', 'user-check', 'Assigned to me',
                    $counts['mine'] > 0 ? $counts['mine'] . ' in your hands' : 'Nothing assigned', url_with('tickets/queue.php', ['view' => 'mine'])];
    }
    if ($me['role'] === 'admin') {
        $quick[] = ['quick-mine', 'users', 'User management', 'Accounts, roles and passwords', url('admin/users.php')];
    } elseif ($staff) {
        $quick[] = ['quick-ok', 'layers', 'All team tickets', $staffTeam ? 'Everything for ' . $staffTeam : 'Everything for every team',
                    url_with('tickets/queue.php', ['view' => 'all'])];
    }
    $quick[] = ['quick-tinted quick-help', 'book-open', 'FAQs', 'Answers to common questions', url('help.php')];
    $quick[] = ['quick-tinted quick-mine', 'ticket', 'My requests', 'Tickets you raised yourself', url_with('tickets/mine.php', ['show' => 'all'])];
?>
<div class="split-8-4 dash-main">
  <div class="stack">
    <?php if ($staff) { require __DIR__ . '/includes/attention_panel.php'; } ?>
  </div>
  <div class="stack">
    <nav class="panel" aria-labelledby="quick-title">
      <div class="panel-head"><h2 id="quick-title">Quick access</h2></div>
      <ul class="link-list">
        <?php foreach ($quick as [$qClass, $qIcon, $qTitle, $qText, $qHref]): ?>
          <li><a class="link-row <?= e(str_replace('quick-tinted ', '', $qClass)) ?>" href="<?= e($qHref) ?>">
            <span class="link-icon"><?= icon($qIcon, 18) ?></span>
            <span class="link-text"><strong><?= e($qTitle) ?></strong><span><?= e($qText) ?></span></span>
            <span class="link-arrow"><?= icon('chevron-right', 16) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
  </div>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
