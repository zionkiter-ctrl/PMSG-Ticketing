<?php
declare(strict_types=1);

// Module 6 (2026-11-29): reading the audit log (admin/audit.php). Read-only; plain functions, no HTML.
// Every important action is written by audit() (includes/helpers.php); this file names the events in plain words,
// groups them, and filters them.

// action => [label, group, tone]. Tone: ok (normal), info, warn (worth a look), bad (security problem).
const AUDIT_EVENTS = [
    // Sign-in & security
    'login_success'              => ['Signed in', 'signin', 'ok'],
    'logout'                     => ['Signed out', 'signin', 'info'],
    'login_failed'               => ['Sign-in failed (wrong password)', 'signin', 'warn'],
    'login_inactive'             => ['Sign-in refused (account inactive)', 'signin', 'warn'],
    'login_temp_expired'         => ['Sign-in refused (temporary password expired)', 'signin', 'warn'],
    'login_locked_email'         => ['Sign-in locked (too many tries for this email)', 'signin', 'bad'],
    'login_locked_ip'            => ['Sign-in locked (too many tries from this address)', 'signin', 'bad'],
    'password_changed'           => ['Password changed', 'signin', 'info'],
    'password_change_failed'     => ['Password change failed', 'signin', 'warn'],
    'password_reset_requested'   => ['Reset code requested', 'signin', 'info'],
    'password_reset_code_ok'     => ['Reset code accepted', 'signin', 'info'],
    'password_reset_code_failed' => ['Reset code wrong', 'signin', 'warn'],
    'password_reset_throttled'   => ['Reset requests throttled', 'signin', 'bad'],
    'password_reset_done'        => ['Password reset by email code', 'signin', 'info'],
    'password_reset_inactive'    => ['Reset asked for an inactive account', 'signin', 'warn'],
    'password_reset_unknown'     => ['Reset asked for an unknown email', 'signin', 'warn'],
    // Accounts
    'setup_admin_created'        => ['First admin created (setup)', 'accounts', 'warn'],
    'user_created'               => ['Account created', 'accounts', 'info'],
    'user_updated'               => ['Account details changed', 'accounts', 'info'],
    'role_changed'               => ['Role changed', 'accounts', 'warn'],
    'team_changed'               => ['Support team changed', 'accounts', 'info'],
    'department_changed'         => ['Department changed', 'accounts', 'info'],
    'user_deactivated'           => ['Account deactivated', 'accounts', 'warn'],
    'user_reactivated'           => ['Account reactivated', 'accounts', 'info'],
    'password_reset'             => ['Password reset by the IT Manager/Admin', 'accounts', 'warn'],
    'tickets_handed_over'        => ['Tickets handed over', 'accounts', 'info'],
    // Tickets
    'ticket_created'             => ['Ticket raised', 'tickets', 'ok'],
    'ticket_status'              => ['Ticket status changed', 'tickets', 'ok'],
    'ticket_assigned'            => ['Ticket assigned', 'tickets', 'ok'],
    'ticket_approved'            => ['Request approved', 'tickets', 'ok'],
    'ticket_rejected'            => ['Request not approved', 'tickets', 'info'],
    'ticket_escalated'           => ['Ticket escalated', 'tickets', 'info'],
    'ticket_transferred'         => ['Ticket moved to another team', 'tickets', 'info'],
    'ticket_merged'              => ['Duplicate ticket merged', 'tickets', 'info'],
    'ticket_asset'               => ['Ticket linked to an asset', 'tickets', 'info'],
    // Settings & reports
    'settings_changed'           => ['Settings changed', 'settings', 'warn'],
    'permissions_changed'        => ['Role permissions changed', 'settings', 'warn'],
    'report_exported'            => ['Report exported (CSV)', 'settings', 'info'],
    'audit_exported'             => ['Audit log exported (CSV)', 'settings', 'info'],
    'test_mailbox_read'          => ['Test mailbox email opened', 'settings', 'info'],
    'test_mailbox_cleared'       => ['Test mailbox emptied', 'settings', 'info'],
    'canned_saved'               => ['Saved reply added / changed', 'settings', 'info'],
    'backup_created'             => ['Backup made (restore-tested)', 'settings', 'ok'],
    'backup_failed'              => ['Backup failed', 'settings', 'bad'],
    'backup_restored'            => ['Backup restored', 'settings', 'bad'],
    // Access refused
    'access_denied'              => ['Page refused (no permission)', 'access', 'bad'],
    'ticket_access_denied'       => ['Ticket refused (not theirs)', 'access', 'bad'],
    'attachment_access_denied'   => ['Attachment refused (not theirs)', 'access', 'bad'],
];
const AUDIT_GROUPS = ['all' => 'All', 'signin' => 'Sign-in & security', 'accounts' => 'Accounts', 'tickets' => 'Tickets',
                      'settings' => 'Settings & reports', 'access' => 'Access refused'];
