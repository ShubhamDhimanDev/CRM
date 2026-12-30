---
id: TASK-0350
title: Send invoices, payments and credit notes to the books
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: [TASK-0230, TASK-0231]
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0035]
tags: [accounting, xero, phase-2]
---

# TASK-0350: Send invoices, payments and credit notes to the books

## Description

Feature #51 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md): the sync, its settings and the panel on the invoice. Design: [DES-0035](../designs/DES-0035-accounting-sync-xero.md).

## Acceptance criteria

- [x] An issued invoice goes once, with its customer, lines, tax and total.
- [x] Payments, credit notes and refunds follow; what is undone in the CRM is undone there.
- [x] A lost answer or an outage makes nothing twice and leaves no gap.
- [x] What is refused shows on the invoice and in the settings, and people are told once.
- [x] Nothing is sent until a person switched the sync on for the connected organisation.

## Implementation notes

- Files/areas: `app/Modules/Accounting`; `resources/js/pages/accounting`, `resources/js/components/accounting`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`vendor/bin/pest tests/Feature/Modules/Accounting`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built with simulated Xero answers. Xero is the user's choice (2026-12-30). Checked by tests on SQLite and MariaDB and in a browser with demo data, not with a real Xero account.

## Outcome

Admin, Commerce, Accounting sync, with the permission `accounting.sync.manage`.
