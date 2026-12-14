---
id: TASK-0016
title: Build the settings service with brand, locale, tax and numbering settings
type: task
status: done
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [13]
depends_on: [TASK-0014, TASK-0015]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0004, ADR-0006]
tags: [m0, platform, settings, branding]
---

# TASK-0016: Build the settings service with brand, locale, tax and numbering settings

## Description

Implement the typed settings service from the TASK-0002 DES: read through one service, cached, invalidated on write, written only through audited Platform Actions.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #13. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #44, #64.

## Acceptance criteria

- [x] Typed settings exist for brand (name, logo, favicon, colours), locale, timezone, date/number formats, currency, tax rates with inclusive flag, business identifiers (labelled list), numbering patterns, payment terms and bank details.
    - Partly met: brand, business (identifiers), regional (locale, timezone, currency, date/time formats) and email are built. Tax (`catalogue.tax`), payment terms and bank details (`billing.payment_terms`) and numbering (`number_sequences` table) are not: see the 2026-12-14 activity entry.
    - Scope amended 2026-12-14 (software-architect, user decision): tax rates with the inclusive flag are the Platform group `platform.tax` and payment terms with bank details are `platform.payment_terms`, both built in this task; numbering patterns are not part of this task (they stay in the `number_sequences` table, built with plan rows 70 and 75 in M2). See [DES-0002, amendment 2026-12-14](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering).
    - Met 2026-12-14 against the amended scope: `platform.tax` and `platform.payment_terms` are built; numbering is M2.
- [x] Reads are cached; a write invalidates the cache so the next request sees the new value (feature test).
- [x] Every write goes through a Platform Action that writes an audit entry (TASK-0015).
- [x] No brand value is read from `config()` in new code; `APP_NAME` is only the fallback when no brand name is set (test).

## Implementation notes

