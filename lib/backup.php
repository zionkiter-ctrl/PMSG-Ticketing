<?php
declare(strict_types=1);

// Module 9 (2026-11-29): backups with a restore test. Plain functions, no HTML. No database table: each backup is
// a folder with its own manifest.json.
//
// Where: 'backup_path' in config.php, default next to the uploads folder (C:\xampp\ticketing-backups), outside the
// web root. Layout:
//   pmsg-YYYYMMDD-HHMMSS/database.sql.gz   the whole database (mysqldump, one consistent snapshot)
//   pmsg-YYYYMMDD-HHMMSS/manifest.json     when, who, sizes, every uploaded file (size + SHA-1), restore-test result
//   files/ab/abcdef...                     the uploaded files, stored once by their SHA-1 fingerprint: a file that
//                                          is in several backups is copied once, and a file that is later changed
//                                          keeps its old version for the older backups
//
// Every backup is restore-tested straight away: the dump is loaded into a temporary database
// (<name>_restorecheck, dropped again), every table must come back, and every listed file must be in files/ with
// the same fingerprint. The newest 'backup_keep' backups are kept (default 30); files no kept backup needs are
// removed from files/. The backup folder must not be inside the website folder (checked).
//
// A real restore is a command-line job on the server (cron/restore.php), never a web page.

const BACKUP_PREFIX = 'pmsg-';
const BACKUP_STALE_HOURS = 48;      // the dashboard warns when the newest good backup is older than this
const BACKUP_RETRY_HOURS = 6;       // after a failed scheduled backup, try again after this long

function backup_root(): string
{
    $p = (string) (cfg('backup_path') ?? '');
    if ($p === '') {
        $p = dirname(rtrim((string) cfg('storage_path'), '\\/')) . DIRECTORY_SEPARATOR . 'ticketing-backups';
    }
    return rtrim($p, '\\/');
}

// '' when the backup folder is safe, else why not: it must never be where the web server can hand it out.
function backup_root_problem(): string
{
    $root = backup_root();
    $real = realpath($root) ?: realpath(dirname($root)) . DIRECTORY_SEPARATOR . basename($root);
    $inside = static fn(string $dir): bool => $dir !== '' && stripos($real . DIRECTORY_SEPARATOR, rtrim($dir, '\\/') . DIRECTORY_SEPARATOR) === 0;
    $docRoot = (string) ($_SERVER['DOCUMENT_ROOT'] ?? '');   // empty on the command line (realpath('') would be the current folder)
    if ($inside((string) realpath(dirname(__DIR__))) || ($docRoot !== '' && $inside((string) realpath($docRoot)))) {
        return "The backup folder {$root} is inside the website folder, where it could be downloaded. Set 'backup_path' in config.php to a folder outside it.";
    }
    return '';
}

// Where an uploaded file with this SHA-1 is kept in the backup.
function backup_file_path(string $sha): string
{
    return backup_root() . DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR . substr($sha, 0, 2) . DIRECTORY_SEPARATOR . $sha;
}

// Remembers when the scheduled job last tried, in the uploads folder (which always exists), so a missing backup
// drive does not mean a new failure notice every five minutes.
function backup_attempt_marker(): string
{
    return rtrim((string) cfg('storage_path'), '\\/') . DIRECTORY_SEPARATOR . 'last_backup_attempt.txt';
}

function backup_keep(): int
{
    return max(3, min(365, (int) (cfg('backup_keep') ?? 30)));
}

