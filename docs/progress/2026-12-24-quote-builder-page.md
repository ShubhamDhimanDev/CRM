---
id: LOG-2026-12-24
title: Quote pages, accepting quotes and invoice drafts
type: log
status: final
owner: main-session
created: 2026-12-24
updated: 2026-12-24
related:
    [
        PLAN-0001,
        TASK-0100,
        TASK-0098,
        TASK-0099,
        TASK-0101,
        TASK-0102,
        TASK-0103,
        DES-0009,
        DES-0008,
        DES-0011,
    ]
tags: [m2, quotes, billing, ui]
---

# 2026-12-24: Quote pages, accepting quotes and invoice drafts

## Summary

Quotes can now be handled on screen from start to end: the deal page starts a
quote, the builder edits it with totals from the server, and the quote page
sends it by email with its PDF and a link. The quotes list has filters, saved
views and an export. The customer reads the quote behind the link
and accepts it online. A won deal gets an invoice draft made from the accepted
quote; its pages are still missing.

## Done

- TASK-0100: Build the quote builder page → in-review
- Checks for TASK-0100: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0098: Send quotes with PDF and acceptance link → in-review
- Checks for TASK-0098: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0099: Build the quotes list, the quote page and the panel on the deal → in-review
- Checks for TASK-0099: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass (one existing test lists the whole menu and got the new item; it was run again on its own).
- TASK-0101: Build the online acceptance of quotes → in-review
- Checks for TASK-0101: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass (three existing tests list every alert type and got the new one; their two files were run again on their own).
- TASK-0102: Build the public quote page → in-review
- Checks for TASK-0102: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass.
- TASK-0103: Create invoices from won deals → in-review
- Checks for TASK-0103: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass (two existing test files list every alert type and got the new one).

## Status changes

| ID        | From    | To        |
| --------- | ------- | --------- |
| TASK-0100 | todo    | in-review |
| TASK-0098 | todo    | in-review |
| TASK-0099 | backlog | in-review |
| TASK-0101 | backlog | in-review |
| TASK-0102 | backlog | in-review |
| TASK-0103 | backlog | in-review |
| TASK-0104 | backlog | todo      |

## Decisions made

- The deal page panel of TASK-0099 was built already, because without it nobody
  could reach the builder.
- An unfinished line counts for nothing while someone types (DES-0009 amended).
- The PDF is made before the quote is sent, so a failed PDF leaves the draft
  as it was. A failed email does not: the quote counts as sent and is sent
  again (DES-0009 amended).
- What the sender writes goes in a block above the email template (DES-0008
  amended).
- A closed deal's quotes are not sent and get no new version, so the quote page
  does not offer it (DES-0009 amended).
- A customer can accept a valid quote after its deal was closed; the deal keeps
  its value and stage, and the alert says so (DES-0009 amended).
- Team alerts go to the people marked as manager of the team or of a team above
  it, not to everyone with the manager role (DES-0008 amended).
- A link that stopped working says why to whoever holds it, instead of one text
  for every reason (DES-0009 amended).
- Quotes and invoices share the rules for their lines, which moved to the
  Catalogue module (DES-0011 amended).
- Accounts is told about every automatic invoice that waits as a draft, not only
  about doubtful ones (DES-0011 amended).

## Blockers / risks

- The builder, the list, the quote page and the customer's page were not tried in a browser (QA postponed by the user; list on
  TASK-0043).
- Not committed: everything listed in the log of 2026-12-23, TASK-0100,
  TASK-0098, TASK-0099, TASK-0101, TASK-0102 and TASK-0103.
- Sending was not tried with a real mail server, and two acceptances at the same
  moment not on MySQL.
- Invoice drafts can be made but not yet seen on screen (TASK-0110).

## Next steps

- TASK-0104 (issue invoices with number and tax invoice PDF).
