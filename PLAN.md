# PMSG Ticketing System — Project Plan

**Goal:** a centralized IT support ticketing system that streamlines requests, improves
ticket management and tracking, connects employees with the support team, and resolves
technical issues through an organized, transparent workflow.

**Status (2026-11-20):** Phases 0–2 complete (Phase 2 step 1, `git init`, is blocked: Git is not
installed on the dev machine; `.gitignore` and `config.example.php` are ready). Next: Phase 3 (notifications).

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
| **Add in Phase 2** | **Git** repository (not yet initialised) | Required |
| **Add in Phase 3** | **Composer** + **PHPMailer** (SMTP email) | Required |
| **Add in Phase 3** | Windows Task Scheduler / cron running `cron/*.php` (SLA checks, email queue) | Required |
| **Add in Phase 6** | **PHPUnit** (tests) + **PHPStan** level 6 (static analysis) | Required |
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
| **Employee** | Create tickets, see and reply to **their own** tickets, attach files, reopen a resolved ticket, rate the resolution |
| **IT Manager** | Approves or declines requests that need approval (Access requests and some Service requests) before they reach the support teams; raises own tickets |
| **Agent** (ITG or CCG support) | Everything an employee can, plus: see the queue, assign/claim tickets, change status/priority/category, write internal notes, merge duplicates |
| **Admin** | Everything an agent can, plus: users, categories, SLA targets, settings, audit log, reports |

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
| `satisfaction` | ticket_id, rating (1–5), comment, created_at |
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

### Phase 3 — Notifications & communication (≈ 2 weeks)
- Composer + PHPMailer, SMTP settings in `config.php`.
- Email queue + `cron/send_email.php` (pages never wait on SMTP).
- Emails: ticket created (to requester + agents), assigned, new reply, status changed, resolved.
- In-app notification bell with unread count.
- **Exit:** every event above delivers one email and one in-app notification; a failing SMTP server does not break any page.

### Phase 4 — SLA, reports & feedback (≈ 2 weeks)
- SLA policies per priority, due dates on tickets, overdue/at-risk badges, `cron/sla_check.php`
  escalates to admins, `cron/auto_close.php` closes resolved tickets after 7 days.
- Satisfaction rating on resolve.
- Reports: tickets by status/category/agent, average first response and resolution time,
  SLA compliance %, CSV export.
- **Exit:** report numbers match a manual count on test data; SLA pauses while *Waiting on requester*.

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
