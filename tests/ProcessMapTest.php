<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Rules taken from "IT Ticketing - Process Map.xlsx" (2026-12-01): P1-P4, the 50-word resolution note, ticket numbers
// per type, the extra create-ticket fields, the Status Matrix and the Escalation Matrix.
final class ProcessMapTest extends TestCase
{
    public function testPrioritiesAreP1ToP4(): void
    {
        $this->assertSame('P1 – Critical', priority_label('critical'));
        $this->assertSame('P2 – High', priority_label('high'));
        $this->assertSame('P3 – Medium', priority_label('medium'));
        $this->assertSame('P4 – Low', priority_label('low'));
    }

    public function testResolutionNeedsFiftyWords(): void
    {
        $this->assertSame(50, RESOLUTION_MIN_WORDS);
        $this->assertSame(0, word_count("   \n "));
        $this->assertSame(3, word_count("Replaced  the\ncable."));
        $this->assertSame(50, word_count(str_repeat('word ', 50)));
    }

    public function testBothTicketNumberFormatsAreAccepted(): void
    {
        foreach (['PMSG-2026-000123', 'INC-2026-0001', 'SRE-2026-0042', 'ARE-2027-12345'] as $ok) {
            $this->assertTrue(valid_reference_format($ok), $ok);
        }
        foreach (['INC-2026-1', 'inc-2026-0001', 'INC-26-0001', "INC-2026-0001'--", ''] as $bad) {
            $this->assertFalse(valid_reference_format($bad), $bad);
        }
    }

    public function testEachTypeCountsOnItsOwn(): void
    {
        // The counter table comes with migration 013; create it here if the real database has not run 013 yet.
        db()->exec('CREATE TABLE IF NOT EXISTS ticket_counters (prefix VARCHAR(10) NOT NULL, year SMALLINT UNSIGNED NOT NULL,
                    last_number INT UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (prefix, year)) ENGINE=InnoDB');
        db()->exec('DELETE FROM ticket_counters');
        $this->assertSame('INC-2027-0001', next_type_reference('incident', 2027));
        $this->assertSame('INC-2027-0002', next_type_reference('incident', 2027));
        $this->assertSame('SRE-2027-0001', next_type_reference('service', 2027));
        $this->assertSame('ARE-2027-0001', next_type_reference('access', 2027));
        $this->assertSame('INC-2028-0001', next_type_reference('incident', 2028), 'numbers start again each year');
        $this->assertSame('INC-2027-0003', next_type_reference('incident', 2027));
    }

    public function testCreateTicketFieldsAreChecked(): void
    {
        [$v, $err] = read_process_fields(['contact_number' => ' 0917 123 4567 ', 'affected_user' => 'Ana Cruz',
                                          'affected_asset' => 'Laptop DCI-0457', 'device_name' => 'DCI-PC-0457']);
        $this->assertSame([], $err);
        $this->assertSame('0917 123 4567', $v['contact_number']);
        $this->assertSame([], read_process_fields([])[1], 'all four are optional');
        $this->assertArrayHasKey('contact_number', read_process_fields(['contact_number' => 'call me'])[1]);
        $this->assertArrayHasKey('contact_number', read_process_fields(['contact_number' => '12'])[1]);
        $this->assertSame([], read_process_fields(['contact_number' => '+63 2 8123-4567'])[1]);
        $this->assertArrayHasKey('device_name', read_process_fields(['device_name' => str_repeat('x', 121)])[1]);
    }

    public function testEveryStatusIsExplained(): void
    {
        foreach (TICKET_STATUSES as $s) {
            $this->assertArrayHasKey($s, STATUS_DESCRIPTIONS, $s);
            $this->assertStringNotContainsString('_', status_label($s), "{$s} has a plain-words label");
        }
        foreach (PROCESS_STATUSES as $s) {
            $this->assertContains($s, ACTIVE_STATUSES, "{$s} is still being worked on");
            $this->assertContains('resolved', STAFF_TRANSITIONS[$s], "{$s} can be resolved");
        }
    }

    public function testEscalationTiers(): void
    {
        $this->assertSame(['tier2', 'tier3', 'tier4', 'tier5'], array_keys(ESCALATION_TIERS));
        $this->assertSame(['tier4', 'tier5'], TOP_MANAGEMENT_TIERS);
        $this->assertSame('Tier 3 – IT Manager/Admin', escalation_level_label('tier3'));
        $this->assertSame('Level 3 – IT Manager/Admin', escalation_level_label('manager'), 'tickets escalated before 013');
        $this->assertSame('—', escalation_level_label(null));
    }
}
