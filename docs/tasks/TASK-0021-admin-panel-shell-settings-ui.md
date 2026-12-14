---
id: TASK-0021
title: Build the admin panel shell and settings sections UI
type: task
status: todo
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [19]
depends_on: [TASK-0016, TASK-0018]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0006, ADR-0009]
tags: [m0, admin, settings, ui]
---

# TASK-0021: Build the admin panel shell and settings sections UI

## Description

Build the admin panel layout and the Phase 1 settings sections from the settings-section registry: brand, locale and formats, currency and tax, business identifiers, numbering, payment terms and bank details, modules.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #19. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [ ] Owner and Admin see an admin area whose sections come from the server registry; other roles get 403 (feature test on the routes).
- [ ] Each section edits its settings with Inertia forms, server validation errors shown per field, and a success toast.
- [ ] The modules section lists modules with on/off switches; blocked switches (core or depended-on) are disabled with an explanation.
- [ ] Usable at 360 px width; `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/`, `resources/js/components/admin/`, `resources/js/layouts/`, routes in `app/Modules/Platform/routes/web.php`.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0018](TASK-0018-module-registry-navigation.md).
- Use Wayfinder route functions; reuse shadcn/ui components; read the `inertia-react-development` skill.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - software-architect - design input after the user's decision of 2026-12-14 ([DES-0002, amendment 2026-12-14](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)): the tax and payment-terms sections are Platform sections `platform.tax` and `platform.payment_terms` in the `commerce` admin group, permission `platform.commerce_settings.update`; the tax form edits a keyed list of rates (existing keys cannot be removed or change percentage, only be archived) and `platform.payment_terms` sets the new `SettingsSection::confirmsPassword` flag, which the generic settings controller must honour by redirecting to Fortify's `password.confirm`. The numbering section is table-backed (`number_sequences`) and is built in M2 with plan row 75, so it is not part of this M0 task; the description still lists "numbering", and `project-manager` should re-scope it.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0018 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
