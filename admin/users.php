<?php
// User management (IT Manager/Admin, or a role given "Users" on Roles & permissions; those never touch admin
// accounts or give the admin role: admin_may_manage(), admin_role_choices()): add accounts, edit details (name, email, role, team, department),
// hand over open tickets, reset passwords, deactivate / reactivate. Filters by role / status, team or department,
// and a search. Rules: lib/users_admin.php (module 5, 2026-11-29).
// Add / Edit / Hand over open in a dialog: a page address (?add=1, ?edit=ID, ?handover=ID) that also works without
// JavaScript; app.js opens them in place ([data-modal]).
require __DIR__ . '/../includes/bootstrap.php';
$me = require_permission('users.view');
require_once __DIR__ . '/../includes/ticket_ui.php';
require_once __DIR__ . '/../lib/users_admin.php';
$canAdd = user_can($me, 'users.create');
$canEdit = user_can($me, 'users.edit');
$roleChoices = admin_role_choices($me);
$expertiseOn = expertise_ready();   // Expertise list, for auto-assign (migration 015)
$expertiseChoices = $expertiseOn ? expertise_choices() : [];
$awayOn = away_ready();   // "Away until" date for agents (migration 016)
$postedAway = static fn(): string => is_string($_POST['away_until'] ?? null) ? trim($_POST['away_until']) : '';
// The ticked Expertise boxes as category ids (never anything but numbers).
$postedExpertise = static fn(): array => array_map('intval', array_filter((array) ($_POST['expertise'] ?? []), 'is_scalar'));

const ROLE_HELP = [
    'employee' => 'Raises tickets and follows their own requests.',
    'agent'    => 'Support team member: works the queue and resolves tickets.',
    'admin'    => 'Approves requests, sees every team, manages users and settings.',
];
const USERS_PER_PAGE = 25;
const USER_TABS =['all' => 'All', 'employee' => 'Employees', 'agent' => 'Agents', 'admin' => 'IT Manager/Admin',
                   'pending' => 'Pending first sign-in', 'inactive' => 'Inactive'];

function role_name(string $role): string
{
    return in_array($role, ['admin', 'it_manager'], true) ? 'IT Manager/Admin' : ucfirst($role);
}

