<?php
declare(strict_types=1);

// Outgoing email: pages add messages to the email_queue table, and the queue is sent
// after the page has reached the browser (redirect_and_send_mail) or by cron/send_email.php.
// A slow or broken mail server therefore never slows down or breaks a page.
//
// Settings: 'mail' in config.php. transport 'file' (default) saves each message as an .eml
// file in <storage_path>/mail/ instead of sending it, for testing before SMTP is set up.

use PHPMailer\PHPMailer\PHPMailer;

const MAIL_MAX_ATTEMPTS = 5;

function mail_cfg(string $key)
{
    $defaults = [
        'transport'  => 'file',             // 'file' or 'smtp'
        'host'       => '',
        'port'       => 587,
        'encryption' => 'tls',              // 'tls' (STARTTLS, port 587), 'ssl' (port 465) or '' (none)
        'username'   => '',
        'password'   => '',
        'from_email' => 'no-reply@' . cfg('company_domain'),
        'from_name'  => (string) cfg('app_name'),
        'timeout'    => 15,                 // seconds per connection attempt
    ];
    $mail = cfg('mail');
    return is_array($mail) && array_key_exists($key, $mail) ? $mail[$key] : $defaults[$key];
}

// Adds a message to the queue. $expiresMinutes: drop it if it could not be sent by then.
function mail_queue(string $toEmail, ?string $toName, string $subject, string $text,
                    ?string $html = null, ?int $expiresMinutes = null): int
{
    $st = db()->prepare(
        'INSERT INTO email_queue (to_email, to_name, subject, body_text, body_html, expires_at)
         VALUES (?, ?, ?, ?, ?, ' . ($expiresMinutes ? 'NOW() + INTERVAL ' . (int) $expiresMinutes . ' MINUTE' : 'NULL') . ')'
    );
    $st->execute([$toEmail, $toName, mb_substr($subject, 0, 255), $text, $html]);
    return (int) db()->lastInsertId();
}

