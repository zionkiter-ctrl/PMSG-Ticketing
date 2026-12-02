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

require_once __DIR__ . '/mailer.php';

const NOTIFY_SUBJECT_MAX = 70;   // the subject is shortened inside messages so they fit in 255 characters

// Notification types => the title shown above the message (bell, notifications page).
const NOTIFICATION_TYPES = [
    'submitted'        => 'Ticket submitted',
    'top_management'   => 'For Top Management: high-priority ticket',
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
    'escalated'        => 'Ticket escalated',          // Phase 4
    'transferred'      => 'Ticket moved to another team',   // module 1, 2026-11-24
    'sla_at_risk'      => 'Due soon',
    'sla_breached'     => 'Overdue',
    'backup_failed'    => 'Backup failed',               // module 9: scheduled backup, to the IT Manager/Admin
    'merged'           => 'Joined to another ticket',    // module 10
    'merged_fixed'     => 'Fixed',
];

function notification_title(string $type): string
{
    return NOTIFICATION_TYPES[$type] ?? 'Notification';
}

// Icon per type (includes/icons.php names), for the bell, the notifications page and the dashboard.
const NOTIFICATION_ICONS = [
    'submitted' => 'ticket', 'awaiting_approval' => 'clock', 'approval_needed' => 'clipboard-check',
    'approved' => 'check-circle', 'declined' => 'x-circle', 'new_ticket' => 'inbox', 'assigned' => 'user-check',
    'assigned_to_you' => 'user-check', 'reply' => 'message', 'info_needed' => 'alert-circle',
    'requester_reply' => 'message', 'priority_changed' => 'activity', 'resolved' => 'check-circle',
    'reopened' => 'alert-triangle', 'confirmed' => 'ticket-check', 'closed' => 'ticket-check',
    'escalated' => 'arrow-up', 'sla_at_risk' => 'clock', 'sla_breached' => 'alert-triangle', 'transferred' => 'layers',
    'backup_failed' => 'database', 'merged' => 'layers', 'merged_fixed' => 'check-circle',
];

function notification_icon(string $type): string
{
    return NOTIFICATION_ICONS[$type] ?? 'bell';
}

// Saves one notification per person and queues the matching email (step e). $userIds may contain nulls and
// repeats; $exceptId (the person acting) is skipped. Inactive accounts are skipped.
// Runs inside the caller's transaction: if the ticket change fails, neither the notification nor the email is kept.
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
    $st = db()->prepare("SELECT id, email, full_name FROM users WHERE is_active = 1 AND id IN ({$marks})");
    $st->execute(array_values($ids));
    $people = $st->fetchAll();
    if (!$people) {
        return;
    }
    $reference = null;
    if ($ticketId !== null) {
        $r = db()->prepare('SELECT reference FROM tickets WHERE id = ?');
        $r->execute([$ticketId]);
        $reference = (string) $r->fetchColumn() ?: null;
    }
    $insert = db()->prepare('INSERT INTO notifications (user_id, ticket_id, type, message) VALUES (?, ?, ?, ?)');
    foreach ($people as $p) {
        $insert->execute([(int) $p['id'], $ticketId, $type, $message]);
        [$subject, $text, $html] = notification_email((string) $p['full_name'], $type, $message, $reference);
        mail_queue((string) $p['email'], (string) $p['full_name'], $subject, $text, $html);
    }
    // redirect() sends the queue after the page has gone (helpers.php), so nobody waits for the mail server.
    $GLOBALS['mail_queued'] = true;
}

// ---------- Email (step e) ----------

// Full link to a ticket for emails. Only from config.php 'app_url' (never from the request's Host header,
// which a visitor can fake to plant their own link in other people's email). Null if not set.
function notification_ticket_link(?string $reference): ?string
{
    $app = rtrim((string) (cfg('app_url') ?? ''), '/');
    if ($reference === null || !preg_match('~^https?://[^\s/]+(/[^\s]*)?$~', $app)) {
        return null;
    }
    return $app . '/tickets/view.php?ref=' . rawurlencode($reference);
}