// The departments people can be put in (active, with a code), keyed by id.
$departments = [];
foreach (db()->query("SELECT id, code, name FROM departments WHERE is_active = 1 AND code IS NOT NULL
                      ORDER BY FIELD(code, 'ITG', 'CCG', 'TSG', 'IMS') = 0, FIELD(code, 'ITG', 'CCG', 'TSG', 'IMS'), name") as $d) {
    $departments[(int) $d['id']] = $d;
}

$filters = [
    'show' => isset(USER_TABS[(string) ($_GET['show'] ?? '')]) ? (string) $_GET['show'] : 'all',
    'unit' => (string) ($_GET['unit'] ?? ''),
    'q'    => mb_substr(clean_line((string) ($_GET['q'] ?? '')), 0, 100),
];
$units = array_unique(array_merge(array_keys(SUPPORT_GROUPS), array_column($departments, 'code')));
if (!in_array($filters['unit'], $units, true)) {
    $filters['unit'] = '';
}
$keep = array_filter(['show' => $filters['show'] === 'all' ? '' : $filters['show'], 'unit' => $filters['unit'], 'q' => $filters['q']]);
$page = page_number();
if ($page > 1) {
    $keep['page'] = $page;   // actions and dialogs come back to the same page
}
$here = static fn(array $extra = []): string => 'admin/users.php' . (($keep + $extra) ? '?' . http_build_query($keep + $extra) : '');

$tempHours = (int) cfg('temp_password_hours');
$newPassword = null;     // shown once, right after an account is created or a password reset
$newPasswordFor = '';
$error = '';
$dialog = null;          // ['mode' => 'add'|'edit'|'handover', 'id' => int]
$old = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $id = (int) ($_POST['user_id'] ?? 0);
    $old = array_map(static fn($v) => is_string($v) ? $v : '', $_POST);   // text values only
    if (!($action === 'create' ? $canAdd : $canEdit)) {
        deny_change();
    }
    $target = $action === 'create' ? null : admin_find_user($id);
    if ($target && !admin_may_manage($me, $target)) {
        flash_set('error', ADMIN_ONLY_NOTE);
        redirect($here());
    }
    switch ($action) {
        case 'create':
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['full_name'] ?? '')));
            $email = strtolower(trim((string) ($_POST['email'] ?? '')));
            $role = (string) ($_POST['role'] ?? 'employee');
            $team = $role === 'agent' && isset(SUPPORT_GROUPS[(string) ($_POST['support_group'] ?? '')]) ? (string) $_POST['support_group'] : null;
            $deptId = isset($departments[(int) ($_POST['department_id'] ?? 0)]) ? (int) $_POST['department_id'] : null;
            $exists = db()->prepare('SELECT 1 FROM users WHERE email = ?');
            $exists->execute([$email]);
            if ($name === '' || mb_strlen($name) > 120) {
                $error = 'Enter the person\'s full name (up to 120 characters).';
            } elseif (!valid_company_email($email)) {
                $error = 'Use an email ending in @' . cfg('company_domain') . '.';
            } elseif (!in_array($role, $roleChoices, true)) {
                $error = in_array($role, USER_ROLES, true) ? ADMIN_ONLY_NOTE : 'Choose a valid role.';
            } elseif ($role === 'employee' && $deptId === null) {
                $error = 'Choose the employee\'s department.';
            } elseif ($exists->fetchColumn()) {
                $error = 'An account with that email already exists.';
            } elseif ($awayOn && $role === 'agent' && ($awayErr = away_date_error($postedAway())) !== null) {
                $error = $awayErr;
            } else {
                $temp = random_password();
                db()->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, support_group, department_id,
                                        must_change_password, temp_password_expires_at)
                     VALUES (?, ?, ?, ?, ?, ?, 1, NOW() + INTERVAL {$tempHours} HOUR)"
                )->execute([$name, $email, hash_password($temp), $role, $team, $deptId]);
                $newId = (int) db()->lastInsertId();
                audit('user_created', $newId, "{$email} as {$role}" . ($team ? " ({$team})" : '')
                      . ($deptId ? ', dept ' . $departments[$deptId]['code'] : ''));
                if ($expertiseOn) {
                    save_user_expertise($me, $newId, $role, $team, $postedExpertise());
                }
                if ($awayOn) {
                    save_user_away($me, $newId, $role, $postedAway());
                }
                $newPassword = $temp;
                $newPasswordFor = $email;
                $old = [];
            }
            if ($error !== '') {
                $dialog = ['mode' => 'add', 'id' => 0];
            }
            break;

        case 'update':
            $error = $awayOn && ($_POST['role'] ?? '') === 'agent' ? (string) away_date_error($postedAway()) : '';
            if ($error === '') {
                $error = (string) admin_update_user($me, $id, $_POST, $departments);
            }
            if ($error === '' && ($saved = admin_find_user($id))) {
                if ($expertiseOn) {
                    save_user_expertise($me, $id, (string) $saved['role'], $saved['support_group'] ?? null, $postedExpertise());
                }
                if ($awayOn) {
                    save_user_away($me, $id, (string) $saved['role'], $postedAway());
                }
            }
            if ($error === '') {
                flash_set('ok', 'Details saved.');
                redirect($here());
            }
            $dialog = ['mode' => 'edit', 'id' => $id];
            break;

        case 'handover':
            $res = admin_hand_over($me, $id, (int) ($_POST['to'] ?? 0));
            if (is_array($res)) {
                [$toPerson, $toQueue] = $res;
                flash_set('ok', trim(($toPerson ? "{$toPerson} ticket" . ($toPerson === 1 ? '' : 's') . ' handed over. ' : '')
                    . ($toQueue ? "{$toQueue} ticket" . ($toQueue === 1 ? '' : 's') . ' back in the team queue (unassigned).' : '')));
                redirect($here());
            }
            $error = $res;
            $dialog = ['mode' => 'handover', 'id' => $id];
            break;

        case 'toggle_active':
            $u = admin_find_user($id);
            $to = $u && (int) $u['is_active'] === 0;
            $err = admin_set_user_active($me, $id, $to);
            if ($err === null) {
                flash_set('ok', $u['email'] . ($to ? ' was reactivated.' : ' was deactivated and signed out everywhere.'));
            } else {
                flash_set('error', $err);
            }
            redirect($here());

        case 'reset_password':
            $u = admin_find_user($id);
            if (!$u) {
                $error = 'That person no longer exists.';
            } elseif ((int) $u['id'] === (int) $me['id']) {
                $error = 'To change your own password, use Change password in the menu.';
            } else {
                $temp = random_password();
                db()->prepare(
                    "UPDATE users SET password_hash = ?, must_change_password = 1,
                                      temp_password_expires_at = NOW() + INTERVAL {$tempHours} HOUR,
                                      session_version = session_version + 1
                     WHERE id = ?"
                )->execute([hash_password($temp), $u['id']]);
                cancel_reset_codes((int) $u['id']);
                db()->prepare('DELETE FROM login_attempts WHERE email = ?')->execute([$u['email']]);
                audit('password_reset', (int) $u['id']);
                $newPassword = $temp;
                $newPasswordFor = $u['email'];
            }
            break;

        default:
            $error = 'That action is not available.';
    }
}

