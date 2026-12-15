h# PMSG Ticketing — Test Plan

What to test before real staff use the system, and exactly how. Work through it top to bottom; tick ✓ (works) or
✗ (does not) in the last column, and write what happened for every ✗ (see **How to report a problem** at the end).

- **Where:** http://localhost/ticketing (or the server address, once it is moved).
- **Time needed:** about 2 hours for sections 1–9; section 10 runs over a week by itself.
- **Use two browsers** (or one normal window and one private window, Ctrl + Shift + N): one for the person who asks
  for help, one for the person who helps. You see both sides at once.
- **Already checked automatically (2026-12-01/02):** 48 automated rule tests and a full browser run of sections 2–6
  on a copy of the live system all passed. This plan is for **people**: is it clear, quick and right for DCI?

---

## Test accounts

Passwords are **not** written here on purpose (this file is in the code history). Use the ones you were given.

| Account | Role | Use it to test |
| --- | --- | --- |
| admin@dcicompany.com | IT Manager/Admin | Approvals, admin pages, reports |
| EmplyITG@, EmplyCCG@, EmplyTSG@, EmplyIMG@ dcicompany.com | Employee (one per department) | Raising and following tickets |
| ITGSup@, CCGSup@, TSGSup@, IMGSup@ dcicompany.com | Support (one per team) | Working tickets |
| itghardware@, itgsoftware@, itgnetwork@, itgmicrosoft@ dcicompany.com | ITG support specialists (added 2026-12-02) | **Auto-assign by expertise** (after migration 015), hand-over and team work |

The four ITG specialist accounts have **temporary passwords** that must be changed at first sign-in and stop working
after 72 hours (December 5, 2026, 7:50 AM). If they expire: User Management > ⋯ > Reset password.

---

## 1. Signing in and security

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 1.1 | Sign in with a correct email and password | The dashboard for that role | |
| 1.2 | Sign in with a wrong password | "Incorrect email or password." (it never says which one was wrong) | |
| 1.3 | Type a wrong password 5 times for the same email | The account is locked for 15 minutes; Audit log shows "Lock-outs" | |
| 1.4 | Sign in with a specialist account (temporary password) | You must choose a new password before anything else | |
| 1.5 | Choose a new password of 9 characters, then one like `password123` | Both refused with a clear reason; 10+ characters of unrelated words is accepted | |
| 1.6 | "Forgot password?" on the sign-in page | A code arrives in **Test mailbox** (admin); entering it lets you set a new password | |
| 1.7 | Leave a signed-in page alone for 30 minutes | A warning, then you are signed out | |
| 1.8 | Sign out, then press the browser's Back button | The old page is not shown | |
| 1.9 | As an employee, type `/ticketing/admin/users.php` in the address bar | "You do not have permission" | |
| 1.10 | As EmplyCCG, open the address of an ITG employee's ticket (copy it from that browser) | "Not found": nobody can see other people's tickets | |
| 1.11 | As CCGSup, open the address of an ITG ticket | "Not found": each team only sees its own tickets | |

## 2. Raising a ticket (employee)

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 2.1 | Dashboard > **Create New Ticket** | A step-by-step form: team, request type, category | |
| 2.2 | Choose ITG > Incident > a category; type the subject `my wifi is not connecting` slowly | "Maybe this already answers it" with a Wi-Fi article (only if a Wi-Fi article exists in the Knowledge Base) | |
| 2.3 | Click the suggested article | It opens in a new tab; the form is still there | |
| 2.4 | "Which of your devices is it about?" | Only the devices registered to you on the Assets page | |
| 2.5 | Fill in contact number `call me` and send | Refused with an example of a good number | |
| 2.6 | Answer **The whole office…** and **I cannot work** | The form shows priority **P1 – Critical** before you send | |
| 2.7 | Send the ticket | Number **INC-2026-…** (service request: SRE-, access request: ARE-) and a confirmation | |
| 2.8 | Attach a screenshot: Windows + Shift + S, then Ctrl + V in the form | The picture is attached (up to 5 files, 10 MB each) | |
| 2.9 | Start a ticket, click **Save as draft**, open My Tickets > Drafts, open it again | Everything typed is still there (attachments are added when sending) | |
| 2.10 | Choose a category marked **Needs approval** (e.g. Software > Additional Business App Installation) | A "Justification" box; after sending, status **Waiting for approval** | |
| 2.11 | Ask a colleague who has never seen the system to raise a ticket, without any help | They manage without asking "where do I click?" — write down every question they ask | |

