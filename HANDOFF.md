# Handoff — PMSG Ticketing (updated 2026-11-25)

Read this first, then PLAN.md (§6 phases, §8 open items), RULES.md, the top of CHANGELOG.md and **UI-REVIEW.md**.

## 1. Where we are

| Done | Commit |
| --- | --- |
| Phases 0–2 (auth, users, core ticketing) | `ea9129a` |
| Sign-in redesign, request types + approval, departments, password reset by emailed code, email queue, Test mailbox | `f9975bb` |
| 4 support teams (ITG, CCG, TSG, IMS), IT Manager/Admin merged role | `7d04c4e` |
| Step C: Figma app layout (sidebar per role, top bar, fonts, stat cards) | `8a56381` |
| **This session (UI round, Phase 3 paused):** | |
| Sign-in page polish (always light, field errors, busy spinner, compact messages) | `f704db4` |
| Light/dark **switch** in the profile menu (pill toggle, cookie `pmsg_theme`, no flash) | `5bc7102` |
| Sidebar **icon rail**: opens on hover/focus, pushes the page, 📌 pin (cookie `pmsg_sidebar_pin`) | `02c3321` |
| Employee dashboard: 6 stat cards, recent tickets, status ring chart, quick-access cards, "Needs your attention" | `ed3dc2e` … `35535df` |
| **Saved drafts** (migration **008** `ticket_drafts`; Save as draft, My Tickets → Drafts, dashboard card) | `9ab11c6` |
| FAQs page (`help.php`, sidebar "FAQs"), **Back** buttons, phone search icon | `35535df`, `d96138f` |
| List meta line with team badges, compact phone cards, staff dashboards in the new style | `ba5f5a3` |
| "Needs your attention" for staff too, always shown ("You're all caught up") | `5179416` |
| UI/UX review list saved for later | `18997b1` (UI-REVIEW.md) |

Live database (`ticketing`, XAMPP MariaDB) has migrations **001–011** applied (008 and 009 run by the user on 2026-11-23, 010 `settings` and 011 `merge_canned` on 2026-11-29).
**012 `role_permissions`** (Roles & permissions page, 2026-12-01) is written and tested on a copy; the user runs it
after a backup. On 2026-12-01 the user emptied the live data (`database/reset_all_data.sql`) and added 9 test
accounts (`database/seed_test_accounts.sql`, both kept out of git): admin@, ITGSup@ / CCGSup@ / TSGSup@ / IMGSup@
(agents; IMG = the IMS team), EmplyITG@ / EmplyCCG@ / EmplyTSG@ / EmplyIMG@ (employees).
Working tree clean after this handoff commit.

## 1b. Setup on this PC (done 2026-11-24)

- `config.php` (never committed) has `'app_url' => 'http://localhost/ticketing'` (link in emails) and a **demo**
  `'locations'` list (8 made-up offices/sites, marked DEMO; replace with real ones). Both are in `config.example.php`.
- Windows scheduled task **"PMSG cron"**: every 5 minutes, no end date, `C:\xampp\php\php-win.exe` (no console
  window) `C:\xampp\htdocs\ticketing\cron\run.php`, start in the app folder; may run on battery and keeps running
  when switching to battery; catches up after sleep; no overlapping runs; 10-minute limit; runs as the signed-in
  user (only while signed in). First run 2026-11-24 01:06: Last Run Result 0, clean-up marker written
  (`ticketing-storage\last_cleanup.txt`), sent 2 "Overdue" notices (PMSG-2026-000030).
  Turn off: `Disable-ScheduledTask -TaskName 'PMSG cron'` (back on: `Enable-ScheduledTask`).
  Remove: `Unregister-ScheduledTask -TaskName 'PMSG cron' -Confirm:$false`.
- **Backups (module 9)**: the same task makes one restore-tested backup a day into `C:\xampp\ticketing-backups`
  (`backup_path` in config.php; keep 30). Admin page `admin/backups.php` ("Back up now"). Restore only on the
  server: `C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\restore.php [name]` (type RESTORE).

## 1c. Remaining modules (agreed 2026-11-24, one module at a time, stop for review after each)

The user's brief: every role does its whole job from sign-in to closed ticket. Inventory and lifecycle were checked
against the code: the agent queue, ticket handling, approvals, dashboards, users, reports and service levels already
work. Remaining modules in the agreed order (PLAN.md §6b keeps the same list with sizes):

