---
id: TASK-0220
title: Build the job sheet for technicians on a phone
type: task
status: in-review
owner: backend-developer
priority: high
plan: none
depends_on: [TASK-0132]
created: 2026-12-28
updated: 2026-12-29
related: [REQ-0001, DES-0022, DES-0010]
tags: [scheduling, technicians, mobile]
---

# TASK-0220: Build the job sheet for technicians on a phone

## Description

Phase 2, SOW #60: job list, navigation link, checklist, photos, signature and mark
complete, on a phone. See [DES-0022](../designs/DES-0022-technician-job-sheet.md).

## Acceptance criteria

- [x] "My jobs" has buttons to navigate, call, open and complete a job, and shows what is done today.
- [x] A technician ticks the checklist, adds and deletes photos and lets the customer sign.
- [x] An admin sets the checklist, the sentence to sign and what is asked for before a job is done.
- [x] When something asked for is missing, the note has to say why.
- [x] Photos and signatures are private, and are erased with the customer.
- [x] The new routes are listed for Claude or left out with a reason.
- [ ] Tried on a real phone on the test server.

## Implementation notes

- Files/areas: `app/Modules/Scheduling`, `resources/js/pages/scheduling`, `resources/js/components/scheduling`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Scheduling`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Walked through in Chromium at the size of an iPhone 13, with the demo data on MariaDB.
- 2026-12-29 - user - the test on a real phone is postponed; it was not done.

## Outcome

_Filled in when done or cancelled._
