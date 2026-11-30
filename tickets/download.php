<?php
// Serves an attachment after the same permission check as the ticket page (RULES.md §4.6).
require __DIR__ . '/../includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/../lib/tickets.php';

$st = db()->prepare(
    'SELECT a.original_name, a.stored_name, a.mime, a.size_bytes, a.comment_id, c.is_internal,
            t.reference, t.requester_id, t.status, t.support_group, t.approval_status, t.requires_approval
     FROM ticket_attachments a
     JOIN tickets t ON t.id = a.ticket_id
     LEFT JOIN ticket_comments c ON c.id = a.comment_id
     WHERE a.id = ?'
);
$st->execute([(int) ($_GET['id'] ?? 0)]);
$file = $st->fetch();

$allowed = $file
    && can_view_ticket($me, $file)
    && ((int) ($file['is_internal'] ?? 0) === 0 || is_staff($me));
if (!$allowed) {
    if ($file) {
        audit('attachment_access_denied', null, (string) $file['reference']);
    }
    not_found();
}

$path = attachment_path((string) $file['stored_name']);
if ($path === null) {
    error_log('[ticketing] attachment file missing for ' . $file['reference']);
    not_found();
}

// ASCII fallback for old browsers, plus the exact UTF-8 name (RFC 6266).
$name = (string) $file['original_name'];
$ascii = (string) preg_replace('/[^A-Za-z0-9._ -]/', '_', $name);
header('Content-Type: ' . $file['mime']);
header('Content-Length: ' . (string) filesize($path));
header('Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name));
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
while (ob_get_level() > 0) {
    ob_end_clean();
}
readfile($path);
