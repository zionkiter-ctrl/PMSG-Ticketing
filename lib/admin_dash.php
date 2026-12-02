<?php
declare(strict_types=1);

// The IT Manager/Admin dashboard's extra panels (2026-12-02): team workload, tickets about to miss their due time,
// raised / resolved over the last 14 days, and recent activity. Read-only queries over every team. No HTML.

const DASH_TREND_DAYS = 14;

// Active support agents (and any IT Manager/Admin holding tickets): open and overdue tickets each, expertise count,
// away date. Busiest first. Rows: id, full_name, role, support_group, open_count, overdue_count, expertise_count,
// away_until ('' when migration 016 has not run).
function dash_workload(): array
{
    $active = sql_in(ACTIVE_STATUSES);
    $away = away_ready() ? 'u.away_until' : "''";
    $expertise = expertise_ready() ? '(SELECT COUNT(*) FROM agent_expertise x WHERE x.user_id = u.id)' : '0';
    $rows = db()->query(
        "SELECT u.id, u.full_name, u.role, u.support_group, {$away} AS away_until, {$expertise} AS expertise_count,
                COUNT(t.id) AS open_count,
                SUM(CASE WHEN t.due_resolution_at IS NOT NULL AND t.due_resolution_at < NOW() AND t.status <> 'waiting' THEN 1 ELSE 0 END) AS overdue_count
         FROM users u
         LEFT JOIN tickets t ON t.assignee_id = u.id AND t.status IN ({$active})
         WHERE u.is_active = 1 AND u.role IN ('agent', 'admin')
         GROUP BY u.id
         HAVING u.role = 'agent' OR open_count > 0
         ORDER BY open_count DESC, overdue_count DESC, FIELD(u.support_group, 'ITG', 'CCG', 'TSG', 'IMS'), u.full_name"
    )->fetchAll();
    foreach ($rows as &$r) {
        foreach (['open_count', 'overdue_count', 'expertise_count'] as $k) {
            $r[$k] = (int) $r[$k];
        }
    }
    return $rows;
}

// Tickets that are overdue or about to be (sla_state at_risk), soonest first, at most $limit.
function dash_due_soon(int $limit = 6): array
{
    $where = ['t.status IN (' . sql_in(ACTIVE_STATUSES) . ')', 't.due_resolution_at IS NOT NULL', "t.status <> 'waiting'",
              't.due_resolution_at < NOW() + INTERVAL 3 DAY'];
    [$rows] = ticket_rows($where, [], 't.due_resolution_at ASC, t.id ASC', 1, 40);
    $out = [];
    foreach ($rows as $t) {
        if (in_array(sla_state($t), ['overdue', 'at_risk'], true)) {
            $out[] = $t;
            if (count($out) >= $limit) {
                break;
            }
        }
    }
    return $out;
}

// Raised and resolved per day for the last DASH_TREND_DAYS days: [[label, raised, resolved], ...] (chart_trend()).
function dash_trend(): array
{
    $from = (new DateTimeImmutable('today'))->modify('-' . (DASH_TREND_DAYS - 1) . ' days');
    $buckets = [];
    for ($d = $from, $i = 0; $i < DASH_TREND_DAYS; $i++, $d = $d->modify('+1 day')) {
        $buckets[$d->format('Y-m-d')] = [$d->format('M j'), 0, 0];
    }
    $st = db()->prepare('SELECT DATE(created_at) AS d, COUNT(*) AS n FROM tickets WHERE created_at >= ? GROUP BY DATE(created_at)');
    $st->execute([$from->format('Y-m-d')]);
    foreach ($st->fetchAll() as $r) {
        if (isset($buckets[$r['d']])) {
            $buckets[$r['d']][1] = (int) $r['n'];
        }
    }
    $st = db()->prepare("SELECT DATE(COALESCE(resolved_at, closed_at)) AS d, COUNT(*) AS n FROM tickets
                         WHERE status IN ('resolved','closed') AND COALESCE(resolved_at, closed_at) >= ? GROUP BY d");
    $st->execute([$from->format('Y-m-d')]);
    foreach ($st->fetchAll() as $r) {
        if (isset($buckets[$r['d']])) {
            $buckets[$r['d']][2] = (int) $r['n'];
        }
    }
    return array_values($buckets);
}

// The latest ticket changes across every team: event rows for event_text() plus reference and subject.
function dash_activity(int $limit = 8): array
{
    $st = db()->prepare('SELECT e.id, e.event, e.old_value, e.new_value, e.created_at, u.full_name AS actor_name,
                                t.reference, t.subject
                         FROM ticket_events e
                         JOIN tickets t ON t.id = e.ticket_id
                         LEFT JOIN users u ON u.id = e.actor_id
                         ORDER BY e.id DESC LIMIT ' . max(1, min(30, $limit)));
    $st->execute();
    return $st->fetchAll();
}
