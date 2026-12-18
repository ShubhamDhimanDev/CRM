---
id: TASK-0021
title: Build the admin panel shell and settings sections UI
type: task
status: done
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [19]
depends_on: [TASK-0016, TASK-0018]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0006, ADR-0009]
tags: [m0, admin, settings, ui]
---

# TASK-0021: Build the admin panel shell and settings sections UI

## Description

Build the admin panel layout and the Phase 1 settings sections from the settings-section registry: brand, locale and formats, currency and tax, business identifiers, numbering, payment terms and bank details, modules.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #19. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #64.

## Acceptance criteria

- [x] Owner and Admin see an admin area whose sections come from the server registry; other roles get 403 (feature test on the routes).
- [x] Each section edits its settings with Inertia forms, server validation errors shown per field, and a success toast.
- [x] The modules section lists modules with on/off switches; blocked switches (core or depended-on) are disabled with an explanation.
- [x] Usable at 360 px width; `npm run check` and `npm run types:check` pass.

## Implementation notes

- Files/areas: `resources/js/pages/admin/`, `resources/js/components/admin/`, `resources/js/layouts/`, routes in `app/Modules/Platform/routes/web.php`.
- Depends on: [TASK-0016](TASK-0016-settings-service-brand-settings.md), [TASK-0018](TASK-0018-module-registry-navigation.md).
- Use Wayfinder route functions; reuse shadcn/ui components; read the `inertia-react-development` skill.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed (link REV): [REV-0012](../reviews/REV-0012-task-0021-admin-panel-settings-ui.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - software-architect - design input after the user's decision of 2026-12-14 ([DES-0002, amendment 2026-12-14](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)): the tax and payment-terms sections are Platform sections `platform.tax` and `platform.payment_terms` in the `commerce` admin group, permission `platform.commerce_settings.update`; the tax form edits a keyed list of rates (existing keys cannot be removed or change percentage, only be archived) and `platform.payment_terms` sets the new `SettingsSection::confirmsPassword` flag, which the generic settings controller must honour by redirecting to Fortify's `password.confirm`. The numbering section is table-backed (`number_sequences`) and is built in M2 with plan row 75, so it is not part of this M0 task; the description still lists "numbering", and `project-manager` should re-scope it.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0018 done); moved to `todo`.
- 2026-12-15 - frontend-developer - started; status `in-progress`.
- 2026-12-15 - frontend-developer - built the admin panel. Backend: `SettingsSection` data, `SettingsSectionRegistry` (singleton), `AdminGroup` enum, `NavigationRegistry::adminForUser()` (sections plus admin-area items; `hasAdmin` now also counts sections), routes `admin.index`, `admin.settings.edit|update` (`/admin/{module}/settings/{section}`), `platform.modules.index|update`; `ResolveSettingsSection` middleware (404 unknown section or disabled module, 403 without the section permission, Laravel `RequirePassword` when `confirmsPassword`), `ShareAdminNavigation` (`adminNavigation` prop), `UpdateSettingsSectionRequest` (group rules for the editable fields the request sends, readable nested attribute names), `SettingsSectionController` (saves through `UpdateSettings`, success toast or the section's `afterSave` toast), `ModuleController` (`SetModuleEnabled`, `ModuleRegistry::refusalFor` as `blockedReason`), `AdminHomeController`. Platform registers six sections (brand, business, regional, email, tax, payment terms with `confirmsPassword`) and the admin item `platform.modules`; numbering is not built (M2). Regional and tax pages get `moneyValuesStored`. Frontend: `AdminLayout` (pages named `*/admin/*`), seven pages under `resources/js/pages/platform/admin/`, admin components, `Switch` and `Textarea` primitives without new dependencies, `lib/icons.ts`, `useNavigation` (sidebar, header and user menu now use the server `navigation`), types in `types/platform.ts`, `global.d.ts`, `auth.ts`. Brand page uses TASK-0022's `BrandColourFields` and `BrandImageUploads`; brand saves flash `BrandTheme::contrastWarnings()` as a warning toast. Wayfinder regenerated.
- 2026-12-15 - frontend-developer - checks: `php artisan test --compact tests/Feature/Modules/Platform/Admin tests/Feature/Modules/Platform/SettingsSectionRegistryTest.php` 52 passed; `composer ci:check` passed (vp check, tsc, Pint, PHPStan 0 errors, Pest 972 passed). Browser (scratch SQLite DB and Owner user in the session scratchpad, `php artisan serve --port=8021`, not the shared dev DB): desktop and 360 px for brand, business, regional, tax, modules; per-field errors on tax and business, success toast on business, payment terms redirected to the password confirmation, no horizontal scroll at 360 px, no console errors. Status `in-review`.
- 2026-12-15 - qa-lead - reviewed in [REV-0012](../reviews/REV-0012-task-0021-admin-panel-settings-ui.md): verdict GO WITH FOLLOW-UPS. Full suite 972 passed, Larastan 0 errors, Pint, `npm run check`, `npm run types:check` and `composer ci:check` passed. The role matrix, password confirmation, field whitelist and money-lock probes held, and the browser walk-through (scratch DB) found no blocker. Four minor findings (form error a11y linking, edits lost after an expired confirmation, test gaps, starter footer links) for `project-manager`. Status left `in-review` as the caller asked.
- 2026-12-17 - frontend-developer - fixed REV-0012 findings 1, 2 and 4 (finding 3 left for `tester`). (1) Every admin settings control now spreads `controlProps(id, error)` (new in `lib/form-errors.ts`: `id`, `aria-describedby` to the help text and error, `aria-invalid`) on tax, payment terms, business, regional and the module switch; repeated row labels get sr-only row context through the new `FormField` `labelContext` prop ("Key (rate 1)", "Label (bank detail 1)", "Label (identifier 1)"), and list-level errors are linked to their section or fieldset. (2) `NavigationRegistry::adminForUser()` links now carry `confirmsPassword`, and the admin menu does not prefetch those links. Payment terms (any section with `confirmsPassword`) checks Fortify's `password.confirmation` status before saving; when the confirmation has expired, `ConfirmPasswordDialog` (`components/admin/confirm-password-dialog.tsx`, `hooks/use-password-confirmation.ts`, Inertia `useHttp` JSON calls to `password.confirm.store`) asks for the password in place and then saves, so edits are no longer lost; the server still enforces `RequirePassword`. New test: an expired confirmation renewed through the JSON endpoints lets the save through; menu assertions updated for `confirmsPassword`. (4) Removed the starter "Repository" and "Documentation" links from `app-sidebar.tsx` and `app-header.tsx`. Checks: admin and registry tests 54 passed; `php artisan test --compact` 1002 passed; `composer types:check` 0 errors; Pint on my PHP files passed; `npm run check` resources/js clean (89 files); `npm run types:check` clean; `npm run build` OK; `composer ci:check` passed vp check and tsc but stopped at Pint on `app/Modules/Platform/Actions/UpdateUserTeams.php` (TASK-0019's file, not changed here). Browser (scratch SQLite DB, `AUTH_PASSWORD_TIMEOUT=60`, port 8021, stopped afterwards): bank-row errors announce via `aria-invalid` and `aria-describedby`; after the confirmation expired, Save opened the dialog with the edit kept, a wrong password showed a linked error, the right password saved the change; hovering Payment terms made no request while Tax was prefetched; starter links gone. Status stays `in-review`.
- 2026-12-17 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0012) after the review's major findings were fixed; main session reran the gate: 1003 tests pass, `composer ci:check` passes. Remaining findings are follow-ups listed in REV-0012.

