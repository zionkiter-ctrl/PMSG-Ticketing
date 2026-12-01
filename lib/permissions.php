<?php
// Roles & permissions: what Employees and the IT Support Team may do (admin/roles.php, migration 012).
//
// The IT Group Manager (role 'admin') always has every permission and cannot be restricted, so nobody can lock
// the system's managers out. For Employees and the IT Support Team (role 'agent') each permission is a box on
// the Roles & permissions page, saved in role_permissions. Until migration 012 has run, PERMISSION_DEFAULTS
// (exactly what each role could do before this page existed) is used and the page stays hidden.
//
// The role still decides WHICH tickets someone works with: an employee only ever sees their own requests,
// an agent only their own team's queue. A permission decides WHAT they may do there.
// Checked on the server (user_can(), require_permission()); pages also hide what someone may not use.

const PERMISSIONS_MIGRATION = '012_role_permissions';

// The roles on the page, in tab order. Only employee and agent are stored; admin is shown locked (all on).
const PERMISSION_ROLES = [
    'employee' => 'Employee',
    'agent'    => 'IT Support Team',
    'admin'    => 'IT Group Manager',
];
const PERMISSION_EDITABLE_ROLES = ['employee', 'agent'];

// Grid columns (the design's "Delete" column is left out: nothing is deleted, only switched off).
const PERMISSION_COLUMNS = [
    'view'    => 'View',
    'create'  => 'Create',
    'edit'    => 'Edit',
    'approve' => 'Approve',
    'assign'  => 'Assign',
    'resolve' => 'Resolve',
    'export'  => 'Export',
    'manage'  => 'Manage',
];

