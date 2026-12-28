---
id: TASK-0115
title: 'Write the M2 tests: totals, numbering, webhooks, links and visibility'
type: task
status: in-review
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
updated: 2026-12-28
related: [REQ-0001, DES-0009, DES-0011, TASK-0160]
tags: [m2, tests]
---

# TASK-0115: Write the M2 tests: totals, numbering, webhooks, links and visibility

## Description

Plan row #87. Prove that money is right and that nothing happens twice.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #87. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41-#49, A2.

## Acceptance criteria

- [x] Totals: random documents in currencies with 0, 2 and 3 decimals add up, for all four combinations of tax basis and rounding; an invoice repeats its quote exactly.
- [x] Numbering on MySQL: parallel documents have no gaps and no duplicates; a failure gives the number back.
- [x] Payments: the same webhook twice, events in the wrong order, two payments at once, a payment after voiding, one receipt per payment.
- [x] Public links: expired, revoked, guessed and foreign tokens; accepting twice and two quotes at once.
- [x] Own and team isolation on quotes and invoices in lists, search, exports, PDFs and panels; cost prices stay hidden.
- [ ] The checks postponed for M2 on TASK-0043 are covered. The main ones are; the rest moved to [TASK-0160](TASK-0160-remaining-m2-checks.md).

## Implementation notes

- Files/areas: `tests/Feature/`, `tests/Unit/`.
- Depends on every M2 build task (TASK-0085 to TASK-0114).

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-28 - tester - 412 tests written for quotes, invoices, payments, Stripe webhooks, customer links, numbering, the catalogue, price changes, templates, messages and email conversations. Two bugs found and fixed, see the outcome.
- 2026-12-28 - tester - results on PHP 8.3: whole suite on SQLite 2,119 tests, 0 failures (the 9 tests with several processes are left out there). The new tests on MariaDB 10.11.14 and MySQL 8.0.46: 412 tests, 0 failures. PHP 8.4 runs in CI only.

## Outcome

Waiting for review. Tests are in `tests/Feature/Modules/` under Quotes,
Billing, Payments, Catalogue, Communications, Integrations and Platform.

- `SameMoment` runs work in several processes at once, `CommittedData` lets a
  test commit on MariaDB and MySQL, for example for the full-text search. Both
  are in `tests/Feature/Modules/Platform/Fixtures/`.
- Fixed: the alert about an invoice draft said that the deal was won when only
  its job was done (`AlertInvoiceToReview`).
- Fixed: a customer who came back from a payment page that takes the money on
  return was offered to pay again, and did not see the payment
  (`CustomerPayments`). Stripe does not work that way, so no install had this.
- Not tested: real Stripe, a real mail server and anything in a browser.
