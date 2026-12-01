<?php
// Settings (module 7; IT Group Manager, or a role given "Settings" on Roles & permissions; View only = every field greyed out): due-time targets per priority, office days and hours, auto-close
// and how long saved drafts are kept. Saved in the `settings` table (migration 010); anything not saved here
// keeps its config.php value. Every change is written to the audit log. 404 until migrations 009 and 010 have run.
// Rules: lib/settings.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('settings.view');
$canEdit = user_can($me, 'settings.edit');
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!phase4_ready() || !settings_ready()) {
    not_found();
}

$errors = [];
$values = settings_current();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canEdit) {
        deny_change();
    }
    [$posted, $errors] = settings_validate($_POST);
    if (!$errors) {
        $changes = settings_save($me, $posted);
        flash_set('ok', $changes ? 'Settings saved (' . count($changes) . ' change' . (count($changes) === 1 ? '' : 's')
            . '). Tickets raised from now on use them.' : 'Nothing changed.');
        redirect('admin/settings.php');
    }
    $values = $posted + $values;   // show what was typed, with the messages
}

$last = settings_last_change();
$dayLen = (static function () use ($values): int {
    $s = setting_minute_of_day($values['office_start']);
    $e = setting_minute_of_day($values['office_end']);
    return $s !== null && $e !== null && $e > $s ? $e - $s : 540;
})();
$err = static fn(string $k, string $id): string =>
    isset($errors[$k]) ? '<p class="field-error" id="' . e($id) . '-err">' . icon('alert-circle', 14) . ' ' . e($errors[$k]) . '</p>' : '';
$bad = static fn(string $k, string $id): string =>
    isset($errors[$k]) ? ' aria-invalid="true" aria-describedby="' . e($id) . '-err"' : '';

$page_title = 'Settings';
$nav = 'settings';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">System administration</p>
    <h1>Settings</h1>
    <p class="sub">How long the support teams have to answer and fix tickets, when the office is open, and how long
      resolved tickets and saved drafts wait.</p>
  </div>
</div>

<?php if ($errors): ?>
  <div class="notice notice-error" role="alert">Nothing was saved. Please fix the <?= count($errors) === 1 ? 'field' : count($errors) . ' fields' ?> marked below.</div>
<?php endif; ?>

