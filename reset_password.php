<?php
// "Forgot password?" steps 2 and 3 (Figma: Design/screens/send code.png, create new password.png,
// create password incorrect.png).
//   reset_password.php            "Check your email"  -> Enter reset code / Resend code
//   reset_password.php?step=code  code + new password + confirm on one page
// The email comes from step 1 (session). If the session is gone (e.g. someone signed in or out in the
// same browser), the form simply asks for the work email as well, so the code still works.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/icons.php';
require __DIR__ . '/lib/password_reset.php';

// Works even if someone is signed in in this browser (e.g. an admin reading the Test mailbox in another tab):
// the code is the proof. Finishing the reset signs that browser out, so the employee can sign in next.
$signedIn = current_user();
reset_csrf_token();   // sets its cookie now, before any output (see helpers.php)

$sessionEmail = (string) ($_SESSION['reset']['email'] ?? '');
$step = ($_GET['step'] ?? '') === 'code' ? 'code' : 'sent';
if ($step === 'sent' && $sessionEmail === '') {
    redirect('reset_password.php?step=code');   // nothing was requested in this browser: go straight to the form
}

$errors = [];
$email  = $sessionEmail;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    reset_csrf_check();
    $step  = 'code';
    // The form carries the email too, in case this browser's session changed after the form was opened
    // (someone signed in or out in another tab). The code is what proves the request, not the session.
    $email = strtolower(trim((string) ($_POST['email'] ?? ''))) ?: $sessionEmail;
    $code  = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
    $errors = reset_complete($email, $code, (string) ($_POST['new'] ?? ''), (string) ($_POST['confirm'] ?? ''));
    if (!$errors) {
        if ($signedIn) {
            audit('logout', (int) $signedIn['id'], 'signed out by a password reset in the same browser');
            logout_session();
            session_start();
        } else {
            unset($_SESSION['reset']);
        }
        session_regenerate_id(true);
        flash_set('ok', 'Your password has been updated. Sign in with your new password.');
        redirect('login.php');
    }
}

$notice = flash_get();
$askEmail = $sessionEmail === '';

// One field: label, error and the attributes that link them (aria-invalid / aria-describedby).
$err = static fn(string $f): string => isset($errors[$f])
    ? '<p class="field-error" id="' . $f . '-error">' . e($errors[$f]) . '</p>' : '';
$invalid = static fn(string $f, string $hint = ''): string => isset($errors[$f])
    ? ' class="is-invalid" aria-invalid="true" aria-describedby="' . $f . '-error"'
    : ($hint !== '' ? ' aria-describedby="' . $hint . '"' : '');

