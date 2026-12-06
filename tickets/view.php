<?php
// One ticket: details, timeline, replies, and (for support staff) assignment and workflow controls.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_login();
require __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/canned.php';   // module 10: saved replies (and merging, lib/merge.php)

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
$resolutionText = '';          // the solution note typed in the Manage box (kept after a mistake)
$transferReason = '';
$transferCategory = (int) ($_POST['to_category'] ?? 0);
$approvalComment = '';
$mergeRef = '';
$mergeNote = '';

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
                    if ($error === '' && $staff) {
                        canned_used((int) ($_POST['canned_id'] ?? 0), $ticket);   // a saved reply was used
                    }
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
                if ($to === '') {
                    $error = 'Choose the new status first.';
                } elseif ($to === 'resolved') {   // resolving needs the solution note (module 1)
                    $resolutionText = clean_text((string) ($_POST['resolution'] ?? ''));
                    $error = (string) resolve_ticket($me, $ticket, $resolutionText);
                    $openBox = 'resolve';
                    $done = 'Ticket resolved. ' . ($ticket['requester_name'] ?? 'The requester') . ' was asked to confirm the fix.';
                } else {
                    $error = (string) change_status($me, $ticket, $to);
                    $done = 'Status changed to ' . status_label($to) . '.';
                }
                break;

            case 'transfer':
                $transferReason = clean_text((string) ($_POST['transfer_reason'] ?? ''));
                $error = (string) transfer_ticket($me, $ticket, (int) ($_POST['to_category'] ?? 0), $transferReason);
                $openBox = 'transfer';
                if ($error === '') {
                    $movedTicket = find_ticket($ref);
                    $toTeam = support_group_label((string) ($movedTicket['support_group'] ?? ''), true);
                    flash_set('ok', "Ticket {$ref} was moved to {$toTeam} support. The requester and the team were told.");
                    // Agents of the old team can no longer open it: back to the queue.
                    redirect($movedTicket && can_view_ticket($me, $movedTicket) ? $self : 'tickets/queue.php');
                }
                break;

            case 'merge':
                $mergeRef = strtoupper(clean_line((string) ($_POST['main_ref'] ?? '')));
                $mergeNote = clean_text((string) ($_POST['merge_note'] ?? ''));
                $error = (string) merge_ticket($me, $ticket, $mergeRef, $mergeNote);
                $openBox = 'merge';
                if ($error === '') {
                    flash_set('ok', "Ticket {$ref} was merged into {$mergeRef}. Its requester was told and will hear when {$mergeRef} is fixed.");
                    redirect('tickets/view.php?ref=' . rawurlencode($mergeRef));   // carry on with the main ticket
                }
                break;

            case 'asset':   // link the ticket to an asset by its tag (migration 014)
                $error = (string) link_ticket_asset($me, $ticket, (string) ($_POST['asset_tag'] ?? ''));
                $done = trim((string) ($_POST['asset_tag'] ?? '')) === '' ? 'The asset was unlinked.' : 'Asset linked.';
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
$solution = resolution_note($ticket);   // what was done (shown with "Is it fixed?" and marked in the thread)
$attachments = ticket_attachments($me, $ticket);
$canEdit = can_edit_ticket($me, $ticket);
$canReply = can_reply($me, $ticket);
// Roles & permissions: resolving/closing and assigning are separate boxes.
$mayResolve = user_can($me, 'tickets.resolve');
$mayAssign = user_can($me, 'assign.assign');
$transitions = array_values(array_filter(STAFF_TRANSITIONS[$ticket['status']] ?? [],
    fn($s) => $s !== 'closed' && ($mayResolve || $s !== 'resolved') && status_usable($s)));
if ($ticket['assignee_id'] === null && !$mayAssign) {
    $transitions = [];   // working an unassigned ticket would assign it to them (staff_status_problem())
}
$canConfirm = can_reopen_ticket($me, $ticket);   // "Yes, it's fixed" / "Still a problem?"
$category = category_display($ticket['category_name'], $ticket['parent_category_name']);
$assignedToMe = (int) ($ticket['assignee_id'] ?? 0) === (int) $me['id'];
$canApprove = can_approve_ticket($me, $ticket);
$escalatedName = '';
if (!empty($ticket['escalated_to'])) {
    $st = db()->prepare('SELECT full_name FROM users WHERE id = ?');
    $st->execute([(int) $ticket['escalated_to']]);
    $escalatedName = (string) $st->fetchColumn();
}
// Came here to approve: an approver reading a request that is not in their own queue.
$asApprover = !$forRequester && ($canApprove || (can_see_approvals($me) && !($staff && staff_works_ticket($me, $ticket))));