// [subject, plain text, HTML] for one notification email.
function notification_email(string $name, string $type, string $message, ?string $reference): array
{
    $app = (string) cfg('app_name');
    $title = notification_title($type);
    $first = trim((string) strtok($name, ' ')) ?: 'there';
    $link = notification_ticket_link($reference);
    $subject = ($reference ? "[{$reference}] " : '') . $title;
    $where = $link ? "Open the ticket: {$link}" : "Sign in to {$app} to see it" . ($reference ? " ({$reference})." : '.');

    $text = "Hello {$first},\n\n{$message}\n\n{$where}\n\n"
          . ($reference ? 'You get this email because of your role on this ticket.' : 'You get this email because you are the IT Manager/Admin.') . "\n{$app}";

    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $action = $link
        ? '<p style="margin:0 0 18px"><a href="' . $h($link) . '" style="display:inline-block;padding:10px 18px;background:#1769aa;'
          . 'color:#ffffff;border-radius:8px;text-decoration:none;font-weight:bold;font-size:14px">Open the ticket</a></p>'
        : '<p style="margin:0 0 18px;font-size:14px">' . $h($where) . '</p>';
    $html = '<!doctype html><html><body style="margin:0;padding:24px;background:#eef3f8;font-family:Arial,Helvetica,sans-serif;color:#1f2d3d">'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
          . '<table role="presentation" width="480" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;overflow:hidden">'
          . '<tr><td style="background:#1769aa;color:#ffffff;padding:18px 28px;font-size:15px;font-weight:bold">' . $h($app) . '</td></tr>'
          . '<tr><td style="padding:28px">'
          . '<p style="margin:0 0 6px;font-size:13px;color:#5b6b7c">' . $h($reference ?? '') . '</p>'
          . '<p style="margin:0 0 14px;font-size:18px;font-weight:bold">' . $h($title) . '</p>'
          . '<p style="margin:0 0 14px;font-size:15px">Hello ' . $h($first) . ',</p>'
          . '<p style="margin:0 0 18px;font-size:15px">' . $h($message) . '</p>'
          . $action
          . '<p style="margin:0;font-size:12px;color:#5b6b7c">' . ($reference ? 'You get this email because of your role on this ticket.' : 'You get this email because you are the IT Manager/Admin.') . '</p>'
          . '</td></tr></table></td></tr></table></body></html>';
    return [$subject, $text, $html];
}

// ---------- Reading and marking (bell, notifications page, dashboard) ----------

const NOTIFICATIONS_PER_PAGE = 25;

function unread_notification_count(int $userId): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

function notification_counts(int $userId): array
{
    $st = db()->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(is_read = 0), 0) AS unread FROM notifications WHERE user_id = ?');
    $st->execute([$userId]);
    $r = $st->fetch();
    return ['all' => (int) $r['total'], 'unread' => (int) $r['unread']];
}

// The newest notification id of this person (0 if none): the live bell only pops up what arrives after it.
function latest_notification_id(int $userId): int
{
    $st = db()->prepare('SELECT COALESCE(MAX(id), 0) FROM notifications WHERE user_id = ?');
    $st->execute([$userId]);
    return (int) $st->fetchColumn();
}

// Newest first, with the ticket reference. $page starts at 1.
function own_notifications(int $userId, bool $unreadOnly, int $page = 1, int $perPage = NOTIFICATIONS_PER_PAGE): array
{
    $offset = max(0, ($page - 1) * $perPage);
    $st = db()->prepare(
        'SELECT n.id, n.type, n.message, n.is_read, n.created_at, t.reference
         FROM notifications n LEFT JOIN tickets t ON t.id = n.ticket_id
         WHERE n.user_id = ?' . ($unreadOnly ? ' AND n.is_read = 0' : '') . '
         ORDER BY n.created_at DESC, n.id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
    );
    $st->execute([$userId]);
    return $st->fetchAll();
}

// The type of one of the person's notifications ('' if not theirs).
function notification_type_of(int $userId, int $id): string
{
    $st = db()->prepare('SELECT type FROM notifications WHERE id = ? AND user_id = ?');
    $st->execute([$id, $userId]);
    return (string) $st->fetchColumn();
}

