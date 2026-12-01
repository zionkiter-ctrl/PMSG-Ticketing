# UI / UX review – to do later

Review of the signed-in app on 2026-11-23 (after commit `ba5f5a3`), done like a professional UI/UX review.
Every employee page was checked, including the ticket page in all 9 statuses, at desktop (1440 px) and
phone (390 px) width, in light and dark mode. Staff pages (queue, approvals, users, dashboards) were checked too.

**All items are done** (E2 and 4–5 earlier; the rest in the polish pass of 2026-11-24). None needed a database change.
Work through it one item at a time: compare, agree, build, test, commit (see HANDOFF.md §2).

Size: **S** = small (an hour or two, low risk) · **M** = medium (a few hours, touches behaviour).

---

## Employee pages

| # | Page | What is off | Suggested fix | Size | Status |
| --- | --- | --- | --- | --- | --- |
| E1 | Ticket page – **phone** | The Details card comes before the conversation and the reply box: someone who must answer the team scrolls past 13 rows first. | On phones show the conversation and reply first; fold the details into a "Ticket details ▾" section. | S | Done (polish pass 2026-11-24) |
| E2 | Ticket page – **Resolved** | The main thing shown is a large "Still not fixed?" reopen box. There is no "Yes, it's fixed", although the dashboard asks for a "completion confirmation". | Main button **"Yes, it's fixed"** (closes the ticket); "Still a problem?" opens the reopen box only when clicked. | M | Done (see CHANGELOG "Yes, it's fixed") |
| E3 | Ticket page – header | "Raised by Employee 3 3 days ago" on your own ticket; the status and priority badges sit far right, away from the title. | "Raised by **you** · 3 days ago"; badges directly under the title. | S | Done (polish pass 2026-11-24) |
| E4 | Ticket page – Details card | For the requester it repeats their own name and email, and shows empty rows ("Approval: Not required", "Department: Not specified"). | Hide rows that tell the requester nothing new. | S | Done (polish pass 2026-11-24) |
| E5 | Create New Ticket – errors | A mistake shows only at the top of the page; the empty field (e.g. Subject) is not marked, so people hunt for it. | Message under the field, red outline, jump to the field (like the sign-in page). | M | Done (polish pass 2026-11-24) |
| E6 | Create New Ticket – department | Asks "Your department (optional)" although every employee's department is already known. | Fill it in from the account and drop the question. | S | Done (polish pass 2026-11-24) |
| E7 | Create New Ticket – spacing | "How urgent is it?" sits tight against the department box above it. | Even spacing between all questions. | S | Done (polish pass 2026-11-24) |
| E8 | Create New Ticket – layout | On desktop the form uses half the width; the right side is empty and it is unclear how many steps remain. | Step indicator (1 Team · 2 Type · 3 Category · 4 Details) and a "summary so far" panel on the right. | M | Done (polish pass 2026-11-24) |
| E9 | My Tickets – empty search | Plain "No tickets match this view." with an old "Report a problem →" link. | Friendlier empty state: icon, "Clear search", **Create New Ticket**. | S | Done (polish pass 2026-11-24) |
| E10 | My Tickets – Drafts tab | "Not sent" is shown in the code (monospace) font. | Normal text and a small "Draft" tag. | S | Done (polish pass 2026-11-24) |
| E11 | My Tickets – tabs on phones | The tab row is cut off ("Waiti…") with no sign that it scrolls. | Fade at the right edge to show there is more (or a compact dropdown). | S | Done (polish pass 2026-11-24) |

## Whole app

| # | Where | What is off | Suggested fix | Size | Status |
| --- | --- | --- | --- | --- | --- |
| 1 | Status badges | "Open" and "In progress" use the **viewer's** department colour, so the same status looks different per person; for a TSG employee "In progress" looks like the TSG team badge. | One fixed status palette for everyone (New blue · Open cyan · In progress violet · Waiting amber · Resolved green · Closed grey · Not approved red), as the status chart already does. | S | Done (polish pass 2026-11-24) |
| 2 | Ticket page – header (staff too) | The next step is not obvious. | One clear call to action per state ("Reply to TSG", "Confirm the fix", "Pick up"). Combine with E2/E3. | S | Done (polish pass 2026-11-24) |
| 3 | Queue filters | For admins the **Apply** button wraps onto its own row; nothing changes until it is pressed; on phones the 6 filters fill a whole screen. | Filters apply as you change them (Apply kept without JavaScript); on phones fold them behind "Filters (2)". | M | Done (polish pass 2026-11-24) |
| 4 | Messages after an action | Success messages appear above the page title and push the page down. | Show them as pop-ups (planned in Phase 3) or under the heading. | M | Done (see CHANGELOG "Phase 3 (b)–(f)") |
| 5 | Agent dashboard | Five quick-access cards leave an empty slot; staff have no "needs attention" view. | A staff "Needs attention" panel: overdue tickets and requesters who replied. | M | Done (see CHANGELOG "FAQs in the sidebar") |
| 6 | Very wide screens (1920 px+) | Dashboards and tables stretch edge to edge; rows are hard to scan. | Cap the content width at about 1,320 px, centred. | S | Done (polish pass 2026-11-24) |
| 7 | Small text | Detail lines and some labels are 12 px (contrast passes, but small to read). | 13 px minimum for anything people need to read. | S | Done (polish pass 2026-11-24) |
| 8 | Dark mode – "Needs your attention" | The amber panel turns heavy and brown in dark mode. | Softer dark tint with an amber left accent. | S | Done (polish pass 2026-11-24) |
| 9 | Queue – "Assigned to" | "Nobody" repeats on most rows and is visual noise. | A muted "—" or "Unassigned" in italics. | S | Done (polish pass 2026-11-24) |
| 10 | Details lists on phones (ticket Details, My Profile) | Long values break in the middle of a word, e.g. "qa.admin@dcicompany.c / om" (found 2026-11-24, Part B). | Break only at "@" / "." or let the value use the full width under its label on phones. | S | Done (polish pass 2026-11-24) |

