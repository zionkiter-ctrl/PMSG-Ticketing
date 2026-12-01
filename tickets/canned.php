<?php
// Saved replies (module 10): ready-made answers support staff insert into a ticket reply and edit before sending.
// Everyone in support sees them; the IT Manager/Admin changes all of them, an agent those of their own team.
// Add / Edit open in a dialog (also as a page address, ?add=1 / ?edit=ID, so it works without JavaScript).
// Switched off instead of deleted. Rules: lib/canned.php. Hidden until migration 011 has run.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('canned.view', ['agent', 'admin']);
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/canned.php';

if (!canned_ready()) {
    not_found();
}

$tabs = ['all' => 'All', 'every' => 'Every team'] + array_map(fn($g) => $g, array_combine(array_keys(SUPPORT_GROUPS), array_keys(SUPPORT_GROUPS)));
$tab = isset($tabs[(string) ($_GET['team'] ?? '')]) ? (string) $_GET['team'] : 'all';
$here = static fn(array $extra = []): string => url_with('tickets/canned.php', ($tab !== 'all' ? ['team' => $tab] : []) + $extra);
$choices = canned_group_choices($me);

$error = '';
$errorFor = '';
$old = null;   // what was typed, after a mistake
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['canned_id'] ?? 0);
    if ($action === 'save') {
        $old = ['id' => $id, 'title' => (string) ($_POST['title'] ?? ''), 'body' => (string) ($_POST['body'] ?? ''),
                'group' => (string) ($_POST['support_group'] ?? '')];
        [$error, $errorFor] = canned_save($me, $id, $old['title'], $old['body'], $old['group']);
        if ($error === '') {
            flash_set('ok', $id > 0 ? 'Saved reply updated.' : 'Saved reply added. Support staff can use it in their replies now.');
            redirect($here());
        }
    } elseif ($action === 'switch') {
        $on = ($_POST['on'] ?? '') === '1';
        $error = canned_set_active($me, $id, $on);
        if ($error === '') {
            flash_set('ok', $on ? 'Saved reply switched on.' : 'Saved reply switched off. It no longer appears in the reply box.');
        } else {
            flash_set('error', $error);
        }
        redirect($here());
    }
}

// The dialog to show open: after a mistake, or from the page address.
$editRow = null;
if ($old === null && isset($_GET['edit'])) {
    $editRow = canned_find((int) $_GET['edit']);
    if ($editRow && !canned_can_manage($me, (string) ($editRow['support_group'] ?? ''))) {
        $editRow = null;
    }
}
$dlgOpen = $old !== null || $editRow !== null || (isset($_GET['add']) && $choices);
$dlg = $old ?? ($editRow ? ['id' => (int) $editRow['id'], 'title' => $editRow['title'], 'body' => $editRow['body'],
                            'group' => (string) ($editRow['support_group'] ?? '')]
                         : ['id' => 0, 'title' => '', 'body' => '', 'group' => (string) (user_group($me) ?? '')]);

$rows = canned_list($tab);
$counts = canned_counts();

$page_title = 'Saved replies';
$nav = 'canned';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Ticket management</p>
    <h1>Saved replies</h1>
    <p class="sub">Ready-made answers for common questions. In a ticket, pick one under <strong>Saved replies…</strong> in the
      reply box: it is put in your message with the person's name filled in, and you can change it before sending.</p>
  </div>
  <?php if ($choices): ?>
    <div class="hero-actions">
      <a class="btn btn-hero" href="<?= e($here(['add' => 1])) ?>" data-modal-open="canned-dialog" data-modal-mode="add"
         data-modal-fill="<?= e(json_encode(['canned_id' => 0, 'title' => '', 'body' => '', 'support_group' => (string) (user_group($me) ?? '')])) ?>"><?= icon('file-plus', 15) ?> Add saved reply</a>
    </div>
  <?php endif; ?>
</div>

<div class="list-head canned-toolbar">
  <?= filter_tabs('tickets/canned.php', 'team', $tab, $tabs, [], $counts) ?>
</div>

<?php if (!$rows): ?>
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon('message', 26) ?></span>
    <h2>No saved replies here yet</h2>
    <p><?= $choices ? 'Add one with <strong>Add saved reply</strong>.' : 'Ask the IT Manager/Admin to add some for your team.' ?></p>
  </div>
