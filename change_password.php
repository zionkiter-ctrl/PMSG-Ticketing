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

// First sign-in with a temporary password: the sign-in look (split panel), since the menu is not usable yet.
// Otherwise a normal page inside the app, highlighted as "Change Password" in the sidebar.
$page_title = 'Change password';
$nav = 'password';
if ($forced) {
    $bare = true;
    $body_class = 'auth';
    $main_class = 'login-shell';
}
require __DIR__ . '/includes/header.php';

$eye = icon('eye', 17, 'when-hidden') . icon('eye-off', 17, 'when-shown');
ob_start();   // the form is the same in both layouts
?>
<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>
<form method="post" action="<?= e(url('change_password.php')) ?>" class="login-form" data-busy-form>
  <?= csrf_field() ?>
  <div class="field">
    <label for="current"><?= $forced ? 'Temporary password' : 'Current password' ?></label>
    <div class="password-field">
      <input id="current" name="current" type="password" autocomplete="current-password" maxlength="128" required autofocus>
      <button type="button" class="reveal reveal-icon" data-reveal="current" aria-controls="current"
              aria-pressed="false" aria-label="Show password"><?= $eye ?></button>
    </div>
  </div>
  <div class="field">
    <label for="new">New password</label>
    <div class="password-field">
      <input id="new" name="new" type="password" autocomplete="new-password" maxlength="128" required
             minlength="<?= (int) cfg('min_password_len') ?>" aria-describedby="new-hint" data-strength>
      <button type="button" class="reveal reveal-icon" data-reveal="new" aria-controls="new"
              aria-pressed="false" aria-label="Show password"><?= $eye ?></button>
    </div>
    <div class="meter" aria-hidden="true"><span id="meter-bar"></span></div>
    <p class="hint" id="new-hint">At least <?= (int) cfg('min_password_len') ?> characters. A short phrase of unrelated
      words is strong and easy to remember, e.g. <em>blue-kettle-river-42</em>.</p>
  </div>
  <div class="field">
    <label for="confirm">Confirm new password</label>
    <input id="confirm" name="confirm" type="password" autocomplete="new-password" maxlength="128" required data-match="new">
    <p class="hint" id="match-hint" hidden>The passwords do not match yet.</p>
  </div>
  <ul class="pw-rules" data-pw-rules data-min="<?= (int) cfg('min_password_len') ?>" aria-label="Password rules">
    <li data-rule="length"><span class="pw-rule-mark" aria-hidden="true"><?= icon('check', 12) ?></span>At least <?= (int) cfg('min_password_len') ?> characters</li>
    <li data-rule="different"><span class="pw-rule-mark" aria-hidden="true"><?= icon('check', 12) ?></span>Different from your current password</li>
    <li data-rule="match"><span class="pw-rule-mark" aria-hidden="true"><?= icon('check', 12) ?></span>Both new passwords match</li>
  </ul>
  <button type="submit" class="login-submit" data-busy-label="Saving…"><span>Save password</span><?= icon('arrow-right', 17) ?></button>
</form>
<?php
$form = (string) ob_get_clean();
if ($forced): ?>
<div class="login-booklet">
  <?php require __DIR__ . '/includes/auth_brand.php'; ?>
  <section class="login-panel" aria-labelledby="pw-title">
    <div class="login-heading">
      <p class="login-eyebrow">First sign-in</p>
      <h1 id="pw-title">Choose your password</h1>
      <p class="login-lead">You are using a temporary password. Choose your own before continuing.</p>
    </div>
    <?= $form ?>
    <form method="post" action="<?= e(url('logout.php')) ?>" class="center">
      <?= csrf_field() ?>
      <button type="submit" class="link-button">Sign out instead</button>
    </form>
  </section>
</div>
<?php else: ?>
<div class="pw-page">
  <?= back_button(home_for($me)) ?>
  <section class="panel pw-card" aria-labelledby="pw-h">
    <div class="pw-aside">
      <span class="pw-shield" aria-hidden="true"><?= icon('lock', 28) ?></span>
      <p class="pw-eyebrow">Account security</p>
      <h1 id="pw-h">Change password</h1>
      <p class="pw-lead">Enter your current password, then choose a new one.</p>
      <ul class="pw-tips">
        <li><?= icon('check-circle', 16) ?><span>A phrase of 3 or 4 unrelated words is strong and easy to remember.</span></li>
        <li><?= icon('check-circle', 16) ?><span>Don't reuse a password from another website or app.</span></li>
        <li><?= icon('check-circle', 16) ?><span>You stay signed in here; any other devices are signed out.</span></li>
      </ul>
    </div>
    <div class="pw-main account-panel">
      <?= $form ?>
      <p class="pw-cancel"><a href="<?= e(url(home_for($me))) ?>">Cancel and go back</a></p>
    </div>
  </section>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