| # | Module | State |
| --- | --- | --- |
| 1 | Move a ticket to another team + resolve with a solution note | **Done** (see CHANGELOG "Module 1") |
| 2 | Design pass on the staff pages (Queue first, Approvals, Users, Reports, Service levels, Notifications, staff dashboard) | **Done** (CHANGELOG "Module 2") |
| 3 | Live bell count (passive poll, like the chat) | **Done** (CHANGELOG "Module 3") |
| 4 | Categories + departments admin | **Done** (CHANGELOG "Module 4") |
| 5 | User management polish (edit name/email, search) | **Done** (CHANGELOG "Module 5") |
| 6 | Audit log viewer | **Done** (CHANGELOG "Module 6") |
| 7 | Settings page (SLA targets, office hours, auto-close) — **migration**, show first | **Done** (migration 010; CHANGELOG "Module 7") |
| 8 | Two-factor sign-in for staff — **migration**, show first | **Deferred** by the user 2026-11-29 (still in testing): do before real go-live / internet access |
| 9 | Backups + tested restore | **Done** (no migration; CHANGELOG "Module 9") |
| 10 | Merge duplicates, canned replies — **migrations** | **Done** (migration 011; CHANGELOG "Module 10") |
| 11 | Quality pass (tests, static analysis, security, accessibility) | **Done** 2026-11-30 (CHANGELOG "Module 11") |
| 12 | Roles & permissions page (asked for 2026-12-01; per team since the same day) — **migration 012** | **Done**; the user ran the FIRST 012, must run the updated 012 (safe over the first) |

Module 1 rules (lib/tickets.php): `resolve_ticket()` — resolving always needs a public solution note (10+ characters);
`change_status(..., 'resolved')` refuses without it; `add_reply(..., 'resolved')` is the note (never internal); the
note is recorded by a `solution_note` event (comment id) and found by `resolution_note()`. `transfer_ticket()` —
moves to the team of the chosen category, New and unassigned, keeps due times, reason as an internal note, clears
escalation; into an approval category that was never approved it goes to Waiting for approval (clock starts again)
and the mover may not approve it (`moved_into_approval_by()`). Notification type `transferred`.

Testing note: the throwaway copy needs extra test-only agents for the older suites (`itg2` ITG, `tsg1` TSG,
`allteams` all teams). The live priority matrix was customised on 2026-11-23 (high + high = High), so the old
Phase 4 check "high + high = critical" no longer applies to the live data.

## 2. What is next (the user decides — ask first)

The user said: **add features now, polish the UI later** from UI-REVIEW.md. Candidate features, none started:

1. ~~**Phase 3 – notifications**~~ — **done** (a)–(f): `lib/notifications.php` (who/what, email text, read/mark),
   `includes/notification_ui.php`, bell in `header.php`, `notifications.php`, pop-ups (flash → toast), dashboard
   panel. Open: live bell count without reload (must not refresh the idle timer).
2. ~~**"Yes, it's fixed"** on resolved tickets (UI-REVIEW E2)~~ — **done** (see CHANGELOG). The CSAT star rating
   from Figma waits for Phase 4.
3. ~~Phase 4~~ — **done** (migration **009**, run by the user 2026-11-23): rating, auto-close + clean-up,
   office-hours SLA, Impact × Urgency, Location, Justification, Escalated / Reopened, Service Levels page, and
   **Reports** (`admin/reports.php`, CSV).
4. ~~Employee helpers (2026-11-24)~~ — **done**: Part B `fa4ddd4` (unread updates on My Tickets, **My Profile**
   `profile.php` read-only, **progress tracker** on the ticket page) and Part C (attachments by drag-and-drop and
   Ctrl+V paste with a file list, warning before leaving unsent text on new ticket / reply / reopen).
   **Help & Support contact card: NOT built** — waiting for real phone numbers / contacts from the user.
5. Candidates next (ask): UI-REVIEW polish (E1, E3–E11, 1–3, 6–10), Phase 5 (admin screens, audit log viewer, 2FA,
   backups), live bell count, Knowledge Base (Phase 7). Figma "Messages" (chat) was not wanted so far: ticket
   replies keep the record.

## 2b. Waiting on the user (to-do list given 2026-11-30)

- **Test plan:** TEST-PLAN.md (2026-12-02) - what to test and how, by role; the user works through it.
- **Auto-assign by expertise (built 2026-12-02, needs migration 015).** The user chose: expertise on the user
  (several specialists per category, least busy gets it), the starting mapping in 015 for itghardware@, itgsoftware@,
  itgnetwork@, itgmicrosoft@, fallback = stay in the team queue, approval tickets assigned when approved.
  lib/expertise.php; Expertise list on User Management. **Run 015** in phpMyAdmin after a backup, then TEST-PLAN 4.15-4.19.