$page_title = $ref;
$nav = $forRequester ? 'mine' : ($asApprover ? 'approvals' : ($staff ? 'queue' : 'mine'));
require __DIR__ . '/../includes/header.php';
?>
<?php /* Back to the list you came from; if the page was opened directly, to the list that fits your role. */ ?>
<?= back_button($asApprover ? 'tickets/approvals.php' : (($staff && !$forRequester) ? 'tickets/queue.php' : 'tickets/mine.php')) ?>

<?php
// The one clear next step for this person and state (UI-REVIEW item 2). Links jump to the form on this page.
$nextStep = '';
$heroPicksUp = false;   // the banner offers "Pick up this ticket": Manage then does not repeat it
if ($forRequester && $ticket['status'] === 'waiting' && $canReply) {
    $nextStep = '<a class="btn btn-hero" href="#reply" data-focus-target="body">' . icon('message', 16) . ' Reply to ' . e($supportName) . '</a>';
} elseif ($forRequester && $ticket['status'] === 'resolved' && $p4 && $canConfirm) {
    $nextStep = '<a class="btn btn-hero" href="#confirm-fixed" data-open-details="confirm-fixed">' . icon('check-circle', 16) . ' Confirm the fix</a>';
} elseif ($canApprove) {
    $nextStep = '<a class="btn btn-hero" href="#approve" data-focus-target="approval_comment">' . icon('clipboard-check', 16) . ' Review this request</a>';
} elseif ($canEdit && $ticket['assignee_id'] === null && $mayAssign) {
    $nextStep = '<form method="post" action="' . e(url($self)) . '" class="inline">' . csrf_field()
              . '<input type="hidden" name="action" value="assign"><input type="hidden" name="assignee" value="me">'
              . '<button type="submit" class="btn btn-hero">' . icon('user-check', 16) . ' Pick up this ticket</button></form>';
    $heroPicksUp = true;
} elseif ($staff && $assignedToMe && $canReply && in_array($ticket['status'], ['new', 'open', 'in_progress', 'reopened', 'escalated'], true)) {
    $nextStep = '<a class="btn btn-hero" href="#reply" data-focus-target="body">' . icon('message', 16) . ' Reply to ' . e($ticket['requester_name']) . '</a>';
}

$initial = static fn(?string $name): string => e(mb_strtoupper(mb_substr((string) $name, 0, 1)));
$messageCount = chat_message_count($timeline);
$livePoll = !in_array($ticket['status'], FINAL_STATUSES, true);   // closed tickets do not change any more
$teamShort = support_group_label($ticket['support_group'], true);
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

<?php /* Progress tracker (Figma stepsFor): where the ticket is, in plain steps. Not on a merged duplicate: it is
         closed but not fixed yet; the banner below says where the problem is handled. */ if (!is_merged($ticket)): ?>
<section class="panel progress-panel" aria-label="Progress of this ticket">
  <?= progress_tracker(ticket_progress_steps($ticket, $timeline, $forRequester)) ?>
</section>
<?php endif; ?>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($forRequester && $ticket['status'] === 'pending_approval'): ?>
  <div class="notice notice-warn" role="status">This request is waiting for IT Manager/Admin approval. Once approved it goes to
    <?= e($teamShort) ?> support. You can add details below, or cancel it if you no longer need it.</div>
<?php elseif ($ticket['status'] === 'rejected'): ?>
  <div class="notice notice-error notice-action" role="status">
    <span><strong>Not approved</strong><?= $ticket['approver_name'] ? ' by ' . e($ticket['approver_name']) : '' ?>.
      <?= $ticket['approval_comment'] ? 'Reason: ' . e($ticket['approval_comment']) : '' ?>
      <?php if ($forRequester): ?>You can raise a new ticket if you need to ask again.<?php endif; ?></span>
    <?php if ($forRequester): ?><a class="btn btn-sm notice-btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 15) ?> Raise a new ticket</a><?php endif; ?>
  </div>
