<?php
// Categories (module 4; IT Manager/Admin, or a role given "Categories" on Roles & permissions): the request catalog employees choose from on Create New Ticket,
// per team and request type, with one level of sub-categories. Add, rename, describe, set "needs approval",
// reorder, switch off / on. Nothing is deleted (tickets keep their category). Rules: lib/catalog_admin.php.
//
// Layout (redesign 2026-11-28): team tabs, then request-type tabs, one list at a time. Each main category is a row
// that folds open to show its sub-categories and a one-line "Add sub-category". Row actions (edit, move, switch
// off / on) sit in a "⋯" menu. Add and Edit open in a dialog: a page URL (?add=1 / ?edit=ID) that also works
// without JavaScript; app.js opens it in place.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('categories.view');
$canAdd = user_can($me, 'categories.create');
$canEdit = user_can($me, 'categories.edit');
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/catalog_admin.php';

$team = (string) ($_REQUEST['team'] ?? 'ITG');
if (!isset(SUPPORT_GROUPS[$team])) {
    $team = 'ITG';
}
$types = GROUP_REQUEST_TYPES[$team];
$type = (string) ($_REQUEST['type'] ?? $types[0]);
if (!in_array($type, $types, true)) {
    $type = $types[0];
}
// This list's address; $extra adds open= (a folded category to show open) or a #anchor.
$here = static fn(array $extra = [], string $anchor = ''): string =>
    'admin/categories.php?' . http_build_query(['team' => $team, 'type' => $type] + $extra) . ($anchor !== '' ? '#' . $anchor : '');

$error = '';
$errorFor = '';      // 'dialog' (the add / edit dialog) or 'sub-<id>' (the inline add under a category)
$old = [];           // what was typed, shown again after a mistake
$dialog = null;      // ['mode' => 'add'|'edit', 'id' => int] when the add / edit dialog is shown

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $openId = (int) ($_POST['open'] ?? 0);   // the main category to show open again afterwards
    $old = ['name' => (string) ($_POST['name'] ?? ''), 'description' => (string) ($_POST['description'] ?? ''),
            'requires_approval' => !empty($_POST['requires_approval'])];
    $done = '';
    $back = $here($openId ? ['open' => $openId] : []);
    if (!(in_array($action, ['add', 'add_sub'], true) ? $canAdd : $canEdit)) {
        deny_change();
    }
    switch ($action) {
        case 'add':
            [$newId, $err] = admin_add_category($me, $team, $type, null, $_POST);
            $error = (string) $err;
            $errorFor = 'dialog';
            $dialog = ['mode' => 'add', 'id' => 0];
            $done = 'Category added. Employees can choose it on Create New Ticket now.';
            $back = $here(['open' => $newId], 'cat-' . $newId);
            break;
        case 'add_sub':
            [$newId, $err] = admin_add_category($me, $team, '', $id, $_POST);
            $error = (string) $err;
            $errorFor = 'sub-' . $id;
            $done = 'Sub-category added.';
            $back = $here(['open' => $id], 'cat-' . $newId);
            break;
        case 'edit':
            $error = (string) admin_edit_category($me, $id, $_POST);
            $errorFor = 'dialog';
            $dialog = ['mode' => 'edit', 'id' => $id];
            $done = 'Category saved. Changes apply to new tickets.';
            $back = $here($openId ? ['open' => $openId] : [], 'cat-' . $id);
            break;
        case 'switch':
            $on = ($_POST['to'] ?? '') === 'on';
            $error = (string) admin_set_category_active($me, $id, $on);
            $done = $on ? 'Switched on: employees can choose it again.' : 'Switched off: it no longer appears for new tickets. Tickets that use it keep it.';
            $back = $here($openId ? ['open' => $openId] : [], 'cat-' . $id);
            break;
        case 'move':
            $error = (string) admin_move_category($me, $id, (string) ($_POST['dir'] ?? ''));
            $back = $here($openId ? ['open' => $openId] : [], 'cat-' . $id);
            break;
        default:
            $error = 'That action is not available.';
    }
    if ($error === '') {
        if ($done !== '') {
            flash_set('ok', $done);
        }
        redirect($back);
    }
    if ($errorFor === '') {   // menu actions (switch, move): the message as a pop-up
        flash_set('error', $error);
        redirect($back);
    }
}

