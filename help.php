<?php
// FAQs (sidebar "FAQs"): plain answers to common questions (every signed-in role). Text only, no database.
// The full Knowledge Base (searchable articles) is planned for Phase 7.
require __DIR__ . '/includes/bootstrap.php';
$me = require_permission('faq.view');
require_once __DIR__ . '/includes/ticket_ui.php';

// Help centre (the employee "Knowledge Base" until Phase 7): [topic key => [title, icon, [question => answer]]].
// Plain text; shown with e(). app.js filters the questions as you type in the search box.
$topics = [
    'raising' => ['Raising a ticket', 'file-plus', [
        'Which team should I choose?' =>
            'Pick the team that does the work: ITG for computers, systems and access; CCG for unit rates, vendors and '
            . 'contract documents; TSG for drawings, technical reviews and site support; IMS for document control, '
            . 'audits, safety and environment. If you are not sure, choose the closest one and explain in the description.',
        'How is the priority decided?' =>
            phase4_ready()
            ? 'You answer two questions: how many people are affected, and how much it stops your work. The priority '
              . 'follows from those answers (you see it on the form before you send). The team can change it if needed.'
            : 'Critical: the whole office or a key system is down. High: you cannot do your work. Medium: something is '
              . 'broken or slow, but you can still work. Low: a request or a question.',
        'How do I add a screenshot or a file?' =>
            'Take a screenshot (Windows + Shift + S), click in the form and press Ctrl + V. You can also drag files onto '
            . 'the attachment box or use "Choose Files". Up to 5 files, 10 MB each.',
        'Can I save a ticket and finish it later?' =>
            'Yes. On the new ticket form, choose "Save as draft". Your drafts are under My Tickets → Drafts. '
            . 'Attachments are added when you send the ticket.',
    ]],
    'following' => ['Following your ticket', 'activity', [
        'Why is my request waiting for approval?' =>
            'Some requests (for example new access or equipment) need the IT Manager/Admin to approve them first. '
            . 'Once approved, the request goes to the support team. If it is not approved, you see the reason on the ticket.',
        'What do the steps at the top of a ticket mean?' =>
            'Submitted → Approval (only when needed) → Assigned → In progress → Fixed. The step you are on is highlighted; '
            . 'amber means the team is waiting for you.',
        'The team asked me a question. What do I do?' =>
            'Open the ticket from "Needs your attention" on your dashboard and write your answer in the reply box. '
            . 'The team carries on as soon as you reply.',
        'My ticket is "Resolved" but the problem is still there.' =>
            'Open the ticket and choose "Still a problem?", then write a short note about what is still wrong. '
            . 'It goes back to the team. If it is fixed, choose "Yes, it\'s fixed" to close the ticket.',
        'How do I know when something changes on my ticket?' =>
            'The bell at the top shows a red number for new notifications, and you also get an email. '
            . 'Tickets with news are bold in My Tickets. Opening a ticket marks its notifications as read.',
    ]],
    'account' => ['Your account and privacy', 'user', [
        'Who can see my tickets?' =>
            'You, the support team the ticket is for, and the IT Manager/Admin. Notes that the team marks as internal '
            . 'are only visible to support staff.',
        'How do I change my password?' =>
            'Open My Profile (or the menu under your name) and choose "Change password". Other devices are signed out.',
        'My name or department is wrong.' =>
            'Your account is managed by the IT Manager/Admin. Ask them to correct it; you can see your details on My Profile.',
    ]],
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
        . 'With no answer it closes by itself after ' . setting_days('auto_close_days', 7) . ' days.';
}
if (process_ready()) {   // the Process Map's Status Matrix (migration 013)
    $statuses['open'] = 'Accepted by the team; waiting to be given to a support person.';
    $at = array_search('in_progress', array_keys($statuses), true) + 1;
    $statuses = array_slice($statuses, 0, $at - 1, true)
        + ['assigned'       => 'A support person has it and will start soon.']
        + array_slice($statuses, $at - 1, 1, true)
        + ['investigation'  => 'The team is finding the cause before fixing it.',
           'pending_team'   => 'Another IT team or an expert is helping.',
           'pending_vendor' => 'Waiting for a supplier, e.g. a repair or a replacement part.',
           'on_hold'        => 'Paused for a good reason, e.g. a planned maintenance window.']
        + array_slice($statuses, $at, null, true);
}
// Knowledge base (migration 014): the published articles replace the built-in answers above. Each answer becomes
// [article id or null, question, answer] so an article can be linked directly (help.php#kb-12).
if (kb_ready()) {
    $topics = [];
    foreach (kb_articles() as $a) {
        $topics[$a['topic']] ??= [KB_TOPICS[$a['topic']][0] ?? $a['topic'], KB_TOPICS[$a['topic']][1] ?? 'book-open', []];
        $topics[$a['topic']][2][] = [(int) $a['id'], (string) $a['title'], (string) $a['body']];
    }
} else {
    foreach ($topics as $tKey => $t) {
        $topics[$tKey][2] = array_map(fn($q, $a) => [null, $q, $a], array_keys($t[2]), $t[2]);
    }
}
$canManageKb = kb_ready() && user_can($me, 'faq.manage');
// Priorities with their due times (Settings) and the escalation tiers: the Process Map's matrices, in plain words.
$hours = office_hours();
$dayMin = $hours ? $hours[2] - $hours[1] : 1440;
$fmtMin = static function (int $m) use ($dayMin): string {
    if ($m >= $dayMin && $m % $dayMin === 0) {
        $d = intdiv($m, $dayMin);
        return $d . ' office day' . ($d === 1 ? '' : 's');
    }
    return $m % 60 === 0 ? ($m / 60) . ' hour' . ($m === 60 ? '' : 's') : $m . ' minutes';
};

