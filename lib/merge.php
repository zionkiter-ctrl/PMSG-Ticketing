<?php
declare(strict_types=1);

// Module 10 (2026-11-29): merging a duplicate ticket into the main ticket (migration 011). Plain functions, no HTML.
//
// Example: three people report the same broken printer. Support merges the 2nd and 3rd ticket into the 1st:
//  - the duplicate is CLOSED and remembers the main ticket (merged_into_id); its replies, files and history stay;
//  - the main ticket gets an internal note with the duplicate's request, so the team has everything in one place;
//  - the duplicate's requester is told, and told again when the main ticket is resolved. They keep seeing only
//    their own ticket (never the main one, which may be someone else's).
// Rules: whoever may edit both tickets (the team's agents, the IT Manager/Admin); both still being worked on; no
// merging into itself or into a ticket that was merged. Merging a ticket that already has duplicates moves those
// along to the new main ticket (no chains). A ticket with other people's reports joined to it cannot be cancelled
// by its requester (can_cancel_ticket()), so the duplicates are never left behind. Reports leave duplicates out.
require_once __DIR__ . '/tickets.php';

const MERGE_NOTE_MAX = 1000;

function merge_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute(['011_merge_canned']);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

function is_merged(array $ticket): bool
{
    return !empty($ticket['merged_into_id']);
}

// True when other tickets were merged into this one.
function has_merged_duplicates(array $ticket): bool
{
    if (!merge_ready()) {
        return false;
    }
    $st = db()->prepare('SELECT 1 FROM tickets WHERE merged_into_id = ? LIMIT 1');
    $st->execute([(int) $ticket['id']]);
    return (bool) $st->fetchColumn();
}

// May this person merge this ticket into another one?
function can_merge_ticket(array $user, array $ticket): bool
{
    return merge_ready() && user_can($user, 'merge.manage') && can_edit_ticket($user, $ticket) && !is_merged($ticket)
        && in_array($ticket['status'], ACTIVE_STATUSES, true);
}

// Tickets this one could be merged into, for the suggestion list: same team, still being worked on, newest first.
function merge_candidates(array $user, array $ticket, int $limit = 60): array
{
    if (!can_merge_ticket($user, $ticket)) {
        return [];
    }
    $st = db()->prepare(
        'SELECT t.reference, t.subject, t.status, r.full_name AS requester_name
         FROM tickets t JOIN users r ON r.id = t.requester_id
         WHERE t.id <> ? AND t.support_group <=> ? AND t.status IN (' . sql_in(ACTIVE_STATUSES) . ') AND t.merged_into_id IS NULL
         ORDER BY (t.category_id = ?) DESC, t.created_at DESC LIMIT ' . (int) $limit
    );
    $st->execute([(int) $ticket['id'], $ticket['support_group'], (int) $ticket['category_id']]);
    return $st->fetchAll();
}

// The main ticket a duplicate went into: ['reference', 'status', 'support_group'] or null.
function merged_into(array $ticket): ?array
{
    if (!is_merged($ticket)) {
        return null;
    }
    $st = db()->prepare('SELECT reference, status, support_group, subject FROM tickets WHERE id = ?');
    $st->execute([(int) $ticket['merged_into_id']]);
    return $st->fetch() ?: null;
}

