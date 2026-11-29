<?php
// All scheduled work in one script, for ONE Windows Task Scheduler task (every 5 minutes):
//   C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\run.php
// Sends queued email, sends "due soon" / "overdue" notices, closes resolved tickets nobody answered, and
// (once a day) removes old technical data and makes a restore-tested backup (lib/backup.php). Command line only.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../lib/mailer.php';
require_once __DIR__ . '/../lib/maintenance.php';
require_once __DIR__ . '/../lib/backup.php';

$line = static fn(string $s) => print(date('Y-m-d H:i:s') . ' ' . $s . "\n");

$mail = mail_process_queue(50);
$line("email: sent {$mail['sent']}, failed {$mail['failed']}");

$sla = sla_check();
$line("sla: due soon {$sla['at_risk']}, overdue {$sla['breached']}" . (phase4_ready() ? '' : ' (waiting for migration 009)'));

$line('auto-close: ' . auto_close_resolved() . ' closed after ' . auto_close_days() . ' days');

// Clean-up once a day: a marker file in the storage folder remembers the last run.
$marker = rtrim((string) cfg('storage_path'), '\\/') . DIRECTORY_SEPARATOR . 'last_cleanup.txt';
if (!is_file($marker) || filemtime($marker) < time() - 86400) {
    $r = cleanup();
    $parts = [];
    foreach ($r['deleted'] as $what => $n) {
        $parts[] = "{$n} {$what}";
    }
    $line('clean-up: deleted ' . implode(', ', $parts));
    $parts = [];
    foreach ($r['would_delete'] as $what => $n) {
        $parts[] = "{$n} {$what}";
    }
    $line('clean-up: kept until retention is confirmed: ' . implode(', ', $parts));
    @file_put_contents($marker, date('c'));
}

// One backup a day (module 9). Nothing to do most runs; a failed backup notifies the IT Manager/Admin.
$b = backup_scheduled();
if ($b !== '') {
    $line($b);
}

// Messages queued by the jobs above go out in this same run.
$mail = mail_process_queue(50);
if ($mail['sent'] + $mail['failed'] > 0) {
    $line("email: sent {$mail['sent']}, failed {$mail['failed']}");
}
