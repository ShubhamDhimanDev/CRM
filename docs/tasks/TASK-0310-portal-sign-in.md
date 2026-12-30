---
id: TASK-0310
title: Let customers sign in with a link by email
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0031]
tags: [portal, customers]
---

# TASK-0310: Let customers sign in with a link by email

## Description

Phase 3, SOW #69: signing in to the customer portal. Design:
[DES-0031](../designs/DES-0031-customer-portal.md).

## Acceptance criteria

- [x] A customer types their address and gets an email with a link; an unknown address gets the same answer and no email.
- [x] A link works once and for 30 minutes; opening it alone signs nobody in.
- [x] Requests are limited per address and per visitor.
- [x] A changed address or a deleted contact ends the access at once.
- [x] The portal can be switched off.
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