// The duplicates merged into this ticket (for the main ticket's page).
function merged_duplicates(array $ticket): array
{
    if (!merge_ready()) {
        return [];
    }
    $st = db()->prepare('SELECT t.id, t.reference, t.subject, t.requester_id, t.merged_at, r.full_name AS requester_name
                         FROM tickets t JOIN users r ON r.id = t.requester_id
                         WHERE t.merged_into_id = ? ORDER BY t.merged_at, t.id');
    $st->execute([(int) $ticket['id']]);
    return $st->fetchAll();
}

// Merges $dup into the ticket $mainRef. $note (optional) is added to the internal note on the main ticket.
// Returns null on success, else a message for the person.
function merge_ticket(array $actor, array $dup, string $mainRef, string $note): ?string
{
    if (!can_merge_ticket($actor, $dup)) {
        return 'This ticket can no longer be merged.';
    }
    $mainRef = strtoupper(trim($mainRef));
    if ($mainRef === '') {
        return 'Type the number of the main ticket, e.g. PMSG-2026-000051.';
    }
    if ($mainRef === $dup['reference']) {
        return 'A ticket cannot be merged into itself. Type the number of the OTHER ticket.';
    }
    $main = find_ticket($mainRef);
    if (!$main || !can_view_ticket($actor, $main)) {
        return "There is no ticket {$mainRef} that you can work on. Check the number.";
    }
    if (is_merged($main)) {
        return "{$mainRef} was itself merged into another ticket. Merge into that one instead.";
    }
    if (!can_edit_ticket($actor, $main) || !in_array($main['status'], ACTIVE_STATUSES, true)) {
        return "{$mainRef} is " . strtolower(status_label((string) $main['status'])) . ', so nothing can be merged into it. '
             . 'Only tickets that are still being worked on can be the main ticket.';
    }
    $note = trim($note);
    if (mb_strlen($note) > MERGE_NOTE_MAX) {
        return 'Keep the note under ' . MERGE_NOTE_MAX . ' characters.';
    }

    return ticket_transaction(function (array &$moved) use ($actor, $dup, $main, $note): ?string {
        $actorId = (int) $actor['id'];
        $from = (string) $dup['status'];
        // The main ticket must still be open for merging at this moment (someone may have resolved or merged it
        // since the page was loaded); this also locks its row until the merge is saved.
        $lock = db()->prepare('UPDATE tickets SET updated_at = NOW()
                               WHERE id = ? AND status IN (' . sql_in(ACTIVE_STATUSES) . ') AND merged_into_id IS NULL');
        $lock->execute([(int) $main['id']]);
        if ($lock->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        $st = db()->prepare("UPDATE tickets SET status = 'closed', closed_at = NOW(), merged_into_id = ?, merged_at = NOW(),
                                    merged_by = ?, sla_paused_at = NULL
                             WHERE id = ? AND status = ? AND merged_into_id IS NULL");
        $st->execute([(int) $main['id'], $actorId, (int) $dup['id'], $from]);
        if ($st->rowCount() !== 1) {
            return TICKET_CONFLICT;
        }
        add_event((int) $dup['id'], $actorId, 'status_changed', $from, 'closed');
        add_event((int) $dup['id'], $actorId, 'merged_into', $from, (string) $main['reference']);
        add_event((int) $main['id'], $actorId, 'merged_from', null, (string) $dup['reference']);
        audit('ticket_status', null, "{$dup['reference']}: {$from} -> closed (merged)", $actorId);
        // Tickets that were merged into the duplicate earlier now belong to the main ticket too (no chains).
        $earlier = merged_duplicates($dup);
        if ($earlier) {
            db()->prepare('UPDATE tickets SET merged_into_id = ? WHERE merged_into_id = ?')->execute([(int) $main['id'], (int) $dup['id']]);
            foreach ($earlier as $e) {
                add_event((int) $main['id'], $actorId, 'merged_from', null, (string) $e['reference']);
            }
        }

        // Everything the team needs from the duplicate, on the main ticket (internal: it is another person's request).
        $text = "Merged from {$dup['reference']} (raised by {$dup['requester_name']}, " . fmt_datetime((string) $dup['created_at']) . "):\n"
              . $dup['subject'] . "\n\n" . mb_substr((string) $dup['description'], 0, 3000)
              . ($note !== '' ? "\n\nNote: {$note}" : '')
              . ($earlier ? "\n\nAlso joined earlier to {$dup['reference']}, now part of this ticket: "
                            . implode(', ', array_column($earlier, 'reference')) : '');
        insert_comment($actor, $main, $text, true, [], $moved, false);

        audit('ticket_merged', null, "{$dup['reference']} -> {$main['reference']}", $actorId);
        notify_merged($dup, $main, $actor);
        return null;
    });
}

// Tells the duplicate's requester (and whoever had it) that it was merged.
function notify_merged(array $dup, array $main, array $actor): void
{
    $subject = notify_subject($dup);
    $team = notify_team_name($main);
    notify([(int) $dup['requester_id']], (int) $dup['id'], 'merged',
        "Your ticket {$subject} is the same problem as one {$team} is already working on ({$main['reference']}). "
        . "It was joined to that ticket; you will be told here when it is fixed.", (int) $actor['id']);
    if (!empty($dup['assignee_id'])) {
        notify([(int) $dup['assignee_id']], (int) $dup['id'], 'merged',
            "{$actor['full_name']} merged {$subject} into {$main['reference']}.", (int) $actor['id']);
    }
}

// The main ticket was resolved ($fixed) or turned out not to be fixed after all (reopened): tell the requesters of
// every duplicate merged into it, on their own ticket.
function notify_merged_requesters(array $main, bool $fixed, int $actorId): void
{
    if (!merge_ready()) {
        return;
    }
    $team = notify_team_name($main);
    foreach (merged_duplicates($main) as $d) {
        if ((int) $d['requester_id'] === (int) $main['requester_id']) {
            continue;   // same person: already told on the main ticket
        }
        $message = $fixed
            ? "{$team} fixed the problem from your ticket " . notify_subject($d) . " (it was handled on {$main['reference']}). "
              . 'If it still does not work for you, raise a new ticket.'
            : "The problem from your ticket " . notify_subject($d) . " is not fixed after all. {$team} is working on it again "
              . "({$main['reference']}); you will be told when it is fixed.";
        notify([(int) $d['requester_id']], (int) $d['id'], $fixed ? 'merged_fixed' : 'merged', $message, $actorId);
    }
}
