<?php
// Service levels (Phase 4; IT Manager/Admin, or a role given "Service levels" on Roles & permissions): the Impact x
// Urgency priority matrix and, read-only, the due times each priority gets. The due-time targets, office hours and
// holidays are changed on Settings (UI-REVIEW B4, 2026-12-01). Exists once migration 009 has run (404 before).
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('sla.view');
$canEdit = user_can($me, 'sla.edit');
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!phase4_ready()) {
    not_found();
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canEdit) {
        deny_change();
    }
    if ((string) ($_POST['action'] ?? '') === 'matrix') {
        $error = (string) save_priority_matrix($me, (array) ($_POST['matrix'] ?? []));
        if ($error === '') {
            flash_set('ok', 'Priority matrix saved. New tickets use it from now on.');
            redirect('admin/service_levels.php');
        }
    }
}

$matrix = priority_matrix();
$hours = office_hours();
// Office minutes in plain words: "4 h", "1 office day", "3 office days" (one day = the office hours).
$dayMinutes = $hours ? $hours[2] - $hours[1] : 1440;
$fmtMinutes = static function (int $m) use ($dayMinutes): string {
    if ($m >= $dayMinutes && $m % $dayMinutes === 0) {
        $d = intdiv($m, $dayMinutes);
        return $d . ' office day' . ($d === 1 ? '' : 's');
    }
    return $m % 60 === 0 ? ($m / 60) . ' h' : $m . ' min';
};
$settingsLink = settings_ready() && user_can($me, 'settings.view');

$page_title = 'Service levels';
$nav = 'service';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">System administration</p>
    <h1>Service levels</h1>
    <p class="sub">How new tickets get their priority, and how long each priority gets.</p>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert">Nothing was saved. Please fix the matrix below.</div>
<?php endif; ?>
<?php if (!$canEdit): ?><?= view_only_notice('the service levels') ?><?php endif; ?>

<section class="panel" aria-labelledby="matrix-h">
  <h2 id="matrix-h" class="no-top">Priority matrix</h2>
  <p class="hint">Employees answer "How many people are affected?" (impact) and "How much does it stop your work?"
    (urgency). The priority comes from this table. Support staff can still change a ticket's priority.</p>
  <form method="post" action="<?= e(url('admin/service_levels.php')) ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="matrix">
    <div class="table-wrap">
      <table class="matrix-table">
        <thead>
          <tr><th scope="col">Impact ↓ / Urgency →</th>
            <?php foreach (array_reverse(LEVELS) as $u): ?>
              <th scope="col"><?= e(level_label($u)) ?><br><span class="muted small"><?= e(URGENCY_CHOICES[$u][0]) ?></span></th>
            <?php endforeach; ?></tr>
        </thead>
        <tbody>
          <?php foreach (array_reverse(LEVELS) as $i): ?>
            <tr>
              <th scope="row"><?= e(level_label($i)) ?><br><span class="muted small"><?= e(IMPACT_CHOICES[$i][0]) ?></span></th>
              <?php foreach (array_reverse(LEVELS) as $u): $id = "m-{$i}-{$u}"; ?>
                <td data-label="<?= e(level_label($u)) ?> urgency">
                  <label for="<?= e($id) ?>" class="visually-hidden">Impact <?= e($i) ?>, urgency <?= e($u) ?></label>
                  <select id="<?= e($id) ?>" name="matrix[<?= e($i) ?>][<?= e($u) ?>]"<?= $canEdit ? '' : ' disabled' ?>>
                    <?php foreach (TICKET_PRIORITIES as $p): ?>
                      <option value="<?= e($p) ?>" <?= $matrix[$i][$u] === $p ? 'selected' : '' ?>><?= e(priority_label($p)) ?></option>
                    <?php endforeach; ?>
                  </select>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php if ($error): ?><p class="field-error" id="matrix-err"><?= icon('alert-circle', 14) ?> <?= e($error) ?></p><?php endif; ?>
    <?php if ($canEdit): ?><p class="form-actions"><button type="submit" class="btn">Save matrix</button></p><?php endif; ?>
  </form>
</section>

<section class="panel" aria-labelledby="due-h">
  <h2 id="due-h" class="no-top">What each priority gets</h2>
  <p class="hint">Counted in office hours; the clock stops while a ticket waits on the requester.
    <?php if ($settingsLink): ?>The targets, office hours and holidays are
      <a href="<?= e(url('admin/settings.php')) ?>"><?= user_can($me, 'settings.edit') ? 'changed on Settings' : 'on Settings' ?></a>.
    <?php elseif (settings_ready()): ?>They are set on the Settings page.
    <?php else: ?>These values are set in <code>config.php</code>.<?php endif; ?></p>
  <dl class="meta">
    <?php foreach (TICKET_PRIORITIES as $p): [$resp, $res] = sla_minutes($p); ?>
      <dt><?= priority_badge($p) ?></dt><dd>First reply in <?= e($fmtMinutes($resp)) ?> · resolved in <?= e($fmtMinutes($res)) ?></dd>
    <?php endforeach; ?>
    <dt>"Due soon"</dt><dd>Less than <?= SLA_AT_RISK_MINUTES / 60 ?> office hours or <?= (int) (SLA_AT_RISK_SHARE * 100) ?>% of the time left</dd>
  </dl>
</section>
<?php if (process_ready()): /* the IT Ticketing Process Map's Escalation Matrix */ ?>
<section class="panel" aria-labelledby="escalation-h">
  <h2 id="escalation-h" class="no-top">Escalation matrix</h2>
  <p class="hint">Support staff choose the tier on a ticket under Manage &gt; Escalate ticket. Top Management (Settings) gets an
    email for Tier 4 and 5, and for every <?= e(priority_label('critical')) ?> or <?= e(priority_label('high')) ?> ticket.</p>
  <dl class="meta">
    <dt>Tier 1</dt><dd>FAQs / IT Support (every ticket starts here)</dd>
    <?php foreach (ESCALATION_TIERS as $tierLabel): [$tierName, $tierWho] = explode(' – ', $tierLabel, 2); ?>
      <dt><?= e($tierName) ?></dt><dd><?= e($tierWho) ?></dd>
    <?php endforeach; ?>
  </dl>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
