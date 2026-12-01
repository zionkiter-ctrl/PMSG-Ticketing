<?php
// Backups (module 9; IT Manager/Admin, or a role given "Backups" on Roles & permissions): the restore-tested backups (database + uploaded files), "Back up now",
// where they are kept and how to restore. Backups cannot be downloaded or restored from the web on purpose: a
// stolen admin password must not be enough to take or overwrite the whole database. Rules: lib/backup.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('backups.view');
$canBackup = user_can($me, 'backups.create');
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/backup.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canBackup) {
        deny_change();
    }
    if (($_POST['action'] ?? '') === 'backup') {
        $r = backup_run($me, 'manual');
        flash_set($r['ok'] ? 'ok' : 'error', $r['ok'] ? 'Backup made and restore-tested: ' . $r['message'] . '.' : 'The backup did not work: ' . $r['message']);
    }
    redirect('admin/backups.php');
}

$list = backup_list();
$good = backup_last_good();
$stale = backup_stale($good);
$folderProblem = backup_root_problem();
$used = 0;
foreach ($list as $b) {
    $used += (int) ($b['manifest']['db']['bytes'] ?? 0);
}
$filesBytes = (int) ($list[0]['manifest']['files']['bytes'] ?? 0);   // one shared copy of the uploads
$kindLabel = static fn(array $m): string => match ((string) ($m['kind'] ?? '')) {
    'scheduled' => 'Daily (automatic)',
    'before-restore' => 'Before a restore',
    default => 'By ' . (string) ($m['by']['name'] ?? 'someone'),
};

$page_title = 'Backups';
$nav = 'backups';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">System administration</p>
    <h1>Backups</h1>
    <p class="sub">A copy of the whole database and every uploaded file, made each day and tested by restoring it into a
      temporary database. The newest <?= backup_keep() ?> are kept.</p>
  </div>
  <?php if ($canBackup): ?>
  <div class="hero-actions">
    <form method="post" action="<?= e(url('admin/backups.php')) ?>" data-busy-form>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="backup">
      <button type="submit" class="btn btn-hero" data-busy-label="Backing up and testing…"><?= icon('database', 15) ?> <span>Back up now</span></button>
    </form>
  </div>
  <?php endif; ?>
</div>
<?php if (!$canBackup): ?><?= view_only_notice('the backups') ?><?php endif; ?>

<?php if ($folderProblem !== ''): ?>
  <div class="notice notice-error" role="alert"><?= e($folderProblem) ?></div>
<?php endif; ?>
<?php if ($stale): ?>
  <div class="notice notice-warn" role="status">
    <?= $good ? 'The last working backup is from ' . e(fmt_datetime((string) $good['manifest']['created_at'])) . ', more than two days ago.'
              : 'There is no working backup yet.' ?>
    Click <strong>Back up now</strong>. Daily backups need the scheduled task "PMSG cron" to run (it runs while this
    computer is on and someone is signed in to Windows).
  </div>
<?php endif; ?>

<div class="stats stats-cols-4 backup-stats">
  <div class="stat">
    <span class="stat-icon stat-icon-<?= $good && !$stale ? 'ok' : 'warn' ?>"><?= icon($good && !$stale ? 'check-circle' : 'alert-triangle', 18) ?></span>
    <span class="stat-text"><span class="stat-num backup-when"><?= $good ? time_tag((string) $good['manifest']['created_at']) : 'Never' ?></span>
      <span class="stat-label">Last working backup</span></span>
  </div>
  <div class="stat">
    <span class="stat-icon stat-icon-info"><?= icon('layers', 18) ?></span>
    <span class="stat-text"><span class="stat-num"><?= count($list) ?></span><span class="stat-label">Backups kept (up to <?= backup_keep() ?>)</span></span>
  </div>
  <div class="stat">
    <span class="stat-icon stat-icon-progress"><?= icon('database', 18) ?></span>
    <span class="stat-text"><span class="stat-num"><?= e(backup_size($used)) ?></span><span class="stat-label">Database copies</span></span>
  </div>
  <div class="stat">
    <span class="stat-icon stat-icon-info"><?= icon('paperclip', 18) ?></span>
    <span class="stat-text"><span class="stat-num"><?= e(backup_size($filesBytes)) ?></span><span class="stat-label">Uploaded files (one shared copy)</span></span>
  </div>
