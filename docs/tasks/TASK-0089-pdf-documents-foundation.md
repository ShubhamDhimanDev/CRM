---
id: TASK-0089
title: Build the PDF foundation with the brand layout
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [76]
depends_on: [TASK-0016, TASK-0022]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0009]
tags: [m2, platform, pdf]
---

# TASK-0089: Build the PDF foundation with the brand layout

## Description

Plan row #76. Renders a document as a branded PDF. Installs the approved package `barryvdh/laravel-dompdf`. See [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (T9, PDF documents).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #76. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41, #44, #45.

## Acceptance criteria

- [x] Modules register a document with key and data builder in `DocumentRegistry`; `RenderDocument` returns the PDF.
- [x] The view is looked up in the order installed extension, active pack, core; the shared layout follows the same order.
- [x] The layout prints logo, brand colours, legal and trading name, address, the identifiers marked for documents and the footer; custom fields marked for documents can be printed.
- [x] Settings group `platform.documents` has paper size (A4 or Letter, default from the install's region) and footer text.
- [x] Accented and non-Latin text covered by the bundled font prints correctly; a document cannot load anything from outside; text entered by users is escaped.
- [x] A file is stored on the private disk under `documents/<module>/<year>/` and never has a public address.

## Implementation notes

- Files/areas: `app/Modules/Platform/Actions/RenderDocument.php`, `app/Modules/Platform/Contracts/`, `resources/views/`.
- The settings page is TASK-0113.
- Needs no M2 table, so it can start at once.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0022](TASK-0022-branding-delivery-frontend.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review or done).
- 2026-12-23 - main session - installed `barryvdh/laravel-dompdf` 3.1.2 (approved in PLAN-0001); built `DocumentRegistry`, `RenderDocument`, `StoreDocument`, `DocumentViews`, the settings group `platform.documents` and the shared layout. Design changes recorded in DES-0009. Checked with a throwaway test and by looking at sample PDFs (A4 and Letter, logo, accents, Greek and Cyrillic, 60 lines over three pages with the table head repeated, typed HTML printed as text, no request to a web address and no local file loaded, override order, stored path); deleted. A sample of 60 lines took 0.4 s. Gate: 1608 tests, Larastan, Pint, `vp check` and `tsc` pass. Kept tests and QA postponed by the user; listed on TASK-0043.
- 2026-12-23 - main session - `composer audit`, run after the install, reports 36 advisories in 9 packages that were already there (among them guzzlehttp/guzzle, league/commonmark and Symfony packages), none in the new ones. Not updated: needs the user's approval.
- 2026-12-23 - main session - the user approved the update: the 9 packages and `guzzlehttp/psr7`, which Guzzle requires, updated within their major versions (Guzzle 8.8.1, CommonMark 2.11.1, Symfony 8.2.2); `composer audit` reports nothing.

## Outcome

- `app/Modules/Platform/Actions/RenderDocument.php`, `app/Modules/Platform/Actions/StoreDocument.php`, `app/Modules/Platform/Contracts/DocumentRegistry.php`, `app/Modules/Platform/Contracts/DocumentBuilder.php`, `app/Modules/Platform/Queries/DocumentViews.php`, `app/Modules/Platform/Data/DocumentSeller.php`, `app/Modules/Platform/Data/Settings/DocumentSettings.php`, `config/dompdf.php`, `resources/views/documents/`.

Notes for the next tasks:

- No document is registered yet. TASK-0098 and TASK-0104 add a builder class, register it in `DocumentRegistry` and add the view `resources/views/documents/<module>/<document>.blade.php`, which starts with `@extends($layout)`.
- Render after the commit, not inside the transaction: `app(RenderDocument::class)->handle('billing.invoice', $invoice)`, then `StoreDocument` and keep the returned path on the record.
- An issued invoice passes `DocumentSeller::fromArray($invoice->seller)`; `DocumentSeller::toArray()` is what to store at issue. Bank details are not part of it.
- The layout has classes for the usual parts: `lines`, `totals`, `details`, `text` (keeps line breaks), `right`, `muted`. dompdf knows no flexbox or grid.
- Custom fields marked for documents: include `documents.partials.details` with `CustomFields::documentValues()`.
- A client extension overrides a view by loading its views under the namespace `ext`; a pack puts them in `views/documents/` in its folder.
- The server needs the PHP extension GD for the logo.
