<?php
// Service levels (Phase 4; IT Group Manager, or a role given "Service levels" on Roles & permissions): the Impact x Urgency priority matrix, the days the office is
// closed (holidays, skipped by due times) and, read-only, the office hours, due-time targets and auto-close
// period from config.php. Exists once migration 009 has run (404 before).
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('sla.view');
$canEdit = user_can($me, 'sla.edit');
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!phase4_ready()) {
    not_found();
}

$error = '';
$errorFor = '';   // 'matrix', 'h-date' or 'h-name': the message is shown under that part
$holidayForm = ['date' => '', 'name' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (!$canEdit) {
        deny_change();
    }
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'matrix') {
        $error = (string) save_priority_matrix($me, (array) ($_POST['matrix'] ?? []));
        $errorFor = 'matrix';
        if ($error === '') {
            flash_set('ok', 'Priority matrix saved. New tickets use it from now on.');
            redirect('admin/service_levels.php');
        }
    } elseif ($action === 'add_holiday') {
        $holidayForm = ['date' => (string) ($_POST['date'] ?? ''), 'name' => clean_line((string) ($_POST['name'] ?? ''))];
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $holidayForm['date']);
        if (!$d || $d->format('Y-m-d') !== $holidayForm['date'] || (int) $d->format('Y') < 2020 || (int) $d->format('Y') > 2100) {
            $error = 'Choose the date of the holiday.';
            $errorFor = 'h-date';
        } elseif (mb_strlen($holidayForm['name']) < 3 || mb_strlen($holidayForm['name']) > 100) {
            $error = 'Give the holiday a name between 3 and 100 characters, e.g. "Independence Day".';
            $errorFor = 'h-name';
        } else {
            db()->prepare('INSERT INTO holidays (holiday_date, name) VALUES (?, ?) ON DUPLICATE KEY UPDATE name = VALUES(name)')
                ->execute([$holidayForm['date'], $holidayForm['name']]);
            audit('settings_changed', null, "Holiday added: {$holidayForm['date']} {$holidayForm['name']}", (int) $me['id']);
            flash_set('ok', $holidayForm['name'] . ' (' . $d->format('M j, Y') . ') added. Due times skip it from now on.');
            redirect('admin/service_levels.php');
        }
    } elseif ($action === 'delete_holiday') {
        $date = (string) ($_POST['date'] ?? '');
        $st = db()->prepare('DELETE FROM holidays WHERE holiday_date = ?');
        $st->execute([$date]);
        if ($st->rowCount() === 1) {
            audit('settings_changed', null, "Holiday removed: {$date}", (int) $me['id']);
            flash_set('ok', 'Holiday removed.');
        }
        redirect(($_POST['more'] ?? '') === '1' ? 'admin/service_levels.php?more=1#more-holidays' : 'admin/service_levels.php');
    }
}

