---
id: TASK-0131
title: Build the booking calendar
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

# TASK-0131: Build the booking calendar

## Description

Plan row #100. Bookings by day and week, by technician, with the free windows. See [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #100. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #58.

## Acceptance criteria

- [x] Day and week view, filter and grouping by technician, today and other dates.
- [x] Bookings the user may not see appear only as busy.
- [x] A free window opens a dialog to choose the time and deal and goes on to the booking page (DES-0010 amended); only the visible range is loaded.
- [ ] Works at 360 px width and with the keyboard only.

## Implementation notes

- Files/areas: `resources/js/pages/scheduling/`, `app/Modules/Scheduling/Queries/`.
- No calendar package.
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
- 2026-12-26 - main session - built the calendar. Its data was checked with a throwaway test, deleted after it passed: another agent sees a job only as busy, a technician sees only the own row. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `resources/js/pages/scheduling/calendar.tsx`, `components/scheduling/{calendar-grid,calendar-cell,book-window-dialog}.tsx`, `app/Modules/Scheduling/Queries/CalendarRange.php`.
- The server writes every date and time, so no date package was needed.
