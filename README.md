# PMSG Ticketing

Centralized IT support ticketing system. Stand-alone PHP + MariaDB/MySQL, no framework.

- **Plan, phases and data model:** [PLAN.md](PLAN.md)
- **Rules every change must follow:** [RULES.md](RULES.md)

Current stage: Phase 2 complete, plus request types, approval by the IT Manager/Admin, four support teams
(ITG, CCG, TSG, IMS), the sign-in redesign and self-service password reset (migrations 004–007); Phase 3 started
(email queue). Employees raise tickets with attachments and follow them;
IT staff work a queue, assign, reply, add internal notes and move tickets through the workflow.
Email notifications arrive in Phase 3. Changes per phase: [CHANGELOG.md](CHANGELOG.md).

Requires PHP 8.1+ (Argon2id support recommended) and MariaDB 10.4+ or MySQL 8. XAMPP for Windows includes both.

## Install on a laptop with XAMPP (fresh install)

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy this `ticketing` folder into `C:\xampp\htdocs\`.
3. Open `http://localhost/phpmyadmin`, **SQL** tab, paste all of `database\schema.sql`, click **Go**.
4. Open `http://localhost/ticketing/setup.php` and create the first admin account.
   (It only works while there are no accounts.)
5. **Delete `setup.php`.**
6. Open `http://localhost/ticketing/` and sign in.

## Upgrading an existing install

