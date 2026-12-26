---
id: TASK-0126
title: Create follow-up tasks for a sent quote
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [97]
depends_on: [TASK-0111, TASK-0098]
created: 2026-12-26
updated: 2026-12-26
related: [REQ-0001, DES-0008]
tags: [m3, quotes, activities, automation]
---

# TASK-0126: Create follow-up tasks for a sent quote

## Description

Plan row #97. After a quote is sent, call tasks are planned for the deal owner on day 1, 3 and 7. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #97. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #29.

## Acceptance criteria

- [x] Action `activities.create_task` (title, type, owner of the deal, due) and the conditions `quotes.quote_is_open` and `pipelines.deal_is_open`.
- [x] The packs ship the rule `quotes.follow_up_tasks`: after 1, 3 and 7 business days at 09:00.
- [x] No task is created once the quote is answered or replaced, or the deal is won or lost.
- [x] A step that runs twice creates one task.

## Implementation notes

- Files/areas: `app/Modules/Activities/`, `app/Modules/Quotes/`, `app/Modules/Pipelines/`.
- `CreateTask` already takes a `TaskOrigin`.
- Depends on: [TASK-0111](TASK-0111-overdue-reminders.md), [TASK-0098](TASK-0098-quote-sending-pdf.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `todo`.
- 2026-12-26 - main session - built the action, the two conditions and the rule of the generic pack. Checked with a throwaway test, deleted after it passed. Gate: Pint passed, 1618 tests passed (7008 assertions), PHPStan 0 errors, frontend checks and build clean. Not tried: a browser, MySQL, real queue workers and real emails or push messages. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Activities/Automation/CreateTaskStep.php`, `Pipelines/Automation/DealIsOpen.php`, `Quotes/Automation/QuoteIsOpen.php`; the rule is in `Packs/generic/automation.php`.
- `TimelineTarget` knows who owns its record, and a module can register a part of a record, such as a quote of a deal.

Notes for the next tasks:

- A deal without an active owner gets no task. Tasks that are open when the quote is answered stay open.