const AUDIT_PERIODS = ['today' => 'Today', '7' => 'Last 7 days', '30' => 'Last 30 days', '90' => 'Last 90 days',
                       'all' => 'Everything', 'custom' => 'Custom dates'];
// The "Last 7 days" cards: each card counts exactly these events, and its link shows exactly these events.
const AUDIT_WATCH = [
    'failed'   => ['Failed sign-ins', ['login_failed', 'login_temp_expired', 'login_inactive', 'password_change_failed', 'password_reset_code_failed']],
    'locked'   => ['Lock-outs', ['login_locked_email', 'login_locked_ip', 'password_reset_throttled']],
    'refused'  => ['Access refused', ['access_denied', 'ticket_access_denied', 'attachment_access_denied']],
    'accounts' => ['Account changes', ['user_created', 'role_changed', 'user_deactivated', 'user_reactivated', 'password_reset']],
    'settings' => ['Settings changes', ['settings_changed', 'permissions_changed']],
];
const AUDIT_PER_PAGE = 50;
const AUDIT_EXPORT_MAX = 10000;

function audit_event(string $action): array
{
    return AUDIT_EVENTS[$action] ?? [ucfirst(str_replace('_', ' ', $action)), 'settings', 'info'];
}

// Actions in a group (unknown actions count as Settings & reports).
function audit_group_actions(string $group): array
{
    return array_keys(array_filter(AUDIT_EVENTS, fn($e) => $e[1] === $group));
}

// Whose entries this person may read (Roles & permissions): the IT Manager/Admin everything; an agent entries by or
// about their own team's agents (an all-teams agent: any agent); an employee entries by or about people in their
// own department. Returns [SQL condition on ac (who did it) / tg (who it is about), params, words] or null = everything.
function audit_scope(array $user): ?array
{
    if ($user['role'] === 'admin') {
        return null;
    }
    if ($user['role'] === 'agent') {
        $g = user_group($user);
        if ($g === null) {
            return ["(ac.role = 'agent' OR tg.role = 'agent')", [], 'support team members only'];
        }
        return ["((ac.role = 'agent' AND ac.support_group = ?) OR (tg.role = 'agent' AND tg.support_group = ?))", [$g, $g],
                support_group_label($g) . ' team members only'];
    }
    $dept = (int) ($user['department_id'] ?? 0);
    if ($dept === 0) {
        return ['1 = 0', [], 'no department set'];
    }
    return ['(ac.department_id = ? OR tg.department_id = ?)', [$dept, $dept], 'people in your department only'];
}

// Reads the filters from the query string, checked. Returns [filters, error or ''].
// $scope: audit_scope() of the viewer (kept in the filters so every count and list uses it).
function audit_filters(array $in, ?array $scope = null): array
{
    $f = [
        'scope'  => $scope,
        'group'  => isset(AUDIT_GROUPS[(string) ($in['group'] ?? '')]) ? (string) $in['group'] : 'all',
        'period' => isset(AUDIT_PERIODS[(string) ($in['period'] ?? '')]) ? (string) $in['period'] : '7',
        'action' => isset(AUDIT_EVENTS[(string) ($in['action'] ?? '')]) ? (string) $in['action'] : '',
        'watch'  => isset(AUDIT_WATCH[(string) ($in['watch'] ?? '')]) ? (string) $in['watch'] : '',
        'q'      => mb_substr(clean_line(is_string($in['q'] ?? null) ? $in['q'] : ''), 0, 100),
        'from'   => '', 'to' => '',
    ];
    $error = '';
    if ($f['period'] === 'custom') {
        foreach (['from', 'to'] as $k) {
            $v = is_string($in[$k] ?? null) ? $in[$k] : '';
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);
            if ($d && $d->format('Y-m-d') === $v) {
                $f[$k] = $v;
            }
        }
        if ($f['from'] === '' || $f['to'] === '') {
            $error = 'Choose both dates for a custom period.';
        } elseif ($f['from'] > $f['to']) {
            [$f['from'], $f['to']] = [$f['to'], $f['from']];   // swapped: just use them the right way round
        }
    }
    if ($f['action'] !== '' && $f['group'] !== 'all' && audit_event($f['action'])[1] !== $f['group']) {
        $f['action'] = '';   // an event type of another group: drop it
    }
    if ($f['action'] !== '') {
        $f['watch'] = '';    // choosing one event replaces a card's set of events
    } elseif ($f['watch'] !== '') {
        $f['group'] = 'all'; // a card's events span groups
    }
    return [$f, $error];
}