// The dialog from the address, unless a POST already decided it
if ($dialog === null && $newPassword === null) {
    if (($_GET['add'] ?? '') === '1' && $canAdd) {
        $dialog = ['mode' => 'add', 'id' => 0];
    } elseif ((int) ($_GET['edit'] ?? 0) > 0 && $canEdit) {
        $dialog = ['mode' => 'edit', 'id' => (int) $_GET['edit']];
    } elseif ((int) ($_GET['handover'] ?? 0) > 0 && $canEdit) {
        $dialog = ['mode' => 'handover', 'id' => (int) $_GET['handover']];
    }
}
$dUser = $dialog && $dialog['id'] ? admin_find_user($dialog['id']) : null;
if ($dialog && $dialog['mode'] !== 'add' && (!$dUser || !admin_may_manage($me, $dUser))) {
    $dialog = null;
}

$rows = admin_user_rows($filters);
// 25 people per page (RULES 5.3); a page past the end (old bookmark) shows the last page.
$total = count($rows);
$page = min($page, max(1, (int) ceil($total / USERS_PER_PAGE)));
$rows = array_slice($rows, ($page - 1) * USERS_PER_PAGE, USERS_PER_PAGE);
$counts = admin_user_counts();
$held = admin_held_counts();
$expertiseOf = $expertiseOn ? expertise_names(array_column(array_filter($rows, fn($u) => $u['role'] === 'agent'), 'id')) : [];
$expertiseIds = static fn(int $uid): array => $expertiseOn ? user_expertise($uid) : [];
$staffList = staff_members();   // active agents and IT Manager/Admins
$unitLabel = static function (array $u): string {
    $h = '';
    if ($u['role'] === 'agent') {
        $h .= $u['support_group'] ? team_badge((string) $u['support_group']) . ' <span class="muted small">team</span>' : '<span class="badge badge-off">All teams</span>';
    } elseif ($u['department_code']) {
        $h .= isset(SUPPORT_GROUPS[(string) $u['department_code']]) ? team_badge((string) $u['department_code']) : '<span class="badge badge-off">' . e((string) $u['department_code']) . '</span>';
        $h .= ' <span class="muted small">' . e((string) $u['department_name']) . '</span>';
    }
    return $h;
};
// What the Edit / Hand over items give the dialog to fill in (app.js), and the same values for the page itself.
$fillFor = static fn(array $u): string => json_encode([
    'user_id' => (int) $u['id'], 'full_name' => $u['full_name'], 'email' => $u['email'], 'role' => $u['role'],
    'support_group' => (string) ($u['support_group'] ?? ''), 'department_id' => (string) (int) ($u['department_id'] ?? 0),
    'self' => (int) $u['id'] === (int) $me['id'],   // your own role is locked
    'expertise[]' => $u['role'] === 'agent' ? $expertiseIds((int) $u['id']) : [],
    'away_until' => (string) ($u['away_until'] ?? ''),
    'department_id_label' => $u['department_id'] ? trim(($u['department_code'] ?? '') . ' ' . ($u['department_name'] ?? '')) . ' (current)' : '',
], JSON_UNESCAPED_UNICODE);

