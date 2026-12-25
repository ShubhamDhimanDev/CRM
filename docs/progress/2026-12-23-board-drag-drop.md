---
id: LOG-2026-12-23
title: Board drag and drop, quick search, deals list and page, tasks, won and lost
type: log
status: final
owner: main-session
created: 2026-12-23
updated: 2026-12-23
related:
    [
        PLAN-0001,
        TASK-0085,
        TASK-0086,
        TASK-0087,
        TASK-0088,
        TASK-0089,
        TASK-0090,
        TASK-0091,
        TASK-0092,
        TASK-0094,
        TASK-0097,
        TASK-0073,
        TASK-0057,
        TASK-0070,
        TASK-0071,
        TASK-0053,
        TASK-0076,
        TASK-0056,
        TASK-0074,
        TASK-0075,
        TASK-0058,
        TASK-0059,
        TASK-0060,
        TASK-0077,
        TASK-0062,
        TASK-0079,
        TASK-0067,
        TASK-0061,
        TASK-0078,
        TASK-0066,
        TASK-0065,
        TASK-0081,
        TASK-0063,
        TASK-0064,
        TASK-0080,
        DES-0002,
        DES-0007,
        DES-0008,
    ]
tags: [m1, board, search]
---

# 2026-12-23: Board drag and drop, quick search, deals list and page, tasks, won and lost

## Summary

Deals can be dragged between the board's open columns, and a dialog asks for
the fields a stage requires (TASK-0073). Contacts and deals can be searched
through one endpoint and from their lists (TASK-0057). The deals list page and
the search in the top bar are built on it (TASK-0070). Deals have their own page
and can be added, edited, reassigned and deleted (TASK-0071). People can add tasks,
see and complete their own, and work with them on deal and contact pages
(TASK-0053, TASK-0076). Deals can be marked as won or lost
and reopened, and admins manage the lost reasons (TASK-0056, TASK-0074).
People write notes and log calls on the timeline of a deal or contact (TASK-0075).
New deals record how the lead arrived, with its channel and service area, and
the deals list filters on it (TASK-0058). Websites can post forms to the CRM,
with spam protection and processing in the background (TASK-0059). A script
shows a form on a website, and the server side of managing forms is built
(TASK-0060). Admins manage forms, channel rules and service areas on their own
pages and read the inbound log (TASK-0077). Rules give new leads an owner
(TASK-0062), and admins manage them on their own page (TASK-0079).
The owner of a new lead is alerted in the app, by email and by push (TASK-0067).
Duplicate contacts are shown on the contact page and can be compared and merged
(TASK-0061, TASK-0078). The deals and contacts lists can be exported as CSV, and leads
and contacts imported from CSV files in the background (TASK-0066, TASK-0065),
with buttons on both lists and pages for the import (TASK-0081). The client's own Meta app can be connected and
its lead webhooks are stored (TASK-0063, server side only). Each
Meta lead is fetched and becomes a deal with its campaign (TASK-0064).
Administrators set Meta up, choose the page and map its forms on their own
pages (TASK-0080).

## Done

- TASK-0073: Add drag and drop to the board → in-review
- Checks: 1583 tests passed; PHPStan, Pint, `tsc`, `vp check` and the build
  are clean. Throwaway checks of the move requests and the board logic passed
  and were deleted.
- TASK-0057: Build quick search and the contact and deal search providers →
  in-review
- Checks for TASK-0057: 1583 tests passed; PHPStan, Pint, `tsc`, `vp check`
  and the build are clean. A throwaway test of the search passed and was
  deleted.
- TASK-0070: Build the deals list page and the top-bar search → in-review;
  its attribution filters wait for TASK-0058
- Checks for TASK-0070: the same, 1583 tests passed and the rest clean; its
  throwaway test passed and was deleted.
- TASK-0071: Build the deal page and the create and edit forms → in-review;
  its tasks section waits for TASK-0053 and TASK-0076
