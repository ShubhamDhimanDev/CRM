---
id: LOG-2026-12-30-customer-portal
title: Customer portal
type: log
status: final
owner: main-session
created: 2026-12-30
updated: 2026-12-30
related: [TASK-0310, TASK-0311, DES-0031]
tags: [portal, customers, phase-3]
---

# 2026-12-30: Customer portal

## Summary

Customers sign in at `/portal` with a link by email and see their quotes, invoices and
bookings.

## Done

- TASK-0310: Let customers sign in with a link by email → in review
- TASK-0311: Show customers their quotes, invoices and bookings → in review
- Fixed on the way: the notifications page failed for anybody with more than 20
  notifications, and the list of service reminders with more than 50. Lists that are read
  page by page use `Platform\Data\CursorPage` now.

## Status changes

| ID        | From | To        |
| --------- | ---- | --------- |
| TASK-0310 | new  | in-review |
| TASK-0311 | new  | in-review |

## Decisions made

- Signing in by a link in an email (user, 2026-12-30). DES-0031 is a draft for the user.
- Contacts who share an email address see each other's records in the portal (user,
  2026-12-30, after this session).
- DES-0031 approved (user, 2026-12-30, after this session).

## Blockers / risks

- Without a working mail server no customer can sign in.

## Next steps

- Try it on the test site with a real mailbox.
