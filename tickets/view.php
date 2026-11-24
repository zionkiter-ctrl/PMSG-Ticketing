<?php
// One ticket: details, timeline, replies, and (for support staff) assignment and workflow controls.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/../includes/ticket_ui.php';

$ref = (string) ($_GET['ref'] ?? '');
$ticket = find_ticket($ref);
if (!$ticket || !can_view_ticket($me, $ticket)) {
    if ($ticket) {
        audit('ticket_access_denied', null, $ref);
    }
    not_found();   // 404, not 403, so references cannot be probed (RULES.md §4.3)
}
$ref = (string) $ticket['reference'];
$self = 'tickets/view.php?ref=' . rawurlencode($ref);
// Seeing the ticket = its notifications are read (the one GET exception, RULES.md §4.4). Only the viewer's own marks.
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    mark_ticket_notifications_read((int) $me['id'], (int) $ticket['id']);
}
$staff = is_staff($me);
// "ITG support", "TSG support", ... (older tickets without a team: "the support team")
$supportName = $ticket['support_group'] ? $ticket['support_group'] . ' support' : 'the support team';

$error = '';
$p4 = phase4_ready();          // Phase 4 (migration 009): rating, escalation, office-hours SLA
$openBox = '';                 // a folded form to show open again after a mistake ('confirm-fixed', 'escalate')
$replyBody = '';
$replyInternal = false;
$approvalComment = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post_was_too_large()) {
        $error = 'Your attachments are too large to send together. Attach fewer or smaller files and try again.';
    } else {
        csrf_check();
        $action = (string) ($_POST['action'] ?? '');
        $done = '';   // success message

        switch ($action) {
            case 'reply':
            case 'reopen':
                $replyBody = clean_text((string) ($_POST['body'] ?? ''));
                $replyInternal = $staff && !empty($_POST['internal']);
                $files = uploaded_files('attachments');
                [$valid, $fileError] = validate_uploads($files);
                if ($fileError !== null) {
                    $error = $fileError;
                } elseif ($action === 'reopen') {
                    $error = (string) reopen_ticket($me, $ticket, $replyBody, $valid);
                    $done = 'The ticket was reopened and ' . $supportName . ' can see your message.';
                } else {
                    $setStatus = $staff ? (string) ($_POST['set_status'] ?? '') : '';
                    $error = (string) add_reply($me, $ticket, $replyBody, $replyInternal, $valid, $setStatus);
                    $done = $replyInternal ? 'Internal note added. Only support staff can see it.' : 'Your reply was added.';
                    if ($setStatus !== '') {
                        $done .= ' Status is now ' . status_label($setStatus) . '.';
                    }
                }
                if ($error !== '' && $files) {
                    $error .= ' For your security, choose your attachments again.';
                }
                break;

            case 'assign':
                $who = (string) ($_POST['assignee'] ?? '');
                $assigneeId = $who === 'me' ? (int) $me['id'] : ((int) $who ?: null);
                $error = (string) assign_ticket($me, $ticket, $assigneeId);
                $done = $assigneeId === null ? 'The ticket is now unassigned.'
                      : ($assigneeId === (int) $me['id'] ? 'You are now assigned to this ticket.' : 'The ticket was assigned.');
                break;

            case 'status':
                $to = (string) ($_POST['status'] ?? '');
                $error = (string) change_status($me, $ticket, $to);
                $done = 'Status changed to ' . status_label($to) . '.';
                break;

            case 'priority':
                $p = (string) ($_POST['priority'] ?? '');
                $error = (string) change_priority($me, $ticket, $p);
                $done = 'Priority changed to ' . priority_label($p) . '. Due times were updated.';
                break;

            case 'category':
                $error = (string) change_category($me, $ticket, (int) ($_POST['category_id'] ?? 0));
                $done = 'Category updated.';
                break;

            case 'approve':
            case 'reject':
                $approvalComment = clean_text((string) ($_POST['approval_comment'] ?? ''));
                $error = (string) decide_approval($me, $ticket, $action === 'approve', $approvalComment);
                $team = support_group_label($ticket['support_group'], true);
                $done = $action === 'approve'
                    ? "Approved. Ticket {$ref} is now with {$team} support."
                    : "Ticket {$ref} was not approved. The requester can see your reason.";
                break;

            case 'confirm_fixed':
                $rating = isset($_POST['rating']) ? (int) $_POST['rating'] : null;
                $error = (string) confirm_fixed($me, $ticket, $rating, clean_text((string) ($_POST['csat_comment'] ?? '')));
                $openBox = 'confirm-fixed';
                $done = "Thank you for confirming. Ticket {$ref} is now closed.";
                break;

            case 'escalate':
                $error = (string) escalate_ticket($me, $ticket, (string) ($_POST['level'] ?? ''), (int) ($_POST['responsible'] ?? 0),
                    clean_text((string) ($_POST['reason'] ?? '')), (string) ($_POST['target'] ?? ''));
                $done = "Ticket {$ref} was escalated. The responsible person and the IT Manager/Admin were told.";
                $openBox = 'escalate';
                break;

            case 'cancel':
                $error = (string) cancel_ticket($me, $ticket);
                $done = "Ticket {$ref} was cancelled.";
                break;

            default:
                $error = 'That action is not available.';
        }

        if ($error === '') {
            flash_set('ok', $done);
            redirect($self);
        }
        // Someone else changed it: reload so the page shows the current state.
        if ($error === TICKET_CONFLICT) {
            flash_set('error', $error);
            redirect($self);
        }
    }
}

