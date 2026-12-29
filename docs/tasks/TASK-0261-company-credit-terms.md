---
id: TASK-0261
title: Give companies payment terms and a credit limit
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0260]
created: 2026-12-29
updated: 2026-12-29
related: [REQ-0001, DES-0026]
tags: [billing, companies, credit]
---

# TASK-0261: Give companies payment terms and a credit limit

## Description

Part of feature #23 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md):
invoices to companies, with their payment terms and credit limit. The design is
[DES-0026](../designs/DES-0026-company-accounts-assets-credit-terms.md).

## Acceptance criteria

- [x] An invoice for a contact of a company is addressed to the company, with its business number, vehicles and due date.
- [x] An issued invoice never changes when the company does.
- [x] The company and its deals show what it owes, what is overdue and what credit is left.
- [x] A company over its limit or on hold gives a warning; invoices can still be issued.
- [x] Only Admin and Accounts change the terms on a new install.

## Implementation notes

- Files/areas: `app/Modules/Billing/Queries/CompanyCredit.php`, `app/Modules/Billing/Queries/InvoiceCopies.php`, `resources/js/components/billing/company-credit-panel.tsx`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-29 - backend-developer - built; status `in-review`. The whole suite ran on MariaDB 10.11 (2,893 tests) and, before the new tests, on SQLite (2,853 tests); the few failures were in tests, and those pass since they were fixed.

## Outcome

Waiting for review. Tests: `CompanyInvoiceTest` and `CompanyTest`. The pages were looked at in a browser, 390 px and
1440 px wide, light and dark.
