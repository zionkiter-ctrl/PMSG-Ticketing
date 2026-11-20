<?php
declare(strict_types=1);

// Ticket rules shared by every ticket page: permissions, workflow, assignment, timeline, lists.
// Plain functions, no HTML (that lives in includes/ticket_ui.php).
// Functions that change a ticket return null on success or a message for the user.

require_once __DIR__ . '/uploads.php';

const TICKET_STATUSES   = ['new', 'open', 'in_progress', 'waiting', 'resolved', 'closed', 'cancelled'];
const ACTIVE_STATUSES   = ['new', 'open', 'in_progress', 'waiting'];
const FINAL_STATUSES    = ['closed', 'cancelled'];
const TICKET_PRIORITIES = ['critical', 'high', 'medium', 'low'];   // most urgent first
const STAFF_ROLES       = ['agent', 'admin'];

// Where IT staff may move a ticket from each status (PLAN.md §3).
// Closing is a separate, confirmed action from Resolved; cancelling is the requester's only.
const STAFF_TRANSITIONS = [
    'new'         => ['open', 'in_progress', 'waiting', 'resolved'],
    'open'        => ['in_progress', 'waiting', 'resolved'],
    'in_progress' => ['open', 'waiting', 'resolved'],
    'waiting'     => ['in_progress', 'resolved'],
    'resolved'    => ['in_progress', 'closed'],
    'closed'      => [],
    'cancelled'   => [],
];

const TICKET_CONFLICT = 'Someone else changed this ticket a moment ago. Check the latest details and try again.';
const SUBJECT_MAX = 150;
const TEXT_MAX    = 10000;

// ---------- Labels (plain words, RULES.md §5.2) ----------

function status_label(string $status, bool $forRequester = false): string
{
    return match ($status) {
        'new'         => 'New',
        'open'        => 'Open',
        'in_progress' => 'In progress',
        'waiting'     => $forRequester ? 'Waiting on you' : 'Waiting on requester',
        'resolved'    => 'Resolved',
        'closed'      => 'Closed',
        'cancelled'   => 'Cancelled',
        default       => ucfirst($status),
    };
}

function priority_label(string $priority): string
{
    return ucfirst($priority);
}

function priority_help(string $priority): string
{
    return match ($priority) {
        'critical' => 'The whole office or a key system is down.',
        'high'     => 'I cannot do my work.',
        'medium'   => 'Something is broken or slow, but I can still work.',
        'low'      => 'A request or a question.',
        default    => '',
    };
}

function category_display(?string $name, ?string $parentName): string
{
    return $parentName ? $parentName . ' › ' . $name : (string) $name;
}

// ---------- Permissions (the ONE place these are decided, RULES.md §4.3) ----------

function is_staff(array $user): bool
{
    return in_array($user['role'], STAFF_ROLES, true);
}

function is_requester(array $user, array $ticket): bool
{
    return (int) $ticket['requester_id'] === (int) $user['id'];
}

function can_view_ticket(array $user, array $ticket): bool
{
    return is_staff($user) || is_requester($user, $ticket);
}

// Assign, change status/priority/category, write internal notes.
function can_edit_ticket(array $user, array $ticket): bool
{
    return is_staff($user) && !in_array($ticket['status'], FINAL_STATUSES, true);
}

function can_reply(array $user, array $ticket): bool
{
    if (!can_view_ticket($user, $ticket) || in_array($ticket['status'], FINAL_STATUSES, true)) {
        return false;
    }
    // A requester answers a resolved ticket by reopening it (see reopen_ticket()).
    return is_staff($user) || $ticket['status'] !== 'resolved';
}

function can_cancel_ticket(array $user, array $ticket): bool
{
    return is_requester($user, $ticket) && $ticket['status'] === 'new';
}

function can_reopen_ticket(array $user, array $ticket): bool
{
    return is_requester($user, $ticket) && $ticket['status'] === 'resolved';
}

// ---------- Lookups ----------