// Marks one of the person's own notifications read. Returns its ticket reference ('' if none), or null if
// the id is not theirs (someone else's id is simply ignored).
function mark_notification_read(int $userId, int $id): ?string
{
    $st = db()->prepare('SELECT t.reference FROM notifications n LEFT JOIN tickets t ON t.id = n.ticket_id
                         WHERE n.id = ? AND n.user_id = ?');
    $st->execute([$id, $userId]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?')->execute([$id, $userId]);
    return (string) ($row['reference'] ?? '');
}

function mark_all_notifications_read(int $userId): int
{
    $st = db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0');
    $st->execute([$userId]);
    return $st->rowCount();
}

// Opening a ticket marks the person's notifications about it read (RULES.md §4.4 exception).
function mark_ticket_notifications_read(int $userId, int $ticketId): void
{
    db()->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND ticket_id = ? AND is_read = 0')
        ->execute([$userId, $ticketId]);
}

function delete_own_notification(int $userId, int $id): bool
{
    $st = db()->prepare('DELETE FROM notifications WHERE id = ? AND user_id = ?');
    $st->execute([$id, $userId]);
    return $st->rowCount() === 1;
}

// ---------- Who ----------

// Agents of a support team plus agents who work every team. $group null (tickets from before support teams) = all agents.
function team_agent_ids(?string $group): array
{
    $st = db()->prepare(
        "SELECT id, role, support_group FROM users WHERE is_active = 1 AND role = 'agent'
           AND (? IS NULL OR support_group IS NULL OR support_group = ?)"
    );
    $st->execute([$group, $group]);
    // Only agents whose team may see the queue (Roles & permissions): nothing they could not open.
    return array_values(array_map('intval', array_column(array_filter($st->fetchAll(), fn($u) => user_can($u, 'tickets.view')), 'id')));
}

// IT Manager/Admin accounts. $approvers true = everyone who may approve requests.
function manager_ids(bool $approvers = false): array
{
    if ($approvers) {   // incl. employees / support teams given "Approvals: Approve" on Roles & permissions
        return user_ids_with_permission('approvals.approve');
    }
    return array_map('intval', db()->query("SELECT id FROM users WHERE is_active = 1 AND role = 'admin'")->fetchAll(PDO::FETCH_COLUMN));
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
// $autoAssigned: a specialist already has it (migration 015) and was told; the rest of the team is not.
function notify_ticket_created(array $ticket, bool $needsApproval, string $requesterName, bool $autoAssigned = false): void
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
    if (!$autoAssigned) {
        notify(team_agent_ids($ticket['support_group']), $id, 'new_ticket', "{$requesterName} raised {$subject}.", $requester);
    }
}

function notify_approval_decided(array $ticket, bool $approved, string $comment, array $actor, bool $autoAssigned = false): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $actorId = (int) $actor['id'];
    if ($approved) {
        notify([(int) $ticket['requester_id']], $id, 'approved',
            "{$actor['full_name']} approved {$subject}. It is now with " . notify_team_name($ticket) . '.', $actorId);
        if (!$autoAssigned) {   // a specialist already has it and was told
            notify(team_agent_ids($ticket['support_group']), $id, 'new_ticket',
                "{$ticket['requester_name']} raised {$subject} (approved by {$actor['full_name']}).", $actorId);
        }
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

// Top Management is informed of P1 / P2 tickets and Tier 4-5 escalations (the Process Map's RACI and Escalation
// Matrix). They usually have no account here, so this is an email only, to the addresses on the Settings page.
function notify_top_management(array $ticket, string $message): void
{
    foreach (top_management_emails() as $email) {
        [$subject, $text, $html] = notification_email('', 'top_management', $message,
                                                      (string) ($ticket['reference'] ?? '') ?: null);
        mail_queue($email, null, $subject, $text, $html);
    }
}

function notify_priority_changed(array $ticket, string $to, array $actor): void
{
    if (in_array($to, TOP_MANAGEMENT_PRIORITIES, true) && !in_array((string) $ticket['priority'], TOP_MANAGEMENT_PRIORITIES, true)) {
        notify_top_management($ticket, "{$actor['full_name']} raised {$ticket['reference']} (\"{$ticket['subject']}\") to "
            . priority_label($to) . '.');
    }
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
        notify_merged_requesters($ticket, true, $actorId);   // people whose duplicate was merged into this one
    }
    if ($from === 'resolved' && $to !== 'closed') {   // not fixed after all: duplicates' requesters hear it too
        notify_merged_requesters($ticket, false, $actorId);
    }
    if ($to === 'waiting' || $to === 'resolved') {
        // handled above
    } elseif ($from === 'resolved' && $byRequester && in_array($to, ['open', 'new', 'reopened'], true)) {
        $who = (string) ($ticket['requester_name'] ?? 'The requester');
        $owners = $assigneeId !== null ? [$assigneeId] : team_agent_ids($ticket['support_group']);
        notify(array_merge($owners, manager_ids()), $id, 'reopened', "{$who} reopened {$subject}: it is still not fixed.", $actorId);
    } elseif ($to === 'closed' && $byRequester) {
        $who = (string) ($ticket['requester_name'] ?? 'The requester');
        $stars = '';
        if (phase4_ready()) {   // confirm_fixed() saved the rating just before this, in the same transaction
            $r = db()->prepare('SELECT csat_rating FROM tickets WHERE id = ?');
            $r->execute([$id]);
            $rating = (int) $r->fetchColumn();
            $stars = $rating > 0 ? " Rating: {$rating} out of 5." : '';
        }
        notify([$assigneeId], $id, 'confirmed', "{$who} confirmed {$subject} is fixed. The ticket is closed.{$stars}", $actorId);
    } elseif ($to === 'closed') {
        notify([$requester], $id, 'closed', "{$subject} is now closed.", $actorId);
    }
}

// Phase 4: a ticket was escalated. The responsible person and the admins are told; the requester hears that
// specialists are on it (without the internal reason).
function notify_escalated(array $ticket, string $level, array $responsible, array $actor): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $actorId = (int) $actor['id'];
    $levelLabel = escalation_level_label($level);
    notify([(int) $responsible['id']], $id, 'escalated',
        "{$actor['full_name']} escalated {$subject} to you ({$levelLabel}).", $actorId);
    notify(manager_ids(), $id, 'escalated',
        "{$actor['full_name']} escalated {$subject} to {$responsible['full_name']} ({$levelLabel}).", $actorId);
    notify([(int) $ticket['requester_id']], $id, 'escalated',
        "Your ticket {$subject} was passed to a specialist for more help.", $actorId);
}

// A ticket was moved to another team ($ticket already carries the NEW team). The requester hears where it went;
// the new team sees it in its queue with the reason; the person who had it (if not the mover) is told it left.
// If it now needs approval, the IT Manager/Admin is asked first (the new team hears once it is approved).
function notify_transferred(array $ticket, string $fromGroup, string $reason, array $actor, bool $needsApproval): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $actorId = (int) $actor['id'];
    $to = notify_team_name($ticket);
    $fromName = support_group_label($fromGroup, true) . ' support';
    if ($needsApproval) {
        notify([(int) $ticket['requester_id']], $id, 'transferred',
            "Your ticket {$subject} was moved to {$to}. It needs IT Manager/Admin approval before {$to} can start.", $actorId);
        $askable = array_diff(manager_ids(true), [(int) $ticket['requester_id']]);   // not the requester, not the mover
        notify($askable, $id, 'approval_needed',
            "{$actor['full_name']} moved {$subject} to {$to}; it needs approval first.", $actorId);
    } else {
        notify([(int) $ticket['requester_id']], $id, 'transferred',
            "Your ticket {$subject} was moved to {$to}, the right team for it.", $actorId);
        notify(team_agent_ids($ticket['support_group']), $id, 'transferred',
            "{$actor['full_name']} moved {$subject} from {$fromName} to you: {$reason}", $actorId);
    }
    if (!empty($ticket['assignee_id'])) {
        notify([(int) $ticket['assignee_id']], $id, 'transferred',
            "{$actor['full_name']} moved {$subject} to {$to}. It is no longer assigned to you.", $actorId);
    }
    if (!empty($ticket['escalated_to']) && (int) $ticket['escalated_to'] !== (int) ($ticket['assignee_id'] ?? 0)) {
        notify([(int) $ticket['escalated_to']], $id, 'transferred',
            "{$actor['full_name']} moved {$subject} to {$to}. The escalation to you has ended.", $actorId);
    }
}

// Phase 4, cron/sla_check.php: due soon (assigned agent, or the team while unassigned) or overdue (also admins).
function notify_sla(array $ticket, bool $breached): void
{
    $id = (int) $ticket['id'];
    $subject = notify_subject($ticket);
    $owners = $ticket['assignee_id'] !== null ? [(int) $ticket['assignee_id']] : team_agent_ids($ticket['support_group']);
    if ($breached) {
        notify(array_merge($owners, manager_ids()), $id, 'sla_breached', "{$subject} is past its due time and still not resolved.");
    } else {
        notify($owners, $id, 'sla_at_risk', "{$subject} is due soon. Resolve it or tell the requester what happens next.");
    }
}

// My Tickets (Part B): [ticket_id => number of unread notifications] for the person, so their list can show
// which tickets have news. Opening the ticket marks them read (tickets/view.php).
function unread_ticket_counts(int $userId): array
{
    $st = db()->prepare('SELECT ticket_id, COUNT(*) AS n FROM notifications
                         WHERE user_id = ? AND is_read = 0 AND ticket_id IS NOT NULL GROUP BY ticket_id');
    $st->execute([$userId]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int) $r['ticket_id']] = (int) $r['n'];
    }
    return $out;
}
