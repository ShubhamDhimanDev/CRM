---
id: TASK-0028
title: Build custom field definitions and typed value storage
type: task
status: done
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [25]
depends_on: [TASK-0014, TASK-0016]
created: 2026-12-10
updated: 2026-12-17
related: [REQ-0001, ADR-0006, ADR-0007]
tags: [m0, platform, custom-fields]
---

# TASK-0028: Build custom field definitions and typed value storage

## Description

First half of plan row #25 (split because the row is size L). Implement custom field definitions per entity, typed value storage and validation from the TASK-0006 DES.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #25. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #20.

## Acceptance criteria

- [x] Admins define fields (text, number, date, select, multi-select, boolean) per entity through audited Actions; keys are unique per entity.
- [x] A model trait reads and writes custom values; values are validated by type and options, with errors keyed per field (feature tests).
- [x] A custom-field-type registry lets packs and extensions add types.
- [x] Values are stored as designed for indexed filtering on SQLite and MySQL.

## Implementation notes

- Files/areas: `app/Modules/Platform/` (custom fields), `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md), [TASK-0016](TASK-0016-settings-service-brand-settings.md).
- Plan row #25 is split into this task and TASK-0029.

## Checklist

- [x] Code implemented
- [x] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [x] Reviewed ([REV-0009](../reviews/REV-0009-task-0028-custom-field-definitions.md))

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0016 and TASK-0017 done); moved to `todo`.
- 2026-12-15 - backend-developer - started; status `in-progress`.
- 2026-12-15 - backend-developer - implemented per DES-0005: `CustomField`, `CustomFieldValue` and `CustomFieldMultiValue` models (aliases `platform.custom_field`, `platform.custom_field_value`, `platform.custom_field_multi_value`), `CustomFieldFactory` with type states; audited definition Actions `CreateCustomField`, `UpdateCustomField`, `ArchiveCustomField`, `RestoreCustomField`, `ReorderCustomFields` (key unique per entity, entity/key/type and option values immutable); `SaveCustomFieldValues` (typed upsert on the unique (`field_id`, `entity_id`), emptied rows deleted, one `<entity>.custom_fields_updated` audit entry with a key-by-key diff, errors keyed `custom_fields.<key>`); trait `HasCustomFields`; `Contracts\CustomFields` with the cached reader `Queries\CustomFieldDefinitions` and the rollback listener; `CustomFieldTypeRegistry` with the six core types in `Contracts\CustomFieldTypes`; `RecordTypeRegistry` and `Data\RecordType` (DES-0005 C5); enums `CustomFieldStorage` and `FilterOperator`. No migration changes; no new permission (`platform.custom_field.update` already declared). Added a narrow `trait.unused` ignore to `phpstan.neon` for `HasCustomFields` (checked clean at level 7 through temporary soft- and hard-deleting models). Results: the 11 new test files 114 passed (279 assertions); `tests/Unit/Architecture` 37 passed; `vendor/bin/pint --dirty --format agent` passed; `composer types:check` 0 errors; full `php artisan test --compact` 970 passed; `composer ci:check` passed (vp check, tsc, Pint, PHPStan, 970 tests). Status `in-review`.
- 2026-12-15 - qa-lead - reviewed in [REV-0009](../reviews/REV-0009-task-0028-custom-field-definitions.md): verdict GO WITH FOLLOW-UPS. Full suite 972 passed, task tests 114 passed, `composer types:check` 0 errors, `composer lint:check` and `composer ci:check` passed. Open, all Minor: number reads truncate after decimals are lowered (1), contradictory min/max settings accepted (2), uniqueness races give a 500 (3), floats converted at 14 digits (4), unclear unknown-setting message (5), audit deviation from DES-0005 needs an amendment and a guard test (6), record type alias not checked against the morph alias (7). Status left for the main session to move per the parallel-review brief.
- 2026-12-17 - backend-developer - fixed REV-0009 findings 1, 2, 3 and 5, each with a regression test confirmed to fail without the fix: (1) `NumberType::fromStorage()` and `format()` round half away from zero to the configured decimals (`NumberType::roundHalfUp()`, on the digits, no floats) instead of truncating; (2) number `config.max` must be at least `config.min`, and an absolute date `config.max` must not be before an absolute `config.min` (relative bounds are not compared); (3) `CreateCustomField` reports a key taken by a concurrent create as the `key` error, and `SaveCustomFieldValues` reports a multi-select option added by a concurrent save under `custom_fields.<key>`, instead of a server error; (5) an unknown `config` setting is refused with a message naming the type's allowed settings. Findings 4, 6 and 7 stay open as follow-ups. Results: `CreateCustomFieldTest` and `SaveCustomFieldValuesTest` 85 passed; Pint on the changed files passed; `composer types:check` 0 errors; full `php artisan test --compact` 1000 of 1001 passed (one error in another developer's in-flight `BrandImageUploadTest`); `composer ci:check` passed (vp check, Pint, PHPStan, 1002 tests). Status stays `in-review`.
- 2026-12-17 - main session - moved to `done` on QA verdict GO WITH FOLLOW-UPS (REV-0009) after the review's major findings were fixed; main session reran the gate: 1003 tests pass, `composer ci:check` passes. Remaining findings are follow-ups listed in REV-0009.

## Outcome

Handed to review 2026-12-15.

**Files (new)**

- `app/Modules/Platform/Models/CustomField.php`, `CustomFieldValue.php`, `CustomFieldMultiValue.php`
- `app/Modules/Platform/Database/Factories/CustomFieldFactory.php`
- `app/Modules/Platform/Actions/CreateCustomField.php`, `UpdateCustomField.php`, `ArchiveCustomField.php`, `RestoreCustomField.php`, `ReorderCustomFields.php`, `SaveCustomFieldValues.php`
- `app/Modules/Platform/Contracts/CustomFields.php`, `CustomFieldType.php`, `CustomFieldTypeRegistry.php`, `RecordTypeRegistry.php`
- `app/Modules/Platform/Contracts/CustomFieldTypes/BaseType.php`, `TextType.php`, `NumberType.php`, `DateType.php`, `SelectType.php`, `MultiSelectType.php`, `BooleanType.php`
- `app/Modules/Platform/Contracts/Concerns/HasCustomFields.php`, `CustomFieldValidationRules.php`
- `app/Modules/Platform/Data/CustomFieldData.php`, `RecordType.php`
- `app/Modules/Platform/Enums/CustomFieldStorage.php`, `FilterOperator.php`
- `app/Modules/Platform/Queries/CustomFieldDefinitions.php`
- `app/Modules/Platform/Listeners/ForgetCustomFieldsOnRollback.php`

**Files (changed)**

- `app/Modules/Platform/Providers/PlatformServiceProvider.php`: `registerCustomFields()` (registries as singletons, `CustomFields` scoped) and `bootCustomFields()` (morph aliases, core types).
- `phpstan.neon`: `trait.unused` ignore for `HasCustomFields` until the first record type with custom fields lands.

**Routes:** none (the admin UI and its routes are TASK-0030).

**Audit events:** `platform.custom_field.created`, `.updated`, `.archived`, `.restored`, `.reordered`; `<entity>.custom_fields_updated`.

**Tests:** `tests/Feature/Modules/Platform/CreateCustomFieldTest.php`, `UpdateCustomFieldTest.php`, `ArchiveCustomFieldTest.php`, `RestoreCustomFieldTest.php`, `ReorderCustomFieldsTest.php`, `SaveCustomFieldValuesTest.php`, `HasCustomFieldsTest.php`, `CustomFieldTypeRegistryTest.php`, `RecordTypeRegistryTest.php`, `CustomFieldDefinitionsTest.php`, `tests/Unit/Architecture/CustomFieldValuesAccessTest.php`; fixtures in `tests/Feature/Modules/Platform/Fixtures/CustomFields/`.

**Left for later:** filtering and sorting by custom fields, `documentValues()` and tags (TASK-0029); the admin pages and Form Requests (TASK-0030, using `CustomFieldValidationRules`, `CustomFields::rulesFor()`/`attributesFor()`); registering real record types (Contacts, Pipelines, Catalogue in M1).
