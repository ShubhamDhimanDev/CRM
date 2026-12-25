---
id: TASK-0098
title: Send quotes with PDF and acceptance link
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [77]
depends_on: [TASK-0089, TASK-0090, TASK-0092, TASK-0097]
created: 2026-12-23
updated: 2026-12-24
related: [REQ-0001, DES-0009, DES-0008]
tags: [m2, quotes, pdf, email]
---

# TASK-0098: Send quotes with PDF and acceptance link

## Description

Plan row #77. The draft becomes a sent quote. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (`SendQuote`, `ResendQuote`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #77. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41.

## Acceptance criteria

- [x] `SendQuote` needs at least one line, sets the dates, stores the PDF, creates the public link and emails `quote_sent` with the PDF and the link.
- [x] A sent quote cannot be changed; sending a revision replaces the quote it came from and its link stops working.
- [x] Sending again uses the same PDF and link.
- [x] The deal moves to the stage with the purpose `quotes.quote_sent` (forward only); the timeline shows it; `QuoteSent` is published as an automation trigger.
- [x] When the PDF or email fails, the user learns it and can try again without a second quote or number.
- [x] The PDF can be downloaded only by users who may see the quote; it shows no cost prices.

## Implementation notes

- Files/areas: `app/Modules/Quotes/Actions/SendQuote.php`, `app/Modules/Quotes/views/documents/`.
- No PDF or email work inside the transaction that holds the locks.
- Depends on: [TASK-0089](TASK-0089-pdf-documents-foundation.md), [TASK-0090](TASK-0090-public-document-links.md), [TASK-0092](TASK-0092-customer-message-sending.md), [TASK-0097](TASK-0097-quote-builder-backend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - from TASK-0091: the template `quote_sent` and the fields `quote.*` exist; issue the public link with `Quote::LINK_PURPOSE` before the email is rendered.
- 2026-12-23 - main session - from TASK-0092: the optional message of the sender needs a place in the email (merge field or block); an email that fails later is only on the timeline, so the quote page must show the status of its message.
- 2026-12-23 - main session - unblocked: TASK-0097 built (`in-review`); moved to `todo`. From it: the public link purpose `quotes.view` needs a registered `PublicLinkHandler` before a link can be issued; the full handler is part of TASK-0101 and TASK-0102.
- 2026-12-24 - main session - built sending, sending again and the PDF, with a minimal page behind the customer's link (the PDF itself). Checked with a throwaway test of five cases, deleted after it passed, and one look at the PDF it made. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Not tried: a real mail server, MySQL, two people sending at the same moment. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- `app/Modules/Quotes/Actions/{SendQuote,ResendQuote,EmailQuote,SupersedeQuote}.php`, `Queries/QuotePdf.php`, `Documents/QuoteDocument.php` with `resources/views/documents/quotes/quote.blade.php`, `Http/{QuotePdfResponse,QuoteLinkHandler}.php`, `Http/Controllers/QuoteDeliveryController.php`, `Automation/QuoteSentTrigger.php`, `Events/{QuoteSent,QuoteSuperseded}.php`.
- Routes `quotes.send`, `quotes.resend` (POST, optional `message` up to 2,000 characters) and `quotes.pdf` (GET; a draft is made on the spot, any other quote is the stored file).
- Communications: `OutgoingMessage::$note`, `customer_messages.about_type`/`about_id` (new migration) and `Queries\LastMessageAbout`.
- The stage purpose `quotes.quote_sent` is registered, so admins can give it to a stage.

Notes for the next tasks:

- TASK-0099: the send dialog posts to `quotes.send` or `quotes.resend`; `can.send` and `can.resend` say which. Show the errors `quote`, `deal`, `lines` and `message`, and in the dialog that a contact without an email address gets no email. `quote.email` holds the state of the last email (`queued`, `sent`, `failed`, `skipped`) with its reason; it can turn to `failed` minutes later. Both routes go back to `quotes.show`, which has no page yet. Link the PDF with a plain link, not an Inertia visit.
- TASK-0101: `SupersedeQuote` also takes drafts, so it fits the deal's other quotes. Register the stage purpose `quotes.quote_accepted`.
- TASK-0102: replace what `QuoteLinkHandler::show()` returns; the PDF needs an address of its own under `/p/{token}` (`QuotePdfResponse::stored()`). The link stays open for 30 days after the quote expired.
- TASK-0105: `customer_messages.about_*` and `LastMessageAbout` work for invoices too.
