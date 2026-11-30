<?php
// One-time setup: creates the first admin account.
// It refuses to do anything once any account exists, but delete this file after use anyway.
require __DIR__ . '/includes/bootstrap.php';

$hasUsers = (int) db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
if ($hasUsers) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');   // a one-line notice, not a page
    exit('Setup has already been completed. Delete setup.php from the server.');
}

$error = '';
$form  = ['full_name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $form['full_name'] = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['full_name'] ?? '')));
    $form['email']     = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm'] ?? '');

    if ($form['full_name'] === '' || mb_strlen($form['full_name']) > 120) {
        $error = 'Enter your full name (up to 120 characters).';
    } elseif (!valid_company_email($form['email'])) {
        $error = 'Use an email ending in @' . cfg('company_domain') . '.';
    } elseif ($password !== $confirm) {
        $error = 'The passwords do not match.';
    } elseif ($problem = password_problem($password, $form['email'])) {
        $error = $problem;
    } else {
        // Re-check inside a transaction so two browsers cannot both create an admin.
        $pdo = db();
        $pdo->beginTransaction();
        if ((int) $pdo->query('SELECT COUNT(*) FROM users FOR UPDATE')->fetchColumn() > 0) {
            $pdo->rollBack();
            exit('Setup has already been completed. Delete setup.php from the server.');
        }
        $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, role, password_changed_at)
             VALUES (?, ?, ?, 'admin', NOW())"
        )->execute([$form['full_name'], $form['email'], hash_password($password)]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        audit('setup_admin_created', $id, $form['email'], $id);
        flash_set('ok', 'Admin account created. Sign in, then delete setup.php from the server.');
        redirect('login.php');
    }
}

$page_title = 'First-time setup';
$bare = true;
require __DIR__ . '/includes/header.php';
?>
<div class="auth-brand">
  <span class="logo" aria-hidden="true">P</span>
  <span><?= e(cfg('app_name')) ?></span>
</div>
<h1>Create the first admin</h1>
<p class="sub">This page works only while there are no accounts. Delete <code>setup.php</code> when you are done.</p>

<?php if ($error): ?>
  <div class="notice notice-error" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('setup.php')) ?>" data-busy-form>
  <?= csrf_field() ?>
  <label for="full_name">Full name</label>
  <input id="full_name" name="full_name" type="text" maxlength="120" value="<?= e($form['full_name']) ?>" required autofocus>

  <label for="email">Company email</label>
  <input id="email" name="email" type="email" maxlength="255" autocomplete="username"
         placeholder="name@<?= e(cfg('company_domain')) ?>" value="<?= e($form['email']) ?>" required>

  <label for="new">Password</label>
  <div class="password-field">
    <input id="new" name="password" type="password" autocomplete="new-password" maxlength="128" required
           minlength="<?= (int) cfg('min_password_len') ?>" data-strength>
    <button type="button" class="reveal" data-reveal="new" aria-controls="new" aria-pressed="false">Show</button>
  </div>
  <div class="meter" aria-hidden="true"><span id="meter-bar"></span></div>
  <p class="hint">At least <?= (int) cfg('min_password_len') ?> characters.</p>

  <label for="confirm">Confirm password</label>
  <input id="confirm" name="confirm" type="password" autocomplete="new-password" maxlength="128" required data-match="new">
  <p class="hint" id="match-hint" hidden>The passwords do not match yet.</p>

  <button type="submit" class="btn btn-block" data-busy-label="Creating…">Create admin account</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
