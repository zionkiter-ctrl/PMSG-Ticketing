<?php
declare(strict_types=1);

// Reports (PLAN.md §6 Phase 4): numbers for admin/reports.php and its CSV downloads. Plain functions, no HTML.
// Read-only. Times are OFFICE hours (lib/sla.php), counted from when the clock started (approval, or raising
// the ticket); time spent waiting on the requester is left out once Phase 4 is on.
//
// Definitions (also shown on the page):
//  - In period:        tickets RAISED in the period.
//  - Resolution rate:  resolved or closed / all except cancelled and not approved.
//  - SLA compliance:   of tickets with a due time, resolved on or before it. Resolved late, or still open and past
//                      it, counts as missed. Open and not due yet is left out. Paused (waiting) is left out.
//  - Reopened:         times the requester said "still a problem".
require_once __DIR__ . '/tickets.php';

const REPORT_PERIODS = ['7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days', '365' => 'Last 12 months',
                        'all' => 'All time', 'custom' => 'Custom dates'];
const REPORT_TABS = ['overview' => 'Overview', 'agents' => 'Agents', 'departments' => 'Departments', 'ratings' => 'Ratings'];

// The period from the query string: [key, from 'Y-m-d' or null, to 'Y-m-d', label]. Bad input falls back to 30 days.
function report_period(array $q): array
{
    $key = (string) ($q['period'] ?? '30');
    $key = isset(REPORT_PERIODS[$key]) ? $key : '30';
    $today = new DateTimeImmutable('today');
    $to = $today;
    $from = null;
    if ($key === 'custom') {
        $f = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($q['from'] ?? ''));
        $t = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($q['to'] ?? ''));
        if (!$f || !$t || $f > $t || $t > $today->modify('+1 day') || $f < $today->modify('-10 years')) {
            return report_period(['period' => '30']);
        }
        [$from, $to] = [$f, $t];
        $label = $f->format('M j, Y') . ' – ' . $t->format('M j, Y');
    } elseif ($key !== 'all') {
        $from = $today->modify('-' . ((int) $key - 1) . ' days');
        $label = REPORT_PERIODS[$key];
    } else {
        $label = 'All time';
    }
    return [$key, $from?->format('Y-m-d'), $to->format('Y-m-d'), $label];
}

// When a resolved or closed ticket was resolved. Closing used to clear resolved_at (fixed 2026-11-23), so older
// tickets take the time from the timeline.
const REPORT_RESOLVED_SQL = "CASE WHEN t.status IN ('resolved','closed') THEN COALESCE(t.resolved_at,
    (SELECT MAX(e.created_at) FROM ticket_events e WHERE e.ticket_id = t.id AND e.event = 'status_changed'
       AND e.new_value = 'resolved')) END";

// Which tickets this person's reports cover (Roles & permissions): the IT Manager/Admin every ticket, an agent
// their own team's (an all-teams agent every ticket), an employee their own department's requests.
// Returns [SQL to add after WHERE (uses t and r = the requester), params, words for the page].
function report_scope(array $user): array
{
    if ($user['role'] === 'admin' || ($user['role'] === 'agent' && user_group($user) === null)) {
        return ['', [], ''];
    }
    if ($user['role'] === 'agent') {
        $g = (string) user_group($user);
        return [' AND t.support_group = ?', [$g], support_group_label($g) . ' tickets only'];
    }
    $dept = (int) ($user['department_id'] ?? 0);
    if ($dept === 0) {
        return [' AND 1 = 0', [], 'no department set'];
    }
    return [' AND COALESCE(t.department_id, r.department_id) = ?', [$dept], 'your department\'s requests only'];
}

// Tickets raised in the period, with everything the reports need. Approval requests not yet released count too.
// $scope: report_scope() of the viewer.
function report_tickets(?string $from, string $to, array $scope = ['', []]): array
{
    $p4 = phase4_ready();
    $extra = $p4 ? 't.csat_rating, t.csat_comment, t.csat_at, t.sla_paused_minutes'
                 : 'NULL AS csat_rating, NULL AS csat_comment, NULL AS csat_at, 0 AS sla_paused_minutes';
    $where = 't.created_at < ? + INTERVAL 1 DAY' . ($from !== null ? ' AND t.created_at >= ?' : '')
           . (merge_ready() ? ' AND t.merged_into_id IS NULL' : '')   // a merged duplicate is not separate work
           . $scope[0];
    $st = db()->prepare(
        "SELECT t.id, t.reference, t.subject, t.status, t.priority, t.support_group, t.request_type, t.approval_status,
                t.approval_decided_at, t.created_at, t.first_response_at, t.due_resolution_at, t.closed_at,
                t.assignee_id, a.full_name AS assignee_name, r.full_name AS requester_name,
                c.name AS category_name, pc.name AS parent_category_name,
                COALESCE(d.name, 'Not specified') AS department_name,
                " . REPORT_RESOLVED_SQL . " AS resolved_eff,
                (SELECT COUNT(*) FROM ticket_events e WHERE e.ticket_id = t.id AND e.event = 'status_changed'
                   AND e.old_value = 'resolved' AND e.new_value IN ('reopened','open','new') AND e.actor_id = t.requester_id) AS reopened,
                {$extra}" . (process_ready() ? ', t.location, t.contact_number, t.affected_user, t.affected_asset, t.device_name' : '') . "
         FROM tickets t
         JOIN users r            ON r.id = t.requester_id
         LEFT JOIN users a       ON a.id = t.assignee_id
         JOIN categories c       ON c.id = t.category_id
         LEFT JOIN categories pc ON pc.id = c.parent_id
         LEFT JOIN departments d ON d.id = COALESCE(t.department_id, r.department_id)
         WHERE {$where}
         ORDER BY t.created_at, t.id"
    );
    $st->execute(array_merge($from !== null ? [$to, $from] : [$to], $scope[1]));
    $rows = $st->fetchAll();
    foreach ($rows as &$t) {
        $t += report_ticket_measures($t);
    }
    return $rows;
}