- Checks for TASK-0071: the same, 1583 tests passed and the rest clean; its
  throwaway test passed and was deleted.
- TASK-0053: Build the tasks backend → in-review
- Checks for TASK-0053: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0076: Build the tasks pages and the task panel → in-review, with a page
  for the list of all tasks added
- Checks for TASK-0076: the same, 1583 tests passed and the rest clean; its
  throwaway test passed and was deleted.
- TASK-0056: Build won, lost and reopen, and the lost-reason list → in-review
- Checks for TASK-0056: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0074: Build the won, lost and reopen dialogs and the lost-reason admin
  page → in-review
- Checks for TASK-0074: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0075: Build the timeline and the note and call-log forms → in-review;
  it also fixed timeline pages that skipped entries of the same second
- Checks for TASK-0075: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0058: Build attribution, channel rules and service areas → in-review;
  the admin pages come with TASK-0077
- Checks for TASK-0058: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0059: Build the public form capture endpoint with spam protection →
  in-review; the embed script and form management come with TASK-0060
- Checks for TASK-0059: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0060: Build the embed script and form source management → in-review;
  the admin pages come with TASK-0077
- Checks for TASK-0060: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0077: Build the form sources, channel rules and service areas admin
  pages → in-review
- Checks for TASK-0077: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0062: Build the auto-assignment engine → in-review; its admin page
  comes with TASK-0079
- Checks for TASK-0062: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0079: Build the assignment rules admin page → in-review
- Checks for TASK-0079: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0067: Alert staff to new leads → in-review
- Checks for TASK-0067: 1583 tests passed, three of them changed because they
  list every notification type; PHPStan and Pint clean. The alert reached the
  app in 0.7 to 1.9 s for single leads and within 5.2 s for ten at once (local
  SQLite, one worker).
- TASK-0061: Build duplicate detection and contact merge → in-review; its page
  comes with TASK-0078
- Checks for TASK-0061: the same, 1583 tests passed and the rest clean; its
  throwaway tests passed and were deleted.
- TASK-0078: Build the contact merge page → in-review
- Checks for TASK-0078: the same, 1583 tests passed and the rest clean; its
  throwaway test passed and was deleted. Not opened in a browser.
- TASK-0066: Build CSV export of the visible deals and contacts → in-review;
  its button comes with TASK-0081
- Checks for TASK-0066: 1583 tests passed, two of them changed because they
  list every notification type; the rest clean. Writing 50,000 contacts took
  4.1 s (local SQLite).
- TASK-0065: Build CSV import of leads and contacts → in-review; its pages
  come with TASK-0081
- Checks for TASK-0065: 1583 tests passed, the same two changed again; the
  rest clean. A lead took 13 to 16 ms to import (local SQLite).
- TASK-0081: Build the import wizard and the export buttons → in-review
- Checks for TASK-0081: 1583 tests passed and the rest clean; its throwaway
  tests passed and were deleted. Not opened in a browser.
- TASK-0063: Connect the client's own Meta app and receive lead webhooks →
  in-review
- Checks for TASK-0063: 1583 tests passed and the rest clean; its 15
  throwaway tests passed against a faked Meta and were deleted. Audit
  secret-name list widened (REV-0004 finding 3).
- TASK-0064: Fetch Meta leads and map them into the CRM → in-review
- Checks for TASK-0064: 1583 tests passed and the rest clean; its 3 throwaway
  tests passed against a faked Meta and were deleted.
- TASK-0080: Build the ad-platform connection and form-mapping pages → in-review
- Checks for TASK-0080: 1583 tests passed and the rest clean; its 2 throwaway
  tests passed and were deleted.
- M2 planned: TASK-0085 to TASK-0117 written from PLAN-0001 and checked against
  DES-0008, DES-0009, DES-0011 and what M1 built; plan rows 121 to 123 added.
- TASK-0085: Add the Communications and Catalogue modules with their tables → in-review
- Checks for TASK-0085: throwaway test, 1593 tests, Larastan, Pint, `vp check` and
  `tsc` pass; not tried on MySQL.
