<?php
// Support queue: unassigned / mine / all, filtered by team, status, priority and category, sorted by due time.
// Agents see only their own team's tickets (ITG, CCG, TSG or IMS), and only once they need no approval or are approved.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('tickets.view', ['agent', 'admin']);
require __DIR__ . '/../includes/ticket_ui.php';

const QUEUE_VIEWS = ['unassigned' => 'Unassigned', 'mine' => 'Assigned to me', 'all' => 'All tickets'];
const QUEUE_SORTS = [
    'due'      => ['Due soonest',     't.due_resolution_at IS NULL, t.due_resolution_at ASC, t.id ASC'],
    'priority' => ['Most urgent',     "FIELD(t.priority, 'critical','high','medium','low'), t.due_resolution_at ASC, t.id ASC"],
    'newest'   => ['Newest first',    't.created_at DESC, t.id DESC'],
    'updated'  => ['Recently updated', 't.updated_at DESC, t.id DESC'],
];

// ---- Read filters from the URL (every value checked against an allow-list) ----
$view = (string) ($_GET['view'] ?? 'unassigned');
$view = isset(QUEUE_VIEWS[$view]) ? $view : 'unassigned';
$status = (string) ($_GET['status'] ?? 'active');
$status = ($status === 'active' || $status === 'any' || in_array($status, $me['role'] === 'admin' ? TICKET_STATUSES : WORK_STATUSES, true))
        ? $status : 'active';
$myGroup = user_group($me);   // null = this person sees every team
$team = (string) ($_GET['team'] ?? '');
$team = ($myGroup === null && isset(SUPPORT_GROUPS[$team])) ? $team : '';
// A priority (critical ...) or a traffic light colour (red / yellow / green = every priority with that colour).
$priority = (string) ($_GET['priority'] ?? '');
$priorityValues = priority_filter_values($priority);
$priority = $priorityValues ? $priority : '';
$categoryId = max(0, (int) ($_GET['category'] ?? 0));
$sort = (string) ($_GET['sort'] ?? 'due');
$sort = isset(QUEUE_SORTS[$sort]) ? $sort : 'due';
$q = mb_substr(clean_line((string) ($_GET['q'] ?? '')), 0, 100);

// ---- Build the query from fixed SQL pieces; values go in as parameters ----
[$where, $params] = staff_scope($me);
if ($team !== '') {
    $where[] = 't.support_group = ?';
    $params[] = $team;
}
if ($status === 'active') {
    $where[] = 't.status IN (' . sql_in(ACTIVE_STATUSES) . ')';
} elseif ($status !== 'any') {
    $where[] = 't.status = ?';
    $params[] = $status;
}
if ($priority !== '') {
    $where[] = 't.priority IN (' . implode(',', array_fill(0, count($priorityValues), '?')) . ')';
    array_push($params, ...$priorityValues);
}
if ($categoryId > 0) {
    $where[] = '(c.id = ? OR c.parent_id = ?)';   // a heading includes its sub-categories
    $params[] = $categoryId;
    $params[] = $categoryId;
}
if ($q !== '') {
    $where[] = '(t.subject LIKE ? OR t.reference LIKE ? OR r.full_name LIKE ?)';
    array_push($params, like_pattern($q), like_pattern($q), like_pattern($q));
}
$filterWhere = $where;
$filterParams = $params;

if ($view === 'unassigned') {
    $where[] = 't.assignee_id IS NULL';
} elseif ($view === 'mine') {
    $where[] = 't.assignee_id = ?';
    $params[] = (int) $me['id'];
}

$perPage = (int) cfg('tickets_per_page');
[$rows, $total, $page] = ticket_rows($where, $params, QUEUE_SORTS[$sort][1], page_number(), $perPage);

// Tab counts use the same filters.
$tabCounts = [];
foreach (['unassigned' => 't.assignee_id IS NULL', 'mine' => 't.assignee_id = ?', 'all' => null] as $key => $extra) {
    $w = $filterWhere;
    $p = $filterParams;
    if ($extra !== null) {
        $w[] = $extra;
        if ($key === 'mine') {
            $p[] = (int) $me['id'];
        }
    }
    $tabCounts[$key] = ticket_rows($w, $p, 't.id', 1, 1)[1];
}

$keep = ['team' => $team, 'status' => $status === 'active' ? '' : $status, 'priority' => $priority, 'category' => $categoryId,
         'sort' => $sort === 'due' ? '' : $sort, 'q' => $q];
$filtered = $team !== '' || $status !== 'active' || $priority !== '' || $categoryId > 0 || $q !== '';
$categories = category_groups();
$statusOptions = $me['role'] === 'admin' ? TICKET_STATUSES : WORK_STATUSES;
$statusOptions = array_values(array_filter($statusOptions, 'status_usable'));   // Process Map statuses once 013 has run
if (!phase4_ready()) {   // Escalated and Reopened exist once migration 009 has run
    $statusOptions = array_values(array_diff($statusOptions, ['escalated', 'reopened']));
}

