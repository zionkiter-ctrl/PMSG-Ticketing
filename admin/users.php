<?php
// Admin-only: create accounts, change roles, deactivate and reactivate, reset passwords.
require __DIR__ . '/../includes/bootstrap.php';
$me = require_role(['admin']);

// IT Manager and Admin are one role (migration 007): 'admin', shown as "IT Manager/Admin".
const ROLES = ['employee', 'agent', 'admin'];
const ROLE_HELP = [
    'employee'   => 'Submits tickets and follows their own requests.',
    'agent'      => 'Support team member (ITG, CCG, TSG or IMS): works the queue and resolves tickets.',
    'admin'      => 'Approves requests, sees every team, manages users and settings.',
];
const TEAMS = [
    'ITG' => 'ITG – Information Technology Group',
    'CCG' => 'CCG – Cost Control Group',
    'TSG' => 'TSG – Technical Services Group',
    'IMS' => 'IMS – Integrated Management System',
];

function role_name(string $role): string
{
    return in_array($role, ['admin', 'it_manager'], true) ? 'IT Manager/Admin' : ucfirst($role);
}

// '' = works every team.
function read_team(): ?string
{
    $t = (string) ($_POST['support_group'] ?? '');
    return isset(TEAMS[$t]) ? $t : null;
}

