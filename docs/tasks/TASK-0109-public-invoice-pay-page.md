---
id: TASK-0109
title: Build the public invoice and pay page
type: task
status: in-review
owner: frontend-developer
priority: high
plan: PLAN-0001
plan_rows: [84]
depends_on: [TASK-0107]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011]
tags: [m2, billing, payments, public, ui]
---

# TASK-0109: Build the public invoice and pay page

## Description

Plan row #84. What the customer sees when opening the invoice link.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #84. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #45, #46.

## Acceptance criteria

- [x] The page shows the brand, the invoice, what is paid and what is due, the bank details and the PDF.
- [x] With a connected gateway the customer pays the balance, or an amount within the shown limits when part payment is allowed.
- [x] After paying, the page says the payment is being confirmed and then shows the new balance; when it takes longer, it says so and asks not to pay again.
- [x] Paid, void and refunded invoices each have a clear page without a pay button.
- [ ] Nothing internal is in the page or its data. Works at 360 px, with the keyboard and a screen reader.

## Implementation notes

- Files/areas: `resources/js/pages/billing/public/`.
- Depends on: [TASK-0107](TASK-0107-payment-gateway-stripe.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-25 - main session - unblocked: TASK-0107 built (`in-review`); moved to `todo`. What the page can use is in that task's Outcome.
- 2026-12-25 - main session - built the page behind the invoice link with the payment form, the wait for the confirmation, the payments and refunds, bank details and PDF. Checked with a throwaway test of six cases, deleted after it passed, and by rendering the page on the server in ten states; its data holds nothing internal. No browser was used, so 360 px, the keyboard and a screen reader are not checked, and nothing was paid with the real Stripe. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Page `billing/public/show`; `components/payments/pay-invoice-form.tsx`, `hooks/use-payment-confirmation.ts`. The parts it shares with the customer's quote page are in `components/documents/customer-document.tsx`.
- Server: `Billing\Queries\CustomerInvoice`, `Billing\Contracts\InvoicePaymentOptions`, `Payments\Queries\CustomerPayments`, `Payments\Actions\ConfirmReturn`; route `invoices.public.pdf`.
- The page asks every 3 seconds, for up to a minute, whether the payment arrived. After that it says that it takes longer, asks not to pay again and has a button to check again.
- `CheckoutStatus::Processing` for money that takes days.

Note for TASK-0111: the page already says that an invoice is overdue once `overdue_at` is set.
