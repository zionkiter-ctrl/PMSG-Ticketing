<?php
// Reports & analytics (IT Manager/Admin, or a role given "Reports" on Roles & permissions: then only their own team's
// tickets, or their own department's requests, see report_scope()): Overview, Agents, Departments, Ratings for a
// period, each table with a CSV download ("Reports: Export"; GET ...&export=NAME; read-only, written to the audit
// log). Numbers: lib/reports.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('reports.view');
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/reports.php';
require_once __DIR__ . '/../includes/report_ui.php';

[$pkey, $from, $to, $plabel] = report_period($_GET);
$tab = (string) ($_GET['tab'] ?? 'overview');
$tab = isset(REPORT_TABS[$tab]) ? $tab : 'overview';
$keep = ['period' => $pkey] + ($pkey === 'custom' ? ['from' => $from, 'to' => $to] : []);
$canExport = user_can($me, 'reports.export');
$csvHref = fn(string $what): string => $canExport ? url_with('admin/reports.php', $keep + ['tab' => $tab, 'export' => $what]) : '';

$scope = report_scope($me);
$scoped = $scope[0] !== '';
$rows = report_tickets($from, $to, $scope);
$total = report_summary($rows);
$teamLabel = fn(array $t): string => $t['support_group'] ? support_group_label($t['support_group']) : 'No team (older tickets)';
$groups = [
    'team'        => report_group($rows, $teamLabel),
    'category'    => report_group($rows, fn($t) => category_display($t['category_name'], $t['parent_category_name'])),
    'priority'    => report_group($rows, fn($t) => priority_label($t['priority'])),
    'status'      => report_group($rows, fn($t) => status_label($t['status'])),
    'agents'      => report_group($rows, fn($t) => $t['assignee_name'] ?? 'Not assigned',
                         $scoped ? ($me['role'] === 'agent' ? array_column(staff_members(user_group($me)), 'full_name') : [])
                                 : array_column(staff_members(null), 'full_name')),
    'departments' => report_group($rows, fn($t) => $t['department_name'], $scoped ? [] : array_column(active_departments(), 'name')),
];
// Priorities in their natural order, not by size.
$groups['priority'] = array_filter(array_replace(array_fill_keys(array_map('priority_label', TICKET_PRIORITIES), null),
    $groups['priority']), fn($g) => $g !== null);

// ---- CSV downloads ----
$export = (string) ($_GET['export'] ?? '');
if ($export !== '') {
    if (!$canExport) {
        deny_change();
    }
    $stamp = $pkey === 'all' ? 'all-time' : ($from . '_to_' . $to);
    if (isset($groups[$export])) {
        $head = REPORT_CSV_HEAD;
        $head[0] = ['team' => 'Team', 'category' => 'Category', 'priority' => 'Priority', 'status' => 'Status',
                    'agents' => 'Agent', 'departments' => 'Department'][$export];
        $out = [$head, report_table_rows($groups[$export], true)];
    } elseif ($export === 'tickets') {
        $out = [['Reference', 'Subject', 'Team', 'Request type', 'Category', 'Department', 'Requester', 'Priority', 'Status',
                 'Assigned to', 'Raised', 'Resolved', 'First reply (office hours)', 'Resolution (office hours)', 'SLA',
                 'Rating', 'Reopened'],
                array_map(fn($t) => [$t['reference'], $t['subject'], $t['support_group'] ?? '', request_type_label($t['request_type']),
                    category_display($t['category_name'], $t['parent_category_name']), $t['department_name'], $t['requester_name'],
                    priority_label($t['priority']), status_label($t['status']), $t['assignee_name'] ?? '', $t['created_at'],
                    $t['resolved_eff'] ?? '', $t['m_first'] === null ? '' : round($t['m_first'] / 60, 1),
                    $t['m_resolve'] === null ? '' : round($t['m_resolve'] / 60, 1), $t['m_sla'] ?? '', $t['csat_rating'] ?? '',
                    $t['reopened']], $rows)];
        if (process_ready()) {   // the Process Map's create-ticket fields (migration 013)
            $out[0] = array_merge($out[0], ['Location', 'Contact number', 'Affected user', 'Affected asset', 'Device name']);
            foreach ($rows as $i => $t) {
                $out[1][$i] = array_merge($out[1][$i], [$t['location'] ?? '', $t['contact_number'] ?? '', $t['affected_user'] ?? '',
                                                          $t['affected_asset'] ?? '', $t['device_name'] ?? '']);
            }
        }
    } elseif ($export === 'ratings') {
        $rated = array_values(array_filter($rows, fn($t) => $t['csat_rating'] !== null));
        $out = [['Reference', 'Subject', 'Team', 'Assigned to', 'Rating (1-5)', 'Comment', 'Rated'],
                array_map(fn($t) => [$t['reference'], $t['subject'], $t['support_group'] ?? '', $t['assignee_name'] ?? '',
                    $t['csat_rating'], $t['csat_comment'] ?? '', $t['csat_at'] ?? ''], $rated)];
    } else {
        not_found();
    }
    audit('report_exported', null, "{$export} ({$plabel})" . ($scoped ? ", {$scope[2]}" : ''));
    send_csv("pmsg-report-{$export}-{$stamp}.csv", $out[0], $out[1]);
}

