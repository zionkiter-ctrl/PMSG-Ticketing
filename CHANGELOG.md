# Changelog

## Table headings in the portal colour (2026-12-16)

- Every table's heading row now has the same look as the ticket tables: a light tint of the portal colour with the
  portal colour as text (Reports, Settings, Service levels priority matrix, Roles & permissions, admin dashboard
  workload; they were grey). Row headings down the left side are unchanged. IMG uses its deeper orange.
- Badges inside table headings keep normal case (Settings: "P1 – Critical", was "P1 – CRITICAL").
- Checked: 2,782 heading texts on every page with a table, as admin (navy) and as agents and employees of ITG, CCG, TSG
  and IMG (all admin pages opened for them on a test copy), light and dark: all meet WCAG AA (lowest 4.87:1).

## Traffic light priorities (2026-12-15)

No database change (the colours are 4 rows of the existing `settings` table, written only when the Settings page is
saved; until then the built-in defaults apply).

- **Every priority badge is a traffic light:** a red / yellow / green dot and tint, always with the priority's name
  ("P1 – Critical"), never colour alone, and a tip ("Red: urgent"). Starting colours: P1 Critical and P2 High red,
  P3 Medium yellow, P4 Low green. Fixed colours (not the department's), checked for WCAG AA contrast in light and dark
  and in the ITG, CCG, TSG and IMG portals.
- **One place for the mapping:** `PRIORITY_LIGHT_DEFAULTS` in `lib/tickets.php`, changeable on **Settings > Traffic
  light colours** (one choice per priority, live preview, recorded in the Audit log).
- **Shown in:** the support queue, My Tickets, Ticket Approvals, the ticket page, the admin dashboard "Due soon", and
  now also the employee dashboard "My recent tickets" and the "Needs your attention" panel (employees and support staff).
- **Filter and sort:** the support queue's Priority filter has colour choices ("Red (P1 + P2)", "Yellow (P3)",
  "Green (P4)") above the single priorities, following the Settings mapping; "Most urgent" sorts red first.
  **My Tickets** gets the same Priority filter and a sort (Recent activity, Most urgent first, Newest first).
- FAQs page: one line explaining the colours. Automated tests: `tests/TrafficLightTest.php` (65 tests in all pass).
- **IMG (orange) portal:** the column headings of ticket tables (My Tickets, the queue) use its deeper orange, so they
  meet WCAG AA (were 4.28:1, now about 6:1; dark mode lighter). Checked in all four portals, light and dark.

## System check fixes (2026-12-13)

- **Web access closed:** the project history (`.git`), the automated tests (`tests/`, `phpunit.xml`), editor folders
  (`.vscode`, `.qodo`, any folder starting with a dot) and `config.php` / `config.example.php` can no longer be
  opened from a browser (`.htaccess`). Pages, styles and scripts are unchanged.
- **Scheduled task reports failures:** when the database cannot be reached, `cron/run.php` (and any command-line
  script) now exits with code 1 and a plain message, so Task Scheduler shows the failure instead of "success".
  This is how the daily backups stopped unnoticed while MySQL was down (Dec 10-13). Web pages are unchanged.
- MySQL on this PC repaired after an unclean shutdown (Aria log files reset, system tables repaired; the data
  folder copied first to `C:\xampp\mysql\data-backup-20261213`). No ticketing data was affected.

## Presentation fixes (2026-12-06/07)

- **Solution note: no word minimum** (was 50 words). Still required when resolving, so the requester always reads
  what was done; one short sentence is enough. The "N of 50 words" counter is gone.
- **My profile:** support agents see their specialties (auto-assign) and a "Specialist · N categories" badge.
- **Ticket page:** no false "Leave site?" warning on unassigned tickets.

## FAQs and Knowledge Base polish (2026-12-02, evening)

- **FAQs:** a navy help-centre banner ("How can we help?") with the big search and the topic chips (with how many
  answers each) inside it; each topic card says how many answers it has; an open question is marked with a bar and
  the brand colour; a clear "No answers match" card with Create a ticket; the left column ends with "Still need
  help?" and the right with "Writing a good ticket" as a checklist, so both end level without empty space.
- **Knowledge Base page:** summary cards (Articles, Published, Hidden, Topics), topic filter chips with counts that
  work together with the search, topic labels with their icon, "View on Help" in the banner, a clearer "No articles
  match" message; on phones the chips scroll sideways.

## Card layout and motion (2026-12-02, evening)

- **FAQs page rearranged:** FAQ topics on the left; Who does what, Priorities and due times and Writing a good
  ticket on the right; both columns end level. "What the statuses mean" is a full-width card below, in columns.
- **Every page:** the page header, stat and shortcut cards, panels, tables, notices and empty states fade up when
  the page opens (cards in a quick wave, each column in its own wave; on phones the ticket cards too).
- **Numbers count up everywhere:** stat cards, report figures (12, 85%, 2.5 h), tab counts, the dashboard workload
  and chart values. The real number is in the page from the start; nothing moves for people who ask for less motion.

- **Cards stay level:** cards side by side are the same height and their content uses the space (Reports, Settings,
  Backups, asset page, both dashboards; stat and shortcut cards). The admin dashboard has two columns that stack on
  their own: Team workload + chart on the left, Due soon + Recent activity on the right; Recent activity shows as
  many changes as fit, and the chart grows a little (at most 300 px) so both columns end level.
- **Motion** (one set of timings for the whole system, transform and opacity only, nothing for people who ask their
  device for less motion): cards fade up in a short wave when a page opens, then the panels; stat numbers count up;
  chart bars grow from their base; cards lift 2 px on hover and press in slightly when clicked; dialogs scale and
  fade in and out while the page dims; folding boxes (Details, FAQs, Escalate, How these numbers are counted ...)
  open and close by height; table rows, links, fields and badges change colour smoothly; the bulk action bar and
  "Not saved" slide in.

## Admin review: dashboard, away status, bulk actions, asset import, polish (2026-12-02, afternoon)

**Database: migration 016** (`database/migrations/016_agent_away.sql`, after 015) for "Away until". Everything else
works without it.

- **IT Manager/Admin dashboard:** new panels - **Team workload** (open and overdue tickets per agent, their expertise
  and who is away, with a bar), **Due soon or overdue** (the tickets about to miss their due time), **Last 14 days**
  (raised vs resolved per day) and **Recent activity** (the latest ticket changes, each opening its ticket). The
  shortcuts are now User management, Reports, Assets and Knowledge Base (FAQs and Saved replies stay for staff).
- **Away until** (User Management > Edit details, agents; needs 016): the last day someone is away. Until then
  auto-assign gives their tickets to another specialist or the team queue; the user list and Team workload show
  "Away until Dec 5". The date passes by itself.
- **Bulk actions** on Unassigned / Assigned to me / All tickets: tick tickets (or all on the page), then assign them
  (a person, yourself, or back to the queue) and/or change their priority in one step. Same rules, history,
  notifications and audit as on each ticket; tickets that cannot be changed are skipped and named.
- **Import assets from Excel** (Assets > Import from Excel): download the template, fill it in, save as CSV and
  upload. Type and state can be the key or the label ("laptop" / "Laptop", "in_use" / "In use"); people by email,
  departments by code. All or nothing: any mistake is listed with its line number and nothing is added.
- **Ticket page, Manage:** a changed field that is not saved yet is highlighted ("Not saved", button "Save change");
  leaving the page or saving another field first asks, so a change is not lost.
