---
id: REV-0005
title: QA review - TASK-0016 Settings service with brand, locale, tax and payment terms
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-14
updated: 2026-12-14
related: [TASK-0016, PLAN-0001, DES-0002, DES-0003, DES-0009, REQ-0001]
tags: [m0, platform, settings, branding, tax, bank-details]
---

# REV-0005: QA review - TASK-0016 Settings service with brand, locale, tax and payment terms

## Scope

[TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md), checked
against [DES-0002](../designs/DES-0002-platform-settings-admin-registries.md)
(S1-S6, "Settings classes and service", "Phase 1 settings groups", the
amendment of 2026-12-14 with P1-P8, and "User decisions 2026-12-14" with P9
and P10), the [DES-0009](../designs/DES-0009-money-tax-catalogue-quotes-numbering.md)
notes and [DES-0003](../designs/DES-0003-authorization-visibility-audit.md)
(`platform.commerce_settings.update`). The change was uncommitted on `dev`
at review time.

- Contracts: `Settings`, `SettingsGroup`, `GuardsSettingsChanges`,
  `StoresMoneyValues`, `MoneyValueRegistry`, `Concerns/ReadsSettingsValues`
- `Queries/SettingsReader.php`, `Actions/UpdateSettings.php`,
  `Events/SettingsUpdated.php`, `Models/Setting.php`, `Data/Currency.php`
- `Data/Settings/{Brand,Business,Regional,Email,Tax,PaymentTerms}Settings.php`,
  `Enums/{DateFormat,TimeFormat,TaxRounding}.php`
- `Http/Middleware/ApplyBrandConfig.php`,
  `Listeners/{ApplyBrandConfigToQueuedJob,SendBankDetailsChangedAlert}.php`,
  `Notifications/BankDetailsChanged.php`, `Providers/PlatformServiceProvider.php`
- Tests: `tests/Feature/Modules/Platform/{SettingsReader,UpdateSettings,ApplyBrandConfig,Currency,TaxSettings,PaymentTermsSettings,MoneyValueLocks,SendBankDetailsChangedAlert}Test.php`,
  `tests/Unit/Architecture/SettingsAccessTest.php`

Known and accepted (not findings): numbering is M2 (P6);
`SettingsSection::confirmsPassword` and the `moneyValuesStored` prop go to
TASK-0021; the alert links point at pages TASK-0021 and TASK-0026 will
build. No UI or routes, so no browser walk-through. `.ai/rules` does not
exist. Behaviour was probed with a temporary Pest file (11 probes, shared
with REV-0006), deleted afterwards; `git status` showed no extra files.

## Checks run

