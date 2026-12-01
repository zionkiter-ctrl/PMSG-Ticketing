# PMSG Ticketing System — Project Plan

**Goal:** a centralized IT support ticketing system that streamlines requests, improves
ticket management and tracking, connects employees with the support team, and resolves
technical issues through an organized, transparent workflow.

**Status (2026-11-20):** Phases 0–2 complete, plus migrations 004–007: request types and approval, the
Figma sign-in and password-reset screens, departments with colour themes, self-service password reset by emailed
code, four support teams (ITG, CCG, TSG, IMS) and one IT Manager/Admin role. Phase 3 started (Composer, PHPMailer,
email queue, Test mailbox). Git is in use (save points `f9975bb`, `7d04c4e`).

**Next:** Phase 3 notifications (bell, notifications page and pop-ups as in Figma). Step C (Figma app
layout) is done. See §6 and §8.

**Design source:** the Figma Make export in `Design/` (`figma-export/src` and `screens/`). Before each step, compare
with the matching Figma screens and list the differences for approval.

All code must follow [RULES.md](RULES.md).

---

## 1. Tech stack (verified)

| Layer | Choice | Verdict |
| --- | --- | --- |
| Language | PHP 8.1+ (running 8.2.12), `declare(strict_types=1)` | Keep |
| Database | MariaDB 10.4 (XAMPP) / MySQL 8, InnoDB, utf8mb4 | Keep |
| DB access | PDO, prepared statements only, real (non-emulated) prepares | Keep |
| Web server | Apache (XAMPP) locally; Apache or Nginx + PHP-FPM in production | Keep |
| Rendering | Server-rendered PHP pages, one shared header/footer | Keep |
| Front end | Hand-written CSS with design tokens + one vanilla JS file (progressive enhancement, no build step) | Keep |
| Password hashing | Argon2id (`PASSWORD_ARGON2ID`), bcrypt fallback, auto-rehash on login | Upgraded this session |
| Version control | **Git** | In use |
| Email | **Composer** + **PHPMailer** (SMTP; test mode saves emails for the Test mailbox) | In use |
| **Add in Phase 3** | Windows Task Scheduler / cron running `cron/*.php` (SLA checks, email queue) | Required |
| Tests | **PHPUnit 11** (Composer dev-only package, not needed on the live server): `tests/`, own `_test` database | In use (2026-12-01) |
| **Add in Phase 6** | **PHPStan** level 6 (static analysis) | Required |
| Optional | Chart.js (self-hosted in `assets/vendor/`) for Phase 4 reports | Optional |

**Why not move to Laravel/React now?** The system is small, internal and already has a solid,
secure core. A framework would mean a rewrite for features we can build in plain PHP in a few
hundred lines each. Revisit only if the scope grows beyond this plan (e.g. a public API,
mobile apps, multiple companies). If that happens, Laravel is the natural migration path
because the database stays the same.

---

## 2. Roles

| Role | Can do |
| --- | --- |
| **Employee** | Belongs to one department (ITG, CCG, TSG or IMS, set by the admin). Create tickets, see and reply to **their own** tickets, attach files, reopen a resolved ticket, rate the resolution |
| **Agent** (ITG, CCG, TSG or IMS support) | Everything an employee can, plus: see their team's queue, assign/claim tickets, change status/priority/category, write internal notes, merge duplicates |
| **IT Manager/Admin** (`admin`) | Approves or declines requests that need approval before they reach the support teams (nobody approves their own); everything an agent can for every team; users, categories, SLA targets, settings, audit log, reports. (The separate IT Manager role was merged into this one in migration 007.) |

The Figma design's "People Manager" per department is **not** used: the IT Manager/Admin approves (decided 2026-11-20).

Authorization is checked **per request and per record**: an employee opening
`ticket.php?id=42` must own ticket 42, or the page returns 404.

---

## 3. Ticket workflow

```
            ┌──────────── requester replies ───────────┐
            ▼                                          │
 New ──► Open ──► In progress ──► Waiting on requester ┘
  │       │            │
  │       └────────────┴──► Resolved ──(7 days, no reply)──► Closed
  │                            │
  │                            └── requester reopens ──► Open
  └──► Cancelled (by requester, only while New)
```

- **New**: submitted, not yet assigned.
- **Open**: assigned to an agent.
- **In progress**: agent is working on it.
- **Waiting on requester**: SLA clock pauses; a requester reply moves it back to In progress.
- **Resolved**: fix delivered; requester can confirm, reopen, or rate.
- **Closed**: final; read-only. Auto-closes 7 days after Resolved.

