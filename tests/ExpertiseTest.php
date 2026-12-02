<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Agent expertise and auto-assign (migration 015): who gets a new ticket, when, and when it stays in the queue.
final class ExpertiseTest extends TestCase
{
    private static int $n = 0;

    private function user(string $role, ?string $team, bool $active = true): array
    {
        $email = 'x' . (++self::$n) . '-' . bin2hex(random_bytes(3)) . '@test.local';
        db()->prepare('INSERT INTO users (full_name, email, password_hash, role, support_group, is_active) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute(['Person ' . self::$n, $email, 'x', $role, $team, $active ? 1 : 0]);
        $id = (int) db()->lastInsertId();
        return ['id' => $id, 'full_name' => 'Person ' . self::$n, 'role' => $role, 'support_group' => $team, 'email' => $email];
    }

    private function category(string $name, string $type, string $team, bool $approval = false, ?int $parent = null): array
    {
        db()->prepare('INSERT INTO categories (name, parent_id, request_type, support_group, requires_approval) VALUES (?, ?, ?, ?, ?)')
            ->execute([$name, $parent, $type, $team, $approval ? 1 : 0]);
        return ['id' => (int) db()->lastInsertId(), 'name' => $name, 'request_type' => $type, 'support_group' => $team,
                'requires_approval' => $approval ? 1 : 0];
    }

    private function expert(array $agent, array $category): void
    {
        db()->prepare('INSERT INTO agent_expertise (user_id, category_id) VALUES (?, ?)')->execute([$agent['id'], $category['id']]);
    }

    private function raise(array $requester, array $leaf, string $subject = 'Laptop screen is flickering'): array
    {
        $ref = create_ticket($requester, ['subject' => $subject, 'description' => 'It started this morning after an update.',
            'priority' => 'medium', 'department_id' => null, 'impact' => 'low', 'urgency' => 'medium'], $leaf, []);
        $this->assertNotSame('', $ref);
        return find_ticket($ref);
    }

    private function newTicketNotes(array $agent, int $ticketId): int
    {
        $st = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND ticket_id = ? AND type = 'new_ticket'");
        $st->execute([$agent['id'], $ticketId]);
        return (int) $st->fetchColumn();
    }

    public function testMigrationHasRun(): void
    {
        $this->assertTrue(expertise_ready());
    }

    public function testNewTicketGoesStraightToTheSpecialist(): void
    {
        $cat = $this->category('Hardware Incident', 'incident', 'ITG');
        $hw = $this->user('agent', 'ITG');
        $other = $this->user('agent', 'ITG');
        $this->expert($hw, $cat);

        $t = $this->raise($this->user('employee', null), $cat);
        $this->assertSame($hw['id'], (int) $t['assignee_id']);
        $this->assertSame(process_ready() ? 'assigned' : 'open', $t['status']);
        $this->assertSame(0, $this->newTicketNotes($other, (int) $t['id']), 'the rest of the team is not told');
        $st = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND ticket_id = ? AND type = 'assigned_to_you'");
        $st->execute([$hw['id'], $t['id']]);
        $this->assertSame(1, (int) $st->fetchColumn(), 'the specialist is told');
        $st = db()->prepare("SELECT actor_id FROM ticket_events WHERE ticket_id = ? AND event = 'assigned'");
        $st->execute([$t['id']]);
        $this->assertNull($st->fetchColumn(), 'the timeline shows it was automatic');
    }

    public function testTheLeastBusySpecialistGetsIt(): void
    {
        $cat = $this->category('Network Incident', 'incident', 'ITG');
        $a = $this->user('agent', 'ITG');
        $b = $this->user('agent', 'ITG');
        $this->expert($a, $cat);
        $this->expert($b, $cat);
        $requester = $this->user('employee', null);

        $first = $this->raise($requester, $cat);
        $second = $this->raise($requester, $cat);
        $this->assertNotSame((int) $first['assignee_id'], (int) $second['assignee_id'], 'shared out, not both to one person');
    }

    public function testNobodySuitableLeavesItInTheQueue(): void
    {
        $cat = $this->category('Server Incident', 'incident', 'ITG');
        $this->expert($this->user('agent', 'ITG', false), $cat);   // inactive
        $this->expert($this->user('agent', 'CCG'), $cat);          // another team
        $teamMate = $this->user('agent', 'ITG');

        $t = $this->raise($this->user('employee', null), $cat);
        $this->assertNull($t['assignee_id']);
        $this->assertSame('new', $t['status']);
        $this->assertSame(1, $this->newTicketNotes($teamMate, (int) $t['id']), 'the whole team hears of it, as before');
    }

    public function testNeverToThePersonWhoRaisedIt(): void
    {
        $cat = $this->category('Peripheral Incident', 'incident', 'ITG');
        $hw = $this->user('agent', 'ITG');
        $this->expert($hw, $cat);
        $t = $this->raise($hw, $cat);
        $this->assertNull($t['assignee_id']);
    }

    public function testSubCategoryUsesItsMainCategoryAndWaitsForApproval(): void
    {
        $main = $this->category('Hardware', 'service', 'ITG', true);
        $leaf = $this->category('Request of New Asset/Equipment', 'service', 'ITG', true, $main['id']);
        $hw = $this->user('agent', 'ITG');
        $this->expert($hw, $main);

        $t = $this->raise($this->user('employee', null), $leaf, 'New laptop for the new hire');
        $this->assertSame('pending_approval', $t['status']);
        $this->assertNull($t['assignee_id'], 'not before it is approved');

        $admin = $this->user('admin', null);
        $this->assertNull(decide_approval($admin, $t, true, ''));
        $t = find_ticket((string) $t['reference']);
        $this->assertSame($hw['id'], (int) $t['assignee_id'], 'assigned once approved');
    }

    public function testExpertiseIsKeptToTheAgentsTeam(): void
    {
        $itg = $this->category('Software Incident', 'incident', 'ITG');
        $ccg = $this->category('CCG Software', 'service', 'CCG');
        $agent = $this->user('agent', 'ITG');
        $admin = $this->user('admin', null);

        save_user_expertise($admin, $agent['id'], 'agent', 'ITG', [$itg['id'], $ccg['id'], 999999]);
        $this->assertSame([$itg['id']], user_expertise($agent['id']));
        save_user_expertise($admin, $agent['id'], 'employee', null, [$itg['id']]);
        $this->assertSame([], user_expertise($agent['id']), 'only agents have expertise');
    }

    public function testAnAwaySpecialistIsSkipped(): void
    {
        $this->assertTrue(away_ready());
        $cat = $this->category('Storage Incident', 'incident', 'ITG');
        $away = $this->user('agent', 'ITG');
        $cover = $this->user('agent', 'ITG');
        $this->expert($away, $cat);
        $this->expert($cover, $cat);
        $admin = $this->user('admin', null);
        $this->assertNull(save_user_away($admin, $away['id'], 'agent', date('Y-m-d', strtotime('+3 days'))));

        $t = $this->raise($this->user('employee', null), $cat);
        $this->assertSame($cover['id'], (int) $t['assignee_id'], 'the colleague covers while they are away');

        $this->assertNull(save_user_away($admin, $cover['id'], 'agent', date('Y-m-d')));   // away today too
        $t = $this->raise($this->user('employee', null), $cat);
        $this->assertNull($t['assignee_id'], 'both away: the ticket waits in the team queue');

        $this->assertNull(save_user_away($admin, $away['id'], 'agent', ''));   // back
        $t = $this->raise($this->user('employee', null), $cat);
        $this->assertSame($away['id'], (int) $t['assignee_id']);
    }

    public function testAwayDateRules(): void
    {
        $this->assertNull(away_date_error(''));
        $this->assertNull(away_date_error(date('Y-m-d')));
        $this->assertNotNull(away_date_error(date('Y-m-d', strtotime('-1 day'))), 'not in the past');
        $this->assertNotNull(away_date_error(date('Y-m-d', strtotime('+400 days'))), 'at most a year ahead');
        $this->assertNotNull(away_date_error('31/12/2026'));
        $this->assertTrue(is_away(['away_until' => date('Y-m-d')]));
        $this->assertFalse(is_away(['away_until' => date('Y-m-d', strtotime('-1 day'))]));
    }
}
