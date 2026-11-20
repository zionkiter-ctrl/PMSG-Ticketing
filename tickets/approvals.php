<?php
// IT Manager/Admin: requests that need approval before they reach their support team.
// Approve or reject on the ticket page (tickets/view.php, decide_approval()).
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role(['it_manager', 'admin']);
require __DIR__ . '/../includes/ticket_ui.php';

const APPROVAL_TABS = [
    'pending'  => 'Waiting for approval',
    'approved' => 'Approved',
    'rejected' => 'Not approved',
    'all'      => 'All',
];
$show = (string) ($_GET['show'] ?? 'pending');
$show = isset(APPROVAL_TABS[$show]) ? $show : 'pending';
$q = mb_substr(clean_line((string) ($_GET['q'] ?? '')), 0, 100);

$where = ['t.requires_approval = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(t.subject LIKE ? OR t.reference LIKE ? OR r.full_name LIKE ?)';
    array_push($params, like_pattern($q), like_pattern($q), like_pattern($q));
}
$base = $where;
$baseParams = $params;
$tabWhere = [
    'pending'  => "t.status = 'pending_approval'",
    'approved' => "t.approval_status = 'approved'",
    'rejected' => "t.approval_status = 'rejected'",
    'all'      => null,
];
if ($tabWhere[$show] !== null) {
    $where[] = $tabWhere[$show];
}

$order = $show === 'pending' ? 't.created_at ASC, t.id ASC' : 'COALESCE(t.approval_decided_at, t.created_at) DESC, t.id DESC';
$perPage = (int) cfg('tickets_per_page');
[$rows, $total, $page] = ticket_rows($where, $params, $order, page_number(), $perPage);

$tabCounts = [];
foreach (['pending'] as $key) {
    $tabCounts[$key] = ticket_rows(array_merge($base, [$tabWhere[$key]]), $baseParams, 't.id', 1, 1)[1];
}
$keep = ['q' => $q];

$page_title = 'Approvals';
$nav = 'approvals';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-head">
  <div>
    <h1>Approvals</h1>
    <p class="sub">Requests that need IT Manager/Admin approval. Approved tickets go to their support team (ITG, CCG, TSG or IMS); the oldest request is first.</p>
  </div>
</div>

<div class="list-head">
  <?= filter_tabs('tickets/approvals.php', 'show', $show, APPROVAL_TABS, $keep, $tabCounts) ?>
  <form method="get" action="<?= e(url('tickets/approvals.php')) ?>" class="search-form" role="search">
    <input type="hidden" name="show" value="<?= e($show) ?>">
    <label for="q" class="visually-hidden">Search approvals</label>
    <input id="q" type="search" name="q" class="search" value="<?= e($q) ?>" placeholder="Subject, reference or requester">
    <button type="submit" class="btn btn-quiet">Search</button>
  </form>
</div>

<?php if (!$rows): ?>
  <div class="empty panel">
    <?php if ($q !== ''): ?>
      <p>No requests match your search.</p>
      <p><a href="<?= e(url_with('tickets/approvals.php', ['show' => $show])) ?>">Clear the search</a></p>
    <?php elseif ($show === 'pending'): ?>
      <p>Nothing is waiting for your approval.</p>
      <p><a href="<?= e(url_with('tickets/approvals.php', ['show' => 'all'])) ?>">See earlier decisions →</a></p>
    <?php else: ?>
      <p>No requests here yet.</p>
    <?php endif; ?>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead>
        <tr><th scope="col">Request</th><th scope="col">Requester</th><th scope="col">Team</th>
            <th scope="col">Priority</th><th scope="col">Approval</th><th scope="col">Raised</th></tr>
      </thead>
      <tbody>
      <?php foreach ($rows as $t): $own = (int) $t['requester_id'] === (int) $me['id']; ?>
        <tr>
          <td data-label="Request">
            <a class="ticket-link" href="<?= e(ticket_url($t['reference'])) ?>"><?= e($t['subject']) ?></a>
            <span class="ref small muted"><?= e($t['reference']) ?> · <?= e(request_type_label($t['request_type'])) ?> ·
              <?= e(category_display($t['category_name'], $t['parent_category_name'])) ?></span>
          </td>
          <td data-label="Requester" class="small"><?= e($t['requester_name']) ?><?= $own ? ' <span class="muted">(you)</span>' : '' ?></td>
          <td data-label="Team"><span class="badge badge-admin"><?= e(support_group_label($t['support_group'], true)) ?></span></td>
          <td data-label="Priority"><?= priority_badge($t['priority']) ?></td>
          <td data-label="Approval"><?= $t['status'] === 'cancelled' && $t['approval_status'] === 'pending'
                ? status_badge('cancelled') : approval_badge((string) $t['approval_status']) ?></td>
          <td data-label="Raised" class="small"><?= time_tag($t['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small list-foot"><?= (int) $total ?> request<?= $total === 1 ? '' : 's' ?></p>
  <?= pagination('tickets/approvals.php', ['show' => $show] + $keep, $page, $total, $perPage) ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
