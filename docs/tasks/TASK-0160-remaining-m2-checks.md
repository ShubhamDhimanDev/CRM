---
id: TASK-0160
title: Cover the remaining postponed checks of M2
type: task
status: todo
owner: tester
priority: medium
plan: PLAN-0001
plan_rows: [87]
depends_on: [TASK-0115]
created: 2026-12-28
updated: 2026-12-28
related: [TASK-0043, TASK-0115]
tags: [m2, tests]
---

# TASK-0160: Cover the remaining postponed checks of M2

## Description

[TASK-0115](TASK-0115-m2-tests.md) covers the money, the customer links and who
sees what. These checks from the activity log of
[TASK-0043](TASK-0043-foundation-test-audit.md) are still open.

## Acceptance criteria

- [ ] TASK-0095: every rule of the catalogue import, and an export imported again.
- [ ] TASK-0111 and TASK-0112: overdue invoices, their reminders, and the automation rules page and log per role.
- [ ] TASK-0113: the commerce settings pages per role, with refused values.
- [ ] TASK-0114: who is alerted about won and handed-over deals and assigned tasks.
- [ ] TASK-0089: the override order of PDF views, the paper size, typed HTML and a missing logo.
- [ ] TASK-0092: retries of an email, a missing attachment and the automation step.
- [ ] By hand on staging: the browser checks of M2, real Stripe in test mode and a real mail server.

## Implementation notes

- Files/areas: `tests/Feature/Modules/`. Use `MoneyFixtures`, `FakeGateway`, `SameMoment` and `CommittedData`.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - tester - created with what TASK-0115 leaves open; status `todo`.

## Outcome

_Filled in when done or cancelled._