$forRequester = is_requester($me, $ticket);
$timeline = ticket_timeline($me, $ticket);
$attachments = ticket_attachments($me, $ticket);
$canEdit = can_edit_ticket($me, $ticket);
$canReply = can_reply($me, $ticket);
$transitions = array_values(array_filter(STAFF_TRANSITIONS[$ticket['status']] ?? [], fn($s) => $s !== 'closed'));
$category = category_display($ticket['category_name'], $ticket['parent_category_name']);
$assignedToMe = (int) ($ticket['assignee_id'] ?? 0) === (int) $me['id'];
$canApprove = can_approve_ticket($me, $ticket);
$escalatedName = '';
if (!empty($ticket['escalated_to'])) {
    $st = db()->prepare('SELECT full_name FROM users WHERE id = ?');
    $st->execute([(int) $ticket['escalated_to']]);
    $escalatedName = (string) $st->fetchColumn();
}
$asApprover = !$forRequester && ($me['role'] === 'it_manager' || $canApprove);   // came here to approve

$page_title = $ref;
$nav = $forRequester ? 'mine' : ($asApprover ? 'approvals' : ($staff ? 'queue' : 'mine'));
require __DIR__ . '/../includes/header.php';
?>
<?php /* Back to the list you came from; if the page was opened directly, to the list that fits your role. */ ?>
<?= back_button($asApprover ? 'tickets/approvals.php' : (($staff && !$forRequester) ? 'tickets/queue.php' : 'tickets/mine.php')) ?>

<?php
// The one clear next step for this person and state (UI-REVIEW item 2). Links jump to the form on this page.
$nextStep = '';
if ($forRequester && $ticket['status'] === 'waiting' && $canReply) {
    $nextStep = '<a class="btn btn-hero" href="#reply" data-focus-target="body">' . icon('message', 16) . ' Reply to ' . e($supportName) . '</a>';
} elseif ($forRequester && $ticket['status'] === 'resolved' && $p4) {
    $nextStep = '<a class="btn btn-hero" href="#confirm-fixed" data-open-details="confirm-fixed">' . icon('check-circle', 16) . ' Confirm the fix</a>';
} elseif ($canApprove) {
    $nextStep = '<a class="btn btn-hero" href="#approve" data-focus-target="approval_comment">' . icon('clipboard-check', 16) . ' Review this request</a>';
} elseif ($canEdit && $ticket['assignee_id'] === null) {
    $nextStep = '<form method="post" action="' . e(url($self)) . '" class="inline">' . csrf_field()
              . '<input type="hidden" name="action" value="assign"><input type="hidden" name="assignee" value="me">'
              . '<button type="submit" class="btn btn-hero">' . icon('user-check', 16) . ' Pick up this ticket</button></form>';
} elseif ($staff && $assignedToMe && $canReply && in_array($ticket['status'], ['new', 'open', 'in_progress', 'reopened', 'escalated'], true)) {
    $nextStep = '<a class="btn btn-hero" href="#reply" data-focus-target="body">' . icon('message', 16) . ' Reply to ' . e($ticket['requester_name']) . '</a>';
}

// Conversation helpers: clock time on each message, a separator when the day changes.
$clock = static fn(string $d): string => '<time datetime="' . e(date('c', (int) strtotime($d))) . '" title="' . e(fmt_datetime($d)) . '">'
    . e(date('g:i A', (int) strtotime($d))) . '</time>';
