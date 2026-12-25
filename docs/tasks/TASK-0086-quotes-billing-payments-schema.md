---
id: TASK-0086
title: Add the Quotes, Billing and Payments modules with their tables
type: task
status: in-review
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [70]
depends_on: [TASK-0085]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009, DES-0011]
tags: [m2, schema, quotes, billing, payments]
---

# TASK-0086: Add the Quotes, Billing and Payments modules with their tables

## Description

Plan row #70. Second half of the M2 tables: quotes, invoices, payments, checkouts and refunds. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) and [DES-0011](../designs/DES-0011-invoices-payments-gateways.md), both as amended.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #70. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41-#49.

## Acceptance criteria

- [ ] Modules `quotes`, `billing` and `payments` (all optional) exist with the dependencies of the DES-0001 matrix, morph aliases, permissions and default role grants; the architecture tests pass.
- [ ] Migrations create `quotes`, `quote_lines`, `invoices`, `invoice_lines`, `payment_checkouts`, `payments` and `payment_refunds` as designed, with `tax_rate_key` in place of `tax_rate_id` on both line tables.
- [ ] The unique keys that prevent double work exist: quote and invoice number, invoice (`origin`, `origin_ref`), and (`gateway`, `external_id`) on checkouts, payments and refunds.
- [ ] `Quote` and `Invoice` implement `HasVisibility` (owner and team); models, casts, status enums and factories exist.
- [ ] Each module registers with `MoneyValueRegistry`, and refuses to delete a contact its records use (`ContactDeletionGuard`).

## Implementation notes

- Files/areas: `app/Modules/Quotes/`, `app/Modules/Billing/`, `app/Modules/Payments/`.
- The `job_completed` trigger and the Scheduling edge come with M3.
- Depends on: [TASK-0085](TASK-0085-communications-catalogue-schema.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - unblocked: TASK-0085 built (`in-review`); moved to `todo`.
- 2026-12-23 - main session - built the optional modules `quotes`, `billing` and `payments` with their definitions and providers, and seven tables: `quotes`, `quote_lines`, `invoices`, `invoice_lines`, `payment_checkouts`, `payments` and `payment_refunds`. Models, six enums plus Catalogue's `DiscountType`, factories with states, morph aliases, permissions with default grants, money values, and the guards that keep a contact with quotes or invoices from being deleted. DES-0009 and DES-0011 amended; managers may edit their team's invoice drafts by default. One existing test adapted to the new registrations. Checked with a throwaway test (modules and aliases, grants per role, every factory state, own and foreign records, rounding, the unique keys, contact deletion, a seven-step rollback); deleted. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. MySQL not tried. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

Modules `app/Modules/Quotes`, `app/Modules/Billing` and `app/Modules/Payments` (optional, on by default); migrations `2026_12_23_140000` and `140100` (Quotes), `140200` and `140300` (Billing), `140400` to `140600` (Payments); models `Quote`, `QuoteLine`, `Invoice`, `InvoiceLine`, `PaymentCheckout`, `Payment`, `PaymentRefund`; menu icons `file-text` and `credit-card`.

Notes for the next tasks:

- Each module declares only the dependencies its code uses now; the other DES-0001 edges are added when the code that uses them lands, as in M1.
- `issue_date`, `valid_until` and `due_date` are plain `Y-m-d` strings in the business's timezone, like date custom fields, so they compare the same on SQLite and MySQL.
- Totals round to the currency's minor units when written; unit and cost prices keep four decimals. Quantities, percentages and discount values are decimal strings.
- The lock order of DES-0011 applies from the first Action: deal, quote, invoice, checkout or payment, number sequence.
- Not here yet: moving quotes and invoices when contacts are merged (TASK-0097, TASK-0103) and refusing to delete a deal with an issued invoice (TASK-0103). Nothing writes quotes or invoices before those tasks.
