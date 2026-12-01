# PMSG Ticketing — Development Rules

These rules apply to every change, by every developer and every AI coding assistant.
If a rule blocks you, change the rule in this file first (with a reason), then the code.
The project plan and phases are in [PLAN.md](PLAN.md).

---

## 1. Golden rules

1. **Security first.** A feature that is not secure is not finished.
2. **Never trust input.** Everything from `$_GET`, `$_POST`, `$_FILES`, `$_COOKIE`, `$_SERVER` and the database is untrusted until validated or escaped.
3. **Check permission on the server, per record.** Hiding a button is not access control.
4. **Plain and readable over clever.** The next developer must understand a page in five minutes.
5. **One place for each thing.** Settings in `config.php`, colours in CSS tokens, shared logic in `includes/` or `lib/`.
6. **Never break existing data.** Schema changes are additive migrations.

---

## 2. Project structure

- Every page starts with `require __DIR__ . '/includes/bootstrap.php';` (adjust the path), then a `require_login()` or `require_role([...])` call **before any other logic**. The only public pages are `login.php`, `setup.php` (first run only) and `index.php`.
- Page files: handle POST at the top, then load data, then set `$page_title` / `$nav`, include `header.php`, output HTML, include `footer.php`.
- Business logic used by more than one page goes in `lib/*.php` as plain functions with no HTML.
- CLI scripts go in `cron/` and must exit immediately unless `PHP_SAPI === 'cli'`.
- No new third-party library without adding it to PLAN.md §1 with a reason. Front-end libraries are self-hosted in `assets/vendor/` (the CSP blocks CDNs).

## 3. PHP coding

- `declare(strict_types=1);` in every file under `includes/` and `lib/`. Type every parameter and return value.
- Names: `snake_case` functions and variables, `UPPER_CASE` constants, files `lower_snake.php`.
- Compare with `===`. Cast IDs with `(int)`. Use `in_array($x, LIST, true)` for allow-lists.
- Never use `extract()`, `eval()`, backticks, `exec()`/`shell_exec()`, or `$_REQUEST`.
- Errors: let exceptions reach the global handler; never `echo` an exception message. Log with `error_log('[ticketing] ...')`.
- After a successful POST, **redirect** (Post/Redirect/Get) with a `flash_set()` message. Re-render the form only on validation errors.
- Dates are stored as `DATETIME` in the server's timezone and shown with one shared format (`M j, Y g:i A`).

## 4. Security rules

### 4.1 Authentication
- Hash with `hash_password()` only (Argon2id). Verify with `password_verify()`. Never log, email or store a plain password, except the one-time temporary password shown on screen to the admin.
- Sign-in error messages stay generic: "Incorrect email or password." Never reveal whether an email exists.
- Every sign-in path goes through the per-email and per-IP throttle.
- Start a signed-in session **only** with `start_user_session()` (regenerates the ID, rotates CSRF).
- Any change that should sign a user out everywhere (password change/reset, deactivation, 2FA reset) must run `session_version = session_version + 1`.
- Temporary passwords expire (`temp_password_hours`) and force a change at first sign-in.
- Password rules live in `password_problem()` only: length first (min 10), block common/repetitive passwords and the user's email name. Do not add "must contain a symbol" rules.
- There is no public sign-up and no self-service reset by email until Phase 5 adds 2FA.

