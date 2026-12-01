<?php
declare(strict_types=1);

// Test start-up. Loads the app's rules (helpers + lib/) WITHOUT the web parts of includes/bootstrap.php
// (no session, no headers), against a separate database: <real name>_test, rebuilt on every run from the real
// database's table structure. The real database is only read (table definitions and the list of migrations);
// no row of it is ever changed. Tests then use fixed, known settings (below), so results do not depend on what
// someone set on the Settings or Roles & permissions pages.

if (PHP_SAPI !== 'cli') {
    exit;
}

$config = require __DIR__ . '/../config.php';
$realDb = (string) $config['db']['name'];
$testDb = $realDb . '_test';
if ($testDb === $realDb || !preg_match('/^[A-Za-z0-9_]+_test$/', $testDb)) {
    fwrite(STDERR, "Refusing to run: the test database name must end in _test.\n");
    exit(1);
}
$config['db']['name'] = $testDb;
$GLOBALS['app_config'] = $config;

function cfg(string $key)
{
    return $GLOBALS['app_config'][$key] ?? null;
}

date_default_timezone_set((string) (cfg('timezone') ?: 'UTC'));

// The same connection settings as includes/bootstrap.php, on the test database.
function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg('db');
        $pdo = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset={$c['charset']}", $c['user'], $c['pass'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        $pdo->prepare('SET time_zone = ?')->execute([date('P')]);
    }
    return $pdo;
}

// ---- Rebuild the test database: every table of the real one, empty, plus the list of migrations ----
$c = $config['db'];
$server = new PDO("mysql:host={$c['host']};port={$c['port']};charset={$c['charset']}", $c['user'], $c['pass'],
                  [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `{$testDb}`");
$server->exec("CREATE DATABASE `{$testDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$tables = $server->query("SELECT TABLE_NAME FROM information_schema.TABLES
                          WHERE TABLE_SCHEMA = " . $server->quote($realDb) . " AND TABLE_TYPE = 'BASE TABLE'")
                 ->fetchAll(PDO::FETCH_COLUMN);
foreach ($tables as $t) {
    $server->exec("CREATE TABLE `{$testDb}`.`{$t}` LIKE `{$realDb}`.`{$t}`");
}
// Which migrations have run decides which features are on (phase4_ready(), settings_ready(), ...).
$server->exec("INSERT INTO `{$testDb}`.`schema_migrations` SELECT * FROM `{$realDb}`.`schema_migrations`");
// Migrations written but not yet run on the real database are applied to the test copy, so the tests always
// check the newest code (e.g. 013 and 014 before the user has imported them).
$done = $server->query("SELECT version FROM `{$testDb}`.`schema_migrations`")->fetchAll(PDO::FETCH_COLUMN);
foreach (glob(__DIR__ . '/../database/migrations/[0-9][0-9][0-9]_*.sql') ?: [] as $file) {
    $version = basename($file, '.sql');
    if ((int) substr($version, 0, 3) >= 13 && !in_array($version, $done, true)) {
        $sql = preg_replace('/^USE\s+\w+\s*;/mi', "USE `{$testDb}`;", (string) file_get_contents($file));
        $res = $server->query($sql);   // several statements: step through every result so all of them run
        do {
            $res->fetchAll();
        } while ($res->nextRowset());
        $res->closeCursor();
    }
}
$server->exec("USE `{$testDb}`");

// ---- Fixed settings for every test ----
// Office: Monday-Friday 08:00-17:00 (540 minutes a day); Monday 14 June 2027 is a holiday.
// role_permissions and priority_matrix stay empty, so the built-in defaults in the code apply.
$ins = db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)');
foreach (['office_days' => '1,2,3,4,5', 'office_start' => '08:00', 'office_end' => '17:00'] as $k => $v) {
    $ins->execute([$k, $v]);
}
db()->prepare('INSERT INTO holidays (holiday_date, name) VALUES (?, ?)')->execute(['2027-06-14', 'Test holiday']);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../includes/helpers.php';
require __DIR__ . '/../lib/permissions.php';
require __DIR__ . '/../lib/tickets.php';