## Admin pages (review of 2026-12-01, after commit `0084b82`)

All 10 admin pages were reviewed against RULES.md §5 and the UI/UX Pro Max guidelines (code review; the changed
pages were then checked in the browser at 1440 px and 390 px). Audit log and Backups needed nothing.

| # | Page | What is off | Suggested fix | Size | Status |
| --- | --- | --- | --- | --- | --- |
| A1 | Roles & permissions | What a box allows was only shown on mouse hover, never on touch or keyboard. | "What these allow" under each module, opened by tap / click / keyboard. | S | Done (`f605e43`, `b9eb579`) |
| A2 | Roles & permissions | Save changes was only at the top; after scrolling it was out of sight and the unsaved count was easy to miss. | Save bar that stays at the bottom, highlighted with "N unsaved changes". | S | Done (`f605e43`, `b9eb579`) |
| A3 | Test mailbox | Delete all was not a danger button (RULES 5.1). | Red danger button. | S | Done (`f605e43`) |
| A4 | Departments, Service levels | Rename / Switch off / Remove were 32 px tall (RULES 5.4: 40 px). | 40 px on phones and touch screens. | S | Done (`f605e43`) |
| A5 | Users | No pages (RULES 5.3: lists over 25 rows). | 25 per page; actions return to the same page. | S | Done (`f605e43`) |
| A6 | Service levels | Holiday and matrix mistakes only showed at the top. | Message under the field, field marked. | S | Done (`f605e43`, `b9eb579`) |
| A7 | Service levels, Reports, Audit log, ticket escalation | Date fields had no field style (small, unlike the other fields). Found while testing A6. | Date, time and number fields use the shared field style. | S | Done (`b9eb579`) |
| B1 | Users, Roles | The number cards and the tabs below them do the same thing. | Cards as numbers only, or drop the repeated tabs. | S | Done: cards are summaries; on Roles the group being edited is outlined |
| B2 | Everywhere | One role, three names ("IT Manager/Admin", "IT Group Manager", "Admin"); menu "User Management" vs heading "Users"; "IMG Support" vs "IMS". | One name each, everywhere. User chose **IT Manager/Admin** and **IMS**; the Users page is now headed **User Management** like the menu. | S | Done |
| B3 | Departments | Every name is an always-open text box with its own Rename button. | An Edit dialog like Users and Categories. | M | Done: Add / Edit dialog (code fixed after adding); phone cards tidied |
| B4 | Settings / Service levels | Office hours are edited on Settings but repeated on Service levels; holidays sit on Service levels. | Holidays next to Office hours on Settings; Service levels keeps the priority matrix. | M | Done: holidays on Settings (Settings permission; nobody but IT Manager/Admins had either); Service levels shows the matrix and a read-only "What each priority gets" |
| B5 | Users | The team / department filter shows codes only. | "ITG – IT Group" etc. | S | Done |
| B6 | Test mailbox | The only admin page without the small section label above the title. | Add it. | S | Done |
| B7 | Reports | The period needs a click on Show; the Users filter applies at once. | Apply on change (Show kept without JavaScript). | S | Done (also the Audit log period); Show appears only for custom dates |

## Staff pages (review of 2026-12-01, with the UI/UX Pro Max skill)

Checked as an ITG agent and as the IT Manager/Admin on a throwaway copy with sample tickets, at 1440 and 390 px
(dashboard, queue, ticket page, saved replies, notifications). All done (commit `0bec975`).

| # | Page | What was off | Fix | Status |
| --- | --- | --- | --- | --- |
| S1 | Ticket page | "Pick up this ticket" in the banner and "Assign to me" in Manage did the same thing. | Manage no longer repeats it while the banner offers it. | Done |
| S2 | Ticket page – Manage | The status box showed "Open" for a New ticket ("Now: New" under it); buttons said Save or Change. | "Status (now New)" with "Change to…"; every button says Save. | Done |
| S3 | Ticket page – tracker | "Assigned · Waiting for ITG support" while nobody had it. | "Waiting to be picked up by ITG support". | Done |
| S4 | Folded panels | A bare + / − in front of "Ticket details" and other folded panels. | A small arrow, the same as "What these allow". | Done |
| S5 | Ticket banner on phones | "PMSG-2026-000001 ·" with the dot left at the end of the line. | Team on its own line, no dot. | Done |
| S6 | Staff dashboard | Quick cards repeated the number cards (Unassigned / Available, Assigned to me twice, Active / All team tickets). | Repeats left out; Saved replies added next to FAQs. | Done |

The earlier admin and staff changes were also checked in **dark mode**: no problems found.



1. **Polish pass 1 (all S):** E1, E3, E4, E6, E7, E9, E10, E11 and 1, 6, 7, 8, 9.
2. **Then one at a time (M):** E2 "Yes, it's fixed" (with 2), E5 errors under each field, E8 step indicator and
   summary, 3 queue filters, 5 staff "Needs attention".
3. **With Phase 3:** 4 (pop-up messages).

When an item is done, change its **Status** to "Done (commit `abc1234`)".

## Polish pass 2026-11-24 – what else changed (found in the full audit)

- "Needs your attention" on narrow dashboards: the text was squeezed next to its button; now the button goes below.
- Ticket page on phones: the header's next-step button sits under the title (no empty gap).
- The same friendly empty state (icon, title, actions) on My Tickets and Drafts.
- Sign-in page security note and small labels raised to at least 12 px with better contrast.
