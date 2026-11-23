<?php
declare(strict_types=1);

// Due times in office hours (PLAN.md §6 Phase 4): only office days ('office_days', 1 = Monday ... 7 = Sunday)
// between 'office_start' and 'office_end' count, and days in the `holidays` table are skipped.
// The clock pauses while a ticket is "Waiting on requester" (write_status() in lib/tickets.php).
// Used only once migration 009 has run (phase4_ready()); before that due times stay in calendar minutes.
// Plain functions, no HTML. Times are 'Y-m-d H:i:s' strings in the server's timezone, like the database.

const SLA_AT_RISK_MINUTES = 120;   // "At risk" when fewer office minutes than this are left ...
const SLA_AT_RISK_SHARE   = 0.2;   // ... or less than this share of the resolution target

// [office days (ISO numbers), start minute of day, end minute of day]; null if the settings make no sense.
function office_hours(): ?array
{
    static $hours = false;
    if ($hours !== false) {
        return $hours;
    }
    $days = array_values(array_filter(array_map('intval', (array) (cfg('office_days') ?? [1, 2, 3, 4, 5])),
        fn(int $d): bool => $d >= 1 && $d <= 7));
    $toMin = static function ($hm): ?int {
        return preg_match('/^(\d{1,2}):(\d{2})$/', (string) $hm, $m) && (int) $m[1] < 24 && (int) $m[2] < 60
            ? (int) $m[1] * 60 + (int) $m[2] : null;
    };
    $start = $toMin(cfg('office_start') ?? '08:00');
    $end = $toMin(cfg('office_end') ?? '17:00');
    $hours = ($days && $start !== null && $end !== null && $end > $start) ? [$days, $start, $end] : null;
    return $hours;
}

// 'Y-m-d' => name of every office-closed day (cached per request).
function holiday_dates(): array
{
    static $dates = null;
    if ($dates === null) {
        $dates = [];
        if (phase4_ready()) {
            foreach (db()->query('SELECT holiday_date, name FROM holidays')->fetchAll() as $h) {
                $dates[(string) $h['holiday_date']] = (string) $h['name'];
            }
        }
    }
    return $dates;
}

function is_office_day(DateTimeImmutable $day): bool
{
    $h = office_hours();
    return $h !== null && in_array((int) $day->format('N'), $h[0], true) && !isset(holiday_dates()[$day->format('Y-m-d')]);
}

function at_minute(DateTimeImmutable $day, int $minuteOfDay): DateTimeImmutable
{
    return $day->setTime(intdiv($minuteOfDay, 60), $minuteOfDay % 60, 0);
}

// $start plus $minutes of office time. Without usable office-hour settings: plain calendar minutes.
function add_office_minutes(DateTimeImmutable $start, int $minutes): DateTimeImmutable
{
    $h = office_hours();
    if ($h === null) {
        return $start->modify('+' . max(0, $minutes) . ' minutes');
    }
    [, $open, $close] = $h;
    $cur = $start;
    for ($guard = 0; $guard < 3700; $guard++) {   // about ten years of days: never loops forever
        $dayStart = at_minute($cur, $open);
        $dayEnd = at_minute($cur, $close);
        if (!is_office_day($cur) || $cur >= $dayEnd) {
            $cur = at_minute($cur->modify('+1 day'), $open);
            continue;
        }
        if ($cur < $dayStart) {
            $cur = $dayStart;
        }
        $left = intdiv($dayEnd->getTimestamp() - $cur->getTimestamp(), 60);
        if ($minutes <= $left) {
            return $cur->modify('+' . max(0, $minutes) . ' minutes');
        }
        $minutes -= $left;
        $cur = at_minute($cur->modify('+1 day'), $open);
    }
    return $cur;
}

// Office minutes between two moments (0 if $to is not after $from).
function office_minutes_between(DateTimeImmutable $from, DateTimeImmutable $to): int
{
    if ($to <= $from) {
        return 0;
    }
    $h = office_hours();
    if ($h === null) {
        return intdiv($to->getTimestamp() - $from->getTimestamp(), 60);
    }
    [, $open, $close] = $h;
    $total = 0;
    $day = $from->setTime(0, 0);
    for ($guard = 0; $guard < 3700 && $day <= $to; $guard++, $day = $day->modify('+1 day')) {
        if (!is_office_day($day)) {
            continue;
        }
        $a = max($from->getTimestamp(), at_minute($day, $open)->getTimestamp());
        $b = min($to->getTimestamp(), at_minute($day, $close)->getTimestamp());
        if ($b > $a) {
            $total += intdiv($b - $a, 60);
        }
    }
    return $total;
}

function sla_time(DateTimeImmutable $t): string
{
    return $t->format('Y-m-d H:i:s');
}

// [due_response_at, due_resolution_at] for a clock that started at $start; $pausedMinutes: office minutes the
// ticket already spent waiting on the requester.
function office_due_times(string $start, string $priority, int $pausedMinutes = 0): array
{
    [$respond, $resolve] = sla_minutes($priority);
    $from = new DateTimeImmutable($start);
    return [sla_time(add_office_minutes($from, $respond + $pausedMinutes)),
            sla_time(add_office_minutes($from, $resolve + $pausedMinutes))];
}

// 'paused' (waiting on the requester), 'overdue', 'at_risk', 'ok', or null (no clock: not active / no due time).
function sla_state(array $ticket): ?string
{
    if (!in_array($ticket['status'], ACTIVE_STATUSES, true) || empty($ticket['due_resolution_at'])) {
        return null;
    }
    if ($ticket['status'] === 'waiting' && phase4_ready()) {
        return 'paused';
    }
    $due = new DateTimeImmutable((string) $ticket['due_resolution_at']);
    $now = new DateTimeImmutable();
    if ($due <= $now) {
        return 'overdue';
    }
    if (!phase4_ready()) {
        return 'ok';
    }
    [, $resolve] = sla_minutes((string) $ticket['priority']);
    $left = office_minutes_between($now, $due);
    return ($left < SLA_AT_RISK_MINUTES || $left < $resolve * SLA_AT_RISK_SHARE) ? 'at_risk' : 'ok';
}
