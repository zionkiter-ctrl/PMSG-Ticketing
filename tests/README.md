# Automated tests

Checks the rules that must never break: who may see and work which ticket, the ticket status workflow,
due times in office hours (weekends, holidays, after closing), passwords, company emails, the priority matrix
and the Roles & permissions "needs" rule.

## Run them

From the project folder (development PC only; MySQL must be running):

```
C:\xampp\php\php.exe vendor\bin\phpunit
```

`OK (35 tests, …)` means every rule holds. A failure names the test and shows expected vs. actual.
Run them after every change to `lib/` or `includes/helpers.php`, and before every commit that touches rules.

First time on a new PC: `composer install` (PHPUnit is a development-only package; the live site does not
need it).

## Your data is safe

The tests use their own database, `<your database>_test` (e.g. `ticketing_test`), which `tests/bootstrap.php`
deletes and rebuilds on every run from the real database's **table structure** only. No row of the real database
is read or changed, except the list of migrations that have run. The MySQL user needs permission to create and drop
that `_test` database (root on XAMPP has it).

Every run uses fixed settings: office Monday–Friday 08:00–17:00, one holiday on Monday 14 June 2027, and the
built-in default permissions and priority matrix, so results do not depend on the Settings or Roles & permissions pages.

## Files

| File | Checks |
| --- | --- |
| `SlaTest.php` | Adding office minutes, measuring office minutes, due times per priority |
| `AccessTest.php` | Requester / team agent / all-teams agent / admin access, approval gate, closed tickets |
| `StatusTest.php` | The `STAFF_TRANSITIONS` workflow table |
| `RulesTest.php` | Passwords, company email, priority matrix, permission "needs" rule, admins always allowed |