$dayLabel = static function (string $d): string {
    $day = date('Y-m-d', (int) strtotime($d));
    if ($day === date('Y-m-d')) return 'Today';
    if ($day === date('Y-m-d', strtotime('-1 day'))) return 'Yesterday';
    return date($day >= date('Y') . '-01-01' ? 'l, F j' : 'F j, Y', (int) strtotime($d));
};
$initial = static fn(?string $name): string => e(mb_strtoupper(mb_substr((string) $name, 0, 1)));
$lastDay = '';
$dayBreak = static function (string $d) use (&$lastDay, $dayLabel): string {
    $day = date('Y-m-d', (int) strtotime($d));
    if ($day === $lastDay) return '';
    $lastDay = $day;
    return '<li class="chat-day" role="presentation"><span>' . e($dayLabel($d)) . '</span></li>';
};
$messageCount = 1 + count(array_filter($timeline, fn($i) => $i['kind'] !== 'event'));
$teamShort = support_group_label($ticket['support_group'], true);
$mineRequest = (int) $ticket['requester_id'] === (int) $me['id'];
?>
<header class="page-head dash-hero ticket-hero">
  <div class="ticket-hero-main">
    <p class="ticket-hero-ref"><span class="ref"><?= e($ref) ?></span><span class="dot" aria-hidden="true">·</span><?= e(support_group_label($ticket['support_group'])) ?></p>
    <h1><?= e($ticket['subject']) ?></h1>
    <p class="ticket-hero-meta">
      <span class="head-badges"><?= status_badge($ticket['status'], $forRequester) ?> <?= priority_badge($ticket['priority']) ?></span>
      <span>Raised by <?= $forRequester ? '<strong>you</strong>' : '<strong>' . e($ticket['requester_name']) . '</strong>' ?> · <?= time_tag($ticket['created_at']) ?></span>
    </p>
  </div>
  <?php if ($nextStep !== ''): ?><div class="hero-actions next-step"><?= $nextStep ?></div><?php endif; ?>
</header>

<?php /* Progress tracker (Figma stepsFor): where the ticket is, in plain steps. */ ?>
<section class="panel progress-panel" aria-label="Progress of this ticket">
  <?= progress_tracker(ticket_progress_steps($ticket, $timeline, $forRequester)) ?>
</section>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($forRequester && $ticket['status'] === 'pending_approval'): ?>
  <div class="notice notice-warn" role="status">This request is waiting for IT Manager/Admin approval. Once approved it goes to
    <?= e($teamShort) ?> support. You can add details below, or cancel it if you no longer need it.</div>
<?php elseif ($ticket['status'] === 'rejected'): ?>
  <div class="notice notice-error" role="status"><strong>Not approved</strong><?= $ticket['approver_name'] ? ' by ' . e($ticket['approver_name']) : '' ?>.
    <?= $ticket['approval_comment'] ? 'Reason: ' . e($ticket['approval_comment']) : '' ?>
    <?php if ($forRequester): ?><a href="<?= e(url('tickets/new.php')) ?>">Raise a new ticket</a> if you need to ask again.<?php endif; ?></div>
<?php elseif ($forRequester && $ticket['status'] === 'waiting'): ?>
  <div class="notice notice-warn" role="status"><?= e(ucfirst($supportName)) ?> is waiting for your answer. Reply below to continue.</div>
