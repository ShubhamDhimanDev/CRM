---
id: DES-0035
title: Accounting sync with Xero
type: design
status: draft
owner: software-architect
area: cross-cutting
created: 2026-12-30
updated: 2026-12-30
related:
    [
        REQ-0001,
        DES-0001,
        DES-0004,
        DES-0011,
        DES-0014,
        DES-0023,
        TASK-0350,
        TASK-0351,
    ]
superseded_by:
tags: [accounting, xero, integrations, phase-2]
---

# DES-0035: Accounting sync with Xero

## Context & goals

Feature #51 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):
invoices, payments and contacts go to the accounting system through an adapter.
**User decision 2026-12-30:** the first system is Xero, built with simulated
answers until there is a Xero account. MYOB can follow as one more adapter.

Goals: every issued invoice is in the books once, with the right tax and total;
what changes in the CRM later is followed; what cannot be sent is seen by a person.

## Decisions

- **A1. One way.** The CRM sends; nothing comes back. A payment entered in Xero does not
  reach the CRM, so payments are recorded in the CRM.
- **A2. Own module.** `accounting` is optional and on by default, but sends nothing until a
  system is connected and the sync is switched on. It owns the contract
  `Contracts\AccountingSystem`; the adapter is `Integrations\Adapters\Xero`. DES-0004 had
  planned the contract in Billing, which must not know Payments.
- **A3. Compare, do not listen.** A job runs every five minutes and looks for invoices never
  sent, changed since the last look, or not finished. Lost events or a long outage therefore
  leave no gap. One run at a time (a lock), at most 25 seconds of new work, then it goes on by
  itself. An outage stops the run; `Retry-After` decides when it goes on.
- **A4. Nothing twice.** The link of a record is saved before it is created there. When an
  answer got lost, the next run looks for the record first and only then creates it, with the
  same `Idempotency-Key`. The adapter creates with PUT only: a POST with a number that exists
  would overwrite a bookkeeper's invoice. An invoice is recognised by its link back to the CRM.
- **A5. How money is spread.** Payments go on the invoice up to its total, then credit notes
  pay what is due, the oldest first, and refunds come out of what is left of the credit notes.
  When this changes, what no longer fits is taken back and made again.
- **A6. What needs a person.** An overpayment, and money given back without a credit note, have
  no place in the books: the rest is sent and the invoice shows "Needs a look".
- **A7. Totals agree or it stops.** Net and tax of each line come from the CRM. When the total
  there differs, the payments are held back and the invoice shows both amounts.
- **A8. Settings belong to one organisation.** When another one is connected, nothing is sent
  until the settings are saved for it. A first day keeps out invoices that are in the books
  already. A tax rate without a match stops the invoice instead of guessing.
- **A9. Customers** go only with an invoice. One who is in Xero already is used when a company
  has the same name, or a person the same name and email address; their details there are not
  changed. Others are created, and updated with the next invoice.

## Database schema

| Table                 | Column                                                             | Notes                                                                  |
| --------------------- | ------------------------------------------------------------------ | ---------------------------------------------------------------------- |
| `accounting_links`    | `system`, `organisation_id`, `type`, `record_id`, `credit_note_id` | Unique together: one counterpart per record                            |
|                       | `invoice_id`                                                       | Null for a customer                                                    |
|                       | `external_id`                                                      | Null while it is not known whether it was created                      |
|                       | `amount`, `is_own`, `fingerprint`, `refusals`                      | What it adds up to; ours or theirs; last details sent; part of the key |
| `accounting_invoices` | `invoice_id`                                                       | Unique: how the last look ended                                        |
|                       | `status`, `message`, `checked_at`, `synced_at`                     | waiting, synced, attention, failed                                     |

## Request / data flow

- `SendToAccounting` (queue `integrations`) → `SyncInvoices` → `SyncInvoice` per invoice.
- Settings section `accounting.sync` (Admin, Commerce): switch, first day, accounts, tax rates,
  problems, "Send now". The accounts are read from Xero after the page opened.
- A panel on the invoice page: status, link to Xero, "Try again".
- A refused invoice is tried again after a day, or when somebody asks. People with the
  permission get one notification per run.

### Xero

- The client's own Xero app (web app, OAuth 2.0), scopes `accounting.invoices`,
  `accounting.payments`, `accounting.contacts`, `accounting.settings.read`, `offline_access`.
- Access tokens last 30 minutes and are renewed under a lock; each renewal brings a new refresh
  token. The hourly check of the connection keeps the sign-in alive (60 days without use end it).
- Limits: 60 calls a minute, 5 at a time, and 1,000 a day on the free Starter tier. A new
  invoice with one payment takes about seven calls, so Starter covers over 100 a day.

## Authorization

`accounting.sync.manage` (Admin, Accounts) for the settings, "Send now" and the notification.
Connecting takes the permission for connections. The panel shows to whoever sees the invoice.

## Open questions

- To check with a real account (Demo Company): the rounding of a line sent without a unit
  price, the messages of refused records, whether 403 always means disconnected, and the
  permission names, which came from a third-party page.
- Follow-up: payments entered or matched in Xero could come back to the CRM.
- Xero can send its own invoice reminders. A client uses either those or the CRM's.