$matrix = priority_matrix();
$holidays = db()->query('SELECT holiday_date, name FROM holidays WHERE holiday_date >= CURDATE() - INTERVAL 30 DAY
                         ORDER BY holiday_date')->fetchAll();
$hours = office_hours();
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
// Office minutes in plain words: "4 h", "1 office day", "3 office days" (one day = the office hours above).
$dayMinutes = $hours ? $hours[2] - $hours[1] : 1440;
$fmtMinutes = static function (int $m) use ($dayMinutes): string {
    if ($m >= $dayMinutes && $m % $dayMinutes === 0) {
        $d = intdiv($m, $dayMinutes);
        return $d . ' office day' . ($d === 1 ? '' : 's');
    }
    return $m % 60 === 0 ? ($m / 60) . ' h' : $m . ' min';
};

// The message under the part it is about (like Settings and Users), linked to the field for screen readers.
$fieldError = static fn(string $k): string => $error !== '' && $errorFor === $k
    ? '<p class="field-error" id="' . e($k) . '-err">' . icon('alert-circle', 14) . ' ' . e($error) . '</p>' : '';
$invalid = static fn(string $k): string => $error !== '' && $errorFor === $k ? ' aria-invalid="true" aria-describedby="' . e($k) . '-err"' : '';

$page_title = 'Service levels';
$nav = 'service';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">System administration</p>
    <h1>Service levels</h1>
    <p class="sub">How new tickets get their priority, when they are due, and which days the office is closed.</p>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert">Nothing was saved. Please fix the field marked below.</div>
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
    <?= $fieldError('matrix') ?>
    <?php if ($canEdit): ?><p class="form-actions"><button type="submit" class="btn">Save matrix</button></p><?php endif; ?>
  </form>
</section>

<div class="grid-2 sl-grid">
<section class="panel" aria-labelledby="hours-h">
  <h2 id="hours-h" class="no-top">Office hours and targets</h2>
  <p class="hint">Due times count office hours only and stop while a ticket waits on the requester.
    <?php if (settings_ready() && user_can($me, 'settings.view')): ?><a href="<?= e(url('admin/settings.php')) ?>"><?= user_can($me, 'settings.edit') ? 'Change them on Settings' : 'See them on Settings' ?></a>.
    <?php elseif (settings_ready()): ?>They are set on the Settings page.
    <?php else: ?>These values are set in <code>config.php</code>.<?php endif; ?></p>
  <dl class="meta">
    <dt>Office days</dt>
    <dd><?= $hours ? e(implode(', ', array_map(fn(int $d): string => $dayNames[$d], $hours[0]))) : 'Not set: due times use calendar time' ?></dd>
    <dt>Office hours</dt>
    <dd><?= $hours ? e(sprintf('%02d:%02d – %02d:%02d', intdiv($hours[1], 60), $hours[1] % 60, intdiv($hours[2], 60), $hours[2] % 60)) : '—' ?></dd>
    <?php foreach (TICKET_PRIORITIES as $p): [$resp, $res] = sla_minutes($p); ?>
      <dt><?= e(priority_label($p)) ?></dt><dd>First reply in <?= e($fmtMinutes($resp)) ?> · resolve in <?= e($fmtMinutes($res)) ?></dd>
    <?php endforeach; ?>
    <dt>"Due soon"</dt><dd>Less than <?= SLA_AT_RISK_MINUTES / 60 ?> office hours or <?= (int) (SLA_AT_RISK_SHARE * 100) ?>% of the time left</dd>
    <dt>Auto-close</dt><dd>Resolved tickets close after <?= setting_days('auto_close_days', 7) ?> days without an answer</dd>
  </dl>
</section>

<section class="panel" aria-labelledby="hol-h">
  <h2 id="hol-h" class="no-top">Holidays (office closed)</h2>
  <?php if ($canEdit): ?>
  <form method="post" action="<?= e(url('admin/service_levels.php')) ?>" class="holiday-add">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add_holiday">
    <div>
      <label for="h-date">Date</label>
      <input id="h-date" name="date" type="date" required value="<?= e($holidayForm['date']) ?>"<?= $invalid('h-date') ?>>
      <?= $fieldError('h-date') ?>
    </div>
    <div>
      <label for="h-name">Name</label>
      <input id="h-name" name="name" type="text" maxlength="100" required value="<?= e($holidayForm['name']) ?>" placeholder="e.g. Independence Day"<?= $invalid('h-name') ?>>
      <?= $fieldError('h-name') ?>
    </div>
    <button type="submit" class="btn btn-quiet">Add</button>
  </form>
  <?php endif; ?>
  <?php if (!$holidays): ?>
    <p class="muted">No upcoming holidays.<?= $canEdit ? ' Add the days the office is closed.' : '' ?></p>
  <?php else: ?>
    <?php $hShown = array_slice($holidays, 0, 8); $hMore = array_slice($holidays, 8);
          foreach ([[$hShown, false], [$hMore, true]] as [$hList, $folded]): if (!$hList) continue; ?>
      <?php if ($folded): ?><details class="holiday-more" id="more-holidays"<?= ($_GET['more'] ?? '') === '1' ? ' open' : '' ?>><summary>Show <?= count($hMore) ?> more</summary><?php endif; ?>
    <ul class="holiday-list">
      <?php foreach ($hList as $h): $past = $h['holiday_date'] < date('Y-m-d'); ?>
        <li<?= $past ? ' class="muted"' : '' ?>>
          <span class="holiday-date"><?= e(date('D, M j, Y', (int) strtotime((string) $h['holiday_date']))) ?></span>
          <span class="holiday-name"><?= e($h['name']) ?></span>
          <?php if ($canEdit): ?>
          <form method="post" action="<?= e(url('admin/service_levels.php')) ?>"
                data-confirm="Remove <?= e($h['name']) ?> (<?= e((string) $h['holiday_date']) ?>)? Due times will count it as a working day.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_holiday">
            <?php if ($folded): ?><input type="hidden" name="more" value="1"><?php endif; ?>
            <input type="hidden" name="date" value="<?= e((string) $h['holiday_date']) ?>">
            <button type="submit" class="btn btn-quiet btn-sm"><?= icon('trash', 14) ?> Remove<span class="visually-hidden"> <?= e($h['name']) ?></span></button>
          </form>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
      <?php if ($folded): ?></details><?php endif; ?>
    <?php endforeach; ?>
    <p class="hint">Check the list each year against the official proclamation (movable holidays change).</p>
  <?php endif; ?>
</section>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
