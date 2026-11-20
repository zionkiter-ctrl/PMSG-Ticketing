<?php
// "Forgot password?" steps 2 and 3: type the 6-digit code from the email, then choose a new password.
// Step 1 (forgot_password.php) puts the email in $_SESSION['reset']; nothing here works without it.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/icons.php';
require __DIR__ . '/lib/password_reset.php';

if ($signedIn = current_user()) {
    redirect(home_for($signedIn));
}

$reset = $_SESSION['reset'] ?? null;
if (!is_array($reset) || empty($reset['email'])) {
    redirect('forgot_password.php');
}
$email = (string) $reset['email'];

// Step 3 is open for a few minutes after the right code was typed.
$verified = !empty($reset['user_id'])
         && time() - (int) ($reset['verified_at'] ?? 0) <= reset_setting('reset_verified_minutes') * 60;
if (!empty($reset['user_id']) && !$verified) {
    unset($_SESSION['reset']);
    flash_set('info', 'That took too long, so the reset was cancelled. Ask for a new code.');
    redirect('forgot_password.php');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    if (!$verified) {
        $code = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
        if ($code === '') {
            $error = 'Enter the 6-digit code from the email.';
        } elseif ($row = reset_check_code($email, $code)) {
            session_regenerate_id(true);
            $_SESSION['reset'] = ['email' => $email, 'user_id' => (int) $row['user_id'], 'verified_at' => time()];
            redirect('reset_password.php');
        } else {
            $error = 'That code is not correct or has expired. Check the newest email, or send a new code.';
        }
    } else {
        $new     = (string) ($_POST['new'] ?? '');
        $confirm = (string) ($_POST['confirm'] ?? '');
        $error = reset_set_password((int) $reset['user_id'], $new, $confirm);
        if ($error === null) {
            unset($_SESSION['reset']);
            session_regenerate_id(true);
            flash_set('ok', 'Your password has been changed. Sign in with your new password.');
            redirect('login.php');
        }
    }
}

$notice = flash_get();
$page_title = $verified ? 'Choose a new password' : 'Enter your code';
$bare = true;
$body_class = 'auth';
$main_class = 'login-shell';
require __DIR__ . '/includes/header.php';
?>
<div class="login-booklet">
  <?php require __DIR__ . '/includes/auth_brand.php'; ?>
  <section class="login-panel" aria-labelledby="reset-title">
    <a class="back-link" href="<?= e(url('login.php')) ?>"><?= icon('arrow-left', 15) ?> Back to sign in</a>

    <?php if (!$verified): ?>
      <div class="login-heading">
        <p class="login-eyebrow">Password recovery · Step 2 of 3</p>
        <h1 id="reset-title">Check your email</h1>
        <p class="login-lead">Enter the 6-digit code we sent to <strong><?= e($email) ?></strong>.
          It works for <?= reset_setting('reset_code_minutes') ?> minutes.</p>
      </div>

      <?php if ($error): ?>
        <div class="notice notice-error" role="alert"><?= e($error) ?></div>
      <?php elseif ($notice): ?>
        <div class="notice notice-<?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('reset_password.php')) ?>" class="login-form" novalidate data-busy-form>
        <?= csrf_field() ?>
        <div class="field">
          <label for="code">6-digit code</label>
          <input id="code" name="code" type="text" class="code-input" inputmode="numeric" autocomplete="one-time-code"
                 pattern="[0-9 ]*" maxlength="7" placeholder="000000" required autofocus aria-describedby="code-hint">
          <p class="hint" id="code-hint">Can't find it? Check your junk or spam folder. Only the newest code works.</p>
          <?php if (mail_test_mode()): ?>
            <p class="hint test-mode-hint">Test mode: emails are not sent yet. An admin can read the code under
              <strong>Test mailbox</strong>.</p>
          <?php endif; ?>
        </div>
        <button type="submit" class="login-submit" data-busy-label="Checking…">
          <span>Continue</span><?= icon('arrow-right', 17) ?>
        </button>
      </form>

      <div class="resend-row">
        <form method="post" action="<?= e(url('forgot_password.php')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="email" value="<?= e($email) ?>">
          <button type="submit" class="login-link link-plain">Send a new code</button>
        </form>
        <a class="login-link" href="<?= e(url('forgot_password.php')) ?>">Use a different email</a>
      </div>

    <?php else: ?>
      <div class="login-heading">
        <p class="login-eyebrow">Password recovery · Step 3 of 3</p>
        <h1 id="reset-title">Choose a new password</h1>
        <p class="login-lead">For <strong><?= e($email) ?></strong>. You'll be signed out on any other devices.</p>
      </div>

      <?php if ($error): ?>
        <div class="notice notice-error" role="alert"><?= e($error) ?></div>
      <?php endif; ?>

      <form method="post" action="<?= e(url('reset_password.php')) ?>" class="login-form" novalidate data-busy-form>
        <?= csrf_field() ?>
        <input type="text" name="username" value="<?= e($email) ?>" autocomplete="username" hidden>
        <div class="field">
          <label for="new">New password</label>
          <div class="password-field">
            <input id="new" name="new" type="password" autocomplete="new-password" maxlength="128" required autofocus
                   minlength="<?= (int) cfg('min_password_len') ?>" aria-describedby="new-hint" data-strength>
            <button type="button" class="reveal reveal-icon" data-reveal="new" aria-controls="new"
                    aria-pressed="false" aria-label="Show password"><?= icon('eye', 17, 'when-hidden') ?><?= icon('eye-off', 17, 'when-shown') ?></button>
          </div>
          <div class="meter" aria-hidden="true"><span id="meter-bar"></span></div>
          <p class="hint" id="new-hint">At least <?= (int) cfg('min_password_len') ?> characters. A short phrase of
            unrelated words is strong and easy to remember, e.g. <em>blue-kettle-river-42</em>.</p>
        </div>
        <div class="field">
          <label for="confirm">Confirm new password</label>
          <input id="confirm" name="confirm" type="password" autocomplete="new-password" maxlength="128" required data-match="new">
          <p class="hint" id="match-hint" hidden>The passwords do not match yet.</p>
        </div>
        <button type="submit" class="login-submit" data-busy-label="Saving…">
          <span>Save new password</span><?= icon('arrow-right', 17) ?>
        </button>
      </form>
    <?php endif; ?>

    <p class="security-note"><?= icon('lock', 12) ?> We never ask for this code by phone or chat</p>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
