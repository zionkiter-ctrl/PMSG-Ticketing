<?php
declare(strict_types=1);

// ---------- Output and navigation ----------

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

function base(): string
{
    return rtrim((string) cfg('base_url'), '/');
}

function url(string $path): string
{
    return base() . '/' . ltrim($path, '/');
}

// A CSS / JS file with its last-changed time added (?v=...), so browsers load the new version after an update
// instead of a cached old one (no more Ctrl+F5).
function asset_url(string $path): string
{
    $mtime = @filemtime(__DIR__ . '/../' . ltrim($path, '/'));
    return url($path) . ($mtime ? '?v=' . $mtime : '');
}

// Only ever redirects inside the app: $path is always an app-relative path we chose.
// If this request queued email (ticket notifications), the queue is sent after the browser has gone,
// so the person never waits for the mail server (lib/mailer.php).
function redirect(string $path): never
{
    if (!empty($GLOBALS['mail_queued'])) {
        require_once __DIR__ . '/../lib/mailer.php';
        redirect_and_send_mail($path);
    }
    header('Location: ' . url($path));
    exit;
}

// A "back" address posted by a form, as an app-relative path for redirect(); $fallback if it is not a
// path inside this app (never another site).
function safe_back(string $back, string $fallback): string
{
    $base = base() . '/';
    if (str_starts_with($back, $base) && !str_contains($back, '//') && !str_contains($back, '\\')
        && strlen($back) <= 500) {
        return substr($back, strlen($base));
    }
    return $fallback;
}

// Builds a link to $path with the given query values, dropping empty ones (keeps filters bookmarkable).
function url_with(string $path, array $query): string
{
    $query = array_filter($query, static fn($v): bool => $v !== null && $v !== '' && $v !== 0);
    return url($path) . ($query ? '?' . http_build_query($query) : '');
}

function not_found(): never
{
    http_response_code(404);
    $page_title = 'Not found';
    require __DIR__ . '/header.php';
    echo '<h1>Not found</h1><p class="sub">That page or ticket does not exist, or you do not have access to it.</p>'
       . '<p><a class="btn btn-quiet" href="' . e(url(($u = current_user()) ? home_for($u) : 'login.php')) . '">Back to home</a></p>';
    require __DIR__ . '/footer.php';
    exit;
}

// ---------- Dates (one shared format, see RULES.md §3) ----------

function fmt_datetime(?string $value, string $empty = 'Never'): string
{
    return $value ? date('M j, Y g:i A', (int) strtotime($value)) : $empty;
}

function time_ago(?string $value): string
{
    if (!$value) {
        return '';
    }
    $diff = time() - (int) strtotime($value);
    $future = $diff < 0;
    $s = abs($diff);
    if ($s < 60) {
        return $future ? 'in under a minute' : 'just now';
    }
    foreach ([['day', 86400], ['hour', 3600], ['minute', 60]] as [$unit, $secs]) {
        if ($s >= $secs) {
            $n = intdiv($s, $secs);
            $text = $n . ' ' . $unit . ($n === 1 ? '' : 's');
            return $future ? 'in ' . $text : $text . ' ago';
        }
    }
    return '';
}

// "← Back" above the title of pages you open by clicking into something (ticket, form, help).
// The link goes to $fallback; app.js turns it into "previous page" when that page is part of this app,
// so you land back on the exact list or filter you came from. Needs includes/icons.php (loaded by header.php).
function back_button(string $fallback, string $label = 'Back'): string
{
    return '<a class="back-btn" href="' . e(url($fallback)) . '" data-back>' . icon('arrow-left', 16)
         . '<span>' . e($label) . '</span></a>';
}

// Relative time with the full date on hover, for lists.
function time_tag(?string $value, string $empty = '—'): string
{
    if (!$value) {
        return e($empty);
    }
    return '<time datetime="' . e(date('c', (int) strtotime($value))) . '" title="' . e(fmt_datetime($value)) . '">'
         . e(time_ago($value)) . '</time>';
}

// ---------- Pagination ----------

function page_number(): int
{
    return max(1, (int) ($_GET['page'] ?? 1));
}

// Renders "Previous / Page 2 of 5 / Next". $query keeps the current filters.
function pagination(string $path, array $query, int $page, int $total, int $perPage): string
{
    $pages = (int) ceil($total / max(1, $perPage));
    if ($pages <= 1) {
        return '';
    }
    $html = '<nav class="pagination" aria-label="Pages">';
    $html .= $page > 1
        ? '<a class="btn btn-quiet" href="' . e(url_with($path, $query + ['page' => $page - 1])) . '" rel="prev">← Previous</a>'
        : '<span></span>';
    $html .= '<span class="muted small">Page ' . $page . ' of ' . $pages . '</span>';
    $html .= $page < $pages
        ? '<a class="btn btn-quiet" href="' . e(url_with($path, $query + ['page' => $page + 1])) . '" rel="next">Next →</a>'
        : '<span></span>';
    return $html . '</nav>';
}