// The departments an employee can belong to (ITG, CCG, TSG, IMS), keyed by id.
// Each one has its own colour theme after sign-in (theme_code()).
$departments = [];
foreach (db()->query("SELECT id, code, name FROM departments WHERE is_active = 1 AND code IS NOT NULL
                      ORDER BY FIELD(code, 'ITG', 'CCG', 'TSG', 'IMS'), name") as $d) {
    $departments[(int) $d['id']] = $d;
}

// null = no department chosen (or one that is not on the list).
function read_department(array $departments): ?int
{
    $id = (int) ($_POST['department_id'] ?? 0);
    return isset($departments[$id]) ? $id : null;
}

$newPassword = null;   // shown once, right after an account is created or reset
$newPasswordFor = '';
$error = '';
$form = ['full_name' => '', 'email' => '', 'role' => 'employee', 'support_group' => null, 'department_id' => null];
$tempHours = (int) cfg('temp_password_hours');

function find_user(int $id): ?array
{
    $st = db()->prepare('SELECT id, full_name, email, role, support_group, department_id, is_active FROM users WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'create') {
        $form['full_name'] = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['full_name'] ?? '')));
        $form['email']     = strtolower(trim((string) ($_POST['email'] ?? '')));
        $form['role']      = (string) ($_POST['role'] ?? 'employee');
        $form['support_group'] = $form['role'] === 'agent' ? read_team() : null;
        $form['department_id'] = read_department($departments);

        if ($form['full_name'] === '' || mb_strlen($form['full_name']) > 120) {
            $error = 'Enter the person\'s full name (up to 120 characters).';
        } elseif (!valid_company_email($form['email'])) {
            $error = 'Use an email ending in @' . cfg('company_domain') . '.';
        } elseif (!in_array($form['role'], ROLES, true)) {
            $error = 'Choose a valid role.';
        } elseif ($form['role'] === 'employee' && $form['department_id'] === null) {
            $error = 'Choose the employee\'s department.';
        } else {
            $exists = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $exists->execute([$form['email']]);
            if ($exists->fetchColumn()) {
                $error = 'An account with that email already exists.';
            } else {
                $temp = random_password();
                db()->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, support_group, department_id,
                                        must_change_password, temp_password_expires_at)
                     VALUES (?, ?, ?, ?, ?, ?, 1, NOW() + INTERVAL {$tempHours} HOUR)"
                )->execute([$form['full_name'], $form['email'], hash_password($temp), $form['role'], $form['support_group'],
                            $form['department_id']]);
                $dept = $form['department_id'] ? ', dept ' . $departments[$form['department_id']]['code'] : '';
                audit('user_created', (int) db()->lastInsertId(),
                      "{$form['email']} as {$form['role']}" . ($form['support_group'] ? " ({$form['support_group']})" : '') . $dept);
                $newPassword    = $temp;
                $newPasswordFor = $form['email'];
                $form = ['full_name' => '', 'email' => '', 'role' => 'employee', 'support_group' => null, 'department_id' => null];
            }
        }
    } else {
        $target = find_user((int) ($_POST['user_id'] ?? 0));
        $isSelf = $target && (int) $target['id'] === (int) $me['id'];

        if (!$target) {
            $error = 'That user no longer exists.';
        } elseif ($action === 'set_role') {
            $role = (string) ($_POST['role'] ?? '');
            if (!in_array($role, ROLES, true)) {
                $error = 'Choose a valid role.';
            } elseif ($isSelf && $role !== 'admin') {
                $error = 'You cannot remove your own admin role. Ask another admin to do it.';
            } elseif ($role === $target['role']) {
                flash_set('info', "{$target['email']} already has the {$role} role.");
                redirect('admin/users.php');
            } else {
                // The support team only applies to agents; other roles clear it.
                db()->prepare('UPDATE users SET role = ?, support_group = IF(? = \'agent\', support_group, NULL) WHERE id = ?')
                    ->execute([$role, $role, $target['id']]);
                audit('role_changed', (int) $target['id'], "{$target['role']} -> {$role}");
                $needsDept = $role === 'employee' && !isset($departments[(int) $target['department_id']]);
                flash_set($needsDept ? 'warn' : 'ok', "Role for {$target['email']} is now " . role_name($role) . '.'
                          . ($needsDept ? ' Choose their department next to the role.' : ''));
                redirect('admin/users.php');
            }
        } elseif ($action === 'set_department') {
            $deptId = read_department($departments);
            $old = $departments[(int) $target['department_id']]['code'] ?? 'none';
            if ($deptId === null && $target['role'] === 'employee') {
                $error = 'Employees must belong to a department.';
            } elseif ($deptId === ($target['department_id'] === null ? null : (int) $target['department_id'])) {
                flash_set('info', "{$target['email']} is already in that department.");
                redirect('admin/users.php');
            } else {
                db()->prepare('UPDATE users SET department_id = ? WHERE id = ?')->execute([$deptId, $target['id']]);
                $new = $deptId ? $departments[$deptId]['code'] : 'none';
                audit('department_changed', (int) $target['id'], "{$old} -> {$new}");
                flash_set('ok', "{$target['email']} is now in " . ($deptId ? $departments[$deptId]['code'] : 'no department')
                          . '. Their colours change on their next page.');
                redirect('admin/users.php');
            }
        } elseif ($action === 'set_team') {
            $team = read_team();
            if ($target['role'] !== 'agent') {
                $error = 'Only agents belong to a support team. Make the person an agent first.';
            } elseif ($team === $target['support_group']) {
                flash_set('info', "{$target['email']} is already in that team.");
                redirect('admin/users.php');
            } else {
                db()->prepare('UPDATE users SET support_group = ? WHERE id = ?')->execute([$team, $target['id']]);
                audit('team_changed', (int) $target['id'], ($target['support_group'] ?? 'both') . ' -> ' . ($team ?? 'both'));
                flash_set('ok', "{$target['email']} now works " . ($team ? TEAMS[$team] . ' tickets.' : 'tickets of every team.'));
                redirect('admin/users.php');
            }
        } elseif ($action === 'toggle_active') {
            if ($isSelf) {
                $error = 'You cannot deactivate your own account.';
            } else {
                $to = (int) $target['is_active'] === 1 ? 0 : 1;
                // Deactivating also bumps session_version, ending every open session at once.
                db()->prepare('UPDATE users SET is_active = ?, session_version = session_version + ? WHERE id = ?')
                    ->execute([$to, $to ? 0 : 1, $target['id']]);
                audit($to ? 'user_reactivated' : 'user_deactivated', (int) $target['id']);
                flash_set('ok', $target['email'] . ($to ? ' was reactivated.' : ' was deactivated and signed out everywhere.'));
                redirect('admin/users.php');
            }
        } elseif ($action === 'reset_password') {
            if ($isSelf) {
                $error = 'To change your own password, use Change password in the menu.';
            } else {
                $temp = random_password();
                db()->prepare(
                    "UPDATE users SET password_hash = ?, must_change_password = 1,
                                      temp_password_expires_at = NOW() + INTERVAL {$tempHours} HOUR,
                                      session_version = session_version + 1
                     WHERE id = ?"
                )->execute([hash_password($temp), $target['id']]);
                cancel_reset_codes((int) $target['id']);
                db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$target['email']]);
                audit('password_reset', (int) $target['id']);
                $newPassword    = $temp;
                $newPasswordFor = $target['email'];
            }
        } else {
            $error = 'Unknown action.';
        }
    }
}