0. **Run migration 016** (`016_agent_away.sql`, after a backup) for "Away until". 015 has run (checked 2026-12-02).
   Earlier: **Run migration 015** (`015_agent_expertise.sql`, after a backup). Earlier: **Run migrations 013 then 014** (`014_knowledge_assets.sql`: knowledge base and assets). Then add the real assets
   (Assets page) and review the twelve starting articles (Knowledge Base page).
   Earlier: **Run migration 013** (`database/migrations/013_process_map.sql`, IT Ticketing Process Map) in phpMyAdmin after
   a backup; then fill in Settings > Top Management. Open questions from the workbook review (2026-12-01): People
   Manager approval, approval for incidents, Change Request steps/categories, Oscar link, RACI for service / access,
   expert levels L1–L5, and the workbook's own mistakes ("hh" status = Pending vendor, ">15 mins" means "within",
   Network / Microsoft / Other access examples are copies of one list, Stage 2 vs Stage 3 "adjust escalation").

1. Copy backups off this PC (USB / OneDrive) or set `'backup_path'` to a OneDrive folder.
2. Keep the PC on and signed in so "PMSG cron" makes the daily backup; check a "Daily (automatic)" row appears.
3. Set the real due-time targets and office days/hours on the Settings page (Saturday was ticked in testing).
4. Help & Support contact card: real phone numbers, emails, office hours (card not built until then).
5. Real office locations to replace the 8 demo ones in `config.php` `'locations'`.
6. SMTP details (server, port, user, password) for real email; until then the Test Mailbox.
7. Confirm retention periods (tickets 3 y, attachments 1 y, audit log 2 y) or give others.
8. Yes/no: clean up the "Testing file validation rules." test ticket (5 large test files).
9. Before go-live: module 8 two-factor sign-in (deferred), HTTPS, delete `setup.php`, a database password
   (module 11 writes the full go-live checklist).

## 3. How the user wants to work (important)

- *Exception:* when the user says "build all of it and report" (as for Phase 3 b–f and Phase 4), build the batch
  without per-part OKs, then give one report (Figma table, DB change, tests, what to test). DB rules still apply.

