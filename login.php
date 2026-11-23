<?php
// Sign in with work email + password only.
// The role, support team and department come from the account an admin created: they decide
// where the person lands (home_for()) and which colours they see (theme_code()).
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/icons.php';
require __DIR__ . '/includes/auth_alert.php';

if ($signedIn = current_user()) {
    redirect(home_for($signedIn));
}

$error       = '';
$fieldErrors = [];   // 'email' / 'password' => message shown under that box
$email       = remembered_email();
$remember    = $email !== '';   // ticked only if the person chose "Remember me" last time; it only remembers the email

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $remember = ($_POST['remember'] ?? '') === '1';
    $lockMsg  = 'Too many failed attempts. Please wait ' . (int) cfg('lockout_minutes') . ' minutes and try again.';

    if ($email === '') {
        $fieldErrors['email'] = 'Enter your work email.';
    } elseif (!valid_company_email($email)) {
        $fieldErrors['email'] = 'Use your @' . cfg('company_domain') . ' email.';
    }
    if ($password === '') {
        $fieldErrors['password'] = 'Enter your password.';
    }
    if ($fieldErrors) {
        // Shown under the boxes; nothing is checked against accounts yet.
    } elseif (recent_failed_from_ip(client_ip()) >= (int) cfg('max_failed_per_ip')) {
        audit('login_locked_ip', null, $email);
        $error = $lockMsg;
    } elseif (recent_failed_attempts($email) >= (int) cfg('max_failed_logins')) {
        audit('login_locked_email', null, $email);
        $error = $lockMsg;
    } else {
        $st = db()->prepare(
            'SELECT id, role, password_hash, is_active, must_change_password, temp_password_expires_at, session_version
             FROM users WHERE email = ?'
        );
        $st->execute([$email]);
        $user = $st->fetch();

        if ($user) {
            $passwordOk = password_verify($password, $user['password_hash']);
        } else {
            // Spend the same time as a real check, so response time does not
            // reveal whether the email has an account.
            hash_password($password);
            $passwordOk = false;
        }

        if (!$passwordOk) {
            record_failed_attempt($email);
            audit('login_failed', $user ? (int) $user['id'] : null, $email, $user ? (int) $user['id'] : null);
            $error = 'Incorrect email or password.';
        } elseif ((int) $user['is_active'] !== 1) {
            audit('login_inactive', (int) $user['id'], null, (int) $user['id']);
            $error = 'Your account is not active. Please contact your administrator.';
        } elseif ((int) $user['must_change_password'] === 1
                  && $user['temp_password_expires_at'] !== null
                  && strtotime($user['temp_password_expires_at']) < time()) {
            audit('login_temp_expired', (int) $user['id'], null, (int) $user['id']);
            $error = 'Your temporary password has expired. Ask your administrator to reset it.';
        } else {
            clear_failed_attempts($email);
            if (password_needs_upgrade($user['password_hash'])) {
                db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
                    ->execute([hash_password($password), $user['id']]);
            }
            remember_email($remember ? $email : null);
            start_user_session($user);
            db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
            audit('login_success', (int) $user['id']);
            // A temporary password still goes to change_password.php first (require_login() handles it).
            redirect(home_for($user));
        }
    }
}

$notice = flash_get();   // e.g. "signed out after inactivity": shown inside the form panel
$page_title = 'Sign in';
$bare = true;
$body_class = 'auth';
$main_class = 'login-shell';
require __DIR__ . '/includes/header.php';
?>
<div class="login-booklet">
  <?php require __DIR__ . '/includes/auth_brand.php'; ?>
  <section class="login-panel" aria-labelledby="login-title">
    <div class="login-heading">
      <p class="login-eyebrow">Secure sign in</p>
      <h1 id="login-title">Welcome back</h1>
      <p class="login-lead">Sign in with your work email to open your workspace.</p>
    </div>

    <?php if ($error): ?>
      <?= auth_alert('error', $error) ?>
    <?php elseif ($notice): ?>
      <?= auth_alert((string) $notice['type'], (string) $notice['message'], $notice['title'] ?? null) ?>
    <?php endif; ?>

    <form method="post" action="<?= e(url('login.php')) ?>" class="login-form" novalidate data-busy-form data-login-form>
      <?= csrf_field() ?>
      <div class="field">
        <label for="email">Username (work email)</label>
        <input id="email" name="email" type="email" autocomplete="username" inputmode="email" maxlength="255"
               placeholder="name@<?= e(cfg('company_domain')) ?>" value="<?= e($email) ?>" required
               aria-describedby="email-error"
               <?= isset($fieldErrors['email']) ? 'class="is-invalid" aria-invalid="true"' : '' ?>
               <?= $email === '' || isset($fieldErrors['email']) ? 'autofocus' : '' ?>>
        <p class="field-error" id="email-error"<?= isset($fieldErrors['email']) ? '' : ' hidden' ?>
           data-empty-msg="Enter your work email."><?= icon('alert-triangle', 13) ?><span><?= e($fieldErrors['email'] ?? '') ?></span></p>
      </div>

      <div class="field">
        <label for="password">Password</label>
        <div class="password-field">
          <input id="password" name="password" type="password" autocomplete="current-password" maxlength="128" required
                 placeholder="Enter your password" aria-describedby="password-error caps-warning"
                 <?= isset($fieldErrors['password']) ? 'class="is-invalid" aria-invalid="true"' : '' ?>
                 <?= $email !== '' && !isset($fieldErrors['email']) ? 'autofocus' : '' ?>>
          <button type="button" class="reveal reveal-icon" data-reveal="password" aria-controls="password"
                  aria-pressed="false" aria-label="Show password"><?= icon('eye', 18, 'when-hidden') ?><?= icon('eye-off', 18, 'when-shown') ?></button>
        </div>
        <p class="field-error" id="password-error"<?= isset($fieldErrors['password']) ? '' : ' hidden' ?>
           data-empty-msg="Enter your password."><?= icon('alert-triangle', 13) ?><span><?= e($fieldErrors['password'] ?? '') ?></span></p>
        <p class="hint caps-warning" id="caps-warning" hidden>Caps Lock is on.</p>
      </div>

      <div class="login-options">
        <label class="login-check">
          <input type="checkbox" name="remember" value="1" <?= $remember ? 'checked' : '' ?> aria-describedby="remember-hint">
          <span>Remember me</span>
        </label>
        <a class="login-link" href="<?= e(url('forgot_password.php')) ?>">Forgot password?</a>
      </div>
      <p class="visually-hidden" id="remember-hint">Remembers your email address on this device. Your password is never saved.</p>

      <button type="submit" class="login-submit" data-busy-label="Signing in…">
        <span>Sign in</span><?= icon('arrow-right', 17) ?>
      </button>
    </form>

    <p class="security-note"><?= icon('lock', 12) ?> Secure access to your workspace</p>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
