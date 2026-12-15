<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../includes/ticket_ui.php';   // priority_badge()

// Traffic light priorities (2026-12-15): the default colours, a colour changed on the Settings page, the colour
// filter of the ticket lists, the badge (always with text) and the Settings page's check of the colours.
final class TrafficLightTest extends TestCase
{
    protected function tearDown(): void
    {
        db()->exec("DELETE FROM settings WHERE setting_key LIKE 'priority\\_light.%'");
        saved_settings(true);
    }

    public function testDefaultColours(): void
    {
        $this->assertSame(['critical' => 'red', 'high' => 'red', 'medium' => 'yellow', 'low' => 'green'], priority_lights());
        $this->assertSame(['critical', 'high'], light_priorities('red'));
        $this->assertSame(['medium'], light_priorities('yellow'));
        $this->assertSame(['low'], light_priorities('green'));
    }

    public function testFilterValues(): void
    {
        $this->assertSame(['critical', 'high'], priority_filter_values('red'));
        $this->assertSame(['low'], priority_filter_values('low'));
        $this->assertSame([], priority_filter_values('purple'), 'unknown values are ignored');
        $this->assertSame([], priority_filter_values("high' OR 1=1"));
        $opts = priority_filter_options();
        $this->assertSame('Red (P1 + P2)', $opts['red']);
        $this->assertSame('Green (P4)', $opts['green']);
        $this->assertSame('P3 – Medium', $opts['medium']);
    }

    public function testSavedColourWins(): void
    {
        db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)')->execute(['priority_light.high', 'yellow']);
        saved_settings(true);
        $this->assertSame('yellow', priority_light('high'));
        $this->assertSame(['critical'], light_priorities('red'));
        $this->assertSame(['high', 'medium'], priority_filter_values('yellow'));
        $this->assertSame('Yellow (P2 + P3)', priority_filter_options()['yellow']);
    }

    public function testBadSavedValueFallsBackToDefault(): void
    {
        db()->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)')->execute(['priority_light.low', 'blue']);
        saved_settings(true);
        $this->assertSame('green', priority_light('low'));
    }

    public function testBadgeAlwaysHasText(): void
    {
        $html = priority_badge('critical');
        $this->assertStringContainsString('badge-light-red', $html);
        $this->assertStringContainsString('P1 – Critical', $html);
        $this->assertStringContainsString('title="Red: urgent"', $html);
        $this->assertStringContainsString('badge-light-green', priority_badge('critical', 'green'), 'preview colour');
        $this->assertStringContainsString('badge-light-red', priority_badge('critical', 'nonsense'), 'bad preview colour ignored');
    }

    public function testSettingsPageChecksColours(): void
    {
        [$values, $errors] = settings_validate(['priority_light' => ['critical' => 'red', 'high' => 'pink', 'medium' => 'yellow']]);
        $this->assertSame('red', $values['priority_light.critical']);
        $this->assertArrayHasKey('priority_light.high', $errors, 'pink is refused');
        $this->assertArrayHasKey('priority_light.low', $errors, 'missing is refused');
        $this->assertArrayNotHasKey('priority_light.medium', $errors);
        $this->assertSame('P2 – High colour', setting_name('priority_light.high'));
        $this->assertSame('Yellow', setting_describe('priority_light.high', 'yellow'));
    }
}
