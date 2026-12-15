<?php
declare(strict_types=1);

// Module 7 (2026-11-29): settings the IT Manager/Admin changes on admin/settings.php (migration 010, table `settings`).
// A setting with no saved row uses its config.php value, so before anything is saved (or before the migration has
// run) the system works exactly as it did. Plain functions, no HTML.
//
// Saved keys and their text form:
//   sla.<priority>.response / sla.<priority>.resolution   "30m", "4h" or "1d" (d = office days, so "1 office day"
//                                                           keeps meaning one office day if the office hours change)
//   office_days        "1,2,3,4,5" (1 = Monday ... 7 = Sunday)
//   office_start/_end  "08:00"
//   auto_close_days    "7"
//   drafts_keep_days   "30"
//   top_management_emails  "ceo@dcicompany.com, coo@dcicompany.com" (informed of P1/P2 and Tier 4-5; Process Map)
//   priority_light.<priority>  "red", "yellow" or "green" (traffic light colour of each priority; lib/tickets.php)

const SETTINGS_MIGRATION = '010_settings';
const SETTING_UNITS = ['m' => 'minutes', 'h' => 'hours', 'd' => 'office days'];
const SETTING_LIMITS = [
    'response'   => [5, 10],    // first reply: at least 5 minutes, at most 10 office days
    'resolution' => [15, 60],   // resolve: at least 15 minutes, at most 60 office days
    'auto_close_days'  => [1, 60],
    'drafts_keep_days' => [7, 365],   // the clean-up job never deletes drafts younger than 7 days
];
const SETTING_DAY_NAMES = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

function settings_ready(): bool
{
    static $ok = null;
    if ($ok === null) {
        $st = db()->prepare('SELECT COUNT(*) FROM schema_migrations WHERE version = ?');
        $st->execute([SETTINGS_MIGRATION]);
        $ok = (int) $st->fetchColumn() > 0;
    }
    return $ok;
}

// key => value of every saved setting (read once per request; $reload after saving).
function saved_settings(bool $reload = false): array
{
    static $rows = null;
    if ($rows === null || $reload) {
        $rows = [];
        if (settings_ready()) {
            foreach (db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $r) {
                $rows[(string) $r['setting_key']] = (string) $r['setting_value'];
            }
        }
    }
    return $rows;
}

// ---------- Values in use (saved, else config.php, else the built-in default) ----------

function setting_office_days(): array
{
    $saved = saved_settings()['office_days'] ?? null;
    $days = $saved !== null ? explode(',', $saved) : (array) (cfg('office_days') ?? [1, 2, 3, 4, 5]);
    $days = array_values(array_unique(array_filter(array_map('intval', $days), fn(int $d): bool => $d >= 1 && $d <= 7)));
    sort($days);
    return $days;
}

function setting_office_time(string $which): string   // 'start' or 'end'
{
    $t = (string) (saved_settings()['office_' . $which] ?? cfg('office_' . $which) ?? ($which === 'start' ? '08:00' : '17:00'));
    return preg_match('/^\d:\d{2}$/', $t) ? '0' . $t : $t;   // config.php may say "8:00"
}

function setting_days(string $key, int $default): int   // auto_close_days, drafts_keep_days
{
    [$min, $max] = SETTING_LIMITS[$key];
    $saved = saved_settings()[$key] ?? null;
    if ($saved !== null) {
        return max($min, min($max, (int) $saved));
    }
    return max($key === 'drafts_keep_days' ? 7 : 1, (int) (cfg($key) ?? $default));   // config.php, as before
}

// "HH:MM" -> minute of the day, or null.
function setting_minute_of_day(string $hm): ?int
{
    return preg_match('/^(\d{2}):(\d{2})$/', $hm, $m) && (int) $m[1] < 24 && (int) $m[2] < 60 ? (int) $m[1] * 60 + (int) $m[2] : null;
}

// "4h" -> [4, 'h'], or null.
function setting_target_parts(string $text): ?array
{
    return preg_match('/^([1-9]\d{0,3})([mhd])$/', $text, $m) ? [(int) $m[1], $m[2]] : null;
}

