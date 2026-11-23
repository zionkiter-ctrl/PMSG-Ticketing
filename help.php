<?php
// FAQs (sidebar "FAQs"): plain answers to common questions (every signed-in role). Text only, no database.
// The full Knowledge Base (searchable articles) is planned for Phase 7.
require __DIR__ . '/includes/bootstrap.php';
$me = require_login();
require_once __DIR__ . '/includes/ticket_ui.php';

// [question => answer]. Plain text; shown with e().
$faqs = [
    'Which team should I choose?' =>
        'Pick the team that does the work: ITG for computers, systems and access; CCG for unit rates, vendors and '
        . 'contract documents; TSG for drawings, technical reviews and site support; IMS for document control, '
        . 'audits, safety and environment. If you are not sure, choose the closest one and explain in the description.',
    'How urgent should I make my ticket?' =>
        'Critical: the whole office or a key system is down. High: you cannot do your work. Medium: something is '
        . 'broken or slow, but you can still work. Low: a request or a question.',
    'Why is my request waiting for approval?' =>
        'Some requests (for example new access or equipment) need the IT Manager/Admin to approve them first. '
        . 'Once approved, the request goes to the support team. If it is not approved, you see the reason on the ticket.',
    'The team asked me a question. What do I do?' =>
        'Open the ticket from "Needs your attention" on your dashboard and write your answer in the reply box. '
        . 'The team carries on as soon as you reply.',
    'My ticket is "Resolved" but the problem is still there.' =>
        'Open the ticket and choose "Still a problem?", then write a short note about what is still wrong. '
        . 'It goes back to the team. If it is fixed, choose "Yes, it\'s fixed" to close the ticket.',
    'How do I know when something changes on my ticket?' =>
        'The bell at the top shows a red number for new notifications, and you also get an email. '
        . 'Click a notification to open the ticket; opening a ticket marks its notifications as read.',
    'Can I save a ticket and finish it later?' =>
        'Yes. On the new ticket form, choose "Save as draft". Your drafts are under My Tickets → Drafts. '
        . 'Attachments are added when you send the ticket.',
    'Who can see my tickets?' =>
        'You, the support team the ticket is for, and the IT Manager/Admin. Notes that the team marks as internal '
        . 'are only visible to support staff.',
];
// What each status means for the person who raised the ticket.
$statuses = [
    'pending_approval' => 'The IT Manager/Admin still has to approve it.',
    'new'              => 'Sent. A team member will pick it up soon.',
    'open'             => 'A team member has it and will start shortly.',
    'in_progress'      => 'Someone is working on it.',
    'waiting'          => 'The team needs an answer from you.',
    'resolved'         => 'The team thinks it is fixed. Check it, or reopen it.',
    'closed'           => 'Finished. Nothing more will happen.',
    'rejected'         => 'Not approved. The reason is on the ticket.',
];
if (phase4_ready()) {   // Phase 4 statuses and the automatic close
    $statuses = array_slice($statuses, 0, 5, true)
        + ['escalated' => 'Passed to a specialist, the IT Manager/Admin or a vendor for more help.',
           'reopened'  => 'You said it is still not fixed; the team is looking at it again.']
        + array_slice($statuses, 5, null, true);
    $statuses['resolved'] = 'The team thinks it is fixed. Confirm it (and rate the help), or say it is still a problem. '
        . 'With no answer it closes by itself after ' . max(1, (int) (cfg('auto_close_days') ?? 7)) . ' days.';
}

$page_title = 'FAQs';
$nav = 'help';
require __DIR__ . '/includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head">
  <div>
    <h1>FAQs</h1>
    <p class="sub">Answers to common questions about raising and following tickets.</p>
  </div>
  <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
</div>

<div class="help-layout">
  <section class="panel" aria-labelledby="faq-title">
    <h2 id="faq-title" class="help-h2">Frequently asked questions</h2>
    <div class="faq-list">
      <?php foreach ($faqs as $q => $a): ?>
        <details class="faq">
          <summary><?= e($q) ?><?= icon('chevron-down', 16) ?></summary>
          <p><?= e($a) ?></p>
        </details>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="help-side">
    <section class="panel" aria-labelledby="teams-title">
      <h2 id="teams-title" class="help-h2">Who does what</h2>
      <ul class="help-teams">
        <?php foreach (SUPPORT_GROUPS as $g => $name): ?>
          <li>
            <?= team_badge($g) ?>
            <div><strong><?= e(trim(explode('–', $name, 2)[1] ?? $name)) ?></strong><span><?= e(SUPPORT_GROUP_HELP[$g]) ?></span></div>
          </li>
        <?php endforeach; ?>
      </ul>
    </section>

    <section class="panel" aria-labelledby="status-title">
      <h2 id="status-title" class="help-h2">What the statuses mean</h2>
      <dl class="help-statuses">
        <?php foreach ($statuses as $st => $meaning): ?>
          <dt><?= status_badge($st, true) ?></dt><dd><?= e($meaning) ?></dd>
        <?php endforeach; ?>
      </dl>
    </section>

    <section class="panel help-tips" aria-labelledby="tips-title">
      <h2 id="tips-title" class="help-h2">Writing a good ticket</h2>
      <ul>
        <li>One clear subject, e.g. "Printer on 2nd floor is jammed".</li>
        <li>What happened, when, and what you already tried.</li>
        <li>The exact error message, or a screenshot.</li>
        <li>For approvals: why you need it.</li>
      </ul>
    </section>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