<?php elseif ($forRequester && $ticket['status'] === 'waiting'): ?>
  <div class="notice notice-warn" role="status"><?= e(ucfirst($supportName)) ?> is waiting for your answer. Reply below to continue.</div>
<?php elseif ($forRequester && $ticket['status'] === 'resolved'): ?>
  <div class="notice notice-ok resolve-ask" role="status">
    <div>
      <strong>Is it fixed?</strong> <?= e(ucfirst($supportName)) ?> marked this as resolved<?= $ticket['resolved_at'] ? ' ' . time_tag($ticket['resolved_at']) : '' ?>.
      If everything works again, confirm it to close the ticket.
      <?php if ($solution): ?>
        <blockquote class="solution-quote">
          <span class="solution-quote-label"><?= icon('check-circle', 14) ?> What was done</span>
          <span class="solution-quote-text"><?= nl2br(e($solution['body'])) ?></span>
          <span class="solution-quote-by">— <?= e($solution['author_name']) ?></span>
        </blockquote>
      <?php endif; ?>
    </div>
    <?php if ($canConfirm): ?>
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
    <?php endif; ?>
  </div>
  <?php if ($p4 && $canConfirm): /* Figma "Confirm resolution": rate the help, then the ticket closes */ ?>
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
<?php elseif (is_merged($ticket) && ($mainTicket = merged_into($ticket))):
      $mainFull = find_ticket((string) $mainTicket['reference']);
      $canOpenMain = $mainFull !== null && can_view_ticket($me, $mainFull);   // the requester only if it is their own ?>
  <div class="notice notice-info notice-action merged-note" role="status">
    <span><?= icon('layers', 16) ?>
      <?php if (!$canOpenMain && in_array($mainTicket['status'], ['resolved', 'closed'], true)): ?>
        This was the same problem as ticket <strong><?= e($mainTicket['reference']) ?></strong>, which <?= e(support_group_label($mainTicket['support_group'], true)) ?> support
        has fixed. If it still does not work for you, raise a new ticket.
      <?php elseif (!$canOpenMain): ?>
        This is the same problem as ticket <strong><?= e($mainTicket['reference']) ?></strong>, which <?= e(support_group_label($mainTicket['support_group'], true)) ?> support
        is working on (now: <?= e(strtolower(status_label((string) $mainTicket['status'], true))) ?>). Your ticket was joined to it, so you get a
        notification here when it is fixed. Nothing else to do.
      <?php else: ?>
        Merged into <a href="<?= e(ticket_url((string) $mainTicket['reference'])) ?>"><strong><?= e($mainTicket['reference']) ?></strong></a>
        (<?= e(strtolower(status_label((string) $mainTicket['status']))) ?>): the same problem is handled there<?= !empty($ticket['merged_at']) ? ' since ' . e(fmt_datetime((string) $ticket['merged_at'])) : '' ?>.
      <?php endif; ?></span>
  </div>
