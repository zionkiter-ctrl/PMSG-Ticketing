<?php
// The signed-in person's own tickets, with status filters, a priority / traffic light colour filter and a sort.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('tickets.view');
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
const MINE_SORTS = [
    'updated' => ['Recent activity',   't.updated_at DESC, t.id DESC'],
    'urgent'  => ['Most urgent first', "FIELD(t.priority, 'critical','high','medium','low'), t.updated_at DESC, t.id DESC"],
    'newest'  => ['Newest first',      't.created_at DESC, t.id DESC'],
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
// A priority (critical ...) or a traffic light colour (red / yellow / green), as in the support queue.
$priority = (string) ($_GET['priority'] ?? '');
$priorityValues = priority_filter_values($priority);
$priority = $priorityValues ? $priority : '';
$sort = (string) ($_GET['sort'] ?? 'updated');
$sort = isset(MINE_SORTS[$sort]) ? $sort : 'updated';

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
if ($priority !== '') {
    $where[] = 't.priority IN (' . implode(',', array_fill(0, count($priorityValues), '?')) . ')';
    array_push($params, ...$priorityValues);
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
    [$rows, $total, $page] = ticket_rows($where, $params, MINE_SORTS[$sort][1], page_number(), $perPage);
}
$counts = my_ticket_counts($me);
// Which of my tickets have news I have not seen (bold + dot); opening the ticket marks it read.
$unread = unread_ticket_counts((int) $me['id']);
$st = db()->prepare('SELECT COUNT(DISTINCT n.ticket_id) FROM notifications n JOIN tickets t ON t.id = n.ticket_id
                     WHERE n.user_id = ? AND n.is_read = 0 AND t.requester_id = ?');
$st->execute([(int) $me['id'], (int) $me['id']]);
$unreadCount = (int) $st->fetchColumn();
// Resolved / Closed / All counts too, so every tab shows a number.
$st = db()->prepare("SELECT COALESCE(SUM(status = 'resolved'), 0), COALESCE(SUM(status IN ('closed','cancelled','rejected')), 0), COUNT(*)
                     FROM tickets WHERE requester_id = ?");
$st->execute([(int) $me['id']]);
[$resolvedCount, $closedCount, $allCount] = array_map('intval', $st->fetch(PDO::FETCH_NUM) ?: [0, 0, 0]);
$tabCounts = ['active' => $counts['in_hand'] + $counts['waiting'], 'unread' => $unreadCount, 'approval' => $counts['pending_approval'],
              'waiting' => $counts['waiting'], 'resolved' => $resolvedCount, 'closed' => $closedCount, 'all' => $allCount]
           + ($draftsOn ? ['drafts' => count_own_drafts($me)] : []);
$keep = array_filter(['q' => $q, 'priority' => $priority, 'sort' => $sort === 'updated' ? '' : $sort]);

$page_title = 'My tickets';
$nav = 'mine';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <h1>My tickets</h1>
    <p class="sub">Everything you have sent to the support teams, <?= e(['updated' => 'newest activity first', 'urgent' => 'most urgent first', 'newest' => 'newest tickets first'][$sort]) ?>.</p>
  </div>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
  </div>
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
    <?php if ($show !== 'drafts'): $pOpts = priority_filter_options(); ?>
      <span class="mine-filters">
        <label for="m-priority" class="visually-hidden">Priority</label>
        <select id="m-priority" name="priority" data-autosubmit>
          <option value="">Any priority</option>
          <optgroup label="By colour">
            <?php foreach (array_intersect_key($pOpts, PRIORITY_LIGHTS) as $pv => $pl): ?>
              <option value="<?= e($pv) ?>"<?= $priority === $pv ? ' selected' : '' ?>><?= e($pl) ?></option>
            <?php endforeach; ?>
          </optgroup>
          <optgroup label="By priority">
            <?php foreach (array_diff_key($pOpts, PRIORITY_LIGHTS) as $pv => $pl): ?>
              <option value="<?= e($pv) ?>"<?= $priority === $pv ? ' selected' : '' ?>><?= e($pl) ?></option>
            <?php endforeach; ?>
          </optgroup>
        </select>
        <label for="m-sort" class="visually-hidden">Sort by</label>
        <select id="m-sort" name="sort" data-autosubmit>
          <?php foreach (MINE_SORTS as $sk => [$sl]): ?>
            <option value="<?= e($sk) ?>"<?= $sort === $sk ? ' selected' : '' ?>>Sort: <?= e($sl) ?></option>
          <?php endforeach; ?>
        </select>
      </span>
    <?php endif; ?>
    <label for="q" class="visually-hidden">Search my tickets</label>
    <span class="search-field"><?= icon('search', 16) ?><input id="q" type="search" name="q" class="search" value="<?= e($q) ?>" placeholder="Subject or PMSG number"></span>
    <button type="submit" class="btn btn-quiet">Search</button>
  </form>
</div>

<?php if ($show === 'drafts'): ?>
  <?php if (!$drafts): ?>
    <div class="empty panel empty-state">
      <span class="empty-icon"><?= icon('file-pen', 26) ?></span>
      <h2><?= $q !== '' ? 'No drafts match your search' : 'No saved drafts' ?></h2>
      <p>On the new ticket form, "Save as draft" keeps what you typed so you can finish later.</p>
      <p class="empty-actions"><a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 15) ?> Create New Ticket</a></p>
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
              <span class="row-meta"><span class="badge badge-off">Draft</span><span>Not sent yet<?= $d['request_type'] ? ' · ' . e(request_type_label($d['request_type'])) : '' ?></span></span>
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
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon($q !== '' ? 'search' : 'ticket', 26) ?></span>
    <?php if ($q !== ''): ?>
      <h2>No tickets match “<?= e($q) ?>”</h2>
      <p>Check the spelling, search by the PMSG number, or look in all your tickets.</p>
      <p class="empty-actions"><a class="btn btn-quiet" href="<?= e(url_with('tickets/mine.php', ['show' => $show])) ?>"><?= icon('x', 15) ?> Clear search</a>
        <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 15) ?> Create New Ticket</a></p>
    <?php elseif ($priority !== ''): ?>
      <h2>No tickets with this priority</h2>
      <p>None of your tickets in “<?= e($mineTabs[$show]) ?>” are <?= e(priority_filter_options()[$priority] ?? $priority) ?>.</p>
      <p class="empty-actions"><a class="btn btn-quiet" href="<?= e(url_with('tickets/mine.php', ['show' => $show] + array_diff_key($keep, ['priority' => 1]))) ?>"><?= icon('x', 15) ?> Clear priority filter</a></p>
    <?php elseif ($show !== 'all'): ?>
      <h2>Nothing here</h2>
      <p>None of your tickets are in “<?= e($mineTabs[$show]) ?>” right now.</p>
      <p class="empty-actions"><a class="btn btn-quiet" href="<?= e(url_with('tickets/mine.php', ['show' => 'all'])) ?>">Show all my tickets</a>
        <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 15) ?> Create New Ticket</a></p>
    <?php else: ?>
      <h2>No tickets yet</h2>
      <p>When something is broken or you need a service, create a ticket and follow it here.</p>
      <p class="empty-actions"><a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 15) ?> Create New Ticket</a></p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table class="ticket-table mine-table">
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
