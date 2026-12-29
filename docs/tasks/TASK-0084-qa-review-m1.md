---
id: TASK-0084
title: QA review and go/no-go for milestone M1
type: task
status: in-review
owner: qa-lead
priority: high
plan: PLAN-0001
plan_rows: [69]
depends_on: [TASK-0040, TASK-0083]
created: 2026-12-22
updated: 2026-12-29
related: [REQ-0001, DES-0007]
tags: [m1, qa, review]
---

# TASK-0084: QA review and go/no-go for milestone M1

## Description

Plan row #69. QA review and milestone decision, verified on staging, with a MySQL test run.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #69. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [ ] The M1 "done when" in PLAN-0001 is shown on staging: a website or Meta lead arrives, is deduplicated, assigned and alerted, and is worked through the board to won or lost.
- [x] The test suite passes on MySQL (Sail) as well as SQLite.
- [ ] A REV of type `qa` gives GO, GO WITH FOLLOW-UPS or NO-GO; M1 tasks move to `done` on GO.

## Implementation notes

- Files/areas: `docs/reviews/`.
- Depends on: [TASK-0040](TASK-0040-staging-environment-setup.md), [TASK-0083](TASK-0083-security-review-m1.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-29 - qa-lead - [REV-0027](../reviews/REV-0027-task-0084-qa-m1.md): GO WITH FOLLOW-UPS. Shown on the test site with entries by hand; a lead from a website form was seen there on 2026-12-28.

## Outcome
