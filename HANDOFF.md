# Handoff — PMSG Ticketing (state at 2026-11-23)

Read this first, then PLAN.md (§6 phases, §8 open items), RULES.md and the top of CHANGELOG.md.

## 1. Where we are

| Done | Commit |
| --- | --- |
| Phases 0–2 (auth, users, core ticketing) | `ea9129a` |
| Sign-in redesign from Figma, request types + approval, departments + colours, password reset by emailed code, email queue, Test mailbox | `f9975bb` |
| 4 support teams (ITG, CCG, TSG, IMS), IT Manager/Admin merged role, Figma reset flow, fixes | `7d04c4e` |
| Polish: "support team" wording, PLAN.md updated | `7b5a27a` |
| **Step C: Figma app layout** (sidebar per role, top bar, fonts, stat cards) | `8a56381` |

Live database (`ticketing`, XAMPP MariaDB) has migrations **001–007** applied. Working tree clean after the handoff commit.

**Next: Phase 3 — notifications** (bell with unread count, notifications page, pop-ups, emails through the queue).
The `notifications` table already exists (migration 007). Email sending (`lib/mailer.php`, `email_queue`,
`cron/send_email.php`, test mode + `admin/mailbox.php`) is already built.

## 2. How the user wants to work (important)

- **One step at a time.** Before each step: compare with the matching **Figma** screens in `Design/`
  (`figma-export/src/*.tsx`, `screens/*.png`), list differences, **stop and wait for OK**.
- **Database changes: tell the user first.** The user runs SQL themselves in phpMyAdmin (paste the migration file).
  Remind them to **back up first** (Export → Quick → SQL → Go). Running SQL on the live DB from the agent is blocked.
- After each step: tell the user **what to test**, in short numbered steps. Keep reports short, use tables.
- Commit a **save point** after each tested step (Git name is set). Never commit `config.php`, `vendor/`, `database/backups/`.
- Plain language; the user is not deeply technical.

## 3. Decisions already made

- Roles: **Employee**, **Agent** (team ITG/CCG/TSG/IMS or all), **IT Manager/Admin** (`admin`; approves requests,
  nobody approves their own). Figma's per-department "People Manager" is NOT used.
- Every employee belongs to a department (ITG, CCG, TSG, IMS); colours: blue, teal, purple, orange; admin navy.
- Sign in with email + password only; role decides the landing page (`home_for()`).
- Password reset: 6-digit code by email (15 min, 5 tries, 3/hour per email, 10/hour per IP).
- No SMTP yet → **test mode**: emails saved to `<storage_path>\mail`, admins read them in **Test mailbox**.
- Notification recipients (approved table): PLAN.md §6 Phase 3.
- Phase 4 workflow (decided, not built): Impact × Urgency priority; Location + Justification fields;
  Escalated + Reopened statuses; auto-assignment with acceptance **kept as built** (claim/assign) for now.
- Office hours Mon–Fri 08:00–17:00 Asia/Manila; retention defaults in `config.php` (`retention`), clean-up job in Phase 4.
- TSG/IMS categories are a **draft** (migration 007) until their heads confirm.

## 4. Code map (what matters for Phase 3)

| File | Notes |
| --- | --- |
| `includes/header.php` | Figma shell. **All its variables are prefixed `$nav…`** (it runs in the page scope; a clash broke pages once). Menu per role in `$navMenu`; badges computed here. Bell goes in the top bar (`.topbar`, before `.profile-menu`). |
| `includes/footer.php` | Closes `.app-main` when `$shell`. |
| `lib/tickets.php` | All ticket rules/permissions/workflow (`create_ticket`, `add_reply`, `assign…`, `decide_approval`, `reopen_ticket`, status changes). Notification hooks go where these record `ticket_events`. |
| `lib/mailer.php` | `mail_queue()`, `mail_process_queue()`, `redirect_and_send_mail()`, mailbox readers. |
| `assets/style.css`, `assets/app.js` | Tokens at the top; shell section "App shell"; no inline JS/CSS (CSP). |
| `includes/icons.php` | Lucide SVG icons (`icon('bell')` must be added). |
| Figma refs | `figma-export/src/shell.tsx` (Topbar bell dropdown, `noticeTitle`, `kindIcon`), `src/pages/Common.tsx` (`NotificationsPage`), `src/store.tsx` (who gets which notice), `screens/notification.png` (toast). |

## 5. Rules that must hold (RULES.md)

PDO prepared statements; CSRF on every POST (reset pages use the cookie token `reset_csrf_*`); escape output with
`e()`; 404 (not 403) for records a user may not see; Post/Redirect/Get; `audit()` for security events; migrations
additive and safe to run twice (also update `schema.sql`); no inline scripts/styles; pages never wait for SMTP.

## 6. How to test (what worked)

1. Copy the live DB to a throwaway DB (`mysqldump` → `ticketing_resettest`), apply any new migration to it twice.
2. Copy the app to the scratchpad (robocopy, excluding `Design`, `database`, `.git`), point its `config.php` at the
   test DB and a scratch `storage_path`. **Write config without a BOM** (`[IO.File]::WriteAllText` + UTF8 no BOM).
3. Run `php -d error_reporting=E_ALL -S 127.0.0.1:8765` with stderr redirected to a log; **check the log for
   PHP warnings** (that caught the header variable clash).
4. PHP-curl end-to-end scripts + browser screenshots (browser-automation skill). Check 390 px width, dark mode.
5. Drop the test DB and delete the copy afterwards.

Pitfalls seen: PowerShell `@(@('a','b'))` flattens single pairs — never use array-of-pairs replacement scripts
(it corrupted 4 files once; restored from Git). Prefer the Edit tool. `git checkout` of files may be blocked by the
safety check; confirm with `git diff` first.

## 7. Open items (waiting on others)

TSG/IMS heads: confirm categories · IT head: confirm retention · SMTP details for real email ·
final integration with **Oscar** (the construction company's system) · before go-live: delete `setup.php`,
deactivate QA accounts, HTTPS, dedicated DB user, scheduled backups, Task Scheduler for `cron/send_email.php`.