- Files/areas: `app/Modules/Platform/` (settings classes, service, Actions), `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0015](TASK-0015-audit-log-writer.md).
- Validation limits match column lengths (ADR-0007 strict mode).
- Added 2026-12-14: build `Data\Settings\TaxSettings` (`platform.tax`), `Data\Settings\PaymentTermsSettings` (`platform.payment_terms`), `Enums\TaxRounding`, `Contracts\GuardsSettingsChanges` (called by `UpdateSettings` after validation, inside the locked transaction) and the permission `platform.commerce_settings.update` (default `admin`, `accounts`) exactly as in DES-0002's amendment of 2026-12-14. Rate percentages are strings normalised to four decimals, never floats.

## Checklist

- [x] Code implemented (all groups of the amended scope; numbering is M2)
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend; no frontend change)
- [x] Reviewed (link REV): [REV-0005](../reviews/REV-0005-task-0016-settings-service.md)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: all dependencies `done` (TASK-0015 done); moved to `todo`.
- 2026-12-14 - backend-developer - started; status `in-progress`.
- 2026-12-14 - backend-developer - built the settings service per DES-0002: `Contracts\SettingsGroup`, `Contracts\Settings` (scoped `Queries\SettingsReader`: one query, `rememberForever` key `platform:settings`, memo per request/job, defaults on a fresh install), `Actions\UpdateSettings` (lock, merge, validate with the group rules, save, audit `platform.setting.updated` with changed keys only, one transaction; after commit forget the cache and dispatch `Events\SettingsUpdated`), `Models\Setting` (morph alias `platform.setting`) with factory, groups `platform.brand`, `platform.business`, `platform.regional`, `platform.email`, `Data\Currency` (bundled ISO 4217 minor units, DES-0009 M2), `Enums\DateFormat`/`TimeFormat`, `Http\Middleware\ApplyBrandConfig` (prepended to `web`) and `Listeners\ApplyBrandConfigToQueuedJob` (DES-0002 S6). Not built, needs a decision: DES-0002 S2 puts `catalogue.tax` in Catalogue and `billing.payment_terms` (bank details) in Billing, modules that do not exist yet, and numbering patterns live in the `number_sequences` table (DES-0009, plan rows 70/75), a new migration; building them here would deviate from the approved design, so they are reported to the orchestrator. Also not built: the currency lock (DES-0009 M1, needs money tables) and `platform.documents`, `platform.modules` (TASK-0018). Results: new tests 78 passed (321 assertions) incl. `tests/Unit/Architecture`; `composer types:check` 2 errors, both in TASK-0017's `UpdateRolePermissions.php`; full `php artisan test --compact` 249/250, the one failure is `RecordAuditTest` "refuses a subject without a morph alias", caused by TASK-0017's `enforceMorphMap`; `composer ci:check` frontend checks pass, `pint --test` fails only on import order in `PlatformServiceProvider.php` from TASK-0017's in-flight edit (left for that agent). Status `in-review`.
- 2026-12-14 - software-architect - recorded the user's decision of 2026-12-14 (option (a): Platform owns tax, payment terms and numbering) as dated amending notes on DES-0001, DES-0002, DES-0003, DES-0006, DES-0009 and DES-0011; the full design is in [DES-0002, amendment 2026-12-14](../designs/DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering). Effect on this task: acceptance criterion 1 now needs the groups `platform.tax` (`prices_include_tax`, `rounding`, `tax_label`, keyed `rates` list with string percentages and an `archived` flag, `default_rate_key`; guard: keys never removed, percentages never changed, default rate active) and `platform.payment_terms` (`due_days`, `terms_text`, `bank_details`, `document_title`, `invoice_footer`; bank details stored unencrypted by decision, not secrets under S5), the `GuardsSettingsChanges` hook in `UpdateSettings`, and the permission `platform.commerce_settings.update`. Numbering patterns leave this task: they stay in the Platform `number_sequences` table, built in M2 with plan rows 70 and 75. The criterion text and implementation notes carry dated additions; the original text is unchanged. Status unchanged (`in-review`); whether the task returns to `in-progress` for the extra work is for the owner and `project-manager`.
- 2026-12-14 - backend-developer - resumed for the DES-0002 amendment of 2026-12-14 (`platform.tax`, `platform.payment_terms`, `GuardsSettingsChanges`, `platform.commerce_settings.update`) and the two further user decisions relayed by the orchestrator (lock `prices_include_tax` once money exists; email active Owners when bank details change); status `in-progress`.
- 2026-12-14 - backend-developer - built the amendment and P9/P10: `Data\Settings\TaxSettings` (`platform.tax`, percentages as strings normalised to four decimals with `BcMath\Number`, floats and integers rejected, helpers `activeRates()`, `rate()`, `defaultRate()`), `Enums\TaxRounding`, `Data\Settings\PaymentTermsSettings` (`platform.payment_terms`, bank details unencrypted, audited in full), `Contracts\GuardsSettingsChanges` called by `UpdateSettings` after validation inside the locked transaction (tax guard: rates never removed, percentages never changed, default rate exists and is active). P9: `Contracts\StoresMoneyValues`, singleton `Contracts\MoneyValueRegistry` (`register()`, `anyStored()`), guards on `RegionalSettings.currency` (once set) and `TaxSettings.prices_include_tax`, asked only when the field changes, with the DES message; no module registers yet (M1), tested with a fake store. P10: `SettingsUpdated` gains `actorId`/`auditLogId`; queued `Listeners\SendBankDetailsChangedAlert` (queue `notifications`, 3 tries, backoff 60/300, queued only when `bank_details` changed) sends mail-only `Notifications\BankDetailsChanged` to active Owners (warning log when none), values masked to `…` + last 4, user text Markdown-escaped. Permission `platform.commerce_settings.update` (admin, accounts) added to `PlatformServiceProvider::platformPermissions()`; TASK-0017's `SyncPermissionsTest` updated for the new Accounts grant. Not built here: `SettingsSection::confirmsPassword` and the admin `moneyValuesStored` prop, because no settings-section registry or admin shared-props hook exists yet (TASK-0021). Results: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `php artisan test --compact` 407 passed (1150 assertions); `composer ci:check` passed (vp check, tsc, pint, phpstan, pest). Status `in-review`.
- 2026-12-14 - qa-lead - reviewed in [REV-0005](../reviews/REV-0005-task-0016-settings-service.md): verdict GO WITH FOLLOW-UPS. Gate green: `php artisan test --compact` 407 passed / 1150 assertions, `composer types:check` 0 errors, `composer lint:check` passed, `composer ci:check` passed, `composer audit` clean, SQLite migrate/rollback/re-migrate passed. Major follow-ups, to fix with tests before TASK-0021 and TASK-0027 are reviewed: a cold settings read inside an open transaction caches uncommitted values, and a read racing a commit can cache superseded ones (finding 1, `SettingsReader.php:94`); the bank-details alert shows no change for an entry added or changed under a repeated label (finding 2, `SendBankDetailsChangedAlert.php:155-166`). Minor findings 3-8 for `project-manager` to place (finding 4 needs `software-architect`). Status left unchanged by request; ready to move to `done`.
- 2026-12-14 - backend-developer - fixed [REV-0005](../reviews/REV-0005-task-0016-settings-service.md) findings 1, 2, 3 and 6 (4, 5, 7 and 8 stay follow-ups). (1) `Queries\SettingsReader` writes the cache only after commit (`DB::afterCommit`) and tags it with a version token that `forget()` replaces, so a rolled-back read is never cached and payloads loaded before another process's commit are not served; new `Listeners\ForgetSettingsOnRollback` drops the memo on rollback (`Contracts\Settings::forgetMemoised()`); still one cache round trip (`many()`). (2) `bank_details.*.label` is `distinct:ignore_case`; the alert matches entries by case-insensitive label and occurrence, so repeated labels in older data cannot hide a change. (3) `RegionalSettings` refuses removing a set currency. (6) the architecture scan also catches `config()->x('app.name')` and `Config::x(...)`; `Notifications\FailedJobAlert` reads the brand through settings, falling back to `APP_NAME` when settings cannot be read. Tests added for each (rollback, commit, race between load and commit, stale version, duplicate labels, legacy duplicates, rename/remove lines, currency removal, failed-job alert brand and fallback); mutation checks confirmed the cache tests fail without the version bump and without the deferred write. Results: `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; `php artisan test --compact` 423 passed (1187 assertions); `composer ci:check` passed. Status stays `in-review`.
- 2026-12-14 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0005) after REV-0005 findings 1, 2, 3 and 6 were fixed; 423 tests pass. Numbering is M2 (plan rows 70/75); findings 4, 5, 7 and 8 are follow-ups.