**Priorities and default SLA targets** (editable by admin in Phase 4):

| Priority | Example | First response | Resolution |
| --- | --- | --- | --- |
| Critical | Whole office/system down | 30 min | 4 h |
| High | One person cannot work | 2 h | 1 business day |
| Medium | Degraded but workable | 4 h | 3 business days |
| Low | Request / question | 1 business day | 5 business days |

**Ticket reference format:** `PMSG-2026-000123` (year + zero-padded id), shown everywhere instead of raw ids.

---

## 4. Data model

Existing: `users`, `login_attempts`, `audit_log`, `schema_migrations`.

To add (each in its own file in `database/migrations/`):

| Table | Key columns |
| --- | --- |
| `departments` | id, name, is_active |
| `categories` | id, name, parent_id (sub-category), default_priority, is_active |
| `tickets` | id, reference, requester_id, assignee_id, category_id, department_id, subject, description, priority, status, due_response_at, due_resolution_at, first_response_at, resolved_at, closed_at, created_at, updated_at |
| `ticket_comments` | id, ticket_id, author_id, body, is_internal (agents only), created_at |
| `ticket_attachments` | id, ticket_id, comment_id, uploader_id, original_name, stored_name (random), mime, size_bytes, sha256, created_at |
| `ticket_events` | id, ticket_id, actor_id, event (status_changed, assigned, priority_changed…), old_value, new_value, created_at — the ticket timeline |
| `notifications` | id, user_id, ticket_id, type, is_read, created_at — in-app bell |
| `email_queue` | id, to_email, subject, body_html, attempts, sent_at, last_error |
| `sla_policies` | priority, response_minutes, resolution_minutes |
| `satisfaction` | built as `tickets.csat_rating`, `csat_comment`, `csat_at` (one rating per ticket, migration 009) |
| `user_mfa` | user_id, totp_secret (encrypted), enabled_at, recovery_codes_hash |

Indexes from day one: `tickets(status, priority)`, `tickets(requester_id)`, `tickets(assignee_id, status)`,
`ticket_comments(ticket_id, created_at)`, `ticket_events(ticket_id, created_at)`.

---

## 5. Folder layout (target)

```
ticketing/
  config.php                 settings (never committed with real secrets)
  index.php login.php logout.php change_password.php dashboard.php keepalive.php
  tickets/                   new.php, mine.php, view.php, queue.php (agent), download.php
  admin/                     users.php, categories.php, sla.php, audit.php, reports.php, settings.php
  includes/                  bootstrap.php, helpers.php, header.php, footer.php
  lib/                       tickets.php, mail.php, sla.php, uploads.php  (plain functions, no HTML)
  cron/                      sla_check.php, send_email.php, auto_close.php  (CLI only)
  assets/                    style.css, app.js, vendor/
  database/                  schema.sql, migrations/NNN_name.sql
  tests/                     PHPUnit tests
C:\xampp\ticketing-storage\  uploaded files, OUTSIDE the web root (`storage_path` in config.php;
                             note ../ticketing-storage would be inside htdocs, i.e. still public)
```

---

## 6. Development phases

Each phase ends with its **exit criteria** met, a manual test pass, and a short entry in
`CHANGELOG.md`. Do not start a phase until the previous one's exit criteria are met.

### Phase 0 — Foundation ✅
- XAMPP stack, config file, database bootstrap, shared layout, error handling.
- **Exit:** app runs at `http://localhost/ticketing/`, errors go to the log only.

### Phase 1 — Authentication & user management ✅
- Company-email sign-in, three roles, admin-only account creation, forced password change.
- Hardening (this session): Argon2id + rehash; per-email **and** per-IP throttling;
  30-min idle / 10-h absolute session timeout with a "Stay signed in" warning;
  `session_version` so password change, reset and deactivation sign out every device;
  72-h expiry on temporary passwords; strict session mode; cookie scoped to the app path;
  CSP, no-store caching, HSTS on HTTPS; audit log of every security event;
  guarded `setup.php`; confirmations on destructive admin actions.
- **Exit:** ✅ 20/20 end-to-end checks pass (login, lockout, CSRF, 403, reset kills sessions, etc.).

### Phase 2 — Core ticketing ✅ (except `git init`, see Status)
1. `git init`, first commit, `.gitignore` (config.php, storage).
2. Migrations: departments, categories, tickets, ticket_comments, ticket_events, ticket_attachments.
3. **Employee:** New ticket form (subject, category, priority, description, attachments),
   *My tickets* list with status filters, ticket page with timeline and replies.