$page_title = 'Reports';
$nav = 'reports';
require __DIR__ . '/../includes/header.php';

$card = static function (string $value, string $label, string $ico, string $tone, string $detail): string {
    return '<div class="stat"><span class="stat-icon' . ($tone ? ' stat-icon-' . $tone : '') . '">' . icon($ico, 20) . '</span>'
         . '<span class="stat-text"><span class="stat-num">' . e($value) . '</span><span class="stat-label">' . e($label) . '</span>'
         . '<span class="stat-detail">' . e($detail) . '</span></span></div>';
};
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Reports &amp; analytics</p>
    <h1>Reports</h1>
    <p class="sub">How the support teams are doing: <?= e($plabel) ?><?= $scoped ? ' · ' . e($scope[2]) : '' ?>. Times are office hours.</p>
  </div>
  <?php if ($canExport): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e($csvHref('tickets')) ?>"><?= icon('arrow-down', 15) ?> All tickets (CSV)</a>
  </div>
  <?php endif; ?>
</div>

<?php /* Tabs and the period share one row (2026-12-02): the period no longer sits alone in a large panel. */ ?>
<div class="report-toolbar">
<?= filter_tabs('admin/reports.php', 'tab', $tab, REPORT_TABS, $keep) ?>
<form method="get" action="<?= e(url('admin/reports.php')) ?>" class="report-filters report-period" data-report-filters>
  <input type="hidden" name="tab" value="<?= e($tab) ?>">
  <div>
    <label for="r-period">Period</label>
    <select id="r-period" name="period" data-period-select>
      <?php foreach (REPORT_PERIODS as $k => $lbl): ?>
        <option value="<?= e($k) ?>" <?= (string) $k === $pkey ? 'selected' : '' ?>><?= e($lbl) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div data-custom-dates>
    <label for="r-from">From</label>
    <input id="r-from" name="from" type="date" value="<?= e((string) ($from ?? '')) ?>" max="<?= e(date('Y-m-d')) ?>">
  </div>
  <div data-custom-dates>
    <label for="r-to">To</label>
    <input id="r-to" name="to" type="date" value="<?= e($to) ?>" max="<?= e(date('Y-m-d')) ?>">
  </div>
  <?php /* With JavaScript a fixed period applies as soon as it is chosen, so Show is only needed for custom dates. */ ?>
  <button type="submit" class="btn btn-quiet filter-go" data-custom-dates>Show</button>
</form>
</div>

<?php if ($tab === 'overview'): ?>
  <div class="stats rep-stats">
    <?= $card((string) $total['total'], 'Tickets raised', 'ticket', '', $total['active'] . ' active · ' . $total['waiting_approval'] . ' waiting for approval') ?>
    <?= $card(report_pct($total['rate']), 'Resolution rate', 'check-circle', 'ok', $total['done'] . ' resolved or closed') ?>
    <?= $card(report_pct($total['sla']), 'SLA compliance', 'clock', $total['missed'] > 0 ? 'warn' : 'ok', $total['met'] . ' on time · ' . $total['missed'] . ' late') ?>
    <?= $card(report_hours($total['avg_first']), 'Avg first reply', 'message', '', count($total['first']) . ' tickets answered') ?>
    <?= $card(report_hours($total['avg_resolve']), 'Avg resolution', 'activity', '', count($total['resolve']) . ' tickets resolved') ?>
    <?= $card($total['avg_rating'] === null ? '—' : number_format($total['avg_rating'], 1) . ' / 5', 'Avg rating', 'user-check', '',
              count($total['ratings']) . ' ratings') ?>
  </div>

  <div class="grid-2 rep-grid">
    <section class="panel" aria-labelledby="trend-h">
      <h2 id="trend-h" class="no-top">Raised vs resolved</h2>
      <?= chart_trend(report_trend($rows, $from, $to, $scope)) ?>
      <p class="hint"><?= e(['day' => 'One pair of bars per day.', 'week' => 'One pair of bars per week (weeks start on Monday).',
                            'month' => 'One pair of bars per month.'][$GLOBALS['report_trend_unit'] ?? 'week']) ?></p>
    </section>
    <section class="panel" aria-labelledby="team-h">
      <h2 id="team-h" class="no-top">Tickets by team</h2>
      <?= chart_hbars(array_map(fn($label, $s) => [$label, $s['total'], $s['active'] ? $s['active'] . ' active' : ''],
            array_keys($groups['team']), $groups['team'])) ?>
    </section>
  </div>

  <section class="panel report-tables">
    <?= report_table('By team', report_table_rows($groups['team']), $csvHref('team'), 'Team') ?>
    <?php /* The longer tables start folded so the page stays short (also on phones). */
          foreach (['category' => 'Category', 'priority' => 'Priority', 'status' => 'Status'] as $gKey => $gHead): ?>
      <details class="report-more">
        <summary>By <?= e(strtolower($gHead)) ?> <span class="muted">(<?= count($groups[$gKey]) ?>)</span></summary>
        <?= report_table('By ' . strtolower($gHead), report_table_rows($groups[$gKey]), $csvHref($gKey), $gHead) ?>
      </details>
    <?php endforeach; ?>
  </section>

