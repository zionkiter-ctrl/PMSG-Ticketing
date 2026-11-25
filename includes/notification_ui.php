<?php
declare(strict_types=1);

// HTML for notifications (bell panel in header.php, notifications.php, the employee dashboard).
// Opening an item is a small POST form (RULES.md §4.4: links never change data): notifications.php marks it
// read and goes to the ticket.
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/../lib/notifications.php';

// One notification. $compact: bell / dashboard (no reference line).
function notification_item(array $n, bool $compact = false): string
{
    $unread = (int) $n['is_read'] === 0;
    $ref = (string) ($n['reference'] ?? '');
    $meta = (!$compact && $ref !== '' ? '<span class="ref">' . e($ref) . '</span> · ' : '') . time_tag($n['created_at']);
    return '<form method="post" action="' . e(url('notifications.php')) . '" class="note-item' . ($unread ? ' is-unread' : '') . '">'
         . csrf_field()
         . '<input type="hidden" name="action" value="open"><input type="hidden" name="id" value="' . (int) $n['id'] . '">'
         . '<button type="submit" class="note-open">'
         . '<span class="note-icon note-' . e($n['type']) . '">' . icon(notification_icon((string) $n['type']), 16) . '</span>'
         . '<span class="note-text"><strong>' . e(notification_title((string) $n['type'])) . '</strong>'
         . '<span class="note-msg">' . e($n['message']) . '</span>'
         . '<small class="note-meta">' . $meta . '</small></span>'
         . ($unread ? '<span class="note-dot"><span class="visually-hidden">Unread</span></span>' : '')
         . '</button></form>';
}

// The bell drop-down's list: the latest few, or "You're all caught up". Same HTML for the page and the live poll.
function bell_list_html(array $notes): string
{
    if (!$notes) {
        return '<p class="bell-empty">' . icon('check-circle', 22) . '<strong>You\'re all caught up</strong></p>';
    }
    $html = '<div class="bell-list">';
    foreach ($notes as $n) {
        $html .= notification_item($n, true);
    }
    return $html . '</div>';
}

// "Mark all as read" form. $back: the page to return to (app path from REQUEST_URI).
function notification_read_all_form(string $back, string $class = 'link-btn'): string
{
    return '<form method="post" action="' . e(url('notifications.php')) . '" class="note-readall">' . csrf_field()
         . '<input type="hidden" name="action" value="read_all"><input type="hidden" name="back" value="' . e($back) . '">'
         . '<button type="submit" class="' . e($class) . '">' . icon('check', 15) . ' Mark all as read</button></form>';
}
