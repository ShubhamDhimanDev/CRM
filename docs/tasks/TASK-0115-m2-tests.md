---
id: TASK-0115
title: 'Write the M2 tests: totals, numbering, webhooks, links and visibility'
type: task
status: backlog
owner: tester
priority: high
plan: PLAN-0001
plan_rows: [87]
depends_on:
    [
        TASK-0085,
        TASK-0086,
        TASK-0087,
        TASK-0088,
        TASK-0089,
        TASK-0090,
        TASK-0091,
        TASK-0092,
        TASK-0093,
        TASK-0094,
        TASK-0095,
        TASK-0096,
        TASK-0097,
        TASK-0098,
        TASK-0099,
        TASK-0100,
        TASK-0101,
        TASK-0102,
        TASK-0103,
        TASK-0104,
        TASK-0105,
        TASK-0106,
        TASK-0107,
        TASK-0108,
        TASK-0109,
        TASK-0110,
        TASK-0111,
        TASK-0112,
        TASK-0113,
        TASK-0114,
    ]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009, DES-0011]
tags: [m2, tests]
---

# TASK-0115: Write the M2 tests: totals, numbering, webhooks, links and visibility

## Description

Plan row #87. Prove that money is right and that nothing happens twice.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #87. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41-#49, A2.

## Acceptance criteria

- [ ] Totals: random documents in currencies with 0, 2 and 3 decimals add up, for all four combinations of tax basis and rounding; an invoice repeats its quote exactly.
- [ ] Numbering on MySQL: parallel documents have no gaps and no duplicates; a failure gives the number back.
- [ ] Payments: the same webhook twice, events in the wrong order, two payments at once, a payment after voiding, one receipt per payment.
- [ ] Public links: expired, revoked, guessed and foreign tokens; accepting twice and two quotes at once.
- [ ] Own and team isolation on quotes and invoices in lists, search, exports, PDFs and panels; cost prices stay hidden.
- [ ] The checks postponed for M2 on TASK-0043 are covered.

## Implementation notes

- Files/areas: `tests/Feature/`, `tests/Unit/`.
- Depends on every M2 build task (TASK-0085 to TASK-0114).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.

## Outcome

_Filled in when done or cancelled._
