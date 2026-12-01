<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Smaller rules: passwords and company email (includes/helpers.php), the priority matrix and the
// Roles & permissions "needs" rule (lib/tickets.php, lib/permissions.php).
final class RulesTest extends TestCase
{
    public function testPasswordRules(): void
    {
        $this->assertNull(password_problem('orange river bicycle', 'juan@dcicompany.com'));
        $this->assertNotNull(password_problem('short1!', ''), 'too short');
        $this->assertNotNull(password_problem(str_repeat('ab', 70), ''), 'over 128');
        $this->assertNotNull(password_problem('aaaaaaaaaaaa', ''), 'repetitive');
        $this->assertNotNull(password_problem('juandelacruz99', 'juandelacruz@dcicompany.com'), 'contains the email name');
        $this->assertNotNull(password_problem('password123', ''), 'common word');
        $this->assertNotNull(password_problem('dcicompany1', ''), 'company name');
    }

    public function testCompanyEmailOnly(): void
    {
        $this->assertTrue(valid_company_email('Someone@DCIcompany.com'));
        $this->assertFalse(valid_company_email('someone@gmail.com'));
        $this->assertFalse(valid_company_email('someone@dcicompany.com.evil.net'));
        $this->assertFalse(valid_company_email('not an email'));
    }

    public function testDefaultPriorityMatrix(): void
    {
        $this->assertSame('critical', priority_from('high', 'high'));
        $this->assertSame('low', priority_from('low', 'low'));
        $this->assertSame('medium', priority_from('medium', 'medium'));
        $this->assertSame('medium', priority_from('nonsense', 'high'), 'unknown answers fall back to medium');
        foreach (LEVELS as $i) {
            foreach (LEVELS as $u) {
                $this->assertContains(priority_from($i, $u), TICKET_PRIORITIES, "{$i}/{$u}");
            }
        }
    }

    public function testAPermissionNeedsItsViewBox(): void
    {
        $out = permission_normalize('ITG', ['reports.view' => false, 'reports.export' => true]);
        $this->assertFalse($out['reports.export'], 'Export without View is switched off');
        $out = permission_normalize('ITG', ['reports.view' => true, 'reports.export' => true]);
        $this->assertTrue($out['reports.export']);
    }

    public function testAdminsAlwaysHaveEveryPermission(): void
    {
        $admin = ['id' => 1, 'role' => 'admin', 'support_group' => null];
        foreach (array_keys(permission_cells('ITG') + permission_cells('employee')) as $perm) {
            $this->assertTrue(user_can($admin, $perm), $perm);
        }
        $this->assertFalse(user_can(null, 'tickets.view'), 'signed-out');
    }
}