4. **Agent:** Queue (unassigned / mine / all, filter by status, priority, category; sort by due time),
   claim/assign, change status/priority, internal notes, timeline.
5. Secure file uploads (see RULES.md §4.6).
6. Dashboard tiles become live counts.
- **Exit:** an employee can raise a ticket with a screenshot, an agent can pick it up, talk to the
  requester, and resolve it; every change shows in the timeline; employees cannot see other people's tickets (tested).
- **Result:** ✅ 88/88 HTTP end-to-end checks + 13 direct checks (stale-update guard, timezone, audit trail);
  no PHP warnings; no horizontal scroll at 390/820/1280 px; no console errors.
- Decided in Phase 2: due times use calendar minutes from `sla_targets` in config.php (Phase 4 adds business
  hours and the SLA pause); staff close tickets manually from Resolved until `cron/auto_close.php` exists.

### Step C — Figma layout ✅ (2026-11-23)
- Restyle the signed-in app to the Figma shell: left sidebar with icons per role, DM Sans / Manrope,
  card style, page headers; restyle the Change password page. No database changes.
- **Exit:** every existing page uses the new layout, at desktop and phone width, light and dark, no console errors.

### Phase 3 — Notifications & communication (≈ 2 weeks)
- ✅ Composer + PHPMailer, SMTP settings in `config.php`, test mode + admin Test mailbox.
- ✅ Email queue + `cron/send_email.php` (pages never wait on SMTP).
- ✅ Self-service password reset by emailed 6-digit code.
- ✅ In-app notification bell with unread count, notifications page and pop-ups (as in Figma), an email per
  notification through the queue, and "Recent notifications" on the employee dashboard (2026-11-23).
- ✅ The bell count updates without a page reload (module 3, 2026-11-26); it does not reset the idle sign-out timer.
- Who is notified (approved 2026-11-20):

  | Event | Employee | Whole team | Assigned agent | IT Manager/Admin |
  | --- | --- | --- | --- | --- |
  | Ticket submitted | ✔ confirmation | ✔ new in queue | | |
  | Needs approval | ✔ waiting for approval | | | ✔ approval needed |
  | Approved / declined | ✔ (reason if declined) | ✔ if approved | | |
  | Assigned | ✔ | | ✔ | |
  | Agent replies or asks for info | ✔ | | | |
  | Employee replies | | ✔ if nobody assigned | ✔ | |
  | Priority changed | ✔ | | ✔ | |
  | Resolved | ✔ please confirm | | | ✔ |
  | Reopened | | | ✔ | ✔ |
  | Closed | ✔ | | | |

- **Exit:** every event above delivers one email and one in-app notification; a failing SMTP server does not break any page.
- **Result:** ✅ in test mode (23/23 recipient checks; emails land in the Test mailbox). Real delivery waits for the
  SMTP details and Task Scheduler running `cron/send_email.php` (§8).

### Phase 4 — SLA, reports & feedback (≈ 2 weeks)
- ✅ SLA policies per priority in office time, due dates using office hours (`office_days`, `office_start`,
  `office_end`; holidays table), pause while waiting, Overdue / Due soon / Paused badges; `cron/run.php` warns and
  escalates to admins and closes resolved tickets after `auto_close_days` (2026-11-23, migration 009).
- ✅ Workflow items decided 2026-11-20 (as in the Figma design), built 2026-11-23:
  - **Priority from Impact × Urgency** (matrix editable by the admin), instead of the employee choosing it.
  - **Location** field on new tickets, and a **Justification** field for requests that need approval.
  - **Escalated** and **Reopened** statuses (escalation level, reason, responsible person).
  - *Kept as built for now:* agents claim tickets or the admin assigns them. Figma's auto-assignment with
    30-minute acceptance is revisited after the teams have used the system.
- ✅ Satisfaction rating when the requester confirms the fix (columns `csat_*` on `tickets`, not a separate table).
- ✅ Reports (2026-11-24, `admin/reports.php`): tickets by status/category/agent/team, average first response and resolution time,
  SLA compliance %, CSV export.
- ✅ Data clean-up job (technical data and old drafts). Tickets, attachments and audit entries are only counted
  until the retention periods are confirmed (§8).
