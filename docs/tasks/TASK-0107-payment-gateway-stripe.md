---
id: TASK-0107
title: Take online payments with Stripe
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [83]
depends_on: [TASK-0031, TASK-0032, TASK-0106]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011, DES-0004]
tags: [m2, payments, stripe, integrations]
---

# TASK-0107: Take online payments with Stripe

## Description

Plan row #83. The gateway contract and its first adapter. Installs the approved package `stripe/stripe-php`. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (Payments) and [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #83. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #46.

## Acceptance criteria

- [x] `PaymentGateway` is defined so that PayPal can be added later without changes in Billing or Payments.
- [x] Stripe is connected with its keys on the connections page, with a health check and setup steps for the webhook; keys are never shown again.
- [ ] A customer pays the balance, or part of it when allowed, on Stripe's own page; the amount is checked on the server; no card data reaches the CRM.
- [x] A payment is recorded only from the signed webhook, once, whatever order or number of deliveries; the return page never records one.
- [x] Failed and expired checkouts change no balance; a refund made at Stripe is stored and accounts is alerted, without changing the balance.
- [x] Voiding an invoice ends its open checkouts; amounts are right in currencies with 0, 2 and 3 decimals.

## Implementation notes

- Files/areas: `app/Modules/Payments/Contracts/`, `app/Modules/Integrations/Adapters/Stripe/`.
- The real check with Stripe's test mode needs staging (TASK-0040) and test keys.
- Read Stripe's current documentation before building; the design dates from 2026-12-11.
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md), [TASK-0106](TASK-0106-payment-recording.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-25 - main session - unblocked: TASK-0106 built (`in-review`); moved to `todo`. `Payments\Actions\ApplyPayment` counts a stored payment.
- 2026-12-25 - main session - installed `stripe/stripe-php` 24.0.0 (API version 2026-12-16.endive) after reading Stripe's current documentation; built the gateway contract, the checkout, the webhook, refunds with their confirmation, and the setup steps in the connect dialog. Checked with a throwaway test of 37 cases against a simulated Stripe, deleted after it passed. Nothing was sent to the real Stripe: that needs staging (TASK-0040) and test keys, so the criterion about paying on Stripe's page stays open. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Payments: `Contracts\{PaymentGateway,CheckoutNotStarted}`, `Actions\{StartCheckout,HandleGatewayEvent,RecordRefund,AcknowledgeRefund,PaymentTimeline}`, `Queries\{PaymentGateways,OnlinePaymentOptions}`, `Listeners\EndCheckoutsOfSettledInvoice`, settings group `payments.online`, event `PaymentFailed`, notification type `payments.refund_detected`.
- Integrations: `Adapters\Stripe\` (key `stripe`); webhook address `/webhooks/stripe`.
- Routes: `POST /p/{token}/pay` (`payments.public.pay`), `POST /payments/refunds/{refund}/acknowledge`.
- Migration: `payment_refunds.failed_at`; existing installs run `php artisan crm:upgrade`.
- PayPal later: an adapter in Integrations that implements `PaymentGateway`, a webhook handler that gives `GatewayEvent`s to `HandleGatewayEvent`, and an entry in `IntegrationsServiceProvider::paymentGateways()`.

Known gaps:

- A refund that arrives before its payment is stored as an ignored webhook call; replaying the call records it.
- The minimum amounts are Stripe's published list. For other currencies Stripe decides, and the customer is asked for another amount.
- The health check cannot tell whether the webhook endpoint is set up; only a payment shows that.

Notes for the next tasks:

- TASK-0109: `Queries\OnlinePaymentOptions::for($invoice)` gives the ways to pay with smallest and largest amount and the step. Post `gateway` and `amount` to `payments.public.pay`; errors are keyed `amount` or `payment`. After paying the customer returns to the link with `?checkout=<id>`; that proves nothing, so the page waits for the payment itself.
- TASK-0113: settings group `payments.online` (`allow_partial`, `minimum_partial_amount`).
