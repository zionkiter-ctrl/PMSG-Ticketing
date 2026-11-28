<?php
// Categories (module 4, IT Manager/Admin only): the request catalog employees choose from on Create New Ticket,
// per team and request type, with one level of sub-categories. Add, rename, describe, set "needs approval",
// reorder, switch off / on. Nothing is deleted (tickets keep their category). Rules: lib/catalog_admin.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role(['admin']);
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/catalog_admin.php';

$team = (string) ($_GET['team'] ?? 'ITG');
if (!isset(SUPPORT_GROUPS[$team])) {
    $team = 'ITG';
}
$self = url_with('admin/categories.php', ['team' => $team]);

$error = '';
$errorFor = '';      // which form the error belongs to: 'add-<type>', 'sub-<id>', 'edit-<id>' (shown under it, kept open)
$old = [];           // what was typed, shown again after a mistake

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $old = ['name' => (string) ($_POST['name'] ?? ''), 'description' => (string) ($_POST['description'] ?? ''),
            'requires_approval' => !empty($_POST['requires_approval'])];
    $anchor = '';
    switch ($action) {
        case 'add':
            $type = (string) ($_POST['type'] ?? '');
            [$newId, $err] = admin_add_category($me, $team, $type, null, $_POST);
            $error = (string) $err;
            $errorFor = 'add-' . $type;
            $done = 'Category added. Employees can choose it on Create New Ticket now.';
            $anchor = 'cat-' . $newId;
            break;
        case 'add_sub':
            [$newId, $err] = admin_add_category($me, $team, '', $id, $_POST);
            $error = (string) $err;
            $errorFor = 'sub-' . $id;
            $done = 'Sub-category added.';
            $anchor = 'cat-' . $newId;
            break;
        case 'edit':
            $error = (string) admin_edit_category($me, $id, $_POST);
            $errorFor = 'edit-' . $id;
            $done = 'Category saved. Changes apply to new tickets.';
            $anchor = 'cat-' . $id;
            break;
        case 'switch':
            $on = ($_POST['to'] ?? '') === 'on';
            $error = (string) admin_set_category_active($me, $id, $on);
            $errorFor = 'flash';
            $done = $on ? 'Category switched on: employees can choose it again.' : 'Category switched off: it no longer appears for new tickets. Existing tickets keep it.';
            $anchor = 'cat-' . $id;
            break;
        case 'move':
            $error = (string) admin_move_category($me, $id, (string) ($_POST['dir'] ?? ''));
            $errorFor = 'flash';
            $done = '';
            $anchor = 'cat-' . $id;
            break;
        default:
            $error = 'That action is not available.';
            $errorFor = 'flash';
    }
    if ($error === '') {
        if ($done !== '') {
            flash_set('ok', $done);
        }
        redirect('admin/categories.php?team=' . rawurlencode($team) . ($anchor !== '' && $anchor !== 'cat-0' ? '#' . $anchor : ''));
    }
}

$tree = admin_category_tree($team);
if ($error !== '' && $errorFor !== 'flash') {   // is the form the error belongs to on this page?
    $keys = [];
    foreach ($tree as $type => $cats) {
        $keys[] = 'add-' . $type;
        foreach ($cats as $c) {
            $keys[] = 'sub-' . $c['id'];
            $keys[] = 'edit-' . $c['id'];
            foreach ($c['children'] as $k) {
                $keys[] = 'edit-' . $k['id'];
            }
        }
    }
    if (!in_array($errorFor, $keys, true)) {
        $errorFor = 'flash';
    }
}
if ($error !== '' && $errorFor === 'flash') {
    flash_set('error', $error);
    redirect('admin/categories.php?team=' . rawurlencode($team));
}
$teamCounts = admin_category_counts();
$typeNote = [
    'access'   => 'Access to equipment, software, systems or accounts. Often needs approval.',
    'incident' => 'Something broken or not working as it should.',
    'service'  => 'A service, a review or a document from the team.',
];

// The small form used to add and edit (name, description, needs approval).
$fieldsHtml = static function (string $key, array $values, bool $askApproval, string $error) use ($errorFor): string {
    $bad = $error !== '' && $errorFor === $key;
    $h = '<label for="' . e($key) . '-name">Name</label>'
       . '<input id="' . e($key) . '-name" name="name" type="text" maxlength="' . CATEGORY_NAME_MAX . '" required value="' . e($values['name'] ?? '') . '"'
       . ($bad ? ' aria-invalid="true" aria-describedby="' . e($key) . '-err"' : '') . '>'
       . '<label for="' . e($key) . '-desc">Short description <span class="muted">(optional, shown on Create New Ticket)</span></label>'
       . '<input id="' . e($key) . '-desc" name="description" type="text" maxlength="' . CATEGORY_DESC_MAX . '" value="' . e($values['description'] ?? '') . '">';
    if ($askApproval) {
        $h .= '<label class="check cat-approval"><input type="checkbox" name="requires_approval" value="1"' . (!empty($values['requires_approval']) ? ' checked' : '') . '>'
            . '<span>Needs IT Manager/Admin approval <span class="muted">— new tickets wait for approval first</span></span></label>';
    }
    if ($bad) {
        $h .= '<p class="field-error" id="' . e($key) . '-err">' . e($error) . '</p>';
    }
    return $h;
};
$errValues = static fn(string $key, array $defaults) => ($error !== '' && $errorFor === $key) ? $old : $defaults;

