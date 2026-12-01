<?php
// Knowledge base suggestions (migration 014): Create New Ticket asks with what is typed in the subject
// (app.js, data-kb-suggest) and shows up to three published articles that may answer it. Read-only JSON.
// A "passive" request: typing does not count as activity for the inactivity sign-out.
define('PASSIVE_REQUEST', true);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/lib/tickets.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$me = current_user();
if (!$me || (int) $me['must_change_password'] === 1 || !user_can($me, 'faq.view')) {
    http_response_code(401);
    echo json_encode(['error' => 'signed_out']);
    exit;
}
if (!kb_ready()) {
    echo json_encode(['articles' => []]);
    exit;
}
$q = mb_substr((string) ($_GET['q'] ?? ''), 0, 150);
$out = [];
foreach (kb_suggest($q, 3) as $a) {
    $out[] = ['title' => (string) $a['title'], 'snippet' => kb_snippet((string) $a['body'], 120),
              'url' => url('help.php') . '#kb-' . (int) $a['id']];
}
echo json_encode(['articles' => $out], JSON_UNESCAPED_UNICODE);