<?php else: ?>
  <ul class="canned-list">
    <?php foreach ($rows as $c): $g = (string) ($c['support_group'] ?? ''); $mine = canned_can_manage($me, $g); $on = (int) $c['is_active'] === 1; ?>
      <li class="panel canned-item<?= $on ? '' : ' is-off' ?>">
        <div class="canned-head">
          <h2><?= e($c['title']) ?></h2>
          <span class="canned-meta">
            <?= $g === '' ? '<span class="badge badge-info">Every team</span>' : team_badge($g) ?>
            <?php if (!$on): ?><span class="badge">Switched off</span><?php endif; ?>
            <span class="muted">Used <?= (int) $c['use_count'] ?> time<?= (int) $c['use_count'] === 1 ? '' : 's' ?></span>
          </span>
        </div>
        <p class="canned-body"><?= nl2br(e(mb_strimwidth((string) $c['body'], 0, 320, '…'))) ?></p>
        <?php if ($c['updated_by_name']): ?><p class="canned-by">Last changed by <?= e($c['updated_by_name']) ?> · <?= time_tag((string) $c['updated_at']) ?></p><?php endif; ?>
        <?php if ($mine): ?>
          <details class="row-menu" data-dropdown>
            <summary class="icon-btn row-menu-btn" aria-label="Actions for <?= e($c['title']) ?>"><?= icon('more', 18) ?></summary>
            <div class="row-menu-panel">
              <a class="row-menu-item" href="<?= e($here(['edit' => (int) $c['id']])) ?>" data-modal-open="canned-dialog" data-modal-mode="edit"
                 data-modal-fill="<?= e(json_encode(['canned_id' => (int) $c['id'], 'title' => $c['title'], 'body' => $c['body'], 'support_group' => $g], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('file-pen', 15) ?> Edit</a>
              <form method="post" action="<?= e($here()) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="switch">
                <input type="hidden" name="canned_id" value="<?= (int) $c['id'] ?>">
                <input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
                <button type="submit" class="row-menu-item <?= $on ? 'row-menu-danger' : 'row-menu-ok' ?>"><?= icon($on ? 'x-circle' : 'check-circle', 15) ?> <?= $on ? 'Switch off' : 'Switch on' ?></button>
              </form>
            </div>
          </details>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<?php if ($choices): ?>
<dialog class="cat-dialog canned-dialog" id="canned-dialog" aria-labelledby="canned-dialog-title" data-modal
        data-modal-params="add,edit"<?= $dlgOpen ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e($here()) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="canned_id" value="<?= (int) $dlg['id'] ?>">
    <header class="cat-dialog-head">
      <h2 id="canned-dialog-title" data-modal-title="add:Add a saved reply,edit:Edit saved reply"><?= $dlg['id'] ? 'Edit saved reply' : 'Add a saved reply' ?></h2>
      <a class="icon-btn" href="<?= e($here()) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <div class="grid-2">
      <div>
        <label for="c-title">Name</label>
        <input id="c-title" name="title" type="text" maxlength="<?= CANNED_TITLE_MAX ?>" required placeholder="e.g. Password reset done"
               value="<?= e($dlg['title']) ?>"<?= $errorFor === 'title' ? ' aria-invalid="true" aria-describedby="c-err"' : '' ?>>
      </div>
      <div>
        <label for="c-group">For</label>
        <select id="c-group" name="support_group"<?= $errorFor === 'group' ? ' aria-invalid="true" aria-describedby="c-err"' : '' ?>>
          <?php foreach ($choices as $g => $label): ?>
            <option value="<?= e((string) $g) ?>"<?= $dlg['group'] === (string) $g ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <label for="c-body">Reply</label>
    <textarea id="c-body" name="body" rows="8" maxlength="<?= CANNED_BODY_MAX ?>" required
              placeholder="Hi {name}, …"<?= $errorFor === 'body' ? ' aria-invalid="true" aria-describedby="c-err"' : '' ?>><?= e($dlg['body']) ?></textarea>
    <p class="hint">Filled in when used: <code>{name}</code> the requester's first name, <code>{ref}</code> the ticket number,
      <code>{me}</code> your name.</p>
    <?php if ($error !== ''): ?><p class="field-error" id="c-err" role="alert"><?= icon('alert-circle', 14) ?> <?= e($error) ?></p><?php endif; ?>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e($here()) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Saving…" data-modal-title="add:Add reply,edit:Save"><?= $dlg['id'] ? 'Save' : 'Add reply' ?></button>
    </footer>
  </form>
</dialog>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
