<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Who may see and work which ticket (lib/tickets.php, RULES.md 4.3). Permissions are the built-in defaults
// (tests/bootstrap.php leaves role_permissions empty).
final class AccessTest extends TestCase
{
    private const EMPLOYEE   = ['id' => 10, 'role' => 'employee', 'support_group' => null, 'department_id' => 1];
    private const OTHER_EMP  = ['id' => 11, 'role' => 'employee', 'support_group' => null, 'department_id' => 2];
    private const AGENT_ITG  = ['id' => 20, 'role' => 'agent', 'support_group' => 'ITG', 'department_id' => null];
    private const AGENT_CCG  = ['id' => 22, 'role' => 'agent', 'support_group' => 'CCG', 'department_id' => null];
    private const AGENT_ALL  = ['id' => 21, 'role' => 'agent', 'support_group' => null, 'department_id' => null];
    private const ADMIN      = ['id' => 1, 'role' => 'admin', 'support_group' => null, 'department_id' => null];

    private static function ticket(array $over = []): array
    {
        return $over + ['id' => 100, 'requester_id' => 10, 'support_group' => 'ITG', 'status' => 'new',
                        'approval_status' => 'not_required', 'requires_approval' => 0, 'assignee_id' => null];
    }

    public function testRequesterSeesOwnTicketOnly(): void
    {
        $this->assertTrue(can_view_ticket(self::EMPLOYEE, self::ticket()));
        $this->assertFalse(can_view_ticket(self::OTHER_EMP, self::ticket()), 'another employee');
    }

    public function testAgentSeesOwnTeamOnly(): void
    {
        $this->assertTrue(can_view_ticket(self::AGENT_ITG, self::ticket()));
        $this->assertFalse(can_view_ticket(self::AGENT_CCG, self::ticket()), 'other team');
        $this->assertTrue(can_view_ticket(self::AGENT_ALL, self::ticket()), 'all-teams agent');
        $this->assertTrue(can_view_ticket(self::AGENT_ALL, self::ticket(['support_group' => 'IMS'])));
    }

    public function testNothingReachesAgentsBeforeApproval(): void
    {
        $waiting = self::ticket(['status' => 'pending_approval', 'approval_status' => 'pending', 'requires_approval' => 1]);
        $this->assertFalse(can_view_ticket(self::AGENT_ITG, $waiting));
        $this->assertTrue(can_view_ticket(self::EMPLOYEE, $waiting), 'the requester still sees it');
        $this->assertTrue(can_view_ticket(self::ADMIN, $waiting));
        $this->assertFalse(can_edit_ticket(self::ADMIN, $waiting), 'not worked until approved');
        $this->assertTrue(can_view_ticket(self::AGENT_ITG, self::ticket(['approval_status' => 'approved', 'requires_approval' => 1])));
    }

    public function testAdminSeesEverything(): void
    {
        foreach (['ITG', 'CCG', 'TSG', 'IMS'] as $team) {
            $this->assertTrue(can_view_ticket(self::ADMIN, self::ticket(['support_group' => $team, 'requester_id' => 99])));
        }
    }

    public function testOnlyStaffEditAndOnlyOpenTickets(): void
    {
        $this->assertTrue(can_edit_ticket(self::AGENT_ITG, self::ticket()));
        $this->assertFalse(can_edit_ticket(self::EMPLOYEE, self::ticket()), 'requesters reply, they do not manage');
        $this->assertFalse(can_edit_ticket(self::AGENT_CCG, self::ticket()), 'other team');
        foreach (FINAL_STATUSES as $s) {
            $this->assertFalse(can_edit_ticket(self::AGENT_ITG, self::ticket(['status' => $s])), $s);
        }
    }

    public function testNobodyApprovesTheirOwnRequest(): void
    {
        $own = self::ticket(['requester_id' => 1, 'status' => 'pending_approval', 'approval_status' => 'pending', 'requires_approval' => 1]);
        $this->assertFalse(can_approve_ticket(self::ADMIN, $own));
        $this->assertFalse(can_approve_ticket(self::AGENT_ITG, self::ticket(['status' => 'pending_approval', 'approval_status' => 'pending'])),
            'agents do not approve by default');
    }

    public function testDefaultAgentMayResolveAndPickUp(): void
    {
        $this->assertNull(staff_status_problem(self::AGENT_ITG, self::ticket(), 'resolved'));
        $this->assertNull(staff_status_problem(self::AGENT_ITG, self::ticket(), 'in_progress'));
    }
}