<?php elseif ($forRequester && $ticket['status'] === 'resolved'): ?>
  <div class="notice notice-ok resolve-ask" role="status">
    <div>
      <strong>Is it fixed?</strong> <?= e(ucfirst($supportName)) ?> marked this as resolved<?= $ticket['resolved_at'] ? ' ' . time_tag($ticket['resolved_at']) : '' ?>.
      If everything works again, confirm it to close the ticket.
    </div>
    <div class="resolve-actions">
      <?php if ($p4): ?>
        <a href="#confirm-fixed" class="btn" data-open-details="confirm-fixed">Yes, it's fixed</a>
      <?php else: ?>
      <form method="post" action="<?= e(url($self)) ?>" data-busy-form
            data-confirm="Close ticket <?= e($ref) ?>? After this you can't reply to it or reopen it.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirm_fixed">
        <button type="submit" class="btn" data-busy-label="Closing…">Yes, it's fixed</button>
      </form>
      <?php endif; ?>
      <a href="#reopen" class="btn btn-quiet" data-open-details="reopen">Still a problem?</a>
    </div>
  </div>
  <?php if ($p4): /* Figma "Confirm resolution": rate the help, then the ticket closes */ ?>
    <details class="panel confirm-box" id="confirm-fixed"<?= $openBox === 'confirm-fixed' ? ' open' : '' ?>>
      <summary><h2 class="inline-heading">Yes, it's fixed: rate the help and close the ticket</h2></summary>
      <form method="post" action="<?= e(url($self)) ?>" data-busy-form
            data-confirm="Close ticket <?= e($ref) ?>? After this you can't reply to it or reopen it.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="confirm_fixed">
        <fieldset class="stars">
          <legend>How happy are you with the help from <?= e($supportName) ?>?</legend>
          <div class="stars-row">
            <?php for ($r = 5; $r >= 1; $r--): ?>
              <input type="radio" id="csat-<?= $r ?>" name="rating" value="<?= $r ?>" required
                     <?= (int) ($_POST['rating'] ?? 0) === $r ? 'checked' : '' ?>>
              <label for="csat-<?= $r ?>" title="<?= e(CSAT_LABELS[$r]) ?>"><span aria-hidden="true">★</span><span
                     class="visually-hidden"><?= $r ?> out of 5: <?= e(CSAT_LABELS[$r]) ?></span></label>
            <?php endfor; ?>
          </div>
          <p class="hint">1 star = very poor, 5 stars = excellent.</p>
        </fieldset>
        <label for="csat_comment">Anything to add? <span class="muted">(optional)</span></label>
        <textarea id="csat_comment" name="csat_comment" rows="3" maxlength="1000"><?= e(clean_text((string) ($_POST['csat_comment'] ?? ''))) ?></textarea>
        <p class="form-actions"><button type="submit" class="btn" data-busy-label="Closing…"><?= icon('check', 16) ?> Confirm and close</button></p>
      </form>
    </details>
  <?php endif; ?>
<?php elseif ($forRequester && $ticket['status'] === 'escalated'): ?>
  <div class="notice notice-info" role="status">Your ticket was passed to a specialist for more help. You can still reply below.</div>
<?php elseif (in_array($ticket['status'], FINAL_STATUSES, true)): ?>
  <div class="notice notice-info" role="status">This ticket is <?= e(strtolower(status_label($ticket['status']))) ?> and can no longer be changed.
    <a href="<?= e(url('tickets/new.php')) ?>">Raise a new ticket</a> if you need more help.</div>
<?php endif; ?>