<?php elseif ($tab === 'agents'): ?>
  <section class="panel">
    <h2 class="no-top">Resolved and active per agent</h2>
    <?= chart_hbars_pair(array_map(fn($label, $s) => [$label, $s['active'], $s['done']],
          array_keys($groups['agents']), $groups['agents']), ['Active', 'Resolved or closed']) ?>
  </section>
  <section class="panel report-tables">
    <?= report_table('Agent performance', report_table_rows($groups['agents']), $csvHref('agents'), 'Agent') ?>
  </section>

<?php elseif ($tab === 'departments'): ?>
  <section class="panel">
    <h2 class="no-top">Tickets by the requester's department</h2>
    <?= chart_hbars(array_map(fn($label, $s) => [$label, $s['total'], $s['rate'] !== null ? report_pct($s['rate']) . ' resolved' : ''],
          array_keys($groups['departments']), $groups['departments'])) ?>
  </section>
  <section class="panel report-tables">
    <?= report_table('Department performance', report_table_rows($groups['departments']), $csvHref('departments'), 'Department') ?>
  </section>

<?php else: /* ratings */
  $ratings = $total['ratings'];
  $dist = array_fill(1, 5, 0);
  foreach ($ratings as $r) { $dist[$r]++; }
  $happy = $ratings ? round(($dist[4] + $dist[5]) * 100 / count($ratings)) : null;
  $comments = array_slice(array_reverse(array_values(array_filter($rows, fn($t) => $t['csat_rating'] !== null && (string) $t['csat_comment'] !== '')), false), 0, 10);
?>
  <div class="stats rep-stats">
    <?= $card($total['avg_rating'] === null ? '—' : number_format($total['avg_rating'], 1) . ' / 5', 'Average rating', 'user-check', '', 'From "Yes, it\'s fixed"') ?>
    <?= $card((string) count($ratings), 'Ratings given', 'check-circle', 'ok', $total['done'] . ' tickets resolved or closed') ?>
    <?= $card(report_pct($happy), 'Happy (4–5 stars)', 'activity', '', $ratings ? ($dist[1] + $dist[2]) . ' unhappy (1–2 stars)' : 'No ratings yet') ?>
  </div>
  <div class="grid-2 rep-grid">
    <section class="panel">
      <h2 class="no-top">How people rated the help</h2>
      <?= $ratings ? chart_hbars(array_map(fn($s) => [$s . ' ★ ' . CSAT_LABELS[$s], $dist[$s], ''], [5, 4, 3, 2, 1]), 'bar-star')
                   : '<p class="muted">No ratings in this period yet. People rate the help when they confirm a fix.</p>' ?>
    </section>
    <section class="panel">
      <div class="report-table-head"><h2 class="no-top">Latest comments</h2>
        <?php if ($canExport): ?><a class="link-btn" href="<?= e($csvHref('ratings')) ?>"><?= icon('arrow-down', 14) ?> Download CSV</a><?php endif; ?></div>
      <?php if (!$comments): ?>
        <p class="muted">No comments yet.</p>
      <?php else: ?>
        <ul class="rating-comments">
          <?php foreach ($comments as $t): ?>
            <li>
              <?= csat_stars((int) $t['csat_rating']) ?>
              <p>“<?= e((string) $t['csat_comment']) ?>”</p>
              <span class="small muted"><a href="<?= e(ticket_url($t['reference'])) ?>" class="ref"><?= e($t['reference']) ?></a>
                · <?= e($t['assignee_name'] ?? 'Not assigned') ?> · <?= time_tag($t['csat_at']) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>
<?php endif; ?>

<details class="panel report-help">
  <summary><h2 class="inline-heading">How these numbers are counted</h2></summary>
  <ul>
    <li><strong>In the period:</strong> tickets raised in the period you chose.</li>
    <li><strong>Resolution rate:</strong> resolved or closed tickets, out of all except cancelled and not approved.</li>
    <li><strong>SLA compliance:</strong> of tickets with a due time, the share resolved on time. Resolved late, or still
      open and past the due time, counts as late. Open tickets that are not due yet are left out.</li>
    <li><strong>Times:</strong> office hours from when the clock started (when the ticket was raised, or approved),
      without the time spent waiting on the requester.</li>
    <li><strong>Reopened:</strong> how often a requester said "still a problem".</li>
  </ul>
</details>
<?php require __DIR__ . '/../includes/footer.php'; ?>
