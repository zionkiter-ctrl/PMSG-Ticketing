<?php
// Sends queued email (retries anything that failed while a page was sending it).
// Command line only. Windows Task Scheduler, every minute:
//   C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\send_email.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../lib/mailer.php';

$result = mail_process_queue(50);
echo date('Y-m-d H:i:s') . " sent {$result['sent']}, failed {$result['failed']}\n";