## Outcome

- **Routes:** `GET /admin` (`admin.index`, first page the user may open, else 403); `GET|PUT /admin/{module}/settings/{section}` (`admin.settings.edit|update`, generic, sections from `SettingsSectionRegistry`); `GET /admin/platform/modules`, `PUT /admin/platform/modules/{module}` (`platform.modules.index|update`, `can:platform.module.update`). All behind `auth`, `verified`, `ShareAdminNavigation`. `/admin/platform/settings/payment-terms` is the URL the bank-details alert links to.
- **Backend files:** `app/Modules/Platform/Enums/AdminGroup.php`, `Data/SettingsSection.php`, `Contracts/SettingsSectionRegistry.php`, `Contracts/NavigationRegistry.php` (admin menu), `Http/Middleware/ResolveSettingsSection.php`, `Http/Middleware/ShareAdminNavigation.php`, `Http/Requests/Admin/UpdateSettingsSectionRequest.php`, `Http/Requests/Admin/UpdateModuleStateRequest.php`, `Http/Controllers/Admin/{AdminHome,SettingsSection,Module}Controller.php`, `routes/web.php`, `Providers/PlatformServiceProvider.php` (sections, admin item, brand contrast toast).
- **Frontend files:** `resources/js/layouts/admin/layout.tsx`, `resources/js/pages/platform/admin/modules.tsx`, `resources/js/pages/platform/admin/settings/{brand,business,regional,email,tax,payment-terms}.tsx`, `resources/js/components/admin/*`, `resources/js/components/ui/{switch,textarea}.tsx`, `resources/js/hooks/{use-navigation,use-admin-breadcrumbs}.ts`, `resources/js/lib/{icons,form-errors}.ts`, `resources/js/types/platform.ts`; changed `app.tsx`, `nav-main.tsx`, `app-sidebar.tsx`, `app-header.tsx`, `user-menu-content.tsx`, `types/{global.d.ts,auth.ts,index.ts}`.
- **Tests:** `tests/Feature/Modules/Platform/Admin/{SettingsSectionController,ModuleController,AdminHomeController}Test.php`, `tests/Feature/Modules/Platform/SettingsSectionRegistryTest.php`, fixture `tests/Feature/Modules/Platform/Fixtures/Ledger/LedgerSettings.php`.
- **Left for later:** numbering section (M2, plan row 75, table-backed sections are supported through `SettingsSection::$route`); access, sales, communications, integrations and system admin pages register in their own tasks; the starter-kit footer links (Repository, Documentation) in the sidebar and header are still hard-coded.