Run each file in `database\migrations\` that is not yet listed in the `schema_migrations`
table, in number order, in the phpMyAdmin **SQL** tab. Everyone is signed out once after
upgrading to 002 (the session cookie name changed). 003 adds tickets and seeds starter
departments and categories (edit them in phpMyAdmin until the Phase 5 admin screens).

**Quickest way for 004 + 005:** open `database\paste_004_005.sql`, copy everything, paste it into
phpMyAdmin → `ticketing` → **SQL** → Go. It is safe to run more than once. Then, in Users, set each
employee's department (ITG, CCG, TSG or IMS) and each agent's support team.

**006 (Forgot password by email code):** paste `database\migrations\006_password_reset.sql` the same way,
then add the `reset_*` and `mail` settings from `config.example.php` to `config.php`.

**007 (four teams, IT Manager/Admin):** back up first (Export → Quick → SQL → Go), then paste
`database\migrations\007_four_teams.sql`. Add the `office_*` and `retention` settings from `config.example.php`.

**008 to 012** (drafts, Phase 4, Settings page, merge + saved replies, Roles & permissions): back up first (Backups
page → Back up now, or Export), then import each file. Until a migration has run, the features that need it stay
hidden. 012 starts every role with the access it already had.

After upgrading to Phase 2, also add the new settings from `config.example.php`
(`timezone`, `ticket_prefix`, `tickets_per_page`, `sla_targets`, `storage_path`, `upload_max_mb`,
`upload_max_files`) to your `config.php`.

## Settings (`config.php`)

| Setting | What it does |
| --- | --- |
| `app_name`, `company_domain` | Name shown in the app; only `@company_domain` emails can sign in |
| `base_url` | Folder the app is served from (`/ticketing` for the steps above) |
| `db` | MySQL host, name, user and password |
| `session_idle_minutes`, `session_max_hours` | Sign-out after inactivity / after this long in total |
| `max_failed_logins`, `max_failed_per_ip`, `lockout_minutes` | Sign-in throttling per email and per IP |
| `min_password_len`, `temp_password_hours` | Password length; how long a temporary password works |
| `timezone` | Used by PHP **and** the database connection, so times always agree |
| `ticket_prefix`, `tickets_per_page` | Reference prefix (`PMSG-2026-000123`); rows per list page |
| `sla_targets` | First-response and resolution targets per priority, in minutes |
| `storage_path` | Upload folder. **Must be outside the web root** (default `C:\xampp\ticketing-storage`); the app refuses to store files inside it |
| `upload_max_mb`, `upload_max_files` | Per-file size limit and files per ticket or reply |
| `reset_code_minutes`, `reset_code_attempts`, `reset_max_per_email`, `reset_max_per_ip` | Forgot-password code lifetime, wrong tries allowed, codes per email / per IP per hour |
| `office_days`, `office_start`, `office_end`, `sla_office_targets`, `auto_close_days`, `drafts_keep_days` | Defaults only: the IT Manager/Admin changes these on the **Settings** page (saved values win) |
| `locations` | Suggestions for the "Location" box on new tickets (**demo list: replace with the real sites**) |
| `retention` | How long data is kept (Philippine Data Privacy Act); the clean-up job only counts until confirmed |
| `backup_path`, `backup_keep`, `mysql_bin` | Daily backups (Backups page): folder **outside the web root**, how many to keep, where `mysqldump` is |
| `mail` | Outgoing email. `transport` `file` = test mode (emails saved in `<storage_path>\mail`); `smtp` = really send, using `host`, `port`, `encryption`, `username`, `password`, `from_email`, `from_name` |

### Before real email is set up (test mode)

Nothing is sent. Every email is saved instead, and admins read it in the app under **Test mailbox**.
Demo of "Forgot password?": request a code as the employee (private window), open Test mailbox as admin,
read the code, type it in. The Test mailbox disappears when `transport` becomes `smtp`.

### Sending email for real

1. In `config.php` → `mail`, fill in `host`, `port`, `encryption`, `username`, `password`, `from_email`
   (Microsoft 365: `smtp.office365.com`, 587, `tls`), then set `'transport' => 'smtp'`.
2. Recommended: in Windows Task Scheduler, run every 5 minutes
   `C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\run.php`. It sends queued email (and retries failures),
   sends "due soon" / "overdue" notices, closes resolved tickets nobody answered (`auto_close_days`), and once a day
   removes old technical data. (`cron\send_email.php` alone still works for email only.)
3. Third-party code is installed with Composer: `composer install` in this folder creates `vendor\` (PHPMailer).

Uploads of 5 × 10 MB need `post_max_size` ≥ 60M. The included `.htaccess` sets this when PHP runs as
an Apache module (XAMPP). With PHP-FPM, set `upload_max_filesize = 11M` and `post_max_size = 60M` in `php.ini`.

## How accounts work

- Only an admin can create accounts. There is no public sign-up.
- People sign in with email and password only. The account decides where they land: employees and
  IT Manager/Admin on the dashboard, agents of ITG, CCG, TSG and IMS on their team's queue.
- Every employee belongs to one department (ITG, CCG, TSG or IMS), set by the admin. Each department
  has its own colours in the app; ITG agents see blue and CCG agents teal.
- "Remember me" on the sign-in page only remembers the email address on that device (90 days).
- "Forgot password?" emails a 6-digit code to the account's work email (valid 15 minutes, once), then the person
  chooses a new password. Anyone who can't open their email can still ask the IT administrator to reset it in Users.
- New or reset accounts get a random temporary password, shown once to the admin. It expires
  after `temp_password_hours` and must be changed at first sign-in.
- Changing or resetting a password, or deactivating an account, signs that person out on every device.
- An admin cannot deactivate, demote or reset their own account from the Users page.

## Security summary

Argon2id password hashes (upgraded automatically at sign-in) · prepared statements everywhere ·
CSRF token on every form, POST-only sign-out · per-email and per-IP throttling · strict
sessions with idle and absolute timeouts · Content-Security-Policy without inline script/style,
`no-store` caching, HSTS on HTTPS · audit log of security events · errors logged, never shown.
Full rules: [RULES.md §4](RULES.md).

## Go-live checklist

Security
- [ ] HTTPS only (a certificate on the server; then the app also sends HSTS)
- [ ] Two-factor sign-in for staff (module 8, deferred until go-live)
- [ ] Dedicated MySQL user (not `root`) with a strong password in `config.php`. Grant it everything on `ticketing`
      **and** on `ticketing_restorecheck` (the backup's restore test creates and drops that database)
- [ ] `setup.php` deleted
- [ ] `config.php` not in any public repository
- [ ] `display_errors = Off` in `php.ini`
- [ ] QA test accounts (`qa.*`, `emp*`, `itg2`, `tsg1`, `allteams` @dcicompany.com) deactivated in User Management
- [ ] The 9 test accounts from `seed_test_accounts.sql` (`admin@`, `*Sup@`, `Emply*@`) given new passwords or
      deactivated (their passwords were shared in writing, and the admin one is shorter than the 10-character rule)
- [ ] Admin → Roles & permissions reviewed: Employees and the IT Support Team have only what they need

Data
- [ ] Backups page shows a working backup made today, and `backup_path` points to another drive or a folder
      OneDrive copies (a backup on the same disk does not survive a broken disk)
- [ ] One real restore practised on a spare PC: `php cron\restore.php <name>`
- [ ] `storage_path` outside the web root (the backups include it)
- [ ] Retention periods confirmed (`retention` in `config.php`)

Running it
- [ ] Task Scheduler runs `cron\run.php` every 5 minutes, also when nobody is signed in to Windows
      ("Run whether user is logged on or not")
- [ ] `mail` → `transport` set to `smtp` and a test "Forgot password?" email received
- [ ] Settings page: real due-time targets, office days and hours; Service levels: this year's holidays
- [ ] `locations` replaced with the real offices and sites; Help & Support contact card filled in
- [ ] Categories, departments and saved replies checked by each team lead

## Folder layout

```
ticketing/
  config.php             settings
  index.php login.php forgot_password.php reset_password.php logout.php change_password.php dashboard.php keepalive.php setup.php
  config.example.php     template for config.php (the one to commit)
  composer.json/.lock    third-party code list (PHPMailer); vendor/ is created by composer install
  admin/users.php        user management (admin only)
  admin/mailbox.php      Test mailbox: emails saved while in test mode (admin only)
  tickets/               new, mine, view, queue (IT staff), download (attachments, permission-checked)
  lib/                   tickets.php (rules, workflow, permissions), uploads.php (file checks, storage),
                         mailer.php (email queue + sending), password_reset.php (emailed reset codes)
  cron/run.php           all scheduled work: email, SLA notices, auto-close, clean-up (command line only)
  cron/send_email.php    sends / retries queued email only (command line only)
  includes/              bootstrap (headers, session, DB), helpers, header, footer, ticket_ui (badges etc.),
                         auth_brand (sign-in blue panel), icons (inline SVG icons)
  assets/                style.css (design tokens, light/dark, department colours), app.js (progressive enhancement),
                         fonts/ (DM Sans, Manrope - self-hosted, OFL), img/ (company logo)
  database/              schema.sql (fresh install), migrations/ (upgrades), paste_004_005.sql (ready to paste)
  Design/                Figma Make export and screenshots (reference only, not served to users)
  PLAN.md RULES.md
```
