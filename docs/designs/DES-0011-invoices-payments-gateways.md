---
id: DES-0011
title: Invoices, payments, receipts and the multi-gateway contract
type: design
status: approved
owner: software-architect
area: backend
created: 2026-12-11
updated: 2027-01-01
related:
    [
        TASK-0009,
        TASK-0016,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0004,
        DES-0007,
        DES-0008,
        DES-0009,
        DES-0010,
        ADR-0004,
        ADR-0007,
        ADR-0009,
    ]
amended_by:
    [
        TASK-0016,
        TASK-0086,
        TASK-0103,
        TASK-0104,
        TASK-0105,
        TASK-0106,
        TASK-0107,
        TASK-0109,
        TASK-0110,
        TASK-0111,
        TASK-0113,
        DES-0023,
        DES-0040,
    ]
superseded_by:
tags: [billing, invoices, payments, stripe, paypal, receipts, overdue]
---

# DES-0011: Invoices, payments, receipts and the multi-gateway contract

> **Amended 2027-01-01 by [DES-0040](DES-0040-card-reader-payments.md):**
> payments on a card reader are built (#47). A checkout can also be a payment on
> a reader, and a payment from a provider can be refunded but not undone.
>
> **Amended 2026-12-28 by [DES-0023](DES-0023-credit-notes-refunds.md):**
> credit notes and refunds from the CRM are built (V6, V7). A refund now counts
> in the balance once a credit note covers it.
>
> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (user decision 2026-12-14; details in
> [DES-0002, amendment 2026-12-14](DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)):**
> `billing.payment_terms` is now the Platform group `platform.payment_terms`
> (same fields, read through `Contracts\Settings`); Billing still copies it
> into the invoice snapshot at issue. `invoice_lines.tax_rate_id` becomes
> `tax_rate_key` string(64), not null, without a foreign key (tax rates are
> a keyed list in `platform.tax`; `database-engineer` to confirm). Accounts
> edit payment terms through the new Platform permission
> `platform.commerce_settings.update` (default `admin`, `accounts`);
> `billing.settings.update` stays for `billing.invoicing`.
>
> **Amended 2026-12-23 by [TASK-0086](../tasks/TASK-0086-quotes-billing-payments-schema.md)
> (tables built):** `invoice_lines.tax_rate_key` is confirmed as above.
> Managers also get `billing.invoice.update.team` by default: the default
> grants let them create and issue invoices, but not change the draft in
> between. A contact with an invoice cannot be deleted, also when it is paid or
> void; discarded drafts do not count.
>
> **Amended 2026-12-24 by [TASK-0103](../tasks/TASK-0103-invoice-generation.md)
> (invoices from won deals built):** `CreateInvoiceForDeal::automatically()`
> locks the deal and looks for the automatic invoice before it writes, instead
> of `insertOrIgnore`; the unique (`origin`, `origin_ref`) stays as the
> backstop. So money casts and the audit log work as for every other record.
> The Actions are called `SaveInvoiceDraft` and `DiscardInvoiceDraft`, and a
> discarded draft also gets a timeline entry (`billing.invoice_discarded`).
> `billing.invoice_review` goes to the users who may edit every invoice draft
> (accounts, admins, the owner), for each automatic invoice that waits as a
> draft, not only for one flagged `needs_review`; one written by hand alerts
> nobody. The comparison is with what the quote makes the deal worth
> (`AcceptedQuote::$dealValue`), because deal values can be without tax. The
> introduction and terms of the quote are not copied. A quote and an invoice
> share the line rules: `PriceDocument`, `SaveDocumentLines` and
> `ReadsDocumentLines` of Catalogue.
>
> **Amended 2026-12-25 by [TASK-0104](../tasks/TASK-0104-invoice-issue-tax-pdf.md)
> (issuing built):** `IssueInvoice` locks the deal before the invoice, so the
> deal cannot be deleted while its invoice is issued. `invoices.seller` also
> holds the terms text, bank details and invoice footer, and `customer` also
> the deal's fields that documents show, so a PDF made again prints what was
> issued. The PDF is made right after the transaction; when that fails or the
> file is lost, `StoreInvoicePdf` makes it the next time someone opens it.
> Nobody but a user can issue a draft with `needs_review`, and doing so clears
> it. What happens to an automatic invoice is decided by one listener on
> `InvoiceCreated` (`SettleAutomaticInvoice`): it issues it, or alerts accounts
> when it stays a draft, also when issuing failed. The public link shows the
> PDF until TASK-0109; the link of a void invoice says that it was cancelled.
> The PDF does not print a pay-online link yet, because there is no gateway.
> Quotes and invoices print their lines and totals with `DocumentFormatter` of
> Catalogue and the view `documents.partials.lines`.
>
> **Amended 2026-12-25 by [TASK-0105](../tasks/TASK-0105-invoice-send-status-void.md)
> (sending, viewing and voiding built):** an invoice whose customer cannot be
> reached is not marked `sent`; it stays `issued`, and the message says why. A
> paid invoice may be sent again. Sending an automatic invoice
> (`issue_and_send`) has its own listener on `InvoiceIssued`
> (`SendAutomaticInvoice`), so a retry cannot issue twice; when no email can go
> out, accounts gets `billing.invoice_review`. The shown status is
> `InvoiceStates` for one invoice and for a query; a void invoice with money on
> it reads "Void - payment received". The list filters days with
> `ListFilters::day()`, which compares calendar days and knows "in the next
> days". Invoices are in the quick search. Voiding asks for a reason of at most
> 255 characters; ending open checkouts follows with TASK-0107.
>
> **Amended 2026-12-25 by [TASK-0106](../tasks/TASK-0106-payment-recording.md)
> (payments by hand and receipts built):** Billing does not know the payments,
> so Payments adds up those that count and passes the sum to
> `RecordInvoicePayment` and `ReverseInvoicePayment`; `UpdateInvoiceBalance`
> turns it into balance and status. Every payment, also one from a gateway,
> goes through `Payments\Actions\ApplyPayment` after the invoice was locked and
> the payment stored. `invoices.paid_at` is the day of the payment that settled
> it. The receipt is a queued job, so a problem with the email never undoes a
> payment. Accounts, as for `billing.invoice_review`, are the users who may edit
> every invoice draft; who recorded the payment is not told that the invoice is
> paid. A payment that is undone writes `billing.payment_reversed` on the
> timeline.
>
> **Amended 2026-12-25 by [TASK-0110](../tasks/TASK-0110-invoices-payments-ui.md)
> (invoice and payment pages built):** Billing does not know the payments, so
> its new `Contracts\InvoicePanelRegistry` lets a module add a panel to the
> invoice page; Payments adds its payments there. The history on the page is
> `Timeline::about()`, the entries whose subject is the invoice. A void invoice
> has a balance of zero, until money arrives for it after all. Quotes and
> invoices are edited with the same components (`components/documents`,
> `useDocumentBuilder`).
>
> **Amended 2026-12-25 by [TASK-0107](../tasks/TASK-0107-payment-gateway-stripe.md)
> (Stripe built):**
>
> - **Contract:** `PaymentGateway` has no `normaliseWebhook()`, because only
>   the adapter's own webhook handler would call it; the handler gives a
>   `GatewayEvent` to `HandleGatewayEvent`. It gained `amountStep()`: Stripe
>   takes only multiples of 0.010 in currencies with three decimals and whole
>   amounts in ISK, UGX and MGA. A balance is payable up to the last whole step.
> - **Stripe:** two fields, the secret (or restricted) key and the signing
>   secret of the webhook; its own page needs no publishable key. Refunds are
>   read from `refund.created`, `refund.updated` and `refund.failed`, because
>   `charge.refunded` no longer holds the details. The session keeps Stripe's
>   own lifetime of 24 hours.
> - **Refund that fails later:** `payment_refunds.failed_at`; accounts is
>   alerted again and confirms again.
> - **Open checkouts** are also stopped when the invoice is paid. A checkout
>   whose invoice was voided or paid while the gateway answered is stopped at
>   once and the customer gets no address.
> - **Alert:** the type is `payments.refund_detected`, registered by Payments.
>
> **Amended 2026-12-25 by [TASK-0109](../tasks/TASK-0109-public-invoice-pay-page.md)
> (customer's invoice page built):**
>
> - `InvoicePaymentOptions::forCustomer()` also gives what was received and
>   refunded, because Billing does not know the payments.
> - **Money that takes days** (a direct debit): the checkout gets the status
>   `processing` (`GatewayEventType::PaymentPending`). Its amount is not
>   offered again online until it succeeds or fails.
> - When everything paid was given back, the page offers no online payment.
> - Staff who are signed in see the page but cannot pay on it.
> - The PDF is at `/p/{token}/invoice-pdf`, because `/p/{token}/pdf` belongs to
>   quotes. The return address calls `handleReturn()` (`ConfirmReturn`).
>
> **Amended 2026-12-25 by [TASK-0111](../tasks/TASK-0111-overdue-reminders.md)
> (overdue invoices built):** `MarkInvoiceOverdue` and `AlertInvoiceOverdue` are
> actions of Billing, and the rule steps call them. The deal's timeline also gets
> `billing.invoice_overdue`. The alert to accounts says when the customer has no
> email address, because no reminder goes out then. An invoice that was issued
> but never sent is reminded of like any other.
>
> **Amended 2026-12-25 by [TASK-0113](../tasks/TASK-0113-commerce-settings-pages.md)
> (settings pages built):** `billing.invoicing` and `payments.online` have pages
> in the admin group `commerce`. The page warns that `issue_and_send` sends
> invoices without a check, and says when an invoice stays a draft all the same.

## Context & goals

Second half of plan row #7 ([TASK-0009](../tasks/TASK-0009-design-invoices-payments-gateways.md);
SOW #43, #45, #46, #48, #49, A2, A4; gates plan rows 81-86, 116, 117).

Designs Billing (invoices, invoice trigger, tax invoice content, status
machine, sending, overdue handling, receipts) and Payments (the
`PaymentGateway` contract, online checkout, manual payments). Inputs fixed
by approved designs:

| Input                                                                          | From                                                                                     |
| ------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| Money rule, `Money`/`AsMoney`, `CalculateTotals`, numbering, PDF, public links | [DES-0009](DES-0009-money-tax-catalogue-quotes-numbering.md) ("What TASK-0009 consumes") |
| Accepted quote (`Queries\AcceptedQuoteForDeal`)                                | DES-0009                                                                                 |
| `PaymentGateway` contract shape, webhook pipeline, idempotency, Stripe adapter | [DES-0004](DES-0004-integration-adapters-webhooks.md)                                    |
| `JobCompleted` invoice trigger                                                 | [DES-0010](DES-0010-scheduling-bookings.md)                                              |
| Overdue rule, templates, `customer_messages`, notifications                    | [DES-0008](DES-0008-automation-notifications-templates-timed-jobs.md)                    |
| Deals, `DealWon`, `DealOwnerChanged`, `DealDeleted`, timeline                  | [DES-0007](DES-0007-crm-core-domain-schema.md) (as amended)                              |
| `billing.payment_terms` settings                                               | [DES-0002](DES-0002-platform-settings-admin-registries.md)                               |

Module edges (DES-0001): Billing depends on Platform, Automation,
Notifications, Contacts, Activities, Catalogue, Communications, Pipelines
(H, E), Quotes (H) and Scheduling (E only). Payments depends on Billing (H);
Billing never depends on Payments and shows pay options through the
`InvoicePaymentOptions` contract it owns. Integrations reaches Payments
only as G (adapters).

## Decisions

| #   | Decision                                                                                                                                                                                                                                                                                                                                                              | Why                                                                                                                                                                 |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| V1  | **Invoice trigger is a setting** `billing.invoicing.trigger`: `deal_won` (**default**), `job_completed` (only while Scheduling is enabled), or `manual`.                                                                                                                                                                                                              | REQ-0001 configurable default "deal won (alternative: job completed)"; client question still open, so the default is changeable without a release.                  |
| V2  | **What the trigger creates is a setting** `billing.invoicing.auto_mode`: `draft` (**default**), `issue`, `issue_and_send`.                                                                                                                                                                                                                                            | Client question "drafts for review or automatic?" is open; an issued tax invoice cannot be edited (only voided), so the safe default is a draft accounts can check. |
| V3  | **Exactly one automatic invoice per deal**: `invoices` has a unique (`origin`, `origin_ref`) key (`billing.trigger`, `deal:<id>`), inserted with `insertOrIgnore`; a second `JobCompleted` (another booking) or a re-delivered event creates nothing.                                                                                                                 | #43 "exactly one"; same idempotency pattern as tasks (DES-0007).                                                                                                    |
| V4  | **Invoice source**: the accepted quote's lines and snapshot settings (totals reproduce exactly). With no accepted quote, a single line "<deal title>" at the deal value with the default tax rate. If the deal's final value differs from the accepted quote total, or there is no quote, the invoice is **always a draft** flagged `needs_review`, whatever V2 says. | Never auto-send an invoice whose amount nobody confirmed.                                                                                                           |
| V5  | **Stored status is the document/payment state** (`draft`, `issued`, `sent`, `partially_paid`, `paid`, `void`); **"Viewed" and "Overdue" are facts** (`viewed_at`, `overdue_at`) and the displayed status is derived with a fixed precedence.                                                                                                                          | An invoice can be viewed, partly paid and overdue at the same time; columns keep each fact filterable and indexable.                                                |
| V6  | **Issued invoices are never edited or deleted.** Corrections in Phase 1: void (only while no payment is recorded) and issue a new invoice. **Credit notes and refunds are deferred to Phase 2 (#50).** Drafts can be edited and discarded (hard delete; they have no number).                                                                                         | Tax-invoice integrity and gap-free numbers; credit notes need their own numbering and accounting rules.                                                             |
| V7  | **Refunds in Phase 1**: done in the gateway's dashboard; a refund webhook is stored and alerts accounts (`billing.refund_detected`), but changes no balance. Manual payments recorded by mistake can be **reversed** (`ReversePayment`).                                                                                                                              | Keeps balances honest without designing credit notes now; mistakes in manual entry are fixable.                                                                     |
| V8  | **Billing guards deal deletion**: Pipelines gets a `DealDeletionGuard` contract (owned by Pipelines, implemented by Billing) that refuses to delete a deal with any non-draft invoice; on `DealDeleted` Billing discards the deal's draft invoices.                                                                                                                   | Tax invoices must keep their deal; same contract pattern as `ContactMergeParticipant` (DES-0001 D5).                                                                |
| V9  | **`PaymentGateway` is a capability contract with optional parts**: required `startCheckout`, `normaliseWebhook` and `handleReturn` (for providers that capture on return, such as PayPal); refunds are a separate interface `RefundsPayments` added in Phase 2.                                                                                                       | Stripe and PayPal fit without Billing or Payments changes; Phase 1 adapters need no refund code.                                                                    |
| V10 | **Payment idempotency at three levels**: webhook `(provider, event_id)` (DES-0004); payment `(gateway, external_id)` unique, `insertOrIgnore`; receipt `customer_messages.idempotency_key` = `billing.receipt:payment:<id>`.                                                                                                                                          | A duplicate webhook never records a second payment or sends a second receipt (A2).                                                                                  |
| V11 | **Partial online payments allowed by default** (`payments.online.allow_partial` = true), amount between the gateway minimum and the balance.                                                                                                                                                                                                                          | #46 "full or partial amount".                                                                                                                                       |
| V12 | **Discarded automatic drafts are tombstones**: status `discarded`, lines deleted, totals and balance zeroed, excluded from lists, totals and exports; the (`origin`, `origin_ref`) key stays, so the trigger never creates another automatic invoice for that deal. Manual drafts (no origin) are hard-deleted.                                                       | User decision 2026-12-11; keeps V3 true after a discard.                                                                                                            |
| V13 | **Voiding expires open checkouts**; a payment that still succeeds afterwards is recorded (money was received), the invoice stays void, and accounts are alerted to refund it manually. Refunds made at the gateway are recorded in `payment_refunds` without changing balances.                                                                                       | User decision 2026-12-11.                                                                                                                                           |

## Domain model

```mermaid
erDiagram
    DEAL ||--o{ INVOICE : "billed"
    QUOTE |o--o{ INVOICE : "source (optional)"
    CONTACT ||--o{ INVOICE : "billed to"
    INVOICE ||--o{ INVOICE_LINE : "has"
    INVOICE ||--o{ PAYMENT : "paid by"
    INVOICE ||--o{ PAYMENT_CHECKOUT : "online checkout"
    PAYMENT_CHECKOUT |o--o| PAYMENT : "results in"
    INVOICE ||--o{ PUBLIC_LINK : "view and pay (DES-0009)"
```

### Invoice status machine

```mermaid
stateDiagram-v2
    [*] --> Draft: trigger / CreateInvoice
    Draft --> Issued: IssueInvoice (number, dates, PDF)
    Draft --> Discarded: DiscardDraft (automatic draft, tombstone V12)
    Draft --> [*]: DiscardDraft (manual draft, deleted)
    Issued --> Sent: SendInvoice
    Issued --> PartiallyPaid: payment < balance
    Sent --> PartiallyPaid: payment < balance
    Issued --> Paid: balance reaches 0
    Sent --> Paid: balance reaches 0
    PartiallyPaid --> Paid: balance reaches 0
    PartiallyPaid --> Sent: payment reversed (was sent)
    Issued --> Void: VoidInvoice (no payments)
    Sent --> Void: VoidInvoice (no payments)
    Paid --> PartiallyPaid: payment reversed
    Paid --> [*]
    Void --> [*]
    Discarded --> [*]
```

Displayed status (lists, badges, merge field `invoice.status`), first match
wins:

| Display     | Condition                                                                                |
| ----------- | ---------------------------------------------------------------------------------------- |
| Discarded   | `status = discarded` (never shown in lists; visible only in the deal's audit history)    |
| Void        | `status = void` (with "payment received after void" when `amount_paid > 0`, V13)         |
| Paid        | `status = paid`                                                                          |
| Overdue     | `overdue_at` set and `balance_due > 0` (shown as "Overdue - partly paid" if partly paid) |
| Partly paid | `status = partially_paid`                                                                |
| Viewed      | `status = sent` and `viewed_at` set                                                      |
| Sent        | `status = sent`                                                                          |
| Issued      | `status = issued`                                                                        |
| Draft       | `status = draft`                                                                         |

## Database schema

> **2026-12-11 - database-engineer - schema reviewed:** confirmed the
> architect's draft (DES-0003/0005/0007/0009/0010 conventions; money per
> DES-0009 M1-M10; numbering per DES-0009). Non-behavioural corrections:
> added the `invoices` index (`issue_date`, `id`) for "invoiced in period"
> dashboard sums and exports; spelled out the `invoice_lines` keys; fixed
> the **lock order** for Billing and Payments (deal, quote, invoice, then
> checkout/payment rows, number sequence last), with the invoice row locked
> **before** a payment is inserted, because the FK check on that insert
> takes a shared lock on the invoice row and two concurrent payments would
> otherwise deadlock when both upgrade to the exclusive lock; added notes
> on `insertOrIgnore` on MySQL (it also hides non-duplicate errors and
> bypasses Eloquent), exact `amount_paid` recomputation in PHP, signed
> money columns, `balance_due` on drafts, dashboard and list queries, and
> key sizes. Behavioural points (discarded automatic drafts, detected
> refund records, payments arriving after a void) are open questions for
> the user, not applied. Migrations: plan rows 81-83.
>
> **2026-12-11 - software-architect - user decisions applied:** the user
> approved the recommended answers to the three review questions (now
> resolved): (1) discarding an **automatic** draft keeps the row as a
> tombstone with the new status `discarded` (lines deleted, totals and
> balance zeroed, hidden from lists and totals), so its (`origin`,
> `origin_ref`) key stays and V3 holds; **manual** drafts (no origin) are
> still hard-deleted; (2) new table `payment_refunds` records refunds
> detected at the gateway (balances unchanged, V7; the invoice shows
> "refunded outside the CRM"; Phase 2 credit notes reconcile against it);
> (3) `VoidInvoice` expires the invoice's open checkouts through the new
> `PaymentGateway::expireCheckout()`; a payment that still succeeds is
> recorded but leaves the invoice void and alerts accounts
> (`billing.overpayment`) for a manual refund. The added table follows
> the conventions above.

### Billing (module `billing`)

| Table           | Column                                                                    | Type                       | Null | Index / FK                                                                                                                                | Notes                                                                                                                                   |
| --------------- | ------------------------------------------------------------------------- | -------------------------- | ---- | ----------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------- |
| `invoices`      | `id`                                                                      | bigint unsigned increment  | no   | PK                                                                                                                                        |                                                                                                                                         |
| `invoices`      | `number`                                                                  | string(50)                 | yes  | unique                                                                                                                                    | Null while draft; assigned at issue (gap-free, `billing.invoice` sequence)                                                              |
| `invoices`      | `deal_id`                                                                 | foreignId -> `deals.id`    | no   | index (`deal_id`, `status`); FK `restrictOnDelete`                                                                                        |                                                                                                                                         |
| `invoices`      | `quote_id`                                                                | foreignId -> `quotes.id`   | yes  | index; FK `restrictOnDelete`                                                                                                              | Source quote (V4)                                                                                                                       |
| `invoices`      | `contact_id`                                                              | foreignId -> `contacts.id` | no   | index (`contact_id`, `id`); FK `restrictOnDelete`                                                                                         | Re-pointed on contact merge                                                                                                             |
| `invoices`      | `owner_id`                                                                | foreignId -> `users.id`    | yes  | index (`owner_id`, `status`, `created_at`, `id`); FK `restrictOnDelete`                                                                   | Copied from the deal; follows `DealOwnerChanged` while unpaid and not void                                                              |
| `invoices`      | `team_id`                                                                 | foreignId -> `teams.id`    | yes  | index (`team_id`, `status`, `created_at`, `id`); FK `restrictOnDelete`                                                                    |                                                                                                                                         |
| `invoices`      | `status`                                                                  | string(16)                 | no   | index (`status`, `due_date`, `id`)                                                                                                        | `InvoiceStatus` (V5): `draft`, `issued`, `sent`, `partially_paid`, `paid`, `void`, `discarded` (V12)                                    |
| `invoices`      | `origin`, `origin_ref`                                                    | string(100), string(191)   | yes  | unique (`origin`, `origin_ref`)                                                                                                           | V3; `origin_ref` `utf8mb4_bin`; null for manual invoices                                                                                |
| `invoices`      | `needs_review`                                                            | boolean                    | no   |                                                                                                                                           | `default(false)`; V4                                                                                                                    |
| `invoices`      | `currency`                                                                | char(3)                    | no   |                                                                                                                                           | Snapshot (DES-0009 M1)                                                                                                                  |
| `invoices`      | `prices_include_tax`                                                      | boolean                    | no   |                                                                                                                                           | Snapshot                                                                                                                                |
| `invoices`      | `tax_rounding`                                                            | string(12)                 | no   |                                                                                                                                           | Snapshot                                                                                                                                |
| `invoices`      | `discount_type`, `discount_value`                                         | string(10), decimal(19, 4) | yes  |                                                                                                                                           |                                                                                                                                         |
| `invoices`      | `subtotal`, `discount_total`, `net_total`, `tax_total`, `total`           | decimal(19, 4)             | no   |                                                                                                                                           | `default(0)`; calculator output                                                                                                         |
| `invoices`      | `amount_paid`                                                             | decimal(19, 4)             | no   |                                                                                                                                           | `default(0)`; sum of succeeded, non-reversed payments, maintained under the invoice lock                                                |
| `invoices`      | `balance_due`                                                             | decimal(19, 4)             | no   |                                                                                                                                           | `default(0)`; `total - amount_paid` (negative = overpaid)                                                                               |
| `invoices`      | `issue_date`, `due_date`                                                  | date                       | yes  | index (`issue_date`, `id`)                                                                                                                | Set at issue; `due_date = issue_date + billing.payment_terms.due_days`; the index serves "invoiced in period" sums and exports          |
| `invoices`      | `title`                                                                   | string(100)                | yes  |                                                                                                                                           | Snapshot of `billing.payment_terms.document_title` at issue ("Tax invoice")                                                             |
| `invoices`      | `seller`                                                                  | json                       | yes  |                                                                                                                                           | Snapshot at issue: legal/trading name, address, identifiers shown on documents, bank details, terms text                                |
| `invoices`      | `customer`                                                                | json                       | yes  |                                                                                                                                           | Snapshot at issue: name, email, phone, billing address                                                                                  |
| `invoices`      | `notes`                                                                   | text                       | yes  |                                                                                                                                           | Printed note                                                                                                                            |
| `invoices`      | `pdf_path`                                                                | string(255)                | yes  |                                                                                                                                           | Stored at issue (private disk)                                                                                                          |
| `invoices`      | `issued_at`, `sent_at`, `viewed_at`, `overdue_at`, `paid_at`, `voided_at` | datetime                   | yes  |                                                                                                                                           | Facts for V5; `overdue_at` set once by `billing.mark_overdue`                                                                           |
| `invoices`      | `void_reason`                                                             | string(255)                | yes  |                                                                                                                                           |                                                                                                                                         |
| `invoices`      | `issued_by`, `voided_by`, `created_by`                                    | foreignId -> `users.id`    | yes  | index each; FK `restrictOnDelete`                                                                                                         | Null for system                                                                                                                         |
| `invoices`      | timestamps                                                                |                            |      |                                                                                                                                           | No soft delete; drafts are hard-deleted with their lines (V6)                                                                           |
| `invoice_lines` | (same columns as `quote_lines`, DES-0009)                                 | -                          | -    | index (`invoice_id`, `position`); FK `invoice_id` `cascadeOnDelete`; `catalogue_item_id` and `tax_rate_id` indexed, FK `restrictOnDelete` | `invoice_id` replaces `quote_id`; `tax_rate_id` not nullable; snapshots as for quotes; the cascade only fires for discarded drafts (V6) |

### Payments (module `payments`)

| Table               | Column            | Type                                | Null | Index / FK                                            | Notes                                                                                   |
| ------------------- | ----------------- | ----------------------------------- | ---- | ----------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `payment_checkouts` | `id`              | bigint unsigned increment           | no   | PK                                                    | One hosted checkout attempt                                                             |
| `payment_checkouts` | `invoice_id`      | foreignId -> `invoices.id`          | no   | index (`invoice_id`, `status`); FK `restrictOnDelete` |                                                                                         |
| `payment_checkouts` | `gateway`         | string(50)                          | no   | unique (`gateway`, `external_id`)                     | Gateway key (`stripe`, `paypal`)                                                        |
| `payment_checkouts` | `external_id`     | string(191)                         | yes  |                                                       | Stripe Checkout Session id / PayPal order id; `utf8mb4_bin`; set after the gateway call |
| `payment_checkouts` | `amount`          | decimal(19, 4)                      | no   |                                                       | Requested amount (minor units)                                                          |
| `payment_checkouts` | `currency`        | char(3)                             | no   |                                                       |                                                                                         |
| `payment_checkouts` | `status`          | string(12)                          | no   |                                                       | `pending`, `open`, `completed`, `expired`, `failed`                                     |
| `payment_checkouts` | `expires_at`      | datetime                            | yes  |                                                       |                                                                                         |
| `payment_checkouts` | timestamps        |                                     |      |                                                       |                                                                                         |
| `payments`          | `id`              | bigint unsigned increment           | no   | PK                                                    |                                                                                         |
| `payments`          | `invoice_id`      | foreignId -> `invoices.id`          | no   | index (`invoice_id`, `status`); FK `restrictOnDelete` |                                                                                         |
| `payments`          | `checkout_id`     | foreignId -> `payment_checkouts.id` | yes  | index; FK `restrictOnDelete`                          | Online payments                                                                         |
| `payments`          | `method`          | string(20)                          | no   |                                                       | `PaymentMethod`: `online`, `bank_transfer`, `cash`, `card_terminal`, `cheque`, `other`  |
| `payments`          | `gateway`         | string(50)                          | yes  | unique (`gateway`, `external_id`)                     | Null for manual payments (several NULL pairs allowed)                                   |
| `payments`          | `external_id`     | string(191)                         | yes  |                                                       | Stripe PaymentIntent id / PayPal capture id; `utf8mb4_bin`                              |
| `payments`          | `amount`          | decimal(19, 4)                      | no   |                                                       | Positive, rounded to minor units                                                        |
| `payments`          | `currency`        | char(3)                             | no   |                                                       | Must equal the invoice currency                                                         |
| `payments`          | `status`          | string(12)                          | no   |                                                       | `succeeded`, `failed`, `reversed`                                                       |
| `payments`          | `paid_at`         | datetime                            | no   | index (`paid_at`, `id`)                               | Gateway time, or the entered date at 12:00 local for manual payments                    |
| `payments`          | `reference`       | string(255)                         | yes  |                                                       | Bank reference, receipt number                                                          |
| `payments`          | `note`            | string(1000)                        | yes  |                                                       |                                                                                         |
| `payments`          | `recorded_by`     | foreignId -> `users.id`             | yes  | index; FK `restrictOnDelete`                          | Null for gateway payments                                                               |
| `payments`          | `reversed_at`     | datetime                            | yes  |                                                       | V7, manual payments only                                                                |
| `payments`          | `reversed_by`     | foreignId -> `users.id`             | yes  | index; FK `restrictOnDelete`                          |                                                                                         |
| `payments`          | `reverse_reason`  | string(255)                         | yes  |                                                       |                                                                                         |
| `payments`          | timestamps        |                                     |      |                                                       | Never deleted                                                                           |
| `payment_refunds`   | `id`              | bigint unsigned increment           | no   | PK                                                    | Refund detected at the gateway (V7, V13)                                                |
| `payment_refunds`   | `payment_id`      | foreignId -> `payments.id`          | no   | index; FK `restrictOnDelete`                          | Matched by the event's `paymentExternalId`; unmatched refunds only alert and audit      |
| `payment_refunds`   | `gateway`         | string(50)                          | no   | unique (`gateway`, `external_id`)                     | Idempotency for re-delivered refund events                                              |
| `payment_refunds`   | `external_id`     | string(191)                         | no   |                                                       | Stripe refund id / PayPal refund id; `utf8mb4_bin`                                      |
| `payment_refunds`   | `amount`          | decimal(19, 4)                      | no   |                                                       | Positive, rounded to minor units                                                        |
| `payment_refunds`   | `currency`        | char(3)                             | no   |                                                       |                                                                                         |
| `payment_refunds`   | `detected_at`     | datetime                            | no   |                                                       | Event time                                                                              |
| `payment_refunds`   | `acknowledged_by` | foreignId -> `users.id`             | yes  | index; FK `restrictOnDelete`                          | Accounts user who reviewed it                                                           |
| `payment_refunds`   | `acknowledged_at` | datetime                            | yes  |                                                       |                                                                                         |
| `payment_refunds`   | timestamps        |                                     |      |                                                       | Never deleted; balances unchanged (Phase 2 credit notes reconcile against these rows)   |

**Morph aliases:** `billing.invoice`, `payments.payment`,
`payments.checkout`, `payments.refund`.

**Schema notes** (database-engineer review, for plan rows 81-86):

| Topic                       | Rule                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                      |
| --------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Lock order                  | Every Billing and Payments transaction takes row locks in this order: **deal -> quote -> invoice -> checkout/payment -> number sequence (last, DES-0009)**, and runs in `DB::transaction(..., attempts: 3)`. `CreateInvoiceForDeal` reads the deal with a locking read and stops if it is soft-deleted, so it cannot race `DeleteDeal` (which holds the deal row while asking `DealDeletionGuard`). `IssueInvoice`: invoice, then sequence.                                                                                                                                                                                                                                               |
| Invoice before payment      | InnoDB checks a new row's FK by taking a **shared lock on the parent row**. If `HandleGatewayEvent` inserted the payment first and then locked the invoice, two concurrent payments for the same invoice would both hold the shared lock and deadlock when both ask for the exclusive one. So `HandleGatewayEvent`, `RecordManualPayment` and `ReversePayment` lock the invoice row (`lockForUpdate`) **first**, then the checkout (by the unique (`gateway`, `external_id`) or its id), then insert or update the payment, then recompute.                                                                                                                                               |
| `insertOrIgnore`            | On MySQL it is `INSERT IGNORE`, which also turns non-duplicate errors (strict-mode truncation, some FK failures) into warnings and skips the row; SQLite's `INSERT OR IGNORE` ignores NOT NULL violations too. So the data is fully validated first, and the returned affected-row count decides: `1` = created, `0` = already exists (then the existing row is selected by the unique key). It is a query-builder insert: Eloquent casts, timestamps and the `RecordsAudit` trait do not run, so money values are serialised through `AsMoney`, `created_at`/`updated_at` are set explicitly, and the audit entry is written by the Action. Applies to invoices (V3) and payments (V10). |
| `amount_paid` recomputation | Under the invoice lock, `amount_paid` is the sum of the invoice's `succeeded` payments, loaded through (`invoice_id`, `status`) and summed in PHP with `Money` (exact on both engines; a handful of rows per invoice), never SQL `SUM()` (floats on SQLite, DES-0009). `balance_due = total - amount_paid`.                                                                                                                                                                                                                                                                                                                                                                               |
| `balance_due` on drafts     | Every write of `total` (draft line saves, issue) also sets `balance_due = total - amount_paid`, so the balance is right for drafts and filters on `balance_due > 0` need no special case.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| Signed money                | Money columns are signed (`balance_due` can be negative when overpaid); never `->unsigned()` (MySQL 8 deprecates `UNSIGNED` on `DECIMAL`). Validation keeps amounts positive where required.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| Lists and dashboard         | Lists: scope indexes (`owner_id`/`team_id`, `status`, `created_at`, `id`) and (`status`, `due_date`, `id`); "Overdue" = `status IN ('issued', 'sent', 'partially_paid') AND overdue_at IS NOT NULL` (status ranges, residual filter); "Viewed" = `status = 'sent' AND viewed_at IS NOT NULL`. Dashboard: outstanding = `SUM(balance_due)` over those statuses; invoiced in period = (`issue_date`, `id`) range, excluding `void`; received in period = `payments` (`paid_at`, `id`) range with `status = 'succeeded'`. SQL sums follow the DES-0009 aggregate rule (normalised and rounded; floats on SQLite).                                                                            |
| Overdue                     | No table scan: DES-0008 schedules one step per invoice anchored on `due_date`; each guard reads the invoice by primary key. `RecordInvoiceView` and `billing.mark_overdue` use conditional updates (`WHERE viewed_at IS NULL`, `WHERE overdue_at IS NULL`).                                                                                                                                                                                                                                                                                                                                                                                                                               |
| Checkouts                   | `payment_checkouts` is inserted (`pending`) and committed **before** the gateway call (no lock or transaction held during HTTP); `external_id` is set in a second short update. Several `(gateway, NULL)` pairs are allowed by the unique index on both engines.                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Key sizes                   | Widest keys: `invoices` (`origin`, `origin_ref`) 1,164 bytes, `payments`/`payment_checkouts` (`gateway`, `external_id`) 964, scope indexes 84; all below 3,072.                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |

## Application structure

### Billing Actions

| Action                                               | Rules and effects                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   |
| ---------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Trigger listener                                     | Listens to `DealWon` and `JobCompleted` (queued, `default`); acts only when the event matches `billing.invoicing.trigger`; calls `CreateInvoiceForDeal(deal, origin = billing.trigger)`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| `CreateInvoiceForDeal(deal, ?origin)`                | Source per V4; copies contact, owner, team; snapshots currency and tax settings from the quote (or current settings); `insertOrIgnore` on (`origin`, `origin_ref`) for automatic ones; then applies `auto_mode` (`issue`, `issue_and_send`) unless `needs_review`; timeline `billing.invoice_created`; `InvoiceCreated`; notification `billing.invoice_review` to `accounts` when it stays a draft                                                                                                                                                                                                                                                                                                  |
| `UpdateDraftInvoice`, `SaveInvoiceLines`             | Drafts only; same calculator and line rules as quotes (DES-0009); clears `needs_review` on save by a user                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| `DiscardDraftInvoice`                                | Drafts only; automatic drafts (origin set) become `discarded` tombstones: lines deleted, totals and `balance_due` set to 0, row kept (V12); manual drafts are hard-deleted with their lines; audited                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                |
| `IssueInvoice(invoice)`                              | Draft with at least one line and total > 0; inside one transaction: lock the invoice, snapshot `seller`/`customer`/`title`, set `issue_date` (today, install timezone) and `due_date`, take the number last (`NextNumber('billing.invoice')`), set `issued`; after commit render and store the PDF (view key `billing.invoice`); public link `billing.invoice_view` (no expiry); `InvoiceIssued` (starts the overdue rule, DES-0008)                                                                                                                                                                                                                                                                |
| `SendInvoice(invoice, message)`                      | Issued or later, not void; `SendCustomerMessage('invoice_sent', ...)` with the PDF and `invoice.pay_url` / `invoice.view_url`; first send sets `sent`; resend keeps the status; timeline; `InvoiceSent`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| `RecordInvoiceView(link)`                            | Public link handler; sets `viewed_at` once (conditional update) and dispatches `InvoiceViewed` with a timeline entry; later views only update link counters (DES-0009)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| `RecordInvoicePayment(invoice, payment)`             | Called by Payments; locking read of the invoice (`lockForUpdate`), recompute `amount_paid` from its succeeded payments, set `balance_due`, status `partially_paid` or `paid` (`paid_at`); overpayment (balance < 0) marks paid and alerts accounts; after commit: receipt (A2), `InvoicePaid` or `InvoicePaymentApplied`, notification `billing.invoice_paid` when fully paid, `CancelScheduledActions(invoice)` when paid Void invoice (late payment, V13): the payment is recorded and `amount_paid` updated, `balance_due` becomes `-amount_paid` (nothing is owed on a void invoice), the status stays `void`, no receipt is sent, and `billing.overpayment` alerts accounts to refund manually |
| `ReverseInvoicePayment(invoice, payment)`            | Called by Payments after `ReversePayment`; same lock and recompute; status back to `partially_paid`, `sent` or `issued`; reminders are not re-planned (the next due step still runs if it has not been cancelled; once paid they were cancelled, so an admin re-sends manually)                                                                                                                                                                                                                                                                                                                                                                                                                     |
| `VoidInvoice(invoice, reason)`                       | Issued or sent, `amount_paid = 0`; keeps its number; revokes the public link; marks the invoice's `open` checkouts `expired` and, after commit, calls `expireCheckout()` for each (queued on `integrations`, retried); `CancelScheduledActions(invoice)`; timeline; audit; `InvoiceVoided`                                                                                                                                                                                                                                                                                                                                                                                                          |
| `billing.mark_overdue` (automation action, DES-0008) | Guard: not void, `balance_due > 0`, `overdue_at` null; sets `overdue_at`; `InvoiceOverdue`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| `billing.alert_accounts_overdue` (automation action) | Notification `billing.invoice_overdue` to `accounts` (DES-0008)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     |

**Overdue detection** runs entirely on the DES-0008 engine: the
`billing.overdue_reminders` rule (trigger `billing.invoice_issued`, anchor
`invoice.due_on`) schedules `billing.mark_overdue` one day after the due
date and the customer reminder plus accounts alert at 3, 7 and 14 days
after it, at 09:00 local; the condition `billing.invoice_is_unpaid` and the
guards stop the sequence once paid or void; `InvoicePaid` and
`InvoiceVoided` also cancel pending steps.

### Tax invoice content (#44)

The `billing.invoice` document view (DES-0009 PDF rules; extension -> pack
-> core) prints: `title` (from `billing.payment_terms.document_title`, for
example "Tax invoice"), seller legal and trading name, address and the
business identifiers with `show_on_documents` (for example "ABN"), invoice
number, issue and due dates, customer details, the deal's custom fields
with `show_on_documents` (vehicle registration and similar), lines with
quantity, unit price, discount, tax name and amount, totals per tax rate,
net, tax and total, amount paid and balance due, payment terms text, bank
details, the pay-online link when a gateway is available, and the invoice
footer. All seller and customer values come from the issue-time snapshots,
so later settings changes never alter an issued invoice; jurisdiction
rules beyond this (for example extra buyer fields above a threshold) are
pack or extension view overrides.

### Payments: gateway contract (V9)

`App\Modules\Payments\Contracts\PaymentGateway` (adapters in Integrations,
tagged; DES-0004):

| Method                                                      | Purpose                                                                                                                                                                                                                                                                                       |
| ----------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `key()`, `label()`, `isAvailable()`                         | DES-0004 capability contract basics                                                                                                                                                                                                                                                           |
| `supportsPartial(): bool`, `minimumAmount(Currency): Money` | Checkout limits                                                                                                                                                                                                                                                                               |
| `startCheckout(CheckoutRequest): CheckoutSession`           | `CheckoutRequest`: checkout id, invoice number, amount (`Money`), currency, customer email, success and cancel URLs, idempotency key `checkout:<id>`. `CheckoutSession`: `externalId`, `redirectUrl`, `expiresAt`                                                                             |
| `normaliseWebhook(WebhookCall): list<GatewayEvent>`         | Maps a stored, verified provider event (DES-0004 pipeline) to zero or more `GatewayEvent`s                                                                                                                                                                                                    |
| `handleReturn(CheckoutReturn): ?GatewayEvent`               | For providers that complete the payment when the customer returns (PayPal capture); Stripe returns null                                                                                                                                                                                       |
| `expireCheckout(string $externalId): void`                  | Stops an open checkout (used by `VoidInvoice`). Stripe: `checkout.sessions.expire` (ignored if already completed or expired). PayPal: no API call; uncaptured orders lapse, and `handleReturn` refuses to capture when the checkout is `expired` or the invoice is void, so no money is taken |

`Data\GatewayEvent`: `gateway`, `eventId`, `type` (`payment_succeeded`,
`payment_failed`, `checkout_expired`, `refund_detected`),
`checkoutExternalId`, `paymentExternalId`, `refundExternalId` (refunds only), `amount` (minor-unit string),
`currency`, `occurredAt`. Phase 2 adds `RefundsPayments::refund(RefundRequest)`
as a separate interface (V7, V9).

| Adapter                | Checkout                                                                                                                                                                                   | Events used                                                                                                                                                     |
| ---------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Stripe (Phase 1)       | Checkout Session, `mode=payment`, one `price_data` line "Invoice <number>", `unit_amount` in the smallest unit, metadata `{checkout_id, invoice_id}`, `expires_at` 24 h, `Idempotency-Key` | `checkout.session.completed` (paid), `checkout.session.async_payment_succeeded` / `_failed`, `checkout.session.expired`, `charge.refunded` -> `refund_detected` |
| PayPal (A4, if needed) | Orders API `intent=CAPTURE`; approve URL; capture in `handleReturn`, with webhook `PAYMENT.CAPTURE.COMPLETED` as the backstop                                                              | `PAYMENT.CAPTURE.COMPLETED`, `PAYMENT.CAPTURE.DENIED`, `PAYMENT.CAPTURE.REFUNDED` -> `refund_detected`                                                          |

Three-digit currencies: Stripe requires amounts in these currencies to be
multiples of 10 in the smallest unit; the Stripe adapter's
`minimumAmount()` and amount validation enforce it (the customer sees "amount
must be a multiple of 0.010"). Amounts are converted with
`Money::toMinorString()`, never floats.

### Payments: flows

| Flow                  | Design                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |
| --------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Pay options           | Payments implements Billing's `InvoicePaymentOptions`: available gateways (enabled module, active connection), partial allowed, minimum and maximum (balance)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                          |
| Start checkout        | Public `POST /p/{token}/pay` (amount, gateway): validates against the options; creates `payment_checkouts` (`pending`), calls `startCheckout` in the request (DES-0004 I5: user waiting, 5 s timeout), stores `external_id`, `open`, redirects. Failure: page shows "payment could not start", nothing charged                                                                                                                                                                                                                                                                                                                                         |
| Return                | `GET /p/{token}?checkout=<id>`: calls `handleReturn` (PayPal); the page shows "processing" and polls (Inertia polling, 3 s, up to 60 s) until the payment is recorded                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| Webhook               | DES-0004 pipeline -> Integrations handler -> `normaliseWebhook` -> Payments `HandleGatewayEvent` (G edge)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| `HandleGatewayEvent`  | `payment_succeeded`: transaction with a locking read of the checkout; `insertOrIgnore` the payment on (`gateway`, `external_id`); if inserted, checkout `completed` and `RecordInvoicePayment` (Billing); `payment_failed`/`checkout_expired`: update the checkout, timeline entry; `refund_detected`: `insertOrIgnore` a `payment_refunds` row on (`gateway`, `external_id`); if inserted, alert accounts (`billing.refund_detected`) and audit; no balance change (V7); the invoice page (staff and public) shows "Refunded outside the CRM: <amount>" from these rows; accounts acknowledge it (`AcknowledgeRefund`, `payments.refund.acknowledge`) |
| Manual payment        | `RecordManualPayment(invoice, amount, method, date, reference, note, sendReceipt = true)`: `payments.payment.record` on the invoice; amount <= balance; issued or later, not void; then `RecordInvoicePayment`                                                                                                                                                                                                                                                                                                                                                                                                                                         |
| Reverse (manual only) | `ReversePayment(payment, reason)`: `payments.payment.reverse`; status `reversed`; `ReverseInvoicePayment`; audit; `PaymentReversed`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| Receipt (A2)          | Billing, after a recorded payment: `SendCustomerMessage('payment_receipt', contact, {invoice, payment}, key 'billing.receipt:payment:<id>')` with amount, date, invoice number and remaining balance (merge fields `payment.*`, `invoice.*`); email only in Phase 1; skipped for manual payments when `sendReceipt` is false                                                                                                                                                                                                                                                                                                                           |

### Settings, permissions, events, templates

| Item               | Definition                                                                                                                                                                                                                                                                                                                                                                                                          |
| ------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Settings           | `billing.payment_terms` (DES-0002); new `billing.invoicing`: `trigger` (`deal_won`), `auto_mode` (`draft`); new `payments.online`: `allow_partial` (true), `minimum_partial_amount` (null = gateway minimum)                                                                                                                                                                                                        |
| Permissions        | `billing.invoice.view.{own,team,all}`, `billing.invoice.create`, `billing.invoice.update.{s}` (drafts), `billing.invoice.issue.{s}`, `billing.invoice.send.{s}`, `billing.invoice.void.{s}`, `billing.invoice.export.{s}`, `billing.settings.update`; `payments.payment.record.{s}`, `payments.payment.reverse`, `payments.refund.acknowledge`, `payments.settings.update`; payments are visible with their invoice |
| Default grants     | `accounts`: all billing and payments `.all` (DES-0003); `admin`: all; `manager`: invoices `.team` view, create, issue, send, record payments; `agent`: invoices view `.own`; `field_technician`: none                                                                                                                                                                                                               |
| Events (Billing)   | `InvoiceCreated`, `InvoiceIssued`, `InvoiceSent`, `InvoiceViewed`, `InvoicePaymentApplied`, `InvoicePaid`, `InvoiceOverdue`, `InvoiceVoided`                                                                                                                                                                                                                                                                        |
| Events (Payments)  | `PaymentRecorded`, `PaymentFailed`, `PaymentReversed`                                                                                                                                                                                                                                                                                                                                                               |
| Listeners          | Billing: `DealWon`, `JobCompleted` (trigger), `DealOwnerChanged` (unpaid invoices follow), `ContactsMerged` (merge participant), `DealDeleted` (discard drafts, V8)                                                                                                                                                                                                                                                 |
| Contracts          | Billing owns `InvoicePaymentOptions`; Billing implements Pipelines' new `DealDeletionGuard` (V8)                                                                                                                                                                                                                                                                                                                    |
| Automation         | Triggers `billing.invoice_issued` (anchor `invoice.due_on`); condition `billing.invoice_is_unpaid`; actions `billing.mark_overdue`, `billing.alert_accounts_overdue` (DES-0008 rule `billing.overdue_reminders`)                                                                                                                                                                                                    |
| Templates          | `invoice_sent`, `payment_receipt`, `invoice_overdue` (DES-0006 pack list); merge fields `invoice.*` (number, total, balance due, due date, view URL, pay URL, status) and `payment.*` (amount, date, method, reference)                                                                                                                                                                                             |
| Notification types | `billing.invoice_paid`, `billing.invoice_overdue` (DES-0008); new `billing.invoice_review` (draft needs review; `accounts`; in-app, mail), `billing.refund_detected` (`accounts`; in-app, mail), `billing.overpayment` (`accounts`; in-app)                                                                                                                                                                         |
| Timeline           | `billing.invoice_created`, `billing.invoice_issued`, `billing.invoice_sent`, `billing.invoice_viewed`, `billing.payment_recorded`, `billing.invoice_paid`, `billing.invoice_voided` (context = deal)                                                                                                                                                                                                                |
| Lists and exports  | `billing.invoices` list (status display filter, due date, overdue, balance, contact, deal); CSV export of visible invoices; Phase 2 accounting sync (#51) consumes the events                                                                                                                                                                                                                                       |
| Pack               | `settings`: `billing.invoicing.trigger` = `deal_won` in the mobile-service pack (DES-0006); `auto_mode` stays `draft` until the client answers                                                                                                                                                                                                                                                                      |

## Request / data flow

```mermaid
sequenceDiagram
  participant P as Pipelines (MarkDealWon)
  participant B as Billing
  participant K as Customer
  participant Y as Payments
  participant S as Stripe
  participant I as Integrations (webhook pipeline)
  P-->>B: DealWon (after commit)
  B->>B: CreateInvoiceForDeal (insertOrIgnore origin), draft or issue/send
  B->>K: invoice_sent email (PDF, pay link)
  K->>Y: POST /p/{token}/pay (amount)
  Y->>S: create Checkout Session (Idempotency-Key)
  S-->>K: hosted payment page
  S->>I: checkout.session.completed (signed)
  I->>Y: GatewayEvent payment_succeeded
  Y->>Y: insertOrIgnore payment (gateway, external_id)
  Y->>B: RecordInvoicePayment (locked)
  B->>K: payment_receipt (idempotency key per payment)
```

## Authorization & tenancy

- Single-brand install, one currency (ADR-0004, DES-0009 M1).
- Module enabled AND permission AND record in scope (ADR-0009). Invoices
  are scoped by owner/team copied from the deal; `accounts` sees all.
- Public invoice and pay pages are reachable only through a valid public
  link (DES-0009); they show the invoice, the PDF and the pay options,
  never other records. Payment amounts are validated on the server.
- No card data touches the install: hosted checkout only (PCI scope stays
  with the gateway).
- Audit (DES-0003): invoices (draft edits, issue, send, void), payments
  (manual record, reverse), settings; gateway payments as business events
  with actor `stripe webhook` / `paypal webhook`.

## Performance & scale

- Webhook to recorded payment: one queued job; the invoice row lock is
  held for a few statements.
- Issue: the sequence lock is taken last and PDFs render after commit
  (DES-0009 numbering notes).
- Lists use the scope and `(status, due_date, id)` indexes; display status
  filters translate to column conditions.

## Knock-on changes to approved designs

| Design   | Change (for an amending note)                                                                                                                                                                  |
| -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| DES-0007 | Pipelines gains the `DealDeletionGuard` contract: `DeleteDeal` asks every registered guard before soft-deleting and refuses with the guard's message (Billing: "the deal has issued invoices") |
| DES-0008 | New notification types `billing.invoice_review`, `billing.refund_detected`, `billing.overpayment`                                                                                              |
| DES-0002 | New settings groups `billing.invoicing` and `payments.online`                                                                                                                                  |

## Open questions

Client questions answered here with a default (REQ-0001 open questions,
changeable later in settings without a release):

- **Invoice trigger** for the first client: default `deal_won` (V1).
- **Automatic issue or draft first**: default `draft` (V2); the client can
  switch to `issue` or `issue_and_send`.
- **PayPal (A4)**: the contract supports it (V9); the adapter is built only
  if the client asks (plan row 116).

Resolved 2026-12-11 (user decisions): discarded automatic drafts are
tombstones (V12); detected refunds are recorded in `payment_refunds`;
voiding expires open checkouts and late payments on void invoices are
recorded and alerted (V13).

Not blocking: credit notes and gateway refunds (#50) are Phase 2.
