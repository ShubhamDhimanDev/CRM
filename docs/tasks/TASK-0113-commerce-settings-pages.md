---
id: TASK-0113
title: Build the numbering, document, quote and invoice settings pages
type: task
status: in-review
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [122]
depends_on: [TASK-0088, TASK-0089, TASK-0097, TASK-0103, TASK-0107]
created: 2026-12-23
updated: 2026-12-25
related: [REQ-0001, DES-0002, DES-0009, DES-0011]
tags: [m2, settings, admin, ui]
---

# TASK-0113: Build the numbering, document, quote and invoice settings pages

## Description

Plan row #122. The settings of M2 have no page in the plan; [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering) left the place of the numbering page open.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #122. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #41, #44, #46.

## Acceptance criteria

- [x] Numbering: pattern with an example of the next number, reset period, and raising the next number; it says that numbers cannot go back.
- [x] Documents: paper size and footer, with a sample PDF.
- [x] Quotes: days of validity, introduction and terms. Invoices: when one is created and what happens then. Payments: part payment and its minimum.
- [x] Each page needs the permission from the designs and appears only while its module is on.
- [x] Choosing `issue and send` explains that invoices then leave without a check.

## Implementation notes

- Files/areas: `resources/js/pages/platform/admin/settings/`, pages of Quotes, Billing and Payments; sections through `SettingsSectionRegistry`.
- Depends on: [TASK-0088](TASK-0088-numbering-service.md), [TASK-0089](TASK-0089-pdf-documents-foundation.md), [TASK-0097](TASK-0097-quote-builder-backend.md), [TASK-0103](TASK-0103-invoice-generation.md), [TASK-0107](TASK-0107-payment-gateway-stripe.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-23 - main session - created for project-manager from PLAN-0001 when M2 was planned; status `backlog`.
- 2026-12-25 - main session - moved to `todo`: its dependencies are built (in review or done).
- 2026-12-25 - main session - built the five pages and the sample PDF. Checked with a throwaway test of ten cases, deleted after it passed, and by looking at the sample PDF. The menu lists in `SettingsSectionControllerTest` were updated, and the made-up section of `SettingsSectionRegistryTest` got another name, because `platform.documents` now exists. Not opened in a browser: the example that follows the typing, the question before raising a number and the focus after an error were not tried by hand. Gate: 1608 tests, Larastan, Pint, `vp check`, `tsc` and the production build pass. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

- Numbering (`/admin/platform/numbering`): `Http/Controllers/Admin/NumberingController`, `Queries/NumberSequences`, `resources/js/pages/platform/admin/numbering.tsx`. Raising a number asks first.
- Documents: `resources/js/pages/platform/admin/settings/documents.tsx`; the sample comes from `RenderDocument::sample()`.
- Quotes, invoices and online payments: sections registered by the three modules, with pages in `resources/js/pages/{quotes,billing,payments}/admin/settings/`.
- Permissions: documents `platform.settings.update`; numbering and quotes `platform.commerce_settings.update`; invoices `billing.settings.update`; online payments `payments.settings.update`.

The sample shows the saved settings, not what is being typed. Task types, lead channels and lead capture still have no settings page; no plan row names one.
