---
id: TASK-0136
title: QA review and go/no-go for milestone M3
type: task
status: in-progress
owner: qa-lead
priority: high
plan: PLAN-0001
plan_rows: [104]
depends_on: [TASK-0135]
created: 2026-12-26
updated: 2026-12-29
related: [REQ-0001, DES-0010]
tags: [m3, qa]
---

# TASK-0136: QA review and go/no-go for milestone M3

## Description

Plan row #104. The review that closes the milestone, on staging and with a test run on MySQL. See [DES-0010](../designs/DES-0010-scheduling-bookings.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M3, plan row #104. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [x] A REV document with a verdict against the acceptance criteria of M3.
- [x] The suite ran on MySQL 8.

## Implementation notes

- Needs TASK-0040 (staging).
- Depends on: [TASK-0135](TASK-0135-security-review-m3.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M3 was planned; status `backlog`.
- 2026-12-29 - qa-lead - [REV-0029](../reviews/REV-0029-task-0136-qa-m3.md): NO-GO until a Google mailbox was connected once. Bookings, confirmations and reminders pass.

## Outcome

_Filled in when done or cancelled._