- **Polish:** page labels follow the new menu groups (Knowledge & assets, Reports & analytics, Service
  configuration, System); the ticket list is titled after its tab (Unassigned Tickets, Assigned to Me, All Tickets)
  with a fitting line under it; Reports' period sits beside its tabs; Audit Log's event filter applies at once and
  its Search button is as tall as the boxes; tap targets (Download CSV, Move / Merge / Escalate, "How these numbers
  are counted") are at least 28 px, 44 px on touch screens; menu badges, menu section titles, Roles & Permissions
  headings and backup names are no smaller than 11-12 px; page headers stay navy in dark mode.
- Tests: away specialists skipped, away date rules, CSV import (good file, every mistake listed): 59 tests.

## Auto-assign by expertise, Test mailbox alert, pop-ups at the top (2026-12-02)

**Database: migration 015** (`database/migrations/015_agent_expertise.sql`, after 014). Until it has run, tickets wait
in the team queue as before and the Expertise list is hidden.

- **Expertise** (User Management > Edit details, support agents): tick the main categories a person is the
  specialist for, grouped by team and request type (only their own team's categories are shown). The user list shows
  each agent's expertise under their team.
- **Auto-assign:** a new ticket in one of those categories goes straight to the specialist (status Assigned) instead
  of waiting under Available Tickets. Tickets that need approval are assigned when they are approved; a ticket moved
  to another team goes to that team's specialist. Several specialists for a category: the one with the fewest open
  tickets. Never to an inactive account, another team's agent or the person who raised it; nobody suitable: the
  ticket stays in the team queue as before. The history says "Assigned automatically to …"; the specialist and the
  requester are notified, the rest of the team is not (the ticket is already taken). The audit log names the
  category that decided it.
- **Starting expertise** (set by migration 015 for the four ITG specialist accounts): Hardware Support - Hardware,
  Hardware / Peripheral / Mobile Device incidents; Software Support - Software, Other Services, Software / Performance
  / Database incidents; Network Support - Network, Network / Server / Storage / Backup & Recovery / Cloud Service /
  Telephony-VoIP incidents; Microsoft & Security Support - Microsoft, Security, Security / Account & Access / Email &
  Collaboration incidents.
- **Test mailbox alert** (admins, while email is in test mode): "Test Mailbox" in the menu shows how many emails
  arrived since you last opened it, and a pop-up ("New email in the Test mailbox", with the subject and Open mailbox)
  appears within about 30 seconds of a new email. Opening the mailbox clears the count.
- **Pop-up messages now appear at the top centre** of the screen (they were at the bottom right): saved / error
  messages and the live notification pop-ups. On phones they run across the top.
- Tests: `tests/ExpertiseTest.php` (55 tests in all); the knowledge-base test adds its starting articles itself now
  that 014 has run on the real database.

## Knowledge base, asset inventory, priority matrix (2026-12-01, night)

**Database: migration 014** (`database/migrations/014_knowledge_assets.sql`, after 013). Until it has run, both
features stay hidden and Help shows its built-in answers.

- **Priority matrix fixed to the Process Map** (through Service levels, in the audit log): whole office x "I cannot
  work" = P1 – Critical; my team x "It can wait" = P4 – Low.
- **Knowledge Base** (System administration > Knowledge Base; support staff too, "Knowledge base: Manage" on Roles &
  permissions): add, edit, publish and hide articles (title, topic, answer, extra search words). The twelve built-in
  FAQ answers become the first articles. Help shows the published articles; each has its own link (help.php#kb-ID).
- **Suggestions while typing:** on Create New Ticket, typing the subject shows up to three matching articles
  ("Maybe this already answers it"), opening in a new tab. Everyday words (not, again, please ...) are ignored and
  only close matches are shown.
- **Assets** (System administration > Assets): tag, type, brand/model, serial, state (In use / In stock / In repair /
  Retired), who uses it, department, location, bought on, warranty until, notes; search, filters, pages; one page per
  asset with every ticket about it. Duplicate tags are refused; nothing is deleted.
- **Assets on tickets:** employees choose one of their own devices on Create New Ticket; support staff link or change
  an asset by its tag in Manage; Ticket details shows it (staff: with a link and the asset's ticket count); the
  history says who linked it.
- **Roles & permissions:** new boxes Knowledge base: Manage and Assets: View / Create / Edit. Support teams start with
  Knowledge base: Manage and Assets: View. A box added later now starts at its default for groups that saved their
  boxes before (it used to start switched off).
- Tests: `tests/KnowledgeAssetsTest.php` (48 tests in all); the test database now also applies migrations that are
  written but not yet run. Checked on a throwaway copy before and after 013 + 014 (each run twice): no PHP warnings.

## IT Ticketing Process Map adopted (2026-12-01, evening)

From the workbook "IT Ticketing - Process Map.xlsx" (process map, matrices, categories). **Database: migration 013**
(`database/migrations/013_process_map.sql`) - until the user runs it, the parts marked (013) stay hidden and the
system works as before.

Done through the admin pages (data, no code): COSMOS Password Reset and a Security service category (Phishing, Malware,
Virus, Spam), and the due times P1 15 min / 4 h, P2 30 min / 8 h, P3 1 h / 1 office day, P4 4 h / 3 office days.

- **Priorities are P1–P4** everywhere: "P1 – Critical" ... "P4 – Low" (badges, forms, Settings, reports, emails).
- **Solution note: at least 50 words** (was 10 characters), with a live "N of 50 words" counter.
- **Top Management** (Settings): company email addresses that get an email for every P1 / P2 ticket (raised or
  raised to it) and every Tier 4–5 escalation.
- **Help** explains P1–P4 with their due times, the escalation tiers and every status (badges show the meaning on hover).
- (013) **Ticket numbers per type:** INC-2026-0001 (incident), SRE-2026-0001 (service), ARE-2026-0001 (access),
  restarting each year. Tickets raised before keep their PMSG number.
- (013) **Five more statuses** from the Status Matrix: Assigned (picking up / assigning now gives Assigned),
  Investigation, Pending other team / expert, Pending vendor (the workbook's "hh" row), On hold. Only "Waiting on
  requester" pauses the due time, as before.
- (013) **Escalation Tier 2–5** (Tier 1 = FAQ / IT Support); older levels map to Tier 2 / 3 / 5.
- (013) **Create ticket: contact number, affected user, affected asset, device name** (optional; phone checked),
  kept in drafts, shown in Ticket details and the review step, and in the "All tickets" CSV.
- Tests: `tests/ProcessMapTest.php` (42 tests in all). Checked on a throwaway copy before and after 013 (013 run
  twice): every step above worked, no PHP warnings.

Not adopted (need the user or the workbook's author): People Manager approval (the user said earlier to leave People
Managers out), approval for incidents, the Change Request type (only a title in the workbook), the Oscar entry
point, the empty RACI for service / access requests and expert levels L1–L5, and the workbook's own mistakes
(see HANDOFF.md §2b).

## Staff pages polish, tests, faster updates (2026-12-01, late)

- **Staff pages** (UI-REVIEW.md S1–S6): no second "Assign to me" under the banner's Pick up; the Status box shows the
  current status and asks "Change to…"; every Manage button says Save; the tracker says "Waiting to be picked up";
  dashboard quick cards no longer repeat the number cards (Saved replies added); arrow on folded panels; no
  dangling "·" in the phone ticket banner.
- **Automated tests:** `vendor\bin\phpunit` runs 35 checks of ticket access, the status workflow, office-hours due
  times, passwords, company email, the priority matrix and permissions, on their own `_test` database
  (tests/README.md). PHPUnit is a development-only Composer package.
- **No more Ctrl+F5:** the CSS and JS links carry the file's change time, so browsers load updates by themselves.
- Dark mode checked for today's admin changes: nothing to fix. README checklist: holidays are on Settings.

## Admin pages polish (2026-12-01, night)

UI-REVIEW.md "Admin pages" B1–B7, all done. No database change.

- **One name each:** IT Manager/Admin everywhere (was also "IT Group Manager"), **IMS Support** (was "IMG Support"),
  the Users page is headed **User Management** like the menu.
- **Departments:** Add and Edit in a dialog like Users and Categories (the code can only be typed when adding);
  no more always-open name boxes. Phones: name on top, People / Tickets / status in one line, buttons below.
- **Holidays moved to Settings**, next to Office hours (Settings permission). Service levels now has the priority
  matrix and a read-only "What each priority gets" linking to Settings.
- **Users:** the team / department filter shows full names. The number cards on Users and Roles are summaries now
  (the tabs below do the filtering); on Roles the group being edited is outlined.
- **Reports and Audit log:** a period applies as soon as it is chosen; Reports shows Show only for custom dates.
- **Test mailbox:** "System administration" label above the title like the other admin pages.
- **Dialogs** give focus back to the button that opened them when they close (keyboard and screen-reader users).

Tested in the browser at 1440 and 390 px (dialog open/close/focus, duplicate code error, holiday add/error/remove,
filters): no console errors, no sideways scroll.

## Admin pages review (2026-12-01, evening)

Review of all 10 admin pages (UI-REVIEW.md "Admin pages", A1–A7 done, B1–B7 open). No database change.

- **Roles & permissions:** "What these allow" under each module shows what every box does (tap, click or keyboard;
  before it was a mouse-hover tooltip only). Discard / **Save changes** moved into a bar that stays at the bottom of
  the screen while the grid scrolls, highlighted with "N unsaved changes" (phones: the two buttons side by side).
- **Test mailbox:** Delete all is a red danger button.
- **Phones and touch screens:** small buttons (Rename, Switch off, Remove), danger buttons and row-menu items are at
  least 40 px tall.
- **Users:** 25 people per page; Edit / Reset password / Deactivate return to the same page.
- **Service levels:** holiday and priority-matrix mistakes show under the field, with the field marked.
- **Date, time and number fields** now use the shared field style everywhere (date fields were small and unstyled on
  Service levels, Reports, Audit log and the escalation form).

Tested in the browser at 1440 and 390 px: no console errors, no sideways scroll on phones.

## Roles & permissions, per team (2026-12-01, later the same day)

At the user's request: the tabs are now **Employee, ITG Support, CCG Support, TSG Support, IMG Support** (IMG = the
IMS team): each support team has its own boxes (an "All teams" agent may do something only when all four teams may).
The IT Group Manager is no longer a tab (always everything, said in the banner). **Every cell is now a checkbox**: a
box that does not apply to that group is greyed out and cannot be ticked (no more dashes).

**Migration 012 was updated** (role is now the group code). It is safe to run even though the first version already
ran on the live database: it copies the old single support-team set to each team, then removes it, and keeps every
box already changed. Until it runs, the code keeps reading the old set (nobody loses access) and the page shows a
notice instead of Save. Tested: old 012 → new 012 (twice), fresh 012, 58 rule checks, browser checks, axe light/dark
at 390 and 1440 px: no findings, no sideways scroll at 390–1920 px.

## Roles & permissions (2026-12-01)

**Database: migration 012** (`database/migrations/012_role_permissions.sql`, one new table `role_permissions`, filled
with what each role could already do, so nothing changes until a box is changed). Until it has run, everyone keeps
today's access and the page stays hidden.

- **New page Admin → Roles & permissions** (`admin/roles.php`, IT Group Manager only), as in the Figma design: three
  cards with the number of active users per role, tabs **Employee / IT Support Team / IT Group Manager**, a grid of
  modules × View, Create, Edit, Approve, Assign, Resolve, Export, Manage. "—" where a box does not apply; the design's
  Delete column is left out (nothing is deleted, only switched off). Save changes / Discard, a warning before leaving
  with unsaved changes, "N unsaved changes", last changed by whom. Phones: one card per module with named boxes.
- **IT Group Manager tab is locked** (every box ticked, greyed out): admins always have everything, so nobody can be
  locked out. Permissions are per role, not per person.
- **Ticking a box ticks what it needs** (Export needs View, Resolve / Assign / Move / Merge / Escalate / Saved replies
  need Tickets: Edit); unticking one unticks what depends on it. The server applies the same rule.
- **Checked on the server everywhere** (`user_can()`, `require_permission()` in `lib/permissions.php`): ticket rules
  (`can_view_ticket`, `can_edit_ticket`, `can_reply`, cancel / reopen / confirm, assign, change status, resolve, close,
  move team, merge, escalate, saved replies), Ticket Approvals, every admin page, Reports and Audit log CSV downloads.
  The sidebar, dashboard and buttons only show what the person may use; typing an address gives "not allowed".
- **View only:** an admin page given "View" without "Create" / "Edit" shows a "View only" note, hides every button and
  form (Settings: every field greyed out) and refuses changes on the server.
- **Safety rules:** only IT Group Managers open Roles & permissions; someone given "Users" can never edit, deactivate,
  reset or hand over an IT Group Manager account, or make anyone (themselves included) an IT Group Manager; support
  staff still only see their own team's queue; Reports and the Audit log given to an agent show only their team (an
  employee: only their department); an employee given "Approvals" reads only requests that need approval and never
  approves their own. People given "Approvals: Approve" are told about new requests. The **Test mailbox stays
  admin-only** (it holds everyone's "Forgot password?" codes).
- Every save is in the Audit log as "Role permissions changed", in words (e.g. "IT Support Team: allowed Reports:
  View; removed Tickets: Resolve").

Tested on a throwaway copy: 16 checks before the migration (old behaviour unchanged), migration run twice, 54 rule
checks after it, browser checks for admin, agent and employee (grid, ticking rules, Discard, Save, view-only pages,
refusals), axe WCAG 2.1 AA light and dark at 390 and 1440 px: no findings; no sideways scroll at 390–1920 px; no
browser or PHP errors.

## Module 11: Quality pass (2026-11-30)

No database changes. Checked on a throwaway copy:
- **Security:** every page loads the shared start-up, checks sign-in / role, and every form post checks the CSRF
  token; no request data printed unescaped; no SQL built from user input; no inline script / style (CSP).
  Refusal test: signed out, employee and agent tried every admin / staff page, other people's tickets, files and
  token-less posts: all refused (302 / 401 / 403 / 404 / 400). Security headers and cookie flags present.
- **Accessibility (axe, WCAG 2.1 AA + best practice):** 54 pages for every role, light and dark: no findings after
  the fixes below. Keyboard: "Skip to content" first; every control shows a focus ring.
- **Layout:** no sideways scroll on any page at 390, 768, 1024, 1440 and 1920 px; no text cut off by mistake.
- **Errors:** no PHP warnings or browser errors on any page; all 63 PHP files pass the syntax check; all suites
  (335 checks) pass, except the known priority-matrix check (the matrix was customised on purpose).

### Fixed
- **Agents of one team could not download attachments** on their team's tickets (404): the download check did
  not read the ticket's team. Employees, admins and all-team agents were not affected.
- Contrast (WCAG AA 4.5:1): green "ok" text (badges, Live, Solution), the red sidebar count, the count on the active
  tab, the selected office day in dark mode, skipped steps of the progress tracker in dark mode.
- The conversation's day separators are proper list items (screen readers); the reply box focus ring matches the
  other inputs; setup.php's "already done" notice is plain text.

### Documentation
- README: settings added in modules 7–10, upgrade note for migrations 008–011, a full **go-live checklist**.
- HANDOFF §2b: the user's to-do list.

### Recommended later (needs a migration)
- An index on `audit_log (action, created_at)` once the log is large (the Audit Log's "Last 7 days" cards).

## Module 10: Merge duplicate tickets, saved replies (2026-11-29)

**Migration 011** (`database/migrations/011_merge_canned.sql`, run by the user 2026-11-29): three empty columns on
`tickets` (`merged_into_id`, `merged_at`, `merged_by`) and a new table `canned_replies` with four starter replies.

### Added
- **Merge into another ticket** (ticket page, Manage; the team's agents and the IT Manager/Admin): type or pick the
  main ticket (suggestions: the team's open tickets, same category first). The duplicate is closed and shows
  "Merged into …"; its request is copied to the main ticket as an internal note; both histories say so. The
  duplicate's requester is told now, again when the main ticket is fixed, and if it turns out not to be fixed. They
  keep seeing only their own ticket. Tickets from different people can be merged. No merging into itself, into a
  closed or merged ticket; a ticket with duplicates can be merged on (they move along, no chains). A ticket that
  has other people's reports joined to it cannot be cancelled by its requester. Reports leave duplicates out.
- **Saved replies**: "Saved replies…" in the staff reply box puts a ready-made answer in the message with
  `{name}`, `{ref}` and `{me}` filled in, to edit before sending (most used first). Page **Saved Replies**
  (`tickets/canned.php`): the IT Manager/Admin manages all, agents their own team; add / edit in a dialog, switch
  off / on (no delete), counts per team. Audit events: duplicate merged, saved reply added / changed.

### Fixed
- Ticket pages were a few pixels wider than a phone screen (390 px): the narrow layout column can now shrink.

## Module 9: Backups with a tested restore (2026-11-29)

No database changes. Module 8 (two-factor sign-in) is deferred until before go-live, at the user's request.

### Added
- **Daily backup** (scheduled task "PMSG cron", `cron/run.php`): the whole database (`mysqldump`, one consistent
  snapshot, gzip) and every uploaded file, into `backup_path` (default `C:\xampp\ticketing-backups`, outside the
  web folder; a path inside it is refused). Files are kept once by their SHA-1 fingerprint, so 30 backups do not
  mean 30 copies, and an older backup keeps the older version of a changed file. The newest 30 are kept
  (`backup_keep`).
- **Every backup is restore-tested**: loaded into a temporary database (dropped again), every table must come back
  and every file must match its fingerprint. Result shown per backup.
- **Backups page** (`admin/backups.php`, IT Manager/Admin): last working backup, list with sizes, ticket / people
  counts and the test result, **Back up now**, where the backups are and how to restore. No download or restore
  from the web on purpose.
- A failed scheduled backup notifies the IT Manager/Admin (bell + email, at most once every 6 hours); the admin
  dashboard warns when there is no working backup from the last 2 days. Audit events: backup made / failed /
  restored.
- **Restore** (`cron/restore.php`, command line on the server only): lists backups; with a name and the word
  RESTORE it first backs up the current state, loads the copy (tables added later are removed), puts back the
  files (checked against their fingerprints) and signs everyone out.

## Module 7: Settings page (2026-11-29)

**Migration 010** (`database/migrations/010_settings.sql`, run by the user 2026-11-29): one new, empty table
`settings` (key, value, who changed it, when). A setting with no saved row keeps its `config.php` value.

### Added
- **Settings** (`admin/settings.php`, IT Manager/Admin only, sidebar System administration; hidden until migrations
  009 and 010 have run). One form, one Save:
  - **Due-time targets** per priority (first reply, resolved) as a number plus minutes / hours / office days.
    Checked: first reply 5 min to 10 office days, resolved 15 min to 60 office days and not before the first reply,
    and a more urgent priority never gets more time than a less urgent one.
  - **Office hours**: office days (Mon to Sun pills) and opening / closing time (at least one hour apart).
  - **Waiting periods**: auto-close resolved tickets after 1 to 60 days; delete saved drafts after 7 to 365 days.
- Mistakes are shown under each field and nothing is saved; what was typed stays. A warning appears when leaving
  with unsaved changes. Every save writes one audit entry listing each change in plain words ("Auto-close (days):
  7 → 9"); changing the office hours also records that office-day targets now mean the new day length.
- Targets saved in office days stay "office days" when the office hours change.
- `lib/settings.php` (reading, checking and saving); `sliders` and `calendar` icons.

### Changed
- Due times (`sla_minutes()`), office hours (`office_hours()`), auto-close and draft clean-up read the Settings
  page first, then `config.php`. New targets apply to new tickets and to priority changes; existing due times stay.
- Service levels page links to Settings instead of saying "set in config.php"; FAQs show the auto-close days in use.

## Module 6: Audit log viewer (2026-11-29)

No database changes (reads the existing `audit_log` table).

### Added
- **Audit log** (`admin/audit.php`, IT Manager/Admin only, sidebar System administration). Read-only; nothing can be
  changed or deleted from the page. Every recorded action in plain words (about 40 event names), coloured by how
  much it matters (normal, worth a look, security problem); unknown future events still show, under Settings & reports.
- "Last 7 days" cards: failed sign-ins, lock-outs, access refused, account changes, settings changes. Each card opens
  exactly the events it counts (lock-outs and refusals turn amber when above zero).
- Tabs with counts (All, Sign-in & security, Accounts, Tickets, Settings & reports, Access refused); period (today,
  7 / 30 / 90 days, everything, custom dates; reversed dates are swapped); one event type; search by person, email,
  details, IP address, ticket number or the event name shown on the page. 50 per page, filters kept when paging; an
  old page number past the end shows the last page.
- Details are shown as plain text (never as HTML); ticket numbers in them link to the ticket.
- **Export CSV** of the filtered entries (up to 10,000, newest first; if there are more, the file ends with a note
  saying so). Each export is itself recorded ("Audit log exported", with how many entries and which filters).
- `lib/audit_view.php` (event names, groups, filters; plain functions, no HTML).

## Module 5: User management (2026-11-29)

No database changes.

### Added
- **Edit details** in one dialog: name, email, role, support team (agents), department (required for employees),
  saved together (replaces the dropdowns that changed role / team / department at once). Your own role is locked.
  A new email clears old sign-in lockouts and signs the person out (they sign in with the new email).
- **Hand over tickets**: move everything a person still holds (open, in progress, waiting, escalated, reopened,
  resolved) to someone who works that ticket's team, or back to the team queue (unassigned and New; a resolved
  ticket stays resolved and a reopen then tells the whole team). History line, notification and audit per ticket.
- Nobody is left holding tickets they can no longer work: deactivating someone, changing an agent / admin to
  employee, or moving an agent to another team is refused while they hold tickets that change would strand.
- Filters: tabs (All, Employees, Agents, IT Manager/Admin, Pending first sign-in, Inactive) with counts, team /
  department, search (server side, works without JavaScript); clickable stat cards; open-ticket count per person.
- Row actions in a "⋯" menu (Edit details, Hand over tickets, Reset password, Deactivate / Reactivate). Add / Edit /
  Hand over open in a dialog (a page address too: ?add=1, ?edit=ID, ?handover=ID).
- `lib/users_admin.php` (rules); a reusable dialog helper in app.js (`dialog[data-modal]`).

## Categories page redesign (2026-11-28)

No database changes. Same rules as module 4; only the page and its flow changed.

### Changed
- Categories: request-type tabs (Access / Incident / Service) under the team tabs, one list at a time (the ITG page
  went from several screens to one). Each main category is a row that folds open to show its sub-categories and a
  one-line "Add sub-category" (name, optional description, needs approval). Row actions (Edit, Move up / down,
  Switch off / on) are in a "⋯" menu. Add and Edit open in a dialog (a page address too, so it works without
  JavaScript; a mistake brings it back with the message and the text). "Find a category" filters as you type and
  opens a category when a sub-category matches. Rows stay open after actions; tabs count every category.

## Module 4: Categories and Departments admin (2026-11-28)

No database changes (the tables already had every field).

### Added
- **Categories** (`admin/categories.php`, IT Manager/Admin, sidebar System administration): the request catalog per
  team (ITG, CCG, TSG, IMS tabs) and request type, with one level of sub-categories. Add, rename, describe, set
  "needs approval", move up / down, switch off / on, with ticket counts per category. Nothing is deleted: tickets keep
  their category. Changes show on Create New Ticket at once; approval changes apply to new tickets only. Mistakes
  show under the field with the text kept.
- **Departments** (`admin/departments.php`, sidebar Users & organization): add (code + name), rename, switch off / on,
  with people and ticket counts. The code never changes (badges and portal colours use it). A department with active
  people cannot be switched off; an old department without a code cannot be switched on.
- Rules in `lib/catalog_admin.php`; every change is in the audit log ("settings_changed").

### Changed / fixed
- A sub-category can only be chosen (change category, move to another team) while its main category is on.
- The last active sub-category of a main category cannot be switched off (the main category would otherwise become
  pickable without its approval setting); a main category's approval setting is kept when it is saved as a heading.

## Module 3: live bell (2026-11-26)

No database changes.

### Added
- The bell updates by itself: about every 30 seconds while the page is visible (and at once when you come back to
  the tab) the unread count, the profile-menu count, the tab title ("(3) Dashboard") and the bell list refresh. The
  list is only replaced while the bell is closed. New notifications pop up (one message with "Open ticket", or
  "N new notifications" with "View all"); nothing pops up about the ticket you are looking at (its live chat shows
  it, and tells the bell to refresh so the count drops at once). Pop-ups close after about 9 seconds (later while
  the pointer or focus is on them); no animation with "reduce motion".
- `notifications_poll.php`: the check (JSON, own notifications only). A passive request (PASSIVE_REQUEST): it does
  not refresh the idle timer. It looks 50 ids back so a notification saved by a slower transaction still pops up;
  the page remembers which ids it has shown. Signed out: 401 and the page stops asking.
- `latest_notification_id()`, `bell_list_html()` (shared by the page and the check).

## Module 2: staff pages in the same design as the employee pages (2026-11-25)

No database changes. Look only: no behaviour changed.

### Changed
- Queue, Approvals, Users, Reports, Service levels, Notifications and Test mailbox: the portal-colour banner header
  (as on the dashboard, My Tickets and the ticket page), with the page's main action as a white banner button
  (Add user opens the new-user form, All tickets (CSV), Mark all as read, Delete all).
- Queue and Notifications: tabs as pills in the toolbar card, with numbers; bars with 4 tabs or fewer stay one spread
  row on medium screens (the 2 x 4 grid is only for My Tickets' 8 tabs).
- Notifications: unread rows have a light tint and a thin bar in the portal colour (was a heavy block).
- Service levels: the next 8 holidays, the rest behind "Show N more" (stays open after removing one from it).
- Staff dashboard: compact quick-access cards in one row (4 for agents, 5 for the IT Manager/Admin), stacking on
  phones; five stat cards on medium widths are 3 + 2 with the last two sharing the row (no empty gap).
- Test mailbox: a proper empty state with an icon.

## Module 1: move a ticket to another team, resolve with a solution note (2026-11-25)

No database changes (the notification type and history events are free text).

### Added
- Ticket page, staff: **Move to another team** (Manage card). Pick the new team's category and say why. The ticket
  goes to that team as New and unassigned, keeps its due times and history; the reason is an internal note for the
  new team; escalation details are cleared. The requester, the new team, the previous owner and the escalation
  contact are told (new notification "Ticket moved to another team"). The history shows "moved the ticket from ITG
  support to CCG support". Agents of the old team can no longer open it and land on the queue. Into a category that
  needs approval (never approved before): it waits for the IT Manager/Admin first and the clock starts again; the
  person who moved it cannot approve it.
- **Resolve with a solution note**: resolving (Manage → Status → Resolved, or a reply with "Then: Resolved") needs a
  short public note of what was done (10+ characters, never an internal note). The requester sees it as **What was
  done** in "Is it fixed?", and the reply carries a green **Solution** tag in the conversation (live chat too).

### Changed
- `change_status(..., 'resolved')` refuses without a note; use `resolve_ticket()`. `insert_comment()` returns the
  new comment id. `can_approve_ticket()` also blocks the person who moved a ticket into approval.

## Round 4: attention buttons, employee menu, back trail, tab numbers (2026-11-24)

No database changes.

### Changed
- Needs your attention: black Review request / Open ticket buttons; hover fills them black (smooth); dark mode
  uses a solid black button.
- Employee sidebar: FAQs under Create New Ticket; Change Password removed (still in My Profile and the profile
  menu). Staff and admin menus unchanged.
- Ticket page: Raise a new ticket is a button at the side of the closed / cancelled / not-approved notice.
- Back button: 1px border in the portal colour. Behaviour: a trail of the pages visited in the tab
  (sessionStorage); Back goes one step back along it and ends at home (the dashboard), never bounces between two
  pages, and counts the same page twice in a row once. No trail: home. body[data-home] gives home.
- My Tickets tabs: a number on every tab (Resolved, Closed, All too); spread across the bar on wide screens,
  a 2 x 4 grid on medium screens, swipe row on phones.

### Fixed
- Tab rows that scroll on phones: the current tab is brought fully into view (measured inside the row, again
  after the web font loads) and the last tab is no longer cut off.

## Live ticket chat and team icons on the dashboard (2026-11-24)

No database changes.

### Added
- Ticket page: live chat. While the ticket is open and the tab is visible, new messages and events appear by
  themselves every 5 seconds (only what is new is added); the message count updates and a Live mark shows it is on.
  At the bottom it follows the new message; scrolled up, a New messages button appears instead. A status change
  by someone else shows a bar with Reload. New notifications for the ticket are marked read while watching.
  Paused while the tab is hidden, slower after errors, stopped when signed out; off for closed, cancelled and
  not-approved tickets.
- tickets/messages.php: the live check (JSON). Same permission checks as the ticket page; internal notes only
  for staff. A passive request (PASSIVE_REQUEST): it does not refresh the idle timer, so the inactivity sign-out
  still happens on time.

### Changed
- The conversation is drawn by chat_thread_html() (includes/ticket_ui.php), shared by the page and the live check;
  every item has a stable data-key.
- Dashboard team cards use the team icons (monitor, calculator, wrench, shield), as on Create New Ticket.

## UI round 3: new ticket, review step, ticket chat, profile, change password, motion (2026-11-24)

No database changes.

### Changed
- List toolbar (My Tickets, Approvals): all tabs on one row, full-width search row underneath.
- Create New Ticket: banner header; full-width form (the "Your request" side card is gone); team cards 2 x 2,
  larger, with an icon per team (ITG monitor, CCG calculator, TSG wrench, IMS shield) and the dashboard-style
  coloured hover and a check badge; request types share the row equally; Category and Sub-category side by side;
  every step after the team behind a divider with one heading style; send / draft / cancel on their own bar;
  full-width stepper with a line between the numbers (green once done).
- Create New Ticket review step: "Proceed" checks the form, then shows "Review your request" (team, subject,
  badges, all answers, description, justification, attached files, where it goes) with Send ticket / Cancel /
  Edit details. Same form, so attachments are kept. Browser Back and the page Back return to editing; Enter no
  longer reloads the form. Without JavaScript the button stays "Send ticket".
- Ticket page: banner with reference, team, status, priority and the next step; conversation as a messaging
  thread (original request card, your messages on the right in the portal colour, others on the left with avatar,
  amber internal notes, day separators, centred event lines, scrolls to the newest); composer docked under it
  (growing box, paperclip, drag-drop and paste, Ctrl+Enter sends; staff: internal-note toggle and "then set
  status"); side column grouped into Request / People / Timing plus Approval, Manage and Cancel cards.
- My profile: centred column; profile card with portal-colour cover, avatar, badges and stats (tickets raised,
  member since, last sign-in); Account details with icon rows; Security and appearance; activity timeline.
- Change password: centred card, tips on the portal colour, live rule checklist (also on the first sign-in screen).
- Motion: page-to-page cross-fade (Chrome/Edge View Transitions; fade-in elsewhere) with sidebar and top bar
  standing still; softer sidebar rail; menu sections fold smoothly; phone drawer dims the page smoothly; bell and
  profile menus and folding boxes fade in. All off with the device's "reduce motion" setting.
- app.js: the "Sending…" label goes on the button that was pressed.

## Phase 2: back buttons, My Tickets banner, toolbar and table (2026-11-24)

No database changes.

### Changed
- Back button on Notifications, Profile, Queue, Approvals, Users, Reports, Service levels and Mailbox (every page
  except the dashboard now has one); it lights up in the portal colour on hover.
- My Tickets header on the same portal-colour banner as the dashboard, with a white "Create New Ticket" button.
- Dashboard: 6 recent tickets and 5 FAQs; both cards are the same height.
- List toolbar (My Tickets, Approvals): pill tabs, active tab filled in the portal colour, counts as pills,
  pill-shaped search field and Search button; pills wrap inside the bar on wide screens.
- Ticket tables: header row tinted in the portal colour.
- My Tickets rows: fixed column widths, 15 px titles, "Last update" right-aligned, unread bar on wide screens.

## Dashboard phase 1: banner, clock, coloured hovers, FAQs card (2026-11-24)

No database changes.

### Changed
- Top bar: the breadcrumb sits on the bar's centre line (the in-page breadcrumb margin no longer applies there).
- Dashboard greeting on a banner in the portal colour (deeper tint in dark mode) with a live clock; "My requests"
  and "Create New Ticket" buttons side by side in the same white style (stacked on phones).
- Team cards and stat cards light up in their own colour on hover.
- "Needs your attention": 1 px brown border instead of the thick left stripe.
- Status chart and Recent notifications replaced by an FAQs card (5 common questions, View all, Search all answers).
- Recent tickets: team and status badges in fixed columns. FAQs and My requests shortcut cards removed.

## UI/UX polish and employee interface pass (2026-11-24)

No database changes. All UI-REVIEW.md items are done (see the file).

### Changed (polish pass)
- One fixed status colour scheme for everyone (Open is cyan); "Raised by you", badges under the ticket title and one
  next-step button per state (Reply to …, Confirm the fix, Review this request, Pick up this ticket).
- Ticket page: Details folded on phones with the conversation first; Details hides rows that say nothing new.
- Create New Ticket: errors under the field (red outline, jump to it), department taken from the account, even
  spacing, step indicator and a live "Your request" summary.
- My Tickets: friendlier empty states, Draft tag, tab row fades at the edge on phones.
- Queue filters apply on change and fold on phones; "Unassigned" instead of "Nobody"; text of 12.5-13 px minimum;
  softer dark "Needs your attention"; email addresses wrap only at @ or a dot.
- `new_ticket_check()` returns the field with the message (same rules; `new_ticket_problem()` unchanged for callers).

### Changed (employee interface pass)
- Shared controls: hover/focus on inputs, styled dropdowns, button hover/press/focus, choice cards with hover and a
  clear chosen state, team colour stripe on the team choices, priority badges with a dot, search boxes with an icon.
- Ticket conversation as a chat: your messages on the right, attachments as file chips, Send button with an icon.
- Notifications: unread clearly marked (bar, bold), read muted. Dashboard shows 7 recent tickets.
- FAQs became a help centre: search as you type, topic links and topic cards, 5 new answers.
- Sidebar: current-page marker and smooth hover.

## Paste and drag-and-drop attachments, warning before leaving unsent text (2026-11-24)

No database changes.

### Added
- **Attachments** (Create New Ticket, Reply, Reopen): paste a screenshot with **Ctrl+V** anywhere in the form (named
  `screenshot-YYYYMMDD-HHMMSS.png`), **drag files** onto the attachment box, and "Choose Files" now adds to the files
  already chosen. Chosen files are listed with size and a remove button; wrong type, too large or more than 5 files
  are shown at once (the server checks again). Without JavaScript the plain file picker works as before.
- **Leave warning**: the browser asks "Leave site?" when a new ticket, reply or reopen box has text or files that were
  not sent. No warning after sending or saving a draft, or when nothing was typed. After a validation error the
  returned text counts as unsent.

### Not built
- Help & Support contact card (waiting for real phone numbers and contacts).

## Unread updates, My Profile, progress tracker (2026-11-24)

No database changes.

### Added
- **My Tickets**: tickets with a notification you have not read are bold with a dot ("New update" for screen readers);
  new tab **Unread updates (n)**. Opening the ticket clears it (`unread_ticket_counts()`).
- **My Profile** (`profile.php`, every role, read-only; sidebar Account → My Profile and the profile menu): name, email,
  role, department / team with its colour, account dates, Change password link, light/dark switch, your recent
  sign-ins and password changes (own entries only, no IP addresses).
- **Progress tracker** on the ticket page (Figma stepsFor): Submitted → Approval (only when needed) → Assigned →
  In progress → Fixed, with dates and names; Waiting on you / Escalated / Reopened as notes, Not approved and
  Cancelled marked with a red ✕ and the rest crossed out. Vertical list on phones (≤ 640 px).

### Changed
- The light/dark switch script handles more than one switch on a page.
- UI-REVIEW.md: new item 10 (long values break mid-word in Details lists on phones).

## Setup: email link, demo locations, scheduled task (2026-11-24)

No database changes.

### Changed
- `config.example.php`: a demo `'locations'` list (8 made-up offices and sites, marked DEMO). `config.php` on this PC
  (not committed) has `'app_url'` and the same demo list.
- This PC: Windows scheduled task **"PMSG cron"** runs `cron
un.php` with `php-win.exe` every 5 minutes (email
  queue, due-soon / overdue notices, auto-close, daily clean-up). Details and how to turn it off: HANDOFF.md
  "Setup on this PC".

## Reports (Phase 4 complete) (2026-11-24)

No database changes.

### Added
- **Reports** (`admin/reports.php`, sidebar "Reports & Analytics", IT Manager/Admin only) for a period (7 / 30 / 90 days,
  12 months, all time, custom dates; default 30 days):
  - **Overview**: tickets raised, resolution rate, SLA compliance %, average first reply and resolution (office
    hours), average rating; "Raised vs resolved" and "Tickets by team" charts; tables by team, category, priority,
    status.
  - **Agents**, **Departments** (requester's department) and **Ratings** (spread of stars, latest comments).
  - **CSV download** for every table and for all tickets in the period (UTF-8 for Excel, formula-safe cells,
    written to the audit log as `report_exported`).
  - Charts are inline SVG (no library; colours `--rep-a` / `--rep-b`, checked for colour-blind safety in light and
    dark), each with a table of the same numbers. Definitions under "How these numbers are counted".
- `lib/reports.php` (numbers), `includes/report_ui.php` (charts and tables).

### Fixed
- Closing a resolved ticket erased its "Resolved" time. Closing now keeps it; reports take the time of tickets closed
  earlier from their timeline.

## Phase 4: rating, auto-close + clean-up, office-hours SLA, workflow items (2026-11-23)

**Upgrade:** back up, then run `database/migrations/009_phase4.sql` (adds columns and two statuses to `tickets`,
columns to `ticket_drafts`, tables `priority_matrix` and `holidays`; safe to run twice). Done on this PC 2026-11-23.
Until it has run every Phase 4 feature stays hidden (`phase4_ready()`). Then schedule ONE Windows task every
5 minutes: `C:\xampp\php\php.exe C:\xampp\htdocs\ticketing\cron\run.php`.

### Added
- **Satisfaction rating**: "Yes, it's fixed" opens a box with 1–5 stars (required) and an optional comment, then
  "Confirm and close". Shown in Details and the timeline; the agent's "Fix confirmed" notification includes it.
- **Auto-close**: Resolved tickets close by themselves after `auto_close_days` (7) without an answer ("System" in
  the timeline, the requester is told). **Clean-up** once a day: sent/failed emails, reset codes, failed sign-ins and
  read notifications older than `retention.technical_days`, drafts older than `drafts_keep_days` (30). Closed
  tickets, attachments and audit entries are only counted until the retention periods are confirmed.
- **Office-hours SLA** (`lib/sla.php`): due times count office days/hours and skip holidays; targets are office time
  (`sla_office_targets`; one day = one office day). The clock pauses while "Waiting on requester" and the due times
  move on by the time waited. Lists show **Overdue**, **Due soon** (< 2 office hours or < 20% left) or **Paused**.
  `cron/run.php` sends "Due soon" to the agent (or team) and "Overdue" to the agent and admins, once per ticket.
- **Workflow items**: new tickets ask "How many people are affected?" (impact) and "How much does it stop your work?"
  (urgency); the priority comes from the priority matrix and is shown on the form. Optional **Location** (suggestions
  from `'locations'` in config.php). **Business justification** required for requests that need approval (shown to
  approvers and staff under the description). **Escalate ticket** (staff, Manage panel): level, responsible person,
  reason (internal), target date → status **Escalated**; notifies the person, admins and the requester.
  A requester's reopen now gives status **Reopened**. Drafts keep the new answers.
- **Service Levels** page (IT Manager/Admin, System Administration): edit the priority matrix, add/remove holidays,
  see office hours, targets and the auto-close period.
- `cron/run.php` (email + SLA notices + auto-close + daily clean-up), `lib/maintenance.php`.

### Changed
- Status lists and counts include Escalated (counts as in progress) and Reopened (counts as open).
- FAQs: what Escalated / Reopened mean, rating and automatic close.

## Phase 3 (b)–(f): bell, notifications page, pop-ups, emails, dashboard panel (2026-11-23)

No database changes. **Optional:** add `'app_url' => 'http://localhost/ticketing',` to `config.php` (see
`config.example.php`) so notification emails get an "Open the ticket" button; without it they say "Sign in to see it".

### Added
- **Bell** in the top bar (every role): red unread count (9+), the latest 5, View all, Mark all as read, "You're all
  caught up". Clicking an item (a POST form) marks it read and opens the ticket. Full width on phones.
- **Notifications page** (`notifications.php`, also in the profile menu): All / Unread tabs, Mark as read, Delete,
  25 per page. Only the person's own notifications can be changed; other ids are ignored.
- Opening a ticket marks your notifications about it read (the one GET exception, added to RULES.md §4.4).
- **Pop-up messages** (Figma toast) for messages after an action: bottom-right, gone after about 6 s, paused while
  hovered or focused, × to close; errors stay until closed. Form mistakes still show next to the form.
- **Emails**: one per notification through the email queue (subject "[PMSG-…] Ticket resolved"). `redirect()` sends
  queued email after the page has gone; `cron/send_email.php` sends the rest. Link only from `app_url`, never from
  the request's Host header.
- Employee dashboard: **Recent notifications** (latest 4) under the status chart.
- FAQs: "Still a problem?" / "Yes, it's fixed" wording and a question about notifications.

### Changed
- `safe_back()` helper (also used by `theme.php`); `lib/mailer.php` is loaded with `require_once` everywhere.

### Later
- Bell count updating without a page reload.

## Phase 3 (a): notifications are recorded at each event (2026-11-23)

No database changes (uses the `notifications` table from migration 007). Nothing is shown yet: the bell,
notifications page, pop-ups, emails and dashboard panel follow in steps (b)–(f).

### Added
- `lib/notifications.php`: who is told about what (PLAN.md §6 Phase 3 table) and the message text.
  Called from the ticket functions in `lib/tickets.php` inside their transaction, so a failed change leaves no
  notification behind.
- Events: submitted, needs approval, approved / not approved, assigned (also when an agent picks up a ticket),
  agent reply, asks for info, employee reply (assigned agent, or the team while unassigned), priority changed,
  resolved, reopened, "Yes, it's fixed", closed.
- Rules: nobody is notified about their own action (except the "ticket submitted" confirmation); inactive accounts
  and internal notes notify nobody; "the team" = that team's agents plus all-team agents (admins only where the
  PLAN table says so).

## "Yes, it's fixed" on resolved tickets (2026-11-23)

No database changes.

### Added
- Ticket page, Resolved, for the requester: a green **"Is it fixed?"** box at the top with **Yes, it's fixed**
  (asks to confirm, then closes the ticket: "Thank you for confirming…") and **Still a problem?**
  (`confirm_fixed()` in `lib/tickets.php`, same requester-only rule as reopening; timeline shows Resolved → Closed).

### Changed
- The reopen box is folded ("Still a problem? Reopen this ticket") until it is needed; "Still a problem?" or a
  link ending in `#reopen` opens it with the cursor in the text field. It stays open after a failed reopen.

### Later
- Star rating (CSAT) when confirming, as in Figma: Phase 4 (needs new columns).
- Telling the agent / IT Manager that the requester confirmed: Phase 3 notifications.

## FAQs in the sidebar, "Needs your attention" for everyone (2026-11-23)

No database changes.

### Added
- **FAQs** in the sidebar (Account section, every role); the Help center page and dashboard card are now called FAQs.
- Staff dashboards: **Needs your attention** below the quick-access cards - tickets assigned to you where the
  requester replied, and overdue tickets that are yours or unassigned (`staff_attention_tickets()`).

### Changed
- The attention panel is always shown on dashboards; with nothing to do it says "You're all caught up".
  Shared template `includes/attention_panel.php` for employees and staff.

## UI fixes: lists, phones, staff dashboards, Back buttons (2026-11-23)

No database changes.

### Changed
- Ticket lists (My Tickets, queue, approvals): one meta line under the subject (`ticket_meta()`): reference in
  code font, team badge in its own colour, request type; category on its own line in the queue and approvals.
  "General (before request types)" now reads "General".
- Phones: ticket lists are compact cards (badges in one row, time on the right); Users page cards are tighter.
- Queue table headings stay on one line.
- "Create New Ticket" wording everywhere (My Tickets, all dashboards, the form title).
- Agent and admin dashboards use the new style: date line, cards with detail lines, quick-access cards
  instead of the old link tiles.
- Back buttons on the ticket page, Create New Ticket and Change password (return to the exact list you came from).

## Quick access cards and Help center (2026-11-23)

No database changes.

### Added
- Employee dashboard: six quick-access cards below the stat cards (IT Support, Cost Control Group, Technical
  Services, Integrated Management, Help center, My requests). Team cards open Create New Ticket with that team
  already chosen (`tickets/new.php?team=ITG`). Order: cards → quick access → Needs your attention → recent + chart.
- Help center page (`help.php`): FAQs, who does what, what the statuses mean, tips for a good ticket.
- "← Back" button (`back_button()` in helpers.php): returns to the previous page of the app, or a fallback page.

### Removed
- The "Need help?" card (replaced by the Help center card).

## Saved drafts (2026-11-23)

**Upgrade:** back up the database first, then run `database/migrations/008_ticket_drafts.sql` in phpMyAdmin
(adds one table, safe to run again). Done on this PC 2026-11-23. Until it has run, draft features stay hidden.

### Added
- New ticket form: **Save as draft** (as soon as a team is chosen, and next to Send ticket). A note shows when a
  draft is being edited; saving again updates it; sending the ticket removes the draft. Attachments are not kept.
- My Tickets → **Drafts** tab (count, Continue, Delete with confirmation). Only the owner sees their drafts;
  other ids are "not found". Drafts have no PMSG number and never appear to staff or in ticket counts.
- Employee dashboard: **Saved drafts** card; cards follow the page's real width (6 / 3 / 2 per row).
- Table `ticket_drafts` (migration 008, also in `schema.sql`); max 50 drafts per person.

### Later
- Delete drafts older than 30 days in the Phase 4 clean-up job.

## Employee dashboard: Rejected card and "Needs your attention" (2026-11-23)

No database changes.

### Changed
- The "Waiting on you" card is replaced by **Rejected** (requests not approved), linking to My Tickets → Closed.
- The "Waiting on you" bar at the top is replaced by a **Needs your attention** panel below the cards: each ticket
  waiting for the employee's reply ("Reply to TSG") or resolved ("Review the resolution") with a "Review request"
  button; replies first, up to 5, then "N more in My Tickets".
- Status chart: separate red "Rejected" slice (`--chart-rejected`, light and dark).

## Phone search and dashboard heading (2026-11-23)

No database changes.

### Changed
- Phones (≤ 820px), every page: the top bar shows a search icon instead of a squeezed box; it opens a full-width
  search box under the bar (Esc or a tap outside closes it). Without JavaScript it links to the ticket list.
- Employee dashboard heading: date line ("Monday, November 23"), shorter subtitle, button "Create New Ticket"
  (same as the menu), centred on the heading block.

## Employee dashboard, phase 2 (2026-11-23)

No database changes. Staff and admin dashboards are unchanged.

### Added
- "Ticket status overview": ring chart (server-drawn SVG, no library) of Open / In progress / Waiting on you /
  Resolved / Closed or cancelled with a legend and counts; `--chart-*` colour tokens (light and dark, ≥ 3:1).
- "Waiting on you" notice at the top: one ticket → team, reference and "Answer now"; several → teams, count and
  "Show them" (My Tickets → Waiting).
- "Need help?" card linking to Create New Ticket.
- Brand-new employee: "You have no tickets yet" with "Create your first ticket" instead of zeros, list and chart.

### Changed
- The New ticket / My tickets / Account security cards are removed from the employee dashboard.
- Recent tickets and the chart sit side by side and wrap when space is short (also when the sidebar pushes the
  page); recent-ticket rows adapt to the panel width. Phones: Total across the top, then two cards per row.
- Sidebar rail: text fades out before the rail narrows (no clipped words while closing).

## Sidebar icon rail (2026-11-23)

No database changes.

### Changed
- Desktop (> 1024px): the sidebar is a 72px icon rail by default. It opens to 252px on hover (after 150ms) or
  keyboard focus (at once) and closes 300ms after the pointer leaves. The page is pushed over, not covered; width
  and content move together (220ms), instantly with reduced motion. Section titles become a short line and count
  badges a dot on the icon in the rail, so icons never move. The active page stays highlighted.
- "Keep menu open" pin at the bottom (remembered in the `pmsg_sidebar_pin` preference cookie); the old collapse
  button and `pmsg_sidebar` cookie are gone, so everyone starts with the rail.
- Phones and tablets (≤ 1024px): unchanged slide-in drawer with backdrop.
- When the rail finishes opening or closing, a resize event is sent so charts can redraw.

## Light / dark switch (2026-11-23)

No database changes.

### Added
- One Light/Dark switch in the profile menu (pill switch: sun + dark knob = light, light knob + moon = dark).
  Switches instantly; remembered per browser in a preference cookie (`pmsg_theme`), so it survives refresh and
  new sign-ins. Until it is used, the app follows the device setting. The server draws the page in the chosen
  theme (no flash). Without JavaScript the switch posts to `theme.php`.
- Every dark-mode block in style.css also has a "chosen Dark" copy; choosing Light turns the device-dark rules off.
  Sign-in pages stay light.

### Fixed
- Danger buttons on hover were unreadable in dark mode (white on light pink): new `--on-error` token.
- Menu and card hover shadows were invisible in dark mode: new `--shadow-pop` / `--shadow-hover` tokens.

## Employee dashboard, phase 1 (2026-11-23)

No database changes. Staff and admin dashboards are unchanged.

### Changed
- Five stat cards: Total · Open · In progress · Waiting on you · Resolved, each with a short detail line
  ("22 active tickets", "1 waiting for approval", "2 closed"); same height, labels on one line.

### Fixed
- "Resolved" showed 0 when tickets were closed: it now counts resolved and closed tickets.

### Added
- "My recent tickets": the 5 most recently updated tickets with reference, subject, team badge in the team's own
  colour, status and last update; each row opens the ticket. Team colour tokens (light and dark) in style.css.

## Sign-in page polish (2026-11-23)

No database changes.

### Changed
- Sign-in pages (login, forgot password, reset, first password) are always light, also in dark mode.
- Left panel: no decorative circles; smoother blue-to-navy gradient; smaller title with even line spacing;
  logo, system name and description laid out as three clear sections.
- Right panel: form centred and at most 560px wide; even spacing; smaller heading.
- Email and password boxes: same 56px white boxes, light-grey border, blue focus ring, red when there is a problem.
- Remember me is unticked unless it was chosen before; larger click area. Forgot password has hover/focus states.
- Bottom line reads "Secure access to your workspace".

### Added
- Empty or wrong-domain boxes show a message under the box (checked in the browser and again on the server).
- Sign in button shows "Signing in…" with a spinner and cannot be pressed twice.
- Messages on the sign-in page are compact boxes with an icon, a bold title and a close button.
  "Signed out successfully" closes by itself after 6 seconds; errors and "Session ended" stay.

## Step C: Figma app layout (2026-11-23)

No database changes.

### Changed
- **Every signed-in page uses the Figma shell** (`includes/header.php`, `Design/figma-export/src/shell.tsx`):
  - Dark **left sidebar** in the team's shade (navy for ITG and IT Manager/Admin, dark teal CCG, dark purple TSG,
    dark brown IMS) with the "P · PMSG Ticketing System" mark, a role box (team badge such as "TSG · Purple",
    portal name and scope) and the menu for the person's role, grouped in Figma's sections with icons:
    - Employee Portal: Dashboard, My Tickets, Create New Ticket; Account.
    - Support Workspace: Dashboard; Ticket Management (My Assigned Tickets, Available Tickets, All Team Tickets);
      My Requests; Account.
    - IT Manager/Admin Console: Overview; Ticket Management (All Tickets, Unassigned Tickets, Ticket Approvals,
      Assigned to Me); Users & Organization; System Administration (Test Mailbox, test mode only); My Requests; Account.
  - Red count badges: Unassigned / Available tickets, Ticket Approvals, My Tickets waiting on you.
  - Sections fold; the sidebar collapses to icons on desktop (expands on hover, remembered); on tablets and
    phones it is a slide-in drawer (works without JavaScript).
  - **Top bar**: team chip, breadcrumb ("Support Workspace › Available Tickets"), search (staff: the queue;
    employees: their own tickets) and a profile menu (email, Change password, Sign out).
- DM Sans for text and Manrope for headings on every page; Figma colours, radii and stat cards with icons.
- Change password is a normal page inside the app ("Change Password" in the menu); the first sign-in with a
  temporary password keeps the sign-in look ("Choose your password").
- Queue Team filter says "All teams".

### Fixed
- Dark mode: the highlighted menu item uses dark text on the light team colours (contrast 5.8–10.1).
- Dashboard "New ticket" button stays beside the heading.

### Not in this step (Figma screens for later phases)
- Notification bell and page (Phase 3); Knowledge Base, Messages, Profile, Help, SLA, reports and admin
  settings pages (Phases 4, 5 and 7). They are left out of the menu until they exist.

## Polish before the Figma restyle (2026-11-20)

### Changed
- Wording no longer says "IT support" now that CCG, TSG and IMS are support teams too: the ticket page names the
  ticket's team ("TSG support is waiting for your answer", "Write your reply to TSG support…"), the dashboard says
  "With the support teams", internal notes say "only support staff can see it", and the reset email says
  "No one from the company will ever ask you for it".
- PLAN.md brought up to date: status, roles (IT Manager/Admin), Step C (Figma layout), the approved
  notification table, the workflow items decided for Phase 4 (Impact × Urgency, Location and Justification,
  Escalated and Reopened statuses; auto-assignment kept as built for now), and open items.

## Four support teams, one IT Manager/Admin role (2026-11-20)

**Upgrade:** back up the database first (phpMyAdmin → `ticketing` → Export → Quick → SQL → Go), then paste
`database/migrations/007_four_teams.sql` into phpMyAdmin → SQL → Go (safe to run again). Then, in Users, set the team
of each TSG and IMS agent. Copy the new `office_*` and `retention` settings from `config.example.php` (done on this PC).

### Added
- **TSG – Technical Services Group** and **IMS – Integrated Management System** are support teams, like ITG and CCG:
  agents can belong to them, tickets are routed to them, and each sees only its own tickets.
- Request catalog for TSG (service: drawings, technical review, site support, materials and testing, technical
  documents) and IMS (service: document control, audits, corrective action, training records; incident:
  non-conformance, incident or near miss, safety and environmental concerns). "New or revised procedure or form"
  needs approval. These are a draft until the TSG and IMS heads confirm them.
- New ticket form adapts per team: teams with one request type (CCG, TSG) skip that question; IMS offers Service
  or Incident; ITG keeps Access, Incident and Service.
- `notifications` table, ready for the Phase 3 bell.
- Settings: `office_days`, `office_start`, `office_end` (Mon–Fri 8:00–17:00, used by Phase 4 due times) and
  `retention` (tickets 3 years, attachments 1 year, audit log 2 years, technical data 30 days; the clean-up job
  comes with the Phase 4 scheduled tasks).

### Changed
- **IT Manager and Admin are one role, "IT Manager/Admin"** (`admin`): approves requests, sees every team, manages
  users. Existing IT Manager accounts become IT Manager/Admin. Dark navy colour theme for this role.
- Full department names: Cost Control Group, Technical Services Group, Integrated Management System.
- Replies by admins are labelled "IT Manager/Admin", by agents "Support team" (was "IT support").

## Fixes after review (2026-11-20)

### Fixed
- **Change password from the menu crashed** (error page). The shared page header overwrote the page's signed-in
  user on sign-in style pages; it now uses its own variable.
- **A reset in progress was lost** when someone signed in or out in the same browser. The "Create a new password"
  form now asks for the work email when it isn't known, and "Already have a code?" on the Forgot password page
  goes straight to it.
- Test mailbox: subjects look like links and the whole row opens the email.
- **Finishing a reset while someone else (e.g. the admin) was signed in on the same browser** sent you to that
  person's dashboard and did not change the password. The reset now completes, signs that browser out, and shows the
  sign-in page. The reset pages warn when someone is signed in.
- Emailed reset codes stop working when the password is changed another way (admin reset, Change password).
- The "too many codes this hour" message is now a clear box at the top, and says no code was sent.
- **"Your session expired" when saving the new password** after signing in or out in another tab. Signing in
  starts a new session, which invalidated the security token of a reset form that was already open. The reset pages
  now use their own token in a separate cookie (`pmsg_session_reset`: HttpOnly, SameSite=Strict, compared with the
  form, plus an Origin check), so they keep CSRF protection without depending on the sign-in session.

### Changed
- Password reset pages follow the Figma screens: **Forgot your password?** → **Check your email** (Enter reset
  code / Resend code) → **Create a new password** (code, new password and confirm on one page, with an error under
  each field). Mistakes in the new password no longer use up wrong-code tries.
- Time zone `Asia/Manila` (Philippines; same clock as before).
- Team label "ITG – Information Technology Group" (was "IT Support Group").
- Browser tab icon (`assets/img/favicon.svg`).

## Self-service password reset by emailed code (2026-11-20)

**Upgrade:** paste `database/migrations/006_password_reset.sql` into phpMyAdmin → SQL → Go (safe to run again).
Copy the new `reset_*` and `mail` settings from `config.example.php` into `config.php` (already done on this PC).
PHPMailer is installed with Composer in `vendor/` (on another PC: `composer install`).

### Added
- **Forgot password?** now works without IT: work email → 6-digit code by email → new password (3 steps,
  same look as the sign-in page). The code works for 15 minutes, once; 5 wrong tries cancel it; only the newest
  code works. At most 3 codes per email and 10 per IP address per hour.
- The page answers the same way whether or not an email has an account; inactive accounts get no code.
- Only a hash of the code is stored, and the email text is wiped from the queue once sent.
- A successful reset signs the account out everywhere and clears any temporary password.
- Audit actions `password_reset_requested`, `_unknown`, `_inactive`, `_throttled`, `_code_failed`, `_code_ok`, `_done`.
- **Email queue** (`email_queue`, `lib/mailer.php`): pages never wait for the mail server; mail is sent right after the
  page is delivered, and `cron/send_email.php` retries failures. Phase 3 notifications will use the same queue.
- **Test mode** (`'transport' => 'file'`): emails are saved as `.eml` files in `<storage_path>\mail` until SMTP is set up.
- **Test mailbox** (`admin/mailbox.php`, admins only, menu item shown only in test mode): read every email the system
  would have sent, e.g. a reset code during a demo; "Delete all". Returns 404 once `transport` is `smtp`.
  Audit actions `test_mailbox_read`, `test_mailbox_cleared`. The code page shows a test-mode hint.
- `vendor/`, `cron/` and `composer.json`/`.lock` are blocked from the web.

## Sign-in redesign, role landing pages and department colours (2026-11-20)

**Upgrade:** paste `database/paste_004_005.sql` into phpMyAdmin → `ticketing` → SQL → Go
(runs 004 if it is not in yet, then 005; safe to run again). Then, in Users, choose each employee's department.

### Added
- **New sign-in page** from the Figma design (`Design/screens/log in page.png`): blue brand panel with the
  DCI logo and "PMSG Ticketing System", "Welcome back" form, eye button to show the password,
  Remember me, Forgot password?, security note. DM Sans / Manrope fonts saved in `assets/fonts/`
  (the Content-Security-Policy is unchanged). Stacks into one column on phones.
- **Email + password only**: no role cards and no department choice on the sign-in page. The account
  decides where people land (`home_for()`): employees and IT Managers/admins → dashboard,
  ITG / CCG agents → their team's queue.
- **Departments ITG, CCG, TSG, IMS** (migration 005: `departments.code`, `users.department_id`).
  Employees see their department's colours (blue, teal, purple, orange); ITG agents blue, CCG agents teal.
  Teal and orange use their darker shade on buttons for readable white text.
- **Users page**: Department field, required for employees, plus a department picker on each row
  (audit action `department_changed`).
- **Remember me** remembers the email address only (HttpOnly cookie, 90 days). It cannot sign anyone in.
- **Forgot password?** page: ask the IT administrator for a reset (emailed reset codes come with Phase 3).

### Changed
- The 6 starter departments are now inactive (not deleted; old tickets keep them).
- The demo-only parts of the design were left out: role cards, department dropdown, prefilled email,
  "Demo prototype" note.

## Request types, ITG/CCG routing and IT Manager approval (2026-11-20)

**Upgrade:** in phpMyAdmin run `database/migrations/004_request_types_approval.sql`. Then, in Users,
give the IT Manager the new **IT Manager** role and set each agent's support team (ITG or CCG).
Nothing is deleted: the original 17 categories and every existing ticket are kept (existing tickets are marked ITG).

### Added
- **New ticket form is a chain**: team (ITG / CCG) → request type (Access, Incident, Service; CCG takes
  service requests only) → category → sub-category → details. Each step lists only what fits the step above;
  changing a step clears everything below it. Works with JavaScript off ("Continue" reloads the next step).
- **Catalog** (categories with `request_type`, `support_group`, `requires_approval`, `description`):
  Access Request (6 categories, all need approval), Incident Request (15 categories), ITG Service Request
  (5 categories, approval per sub-category, from the Figma design) and CCG Service Request (4 categories).
- **Approval**: the chosen sub-category decides it. Approval tickets start as *Waiting for approval* with no due
  times; the IT Manager approves (goes to the team as New, due times start) or declines with a reason
  (ticket ends as *Not approved*). Nobody approves their own request; admins can also decide.
- **Routing**: tickets carry `support_group`. Agents with a team see, and can be assigned, only that team's
  tickets, and only once approved or not needing approval. Admins and agents with no team see both (Team filter).
- **Approvals** page for IT Managers and admins; IT Manager dashboard; *Waiting for approval* tab in My tickets.
- New role `it_manager`, `users.support_group`, ticket statuses `pending_approval` and `rejected`,
  audit actions `ticket_approved`, `ticket_rejected`, `team_changed`.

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