- TASK-0086: Add the Quotes, Billing and Payments modules with their tables → in-review
- Checks for TASK-0086: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; not tried on MySQL.
- TASK-0087: Build the money and tax calculator and show amounts in the currency → in-review
- Checks for TASK-0087: throwaway test with 2,500 random documents, 1608 tests,
  Larastan, Pint, `vp check` and `tsc` pass; pages not opened in a browser.
- TASK-0088: Build the gap-free numbering service → in-review
- Checks for TASK-0088: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; not tried on MySQL.
- TASK-0089: Build the PDF foundation with the brand layout → in-review
- Checks for TASK-0089: throwaway test and a look at sample PDFs; 1608 tests,
  Larastan, Pint, `vp check` and `tsc` pass.
- Updated 9 packages with 36 security advisories, and the one Guzzle requires, with
  the user's approval; `composer audit` reports nothing.
- TASK-0090: Build the public links to documents → in-review
- Checks for TASK-0090: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; the page was not opened in a browser.
- TASK-0091: Build the message template library → in-review
- Checks for TASK-0091: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; no email was sent or looked at in a mail program.
- TASK-0092: Send templated emails to customers → in-review
- Checks for TASK-0092: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; no email went through a real mail server.
- TASK-0094: Build the catalogue backend → in-review
- Checks for TASK-0094: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; the search was not tried on MySQL.
- TASK-0097: Build the quote builder backend → in-review
- Checks for TASK-0097: throwaway test, 1608 tests, Larastan, Pint, `vp check` and
  `tsc` pass; locks and search were not tried on MySQL.

## Status changes

| ID                                                               | From    | To        |
| ---------------------------------------------------------------- | ------- | --------- |
| TASK-0073                                                        | todo    | in-review |
| TASK-0057                                                        | todo    | in-review |
| TASK-0070                                                        | backlog | todo      |
| TASK-0070                                                        | todo    | in-review |
| TASK-0071                                                        | backlog | todo      |
| TASK-0071                                                        | todo    | in-review |
| TASK-0075                                                        | backlog | todo      |
| TASK-0053                                                        | todo    | in-review |
| TASK-0056                                                        | backlog | todo      |
| TASK-0076                                                        | backlog | todo      |
| TASK-0076                                                        | todo    | in-review |
| TASK-0056                                                        | todo    | in-review |
| TASK-0074                                                        | backlog | todo      |
| TASK-0074                                                        | todo    | in-review |
| TASK-0075                                                        | todo    | in-review |
| TASK-0058                                                        | todo    | in-review |
| TASK-0059                                                        | backlog | in-review |
| TASK-0060                                                        | backlog | in-review |
| TASK-0077                                                        | backlog | in-review |
| TASK-0061                                                        | backlog | todo      |
| TASK-0063                                                        | backlog | todo      |
| TASK-0062                                                        | backlog | in-review |
| TASK-0079                                                        | backlog | in-review |
| TASK-0067                                                        | todo    | in-review |
| TASK-0061                                                        | todo    | in-review |
| TASK-0065                                                        | backlog | todo      |
| TASK-0078                                                        | backlog | todo      |
| TASK-0078                                                        | todo    | in-review |
| TASK-0066                                                        | todo    | in-review |
| TASK-0065                                                        | todo    | in-review |
| TASK-0081                                                        | backlog | todo      |
| TASK-0081                                                        | todo    | in-review |
| TASK-0063                                                        | todo    | in-review |
| TASK-0064                                                        | backlog | todo      |
| TASK-0064                                                        | todo    | in-review |
| TASK-0080                                                        | backlog | todo      |
| TASK-0080                                                        | todo    | in-review |
| TASK-0085, TASK-0089, TASK-0112, TASK-0114                       | backlog | todo      |
| TASK-0085                                                        | todo    | in-review |
| TASK-0086, TASK-0087, TASK-0088, TASK-0090, TASK-0091, TASK-0094 | backlog | todo      |
| TASK-0086                                                        | todo    | in-review |
| TASK-0087                                                        | todo    | in-review |
| TASK-0088                                                        | todo    | in-review |
| TASK-0089                                                        | todo    | in-review |
| TASK-0090                                                        | todo    | in-review |
| TASK-0091                                                        | todo    | in-review |
| TASK-0092, TASK-0093                                             | backlog | todo      |
| TASK-0092                                                        | todo    | in-review |
| TASK-0094                                                        | todo    | in-review |
| TASK-0095, TASK-0097                                             | backlog | todo      |
| TASK-0097                                                        | todo    | in-review |
| TASK-0098, TASK-0100                                             | backlog | todo      |