// mysqldump / mysql programs (XAMPP: C:\xampp\mysql\bin, found from PHP's own folder).
function backup_tool(string $name): string
{
    $bin = (string) (cfg('mysql_bin') ?? '');
    if ($bin === '') {
        $bin = dirname(PHP_BINARY, 2) . DIRECTORY_SEPARATOR . 'mysql' . DIRECTORY_SEPARATOR . 'bin';
        if (!is_dir($bin)) {
            $bin = 'C:\\xampp\\mysql\\bin';
        }
    }
    return rtrim($bin, '\\/') . DIRECTORY_SEPARATOR . $name . (PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
}

// The database login for mysqldump / mysql, in a temporary option file (never on the command line, where other
// programs on the server could read it). Returns the file path; the caller deletes it.
function backup_login_file(string $dir): string
{
    $db = (array) cfg('db');
    $file = $dir . DIRECTORY_SEPARATOR . '.login-' . bin2hex(random_bytes(6)) . '.cnf';
    $q = static fn($v): string => '"' . addcslashes((string) $v, "\\\"") . '"';
    file_put_contents($file, "[client]\nuser={$q($db['user'] ?? 'root')}\npassword={$q($db['pass'] ?? '')}\n"
        . "host={$q($db['host'] ?? '127.0.0.1')}\nport=" . (int) ($db['port'] ?? 3306) . "\n");
    @chmod($file, 0600);
    return $file;
}

// ---------- Listing ----------

// Every backup, newest first: ['name', 'dir', 'manifest' (array or null when unreadable)].
function backup_list(): array
{
    $root = backup_root();
    $out = [];
    foreach (is_dir($root) ? (scandir($root) ?: []) : [] as $name) {
        if (!preg_match('/^' . BACKUP_PREFIX . '\d{8}-\d{6}$/', $name) || !is_dir($root . DIRECTORY_SEPARATOR . $name)) {
            continue;
        }
        $m = @file_get_contents($root . DIRECTORY_SEPARATOR . $name . DIRECTORY_SEPARATOR . 'manifest.json');
        $out[] = ['name' => $name, 'dir' => $root . DIRECTORY_SEPARATOR . $name, 'manifest' => $m ? json_decode($m, true) : null];
    }
    usort($out, fn($a, $b) => strcmp($b['name'], $a['name']));
    return $out;
}

function backup_is_good(array $b): bool
{
    return is_array($b['manifest']) && ($b['manifest']['check']['ok'] ?? false) === true;
}

// The newest backup that passed its restore test, or null.
function backup_last_good(): ?array
{
    foreach (backup_list() as $b) {
        if (backup_is_good($b)) {
            return $b;
        }
    }
    return null;
}

// True when there is no good backup from the last BACKUP_STALE_HOURS (for the dashboard warning).
function backup_stale(?array $b = null): bool   // pass backup_last_good() when you already have it
{
    $b ??= backup_last_good();
    return $b === null || strtotime((string) $b['manifest']['created_at']) < time() - BACKUP_STALE_HOURS * 3600;
}

// ---------- Making a backup ----------

// Makes a backup, restore-tests it and removes old ones. $kind: 'manual', 'scheduled' or 'before-restore'.
// Returns ['ok' => bool, 'name' => folder or null, 'message' => plain words].
function backup_run(?array $actor, string $kind): array
{
    @set_time_limit(900);
    $root = backup_root();
    $problem = backup_root_problem();
    if ($problem !== '') {
        return backup_failed($actor, $kind, null, $problem);
    }
    if (!is_dir($root) && !@mkdir($root, 0700, true)) {
        return backup_failed($actor, $kind, null, "The backup folder {$root} could not be created (is the drive there?).");
    }
    if (!is_file($root . DIRECTORY_SEPARATOR . '.htaccess')) {   // defence in depth if the folder is ever moved
        @file_put_contents($root . DIRECTORY_SEPARATOR . '.htaccess', "Require all denied\n");
    }
    $lock = @fopen($root . DIRECTORY_SEPARATOR . '.lock', 'c');
    if (!$lock) {
        return backup_failed($actor, $kind, null, "The backup folder {$root} cannot be written to.");
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return ['ok' => false, 'name' => null, 'message' => 'A backup is already running. Try again in a few minutes.'];
    }
    try {
        $name = BACKUP_PREFIX . date('Ymd-His');
        $dir = $root . DIRECTORY_SEPARATOR . $name;
        if (is_dir($dir)) {   // one was made this very second: take the next second's name
            sleep(1);
            $name = BACKUP_PREFIX . date('Ymd-His');
            $dir = $root . DIRECTORY_SEPARATOR . $name;
        }
        mkdir($dir, 0700);
        $manifest = ['version' => 1, 'created_at' => date('Y-m-d H:i:s'), 'kind' => $kind,
                     'by' => $actor ? ['id' => (int) $actor['id'], 'name' => (string) $actor['full_name']] : null,
                     'database' => (string) cfg('db')['name']];

        // 1. the database
        $dump = backup_dump($dir);
        if ($dump['error'] !== '') {
            backup_remove_dir($dir);
            return backup_failed($actor, $kind, null, 'Database copy failed: ' . $dump['error']);
        }
        $manifest['db'] = ['file' => 'database.sql.gz', 'bytes' => filesize($dir . DIRECTORY_SEPARATOR . 'database.sql.gz'),
                           'sha256' => hash_file('sha256', $dir . DIRECTORY_SEPARATOR . 'database.sql.gz')];
        // 2. the uploaded files
        $files = backup_copy_files($root);
        if ($files['error'] !== '') {
            backup_remove_dir($dir);
            return backup_failed($actor, $kind, null, 'Copying the uploaded files failed: ' . $files['error']);
        }
        $manifest['files'] = ['count' => count($files['list']), 'bytes' => array_sum(array_column($files['list'], 0)),
                              'copied' => $files['copied'], 'list' => $files['list']];
        backup_write_manifest($dir, $manifest);
        // 3. the restore test
        $manifest['check'] = backup_check($dir, $manifest);
        backup_write_manifest($dir, $manifest);
        if (!$manifest['check']['ok']) {
            return backup_failed($actor, $kind, $name, 'The restore test failed: ' . $manifest['check']['message']);
        }
        // not straight before a restore: the backup about to be restored may be the oldest one
        $removed = $kind === 'before-restore' ? 0 : backup_prune();
        $msg = backup_summary($manifest);
        audit('backup_created', null, mb_substr("{$name} ({$kind}): {$msg}" . ($removed ? "; removed {$removed} old" : ''), 0, 500),
              $actor ? (int) $actor['id'] : null);
        return ['ok' => true, 'name' => $name, 'message' => $msg];
    } catch (Throwable $e) {
        error_log('[ticketing] backup: ' . $e->getMessage());
        return backup_failed($actor, $kind, null, 'Unexpected error (details in the PHP error log).');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

// "Database 1.2 MB (42 tickets, 12 people), 153 files 49 MB, restore test passed"
function backup_summary(array $m): string
{
    $t = $m['check']['tables'] ?? [];
    return 'database ' . backup_size((int) ($m['db']['bytes'] ?? 0)) . ' (' . (int) ($t['tickets'] ?? 0) . ' tickets, '
         . (int) ($t['users'] ?? 0) . ' people), ' . (int) ($m['files']['count'] ?? 0) . ' files '
         . backup_size((int) ($m['files']['bytes'] ?? 0)) . ', restore test ' . (($m['check']['ok'] ?? false) ? 'passed' : 'FAILED');
}

function backup_size(int $bytes): string
{
    if ($bytes >= 1048576) {
        return round($bytes / 1048576, 1) . ' MB';
    }
    return $bytes >= 1024 ? round($bytes / 1024) . ' KB' : $bytes . ' B';
}

function backup_failed(?array $actor, string $kind, ?string $name, string $message): array
{
    audit('backup_failed', null, mb_substr(($name ? "{$name} " : '') . "({$kind}): {$message}", 0, 500), $actor ? (int) $actor['id'] : null);
    if ($kind === 'scheduled') {   // nobody is watching a scheduled backup: tell the IT Manager/Admin
        require_once __DIR__ . '/notifications.php';
        $admins = db()->query("SELECT id FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
        notify($admins, null, 'backup_failed', 'The scheduled backup did not work: ' . $message);
    }
    return ['ok' => false, 'name' => $name, 'message' => $message];
}

function backup_write_manifest(string $dir, array $m): void
{
    file_put_contents($dir . DIRECTORY_SEPARATOR . 'manifest.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

// mysqldump -> database.sql.gz. Returns ['error' => '' or message].
function backup_dump(string $dir): array
{
    $tool = backup_tool('mysqldump');
    if (!is_file($tool)) {
        return ['error' => "mysqldump was not found at {$tool} (set 'mysql_bin' in config.php)."];
    }
    $login = backup_login_file($dir);
    $errFile = $dir . DIRECTORY_SEPARATOR . '.dump-errors.txt';
    $gzFile = $dir . DIRECTORY_SEPARATOR . 'database.sql.gz';
    try {
        $cmd = [$tool, '--defaults-extra-file=' . $login, '--single-transaction', '--quick', '--routines', '--triggers',
                '--hex-blob', '--default-character-set=utf8mb4', '--no-tablespaces', (string) cfg('db')['name']];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['file', $errFile, 'w']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($p)) {
            return ['error' => 'mysqldump could not be started.'];
        }
        $gz = gzopen($gzFile, 'wb6');
        $tail = '';
        while (!feof($pipes[1])) {
            $chunk = fread($pipes[1], 1 << 16);
            if ($chunk === false || $chunk === '') {
                continue;
            }
            gzwrite($gz, $chunk);
            $tail = substr($tail . $chunk, -300);
        }
        fclose($pipes[1]);
        gzclose($gz);
        $code = proc_close($p);
        $err = trim((string) @file_get_contents($errFile));
        if ($code !== 0) {
            return ['error' => 'mysqldump stopped with code ' . $code . ($err !== '' ? ': ' . mb_substr($err, 0, 200) : '')];
        }
        if (!str_contains($tail, '-- Dump completed')) {
            return ['error' => 'the database copy is incomplete (no "Dump completed" line).'];
        }
        return ['error' => ''];
    } finally {
        @unlink($login);
        @unlink($errFile);
    }
}

// Copies the uploads folder into <root>/files (new or changed files only). Returns
// ['list' => [relative path => [size, sha1]], 'copied' => n, 'error' => ''].
function backup_copy_files(string $root): array
{
    $src = rtrim((string) cfg('storage_path'), '\\/');
    $dst = $root . DIRECTORY_SEPARATOR . 'files';
    $list = [];
    $copied = 0;
    if (!is_dir($src)) {
        return ['list' => [], 'copied' => 0, 'error' => ''];   // nothing uploaded yet
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        /** @var SplFileInfo $f */
        if (!$f->isFile() || $f->isLink()) {
            continue;
        }
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($src) + 1));
        if ($rel === 'last_cleanup.txt' || $rel === 'last_backup_attempt.txt') {
            continue;   // markers of the scheduled job, not data
        }
        $size = $f->getSize();
        $sha = sha1_file($f->getPathname());
        $list[$rel] = [$size, $sha];
        $to = backup_file_path($sha);
        if (is_file($to) && filesize($to) === $size) {
            continue;   // same fingerprint already kept (checked in full by the restore test)
        }
        if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0700, true)) {
            return ['list' => [], 'copied' => $copied, 'error' => 'could not create a folder in ' . $dst];
        }
        if (!@copy($f->getPathname(), $to)) {
            return ['list' => [], 'copied' => $copied, 'error' => 'could not copy ' . $rel];
        }
        $copied++;
    }
    ksort($list);
    return ['list' => $list, 'copied' => $copied, 'error' => ''];
}

// ---------- Restore test ----------

// Loads the dump into a temporary database, checks every table came back and every file is in the copy.
// Returns ['ok', 'at', 'message', 'tables' => [table => rows]].
function backup_check(string $dir, array $manifest): array
{
    $result = ['ok' => false, 'at' => date('Y-m-d H:i:s'), 'message' => '', 'tables' => []];
    $live = (string) cfg('db')['name'];
    $test = $live . '_restorecheck';
    if (!preg_match('/^[A-Za-z0-9_]+$/', $test) || $test === $live) {
        $result['message'] = 'unsafe test database name.';
        return $result;
    }
    $pdo = db();
    try {
        $pdo->exec("DROP DATABASE IF EXISTS `{$test}`");
        $pdo->exec("CREATE DATABASE `{$test}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (Throwable $e) {
        $result['message'] = 'could not create the temporary test database (the database account needs CREATE / DROP rights).';
        return $result;
    }
    try {
        $load = backup_load_dump($dir . DIRECTORY_SEPARATOR . 'database.sql.gz', $test, $dir);
        if ($load !== '') {
            $result['message'] = 'loading the copy failed: ' . $load;
            return $result;
        }
        $liveTables = $pdo->query("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'")
                          ->fetchAll(PDO::FETCH_COLUMN);
        $st = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE'");
        $st->execute([$test]);
        $restored = $st->fetchAll(PDO::FETCH_COLUMN);
        foreach ($restored as $t) {
            if (preg_match('/^[A-Za-z0-9_]+$/', (string) $t)) {
                $result['tables'][$t] = (int) $pdo->query("SELECT COUNT(*) FROM `{$test}`.`{$t}`")->fetchColumn();
            }
        }
        ksort($result['tables']);
        $missing = array_diff($liveTables, $restored);
        if ($missing) {
            $result['message'] = 'tables missing from the copy: ' . implode(', ', $missing);
            return $result;
        }
        if (!isset($result['tables']['users']) || $result['tables']['users'] < 1) {
            $result['message'] = 'the copy has no user accounts.';
            return $result;
        }
        $files = backup_check_files($manifest['files']['list'] ?? []);
        if ($files !== '') {
            $result['message'] = $files;
            return $result;
        }
        $result['ok'] = true;
        $result['message'] = count($restored) . ' tables and ' . count($manifest['files']['list'] ?? []) . ' files restored and checked';
        return $result;
    } finally {
        try {
            $pdo->exec("DROP DATABASE IF EXISTS `{$test}`");
        } catch (Throwable $e) {
            error_log('[ticketing] backup check: could not drop ' . $test);
        }
    }
}

// Every listed file is in <root>/files with the same size and SHA-1. Returns '' or a message.
function backup_check_files(array $list): string
{
    $bad = [];
    $seen = [];
    foreach ($list as $rel => [$size, $sha]) {
        if (isset($seen[$sha])) {
            continue;
        }
        $seen[$sha] = true;
        $f = backup_file_path((string) $sha);
        if (!preg_match('/^[0-9a-f]{40}$/', (string) $sha) || !is_file($f) || filesize($f) !== (int) $size || sha1_file($f) !== $sha) {
            $bad[] = $rel;
        }
    }
    return $bad ? count($bad) . ' file(s) missing or damaged in the copy, e.g. ' . $bad[0] : '';
}

// Feeds database.sql.gz into the mysql program for database $target. Returns '' or an error message.
function backup_load_dump(string $gzFile, string $target, string $workDir): string
{
    $tool = backup_tool('mysql');
    if (!is_file($tool)) {
        return "the mysql program was not found at {$tool}.";
    }
    if (!is_file($gzFile)) {
        return 'database.sql.gz is missing.';
    }
    $login = backup_login_file($workDir);
    $errFile = $workDir . DIRECTORY_SEPARATOR . '.load-errors.txt';
    try {
        $p = proc_open([$tool, '--defaults-extra-file=' . $login, '--default-character-set=utf8mb4', $target],
            [0 => ['pipe', 'r'], 1 => ['file', $errFile, 'a'], 2 => ['file', $errFile, 'a']], $pipes, null, null, ['bypass_shell' => true]);
        if (!is_resource($p)) {
            return 'the mysql program could not be started.';
        }
        $gz = gzopen($gzFile, 'rb');
        while (!gzeof($gz)) {
            $chunk = gzread($gz, 1 << 16);
            if ($chunk === false || @fwrite($pipes[0], $chunk) === false) {
                break;
            }
        }
        gzclose($gz);
        fclose($pipes[0]);
        $code = proc_close($p);
        $err = trim((string) @file_get_contents($errFile));
        return $code === 0 ? '' : 'mysql stopped with code ' . $code . ($err !== '' ? ': ' . mb_substr($err, 0, 200) : '');
    } finally {
        @unlink($login);
        @unlink($errFile);
    }
}

// ---------- Keeping the newest ----------

// Removes backups beyond backup_keep() (never the newest good one) and files no kept backup lists.
// Returns how many backups were removed.
function backup_prune(): int
{
    $all = backup_list();
    $good = backup_last_good();
    $removed = 0;
    foreach (array_slice($all, backup_keep()) as $b) {
        if ($good !== null && $b['name'] === $good['name']) {
            continue;
        }
        backup_remove_dir($b['dir']);
        $removed++;
    }
    // files/ keeps only what a remaining backup needs
    $needed = [];
    foreach (backup_list() as $b) {
        foreach ((array) ($b['manifest']['files']['list'] ?? []) as $entry) {
            $needed[(string) ($entry[1] ?? '')] = true;
        }
    }
    $dst = backup_root() . DIRECTORY_SEPARATOR . 'files';
    if (is_dir($dst) && backup_list()) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dst, FilesystemIterator::SKIP_DOTS),
                                            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if ($f->isFile() && !isset($needed[$f->getFilename()])) {
                @unlink($f->getPathname());
            } elseif ($f->isDir() && count(scandir($f->getPathname()) ?: []) === 2) {
                rmdir($f->getPathname());   // an empty folder left behind
            }
        }
    }
    return $removed;
}

function backup_remove_dir(string $dir): void
{
    if (!is_dir($dir) || !str_starts_with(realpath($dir) ?: '', realpath(backup_root()) ?: "\0")) {
        return;   // only ever inside the backup folder
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                                        RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

// ---------- Scheduled ----------

// Called by cron/run.php every 5 minutes: makes one backup a day (and retries a failed one after a few hours).
// Returns a line for the log, or '' when nothing was due.
function backup_scheduled(): string
{
    $attempt = backup_attempt_marker();
    $good = backup_last_good();
    if ($good !== null && strtotime((string) $good['manifest']['created_at']) > time() - 23 * 3600) {
        return '';
    }
    if (is_file($attempt) && filemtime($attempt) > time() - BACKUP_RETRY_HOURS * 3600) {
        return '';   // tried recently and it did not work: wait before trying again (one notice per try)
    }
    @touch($attempt);
    $r = backup_run(null, 'scheduled');
    return 'backup: ' . ($r['ok'] ? "{$r['name']} {$r['message']}" : 'FAILED ' . $r['message']);
}
