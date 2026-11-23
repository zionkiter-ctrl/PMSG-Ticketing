<?php
// The signed-in person's own tickets, with status filters.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/../includes/ticket_ui.php';

const MINE_TABS = [
    'active'   => 'Active',
    'unread'   => 'Unread updates',   // tickets with a notification I have not read yet
    'approval' => 'Waiting for approval',
    'waiting'  => 'Waiting on you',
    'resolved' => 'Resolved',
    'closed'   => 'Closed',
    'all'      => 'All',
];
// "Drafts" (saved, not yet sent) appears once migration 008 has run.
$draftsOn = drafts_available();
$mineTabs = MINE_TABS + ($draftsOn ? ['drafts' => 'Drafts'] : []);
$show = (string) ($_GET['show'] ?? 'active');
if (!isset($mineTabs[$show])) {
    $show = 'active';
}
$q = clean_line((string) ($_GET['q'] ?? ''));
$q = mb_substr($q, 0, 100);

$where = ['t.requester_id = ?'];
$params = [(int) $me['id']];
$where[] = match ($show) {
    'active'   => "t.status IN ('pending_approval'," . sql_in(ACTIVE_STATUSES) . ')',
    'unread'   => 't.id IN (SELECT n.ticket_id FROM notifications n WHERE n.user_id = ? AND n.is_read = 0)',
    'approval' => "t.status = 'pending_approval'",
    'waiting'  => "t.status = 'waiting'",
    'resolved' => "t.status = 'resolved'",
    'closed'   => "t.status IN ('closed','cancelled','rejected')",
    default    => '1 = 1',
};
if ($show === 'unread') {
    $params[] = (int) $me['id'];
}
if ($q !== '') {
    $where[] = '(t.subject LIKE ? OR t.reference LIKE ?)';
    $params[] = like_pattern($q);
    $params[] = like_pattern($q);
}

