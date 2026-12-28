---
id: TASK-0221
title: Build dispatch by technician and vehicle with routes
type: task
status: in-review
owner: backend-developer
priority: high
plan: none
depends_on: [TASK-0220]
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0022, DES-0010]
tags: [scheduling, technicians, vehicles, dispatch]
---

# TASK-0221: Build dispatch by technician and vehicle with routes

## Description

Phase 2, SOW #59: job dispatch to technicians and vehicles, and a route map. See
"Dispatch" in [DES-0022](../designs/DES-0022-technician-job-sheet.md).

## Acceptance criteria

- [x] A board shows the jobs of a day by technician, with address, vehicle and when somebody is away.
- [x] A job goes to another technician or vehicle at the time it has, also on the day itself.
- [x] Somebody who is busy or away, and a vehicle that is somewhere else, are refused.
- [x] An admin manages vehicles and the usual vehicle of a technician.
- [x] The route of a day opens in Google Maps, from the board and from "My jobs".
- [x] The new routes are listed for Claude.
- [ ] Tried on the test server.

## Implementation notes

- Files/areas: `app/Modules/Scheduling`, `resources/js/pages/scheduling`, `resources/js/components/scheduling`.
- A map inside the CRM is not built: it needs a Google Maps key of the user.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Scheduling`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - main session - created and built. Walked through in Chromium on a desktop and at the size of an iPhone 13, with the demo data on MariaDB.

## Outcome

_Filled in when done or cancelled._
