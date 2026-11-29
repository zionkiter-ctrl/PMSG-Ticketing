<?php
declare(strict_types=1);

// Scheduled jobs (Phase 4), run from cron/run.php by Windows Task Scheduler. Plain functions, no HTML.
//  - auto_close_resolved(): Resolved tickets with no answer for 'auto_close_days' days are closed.
//  - sla_check():           "due soon" and "overdue" notices, once per ticket (needs migration 009).
//  - cleanup():             removes old technical data; tickets, files and the audit log are only COUNTED until
//                           the retention periods are confirmed (PLAN.md §8) - RULES.md: tickets are never deleted.
require_once __DIR__ . '/tickets.php';

function auto_close_days(): int
{
    return setting_days('auto_close_days', 7);   // Settings page, else config.php
}

// Returns the number of tickets closed. Each one gets a timeline entry by "System" and the requester is told.
function auto_close_resolved(): int
{
    $days = auto_close_days();
    $st = db()->prepare("SELECT t.*, r.full_name AS requester_name FROM tickets t JOIN users r ON r.id = t.requester_id
                         WHERE t.status = 'resolved' AND t.resolved_at < NOW() - INTERVAL {$days} DAY
                         ORDER BY t.id LIMIT 200");
    $st->execute();
    $closed = 0;
    foreach ($st->fetchAll() as $ticket) {
        $error = ticket_transaction(function () use ($ticket, $days): ?string {
            $up = db()->prepare("UPDATE tickets SET status = 'closed', closed_at = NOW() WHERE id = ? AND status = 'resolved'");
            $up->execute([(int) $ticket['id']]);
            if ($up->rowCount() !== 1) {
                return TICKET_CONFLICT;   // the requester answered meanwhile
            }
            add_event((int) $ticket['id'], null, 'auto_closed', 'resolved', 'closed');
            audit('ticket_status', null, "{$ticket['reference']}: resolved -> closed (automatic after {$days} days)");
            notify([(int) $ticket['requester_id']], (int) $ticket['id'], 'closed',
                notify_subject($ticket) . " was closed automatically: no reply within {$days} days of being resolved."
                . ' Raise a new ticket if you still need help.');
            return null;
        });
        if ($error === null) {
            $closed++;
        }
    }
    return $closed;
}

// Returns ['at_risk' => n, 'breached' => n] notices sent.
function sla_check(): array
{
    $sent = ['at_risk' => 0, 'breached' => 0];
    if (!phase4_ready()) {
        return $sent;
    }
    $st = db()->query("SELECT t.* FROM tickets t
                       WHERE t.status IN ('new','open','in_progress','escalated','reopened')
                         AND t.due_resolution_at IS NOT NULL AND t.sla_breached_at IS NULL
                       ORDER BY t.due_resolution_at LIMIT 500");
    foreach ($st->fetchAll() as $ticket) {
        $state = sla_state($ticket);
        if ($state === 'overdue') {
            ticket_transaction(function () use ($ticket): ?string {
                db()->prepare('UPDATE tickets SET sla_breached_at = NOW(), sla_warned_at = COALESCE(sla_warned_at, NOW()) WHERE id = ?')
                    ->execute([(int) $ticket['id']]);
                notify_sla($ticket, true);
                return null;
            });
            $sent['breached']++;
        } elseif ($state === 'at_risk' && $ticket['sla_warned_at'] === null) {
            ticket_transaction(function () use ($ticket): ?string {
                db()->prepare('UPDATE tickets SET sla_warned_at = NOW() WHERE id = ?')->execute([(int) $ticket['id']]);
                notify_sla($ticket, false);
                return null;
            });
            $sent['at_risk']++;
        }
    }
    return $sent;
}

// Deletes old technical data; returns what was deleted and what WOULD be deleted once retention is confirmed.
function cleanup(): array
{
    $r = (array) (cfg('retention') ?? []);
    $tech = max(7, (int) ($r['technical_days'] ?? 30));
    $draftDays = setting_days('drafts_keep_days', 30);
    $pdo = db();
    $deleted = [];
    $deleted['sent or failed emails'] = $pdo->exec("DELETE FROM email_queue WHERE status IN ('sent','failed')
                                                    AND created_at < NOW() - INTERVAL {$tech} DAY");
    $deleted['reset codes'] = $pdo->exec("DELETE FROM password_resets WHERE created_at < NOW() - INTERVAL {$tech} DAY");
    $deleted['failed sign-ins'] = $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL {$tech} DAY");
    $deleted['read notifications'] = $pdo->exec("DELETE FROM notifications WHERE is_read = 1
                                                 AND created_at < NOW() - INTERVAL {$tech} DAY");
    if (drafts_available()) {
        $deleted['drafts'] = $pdo->exec("DELETE FROM ticket_drafts WHERE updated_at < NOW() - INTERVAL {$draftDays} DAY");
    }

    // Counted only (waiting for the IT head to confirm the periods; RULES.md §6: tickets are never deleted).
    $years = max(1, (int) ($r['tickets_years'] ?? 3));
    $fileYears = max(1, (int) ($r['attachments_years'] ?? 1));
    $auditYears = max(1, (int) ($r['audit_years'] ?? 2));
    $counted = [];
    $counted['closed tickets'] = (int) $pdo->query("SELECT COUNT(*) FROM tickets WHERE closed_at IS NOT NULL
                                                   AND closed_at < NOW() - INTERVAL {$years} YEAR")->fetchColumn();
    $counted['attachments'] = (int) $pdo->query("SELECT COUNT(*) FROM ticket_attachments a JOIN tickets t ON t.id = a.ticket_id
                                                WHERE t.closed_at IS NOT NULL AND t.closed_at < NOW() - INTERVAL {$fileYears} YEAR")->fetchColumn();
    $counted['audit entries'] = (int) $pdo->query("SELECT COUNT(*) FROM audit_log WHERE created_at < NOW() - INTERVAL {$auditYears} YEAR")->fetchColumn();
    return ['deleted' => $deleted, 'would_delete' => $counted];
}
