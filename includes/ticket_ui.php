<?php
declare(strict_types=1);

// HTML pieces shared by the ticket pages. Every dynamic value goes through e().
require_once __DIR__ . '/../lib/tickets.php';
require_once __DIR__ . '/icons.php';

function status_badge(string $status, bool $forRequester = false): string
{
    // One fixed colour per status for everyone (UI-REVIEW item 1): New blue, Open cyan, In progress violet,
    // Waiting amber, Escalated orange, Reopened rose, Resolved green, Closed grey, Not approved red.
    $class = match ($status) {
        'new'       => 'badge-info',
        'open'      => 'badge-open',
        'in_progress', 'investigation' => 'badge-progress',
        'assigned'  => 'badge-open',
        'waiting', 'pending_approval', 'pending_team', 'pending_vendor', 'on_hold' => 'badge-warn',
        'rejected'  => 'badge-error',
        'escalated' => 'badge-escalated',
        'reopened'  => 'badge-reopened',
        'resolved'  => 'badge-ok',
        'closed', 'cancelled' => 'badge-off',
        default     => 'badge-off',
    };
    $about = STATUS_DESCRIPTIONS[$status] ?? '';   // what it means, on hover (and on the Help page)
    return '<span class="badge ' . $class . '"' . ($about !== '' ? ' title="' . e($about) . '"' : '') . '>'
         . e(status_label($status, $forRequester)) . '</span>';
}

// Priority as a traffic light (2026-12-15): a red / yellow / green dot and tint, ALWAYS with the priority's name
// ("P1 – Critical"), so the meaning never depends on colour alone. Colours: priority_light() (Settings page).
// $light: show this colour instead (the Settings page preview).
function priority_badge(string $priority, ?string $light = null): string
{
    $light = isset(PRIORITY_LIGHTS[(string) $light]) ? (string) $light : priority_light($priority);
    return '<span class="badge badge-prio badge-light-' . e($light) . '" data-light="' . e($light) . '" title="'
         . e(PRIORITY_LIGHTS[$light] . ': ' . PRIORITY_LIGHT_MEANING[$light]) . '">' . e(priority_label($priority)) . '</span>';
}

// Team and request type shown together, e.g. "ITG · Access Request".
function routing_badge(array $ticket): string
{
    $group = $ticket['support_group'] ?? null;
    return '<span class="badge badge-admin">' . e(support_group_label($group, true)) . '</span> '
         . '<span class="small">' . e(request_type_label($ticket['request_type'] ?? null)) . '</span>';
}

// The small line under a ticket's subject in lists: reference (code font), team badge, request type,
// and optionally the category on its own line. One look everywhere (My Tickets, queue, approvals).
function ticket_meta(array $t, bool $withTeam = true, bool $withCategory = false): string
{
    $out = '<span class="row-meta"><span class="ref">' . e($t['reference']) . '</span>'
         . ($withTeam ? team_badge($t['support_group'] ?? null) : '')
         . '<span>' . e(request_type_label($t['request_type'] ?? null)) . '</span></span>';
    if ($withCategory) {
        $out .= '<span class="row-cat">' . e(category_display($t['category_name'] ?? null, $t['parent_category_name'] ?? null)) . '</span>';
    }
    return $out;
}

// The ticket's support team in that team's own colour (ITG blue, CCG teal, TSG purple, IMS orange).
function team_badge(?string $group): string
{
    if ($group === null || !isset(SUPPORT_GROUPS[$group])) {
        return '<span class="badge badge-off">' . e(support_group_label($group, true)) . '</span>';
    }
    return '<span class="badge badge-team badge-team-' . e(strtolower($group)) . '" title="' . e(SUPPORT_GROUPS[$group]) . '">'
         . e($group) . '</span>';
}

