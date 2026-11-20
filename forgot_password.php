<?php
// "Forgot password?" step 1 of 3: the person types their work email and we email a 6-digit code
// (lib/password_reset.php). The answer is the same whether or not the email has an account.
// Step 2 and 3 (type the code, choose a new password) are on reset_password.php.
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/icons.php';
require __DIR__ . '/lib/password_reset.php';

if ($signedIn = current_user()) {
    redirect(home_for($signedIn));
}

$error = '';
$email = (string) ($_SESSION['reset']['email'] ?? '') ?: remembered_email();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));

    if ($email === '') {
        $error = 'Enter your work email.';
    } elseif (!valid_company_email($email)) {
        $error = 'Please use your @' . cfg('company_domain') . ' email.';
    } elseif (reset_too_many($email)) {
        audit('password_reset_throttled', null, $email);
        $error = 'Too many codes were requested. Wait an hour and try again, or ask the IT administrator to reset your password.';
    } else {
        reset_request($email);
        session_regenerate_id(true);
        $_SESSION['reset'] = ['email' => $email, 'sent_at' => time()];
        flash_set('info', 'If ' . $email . ' has an account, a 6-digit code is on its way. Check your inbox (and the junk folder).');
        redirect_and_send_mail('reset_password.php');   // the email is sent after this page has gone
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
      <p class="login-eyebrow">Password recovery · Step 1 of 3</p>
      <h1 id="forgot-title">Forgot your password?</h1>
      <p class="login-lead">Enter your work email. We'll send you a 6-digit code to reset your password.</p>
    </div>

    <?php if ($error): ?>
      <div class="notice notice-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>

    <form method="post" action="<?= e(url('forgot_password.php')) ?>" class="login-form" novalidate data-busy-form>
      <?= csrf_field() ?>
      <div class="field">
        <label for="email">Work email</label>
        <input id="email" name="email" type="email" autocomplete="username" inputmode="email" maxlength="255"
               placeholder="name@<?= e(cfg('company_domain')) ?>" value="<?= e($email) ?>" required autofocus>
      </div>
      <button type="submit" class="login-submit" data-busy-label="Sending code…">
        <span>Send code</span><?= icon('arrow-right', 17) ?>
      </button>
    </form>

    <p class="recovery-help"><?= icon('key', 14) ?>
      <span>Can't open your work email? Ask the IT administrator (ITG) to reset your password.</span></p>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
