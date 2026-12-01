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
    <a class="btn btn-hero" href="#add-department" data-open-details="add-department"><?= icon('file-plus', 15) ?> Add department</a>
  </div>
  <?php endif; ?>
</div>

<?php if (!$canAdd && !$canEdit): ?><?= view_only_notice('the departments') ?><?php endif; ?>
<?php if ($canAdd): ?>
<details class="panel dept-add" id="add-department"<?= $error !== '' && $errorFor === 'add' ? ' open' : '' ?>>
  <summary><h2 class="inline-heading">Add a department</h2></summary>
  <form method="post" action="<?= e($self) ?>" class="dept-form" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="add">
    <div>
      <label for="d-code">Code</label>
      <input id="d-code" name="code" type="text" maxlength="10" required pattern="[A-Za-z][A-Za-z0-9]{1,9}" value="<?= e($old['code'] ?? '') ?>"
             placeholder="e.g. HR" autocapitalize="characters"<?= $error !== '' && $errorFor === 'add' ? ' aria-invalid="true" aria-describedby="d-err"' : '' ?>>
    </div>
    <div>
      <label for="d-name">Name</label>
      <input id="d-name" name="name" type="text" maxlength="80" required value="<?= e($old['name'] ?? '') ?>" placeholder="e.g. Human Resources">
    </div>
    <button type="submit" class="btn" data-busy-label="Adding…">Add</button>
    <?php if ($error !== '' && $errorFor === 'add'): ?><p class="field-error dept-err" id="d-err"><?= e($error) ?></p><?php endif; ?>
    <p class="hint dept-hint">The code is the short label on badges and cannot be changed later. Departments other than
      ITG, CCG, TSG and IMS use the standard colour.</p>
  </form>
</details>
<?php endif; ?>

<div class="table-wrap">
  <table class="ticket-table dept-table">
    <thead>
      <tr><th scope="col">Department</th><th scope="col">People</th><th scope="col">Tickets</th><th scope="col">Status</th>
          <th scope="col"><span class="visually-hidden">Actions</span></th></tr>
    </thead>
    <tbody>
      <?php foreach ($rows as $d): $did = (int) $d['id']; $on = (int) $d['is_active'] === 1; $nKey = 'name-' . $did;
            $nameBad = $error !== '' && $errorFor === $nKey; ?>
        <tr<?= $on ? '' : ' class="is-off"' ?>>
          <td data-label="Department">
            <div class="dept-name">
              <?= isset(SUPPORT_GROUPS[(string) $d['code']]) ? team_badge((string) $d['code']) : '<span class="badge badge-off">' . e((string) ($d['code'] ?? '—')) . '</span>' ?>
              <?php if (!$canEdit): ?>
                <span class="dept-plain-name"><?= e($d['name']) ?></span>
              <?php else: ?>
              <form method="post" action="<?= e($self) ?>" class="dept-rename">
                <?= csrf_field() ?><input type="hidden" name="action" value="rename"><input type="hidden" name="id" value="<?= $did ?>">
                <label for="dn-<?= $did ?>" class="visually-hidden">Name of <?= e((string) $d['code']) ?></label>
                <input id="dn-<?= $did ?>" name="name" type="text" maxlength="80" required
                       value="<?= e($nameBad ? ($old['name'] ?? '') : $d['name']) ?>"<?= $nameBad ? ' aria-invalid="true" aria-describedby="dn-err-' . $did . '"' : '' ?>>
                <button type="submit" class="btn btn-quiet btn-sm">Rename</button>
              </form>
              <?php endif; ?>
            </div>
            <?php if ($nameBad): ?><p class="field-error" id="dn-err-<?= $did ?>"><?= e($error) ?></p><?php endif; ?>
          </td>
          <td data-label="People"><?= (int) $d['people'] ?></td>
          <td data-label="Tickets"><?= (int) $d['tickets'] ?></td>
          <td data-label="Status"><?= $on ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-off">Switched off</span>' ?></td>
          <td class="dept-actions">
            <?php if ($canEdit): ?>
            <form method="post" action="<?= e($self) ?>"<?= $on ? ' data-confirm="Switch off ' . e($d['name']) . '? It will no longer appear for new accounts. Tickets keep it."' : '' ?>>
              <?= csrf_field() ?><input type="hidden" name="action" value="switch"><input type="hidden" name="id" value="<?= $did ?>">
              <input type="hidden" name="to" value="<?= $on ? 'off' : 'on' ?>">
              <button type="submit" class="btn btn-quiet btn-sm"><?= $on ? 'Switch off' : 'Switch on' ?><span class="visually-hidden"> <?= e($d['name']) ?></span></button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