<div class="ticket-layout">
  <div class="ticket-main">
    <?php /* Conversation: a messaging-style thread. The request itself is the first card; your messages are on the
             right, everyone else's on the left; status changes and other events are small centred lines. */ ?>
    <section class="panel chat" aria-labelledby="chat-h">
      <header class="chat-head">
        <div class="chat-head-text">
          <h2 id="chat-h">Conversation</h2>
          <p><?= $forRequester ? 'You and ' . e($teamShort) . ' support' : e($ticket['requester_name']) . ' and ' . e($teamShort) . ' support' ?>
            · <?= $messageCount ?> message<?= $messageCount === 1 ? '' : 's' ?></p>
        </div>
        <div class="chat-people" aria-label="People in this conversation">
          <span class="avatar" title="<?= e($ticket['requester_name']) ?> (requester)"><?= $initial($ticket['requester_name']) ?></span>
          <?php if ($ticket['assignee_name']): ?>
            <span class="avatar avatar-staff" title="<?= e($ticket['assignee_name']) ?> (support)"><?= $initial($ticket['assignee_name']) ?></span>
          <?php else: ?>
            <span class="avatar avatar-team" title="<?= e($teamShort) ?> support"><?= e($teamShort) ?></span>
          <?php endif; ?>
        </div>
      </header>

      <div class="chat-log" data-chat-log tabindex="0" role="log" aria-labelledby="chat-h">
        <ol class="chat-list">
          <?= $dayBreak((string) $ticket['created_at']) ?>
          <li class="msg msg-request<?= $mineRequest ? ' msg-mine' : '' ?>">
            <div class="request-card">
              <div class="request-card-head">
                <span class="avatar" aria-hidden="true"><?= $initial($ticket['requester_name']) ?></span>
                <div>
                  <strong><?= $mineRequest ? 'You' : e($ticket['requester_name']) ?></strong>
                  <span class="msg-tag">Original request</span>
                  <span class="msg-time"><?= $clock((string) $ticket['created_at']) ?></span>
                </div>
              </div>
              <div class="msg-body"><?= nl2br(e($ticket['description'])) ?></div>
              <?php if (!empty($ticket['justification'])): ?>
                <div class="justification"><strong>Business justification</strong><p><?= nl2br(e($ticket['justification'])) ?></p></div>
              <?php endif; ?>
              <?= attachment_list($attachments[0] ?? []) ?>
            </div>
          </li>
          <?php foreach ($timeline as $item): $row = $item['row']; ?>
            <?php if ($item['kind'] === 'event'): ?>
              <?php if ($row['event'] === 'created') continue; ?>
              <?= $dayBreak((string) $row['created_at']) ?>
              <li class="chat-event"><span><?= event_text($row, $forRequester) ?> · <?= $clock((string) $row['created_at']) ?></span></li>
            <?php else: $internal = (int) $row['is_internal'] === 1; $byStaff = in_array($row['author_role'], STAFF_ROLES, true);
                        $byManager = in_array($row['author_role'], APPROVER_ROLES, true); $mine = (int) $row['author_id'] === (int) $me['id']; ?>
              <?= $dayBreak((string) $row['created_at']) ?>
              <li class="msg <?= $mine ? 'msg-mine' : 'msg-theirs' ?><?= $internal ? ' msg-internal' : '' ?><?= $byStaff ? ' msg-staff' : '' ?>">
                <?php if (!$mine): ?><span class="avatar" aria-hidden="true"><?= $initial($row['author_name']) ?></span><?php endif; ?>
                <div class="msg-stack">
                  <div class="msg-meta">
                    <strong><?= $mine ? 'You' : e($row['author_name']) ?></strong>
                    <?php if ($byManager): ?><span class="msg-tag">IT Manager/Admin</span>
                    <?php elseif ($byStaff): ?><span class="msg-tag">Support team</span><?php endif; ?>
                    <span class="msg-time"><?= $clock((string) $row['created_at']) ?></span>
                  </div>
                  <div class="msg-bubble">
                    <?php if ($internal): ?><p class="msg-internal-tag"><?= icon('lock', 13) ?> Internal note · only support staff see this</p><?php endif; ?>
                    <div class="msg-body"><?= nl2br(e($row['body'])) ?></div>
                    <?= attachment_list($attachments[(int) $row['id']] ?? []) ?>
                  </div>
                </div>
              </li>
            <?php endif; ?>
          <?php endforeach; ?>
        </ol>
      </div>

      <?php if ($canReply): ?>
        <form method="post" action="<?= e(url($self)) ?>" enctype="multipart/form-data" class="chat-composer reply-form" data-busy-form id="reply"
              data-drop-zone data-warn-unsaved="<?= $error !== '' && $replyBody !== '' ? 'dirty' : '1' ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reply">
          <h2 class="visually-hidden">Reply</h2>
          <div class="composer-box">
            <label for="body" class="visually-hidden">Your message</label>
            <textarea id="body" name="body" rows="2" maxlength="<?= TEXT_MAX ?>" required data-autogrow data-send-shortcut
                      placeholder="<?= $staff ? 'Write to the requester, or add an internal note…' : ($ticket['status'] === 'pending_approval' ? 'Add details for the IT Manager/Admin…' : 'Write a message to ' . e($supportName) . '…') ?>"><?= e($replyBody) ?></textarea>
            <?= file_field() ?>
            <div class="composer-bar">
              <div class="composer-tools">
                <label for="attachments" class="composer-attach" title="Attach files (or paste a screenshot)">
                  <?= icon('paperclip', 18) ?><span class="visually-hidden">Attach files</span></label>
                <?php if ($staff): ?>
                  <label class="composer-toggle">
                    <input type="checkbox" name="internal" value="1" <?= $replyInternal ? 'checked' : '' ?>>
                    <span><?= icon('lock', 14) ?> Internal note</span>
                  </label>
                  <?php if ($canEdit && $transitions): ?>
                    <label for="set_status" class="visually-hidden">Then set status to</label>
                    <select id="set_status" name="set_status" class="composer-status">
                      <option value="">Keep as <?= e(status_label($ticket['status'])) ?></option>
                      <?php foreach ($transitions as $s): ?>
                        <option value="<?= e($s) ?>">Then: <?= e(status_label($s)) ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
              <span class="composer-hint" aria-hidden="true"><kbd>Ctrl</kbd> + <kbd>Enter</kbd> to send</span>
              <button type="submit" class="btn btn-send" data-busy-label="Sending…"><?= icon('send', 16) ?><span>Send</span></button>
            </div>
          </div>
        </form>
      <?php elseif (can_reopen_ticket($me, $ticket)): ?>
        <?php /* Folded until "Still a problem?" is clicked; stays open after a failed reopen so the text is not hidden. */ ?>
        <details class="chat-closed reply-form reopen-box" id="reopen"<?= $error !== '' && $openBox === '' ? ' open' : '' ?>>
          <summary><span><?= icon('message', 16) ?> Still a problem? Reopen this ticket</span></summary>
          <form method="post" action="<?= e(url($self)) ?>" enctype="multipart/form-data" data-busy-form
                data-warn-unsaved="<?= $error !== '' && $replyBody !== '' && $openBox === '' ? 'dirty' : '1' ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reopen">
            <label for="body">Tell <?= e($supportName) ?> what is still wrong</label>
            <textarea id="body" name="body" rows="4" maxlength="<?= TEXT_MAX ?>" required><?= e($replyBody) ?></textarea>
            <?= file_field() ?>
            <p class="form-actions"><button type="submit" class="btn" data-busy-label="Reopening…">Reopen ticket</button></p>
          </form>
        </details>
      <?php else: ?>
        <p class="chat-closed"><?= icon('lock', 15) ?> This conversation is closed.</p>
      <?php endif; ?>
    </section>
  </div>

  <aside class="ticket-side">
    <?php if ($canApprove): ?>
      <section class="panel side-card side-approve" aria-labelledby="approve-h" id="approve">
        <h2 id="approve-h" class="side-title"><?= icon('clipboard-check', 17) ?> Approval needed</h2>
        <p class="hint no-top-margin"><?= e(request_type_label($ticket['request_type'])) ?> · <?= e($category) ?>.
          If you approve, it goes to <?= e($teamShort) ?> support and the due times start.</p>
        <form method="post" action="<?= e(url($self)) ?>" data-busy-form>
          <?= csrf_field() ?>
          <label for="approval_comment">Comment <span class="muted">(required if not approving)</span></label>
          <textarea id="approval_comment" name="approval_comment" rows="3" maxlength="1000"><?= e($approvalComment) ?></textarea>
          <p class="form-actions">
            <button type="submit" name="action" value="approve" class="btn" data-busy-label="Saving…">Approve</button>
            <button type="submit" name="action" value="reject" class="btn btn-danger"
                    data-confirm-click="Reject ticket <?= e($ref) ?>? The requester will see your comment and the ticket will end.">Don't approve</button>
          </p>
        </form>
      </section>
    <?php elseif ($ticket['status'] === 'pending_approval' && is_approver($me) && $forRequester): ?>
      <div class="notice notice-info" role="status">This is your own request, so another IT Manager/Admin has to approve it.</div>
    <?php endif; ?>

    <?php /* Open on wide screens; app.js folds it on phones so the conversation comes first (UI-REVIEW E1).
             Reference, status and priority are in the banner above, so they are not repeated here. */ ?>
    <details class="panel side-card details-fold" open data-fold-mobile>
      <summary><h2 id="details-h" class="side-title inline-heading"><?= icon('info', 17) ?> Ticket details</h2></summary>

      <h3 class="side-group">Request</h3>
      <dl class="side-list">
        <div><dt>Team</dt><dd><?= team_badge($ticket['support_group']) ?> <?= e(preg_replace('/^\w+\s+–\s+/u', '', support_group_label($ticket['support_group']))) ?></dd></div>
        <div><dt>Request type</dt><dd><?= e(request_type_label($ticket['request_type'])) ?></dd></div>
        <div><dt>Category</dt><dd><?= e($category) ?></dd></div>
        <?php if ($ticket['approval_status'] !== 'not_required'): /* E4: only when approval was involved */ ?>
          <div><dt>Approval</dt>
            <dd><?= approval_badge((string) $ticket['approval_status']) ?>
              <?php if ($ticket['approval_decided_at']): ?>
                <span class="side-sub"><?= e($ticket['approver_name'] ?? '') ?> · <?= e(fmt_datetime($ticket['approval_decided_at'])) ?></span>
              <?php endif; ?></dd></div>
        <?php endif; ?>
        <?php if (!empty($ticket['impact'])): ?>
          <div><dt>Impact</dt><dd><?= e(IMPACT_CHOICES[$ticket['impact']][0] ?? level_label($ticket['impact'])) ?></dd></div>
          <div><dt>Urgency</dt><dd><?= e(URGENCY_CHOICES[$ticket['urgency']][0] ?? level_label($ticket['urgency'])) ?></dd></div>
        <?php endif; ?>
        <?php if (!empty($ticket['location'])): ?><div><dt>Location</dt><dd><?= e($ticket['location']) ?></dd></div><?php endif; ?>
        <?php if (!empty($ticket['department_name'])): ?><div><dt>Department</dt><dd><?= e($ticket['department_name']) ?></dd></div><?php endif; ?>
      </dl>

      <h3 class="side-group">People</h3>
      <dl class="side-list">
        <?php if (!$forRequester): /* E4: the requester does not need their own name and email */ ?>
          <div><dt>Requester</dt><dd class="side-person"><span class="avatar" aria-hidden="true"><?= $initial($ticket['requester_name']) ?></span>
            <span><?= e($ticket['requester_name']) ?><span class="side-sub"><?= email_html((string) $ticket['requester_email']) ?></span></span></dd></div>
        <?php endif; ?>
        <div><dt>Assigned to</dt><dd class="side-person">
          <?php if ($ticket['assignee_name']): ?>
            <span class="avatar avatar-staff" aria-hidden="true"><?= $initial($ticket['assignee_name']) ?></span><span><?= e($ticket['assignee_name']) ?></span>
          <?php else: ?>
            <span class="avatar avatar-empty" aria-hidden="true"><?= icon('user', 14) ?></span><span class="muted">Not assigned yet</span>
          <?php endif; ?></dd></div>
        <?php if (!empty($ticket['escalation_level'])): ?>
          <div><dt>Escalated to</dt>
            <dd><?= e($escalatedName) ?><span class="side-sub"><?= e(escalation_level_label($ticket['escalation_level'])) ?>
              <?= $ticket['escalation_target'] ? ' · target ' . e(date('M j, Y', (int) strtotime((string) $ticket['escalation_target']))) : '' ?></span>
              <?php if ($staff && $ticket['escalation_reason']): ?><span class="side-sub"><?= e($ticket['escalation_reason']) ?></span><?php endif; ?></dd></div>
        <?php endif; ?>
      </dl>

      <h3 class="side-group">Timing</h3>
      <dl class="side-list">
        <div><dt>Raised</dt><dd><?= e(fmt_datetime($ticket['created_at'])) ?></dd></div>
        <div><dt>Last update</dt><dd><?= e(fmt_datetime($ticket['updated_at'])) ?></dd></div>
        <?php if ($staff && in_array($ticket['status'], ACTIVE_STATUSES, true)): ?>
          <div><dt>First reply due</dt>
            <dd><?= $ticket['first_response_at'] ? 'Replied ' . e(fmt_datetime($ticket['first_response_at'])) : time_tag($ticket['due_response_at']) ?></dd></div>
          <div><dt>Resolve by</dt><dd><?= due_tag($ticket) ?></dd></div>
        <?php endif; ?>
        <?php if ($ticket['resolved_at']): ?><div><dt>Resolved</dt><dd><?= e(fmt_datetime($ticket['resolved_at'])) ?></dd></div><?php endif; ?>
        <?php if ($ticket['closed_at']): ?><div><dt><?= e(status_label($ticket['status'])) ?></dt><dd><?= e(fmt_datetime($ticket['closed_at'])) ?></dd></div><?php endif; ?>
        <?php if (!empty($ticket['csat_rating'])): ?>
          <div><dt>Rating</dt>
            <dd><?= csat_stars((int) $ticket['csat_rating']) ?>
              <?php if ($ticket['csat_comment']): ?><span class="side-sub">“<?= e($ticket['csat_comment']) ?>”</span><?php endif; ?></dd></div>
        <?php endif; ?>
      </dl>
    </details>

    <?php if ($canEdit): $staffList = staff_members($ticket['support_group']); ?>
      <section class="panel side-card manage" aria-labelledby="manage-h">
        <h2 id="manage-h" class="side-title"><?= icon('layers', 17) ?> Manage</h2>

        <?php if (!$assignedToMe): ?>
          <form method="post" action="<?= e(url($self)) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="assign">
            <input type="hidden" name="assignee" value="me">
            <button type="submit" class="btn btn-wide"><?= icon('user-check', 16) ?> <?= $ticket['assignee_id'] ? 'Take over this ticket' : 'Assign to me' ?></button>
          </form>
        <?php endif; ?>

        <form method="post" action="<?= e(url($self)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="assign">
          <label for="assignee">Assigned to</label>
          <div class="row-form">
            <select id="assignee" name="assignee">
              <option value="">Nobody</option>
              <?php foreach ($staffList as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) ($ticket['assignee_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-quiet">Save</button>
          </div>
        </form>

        <?php if ($transitions): ?>
        <form method="post" action="<?= e(url($self)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="status">
          <label for="status">Status</label>
          <div class="row-form">
            <select id="status" name="status">
              <?php foreach ($transitions as $s): ?>
                <option value="<?= e($s) ?>"><?= e(status_label($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-quiet">Change</button>
          </div>
          <p class="hint">Now: <?= e(status_label($ticket['status'])) ?></p>
        </form>
        <?php endif; ?>

        <form method="post" action="<?= e(url($self)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="priority">
          <label for="priority">Priority</label>
          <div class="row-form">
            <select id="priority" name="priority">
              <?php foreach (TICKET_PRIORITIES as $p): ?>
                <option value="<?= e($p) ?>" <?= $ticket['priority'] === $p ? 'selected' : '' ?>><?= e(priority_label($p)) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-quiet">Save</button>
          </div>
        </form>

        <form method="post" action="<?= e(url($self)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="category">
          <label for="category_id">Category</label>
          <div class="row-form">
            <select id="category_id" name="category_id">
              <?= category_options(category_groups(ticket_category_scope($ticket)), (int) $ticket['category_id']) ?>
            </select>
            <button type="submit" class="btn btn-quiet">Save</button>
          </div>
        </form>

        <?php if (can_escalate_ticket($me, $ticket)): ?>
          <details class="escalate-box"<?= $openBox === 'escalate' ? ' open' : '' ?>>
            <summary><?= icon('arrow-up', 15) ?> Escalate ticket</summary>
            <form method="post" action="<?= e(url($self)) ?>" data-busy-form>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="escalate">
              <label for="esc-level">Escalation level</label>
              <select id="esc-level" name="level" required>
                <?php foreach (ESCALATION_LEVELS as $lv => $lvLabel): ?>
                  <option value="<?= e($lv) ?>" <?= ($_POST['level'] ?? '') === $lv ? 'selected' : '' ?>><?= e($lvLabel) ?></option>
                <?php endforeach; ?>
              </select>
              <label for="esc-person">Responsible person</label>
              <select id="esc-person" name="responsible" required>
                <option value="">Choose…</option>
                <?php foreach ($staffList as $s): ?>
                  <option value="<?= (int) $s['id'] ?>" <?= (int) ($_POST['responsible'] ?? 0) === (int) $s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?><?= $s['role'] === 'admin' ? ' (IT Manager/Admin)' : '' ?></option>
                <?php endforeach; ?>
              </select>
              <label for="esc-reason">Why, and what was tried</label>
              <textarea id="esc-reason" name="reason" rows="3" maxlength="1000" minlength="10" required><?= e(clean_text((string) ($_POST['reason'] ?? ''))) ?></textarea>
              <label for="esc-target">Resolution target date</label>
              <input id="esc-target" name="target" type="date" required min="<?= e(date('Y-m-d')) ?>"
                     value="<?= e((string) ($_POST['target'] ?? date('Y-m-d', strtotime('+1 day')))) ?>">
              <p class="hint">Internal: the requester only sees that specialists are on it.</p>
              <p class="form-actions"><button type="submit" class="btn btn-quiet" data-busy-label="Escalating…">Escalate</button></p>
            </form>
          </details>
        <?php endif; ?>

        <?php if ($ticket['status'] === 'resolved'): ?>
          <form method="post" action="<?= e(url($self)) ?>" class="danger-zone"
                data-confirm="Close ticket <?= e($ref) ?> now? Nobody will be able to reply to it or reopen it.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="status" value="closed">
            <button type="submit" class="btn btn-danger">Close ticket</button>
            <p class="hint">Closing is final. Only close once the requester has confirmed the fix.</p>
          </form>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if (can_cancel_ticket($me, $ticket)): ?>
      <section class="panel side-card side-cancel">
        <form method="post" action="<?= e(url($self)) ?>"
              data-confirm="Cancel ticket <?= e($ref) ?>? <?= e(ucfirst($supportName)) ?> will stop working on it.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="cancel">
          <div class="side-cancel-text">
            <strong>No longer needed?</strong>
            <span>Fixed it yourself, or sent this by mistake? You can cancel the ticket.</span>
          </div>
          <button type="submit" class="btn btn-danger btn-wide"><?= icon('x-circle', 16) ?> Cancel this ticket</button>
        </form>
      </section>
    <?php endif; ?>
  </aside>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
