<?php
// Audit log (module 6, IT Manager/Admin only): every important action in plain words: sign-ins and failed
// sign-ins, password changes and resets, account changes, ticket actions, settings changes, refused access and
// exports. Read-only. Filters: group (tabs), period, event type, search (person, details, IP, ticket reference).
// CSV export of the filtered entries (itself recorded). Rules: lib/audit_view.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('audit.view');   // IT Manager/Admin, or a role given "Audit log" (then limited: audit_scope())
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/audit_view.php';
require_once __DIR__ . '/../lib/reports.php';   // send_csv()

$scope = audit_scope($me);
$canExport = user_can($me, 'audit.export');
[$f, $filterError] = audit_filters($_GET, $scope);
$keep = array_filter(['group' => $f['group'] === 'all' ? '' : $f['group'], 'period' => $f['period'] === '7' ? '' : $f['period'],
                      'action' => $f['action'], 'watch' => $f['watch'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']]);
$who = static fn(?string $name, ?string $email): string => $name !== null ? $name . ' (' . $email . ')' : '';

// ---- CSV of what is filtered ----
if (($_GET['export'] ?? '') === 'csv' && $filterError === '') {
    if (!$canExport) {
        deny_change();
    }
    [$rows, $total] = audit_rows($f, 1, AUDIT_EXPORT_MAX);
    $cut = $total > count($rows);
    audit('audit_exported', null, ($cut ? count($rows) . ' of ' . $total : count($rows)) . ' entries ('
        . ($f['watch'] !== '' ? AUDIT_WATCH[$f['watch']][0] : AUDIT_GROUPS[$f['group']]) . ', ' . AUDIT_PERIODS[$f['period']]
        . ($f['period'] === 'custom' ? " {$f['from']} to {$f['to']}" : '') . ($f['q'] !== '' ? ", search \"{$f['q']}\"" : '') . ')');
    $lines = array_map(static function (array $r) use ($who): array {
            [$label, $group] = audit_event((string) $r['action']);
            return [(string) $r['created_at'], $label, AUDIT_GROUPS[$group] ?? $group, (string) $r['action'],
                    $who($r['actor_name'], $r['actor_email']) ?: 'System / not signed in', $who($r['target_name'], $r['target_email']),
                    (string) $r['details'], (string) $r['ip_address']];
        }, $rows);
    if ($cut) {   // never let a cut-short file look complete
        $lines[] = ['', 'NOTE: only the newest ' . count($rows) . ' of ' . $total . ' entries are in this file.',
                    'Choose a shorter period to export the rest.', '', '', '', '', ''];
    }
    send_csv('pmsg-audit-' . date('Ymd-His') . '.csv',
        ['Time', 'Event', 'Group', 'Code', 'By', 'About', 'Details', 'IP address'], $lines);
}

$page = page_number();
[$rows, $total] = $filterError === '' ? audit_rows($f, $page) : [[], 0];
if (!$rows && $total > 0) {   // a page past the end (old bookmark): show the last page instead
    $page = (int) ceil($total / AUDIT_PER_PAGE);
    [$rows, $total] = audit_rows($f, $page);
}
// with a half-filled custom period nothing is listed, so the tabs count nothing either
$counts = $filterError === '' ? audit_group_counts($f) : array_fill_keys(array_keys(AUDIT_GROUPS), 0);
$watch = audit_watch_counts($scope);
$eventOptions = $f['group'] === 'all' ? array_keys(AUDIT_EVENTS) : audit_group_actions($f['group']);

// Details text: escaped, with ticket references as links to the ticket.
$details = static fn(?string $d): string => preg_replace_callback('/\b[A-Z]{2,10}-\d{4}-\d{6}\b/', static fn(array $m): string =>
        '<a href="' . e(url_with('tickets/view.php', ['ref' => $m[0]])) . '">' . $m[0] . '</a>', e((string) $d)) ?? e((string) $d);

$page_title = 'Audit log';
$nav = 'audit';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Reports &amp; analytics</p>
    <h1>Audit log</h1>
    <p class="sub">Who did what, and when: sign-ins, account and settings changes, ticket actions and refused access.
      Read-only; entries cannot be changed or deleted here.<?= $scope ? ' Showing ' . e($scope[2]) . '.' : '' ?></p>
  </div>
  <?php if ($canExport): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url_with('admin/audit.php', $keep + ['export' => 'csv'])) ?>"><?= icon('arrow-down', 15) ?> Export CSV</a>
  </div>
  <?php endif; ?>
</div>

<p class="audit-watch-title">Last 7 days</p>
<div class="stats stats-5 stats-cols-5 audit-watch">
  <?php foreach (['failed' => ['alert-triangle', 'warn'], 'locked' => ['lock', 'bad'], 'refused' => ['x-circle', 'bad'],
                  'accounts' => ['users', 'info'], 'settings' => ['layers', 'progress']] as $k => [$ic, $tone]): ?>
    <a class="stat stat-link<?= $watch[$k] > 0 && in_array($k, ['locked', 'refused'], true) ? ' stat-alert' : '' ?><?= $f['watch'] === $k ? ' stat-on' : '' ?>"
       href="<?= e(url_with('admin/audit.php', ['watch' => $k])) ?>"<?= $f['watch'] === $k ? ' aria-current="true"' : '' ?>>
      <span class="stat-icon stat-icon-<?= e($tone) ?>"><?= icon($ic, 18) ?></span>
      <span class="stat-text"><span class="stat-num"><?= (int) $watch[$k] ?></span><span class="stat-label"><?= e(AUDIT_WATCH[$k][0]) ?></span></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="list-head audit-toolbar">
  <?= filter_tabs('admin/audit.php', 'group', $f['group'], AUDIT_GROUPS, array_diff_key($keep, ['group' => 1, 'action' => 1, 'watch' => 1]), $counts) ?>
  <form method="get" action="<?= e(url('admin/audit.php')) ?>" class="search-form audit-filter" role="search" data-report-filters>
    <?php if ($f['group'] !== 'all'): ?><input type="hidden" name="group" value="<?= e($f['group']) ?>"><?php endif; ?>
    <?php if ($f['watch'] !== ''): ?><input type="hidden" name="watch" value="<?= e($f['watch']) ?>"><?php endif; ?>
    <label for="a-period" class="visually-hidden">Period</label>
    <select id="a-period" name="period" data-period-select>
      <?php foreach (AUDIT_PERIODS as $k => $label): ?>
        <option value="<?= e($k) ?>"<?= $f['period'] === $k ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <span class="audit-dates" data-custom-dates<?= $f['period'] === 'custom' ? '' : ' hidden' ?>>
      <label for="a-from" class="visually-hidden">From</label>
      <input id="a-from" type="date" name="from" value="<?= e($f['from']) ?>" max="<?= e(date('Y-m-d')) ?>">
      <span aria-hidden="true">–</span>
      <label for="a-to" class="visually-hidden">To</label>
      <input id="a-to" type="date" name="to" value="<?= e($f['to']) ?>" max="<?= e(date('Y-m-d')) ?>">
    </span>
    <label for="a-action" class="visually-hidden">Event</label>
    <select id="a-action" name="action" data-autosubmit>
      <option value="">Every event</option>
      <?php foreach ($eventOptions as $a): ?>
        <option value="<?= e($a) ?>"<?= $f['action'] === $a ? ' selected' : '' ?>><?= e(AUDIT_EVENTS[$a][0]) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="a-q" class="visually-hidden">Search</label>
    <span class="search-field"><?= icon('search', 16) ?><input id="a-q" type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Person, details, IP or PMSG number"></span>
    <button type="submit" class="btn btn-quiet filter-go"><?= icon('search', 15) ?> Search</button>
  </form>
</div>

<?php if ($filterError !== ''): ?>
  <div class="notice notice-error" role="alert"><?= e($filterError) ?></div>
<?php elseif (!$rows): ?>
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon('shield-check', 26) ?></span>
    <h2>Nothing recorded for this view</h2>
    <p>Try a longer period or clear the search. <a href="<?= e(url('admin/audit.php')) ?>">Show the last 7 days</a></p>
  </div>
<?php else: ?>
  <p class="audit-count"><?= number_format($total) ?> entr<?= $total === 1 ? 'y' : 'ies' ?> · newest first<?php if ($f['watch'] !== ''): ?>
    · only <strong><?= e(AUDIT_WATCH[$f['watch']][0]) ?></strong> <a href="<?= e(url_with('admin/audit.php', array_diff_key($keep, ['watch' => 1]))) ?>">Show every event</a><?php endif; ?></p>
  <div class="table-wrap">
    <table class="ticket-table audit-table">
      <thead>
        <tr><th scope="col">When</th><th scope="col">Event</th><th scope="col">By</th><th scope="col">About</th>
            <th scope="col">Details</th><th scope="col">IP address</th></tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): [$label, $group, $tone] = audit_event((string) $r['action']); ?>
          <tr class="audit-<?= e($tone) ?>">
            <td data-label="When" class="audit-when"><?= time_tag($r['created_at']) ?><span class="audit-date"><?= e(fmt_datetime($r['created_at'])) ?></span></td>
            <td data-label="Event"><span class="audit-event audit-event-<?= e($tone) ?>"><?= e($label) ?></span></td>
            <td data-label="By"><?= $r['actor_name'] !== null ? e($r['actor_name']) . '<span class="audit-sub">' . email_html((string) $r['actor_email']) . '</span>'
                                                         : '<span class="muted">System / not signed in</span>' ?></td>
            <td data-label="About"><?= $r['target_name'] !== null ? e($r['target_name']) . '<span class="audit-sub">' . email_html((string) $r['target_email']) . '</span>' : '<span class="muted">—</span>' ?></td>
            <td data-label="Details" class="audit-details"><?= $r['details'] !== null && $r['details'] !== '' ? $details($r['details']) : '<span class="muted">—</span>' ?></td>
            <td data-label="IP address" class="audit-ip"><?= e((string) $r['ip_address']) ?: '<span class="muted">—</span>' ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?= pagination('admin/audit.php', $keep, $page, $total, AUDIT_PER_PAGE) ?>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