$tree = admin_category_tree($team);
$cats = $tree[$type] ?? [];
$byId = [];
foreach ($cats as $c) {
    $byId[(int) $c['id']] = $c + ['main' => true];
    foreach ($c['children'] as $k) {
        $byId[(int) $k['id']] = $k + ['main' => false, 'activeKids' => 0, 'parent' => (int) $c['id']];
    }
}
// The inline add under a category whose list is not shown here (stale tab): show the message as a pop-up instead
if ($error !== '' && str_starts_with($errorFor, 'sub-') && !isset($byId[(int) substr($errorFor, 4)])) {
    flash_set('error', $error);
    redirect($here());
}
// The dialog from the address (?add=1 / ?edit=ID), unless a POST already decided it
if ($dialog === null) {
    if (($_GET['add'] ?? '') === '1' && $canAdd) {
        $dialog = ['mode' => 'add', 'id' => 0];
    } elseif ($canEdit && isset($byId[(int) ($_GET['edit'] ?? 0)])) {
        $dialog = ['mode' => 'edit', 'id' => (int) $_GET['edit']];
    }
}
if ($dialog && $dialog['mode'] === 'edit' && !isset($byId[$dialog['id']])) {
    if ($error !== '') {
        flash_set('error', $error);
    }
    redirect($here());
}
$openId = (int) ($_GET['open'] ?? ($_POST['open'] ?? 0));
if (str_starts_with($errorFor, 'sub-')) {
    $openId = (int) substr($errorFor, 4);
}

$typeCounts = [];
foreach ($types as $t) {
    $typeCounts[$t] = count($tree[$t] ?? []);   // every category in the list, switched-off ones too
}
$teamCounts = admin_category_counts();
$typeNote = [
    'access'   => 'Access to equipment, software, systems or accounts. Often needs approval.',
    'incident' => 'Something broken or not working as it should.',
    'service'  => 'A service, a review or a document from the team.',
];
$selfUrl = url($here());

// "3 tickets · 1 open" / "No tickets yet"
$countLine = static function (array $c): string {
    $n = (int) $c['tickets'];
    if ($n === 0) {
        return 'No tickets yet';
    }
    $open = (int) $c['open_tickets'];
    return $n . ' ticket' . ($n === 1 ? '' : 's') . ($open > 0 ? ' · ' . $open . ' open' : '');
};
$activeKids = static fn(array $c): int => count(array_filter($c['children'] ?? [], fn($k) => (int) $k['is_active'] === 1));
// The data the Edit link carries, so app.js can fill the dialog without a reload.
$editData = static function (array $c, bool $heading): string {
    return json_encode(['id' => (int) $c['id'], 'name' => $c['name'], 'description' => (string) $c['description'],
                        'approval' => (int) $c['requires_approval'] === 1, 'heading' => $heading], JSON_UNESCAPED_UNICODE);
};
// The "⋯" menu of one row.
$menu = static function (array $c, bool $first, bool $last, int $openFor, bool $heading) use ($here, $selfUrl, $editData): string {
    $id = (int) $c['id'];
    $on = (int) $c['is_active'] === 1;
    $kids = count($c['children'] ?? []);
    $hidden = '<input type="hidden" name="id" value="' . $id . '">'
        . ($openFor ? '<input type="hidden" name="open" value="' . $openFor . '">'
                    : '<input type="hidden" name="open" value="0" data-open-main="' . $id . '">');   // app.js: the row's open state
    $btn = static fn(string $action, string $extra, string $iconName, string $label, bool $disabled = false, string $confirm = '', string $cls = '') =>
        '<form method="post" action="' . e($selfUrl) . '"' . ($confirm !== '' ? ' data-confirm="' . e($confirm) . '"' : '') . '>'
        . csrf_field() . '<input type="hidden" name="action" value="' . $action . '">' . $extra . $hidden
        . '<button type="submit" class="row-menu-item' . $cls . '"' . ($disabled ? ' disabled' : '') . '>' . icon($iconName, 15) . ' ' . $label . '</button></form>';
    $confirmOff = 'Switch off "' . $c['name'] . '"? It will no longer appear for new tickets'
        . ($kids ? ', and its ' . $kids . ' sub-categor' . ($kids === 1 ? 'y is' : 'ies are') . ' hidden too' : '')
        . '. Tickets that use it keep it.';
    return '<details class="row-menu" data-dropdown>'
        . '<summary class="icon-btn row-menu-btn" aria-label="Actions for ' . e($c['name']) . '">' . icon('more', 18) . '</summary>'
        . '<div class="row-menu-panel">'
        . '<a class="row-menu-item" href="' . e(url($here(['edit' => $id] + ($openFor ? ['open' => $openFor] : [])))) . '" data-cat-edit="' . e($editData($c, $heading)) . '"'
        . ($openFor ? ' data-cat-open="' . $openFor . '"' : '') . '>' . icon('file-pen', 15) . ' Edit</a>'
        . $btn('move', '<input type="hidden" name="dir" value="up">', 'arrow-up', 'Move up', $first)
        . $btn('move', '<input type="hidden" name="dir" value="down">', 'arrow-down', 'Move down', $last)
        . ($on ? $btn('switch', '<input type="hidden" name="to" value="off">', 'eye-off', 'Switch off', false, $confirmOff, ' row-menu-danger')
               : $btn('switch', '<input type="hidden" name="to" value="on">', 'eye', 'Switch on', false, '', ' row-menu-ok'))
        . '</div></details>';
};

