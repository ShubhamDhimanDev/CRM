---
id: DES-0023
title: Credit notes and refunds
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-28
updated: 2026-12-29
related:
    [REQ-0001, DES-0004, DES-0009, DES-0011, DES-0014, TASK-0230, TASK-0231]
superseded_by:
tags: [billing, payments, credit-notes, refunds, gst, stripe]
---

# DES-0023: Credit notes and refunds

> **Approved 2026-12-29 by the user.** The open questions at the end stay open.

## Context & goals

Feature #50 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).
An issued invoice is never edited ([DES-0011](DES-0011-invoices-payments-gateways.md) V6),
so a price reduction, a return or a cancelled job needs a credit note, and
money that was paid too much needs a way back. The two are separate steps: a
credit note lowers what the customer owes, a refund gives money back.

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                  |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| C1  | A credit note belongs to one invoice that is issued, sent, partially paid or paid. It has no draft: it is issued in one step with a number (`CN-00001`), is never changed, and is only voided, with a reason. The number stays used.                                                                                      |
| C2  | It is entered per invoice line, as an amount with tax, at most what is left of the line. The discount of the invoice is already in the line totals.                                                                                                                                                                       |
| C3  | **Tax:** a line gives back its share of the tax that was charged on it, counted over all its credit notes: `round((before + amount) * line tax / line total) - tax before`. So several credit notes together never take back more or less GST than the invoice charged.                                                   |
| C4  | The title on the document is the setting `credit_note_title` of `platform.payment_terms`, default "Credit note". Australian businesses set "Adjustment note". The PDF names the seller with its tax number, the customer, the number and date of the invoice, the reason, and per line the amount, the tax and the total. |
| C5  | Seller details are today's; customer details are the copy on the invoice. The PDF is written once and kept.                                                                                                                                                                                                               |
| C6  | A void credit note is refused when money was already given back for it. A void invoice is refused while it has a credit note.                                                                                                                                                                                             |
| C7  | A refund is made on one payment, at most what is left of that payment and at most what the invoice has to give back. Without that room the CRM asks for a credit note first.                                                                                                                                              |
| C8  | A refund by hand records method, date and reference; the CRM moves no money. It can be undone when it was recorded by mistake.                                                                                                                                                                                            |
| C9  | A gateway that can refund implements `RefundsPayments` besides `PaymentGateway`; Stripe does. Without it the refund is made at the provider, as before.                                                                                                                                                                   |
| C10 | A refund without a credit note, made at the provider, does not make the customer owe again (V7 stays). The invoice shows it as "refunded without a credit note".                                                                                                                                                          |

## What the customer owes

Billing keeps `credited_total` and `refunded_total` on the invoice, beside
`amount_paid`, and works out:

```
owed              = 0 when the invoice is void, otherwise total - credited
overpaid          = max(0, received - owed)
without a credit  = max(0, refunded - overpaid)
balance           = owed - received + refunded - without a credit
```

A negative balance is money the customer has to get back. An invoice that is
credited in full gets the new status `credited`; while money is due back it
reads "Paid - refund due" or "Credited - refund due". A settled invoice also
closes its open payment pages.

## Database schema

| Table               | Change                                                                                                                                                                                                                      |
| ------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `invoices`          | `credited_total`, `refunded_total`, decimal(19, 4), default 0; existing refunds are filled in by the migration                                                                                                              |
| `credit_notes`      | number (unique), invoice, contact, owner and team (for own, team, all), status `issued` or `void`, reason, net, tax and total, issue date, title, `seller` and `customer` copies, PDF path, sent, issued by, voided and why |
| `credit_note_lines` | credit note, invoice line, a copy of its description and tax rate, net, tax, total                                                                                                                                          |
| `payment_refunds`   | `method`, `reference`, `idempotency_key`, `failure_reason`, `requested_by`; `gateway` and `external_id` may be empty for a refund by hand or one that is on its way                                                         |

## Request / data flow

- **Locks:** deal, quote, invoice, payment, and the number sequence last, as in
  DES-0009. Credit, payment and refund at the same moment wait for each other.
- **Online refund:** the row is saved first, which reserves the amount, then the
  gateway is asked outside the transaction with the key of the row. `RefundRefused`
  means that nothing was refunded, and the row fails with the reason. Any other
  failure means that nobody knows: the row stays "on its way" and the job
  `FinishRefund` asks again with the same key, 8 tries within a day. After that
  accounts is told to look at the provider first.
- **Webhook:** the refund carries the id of the row (`refund_id`), so the event of a
  refund that the CRM made finds its row, also when it comes before the answer or
  after the CRM gave up. Refunds made in the Stripe dashboard are found as before.
- **Module boundary:** Payments calls Billing (`RecordInvoiceRefunds`), never the other
  way round. Billing announces a credit note with the event `InvoiceCredited`.
- **Pages:** the credit note form, a list with filters and export, the credit notes and
  refunds on the invoice, and the credits on the page of the customer.

## Authorization & tenancy

- `billing.credit_note.issue` and `billing.credit_note.void`, for own, team or all:
  Admin and Accounts get all.
- `payments.refund.create`: Admin and Accounts.
- Who may view, export or send an invoice may do so with its credit notes.
- Issuing, voiding and refunding are sensitive actions for Claude
  ([DES-0014](DES-0014-claude-admin-mcp-server.md)), which asks before it does them.

## Sources

- Stripe: [create a refund](https://docs.stripe.com/api/refunds/create).
- The contents of an Australian adjustment note come from a secondary source; the
  pages of the ATO could not be opened. The accountant of the client has to confirm
  the document before it is used for real.

## Open questions

- Is the default title "Credit note" right for every country except Australia?
- Refunds at a real Stripe account are not tried yet, see
  [TASK-0161](../tasks/TASK-0161-real-stripe-and-mail.md).
- Credit on account, for a later invoice, is not built.
