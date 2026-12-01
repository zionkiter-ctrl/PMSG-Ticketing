<?php
declare(strict_types=1);

// Module 10 (2026-11-29): canned replies ("saved replies"), migration 011. Plain functions, no HTML.
// Support staff pick one in the reply box; it is inserted into the message with {name}, {ref} and {me} filled in,
// and they can change it before sending. Nothing is sent automatically.
// Who manages them: the IT Manager/Admin for every team; an agent for their own team (an agent who works every
// team, for every team). Switched off instead of deleted. Every change is in the audit log.
require_once __DIR__ . '/merge.php';   // merge_ready(): the same migration

const CANNED_TITLE_MAX = 100;
const CANNED_BODY_MAX = 5000;

function canned_ready(): bool
{
    return merge_ready();
}

// May $user add or change replies for $group ('' = every team)?
function canned_can_manage(array $user, string $group): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }
    if ($user['role'] !== 'agent' || !user_can($user, 'canned.manage')) {
        return false;
    }
    $own = user_group($user);   // null = works every team
    return $own === null || $own === $group;
}

// The teams this person may choose for a reply: ['' => 'Every team', 'ITG' => ...].
function canned_group_choices(array $user): array
{
    $out = [];
    foreach (['' => 'Every team'] + array_map(fn($l) => $l, SUPPORT_GROUPS) as $g => $label) {
        if (canned_can_manage($user, (string) $g)) {
            $out[(string) $g] = $g === '' ? $label : support_group_label((string) $g, true) . ' support';
        }
    }
    return $out;
}

// Replies for the reply box of this ticket: switched on, for its team or every team, most used first.
function canned_for_ticket(array $ticket): array
{
    if (!canned_ready()) {
        return [];
    }
    $st = db()->prepare('SELECT id, title, body FROM canned_replies
                         WHERE is_active = 1 AND (support_group IS NULL OR support_group <=> ?)
                         ORDER BY use_count DESC, title');
    $st->execute([$ticket['support_group']]);
    return $st->fetchAll();
}

// The text with {name} (requester's first name), {ref} and {me} filled in.
function canned_fill(string $body, array $ticket, array $me): string
{
    $first = trim((string) strtok((string) ($ticket['requester_name'] ?? ''), ' ')) ?: 'there';
    return strtr($body, ['{name}' => $first, '{ref}' => (string) $ticket['reference'], '{me}' => (string) $me['full_name']]);
}

// The list on the Saved replies page. $group: 'all', 'every' or a team code.
function canned_list(string $group = 'all'): array
{
    $where = match (true) {
        $group === 'every' => 'WHERE c.support_group IS NULL',
        isset(SUPPORT_GROUPS[$group]) => 'WHERE c.support_group = ?',
        default => '',
    };
    $st = db()->prepare("SELECT c.*, u.full_name AS updated_by_name FROM canned_replies c
                         LEFT JOIN users u ON u.id = COALESCE(c.updated_by, c.created_by)
                         {$where} ORDER BY c.is_active DESC, c.use_count DESC, c.title");
    $st->execute(isset(SUPPORT_GROUPS[$group]) ? [$group] : []);
    return $st->fetchAll();
}

function canned_find(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM canned_replies WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Counts per tab: all, every, ITG, ...
function canned_counts(): array
{
    $out = ['all' => 0, 'every' => 0] + array_fill_keys(array_keys(SUPPORT_GROUPS), 0);
    foreach (db()->query('SELECT support_group, COUNT(*) n FROM canned_replies GROUP BY support_group')->fetchAll() as $r) {
        $out['all'] += (int) $r['n'];
        $out[$r['support_group'] ?? 'every'] = (int) $r['n'];
    }
    return $out;
}

// Adds ($id 0) or changes a reply. Returns [error or '', field the error belongs to].
function canned_save(array $actor, int $id, string $title, string $body, string $group): array
{
    $title = clean_line($title);
    $body = trim(clean_text($body));
    if ($group !== '' && !isset(SUPPORT_GROUPS[$group])) {
        return ['Choose a team from the list.', 'group'];
    }
    if (!canned_can_manage($actor, $group)) {
        return ['You can only add replies for your own team.', 'group'];
    }
    $old = null;
    if ($id > 0) {
        $old = canned_find($id);
        if (!$old || !canned_can_manage($actor, (string) ($old['support_group'] ?? ''))) {
            return ['That reply does not exist or belongs to another team.', 'title'];
        }
    }
    if (mb_strlen($title) < 3 || mb_strlen($title) > CANNED_TITLE_MAX) {
        return ['Give it a short name of 3 to ' . CANNED_TITLE_MAX . ' characters, e.g. "Password reset done".', 'title'];
    }
    if (mb_strlen($body) < 5 || mb_strlen($body) > CANNED_BODY_MAX) {
        return ['Write the reply (5 to ' . CANNED_BODY_MAX . ' characters).', 'body'];
    }
    $st = db()->prepare('SELECT COUNT(*) FROM canned_replies WHERE title = ? AND support_group <=> ? AND id <> ?');
    $st->execute([$title, $group === '' ? null : $group, $id]);
    if ((int) $st->fetchColumn() > 0) {
        return ['There is already a reply called "' . $title . '" for this team.', 'title'];
    }
    $where = $group === '' ? 'every team' : $group;
    if ($old) {
        db()->prepare('UPDATE canned_replies SET title = ?, body = ?, support_group = ?, updated_by = ? WHERE id = ?')
            ->execute([$title, $body, $group === '' ? null : $group, (int) $actor['id'], $id]);
        audit('canned_saved', null, "Saved reply changed: {$title} ({$where})", (int) $actor['id']);
    } else {
        db()->prepare('INSERT INTO canned_replies (title, body, support_group, created_by, updated_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$title, $body, $group === '' ? null : $group, (int) $actor['id'], (int) $actor['id']]);
        audit('canned_saved', null, "Saved reply added: {$title} ({$where})", (int) $actor['id']);
    }
    return ['', ''];
}

function canned_set_active(array $actor, int $id, bool $active): string
{
    $old = canned_find($id);
    if (!$old || !canned_can_manage($actor, (string) ($old['support_group'] ?? ''))) {
        return 'That reply does not exist or belongs to another team.';
    }
    db()->prepare('UPDATE canned_replies SET is_active = ?, updated_by = ? WHERE id = ?')->execute([$active ? 1 : 0, (int) $actor['id'], $id]);
    audit('canned_saved', null, 'Saved reply ' . ($active ? 'switched on' : 'switched off') . ": {$old['title']}", (int) $actor['id']);
    return '';
}

// A reply was sent with this saved reply in it: count it (most used are listed first).
function canned_used(int $id, array $ticket): void
{
    if ($id > 0 && canned_ready()) {
        db()->prepare('UPDATE canned_replies SET use_count = use_count + 1
                       WHERE id = ? AND is_active = 1 AND (support_group IS NULL OR support_group <=> ?)')
            ->execute([$id, $ticket['support_group']]);
    }
}
