---
id: TASK-0127
title: Email the daily agenda
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [98]
depends_on: [TASK-0111, TASK-0053]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0008]
tags: [m3, activities, automation, notifications]
---

# TASK-0127: Email the daily agenda

## Description

Plan row #98. On business days each user with open tasks gets one email with the tasks of today and the overdue ones. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #98. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #30.

## Acceptance criteria

- [x] Recurring trigger `activities.daily_agenda` at the time in `activities.agenda` on business days, in the install timezone.
- [x] One email per user with tasks due today and overdue; none without tasks.
- [x] Users switch it off in their notification preferences (`activities.daily_agenda`, email only).
- [x] No second email on the same day, also after an outage.

## Implementation notes

- Files/areas: `app/Modules/Activities/`.
- Depends on: [TASK-0111](TASK-0111-overdue-reminders.md), [TASK-0053](TASK-0053-tasks-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - built the trigger, the email and its settings page. Checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Activities/Automation/{DailyAgendaTrigger,SendDailyAgendasStep}.php`, `Jobs/SendDailyAgenda.php`, `Data/Settings/AgendaSettings.php`, `MyTasks::agenda()`.
- Page `resources/js/pages/activities/admin/settings/agenda.tsx`; permission `activities.settings.update`.