// Sends up to $limit due messages. Returns ['sent' => n, 'failed' => n].
function mail_process_queue(int $limit = 10): array
{
    $pdo = db();
    // Messages that ran out of time are never sent; their text (which may hold a code) is wiped.
    $pdo->exec("UPDATE email_queue SET status = 'failed', last_error = 'Expired before it could be sent',
                       body_text = NULL, body_html = NULL
                WHERE status IN ('pending','sending') AND expires_at IS NOT NULL AND expires_at < NOW()");

    // 'sending' rows whose claim ran out (a crashed run) count as due again.
    $due = $pdo->query(
        "SELECT id FROM email_queue
         WHERE status IN ('pending','sending') AND send_after <= NOW()
         ORDER BY id LIMIT " . max(1, $limit)
    )->fetchAll(PDO::FETCH_COLUMN);

    $result = ['sent' => 0, 'failed' => 0];
    foreach ($due as $id) {
        // Claim the row for 10 minutes, so a second sender running at the same time skips it.
        $claim = $pdo->prepare(
            "UPDATE email_queue SET status = 'sending', attempts = attempts + 1, send_after = NOW() + INTERVAL 10 MINUTE
             WHERE id = ? AND status IN ('pending','sending') AND send_after <= NOW()"
        );
        $claim->execute([$id]);
        if ($claim->rowCount() !== 1) {
            continue;
        }
        $st = $pdo->prepare('SELECT * FROM email_queue WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();

        try {
            mail_deliver($row);
            $pdo->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW(), last_error = NULL,
                                  body_text = NULL, body_html = NULL WHERE id = ?")->execute([$id]);
            $result['sent']++;
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
            error_log('[ticketing] email ' . $id . ' failed: ' . $error);
            $final = (int) $row['attempts'] >= MAIL_MAX_ATTEMPTS;
            $pdo->prepare(
                "UPDATE email_queue
                 SET status = ?, last_error = ?, send_after = NOW() + INTERVAL ? MINUTE,
                     body_text = IF(? = 1, NULL, body_text), body_html = IF(? = 1, NULL, body_html)
                 WHERE id = ?"
            )->execute([$final ? 'failed' : 'pending', $error, 2 * (int) $row['attempts'], (int) $final, (int) $final, $id]);
            $result['failed']++;
        }
    }
    return $result;
}

// Sends one queued row. Throws on failure.
function mail_deliver(array $row): void
{
    require_once __DIR__ . '/../vendor/autoload.php';

    $mail = new PHPMailer(true);
    $mail->CharSet = PHPMailer::CHARSET_UTF8;
    $mail->setFrom((string) mail_cfg('from_email'), (string) mail_cfg('from_name'));
    $mail->addAddress((string) $row['to_email'], (string) ($row['to_name'] ?? ''));
    $mail->Subject = (string) $row['subject'];
    if (!empty($row['body_html'])) {
        $mail->isHTML(true);
        $mail->Body    = (string) $row['body_html'];
        $mail->AltBody = (string) $row['body_text'];
    } else {
        $mail->Body = (string) $row['body_text'];
    }

    if (mail_cfg('transport') === 'smtp') {
        $mail->isSMTP();
        $mail->Host       = (string) mail_cfg('host');
        $mail->Port       = (int) mail_cfg('port');
        $mail->Timeout    = (int) mail_cfg('timeout');
        $enc = (string) mail_cfg('encryption');
        $mail->SMTPSecure = $enc === 'ssl' ? PHPMailer::ENCRYPTION_SMTPS : ($enc === 'tls' ? PHPMailer::ENCRYPTION_STARTTLS : '');
        $mail->SMTPAutoTLS = $enc !== '';
        if ((string) mail_cfg('username') !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = (string) mail_cfg('username');
            $mail->Password = (string) mail_cfg('password');
        }
        $mail->send();
        return;
    }

    // Test mode: write the finished message to <storage_path>/mail/ (outside the web root).
    $dir = rtrim((string) cfg('storage_path'), '\\/') . DIRECTORY_SEPARATOR . 'mail';
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create the mail folder ' . $dir);
    }
    $mail->preSend();
    $file = $dir . DIRECTORY_SEPARATOR . date('Ymd-His') . '-' . (int) $row['id'] . '.eml';
    if (file_put_contents($file, $mail->getSentMIMEMessage()) === false) {
        throw new RuntimeException('Cannot write ' . $file);
    }
}

// ---------- Test mailbox (admin/mailbox.php): reading the saved .eml files ----------

function mailbox_dir(): string
{
    return rtrim((string) cfg('storage_path'), '\\/') . DIRECTORY_SEPARATOR . 'mail';
}

// Newest first: [['id' => file name, 'to' => ..., 'subject' => ..., 'saved' => 'Y-m-d H:i:s'], ...]
function mailbox_list(int $limit = 100): array
{
    $files = glob(mailbox_dir() . DIRECTORY_SEPARATOR . '*.eml') ?: [];
    rsort($files);
    $out = [];
    foreach (array_slice($files, 0, $limit) as $file) {
        $msg = mailbox_parse((string) file_get_contents($file, false, null, 0, 200000));
        $out[] = ['id' => basename($file), 'to' => $msg['to'], 'subject' => $msg['subject'],
                  'saved' => date('Y-m-d H:i:s', (int) filemtime($file))];
    }
    return $out;
}

// One message by file name, or null. The name must look exactly like ours (no paths).
function mailbox_get(string $id): ?array
{
    if (!preg_match('/^\d{8}-\d{6}-\d+\.eml$/', $id)) {
        return null;
    }
    $file = mailbox_dir() . DIRECTORY_SEPARATOR . $id;
    if (!is_file($file)) {
        return null;
    }
    return mailbox_parse((string) file_get_contents($file)) + ['id' => $id, 'saved' => date('Y-m-d H:i:s', (int) filemtime($file))];
}

// ---- New-mail alert for admins (2026-12-02): a count on "Test Mailbox" in the menu and a pop-up when an email
// arrives. Each admin's "seen up to" mark is the newest file name they had when they last opened the mailbox
// (names start with the date and time, so they sort by age). Kept in <storage>/mail/.seen-<user id>.

// The newest saved email's file name, or '' when there is none.
function mailbox_newest(): string
{
    $files = glob(mailbox_dir() . DIRECTORY_SEPARATOR . '*.eml') ?: [];
    return $files ? basename(max($files)) : '';
}

function mailbox_seen_file(int $userId): string
{
    return mailbox_dir() . DIRECTORY_SEPARATOR . '.seen-' . $userId;
}

// Emails saved since this admin last opened the mailbox (at most 99), with the newest one's subject.
// Returns ['count' => n, 'newest' => file name, 'subject' => ...].
function mailbox_unread(int $userId): array
{
    $seen = is_file(mailbox_seen_file($userId)) ? trim((string) file_get_contents(mailbox_seen_file($userId))) : '';
    $files = glob(mailbox_dir() . DIRECTORY_SEPARATOR . '*.eml') ?: [];
    rsort($files);
    $count = 0;
    foreach ($files as $file) {
        if (strcmp(basename($file), $seen) <= 0 || $count >= 99) {
            break;
        }
        $count++;
    }
    $subject = '';
    if ($count > 0) {
        $subject = mailbox_parse((string) file_get_contents($files[0], false, null, 0, 200000))['subject'];
    }
    return ['count' => $count, 'newest' => $files ? basename($files[0]) : '', 'subject' => $subject];
}

// Opening the mailbox: everything saved so far counts as seen for this admin.
function mailbox_mark_seen(int $userId): void
{
    $newest = mailbox_newest();
    if ($newest !== '' && is_dir(mailbox_dir())) {
        @file_put_contents(mailbox_seen_file($userId), $newest, LOCK_EX);
    }
}

function mailbox_clear(): int
{
    $n = 0;
    foreach (glob(mailbox_dir() . DIRECTORY_SEPARATOR . '*.eml') ?: [] as $file) {
        $n += unlink($file) ? 1 : 0;
    }
    return $n;
}

// Minimal MIME reader for the messages PHPMailer writes: headers + the plain-text part.
function mailbox_parse(string $raw): array
{
    [$head, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
    $headers = [];
    foreach (preg_split("/\r?\n(?![ \t])/", $head) as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $headers[strtolower(trim($k))] = trim(preg_replace('/\r?\n[ \t]+/', ' ', $v));
        }
    }
    $decode = static fn(string $s): string => iconv_mime_decode($s, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $s;

    $text = '';
    $type = $headers['content-type'] ?? 'text/plain';
    if (preg_match('/boundary="?([^";]+)"?/i', $type, $m)) {
        foreach (explode('--' . $m[1], $body) as $part) {
            [$ph, $pb] = array_pad(preg_split("/\r?\n\r?\n/", ltrim($part), 2), 2, '');
            if (stripos($ph, 'text/plain') !== false) {
                $text = mailbox_decode_body($pb, $ph);
                break;
            }
        }
    } else {
        $text = mailbox_decode_body($body, 'Content-Transfer-Encoding: ' . ($headers['content-transfer-encoding'] ?? ''));
    }

    return [
        'to'      => $decode($headers['to'] ?? ''),
        'from'    => $decode($headers['from'] ?? ''),
        'subject' => $decode($headers['subject'] ?? '(no subject)'),
        'date'    => $headers['date'] ?? '',
        'text'    => trim($text),
    ];
}

function mailbox_decode_body(string $body, string $partHeaders): string
{
    if (stripos($partHeaders, 'quoted-printable') !== false) {
        return quoted_printable_decode($body);
    }
    if (stripos($partHeaders, 'base64') !== false) {
        return (string) base64_decode(preg_replace('/\s+/', '', $body), false);
    }
    return $body;
}

// Redirects, lets the browser go, then sends the queue in the same PHP request.
// The person never waits for the mail server; cron/send_email.php retries anything that fails.
function redirect_and_send_mail(string $path): never
{
    session_write_close();            // the next page must not wait for this request's session lock
    ignore_user_abort(true);
    set_time_limit(120);
    header('Location: ' . url($path));
    header('Content-Length: 0');
    header('Connection: close');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }
    try {
        mail_process_queue(5);
    } catch (Throwable $e) {
        error_log('[ticketing] mail queue: ' . $e->getMessage());
    }
    exit;
}