$page_title = 'User Management';
$nav = 'users';
require __DIR__ . '/../includes/header.php';

// Values for the dialogs as the page draws them
$fv = static function (string $k, $default = '') use ($old, $error, $dialog) {
    return $error !== '' && $dialog ? ($old[$k] ?? $default) : $default;
};
$editUser = $dialog && $dialog['mode'] === 'edit' ? $dUser : null;
$dlgRole = $editUser ? $fv('role', $editUser['role']) : $fv('role', 'employee');
$dlgTeam = $editUser ? $fv('support_group', (string) $editUser['support_group']) : $fv('support_group', '');
$dlgDept = (int) ($editUser ? $fv('department_id', $editUser['department_id']) : $fv('department_id', 0));
?>
<?= back_button('dashboard.php') ?>
<div class="page-head dash-hero">
  <div>
    <p class="eyebrow">Users &amp; organization</p>
    <h1>User Management</h1>
    <p class="sub">New people get a temporary password that works for <?= $tempHours ?> hours and must be changed at
      first sign-in.<?= $me['role'] === 'admin' ? '' : ' IT Manager/Admin accounts can only be changed by an IT Manager/Admin.' ?></p>
  </div>
  <?php if ($canAdd): ?>
  <div class="hero-actions">
    <a class="btn btn-hero" href="<?= e(url($here(['add' => 1]))) ?>" data-modal-open="user-dialog" data-modal-mode="add"
       data-modal-fill='{"user_id":0,"full_name":"","email":"","role":"employee","support_group":"","department_id":"0","self":false,"expertise[]":[],"away_until":""}'><?= icon('user', 15) ?> Add user</a>
  </div>
  <?php endif; ?>
</div>
<?php if (!$canAdd && !$canEdit): ?><?= view_only_notice('the users') ?><?php endif; ?>

<?php if ($error !== '' && !$dialog): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<?php if ($newPassword !== null): ?>
  <div class="notice notice-ok temp-pass" role="status">
    <p class="no-margin">Temporary password for <strong><?= e($newPasswordFor) ?></strong>.
      It is shown only once and expires in <?= $tempHours ?> hours. Give it to them in person or by phone,
      not by email or chat.</p>
    <div class="secret-row">
      <code class="secret" id="temp-password"><?= e($newPassword) ?></code>
      <button type="button" class="btn btn-quiet" data-copy="temp-password">Copy</button>
    </div>
  </div>
<?php endif; ?>

<div class="stats stats-5 stats-cols-5 user-stats">
  <?php foreach ([['all', 'Accounts', 'users', 'info'], ['employee', 'Employees', 'user', 'progress'], ['agent', 'Agents', 'user-check', 'ok'],
                  ['admin', 'IT Manager/Admin', 'key', 'warn'], ['pending', 'Pending first sign-in', 'clock', 'bad']] as [$k, $label, $ic, $tone]): ?>
    <div class="stat">
      <span class="stat-icon stat-icon-<?= e($tone) ?>"><?= icon($ic, 18) ?></span>
      <span class="stat-text"><span class="stat-num"><?= (int) $counts[$k] ?></span><span class="stat-label"><?= e($label) ?></span></span>
    </div>
  <?php endforeach; ?>