$page_title = 'FAQs';
$nav = 'help';
require __DIR__ . '/includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<?php /* Help centre header (2026-12-02): the navy banner like every other page, with the search in it - the first
         thing people want here. app.js filters the answers as you type (without JavaScript every answer is listed). */ ?>
<div class="page-head dash-hero help-hero">
  <div class="help-hero-text">
    <p class="eyebrow">Help centre · FAQs</p>
    <h1>How can we help?</h1>
    <p class="sub">Answers to common questions about raising and following tickets. Search, or browse by topic.</p>
    <div class="help-search" data-help-search hidden>
      <label for="help-q" class="visually-hidden">Search the help centre</label>
      <span class="search-field search-field-lg"><?= icon('search', 18) ?>
        <input id="help-q" type="search" placeholder="Search for an answer, e.g. screenshot, approval, password" autocomplete="off"></span>
      <nav class="help-topics" aria-label="Topics">
        <?php foreach ($topics as $tKey => [$tTitle, $tIcon, $tFaqs]): ?>
          <a href="#topic-<?= e($tKey) ?>"><?= icon($tIcon, 15) ?> <?= e($tTitle) ?> <span class="count"><?= count($tFaqs) ?></span></a>
        <?php endforeach; ?>
      </nav>
    </div>
  </div>
  <div class="hero-actions">
    <?php if ($canManageKb): ?><a class="btn btn-hero btn-hero-ghost" href="<?= e(url('admin/knowledge.php')) ?>"><?= icon('file-pen', 16) ?> Manage articles</a><?php endif; ?>
    <a class="btn btn-hero" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
  </div>
</div>

