# Changelog

## Phase 2 — Core ticketing (2026-11-20)

**Upgrade:** run `database/migrations/003_core_ticketing.sql`, then copy the new settings from
`config.example.php` into `config.php`.

### Added
- Tables: `departments`, `categories` (with sub-categories), `tickets`, `ticket_comments`,
  `ticket_attachments`, `ticket_events`, with foreign keys and indexes. Starter departments and categories.
- **New ticket**: subject, category, department, urgency (in plain words), description, up to 5 attachments.
  References look like `PMSG-2026-000001`.
- **My tickets**: Active / Waiting on you / Resolved / Closed / All, search, pagination (25 per page).
- **Ticket page**: full timeline (replies plus every change), replies with attachments, cancel (while New),
  reopen with a reason (when Resolved).
- **Queue** (agents and admins): Unassigned / Assigned to me / All with counts; filter by status, priority,
  category; search; sort by due time, urgency, newest or last update; overdue rows marked.
- Staff actions: assign to me / take over / assign to anyone / unassign, change status, priority (recalculates
  due times) and category, internal notes, "reply and set status" in one step, close a resolved ticket.
- Secure uploads: allow-list, real-type check with `finfo`, random names, stored outside the web root,
  served only by `tickets/download.php` after the same permission check as the ticket.
- Live dashboard counts for every role.
- `lib/tickets.php` holds the one copy of `can_view_ticket()` / `can_edit_ticket()` and the workflow.
- Stale-update guard: if two people change the same ticket at once, the second gets a clear message
  and nothing is overwritten.
- Audit log: `ticket_created`, `ticket_assigned`, `ticket_status`, `ticket_access_denied`,
  `attachment_access_denied`.
- `.htaccess` blocks `lib/`, `includes/`, `database/`, `*.md`, `*.sql`; raises upload limits for this app.
- `.gitignore`, `config.example.php`.

### Fixed
- PHP (Europe/Berlin) and MySQL (Asia/Singapore) disagreed by 7 hours, which shifted the
  temporary-password expiry check. A single `timezone` setting now drives both.

### Not done
- `git init`: Git is not installed on this machine.