</div>

<div class="list-head user-toolbar">
  <?= filter_tabs('admin/users.php', 'show', $filters['show'], USER_TABS, array_filter(['unit' => $filters['unit'], 'q' => $filters['q']]), $counts) ?>
  <form method="get" action="<?= e(url('admin/users.php')) ?>" class="search-form user-filter" role="search">
    <?php if ($filters['show'] !== 'all'): ?><input type="hidden" name="show" value="<?= e($filters['show']) ?>"><?php endif; ?>
    <label for="u-unit" class="visually-hidden">Team or department</label>
    <select id="u-unit" name="unit" data-autosubmit>
      <option value="">Every team and department</option>
      <?php foreach ($units as $code): ?>
        <?php $unitDept = array_values(array_filter($departments, static fn($d) => $d['code'] === $code))[0] ?? null; ?>
        <option value="<?= e($code) ?>"<?= $filters['unit'] === $code ? ' selected' : '' ?>><?= e(SUPPORT_GROUPS[$code]
              ?? ($unitDept ? department_label($unitDept['code'], $unitDept['name']) : $code)) ?></option>
      <?php endforeach; ?>
    </select>
    <label for="u-q" class="visually-hidden">Search users</label>
    <span class="search-field"><?= icon('search', 16) ?><input id="u-q" type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="Name or email"
          data-filter="#users-table tbody tr"></span>
    <button type="submit" class="btn btn-quiet">Search</button>
  </form>
</div>

<?php if (!$rows): ?>
  <div class="empty panel empty-state">
    <span class="empty-icon"><?= icon('users', 26) ?></span>
    <h2>No people match</h2>
    <p><a href="<?= e(url('admin/users.php')) ?>">Show everyone</a></p>
  </div>