// Per-ticket measures: first reply and resolution in office minutes, SLA 'met' / 'missed' / null.
function report_ticket_measures(array $t): array
{
    $start = $t['approval_status'] === 'approved' && $t['approval_decided_at'] ? $t['approval_decided_at'] : $t['created_at'];
    $startAt = new DateTimeImmutable((string) $start);
    $first = $t['first_response_at'] ? office_minutes_between($startAt, new DateTimeImmutable((string) $t['first_response_at'])) : null;
    $resolve = null;
    if ($t['resolved_eff']) {
        $resolve = max(0, office_minutes_between($startAt, new DateTimeImmutable((string) $t['resolved_eff'])) - (int) $t['sla_paused_minutes']);
    }
    $sla = null;
    if ($t['due_resolution_at']) {
        if ($t['resolved_eff']) {
            $sla = strtotime((string) $t['resolved_eff']) <= strtotime((string) $t['due_resolution_at']) ? 'met' : 'missed';
        } elseif (sla_state($t) === 'overdue') {
            $sla = 'missed';
        }
    }
    return ['m_first' => $first, 'm_resolve' => $resolve, 'm_sla' => $sla];
}

function report_is_done(array $t): bool
{
    return in_array($t['status'], ['resolved', 'closed'], true);
}

// Totals for a set of tickets (one table row / the overview cards).
function report_summary(array $rows): array
{
    $s = ['total' => count($rows), 'active' => 0, 'waiting_approval' => 0, 'done' => 0, 'counted' => 0,
          'met' => 0, 'missed' => 0, 'first' => [], 'resolve' => [], 'ratings' => [], 'reopened' => 0];
    foreach ($rows as $t) {
        if (in_array($t['status'], ACTIVE_STATUSES, true)) {
            $s['active']++;
        }
        if ($t['status'] === 'pending_approval') {
            $s['waiting_approval']++;
        }
        if (!in_array($t['status'], ['cancelled', 'rejected'], true)) {
            $s['counted']++;
        }
        if (report_is_done($t)) {
            $s['done']++;
        }
        if ($t['m_sla'] === 'met') {
            $s['met']++;
        } elseif ($t['m_sla'] === 'missed') {
            $s['missed']++;
        }
        if ($t['m_first'] !== null) {
            $s['first'][] = $t['m_first'];
        }
        if ($t['m_resolve'] !== null) {
            $s['resolve'][] = $t['m_resolve'];
        }
        if ($t['csat_rating'] !== null) {
            $s['ratings'][] = (int) $t['csat_rating'];
        }
        $s['reopened'] += (int) $t['reopened'];
    }
    $avg = static fn(array $a): ?float => $a ? array_sum($a) / count($a) : null;
    return $s + [
        'rate'        => $s['counted'] ? round($s['done'] * 100 / $s['counted']) : null,
        'sla'         => ($s['met'] + $s['missed']) ? round($s['met'] * 100 / ($s['met'] + $s['missed'])) : null,
        'avg_first'   => $avg($s['first']),
        'avg_resolve' => $avg($s['resolve']),
        'avg_rating'  => $avg($s['ratings']),
    ];
}

// [label => summary], sorted by number of tickets (most first). $keyFn gives the group label of a ticket.
function report_group(array $rows, callable $keyFn, array $alwaysShow = []): array
{
    $groups = array_fill_keys($alwaysShow, []);
    foreach ($rows as $t) {
        $groups[(string) $keyFn($t)][] = $t;
    }
    $out = [];
    foreach ($groups as $label => $list) {
        $out[(string) $label] = report_summary($list);
    }
    uasort($out, fn(array $a, array $b): int => $b['total'] <=> $a['total']);
    return $out;
}