// ---------- Requests ----------

// When a POST is bigger than post_max_size, PHP silently empties $_POST and $_FILES.
// Call before csrf_check() on pages with file uploads so the user gets a useful message.
function post_was_too_large(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST' && empty($_POST) && empty($_FILES)
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

function client_ip(): string
{
    // REMOTE_ADDR only. Do not trust X-Forwarded-For unless a known proxy sets it.
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

// ---------- CSRF protection for every form ----------

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_rotate(): void
{
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}

// ---------- CSRF for the password-reset pages (signed-out forms) ----------
// The normal token lives in the session, and signing in or out starts a new session, which breaks any reset
// form already open in another tab. These pages instead use a token kept in its own cookie (HttpOnly,
// SameSite=Strict, so other sites can never send it) and compared with the copy in the form ("double submit").

function reset_csrf_cookie(): string
{
    return (string) cfg('session_name') . '_reset';
}

function reset_csrf_token(): string
{
    static $token = null;
    if ($token !== null) {
        return $token;
    }
    $sent = (string) ($_COOKIE[reset_csrf_cookie()] ?? '');
    $token = preg_match('/^[a-f0-9]{64}$/', $sent) ? $sent : bin2hex(random_bytes(32));
    if ($token !== $sent) {
        $p = session_get_cookie_params();
        setcookie(reset_csrf_cookie(), $token, [
            'expires'  => 0,             // until the browser closes
            'path'     => $p['path'],
            'secure'   => $p['secure'],
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }
    return $token;
}

function reset_csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(reset_csrf_token()) . '">';
}

function reset_csrf_check(): void
{
    $cookie = (string) ($_COOKIE[reset_csrf_cookie()] ?? '');
    $sent   = (string) ($_POST['csrf'] ?? '');
    $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? '');
    $sameOrigin = $origin === '' || $origin === 'null'
        || parse_url($origin, PHP_URL_HOST) === parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
    if ($cookie === '' || !hash_equals($cookie, $sent) || !$sameOrigin) {
        http_response_code(400);
        exit('Your session expired. Go back, refresh the page and try again.');
    }
}

// ---------- One-time messages ----------

// $title is optional: the sign-in page shows it in bold above the message.
function flash_set(string $type, string $message, ?string $title = null): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message, 'title' => $title];
}