// Ring chart of the person's tickets by status (employee dashboard). Plain SVG drawn here: no library, no script.
// It scales with its box (viewBox), so it redraws at any width. Colours come from the --chart-* tokens via classes.
// $slices: [key => [label, count]] in drawing order, starting at 12 o'clock.
function status_ring(array $slices): string
{
    $total = array_sum(array_column($slices, 1));
    $nonEmpty = count(array_filter($slices, static fn(array $s): bool => $s[1] > 0));
    $gap = $nonEmpty > 1 ? 1.2 : 0.0;   // a thin gap between slices (out of 100)
    $parts = [];
    $said = [];
    $start = 0.0;
    foreach ($slices as $key => [$label, $count]) {
        if ($count > 0) {
            $len = $count / max(1, $total) * 100;
            $draw = max(0.01, $len - $gap);
            $parts[] = '<circle class="ring-slice ring-' . e($key) . '" cx="60" cy="60" r="48" pathLength="100"'
                     . ' stroke-dasharray="' . round($draw, 3) . ' ' . round(100 - $draw, 3) . '"'
                     . ' stroke-dashoffset="' . round(-$start - $gap / 2, 3) . '"/>';
            $start += $len;
        }
        $said[] = $count . ' ' . strtolower($label);
    }
    $alt = 'Your tickets by status: ' . implode(', ', $said) . '.';
    return '<svg class="status-ring" viewBox="0 0 120 120" role="img" aria-label="' . e($alt) . '">'
         . '<circle class="ring-track" cx="60" cy="60" r="48"/>'
         . '<g transform="rotate(-90 60 60)">' . implode('', $parts) . '</g>'
         . '<text class="ring-total" x="60" y="55" text-anchor="middle" dominant-baseline="central">' . (int) $total . '</text>'
         . '<text class="ring-caption" x="60" y="79" text-anchor="middle">' . ($total === 1 ? 'ticket' : 'tickets') . '</text>'
         . '</svg>';
}

function approval_badge(string $status): string
{
    $class = match ($status) {
        'pending'  => 'badge-warn',
        'approved' => 'badge-ok',
        'rejected' => 'badge-error',
        default    => 'badge-off',
    };
    return '<span class="badge ' . $class . '">' . e(approval_label($status)) . '</span>';
}

// An email address that may wrap only after "@" or a dot, never in the middle of a word (UI-REVIEW item 10).
function email_html(string $email): string
{
    return str_replace(['@', '.'], ['@<wbr>', '.<wbr>'], e($email));
}

function ticket_url(string $reference): string
{
    return url_with('tickets/view.php', ['ref' => $reference]);
}

// Due time for lists: "in 3 hours"; a red "Overdue" or amber "Due soon" badge; "Paused" while waiting on the
// requester (Phase 4: due times count office hours only, see lib/sla.php).
function due_tag(array $ticket): string
{
    $state = sla_state($ticket);
    if ($state === null) {
        return '<span class="muted">—</span>';
    }
    if ($state === 'paused') {
        return '<span class="badge badge-off" title="The clock is stopped while the requester answers">Paused</span>';
    }
    $badge = match ($state) {
        'overdue' => '<span class="badge badge-error">Overdue</span> ',
        'at_risk' => '<span class="badge badge-warn">Due soon</span> ',
        default   => '',
    };
    return $badge . time_tag($ticket['due_resolution_at']);
}

// 1-5 stars as text and shapes, e.g. "★★★★☆ 4 out of 5 · Good" (Phase 4 satisfaction rating).
function csat_stars(int $rating): string
{
    $rating = max(1, min(5, $rating));
    return '<span class="csat-stars" aria-hidden="true">' . str_repeat('★', $rating) . '<span class="csat-empty">'
         . str_repeat('★', 5 - $rating) . '</span></span> <span class="csat-text">' . $rating . ' out of 5 · '
         . e(CSAT_LABELS[$rating]) . '</span>';
}

// $prefixed: headings start with team and request type ("ITG Access › Hardware"),
// needed wherever the same heading name appears under several request types.
function category_heading(array $g, bool $prefixed): string
{
    if (!$prefixed || ($g['request_type'] ?? null) === null) {
        return $g['name'];
    }
    return $g['support_group'] . ' ' . explode(' ', REQUEST_TYPES[$g['request_type']] ?? '')[0] . ' › ' . $g['name'];
}

function category_options(array $groups, int $selected, bool $prefixed = false): string
{
    $html = '';
    foreach ($groups as $g) {
        $g['name'] = category_heading($g, $prefixed);
        if (!$g['children']) {
            $html .= '<option value="' . (int) $g['id'] . '"' . ($selected === $g['id'] ? ' selected' : '') . '>'
                   . e($g['name']) . '</option>';
            continue;
        }
        $html .= '<optgroup label="' . e($g['name']) . '">';
        foreach ($g['children'] as $c) {
            $html .= '<option value="' . (int) $c['id'] . '"' . ($selected === $c['id'] ? ' selected' : '') . '>'
                   . e($c['name']) . '</option>';
        }
        $html .= '</optgroup>';
    }
    return $html;
}

