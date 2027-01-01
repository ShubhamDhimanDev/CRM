---
id: TASK-0401
title: Connect the card readers of Stripe
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0400]
created: 2027-01-01
updated: 2027-01-01
related: [REQ-0001, DES-0040]
tags: [payments, card-reader, stripe, phase-2]
---

# TASK-0401: Connect the card readers of Stripe

## Description

The provider behind [TASK-0400](TASK-0400-card-reader-payments.md). Design:
[DES-0040](../designs/DES-0040-card-reader-payments.md).

## Acceptance criteria

- [x] Admins see the readers of their Stripe account and choose the ones to use.
- [x] Readers that need an app on a phone are left out.
- [x] The setup steps of Stripe name the rights of the key and the webhook event.
- [x] Staff read why a card was declined in plain words.
- [ ] Checked with a real Stripe account and reader.

## Implementation notes

- Files/areas: `app/Modules/Integrations/Adapters/Stripe/StripeCardReaders.php`, `StripeWebhookHandler.php`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact tests/Feature/Modules/Integrations/StripeCardReaderTest.php`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2027-01-01 - main session - created and built. Checked by tests with simulated answers of Stripe, not with a real account or reader.

## Outcome

Admin, Commerce, Card readers.
