<?php
// "Forgot password?" (Figma: Design/screens/forgot password.png).
// 1. this page: work email -> we email a 6-digit code (lib/password_reset.php)
// 2. reset_password.php: "Check your email"
// 3. reset_password.php?step=code: code + new password
// The answer is the same whether or not the email has an account.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/icons.php';
require __DIR__ . '/lib/password_reset.php';

// Reachable while someone is signed in on this browser (e.g. "Resend code" with an admin signed in in
// another tab); the reset form signs that browser out when the new password is saved.
$signedIn = current_user();
reset_csrf_token();   // sets its cookie now, before any output (see helpers.php)

$error = '';
$limitError = '';
$email = (string) ($_SESSION['reset']['email'] ?? '') ?: remembered_email();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    reset_csrf_check();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if ($email === '') {
        $error = 'Work email is required.';
    } elseif (!valid_company_email($email)) {
        $error = 'Please use your @' . cfg('company_domain') . ' email.';
    } elseif (reset_too_many($email)) {
        audit('password_reset_throttled', null, $email);
        $limitError = 'No code was sent: too many codes were requested for this email in the last hour (limit '
                    . reset_setting('reset_max_per_email') . '). Use the newest code you already received, wait up to an hour, '
                    . 'or ask the IT administrator to reset your password.';
    } else {
        $resend = ($_POST['resend'] ?? '') === '1';
        reset_request($email);
        session_regenerate_id(true);
        $_SESSION['reset'] = ['email' => $email];
        if ($resend) {
            flash_set('ok', 'A new reset code was sent. Only the newest code works.');
        }
        // Back to where the person was: "Resend code" on the code form returns to the code form.
        $back = ($_POST['back'] ?? '') === 'code' ? 'reset_password.php?step=code' : 'reset_password.php';
        redirect_and_send_mail($back);   // the email is sent after this page has gone
    }
}

$page_title = 'Forgot password';
$bare = true;
$body_class = 'auth';
$main_class = 'login-shell';
require __DIR__ . '/includes/header.php';
?>
<div class="login-booklet">
  <?php require __DIR__ . '/includes/auth_brand.php'; ?>
  <section class="login-panel" aria-labelledby="forgot-title">
    <a class="back-link" href="<?= e(url('login.php')) ?>"><?= icon('arrow-left', 15) ?> Back to sign in</a>
    <div class="login-heading">
      <p class="login-eyebrow">Password recovery</p>
      <h1 id="forgot-title">Forgot your password?</h1>
      <p class="login-lead">Enter your work email and we will send a reset code.</p>
    </div>

    <?php if ($limitError): ?>
      <div class="notice notice-error" role="alert"><?= e($limitError) ?></div>
    <?php elseif ($signedIn): ?>
      <div class="notice notice-warn" role="status"><?= e($signedIn['full_name']) ?> is signed in on this browser.
        You can still reset a password here; saving the new password will sign them out.</div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('forgot_password.php')) ?>" class="login-form" novalidate data-busy-form>
      <?= reset_csrf_field() ?>
      <div class="field">
        <label for="email">Work email <span class="req" aria-hidden="true">*</span></label>
        <input id="email" name="email" type="email" autocomplete="username" inputmode="email" maxlength="255"
               placeholder="name@<?= e(cfg('company_domain')) ?>" value="<?= e($email) ?>" required autofocus
               <?= $error ? 'class="is-invalid" aria-invalid="true" aria-describedby="email-error"' : '' ?>>
        <?php if ($error): ?><p class="field-error" id="email-error" role="alert"><?= e($error) ?></p><?php endif; ?>
      </div>
      <button type="submit" class="login-submit" data-busy-label="Sending code…">
        <span>Send reset code</span><?= icon('arrow-right', 17) ?>
      </button>
    </form>

    <p class="login-alt">Already have a code? <a class="login-link" href="<?= e(url('reset_password.php?step=code')) ?>">Enter it here</a></p>
    <p class="recovery-help"><?= icon('key', 14) ?>
      <span>Can't open your work email? Ask the IT administrator (ITG) to reset your password.</span></p>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
