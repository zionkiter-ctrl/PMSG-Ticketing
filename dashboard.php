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
$approvals = can_see_approvals($me) ? approval_counts($me) : null;
// Roles & permissions: only what this person may open is shown.
$canSeeOwn = user_can($me, 'tickets.view');      // employees: their tickets; agents: also their team's queue
$canCreate = user_can($me, 'tickets.create');
$canFaq = user_can($me, 'faq.view');
$staffQueue = $staff && $canSeeOwn;
// Employee view: stat cards, quick access, "Needs your attention", recent tickets and the status chart.
// Staff views: the same card style with their own counts and quick access.
$isEmployee = $me['role'] === 'employee';
$emp     = $isEmployee ? employee_dashboard_counts($me) : [];
$recent  = $isEmployee ? recent_own_tickets($me, 6) : [];
// "Needs your attention" (always shown, with "You're all caught up" when empty). Rows: [subject, reference, what to do].
$attentionRows = [];
if ($isEmployee) {
    // Tickets waiting for the employee's reply or a look at the resolution.
    $attentionTotal = $emp['waiting'] + $emp['resolved'];
    foreach ($attentionTotal > 0 ? own_attention_tickets($me, 5) : [] as $t) {
        $attentionRows[] = [$t['subject'], $t['reference'],
            $t['status'] === 'waiting' ? 'Reply to ' . ($t['support_group'] ?? 'the support team') : 'Review the resolution'];
    }
} elseif ($staffQueue) {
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
$noTickets = $isEmployee && $canCreate && $emp['total'] === 0;   // brand-new employee: friendly start instead of zeros
$draftCount = $isEmployee && drafts_available() ? count_own_drafts($me) : null;   // null until migration 008 has run

$page_title = 'Home';
$nav = 'home';
$main_class = 'page dash-page';   // the dashboard grids follow the page width (container queries in style.css)
$staffTeam = $staff ? user_group($me) : null;   // agents of one team: 'ITG' ...; null = every team
require __DIR__ . '/includes/header.php';
?>
<?php /* Greeting banner in the portal's own colour, with a live clock (app.js keeps it current). */ ?>
<?php if ($me['role'] === 'admin'):
    require_once __DIR__ . '/lib/backup.php';
    $lastGood = backup_last_good();
    if (backup_stale($lastGood)): ?>
  <div class="notice notice-warn backup-warn" role="status"><?= icon('database', 16) ?>
    <span><?= $lastGood ? 'The last working backup is from ' . e(fmt_datetime((string) $lastGood['manifest']['created_at'])) . '.' : 'There is no working backup yet.' ?>
      <a href="<?= e(url('admin/backups.php')) ?>">Open Backups</a></span></div>
<?php endif; endif; ?>
<div class="page-head dash-head dash-hero">
  <div>
    <p class="page-eyebrow"><time datetime="<?= e(date('Y-m-d')) ?>"><?= e(date('l, F j')) ?></time>
      <span class="hero-dot" aria-hidden="true">·</span>
      <time class="hero-clock" data-clock datetime="<?= e(date('H:i')) ?>"><?= icon('clock', 14) ?><span><?= e(date('g:i A')) ?></span></time></p>
    <h1><?= e($greeting) ?>, <?= e($firstName) ?></h1>
    <p class="sub"><?= e($intro[$me['role']] ?? '') ?></p>
  </div>
  <?php if ($canSeeOwn || $canCreate): ?>
  <div class="hero-actions">
    <?php if ($canSeeOwn): ?><a class="btn btn-hero" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>"><?= icon('ticket-check', 16) ?> My requests</a><?php endif; ?>
    <?php if ($canCreate): ?><a class="btn btn-hero" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a><?php endif; ?>
  </div>
  <?php endif; ?>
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
    <?php if ($approvals !== null): /* Roles & permissions gave employees "Approvals" */ ?>
      <p class="dash-empty-drafts"><?= $approvals['pending'] > 0 ? (int) $approvals['pending'] . ' request' . ($approvals['pending'] === 1 ? ' is' : 's are') . ' waiting for a decision.' : 'No requests are waiting for approval.' ?>
        <a href="<?= e(url('tickets/approvals.php')) ?>">Open Ticket Approvals →</a></p>
    <?php endif; ?>
  </section>
<?php else: ?>
<?php
$statCols = $isEmployee ? ($draftCount !== null ? 6 : 5) : ($staffQueue ? ($approvals !== null ? 5 : 4) : 3);
$showStats = $isEmployee ? $canSeeOwn : ($staffQueue || $approvals !== null);
?>
<?php if ($showStats): ?>
<div class="stats stats-5 stats-cols-<?= (int) $statCols ?>">
<?php if ($staffQueue): ?>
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
<?php elseif (!$isEmployee): /* approvals only: a former IT Manager account, or staff whose queue was switched off */ ?>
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
<?php endif; ?>

<?php if ($isEmployee && ($canCreate || $approvals !== null)):
    // Quick access: a card per support team (opens Create New Ticket with that team chosen), FAQs, My requests.
    $quickTeams = [
        'ITG' => ['IT Support', 'Devices, systems, access'],
        'CCG' => ['Cost Control Group', 'Rates, vendors, documents'],
        'TSG' => ['Technical Services', 'Drawings, reviews, site support'],
        'IMS' => ['Integrated Management', 'Documents, audits, safety'],
    ];
?>
<nav class="quick-grid quick-grid-4" aria-label="Start a request">
  <?php if ($approvals !== null): /* Roles & permissions gave employees "Approvals" */ ?>
    <a class="quick-card quick-warn" href="<?= e(url('tickets/approvals.php')) ?>">
      <span class="quick-icon"><?= icon('clipboard-check', 22) ?></span>
      <span class="quick-text"><strong>Ticket approvals</strong><span><?= $approvals['pending'] > 0 ? (int) $approvals['pending'] . ' waiting for a decision' : 'Nothing waiting' ?></span></span>
      <span class="quick-arrow"><?= icon('arrow-right', 18) ?></span>
    </a>
  <?php endif; ?>
  <?php foreach ($canCreate ? $quickTeams : [] as $qTeam => [$qTitle, $qText]): ?>
    <a class="quick-card quick-<?= e(strtolower($qTeam)) ?>" href="<?= e(url_with('tickets/new.php', ['team' => $qTeam])) ?>">
      <span class="quick-icon"><?= icon(TEAM_ICONS[$qTeam] ?? 'ticket', 22) ?></span>
      <span class="quick-text"><strong><span class="visually-hidden">New ticket for </span><?= e($qTitle) ?></strong><span><?= e($qText) ?></span></span>
      <span class="quick-arrow"><?= icon('arrow-right', 18) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if ($isEmployee && $canSeeOwn) { require __DIR__ . '/includes/attention_panel.php'; } ?>

<?php if ($isEmployee && ($canSeeOwn || $canFaq)): ?>
<div class="dash-grid">
<?php if ($canSeeOwn): ?>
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
<?php endif; ?>

<?php if ($canFaq): ?>
<div class="dash-side">
  <?php // The questions employees ask most; each opens the FAQs page at its topic.
  $dashFaqs = [
      ['How do I add a screenshot or a file?', 'raising'],
      ['How is the priority decided?', 'raising'],
      ['Why is my request waiting for approval?', 'following'],
      ['My ticket is "Resolved" but the problem is still there.', 'following'],
      ['Who can see my tickets?', 'account'],
  ]; ?>
  <section class="panel faq-dash" aria-labelledby="faq-dash-title">
    <div class="panel-head">
      <h2 id="faq-dash-title">FAQs</h2>
      <a class="panel-link" href="<?= e(url('help.php')) ?>">View all<?= icon('chevron-right', 15) ?></a>
    </div>
    <ul class="faq-dash-list">
      <?php foreach ($dashFaqs as [$fq, $ftopic]): ?>
        <li><a href="<?= e(url('help.php')) ?>#topic-<?= e($ftopic) ?>"><span class="faq-dash-icon"><?= icon('book-open', 16) ?></span>
          <span><?= e($fq) ?></span><?= icon('chevron-right', 16) ?></a></li>
      <?php endforeach; ?>
    </ul>
    <a class="btn btn-quiet faq-dash-more" href="<?= e(url('help.php')) ?>"><?= icon('search', 15) ?> Search all answers</a>
  </section>
</div>
<?php endif; ?>
</div>
<?php endif; ?>
<?php endif; /* $noTickets */ ?>

<?php if (!$isEmployee):
    // Staff quick access: [colour class, icon, title, one line, link]
    // Cards that would only repeat a number card above (approvals, unassigned, assigned to me, all team tickets)
    // are left out when those number cards are shown (UI-REVIEW S6, 2026-12-01).
    $quick = [];
    $dup = $showStats ?? false;
    if ($approvals !== null && !$dup) {
        $quick[] = ['quick-warn', 'clipboard-check', 'Ticket approvals',
                    $approvals['pending'] > 0 ? $approvals['pending'] . ' waiting for a decision' : 'Nothing waiting', url('tickets/approvals.php')];
    }
    if ($staffQueue && !$dup) {
        $quick[] = ['quick-help', 'inbox', $me['role'] === 'admin' ? 'Unassigned tickets' : 'Available tickets',
                    $counts['unassigned'] > 0 ? $counts['unassigned'] . ' to pick up' : 'Nothing to pick up',
                    url_with('tickets/queue.php', ['view' => 'unassigned'])];
        $quick[] = ['quick-brand', 'user-check', 'Assigned to me',
                    $counts['mine'] > 0 ? $counts['mine'] . ' in your hands' : 'Nothing assigned', url_with('tickets/queue.php', ['view' => 'mine'])];
    }
    if ($me['role'] === 'admin') {
        $quick[] = ['quick-mine', 'users', 'User management', 'Accounts, roles and passwords', url('admin/users.php')];
    } elseif ($staffQueue && !$dup) {
        $quick[] = ['quick-ok', 'layers', 'All team tickets', $staffTeam ? 'Everything for ' . $staffTeam : 'Everything for every team',
                    url_with('tickets/queue.php', ['view' => 'all'])];
    }
    if ($staffQueue && user_can($me, 'canned.view')) {
        $quick[] = ['quick-brand', 'message', 'Saved replies', 'Ready answers for common questions', url('tickets/canned.php')];
    }
    if ($canFaq) {
        $quick[] = ['quick-tinted quick-help', 'book-open', 'FAQs', 'Answers to common questions', url('help.php')];
    }
?>
<nav class="quick-grid quick-grid-staff" aria-label="Quick access">
  <?php foreach ($quick as [$qClass, $qIcon, $qTitle, $qText, $qHref]): ?>
    <a class="quick-card <?= e($qClass) ?>" href="<?= e($qHref) ?>">
      <span class="quick-icon"><?= icon($qIcon, 22) ?></span>
      <span class="quick-text"><strong><?= e($qTitle) ?></strong><span><?= e($qText) ?></span></span>
      <span class="quick-arrow"><?= icon('arrow-right', 18) ?></span>
    </a>
  <?php endforeach; ?>
</nav>
<?php if ($staffQueue) { require __DIR__ . '/includes/attention_panel.php'; } ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
