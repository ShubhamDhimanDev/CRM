---
id: TASK-0118
title: Create the Scheduling module and its tables
type: task
status: in-review
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [90]
depends_on: [TASK-0053, TASK-0051]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0010]
tags: [m3, scheduling, database]
---

# TASK-0118: Create the Scheduling module and its tables

## Description

Plan row #90. The optional module Scheduling with its tables, models, factories and permissions. The tables of the mailbox come with TASK-0121, because their design is not written yet. See [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #90. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #31, #58.

## Acceptance criteria

- [x] Module `scheduling` is optional, listed on the modules page, and depends only on what the DES-0001 matrix allows.
- [x] Tables `technicians`, `technician_blocks` and `bookings` as in DES-0010, with models, casts, factories and morph aliases.
- [x] `Booking` is visible to its owner, its technician and its team; the permissions have the default grants of DES-0010.
- [x] `migrate` and `migrate:rollback` run on SQLite; key lengths fit MySQL.

## Implementation notes

- Files/areas: `app/Modules/Scheduling/`.
- Depends on: [TASK-0053](TASK-0053-tasks-backend.md), [TASK-0051](TASK-0051-deals-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - built the module with its three tables, models, factories, policy and permissions. The three migrations ran, rolled back and ran again on a temporary SQLite file. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Scheduling`: `SchedulingModule`, migrations `2026_12_26_100000` to `100200`, models `Technician`, `TechnicianBlock` and `Booking`, `Policies/BookingPolicy.php`.
- The role field technician no longer sees deals by default, as DES-0010 B5 says. A role that has the permission already keeps it.
