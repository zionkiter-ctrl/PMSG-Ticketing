<?php
// Live bell (module 3): app.js asks about every 30 seconds, while the page is visible, for the unread count, the
// bell list and anything new since the last check. Read-only. A "passive" request: it does not count as activity,
// so the inactivity sign-out still happens on time. Only the person's own notifications.
define('PASSIVE_REQUEST', true);
require __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/notification_ui.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$me = current_user();
if (!$me || (int) $me['must_change_password'] === 1) {
    http_response_code(401);   // signed out (or must change password): the page stops asking
    echo json_encode(['error' => 'signed_out']);
    exit;
}
$uid = (int) $me['id'];
$since = max(0, (int) ($_GET['since'] ?? 0));
// Where "Mark all as read" returns to: the page the bell is on (checked again by safe_back() when it is posted).
$back = (string) ($_GET['back'] ?? '');
if (!preg_match('~^/[^\s"<>]{0,300}$~', $back)) {
    $back = '';
}

// The newest id first, then everything else: a notification saved meanwhile is simply picked up next time.
$latest = max($since, latest_notification_id($uid));
$unread = unread_notification_count($uid);
// Unread notifications since the last check, for the pop-up. It looks 50 ids further back, because a ticket change
// saved in a slower transaction can get a lower id than one already seen; app.js remembers which ids it has shown.
$from = max(0, $since - 50);
$st = db()->prepare('SELECT n.id, n.type, n.message, t.reference
                     FROM notifications n LEFT JOIN tickets t ON t.id = n.ticket_id
                     WHERE n.user_id = ? AND n.id > ? AND n.id <= ? AND n.is_read = 0 ORDER BY n.id DESC LIMIT 50');
$st->execute([$uid, $from, $latest]);
$fresh = array_map(static fn(array $n): array => [
    'id'        => (int) $n['id'],
    'title'     => notification_title((string) $n['type']),
    'message'   => (string) $n['message'],
    'reference' => (string) ($n['reference'] ?? ''),
    'url'       => $n['reference'] ? url_with('tickets/view.php', ['ref' => (string) $n['reference']]) : url('notifications.php'),
], $st->fetchAll());

$st = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND id > ? AND id <= ? AND is_read = 0');
$st->execute([$uid, $since, $latest]);
$freshCount = (int) $st->fetchColumn();   // the real number of new ones (the list above stops at 50)

// Admins with email in test mode: new emails in the Test mailbox (count for the menu, newest for the pop-up).
$mail = null;
if ($me['role'] === 'admin' && mail_test_mode()) {
    require_once __DIR__ . '/lib/mailer.php';
    $mail = mailbox_unread($uid);
}

echo json_encode([
    'mail'        => $mail,
    'unread'      => $unread,
    'latest'      => $latest,
    'listHtml'    => bell_list_html(own_notifications($uid, false, 1, 5)),
    'readAllHtml' => $unread > 0 && $back !== '' ? notification_read_all_form($back) : '',
    'fresh'       => $fresh,
    'freshCount'  => $freshCount,
    'allUrl'      => url('notifications.php'),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
