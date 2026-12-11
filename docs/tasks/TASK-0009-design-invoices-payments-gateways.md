---
id: TASK-0009
title: Design invoices, payments and the multi-gateway contract
type: task
status: done
owner: software-architect
priority: medium
plan: PLAN-0001
plan_rows: [7]
depends_on: [TASK-0008]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0003, ADR-0005, ADR-0007, DES-0011]
tags: [m0, design, invoices, payments, gateways]
---

# TASK-0009: Design invoices, payments and the multi-gateway contract

## Description

Second half of plan row #7. Design invoices, the invoice trigger, the status machine, payments (partial and manual), receipts and the `PaymentGateway` contract that serves both Stripe (Phase 1) and PayPal (conditional). `database-engineer` writes the schema section.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #7. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #43, #45, #46, #48, #49, A2, A4.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines invoice creation from the accepted quote, the trigger setting (deal won or job completed) and draft vs issued behaviour.
- [x] Defines the status machine Draft, Sent, Viewed, Partly paid, Paid, Overdue, Void, and how overdue detection runs.
- [x] Defines payments (full, partial, manual), the receipt email (A2) and idempotency per gateway event.
- [x] Defines the `PaymentGateway` contract (checkout session, webhook normalisation, refunds later) so a PayPal adapter fits without changes to Billing.
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0008](TASK-0008-design-catalogue-quotes-tax-numbering.md).
- Plan row #7 is split into TASK-0008 and this task.

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [x] Schema section by `database-engineer` (when the description says so) - drafted by software-architect in DES-0011, reviewed by `database-engineer` 2026-12-11
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: TASK-0008 `done` (DES-0009 approved); moved to `todo`. Decide whether Billing listens to `DealDeleted` (DES-0007 amendment).
- 2026-12-11 - software-architect - started. The task assigns the schema section to `database-engineer`; software-architect writes it as a clearly marked draft for `database-engineer` review.
- 2026-12-11 - software-architect - draft complete: [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (status `draft`), indexed in `docs/designs/README.md`. Covers the invoice trigger and auto mode as settings (defaults deal_won and draft), exactly-one automatic invoice per deal, invoice source rules, tax invoice content with issue-time snapshots, the status machine with derived Viewed/Overdue, gap-free issue, sending and public pay links, the PaymentGateway contract (Stripe now, PayPal via handleReturn), checkout and webhook flows with three-level idempotency, manual payments and reversal, receipt email (A2), overdue handling on the DES-0008 engine, credit notes and refunds deferred to Phase 2, and the deal-deletion guard. Billing listens to DealDeleted (discards drafts). The schema section is a marked draft for `database-engineer` review. Moved to `in-review`.
- 2026-12-11 - database-engineer - schema section reviewed in DES-0011: passes with non-behavioural corrections applied in place, dated review note added, draft marker removed. Changes: `invoices` index (`issue_date`, `id`) for period sums and exports; `invoice_lines` keys spelled out; lock order deal -> quote -> invoice -> checkout/payment -> number sequence last, with the invoice locked before a payment insert (InnoDB FK shared-lock upgrade deadlock) and `CreateInvoiceForDeal` locking the deal and refusing soft-deleted deals; notes on `insertOrIgnore` (MySQL `INSERT IGNORE` hides other errors, bypasses Eloquent casts/timestamps/audit; use the affected-row count), `amount_paid` summed in PHP with `Money`, signed money columns, `balance_due` on drafts, list/dashboard index use, overdue via DES-0008 steps, checkouts committed before the gateway call, key sizes. Behavioural questions for the user (discarded automatic drafts and the origin key; storing detected refunds; payments arriving after a void) are not applied. Task and DES status unchanged. `npm run check:fix` and `npm run check` passed.
- 2026-12-11 - software-architect - applied the user's decisions on the schema review questions and wrote amendment notes in DES-0002/0007/0008.
- 2026-12-11 - main session - the user approved DES-0011 ("Approve as recommended"): discarded automatic drafts kept as `discarded` tombstones, refunds made at the gateway stored in `payment_refunds`, and voiding expires open checkouts. Amendment notes written in DES-0002, DES-0007 and DES-0008. DES-0011 `approved`; task `done`. This completes the M0 design gates.

## Outcome

Delivered [DES-0011](../designs/DES-0011-invoices-payments-gateways.md), approved by the user on 2026-12-11, with the schema reviewed by `database-engineer`. Invoice trigger defaults to deal won and automatic invoices default to drafts (both settings, pending the client's answer). Discarded automatic drafts are kept as tombstones, gateway refunds are recorded without changing balances, and voiding expires open checkouts. Credit notes and in-CRM refunds are Phase 2 (#50). New permission `payments.refund.acknowledge`.
