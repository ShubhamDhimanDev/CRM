---
id: TASK-0011
title: Design scheduling: technicians, booking windows and bookings
type: task
status: done
owner: software-architect
priority: medium
plan: PLAN-0001
plan_rows: [9]
depends_on: [TASK-0007]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0005, ADR-0007, ADR-0009, DES-0010]
tags: [m0, design, scheduling, bookings]
---

# TASK-0011: Design scheduling: technicians, booking windows and bookings

## Description

Design technician resources, business hours and booking windows, bookings linked to deals, cancel/reschedule effects on reminders, the job-completed event, and the calendar queries. Gates M3 scheduling. `database-engineer` writes the schema section.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #9. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #31, #43, #58.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines technician resources, business hours and window length settings, and booking conflict rules.
- [x] Defines bookings (link to deal, window, technician, status), cancel and reschedule behaviour, and the job-completed Action that can trigger invoicing.
- [x] Defines calendar queries by day, week and technician with `own` visibility for field technicians.
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0007](TASK-0007-design-crm-core-domain-schema.md).

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - drafted by software-architect in DES-0010, reviewed by `database-engineer` 2026-12-11
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (DES-0007 and DES-0008 approved); moved to `todo`.
- 2026-12-11 - software-architect - started. The task assigns the schema section to `database-engineer`; software-architect writes it as a clearly marked draft for `database-engineer` review.
- 2026-12-11 - software-architect - draft complete: [DES-0010](../designs/DES-0010-scheduling-bookings.md) (status `draft`), indexed in `docs/designs/README.md`. Covers technicians as users, business hours and a fixed booking-window grid, per-technician capacity with a row lock against double booking, blocks and closed dates, bookings linked to deals (create, reschedule, cancel, complete) with stage purposes, reminder re-planning per DES-0008, JobCompleted for Billing's invoice trigger, calendar and free-window queries, own visibility via technician_id, and job details for technicians through the booking page. The schema section is a marked draft for `database-engineer` review. Moved to `in-review`.
- 2026-12-11 - database-engineer - schema section reviewed in DES-0010: passes with non-behavioural corrections applied in place, dated review note added, draft marker removed. Changes: overlap query lower bound fixed at one day (not derived from the current `max_windows_per_booking`); overlap, capacity and block checks as locking reads (MySQL REPEATABLE READ snapshot pitfall); both technician rows locked in `user_id` order on reschedule, deadlock retry; `bookings` status index (`status`, `starts_at`, `id`); notes on SQLite single-writer behaviour, calendar and block range queries, reminder anchor comparison in UTC, key sizes. Behavioural question for the user (deleting a deal with scheduled bookings) is not applied. Task and DES status unchanged. `npm run check:fix` and `npm run check` passed.
- 2026-12-11 - software-architect - applied the user's decisions on the schema review questions and wrote amendment notes in DES-0001/0002/0006/0007/0008.
- 2026-12-11 - main session - the user approved DES-0010 ("Approve as recommended"); deleting a deal cancels its scheduled bookings (`DealDeleted`); amendment notes written in DES-0006, DES-0007 and DES-0008. DES-0010 `approved`; task `done`.

## Outcome

Delivered [DES-0010](../designs/DES-0010-scheduling-bookings.md), approved by the user on 2026-12-11, with the schema reviewed by `database-engineer`. Booking checks lock the technician row; reminders re-plan on reschedule; `JobCompleted` feeds Billing's invoice trigger; deleting a deal cancels its scheduled bookings.
