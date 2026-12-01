<?php
declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Due-time maths in office hours (lib/sla.php). Office: Mon-Fri 08:00-17:00, Mon 14 June 2027 is a holiday
// (tests/bootstrap.php). June 2027: Wed 9, Thu 10, Fri 11, Sat 12, Sun 13, Mon 14 (holiday), Tue 15.
final class SlaTest extends TestCase
{
    private static function at(string $when): DateTimeImmutable
    {
        return new DateTimeImmutable($when);
    }

    public function testSettingsAreTheFixedTestOnes(): void
    {
        $this->assertSame([[1, 2, 3, 4, 5], 480, 1020], office_hours());
        $this->assertArrayHasKey('2027-06-14', holiday_dates());
    }

    public static function additions(): array
    {
        return [
            'inside the same day'               => ['2027-06-09 10:00', 60, '2027-06-09 11:00'],
            'runs past closing into next day'   => ['2027-06-09 16:30', 60, '2027-06-10 08:30'],
            'before opening starts at 08:00'    => ['2027-06-09 06:00', 30, '2027-06-09 08:30'],
            'after closing starts next morning' => ['2027-06-09 18:00', 30, '2027-06-10 08:30'],
            'skips the weekend and the holiday' => ['2027-06-11 16:00', 120, '2027-06-15 09:00'],
            'raised on Saturday'                => ['2027-06-12 12:00', 30, '2027-06-15 08:30'],
            'exactly one office day'            => ['2027-06-09 08:00', 540, '2027-06-09 17:00'],
            'one office day from mid-morning'   => ['2027-06-09 10:00', 540, '2027-06-10 10:00'],
            'five office days over a holiday'   => ['2027-06-09 09:00', 5 * 540, '2027-06-17 09:00'],
        ];
    }

    #[DataProvider('additions')]
    public function testAddOfficeMinutes(string $start, int $minutes, string $expected): void
    {
        $this->assertSame($expected . ':00', sla_time(add_office_minutes(self::at($start), $minutes)));
    }

    public static function spans(): array
    {
        return [
            'same day'                 => ['2027-06-09 09:00', '2027-06-09 12:30', 210],
            'overnight'                => ['2027-06-09 16:00', '2027-06-10 09:00', 120],
            'over weekend and holiday' => ['2027-06-11 16:00', '2027-06-15 09:00', 120],
            'all outside office hours' => ['2027-06-12 08:00', '2027-06-13 20:00', 0],
            'end before start'         => ['2027-06-10 09:00', '2027-06-09 09:00', 0],
        ];
    }

    #[DataProvider('spans')]
    public function testOfficeMinutesBetween(string $from, string $to, int $expected): void
    {
        $this->assertSame($expected, office_minutes_between(self::at($from), self::at($to)));
    }

    public function testAddingThenMeasuringGivesTheSameMinutes(): void
    {
        $start = self::at('2027-06-10 15:20');
        foreach ([1, 45, 100, 539, 541, 1500, 4000] as $m) {
            $this->assertSame($m, office_minutes_between($start, add_office_minutes($start, $m)), "{$m} minutes");
        }
    }

    public function testDueTimesFollowThePriorityTargets(): void
    {
        foreach (TICKET_PRIORITIES as $p) {
            [$resp, $res] = sla_minutes($p);
            $this->assertGreaterThan(0, $resp, $p);
            $this->assertGreaterThanOrEqual($resp, $res, "{$p}: resolved is never due before the first reply");
            [$dueResp, $dueRes] = office_due_times('2027-06-09 09:00:00', $p);
            $this->assertSame($resp, office_minutes_between(self::at('2027-06-09 09:00'), self::at($dueResp)), $p);
            $this->assertSame($res, office_minutes_between(self::at('2027-06-09 09:00'), self::at($dueRes)), $p);
        }
    }

    public function testMoreUrgentNeverGetsMoreTime(): void
    {
        $prev = null;
        foreach (TICKET_PRIORITIES as $p) {   // most urgent first
            $now = sla_minutes($p);
            if ($prev !== null) {
                $this->assertGreaterThanOrEqual($prev[1], $now[1], "{$p} resolution");
            }
            $prev = $now;
        }
    }
}