function setting_target_minutes(int $n, string $unit, int $dayMinutes): int
{
    return match ($unit) { 'd' => $n * $dayMinutes, 'h' => $n * 60, default => $n };
}

// Minutes -> the plainest text form ("1d" when it is exactly whole office days, else "4h", else "30m").
function setting_target_text(int $minutes, int $dayMinutes): string
{
    if ($dayMinutes > 0 && $minutes >= $dayMinutes && $minutes % $dayMinutes === 0) {
        return intdiv($minutes, $dayMinutes) . 'd';
    }
    if ($minutes % 60 === 0 || $minutes > 9999) {
        return (int) round($minutes / 60) . 'h';   // (a huge odd number of minutes is rounded to whole hours)
    }
    return $minutes . 'm';
}

// The saved text of a target, or the config.php minutes written in the plainest form. $configMinutes from
// sla_minutes()'s fallback (config 'sla_office_targets' or SLA_OFFICE_DEFAULTS).
function setting_target(string $priority, string $kind, int $configMinutes, int $dayMinutes): string
{
    $saved = saved_settings()["sla.{$priority}.{$kind}"] ?? null;
    return $saved !== null && setting_target_parts($saved) ? $saved : setting_target_text($configMinutes, $dayMinutes);
}

function setting_target_label(string $text): string
{
    [$n, $u] = setting_target_parts($text) ?? [0, 'm'];
    return match ($u) {
        'd' => $n . ' office day' . ($n === 1 ? '' : 's'),
        'h' => $n . ' hour' . ($n === 1 ? '' : 's'),
        default => $n . ' minute' . ($n === 1 ? '' : 's'),
    };
}

// ---------- The page ----------

// Everything the form shows, as text: ['sla.critical.response' => '30m', ..., 'office_days' => '1,2,3,4,5', ...].
function settings_current(): array
{
    $h = office_hours();
    $day = $h ? $h[2] - $h[1] : 540;
    $out = [];
    foreach (TICKET_PRIORITIES as $p) {
        $fallback = sla_config_minutes($p);
        $out["sla.{$p}.response"] = setting_target($p, 'response', $fallback[0], $day);
        $out["sla.{$p}.resolution"] = setting_target($p, 'resolution', $fallback[1], $day);
    }
    $out['office_days'] = implode(',', setting_office_days());
    $out['office_start'] = setting_office_time('start');
    $out['office_end'] = setting_office_time('end');
    $out['auto_close_days'] = (string) setting_days('auto_close_days', 7);
    $out['drafts_keep_days'] = (string) setting_days('drafts_keep_days', 30);
    $out['top_management_emails'] = implode(', ', top_management_emails());
    foreach (priority_lights() as $p => $light) {
        $out["priority_light.{$p}"] = $light;
    }
    return $out;
}