function valid_reference_format(string $ref): bool
{
    return (bool) preg_match('/^[A-Z]{2,10}-\d{4}-\d{6,10}$/', $ref);
}

function find_ticket(string $ref): ?array
{
    if (!valid_reference_format($ref)) {
        return null;
    }
    $st = db()->prepare(
        'SELECT t.*, r.full_name AS requester_name, r.email AS requester_email,
                a.full_name AS assignee_name, c.name AS category_name, pc.name AS parent_category_name,
                d.name AS department_name
         FROM tickets t
         JOIN users r            ON r.id = t.requester_id
         LEFT JOIN users a       ON a.id = t.assignee_id
         JOIN categories c       ON c.id = t.category_id
         LEFT JOIN categories pc ON pc.id = c.parent_id
         LEFT JOIN departments d ON d.id = t.department_id
         WHERE t.reference = ?'
    );
    $st->execute([$ref]);
    return $st->fetch() ?: null;
}

function staff_members(): array
{
    return db()->query(
        "SELECT id, full_name, role FROM users WHERE is_active = 1 AND role IN ('agent','admin') ORDER BY full_name"
    )->fetchAll();
}

function find_staff(int $id): ?array
{
    $st = db()->prepare("SELECT id, full_name FROM users WHERE id = ? AND is_active = 1 AND role IN ('agent','admin')");
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

// Active categories as [{id, name, children: [{id, name}, ...]}, ...]. Parents with children are group headings only.
function category_groups(): array
{
    $rows = db()->query(
        'SELECT id, name, parent_id FROM categories WHERE is_active = 1 ORDER BY sort_order, name'
    )->fetchAll();
    $groups = [];
    foreach ($rows as $r) {
        if ($r['parent_id'] === null) {
            $groups[(int) $r['id']] = ['id' => (int) $r['id'], 'name' => $r['name'], 'children' => []];
        }
    }
    foreach ($rows as $r) {
        if ($r['parent_id'] !== null && isset($groups[(int) $r['parent_id']])) {
            $groups[(int) $r['parent_id']]['children'][] = ['id' => (int) $r['id'], 'name' => $r['name']];
        }
    }
    return array_values($groups);
}

// A category a ticket may be filed under: active, and not a heading that has sub-categories.
function find_selectable_category(int $id): ?array
{
    $st = db()->prepare(
        'SELECT c.id, c.name, p.name AS parent_name,
                (SELECT COUNT(*) FROM categories k WHERE k.parent_id = c.id AND k.is_active = 1) AS kids
         FROM categories c LEFT JOIN categories p ON p.id = c.parent_id
         WHERE c.id = ? AND c.is_active = 1'
    );
    $st->execute([$id]);
    $row = $st->fetch();
    return ($row && (int) $row['kids'] === 0) ? $row : null;
}

function active_departments(): array
{
    return db()->query('SELECT id, name FROM departments WHERE is_active = 1 ORDER BY name')->fetchAll();
}

function department_is_active(int $id): bool
{
    $st = db()->prepare('SELECT 1 FROM departments WHERE id = ? AND is_active = 1');
    $st->execute([$id]);
    return (bool) $st->fetchColumn();
}

// ---------- Validation ----------

function clean_text(string $text): string
{
    // Normalise line endings, strip control characters (keep tab/newline), trim.
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    $text = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text);
    return trim($text);
}

function clean_line(string $text): string
{
    return trim((string) preg_replace('/\s+/u', ' ', clean_text($text)));
}

