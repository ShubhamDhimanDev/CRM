---
id: REV-0012
title: QA review - TASK-0021 Admin panel shell and settings sections UI
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-15
updated: 2026-12-15
related: [TASK-0021, PLAN-0001, REQ-0001, DES-0002, DES-0003, ADR-0009]
tags: [m0, admin, settings, ui, authorization]
---

# REV-0012: QA review - TASK-0021 Admin panel shell and settings sections UI

## Scope

[TASK-0021](../tasks/TASK-0021-admin-panel-shell-settings-ui.md), checked
against [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md)
("Admin panel", "Modules page", amendment 2026-12-14 P7-P10) and
[DES-0003](../designs/DES-0003-authorization-visibility-audit.md) (who
edits what). The change was uncommitted on `dev` (last commit `e463472`),
built in parallel with five other tasks.

- Platform: `Contracts/{SettingsSectionRegistry,NavigationRegistry}.php`,
  `Data/SettingsSection.php`, `Enums/AdminGroup.php`,
  `Http/Middleware/{ResolveSettingsSection,ShareAdminNavigation}.php`,
  `Http/Controllers/Admin/{AdminHome,SettingsSection,Module}Controller.php`,
  `Http/Requests/Admin/{UpdateSettingsSection,UpdateModuleState}Request.php`,
  `routes/web.php`, `Providers/PlatformServiceProvider.php` (sections)
- Frontend: `layouts/admin/layout.tsx`, `pages/platform/admin/**`,
  `components/admin/*`, `components/ui/{switch,textarea}.tsx`,
  `hooks/{use-navigation,use-admin-breadcrumbs}.ts`, `lib/form-errors.ts`,
  the sidebar, header and user menu
- Tests: `tests/Feature/Modules/Platform/Admin/*`,
  `SettingsSectionRegistryTest.php`

Behaviour was probed with a temporary Pest file in `tests/Feature/`
(deleted afterwards; `git status` showed no leftovers). The browser
walk-through used `php artisan serve` on port 8037 with a scratch SQLite
database, `LARAVEL_STORAGE_PATH` and an Owner user in the session
scratchpad. The shared dev database and `.env` were not touched, and the
server was stopped afterwards. `.ai/rules` does not exist.

## Checks run

| Check              | Command                                             | Result                                                                                                                  |
| ------------------ | --------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite) | `php artisan test --compact`                        | Passed: 972 tests, 3003 assertions                                                                                      |
| Static analysis    | `composer types:check`                              | Passed: 0 errors (Larastan level 7)                                                                                     |
| PHP formatting     | `composer lint:check`                               | Passed                                                                                                                  |
| Frontend           | `npm run check`; `npm run types:check` (PowerShell) | Passed: 197 files formatted, no lint warnings in 88 files; `tsc --noEmit` clean                                         |
| CI mirror          | `composer ci:check` (PowerShell)                    | Passed: vp check, tsc, Pint, PHPStan 0 errors, Pest 972 passed                                                          |
| Role matrix probe  | Accounts user, every section, GET and PUT           | Brand, business, regional, email: 403/403. Tax: 200/302. Payment terms: 200/302. Modules: 403. `/admin` goes to tax     |
| Field whitelist    | PUT brand with image paths and other groups' keys   | Only `display_name` saved; `favicon_path`, `pwa_icon_paths`, `icon_path`, `tax_label`, `currency`, `due_days` ignored   |
| Money locks (HTTP) | Probe: currency set, fake money store registered    | Currency change, currency removal and `prices_include_tax` change all refused; stored values unchanged                  |
| Partial saves      | Probe: tax and payment-terms PUTs with subsets      | `UpdateSettings` guard refused an unknown or archived default rate; extra nested keys refused; empty PUT audits nothing |
| Unverified user    | Probe                                               | Redirect to `/email/verify`                                                                                             |
| Browser            | Owner, light and dark, desktop (1024 px pane)       | See "Browser walk-through"                                                                                              |
| 360 px width       | -                                                   | **Not run**: the browser pane cannot be resized; the developer's activity log records a 360 px check                    |

`npm run check:fix` and `npm run check` were run after the review files
were written.

## Review notes

- **Authorisation:** every admin route is behind `auth` and `verified`.
  Settings routes resolve the section and answer 404 for an unknown
  section, a table-backed section or a disabled module, then 403 without
  the section permission, Owner included for the 404 (tested). Modules
  routes use `can:platform.module.update`. Accounts reach tax and payment
  terms only (probe). The 404-before-403 order lets a signed-in user learn
  which sections exist, which DES-0002 accepts.
- **Password confirmation:** `RequirePassword` runs for open and save of
  `platform.payment_terms`. The save test asserts nothing is stored or
  audited. In the browser the confirm page returned to the payment-terms
  page.
- **Whitelist:** the Form Request builds its rules only from the
  section's editable fields that were sent, and `validated()` passes on
  only those keys. Keys of other groups can never reach `UpdateSettings`,
  because it receives only the section's own group class. Locked money
  fields stay editable by design until money is stored, then the P9
  guards refuse them (probe).
- **Props:** a section page gets `section`, `values` (the group's own
  values, no secrets) and its declared extras, plus `adminNavigation` and
  the shared props. Nothing else leaked. The bank alert's
  `SendBankDetailsChangedAlert::REVIEW_PATH`
  (`/admin/platform/settings/payment-terms`) matches the route, which the
  menu test asserts.
- **Modules page:** a refused switch is disabled and the reason is shown and
  linked with `aria-describedby`. A raced refusal comes back as the
  `module` error on that row only.

## Browser walk-through

- `/admin` redirected the Owner to the brand page. The admin menu is
  grouped as General, Modules and Commerce, with `aria-current` on the
  active item. Breadcrumbs were correct.