$users = db()->query(
    'SELECT id, full_name, email, role, support_group, department_id, is_active, must_change_password, last_login_at
     FROM users ORDER BY full_name'
)->fetchAll();
$counts = ['total' => count($users), 'active' => 0, 'agent' => 0, 'admin' => 0];
foreach ($users as $u) {
    $counts['active'] += (int) $u['is_active'];
    if (isset($counts[$u['role']])) {
        $counts[$u['role']]++;
    }
}

$page_title = 'Users';
$nav = 'users';
require __DIR__ . '/../includes/header.php';
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <h1>Users</h1>
    <p class="sub">Only admins can create accounts. New people get a temporary password that works for
      <?= $tempHours ?> hours and must be changed at first sign-in.</p>
  </div>
  <div class="hero-actions">
    <a class="btn btn-hero" href="#add-user" data-open-details="add-user"><?= icon('user', 15) ?> Add user</a>
  </div>
</div>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($newPassword !== null): ?>
  <div class="notice notice-ok" role="status">
    <p class="no-margin">Temporary password for <strong><?= e($newPasswordFor) ?></strong>.
      It is shown only once and expires in <?= $tempHours ?> hours. Give it to them in person or by phone,
      not by email or chat.</p>
    <div class="secret-row">
      <code class="secret" id="temp-password"><?= e($newPassword) ?></code>
      <button type="button" class="btn btn-quiet" data-copy="temp-password">Copy</button>
    </div>
  </div>
<?php endif; ?>

<div class="stats">
  <div class="stat"><span class="stat-num"><?= $counts['total'] ?></span><span class="stat-label">Accounts</span></div>
  <div class="stat"><span class="stat-num"><?= $counts['active'] ?></span><span class="stat-label">Active</span></div>
  <div class="stat"><span class="stat-num"><?= $counts['agent'] ?></span><span class="stat-label">Agents</span></div>
  <div class="stat"><span class="stat-num"><?= $counts['admin'] ?></span><span class="stat-label">Admins</span></div>
</div>

<details class="panel" id="add-user" <?= ($error && ($_POST['action'] ?? '') === 'create') || $counts['total'] < 3 ? 'open' : '' ?>>
  <summary><h2 class="inline-heading">Add a user</h2></summary>
  <form method="post" action="<?= e(url('admin/users.php')) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="grid-2">
      <div>
        <label for="full_name">Full name</label>
        <input id="full_name" name="full_name" type="text" maxlength="120" autocomplete="off"
               value="<?= e($form['full_name']) ?>" required>
      </div>
      <div>
        <label for="email">Company email</label>
        <input id="email" name="email" type="email" maxlength="255" autocomplete="off"
               value="<?= e($form['email']) ?>" placeholder="name@<?= e(cfg('company_domain')) ?>" required>
      </div>
    </div>
    <fieldset class="role-picker">
      <legend>Role</legend>
      <?php foreach (ROLES as $r): ?>
        <label class="role-option">
          <input type="radio" name="role" value="<?= e($r) ?>" <?= $form['role'] === $r ? 'checked' : '' ?>>
          <span><strong><?= e(role_name($r)) ?></strong><small><?= e(ROLE_HELP[$r]) ?></small></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <label for="support_group">Support team <span class="muted">(agents only)</span></label>
    <select id="support_group" name="support_group" aria-describedby="team-hint">
      <option value="">All teams</option>
      <?php foreach (TEAMS as $t => $label): ?>
        <option value="<?= e($t) ?>" <?= $form['support_group'] === $t ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="hint" id="team-hint">Agents only see and get assigned tickets of their team. Ignored for other roles.</p>
    <label for="department_id">Department <span class="muted">(required for employees)</span></label>
    <select id="department_id" name="department_id" aria-describedby="dept-hint">
      <option value="0">No department</option>
      <?php foreach ($departments as $id => $d): ?>
        <option value="<?= (int) $id ?>" <?= $form['department_id'] === $id ? 'selected' : '' ?>><?= e(department_label($d['code'], $d['name'])) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="hint" id="dept-hint">Employees see their department's colours after signing in. Optional for other roles.</p>
    <p><button type="submit" class="btn" data-busy-label="Creating…">Create account</button></p>
  </form>
</details>

<div class="list-head">
  <h2>All users</h2>
  <input type="search" class="search" placeholder="Search name or email" aria-label="Search users"
         data-filter="#users-table tbody tr">