// Tickets created and resolved per bucket (day, week or month, depending on the period length).
// Returns [[label, created, resolved], ...] oldest first.
function report_trend(array $rows, ?string $from, string $to, array $scope = ['', []]): array
{
    $fromDate = new DateTimeImmutable($from ?? ($rows ? substr((string) $rows[0]['created_at'], 0, 10) : $to));
    $toDate = new DateTimeImmutable($to);
    $days = (int) $fromDate->diff($toDate)->days + 1;
    $unit = $days <= 14 ? 'day' : ($days <= 182 ? 'week' : 'month');
    $keyOf = static function (DateTimeImmutable $d) use ($unit): string {
        return match ($unit) {
            'day'   => $d->format('Y-m-d'),
            'week'  => $d->modify('monday this week')->format('Y-m-d'),
            default => $d->format('Y-m'),
        };
    };
    $buckets = [];
    for ($d = $fromDate, $guard = 0; $d <= $toDate && $guard < 400; $guard++) {
        $k = $keyOf($d);
        $buckets[$k] ??= [match ($unit) { 'day' => $d->format('M j'), 'week' => (new DateTimeImmutable($k))->format('M j'),
                                          default => $d->format('M Y') }, 0, 0];
        $d = $d->modify($unit === 'month' ? 'first day of next month' : '+1 day');
    }
    foreach ($rows as $t) {
        $k = $keyOf(new DateTimeImmutable((string) $t['created_at']));
        if (isset($buckets[$k])) {
            $buckets[$k][1]++;
        }
    }
    // Resolved in the period (whenever the ticket was raised).
    $where = 't.status IN (\'resolved\',\'closed\')' . $scope[0];
    $st = db()->prepare("SELECT " . REPORT_RESOLVED_SQL . " AS r FROM tickets t JOIN users r ON r.id = t.requester_id WHERE {$where}");
    $st->execute($scope[1]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $r) {
        if ($r === null) {
            continue;
        }
        $k = $keyOf(new DateTimeImmutable((string) $r));
        if (isset($buckets[$k])) {
            $buckets[$k][2]++;
        }
    }
    $GLOBALS['report_trend_unit'] = $unit;   // for the caption under the chart
    return array_values($buckets);
}

// Office minutes as "3.5 h" (or "—").
function report_hours(?float $minutes): string
{
    return $minutes === null ? '—' : number_format($minutes / 60, 1) . ' h';
}

function report_pct(?float $p): string
{
    return $p === null ? '—' : (int) $p . '%';
}

// ---------- CSV ----------

// One CSV cell: text that could run as a formula in Excel (=, +, -, @, tab, return) gets a leading apostrophe.
function csv_cell($v): string
{
    $s = (string) $v;
    if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true) && !is_numeric($s)) {
        $s = "'" . $s;
    }
    return '"' . str_replace('"', '""', $s) . '"';
}

// Sends a CSV download (UTF-8 with BOM so Excel shows accents) and stops.
function send_csv(string $filename, array $header, array $rows): never
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) . '"');
    header('X-Content-Type-Options: nosniff');
    echo "\xEF\xBB\xBF" . implode(',', array_map('csv_cell', $header)) . "\r\n";
    foreach ($rows as $r) {
        echo implode(',', array_map('csv_cell', $r)) . "\r\n";
    }
    exit;
}

// Rows for a summary table / CSV: [label, tickets, active, resolved or closed, resolution rate, SLA %, avg first
// reply (h), avg resolution (h), avg rating, reopened].
function report_table_rows(array $groups, bool $csv = false): array
{
    $out = [];
    foreach ($groups as $label => $s) {
        $out[] = [$label, $s['total'], $s['active'], $s['done'],
                  $csv ? ($s['rate'] ?? '') : report_pct($s['rate']),
                  $csv ? ($s['sla'] ?? '') : report_pct($s['sla']),
                  $csv ? ($s['avg_first'] === null ? '' : round($s['avg_first'] / 60, 1)) : report_hours($s['avg_first']),
                  $csv ? ($s['avg_resolve'] === null ? '' : round($s['avg_resolve'] / 60, 1)) : report_hours($s['avg_resolve']),
                  $s['avg_rating'] === null ? ($csv ? '' : '—') : number_format($s['avg_rating'], 1),
                  $s['reopened']];
    }
    return $out;
}

const REPORT_TABLE_HEAD = ['Group', 'Tickets', 'Active', 'Resolved / closed', 'Resolution rate', 'SLA compliance',
                           'Avg first reply', 'Avg resolution', 'Avg rating', 'Reopened'];
const REPORT_CSV_HEAD = ['Group', 'Tickets', 'Active', 'Resolved or closed', 'Resolution rate %', 'SLA compliance %',
                         'Avg first reply (office hours)', 'Avg resolution (office hours)', 'Avg rating (1-5)', 'Reopened'];