<?php elseif (in_array($ticket['status'], FINAL_STATUSES, true)): ?>
  <div class="notice notice-info notice-action" role="status">
    <span>This ticket is <?= e(strtolower(status_label($ticket['status']))) ?> and can no longer be changed. Need more help? Raise a new ticket.</span>
    <a class="btn btn-sm notice-btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 15) ?> Raise a new ticket</a>
  </div>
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
            · <span data-chat-count><?= $messageCount ?> message<?= $messageCount === 1 ? '' : 's' ?></span>
            <?php if ($livePoll): ?><span class="chat-live" title="New messages appear here by themselves"><i aria-hidden="true"></i>Live</span><?php endif; ?></p>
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
      <div class="chat-updated" data-chat-updated role="status" hidden>
        <span><?= icon('info', 15) ?> <span data-chat-updated-text>This ticket was updated.</span></span>
        <a class="btn btn-quiet btn-sm" href="<?= e(url($self)) ?>">Reload</a>
      </div>

      <div class="chat-log" data-chat-log tabindex="0" role="log" aria-labelledby="chat-h"
           <?php if ($livePoll): ?>data-chat-poll="<?= e(url_with('tickets/messages.php', ['ref' => $ref])) ?>" data-status="<?= e($ticket['status']) ?>"<?php endif; ?>>
        <ol class="chat-list" data-chat-list>
          <?= chat_thread_html($me, $ticket, $timeline, $attachments, $forRequester, $solution ? (int) $solution['id'] : null) ?>
        </ol>
        <button type="button" class="chat-new-pill" data-chat-new hidden><?= icon('arrow-down', 14) ?> New messages</button>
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
            <?php if ($staff): ?>
              <p class="composer-resolve-hint" data-composer-resolve hidden><?= icon('check-circle', 14) ?>
                This message is the solution note: the requester reads it before confirming the fix. It cannot be an internal note.</p>
            <?php endif; ?>
            <div class="composer-bar">
              <div class="composer-tools">
                <label for="attachments" class="composer-attach" title="Attach files (or paste a screenshot)">
                  <?= icon('paperclip', 18) ?><span class="visually-hidden">Attach files</span></label>
                <?php if ($staff && user_can($me, 'canned.view') && ($cannedList = canned_for_ticket($ticket))): ?>
                  <label for="canned-pick" class="visually-hidden">Insert a saved reply</label>
                  <select id="canned-pick" class="composer-status composer-canned" data-canned-pick data-canned-target="body">
                    <option value="">Saved replies…</option>
                    <?php foreach ($cannedList as $c): ?>
                      <option value="<?= (int) $c['id'] ?>" data-canned-text="<?= e(canned_fill((string) $c['body'], $ticket, $me)) ?>"><?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                  </select>
                  <input type="hidden" name="canned_id" value="<?= $error !== '' ? (int) ($_POST['canned_id'] ?? 0) : 0 ?>" data-canned-id>
                <?php endif; ?>
                <?php if ($staff): ?>
                  <label class="composer-toggle">
                    <input type="checkbox" name="internal" value="1" <?= $replyInternal ? 'checked' : '' ?>>
                    <span><?= icon('lock', 14) ?> Internal note</span>
                  </label>
                  <?php if ($canEdit && $transitions): ?>
                    <label for="set_status" class="visually-hidden">Then set status to</label>
                    <select id="set_status" name="set_status" class="composer-status" data-composer-status>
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
        <?php $linkedAsset = assets_ready() && !empty($ticket['asset_id']) ? asset_find((int) $ticket['asset_id']) : null;
              if ($linkedAsset): ?>
          <div><dt>Asset</dt><dd><?= !$forRequester && user_can($me, 'assets.view')
              ? '<a href="' . e(url_with('admin/assets.php', ['view' => (int) $linkedAsset['id']])) . '">' . e(asset_label($linkedAsset)) . '</a>'
                . ' <span class="side-sub">' . (int) $linkedAsset['ticket_count'] . ' ticket' . ((int) $linkedAsset['ticket_count'] === 1 ? '' : 's') . ' in all</span>'
              : e(asset_label($linkedAsset)) ?></dd></div>
        <?php endif; ?>
        <?php foreach (PROCESS_FIELDS as $pk => [$pLabel]): if (empty($ticket[$pk]) || ($pk === 'affected_asset' && $linkedAsset)) continue; ?>
          <div><dt><?= e($pLabel) ?></dt><dd><?= $pk === 'contact_number'
              ? '<a href="tel:' . e(preg_replace('/[^0-9+]/', '', (string) $ticket[$pk])) . '">' . e($ticket[$pk]) . '</a>' : e($ticket[$pk]) ?></dd></div>
        <?php endforeach; ?>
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

      <?php if ($dups = merged_duplicates($ticket)): ?>
        <h3 class="side-group">Same problem reported by</h3>
        <?php if ($staff): ?>
          <ul class="merged-list">
            <?php foreach ($dups as $d): ?>
              <li><a href="<?= e(ticket_url((string) $d['reference'])) ?>" class="ref"><?= e($d['reference']) ?></a>
                <span><?= e($d['requester_name']) ?></span></li>
            <?php endforeach; ?>
          </ul>
        <?php else: ?>
          <p class="side-sub"><?= count($dups) ?> other report<?= count($dups) === 1 ? ' was' : 's were' ?> joined to this ticket.</p>
        <?php endif; ?>
      <?php endif; ?>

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

        <?php if ($mayAssign): ?>
        <?php if (!$assignedToMe && !$heroPicksUp): ?>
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
              <option value="" <?= $ticket['assignee_id'] === null ? 'selected' : '' ?>>Nobody</option>
              <?php foreach ($staffList as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) ($ticket['assignee_id'] ?? 0) ? 'selected' : '' ?>><?= e($s['full_name']) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-quiet">Save</button>
          </div>
        </form>
        <?php else: ?>
          <p class="hint">Assigned to: <strong><?= e($ticket['assignee_name'] ?? 'nobody yet') ?></strong></p>
        <?php endif; ?>

        <?php if ($transitions): ?>
        <form method="post" action="<?= e(url($self)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="status">
          <label for="status">Status <span class="muted">(now <?= e(status_label($ticket['status'])) ?>)</span></label>
          <div class="row-form">
            <select id="status" name="status" data-resolve-select required>
              <option value=""<?= $openBox === 'resolve' ? '' : ' selected' ?> disabled>Change to…</option>
              <?php foreach ($transitions as $s): ?>
                <option value="<?= e($s) ?>" <?= $openBox === 'resolve' && $s === 'resolved' ? 'selected' : '' ?>><?= e(status_label($s)) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-quiet">Save</button>
          </div>
          <?php if (in_array('resolved', $transitions, true)): ?>
            <div class="resolve-note-field" data-resolve-note>
              <label for="resolution">Solution note <span class="muted">(shown to the requester)</span></label>
              <textarea id="resolution" name="resolution" rows="3" maxlength="<?= TEXT_MAX ?>"
                        placeholder="What was done to fix it…"<?= $openBox === 'resolve' && $error !== '' ? ' aria-invalid="true" aria-describedby="resolution-err"' : '' ?>><?= e($resolutionText) ?></textarea>
              <?php if ($openBox === 'resolve' && $error !== ''): ?><p class="field-error" id="resolution-err"><?= e($error) ?></p><?php endif; ?>
              <p class="hint">Needed when you resolve: at least <?= RESOLUTION_MIN_WORDS ?> words on the cause, the fix and anything the
                requester should know. They read it before confirming the fix. <span data-word-count="resolution" aria-live="polite"></span></p>
            </div>
          <?php endif; ?>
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

        <?php if (assets_ready() && user_can($me, 'assets.view')): /* asset inventory (migration 014) */ ?>
        <form method="post" action="<?= e(url($self)) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="asset">
          <label for="asset_tag">Asset <span class="muted">(tag on the sticker)</span></label>
          <div class="row-form">
            <input id="asset_tag" name="asset_tag" type="text" maxlength="40" list="asset-tags" autocomplete="off"
                   value="<?= e(!empty($linkedAsset) ? $linkedAsset['asset_tag'] : '') ?>" placeholder="e.g. DCI-LAP-0457">
            <button type="submit" class="btn btn-quiet">Save</button>
          </div>
          <datalist id="asset-tags"><?php foreach (asset_tag_list() as $tagV => $tagL): ?><option value="<?= e($tagV) ?>"><?= e($tagL) ?></option><?php endforeach; ?></datalist>
          <p class="hint">Leave empty and save to unlink.</p>
        </form>
        <?php endif; ?>

        <?php if (in_array($ticket['status'], TRANSFER_STATUSES, true) && user_can($me, 'transfer.edit')):
              $transferOptions = '';
              foreach (array_keys(SUPPORT_GROUPS) as $g) {
                  if ($g !== $ticket['support_group']) {
                      $transferOptions .= category_options(category_groups(['support_group' => $g]), $transferCategory, true);
                  }
              } ?>
          <details class="escalate-box transfer-box"<?= $openBox === 'transfer' ? ' open' : '' ?>>
            <summary><?= icon('layers', 15) ?> Move to another team</summary>
            <form method="post" action="<?= e(url($self)) ?>" data-busy-form
                  data-confirm="Move ticket <?= e($ref) ?> to another team? It leaves <?= e($teamShort) ?> and goes to that team unassigned (or to the IT Manager/Admin first if the new category needs approval).">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="transfer">
              <label for="to_category">New team and category</label>
              <select id="to_category" name="to_category" required<?= $openBox === 'transfer' && $error !== '' ? ' aria-invalid="true" aria-describedby="transfer-err"' : '' ?>>
                <option value="">Choose…</option>
                <?= $transferOptions ?>
              </select>
              <label for="transfer_reason">Why it belongs there</label>
              <textarea id="transfer_reason" name="transfer_reason" rows="3" minlength="<?= TRANSFER_REASON_MIN ?>" maxlength="1000" required><?= e($transferReason) ?></textarea>
              <?php if ($openBox === 'transfer' && $error !== ''): ?><p class="field-error" id="transfer-err"><?= e($error) ?></p><?php endif; ?>
              <p class="hint">The requester is told which team has it now. Your reason is an internal note for that team.
                The due times stay the same, except for categories that need approval: then it goes to the IT
                Manager/Admin first and the due times start again once it is approved.</p>
              <p class="form-actions"><button type="submit" class="btn btn-quiet" data-busy-label="Moving…"><?= icon('arrow-right', 15) ?> Move ticket</button></p>
            </form>
          </details>
        <?php endif; ?>

        <?php if (can_merge_ticket($me, $ticket)): $mergeOptions = merge_candidates($me, $ticket); ?>
          <details class="escalate-box merge-box" id="merge"<?= $openBox === 'merge' ? ' open' : '' ?>>
            <summary><?= icon('layers', 15) ?> Merge into another ticket</summary>
            <form method="post" action="<?= e(url($self)) ?>" data-busy-form
                  data-confirm="Merge <?= e($ref) ?> into the ticket you typed? <?= e($ref) ?> will be closed and its requester told; the team carries on with the other ticket.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="merge">
              <label for="main_ref">Main ticket (the one to keep)</label>
              <input id="main_ref" name="main_ref" type="text" required maxlength="30" list="merge-list" autocomplete="off"
                     placeholder="e.g. <?= e(preg_replace('/\d+$/', '000051', $ref)) ?>" value="<?= e($mergeRef) ?>"
                     <?= $openBox === 'merge' && $error !== '' ? 'aria-invalid="true" aria-describedby="merge-err"' : '' ?>>
              <?php if ($mergeOptions): ?>
                <datalist id="merge-list">
                  <?php foreach ($mergeOptions as $o): ?>
                    <option value="<?= e($o['reference']) ?>"><?= e(mb_strimwidth((string) $o['subject'], 0, 60, '…') . ' · ' . $o['requester_name']) ?></option>
                  <?php endforeach; ?>
                </datalist>
              <?php endif; ?>
              <label for="merge_note">Note for the team <span class="muted">(optional)</span></label>
              <textarea id="merge_note" name="merge_note" rows="2" maxlength="<?= MERGE_NOTE_MAX ?>"><?= e($mergeNote) ?></textarea>
              <?php if ($openBox === 'merge' && $error !== ''): ?><p class="field-error" id="merge-err"><?= e($error) ?></p><?php endif; ?>
              <p class="hint">Use this when two tickets are about the same problem. This ticket is closed and its request is
                copied to the main ticket as an internal note. Its requester is told now, and again when the main ticket is fixed.</p>
              <p class="form-actions"><button type="submit" class="btn btn-quiet" data-busy-label="Merging…"><?= icon('layers', 15) ?> Merge ticket</button></p>
            </form>
          </details>
        <?php endif; ?>

        <?php if (can_escalate_ticket($me, $ticket)): ?>
          <details class="escalate-box"<?= $openBox === 'escalate' ? ' open' : '' ?>>
            <summary><?= icon('arrow-up', 15) ?> Escalate ticket</summary>
            <form method="post" action="<?= e(url($self)) ?>" data-busy-form>
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="escalate">
              <label for="esc-level">Escalation tier <a class="muted small" href="<?= e(url('help.php')) ?>#how-tickets-work">(see the tiers)</a></label>
              <select id="esc-level" name="level" required>
                <?php foreach (escalation_levels() as $lv => $lvLabel): ?>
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

        <?php if ($ticket['status'] === 'resolved' && $mayResolve): ?>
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