<div class="help-layout">
  <div class="help-main">
    <div class="panel help-none" data-help-none hidden role="status">
      <span class="help-none-icon"><?= icon('search', 22) ?></span>
      <span><strong>No answers match.</strong> Try other words, or ask the team.</span>
      <a class="btn btn-sm" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 14) ?> Create a ticket</a>
    </div>
    <?php foreach ($topics as $tKey => [$tTitle, $tIcon, $faqs]): ?>
      <section class="panel help-topic" id="topic-<?= e($tKey) ?>" aria-labelledby="t-<?= e($tKey) ?>" data-help-topic>
        <h2 id="t-<?= e($tKey) ?>" class="help-h2"><span class="help-topic-icon"><?= icon($tIcon, 18) ?></span><?= e($tTitle) ?>
          <span class="help-topic-count"><?= count($faqs) ?> answer<?= count($faqs) === 1 ? '' : 's' ?></span></h2>
        <div class="faq-list">
          <?php foreach ($faqs as [$kbId, $q, $a]): ?>
            <details class="faq" data-faq<?= $kbId ? ' id="kb-' . (int) $kbId . '"' : '' ?>>
              <summary><?= e($q) ?><?= icon('chevron-down', 16) ?></summary>
              <p><?= nl2br(e($a), false) ?></p>
            </details>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
    <?php /* The last card of the column: it takes any room left beside the side column, with something useful. */ ?>
    <section class="panel help-cta" aria-labelledby="cta-title">
      <span class="help-cta-icon"><?= icon('message', 24) ?></span>
      <h2 id="cta-title">Still need help?</h2>
      <p>Tell the right team what is wrong. You can follow every update on the ticket, and you get an email when
        something changes.</p>
      <a class="btn" href="<?= e(url('tickets/new.php')) ?>"><?= icon('file-plus', 16) ?> Create New Ticket</a>
    </section>
  </div>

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

    <section class="panel" id="how-tickets-work" aria-labelledby="prio-title">
      <h2 id="prio-title" class="help-h2">Priorities and due times</h2>
      <dl class="help-statuses">
        <?php foreach (TICKET_PRIORITIES as $p): [$resp, $res] = sla_minutes($p); ?>
          <dt><?= priority_badge($p) ?></dt><dd>First reply within <?= e($fmtMin($resp)) ?>, fixed within <?= e($fmtMin($res)) ?>
            <span class="muted">(office hours)</span>.</dd>
        <?php endforeach; ?>
      </dl>
      <?php $helpLights = array_filter(array_map('light_priorities', array_combine(array_keys(PRIORITY_LIGHTS), array_keys(PRIORITY_LIGHTS)))); ?>
      <p class="hint">Traffic light colours: <?php $helpParts = [];
        foreach ($helpLights as $hl => $hps) {
            $helpParts[] = '<strong>' . e(PRIORITY_LIGHTS[$hl]) . '</strong> = ' . e(implode(' and ', array_map('priority_label', $hps)))
                         . ' (' . e(PRIORITY_LIGHT_MEANING[$hl]) . ')';
        }
        echo implode('; ', $helpParts); ?>. The badge always shows the priority's name too.</p>
      <?php if (process_ready()): ?>
      <h3 class="help-h3">Escalation tiers</h3>
      <dl class="help-statuses">
        <dt><span class="badge badge-off">Tier 1</span></dt><dd>FAQs and IT Support.</dd>
        <?php foreach (ESCALATION_TIERS as $tierLabel): [$tierName, $tierWho] = explode(' – ', $tierLabel, 2); ?>
          <dt><span class="badge badge-off"><?= e($tierName) ?></span></dt><dd><?= e($tierWho) ?>.</dd>
        <?php endforeach; ?>
      </dl>
      <?php endif; ?>
    </section>

    <section class="panel help-tips" aria-labelledby="tips-title">
      <span class="help-cta-icon"><?= icon('file-pen', 22) ?></span>
      <h2 id="tips-title" class="help-h2">Writing a good ticket</h2>
      <ul class="help-check">
        <?php foreach (['One clear subject, e.g. "Printer on 2nd floor is jammed".', 'What happened, when, and what you already tried.',
                        'The exact error message, or a screenshot.', 'For approvals: why you need it.'] as $tip): ?>
          <li><?= icon('check-circle', 16) ?><span><?= e($tip) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </section>
  </div>
</div>

<?php /* Full width under both columns (2026-12-02): the long status list flows in columns instead of making the
         side column far longer than the FAQs. */ ?>
<section class="panel help-status-wide" id="statuses" aria-labelledby="status-title">
  <h2 id="status-title" class="help-h2">What the statuses mean</h2>
  <dl class="help-status-grid">
    <?php foreach ($statuses as $st => $meaning): ?>
      <div><dt><?= status_badge($st, true) ?></dt><dd><?= e($meaning) ?></dd></div>
    <?php endforeach; ?>
  </dl>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