// WHERE parts and parameters for the period and search (not the group / action: the tabs count across groups).
function audit_base_where(array $f): array
{
    $where = [];
    $params = [];
    if (!empty($f['scope'])) {
        $where[] = $f['scope'][0];
        array_push($params, ...$f['scope'][1]);
    }
    switch ($f['period']) {
        case 'today':
            $where[] = 'a.created_at >= CURDATE()';
            break;
        case '7': case '30': case '90':
            $where[] = 'a.created_at >= CURDATE() - INTERVAL ' . ((int) $f['period'] - 1) . ' DAY';
            break;
        case 'custom':
            if ($f['from'] !== '' && $f['to'] !== '') {
                $where[] = 'a.created_at >= ? AND a.created_at < ? + INTERVAL 1 DAY';
                $params[] = $f['from'];
                $params[] = $f['to'];
            }
            break;
    }
    if ($f['q'] !== '') {
        $like = like_pattern($f['q']);
        $sql = 'a.details LIKE ? OR a.ip_address LIKE ? OR a.action LIKE ? OR ac.full_name LIKE ? OR ac.email LIKE ?
                OR tg.full_name LIKE ? OR tg.email LIKE ?';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
        // the plain-word names shown on the page ("Signed in", "Ticket escalated") find their events too
        $named = array_keys(array_filter(AUDIT_EVENTS, fn($e) => mb_stripos($e[0], $f['q']) !== false));
        if ($named) {
            $sql .= ' OR a.action IN (' . implode(',', array_fill(0, count($named), '?')) . ')';
            array_push($params, ...$named);
        }
        $where[] = '(' . $sql . ')';
    }
    return [$where, $params];
}

const AUDIT_FROM = ' FROM audit_log a LEFT JOIN users ac ON ac.id = a.actor_id LEFT JOIN users tg ON tg.id = a.target_user_id';

// [where sql, params] including the group / action.
function audit_where(array $f): array
{
    [$where, $params] = audit_base_where($f);
    if ($f['action'] !== '') {
        $where[] = 'a.action = ?';
        $params[] = $f['action'];
    } elseif ($f['watch'] !== '') {
        $actions = AUDIT_WATCH[$f['watch']][1];
        $where[] = 'a.action IN (' . implode(',', array_fill(0, count($actions), '?')) . ')';
        array_push($params, ...$actions);
    } elseif ($f['group'] !== 'all') {
        $known = array_keys(AUDIT_EVENTS);
        $actions = audit_group_actions($f['group']);
        $marks = implode(',', array_fill(0, count($actions), '?'));
        if ($f['group'] === 'settings') {   // unknown actions are shown under Settings & reports
            $all = implode(',', array_fill(0, count($known), '?'));
            $where[] = "(a.action IN ({$marks}) OR a.action NOT IN ({$all}))";
            array_push($params, ...$actions, ...$known);
        } else {
            $where[] = "a.action IN ({$marks})";
            array_push($params, ...$actions);
        }
    }
    return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
}

// One page of entries (newest first) and the total.
function audit_rows(array $f, int $page, int $limit = AUDIT_PER_PAGE): array
{
    [$where, $params] = audit_where($f);
    $st = db()->prepare('SELECT COUNT(*)' . AUDIT_FROM . $where);
    $st->execute($params);
    $total = (int) $st->fetchColumn();
    $offset = max(0, ($page - 1) * $limit);
    $st = db()->prepare('SELECT a.id, a.action, a.details, a.ip_address, a.created_at,
                                ac.full_name AS actor_name, ac.email AS actor_email, tg.full_name AS target_name, tg.email AS target_email'
                        . AUDIT_FROM . $where . ' ORDER BY a.id DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
    $st->execute($params);
    return [$st->fetchAll(), $total];
}

// Entries per group in the current period / search, for the tab numbers.
function audit_group_counts(array $f): array
{
    [$where, $params] = audit_base_where($f);
    $st = db()->prepare('SELECT a.action, COUNT(*) AS n' . AUDIT_FROM . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' GROUP BY a.action');
    $st->execute($params);
    $counts = array_fill_keys(array_keys(AUDIT_GROUPS), 0);
    foreach ($st->fetchAll() as $r) {
        $counts['all'] += (int) $r['n'];
        $counts[audit_event((string) $r['action'])[1]] += (int) $r['n'];
    }
    return $counts;
}

// The warning cards: counts of things worth a look in the last 7 days.
function audit_watch_counts(?array $scope = null): array
{
    $out = [];
    foreach (AUDIT_WATCH as $k => [, $actions]) {
        $marks = implode(',', array_fill(0, count($actions), '?'));
        $st = db()->prepare('SELECT COUNT(*)' . AUDIT_FROM . " WHERE a.action IN ({$marks}) AND a.created_at >= CURDATE() - INTERVAL 6 DAY"
                            . ($scope ? ' AND ' . $scope[0] : ''));
        $st->execute(array_merge($actions, $scope[1] ?? []));
        $out[$k] = (int) $st->fetchColumn();
    }
    return $out;
}
