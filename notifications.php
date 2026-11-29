<?php
// Notifications (bell → "View all", profile menu): every role sees their own notifications.
// POST actions (from here, the bell and the dashboard): open one (mark read + go to its ticket), mark one read,
// mark all read, delete one. Only the person's own rows are touched; another person's id is ignored.
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require_once __DIR__ . '/includes/ticket_ui.php';
require_once __DIR__ . '/includes/notification_ui.php';
$meId = (int) $me['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $back = safe_back((string) ($_POST['back'] ?? ''), 'notifications.php');

    switch ($action) {
        case 'open':
            $type = notification_type_of($meId, $id);
            $ref = mark_notification_read($meId, $id);
            if ($type === 'backup_failed') {
                redirect('admin/backups.php');   // only ever sent to the IT Manager/Admin; the page checks the role
            }
            // The ticket page checks permission itself (404 if the person may no longer see it).
            redirect($ref ? 'tickets/view.php?ref=' . rawurlencode($ref) : 'notifications.php');

        case 'read':
            mark_notification_read($meId, $id);
            redirect($back);

        case 'read_all':
            $n = mark_all_notifications_read($meId);
            flash_set('ok', $n === 1 ? '1 notification marked as read.' : "{$n} notifications marked as read.");
            redirect($back);

        case 'delete':
            if (delete_own_notification($meId, $id)) {
                flash_set('ok', 'Notification deleted.');
            }
            redirect($back);
    }
    redirect('notifications.php');
}

$show = ($_GET['show'] ?? '') === 'unread' ? 'unread' : 'all';
$page = page_number();
$counts = notification_counts($meId);
$total = $counts[$show];
$rows = own_notifications($meId, $show === 'unread', $page);
$here = (string) ($_SERVER['REQUEST_URI'] ?? '');

$page_title = 'Notifications';
$nav = 'notifications';
require __DIR__ . '/includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Activity center</p>
    <h1>Notifications</h1>
    <p class="sub">Ticket updates, approvals, assignments and resolutions.</p>
  </div>
  <div class="hero-actions">
    <?php if ($counts['unread'] > 0): ?>
      <?= notification_read_all_form($here, 'btn btn-hero') ?>
    <?php else: ?>
      <button type="button" class="btn btn-hero" disabled><?= icon('check', 15) ?> Mark all as read</button>
    <?php endif; ?>
  </div>
</div>

<div class="list-head">
  <?= filter_tabs('notifications.php', 'show', $show, ['all' => 'All', 'unread' => 'Unread'], [], $counts) ?>
</div>

<section class="panel notes-panel">

  <?php if (!$rows): ?>
    <div class="notes-empty">
      <span class="notes-empty-icon"><?= icon('bell', 26) ?></span>
      <strong>You're all caught up</strong>
      <p><?= $show === 'unread' && $counts['all'] > 0
          ? 'No unread notifications. <a href="' . e(url('notifications.php')) . '">Show all</a>'
          : 'New notifications will appear here.' ?></p>
    </div>
  <?php else: ?>
    <ul class="notes-list">
      <?php foreach ($rows as $n): ?>
        <li class="notes-row">
          <?= notification_item($n) ?>
          <div class="notes-actions">
            <?php if ((int) $n['is_read'] === 0): ?>
              <form method="post" action="<?= e(url('notifications.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="read"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
                <input type="hidden" name="back" value="<?= e($here) ?>">
                <button type="submit" class="btn btn-quiet btn-sm"><?= icon('check', 14) ?> Mark as read</button>
              </form>
            <?php endif; ?>
            <form method="post" action="<?= e(url('notifications.php')) ?>">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $n['id'] ?>">
              <input type="hidden" name="back" value="<?= e($here) ?>">
              <button type="submit" class="btn btn-quiet btn-sm"><?= icon('trash', 14) ?> Delete<span class="visually-hidden"> notification: <?= e(notification_title((string) $n['type'])) ?></span></button>
            </form>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?= pagination('notifications.php', ['show' => $show], $page, $total, NOTIFICATIONS_PER_PAGE) ?>
  <?php endif; ?>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