// The attachment field. Without JavaScript: a plain file picker. With JavaScript (app.js, Part C): files can also be
// dragged onto the box or pasted with Ctrl+V (screenshots), the chosen files are listed with a remove button, and
// adding files keeps the ones already chosen. The same type and size rules apply; the server checks them again.
function file_field(string $id = 'attachments'): string
{
    return '<div class="file-field" data-file-field>'
         . '<label for="' . e($id) . '">Attachments <span class="muted">(optional)</span></label>'
         . '<div class="file-drop" data-file-drop>'
         . '<input id="' . e($id) . '" name="attachments[]" type="file" multiple accept="' . e(upload_accept_attr()) . '"'
         . ' aria-describedby="' . e($id) . '-hint ' . e($id) . '-drop" data-max-files="' . (int) cfg('upload_max_files') . '"'
         . ' data-max-mb="' . (int) cfg('upload_max_mb') . '">'
         . '<p class="file-drop-hint" id="' . e($id) . '-drop" data-drop-hint hidden>' . icon('file-plus', 16)
         . ' Drag files here, or paste a screenshot with <kbd>Ctrl</kbd> + <kbd>V</kbd></p>'
         . '</div>'
         . '<ul class="file-list" data-file-list hidden aria-label="Files to attach"></ul>'
         . '<p class="hint" id="' . e($id) . '-hint">' . e(upload_hint()) . '</p>'
         . '<p class="hint file-problem" role="alert" hidden></p>'
         . '<p class="visually-hidden" role="status" data-file-status></p>'
         . '</div>';
}

function attachment_list(array $attachments): string
{
    if (!$attachments) {
        return '';
    }
    $html = '<ul class="attachments" aria-label="Attachments">';
    foreach ($attachments as $a) {
        $html .= '<li><a href="' . e(url_with('tickets/download.php', ['id' => (int) $a['id']])) . '" download>'
               . e($a['original_name']) . '</a>'
               . ' <span class="muted small">' . e(format_bytes((int) $a['size_bytes'])) . '</span></li>';
    }
    return $html . '</ul>';
}

// One line of timeline text, e.g. "Alex Tan changed the status from New to In progress".
function event_text(array $ev, bool $forRequester): string
{
    $who = '<strong>' . e($ev['actor_name'] ?? 'System') . '</strong>';
    $old = (string) $ev['old_value'];
    $new = (string) $ev['new_value'];
    return match ($ev['event']) {
        'created'          => $who . ' raised this ticket',
        'status_changed'   => $who . ' changed the status from ' . e(status_label($old, $forRequester))
                              . ' to ' . e(status_label($new, $forRequester)),
        'assigned'         => $new === ''
                              ? $who . ' unassigned ' . e($old)
                              : (!isset($ev['actor_name'])   // no person: auto-assign by expertise (migration 015)
                                  ? 'Assigned automatically to <strong>' . e($new) . '</strong>, the specialist for this kind of ticket'
                                  : $who . ' assigned the ticket to <strong>' . e($new) . '</strong>'),
        'priority_changed' => $who . ' changed the priority from ' . e(priority_label($old)) . ' to ' . e(priority_label($new)),
        'category_changed' => $who . ' changed the category from ' . e($old) . ' to ' . e($new),
        'approval_requested' => 'This request needs IT Manager/Admin approval before it goes to '
                              . e(support_group_label($new, true)) . ' support',
        'approved'         => $who . ' approved this request and sent it to ' . e(support_group_label($new, true)) . ' support',
        'rejected'         => $who . ' did not approve this request',
        'escalated'        => $who . ' escalated the ticket to <strong>' . e($new) . '</strong> (' . e($old) . ')',
        'rated'            => $who . ' rated the help ' . (int) $new . ' out of 5',
        'auto_closed'      => 'The ticket was closed automatically: no reply after it was resolved',
        'merged_into'      => $who . ' joined this ticket to <strong>' . e($new) . '</strong>: the same problem, handled there',
        'merged_from'      => $forRequester ? 'Another report of the same problem was joined to this ticket'
                              : $who . ' merged <strong>' . e($new) . '</strong> into this ticket (the same problem)',
        'transferred'      => $who . ' moved the ticket from ' . e(support_group_label($old, true)) . ' support to <strong>'
                              . e(support_group_label($new, true)) . ' support</strong>',
        'asset_linked'     => $new !== '' ? $who . ' linked the asset <strong>' . e($new) . '</strong>' : $who . ' removed the linked asset',
        default            => $who . ' updated the ticket',
    };
}