function flash_get(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

// ---------- Company email rule ----------

function valid_company_email(string $email): bool
{
    $email = strtolower(trim($email));
    if (strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $suffix = '@' . strtolower((string) cfg('company_domain'));
    return str_ends_with($email, $suffix);
}

// ---------- Passwords ----------

function hash_password(string $password): string
{
    // Argon2id when PHP has it (XAMPP 8.x does), bcrypt otherwise.
    return defined('PASSWORD_ARGON2ID')
        ? password_hash($password, PASSWORD_ARGON2ID)
        : password_hash($password, PASSWORD_DEFAULT);
}

function password_needs_upgrade(string $hash): bool
{
    return defined('PASSWORD_ARGON2ID')
        ? password_needs_rehash($hash, PASSWORD_ARGON2ID)
        : password_needs_rehash($hash, PASSWORD_DEFAULT);
}

function random_password(int $length = 14): string
{
    // No look-alike characters (0/O, 1/l/I) so it is easy to read out.
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
    $out = '';
    for ($i = 0; $i < $length; $i++) {
        $out .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $out;
}

// Length first (NIST 800-63B): no forced symbols, but block the obvious.
function password_problem(string $password, string $email = ''): ?string
{
    $min = (int) cfg('min_password_len');
    $len = mb_strlen($password, 'UTF-8');
    if ($len < $min) {
        return "Password must be at least {$min} characters.";
    }
    if ($len > 128) {
        return 'Password must be 128 characters or fewer.';
    }
    if (!defined('PASSWORD_ARGON2ID') && strlen($password) > 72) {
        return 'Password must be 72 bytes or fewer.';   // bcrypt ignores anything past 72 bytes
    }
    $lower = strtolower($password);
    if (count(array_unique(str_split($lower))) < 4) {
        return 'Password is too repetitive. Use a mix of words or characters.';
    }
    $local = strtolower(strstr($email, '@', true) ?: '');
    if ($local !== '' && strlen($local) >= 3 && str_contains($lower, $local)) {
        return 'Password must not contain your email name.';
    }
    $company = strtolower(strtok((string) cfg('company_domain'), '.') ?: '');
    $common = ['password', 'qwerty', '123456', '12345678', 'letmein', 'welcome', 'admin',
               'iloveyou', 'abc123', 'changeme', 'ticketing', 'pmsg'];
    if ($company !== '') {
        $common[] = $company;
    }
    foreach ($common as $word) {
        if (str_contains($lower, $word) && strlen($lower) - strlen($word) < 6) {
            return 'Password is too easy to guess. Try a short phrase of unrelated words.';
        }
    }
    return null;
}

// ---------- Audit trail ----------

function audit(string $action, ?int $targetUserId = null, ?string $details = null, ?int $actorId = null): void
{
    if ($actorId === null && !empty($_SESSION['user_id'])) {
        $actorId = (int) $_SESSION['user_id'];
    }
    try {
        db()->prepare(
            'INSERT INTO audit_log (actor_id, action, target_user_id, details, ip_address) VALUES (?, ?, ?, ?, ?)'
        )->execute([$actorId, $action, $targetUserId, $details !== null ? mb_substr($details, 0, 500) : null, client_ip()]);
    } catch (Throwable $e) {
        // Auditing must never break the action itself.
        error_log('[ticketing] audit failed: ' . $e->getMessage());
    }
}

// ---------- Session lifecycle ----------

function start_user_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION = [];
    $_SESSION['user_id']         = (int) $user['id'];
    $_SESSION['session_version'] = (int) $user['session_version'];
    $_SESSION['signed_in_at']    = time();
    $_SESSION['last_seen_at']    = time();
    csrf_rotate();
}

function logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'  => time() - 3600,
            'path'     => $p['path'],
            'domain'   => $p['domain'] ?? '',
            'secure'   => $p['secure'],
            'httponly' => $p['httponly'],
            'samesite' => $p['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
}

// Signs out, then starts a clean session just to carry a message to the login page.
function end_session_with_message(string $message, string $type = 'info', ?string $title = null): void
{
    logout_session();
    session_start();
    session_regenerate_id(true);
    flash_set($type, $message, $title);
}

// Re-reads the user from the database on every request, so a deactivated
// account, a changed role or a password reset takes effect immediately.
function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $now = time();
    if ($now - (int) ($_SESSION['last_seen_at'] ?? 0) > (int) cfg('session_idle_minutes') * 60) {
        end_session_with_message('You were signed out after a period of inactivity.', 'info', 'Session ended');
        return null;
    }
    if ($now - (int) ($_SESSION['signed_in_at'] ?? 0) > (int) cfg('session_max_hours') * 3600) {
        end_session_with_message('Your session has ended. Please sign in again.', 'info', 'Session ended');
        return null;
    }

    $st = db()->prepare(
        'SELECT u.id, u.full_name, u.email, u.role, u.support_group, u.department_id, d.code AS department_code,
                u.is_active, u.must_change_password, u.session_version
         FROM users u LEFT JOIN departments d ON d.id = u.department_id
         WHERE u.id = ?'
    );
    $st->execute([$_SESSION['user_id']]);
    $row = $st->fetch();

    if (!$row || (int) $row['is_active'] !== 1) {
        end_session_with_message('Your account is not active. Please contact your administrator.', 'error', 'Account not active');
        return null;
    }
    if ((int) $row['session_version'] !== (int) ($_SESSION['session_version'] ?? -1)) {
        end_session_with_message('Your password was changed, so you were signed out. Please sign in again.', 'info', 'Signed out');
        return null;
    }

    // A background check (the ticket chat's live poll) is not activity: it must not keep an idle person signed in.
    if (!defined('PASSIVE_REQUEST')) {
        $_SESSION['last_seen_at'] = $now;
    }
    $user = $row;
    return $user;
}

// ---------- Where each role lands, and which colours they see ----------

// The role comes from the account (set by an admin), never from the sign-in form.
// Agents land on the queue, which already shows only their own team's tickets (ITG or CCG), unless
// Roles & permissions took the queue away from them.
function home_for(array $user): string
{
    return match ($user['role']) {
        'agent' => user_can($user, 'tickets.view') ? 'tickets/queue.php' : 'dashboard.php',
        default => 'dashboard.php',   // employee dashboard, or the IT Manager / admin view of it
    };
}

// ---------- Light / dark choice (profile menu) ----------
// Saved per browser in a plain preference cookie (no personal data) so the server can set
// <html data-theme> before the page is drawn: no flash of the wrong theme, no inline script needed.
// 'system' = never switched yet: follow the device setting (no cookie).
const THEME_CHOICES = ['light' => 'Light', 'dark' => 'Dark', 'system' => 'System'];
const THEME_COOKIE  = 'pmsg_theme';

function theme_choice(): string
{
    $v = (string) ($_COOKIE[THEME_COOKIE] ?? '');
    return isset(THEME_CHOICES[$v]) ? $v : 'system';
}

function save_theme_choice(string $choice): void
{
    if ($choice !== 'light' && $choice !== 'dark') {
        return;   // only the two switch positions are saved
    }
    $p = session_get_cookie_params();
    setcookie(THEME_COOKIE, $choice, [
        'expires'  => time() + 365 * 86400,
        'path'     => $p['path'],
        'secure'   => $p['secure'],
        'httponly' => false,   // app.js changes it instantly when the person switches
        'samesite' => 'Lax',
    ]);
}

// Colour themes (assets/style.css, [data-dept]): the 4 departments / support teams, and ADM for IT Manager/Admin.
const DEPARTMENT_THEMES = ['ITG', 'CCG', 'TSG', 'IMS', 'ADM'];

// Employees see their department's colours, agents their team's (ITG blue, CCG teal, TSG purple, IMS orange),
// IT Manager/Admin dark navy.
function theme_code(?array $user): ?string
{
    if (!$user) {
        return null;
    }
    $code = match ($user['role']) {
        'employee' => $user['department_code'] ?? null,
        'agent'    => $user['support_group'] ?? null,
        'admin', 'it_manager' => 'ADM',
        default    => null,
    };
    return in_array($code, DEPARTMENT_THEMES, true) ? $code : null;
}

// "ITG – Information Technology Group", or just "CCG" while only the code is known.
function department_label(?string $code, string $name): string
{
    return ($code === null || $code === $name) ? $name : "{$code} – {$name}";
}

// Any "Forgot password?" code already emailed stops working once the password changes another way
// (admin reset, Change password).
function cancel_reset_codes(int $userId): void
{
    db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$userId]);
}

