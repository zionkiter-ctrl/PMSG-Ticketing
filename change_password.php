<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login(true);   // allowed even when a password change is pending

$forced = (int) $me['must_change_password'] === 1;
$error  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $current = (string) ($_POST['current'] ?? '');
    $new     = (string) ($_POST['new'] ?? '');
    $confirm = (string) ($_POST['confirm'] ?? '');

    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([$me['id']]);
    $hash = (string) $st->fetchColumn();

    if (!password_verify($current, $hash)) {
        audit('password_change_failed', (int) $me['id']);
        $error = 'Your current password is not correct.';
    } elseif ($new !== $confirm) {
        $error = 'The new passwords do not match.';
    } elseif ($new === $current) {
        $error = 'Choose a password that is different from the current one.';
    } elseif ($problem = password_problem($new, $me['email'])) {
        $error = $problem;
    } else {
        // Bumping session_version signs this account out everywhere else.
        db()->prepare(
            'UPDATE users SET password_hash = ?, must_change_password = 0, temp_password_expires_at = NULL,
                              password_changed_at = NOW(), session_version = session_version + 1
             WHERE id = ?'
        )->execute([hash_password($new), $me['id']]);
        cancel_reset_codes((int) $me['id']);

        $st = db()->prepare('SELECT id, session_version FROM users WHERE id = ?');
        $st->execute([$me['id']]);
        start_user_session($st->fetch());   // keep this browser signed in with a fresh session ID
        audit('password_changed', (int) $me['id']);
        flash_set('ok', 'Your password has been changed. Any other devices were signed out.');
        redirect(home_for($me));
    }
}

$page_title = 'Change password';
$bare = true;
require __DIR__ . '/includes/header.php';
?>
<div class="auth-brand">
  <span class="logo" aria-hidden="true">P</span>
  <span><?= e(cfg('app_name')) ?></span>
</div>
<h1>Change your password</h1>
<p class="sub">
  <?= $forced
      ? 'You are using a temporary password. Choose your own before continuing.'
      : 'Enter your current password, then choose a new one.' ?>
</p>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('change_password.php')) ?>" data-busy-form>
  <?= csrf_field() ?>
  <label for="current"><?= $forced ? 'Temporary password' : 'Current password' ?></label>
  <div class="password-field">
    <input id="current" name="current" type="password" autocomplete="current-password" maxlength="128" required autofocus>
    <button type="button" class="reveal" data-reveal="current" aria-controls="current" aria-pressed="false">Show</button>
  </div>

  <label for="new">New password</label>
  <div class="password-field">
    <input id="new" name="new" type="password" autocomplete="new-password" maxlength="128" required
           minlength="<?= (int) cfg('min_password_len') ?>" aria-describedby="new-hint" data-strength>
    <button type="button" class="reveal" data-reveal="new" aria-controls="new" aria-pressed="false">Show</button>
  </div>
  <div class="meter" aria-hidden="true"><span id="meter-bar"></span></div>
  <p class="hint" id="new-hint">
    At least <?= (int) cfg('min_password_len') ?> characters. A short phrase of unrelated words is
    strong and easy to remember, e.g. <em>blue-kettle-river-42</em>.
  </p>

  <label for="confirm">Confirm new password</label>
  <input id="confirm" name="confirm" type="password" autocomplete="new-password" maxlength="128" required data-match="new">
  <p class="hint" id="match-hint" hidden>The passwords do not match yet.</p>

  <button type="submit" class="btn btn-block" data-busy-label="Saving…">Save password</button>
</form>
<?php if ($forced): ?>
  <form method="post" action="<?= e(url('logout.php')) ?>" class="center">
    <?= csrf_field() ?>
    <button type="submit" class="link-button">Sign out instead</button>
  </form>
<?php else: ?>
  <p class="hint center"><a href="<?= e(url(home_for($me))) ?>">Cancel</a></p>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