// The dialog's starting values
$dlg = ['name' => '', 'description' => '', 'approval' => false, 'heading' => false, 'title' => 'Add category', 'id' => 0];
if ($dialog && $dialog['mode'] === 'edit') {
    $dc = $byId[$dialog['id']];
    $dlg = ['name' => $dc['name'], 'description' => (string) $dc['description'], 'approval' => (int) $dc['requires_approval'] === 1,
            'heading' => $dc['main'] && $activeKids($dc) > 0, 'title' => 'Edit category', 'id' => $dialog['id']];
}
if ($error !== '' && $errorFor === 'dialog') {
    $dlg = ['name' => $old['name'], 'description' => $old['description'], 'approval' => $old['requires_approval']] + $dlg;
}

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
  <?php if ($canAdd): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url($here(['add' => 1]))) ?>" data-cat-add><?= icon('file-plus', 15) ?> Add category</a>
  </div>
  <?php endif; ?>
</div>
<?php if (!$canAdd && !$canEdit): ?><?= view_only_notice('the categories') ?><?php endif; ?>

<div class="list-head">
  <?= filter_tabs('admin/categories.php', 'team', $team, array_combine(array_keys(SUPPORT_GROUPS), array_keys(SUPPORT_GROUPS)), [], $teamCounts) ?>
</div>

<div class="cat-toolbar">
  <nav class="seg" aria-label="Request type">
    <?php foreach ($types as $t): ?>
      <a href="<?= e(url_with('admin/categories.php', ['team' => $team, 'type' => $t])) ?>"<?= $t === $type ? ' aria-current="page"' : '' ?>>
        <?= e(REQUEST_TYPES[$t]) ?>s <span class="count"><?= (int) $typeCounts[$t] ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($cats): ?>
    <div class="search-field cat-search">
      <?= icon('search', 16) ?>
      <label for="cat-find" class="visually-hidden">Find a category</label>
      <input id="cat-find" type="search" placeholder="Find a category…" data-cat-filter autocomplete="off">
    </div>
  <?php endif; ?>
</div>