// The filter tabs above a list. $tabs: key => label; $counts optional key => number.
function filter_tabs(string $path, string $param, string $current, array $tabs, array $keep, array $counts = []): string
{
    $html = '<nav class="tabs" aria-label="Filter">';
    foreach ($tabs as $key => $label) {
        $href = url_with($path, [$param => $key] + $keep);
        $html .= '<a href="' . e($href) . '"' . ($key === $current ? ' aria-current="page"' : '') . '>' . e($label)
               . (isset($counts[$key]) ? ' <span class="count">' . (int) $counts[$key] . '</span>' : '') . '</a>';
    }
    return $html . '</nav>';
}

// ---------- Progress tracker (ticket page, Figma stepsFor) ----------
// Submitted → Approval (only when needed) → Assigned → In progress → Fixed. Each step is 'done', 'current',
// 'waiting' (current, and the requester has to act), 'failed' (Not approved / Cancelled), 'todo' or 'skipped'.
// Dates come from the ticket and its timeline. Returns [[key, label, state, sub-line], ...].
function ticket_progress_steps(array $t, array $timeline, bool $forRequester): array
{
    $first = static function (callable $match) use ($timeline): ?string {
        foreach ($timeline as $item) {
            if ($item['kind'] === 'event' && $match($item['row'])) {
                return (string) $item['row']['created_at'];
            }
        }
        return null;
    };
    $when = static fn(?string $d): string => $d ? date('M j, g:i A', (int) strtotime($d)) : '';
    $status = (string) $t['status'];
    $needsApproval = (int) $t['requires_approval'] === 1;
    $team = $t['support_group'] ? $t['support_group'] . ' support' : 'the support team';
    $assignedAt = $first(fn($e) => $e['event'] === 'assigned' && (string) $e['new_value'] !== '');
    $workAt = $first(fn($e) => $e['event'] === 'status_changed' && in_array($e['new_value'], ['in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold', 'escalated'], true));
    $resolvedAt = $t['resolved_at'] ?: $first(fn($e) => $e['event'] === 'status_changed' && $e['new_value'] === 'resolved');
    $autoClosed = $first(fn($e) => $e['event'] === 'auto_closed') !== null;

    $keys = array_merge(['submitted'], $needsApproval ? ['approval'] : [], ['assigned', 'progress', 'fixed']);
    $current = match ($status) {
        'pending_approval', 'rejected' => 'approval',
        'new'                          => 'assigned',
        'open', 'assigned', 'in_progress', 'investigation', 'waiting', 'pending_team', 'pending_vendor', 'on_hold',
        'escalated', 'reopened' => 'progress',
        'resolved'                     => 'fixed',
        'closed'                       => 'end',
        'cancelled'                    => ($needsApproval && $t['approval_status'] === 'pending' ? 'approval' : 'assigned'),
        default                        => 'assigned',
    };
    $idx = $current === 'end' ? count($keys) : (int) array_search($current, $keys, true);
    $stopped = in_array($status, ['rejected', 'cancelled'], true);

    $steps = [];
    foreach ($keys as $i => $k) {
        $state = $i < $idx ? 'done' : ($i === $idx ? 'current' : 'todo');
        if ($stopped && $i > $idx) {
            $state = 'skipped';
        }
        $label = ['submitted' => 'Submitted', 'approval' => 'Approval', 'assigned' => 'Assigned',
                  'progress' => 'In progress', 'fixed' => 'Fixed'][$k];
        $sub = '';
        $by = static fn(): string => trim(($t['approver_name'] ? 'by ' . $t['approver_name'] . ' · ' : '') . $when($t['approval_decided_at']), ' ·');
        switch ($k) {
            case 'submitted':
                $sub = $when((string) $t['created_at']);
                break;
            case 'approval':
                if ($status === 'rejected') {
                    [$state, $label, $sub] = ['failed', 'Not approved', $by()];
                } elseif ($t['approval_status'] === 'approved') {
                    $sub = $by();
                } elseif ($state === 'current') {
                    $sub = 'Waiting for IT Manager/Admin';
                }
                break;
            case 'assigned':
                if ($state === 'done') {
                    $sub = trim(($t['assignee_name'] ?? '') . ($assignedAt ? ' · ' . $when($assignedAt) : ''), ' ·');
                } elseif ($state === 'current') {
                    $sub = $t['assignee_id'] === null ? 'Waiting to be picked up by ' . $team : 'Waiting for ' . $team;
                }
                break;
            case 'progress':
                if ($state === 'current') {
                    [$state, $sub] = match ($status) {
                        'open'      => ['current', 'Starting soon'],
                        'assigned'  => ['current', 'Assigned: starting soon'],
                        'investigation'  => ['current', 'Looking into the cause'],
                        'pending_team'   => ['current', $forRequester ? 'Another team is helping' : 'Waiting on another team / expert'],
                        'pending_vendor' => ['current', $forRequester ? 'Waiting for a supplier' : 'Waiting on the vendor'],
                        'on_hold'   => ['current', 'On hold for now'],
                        'waiting'   => ['waiting', $forRequester ? 'Waiting on you: please reply' : 'Waiting on requester'],
                        'escalated' => ['current', 'Escalated to a specialist'],
                        'reopened'  => ['current', 'Reopened: looking at it again'],
                        default     => ['current', 'Being worked on'],
                    };
                } elseif ($state === 'done') {
                    $sub = $when($workAt);
                }
                break;
            case 'fixed':
                if ($status === 'resolved') {
                    [$state, $sub] = $forRequester ? ['waiting', 'Please confirm it is fixed'] : ['current', 'Waiting for the requester to confirm'];
                } elseif ($status === 'closed') {
                    $sub = ($autoClosed ? 'Closed automatically' : 'Closed') . ($resolvedAt ? ' · fixed ' . $when($resolvedAt) : '');
                }
                break;
        }
        if ($status === 'cancelled' && $k === $current) {
            [$state, $label, $sub] = ['failed', 'Cancelled', $when($t['closed_at'])];
        }
        $steps[] = [$k, $label, $state, $sub];
    }
    return $steps;
}

