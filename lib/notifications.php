<?php
declare(strict_types=1);

// In-app notifications (table `notifications`, migration 007): who is told about what (PLAN.md §6 Phase 3).
// The ticket functions in lib/tickets.php call these INSIDE their transaction, so a notification is only kept
// when the change it describes is saved. Plain functions, no HTML.
//
// Rules:
// - Nobody is notified about their own action (except the requester's "ticket submitted" confirmation).
// - Only active accounts are notified; each person gets at most one row per call.
// - "The team" = the agents of the ticket's support team plus agents who work every team (not admins:
//   admins have their own column in the PLAN table).

const NOTIFY_SUBJECT_MAX = 70;   // the subject is shortened inside messages so they fit in 255 characters

// Notification types => the title shown above the message (bell, notifications page).
const NOTIFICATION_TYPES = [
    'submitted'        => 'Ticket submitted',
    'awaiting_approval'=> 'Waiting for approval',
    'approval_needed'  => 'Approval needed',
    'approved'         => 'Request approved',
    'declined'         => 'Request not approved',
    'new_ticket'       => 'New ticket in the queue',
    'assigned'         => 'Ticket assigned',
    'assigned_to_you'  => 'Assigned to you',
    'reply'            => 'New reply',
    'info_needed'      => 'Your answer is needed',
    'requester_reply'  => 'The requester replied',
    'priority_changed' => 'Priority changed',
    'resolved'         => 'Ticket resolved',
    'reopened'         => 'Ticket reopened',
    'confirmed'        => 'Fix confirmed',
    'closed'           => 'Ticket closed',
];

function notification_title(string $type): string
{
    return NOTIFICATION_TYPES[$type] ?? 'Notification';
}

// Saves one notification per person. $userIds may contain nulls and repeats; $exceptId (the person acting)
// is skipped. Inactive accounts are skipped in the INSERT itself.
function notify(array $userIds, ?int $ticketId, string $type, string $message, ?int $exceptId = null): void
{
    $ids = [];
    foreach ($userIds as $id) {
        $id = (int) $id;
        if ($id > 0 && $id !== $exceptId) {
            $ids[$id] = $id;
        }
    }
    if (!$ids || !isset(NOTIFICATION_TYPES[$type])) {
        return;
    }
    $message = mb_substr($message, 0, 255);
    $marks = implode(',', array_fill(0, count($ids), '?'));
    db()->prepare(
        "INSERT INTO notifications (user_id, ticket_id, type, message)
         SELECT id, ?, ?, ? FROM users WHERE is_active = 1 AND id IN ({$marks})"
    )->execute(array_merge([$ticketId, $type, $message], array_values($ids)));
}

// ---------- Who ----------

// Agents of a support team plus agents who work every team. $group null (tickets from before support teams) = all agents.
function team_agent_ids(?string $group): array
{
    $st = db()->prepare(
        "SELECT id FROM users WHERE is_active = 1 AND role = 'agent'
           AND (? IS NULL OR support_group IS NULL OR support_group = ?)"
    );
    $st->execute([$group, $group]);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

// IT Manager/Admin accounts. $approvers true = everyone who may approve requests.
function manager_ids(bool $approvers = false): array
{
    $roles = $approvers ? APPROVER_ROLES : ['admin'];
    $marks = implode(',', array_fill(0, count($roles), '?'));
    $st = db()->prepare("SELECT id FROM users WHERE is_active = 1 AND role IN ({$marks})");
    $st->execute($roles);
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

// The assigned agent, or the whole team while nobody is assigned.
function owner_or_team_ids(array $ticket): array
{
    return $ticket['assignee_id'] !== null ? [(int) $ticket['assignee_id']] : team_agent_ids($ticket['support_group']);
}

// ---------- Words ----------

// “Printer not working” (shortened)
function notify_subject(array $ticket): string
{
    $s = (string) $ticket['subject'];
    if (mb_strlen($s) > NOTIFY_SUBJECT_MAX) {
        $s = rtrim(mb_substr($s, 0, NOTIFY_SUBJECT_MAX - 1)) . '…';
    }
    return '“' . $s . '”';
}

function notify_team_name(array $ticket): string
{
    return $ticket['support_group'] ? $ticket['support_group'] . ' support' : 'The support team';
}

// ---------- Events (called from lib/tickets.php inside the transaction) ----------

// A new ticket. $ticket needs id, subject, requester_id, support_group, assignee_id (null).
function notify_ticket_created(array $ticket, bool $needsApproval, string $requesterName): void
{
    $id = (int) $ticket['id'];
    $requester = (int) $ticket['requester_id'];
    $subject = notify_subject($ticket);
    if ($needsApproval) {
        notify([$requester], $id, 'awaiting_approval',
            "Your request {$subject} was sent. It needs IT Manager/Admin approval before " . notify_team_name($ticket) . ' can start.');
        notify(manager_ids(true), $id, 'approval_needed', "{$requesterName} asks for approval: {$subject}.", $requester);
        return;
    }
    notify([$requester], $id, 'submitted', "Your ticket {$subject} was sent to " . notify_team_name($ticket) . '.');
    notify(team_agent_ids($ticket['support_group']), $id, 'new_ticket', "{$requesterName} raised {$subject}.", $requester);
}

function notify_approval_decided(array $ticket, bool $approved, string $comment, array $actor): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $actorId = (int) $actor['id'];
    if ($approved) {
        notify([(int) $ticket['requester_id']], $id, 'approved',
            "{$actor['full_name']} approved {$subject}. It is now with " . notify_team_name($ticket) . '.', $actorId);
        notify(team_agent_ids($ticket['support_group']), $id, 'new_ticket',
            "{$ticket['requester_name']} raised {$subject} (approved by {$actor['full_name']}).", $actorId);
        return;
    }
    notify([(int) $ticket['requester_id']], $id, 'declined',
        "{$actor['full_name']} did not approve {$subject}. Reason: {$comment}", $actorId);
}

// Someone was assigned (also when an agent picks up an unassigned ticket by changing its status or replying).
function notify_assigned(array $ticket, int $assigneeId, string $assigneeName, int $actorId): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    notify([(int) $ticket['requester_id']], $id, 'assigned', "{$assigneeName} is now working on {$subject}.", $actorId);
    notify([$assigneeId], $id, 'assigned_to_you', "You were assigned {$subject}.", $actorId);
}