<section class="panel catx-panel" aria-labelledby="catx-h">
  <header class="catx-head">
    <div>
      <h2 id="catx-h"><?= team_badge($team) ?> <?= e(REQUEST_TYPES[$type]) ?>s</h2>
      <p class="hint"><?= e($typeNote[$type] ?? '') ?> Open a category to see and add its sub-categories.</p>
    </div>
  </header>

  <?php if (!$cats): ?>
    <div class="catx-empty">
      <span class="empty-icon"><?= icon('list-tree', 24) ?></span>
      <strong>No categories yet</strong>
      <p>Employees cannot raise <?= e(strtolower(REQUEST_TYPES[$type])) ?>s for <?= e($team) ?> until there is at least one.</p>
      <?php if ($canAdd): ?><a class="btn" href="<?= e(url($here(['add' => 1]))) ?>" data-cat-add><?= icon('file-plus', 15) ?> Add the first category</a><?php endif; ?>
    </div>
  <?php else: ?>
    <p class="catx-nomatch" data-cat-nomatch hidden>No category matches that search.</p>
    <ol class="catx-list">
      <?php foreach ($cats as $i => $c): $cid = (int) $c['id']; $on = (int) $c['is_active'] === 1; $kids = $activeKids($c);
            $names = mb_strtolower($c['name'] . ' ' . implode(' ', array_column($c['children'], 'name'))); $subKey = 'sub-' . $cid; ?>
        <li class="catx<?= $on ? '' : ' is-off' ?>" id="cat-<?= $cid ?>" data-cat-names="<?= e($names) ?>">
          <details class="catx-item"<?= $openId === $cid ? ' open' : '' ?>>
            <summary class="catx-row">
              <span class="catx-chev" aria-hidden="true"><?= icon('chevron-right', 16) ?></span>
              <span class="catx-main">
                <span class="catx-name"><?= e($c['name']) ?></span>
                <span class="catx-tags">
                  <?php if (!$on): ?><span class="badge badge-off">Switched off</span><?php endif; ?>
                  <?php if ($kids === 0 && (int) $c['requires_approval'] === 1): ?><span class="badge badge-warn">Needs approval</span><?php endif; ?>
                  <span class="catx-chip"><?= count($c['children']) ?: 'No' ?> sub-categor<?= count($c['children']) === 1 ? 'y' : 'ies' ?></span>
                </span>
              </span>
              <span class="catx-count"><?= e($countLine($c)) ?></span>
            </summary>
            <div class="catx-body">
              <p class="catx-desc"><?= $c['description'] ? e($c['description']) : '<span class="muted">No description.</span>' ?></p>
              <?php if ($c['children']): ?>
                <ol class="catx-subs">
                  <?php foreach ($c['children'] as $j => $k): $kid = (int) $k['id']; $kon = (int) $k['is_active'] === 1; ?>
                    <li class="catx-sub<?= $kon && $on ? '' : ' is-off' ?>" id="cat-<?= $kid ?>">
                      <span class="catx-main">
                        <span class="catx-name"><?= e($k['name']) ?></span>
                        <span class="catx-tags">
                          <?php if (!$kon): ?><span class="badge badge-off">Switched off</span>
                          <?php elseif (!$on): ?><span class="badge badge-off">Hidden: main category is off</span><?php endif; ?>
                          <?php if ((int) $k['requires_approval'] === 1): ?><span class="badge badge-warn">Needs approval</span><?php endif; ?>
                        </span>
                        <?php if ($k['description']): ?><span class="catx-subdesc"><?= e($k['description']) ?></span><?php endif; ?>
                      </span>
                      <span class="catx-count"><?= e($countLine($k)) ?></span>
                      <?= $canEdit ? $menu($k, $j === 0, $j === count($c['children']) - 1, $cid, false) : '' ?>
                    </li>
                  <?php endforeach; ?>
                </ol>
              <?php else: ?>
                <p class="catx-leafnote"><?= icon('info', 15) ?> No sub-categories: employees choose "<?= e($c['name']) ?>" itself.
                  Adding one turns it into a heading, and approval is then set per sub-category.</p>
              <?php endif; ?>
              <?php if ($canAdd): ?>
              <form method="post" action="<?= e($selfUrl) ?>" class="catx-addsub" data-busy-form>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_sub"><input type="hidden" name="id" value="<?= $cid ?>">
                <label for="<?= e($subKey) ?>" class="visually-hidden">New sub-category of <?= e($c['name']) ?></label>
                <input id="<?= e($subKey) ?>" name="name" type="text" maxlength="<?= CATEGORY_NAME_MAX ?>" required placeholder="New sub-category name…"
                       value="<?= e($error !== '' && $errorFor === $subKey ? $old['name'] : '') ?>"<?= $error !== '' && $errorFor === $subKey ? ' aria-invalid="true" aria-describedby="' . e($subKey) . '-err"' : '' ?>>
                <label for="<?= e($subKey) ?>-desc" class="visually-hidden">Short description (optional)</label>
                <input id="<?= e($subKey) ?>-desc" name="description" type="text" maxlength="<?= CATEGORY_DESC_MAX ?>" placeholder="Short description (optional)"
                       class="catx-adddesc" value="<?= e($error !== '' && $errorFor === $subKey ? $old['description'] : '') ?>">
                <label class="check catx-check"><input type="checkbox" name="requires_approval" value="1"<?= $error !== '' && $errorFor === $subKey && $old['requires_approval'] ? ' checked' : '' ?>>
                  <span>Needs approval</span></label>
                <button type="submit" class="btn btn-quiet" data-busy-label="Adding…"><?= icon('file-plus', 15) ?> Add</button>
                <?php if ($error !== '' && $errorFor === $subKey): ?><p class="field-error catx-err" id="<?= e($subKey) ?>-err"><?= e($error) ?></p><?php endif; ?>
              </form>
              <?php endif; ?>
            </div>
          </details>
          <?= $canEdit ? $menu($c, $i === 0, $i === count($cats) - 1, 0, $kids > 0) : '' ?>
        </li>
      <?php endforeach; ?>
    </ol>
  <?php endif; ?>
