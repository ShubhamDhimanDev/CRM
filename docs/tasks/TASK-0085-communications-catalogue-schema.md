---
id: TASK-0085
title: Add the Communications and Catalogue modules with their tables
type: task
status: in-review
owner: database-engineer
priority: high
plan: PLAN-0001
plan_rows: [70]
depends_on: [TASK-0047]
created: 2026-12-23
updated: 2026-12-23
related: [REQ-0001, DES-0008, DES-0009, DES-0002]
tags: [m2, schema, communications, catalogue]
---

# TASK-0085: Add the Communications and Catalogue modules with their tables

## Description

Plan row #70. First half of the M2 tables: message templates and customer messages, catalogue items and price change runs, and Platform's number sequences and public links. See [DES-0008](../designs/DES-0008-automation-notifications-templates-timed-jobs.md), [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md) (as amended) and [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M2, plan row #70. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #38, #44, #53.

## Acceptance criteria

- [ ] Modules `communications` (core) and `catalogue` (optional) exist with the dependencies of the DES-0001 matrix, morph aliases, permissions and default role grants.
- [ ] Migrations create `message_templates`, `customer_messages`, `catalogue_items`, `catalogue_price_changes`, `number_sequences` and `public_links` with the columns, indexes and foreign keys of the designs.
- [ ] `catalogue_items.tax_rate_key` is confirmed as string(64), nullable, without index or foreign key (open question 3 of the DES-0002 amendment), and the answer is recorded there. There is no `tax_rates` table.
- [ ] Models with casts (`AsMoney`, encrypted link token), factories and enums exist; prices keep up to 4 decimals.
- [ ] Catalogue registers with `MoneyValueRegistry`, so currency and tax basis lock once an item exists.

## Implementation notes

- Files/areas: `app/Modules/Communications/`, `app/Modules/Catalogue/`, `app/Modules/Platform/Database/Migrations/`.
- Column order, collations and key sizes follow the schema notes of DES-0009.
- Depends on: [TASK-0047](TASK-0047-leads-activities-import-schema.md).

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
- 2026-12-23 - main session - built the core module `communications` and the optional module `catalogue` with their definitions and providers, and six tables: `message_templates`, `customer_messages`, `catalogue_items`, `catalogue_price_changes`, and Platform's `number_sequences` and `public_links`. Models, eight enums, factories with states, morph aliases, permissions with default grants. Catalogue registers its custom field record type and its money values. DES-0002, DES-0008 and DES-0009 amended. Three existing tests adapted to the new registrations. Checked with a throwaway test (modules and aliases, permissions per role, every factory state, a six-step rollback, SKU rules, price rounding, encrypted link token, money lock); deleted. Gate: 1593 tests, Larastan, Pint, `vp check` and `tsc` pass. MySQL not tried. Kept tests and QA postponed by the user; listed on TASK-0043.

## Outcome

Modules `app/Modules/Communications` (core) and `app/Modules/Catalogue` (optional, on by default); migrations `2026_12_23_130000` and `130100` (Platform), `130200` and `130300` (Catalogue), `130400` and `130500` (Communications); models `NumberSequence`, `PublicLink`, `CatalogueItem`, `CataloguePriceChange`, `MessageTemplate`, `CustomerMessage`; menu icons `mail` and `package`.

Notes for the next tasks:

- Communications declares only Platform and Contacts. Automation, Notifications and Activities are added when the code that uses them lands (TASK-0091, TASK-0092), as in M1.
- Setting `sku` on a `CatalogueItem` also sets `sku_normalized`; never write the second one directly in a query.
- The numbering service (TASK-0088) must move `next_number` with a query, not with a model save, or every document number writes an audit entry.
- `PublicLink::hashToken()` and `isActive()` are there for TASK-0090.
- Custom fields for catalogue items can be defined on the admin page now, and the mobile-service pack's item fields are created by the next `php artisan crm:upgrade`. Items themselves get their pages with TASK-0096.
- A contact with messages can still be deleted until TASK-0092 adds the guard; nothing writes messages before that.
