---
id: TASK-0129
title: 'Build bookings: create, move, cancel and complete'
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [99]
depends_on: [TASK-0128]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0010]
tags: [m3, scheduling, billing]
---

# TASK-0129: Build bookings: create, move, cancel and complete

## Description

Plan row #99. A booking is made from an open deal in a free window of a technician. See [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #99. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #43, #58.

## Acceptance criteria

- [x] Creating, rescheduling, cancelling and completing follow the lifecycle of DES-0010 and are on the timeline and in the audit log.
- [ ] A window cannot be booked twice, also by two users at once.
- [x] A booking moves the deal to the stage with the purpose `scheduling.booked`; completing moves it to `scheduling.job_completed`.
- [x] Losing or deleting the deal cancels its bookings; a new owner of the deal and a contact merge carry over.
- [x] `JobCompleted` starts the invoice when Billing is set to `job_completed`.
- [x] The technician is told of a new, moved or cancelled booking.

## Implementation notes

- Files/areas: `app/Modules/Scheduling/`, `app/Modules/Billing/`.
- `DealDeleted` may not exist yet in Pipelines.
- Depends on: [TASK-0128](TASK-0128-technicians-hours-windows.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built creating, moving, cancelling and completing with their side effects. Checked with a throwaway test, deleted after it passed: a job from booking to done through the pages, the refused times, the stage moves, the timeline, a lost deal, the alerts to both technicians and the draft invoice. Two bookings at the same moment were not tried, only the lock was written. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Scheduling/Actions/{ReserveSlot,CreateBooking,RescheduleBooking,CancelBooking,CompleteJob,UpdateBookingDetails}.php`, events `BookingCreated`, `BookingRescheduled`, `BookingCancelled`, `JobCompleted`, listeners for the deal and the technician.
- Billing: `InvoiceTrigger::JobCompleted` with `Listeners/CreateInvoiceForCompletedJob.php`; offered while Scheduling is switched on.

Notes for the next tasks:

- A reopened deal does not bring back its cancelled bookings.
- Address and notes of a completed or cancelled job cannot be changed.
