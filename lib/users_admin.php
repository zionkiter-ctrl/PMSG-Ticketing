<?php
declare(strict_types=1);

// Module 5 (2026-11-29): User management rules for the IT Manager/Admin (admin/users.php). Plain functions, no HTML.
//
// - Edit details: name, email, role, support team (agents), department (employees must have one), saved together.
// - Nobody is left holding tickets they can no longer work: deactivating someone, changing an agent / admin to
//   employee, or moving an agent to another team is refused while they still hold tickets that change would strand.
//   "Hand over" first moves those tickets to someone else who works that ticket's team, or back to the team queue.
// - The IT Manager/Admin cannot change their own role or deactivate themselves (another one has to).
// - Every change is written to the audit log with the same actions as before (role_changed, team_changed,
//   department_changed) plus user_updated (name / email) and tickets_handed_over.

const USER_ROLES = ['employee', 'agent', 'admin'];
// Tickets still in someone's hands: being worked on, or resolved and waiting for the requester to confirm
// (a reopen notifies the assignee).
const HELD_STATUSES = ['new', 'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor',
                       'on_hold', 'escalated', 'reopened', 'resolved'];

function admin_find_user(int $id): ?array
{
    $st = db()->prepare('SELECT id, full_name, email, role, support_group, department_id, is_active, must_change_password'
                        . (away_ready() ? ', away_until' : '') . ' FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Tickets assigned to this person that are still in their hands, as [id, reference, support_group, status, ...].
function admin_held_tickets(int $userId): array
{
    $marks = implode(',', array_fill(0, count(HELD_STATUSES), '?'));
    $st = db()->prepare("SELECT t.*, a.full_name AS assignee_name FROM tickets t JOIN users a ON a.id = t.assignee_id
                         WHERE t.assignee_id = ? AND t.status IN ({$marks}) ORDER BY t.id");
    $st->execute(array_merge([$userId], HELD_STATUSES));
    return $st->fetchAll();
}

// How many tickets each person holds, keyed by user id (one query for the whole list).
function admin_held_counts(): array
{
    $marks = implode(',', array_fill(0, count(HELD_STATUSES), '?'));
    $st = db()->prepare("SELECT assignee_id, COUNT(*) AS n FROM tickets WHERE assignee_id IS NOT NULL AND status IN ({$marks})
                         GROUP BY assignee_id");
    $st->execute(HELD_STATUSES);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int) $r['assignee_id']] = (int) $r['n'];
    }
    return $out;
}

// Could this person (as they would be after a change) still work this ticket?
function admin_can_hold(string $role, ?string $team, array $ticket): bool
{
    if ($role === 'admin') {
        return true;
    }
    return $role === 'agent' && ($team === null || $ticket['support_group'] === null || $team === $ticket['support_group']);
}

// The list, filtered. $f: show (all|employee|agent|admin|pending|inactive), unit (team / department code), q.
function admin_user_rows(array $f): array
{
    $where = [];
    $params = [];
    switch ($f['show'] ?? 'all') {
        case 'employee': case 'agent': case 'admin':
            $where[] = 'u.role = ? AND u.is_active = 1';
            $params[] = $f['show'];
            break;
        case 'pending':
            $where[] = 'u.must_change_password = 1 AND u.is_active = 1';
            break;
        case 'inactive':
            $where[] = 'u.is_active = 0';
            break;
    }
    if (($f['unit'] ?? '') !== '') {
        $where[] = '(u.support_group = ? OR d.code = ?)';
        $params[] = $f['unit'];
        $params[] = $f['unit'];
    }
    if (($f['q'] ?? '') !== '') {
        $where[] = '(u.full_name LIKE ? OR u.email LIKE ?)';
        $params[] = like_pattern($f['q']);
        $params[] = like_pattern($f['q']);
    }
    $st = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.support_group, u.department_id, u.is_active, u.must_change_password,
                u.last_login_at, d.code AS department_code, d.name AS department_name' . (away_ready() ? ', u.away_until' : '') . '
         FROM users u LEFT JOIN departments d ON d.id = u.department_id'
        . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY u.is_active DESC, u.full_name'
    );
    $st->execute($params);
    return $st->fetchAll();
}

