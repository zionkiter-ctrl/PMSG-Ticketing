<?php
// Departments (module 4; IT Manager/Admin, or a role given "Departments" on Roles & permissions): the departments employees belong to. Add, rename, switch off / on.
// The code (ITG, CCG, ...) never changes: badges and the portal colours use it. A department can only be switched
// off once nobody active is in it. Nothing is deleted (tickets and accounts keep it). Rules: lib/catalog_admin.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('departments.view');
$canAdd = user_can($me, 'departments.create');
$canEdit = user_can($me, 'departments.edit');
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/catalog_admin.php';

$error = '';
$errorFor = '';     // 'add' or 'name-<id>': the message is shown under that form
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $old = ['code' => (string) ($_POST['code'] ?? ''), 'name' => (string) ($_POST['name'] ?? '')];
    $done = '';
    if (!($action === 'add' ? $canAdd : $canEdit)) {
        deny_change();
    }
    switch ($action) {
        case 'add':
            $error = (string) admin_add_department($me, $_POST);
            $errorFor = 'add';
            $done = 'Department added. You can now choose it for people in User management.';
            break;
        case 'rename':
            $error = (string) admin_rename_department($me, $id, $_POST);
            $errorFor = 'name-' . $id;
            $done = 'Department renamed.';
            break;
        case 'switch':
            $on = ($_POST['to'] ?? '') === 'on';
            $error = (string) admin_set_department_active($me, $id, $on);
            $errorFor = 'flash';
            $done = $on ? 'Department switched on.' : 'Department switched off. Existing tickets keep it.';
            break;
        default:
            $error = 'That action is not available.';
            $errorFor = 'flash';
    }
    if ($error === '') {
        flash_set('ok', $done);
        redirect('admin/departments.php');
    }
    if ($errorFor === 'flash') {
        flash_set('error', $error);
        redirect('admin/departments.php');
    }
}

$rows = admin_department_rows();
$self = url('admin/departments.php');
$byId = array_column($rows, null, 'id');

// The Add / Edit dialog: shown by the page for ?add=1 / ?edit=ID and after a mistake (works without JavaScript);
// app.js opens it in place from the "Add department" button and each row's Edit button.
$dialog = null;   // ['mode' => 'add'|'edit', 'id' => int]
if ($error !== '' && $errorFor === 'add') {
    $dialog = ['mode' => 'add', 'id' => 0];
} elseif ($error !== '' && str_starts_with($errorFor, 'name-')) {
    $dialog = ['mode' => 'edit', 'id' => (int) substr($errorFor, 5)];
} elseif (($_GET['add'] ?? '') === '1' && $canAdd) {
    $dialog = ['mode' => 'add', 'id' => 0];
} elseif ((int) ($_GET['edit'] ?? 0) > 0 && $canEdit) {
    $dialog = ['mode' => 'edit', 'id' => (int) $_GET['edit']];
}
if ($dialog && $dialog['mode'] === 'edit' && !isset($byId[$dialog['id']])) {
    $dialog = null;
}
$dEdit = $dialog && $dialog['mode'] === 'edit' ? $byId[$dialog['id']] : null;
$dlgError = $dialog && $error !== '' ? $error : '';

$page_title = 'Departments';
$nav = 'departments';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Users &amp; organization</p>
    <h1>Departments</h1>
    <p class="sub">The departments people belong to. Each employee's tickets carry their department, and ITG, CCG,
      TSG and IMS have their own portal colour.</p>
  </div>
  <?php if ($canAdd): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url_with('admin/departments.php', ['add' => 1])) ?>" data-modal-open="dept-dialog" data-modal-mode="add"
       data-modal-fill='{"id":0,"code":"","name":""}'><?= icon('file-plus', 15) ?> Add department</a>
  </div>
  <?php endif; ?>
</div>

<?php if (!$canAdd && !$canEdit): ?><?= view_only_notice('the departments') ?><?php endif; ?>

