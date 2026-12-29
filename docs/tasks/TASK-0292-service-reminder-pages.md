---
id: TASK-0292
title: Show and change service reminders
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: none
depends_on: [TASK-0291]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0028]
tags: [scheduling, phase-2]
---

# TASK-0292: Show and change service reminders

## Description

Feature #33 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0028](../designs/DES-0028-service-reminders.md).

## Acceptance criteria

- [x] A list of what is due soon, later and closed.
- [x] The reminders of a contact and of a company on their pages.
- [x] Add one, move its date, say it is no longer needed.
- [x] Settings page; the same actions for Claude.

## Implementation notes

- Files/areas: `service-reminders.tsx`, `service-reminders-panel.tsx`, `ServiceReminderController`, `RecordActions`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Scheduling/ServiceRemindersTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - main session - created and built. Checked by tests and in a browser with demo data on MariaDB, not with a real mailbox.

## Outcome

Service reminders is in the menu for whoever may change contacts, and under Admin with the settings of bookings.