- Payment terms opened the Fortify confirm page and then returned to the
  section after the password. An empty bank row gave per-field errors under
  label and value. A filled row saved with the "Payment terms settings
  saved." toast.
- Modules (dark): every real module is core, so all switches are disabled
  with "part of the core" reasons. Optional-module switching is covered
  only by the fixture tests.
- Tax page (dark): the locked-field copy and the rates grid render. At this
  width the key column is narrow ("exempt" fills it).
- The console showed no errors apart from brand image 403s (REV-0013
  finding 1), and the scratch log was empty.

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                       | Location                                                                                                                  | Owner              | Fix task         | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------- | ------------------ | ---------------- | ------ |
| 1   | Minor    | Server errors are shown visually but not linked to their controls on most fields. The tax rate rows (key, name, percent), bank detail rows (label, value) and most business and regional fields have no `aria-invalid` and no `aria-describedby` to the `FormField` error id, so screen readers do not announce the error on focus. Repeated row labels ("Key", "Label") also give no row context. Fix: pass `aria-describedby={describedBy(id)}` and `aria-invalid` on every control, as the brand, email and payment-terms top fields already do, and add the row number to the label or as `sr-only` text.                                                 | `resources/js/pages/platform/admin/settings/tax.tsx:201-247`; `payment-terms.tsx:178-198`; `business.tsx`; `regional.tsx` | frontend-developer | - (PM to assign) | open   |
| 2   | Minor    | A save after the password confirmation has expired loses the user's edits. `RequirePassword` redirects the PUT to the confirm page, and the intended URL is the section URL, so the user returns to the stored values. With a 3-hour timeout this is rare. Also, the admin menu `<Link prefetch>` to payment terms prefetches the redirect to the confirm page on hover and sets `url.intended` as a side effect. Fix: no prefetch on sections that set `confirmsPassword`, and either re-confirm before the form is shown again (for example check `password_confirmed_at` on the page and prompt) or keep the unsaved data client-side across the redirect. | `app/Modules/Platform/Http/Middleware/ResolveSettingsSection.php:54`; `resources/js/layouts/admin/layout.tsx:60`          | frontend-developer | - (PM to assign) | open   |
| 3   | Minor    | Test gaps: (a) Accounts opening and saving payment terms is only asserted through the menu; one HTTP test should cover the P7 grant on the page itself (the probe shows 200 and a saved change). (b) No HTTP test sends another group's keys or locked image paths besides `logo_path` (the probe shows they are ignored). (c) No HTTP test for a refused money-locked change on the regional and tax pages. The guard is tested in `MoneyValueLocksTest`, so one case would only prove the error reaches the field.                                                                                                                                          | `tests/Feature/Modules/Platform/Admin/SettingsSectionControllerTest.php`                                                  | tester             | - (PM to assign) | open   |
| 4   | Minor    | Carried from the task's "left for later": the starter "Repository" and "Documentation" links (to the vendor's GitHub and docs) are still in the sidebar and header of a branded install. They are brand-specific values, which the product model forbids in the core.                                                                                                                                                                                                                                                                                                                                                                                         | `resources/js/components/app-sidebar.tsx`; `resources/js/components/app-header.tsx`                                       | frontend-developer | - (PM to assign) | open   |

## Test quality

Good. The tests are Inertia visits that assert the component, the
`section` props, the menu built from the registry (order, groups,
hrefs), status codes per role and the stored values with the audit actor.
The disabled-module case uses the Ledger fixture and the Owner. Validation
tests assert the user-visible message, including the readable nested
attribute names and the guard error keyed on `rates.0.percent`. The
password tests cover open and save and assert nothing was stored. The
module tests cover listing with `blockedReason`, a successful switch with
the toast and audit row, both refusal kinds, validation and 404. Gaps:
finding 3.

## Acceptance criteria coverage (QA)

| Criterion                                                                                             | Code                                                                                                                                     | Test                                                                                      | Status                                                            |
| ----------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------- | ----------------------------------------------------------------- |
| Owner and Admin see an admin area whose sections come from the server registry; other roles get 403   | `SettingsSectionRegistry`, `NavigationRegistry::adminForUser()`, `ResolveSettingsSection`, `AdminHomeController`, `ShareAdminNavigation` | `SettingsSectionControllerTest`, `AdminHomeControllerTest`, `SettingsSectionRegistryTest` | Met                                                               |
| Each section edits its settings with Inertia forms, server validation errors per field, success toast | `SettingsSectionController`, `UpdateSettingsSectionRequest`, the six pages, `FormField`                                                  | `SettingsSectionControllerTest` (save per section, errors, guard error, toast); browser   | Met (a11y linking: finding 1)                                     |
| Modules section lists modules with switches; blocked switches disabled with an explanation            | `ModuleController`, `ModuleRow`, `Switch`                                                                                                | `ModuleControllerTest`; browser                                                           | Met                                                               |
| Usable at 360 px; `npm run check` and `npm run types:check` pass                                      | Responsive layout classes                                                                                                                | Checks run above                                                                          | Checks met; 360 px not re-verified by QA (pane cannot be resized) |

## Verdict

**GO WITH FOLLOW-UPS.** All criteria are met and the gate is green (972
tests, Larastan 0 errors, `composer ci:check` clean). There is no blocker
or major finding. Authorisation holds on every route, payment terms ask
for the password on open and save, and the field whitelist and money locks
held against crafted PUTs. Findings 1-4 are follow-ups for
`project-manager` to place. Finding 1 should be fixed before the M1
accessibility pass.

The task status was left unchanged (`in-review`), as the caller asked.

## Resolution log

- 2026-12-15 - Review written; findings 1-4 open.
