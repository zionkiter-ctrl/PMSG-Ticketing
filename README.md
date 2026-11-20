# PMSG Ticketing

Centralized IT support ticketing system. Stand-alone PHP + MariaDB/MySQL, no framework.

- **Plan, phases and data model:** [PLAN.md](PLAN.md)
- **Rules every change must follow:** [RULES.md](RULES.md)

Current stage: Phase 2 complete. Employees raise tickets with attachments and follow them;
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

Uploads of 5 × 10 MB need `post_max_size` ≥ 60M. The included `.htaccess` sets this when PHP runs as
an Apache module (XAMPP). With PHP-FPM, set `upload_max_filesize = 11M` and `post_max_size = 60M` in `php.ini`.

## How accounts work

- Only an admin can create accounts. There is no public sign-up.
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

- [ ] HTTPS only
- [ ] Dedicated MySQL user (not `root`) with a strong password in `config.php`
- [ ] `setup.php` deleted
- [ ] `config.php` not in any public repository
- [ ] `display_errors = Off` in `php.ini`
- [ ] Daily database backup scheduled and one restore tested
- [ ] `storage_path` outside the web root and included in backups
- [ ] QA test accounts (`qa.*@dcicompany.com`) deactivated

## Folder layout

```
ticketing/
  config.php             settings
  index.php login.php logout.php change_password.php dashboard.php keepalive.php setup.php
  config.example.php     template for config.php (the one to commit)
  admin/users.php        user management (admin only)
  tickets/               new, mine, view, queue (IT staff), download (attachments, permission-checked)
  lib/                   tickets.php (rules, workflow, permissions), uploads.php (file checks, storage)
  includes/              bootstrap (headers, session, DB), helpers, header, footer, ticket_ui (badges etc.)
  assets/                style.css (design tokens, light/dark), app.js (progressive enhancement)
  database/              schema.sql (fresh install), migrations/ (upgrades)
  PLAN.md RULES.md
```
