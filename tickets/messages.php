<?php
// Live chat on the ticket page (tickets/view.php): app.js asks every few seconds for the conversation and adds
// only the messages it does not have yet. Same permission checks as the ticket page; internal notes only for staff.
// A "passive" request: it does not count as activity, so the inactivity sign-out still happens on time.
// Read-only, except: while the person is looking at the page (seen=1), new notifications for this ticket are
// marked read, exactly as opening the ticket does (RULES.md §4.4).
define('PASSIVE_REQUEST', true);
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/ticket_ui.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$me = current_user();
if (!$me || (int) $me['must_change_password'] === 1) {
    http_response_code(401);   // signed out (or must change password): the page stops asking
    echo json_encode(['error' => 'signed_out']);
    exit;
}

$ticket = find_ticket((string) ($_GET['ref'] ?? ''));
if (!$ticket || !can_view_ticket($me, $ticket)) {
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
    exit;
}

if (($_GET['seen'] ?? '') === '1') {
    mark_ticket_notifications_read((int) $me['id'], (int) $ticket['id']);
}

$forRequester = is_requester($me, $ticket);
$timeline = ticket_timeline($me, $ticket);
$count = chat_message_count($timeline);

echo json_encode([
    'html'        => chat_thread_html($me, $ticket, $timeline, ticket_attachments($me, $ticket), $forRequester,
                                      ($solution = resolution_note($ticket)) ? (int) $solution['id'] : null),
    'count'       => $count,
    'countText'   => $count . ' message' . ($count === 1 ? '' : 's'),
    'status'      => (string) $ticket['status'],
    'statusLabel' => status_label((string) $ticket['status'], $forRequester),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