</div>
<div class="table-wrap">
<table id="users-table" class="users-table">
  <thead>
    <tr><th scope="col">Person</th><th scope="col">Role</th><th scope="col">Status</th>
        <th scope="col">Last sign-in</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
  </thead>
  <tbody>
  <?php foreach ($users as $u): $isMe = (int) $u['id'] === (int) $me['id']; $active = (int) $u['is_active'] === 1; ?>
    <tr data-search="<?= e(strtolower($u['full_name'] . ' ' . $u['email'])) ?>">
      <td data-label="Person">
        <div class="person">
          <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($u['full_name'], 0, 1))) ?></span>
          <span><strong><?= e($u['full_name']) ?></strong><?= $isMe ? ' <span class="muted">(you)</span>' : '' ?>
            <br><span class="muted small"><?= e($u['email']) ?></span></span>
        </div>
      </td>
      <td data-label="Role">
        <?php if ($isMe): ?>
          <span class="badge badge-admin">Admin</span>
        <?php else: ?>
        <form method="post" action="<?= e(url('admin/users.php')) ?>" class="row-form"
              data-confirm="Change the role for <?= e($u['email']) ?>?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="set_role">
          <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
          <select name="role" class="small" aria-label="Role for <?= e($u['email']) ?>" data-autosubmit>
            <?php foreach (ROLES as $r): ?>
              <option value="<?= e($r) ?>" <?= $u['role'] === $r ? 'selected' : '' ?>><?= e(role_name($r)) ?></option>
            <?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="btn btn-quiet">Save</button></noscript>
        </form>
        <?php endif; ?>
        <?php if ($u['role'] === 'agent'): ?>
        <form method="post" action="<?= e(url('admin/users.php')) ?>" class="row-form"
              data-confirm="Change the support team for <?= e($u['email']) ?>?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="set_team">
          <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
          <select name="support_group" class="small" aria-label="Support team for <?= e($u['email']) ?>" data-autosubmit>
            <option value="">All teams</option>
            <?php foreach (TEAMS as $t => $label): ?>
              <option value="<?= e($t) ?>" <?= $u['support_group'] === $t ? 'selected' : '' ?>><?= e($t) ?> team</option>
            <?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="btn btn-quiet">Save</button></noscript>
        </form>
        <?php endif; ?>
        <?php $hasDept = isset($departments[(int) $u['department_id']]);
              if ($u['role'] === 'employee' || $hasDept): ?>
        <form method="post" action="<?= e(url('admin/users.php')) ?>" class="row-form"
              data-confirm="Change the department for <?= e($u['email']) ?>?">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="set_department">
          <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
          <select name="department_id" class="small" aria-label="Department for <?= e($u['email']) ?>" data-autosubmit>
            <?php if (!$hasDept): ?><option value="0" selected><?= $u['role'] === 'employee' ? 'Choose department…' : 'No department' ?></option><?php endif; ?>
            <?php if ($hasDept && $u['role'] !== 'employee'): ?><option value="0">No department</option><?php endif; ?>
            <?php foreach ($departments as $id => $d): ?>
              <option value="<?= (int) $id ?>" <?= (int) $u['department_id'] === $id ? 'selected' : '' ?>><?= e($d['code']) ?> department</option>
            <?php endforeach; ?>
          </select>
          <noscript><button type="submit" class="btn btn-quiet">Save</button></noscript>
        </form>
        <?php endif; ?>
      </td>
      <td data-label="Status">
        <?php if (!$active): ?>
          <span class="badge badge-off">Inactive</span>
        <?php elseif ((int) $u['must_change_password'] === 1): ?>
          <span class="badge badge-warn">Pending first sign-in</span>
        <?php else: ?>
          <span class="badge badge-ok">Active</span>
        <?php endif; ?>
      </td>
      <td data-label="Last sign-in" class="small"><?= e(fmt_datetime($u['last_login_at'])) ?></td>
      <td class="actions">
        <?php if (!$isMe): ?>
        <form method="post" action="<?= e(url('admin/users.php')) ?>"
              data-confirm="Reset the password for <?= e($u['email']) ?>? They will be signed out and need the new temporary password.">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="reset_password">
          <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
          <button type="submit" class="btn btn-quiet">Reset password</button>
        </form>
        <form method="post" action="<?= e(url('admin/users.php')) ?>"
              <?= $active ? 'data-confirm="Deactivate ' . e($u['email']) . '? They will be signed out and cannot sign in until reactivated."' : '' ?>>
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="toggle_active">
          <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
          <button type="submit" class="btn <?= $active ? 'btn-danger' : 'btn-quiet' ?>"><?= $active ? 'Deactivate' : 'Reactivate' ?></button>
        </form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="empty" id="no-results" hidden>No users match your search.</p>
<?php require __DIR__ . '/../includes/footer.php'; ?>
