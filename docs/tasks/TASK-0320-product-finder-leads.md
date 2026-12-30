---
id: TASK-0320
title: Take in leads from a product finder on the website
type: task
status: in-review
owner: backend-developer
priority: medium
plan: none
depends_on: []
created: 2026-12-30
updated: 2026-12-30
related: [REQ-0001, DES-0032]
tags: [leads, forms, catalogue]
---

# TASK-0320: Take in leads from a product finder on the website

## Description

Feature #3 of [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). Design: [DES-0032](../designs/DES-0032-product-finder-leads.md).

## Acceptance criteria

- [x] Visitors find active products by the chosen details and by name, and choose several.
- [x] The deal shows the products and what the visitor looked for.
- [x] A website with its own finder can send products by SKU or name.
- [x] Cost prices, stock and items that are off never reach the website; sell prices only when switched on.
- [x] The form works without the catalogue.
- [ ] Tried on the client's own website (needs access to it).

## Implementation notes

- Files/areas: `app/Modules/Catalogue/Queries/ProductFinder.php`; in `app/Modules/Leads`: `Queries/FormFinder.php`, `Actions/RecordLeadProducts.php`; `resources/js/embed/lead-form.js`; tests in `tests/Feature/Modules/Leads/ProductFinderTest.php`.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-30 - main session - created and built. Tried in a browser on MariaDB, with the form on a page of another address: search, choosing, sending, the deal and the settings.

## Outcome

_Filled in when done or cancelled._