// The page is named after its tab, as in the menu (2026-12-02).
$viewTitles = $me['role'] === 'admin'
    ? ['unassigned' => 'Unassigned Tickets', 'mine' => 'Assigned to Me', 'all' => 'All Tickets']
    : ['unassigned' => 'Available Tickets', 'mine' => 'My Assigned Tickets', 'all' => 'All Team Tickets'];
$viewIntro = [
    'unassigned' => 'Tickets nobody has yet. Pick one up, or tick several and assign them in one go.',
    'mine'       => 'Tickets in your hands, the most urgent first. Keep the requester updated until each is resolved.',
    'all'        => 'Every active ticket' . ($myGroup === null ? ' of every team' : '') . ', with who has it and when it is due.',
];
// Bulk actions (tickets/bulk.php): tick tickets, then assign them and/or change their priority.
$mayBulk = user_can($me, 'assign.assign') || user_can($me, 'tickets.edit');
$bulkStaff = user_can($me, 'assign.assign') ? staff_members($myGroup) : [];
$page_title = $viewTitles[$view];
$nav = 'queue-' . $view;   // highlights "Unassigned" / "Assigned to me" / "All tickets" in the sidebar
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Ticket management<?= $myGroup !== null ? ' · ' . e(support_group_label($myGroup)) : '' ?></p>
    <h1><?= e($viewTitles[$view]) ?></h1>
    <p class="sub"><?= e($viewIntro[$view]) ?></p>
  </div>
</div>

<div class="list-head">
  <?= filter_tabs('tickets/queue.php', 'view', $view, QUEUE_VIEWS, $keep, $tabCounts) ?>
</div>

<?php $activeFilters = (int) ($team !== '') + (int) ($status !== 'active') + (int) ($priority !== '') + (int) ($categoryId > 0) + (int) ($q !== ''); ?>
<?php /* UI-REVIEW item 3: filters apply as soon as they change (app.js); Apply stays for no JavaScript.
         On phones they fold behind "Filters (n)" (app.js closes the box there). */ ?>