// Grid rows: module => [label, explanation, [column => [permission key, what the box allows, roles that get a box]]].
// The Test mailbox is not here on purpose: it holds everyone's "Forgot password?" codes, so it stays admin-only.
// A cell without an entry, or whose role is not listed, shows "—" (does not apply).
const PERMISSION_MODULES = [
    'tickets' => ['Tickets', 'Employees: their own requests. Support team: their team\'s queue and their own requests.', [
        'view'    => ['tickets.view', 'See tickets', ['employee', 'agent']],
        'create'  => ['tickets.create', 'Raise new tickets', ['employee', 'agent']],
        'edit'    => ['tickets.edit', 'Reply. Employees also cancel and reopen their own; the support team also changes status, priority and category and writes internal notes', ['employee', 'agent']],
        'resolve' => ['tickets.resolve', 'Mark tickets as resolved and close them', ['agent']],
    ]],
    'approvals' => ['Approvals', 'Requests that need approval before work starts.', [
        'view'    => ['approvals.view', 'Open Ticket Approvals and read the requests waiting for a decision', ['employee', 'agent']],
        'approve' => ['approvals.approve', 'Approve or reject requests (never their own)', ['employee', 'agent']],
    ]],
    'assign' => ['Assignments', 'Who works on a ticket.', [
        'assign' => ['assign.assign', 'Take a ticket, or assign it to someone in the team', ['agent']],
    ]],
    'transfer' => ['Move to another team', 'Send a ticket to the team that should handle it.', [
        'edit' => ['transfer.edit', 'Move tickets to another support team', ['agent']],
    ]],
    'merge' => ['Merge duplicates', 'Join reports of the same problem into one ticket.', [
        'manage' => ['merge.manage', 'Merge a duplicate ticket into another', ['agent']],
    ]],
    'escalate' => ['Escalations', 'Hand a ticket on to a specialist, the IT Group Manager or a vendor.', [
        'create' => ['escalate.create', 'Escalate tickets', ['agent']],
    ]],
    'faq' => ['Knowledge base (FAQs)', 'Answers to common questions.', [
        'view' => ['faq.view', 'Read the FAQs', ['employee', 'agent']],
    ]],
    'canned' => ['Saved replies', 'Ready-made answers for the reply box.', [
        'view'   => ['canned.view', 'Use saved replies and open the Saved Replies page', ['agent']],
        'manage' => ['canned.manage', 'Add, change and switch off their own team\'s saved replies', ['agent']],
    ]],
    'users' => ['Users', 'Accounts. Never admin accounts: only the IT Group Manager manages those.', [
        'view'   => ['users.view', 'See the list of users', ['employee', 'agent']],
        'create' => ['users.create', 'Add employee and support team accounts', ['employee', 'agent']],
        'edit'   => ['users.edit', 'Change accounts, reset passwords, switch accounts off and hand over tickets', ['employee', 'agent']],
    ]],
    'departments' => ['Departments', 'The departments people belong to.', [
        'view'   => ['departments.view', 'See the departments', ['employee', 'agent']],
        'create' => ['departments.create', 'Add departments', ['employee', 'agent']],
        'edit'   => ['departments.edit', 'Rename departments and switch them on or off', ['employee', 'agent']],
    ]],
    'categories' => ['Categories', 'What people can ask for, and which team gets it.', [
        'view'   => ['categories.view', 'See the categories', ['employee', 'agent']],
        'create' => ['categories.create', 'Add categories', ['employee', 'agent']],
        'edit'   => ['categories.edit', 'Change categories and switch them on or off', ['employee', 'agent']],
    ]],
    'sla' => ['Service levels (SLA)', 'Priority matrix and the days the office is closed.', [
        'view' => ['sla.view', 'See the service levels', ['employee', 'agent']],
        'edit' => ['sla.edit', 'Change the priority matrix and holidays', ['employee', 'agent']],
    ]],
    'reports' => ['Reports', 'How the support teams are doing. Limited to their own team (support) or department (employees).', [
        'view'   => ['reports.view', 'Open the Reports page', ['employee', 'agent']],
        'export' => ['reports.export', 'Download reports as CSV', ['employee', 'agent']],
    ]],
    'audit' => ['Audit log', 'Who did what. Limited to people in their own team (support) or department (employees).', [
        'view'   => ['audit.view', 'Open the Audit log', ['employee', 'agent']],
        'export' => ['audit.export', 'Download the audit log as CSV', ['employee', 'agent']],
    ]],
    'settings' => ['Settings', 'Due-time targets, office hours, auto-close and drafts.', [
        'view' => ['settings.view', 'See the settings', ['employee', 'agent']],
        'edit' => ['settings.edit', 'Change the settings', ['employee', 'agent']],
    ]],
    'backups' => ['Backups', 'Daily copies of the database and files.', [
        'view'   => ['backups.view', 'See the list of backups', ['employee', 'agent']],
        'create' => ['backups.create', 'Make a backup now', ['employee', 'agent']],
    ]],
];

// A box that needs another one: ticking it ticks those too, and switching those off switches it off.
// Every non-View box of a module also needs that module's View box (added by permission_requirements()).
const PERMISSION_NEEDS = [
    'tickets.resolve' => ['tickets.edit'],
    'assign.assign'   => ['tickets.edit'],
    'transfer.edit'   => ['tickets.edit'],
    'merge.manage'    => ['tickets.edit'],
    'escalate.create' => ['tickets.edit'],
    'canned.view'     => ['tickets.edit'],
];

// What each role could do before this page existed; used until migration 012 has run (it stores the same).
const PERMISSION_DEFAULTS = [
    'employee' => ['tickets.view', 'tickets.create', 'tickets.edit', 'faq.view'],
    'agent'    => ['tickets.view', 'tickets.create', 'tickets.edit', 'tickets.resolve', 'assign.assign', 'transfer.edit',
                   'merge.manage', 'escalate.create', 'faq.view', 'canned.view', 'canned.manage'],
    // Old 'it_manager' accounts (merged into admin by migration 007): their own requests and approvals, as before.
    'it_manager' => ['tickets.view', 'tickets.create', 'tickets.edit', 'faq.view', 'approvals.view', 'approvals.approve'],
];

