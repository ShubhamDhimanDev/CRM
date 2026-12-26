---
id: TASK-0132
title: Build the booking dialog, the booking page and My jobs
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [100]
depends_on: [TASK-0129]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0010]
tags: [m3, scheduling, ui]
---

# TASK-0132: Build the booking dialog, the booking page and My jobs

## Description

Plan row #100. Book from a deal, see one booking, and the list of jobs for a technician. See [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #100. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #58.

## Acceptance criteria

- [x] The deal page has a panel with its bookings and a button to book.
- [x] The booking page shows customer, address, notes and custom fields of the deal, and offers move, cancel and complete to those who may.
- [x] A technician sees their jobs of today and the next 7 days without access to deals.
- [ ] Works at 360 px width and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/scheduling/`, `resources/js/components/scheduling/`.
- Depends on: [TASK-0129](TASK-0129-bookings-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-26 - main session - built the booking and moving pages, the page of a job, My jobs and the panel on the deal page. Their data was checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/scheduling/{book,move,booking,my-jobs}.tsx`, `components/scheduling/{slot-picker,booking-detail-fields,complete-job-dialog,deal-bookings-panel}.tsx`.
- Booking and moving are pages instead of a dialog, because the free times of a week need the room (DES-0010 amended).