$page_title = $step === 'sent' ? 'Check your email' : 'Create a new password';
$bare = true;
$body_class = 'auth';
$main_class = 'login-shell';
require __DIR__ . '/includes/header.php';
?>
<div class="login-booklet">
  <?php require __DIR__ . '/includes/auth_brand.php'; ?>
  <section class="login-panel<?= $step === 'sent' ? ' login-panel-center' : '' ?>" aria-labelledby="reset-title">

  <?php if ($step === 'sent'): ?>
    <span class="sent-icon" aria-hidden="true"><?= icon('mail-check', 28) ?></span>
    <h1 id="reset-title" class="sent-title">Check your email</h1>
    <p class="login-lead">We sent a 6-digit reset code to <strong><?= e($sessionEmail) ?></strong>
      if it has an account. The code works for <?= reset_setting('reset_code_minutes') ?> minutes.</p>
    <?php if ($notice): ?>
      <div class="notice notice-<?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div>
    <?php endif; ?>
    <?php if (mail_test_mode()): ?>
      <p class="hint test-mode-hint">Test mode: emails are not sent yet. An admin can read the code under
        <strong>Test mailbox</strong>.</p>
    <?php endif; ?>
    <a class="login-submit" href="<?= e(url('reset_password.php?step=code')) ?>"><span>Enter reset code</span><?= icon('arrow-right', 17) ?></a>
    <form method="post" action="<?= e(url('forgot_password.php')) ?>" class="resend-form">
      <?= reset_csrf_field() ?>
      <input type="hidden" name="email" value="<?= e($sessionEmail) ?>">
      <input type="hidden" name="resend" value="1">
      <button type="submit" class="link-plain resend-link">Resend code</button>
    </form>
    <p class="hint">Can't find it? Check your junk or spam folder.
      <a class="login-link" href="<?= e(url('forgot_password.php')) ?>">Use a different email</a></p>

  <?php else: ?>
    <a class="back-link" href="<?= e(url('login.php')) ?>"><?= icon('arrow-left', 15) ?> Back to sign in</a>
    <div class="login-heading">
      <p class="login-eyebrow">Password recovery</p>
      <h1 id="reset-title">Create a new password</h1>
      <p class="login-lead">Choose a strong password you have not used before.</p>
    </div>

    <?php if ($signedIn): ?>
      <div class="notice notice-warn" role="status"><?= e($signedIn['full_name']) ?> is signed in on this browser.
        Updating the password will sign them out here first.</div>
    <?php endif; ?>
    <?php if (isset($errors['form'])): ?>
      <div class="notice notice-error" role="alert"><?= e($errors['form']) ?></div>
    <?php elseif ($errors): ?>
      <div class="visually-hidden" role="alert">Please correct the fields marked below.</div>
    <?php elseif ($notice): ?>
      <div class="notice notice-<?= e($notice['type']) ?>" role="status"><?= e($notice['message']) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('reset_password.php?step=code')) ?>" class="login-form reset-grid" novalidate data-busy-form>
      <?= reset_csrf_field() ?>
      <?php if ($askEmail): ?>
        <div class="field span-2">
          <label for="email">Work email <span class="req" aria-hidden="true">*</span></label>
          <input id="email" name="email" type="email" autocomplete="username" inputmode="email" maxlength="255"
                 placeholder="name@<?= e(cfg('company_domain')) ?>" value="<?= e($email) ?>" required<?= $invalid('email') ?>
                 <?= $errors ? '' : 'autofocus' ?>>
          <?= $err('email') ?>
        </div>
      <?php else: ?>
        <input type="text" name="email" value="<?= e($email) ?>" autocomplete="username" hidden>
        <p class="span-2 for-email">For <strong><?= e($email) ?></strong> ·
          <a class="login-link" href="<?= e(url('forgot_password.php')) ?>">Change</a></p>
      <?php endif; ?>

      <div class="field">
        <label for="code">6-digit reset code <span class="req" aria-hidden="true">*</span></label>
        <input id="code" name="code" type="text" class="code-input<?= isset($errors['code']) ? ' is-invalid' : '' ?>"
               inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]*" maxlength="7" placeholder="123456" required
               <?= isset($errors['code']) ? 'aria-invalid="true" aria-describedby="code-error"' : '' ?>
               <?= !$askEmail && !$errors ? 'autofocus' : '' ?>>
        <?= $err('code') ?>
      </div>

      <div class="field">
        <label for="new">New password <span class="req" aria-hidden="true">*</span></label>
        <div class="password-field">
          <input id="new" name="new" type="password" autocomplete="new-password" maxlength="128" required
                 minlength="<?= (int) cfg('min_password_len') ?>" data-strength<?= $invalid('new', 'new-hint') ?>>
          <button type="button" class="reveal reveal-icon" data-reveal="new" aria-controls="new"
                  aria-pressed="false" aria-label="Show password"><?= icon('eye', 17, 'when-hidden') ?><?= icon('eye-off', 17, 'when-shown') ?></button>
        </div>
        <?= $err('new') ?: '<p class="hint" id="new-hint">At least ' . (int) cfg('min_password_len') . ' characters.</p>' ?>
        <div class="meter" aria-hidden="true"><span id="meter-bar"></span></div>
      </div>

      <div class="field">
        <label for="confirm">Confirm new password <span class="req" aria-hidden="true">*</span></label>
        <input id="confirm" name="confirm" type="password" autocomplete="new-password" maxlength="128" required
               data-match="new"<?= $invalid('confirm') ?>>
        <?= $err('confirm') ?>
        <p class="hint" id="match-hint" hidden>The passwords do not match yet.</p>
      </div>

      <button type="submit" class="login-submit login-submit-key span-2" data-busy-label="Updating…">
        <?= icon('key', 17) ?><span>Update password</span>
      </button>
    </form>

    <?php if (!$askEmail): ?>
      <form method="post" action="<?= e(url('forgot_password.php')) ?>" class="resend-form resend-form-left">
        <?= reset_csrf_field() ?>
        <input type="hidden" name="email" value="<?= e($email) ?>">
        <input type="hidden" name="resend" value="1">
        <input type="hidden" name="back" value="code">
        <span class="hint">Didn't get a code?</span>
        <button type="submit" class="link-plain resend-link">Resend code</button>
      </form>
    <?php else: ?>
      <p class="login-alt">No code yet? <a class="login-link" href="<?= e(url('forgot_password.php')) ?>">Request one</a></p>
    <?php endif; ?>
    <?php if (mail_test_mode()): ?>
      <p class="hint test-mode-hint">Test mode: emails are not sent yet. An admin can read the code under
        <strong>Test mailbox</strong>.</p>
    <?php endif; ?>
  <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