function permissions_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        try {
            $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
            $st->execute([PERMISSIONS_MIGRATION]);
            $ok = (int) $st->fetchColumn() > 0;
        } catch (Throwable $e) {
            $ok = false;
        }
    }
    return $ok;
}

// Every permission key that has a box for $role: [key => [module, column]].
function permission_cells(string $role): array
{
    $out = [];
    foreach (PERMISSION_MODULES as $module => [, , $cols]) {
        foreach ($cols as $col => [$key, , $roles]) {
            if (in_array($role, $roles, true)) {
                $out[$key] = [$module, $col];
            }
        }
    }
    return $out;
}

// [key => [keys it needs]] for $role: the explicit list plus "everything in a module needs its View box".
function permission_requirements(string $role): array
{
    $cells = permission_cells($role);
    $needs = [];
    foreach ($cells as $key => [$module, $col]) {
        $list = PERMISSION_NEEDS[$key] ?? [];
        $view = $module . '.view';
        if ($col !== 'view' && isset($cells[$view])) {
            $list[] = $view;
        }
        $needs[$key] = array_values(array_filter(array_unique($list), fn($k) => isset($cells[$k])));
    }
    return $needs;
}

// Switch off any box whose required boxes are off (repeated until nothing changes), so a saved set never
// grants something the person cannot reach.
function permission_normalize(string $role, array $on): array
{
    $needs = permission_requirements($role);
    do {
        $changed = false;
        foreach ($on as $key => $yes) {
            if ($yes && array_filter($needs[$key] ?? [], fn($k) => empty($on[$k]))) {
                $on[$key] = false;
                $changed = true;
            }
        }
    } while ($changed);
    return $on;
}

// [role => [key => bool]] for employee, agent and it_manager. Read once per request ($reload after saving).
function role_permission_map(bool $reload = false): array
{
    static $map = null;
    if ($map !== null && !$reload) {
        return $map;
    }
    $map = [];
    foreach (['employee', 'agent', 'it_manager'] as $role) {
        $map[$role] = array_fill_keys(PERMISSION_DEFAULTS[$role], true);
    }
    if (permissions_ready()) {
        foreach (PERMISSION_EDITABLE_ROLES as $role) {
            $map[$role] = [];   // the table holds every box for these roles
        }
        foreach (db()->query('SELECT role, permission, allowed FROM role_permissions') as $r) {
            if (isset($map[$r['role']]) && in_array($r['role'], PERMISSION_EDITABLE_ROLES, true)) {
                $map[$r['role']][$r['permission']] = (int) $r['allowed'] === 1;
            }
        }
    }
    foreach (PERMISSION_EDITABLE_ROLES as $role) {
        $cells = permission_cells($role);
        $map[$role] = permission_normalize($role, array_intersect_key($map[$role], $cells) + array_fill_keys(array_keys($cells), false));
    }
    return $map;
}

// May every account with this role do $perm? (admin: always.)
function role_can(string $role, string $perm): bool
{
    if ($role === 'admin') {
        return true;
    }
    return !empty(role_permission_map()[$role][$perm]);
}

function user_can(?array $user, string $perm): bool
{
    return $user !== null && role_can((string) $user['role'], $perm);
}