// Move / switch buttons for one category row.
$rowActions = static function (array $c, bool $first, bool $last) use ($self): string {
    $id = (int) $c['id'];
    $on = (int) $c['is_active'] === 1;
    $form = static fn(string $inner, string $confirm = '') => '<form method="post" action="' . e($self) . '"'
        . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_field() . '<input type="hidden" name="id" value="' . $id . '">' . $inner . '</form>';
    $h = '<div class="cat-actions">';
    $h .= $form('<input type="hidden" name="action" value="move"><input type="hidden" name="dir" value="up">'
              . '<button type="submit" class="icon-btn cat-move" title="Move up"' . ($first ? ' disabled' : '') . '>' . icon('arrow-up', 15)
              . '<span class="visually-hidden">Move ' . e($c['name']) . ' up</span></button>');
    $h .= $form('<input type="hidden" name="action" value="move"><input type="hidden" name="dir" value="down">'
              . '<button type="submit" class="icon-btn cat-move" title="Move down"' . ($last ? ' disabled' : '') . '>' . icon('arrow-down', 15)
              . '<span class="visually-hidden">Move ' . e($c['name']) . ' down</span></button>');
    $h .= $form('<input type="hidden" name="action" value="switch"><input type="hidden" name="to" value="' . ($on ? 'off' : 'on') . '">'
              . '<button type="submit" class="btn btn-quiet btn-sm' . ($on ? '' : ' cat-switch-on') . '">' . ($on ? 'Switch off' : 'Switch on')
              . '<span class="visually-hidden"> ' . e($c['name']) . '</span></button>',
                $on ? 'Switch off "' . $c['name'] . '"? It will no longer appear for new tickets'
                      . (!empty($c['children']) ? ', and its ' . count($c['children']) . ' sub-categor' . (count($c['children']) === 1 ? 'y is' : 'ies are') . ' hidden too' : '')
                      . '. Tickets that use it keep it.' : '');
    return $h . '</div>';
};
$countLine = static function (array $c): string {
    $n = (int) $c['tickets'];
    if ($n === 0) {
        return '<span class="muted">No tickets yet</span>';
    }
    $open = (int) $c['open_tickets'];
    return $n . ' ticket' . ($n === 1 ? '' : 's') . ($open > 0 ? ' · ' . $open . ' open' : '');
};

$page_title = 'Categories';
$nav = 'categories';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">System administration</p>
    <h1>Categories</h1>
    <p class="sub">What employees choose on Create New Ticket, per team and request type. Switched-off categories
      disappear for new tickets; tickets that use them keep them.</p>
  </div>
</div>

<div class="list-head">
  <?= filter_tabs('admin/categories.php', 'team', $team, array_combine(array_keys(SUPPORT_GROUPS), array_keys(SUPPORT_GROUPS)), [], $teamCounts) ?>
</div>
<p class="cat-team-name"><?= team_badge($team) ?> <?= e(preg_replace('/^\w+\s+–\s+/u', '', SUPPORT_GROUPS[$team])) ?> ·
  <?= e(implode(', ', array_map(fn($t) => REQUEST_TYPES[$t], GROUP_REQUEST_TYPES[$team]))) ?></p>

