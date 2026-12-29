---
id: TASK-0117
title: QA review and go/no-go for milestone M2
type: task
status: in-progress
owner: qa-lead
priority: high
plan: PLAN-0001
plan_rows: [89]
depends_on: [TASK-0040, TASK-0084, TASK-0116]
created: 2026-12-23
updated: 2026-12-29
related: [REQ-0001, DES-0009, DES-0011]
tags: [m2, qa, review]
---

# TASK-0117: QA review and go/no-go for milestone M2

## Description

Plan row #89. QA review and milestone decision, verified on staging, with a MySQL test run.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #89. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [ ] The M2 "done when" in PLAN-0001 is shown on staging: a quote is accepted online, the deal is won, the invoice is emailed and paid by card, the status updates and the receipt is sent.
- [x] The test suite passes on MySQL (Sail) as well as SQLite.
- [ ] A REV of type `qa` gives GO, GO WITH FOLLOW-UPS or NO-GO; M2 tasks move to `done` on GO.

## Implementation notes

- Files/areas: `docs/reviews/`.
- Invoices need review by the client's accountant for the local tax rules; staging uses test data and Stripe's test mode only.
- Depends on: [TASK-0040](TASK-0040-staging-environment-setup.md), [TASK-0084](TASK-0084-qa-review-m1.md), [TASK-0116](TASK-0116-security-review-m2.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-29 - qa-lead - [REV-0028](../reviews/REV-0028-task-0117-qa-m2.md): NO-GO until a card was charged with real Stripe and an email arrived in a real mailbox (TASK-0161). The rest passes.

## Outcome

_Filled in when done or cancelled._