// Like require_role(): signed in, (optionally) one of $roles, and allowed $perm. Otherwise 403, recorded.
function require_permission(string $perm, ?array $roles = null): array
{
    $user = require_login();
    if (($roles !== null && !in_array($user['role'], $roles, true)) || !user_can($user, $perm)) {
        audit('access_denied', null, (string) ($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(403);
        exit('You do not have permission to open this page.');
    }
    return $user;
}

// For a POST that changes something on a page the person may only view: stop with a clear message.
function deny_change(): never
{
    audit('access_denied', null, 'change refused: ' . (string) ($_SERVER['REQUEST_URI'] ?? ''));
    http_response_code(403);
    exit('You may look at this page but not change it.');
}

// Roles (stored names) whose accounts all may do $perm. Used to find who should be told about something.
function roles_with_permission(string $perm): array
{
    return array_values(array_filter(['admin', 'it_manager', 'agent', 'employee'], fn($r) => role_can($r, $perm)));
}

// Active accounts per tab: employee, agent, admin (old it_manager accounts count as admin).
function permission_role_counts(): array
{
    $out = array_fill_keys(array_keys(PERMISSION_ROLES), 0);
    foreach (db()->query("SELECT role, COUNT(*) AS n FROM users WHERE is_active = 1 GROUP BY role") as $r) {
        $tab = $r['role'] === 'it_manager' ? 'admin' : (string) $r['role'];
        if (isset($out[$tab])) {
            $out[$tab] += (int) $r['n'];
        }
    }
    return $out;
}

// Plain words for one box, e.g. "Reports: Export".
function permission_label(string $key): string
{
    foreach (PERMISSION_MODULES as [$label, , $cols]) {
        foreach ($cols as $col => [$k]) {
            if ($k === $key) {
                return $label . ': ' . PERMISSION_COLUMNS[$col];
            }
        }
    }
    return $key;
}

// Save the ticked boxes ($ticked = list of keys) for one role. Boxes whose required box is off are switched
// off too. Returns [number of boxes changed, error or null]. Every change is written to the audit log.
function permissions_save(array $actor, string $role, array $ticked): array
{
    if ($actor['role'] !== 'admin') {
        return [0, 'Only the IT Group Manager can change roles and permissions.'];
    }
    if (!in_array($role, PERMISSION_EDITABLE_ROLES, true)) {
        return [0, 'The IT Group Manager always has every permission.'];
    }
    if (!permissions_ready()) {
        return [0, 'Run database migration 012 first.'];
    }
    $cells = permission_cells($role);
    $want = array_fill_keys(array_keys($cells), false);
    foreach ($ticked as $key) {
        if (is_string($key) && isset($want[$key])) {
            $want[$key] = true;
        }
    }
    $want = permission_normalize($role, $want);
    $old = role_permission_map()[$role];

    $on = $off = [];
    foreach ($want as $key => $yes) {
        if ($yes !== !empty($old[$key])) {
            $yes ? $on[] = $key : $off[] = $key;
        }
    }
    if (!$on && !$off) {
        return [0, null];
    }
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO role_permissions (role, permission, allowed, updated_by) VALUES (?, ?, ?, ?)
                             ON DUPLICATE KEY UPDATE allowed = VALUES(allowed), updated_by = VALUES(updated_by)');
        foreach ($want as $key => $yes) {
            $st->execute([$role, $key, $yes ? 1 : 0, (int) $actor['id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    role_permission_map(true);
    $parts = [];
    if ($on) {
        $parts[] = 'allowed ' . implode(', ', array_map('permission_label', $on));
    }
    if ($off) {
        $parts[] = 'removed ' . implode(', ', array_map('permission_label', $off));
    }
    audit('permissions_changed', null, PERMISSION_ROLES[$role] . ': ' . implode('; ', $parts));
    return [count($on) + count($off), null];
}

// When and by whom a role's boxes were last changed, or null.
function permissions_last_change(string $role): ?array
{
    if (!permissions_ready()) {
        return null;
    }
    $st = db()->prepare('SELECT p.updated_at, u.full_name FROM role_permissions p LEFT JOIN users u ON u.id = p.updated_by
                         WHERE p.role = ? AND p.updated_by IS NOT NULL ORDER BY p.updated_at DESC LIMIT 1');
    $st->execute([$role]);
    return $st->fetch() ?: null;
}

// The note at the top of an admin page someone may look at but not change (Roles & permissions: View only).
function view_only_notice(string $what = 'this page'): string
{
    return '<p class="notice notice-info view-only-note" role="note">' . icon('lock', 15)
         . ' <span>View only: you can look at ' . e($what) . ' but not change it. Your IT Group Manager decides this on Roles &amp; permissions.</span></p>';
}