### 4.2 Sessions & cookies
- Cookies: `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS, path scoped to `base_url`. Do not change these in page code.
- Idle and absolute timeouts are in `config.php`. Do not extend them per page.
- Nothing sensitive in the session except `user_id`, `session_version`, timestamps and the CSRF token. Re-read the user from the database each request (`current_user()`).

### 4.3 Authorization
- Role check: `require_role(['agent','admin'])` at the top of the page, or `require_permission('reports.view')` for
  anything on the Roles & permissions grid (`lib/permissions.php`; admins always pass). A page someone may only view
  calls `deny_change()` for every POST it does not allow.
- Record check: every page or action that takes a ticket/comment/attachment ID calls the single shared check (`can_view_ticket($user, $ticket)`, `can_edit_ticket(...)`). If it fails, respond **404**, not 403, so IDs cannot be probed.
- Internal notes (`is_internal = 1`) are never sent to employees — filter in the SQL query, not in the template.
- Admins cannot demote or deactivate themselves; keep at least one active admin.

### 4.4 Forms & CSRF
- Every state-changing request is a **POST** with `csrf_field()` and `csrf_check()` first thing in the POST branch. GET requests never change data (sign-out included).
  *One exception (agreed 2026-11-23):* opening a ticket page marks **the viewer's own** notifications about that ticket as read. It changes nothing anyone else can see.
- Validate with allow-lists (roles, statuses, priorities) and length limits that match the database column.

### 4.5 Database
- Prepared statements with `?` placeholders for **every** value. Never concatenate user input into SQL. The only interpolation allowed is integers from `config.php` (e.g. `INTERVAL {$minutes} MINUTE`) after `(int)` cast.
- Use transactions when one action writes several tables (e.g. ticket + first event + attachment).
- Production uses a dedicated DB user with only `SELECT, INSERT, UPDATE, DELETE` on `ticketing`.

### 4.6 File uploads
- Allow-list: `png, jpg, jpeg, gif, webp, pdf, txt, log, docx, xlsx, zip`; max 10 MB per file, 5 files per comment.
- Check the real type with `finfo`, not the browser's MIME or the file name.
- Store outside the web root with a random name (`bin2hex(random_bytes(16))`); keep the original name in the database only.
- Serve only through `tickets/download.php` after the record permission check, with `Content-Disposition: attachment`, the stored MIME type and `X-Content-Type-Options: nosniff`.

### 4.7 Output
- Escape every dynamic value in HTML with `e()`. Use `(int)` for numbers. No raw `<?= $var ?>`.
- No inline `<script>`, `onclick=`, or `style=` attributes — the CSP blocks them. Behaviour goes in `assets/app.js` using `data-*` attributes.
- Ticket text is shown as plain text with line breaks (`nl2br(e($text))`). No HTML or Markdown from users.

### 4.8 Logging & audit
- Call `audit()` for: sign-in success/failure/lockout, sign-out, password change/reset, user create/role/activation changes, ticket assignment and status changes, settings changes, permission denials.
- Never put passwords, tokens, session IDs or file contents in logs or `audit_log.details`.

### 4.9 Secrets & deployment
- `config.php` with real credentials is never committed; commit `config.example.php` instead.
- Production: HTTPS only, `display_errors=Off`, `setup.php` deleted, uploads folder outside the web root, daily backups.

## 5. UI / UX rules

### 5.1 Visual consistency
- Use the existing components in `assets/style.css`: `.btn`, `.btn-quiet`, `.btn-danger`, `.notice-*`, `.badge-*`, `.panel`, `.tile`, `.stats`, tables in `.table-wrap`.
- Colours only through CSS variables in `:root`. Every new colour needs a light **and** dark value.
- One primary button per form. Destructive actions use `.btn-danger` and `data-confirm="..."` that names the person/ticket affected.

### 5.2 Words
- Plain language, sentence case, no jargon: "Waiting on you" not "Pending-Customer".
- Error messages say what went wrong **and** how to fix it: "Use an email ending in @dcicompany.com."
- Show ticket references (`PMSG-2026-000123`), never raw database IDs.
- Dates: "Nov 19, 2026 4:16 PM"; in lists, relative time ("2 hours ago") with the full date in a `title`.

### 5.3 Behaviour
- Every page has a clear `<h1>` and a one-line `.sub` explaining what it is for.
- After every action, show a flash message saying what happened.
- Empty states explain what to do next ("No tickets yet. Report a problem →"), never a blank table.
- Lists over 25 rows paginate; filters are kept in the URL so they can be bookmarked.
- Forms keep the user's input after a validation error. Long forms use `data-busy-form` to prevent double submit.
- Status and priority always appear as coloured badges **with text** (never colour alone).

### 5.4 Accessibility (WCAG 2.2 AA)
- Every input has a `<label for>`. Group radios in `<fieldset><legend>`.
- Everything works with the keyboard; focus is always visible (`:focus-visible`).
- Text contrast ≥ 4.5:1 in both themes. Touch targets ≥ 40 px tall.
- Use `role="alert"` for errors and `role="status"` for confirmations.
- Every page must work with JavaScript disabled; JS only improves it.

### 5.5 Responsive
- Test at 390 px (phone), 820 px (tablet) and 1280 px (desktop). No horizontal scroll at 390 px.
- Tables use `data-label` on each `<td>` so they turn into cards on small screens.

## 6. Database & migrations
- Never edit a migration that has already run. Add `database/migrations/NNN_short_name.sql` with the next number.
- XAMPP serves the working folder live, so code that needs a new migration stays hidden until it has run
  (check `schema_migrations`, like `drafts_available()` and `phase4_ready()`).
- Each migration ends with `INSERT IGNORE INTO schema_migrations (version) VALUES ('NNN_short_name');`
- Update `database/schema.sql` in the same change so fresh installs match.
- InnoDB, `utf8mb4_unicode_ci`, `INT UNSIGNED` IDs, foreign keys on new tables, an index for every column used in `WHERE`/`ORDER BY` on large tables.
- Soft-delete people (`is_active = 0`); tickets are never deleted, only closed or cancelled.

## 7. Git & review
- Branches: `main` (always working), `feature/<short-name>`, `fix/<short-name>`.
- Commit messages: imperative, e.g. `Add ticket queue filters`. One logical change per commit.
- Before merging: `php -l` on changed files, manual test of the happy path **and** one permission failure, PHPStan clean (from Phase 6).
- Never commit `config.php`, uploads, database dumps or `.env` files.

## 8. Definition of done
A task is done only when all of these are true:
- [ ] Works for each role that should use it; returns 404/403 for each role that should not.
- [ ] All input validated, all output escaped, all queries prepared, all POSTs CSRF-checked.
- [ ] Security-relevant actions write to `audit_log`.
- [ ] Error, empty and success states designed and shown.
- [ ] Works at 390 px and with keyboard only; no console errors.
- [ ] Migration + `schema.sql` updated if the database changed.
- [ ] README / PLAN.md updated if setup or scope changed.
