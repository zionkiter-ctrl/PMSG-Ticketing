<?php
declare(strict_types=1);

// Agent expertise and auto-assign (migration 015, 2026-12-02). Each support agent can be the specialist for some
// main ticket categories (User Management > Edit details > Expertise). A ticket in one of those categories goes
// straight to a specialist instead of waiting in the team queue:
//   - when it is raised (no approval needed), when it is approved, or when it is moved to the specialist's team;
//   - several specialists for the category: the one with the fewest open tickets (then the earliest account);
//   - only active agents of the ticket's team (or all teams), never the person who raised it;
//   - nobody suitable: the ticket stays in the team queue (Available Tickets), exactly as before.
// Plain functions, no HTML.

const EXPERTISE_MIGRATION = '015_agent_expertise';

// True once migration 015 has run.
function expertise_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute([EXPERTISE_MIGRATION]);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

// The main categories that can be someone's expertise, as team => request type => [id => name].
// Active main categories (no parent) of a support team, in catalog order.
function expertise_choices(): array
{
    $out = [];
    $rows = db()->query("SELECT id, name, support_group, request_type FROM categories
                         WHERE parent_id IS NULL AND is_active = 1 AND support_group IS NOT NULL
                         ORDER BY FIELD(support_group, 'ITG', 'CCG', 'TSG', 'IMS'),
                                  FIELD(request_type, 'incident', 'service', 'access'), sort_order, name")->fetchAll();
    foreach ($rows as $r) {
        $out[(string) $r['support_group']][(string) ($r['request_type'] ?? '')][(int) $r['id']] = (string) $r['name'];
    }
    return $out;
}

// The category ids one person is the specialist for.
function user_expertise(int $userId): array
{
    $st = db()->prepare('SELECT category_id FROM agent_expertise WHERE user_id = ? ORDER BY category_id');
    $st->execute([$userId]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

// Everyone's expertise for a list of people: user id => [category name, ...] (for User Management).
function expertise_names(array $userIds): array
{
    $userIds = array_values(array_unique(array_map('intval', $userIds)));
    if (!$userIds) {
        return [];
    }
    $marks = implode(',', array_fill(0, count($userIds), '?'));
    $st = db()->prepare("SELECT x.user_id, c.name, c.request_type FROM agent_expertise x JOIN categories c ON c.id = x.category_id
                         WHERE x.user_id IN ({$marks}) ORDER BY FIELD(c.request_type, 'incident', 'service', 'access'), c.sort_order, c.name");
    $st->execute($userIds);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        // "Hardware" is both an Access and a Service category: say which (incident names already say "Incident").
        $type = (string) ($r['request_type'] ?? '');
        $out[(int) $r['user_id']][] = (string) $r['name'] . (in_array($type, ['access', 'service'], true) ? ' (' . ucfirst($type) . ')' : '');
    }
    return $out;
}

// Replaces someone's expertise. Only main categories of their team (all teams: any) are kept; a person who is not
// an agent has none. Recorded in the audit log when it changed.
function save_user_expertise(array $actor, int $userId, string $role, ?string $team, array $categoryIds): void
{
    $allowed = [];
    if ($role === 'agent') {
        foreach (expertise_choices() as $group => $types) {
            if ($team === null || $team === $group) {
                foreach ($types as $cats) {
                    $allowed += $cats;
                }
            }
        }
    }
    $want = [];
    foreach ($categoryIds as $id) {
        $id = (int) $id;
        if (isset($allowed[$id])) {
            $want[$id] = $id;
        }
    }
    $have = user_expertise($userId);
    // Categories switched off on the Categories page are not in the list, so they are kept as they were.
    foreach ($have as $id) {
        if ($role === 'agent' && !isset($allowed[$id]) && expertise_category_kept($id, $team)) {
            $want[$id] = $id;
        }
    }
    ksort($want);
    if (array_values($want) === $have) {
        return;
    }
    db()->prepare('DELETE FROM agent_expertise WHERE user_id = ?')->execute([$userId]);
    if ($want) {
        $st = db()->prepare('INSERT INTO agent_expertise (user_id, category_id) VALUES (?, ?)');
        foreach ($want as $id) {
            $st->execute([$userId, $id]);
        }
    }
    $names = $want ? implode(', ', array_map(fn(int $id): string => $allowed[$id] ?? ('#' . $id), $want)) : 'none';
    audit('user_updated', $userId, mb_substr('expertise: ' . $names, 0, 500), (int) $actor['id']);
}

// A switched-off main category stays someone's expertise while it still belongs to their team.
function expertise_category_kept(int $categoryId, ?string $team): bool
{
    $st = db()->prepare('SELECT support_group FROM categories WHERE id = ? AND parent_id IS NULL AND is_active = 0');
    $st->execute([$categoryId]);
    $group = $st->fetchColumn();
    return $group !== false && ($team === null || $team === $group);
}

// ---- Away until (migration 016): the last day an agent is away; auto-assign skips them until it has passed ----

const AWAY_MIGRATION = '016_agent_away';
const AWAY_MAX_DAYS = 366;

function away_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute([AWAY_MIGRATION]);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

// True while the person is away (their "away until" day is today or later).
function is_away(array $user): bool
{
    return !empty($user['away_until']) && (string) $user['away_until'] >= date('Y-m-d');
}

// "Away until Dec 10" (this year) or "Away until Jan 5, 2027".
function away_label(string $date): string
{
    $d = new DateTimeImmutable($date);
    return 'Away until ' . $d->format($d->format('Y') === date('Y') ? 'M j' : 'M j, Y');
}

// What is wrong with a typed "away until" date ('' = available), or null.
function away_date_error(string $date): ?string
{
    $date = trim($date);
    if ($date === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        return 'Away until: choose a date, or leave it empty when they are available.';
    }
    if ($date < date('Y-m-d')) {
        return 'Away until: choose today or a later day (it is the last day they are away).';
    }
    if ($d > new DateTimeImmutable('+' . AWAY_MAX_DAYS . ' days')) {
        return 'Away until: at most one year ahead.';
    }
    return null;
}

// Sets or clears (empty) someone's "away until" date. Returns null or a message. Only agents can be away.
function save_user_away(array $actor, int $userId, string $role, string $date): ?string
{
    if (!away_ready()) {
        return null;
    }
    $date = trim($date);
    $value = null;
    if ($role === 'agent' && $date !== '') {
        if (($bad = away_date_error($date)) !== null) {
            return $bad;
        }
        $value = $date;
    }
    $st = db()->prepare('SELECT away_until FROM users WHERE id = ?');
    $st->execute([$userId]);
    $was = $st->fetchColumn() ?: null;
    if ($was === $value) {
        return null;
    }
    db()->prepare('UPDATE users SET away_until = ? WHERE id = ?')->execute([$value, $userId]);
    audit('user_updated', $userId, $value ? 'away until ' . $value : 'back (no longer away)', (int) $actor['id']);
    return null;
}

// The specialist who should get this ticket, or null. $ticket: id, category_id, support_group, requester_id.
function expertise_pick(array $ticket): ?array
{
    $notAway = away_ready() ? ' AND (u.away_until IS NULL OR u.away_until < CURDATE())' : '';
    $st = db()->prepare(
        'SELECT u.id, u.full_name, c.name AS category_name,
                (SELECT COUNT(*) FROM tickets o WHERE o.assignee_id = u.id AND o.status IN (' . sql_in(ACTIVE_STATUSES) . ')) AS open_count
         FROM agent_expertise x
         JOIN users u ON u.id = x.user_id
         JOIN categories c ON c.id = x.category_id
         WHERE x.category_id IN (?, (SELECT COALESCE(parent_id, 0) FROM categories WHERE id = ?))
           AND u.is_active = 1 AND u.role = \'agent\' AND (u.support_group IS NULL OR u.support_group = ?)
           AND u.id <> ?' . $notAway . '
         ORDER BY open_count, u.id
         LIMIT 1'
    );
    $catId = (int) $ticket['category_id'];
    $st->execute([$catId, $catId, (string) $ticket['support_group'], (int) $ticket['requester_id']]);
    return $st->fetch() ?: null;
}

// Gives a New, unassigned ticket to its specialist. Runs inside the caller's transaction (raising, approving or
// moving a ticket). Returns the specialist's name, or null when the ticket stays in the team queue.
// Timeline: "Assigned automatically to <name>"; the specialist and the requester are notified ($notify false: the
// caller does it, e.g. raising a ticket tells the requester "sent" first). $assignee receives [id, full_name].
function auto_assign_ticket(int $ticketId, bool $notify = true, ?array &$assignee = null): ?string
{
    if (!expertise_ready()) {
        return null;
    }
    $st = db()->prepare('SELECT id, reference, subject, category_id, support_group, requester_id, status, assignee_id
                         FROM tickets WHERE id = ?');
    $st->execute([$ticketId]);
    $t = $st->fetch();
    if (!$t || $t['status'] !== 'new' || $t['assignee_id'] !== null || $t['support_group'] === null) {
        return null;
    }
    $who = expertise_pick($t);
    if (!$who) {
        return null;
    }
    $to = process_ready() ? 'assigned' : 'open';
    $up = db()->prepare("UPDATE tickets SET assignee_id = ?, status = ? WHERE id = ? AND status = 'new' AND assignee_id IS NULL");
    $up->execute([(int) $who['id'], $to, $ticketId]);
    if ($up->rowCount() !== 1) {
        return null;
    }
    $name = (string) $who['full_name'];
    add_event($ticketId, null, 'assigned', null, $name);
    add_event($ticketId, null, 'status_changed', 'new', $to);
    audit('ticket_assigned', (int) $who['id'], "{$t['reference']}: nobody -> {$name} (automatic, expertise: {$who['category_name']})");
    $assignee = ['id' => (int) $who['id'], 'full_name' => $name];
    if ($notify) {
        notify_assigned($t, (int) $who['id'], $name, 0);
    }
    return $name;
}
