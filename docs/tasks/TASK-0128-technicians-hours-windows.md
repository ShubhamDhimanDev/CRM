---
id: TASK-0128
title: Build technicians, business hours and free windows
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [99]
depends_on: [TASK-0118]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0010]
tags: [m3, scheduling]
---

# TASK-0128: Build technicians, business hours and free windows

## Description

Plan row #99. Who can be booked, when, and which windows are free. See [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #99. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #58.

## Acceptance criteria

- [x] Settings `scheduling.hours` and `scheduling.windows` with the defaults of DES-0010.
- [x] Technicians and their blocks are added, changed and ordered with permission, and audited.
- [x] `FreeWindows` gives the free windows per day and technician; closed days, blocks, capacity and lead time count.
- [x] Windows are right on both days the clock changes.

## Implementation notes

- Files/areas: `app/Modules/Scheduling/`.
- Depends on: [TASK-0118](TASK-0118-scheduling-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built the settings, technicians, blocks and free windows. Checked with a throwaway test, deleted after it passed: the grid of a week, both days the clock changes, closed days, blocks, capacity and the notice before a job. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Scheduling/Queries/{WindowGrid,TechnicianTimes,FreeWindows,WindowChoices}.php`, `Data/Settings/*`, `Actions/{AddTechnician,UpdateTechnician,ReorderTechnicians,SaveTechnicianBlock,DeleteTechnicianBlock}.php`.
