<?php
// "Needs your attention" panel (dashboard.php), for employees and support staff.
// Expects from the page: $attentionRows ([subject, reference, what to do, priority]), $attentionTotal, $isEmployee.
// With nothing to show it stays on the page as a calm "You're all caught up" panel.
$attnEmployee = $isEmployee;
$attnLead = $attnEmployee
    ? 'These requests are waiting for your reply or completion confirmation.'
    : 'Tickets where the requester replied, and tickets past their due time.';
$attnMoreHref = $attnEmployee ? url_with('tickets/mine.php', ['show' => 'all']) : url_with('tickets/queue.php', ['view' => 'all', 'sort' => 'due']);
$attnMoreLabel = $attnEmployee ? 'more in My Tickets' : 'more in the queue';
?>
<?php if ($attentionRows): ?>
<section class="attention-panel" aria-labelledby="attention-title">
  <div class="attention-head">
    <span class="attention-icon"><?= icon('alert-circle', 20) ?></span>
    <div>
      <h2 id="attention-title">Needs your attention</h2>
      <p><?= e($attnLead) ?></p>
    </div>
  </div>
  <ul class="attention-list">
    <?php foreach ($attentionRows as $aRow): [$aSubject, $aRef, $aTodo] = $aRow; $aPrio = (string) ($aRow[3] ?? ''); ?>
      <li>
        <div class="attention-item">
          <strong class="attention-subject"><?= e($aSubject) ?></strong>
          <span class="attention-meta"><?= $aPrio !== '' ? priority_badge($aPrio) . ' ' : '' ?><span class="ref"><?= e($aRef) ?></span> · <?= e($aTodo) ?></span>
        </div>
        <a class="btn attention-btn" href="<?= e(ticket_url($aRef)) ?>"><?= $attnEmployee ? 'Review request' : 'Open ticket' ?><?= icon('arrow-right', 15) ?><span
           class="visually-hidden"> <?= e($aRef) ?></span></a>
      </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($attentionTotal > count($attentionRows)): ?>
    <p class="attention-more"><a class="panel-link" href="<?= e($attnMoreHref) ?>">
      <?= (int) ($attentionTotal - count($attentionRows)) ?> <?= e($attnMoreLabel) ?><?= icon('chevron-right', 15) ?></a></p>
  <?php endif; ?>
</section>
<?php else: ?>
<section class="attention-panel is-clear" aria-labelledby="attention-title">
  <div class="attention-head">
    <span class="attention-icon"><?= icon('check-circle', 20) ?></span>
    <div>
      <h2 id="attention-title">You're all caught up</h2>
      <p><?= $attnEmployee ? 'Nothing needs your reply or confirmation right now.'
                           : 'No replies or overdue tickets need you right now.' ?></p>
    </div>
  </div>
</section>
<?php endif; ?>
