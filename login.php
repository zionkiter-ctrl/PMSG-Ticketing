<?php
require __DIR__ . '/includes/bootstrap.php';

if (current_user()) {
    redirect('dashboard.php');
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $lockMsg  = 'Too many failed attempts. Please wait ' . (int) cfg('lockout_minutes') . ' minutes and try again.';

    if ($email === '' || $password === '') {
        $error = 'Enter your email and password.';
    } elseif (!valid_company_email($email)) {
        $error = 'Please use your @' . cfg('company_domain') . ' email.';
    } elseif (recent_failed_from_ip(client_ip()) >= (int) cfg('max_failed_per_ip')) {
        audit('login_locked_ip', null, $email);
        $error = $lockMsg;
    } elseif (recent_failed_attempts($email) >= (int) cfg('max_failed_logins')) {
        audit('login_locked_email', null, $email);
        $error = $lockMsg;
    } else {
        $st = db()->prepare(
            'SELECT id, password_hash, is_active, must_change_password, temp_password_expires_at, session_version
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
            start_user_session($user);
            db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);
            audit('login_success', (int) $user['id']);
            redirect('dashboard.php');
        }
    }
}

$page_title = 'Sign in';
$bare = true;
require __DIR__ . '/includes/header.php';
?>
<div class="auth-brand">
  <span class="logo" aria-hidden="true">P</span>
  <span><?= e(cfg('app_name')) ?></span>
</div>
<h1>Sign in</h1>
<p class="sub">Use your company email to get IT help and track your requests.</p>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('login.php')) ?>" novalidate data-busy-form>
  <?= csrf_field() ?>
  <label for="email">Company email</label>
  <input id="email" name="email" type="email" autocomplete="username" inputmode="email" maxlength="255"
         placeholder="name@<?= e(cfg('company_domain')) ?>" value="<?= e($email) ?>" required
         <?= $email === '' ? 'autofocus' : '' ?>>

  <label for="password">Password</label>
  <div class="password-field">
    <input id="password" name="password" type="password" autocomplete="current-password" maxlength="128" required
           <?= $email !== '' ? 'autofocus' : '' ?>>
    <button type="button" class="reveal" data-reveal="password" aria-controls="password" aria-pressed="false">Show</button>
  </div>
  <p class="hint caps-warning" id="caps-warning" hidden>Caps Lock is on.</p>

  <button type="submit" class="btn btn-block" data-busy-label="Signing in…">Sign in</button>
</form>
<p class="hint center">Forgot your password? Ask an IT administrator to reset it.</p>
<?php require __DIR__ . '/includes/footer.php'; ?>