## Decisions made

- The board keeps open moves in its own state instead of using Inertia's
  optimistic updates (DES-0007 amended).
- The search treats MySQL's stopwords like short words, and saved views do not
  keep the search term (DES-0007 amended).
- A menu label may be read from a setting (DES-0002 amended).
- Whoever a task is assigned to may complete it without the edit permission
  (DES-0007 amended).
- The deal and contact pages load the timeline themselves instead of getting it
  as a deferred prop (DES-0007 amended).
- All conditions of a channel rule must hold; alternatives are separate rules
  (DES-0007 amended).
- A form with captcha on accepts posts while no captcha provider can answer
  (DES-0007 amended).
- The order, labels and required marks of a form's fields are stored as a list
  in the source's options (DES-0007 amended).
- A matching assignment rule without an active user is passed over, so a lead
  never waits for somebody who left (DES-0007 amended).
- Nobody is alerted about a deal they enter for themselves or about imported
  leads (DES-0008 amended).
- A merge fills what the surviving contact lacks from the other one, and a name
  or an address is taken as a whole (DES-0007 amended).
- Importing contacts has its own permission, a row with a wrong detail is
  rejected, and an import runs as a chain of short jobs (DES-0007 amended).
- A record is exported only when the user may both view and export it
  (DES-0007 amended).
- After signing in at Meta nothing is stored until a page is chosen, and only
  the page's token is kept (DES-0004 amended).
- One webhook delivery may hold several events, each stored on its own
  (DES-0004 amended); more names count as secret in the audit log (DES-0003
  amended).
- Each Meta form is a lead source of its own, off until an administrator has
  checked its fields; leads that arrive before that are kept (DES-0007
  amended).

## Blockers / risks

- Dragging, the won, lost and reopen dialogs and the timeline forms were not tried in a browser (QA postponed by the user; list on
  TASK-0043).
- The search was never run on a real MySQL server; only the SQL it generates
  was looked at.
- Not committed: TASK-0068, TASK-0069, TASK-0052, TASK-0054, TASK-0055,
  TASK-0072, TASK-0073, TASK-0057, TASK-0070,
  TASK-0071, TASK-0053, TASK-0076, TASK-0056, TASK-0074, TASK-0075, TASK-0058, TASK-0059, TASK-0060, TASK-0077, TASK-0062, TASK-0079, TASK-0067, TASK-0061, TASK-0078, TASK-0066, TASK-0065, TASK-0081, TASK-0063, TASK-0064, TASK-0080, the M2 plan, TASK-0085, TASK-0086, TASK-0087, TASK-0088, TASK-0089, TASK-0090, TASK-0091, TASK-0092, TASK-0094 and TASK-0097.
- The Meta connection was only tried against a faked Meta; the real one needs
  staging (TASK-0040) and a Meta app.

## Next steps

- TASK-0100 (quote builder page) and TASK-0098 (sending quotes), then TASK-0095 (catalogue import and bulk prices) and TASK-0093 (template pages).
- The user decides before TASK-0111 whether every missed reminder is sent or only
  the latest.
- TASK-0040 (staging), which the live check of TASK-0064 and TASK-0080 needs.