</section>

<?php /* Add / Edit dialog. Shown by the page itself for ?add=1 / ?edit=ID (and after a mistake), opened in place by
         app.js from the "Add category" button and the Edit items. */ ?>
<?php if ($canAdd || $canEdit): ?>
<dialog class="cat-dialog" id="cat-dialog" aria-labelledby="cat-dialog-title" data-cat-dialog<?= $dialog ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e($selfUrl) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $dlg['id'] ? 'edit' : 'add' ?>" data-cat-action>
    <input type="hidden" name="id" value="<?= (int) $dlg['id'] ?>" data-cat-id>
    <input type="hidden" name="open" value="<?= $dialog && $dialog['mode'] === 'edit' && !$byId[$dialog['id']]['main'] ? (int) $byId[$dialog['id']]['parent'] : 0 ?>" data-cat-openfield>
    <header class="cat-dialog-head">
      <h2 id="cat-dialog-title" data-cat-title><?= e($dlg['title']) ?></h2>
      <a class="icon-btn" href="<?= e($selfUrl) ?>" aria-label="Close" data-dialog-close><?= icon('x', 18) ?></a>
    </header>
    <p class="hint cat-dialog-where"><?= team_badge($team) ?> <?= e(REQUEST_TYPES[$type]) ?>s</p>
    <label for="dlg-name">Name</label>
    <input id="dlg-name" name="name" type="text" maxlength="<?= CATEGORY_NAME_MAX ?>" required value="<?= e($dlg['name']) ?>"
           <?= $error !== '' && $errorFor === 'dialog' ? 'aria-invalid="true" aria-describedby="dlg-err"' : '' ?>>
    <label for="dlg-desc">Short description <span class="muted">(optional, shown on Create New Ticket)</span></label>
    <input id="dlg-desc" name="description" type="text" maxlength="<?= CATEGORY_DESC_MAX ?>" value="<?= e($dlg['description']) ?>">
    <label class="check cat-dialog-approval" data-cat-approval<?= $dlg['heading'] ? ' hidden' : '' ?>>
      <input type="checkbox" name="requires_approval" value="1"<?= $dlg['approval'] ? ' checked' : '' ?>>
      <span>Needs IT Manager/Admin approval <span class="muted">— new tickets wait for approval first</span></span></label>
    <p class="hint" data-cat-headingnote<?= $dlg['heading'] ? '' : ' hidden' ?>>This category has sub-categories: approval is set on each of them.</p>
    <?php if ($error !== '' && $errorFor === 'dialog'): ?><p class="field-error" id="dlg-err"><?= e($error) ?></p><?php endif; ?>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e($selfUrl) ?>" data-dialog-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Saving…" data-cat-submit><?= $dlg['id'] ? 'Save' : 'Add category' ?></button>
    </footer>
  </form>
</dialog>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