// ---------- Email test mode ----------
// Until SMTP is set up ('mail' => ['transport' => 'smtp'] in config.php), emails are saved as files
// and admins read them on admin/mailbox.php. See lib/mailer.php.
function mail_test_mode(): bool
{
    $mail = cfg('mail');
    return !is_array($mail) || ($mail['transport'] ?? 'file') !== 'smtp';
}

// ---------- "Remember me" on the sign-in page: remembers the email address only ----------
// No password, token or session is stored, so the cookie cannot sign anyone in.

const REMEMBER_EMAIL_DAYS = 90;

function remember_cookie_name(): string
{
    return (string) cfg('session_name') . '_email';
}

function remembered_email(): string
{
    $email = strtolower(trim((string) ($_COOKIE[remember_cookie_name()] ?? '')));
    return valid_company_email($email) ? $email : '';
}

function remember_email(?string $email): void
{
    $p = session_get_cookie_params();
    setcookie(remember_cookie_name(), $email ?? '', [
        'expires'  => $email === null ? time() - 3600 : time() + REMEMBER_EMAIL_DAYS * 86400,
        'path'     => $p['path'],
        'secure'   => $p['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function require_login(bool $allowPasswordChange = false): array
{
    $user = current_user();
    if (!$user) {
        redirect('login.php');
    }
    if ((int) $user['must_change_password'] === 1 && !$allowPasswordChange) {
        redirect('change_password.php');
    }
    return $user;
}

function require_role(array $roles): array
{
    $user = require_login();
    if (!in_array($user['role'], $roles, true)) {
        audit('access_denied', null, (string) ($_SERVER['REQUEST_URI'] ?? ''));
        http_response_code(403);
        exit('You do not have permission to open this page.');
    }
    return $user;
}

// ---------- Failed-login throttling (per email AND per IP) ----------

function recent_failed_attempts(string $email): int
{
    $minutes = (int) cfg('lockout_minutes');
    $st = db()->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND attempted_at > (NOW() - INTERVAL {$minutes} MINUTE)"
    );
    $st->execute([$email]);
    return (int) $st->fetchColumn();
}

function recent_failed_from_ip(string $ip): int
{
    $minutes = (int) cfg('lockout_minutes');
    $st = db()->prepare(
        "SELECT COUNT(*) FROM login_attempts
         WHERE ip_address = ? AND attempted_at > (NOW() - INTERVAL {$minutes} MINUTE)"
    );
    $st->execute([$ip]);
    return (int) $st->fetchColumn();
}

function record_failed_attempt(string $email): void
{
    $st = db()->prepare('INSERT INTO login_attempts (email, ip_address) VALUES (?, ?)');
    $st->execute([substr($email, 0, 255), client_ip()]);
}

function clear_failed_attempts(string $email): void
{
    $st = db()->prepare('DELETE FROM login_attempts WHERE email = ?');
    $st->execute([$email]);
    // Tidy up old rows from anyone.
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
}