| Check                      | Command                                                                                         | Result                                                                                                                                    |
| -------------------------- | ----------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)         | `php artisan test --compact`                                                                    | Passed: 407 tests, 1150 assertions (architecture tests included)                                                                          |
| Static analysis            | `composer types:check`                                                                          | Passed: 0 errors (Larastan level 7)                                                                                                       |
| PHP formatting             | `composer lint:check`                                                                           | Passed                                                                                                                                    |
| CI mirror                  | `composer ci:check` (PowerShell)                                                                | Passed: `vp check` (170 files formatted, no lint warnings in 64 files), `tsc --noEmit`, Pint, Larastan 0 errors, Pest 407 passed          |
| Dependencies               | `composer audit`                                                                                | No security vulnerability advisories                                                                                                      |
| Migrations (SQLite)        | `php artisan migrate:fresh`, `migrate:rollback --step=2`, `migrate`, `migrate:reset`, `migrate` | All passed (shared with REV-0006)                                                                                                         |
| Worker scope reset         | Read `QueueServiceProvider::registerWorker()`                                                   | The daemon worker calls `forgetScopedInstances()` before each job, so the scoped `SettingsReader` memo is per job                         |
| Cache in rolled-back work  | Probe: cold read inside a transaction that saves the brand, then rollback                       | **Fails**: the reader cached the uncommitted value; after rollback the DB has no row but every read returns "Never Committed" (finding 1) |
| Alert with repeated labels | Probe: add a second entry labelled `Account`                                                    | **Fails**: the mail is sent with no change lines (finding 2)                                                                              |
| Locks and guards           | Probes                                                                                          | Currency can be cleared to `null` once set (finding 3); a first tax save without `exempt` is refused (finding 4)                          |
| Percent normalisation      | Probe: `0`, `010`, `100`, `0.5`                                                                 | Stored `0.0000`, `10.0000`, `100.0000`, `0.5000`                                                                                          |
| Markdown escape            | `BankDetailsChanged::escape()` on ``\ ` * _ [ ] < >``                                           | All backslash-escaped                                                                                                                     |

`npm run check:fix` and `npm run check` were run after the review files
were written (see the task activity log).

## Review notes

- **Read path (S3, S4):** one query for all rows, `rememberForever` under
  `platform:settings`, scoped memo; defaults merged, unknown keys dropped,
  wrong types fall back to defaults; before the `settings` table exists the
  reader returns defaults and caches nothing (tested).
- **Write path:** `UpdateSettings` locks the row, merges, validates the whole
  payload, runs the guard inside the transaction, saves, audits only the
  changed keys, and after commit forgets the cache and dispatches
  `SettingsUpdated`. Rollback discards the after-commit callback (tested).
  Nested in a caller's transaction, Laravel waits for the outermost commit.
  `attempts: 3` retries deadlocks of concurrent first saves.
- **Workers:** the worker resets scoped instances per job and
  `ApplyBrandConfigToQueuedJob` applies `app.name`, `mail.from.name`,
  reply-to and locale on `JobProcessing` (tested with a real
  `queue:work --once`). The cache store is shared (`CACHE_STORE=database`
  in `.env.example`), so a forget in the web process reaches workers.
- **Tax guard and money locks:** rules 1-3 match P3/P4 (keys never removed,
  percent never changed, default exists and is active); percentages are
  strings normalised with `BcMath\Number`, floats and integers rejected.
  P9: both locks ask the registry only when the locked field changes
  (tested with a counting fake); the first currency can be set while money
  exists. Concurrency gap is the one P9 accepts.
- **Validation at the limits (strict MySQL):** limits match the target
  columns (`invoices.title` 100, `tax_name` 100, `tax_rate_key` 64,
  `settings.group` 100); Laravel's `max` counts characters like MySQL
  `varchar`. Boundary datasets cover N and N+1 for every limited field.
- **Bank-details alert (P10):** the queued job carries the group, changed
  keys and two ids only (tested by serialising the job); values come from
  the audit entry and are masked to the last 4 characters; labels and the
  actor are Markdown-escaped and Blade escapes HTML; Laravel's mail Markdown
  has no autolink extension. Recipients are active Owners only (deactivated
  Owner and Accounts excluded, tested); no Owner gives a warning log. The
  event is dispatched after commit, so a mail failure cannot roll back the
  save (tested with a failing transport on a real worker).
- **Brand values and config():** new module code reads no brand value from
  `config()`; `APP_NAME` is kept once as `platform.fallback_app_name`.
  The starter files `app/Http/Middleware/HandleInertiaRequests.php:40` and
  `resources/views/app.blade.php:42` still read `config('app.name')`; they
  show the brand only because the middleware overrides it. TASK-0021/0022
  replace them with the `brand` prop (DES-0002); not a defect of this task.
- **Audit and secrets:** settings hold no secrets (S5); `RecordAudit`
  still redacts secret-named keys in any group (tested with a fake
  `signing_secret` group); `bank_details`, `label` and `value` are tested
  to stay off the secret-name rule, as P10 requires.
- **Permission:** `platform.commerce_settings.update` is declared with
  default roles `admin` and `accounts`; `crm:permissions:sync` granted it
  to both (REV-0006).

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            | Location                                                                                                                                   | Owner                                      | Fix task             | Status |
| --- | -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------ | -------------------- | ------ |
| 1   | Major    | The settings cache can be filled with values that were never committed or were already replaced, and then serves them forever. (a) Probe: a cold read inside a transaction that saved the brand cached the uncommitted value; after rollback the table was empty but every read returned it. This hits console paths with no earlier read, such as `crm:install` and pack seeding (TASK-0027). (b) Race: a read that misses the cache and loads from the DB just before another process commits and forgets, then writes its old rows after the forget, keeps them until the next save. Fix: do not write the cache while `DB::transactionLevel() > 0` (memo only); key the cache by a version that is bumped after commit, or give it a TTL. Add a rollback test. | `app/Modules/Platform/Queries/SettingsReader.php:94`; `app/Modules/Platform/Actions/UpdateSettings.php:86-90`                              | backend-developer                          | - (PM to assign)     | open   |
| 2   | Major    | The bank-details alert hides changes behind a repeated label. `bankDetails()` keys entries by label and keeps the first value, so adding a second `Account` entry (or changing the second one) sends a mail with no change lines (probe). Invoices print every entry, so this is the exact change the alert exists to show (P10: "one line per entry"). Fix: compare the lists by position, or add `distinct:ignore_case` to `bank_details.*.label` (also makes printed details unambiguous); add a test.                                                                                                                                                                                                                                                          | `app/Modules/Platform/Listeners/SendBankDetailsChangedAlert.php:155-166`; `app/Modules/Platform/Data/Settings/PaymentTermsSettings.php:76` | backend-developer                          | - (PM to assign)     | open   |
| 3   | Minor    | Once set, the currency can be cleared to `null` while no money is stored (probe); `Currency::install()` then throws everywhere. DES-0002 says the currency is set at install. Refuse `null` when a currency was set before (guard or rule).                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                        | `app/Modules/Platform/Data/Settings/RegionalSettings.php:71`, `:86-97`                                                                     | backend-developer                          | - (PM to assign)     | open   |
| 4   | Minor    | The tax guard treats the code defaults as stored values, so the very first save must keep the default `exempt` rate: a first save with only `standard` is refused with "Archive the tax rate "No tax"" (probe). Either intended (then TASK-0027's installer and packs must always include `exempt`; state it in DES-0002) or skip rule 1 when no row exists yet.                                                                                                                                                                                                                                                                                                                                                                                                   | `app/Modules/Platform/Data/Settings/TaxSettings.php:103-108`; `UpdateSettings.php:52`                                                      | software-architect, then backend-developer | TASK-0027            | open   |
| 5   | Minor    | A value the rules accept but `fromArray()` cannot read is silently replaced by the default: `due_days` `" 30 "` passes `integer` and is saved as 14 (probe). Forms are trimmed by `TrimStrings`, so only code callers hit it. Make the readers accept what the rules accept (trim, `filter_var`), or cast after validation.                                                                                                                                                                                                                                                                                                                                                                                                                                        | `app/Modules/Platform/Contracts/Concerns/ReadsSettingsValues.php:25-28`                                                                    | backend-developer                          | - (PM to assign)     | open   |
| 6   | Minor    | The architecture scan for brand values in `config()` misses `config()->string('app.name')`, `config()->get(...)` and `Config::string(...)`. `Notifications/FailedJobAlert.php:41,46` (TASK-0039) reads `app.name` that way and is not caught; it shows the brand only because the worker applies it first. Widen the pattern and read the brand through `Settings` there.                                                                                                                                                                                                                                                                                                                                                                                          | `tests/Unit/Architecture/SettingsAccessTest.php:31`; `app/Modules/Platform/Notifications/FailedJobAlert.php:41`                            | tester, backend-developer                  | - (PM to assign)     | open   |
| 7   | Minor    | The alert sends to all Owners inside one queued job with a non-queued notification, so a failure on one recipient retries the job and re-sends to the Owners already mailed (up to 3 times). Queue the notification per recipient (its payload holds only masked lines) or send per Owner.                                                                                                                                                                                                                                                                                                                                                                                                                                                                         | `app/Modules/Platform/Listeners/SendBankDetailsChangedAlert.php:84`                                                                        | backend-developer                          | - (PM to assign)     | open   |
| 8   | Minor    | Test gaps: the lock tests assert the error but not that the row and the audit log stay unchanged; `changedBy()` branches (deleted user, missing audit entry) are untested; no test for findings 1 and 2. Helper functions and classes are declared globally in test files (`taxRate`, `saveTax`, `taxErrors`, `lockErrors`, `saveBankDetails`, `FakeMoneyStore`, `EmptyMoneyStore`, `TestingWebhookSettings`, `CaptureBrandConfigInJob`): same redeclare risk as REV-0001 finding 6 and REV-0004 finding 12.                                                                                                                                                                                                                                                       | `MoneyValueLocksTest.php:300-311`; `SendBankDetailsChangedAlertTest.php`; the files named                                                  | tester                                     | - (with REV-0001 #6) | open   |

## Test quality

Strong overall. Names state results; boundary datasets test N and N+1 for
every limited field; time is fixed with `travelTo`; expected values are
literals (`"10.0000"`, `'14/12/2026 12:30 (Australia/Sydney)'`). Real worker
runs prove the brand is applied per job and that a failing mail transport
keeps the save. The queued-job test serialises the job and searches it for
both old and new account values. The money-lock tests use a counting fake
to prove the registry is asked only when a locked field changes. Each test
catches a distinct defect. Gaps are listed in finding 8.

## Acceptance criteria coverage (QA)

| Criterion                                                                                                                                                      | Code                                                                                                                              | Test                                                                                                                                                    | Status                                                                                                 |
| -------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ |
| Typed settings: brand, locale, timezone, formats, currency, tax rates with inclusive flag, identifiers, payment terms, bank details (amended: numbering is M2) | `Data/Settings/*`, `Data/Currency`, `Enums/*`, `GuardsSettingsChanges`, `MoneyValueRegistry`, `platform.commerce_settings.update` | `SettingsReaderTest`, `UpdateSettingsTest`, `TaxSettingsTest`, `PaymentTermsSettingsTest`, `MoneyValueLocksTest`, `CurrencyTest`, `SyncPermissionsTest` | Met against the amended scope (findings 3 and 4 are edge cases)                                        |
| Reads are cached; a write invalidates the cache so the next request sees the new value                                                                         | `SettingsReader`, `UpdateSettings` after-commit `forget()`                                                                        | `SettingsReaderTest` (one query, cache hit), `UpdateSettingsTest` (next read, rollback), `ApplyBrandConfigTest` (next request, worker)                  | Met for the tested paths; finding 1 (uncommitted or superseded values can be cached) open as follow-up |
| Every write goes through a Platform Action that writes an audit entry                                                                                          | `UpdateSettings` + `RecordAudit`; arch test limits `Setting` to the reader, writer, factory and provider                          | `UpdateSettingsTest`, `TaxSettingsTest`, `PaymentTermsSettingsTest`, `SettingsAccessTest`                                                               | Met                                                                                                    |
| No brand value from `config()` in new code; `APP_NAME` only the fallback (test)                                                                                | `BrandSettings::name()`, `ApplyBrandConfig`, provider fallback key                                                                | `SettingsReaderTest`, `ApplyBrandConfigTest`, `SettingsAccessTest`                                                                                      | Met (scan has a gap, finding 6)                                                                        |

## Verdict

**GO WITH FOLLOW-UPS.** All four acceptance criteria are met for the
amended scope, the gate is green (407 tests, Larastan 0 errors,
`composer ci:check` passed) and the design decisions P1-P10 are built as
approved. Findings 1 and 2 are Major but cannot be triggered yet: no route
edits settings and no installer exists. Condition: findings 1 and 2 must
be fixed, with tests, before TASK-0021 (admin settings UI) and TASK-0027
(installer and pack seeding) are reviewed, because those tasks are the
first callers that expose them. Findings 3-8 are follow-ups for
`project-manager` to place; finding 4 needs a `software-architect` call
first.

## Resolution log

- 2026-12-14 - Review written; findings 1-8 open.