- **One step at a time.** Before each step: compare with Figma (or the user's screenshot), say exactly what you
  will do, list questions with a recommendation, **stop and wait for OK**. The user often sends screenshots as the
  design basis — follow them closely.
- **Ask before** changing other pages or the shared layout; never make design changes on your own assumptions.
- **Database changes: tell the user first.** Write `database/migrations/NNN_name.sql` (additive, safe twice, also
  update `schema.sql`). The user runs it in phpMyAdmin (Import tab or paste) after **backing up**
  (Export → Quick → SQL → Go). The agent must not run SQL on the live DB. Code that needs a new table must stay
  hidden until the migration has run (see `drafts_available()`), because XAMPP serves the working folder live.
- After each step: short report with tables, screenshots paths, and **what to test** in numbered steps.
- Commit a **save point** when the user says OK (add a CHANGELOG entry). Never commit `config.php`, `vendor/`,
  `database/backups/`. Plain language; the user is not deeply technical.

## 4. Decisions already made

- Roles: **Employee**, **Agent** (team ITG/CCG/TSG/IMS or all), **IT Manager/Admin** (`admin`; approves requests,
  nobody approves their own). Figma's "People Manager" is NOT used.
- Every employee has a department (ITG, CCG, TSG, IMS → blue, teal, purple, orange); admin navy.
- Sign-in pages are **always light**. Signed-in pages follow the light/dark switch (default: the device setting).
- Desktop sidebar = 72 px icon rail by default; pin keeps it open. ≤ 1024 px: slide-in drawer.
- Drafts: separate table, no PMSG number, never seen by staff, attachments not kept, max 50 per person.
- Status chart and team badges use their own colour tokens (`--chart-*`, `--team-*`), light and dark.
- No SMTP yet → test mode; Phase 4 workflow items (Impact × Urgency, Location/Justification, Escalated/Reopened)
  decided but not built. TSG/IMS categories are a draft until their heads confirm.

## 5. Code map

Added 2026-11-24: `profile.php` (My Profile); `includes/ticket_ui.php` → `ticket_progress_steps()` /
`progress_tracker()` and the new `file_field()` (drop area + file list); `lib/notifications.php` →
`unread_ticket_counts()`; `assets/app.js` → attachments manager (`[data-file-field]`, uses DataTransfer, plain picker
without JS) and the unsaved-text warning (`form[data-warn-unsaved]`, value `dirty` after a validation error).


| File | Notes |
| --- | --- |
| `lib/permissions.php` | Roles & permissions: the grid (`PERMISSION_MODULES`), defaults before migration 012, `user_can()`, `role_can()`, `require_permission()`, `deny_change()`, `permissions_save()`. Admin always true. Page: `admin/roles.php`. |
| `includes/header.php` | Shell. **Variables prefixed `$nav…`** (runs in page scope). Menu per role (`$navMenu`, `$navAccount` has FAQs + Change Password). Sets `<html data-theme>` from `theme_choice()`; body class `sidebar-pinned`. |
| `dashboard.php` | All roles. `$main_class = 'page dash-page'` (container queries). Employee: stats → quick cards → attention → recent + ring. Staff: stats → quick cards → attention. |
| `includes/attention_panel.php` | Shared "Needs your attention" / "You're all caught up" panel. |
| `includes/ticket_ui.php` | `status_badge`, `team_badge`, `ticket_meta()` (list meta line), `status_ring()` (SVG chart). |
| `lib/tickets.php` | Ticket rules; dashboard queries (`employee_dashboard_counts`, `recent_own_tickets`, `own_attention_tickets`, `staff_attention_tickets`); drafts (`drafts_available`, `save_draft`, …). Notification hooks will go where events are recorded. |
| `includes/helpers.php` | `back_button()`, `theme_choice()` / `save_theme_choice()`, `flash_set($type, $msg, $title)`. |
| `help.php`, `theme.php`, `tickets/draft_delete.php` | FAQs page; no-JS theme switch; delete a draft. |
| `assets/style.css` | Tokens at the top; **every dark block exists twice** (media query + `:root[data-theme="dark"]`) — keep both identical. |
| `assets/app.js` | No inline JS (CSP). Theme switch, rail hover/pin, back button, phone search, login checks. |
| `UI-REVIEW.md` | Open UI/UX findings E1–E11 and 1–9 with suggested order; mark items Done with the commit. |

## 6. Rules that must hold (RULES.md)

PDO prepared statements; CSRF on every POST; escape output with `e()`; 404 (not 403) for records a user may not
see; Post/Redirect/Get; `audit()` for security events; migrations additive and safe twice (+ `schema.sql`);
no inline scripts/styles; colours only through tokens with light **and** dark values; pages never wait for SMTP.

## 7. How to test (what worked)

A ready script exists in the session scratchpad only, so recreate it if needed:
1. `mysqldump ticketing` → new DB `ticketing_uitest`; apply new migrations to it **twice**.
2. robocopy the app to a scratch folder (exclude `Design`, `database`, `.git`); set its `config.php` to the test DB,
   `base_url ''` and a scratch `storage_path` — **write config without a BOM**.
3. Set a known password for test accounts in the **test DB only** (`emp1/emp2/emp3`, `qa.agent`, `qa.admin`
   @dcicompany.com) with `password_hash(..., PASSWORD_ARGON2ID)`; `DELETE FROM login_attempts` (live data has
   failed attempts from 127.0.0.1).
4. `php -d error_reporting=E_ALL -S 127.0.0.1:8765 -t <copy>` with stderr to a log; check the log for warnings.
5. Browser checks with the browser-automation skill (Playwright script): 1440 / 1024 / 390 px, light and dark
   (set the `pmsg_theme` cookie), pinned rail (`pmsg_sidebar_pin=1`); look at screenshots; no sideways scroll.
6. Stop the server, drop the test DB, delete the copy.

Pitfalls: Bash heredocs with quotes inside can break — write Python edit scripts to a file and run them.
`history.back()` restores from cache without a "load" event (wait for the URL with `waitUntil: 'commit'`).
Elements with a CSS `display` rule ignore `[hidden]` — add `[hidden] { display: none }` for them.

## 8. Open items (waiting on others)

TSG/IMS heads: confirm categories (the IT Manager/Admin can now edit them in Categories) · IT head: confirm retention · SMTP details for real email ·
final integration with **Oscar** · before go-live: delete `setup.php`, deactivate QA accounts, HTTPS, dedicated
DB user, scheduled backups, the same scheduled task on the server (see "Setup on this PC").