## 3. Following a ticket (employee)

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 3.1 | Open your ticket | Steps at the top (Submitted > Assigned > In progress > Fixed), the conversation, Ticket details | |
| 3.2 | When support asks a question (status **Waiting on you**) | Dashboard "Needs your attention" shows it; the bell shows a red number | |
| 3.3 | Reply | The status goes back to the team; the support person gets a notification | |
| 3.4 | When the ticket is **Resolved**: click **Yes, it's fixed** and give stars | Ticket closes; the rating appears on Reports > Ratings | |
| 3.5 | On another resolved ticket: **Still a problem?** | Status **Reopened**; the team sees it again | |
| 3.6 | Cancel a ticket that nobody has picked up yet | Status **Cancelled** | |
| 3.7 | My Tickets: search by the ticket number and by a word from the subject | The ticket is found | |
| 3.8 | Help (FAQs): search for "password" | Matching answers open | |

## 4. Working tickets (support)

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 4.1 | Sign in as ITGSup > Available Tickets | New ITG tickets, most urgent first; no other team's tickets | |
| 4.2 | Open one > **Pick up this ticket** | Status **Assigned**, your name as owner | |
| 4.3 | Manage > Status: Investigation, then Pending vendor, then On hold | Each saves; hovering the status badge explains it | |
| 4.4 | Reply with **Internal note** ticked | Only staff see it (check in the employee's browser) | |
| 4.5 | Reply using **Saved replies…** | The text is inserted with the person's name filled in | |
| 4.6 | Manage > Asset: type a wrong tag, then a correct one (e.g. DCI-PRN-0001) | Wrong tag refused; correct tag linked, shown in Ticket details and the history | |
| 4.7 | Manage > Priority: change to P1 | Due times recalculate; Top Management gets an email (Test mailbox) | |
| 4.8 | **Escalate ticket** > Tier 4, a responsible person, a reason, a date | Status **Escalated**; the person and Top Management are told | |
| 4.9 | **Move to another team** (e.g. to TSG) with a reason | The ticket leaves the ITG queue and appears for TSGSup | |
| 4.10 | **Merge into another ticket** (two tickets about the same problem) | The duplicate closes; the main ticket shows it was joined | |
| 4.11 | Resolve with an empty solution note, then with "Reset the password and reconnected the Wi-Fi." | Empty: refused ("Write a short solution note"). Short note: accepted, ticket Resolved | |
| 4.12 | Resolve with a full 50-word note | Status **Resolved**; the employee is asked to confirm | |
| 4.13 | As ITGSup, give a ticket to **itgnetwork** (Manage > Assigned to) | itgnetwork sees it under My Assigned Tickets and gets a notification | |
| 4.14 | Ask the real ITG person: are the due times realistic? (P1 4 h, P2 8 h, P3 1 office day, P4 3 office days) | Agreed, or new numbers to put in Settings | |
| 4.15 | **Auto-assign** (after migration 015). As the employee, raise an ITG Incident: **Hardware Incident** | Status **Assigned** to ITG Hardware Support at once; history: "Assigned automatically to ITG Hardware Support" | |
| 4.16 | Raise **Network Incident**, then **Email & Collaboration Incident** | Network → ITG Network Support; Email → ITG Microsoft & Security Support | |
| 4.17 | Sign in as itghardware | The ticket is under My Assigned Tickets; the bell says "You were assigned …". ITGSup got **no** "new ticket" message for it | |
| 4.18 | As admin, raise an ITG **Service** request that needs approval (Hardware > Request of New Asset/Equipment), then approve it | Not assigned while waiting; assigned to ITG Hardware Support right after approval | |
| 4.19 | Deactivate itgnetwork, raise a Network Incident, then reactivate | The ticket stays unassigned in Available Tickets and the whole ITG team is told | |
| 4.20 | (after migration 016) User Management > itgnetwork > Edit details > **Away until** a day this week; raise a Network Incident | Not given to itgnetwork; the list and the dashboard say "Away until …". Clear the date and raise another: it goes to them again | |
| 4.21 | Unassigned Tickets: tick two tickets > Assign to a person and Priority P3 > **Apply to selected** | "2 tickets changed."; both show the person and P3; each ticket's history says who did it | |
| 4.22 | On a ticket, change Priority in Manage but do not click Save, then click another page | The field says "Not saved" and the browser asks before leaving | |

## 5. Approvals (IT Manager/Admin)

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 5.1 | Ticket Approvals | The request from 2.10 with its justification | |
| 5.2 | Approve it with a comment | It goes to the team's queue; the employee is told | |
| 5.3 | Raise another approval request and **reject** it with a reason | Status **Not approved**; the employee sees the reason | |
| 5.4 | As admin, raise your own approval request | You cannot approve your own request | |

## 6. Knowledge base and assets (admin)

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 6.1 | System administration > **Knowledge Base** > Add article (Wi-Fi, VPN, printer, Outlook…) | Saved; shown on Help | |
| 6.2 | **Hide** an article | It disappears from Help and from suggestions | |
| 6.3 | **Assets** > Add asset with a tag, model, state "In use" and the person | Saved; the asset's page opens | |
| 6.4 | Add an asset with the same tag again | Refused: "already used by …" | |
| 6.5 | Set an asset to "In use" without a person | Refused | |
| 6.6 | Search the asset list by a person's name and by a serial number | Found | |
| 6.7 | Open an asset that has tickets | "Tickets about this asset" lists them | |
| 6.8 | Assets > **Import from Excel** > Download the template; put two laptops in it (one with a wrong type), save as CSV UTF-8, import | Refused with "Line 3 …" and nothing added; fix the line and import again: "2 assets imported." | |
| 6.9 | Admin Dashboard | Team workload (who has how many open / overdue), Due soon, Last 14 days chart, Recent activity | |

## 7. Admin pages

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 7.1 | User Management > Add user (employee, then support) | A temporary password shown once, with a Copy button | |
| 7.1b | ⋯ > Edit details on an ITG specialist: tick or untick an **Expertise** category, Save | The list shows the new expertise under the person; switching Support team shows only that team's categories | |
| 7.2 | ⋯ > Reset password, then ⋯ > Deactivate | The person is signed out; a deactivated person cannot sign in | |
| 7.3 | ⋯ > Hand over tickets (person with open tickets) | Tickets move to the chosen person or back to the team queue | |
| 7.4 | Roles & permissions: untick a box for Employee, save, try it as an employee | The employee can no longer do it; the Audit log shows the change | |
| 7.5 | Departments > Edit and Switch off | Works; a switched-off department is not offered for new accounts | |
| 7.6 | Categories: add a sub-category, move it up, switch it off | Employees see the change on Create New Ticket | |
| 7.7 | Service levels: priority matrix | Whole office × I cannot work = P1 – Critical | |
| 7.8 | Settings: office days/hours, a holiday, Top Management | Saved; due times skip weekends and holidays | |
| 7.9 | Reports: change the period, open each tab, **All tickets (CSV)** | Numbers match the tickets you made; the CSV opens in Excel | |
| 7.10 | Audit log: filter "Sign-in & security", search a ticket number | The matching entries | |
| 7.11 | Backups > **Back up now** | A new row with "Restore test: Passed" | |

## 8. Notifications

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 8.1 | Do anything to a ticket in the other browser | The bell's number goes up within about 30 seconds without reloading | |
| 8.2 | Notifications page > Mark all as read | The number disappears | |
| 8.3 | Admin > **Test mailbox** | One email per notification (until real company email is set up) | |
| 8.4 | As admin, keep the Dashboard open while the employee raises a ticket (other browser) | Within about 30 s a pop-up at the **top centre**: "New email in the Test mailbox"; the menu's Test Mailbox shows a number | |
| 8.5 | Open Test Mailbox | The number disappears | |
| 8.6 | Save anything (e.g. Settings) | The "saved" message appears at the top centre, not the bottom right | |

## 9. Phones and look

| ID | Do this | You should see | ✓ / ✗ |
| --- | --- | --- | --- |
| 9.1 | Open the system on a phone (same Wi-Fi: http://<this PC's address>/ticketing) | Everything fits; no sideways scrolling | |
| 9.2 | Raise and reply to a ticket on the phone | Works with the phone keyboard; buttons are easy to tap | |
| 9.3 | Profile menu > Dark mode on and off | Everything stays readable | |

## 9b. Traffic light priorities (added 2026-12-15)

| # | Do this | Expected | ✓ / ✗ |
| --- | --- | --- | --- |
| 9b.1 | Look at any ticket list | Every priority badge has a coloured dot AND its name: P1 – Critical and P2 – High red, P3 – Medium yellow, P4 – Low green | |
| 9b.2 | Point the mouse at a badge | A tip says e.g. "Red: urgent" | |
| 9b.3 | As ITGSup: Support queue > Priority filter > **Red (P1 + P2)** | Only P1 and P2 tickets | |
| 9b.4 | Same filter: **Green (P4)**, then **P3 – Medium** | Only P4 tickets; then only P3 tickets | |
| 9b.5 | Queue > Sort by > **Most urgent** | Red tickets first, then yellow, then green | |
| 9b.6 | As an employee: My Tickets > the new **Any priority** and **Sort** boxes | The list changes as soon as you choose; "Sort: Most urgent first" puts red first | |
| 9b.7 | My Tickets: choose a colour you have no tickets in | "No tickets with this priority" and a **Clear priority filter** button | |
| 9b.8 | Employee dashboard | "My recent tickets" and "Needs your attention" show the priority badge | |
| 9b.9 | Agent dashboard with an overdue ticket | "Needs your attention" shows its priority badge | |
| 9b.10 | Open a ticket | The priority badge at the top has the colour | |
| 9b.11 | As admin: Settings > **Traffic light colours**: set P2 – High to Yellow | The preview badge turns yellow at once; after **Save settings**, P2 badges are yellow everywhere and the filter says "Red (P1)" and "Yellow (P2 + P3)" | |
| 9b.12 | Audit log, search "colour" | "P2 – High colour: Red → Yellow" | |
| 9b.13 | Set P2 – High back to **Red** and save | Back to the starting colours | |
| 9b.14 | Sign in as EmplyITG, EmplyCCG, EmplyTSG and EmplyIMG (blue, teal, purple, orange) | The red, yellow and green badges look the same and are easy to read in every portal, light and dark | |
| 9b.15 | FAQs page > "Priorities and due times" | A line explains which colour goes with which priority | |

## 10. Things that need time (start now, check over the next week)

| ID | Do this | Check when | You should see | ✓ / ✗ |
| --- | --- | --- | --- | --- |
| 10.1 | Leave the PC on overnight (signed in to Windows) | Next morning | Backups: a new "Daily (automatic)" row | |
| 10.2 | Leave a P1 ticket unanswered | After ~1–2 office hours | The owner gets "due soon", later "overdue" | |
| 10.3 | Leave a resolved ticket without answering | After 7 days | It closes by itself and the employee is told | |
| 10.4 | Put tomorrow in Settings > Holidays, raise a P4 ticket today | Ticket details | "Resolve by" skips the holiday | |
| 10.5 | Restore a backup on a **spare** PC (Backups page > How to restore) | Once | The copy opens with the same tickets | |

---

## How to report a problem

For every ✗ send: **the test ID**, **which account**, **what you clicked**, **what you expected**, **what happened**,
and a **screenshot** (Windows + Shift + S). Example:

> 4.9 · ITGSup · Move to another team > TSG > Move. Expected the ticket to leave my queue. It is still there. (screenshot)

Questions testers ask ("where do I…?", "what does … mean?") are just as useful as errors: write them down too.

## After testing

1. Fix list from the ✗ and the questions (send them to the developer).
2. Real data: assets, knowledge base articles, office hours, holidays, locations, Help & Support contacts, Top Management.
3. Go-live checklist in README.md (two-factor sign-in, HTTPS, database password, new passwords for test accounts).
4. Auto-assign by expertise is built: run migration 015, then tests 4.15-4.19 and 7.1b.
