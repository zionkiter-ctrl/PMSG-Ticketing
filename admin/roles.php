<?php
// Roles & permissions (IT Group Manager only): what Employees and the IT Support Team may do, as a grid of boxes
// per role (Figma "Roles & permissions"). The IT Group Manager tab is shown locked: admins always have everything,
// so nobody can be locked out. Saving writes role_permissions and the audit log. 404 until migration 012 has run.
// Rules and the list of boxes: lib/permissions.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role(['admin']);
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!permissions_ready()) {
    not_found();
}

$role = (string) ($_REQUEST['role'] ?? 'employee');
$role = isset(PERMISSION_ROLES[$role]) ? $role : 'employee';
$editable = in_array($role, PERMISSION_EDITABLE_ROLES, true);
$self = 'admin/roles.php?role=' . rawurlencode($role);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ticked = $_POST['perm'] ?? [];
    [$changed, $error] = permissions_save($me, $role, is_array($ticked) ? array_values(array_filter($ticked, 'is_string')) : []);
    if ($error !== null) {
        flash_set('error', $error);
    } else {
        flash_set('ok', $changed === 0 ? 'Nothing changed.'
            : PERMISSION_ROLES[$role] . ': ' . $changed . ' permission' . ($changed === 1 ? '' : 's') . ' changed. It applies from their next click.');
    }
    redirect($self);
}

$map = role_permission_map();
$counts = permission_role_counts();
$cells = $editable ? permission_cells($role) : [];
$needs = $editable ? permission_requirements($role) : [];
$last = $editable ? permissions_last_change($role) : null;
// Every key that has a box for any role: what the locked IT Group Manager tab shows (all ticked).
$anyCell = permission_cells('employee') + permission_cells('agent');
$roleNote = [
    'employee' => 'Employees only ever see their own requests. These boxes decide what they may do with them, and which other pages they may open.',
    'agent'    => 'Support team members only ever see their own team\'s queue (or every team, if their account says "All teams"). These boxes decide what they may do there, and which other pages they may open.',
    'admin'    => 'IT Group Managers always have every permission. This cannot be changed, so nobody can lock the system\'s managers out.',
];
$tones = ['employee' => 'info', 'agent' => 'ok', 'admin' => 'warn'];

$page_title = 'Roles & permissions';
$nav = 'roles';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Users &amp; organization</p>
    <h1>Roles &amp; permissions</h1>
    <p class="sub">Review and adjust what each role can do. Changes apply to everyone with that role and are recorded
      in the Audit log.</p>
  </div>
  <?php if ($editable): ?>
  <div class="hero-actions">
    <button type="reset" form="perm-form" class="btn btn-hero btn-hero-quiet" data-perm-discard><?= icon('rotate-ccw', 15) ?> Discard</button>
    <button type="submit" form="perm-form" class="btn btn-hero" data-busy-label="Saving…"><?= icon('check', 15) ?> <span>Save changes</span></button>
  </div>
  <?php endif; ?>
</div>

<div class="stats stats-cols-3 perm-stats">
  <?php foreach (PERMISSION_ROLES as $r => $label): ?>
    <a class="stat stat-link" href="<?= e(url_with('admin/roles.php', ['role' => $r])) ?>"<?= $r === $role ? ' aria-current="page"' : '' ?>>
      <span class="stat-text"><span class="stat-label"><?= e($label) ?></span><span class="stat-num"><?= (int) $counts[$r] ?></span>
        <span class="stat-detail"><?= (int) $counts[$r] === 1 ? 'Active user' : 'Active users' ?></span></span>
      <span class="stat-icon stat-icon-<?= e($tones[$r]) ?>"><?= icon('shield-check', 18) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<section class="panel perm-panel" aria-labelledby="perm-h">
  <div class="list-head perm-tabs">
    <?= filter_tabs('admin/roles.php', 'role', $role, PERMISSION_ROLES, []) ?>
  </div>
  <h2 id="perm-h" class="visually-hidden"><?= e(PERMISSION_ROLES[$role]) ?> permissions</h2>
  <p class="perm-note"><?= icon($editable ? 'info' : 'lock', 15) ?> <span><?= e($roleNote[$role]) ?></span></p>

  <form method="post" action="<?= e(url($self)) ?>" id="perm-form" data-perm-grid data-busy-form
        <?= $editable ? 'data-warn-unsaved="1" data-warn-all-fields' : '' ?>>
    <?= csrf_field() ?>
    <input type="hidden" name="role" value="<?= e($role) ?>">
    <div class="table-wrap perm-wrap">
      <table class="perm-table">
        <thead>
          <tr>
            <th scope="col">Module</th>
            <?php foreach (PERMISSION_COLUMNS as $colLabel): ?><th scope="col" class="perm-col"><?= e($colLabel) ?></th><?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach (PERMISSION_MODULES as $module => [$label, $about, $cols]):
                // Rows with no box for this role at all are left out (e.g. Saved replies on the Employee tab).
                $rowKeys = array_filter(array_column($cols, 0), fn($k) => $editable ? isset($cells[$k]) : isset($anyCell[$k]));
                if (!$rowKeys) continue; ?>
            <tr>
              <th scope="row" class="perm-module"><span class="perm-name"><?= e($label) ?></span><span class="perm-about"><?= e($about) ?></span></th>
              <?php foreach (PERMISSION_COLUMNS as $col => $colLabel):
                    $cell = $cols[$col] ?? null;
                    $key = $cell[0] ?? '';
                    $has = $cell !== null && ($editable ? isset($cells[$key]) : isset($anyCell[$key])); ?>
                <?php if (!$has): ?>
                  <td class="perm-na" data-label="<?= e($colLabel) ?>"><span aria-hidden="true">—</span><span class="visually-hidden">Does not apply</span></td>
                <?php else: $id = 'p-' . str_replace('.', '-', $key);
                      $on = $editable ? !empty($map[$role][$key]) : true; ?>
                  <td data-label="<?= e($colLabel) ?>">
                    <label class="perm-box" for="<?= e($id) ?>" title="<?= e($cell[1]) ?>">
                      <input type="checkbox" id="<?= e($id) ?>" name="perm[]" value="<?= e($key) ?>"<?= $on ? ' checked' : '' ?>
                             <?= $editable ? 'data-perm="' . e($key) . '" data-needs="' . e(implode(' ', $needs[$key] ?? [])) . '"' : 'disabled' ?>>
                      <span class="visually-hidden"><?= e($label . ': ' . $colLabel . ' — ' . $cell[1]) ?></span>
                      <span class="perm-col-name" aria-hidden="true"><?= e($colLabel) ?></span>
                    </label>
                  </td>
                <?php endif; ?>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="perm-foot">
      <p class="hint"><span aria-hidden="true">—</span> = does not apply to this role. Point at a box to see what it allows.
        <?php if ($editable): ?>Ticking a box also ticks what it needs (e.g. Export needs View); unticking View unticks the rest of that row.<?php endif; ?></p>
      <?php if ($editable): ?>
        <p class="hint perm-last"><?= $last ? 'Last changed by ' . e((string) ($last['full_name'] ?? 'a removed account')) . ', ' . e(fmt_datetime((string) $last['updated_at'])) . '.'
                                          : 'Not changed yet: these are the permissions the role has always had.' ?>
          <span class="perm-pending" data-perm-pending aria-live="polite"></span></p>
      <?php endif; ?>
    </div>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