<details class="filters-fold" open data-fold-mobile>
<summary class="filters-summary"><?= icon('layers', 16) ?> Filters<?= $activeFilters ? ' <span class="count">' . $activeFilters . '</span>' : '' ?></summary>
<form method="get" action="<?= e(url('tickets/queue.php')) ?>" class="filters panel" role="search" aria-label="Filter tickets" data-autofilter>
  <input type="hidden" name="view" value="<?= e($view) ?>">
  <?php if ($myGroup === null): ?>
  <div>
    <label for="f-team">Team</label>
    <select id="f-team" name="team">
      <option value="">All teams</option>
      <?php foreach (SUPPORT_GROUPS as $g => $label): ?>
        <option value="<?= e($g) ?>" <?= $team === $g ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php endif; ?>
  <div>
    <label for="f-status">Status</label>
    <select id="f-status" name="status">
      <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>All active</option>
      <?php foreach ($statusOptions as $s): ?>
        <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(status_label($s)) ?></option>
      <?php endforeach; ?>
      <option value="any" <?= $status === 'any' ? 'selected' : '' ?>>Any status</option>
    </select>
  </div>
  <div>
    <label for="f-priority">Priority</label>
    <select id="f-priority" name="priority">
      <option value="">Any priority</option>
      <?php $pOpts = priority_filter_options(); ?>
      <optgroup label="By colour">
        <?php foreach (array_intersect_key($pOpts, PRIORITY_LIGHTS) as $pv => $pl): ?>
          <option value="<?= e($pv) ?>" <?= $priority === $pv ? 'selected' : '' ?>><?= e($pl) ?></option>
        <?php endforeach; ?>
      </optgroup>
      <optgroup label="By priority">
        <?php foreach (array_diff_key($pOpts, PRIORITY_LIGHTS) as $pv => $pl): ?>
          <option value="<?= e($pv) ?>" <?= $priority === $pv ? 'selected' : '' ?>><?= e($pl) ?></option>
        <?php endforeach; ?>
      </optgroup>
    </select>
  </div>
  <div>
    <label for="f-category">Category</label>
    <select id="f-category" name="category">
      <option value="0">Any category</option>
      <?php foreach ($categories as $g): ?>
        <option value="<?= (int) $g['id'] ?>" <?= $categoryId === $g['id'] ? 'selected' : '' ?>><?= e(category_heading($g, true)) ?><?= $g['children'] ? ' (all)' : '' ?></option>
        <?php foreach ($g['children'] as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= $categoryId === $c['id'] ? 'selected' : '' ?>>&nbsp;&nbsp;<?= e($c['name']) ?></option>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </select>
  </div>
  <div>
    <label for="f-sort">Sort by</label>
    <select id="f-sort" name="sort">
      <?php foreach (QUEUE_SORTS as $key => [$label]): ?>
        <option value="<?= e($key) ?>" <?= $sort === $key ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="filters-search">
    <label for="f-q">Search</label>
    <input id="f-q" type="search" name="q" value="<?= e($q) ?>" placeholder="Subject, reference or requester">
  </div>
  <div class="filters-actions">
    <button type="submit" class="btn" data-autofilter-apply>Apply</button>
    <?php if ($filtered): ?>
      <a class="btn btn-quiet" href="<?= e(url_with('tickets/queue.php', ['view' => $view])) ?>">Clear filters</a>
    <?php endif; ?>
  </div>
</form>
</details>

<?php if (!$rows): ?>
  <div class="empty panel">
    <?php if ($filtered): ?>
      <p>No tickets match these filters.</p>
      <p><a href="<?= e(url_with('tickets/queue.php', ['view' => $view])) ?>">Clear the filters</a></p>
    <?php elseif ($view === 'unassigned'): ?>
      <p>Nothing waiting to be picked up. Nice work.</p>
      <p><a href="<?= e(url_with('tickets/queue.php', ['view' => 'mine'])) ?>">See tickets assigned to you →</a></p>
    <?php elseif ($view === 'mine'): ?>
      <p>No active tickets are assigned to you.</p>
      <p><a href="<?= e(url_with('tickets/queue.php', ['view' => 'unassigned'])) ?>">Pick one up from Unassigned →</a></p>
    <?php else: ?>
      <p>No active tickets. When employees report problems they will appear here.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <?php if ($mayBulk): ?>
  <form method="post" action="<?= e(url('tickets/bulk.php')) ?>" id="bulk-form" data-bulk-form data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="back" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>">
    <div class="bulk-bar panel" data-bulk-bar role="region" aria-label="Change the selected tickets">
      <span class="bulk-count" data-bulk-count aria-live="polite">Tick tickets to change several at once</span>
      <?php if ($bulkStaff): ?>
      <label class="bulk-field"><span>Assign to</span>
        <select name="assignee">
          <option value="">Keep as it is</option>
          <option value="me">Me</option>
          <option value="none">Nobody (back to the queue)</option>
          <?php foreach ($bulkStaff as $sm): if ((int) $sm['id'] === (int) $me['id']) continue; ?>
            <option value="<?= (int) $sm['id'] ?>"><?= e($sm['full_name']) ?><?= $sm['role'] === 'agent' && $sm['support_group'] ? ' (' . e($sm['support_group']) . ')' : '' ?></option>
          <?php endforeach; ?>
        </select></label>
      <?php endif; ?>
      <?php if (user_can($me, 'tickets.edit')): ?>
      <label class="bulk-field"><span>Priority</span>
        <select name="priority">
          <option value="">Keep as it is</option>
          <?php foreach (TICKET_PRIORITIES as $bp): ?><option value="<?= e($bp) ?>"><?= e(priority_label($bp)) ?></option><?php endforeach; ?>
        </select></label>
      <?php endif; ?>
      <span class="bulk-actions">
        <button type="submit" class="btn" data-bulk-apply data-busy-label="Applying…">Apply to selected</button>
        <button type="button" class="btn btn-quiet" data-bulk-clear>Clear</button>
      </span>
    </div>
  </form>
  <?php endif; ?>
  <div class="table-wrap">
    <table class="ticket-table<?= $mayBulk ? ' has-select' : '' ?>">
      <thead>
        <tr><?php if ($mayBulk): ?><th scope="col" class="cell-select"><input type="checkbox" form="bulk-form" data-bulk-all
              aria-label="Select every ticket on this page"></th><?php endif; ?><th scope="col">Ticket</th><th scope="col">Requester</th><th scope="col">Status</th><th scope="col">Priority</th>
            <th scope="col">Assigned to</th><th scope="col">Resolve by</th><th scope="col">Last update</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $t): ?>
        <tr<?= is_overdue($t) ? ' class="row-overdue"' : '' ?>>
          <?php if ($mayBulk): ?><td class="cell-select"><input type="checkbox" form="bulk-form" name="refs[]" value="<?= e($t['reference']) ?>"
              data-bulk-item aria-label="Select <?= e($t['reference']) ?>"></td><?php endif; ?>
          <td data-label="Ticket" class="cell-main">
            <a class="ticket-link" href="<?= e(ticket_url($t['reference'])) ?>"><?= e($t['subject']) ?></a>
            <?= ticket_meta($t, true, true) ?>
          </td>
          <td data-label="Requester" class="small cell-inline"><?= e($t['requester_name']) ?></td>
          <td data-label="Status"><?= status_badge($t['status']) ?></td>
          <td data-label="Priority"><?= priority_badge($t['priority']) ?></td>
          <td data-label="Assigned to" class="small cell-inline">
            <?= $t['assignee_name'] ? e($t['assignee_name']) . ((int) $t['assignee_id'] === (int) $me['id'] ? ' <span class="muted">(you)</span>' : '')
                                    : '<span class="unassigned">Unassigned</span>' ?></td>
          <td data-label="Resolve by" class="small cell-inline"><?= due_tag($t) ?></td>
          <td data-label="Last update" class="small cell-time"><?= time_tag($t['updated_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small list-foot"><?= (int) $total ?> ticket<?= $total === 1 ? '' : 's' ?></p>
  <?= pagination('tickets/queue.php', ['view' => $view] + $keep, $page, $total, $perPage) ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