// Checks the posted form. Returns [values as text (same keys as settings_current()), errors: field => message].
function settings_validate(array $in): array
{
    $v = [];
    $err = [];
    // office hours first: an "office day" in the targets is measured with the NEW hours
    $days = array_values(array_unique(array_filter(array_map('intval', array_filter((array) ($in['office_days'] ?? []), 'is_scalar')),
        fn(int $d): bool => $d >= 1 && $d <= 7)));
    sort($days);
    $v['office_days'] = implode(',', $days);
    if (!$days) {
        $err['office_days'] = 'Tick at least one office day.';
    }
    foreach (['start', 'end'] as $w) {
        $v['office_' . $w] = is_string($in['office_' . $w] ?? null) ? trim($in['office_' . $w]) : '';
        if (setting_minute_of_day($v['office_' . $w]) === null) {
            $err['office_' . $w] = 'Enter a time like 08:00.';
        }
    }
    $start = setting_minute_of_day($v['office_start']);
    $end = setting_minute_of_day($v['office_end']);
    if ($start !== null && $end !== null && $end - $start < 60) {
        $err['office_end'] = 'The office must close at least one hour after it opens.';
    }
    $h = office_hours();
    $day = ($start !== null && $end !== null && $end - $start >= 60) ? $end - $start : ($h ? $h[2] - $h[1] : 540);

    $mins = [];
    foreach (TICKET_PRIORITIES as $p) {
        foreach (['response', 'resolution'] as $k) {
            $key = "sla.{$p}.{$k}";
            $n = is_string($in['sla'][$p][$k]['n'] ?? null) ? trim($in['sla'][$p][$k]['n']) : '';
            $u = is_string($in['sla'][$p][$k]['u'] ?? null) ? $in['sla'][$p][$k]['u'] : '';
            $v[$key] = $n . $u;
            if (!isset(SETTING_UNITS[$u]) || !preg_match('/^[1-9]\d{0,3}$/', $n)) {
                $err[$key] = 'Enter a whole number (1 or more) and choose minutes, hours or office days.';
                continue;
            }
            $m = setting_target_minutes((int) $n, $u, $day);
            [$lo, $hiDays] = SETTING_LIMITS[$k];
            if ($m < $lo) {
                $err[$key] = "At least {$lo} minutes.";
            } elseif ($m > $hiDays * $day) {
                $err[$key] = "At most {$hiDays} office days.";
            } else {
                $mins[$p][$k] = $m;
            }
        }
        if (isset($mins[$p]['response'], $mins[$p]['resolution']) && $mins[$p]['resolution'] < $mins[$p]['response']) {
            $err["sla.{$p}.resolution"] = 'Resolving cannot be due before the first reply.';
        }
    }
    // a more urgent priority never gets more time than a less urgent one
    for ($i = 0; $i < count(TICKET_PRIORITIES) - 1; $i++) {
        [$a, $b] = [TICKET_PRIORITIES[$i], TICKET_PRIORITIES[$i + 1]];
        foreach (['response' => 'first reply', 'resolution' => 'resolve'] as $k => $word) {
            if (isset($mins[$a][$k], $mins[$b][$k]) && $mins[$a][$k] > $mins[$b][$k] && !isset($err["sla.{$a}.{$k}"])) {
                $err["sla.{$a}.{$k}"] = priority_label($a) . " cannot have longer to {$word} than " . priority_label($b) . '.';
            }
        }
    }
    foreach (['auto_close_days', 'drafts_keep_days'] as $k) {
        $v[$k] = is_string($in[$k] ?? null) ? trim($in[$k]) : '';
        [$lo, $hi] = SETTING_LIMITS[$k];
        if (!preg_match('/^\d{1,3}$/', $v[$k]) || (int) $v[$k] < $lo || (int) $v[$k] > $hi) {
            $err[$k] = "Enter a number of days from {$lo} to {$hi}.";
        } else {
            $v[$k] = (string) (int) $v[$k];
        }
    }
    // Top Management: company email addresses, separated by commas, spaces or new lines (may be empty)
    $raw = is_string($in['top_management_emails'] ?? null) ? $in['top_management_emails'] : '';
    $list = array_values(array_unique(array_filter(array_map('strtolower', preg_split('/[\s,;]+/', $raw) ?: []))));
    $bad = array_filter($list, fn(string $m): bool => !valid_company_email($m));
    $v['top_management_emails'] = implode(', ', $list);
    if ($bad) {
        $err['top_management_emails'] = 'Use company email addresses ending in @' . cfg('company_domain') . ' (check: ' . implode(', ', $bad) . ').';
    } elseif (count($list) > 10 || strlen($v['top_management_emails']) > 500) {
        $err['top_management_emails'] = 'Ten addresses at most.';
    }
    // Traffic light colours: red, yellow or green for each priority (form fields priority_light[critical] ...)
    $lights = is_array($in['priority_light'] ?? null) ? $in['priority_light'] : [];
    foreach (TICKET_PRIORITIES as $p) {
        $k = "priority_light.{$p}";
        $v[$k] = is_string($lights[$p] ?? null) ? $lights[$p] : '';
        if (!isset(PRIORITY_LIGHTS[$v[$k]])) {
            $err[$k] = 'Choose red, yellow or green.';
            $v[$k] = priority_light($p);
        }
    }
    return [$v, $err];
}