// Returns an error message for the new-ticket form, or null if it is valid.
function new_ticket_problem(array $form): ?string
{
    $len = mb_strlen($form['subject']);
    if ($len < 5 || $len > SUBJECT_MAX) {
        return 'Give the ticket a short subject between 5 and ' . SUBJECT_MAX . ' characters, e.g. "Printer on 2nd floor is jammed".';
    }
    if (!find_selectable_category($form['category_id'])) {
        return 'Choose the category that best matches the problem.';
    }
    if (!in_array($form['priority'], TICKET_PRIORITIES, true)) {
        return 'Choose how urgent this is.';
    }
    if ($form['department_id'] !== 0 && !department_is_active($form['department_id'])) {
        return 'Choose your department from the list, or leave it blank.';
    }
    $len = mb_strlen($form['description']);
    if ($len < 10 || $len > TEXT_MAX) {
        return 'Describe the problem in 10 to ' . TEXT_MAX . ' characters: what happened, when, and any error message.';
    }
    return null;
}

function comment_problem(string $body): ?string
{
    if ($body === '') {
        return 'Write a message before sending.';
    }
    if (mb_strlen($body) > TEXT_MAX) {
        return 'Your message is too long. Keep it under ' . TEXT_MAX . ' characters, or attach a text file.';
    }
    return null;
}

// ---------- Writes ----------

function sla_minutes(string $priority): array
{
    $t = cfg('sla_targets')[$priority] ?? ['response' => 240, 'resolution' => 4320];
    return [(int) $t['response'], (int) $t['resolution']];
}

// Runs $fn inside a transaction. $fn returns null (commit) or an error message (roll back).
// $fn receives an array (by reference) to record files it saved, which are deleted again on failure.
function ticket_transaction(callable $fn): ?string
{
    $pdo = db();
    $moved = [];
    $pdo->beginTransaction();
    try {
        $error = $fn($moved);
        if ($error === null) {
            $pdo->commit();
            return null;
        }
        $pdo->rollBack();
    } catch (Throwable $e) {
        $pdo->rollBack();
        discard_files($moved);
        throw $e;
    }
    discard_files($moved);
    return $error;
}

function add_event(int $ticketId, ?int $actorId, string $event, ?string $old = null, ?string $new = null): void
{
    db()->prepare('INSERT INTO ticket_events (ticket_id, actor_id, event, old_value, new_value) VALUES (?, ?, ?, ?, ?)')
        ->execute([$ticketId, $actorId, $event,
                   $old !== null ? mb_substr($old, 0, 150) : null,
                   $new !== null ? mb_substr($new, 0, 150) : null]);
}

// Creates the ticket with its first timeline event and attachments. Returns the new reference.
function create_ticket(array $user, array $form, array $files): string
{
    $reference = '';
    ticket_transaction(function (array &$moved) use ($user, $form, $files, &$reference): ?string {
        [$respond, $resolve] = sla_minutes($form['priority']);
        db()->prepare(
            "INSERT INTO tickets (requester_id, category_id, department_id, subject, description, priority, status,
                                  due_response_at, due_resolution_at)
             VALUES (?, ?, ?, ?, ?, ?, 'new', NOW() + INTERVAL {$respond} MINUTE, NOW() + INTERVAL {$resolve} MINUTE)"
        )->execute([(int) $user['id'], $form['category_id'], $form['department_id'] ?: null,
                    $form['subject'], $form['description'], $form['priority']]);
        $id = (int) db()->lastInsertId();

        db()->prepare("UPDATE tickets SET reference = CONCAT(?, '-', YEAR(created_at), '-', LPAD(id, 6, '0')) WHERE id = ?")
            ->execute([(string) cfg('ticket_prefix'), $id]);
        $st = db()->prepare('SELECT reference FROM tickets WHERE id = ?');
        $st->execute([$id]);
        $reference = (string) $st->fetchColumn();

        add_event($id, (int) $user['id'], 'created');
        store_uploads($files, $id, null, (int) $user['id'], $moved);
        audit('ticket_created', null, $reference . ' (' . $form['priority'] . ')');
        return null;
    });
    return $reference;
}