<div class="table-wrap">
  <table class="ticket-table dept-table">
    <thead>
      <tr><th scope="col">Department</th><th scope="col">People</th><th scope="col">Tickets</th><th scope="col">Status</th>
          <th scope="col"><span class="visually-hidden">Actions</span></th></tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $d): $did = (int) $d['id']; $on = (int) $d['is_active'] === 1; ?>
        <tr<?= $on ? '' : ' class="is-off"' ?>>
          <td data-label="Department" class="cell-main">
            <div class="dept-name">
              <?= isset(SUPPORT_GROUPS[(string) $d['code']]) ? team_badge((string) $d['code']) : '<span class="badge badge-off">' . e((string) ($d['code'] ?? '—')) . '</span>' ?>
              <span class="dept-plain-name"><?= e($d['name']) ?></span>
            </div>
          </td>
          <td data-label="People" class="cell-inline"><?= (int) $d['people'] ?></td>
          <td data-label="Tickets" class="cell-inline"><?= (int) $d['tickets'] ?></td>
          <td data-label="Status"><?= $on ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-off">Switched off</span>' ?></td>
          <td class="dept-actions cell-full">
            <?php if ($canEdit): ?>
            <div class="dept-action-row">
            <a class="btn btn-quiet btn-sm" href="<?= e(url_with('admin/departments.php', ['edit' => $did])) ?>" data-modal-open="dept-dialog" data-modal-mode="edit"
               data-modal-fill="<?= e(json_encode(['id' => $did, 'name' => $d['name'], 'code_text' => (string) ($d['code'] ?? '—')], JSON_UNESCAPED_UNICODE)) ?>"><?= icon('file-pen', 14) ?> Edit<span class="visually-hidden"> <?= e($d['name']) ?></span></a>
            <form method="post" action="<?= e($self) ?>"<?= $on ? ' data-confirm="Switch off ' . e($d['name']) . '? It will no longer appear for new accounts. Tickets keep it."' : '' ?>>
              <?= csrf_field() ?><input type="hidden" name="action" value="switch"><input type="hidden" name="id" value="<?= $did ?>">
              <input type="hidden" name="to" value="<?= $on ? 'off' : 'on' ?>">
              <button type="submit" class="btn btn-quiet btn-sm"><?= $on ? 'Switch off' : 'Switch on' ?><span class="visually-hidden"> <?= e($d['name']) ?></span></button>
            </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if ($canAdd || $canEdit): ?>
<dialog class="cat-dialog" id="dept-dialog" aria-labelledby="dept-dialog-title" data-modal data-modal-params="add,edit"<?= $dialog ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e($self) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $dEdit ? 'rename' : 'add' ?>" data-modal-mode-field="add:add,edit:rename">
    <input type="hidden" name="id" value="<?= $dEdit ? (int) $dEdit['id'] : 0 ?>">
    <header class="cat-dialog-head">
      <h2 id="dept-dialog-title" data-modal-title="add:Add a department,edit:Edit department"><?= $dEdit ? 'Edit department' : 'Add a department' ?></h2>
      <a class="icon-btn" href="<?= e($self) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <div data-modal-only="add"<?= $dEdit ? ' hidden' : '' ?>>
      <label for="d-code">Code</label>
      <input id="d-code" name="code" type="text" maxlength="10" required pattern="[A-Za-z][A-Za-z0-9]{1,9}" autocapitalize="characters"
             placeholder="e.g. HR" value="<?= e($dEdit ? '' : ($old['code'] ?? '')) ?>" aria-describedby="d-code-hint"<?= $dEdit ? ' disabled' : '' ?>>
      <p class="hint" id="d-code-hint">The short label on badges, 2 to 10 letters or digits. It cannot be changed later.</p>
    </div>
    <p class="dept-dialog-code" data-modal-only="edit"<?= $dEdit ? '' : ' hidden' ?>>Code <strong data-modal-text="code_text"><?= e((string) ($dEdit ? ($dEdit['code'] ?? '—') : '')) ?></strong>
      <span class="muted">(cannot be changed)</span></p>
    <label for="d-name">Name</label>
    <input id="d-name" name="name" type="text" maxlength="80" required placeholder="e.g. Human Resources"
           value="<?= e($dlgError !== '' ? ($old['name'] ?? '') : ($dEdit['name'] ?? '')) ?>"<?= $dlgError !== '' ? ' aria-invalid="true" aria-describedby="d-err"' : '' ?>>
    <?php if ($dlgError !== ''): ?><p class="field-error" id="d-err" role="alert"><?= icon('alert-circle', 14) ?> <?= e($dlgError) ?></p><?php endif; ?>
    <p class="hint">Departments other than ITG, CCG, TSG and IMS use the standard colour.</p>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e($self) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Saving…" data-modal-title="add:Add department,edit:Save"><?= $dEdit ? 'Save' : 'Add department' ?></button>
    </footer>
  </form>
</dialog>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