function admin_user_counts(): array
{
    $r = db()->query("SELECT COUNT(*) AS all_users,
                             COALESCE(SUM(role = 'employee' AND is_active = 1), 0) AS employee,
                             COALESCE(SUM(role = 'agent' AND is_active = 1), 0) AS agent,
                             COALESCE(SUM(role = 'admin' AND is_active = 1), 0) AS admin,
                             COALESCE(SUM(must_change_password = 1 AND is_active = 1), 0) AS pending,
                             COALESCE(SUM(is_active = 0), 0) AS inactive
                      FROM users")->fetch();
    return ['all' => (int) $r['all_users'], 'employee' => (int) $r['employee'], 'agent' => (int) $r['agent'],
            'admin' => (int) $r['admin'], 'pending' => (int) $r['pending'], 'inactive' => (int) $r['inactive']];
}

// Roles & permissions: someone given "Users" who is not an IT Manager/Admin may never touch an admin account or
// make anyone an admin (otherwise they could promote themselves).
const ADMIN_ONLY_NOTE = 'Only the IT Manager/Admin can change IT Manager/Admin accounts.';

function admin_may_manage(array $actor, array $target): bool
{
    return $actor['role'] === 'admin' || !in_array($target['role'], ['admin', 'it_manager'], true);
}

// The roles this person may give an account.
function admin_role_choices(array $actor): array
{
    return $actor['role'] === 'admin' ? USER_ROLES : array_values(array_diff(USER_ROLES, ['admin', 'it_manager']));
}

// Edit details. $departments: the departments that can be chosen (id => row with code). Returns null or a message.
function admin_update_user(array $actor, int $id, array $in, array $departments): ?string
{
    $u = admin_find_user($id);
    if (!$u) {
        return 'That person no longer exists.';
    }
    if (!admin_may_manage($actor, $u)) {
        return ADMIN_ONLY_NOTE;
    }
    $isSelf = (int) $u['id'] === (int) $actor['id'];
    $text = static fn(string $k): string => is_string($in[$k] ?? null) ? $in[$k] : '';   // never arrays
    $name = trim((string) preg_replace('/\s+/u', ' ', $text('full_name')));
    $email = strtolower(trim($text('email')));
    $role = $text('role') !== '' ? $text('role') : (string) $u['role'];
    $team = isset(SUPPORT_GROUPS[$text('support_group')]) ? $text('support_group') : null;
    $current = $u['department_id'] === null ? null : (int) $u['department_id'];
    $deptId = (int) $text('department_id');
    // A department that can no longer be chosen (switched off, no code) stays as it is unless another is picked.
    $deptId = isset($departments[$deptId]) ? $deptId : ($current !== null && $deptId === $current ? $current : null);

    if ($name === '' || mb_strlen($name) > 120) {
        return 'Enter the person\'s full name (up to 120 characters).';
    }
    if (!valid_company_email($email)) {
        return 'Use an email ending in @' . cfg('company_domain') . '.';
    }
    if (!in_array($role, USER_ROLES, true)) {
        return 'Choose a valid role.';
    }
    if ($role !== $u['role'] && !in_array($role, admin_role_choices($actor), true)) {
        return ADMIN_ONLY_NOTE;
    }
    if ($isSelf && $role !== $u['role']) {
        return 'You cannot change your own role. Ask another IT Manager/Admin to do it.';
    }
    if ($role === 'employee' && ($deptId === null || !isset($departments[$deptId]) && $deptId !== $current)) {
        return 'Employees must belong to a department.';
    }
    if ($role !== 'agent') {
        $team = null;   // the support team only applies to agents
    }
    $st = db()->prepare('SELECT 1 FROM users WHERE email = ? AND id <> ?');
    $st->execute([$email, $id]);
    if ($st->fetchColumn()) {
        return 'Another account already uses that email.';
    }
    // Would the change strand tickets this person holds?
    if ($role !== $u['role'] || $team !== $u['support_group']) {
        $stranded = array_filter(admin_held_tickets($id), fn($t) => !admin_can_hold($role, $team, $t));
        if ($stranded) {
            $n = count($stranded);
            return "{$u['full_name']} still has {$n} open ticket" . ($n === 1 ? '' : 's') . ' they could no longer work after this change. '
                 . 'Hand them over first (⋯ → Hand over tickets).';
        }
    }

    $oldDept = $departments[(int) $u['department_id']]['code'] ?? ($u['department_id'] ? 'other' : 'none');
    db()->prepare('UPDATE users SET full_name = ?, email = ?, role = ?, support_group = ?, department_id = ? WHERE id = ?')
        ->execute([$name, $email, $role, $team, $deptId, $id]);
    $changes = [];
    if ($name !== $u['full_name']) {
        $changes[] = "name \"{$u['full_name']}\" -> \"{$name}\"";
    }
    if ($email !== $u['email']) {
        $changes[] = "email {$u['email']} -> {$email}";
        cancel_reset_codes($id);   // an emailed reset code went to the old address
        db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$u['email']]);
        db()->prepare('UPDATE users SET session_version = session_version + 1 WHERE id = ?')->execute([$id]);   // sign in again, with the new email
    }
    if ($changes) {
        audit('user_updated', $id, implode('; ', $changes));
    }
    if ($role !== $u['role']) {
        audit('role_changed', $id, "{$u['role']} -> {$role}");
    }
    if ($team !== $u['support_group']) {
        audit('team_changed', $id, ($u['support_group'] ?? 'all') . ' -> ' . ($team ?? 'all'));
    }
    if ($deptId !== ($u['department_id'] === null ? null : (int) $u['department_id'])) {
        audit('department_changed', $id, $oldDept . ' -> ' . ($deptId ? $departments[$deptId]['code'] : 'none'));
    }
    return null;
}

