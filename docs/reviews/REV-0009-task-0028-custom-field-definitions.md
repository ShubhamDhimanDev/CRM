---
id: REV-0009
title: QA review - TASK-0028 Custom field definitions and typed value storage
type: review
kind: qa
status: open
verdict: GO WITH FOLLOW-UPS
owner: qa-lead
created: 2026-12-15
updated: 2026-12-22
related:
    [
        TASK-0028,
        PLAN-0001,
        ADR-0006,
        ADR-0007,
        DES-0002,
        DES-0003,
        DES-0005,
        REQ-0001,
    ]
tags: [m0, platform, custom-fields]
---

# REV-0009: QA review - TASK-0028 Custom field definitions and typed value storage

## Scope

[TASK-0028](../tasks/TASK-0028-custom-field-definitions-values.md), checked
against [DES-0005](../designs/DES-0005-custom-fields-tags-saved-views.md)
(C1-C6, "Database schema", "Value storage and query notes", "Custom field
service and rules", "Definitions cache", "Authorization & tenancy"),
[DES-0002](../designs/DES-0002-platform-settings-admin-registries.md)
(registries, regional settings) and [DES-0003](../designs/DES-0003-authorization-visibility-audit.md)
(A8 audit, A9 morph aliases). The change was uncommitted on `dev` (last
commit `e463472`) at review time, built in parallel with five other tasks.

- Platform: `Models/{CustomField,CustomFieldValue,CustomFieldMultiValue}.php`,
  `Database/Factories/CustomFieldFactory.php`,
  `Actions/{CreateCustomField,UpdateCustomField,ArchiveCustomField,RestoreCustomField,ReorderCustomFields,SaveCustomFieldValues}.php`,
  `Contracts/{CustomFields,CustomFieldType,CustomFieldTypeRegistry,RecordTypeRegistry}.php`,
  `Contracts/CustomFieldTypes/*.php`,
  `Contracts/Concerns/{HasCustomFields,CustomFieldValidationRules}.php`,
  `Data/{CustomFieldData,RecordType}.php`,
  `Enums/{CustomFieldStorage,FilterOperator}.php`,
  `Queries/CustomFieldDefinitions.php`,
  `Listeners/ForgetCustomFieldsOnRollback.php`,
  `Providers/PlatformServiceProvider.php` (`registerCustomFields()`,
  `bootCustomFields()`)
- Tests: the 10 feature files listed in the task's Outcome,
  `tests/Unit/Architecture/CustomFieldValuesAccessTest.php`, fixtures in
  `tests/Feature/Modules/Platform/Fixtures/CustomFields/`

No routes or pages (the admin UI is TASK-0030), so no browser walk-through.
`.ai/rules` does not exist. Behaviour was probed with a temporary Pest file
in `tests/Feature/Modules/Platform/`, deleted afterwards. The local
development database was not touched.

## Checks run

| Check                  | Command                                                                                                                            | Result                                                                                                                                                                                                                                              |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Tests (full suite)     | `php artisan test --compact`                                                                                                       | Passed: 972 tests, 3003 assertions                                                                                                                                                                                                                  |
| Tests (this task)      | `vendor/bin/pest` on the 10 feature files and the architecture test                                                                | Passed: 114 tests, 279 assertions                                                                                                                                                                                                                   |
| Static analysis        | `composer types:check`                                                                                                             | Passed: 0 errors (Larastan level 7)                                                                                                                                                                                                                 |
| PHP formatting         | `composer lint:check`                                                                                                              | Passed                                                                                                                                                                                                                                              |
| CI mirror              | `composer ci:check` (PowerShell)                                                                                                   | Passed: `vp check` (197 files formatted, no lint warnings in 88 files), `tsc --noEmit`, Pint, PHPStan 0 errors, Pest 972 passed (3003 assertions); run before these review files were written                                                       |
| Number edge cases      | Probe: `100000000000000`, `1e3`, `' 5'`, float `0.1 + 0.2`, `-99999999999999.999999`                                               | Over-limit, exponent and padded values refused (exact `BigNumber` comparison). The float was accepted and stored as `0.3` (finding 4). The limit value read back as `-100000000000000` on SQLite (REAL, documented as development-only in DES-0005) |
| Lowered decimals       | Probe: `decimals: 2`, store `7.99`, change to `decimals: 0`                                                                        | `customField()` returns `7`; formatting the stored `7.99` gives `8` (finding 1)                                                                                                                                                                     |
| Install timezone       | Probe: timezone Asia/Kolkata, 2026-12-15 20:00 UTC, `min: today`                                                                   | `2026-12-15` refused ("after or equal to 2026-12-16"), `2026-12-16` accepted (correct)                                                                                                                                                              |
| Definition injection   | Probe: unknown `config` key, `options` on text, extra option key, duplicate option values, bad key, entity `platform.custom_field` | All refused. The unknown config key message is "The config field must be an array." (finding 5)                                                                                                                                                     |
| Contradictory settings | Probe: number `min 10, max 1`; date `min 2027-01-01, max 2026-01-01`                                                               | Both saved; no value can satisfy them (finding 2)                                                                                                                                                                                                   |
| Multi-select shapes    | Probe: `[['red']]`, `['x' => 'red']`, `[1]`                                                                                        | All refused under `custom_fields.<key>` (correct)                                                                                                                                                                                                   |
| Key uniqueness race    | Probe: insert a second (`entity`, `key`) past validation                                                                           | `UniqueConstraintViolationException` (a 500, not a 422) (finding 3)                                                                                                                                                                                 |

## Findings

| #   | Severity | Finding                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                  | Location                                                                                                                       | Owner                                             | Fix task | Status |
| --- | -------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | ------------------------------------------------- | -------- | ------ |
| 1   | Minor    | **Lowering `config.decimals` truncates stored numbers on read.** `NumberType::fromStorage()` cuts the fraction with `substr()`, so a stored `7.99` reads as `7` after decimals change from 2 to 0, while `format()` rounds the same stored value to `8`. Forms, exports and the audit diff then disagree with documents. Fix: round half-up to the configured scale (for example `BigDecimal::toScale()`), or keep the stored scale and apply decimals only to new input. Add a test.                                                                                                                    | `app/Modules/Platform/Contracts/CustomFieldTypes/NumberType.php:367-383`                                                       | backend-developer                                 | -        | open   |
| 2   | Minor    | **Contradictory type settings are accepted.** Number `min` above `max`, and date `min` after `max` (absolute bounds), are saved, so the field can never hold a value and, if required, blocks every record save. Fix: `config.max` gets `gte:config.min` for numbers; compare absolute date bounds (relative bounds may stay unchecked). Add the two cases to the "validates the type settings" dataset.                                                                                                                                                                                                 | `NumberType.php:338-345`, `DateType.php:501-513`                                                                               | backend-developer                                 | -        | open   |
| 3   | Minor    | **Uniqueness races end in a 500.** The key check (`Rule::unique`) runs before the insert without a lock, so two concurrent creates of the same key make the second hit the unique (`entity`, `key`) index and throw `UniqueConstraintViolationException`. Data stays correct (the index holds), but the admin gets a server error instead of "The key has already been taken." The same applies to two concurrent saves adding the same multi-select option (`writeMulti`). Fix: catch `UniqueConstraintViolationException` and rethrow as the matching `ValidationException`.                           | `app/Modules/Platform/Actions/CreateCustomField.php:225-234`, `app/Modules/Platform/Actions/SaveCustomFieldValues.php:215-231` | backend-developer                                 | -        | open   |
| 4   | Minor    | **Float input is converted with PHP's 14-digit precision.** DES-0005 says numbers travel as strings, never floats, but `NumberType::toStorage()` and the `decimal` rule accept a PHP float, so `(string)` conversion applies: `0.1 + 0.2` is accepted and stored as `0.3`, and a float with more than 14 significant digits is refused with a misleading "must have 0-6 decimal places". JSON bodies (Inertia `useForm` with a numeric state) send floats. Fix: refuse non-string, non-int values in `valueRules()`, and make TASK-0030 send strings.                                                    | `app/Modules/Platform/Contracts/CustomFieldTypes/NumberType.php:347-365`                                                       | backend-developer, frontend-developer (TASK-0030) | -        | open   |
| 5   | Minor    | **Unclear message for an unknown setting.** A `config` key the type does not declare fails `array:<settings>` with "The config field must be an array.", which an admin cannot act on. Fix: a custom message naming the allowed settings (needed for TASK-0030's form).                                                                                                                                                                                                                                                                                                                                  | `app/Modules/Platform/Contracts/Concerns/CustomFieldValidationRules.php:430`                                                   | backend-developer                                 | -        | open   |
| 6   | Minor    | **Auditing deviates from DES-0005, and nothing guards it.** DES-0005 "Authorization & tenancy" says definition changes are audited "via `RecordsAudit`" (the model trait); the Actions write `platform.custom_field.created/.updated/.archived/.restored/.reordered` themselves. The deviation is the better design (named events, one entry per reorder, no entry for `updated_by`), but a direct `CustomField::save()` elsewhere would now go unaudited. Fix: amend DES-0005 to match, and add an architecture test that only the Platform custom-field Actions (and the factory) write `CustomField`. | `docs/designs/DES-0005-custom-fields-tags-saved-views.md:392`; `tests/Unit/Architecture/`                                      | software-architect, tester                        | -        | open   |
| 7   | Minor    | **A record type whose alias differs from its model's morph alias is accepted.** `RecordTypeRegistry::assertValid()` checks the alias form and the trait, not that `$model`'s `getMorphClass()` equals the alias. Values are keyed by `getMorphClass()` and definitions by the registered alias, so a mismatch makes every field silently unreachable. Fix: check it where the morph map is known (first use, or an architecture/feature test over all registered record types).                                                                                                                          | `app/Modules/Platform/Contracts/RecordTypeRegistry.php:93-116`                                                                 | backend-developer                                 | -        | fixed  |

Checked and correct:

- **Validation per type:** text (string, `max_length` capped at 255,
  trimmed), number (`numeric`, `decimal:0,<n>`, `min`/`max` compared
  exactly with `BigNumber`, canonical string storage, `decimal:6` cast on
  read, no floats from the database), date (`date_format:Y-m-d`, absolute and
  relative bounds, relative bounds resolved in the install timezone, stored
  as a `Y-m-d` string without the Eloquent date cast), select and
  multi-select (active options only; a record's current values stay valid
  after their option is archived; `list`, `max_selections`, unique values
  stored in option order), boolean (`false` is a value). Errors are keyed
  `custom_fields.<key>`, all fields reported at once, unknown keys refused,
  archived-field keys ignored, required checked against the value after the
  save.
- **Definitions:** key unique per entity (case-sensitive slug, so
  case variants cannot exist), entity limited to registered record types with
  custom fields, type limited to registered types, `config` limited to the
  type's declared settings, `options` prohibited for non-option types and
  limited to `{value, label, colour, archived}` with distinct slug values;
  entity, key, type and option values immutable; options archived, never
  removed.
- **Storage:** single values upserted on the unique (`field_id`,
  `entity_id`), emptied rows deleted, multi-select one row per option; values
  of another entity with the same id untouched; hard delete purges, soft
  delete keeps; page loads take one query per value table. The value models
  are reachable only from the writer, the trait and the reader
  (architecture test).
- **Audit:** one `<entity>.custom_fields_updated` entry per save with the
  changed keys only, before and after as PHP values; no-op saves and
  refused saves record nothing; definition events carry changed attributes
  only.
- **Extension type registry:** keys must be snake_case and at most 30
  characters, duplicates (including the core keys) refused, components must
  come from the fixed frontend sets, and `SaveCustomFieldValues` refuses a
  type whose `toStorage()` breaks its storage shape (`LogicException`).
  Definition input never reaches the model except through the typed
  `CustomFieldData` and the validated rules, so there is no mass-assignment
  path; the value models are fully guarded.
- **`RecordTypeRegistry`:** matches DES-0005 C5 field for field (alias,
  labels, model, `customFields`, `tags`, `onDocuments`, `updatePermission`)
  and accepts `ext-<client>` aliases (ADR-0006); it is part of the design,
  not an addition.
- **Definitions cache:** a random version token is read before the
  database read, rotated after commit, and the cache entry is written only
  after commit under the version read first, so a reader racing a change
  only writes under the old version. The memo is dropped on rollback.
- **Authorization:** the definition Actions and `SaveCustomFieldValues`
  leave authorization to the caller, as documented. TASK-0030 must authorize
  `platform.custom_field.update` on its routes, and the owning modules must
  check the record type's scoped update permission, each with 403 tests.

## Acceptance criteria coverage (QA)

| Criterion                                                                                    | Code                                                                                                                           | Test                                                                                                                                                | Status |
| -------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------- | ------ |
| Admins define the six field types per entity through audited Actions; keys unique per entity | `Actions/{Create,Update,Archive,Restore}CustomField.php`, `ReorderCustomFields.php`, `Concerns/CustomFieldValidationRules.php` | `CreateCustomFieldTest`, `UpdateCustomFieldTest`, `ArchiveCustomFieldTest`, `RestoreCustomFieldTest`, `ReorderCustomFieldsTest`                     | Met    |
| A model trait reads and writes values; validated by type and options; errors keyed per field | `Concerns/HasCustomFields.php`, `Actions/SaveCustomFieldValues.php`, `Contracts/CustomFieldTypes/*`                            | `HasCustomFieldsTest`, `SaveCustomFieldValuesTest`                                                                                                  | Met    |
| A custom-field-type registry lets packs and extensions add types                             | `Contracts/CustomFieldTypeRegistry.php`, `Contracts/CustomFieldType.php`, `CustomFieldTypes/BaseType.php`                      | `CustomFieldTypeRegistryTest` (extension type used end to end; malformed and duplicate types refused)                                               | Met    |
| Values are stored as designed for indexed filtering on SQLite and MySQL                      | `SaveCustomFieldValues.php` (typed columns, upsert on the unique index), `DateType.php` (`Y-m-d` strings)                      | `SaveCustomFieldValuesTest` ("stores each type in its own typed column", "finds stored dates with plain Y-m-d comparisons through the typed index") | Met    |

## Verdict

**GO WITH FOLLOW-UPS.** All four criteria have code and tests; the full
suite, PHPStan and Pint pass; no blocker or major defect was found. Findings
1-5 and 7 are small backend fixes, best done before or with TASK-0030 (the
admin form surfaces 2, 3 and 5). Finding 4 needs TASK-0030 to send numbers
as strings. Finding 6 is a design amendment and a guard test.

## Resolution log

- 2026-12-15 - Review opened; findings 1-7 open.
- 2026-12-22 - main session - finding 7 fixed: once all providers have booted, a record type whose alias differs from its model's morph alias stops the app at startup with a message that names both. Checked by hand; regression test postponed by the user, listed on TASK-0043. Record types registered after startup are not checked.