## Outcome

- **Files (new):** `app/Modules/Platform/Contracts/SettingsGroup.php`, `Contracts/Settings.php`, `Contracts/GuardsSettingsChanges.php`, `Contracts/StoresMoneyValues.php`, `Contracts/MoneyValueRegistry.php`, `Contracts/Concerns/ReadsSettingsValues.php`, `Queries/SettingsReader.php`, `Actions/UpdateSettings.php`, `Events/SettingsUpdated.php`, `Models/Setting.php`, `Database/Factories/SettingFactory.php`, `Data/Currency.php`, `Data/Settings/BrandSettings.php`, `Data/Settings/BusinessSettings.php`, `Data/Settings/RegionalSettings.php`, `Data/Settings/EmailSettings.php`, `Data/Settings/TaxSettings.php`, `Data/Settings/PaymentTermsSettings.php`, `Enums/DateFormat.php`, `Enums/TimeFormat.php`, `Enums/TaxRounding.php`, `Http/Middleware/ApplyBrandConfig.php`, `Listeners/ApplyBrandConfigToQueuedJob.php`, `Listeners/SendBankDetailsChangedAlert.php`, `Listeners/ForgetSettingsOnRollback.php`, `Notifications/BankDetailsChanged.php`.
- **Files (changed):** `app/Modules/Platform/Providers/PlatformServiceProvider.php` (scoped `Settings` binding, `APP_NAME` fallback kept in `platform.fallback_app_name`, `ApplyBrandConfig` prepended to `web`, morph alias `platform.setting`, `MoneyValueRegistry` singleton, permission `platform.commerce_settings.update`); `tests/Feature/Modules/Platform/SyncPermissionsTest.php` (Accounts now holds the commerce permission by default).
- **Routes:** none (admin screens are TASK-0021).
- **Tests:** `tests/Feature/Modules/Platform/SettingsReaderTest.php`, `UpdateSettingsTest.php`, `ApplyBrandConfigTest.php`, `CurrencyTest.php`, `TaxSettingsTest.php`, `PaymentTermsSettingsTest.php`, `MoneyValueLocksTest.php`, `SendBankDetailsChangedAlertTest.php`, `FailedJobAlertTest.php`, `tests/Unit/Architecture/SettingsAccessTest.php`.
- **Open (other tasks):** numbering (M2, plan rows 70/75); `SettingsSection::confirmsPassword` and the `moneyValuesStored` page prop (TASK-0021, with the settings-section registry); the first `StoresMoneyValues` registration (Pipelines, M1); the alert's review and audit links point at `/admin/platform/settings/payment-terms` and `/admin/platform/audit-log/{id}` (constants on the listener), which TASK-0021 and TASK-0026 must serve or update.