// Who is told about P1 / P2 tickets and Tier 4-5 escalations (Settings page). Empty until someone is entered.
function top_management_emails(): array
{
    $raw = saved_settings()['top_management_emails'] ?? '';
    return array_values(array_filter(array_map('trim', explode(',', $raw)), fn(string $m): bool => $m !== '' && valid_company_email($m)));
}

// Plain words for the audit log / messages.
function setting_describe(string $key, string $value): string
{
    if (str_starts_with($key, 'sla.')) {
        return setting_target_label($value);
    }
    if ($key === 'top_management_emails') {
        return $value === '' ? 'nobody' : $value;
    }
    if (str_starts_with($key, 'priority_light.')) {
        return PRIORITY_LIGHTS[$value] ?? $value;
    }
    if ($key === 'office_days') {
        return implode(' ', array_map(fn($d) => SETTING_DAY_NAMES[(int) $d] ?? '?', array_filter(explode(',', $value))));
    }
    return $value;
}

function setting_name(string $key): string
{
    if (preg_match('/^sla\.(\w+)\.(response|resolution)$/', $key, $m)) {
        return priority_label($m[1]) . ($m[2] === 'response' ? ' first reply' : ' resolve');
    }
    if (preg_match('/^priority_light\.(\w+)$/', $key, $m)) {
        return priority_label($m[1]) . ' colour';
    }
    return ['office_days' => 'Office days', 'office_start' => 'Office opens', 'office_end' => 'Office closes',
            'auto_close_days' => 'Auto-close (days)', 'drafts_keep_days' => 'Drafts kept (days)',
            'top_management_emails' => 'Top Management'][$key] ?? $key;
}

// Saves the values that changed. Returns the list of changes in plain words ([] when nothing changed).
function settings_save(array $actor, array $values): array
{
    $current = settings_current();
    $changes = [];
    // New office hours change what "an office day" is: every target is saved as the page showed it, so
    // "1 office day" keeps meaning one office day; the audit entry says so.
    $hoursChanged = $values['office_start'] !== $current['office_start'] || $values['office_end'] !== $current['office_end'];
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO settings (setting_key, setting_value, updated_by) VALUES (?, ?, ?)
                             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)');
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, $current)) {
                continue;
            }
            if ($current[$key] === $value) {
                if ($hoursChanged && str_starts_with($key, 'sla.') && !isset(saved_settings()[$key])) {
                    $st->execute([$key, $value, (int) $actor['id']]);   // fix it in office days / hours as shown
                }
                continue;
            }
            $st->execute([$key, $value, (int) $actor['id']]);
            $changes[] =setting_name($key) . ': ' . setting_describe($key, $current[$key]) . ' → ' . setting_describe($key, $value);
        }
        if ($hoursChanged) {
            $s = setting_minute_of_day($values['office_start']);
            $e = setting_minute_of_day($values['office_end']);
            $hrs = rtrim(rtrim(number_format(($e - $s) / 60, 2), '0'), '.');
            $inDays = array_filter(array_keys($values), fn($k) => str_starts_with($k, 'sla.') && str_ends_with($values[$k], 'd'));
            if ($inDays) {
                $changes[] = "Targets in office days now mean {$hrs}-hour days ("
                    . implode(', ', array_map(fn($k) => setting_name($k) . ' ' . setting_describe($k, $values[$k]), $inDays)) . ')';
            }
        }
        if ($changes) {
            audit('settings_changed', null, mb_substr('Settings: ' . implode('; ', $changes), 0, 500), (int) $actor['id']);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    saved_settings(true);
    return $changes;
}

// Who changed the settings last, for the page: ['name' => ..., 'at' => ...] or null.
function settings_last_change(): ?array
{
    if (!settings_ready()) {
        return null;
    }
    $r = db()->query('SELECT s.updated_at AS at, u.full_name AS name FROM settings s LEFT JOIN users u ON u.id = s.updated_by
                      ORDER BY s.updated_at DESC LIMIT 1')->fetch();
    return $r ?: null;
}
