<?php
// Restores a backup made by the Backups page or the daily job (lib/backup.php). COMMAND LINE ONLY, on the server:
//
//   C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\restore.php                 list the backups
//   C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\restore.php pmsg-20261129-210000
//
// What it does, after you type RESTORE to confirm:
//   1. makes a fresh backup of how things are NOW ("before-restore"), so the restore itself can be undone;
//   2. loads that backup's database copy into the live database: every table is replaced by the copy, and tables
//      the backup does not have (added later, e.g. by a newer migration) are removed;
//   3. puts back every uploaded file the backup lists (files added later are left alone);
//   4. signs everyone out (they sign in again; passwords are as they were in the backup).
// Only backups that passed their restore test are offered.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../lib/backup.php';

$say = static fn(string $s) => print($s . "\n");
$list = backup_list();
$name = (string) ($argv[1] ?? '');

if ($name === '') {
    $say('Backups in ' . backup_root() . ' (newest first):');
    foreach ($list as $b) {
        $m = $b['manifest'];
        $say(sprintf('  %s  %-14s %s', $b['name'], (string) ($m['kind'] ?? '?'), is_array($m) ? backup_summary($m) : 'manifest unreadable'));
    }
    if (!$list) {
        $say('  (none)');
    }
    $say('');
    $say('To restore one: php cron/restore.php <name>');
    exit(0);
}

$b = null;
foreach ($list as $x) {
    if ($x['name'] === $name) {
        $b = $x;
    }
}
if ($b === null) {
    $say("No backup called {$name}. Run without a name to see the list.");
    exit(1);
}
if (!backup_is_good($b)) {
    $say("{$name} did not pass its restore test, so it is not offered. Choose another backup.");
    exit(1);
}
$m = $b['manifest'];
$say("Backup {$name}, made " . $m['created_at'] . ': ' . backup_summary($m));
$say('Database: ' . cfg('db')['name'] . '   Uploads folder: ' . cfg('storage_path'));
$say('');
$say('Everything in the database will be replaced by this copy. Anything done after ' . $m['created_at'] . ' is lost');
$say('(a backup of the current state is made first, so this can be undone).');
echo 'Type RESTORE to continue, anything else to stop: ';
$answer = trim((string) fgets(STDIN));
if ($answer !== 'RESTORE') {
    $say('Stopped. Nothing was changed.');
    exit(1);
}

$say('1/4 Backing up the current state first...');
$safety = backup_run(null, 'before-restore');
if (!$safety['ok']) {
    $say('    Stopped: the safety backup did not work (' . $safety['message'] . '). Nothing was changed.');
    exit(1);
}
$say('    ' . $safety['name'] . ' made (' . $safety['message'] . ').');

$say('2/4 Loading the database copy...');
$inBackup = array_keys((array) ($m['check']['tables'] ?? []));
$live = db()->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")
            ->fetchAll(PDO::FETCH_COLUMN);
$extra = array_values(array_filter(array_diff($live, $inBackup), fn($t) => preg_match('/^[A-Za-z0-9_]+$/', (string) $t)));
if ($inBackup && $extra) {
    db()->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($extra as $t) {
        db()->exec("DROP TABLE `{$t}`");
    }
    db()->exec('SET FOREIGN_KEY_CHECKS = 1');
    $say('    Removed tables the backup does not have: ' . implode(', ', $extra) . '.');
}
$err = backup_load_dump($b['dir'] . DIRECTORY_SEPARATOR . 'database.sql.gz', (string) cfg('db')['name'], $b['dir']);
if ($err !== '') {
    $say('    FAILED: ' . $err);
    $say('    To go back to how things were: php cron/restore.php ' . $safety['name']);
    exit(1);
}

$say('3/4 Putting back the uploaded files...');
$dst = rtrim((string) cfg('storage_path'), '\\/');
$put = 0;
$failed = 0;
foreach ((array) ($m['files']['list'] ?? []) as $rel => [$size, $sha]) {
    $from = backup_file_path((string) $sha);
    $to = $dst . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, (string) $rel);
    if (str_contains((string) $rel, '..')) {
        continue;
    }
    if (is_file($to) && filesize($to) === (int) $size && sha1_file($to) === $sha) {
        continue;
    }
    if (!is_file($from) || sha1_file($from) !== $sha   // the kept copy must be exactly the backed-up file
        || (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0700, true)) || !@copy($from, $to)) {
        $failed++;
        continue;
    }
    $put++;
}
$say("    {$put} file(s) put back" . ($failed ? ", {$failed} could not be copied" : '') . '.');

$say('4/4 Signing everyone out...');
db()->exec('UPDATE users SET session_version = session_version + 1');
audit('backup_restored', null, "Restored {$name} (made {$m['created_at']}); safety backup {$safety['name']}"
    . ($failed ? "; {$failed} file(s) not copied" : ''));

$say('');
$say("Done. The system is back to {$m['created_at']}. Everyone signs in again.");
$say('If this was a mistake: php cron/restore.php ' . $safety['name']);
exit($failed ? 1 : 0);
