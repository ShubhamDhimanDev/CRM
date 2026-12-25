---
id: TASK-0104
title: Issue invoices with number and tax invoice PDF
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [81]
depends_on: [TASK-0088, TASK-0089, TASK-0090, TASK-0103]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0011, DES-0002]
tags: [m2, billing, pdf, tax]
---

# TASK-0104: Issue invoices with number and tax invoice PDF

## Description

Plan row #81. The draft becomes a numbered tax invoice. See [DES-0011](../designs/DES-0011-invoices-payments-gateways.md) (`IssueInvoice`, Tax invoice content, V6).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #81. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #44.

## Acceptance criteria

- [x] `IssueInvoice` needs a line and a total above 0, takes the number last, and sets issue and due date in the install's timezone.
- [x] Seller, customer, payment terms and bank details are copied at that moment; later changes of settings or contact never change an issued invoice.
- [x] An issued invoice can be neither edited nor deleted, and numbers have no gaps, also when issuing fails.
- [x] The PDF shows everything the design lists, including tax per rate, identifiers and document fields, and is stored.
- [x] A failed PDF can be made again from the stored values.
- [x] `InvoiceIssued` is published and is the automation trigger `billing.invoice_issued` with the due date.

## Implementation notes

- Files/areas: `app/Modules/Billing/Actions/IssueInvoice.php`, `app/Modules/Billing/views/documents/`.
- Depends on: [TASK-0088](TASK-0088-numbering-service.md), [TASK-0089](TASK-0089-pdf-documents-foundation.md), [TASK-0090](TASK-0090-public-document-links.md), [TASK-0103](TASK-0103-invoice-generation.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-24 - main session - unblocked: TASK-0088, TASK-0089, TASK-0090 and TASK-0103 built (all `in-review`); moved to `todo`. From TASK-0103: drafts with lines and totals, `InvoicePolicy`, `InvoiceTimeline` and `auto_mode`, which nothing reads yet.
- 2026-12-25 - main session - built issuing, the PDF, the link and the automation trigger; `auto_mode` now takes effect. Checked with a throwaway test of four cases, deleted after it passed, and by looking at finished PDFs. A second throwaway test showed that quotes still print and open for the customer after their printing code moved. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Billing/`: `Actions/{IssueInvoice,StoreInvoicePdf,AlertInvoiceToReview}.php`, `Queries/{InvoiceCopies,InvoicePdf}.php`, `Documents/InvoiceDocument.php`, `Events/InvoiceIssued.php`, `Automation/InvoiceIssuedTrigger.php`, `Listeners/SettleAutomaticInvoice.php`, `Http/{InvoicePdfResponse,InvoiceLinkHandler}.php`, routes `invoices.{issue,pdf}`. The view is `resources/views/documents/billing/invoice.blade.php`, where `DocumentViews` looks for it.
- Shared with quotes: Catalogue `DocumentFormatter`, `PrintableLine`, `DocumentTaxTotal::ofLines()`, the view `documents.partials.lines`; Platform `RespondWithPdf`.

Notes for the next tasks:

- TASK-0105: call `StoreInvoicePdf::handle()` before sending; it gives the path, also when the PDF failed at issue. `issue_and_send` issues now but sends nothing: add the sending to `SettleAutomaticInvoice`. `InvoiceLinkHandler::viewed()` is empty. `IssueInvoice` makes the link, so `invoice.view_url` works after issuing.
- TASK-0109: replace the PDF in `InvoiceLinkHandler::show()` by the page. The PDF needs the pay-online link once a gateway exists.
- TASK-0111: the trigger `billing.invoice_issued` has the anchor `invoice.due_on`, which is 00:00 of the due date.