<?php else: ?>
<div class="table-wrap user-wrap">
<table id="users-table" class="ticket-table users-table">
  <thead>
    <tr><th scope="col">Person</th><th scope="col">Role</th><th scope="col">Open tickets</th><th scope="col">Status</th>
        <th scope="col">Last sign-in</th><th scope="col"><span class="visually-hidden">Actions</span></th></tr>
  </thead>
  <tbody>
  <?php foreach ($rows as $u): $uid = (int) $u['id']; $isMe = $uid === (int) $me['id']; $active = (int) $u['is_active'] === 1;
        $n = $held[$uid] ?? 0; ?>
    <tr data-search="<?= e(mb_strtolower($u['full_name'] . ' ' . $u['email'])) ?>"<?= $active ? '' : ' class="is-off"' ?>>
      <td data-label="Person">
        <div class="person">
          <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($u['full_name'], 0, 1))) ?></span>
          <span><strong><?= e($u['full_name']) ?></strong><?= $isMe ? ' <span class="muted">(you)</span>' : '' ?>
            <br><span class="muted small"><?= email_html((string) $u['email']) ?></span></span>
        </div>
      </td>
      <td data-label="Role"><span class="role-name"><?= e(role_name((string) $u['role'])) ?></span><span class="role-unit"><?= $unitLabel($u) ?></span>
        <?php if (!empty($expertiseOf[$uid])): $ex = $expertiseOf[$uid]; ?>
          <span class="role-expertise small muted" title="<?= e('Expertise (gets these tickets automatically): ' . implode(', ', $ex)) ?>"><?= icon('wrench', 12) ?>
            <?= e(implode(', ', array_slice($ex, 0, 3))) ?><?= count($ex) > 3 ? ' +' . (count($ex) - 3) . ' more' : '' ?></span>
        <?php endif; ?></td>
      <td data-label="Open tickets"><?= $n ? '<strong>' . $n . '</strong>' : '<span class="muted">—</span>' ?></td>
      <td data-label="Status">
        <?php if (!$active): ?><span class="badge badge-off">Inactive</span>
        <?php elseif ((int) $u['must_change_password'] === 1): ?><span class="badge badge-warn">Pending first sign-in</span>
        <?php else: ?><span class="badge badge-ok">Active</span><?php endif; ?>
        <?php if ($active && $u['role'] === 'agent' && is_away($u)): ?>
          <span class="badge badge-warn badge-away" title="Auto-assign skips them until this day has passed"><?= icon('calendar', 12) ?> <?= e(away_label((string) $u['away_until'])) ?></span>
        <?php endif; ?>
      </td>
      <td data-label="Last sign-in" class="small"><?= $u['last_login_at'] ? time_tag($u['last_login_at']) : '<span class="muted">Never</span>' ?></td>
      <td class="user-actions">
        <?php if ($canEdit && admin_may_manage($me, $u)): ?>
        <details class="row-menu" data-dropdown>
          <summary class="icon-btn row-menu-btn" aria-label="Actions for <?= e($u['full_name']) ?>"><?= icon('more', 18) ?></summary>
          <div class="row-menu-panel">
            <a class="row-menu-item" href="<?= e(url($here(['edit' => $uid]))) ?>" data-modal-open="user-dialog" data-modal-mode="edit"
               data-modal-fill="<?= e($fillFor($u)) ?>"><?= icon('file-pen', 15) ?> Edit details</a>
            <?php if ($n > 0): ?>
              <a class="row-menu-item" href="<?= e(url($here(['handover' => $uid]))) ?>" data-modal-open="handover-dialog"
                 data-modal-fill="<?= e(json_encode(['user_id' => $uid, 'who' => $u['full_name'], 'count' => $n . ' open ticket' . ($n === 1 ? '' : 's')], JSON_UNESCAPED_UNICODE)) ?>">
                <?= icon('arrow-right', 15) ?> Hand over tickets (<?= $n ?>)</a>
            <?php endif; ?>
            <?php if (!$isMe): ?>
              <form method="post" action="<?= e(url($here())) ?>"
                    data-confirm="Reset the password for <?= e($u['email']) ?>? They are signed out and need the new temporary password.">
                <?= csrf_field() ?><input type="hidden" name="action" value="reset_password"><input type="hidden" name="user_id" value="<?= $uid ?>">
                <button type="submit" class="row-menu-item"><?= icon('key', 15) ?> Reset password</button>
              </form>
              <form method="post" action="<?= e(url($here())) ?>"<?= $active ? ' data-confirm="Deactivate ' . e($u['email']) . '? They are signed out and cannot sign in until reactivated."' : '' ?>>
                <?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="user_id" value="<?= $uid ?>">
                <button type="submit" class="row-menu-item <?= $active ? 'row-menu-danger' : 'row-menu-ok' ?>"><?= icon($active ? 'x-circle' : 'check-circle', 15) ?> <?= $active ? 'Deactivate' : 'Reactivate' ?></button>
              </form>
            <?php endif; ?>
          </div>
        </details>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="empty" id="no-results" hidden>No users match your search<?= $total > USERS_PER_PAGE ? ' on this page. Press Enter to search every page' : '' ?>.</p>
<?= pagination('admin/users.php', array_diff_key($keep, ['page' => 1]), $page, $total, USERS_PER_PAGE) ?>
<?php endif; ?>