// A new comment. Staff public reply -> requester; requester reply -> assigned agent or the team.
// $statusTo: the status set in the same step ('' = none); resolved/waiting are told by notify_status_changed instead.
function notify_reply(array $ticket, array $author, bool $internal, string $statusTo): void
{
    if ($internal || $ticket['status'] === 'pending_approval') {
        return;   // internal notes are for staff only; before approval no team can see the ticket yet
    }
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $authorId = (int) $author['id'];
    if (is_requester($author, $ticket)) {
        notify(owner_or_team_ids($ticket), $id, 'requester_reply', "{$author['full_name']} replied on {$subject}.", $authorId);
    } elseif (!in_array($statusTo, ['waiting', 'resolved'], true)) {
        notify([(int) $ticket['requester_id']], $id, 'reply', "{$author['full_name']} replied on {$subject}.", $authorId);
    }
}

function notify_priority_changed(array $ticket, string $to, array $actor): void
{
    notify([(int) $ticket['requester_id'], $ticket['assignee_id']], (int) $ticket['id'], 'priority_changed',
        "{$actor['full_name']} changed the priority of " . notify_subject($ticket) . ' from '
        . priority_label((string) $ticket['priority']) . ' to ' . priority_label($to) . '.', (int) $actor['id']);
}

// Called by write_status() for every status change. $assigneeId: the owner after the change.
function notify_status_changed(array $ticket, string $from, string $to, int $actorId, ?int $assigneeId): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $requester = (int) $ticket['requester_id'];
    $byRequester = $actorId === $requester;
    $team = notify_team_name($ticket);

    if ($to === 'waiting') {
        notify([$requester], $id, 'info_needed', "{$team} needs more information on {$subject}. Reply to continue.", $actorId);
    } elseif ($to === 'resolved') {
        notify([$requester], $id, 'resolved', "{$team} resolved {$subject}. Please confirm it is fixed.", $actorId);
        notify(manager_ids(), $id, 'resolved', "{$subject} was resolved by {$team}.", $actorId);
    } elseif ($from === 'resolved' && $byRequester && in_array($to, ['open', 'new'], true)) {
        $who = (string) ($ticket['requester_name'] ?? 'The requester');
        $owners = $assigneeId !== null ? [$assigneeId] : team_agent_ids($ticket['support_group']);
        notify(array_merge($owners, manager_ids()), $id, 'reopened', "{$who} reopened {$subject}: it is still not fixed.", $actorId);
    } elseif ($to === 'closed' && $byRequester) {
        $who = (string) ($ticket['requester_name'] ?? 'The requester');
        notify([$assigneeId], $id, 'confirmed', "{$who} confirmed {$subject} is fixed. The ticket is closed.", $actorId);
    } elseif ($to === 'closed') {
        notify([$requester], $id, 'closed', "{$subject} is now closed.", $actorId);
    }
}
