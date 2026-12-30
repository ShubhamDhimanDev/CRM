---
id: TASK-0311
title: Show customers their quotes, invoices and bookings
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: none
depends_on: [TASK-0310]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0031]
tags: [portal, customers]
---

# TASK-0311: Show customers their quotes, invoices and bookings

## Description

Phase 3, SOW #69: the pages of the customer portal. Design:
[DES-0031](../designs/DES-0031-customer-portal.md).

## Acceptance criteria

- [x] The overview shows jobs to come, invoices to pay and quotes to answer; each kind has a full list.
- [x] A customer sees and opens their own records only, and no drafts.
- [x] A quote or invoice opens where it can be accepted or paid, also when the link in its email ran out.
- [x] The pages of quotes and invoices lead to the portal.
- [x] A module that is off has no list.
- [ ] Tried on the test server with a real mailbox.

## Implementation notes

- Files/areas: `app/Modules/Portal`, `resources/js/pages/portal`, `resources/js/components/portal`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Portal`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Walked through in Chromium on a desktop and at the size of an iPhone 13, with the demo data on SQLite and the email from the log.

## Outcome

_Filled in when done or cancelled._
