---
id: DES-0040
title: Payments on a card reader
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2027-01-01
updated: 2027-01-01
related:
    [
        REQ-0001,
        DES-0001,
        DES-0004,
        DES-0011,
        DES-0014,
        DES-0023,
        DES-0035,
        TASK-0400,
        TASK-0401,
    ]
superseded_by:
tags: [payments, card-reader, stripe, phase-2]
---

# DES-0040: Payments on a card reader

## Context & goals

Feature #47 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md): staff take a card
payment in person, from the invoice, and the CRM records it by itself.

It uses the card readers of Stripe (Terminal), because Stripe already takes the online payments.
No account or reader exists yet, so it was built and tested with simulated answers of Stripe (user
decision 2026-12-31). It stays off until Stripe is connected and a reader is chosen.

## Decisions

| ID  | Decision                                                                                 | Reason                                                                                             |
| --- | ---------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- |
| R1  | The CRM tells Stripe to use the reader (server-driven), nothing is installed on a device | Works from any browser, also on a phone                                                            |
| R2  | Only readers with their own internet connection can be chosen                            | The small ones need an app on a phone next to them                                                 |
| R3  | Payments knows a contract (`CardReaderGateway`); Stripe is an adapter                    | Another provider needs no change elsewhere ([DES-0004](DES-0004-integration-adapters-webhooks.md)) |
| R4  | A payment on a reader is a `payment_checkouts` row with a `reader_id`                    | Recording, refunds and settled invoices work as for online payments                                |
| R5  | Only what Stripe reports records a payment, never the click of a user                    | As for online payments ([DES-0011](DES-0011-invoices-payments-gateways.md))                        |
| R6  | A declined payment is cancelled at Stripe before the page offers a new try               | Two tries can never charge twice                                                                   |
| R7  | One payment per invoice and per reader at a time, for 10 minutes at most                 | A reader drops the payment it shows for a new one without a word                                   |
| R8  | A card payment cannot be undone in the CRM, only refunded                                | The money has moved; undoing would make the invoice wrong                                          |
| R9  | No tips, and no surcharge for cards                                                      | Nobody asked for them; surcharges have legal limits                                                |
| R10 | It needs the right to record payments (`payments.payment.record`), not a new one         | Whoever may write down a payment may take one                                                      |

## Database schema

New columns of `payment_checkouts`:

| Column           | Type        | Null | Index / FK          | Notes                                   |
| ---------------- | ----------- | ---- | ------------------- | --------------------------------------- |
| `reader_id`      | string(100) | yes  | index with `status` | Set for payments on a reader only       |
| `reader_name`    | string(60)  | yes  |                     | As it was called at the time            |
| `failure_reason` | string(255) | yes  |                     | In the words of the CRM, shown to staff |
| `started_by`     | bigint      | yes  | FK `users`          | Becomes `recorded_by` of the payment    |

`external_id` is the id of the PaymentIntent, which is also the id of the payment. The chosen
readers are in the settings group `payments.card_readers`.

## Application structure

- Payments: `StartReaderPayment`, `CheckReaderPayment`, `CancelReaderPayment`, and the job
  `SettleReaderPayment`, which ends a payment that nobody finished.
- Integrations: `Adapters\Stripe\StripeCardReaders`, and the webhook event
  `payment_intent.succeeded`.
- Accounting ([DES-0035](DES-0035-accounting-sync-xero.md)): a refund goes to the account of the
  method the customer paid with.

## Request / data flow

1. An admin chooses the readers of the Stripe account under Admin, Commerce, Card readers.
2. On an invoice with something due, staff press "Take card payment", and choose the amount and
   the reader. The CRM creates the PaymentIntent and sends it to the reader.
3. The page asks every few seconds what became of it. The webhook records it too; whichever comes
   first counts, the other changes nothing.
4. Paid: the payment is recorded with the method "Card terminal", and the receipt goes out as usual.
   Declined: the page says why, and staff try again. Cancelled, on the page or on the reader:
   nothing is charged.
5. When the invoice is paid, voided or credited meanwhile, the reader stops asking. If the customer
   was faster, the payment is recorded.

No database lock is held while Stripe is asked. When Stripe gives no clear answer, the payment
counts as under way until it does.

## Security

- The CRM never sees card data. The reader sends it to Stripe.
- The amount is checked on the server against what is due, with the invoice locked.
- Starting, checking and cancelling need the right to record payments for that invoice.
- The reader must be one that an admin chose.
- Claude ([DES-0014](DES-0014-claude-admin-mcp-server.md)) cannot start a payment on a reader.

## Open questions

- **Not checked with a real account or reader.** To check first: a declined card, cancelling on the
  reader, and a reader that loses its connection.
- A Stripe connection made before needs more: write access to PaymentIntents and Terminal for its
  restricted key, and the event `payment_intent.succeeded` for its webhook. Without the event,
  payments are still recorded, because the CRM asks Stripe.
- Interac, the debit cards of Canada, is not covered.
- Technicians cannot take a payment from the page of a job yet.