<?php foreach ($tree as $type => $cats): $addKey = 'add-' . $type; ?>
  <section class="panel cat-section" aria-labelledby="sec-<?= e($type) ?>">
    <header class="cat-section-head">
      <div>
        <h2 id="sec-<?= e($type) ?>"><?= e(REQUEST_TYPES[$type]) ?>s</h2>
        <p class="hint"><?= e($typeNote[$type] ?? '') ?></p>
      </div>
      <details class="cat-add"<?= $error !== '' && $errorFor === $addKey ? ' open' : '' ?>>
        <summary class="btn btn-quiet btn-sm"><?= icon('file-plus', 15) ?> Add category</summary>
        <form method="post" action="<?= e($self) ?>" class="cat-form" data-busy-form>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add"><input type="hidden" name="type" value="<?= e($type) ?>">
          <?= $fieldsHtml($addKey, $errValues($addKey, []), true, $error) ?>
          <p class="hint">Add sub-categories afterwards if employees should choose more precisely; approval is then set per sub-category.</p>
          <p class="form-actions"><button type="submit" class="btn" data-busy-label="Adding…">Add category</button></p>
        </form>
      </details>
    </header>

    <?php if (!$cats): ?>
      <p class="cat-empty"><?= icon('layers', 18) ?> No categories yet. Employees cannot raise <?= e(strtolower(REQUEST_TYPES[$type])) ?>s for <?= e($team) ?> until there is one.</p>
    <?php endif; ?>
    <ol class="cat-list">
      <?php foreach ($cats as $i => $c): $cid = (int) $c['id']; $on = (int) $c['is_active'] === 1;
            $activeKids = count(array_filter($c['children'], fn($k) => (int) $k['is_active'] === 1)); ?>
        <li class="cat-card<?= $on ? '' : ' is-off' ?>" id="cat-<?= $cid ?>">
          <div class="cat-row">
            <div class="cat-main">
              <strong class="cat-name"><?= e($c['name']) ?></strong>
              <?php if (!$on): ?><span class="badge badge-off">Switched off</span><?php endif; ?>
              <?php if ($activeKids === 0 && (int) $c['requires_approval'] === 1): ?><span class="badge badge-warn">Needs approval</span><?php endif; ?>
              <?php if ($c['children']): ?><span class="badge badge-info"><?= count($c['children']) ?> sub-categor<?= count($c['children']) === 1 ? 'y' : 'ies' ?></span><?php endif; ?>
              <?php if ($c['description']): ?><span class="cat-desc"><?= e($c['description']) ?></span><?php endif; ?>
              <span class="cat-count"><?= $countLine($c) ?></span>
            </div>
            <?= $rowActions($c, $i === 0, $i === count($cats) - 1) ?>
          </div>
          <div class="cat-tools">
            <?php $editKey = 'edit-' . $cid; ?>
            <details class="cat-tool"<?= $error !== '' && $errorFor === $editKey ? ' open' : '' ?>>
              <summary><?= icon('file-pen', 14) ?> Edit</summary>
              <form method="post" action="<?= e($self) ?>" class="cat-form" data-busy-form>
                <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= $cid ?>">
                <?= $fieldsHtml($editKey, $errValues($editKey, ['name' => $c['name'], 'description' => $c['description'], 'requires_approval' => (int) $c['requires_approval'] === 1]), $activeKids === 0, $error) ?>
                <?php if ($activeKids > 0): ?><p class="hint">Approval is set on each sub-category.</p><?php endif; ?>
                <p class="form-actions"><button type="submit" class="btn" data-busy-label="Saving…">Save</button></p>
              </form>
            </details>
            <?php $subKey = 'sub-' . $cid; ?>
            <details class="cat-tool"<?= $error !== '' && $errorFor === $subKey ? ' open' : '' ?>>
              <summary><?= icon('file-plus', 14) ?> Add sub-category</summary>
              <form method="post" action="<?= e($self) ?>" class="cat-form" data-busy-form>
                <?= csrf_field() ?><input type="hidden" name="action" value="add_sub"><input type="hidden" name="id" value="<?= $cid ?>">
                <?= $fieldsHtml($subKey, $errValues($subKey, []), true, $error) ?>
                <?php if (!$c['children']): ?><p class="hint">After this, employees pick a sub-category of "<?= e($c['name']) ?>" instead of "<?= e($c['name']) ?>" itself.</p><?php endif; ?>
                <p class="form-actions"><button type="submit" class="btn" data-busy-label="Adding…">Add sub-category</button></p>
              </form>
            </details>
          </div>

          <?php if ($c['children']): ?>
            <ol class="cat-children">
              <?php foreach ($c['children'] as $j => $k): $kid = (int) $k['id']; $kon = (int) $k['is_active'] === 1; $kEdit = 'edit-' . $kid; ?>
                <li class="cat-child<?= $kon && $on ? '' : ' is-off' ?>" id="cat-<?= $kid ?>">
                  <div class="cat-row">
                    <div class="cat-main">
                      <span class="cat-name"><?= e($k['name']) ?></span>
                      <?php if (!$kon): ?><span class="badge badge-off">Switched off</span>
                      <?php elseif (!$on): ?><span class="badge badge-off">Hidden: main category is off</span><?php endif; ?>
                      <?php if ((int) $k['requires_approval'] === 1): ?><span class="badge badge-warn">Needs approval</span><?php endif; ?>
                      <?php if ($k['description']): ?><span class="cat-desc"><?= e($k['description']) ?></span><?php endif; ?>
                      <span class="cat-count"><?= $countLine($k) ?></span>
                    </div>
                    <?= $rowActions($k, $j === 0, $j === count($c['children']) - 1) ?>
                  </div>
                  <details class="cat-tool"<?= $error !== '' && $errorFor === $kEdit ? ' open' : '' ?>>
                    <summary><?= icon('file-pen', 14) ?> Edit</summary>
                    <form method="post" action="<?= e($self) ?>" class="cat-form" data-busy-form>
                      <?= csrf_field() ?><input type="hidden" name="action" value="edit"><input type="hidden" name="id" value="<?= $kid ?>">
                      <?= $fieldsHtml($kEdit, $errValues($kEdit, ['name' => $k['name'], 'description' => $k['description'], 'requires_approval' => (int) $k['requires_approval'] === 1]), true, $error) ?>
                      <p class="form-actions"><button type="submit" class="btn" data-busy-label="Saving…">Save</button></p>
                    </form>
                  </details>
                </li>
              <?php endforeach; ?>
            </ol>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>
<?php endforeach; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