<?php if (!$canEdit): ?><?= view_only_notice('the settings') ?><?php endif; ?>
<form method="post" action="<?= e(url('admin/settings.php')) ?>" class="settings-form" novalidate
      <?= $canEdit ? 'data-warn-all-fields data-warn-unsaved="' . ($errors ? 'dirty' : '1') . '"' : '' ?>>
  <?= csrf_field() ?>
  <?php /* View only: a disabled fieldset greys out and locks every field inside it. */ ?>
  <fieldset class="plain-fieldset"<?= $canEdit ? '' : ' disabled' ?>>

  <section class="panel settings-section" aria-labelledby="set-sla-h">
    <div class="settings-head">
      <span class="settings-icon settings-icon-sla"><?= icon('clock', 18) ?></span>
      <div>
        <h2 id="set-sla-h">Due-time targets</h2>
        <p class="hint">Counted in office hours only; the clock stops while a ticket waits on the requester.
          One office day = <?= e(rtrim(rtrim(number_format($dayLen / 60, 2), '0'), '.')) ?> hours (the office hours below).</p>
      </div>
    </div>
    <div class="table-wrap">
      <table class="settings-table">
        <thead><tr><th scope="col">Priority</th><th scope="col">First reply within</th><th scope="col">Resolved within</th></tr></thead>
        <tbody>
          <?php foreach (TICKET_PRIORITIES as $p): ?>
            <tr>
              <th scope="row"><?= priority_badge($p) ?></th>
              <?php foreach (['response' => 'First reply', 'resolution' => 'Resolved'] as $k => $word):
                  $key = "sla.{$p}.{$k}"; $id = "s-{$p}-{$k}";
                  [$n, $u] = setting_target_parts($values[$key]) ?? [preg_replace('/\D/', '', $values[$key]), substr($values[$key], -1)]; ?>
                <td data-label="<?= e($word) ?> within">
                  <div class="settings-duration">
                    <label for="<?= e($id) ?>" class="visually-hidden"><?= e(priority_label($p)) ?>: <?= e(strtolower($word)) ?> within</label>
                    <input id="<?= e($id) ?>" type="number" inputmode="numeric" min="1" max="9999" step="1" required
                           name="sla[<?= e($p) ?>][<?= e($k) ?>][n]" value="<?= e((string) $n) ?>"<?= $bad($key, $id) ?>>
                    <label for="<?= e($id) ?>-u" class="visually-hidden">Unit</label>
                    <select id="<?= e($id) ?>-u" name="sla[<?= e($p) ?>][<?= e($k) ?>][u]">
                      <?php foreach (SETTING_UNITS as $uk => $ul): ?>
                        <option value="<?= e($uk) ?>"<?= $u === $uk ? ' selected' : '' ?>><?= e($ul) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                  <?= $err($key, $id) ?>
                </td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="hint">Rules: first reply from 5 minutes to 10 office days; resolved from 15 minutes to 60 office days and never
      before the first reply; a more urgent priority never gets more time than a less urgent one.</p>
  </section>

  <div class="grid-2 settings-grid">
    <section class="panel settings-section" aria-labelledby="set-hours-h">
      <div class="settings-head">
        <span class="settings-icon settings-icon-hours"><?= icon('calendar', 18) ?></span>
        <div>
          <h2 id="set-hours-h">Office hours</h2>
          <p class="hint">Due times only run on these days and hours (Philippine time), and skip the holidays on
            <a href="<?= e(url('admin/service_levels.php')) ?>">Service levels</a>.</p>
        </div>
      </div>
      <fieldset class="settings-days"<?= isset($errors['office_days']) ? ' aria-describedby="s-days-err"' : '' ?>>
        <legend>Office days</legend>
        <div class="day-pills">
          <?php $on = array_map('intval', explode(',', $values['office_days']));
                foreach (SETTING_DAY_NAMES as $d => $name): ?>
            <label class="day-pill">
              <input type="checkbox" name="office_days[]" value="<?= $d ?>"<?= in_array($d, $on, true) ? ' checked' : '' ?>>
              <span><?= e($name) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <?= $err('office_days', 's-days') ?>
      </fieldset>
      <div class="settings-times">
        <div class="field">
          <label for="s-start">Opens</label>
          <input id="s-start" type="time" name="office_start" value="<?= e($values['office_start']) ?>" required<?= $bad('office_start', 's-start') ?>>
          <?= $err('office_start', 's-start') ?>
        </div>
        <div class="field">
          <label for="s-end">Closes</label>
          <input id="s-end" type="time" name="office_end" value="<?= e($values['office_end']) ?>" required<?= $bad('office_end', 's-end') ?>>
          <?= $err('office_end', 's-end') ?>
        </div>
      </div>
    </section>

    <section class="panel settings-section" aria-labelledby="set-wait-h">
      <div class="settings-head">
        <span class="settings-icon settings-icon-wait"><?= icon('check-circle', 18) ?></span>
        <div>
          <h2 id="set-wait-h">Waiting periods</h2>
          <p class="hint">Counted in calendar days.</p>
        </div>
      </div>
      <div class="field">
        <label for="s-close">Close resolved tickets after</label>
        <div class="settings-days-input">
          <input id="s-close" type="number" inputmode="numeric" min="1" max="60" name="auto_close_days" value="<?= e($values['auto_close_days']) ?>" required<?= $bad('auto_close_days', 's-close') ?>>
          <span>days without an answer</span>
        </div>
        <p class="hint">1 to 60. The requester is told when their ticket closes by itself.</p>
        <?= $err('auto_close_days', 's-close') ?>
      </div>
      <div class="field">
        <label for="s-drafts">Delete saved drafts after</label>
        <div class="settings-days-input">
          <input id="s-drafts" type="number" inputmode="numeric" min="7" max="365" name="drafts_keep_days" value="<?= e($values['drafts_keep_days']) ?>" required<?= $bad('drafts_keep_days', 's-drafts') ?>>
          <span>days without a change</span>
        </div>
        <p class="hint">7 to 365.</p>
        <?= $err('drafts_keep_days', 's-drafts') ?>
      </div>
    </section>
  </div>

  <div class="panel settings-save">
    <p class="settings-note"><?= icon('info', 16) ?>
      <span>New targets and office hours apply to tickets raised from now on. Open tickets keep their due times, except
        that changing a ticket's priority works it out again with the new targets, and time spent waiting on the
        requester is counted with the new office hours. <?php if ($last): ?>Last changed by <?= e((string) ($last['name'] ?? 'a removed account')) ?>, <?= e(fmt_datetime((string) $last['at'])) ?>.
        <?php else: ?>Nothing has been changed here yet: the values come from <code>config.php</code>.<?php endif; ?></span></p>
    <?php if ($canEdit): ?>
    <div class="form-actions">
      <a class="btn btn-quiet" href="<?= e(url('admin/settings.php')) ?>">Cancel</a>
      <button type="submit" class="btn"><?= icon('check', 16) ?> Save settings</button>
    </div>
    <?php endif; ?>
  </div>
  </fieldset>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