$perPage = (int) cfg('tickets_per_page');
$drafts = [];
if ($show === 'drafts') {
    $rows = []; $total = 0; $page = 1;
    $drafts = own_drafts($me);
    if ($q !== '') {
        $drafts = array_values(array_filter($drafts, static fn(array $d): bool => mb_stripos($d['subject'], $q) !== false));
    }
} else {
    [$rows, $total, $page] = ticket_rows($where, $params, 't.updated_at DESC, t.id DESC', page_number(), $perPage);
}
$counts = my_ticket_counts($me);
// Which of my tickets have news I have not seen (bold + dot); opening the ticket marks it read.
$unread = unread_ticket_counts((int) $me['id']);
$st = db()->prepare('SELECT COUNT(DISTINCT n.ticket_id) FROM notifications n JOIN tickets t ON t.id = n.ticket_id
                     WHERE n.user_id = ? AND n.is_read = 0 AND t.requester_id = ?');
$st->execute([(int) $me['id'], (int) $me['id']]);
$unreadCount = (int) $st->fetchColumn();
$tabCounts = ['active' => $counts['in_hand'] + $counts['waiting'], 'unread' => $unreadCount, 'approval' => $counts['pending_approval'],
              'waiting' => $counts['waiting']] + ($draftsOn ? ['drafts' => count_own_drafts($me)] : []);
$keep = ['q' => $q];

$page_title = 'My tickets';
$nav = 'mine';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>My tickets</h1>
    <p class="sub">Everything you have sent to the support teams, newest activity first.</p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
</div>

<?php if ($counts['waiting'] > 0 && $show !== 'waiting'): ?>
  <div class="notice notice-warn" role="status">
    A support team is waiting for your answer on <?= (int) $counts['waiting'] ?> ticket<?= $counts['waiting'] === 1 ? '' : 's' ?>.
    <a href="<?= e(url_with('tickets/mine.php', ['show' => 'waiting'])) ?>">Show them</a>
  </div>
<?php endif; ?>

<div class="list-head">
  <?= filter_tabs('tickets/mine.php', 'show', $show, $mineTabs, $keep, $tabCounts) ?>
  <form method="get" action="<?= e(url('tickets/mine.php')) ?>" class="search-form" role="search">
    <input type="hidden" name="show" value="<?= e($show) ?>">
    <label for="q" class="visually-hidden">Search my tickets</label>
    <input id="q" type="search" name="q" class="search" value="<?= e($q) ?>" placeholder="Search subject or reference">
    <button type="submit" class="btn btn-quiet">Search</button>
  </form>
</div>

<?php if ($show === 'drafts'): ?>
  <?php if (!$drafts): ?>
    <div class="empty panel">
      <p><?= $q !== '' ? 'No drafts match your search.' : 'No saved drafts.' ?></p>
      <p class="muted small">On the new ticket form, "Save as draft" keeps what you typed so you can finish later.</p>
      <p><a href="<?= e(url('tickets/new.php')) ?>">Create New Ticket →</a></p>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="ticket-table">
        <thead>
          <tr><th scope="col">Draft</th><th scope="col">Team</th><th scope="col">Last saved</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
        </thead>
        <tbody>
        <?php foreach ($drafts as $d): $dSubject = $d['subject'] !== '' ? $d['subject'] : '(no subject yet)'; ?>
          <tr>
            <td data-label="Draft" class="cell-main">
              <a class="ticket-link" href="<?= e(url_with('tickets/new.php', ['draft' => (int) $d['id']])) ?>"><?= e($dSubject) ?></a>
              <span class="ref small muted">Not sent<?= $d['request_type'] ? ' · ' . e(request_type_label($d['request_type'])) : '' ?></span>
            </td>
            <td data-label="Team"><?= $d['support_group'] ? team_badge($d['support_group']) : '<span class="muted small">Not chosen</span>' ?></td>
            <td data-label="Last saved" class="small cell-time"><?= time_tag($d['updated_at']) ?></td>
            <td data-label="Actions" class="draft-actions cell-full">
              <a class="btn btn-quiet" href="<?= e(url_with('tickets/new.php', ['draft' => (int) $d['id']])) ?>">Continue<span class="visually-hidden"> <?= e($dSubject) ?></span></a>
              <form method="post" action="<?= e(url('tickets/draft_delete.php')) ?>" class="inline"
                    data-confirm="Delete the draft &quot;<?= e($dSubject) ?>&quot;? This cannot be undone.">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                <button type="submit" class="btn btn-danger"><?= icon('trash', 14) ?> Delete<span class="visually-hidden"> <?= e($dSubject) ?></span></button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="muted small list-foot"><?= count($drafts) ?> draft<?= count($drafts) === 1 ? '' : 's' ?> · drafts are only visible to you</p>
  <?php endif; ?>
<?php elseif (!$rows): ?>
  <div class="empty panel">
    <?php if ($q !== '' || $show !== 'all'): ?>
      <p>No tickets match this view.</p>
      <p><a href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">Show all my tickets</a> ·
         <a href="<?= e(url('tickets/new.php')) ?>">Report a problem →</a></p>
    <?php else: ?>
      <p>No tickets yet.</p>
      <p><a class="btn" href="<?= e(url('tickets/new.php')) ?>">Report a problem →</a></p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="ticket-table">
      <thead>
        <tr><th scope="col">Ticket</th><th scope="col">Status</th><th scope="col">Priority</th>
            <th scope="col">Category</th><th scope="col">Last update</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $t): $isNew = isset($unread[(int) $t['id']]); ?>
        <tr<?= $isNew ? ' class="row-unread"' : '' ?>>
          <td data-label="Ticket" class="cell-main">
            <a class="ticket-link" href="<?= e(ticket_url($t['reference'])) ?>"><?php if ($isNew): ?><span class="unread-dot" aria-hidden="true"></span><span
               class="visually-hidden">New update: </span><?php endif; ?><?= e($t['subject']) ?></a>
            <?= ticket_meta($t) ?>
          </td>
          <td data-label="Status"><?= status_badge($t['status'], true) ?></td>
          <td data-label="Priority"><?= priority_badge($t['priority']) ?></td>
          <td data-label="Category" class="small cell-hide-sm"><?= e(category_display($t['category_name'], $t['parent_category_name'])) ?></td>
          <td data-label="Last update" class="small cell-time"><?= time_tag($t['updated_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small list-foot"><?= (int) $total ?> ticket<?= $total === 1 ? '' : 's' ?></p>
  <?= pagination('tickets/mine.php', ['show' => $show] + $keep, $page, $total, $perPage) ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