- **Exit:** report numbers match a manual count on test data; SLA pauses while *Waiting on requester*.
- **Result:** ✅ 39/39 Phase 4 checks and 15/15 report numbers equal to an independent SQL count (throwaway copy).
  Not in this phase: root cause / solution on resolve (Figma "Resolution reports"), Excel/PDF export.

### Phase 4b — Remaining modules (agreed 2026-11-24)

One module at a time (build → test on a throwaway copy → review → commit → user review). Order, as in HANDOFF.md §1c:

| # | Module | Roles | Database | Size | State |
| --- | --- | --- | --- | --- | --- |
| 1 | Move a ticket to another team; resolve with a solution note | Agents, Admin → Employee | No | M | ✅ 2026-11-25 |
| 2 | Design pass on the staff pages | Agents, Admin | No | M | ✅ 2026-11-25 |
| 3 | Live bell count | All | No | S | ✅ 2026-11-26 |
| 4 | Categories + departments admin | Admin | No | M–L | ✅ 2026-11-28 |
| 5 | User management polish | Admin | No | S–M | ✅ 2026-11-29 |
| 6 | Audit log viewer | Admin | No | M | ✅ 2026-11-29 |
| 7 | Settings page (SLA targets, office hours, auto-close) | Admin | Yes | M | ✅ 2026-11-29 |
| 8 | Two-factor sign-in for staff | Agents, Admin | Yes | L | Deferred (before go-live) |
| 9 | Backups + tested restore | Admin | No | S–M | ✅ 2026-11-29 |
| 10 | Merge duplicates, canned replies | Agents | Yes | M each | ✅ 2026-11-29 |
| 11 | Quality pass (Phase 6) | All | No | L | ✅ 2026-11-30 |
| 12 | Roles & permissions page (per role; admin locked) | Admin → all | Yes (012) | M–L | ✅ 2026-12-01 (migration waits for the user) |

Module 1 result: 52/52 rule checks (good, wrong and stale input, every movable state, approval path), browser checks
for agent / employee / admin at 1440, 1024 and 390 px light and dark, notification suite 23/23 and Phase 4 suite
38/39 (the one difference is the customised live priority matrix), no PHP warnings.

### Phase 5 — Administration & security hardening II (≈ 1.5 weeks)
- Admin screens: categories, departments, SLA targets, settings, **audit log viewer** with filters.
- **TOTP two-factor authentication** (authenticator app) — mandatory for admins and agents.
- Optional: Microsoft 365 / Google single sign-on if the company uses one.
- Database backups (daily `mysqldump`, 30-day retention), restore tested once.
- **Exit:** an admin can run the whole system without phpMyAdmin; restore from backup verified; 2FA enforced.

### Phase 6 — Quality, UAT & go-live (≈ 2 weeks)
- PHPUnit tests for access rules, status transitions and SLA maths; PHPStan level 6 clean.
- Security review against OWASP ASVS Level 2 (auth, session, access control, uploads, output encoding).
- Accessibility check (keyboard only, screen reader, WCAG 2.2 AA contrast).
- User acceptance testing with 3–5 employees and the IT team; fix findings.
- Production server: HTTPS only, dedicated DB user, `display_errors=Off`, `setup.php` deleted,
  storage folder outside web root, backups scheduled.
- **Exit:** go-live checklist in README signed off.

### Phase 7 — After launch (ongoing)
- Knowledge base / FAQ that agents can link in replies, canned responses,
  ticket merge, asset inventory link, monthly review of reports and audit log.

---

## 7. Risks and how we handle them

| Risk | Mitigation |
| --- | --- |
| Employee sees someone else's ticket | One `can_view_ticket()` function used by every ticket page; tested in Phase 2 and 6 |
| Malicious upload | Allow-list of types, size limit, stored outside web root with random names, served via `download.php` with `Content-Disposition: attachment` |
| Email failure blocks work | Email queue + cron, never send during a page request |
| Password guessing | Per-email + per-IP throttling now; 2FA for staff in Phase 5 |
| Data loss | Daily backups + tested restore (Phase 5) |
| Scope creep | New ideas go into Phase 7 unless they block a current exit criterion |
| Drifting from the Figma design | Compare each step with the matching Figma screens first; differences need approval |

---

## 8. Open items (waiting on others)

| Item | Who |
| --- | --- |
| Confirm the draft TSG and IMS categories (migration 007) | TSG and IMS heads |
| Confirm data retention periods (`retention` in `config.php`) | IT head |
| Company email (SMTP) details; until then the Test mailbox is used | IT / email administrator |
| Final home of the system: Oscar (the construction company's system); integration approach | Company |