</div>

<section class="panel" aria-labelledby="bk-list-h">
  <h2 id="bk-list-h" class="no-top">Backups</h2>
  <?php if (!$list): ?>
    <p class="muted">No backups yet. Click <strong>Back up now</strong> to make the first one.</p>
  <?php else: ?>
    <div class="table-wrap">
      <table class="ticket-table backup-table">
        <thead><tr><th scope="col">Made</th><th scope="col">How</th><th scope="col">Database</th><th scope="col">Files</th><th scope="col">Restore test</th></tr></thead>
        <tbody>
          <?php foreach ($list as $b): $m = (array) $b['manifest']; $t = (array) ($m['check']['tables'] ?? []); $ok = backup_is_good($b); ?>
            <tr>
              <td data-label="Made"><strong><?= isset($m['created_at']) ? time_tag((string) $m['created_at']) : '—' ?></strong>
                <span class="backup-sub"><?= isset($m['created_at']) ? e(fmt_datetime((string) $m['created_at'])) : '' ?></span>
                <span class="backup-sub backup-name"><?= e($b['name']) ?></span></td>
              <td data-label="How"><?= e($kindLabel($m)) ?></td>
              <td data-label="Database"><?= e(backup_size((int) ($m['db']['bytes'] ?? 0))) ?>
                <span class="backup-sub"><?= (int) ($t['tickets'] ?? 0) ?> tickets · <?= (int) ($t['users'] ?? 0) ?> people · <?= count($t) ?> tables</span></td>
              <td data-label="Files"><?= (int) ($m['files']['count'] ?? 0) ?> files
                <span class="backup-sub"><?= e(backup_size((int) ($m['files']['bytes'] ?? 0))) ?><?= ($m['files']['copied'] ?? 0) > 0 ? ' · ' . (int) $m['files']['copied'] . ' new' : '' ?></span></td>
              <td data-label="Restore test">
                <?php if ($ok): ?>
                  <span class="badge badge-ok"><?= icon('check', 13) ?> Passed</span>
                <?php else: ?>
                  <span class="badge badge-error"><?= icon('x', 13) ?> Failed</span>
                  <span class="backup-sub backup-fail"><?= e((string) ($m['check']['message'] ?? 'not tested')) ?></span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<div class="grid-2 backup-help">
  <section class="panel" aria-labelledby="bk-where-h">
    <h2 id="bk-where-h" class="no-top">Where they are</h2>
    <p class="backup-path"><code><?= e(backup_root()) ?></code></p>
    <p class="hint">Outside the website folder, so they cannot be downloaded. A backup on the same disk does not help if
      that disk breaks: set <code>'backup_path'</code> in <code>config.php</code> to a folder on another drive or one
      OneDrive copies, or copy this folder to a USB drive each week.</p>
  </section>
  <section class="panel" aria-labelledby="bk-restore-h">
    <h2 id="bk-restore-h" class="no-top">How to restore</h2>
    <p class="hint">Restoring replaces everything with the backup, so it is done on the server, not from this page.
      Open a Command Prompt on the server and run:</p>
    <pre class="backup-cmd">C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\restore.php</pre>
    <p class="hint">It lists the backups. Run it again with a backup's name (e.g. <code><?= e($list[0]['name'] ?? 'pmsg-20261130-090000') ?></code>)
      and type RESTORE. It first backs up the current state, so a restore can be undone, then signs everyone out.</p>
  </section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