function progress_tracker(array $steps): string
{
    $words = ['done' => 'done', 'current' => 'current step', 'waiting' => 'current step, action needed',
              'failed' => 'stopped here', 'todo' => 'not reached yet', 'skipped' => 'will not happen'];
    $html = '<ol class="stepper">';
    foreach ($steps as $n => [$key, $label, $state, $sub]) {
        $mark = match ($state) {
            'done'    => icon('check', 14),
            'failed'  => icon('x', 14),
            'waiting' => icon('alert-circle', 14),
            default   => (string) ($n + 1),
        };
        $html .= '<li class="step step-' . e($state) . '"' . (in_array($state, ['current', 'waiting'], true) ? ' aria-current="step"' : '') . '>'
               . '<span class="step-dot" aria-hidden="true">' . $mark . '</span>'
               . '<span class="step-text"><b>' . e($label) . '</b>'
               . '<span class="visually-hidden"> (' . e($words[$state]) . ')</span>'
               . ($sub !== '' ? '<small>' . e($sub) . '</small>' : '') . '</span></li>';
    }
    return $html . '</ol>';
}

// ---------- Ticket conversation (tickets/view.php and the live poll tickets/messages.php) ----------
// The thread as <li> items: the original request, then replies and events, with a separator when the day changes.
// Every item has a stable data-key, so the page can add only what is new when it polls.
function chat_thread_html(array $me, array $ticket, array $timeline, array $attachments, bool $forRequester,
                          ?int $solutionId = null): string
{
    $clock = static fn(string $d): string => '<time datetime="' . e(date('c', (int) strtotime($d))) . '" title="'
        . e(fmt_datetime($d)) . '">' . e(date('g:i A', (int) strtotime($d))) . '</time>';
    $initial = static fn(?string $name): string => e(mb_strtoupper(mb_substr((string) $name, 0, 1)));
    $lastDay = '';
    $dayBreak = static function (string $d) use (&$lastDay): string {
        $day = date('Y-m-d', (int) strtotime($d));
        if ($day === $lastDay) {
            return '';
        }
        $lastDay = $day;
        $label = match (true) {
            $day === date('Y-m-d')                     => 'Today',
            $day === date('Y-m-d', strtotime('-1 day')) => 'Yesterday',
            default => date($day >= date('Y') . '-01-01' ? 'l, F j' : 'F j, Y', (int) strtotime($d)),
        };
        return '<li class="chat-day" data-key="day-' . e($day) . '"><span>' . e($label) . '</span></li>';
    };

    $mineRequest = (int) $ticket['requester_id'] === (int) $me['id'];
    $html = $dayBreak((string) $ticket['created_at'])
          . '<li class="msg msg-request' . ($mineRequest ? ' msg-mine' : '') . '" data-key="req"><div class="request-card">'
          . '<div class="request-card-head"><span class="avatar" aria-hidden="true">' . $initial($ticket['requester_name']) . '</span><div>'
          . '<strong>' . ($mineRequest ? 'You' : e($ticket['requester_name'])) . '</strong> <span class="msg-tag">Original request</span> '
          . '<span class="msg-time">' . $clock((string) $ticket['created_at']) . '</span></div></div>'
          . '<div class="msg-body">' . nl2br(e($ticket['description'])) . '</div>'
          . (!empty($ticket['justification'])
              ? '<div class="justification"><strong>Business justification</strong><p>' . nl2br(e($ticket['justification'])) . '</p></div>' : '')
          . attachment_list($attachments[0] ?? []) . '</div></li>';

    foreach ($timeline as $item) {
        $row = $item['row'];
        if ($item['kind'] === 'event') {
            if ($row['event'] === 'created' || $row['event'] === 'solution_note') {
                continue;
            }
            $html .= $dayBreak((string) $row['created_at'])
                   . '<li class="chat-event" data-key="e' . (int) $row['id'] . '"><span>' . event_text($row, $forRequester)
                   . ' · ' . $clock((string) $row['created_at']) . '</span></li>';
            continue;
        }
        $internal = (int) $row['is_internal'] === 1;
        $byStaff = in_array($row['author_role'], STAFF_ROLES, true);
        $byManager = in_array($row['author_role'], APPROVER_ROLES, true);
        $mine = (int) $row['author_id'] === (int) $me['id'];
        $tag = $byManager ? '<span class="msg-tag">IT Manager/Admin</span> ' : ($byStaff ? '<span class="msg-tag">Support team</span> ' : '');
        $isSolution = $solutionId !== null && (int) $row['id'] === $solutionId;
        if ($isSolution) {
            $tag .= '<span class="msg-tag msg-tag-solution">' . icon('check-circle', 12) . ' Solution</span> ';
        }
        $html .= $dayBreak((string) $row['created_at'])
               . '<li class="msg ' . ($mine ? 'msg-mine' : 'msg-theirs') . ($internal ? ' msg-internal' : '') . ($byStaff ? ' msg-staff' : '')
               . ($isSolution ? ' msg-solution' : '')
               . '" data-key="c' . (int) $row['id'] . '"' . ($mine ? ' data-mine' : '') . '>'
               . (!$mine ? '<span class="avatar" aria-hidden="true">' . $initial($row['author_name']) . '</span>' : '')
               . '<div class="msg-stack"><div class="msg-meta"><strong>' . ($mine ? 'You' : e($row['author_name'])) . '</strong> '
               . $tag . '<span class="msg-time">' . $clock((string) $row['created_at']) . '</span></div>'
               . '<div class="msg-bubble">'
               . ($internal ? '<p class="msg-internal-tag">' . icon('lock', 13) . ' Internal note · only support staff see this</p>' : '')
               . '<div class="msg-body">' . nl2br(e($row['body'])) . '</div>'
               . attachment_list($attachments[(int) $row['id']] ?? [])
               . '</div></div></li>';
    }
    return $html;
}

// Messages in the thread (the request itself counts as one).
function chat_message_count(array $timeline): int
{
    return 1 + count(array_filter($timeline, fn($i) => $i['kind'] !== 'event'));
}
