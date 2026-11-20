<?php
declare(strict_types=1);

// Self-service password reset with a 6-digit code emailed to the account's work email.
//
// Rules (RULES.md §4):
//  - The same answer whether or not an email has an account (no account discovery).
//  - Only a hash of the code is stored; the queued email text is wiped once sent.
//  - A code works once, for reset_code_minutes, and dies after reset_code_attempts wrong tries.
//    Asking for a new code cancels the old one.
//  - Requests are limited per email and per IP address, per hour.
//  - A successful reset signs the account out everywhere and clears any temporary password.

require_once __DIR__ . '/mailer.php';

function reset_setting(string $key): int
{
    $defaults = [
        'reset_code_minutes'    => 15,
        'reset_code_attempts'   => 5,
        'reset_max_per_email'   => 3,    // codes per email per hour
        'reset_max_per_ip'      => 10,   // codes per IP address per hour
    ];
    $value = cfg($key);
    return $value === null ? $defaults[$key] : (int) $value;
}

function reset_too_many(string $email): bool
{
    $st = db()->prepare('SELECT COUNT(*) FROM password_resets WHERE email = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([$email]);
    if ((int) $st->fetchColumn() >= reset_setting('reset_max_per_email')) {
        return true;
    }
    $st = db()->prepare('SELECT COUNT(*) FROM password_resets WHERE ip_address = ? AND created_at > NOW() - INTERVAL 1 HOUR');
    $st->execute([client_ip()]);
    return (int) $st->fetchColumn() >= reset_setting('reset_max_per_ip');
}

// Records the request and, when the email belongs to an active account, queues the code.
// Callers show the same message either way.
function reset_request(string $email): void
{
    $st = db()->prepare('SELECT id, full_name, is_active FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $hash = hash_password($code);   // done for every request, so timing is the same with or without an account

    if (!$user || (int) $user['is_active'] !== 1) {
        db()->prepare('INSERT INTO password_resets (user_id, email, ip_address) VALUES (NULL, ?, ?)')
            ->execute([$email, client_ip()]);
        audit($user ? 'password_reset_inactive' : 'password_reset_unknown', $user ? (int) $user['id'] : null, $email);
        return;
    }

    $minutes = reset_setting('reset_code_minutes');
    $pdo = db();
    $pdo->beginTransaction();
    // Only the newest code works.
    $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')
        ->execute([$user['id']]);
    $pdo->prepare(
        'INSERT INTO password_resets (user_id, email, code_hash, ip_address, expires_at)
         VALUES (?, ?, ?, ?, NOW() + INTERVAL ' . $minutes . ' MINUTE)'
    )->execute([$user['id'], $email, $hash, client_ip()]);
    [$text, $html] = reset_email_body((string) $user['full_name'], $code, $minutes);
    mail_queue($email, (string) $user['full_name'], 'Your ' . cfg('app_name') . ' password reset code',
               $text, $html, $minutes);
    $pdo->commit();

    audit('password_reset_requested', (int) $user['id'], null, (int) $user['id']);
}

function reset_email_body(string $name, string $code, int $minutes): array
{
    $app    = (string) cfg('app_name');
    $spaced = substr($code, 0, 3) . ' ' . substr($code, 3);
    $first  = trim((string) strtok($name, ' ')) ?: 'there';

    $text = "Hello {$first},\n\n"
          . "Use this code to reset your {$app} password:\n\n"
          . "    {$spaced}\n\n"
          . "It works for {$minutes} minutes and can be used once.\n\n"
          . "If you did not ask for this, you can ignore this email. Your password has not changed.\n"
          . "Never share this code. No one from the company will ever ask you for it.\n\n"
          . "{$app}";

    $h = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $html = '<!doctype html><html><body style="margin:0;padding:24px;background:#eef3f8;font-family:Arial,Helvetica,sans-serif;color:#1f2d3d">'
          . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
          . '<table role="presentation" width="480" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border-radius:12px;overflow:hidden">'
          . '<tr><td style="background:#1769aa;color:#ffffff;padding:18px 28px;font-size:15px;font-weight:bold">' . $h($app) . '</td></tr>'
          . '<tr><td style="padding:28px">'
          . '<p style="margin:0 0 14px;font-size:15px">Hello ' . $h($first) . ',</p>'
          . '<p style="margin:0 0 18px;font-size:15px">Use this code to reset your ' . $h($app) . ' password:</p>'
          . '<p style="margin:0 0 18px;padding:16px;text-align:center;background:#eaf3fb;border-radius:8px;'
          . 'font-family:Consolas,Menlo,monospace;font-size:32px;font-weight:bold;letter-spacing:6px;color:#0e568f">'
          . $h($spaced) . '</p>'
          . '<p style="margin:0 0 14px;font-size:14px">It works for ' . $minutes . ' minutes and can be used once.</p>'
          . '<p style="margin:0;font-size:13px;color:#5b6b7c">If you did not ask for this, you can ignore this email. '
          . 'Your password has not changed. Never share this code. No one from the company will ever ask you for it.</p>'
          . '</td></tr></table></td></tr></table></body></html>';

    return [$text, $html];
}

// Checks a typed code against the newest code for this email. Returns the reset row on success
// (and uses up the code), or null. Every wrong try counts toward reset_code_attempts.
function reset_check_code(string $email, string $code): ?array
{
    $st = db()->prepare(
        'SELECT r.id, r.user_id, r.code_hash, r.attempts
         FROM password_resets r JOIN users u ON u.id = r.user_id
         WHERE r.email = ? AND r.used_at IS NULL AND r.code_hash IS NOT NULL
           AND r.expires_at > NOW() AND u.is_active = 1
         ORDER BY r.id DESC LIMIT 1'
    );
    $st->execute([$email]);
    $row = $st->fetch();

    if (!$row || (int) $row['attempts'] >= reset_setting('reset_code_attempts')) {
        // A real check against a throwaway hash, so the answer takes the same time.
        password_verify($code, '$argon2id$v=19$m=65536,t=4,p=1$UG1WWU9QVzNxTVBMemd3aQ$8QXP9J4rjK9CrqrVURMT4/6z7xrGzVHlISdQQLzAuFg');
        audit('password_reset_code_failed', $row ? (int) $row['user_id'] : null, $email);
        return null;
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, (string) $row['code_hash'])) {
        db()->prepare('UPDATE password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([$row['id']]);
        audit('password_reset_code_failed', (int) $row['user_id'], 'try ' . ((int) $row['attempts'] + 1));
        return null;
    }

    // One use only: whoever gets here first wins.
    $use = db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = ? AND used_at IS NULL');
    $use->execute([$row['id']]);
    if ($use->rowCount() !== 1) {
        return null;
    }
    audit('password_reset_code_ok', (int) $row['user_id'], null, (int) $row['user_id']);
    return $row;
}

// The "Create a new password" form: email + code + new password + confirm, all on one page.
// Returns field => message errors; an empty array means the password was changed.
// Required fields and the password rules are checked first, so a typo in the password
// never uses up one of the wrong-code tries.
function reset_complete(string $email, string $code, string $new, string $confirm): array
{
    $errors = [];
    if ($email === '') {
        $errors['email'] = 'Work email is required.';
    } elseif (!valid_company_email($email)) {
        $errors['email'] = 'Please use your @' . cfg('company_domain') . ' email.';
    }
    if ($code === '') {
        $errors['code'] = '6-digit reset code is required.';
    } elseif (!preg_match('/^\d{6}$/', $code)) {
        $errors['code'] = 'Enter the 6 digits from the email.';
    }
    if ($new === '') {
        $errors['new'] = 'New password is required.';
    } elseif ($problem = password_problem($new, $email)) {
        $errors['new'] = $problem;
    }
    if ($confirm === '') {
        $errors['confirm'] = 'Confirm new password is required.';
    } elseif (!isset($errors['new']) && $new !== $confirm) {
        $errors['confirm'] = 'The passwords do not match.';
    }
    if ($errors) {
        return $errors;
    }

    $row = reset_check_code($email, $code);
    if (!$row) {
        return ['code' => 'That code is not correct or has expired. Check the newest email, or resend the code.'];
    }
    $problem = reset_set_password((int) $row['user_id'], $new, $confirm);
    return $problem === null ? [] : ['form' => $problem];
}

// Sets the new password for the user whose code was accepted. Returns an error message or null.
function reset_set_password(int $userId, string $new, string $confirm): ?string
{
    $st = db()->prepare('SELECT id, email, is_active FROM users WHERE id = ?');
    $st->execute([$userId]);
    $user = $st->fetch();
    if (!$user || (int) $user['is_active'] !== 1) {
        return 'This account is not active. Please contact your administrator.';
    }
    if ($new !== $confirm) {
        return 'The new passwords do not match.';
    }
    if ($problem = password_problem($new, (string) $user['email'])) {
        return $problem;
    }

    // Bumping session_version signs this account out on every device.
    db()->prepare(
        'UPDATE users SET password_hash = ?, must_change_password = 0, temp_password_expires_at = NULL,
                          password_changed_at = NOW(), session_version = session_version + 1
         WHERE id = ?'
    )->execute([hash_password($new), $userId]);
    cancel_reset_codes($userId);
    clear_failed_attempts((string) $user['email']);
    audit('password_reset_done', $userId, null, $userId);
    return null;
}
