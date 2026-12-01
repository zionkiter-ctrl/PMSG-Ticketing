<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// The ticket workflow table (STAFF_TRANSITIONS in lib/tickets.php, PLAN.md §3).
final class StatusTest extends TestCase
{
    public function testEveryStatusHasAnEntryAndEveryTargetExists(): void
    {
        foreach (TICKET_STATUSES as $s) {
            $this->assertArrayHasKey($s, STAFF_TRANSITIONS, $s);
            foreach (STAFF_TRANSITIONS[$s] as $to) {
                $this->assertContains($to, TICKET_STATUSES, "{$s} -> {$to}");
                $this->assertNotSame($s, $to, "{$s} moves to itself");
            }
        }
        $this->assertSame([], array_diff(array_keys(STAFF_TRANSITIONS), TICKET_STATUSES), 'unknown statuses in the table');
    }

    public function testFinishedTicketsCannotBeMoved(): void
    {
        foreach (FINAL_STATUSES as $s) {
            $this->assertSame([], STAFF_TRANSITIONS[$s], $s);
        }
    }

    public function testApprovalIsNeverSkippedOrEnteredByStaff(): void
    {
        $this->assertSame([], STAFF_TRANSITIONS['pending_approval']);
        foreach (STAFF_TRANSITIONS as $from => $targets) {
            $this->assertNotContains('pending_approval', $targets, $from);
            $this->assertNotContains('cancelled', $targets, "{$from}: only the requester cancels");
        }
    }

    public function testEveryActiveTicketCanBeResolved(): void
    {
        foreach (ACTIVE_STATUSES as $s) {
            $this->assertContains('resolved', STAFF_TRANSITIONS[$s], $s);
        }
    }

    public function testClosingOnlyHappensAfterResolving(): void
    {
        foreach (STAFF_TRANSITIONS as $from => $targets) {
            if (in_array('closed', $targets, true)) {
                $this->assertSame('resolved', $from);
            }
        }
        $this->assertContains('in_progress', STAFF_TRANSITIONS['resolved'], 'a resolved ticket can be taken back');
    }
}