<?php /* Add / Edit details dialog */ if ($canAdd || $canEdit): ?>
<dialog class="cat-dialog user-dialog" id="user-dialog" aria-labelledby="user-dialog-title" data-modal
        data-modal-params="add,edit"<?= $dialog && $dialog['mode'] !== 'handover' ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e(url($here())) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="<?= $editUser ? 'update' : 'create' ?>" data-modal-mode-field="add:create,edit:update">
    <input type="hidden" name="user_id" value="<?= $editUser ? (int) $editUser['id'] : 0 ?>">
    <header class="cat-dialog-head">
      <h2 id="user-dialog-title" data-modal-title="add:Add a user,edit:Edit details"><?= $editUser ? 'Edit details' : 'Add a user' ?></h2>
      <a class="icon-btn" href="<?= e(url($here())) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <div class="grid-2">
      <div>
        <label for="u-name">Full name</label>
        <input id="u-name" name="full_name" type="text" maxlength="120" autocomplete="off" required
               value="<?= e($editUser ? $fv('full_name', $editUser['full_name']) : $fv('full_name')) ?>">
      </div>
      <div>
        <label for="u-email">Company email</label>
        <input id="u-email" name="email" type="email" maxlength="255" autocomplete="off" required placeholder="name@<?= e(cfg('company_domain')) ?>"
               value="<?= e($editUser ? $fv('email', $editUser['email']) : $fv('email')) ?>">
      </div>
    </div>
    <fieldset class="role-picker user-roles" data-role-picker>
      <legend>Role</legend>
      <?php foreach ($roleChoices as $r): ?>
        <label class="role-option">
          <input type="radio" name="role" value="<?= e($r) ?>" <?= $dlgRole === $r ? 'checked' : '' ?>
                 <?= $editUser && (int) $editUser['id'] === (int) $me['id'] && $r !== $editUser['role'] ? 'disabled' : '' ?>>
          <span><strong><?= e(role_name($r)) ?></strong><small><?= e(ROLE_HELP[$r]) ?></small></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <div class="grid-2">
      <div data-role-only="agent"<?= $dlgRole === 'agent' ? '' : ' hidden' ?>>
        <label for="u-team">Support team</label>
        <select id="u-team" name="support_group">
          <option value="">All teams</option>
          <?php foreach (SUPPORT_GROUPS as $t => $label): ?>
            <option value="<?= e($t) ?>"<?= $dlgTeam === $t ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="u-dept">Department <span class="muted" data-role-note>(required for employees)</span></label>
        <select id="u-dept" name="department_id">
          <option value="0">No department</option>
          <?php if ($editUser && $editUser['department_id'] && !isset($departments[(int) $editUser['department_id']])):
                $curDept = db()->prepare('SELECT code, name FROM departments WHERE id = ?'); $curDept->execute([(int) $editUser['department_id']]); $cd = $curDept->fetch(); ?>
            <option value="<?= (int) $editUser['department_id'] ?>"<?= $dlgDept === (int) $editUser['department_id'] ? ' selected' : '' ?>><?= e(trim(($cd['code'] ?? '') . ' ' . ($cd['name'] ?? ''))) ?> (current)</option>
          <?php endif; ?>
          <?php foreach ($departments as $did => $d): ?>
            <option value="<?= (int) $did ?>"<?= $dlgDept === $did ? ' selected' : '' ?>><?= e(department_label($d['code'], $d['name'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
    <?php if ($awayOn):
          $dlgAway = $error !== '' && $dialog ? $postedAway() : (string) ($editUser['away_until'] ?? ''); ?>
    <div class="away-field" data-role-only="agent"<?= $dlgRole === 'agent' ? '' : ' hidden' ?>>
      <label for="u-away">Away until <span class="muted">(optional)</span></label>
      <input id="u-away" name="away_until" type="date" min="<?= e(date('Y-m-d')) ?>" max="<?= e(date('Y-m-d', strtotime('+' . AWAY_MAX_DAYS . ' days'))) ?>"
             value="<?= e($dlgAway) ?>" aria-describedby="u-away-hint">
      <p class="hint" id="u-away-hint">The last day they are away (leave, training). Until then auto-assign gives their
        tickets to another specialist or the team queue. Leave empty when they are available.</p>
    </div>
    <?php endif; ?>
    <?php if ($expertiseOn && $expertiseChoices):
          $dlgExpertise = $error !== '' && $dialog ? $postedExpertise() : ($editUser ? user_expertise((int) $editUser['id']) : []); ?>
    <fieldset class="expertise-pick" data-role-only="agent"<?= $dlgRole === 'agent' ? '' : ' hidden' ?> aria-describedby="u-expertise-hint">
      <legend>Expertise <span class="muted">(optional)</span></legend>
      <p class="hint" id="u-expertise-hint">New tickets in the ticked categories go straight to this person (auto-assign).
        If several people have the same category, the one with the fewest open tickets gets it.</p>
      <?php foreach ($expertiseChoices as $group => $types): ?>
        <div class="expertise-team" data-team-only="<?= e($group) ?>"<?= $dlgTeam === '' || $dlgTeam === $group ? '' : ' hidden' ?>>
          <?php foreach ($types as $type => $cats): ?>
            <p class="expertise-type"><?= e(support_group_label($group, true)) ?> · <?= e(REQUEST_TYPES[$type] ?? ucfirst($type ?: 'Other')) ?></p>
            <div class="expertise-list">
              <?php foreach ($cats as $cid => $cname): ?>
                <label class="check-chip"><input type="checkbox" name="expertise[]" value="<?= (int) $cid ?>"<?= in_array($cid, $dlgExpertise, true) ? ' checked' : '' ?>>
                  <span><?= e($cname) ?></span></label>
              <?php endforeach; ?>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </fieldset>
    <?php endif; ?>
    <p class="hint">Agents only see and get tickets of their team. Employees see their department's colours.
      A changed email is the new sign-in name: they are signed out and sign in with it.</p>
    <?php if ($error !== '' && $dialog && $dialog['mode'] !== 'handover'): ?><p class="field-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e(url($here())) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Saving…" data-modal-title="add:Create account,edit:Save"><?= $editUser ? 'Save' : 'Create account' ?></button>
    </footer>
  </form>
</dialog>
<?php endif; ?>

<?php /* Hand over dialog */ if ($canEdit):
      $hUser = $dialog && $dialog['mode'] === 'handover' ? $dUser : null; $hCount = $hUser ? count(admin_held_tickets((int) $hUser['id'])) : 0; ?>
<dialog class="cat-dialog" id="handover-dialog" aria-labelledby="handover-title" data-modal data-modal-params="handover"<?= $hUser ? ' open data-autoshow' : '' ?>>
  <form method="post" action="<?= e(url($here())) ?>" data-busy-form>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="handover">
    <input type="hidden" name="user_id" value="<?= $hUser ? (int) $hUser['id'] : 0 ?>">
    <header class="cat-dialog-head">
      <h2 id="handover-title">Hand over tickets</h2>
      <a class="icon-btn" href="<?= e(url($here())) ?>" aria-label="Close" data-modal-close><?= icon('x', 18) ?></a>
    </header>
    <p>Move the <strong data-modal-text="count"><?= $hCount ?> open ticket<?= $hCount === 1 ? '' : 's' ?></strong> of
      <strong data-modal-text="who"><?= e($hUser['full_name'] ?? '') ?></strong> to:</p>
    <label for="h-to">New owner</label>
    <select id="h-to" name="to" data-modal-hide-own>
      <option value="0">Back to the team queue (unassigned)</option>
      <?php foreach ($staffList as $s): if ($hUser && (int) $s['id'] === (int) $hUser['id']) continue; ?>
        <option value="<?= (int) $s['id'] ?>"><?= e($s['full_name']) ?> · <?= e($s['role'] === 'admin' ? 'IT Manager/Admin' : ($s['support_group'] ? $s['support_group'] . ' team' : 'all teams')) ?></option>
      <?php endforeach; ?>
    </select>
    <p class="hint">Each ticket goes to the new owner only if they work that ticket's team; otherwise it goes back to its
      team queue. The new owner and the requester are told, and each ticket's history shows the change.</p>
    <?php if ($error !== '' && $hUser): ?><p class="field-error" role="alert"><?= e($error) ?></p><?php endif; ?>
    <footer class="cat-dialog-foot">
      <a class="btn btn-quiet" href="<?= e(url($here())) ?>" data-modal-close>Cancel</a>
      <button type="submit" class="btn" data-busy-label="Moving…">Hand over</button>
    </footer>
  </form>
</dialog>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