// Status change + timeline + audit. Caller checks the transition and runs the transaction.
// Returns false if the ticket changed since it was loaded.
function write_status(array $ticket, string $to, int $actorId, ?int $assigneeId): bool
{
    $from = (string) $ticket['status'];
    $set = 'status = ?, assignee_id = ?';
    if ($to === 'resolved') {
        $set .= ', resolved_at = NOW()';
    } elseif ($from === 'resolved') {
        $set .= ', resolved_at = NULL';
    }
    if (in_array($to, FINAL_STATUSES, true)) {
        $set .= ', closed_at = NOW()';
    }
    $st = db()->prepare("UPDATE tickets SET {$set} WHERE id = ? AND status = ?");
    $st->execute([$to, $assigneeId, (int) $ticket['id'], $from]);
    if ($st->rowCount() !== 1) {
        return false;
    }
    add_event((int) $ticket['id'], $actorId, 'status_changed', $from, $to);
    audit('ticket_status', null, "{$ticket['reference']}: {$from} -> {$to}", $actorId);
    return true;
}

// IT staff moves a ticket along the workflow. An unassigned ticket is assigned to whoever moves it.
function change_status(array $actor, array $ticket, string $to): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    $from = (string) $ticket['status'];
    if (!in_array($to, STAFF_TRANSITIONS[$from] ?? [], true)) {
        return 'A ticket that is ' . status_label($from) . ' cannot be moved to ' . status_label($to) . '.';
    }
    return ticket_transaction(function () use ($actor, $ticket, $to): ?string {
        $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : (int) $actor['id'];
        if (!write_status($ticket, $to, (int) $actor['id'], $assignee)) {
            return TICKET_CONFLICT;
        }
        if ($ticket['assignee_id'] === null) {
            add_event((int) $ticket['id'], (int) $actor['id'], 'assigned', null, $actor['full_name']);
            audit('ticket_assigned', (int) $actor['id'], "{$ticket['reference']}: nobody -> {$actor['full_name']}");
        }
        return null;
    });
}

// $assigneeId null = unassign. New tickets become Open when assigned; Open goes back to New when unassigned.
function assign_ticket(array $actor, array $ticket, ?int $assigneeId): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    $current = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null;
    if ($current === $assigneeId) {
        return $assigneeId === null ? 'The ticket is already unassigned.' : $ticket['assignee_name'] . ' is already assigned.';
    }
    $assignee = null;
    if ($assigneeId !== null) {
        $assignee = find_staff($assigneeId);
        if (!$assignee) {
            return 'Choose an active IT support member.';
        }
    }
    $from = (string) $ticket['status'];
    $to = $from;
    if ($assigneeId !== null && $from === 'new') {
        $to = 'open';
    } elseif ($assigneeId === null) {
        if (!in_array($from, ['new', 'open'], true)) {
            return 'A ticket that is ' . status_label($from) . ' needs an owner. Assign it to someone else instead.';
        }
        $to = 'new';
    }

    return ticket_transaction(function () use ($actor, $ticket, $assigneeId, $assignee, $current, $from, $to): ?string {
        $st = db()->prepare('UPDATE tickets SET assignee_id = ?, status = ? WHERE id = ? AND status = ? AND assignee_id <=> ?');
        $st->execute([$assigneeId, $to, (int) $ticket['id'], $from, $current]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        $oldName = $ticket['assignee_name'] ?? null;
        $newName = $assignee['full_name'] ?? null;
        add_event((int) $ticket['id'], (int) $actor['id'], 'assigned', $oldName, $newName);
        audit('ticket_assigned', $assigneeId, $ticket['reference'] . ': ' . ($oldName ?? 'nobody') . ' -> ' . ($newName ?? 'nobody'));
        if ($to !== $from) {
            add_event((int) $ticket['id'], (int) $actor['id'], 'status_changed', $from, $to);
            audit('ticket_status', null, "{$ticket['reference']}: {$from} -> {$to}");
        }
        return null;
    });
}

