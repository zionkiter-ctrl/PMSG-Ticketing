<?php
// Roles & permissions (IT Manager/Admin only): what Employees and each support team (ITG, CCG, TSG, IMG = IMS) may
// do, as a grid of boxes per tab (Figma "Roles & permissions"). Every cell is a box; a box that does not apply to
// that tab is greyed out and cannot be ticked. IT Manager/Admins always have everything (not a tab), so nobody can
// be locked out. Saving writes role_permissions and the audit log. 404 until migration 012 has run.
// Rules and the list of boxes: lib/permissions.php.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role(['admin']);
require_once __DIR__ . '/../includes/ticket_ui.php';

if (!permissions_ready()) {
    not_found();
}

$role = (string) ($_REQUEST['role'] ?? 'employee');
$role = isset(PERMISSION_ROLES[$role]) ? $role : 'employee';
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
$cells = permission_cells($role);
$needs = permission_requirements($role);
$last = permissions_last_change($role);
$isTeam = $role !== 'employee';
$upgrade = permissions_upgrade_needed();   // the first version of 012 is in the database: nothing can be saved yet
$teamName = $isTeam ? PERMISSION_ROLES[$role] : '';
$roleNote = $isTeam
    ? 'Members of ' . $teamName . ' only ever see their own team\'s queue. These boxes decide what they may do there, and which other pages they may open.'
      . ($counts['_all'] > 0 ? ' Agents who work every team ("All teams") may do something only when all four support teams may.' : '')
    : 'Employees only ever see their own requests. These boxes decide what they may do with them, and which other pages they may open.';
$tones = ['employee' => 'info', 'ITG' => '', 'CCG' => 'ok', 'TSG' => 'progress', 'IMS' => 'warn'];

$page_title = 'Roles & permissions';
$nav = 'roles';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Users &amp; organization</p>
    <h1>Roles &amp; permissions</h1>
    <p class="sub">Review and adjust what each group can do. Changes are recorded in the Audit log. IT Manager/Admins
      always have every permission.</p>
  </div>
</div>
<?php if ($upgrade): ?>
  <div class="notice notice-warn" role="status">One more database step is needed before boxes can be changed per team: run the
    current <code>database/migrations/012_role_permissions.sql</code> in phpMyAdmin (back up first). Until then everyone
    keeps the access shown below.</div>
<?php endif; ?>

<div class="stats stats-cols-5 perm-stats">
  <?php foreach (PERMISSION_ROLES as $r => $label): ?>
    <a class="stat stat-link" href="<?= e(url_with('admin/roles.php', ['role' => $r])) ?>"<?= $r === $role ? ' aria-current="page"' : '' ?>>
      <span class="stat-text"><span class="stat-label"><?= e($label) ?></span><span class="stat-num"><?= (int) $counts[$r] ?></span>
        <span class="stat-detail"><?= (int) $counts[$r] === 1 ? 'Active user' : 'Active users' ?></span></span>
      <span class="stat-icon<?= $tones[$r] ? ' stat-icon-' . e($tones[$r]) : '' ?>"><?= icon('shield-check', 18) ?></span>
    </a>
  <?php endforeach; ?>
</div>

<section class="panel perm-panel" aria-labelledby="perm-h">
  <div class="list-head perm-tabs">
    <?= filter_tabs('admin/roles.php', 'role', $role, PERMISSION_ROLES, []) ?>
  </div>
  <h2 id="perm-h" class="visually-hidden"><?= e(PERMISSION_ROLES[$role]) ?> permissions</h2>
  <p class="perm-note"><?= icon('info', 15) ?> <span><?= e($roleNote) ?></span></p>

  <form method="post" action="<?= e(url($self)) ?>" id="perm-form" data-perm-grid data-busy-form data-warn-unsaved="1" data-warn-all-fields>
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
          <?php foreach (PERMISSION_MODULES as $module => [$label, $about, $cols]): ?>
            <tr>
              <th scope="row" class="perm-module"><span class="perm-name"><?= e($label) ?></span><span class="perm-about"><?= e($about) ?></span>
                <?php /* What each box in this row allows, on tap / click / keyboard (not only on hover). */
                      $allows = [];
                      foreach (PERMISSION_COLUMNS as $col => $colLabel) {
                          if (isset($cols[$col]) && isset($cells[$cols[$col][0]])) {
                              $allows[$colLabel] = $cols[$col][1];
                          }
                      } ?>
                <?php if ($allows): ?>
                  <details class="perm-help">
                    <summary>What these allow<span class="visually-hidden"> (<?= e($label) ?>)</span></summary>
                    <dl>
                      <?php foreach ($allows as $colLabel => $what): ?><dt><?= e($colLabel) ?></dt><dd><?= e($what) ?></dd><?php endforeach; ?>
                    </dl>
                  </details>
                <?php endif; ?>
              </th>
              <?php foreach (PERMISSION_COLUMNS as $col => $colLabel):
                    $cell = $cols[$col] ?? null;
                    $key = $cell[0] ?? '';
                    $id = 'p-' . $module . '-' . $col; ?>
                <?php if ($cell === null || !isset($cells[$key])):   /* does not apply: a greyed-out box that cannot be ticked */ ?>
                  <td class="perm-na" data-label="<?= e($colLabel) ?>">
                    <label class="perm-box" for="<?= e($id) ?>" title="Does not apply to <?= e(PERMISSION_ROLES[$role]) ?>">
                      <input type="checkbox" id="<?= e($id) ?>" disabled>
                      <span class="visually-hidden"><?= e($label . ': ' . $colLabel) ?> (does not apply)</span>
                    </label>
                  </td>
                <?php else: $id = 'p-' . str_replace('.', '-', $key); ?>
                  <td data-label="<?= e($colLabel) ?>">
                    <label class="perm-box" for="<?= e($id) ?>" title="<?= e($cell[1]) ?>">
                      <input type="checkbox" id="<?= e($id) ?>" name="perm[]" value="<?= e($key) ?>"<?= !empty($map[$role][$key]) ? ' checked' : '' ?>
                             data-perm="<?= e($key) ?>" data-needs="<?= e(implode(' ', $needs[$key] ?? [])) ?>">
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
      <p class="hint">Greyed-out boxes do not apply to <?= e(PERMISSION_ROLES[$role]) ?>. Open "What these allow" under a
        module to see what each box does. Ticking a box also ticks what it needs (e.g. Export needs View); unticking View
        unticks the rest of that row.</p>
      <p class="hint perm-last"><?= $last ? 'Last changed by ' . e((string) ($last['full_name'] ?? 'a removed account')) . ', ' . e(fmt_datetime((string) $last['updated_at'])) . '.'
                                        : 'Not changed yet: these are the permissions this group has always had.' ?></p>
    </div>
    <?php if (!$upgrade): /* Stays at the bottom of the screen while the grid scrolls; highlighted once something changed. */ ?>
    <div class="perm-savebar" data-perm-savebar>
      <span class="perm-pending" data-perm-pending aria-live="polite"></span>
      <button type="reset" class="btn btn-quiet" data-perm-discard><?= icon('rotate-ccw', 15) ?> Discard</button>
      <button type="submit" class="btn" data-busy-label="Saving…"><?= icon('check', 15) ?> <span>Save changes</span></button>
    </div>
    <?php endif; ?>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
