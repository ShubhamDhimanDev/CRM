---
id: TASK-0230
title: Build credit notes for issued invoices
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-28
updated: 2026-12-28
related: [REQ-0001, DES-0011, DES-0023]
tags: [billing, payments]
---

# TASK-0230: Build credit notes for issued invoices

## Description

Part of feature #50 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):
take something off an issued invoice, with the right GST. The design is
[DES-0023](../designs/DES-0023-credit-notes-refunds.md).

## Acceptance criteria

- [x] A credit note is issued per invoice line, never for more than is left, and gets the next number.
- [x] The tax of all credit notes of a line adds up to the tax that the invoice charged.
- [x] The balance and the status of the invoice follow, also when it was paid already.
- [x] The customer gets the PDF by email and sees the credit on the page of the invoice.
- [x] A credit note is voided with a reason, unless money was given back for it.
- [x] Claude can do the same as the pages, and asks before it issues or voids one.
- [ ] An accountant confirmed the document for Australian GST.

## Implementation notes

- Files/areas: `app/Modules/Billing/`, `resources/js/pages/billing/credit-notes/`, `resources/views/documents/billing/credit_note.blade.php`.
- The title of the document is set under Admin, Payment terms. An Australian business sets "Adjustment note".

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-28 - backend-developer - built; status `in-review`. Tests on PHP 8.3 with main merged: 2,737 tests; SQLite 2,724 passed and 13 skipped, MariaDB 10.11 all passed.
- 2026-12-28 - backend-developer - combined with the technician, reports and lead scoring work: 2,853 tests pass on MariaDB 10.11; on SQLite one navigation test failed on the merge itself and passes since it was fixed, 13 skipped.

## Outcome

Waiting for review. Tests: `CreditNoteTest`, and issuing at the same moment in
`MoneyAtTheSameMomentTest`. The pages were looked at in a browser, 390 px and
1360 px wide, light and dark.
