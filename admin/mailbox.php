<?php
// Test mailbox: while email is in test mode ('transport' => 'file'), every email the system would send
// is saved as a file instead, and admins read it here (e.g. a "Forgot password?" code during a demo).
// Switches itself off (404) once real sending is set up ('transport' => 'smtp').
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../lib/mailer.php';
$me = require_role(['admin']);

if (!mail_test_mode()) {
    not_found();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (($_POST['action'] ?? '') === 'clear') {
        $n = mailbox_clear();
        audit('test_mailbox_cleared', null, $n . ' emails');
        flash_set('ok', $n === 1 ? '1 email deleted.' : $n . ' emails deleted.');
    }
    redirect('admin/mailbox.php');
}

$open = null;
if (isset($_GET['id'])) {
    $open = mailbox_get((string) $_GET['id']);
    if (!$open) {
        not_found();
    }
    audit('test_mailbox_read', null, $open['subject'] . ' -> ' . $open['to']);
}
$rows = mailbox_list(100);
mailbox_mark_seen((int) $me['id']);   // the menu count and the new-mail pop-up start again from here

$page_title = $open ? $open['subject'] : 'Test mailbox';
$nav = 'mailbox';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div class="page-head-text">
    <p class="eyebrow">System administration</p>
    <h1>Test mailbox</h1>
    <p class="sub">Email is in test mode, so nothing is really sent. Every email the system would send
      (for example "Forgot password?" codes) appears here instead. Only admins can see this page.
      It disappears once real email is set up in <code>config.php</code>.</p>
  </div>
  <?php if ($rows): ?>
    <form method="post" action="<?= e(url('admin/mailbox.php')) ?>" class="hero-actions"
          data-confirm="Delete all <?= count($rows) ?> saved emails? This cannot be undone.">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="clear">
      <button type="submit" class="btn btn-danger btn-hero-danger"><?= icon('trash', 15) ?> Delete all</button>
    </form>
  <?php endif; ?>
</div>

<?php if ($open): ?>
  <article class="panel mail-view" aria-labelledby="mail-subject">
    <p class="small"><a href="<?= e(url('admin/mailbox.php')) ?>">← All emails</a></p>
    <h2 id="mail-subject"><?= e($open['subject']) ?></h2>
    <dl class="mail-meta small">
      <dt>To</dt><dd><?= e($open['to']) ?></dd>
      <dt>From</dt><dd><?= e($open['from']) ?></dd>
      <dt>Saved</dt><dd><?= time_tag($open['saved']) ?> · <?= e(fmt_datetime($open['saved'])) ?></dd>
    </dl>
    <pre class="mail-body"><?= e($open['text']) ?></pre>
  </article>
<?php endif; ?>

<?php if (!$rows): ?>
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon('mail', 26) ?></span>
    <h2>No emails yet</h2>
    <p class="muted small">Try "Forgot password?" on the sign-in page (in another browser or a private window),
      then come back here to read the code.</p>
  </div>
<?php else: ?>
  <div class="table-wrap">
    <table>
      <thead><tr><th scope="col">Subject</th><th scope="col">To</th><th scope="col">Saved</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $m): ?>
        <?php $href = url_with('admin/mailbox.php', ['id' => $m['id']]); ?>
        <tr class="row-link<?= $open && $open['id'] === $m['id'] ? ' is-current" aria-current="true' : '' ?>" data-href="<?= e($href) ?>">
          <td data-label="Subject"><a class="mail-link" href="<?= e($href) ?>"><?= e($m['subject']) ?></a>
            <span class="small muted">Open to read</span></td>
          <td data-label="To" class="small"><?= e($m['to']) ?></td>
          <td data-label="Saved" class="small"><?= time_tag($m['saved']) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="muted small list-foot">Newest first<?= count($rows) >= 100 ? ', latest 100 shown' : '' ?>.</p>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
