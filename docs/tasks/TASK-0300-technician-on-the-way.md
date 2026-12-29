---
id: TASK-0300
title: Tell the customer by email that the technician is on the way
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0220]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0029, DES-0022]
tags: [scheduling, technicians, email]
---

# TASK-0300: Tell the customer by email that the technician is on the way

## Description

Phase 2, SOW #32, as an email because there is no SMS provider yet. Design:
[DES-0029](../designs/DES-0029-technician-on-the-way.md).

## Acceptance criteria

- [x] A technician presses "On my way" on "My jobs" or the job page and chooses how long it takes.
- [x] The customer gets one email with the technician's first name and the expected arrival.
- [x] The job page and the dispatch board show it; the job page says when the customer has to be called.
- [x] A job that was moved or given away can be set off for again.
- [x] No reminder follows once the technician is on the way.
- [x] An admin can switch the email off and change its text.
- [x] The new route is listed for Claude.
- [ ] Tried on the test server.
- [ ] By SMS: open until there is a provider.

## Implementation notes

- Files/areas: `app/Modules/Scheduling`, `resources/js/pages/scheduling`, `app/Modules/Platform/Packs/mobile-service`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Scheduling`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Walked through in Chromium at the size of an iPhone 13 and on a desktop, with the demo data on SQLite.

## Outcome

_Filled in when done or cancelled._