// Moves every ticket this person holds to $toId (staff who works that ticket's team) or, with $toId 0, back to the
// team queue: unassigned and New (a resolved ticket stays resolved; its reopen then tells the whole team).
// A ticket the chosen person cannot work goes to the queue too.
// Same history lines, notifications and audit as assigning on the ticket page. Returns [moved to person, to queue]
// or a message.
function admin_hand_over(array $actor, int $fromId, int $toId): array|string
{
    $from = admin_find_user($fromId);
    if (!$from) {
        return 'That person no longer exists.';
    }
    if (!admin_may_manage($actor, $from)) {
        return ADMIN_ONLY_NOTE;
    }
    $to = $toId ? admin_find_user($toId) : null;
    if ($toId && (!$to || (int) $to['is_active'] !== 1 || !in_array($to['role'], STAFF_ROLES, true) || $toId === $fromId)) {
        return 'Choose an active support team member or IT Manager/Admin to hand the tickets to.';
    }
    $tickets = admin_held_tickets($fromId);
    if (!$tickets) {
        return 'There are no open tickets to hand over.';
    }
    $toPerson = 0;
    $toQueue = 0;
    $error = ticket_transaction(function () use ($actor, $from, $to, $tickets, &$toPerson, &$toQueue): ?string {
        foreach ($tickets as $t) {
            $tid = (int) $t['id'];
            $target = $to && find_staff((int) $to['id'], $t['support_group']) ? $to : null;
            $status = (string) $t['status'];
            if ($target === null && $status !== 'new' && $status !== 'resolved') {
                // Back to the queue as New: nobody owns it, so it must not stay In progress / Waiting / ...
                // write_status() also ends an SLA pause, writes the history line and the audit entry.
                if (!write_status($t, 'new', (int) $actor['id'], null)) {
                    return TICKET_CONFLICT;
                }
            } else {
                // A resolved ticket may wait unassigned: a reopen then tells the whole team.
                $st = db()->prepare('UPDATE tickets SET assignee_id = ? WHERE id = ? AND assignee_id = ? AND status = ?');
                $st->execute([$target ? (int) $target['id'] : null, $tid, (int) $from['id'], $status]);
                if ($st->rowCount() !== 1) {
                    return TICKET_CONFLICT;
                }
            }
            add_event($tid, (int) $actor['id'], 'assigned', $from['full_name'], $target ? $target['full_name'] : null);
            audit('ticket_assigned', $target ? (int) $target['id'] : null,
                  "{$t['reference']}: {$from['full_name']} -> " . ($target ? $target['full_name'] : 'nobody') . ' (hand-over)', (int) $actor['id']);
            if ($target) {
                notify_assigned($t, (int) $target['id'], (string) $target['full_name'], (int) $actor['id']);
                $toPerson++;
            } else {
                $toQueue++;
            }
        }
        audit('tickets_handed_over', (int) $from['id'], "{$toPerson} to " . ($to ? $to['email'] : 'nobody') . ", {$toQueue} back to the team queue");
        return null;
    });
    return $error ?? [$toPerson, $toQueue];
}

// Deactivate / reactivate. Deactivating signs them out everywhere and needs their tickets handed over first.
function admin_set_user_active(array $actor, int $id, bool $active): ?string
{
    $u = admin_find_user($id);
    if (!$u) {
        return 'That person no longer exists.';
    }
    if ((int) $u['id'] === (int) $actor['id']) {
        return 'You cannot deactivate your own account.';
    }
    if (!admin_may_manage($actor, $u)) {
        return ADMIN_ONLY_NOTE;
    }
    if (!$active) {
        $n = count(admin_held_tickets($id));
        if ($n > 0) {
            return "{$u['full_name']} still has {$n} open ticket" . ($n === 1 ? '' : 's') . '. Hand them over first (⋯ → Hand over tickets).';
        }
    }
    db()->prepare('UPDATE users SET is_active = ?, session_version = session_version + ? WHERE id = ?')
        ->execute([$active ? 1 : 0, $active ? 0 : 1, $id]);
    audit($active ? 'user_reactivated' : 'user_deactivated', $id);
    return null;
}