// Changing priority recalculates the due times from when the ticket was raised.
function change_priority(array $actor, array $ticket, string $priority): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    if (!in_array($priority, TICKET_PRIORITIES, true)) {
        return 'Choose a valid priority.';
    }
    if ($priority === $ticket['priority']) {
        return 'The priority is already ' . priority_label($priority) . '.';
    }
    [$respond, $resolve] = sla_minutes($priority);
    return ticket_transaction(function () use ($actor, $ticket, $priority, $respond, $resolve): ?string {
        $st = db()->prepare(
            "UPDATE tickets SET priority = ?,
                    due_response_at = created_at + INTERVAL {$respond} MINUTE,
                    due_resolution_at = created_at + INTERVAL {$resolve} MINUTE
             WHERE id = ? AND priority = ?"
        );
        $st->execute([$priority, (int) $ticket['id'], $ticket['priority']]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        add_event((int) $ticket['id'], (int) $actor['id'], 'priority_changed', $ticket['priority'], $priority);
        return null;
    });
}

function change_category(array $actor, array $ticket, int $categoryId): ?string
{
    if (!can_edit_ticket($actor, $ticket)) {
        return 'This ticket can no longer be changed.';
    }
    $category = find_selectable_category($categoryId);
    if (!$category) {
        return 'Choose a category from the list.';
    }
    if ((int) $category['id'] === (int) $ticket['category_id']) {
        return 'The ticket is already in that category.';
    }
    return ticket_transaction(function () use ($actor, $ticket, $category): ?string {
        $st = db()->prepare('UPDATE tickets SET category_id = ? WHERE id = ? AND category_id = ?');
        $st->execute([(int) $category['id'], (int) $ticket['id'], (int) $ticket['category_id']]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        add_event((int) $ticket['id'], (int) $actor['id'], 'category_changed',
            category_display($ticket['category_name'], $ticket['parent_category_name']),
            category_display($category['name'], $category['parent_name']));
        return null;
    });
}

// Inserts a comment and its files. Runs inside a caller's transaction.
function insert_comment(array $author, array $ticket, string $body, bool $internal, array $files, array &$moved): void
{
    db()->prepare('INSERT INTO ticket_comments (ticket_id, author_id, body, is_internal) VALUES (?, ?, ?, ?)')
        ->execute([(int) $ticket['id'], (int) $author['id'], $body, $internal ? 1 : 0]);
    $commentId = (int) db()->lastInsertId();
    store_uploads($files, (int) $ticket['id'], $commentId, (int) $author['id'], $moved);

    // First public reply from IT staff (not the requester themselves) stops the response clock.
    $firstResponse = is_staff($author) && !$internal && !is_requester($author, $ticket);
    db()->prepare('UPDATE tickets SET updated_at = NOW()'
                . ($firstResponse ? ', first_response_at = COALESCE(first_response_at, NOW())' : '')
                . ' WHERE id = ?')
        ->execute([(int) $ticket['id']]);
}

// A reply or internal note. Staff may also move the status in the same step ($setStatus '' = keep).
function add_reply(array $author, array $ticket, string $body, bool $internal, array $files, string $setStatus = ''): ?string
{
    if (!can_reply($author, $ticket)) {
        return 'You cannot reply to this ticket any more.';
    }
    $internal = $internal && is_staff($author);
    if ($setStatus !== '' && (!is_staff($author) || !in_array($setStatus, STAFF_TRANSITIONS[$ticket['status']] ?? [], true)
                              || $setStatus === 'closed')) {
        return 'Choose a valid status, or keep the current one.';
    }
    if ($error = comment_problem($body)) {
        return $error;
    }
    return ticket_transaction(function (array &$moved) use ($author, $ticket, $body, $internal, $files, $setStatus): ?string {
        insert_comment($author, $ticket, $body, $internal, $files, $moved);
        $actorId = (int) $author['id'];
        if ($setStatus !== '') {
            $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : $actorId;
            if (!write_status($ticket, $setStatus, $actorId, $assignee)) {
                return TICKET_CONFLICT;
            }
            if ($ticket['assignee_id'] === null) {
                add_event((int) $ticket['id'], $actorId, 'assigned', null, $author['full_name']);
                audit('ticket_assigned', $actorId, "{$ticket['reference']}: nobody -> {$author['full_name']}");
            }
        } elseif ($ticket['status'] === 'waiting' && is_requester($author, $ticket)) {
            // The requester answered: hand the ticket back to IT. If someone already moved it, keep their change.
            write_status($ticket, 'in_progress', $actorId, $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null);
        }
        return null;
    });
}

function cancel_ticket(array $user, array $ticket): ?string
{
    if (!can_cancel_ticket($user, $ticket)) {
        return 'Only a new ticket that nobody has picked up yet can be cancelled.';
    }
    return ticket_transaction(fn(): ?string =>
        write_status($ticket, 'cancelled', (int) $user['id'], null) ? null : TICKET_CONFLICT);
}

// The requester says the fix did not work: their reason is added as a reply and the ticket goes back to IT.
function reopen_ticket(array $user, array $ticket, string $reason, array $files): ?string
{
    if (!can_reopen_ticket($user, $ticket)) {
        return 'Only a resolved ticket can be reopened.';
    }
    if ($error = comment_problem($reason)) {
        return 'Tell the support team what is still wrong before reopening.';
    }
    return ticket_transaction(function (array &$moved) use ($user, $ticket, $reason, $files): ?string {
        insert_comment($user, $ticket, $reason, false, $files, $moved);
        $assignee = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null;
        return write_status($ticket, $assignee ? 'open' : 'new', (int) $user['id'], $assignee) ? null : TICKET_CONFLICT;
    });
}

// ---------- Reads: timeline ----------

// Comments and events in time order. Internal notes are filtered here, in SQL, for non-staff.
function ticket_timeline(array $user, array $ticket): array
{
    $staff = is_staff($user);
    $id = (int) $ticket['id'];

    $st = db()->prepare(
        'SELECT c.id, c.body, c.is_internal, c.created_at, c.author_id, u.full_name AS author_name, u.role AS author_role
         FROM ticket_comments c JOIN users u ON u.id = c.author_id
         WHERE c.ticket_id = ?' . ($staff ? '' : ' AND c.is_internal = 0') . '
         ORDER BY c.created_at, c.id'
    );
    $st->execute([$id]);
    $items = [];
    foreach ($st->fetchAll() as $c) {
        $items[] = ['kind' => 'comment', 'at' => $c['created_at'], 'order' => 1, 'seq' => (int) $c['id'], 'row' => $c];
    }

    $st = db()->prepare(
        'SELECT e.id, e.event, e.old_value, e.new_value, e.created_at, u.full_name AS actor_name
         FROM ticket_events e LEFT JOIN users u ON u.id = e.actor_id
         WHERE e.ticket_id = ? ORDER BY e.created_at, e.id'
    );
    $st->execute([$id]);
    foreach ($st->fetchAll() as $ev) {
        $items[] = ['kind' => 'event', 'at' => $ev['created_at'], 'order' => 2, 'seq' => (int) $ev['id'], 'row' => $ev];
    }

    // Same second: show the reply before the status change it caused.
    usort($items, static fn(array $a, array $b): int =>
        [$a['at'], $a['order'], $a['seq']] <=> [$b['at'], $b['order'], $b['seq']]);
    return $items;
}

// Attachments grouped by comment id (0 = attached to the ticket itself). Internal-note files hidden from non-staff.
function ticket_attachments(array $user, array $ticket): array
{
    $st = db()->prepare(
        'SELECT a.id, a.comment_id, a.original_name, a.size_bytes, a.mime
         FROM ticket_attachments a LEFT JOIN ticket_comments c ON c.id = a.comment_id
         WHERE a.ticket_id = ?' . (is_staff($user) ? '' : ' AND (a.comment_id IS NULL OR c.is_internal = 0)') . '
         ORDER BY a.id'
    );
    $st->execute([(int) $ticket['id']]);
    $out = [];
    foreach ($st->fetchAll() as $a) {
        $out[(int) ($a['comment_id'] ?? 0)][] = $a;
    }
    return $out;
}

// ---------- Reads: lists and counts ----------

function like_pattern(string $text): string
{
    return '%' . addcslashes($text, '%_\\') . '%';
}

// $where holds SQL fragments written in page code (never user text); $params are their ? values.
// $orderBy must come from a page's fixed allow-list. Returns [rows, total, page].
function ticket_rows(array $where, array $params, string $orderBy, int $page, int $perPage): array
{
    $from = 'FROM tickets t
             JOIN users r            ON r.id = t.requester_id
             LEFT JOIN users a       ON a.id = t.assignee_id
             JOIN categories c       ON c.id = t.category_id
             LEFT JOIN categories pc ON pc.id = c.parent_id '
          . ($where ? 'WHERE ' . implode(' AND ', $where) : '');

    $st = db()->prepare("SELECT COUNT(*) {$from}");
    $st->execute($params);
    $total = (int) $st->fetchColumn();
    $page = min($page, max(1, (int) ceil($total / $perPage)));

    $st = db()->prepare(
        "SELECT t.id, t.reference, t.subject, t.status, t.priority, t.created_at, t.updated_at,
                t.due_resolution_at, t.assignee_id, t.requester_id,
                r.full_name AS requester_name, a.full_name AS assignee_name,
                c.name AS category_name, pc.name AS parent_category_name
         {$from} ORDER BY {$orderBy} LIMIT ? OFFSET ?"
    );
    $i = 1;
    foreach ($params as $p) {
        $st->bindValue($i++, $p, is_int($p) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $st->bindValue($i++, $perPage, PDO::PARAM_INT);
    $st->bindValue($i, ($page - 1) * $perPage, PDO::PARAM_INT);
    $st->execute();
    return [$st->fetchAll(), $total, $page];
}

function is_overdue(array $ticket): bool
{
    return in_array($ticket['status'], ACTIVE_STATUSES, true)
        && $ticket['due_resolution_at'] !== null
        && strtotime($ticket['due_resolution_at']) < time();
}

function sql_in(array $values): string
{
    // For fixed status lists written in this file only.
    return "'" . implode("','", $values) . "'";
}

function dashboard_counts(array $user): array
{
    $active = sql_in(ACTIVE_STATUSES);
    if (is_staff($user)) {
        $st = db()->prepare(
            "SELECT COALESCE(SUM(assignee_id IS NULL), 0)                                   AS unassigned,
                    COALESCE(SUM(assignee_id = ?), 0)                                       AS mine,
                    COUNT(*)                                                                AS active,
                    COALESCE(SUM(due_resolution_at IS NOT NULL AND due_resolution_at < NOW()), 0) AS overdue
             FROM tickets WHERE status IN ({$active})"
        );
        $st->execute([(int) $user['id']]);
    } else {
        $st = db()->prepare(
            "SELECT COALESCE(SUM(status IN ('new','open','in_progress')), 0) AS in_hand,
                    COALESCE(SUM(status = 'waiting'), 0)                    AS waiting,
                    COALESCE(SUM(status = 'resolved'), 0)                   AS resolved,
                    COUNT(*)                                                AS total
             FROM tickets WHERE requester_id = ?"
        );
        $st->execute([(int) $user['id']]);
    }
    return array_map('intval', $st->fetch() ?: []);
}

// Requester's own counts, used by staff dashboards too (staff can raise tickets).
function my_ticket_counts(array $user): array
{
    $st = db()->prepare(
        "SELECT COALESCE(SUM(status IN ('new','open','in_progress')), 0) AS in_hand,
                COALESCE(SUM(status = 'waiting'), 0) AS waiting
         FROM tickets WHERE requester_id = ?"
    );
    $st->execute([(int) $user['id']]);
    return array_map('intval', $st->fetch() ?: []);
}
