<?php
// Bulk actions from the ticket queue (2026-12-02): tick several tickets, then assign them (to a person, to yourself
// or back to the queue) and/or change their priority in one step. Each ticket goes through the same rules, history,
// notifications and audit as on its own page (assign_ticket(), change_priority()); a ticket that cannot be changed
// is skipped and counted. POST only; returns to the queue page it came from.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('tickets.view', ['agent', 'admin']);
require __DIR__ . '/../includes/ticket_ui.php';

const BULK_MAX = 100;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tickets/queue.php');
}
csrf_check();
$back = safe_back((string) ($_POST['back'] ?? ''), 'tickets/queue.php');

$refs = array_values(array_unique(array_filter(array_map(
    static fn($r): string => is_string($r) ? trim($r) : '', (array) ($_POST['refs'] ?? [])
), 'valid_reference_format')));
$assignee = is_string($_POST['assignee'] ?? null) ? (string) $_POST['assignee'] : '';
$priority = is_string($_POST['priority'] ?? null) ? (string) $_POST['priority'] : '';
if ($priority !== '' && !in_array($priority, TICKET_PRIORITIES, true)) {
    $priority = '';
}
$assigneeId = match (true) {
    $assignee === 'me'                    => (int) $me['id'],
    $assignee === 'none'                  => null,
    ctype_digit($assignee) && $assignee !== '0' => (int) $assignee,
    default                               => false,   // keep as it is
};

if (!$refs) {
    flash_set('error', 'Tick at least one ticket first.');
    redirect($back);
}
if (count($refs) > BULK_MAX) {
    flash_set('error', 'Choose at most ' . BULK_MAX . ' tickets at a time.');
    redirect($back);
}
if ($assigneeId === false && $priority === '') {
    flash_set('error', 'Choose who to assign them to or a new priority, then Apply.');
    redirect($back);
}

$changed = 0;
$same = 0;
$failed = [];
foreach ($refs as $ref) {
    $ticket = find_ticket($ref);
    if (!$ticket || !can_view_ticket($me, $ticket)) {
        $failed[] = $ref . ': not found';
        continue;
    }
    $did = false;
    $problem = '';
    if ($assigneeId !== false) {
        $current = $ticket['assignee_id'] !== null ? (int) $ticket['assignee_id'] : null;
        if ($current === $assigneeId) {
            $same++;
        } elseif (($err = assign_ticket($me, $ticket, $assigneeId)) !== null) {
            $problem = $err;
        } else {
            $did = true;
            $ticket = find_ticket($ref) ?? $ticket;   // the status may have moved on (New -> Assigned)
        }
    }
    if ($priority !== '' && $problem === '') {
        if ($ticket['priority'] === $priority) {
            $same += $assigneeId === false ? 1 : 0;
        } elseif (($err = change_priority($me, $ticket, $priority)) !== null) {
            $problem = $err;
        } else {
            $did = true;
        }
    }
    if ($problem !== '') {
        $failed[] = $ref . ': ' . $problem;
    } elseif ($did) {
        $changed++;
    }
}

$msg = $changed === 1 ? '1 ticket changed.' : $changed . ' tickets changed.';
if ($same > 0) {
    $msg .= ' ' . $same . ' already ' . ($same === 1 ? 'was' : 'were') . ' like that.';
}
if ($failed) {
    $msg .= ' Not changed: ' . implode('; ', array_slice($failed, 0, 3)) . (count($failed) > 3 ? ' (and ' . (count($failed) - 3) . ' more)' : '') . '.';
}
flash_set($failed && $changed === 0 ? 'error' : 'ok', $msg);
redirect($back);
