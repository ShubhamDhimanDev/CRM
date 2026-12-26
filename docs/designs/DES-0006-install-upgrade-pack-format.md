---
id: DES-0006
title: crm:install, crm:upgrade, version store and the industry pack format
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-26
related:
    [
        TASK-0005,
        TASK-0016,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        DES-0002,
        DES-0003,
        DES-0005,
        ADR-0004,
        ADR-0006,
        ADR-0007,
        ADR-0008,
    ]
amended_by: [DES-0010, TASK-0016, TASK-0153]
superseded_by:
tags: [install, upgrade, versioning, packs, seeding, platform]
---

# DES-0006: crm:install, crm:upgrade, version store and the industry pack format

> **Amended 2026-12-11 by [DES-0010](DES-0010-scheduling-bookings.md):** the
> mobile-service pack gains the templates `booking_rescheduled` and
> `booking_cancelled`, the rules `scheduling.booking_rescheduled_notice`,
> `scheduling.booking_cancelled_notice` and
> `scheduling.technician_next_day_jobs`, and the `scheduling.*` settings
> values in DES-0010.

> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (details in
> [DES-0002, amendment 2026-12-14](DES-0002-platform-settings-admin-registries.md#amendment-2026-12-14-platform-tax-payment-terms-and-numbering)):**
> `--tax-label`, `--tax-rate` and `--prices-include-tax` write the Platform
> group `platform.tax` (not `catalogue.tax`): `tax_label`, rates `standard`
> (the label and rate) and `exempt` (0%), default rate `standard`. The pack
> `tax_rates` section (Catalogue, plan row 73) is removed; packs set tax
> values through `settings` items for `platform.tax.*`, seeded with the
> settings group in M0 (TASK-0027). The `sequences` section is unchanged.

> **Amended 2026-12-26 by [TASK-0153](../tasks/TASK-0153-pack-saved-views.md):**
> the seeder of the section `saved_views` is built with TASK-0153, not TASK-0027.
> The view "Paid-social leads not contacted today" also asks for open deals, and
> shows whoever waits longest first. A view waits while its list, a column or a
> filter does not exist; the module that owns them may be switched off.

## Context & goals

Designs how an install is created and upgraded and how industry packs seed
configuration as data ([TASK-0005](../tasks/TASK-0005-design-install-upgrade-pack-format.md),
plan row #4):

- `crm:install` sets up one brand's install: checks, migrations, first Owner,
  brand settings, pack ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)
  section 4).
- `crm:upgrade` applies a new core release with the compatibility checks of
  [ADR-0008](../decisions/ADR-0008-release-versioning-support-policy.md)
  section 6, then migrations, upgrade steps and new pack data (ADR-0004
  section 5).
- Packs are core code and data, chosen at install, versioned with the core,
  declaring `core-majors`; upgrades add new defaults and never overwrite
  admin edits ([ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md)
  section 8).
- Modules that arrive in M1-M3 contribute their own pack data later; this
  design fixes the format now.

Gates TASK-0027 (`crm:install`, `crm:upgrade` skeleton and pack loader).
Builds on settings and registries ([DES-0002](DES-0002-platform-settings-admin-registries.md)),
permission sync and roles ([DES-0003](DES-0003-authorization-visibility-audit.md)),
custom fields, tags and saved views ([DES-0005](DES-0005-custom-fields-tags-saved-views.md)).

## Decisions

| #   | Decision                                                                                                                                                                                                         | Why                                                                                           |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| P1  | **The code version lives in `config/crm.php`; the installed version lives in the database** (`crm_releases`, the latest completed row).                                                                          | The code says what it is; the database says what was applied; `crm:upgrade` compares the two. |
| P2  | **"Latest release of the previous major" is expressed as `upgrade.minimum_from`** in `config/crm.php` of each major's releases (for example 2.x requires at least 1.9.0).                                        | Back-ported patches to older majors (ADR-0008) keep working without a release list lookup.    |
| P3  | **Packs are PHP array files in the core** (`app/Modules/Platform/Packs/<pack-key>/`): a manifest plus one file per data section. No YAML package.                                                                | No new dependency; enums and constants usable; reviewed like code.                            |
| P4  | **Each section is seeded by the module that owns the data**, through a registered `PackSectionSeeder`. Platform's `ApplyPack` only orchestrates.                                                                 | No cross-module writes (DES-0001); M1-M3 modules plug in their sections when they are built.  |
| P5  | **Seeding remembers what it seeded** in `pack_records` (pack, section, record key). An item is created only if it was never seeded before and no record with that key exists; it is never updated or re-created. | Admin edits and deletions both survive every upgrade (ADR-0004 section 5).                    |
| P6  | **`ApplyPack` runs on every `crm:upgrade`**; sections whose seeder is not registered yet are reported as pending and applied by a later upgrade.                                                                 | New pack items in new releases and new modules' sections arrive without special steps.        |
| P7  | **Country-specific values are install answers, not pack data**: currency, tax rate, business identifier label, locale and timezone are asked by `crm:install`; packs hold industry data only.                    | The same industry pack works in any country.                                                  |
| P8  | **No password on the command line**: interactive installs prompt (hidden input); non-interactive installs print a one-time "set your password" link (password-reset token) for the first Owner.                  | Keeps passwords out of shell history and deploy logs.                                         |
| P9  | **Each install step is idempotent and resumable**; MySQL DDL cannot run in one transaction, so a failed install is re-run, not rolled back.                                                                      | Safe on a manual VPS deploy.                                                                  |
| P10 | **Commands live in each module's `Console/` folder and upgrade steps in `Upgrades/`** (new internal namespaces, registered by the module provider; TASK-0013 adds both to the internals list).                   | Same rule as `Adapters` in DES-0004.                                                          |

## Domain model

```mermaid
erDiagram
    CRM_RELEASE ||--o{ CRM_UPGRADE_STEP : "ran during"
    INSTALLED_PACK ||--o{ PACK_RECORD : "seeded"
    PACK_RECORD }o--|| SEEDED_RECORD : "record_type + record_id (any module)"
```

## Database schema

> **Draft by `software-architect`.** The task does not assign a schema
> section to `database-engineer`; these small Platform tables follow the
> DES-0003 conventions and `database-engineer` confirms them in TASK-0014
> (or TASK-0027 if they are added there). Portable to SQLite and MySQL 8;
> UTC.

| Table               | Column                          | Type                      | Null | Index / FK                                   | Notes                                                                                      |
| ------------------- | ------------------------------- | ------------------------- | ---- | -------------------------------------------- | ------------------------------------------------------------------------------------------ |
| `crm_releases`      | `id`                            | bigint unsigned increment | no   | PK                                           |                                                                                            |
| `crm_releases`      | `kind`                          | string(20)                | no   |                                              | PHP enum: `install`, `upgrade`                                                             |
| `crm_releases`      | `version`                       | string(20)                | no   |                                              | Target code version                                                                        |
| `crm_releases`      | `from_version`                  | string(20)                | yes  |                                              | Null for install                                                                           |
| `crm_releases`      | `status`                        | string(20)                | no   | index (`status`, `id`)                       | PHP enum: `running`, `completed`, `failed`                                                 |
| `crm_releases`      | `answers`                       | json                      | yes  |                                              | Install answers (no secrets): currency, tax rate, identifier label, locale, timezone, pack |
| `crm_releases`      | `error`                         | string(1000)              | yes  |                                              | Sanitised                                                                                  |
| `crm_releases`      | `started_at`                    | datetime                  | no   |                                              |                                                                                            |
| `crm_releases`      | `finished_at`                   | datetime                  | yes  |                                              |                                                                                            |
| `crm_upgrade_steps` | `id`                            | bigint unsigned increment | no   | PK                                           |                                                                                            |
| `crm_upgrade_steps` | `step`                          | string(191)               | no   | unique                                       | `<module-key>.<version>.<slug>`                                                            |
| `crm_upgrade_steps` | `version`                       | string(20)                | no   |                                              | Release that introduced the step                                                           |
| `crm_upgrade_steps` | `ran_at`                        | datetime                  | no   |                                              |                                                                                            |
| `installed_packs`   | `id`                            | bigint unsigned increment | no   | PK                                           |                                                                                            |
| `installed_packs`   | `key`                           | string(64)                | no   | unique                                       | One industry pack per install in Phase 1                                                   |
| `installed_packs`   | `version`                       | string(20)                | no   |                                              | Pack version last applied                                                                  |
| `installed_packs`   | `applied_at`, `last_applied_at` | datetime                  | no   |                                              |                                                                                            |
| `pack_records`      | `id`                            | bigint unsigned increment | no   | PK                                           |                                                                                            |
| `pack_records`      | `pack_key`                      | string(64)                | no   | unique (`pack_key`, `section`, `record_key`) | `core` for module defaults that are not pack-specific                                      |
| `pack_records`      | `section`                       | string(64)                | no   |                                              | For example `pipelines`, `custom_fields`                                                   |
| `pack_records`      | `record_key`                    | string(191)               | no   |                                              | Slug key inside the section, for example `retail` or `pipelines.deal:vehicle_rego`         |
| `pack_records`      | `record_type`                   | string(100)               | yes  | index (`record_type`, `record_id`)           | Morph alias of the created record                                                          |
| `pack_records`      | `record_id`                     | bigint unsigned           | yes  |                                              |                                                                                            |
| `pack_records`      | `outcome`                       | string(20)                | no   |                                              | PHP enum: `created`, `adopted` (a record with that key already existed)                    |
| `pack_records`      | `pack_version`                  | string(20)                | no   |                                              |                                                                                            |
| `pack_records`      | `seeded_at`                     | datetime                  | no   |                                              |                                                                                            |

## Application structure

### Version store

| Where               | Content                                                                                                                                                           |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `config/crm.php`    | `version` (for example `1.0.0`, bumped in the release commit), `upgrade.minimum_from` (lowest installed version allowed to upgrade to this major; `null` for 1.x) |
| `crm_releases`      | Every install and upgrade run; **installed version = latest `completed` row**                                                                                     |
| `crm_upgrade_steps` | Upgrade steps already run (like the migrations table)                                                                                                             |
| `installed_packs`   | Pack key and version                                                                                                                                              |

Platform `Queries\InstalledVersion` reads it; the admin "System" page
(`/admin/platform/system`, `platform.settings.update`) shows code version,
installed version, pack, upgrade history and pending pack sections. A CI
check that the release tag equals `config('crm.version')` is the ADR-0008
devops follow-up.

### `crm:install`

`php artisan crm:install` (Platform `Console/InstallCommand`), interactive
with Laravel Prompts or fully by flags with `--no-interaction`.

| Flag                                                  | Meaning                                                                   |
| ----------------------------------------------------- | ------------------------------------------------------------------------- |
| `--pack=<key>`                                        | Industry pack; default `generic`                                          |
| `--name=`, `--legal-name=`                            | Brand display name and legal name (`platform.brand`, `platform.business`) |
| `--locale=`, `--timezone=`, `--currency=`             | `platform.regional` (BCP 47, IANA, ISO 4217)                              |
| `--tax-label=`, `--tax-rate=`, `--prices-include-tax` | First tax rate and pricing mode (`catalogue.tax`)                         |
| `--identifier-label=`, `--identifier-value=`          | First business identifier (`platform.business.identifiers`)               |
| `--owner-name=`, `--owner-email=`                     | First Owner                                                               |
| `--force`                                             | Required when `APP_ENV=production`                                        |

| Step | What                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           | Idempotency                       |
| ---- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------- |
| 1    | Refuse if a completed install exists ("use crm:upgrade"); resume if the last install row is `running` or `failed`                                                                                                                                                                                                                                                                                                                                                                                                                              | -                                 |
| 2    | **Environment checks** (abort before any change): PHP 8.4; extensions `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql` (or `pdo_sqlite` outside production), `tokenizer`, `xml`, `zip`; `APP_KEY` set; DB reachable; in production: MySQL >= 8.0 with `utf8mb4`, `APP_URL` is HTTPS, queue connection not `sync`, mailer not `log`/`array`; `storage/` and `bootstrap/cache` writable; `public/storage` link (created if missing). Scheduler and worker cannot be checked: printed as next steps | re-runnable                       |
| 3    | Write the `crm_releases` row (`install`, `running`, answers)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                   | reused on resume                  |
| 4    | `migrate --force`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              | migrations are idempotent         |
| 5    | Sync permissions and create roles from the core role list and the pack's role section (DES-0003)                                                                                                                                                                                                                                                                                                                                                                                                                                               | sync adds only                    |
| 6    | Store settings from the answers through `UpdateSettings` (DES-0002), actor `system` / `crm:install`                                                                                                                                                                                                                                                                                                                                                                                                                                            | only groups never written         |
| 7    | `ApplyPack` for core defaults (`core`) and the chosen pack                                                                                                                                                                                                                                                                                                                                                                                                                                                                                     | P5                                |
| 8    | Create the first Owner (verified, role `owner`); interactive: hidden password prompt; non-interactive: print a one-time set-password link valid 60 minutes                                                                                                                                                                                                                                                                                                                                                                                     | skipped if an active Owner exists |
| 9    | Mark every registered upgrade step as ran (a fresh install needs none); mark the row `completed`; print a summary and next steps (worker, scheduler, mail DNS, backups note)                                                                                                                                                                                                                                                                                                                                                                   | -                                 |

### `crm:upgrade`

`php artisan crm:upgrade [--dry-run] [--resume] [--force]` (Platform
`Console/UpgradeCommand`), run by the deploy checklist instead of
`migrate --force` (ADR-0004, ADR-0007).

| Step | What                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| ---- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 1    | Read installed version (P1) and target `config('crm.version')`. Nothing to do if equal (still runs steps 6-8, so a re-deploy is safe)                                                                                                                                                                                                                                                                                                                                                                                                                          |
| 2    | **Checks (ADR-0008 section 6)**, all before any change: refuse a downgrade; refuse a jump of more than one major; for a major jump refuse if installed < `upgrade.minimum_from`; refuse if the installed pack's `core_majors` lacks the target major; refuse if any installed extension (Composer packages of type `crm-extension`, read from `vendor/composer/installed.json`) lacks the target major in `extra.crm.core-majors`; refuse if a previous upgrade row is `running`/`failed` unless `--resume`. Each refusal names the blocker and exits non-zero |
| 3    | `--dry-run` stops here and lists pending migrations, upgrade steps and pack items                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| 4    | Write the `crm_releases` row (`upgrade`, `running`)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                            |
| 5    | `migrate --force`                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| 6    | Run pending **upgrade steps** in version order; each step is recorded in `crm_upgrade_steps` when done. Long back-fills dispatch queued jobs (`imports` queue) instead of running inline                                                                                                                                                                                                                                                                                                                                                                       |
| 7    | Sync permissions (adds new ones with their default grants, DES-0003)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                           |
| 8    | `ApplyPack` again for `core` and the installed pack (new items only, P5/P6)                                                                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| 9    | Clear settings, custom-field and permission caches; bump the authorization version                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| 10   | Mark `completed`; print the changelog/upgrade-notes pointer (`docs/guides/upgrade-to-v<N>.md`)                                                                                                                                                                                                                                                                                                                                                                                                                                                                 |

On failure the row is `failed` with a sanitised error and the command exits
non-zero; recovery is "restore the pre-deploy backup and check out the
previous tag" (ADR-0004), or fix and `--resume`.

**Upgrade steps** implement Platform `Contracts\UpgradeStep`
(`key(): string` as `<module-key>.<version>.<slug>`, `version()`,
`handle(): void`), live in the owning module's `Upgrades/` folder
(internal), and are registered from its provider. They must be idempotent,
add defaults rather than overwrite, and are deleted from the code base only
at a major release (ADR-0008 one-major-at-a-time rule).

### Pack format (P3)

```
app/Modules/Platform/Packs/<pack-key>/
├── manifest.php        key, label, description, version, core_majors, sections (ordered list)
├── roles.php           role labels and extra role templates
├── modules.php         optional module states at install
├── custom_fields.php   per record type (including catalogue item attributes)
├── saved_views.php     shared views
├── pipelines.php       (Pipelines, M1) pipelines with stages and stage purposes
├── lost_reasons.php    (Pipelines, M1)
├── templates.php       (Communications, M2) message templates by key
├── automation.php      (Automation + owning modules) rule definitions by key
└── settings.php        module setting defaults (timings, booking windows, invoice trigger)
```

Each file returns a list of items; every item has a stable `key`. Manifest
example (indicative):

```php
return [
    'key' => 'mobile-service',
    'label' => 'Mobile service business',
    'version' => '1.0.0',
    'core_majors' => [1],
    'sections' => ['roles', 'modules', 'settings', 'pipelines', 'lost_reasons', 'custom_fields', 'saved_views', 'templates', 'automation'],
];
```

### Section seeders (P4)

Platform `Contracts\PackSectionSeeder`, registered through
`Contracts\PackSectionRegistry` from the owning module's provider:

| Method                                             | Purpose                                                                                                                               |
| -------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------- |
| `section(): string`                                | Section name, for example `pipelines`                                                                                                 |
| `module(): string`                                 | Owning module key                                                                                                                     |
| `rules(): array`                                   | Validation of one item (the pack is validated before anything is written)                                                             |
| `recordKey(array $item): string`                   | Key stored in `pack_records`                                                                                                          |
| `find(array $item): ?Model`                        | Existing record with that key (for `adopted`)                                                                                         |
| `create(array $item, PackContext $context): Model` | Creates the record through the module's own Action; `PackContext` gives install answers, the pack key and lookups of earlier sections |

`ApplyPack(string $packKey)` (Platform Action):

1. Load and validate the manifest and every section file whose seeder is
   registered; report sections without a seeder as `pending`.
2. For each section in manifest order, in one transaction per section: for
   each item, skip if `pack_records` has it; otherwise adopt an existing
   record with the same key, or create it through the seeder; insert the
   `pack_records` row.
3. Record one audit entry per section (`platform.pack.section_applied`,
   actor `system`, counts in `context`; DES-0003).
4. Update `installed_packs`.

Sections are seeded whether or not their module is enabled, so enabling a
module later finds its data ready.

### Sections, owners and when they are built

| Section         | Owner module   | Record key                      | Seeder built in                                                                  |
| --------------- | -------------- | ------------------------------- | -------------------------------------------------------------------------------- |
| `roles`         | Platform       | role key                        | TASK-0027 (M0)                                                                   |
| `modules`       | Platform       | module key                      | TASK-0027 (M0)                                                                   |
| `custom_fields` | Platform       | `<entity>:<field key>`          | TASK-0027 (M0)                                                                   |
| `saved_views`   | Platform       | `<list key>:<view key>`         | TASK-0027 (M0)                                                                   |
| `settings`      | each module    | `<group>.<field>`               | with each settings group                                                         |
| `pipelines`     | Pipelines      | pipeline key (stages nested)    | plan row 44 (M1)                                                                 |
| `lost_reasons`  | Pipelines      | reason key                      | plan row 48 (M1)                                                                 |
| `templates`     | Communications | template key                    | plan row 71 (M2)                                                                 |
| `automation`    | Automation     | rule key                        | plan row 32 (M0) engine; rules with their trigger modules (rows 86, 96, 97, 101) |
| `tax_rates`     | Catalogue      | rate key (from install answers) | plan row 73 (M2)                                                                 |
| `sequences`     | Platform       | sequence key                    | plan row 75 (M2)                                                                 |

`settings` items apply only to settings fields that have never been
written; later admin edits are never touched.

**Pending items.** An item whose dependencies are not registered yet (a
`custom_fields` item for `catalogue.item` before Catalogue exists, a saved
view using the `leads.channel` filter before Leads exists) is skipped
without a `pack_records` row and reported as pending; the next
`crm:upgrade` that ships the dependency seeds it. Products are never pack
data: the client imports its price list.

### Core defaults and packs shipped in 1.0.0

| Pack              | Purpose                                                                                                                                                  |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `core` (implicit) | Universal module defaults applied to every install: system roles, attribution channel rules (Leads), default numbering patterns, notification types      |
| `generic`         | Any business: one pipeline "Sales" (New, Contacted, Proposal sent, Negotiation, Won, Lost), basic lost reasons, default role labels, all modules enabled |
| `mobile-service`  | The first pack, below                                                                                                                                    |

### First pack: `mobile-service` (from REQ-0001 "Configurable defaults")

No client name appears in the pack. Values in _italics_ are seeded by the
module task named in the previous table.

| Section         | Contents                                                                                                                                                                                                                                                                                                                                                                                                                                                              |
| --------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `roles`         | Labels: `owner` Owner, `admin` Administrator, `manager` Sales / office manager, `agent` Sales agent, `field_technician` **Fitter**, `accounts` Accounts                                                                                                                                                                                                                                                                                                               |
| `modules`       | All optional modules enabled: catalogue, quotes, billing, payments, scheduling, reporting                                                                                                                                                                                                                                                                                                                                                                             |
| `custom_fields` | On `pipelines.deal`: `vehicle_registration` (text, show on documents), `vehicle_make` (text, show on documents), `vehicle_model` (text, show on documents), `tyre_size` (text, show on documents), `quantity` (number, 0 decimals), `urgency` (select: today, this week, flexible; both feed lead scoring in Phase 2); group "Vehicle". _On `catalogue.item` (seeded once Catalogue exists, M2): `brand`, `model`, `tyre_size`, `load_rating`, `speed_rating` (text)_ |
| `saved_views`   | Shared view on `pipelines.deals`: "Paid-social leads not contacted today" (channel is paid social, created today, not yet contacted)                                                                                                                                                                                                                                                                                                                                  |
| `pipelines`     | _`retail` "Retail" and `fleet` "Fleet / Business"_, each with stages _New Lead, Contacted, Quote Sent, Follow-up / Negotiation, Booked, Job Completed, Won (won), Lost (lost)_; stage purposes: quote sent -> Quote Sent, booking created -> Booked, job completed -> Job Completed                                                                                                                                                                                   |
| `lost_reasons`  | _Price too high; Went with a competitor; No stock or size; Out of service area; No response; Customer changed mind; Other (note required)_                                                                                                                                                                                                                                                                                                                            |
| `templates`     | _Keys: `lead_acknowledgement`, `quote_sent`, `booking_confirmation`, `booking_reminder_24h`, `booking_reminder_2h`, `invoice_sent`, `payment_receipt`, `invoice_overdue`_ (Phase 2: `review_request`, Phase 3: `win_back`)                                                                                                                                                                                                                                            |
| `automation`    | _Quote follow-up tasks day 1, 3, 7; booking reminders 24 h and 2 h; overdue reminders 3, 7, 14 days_ (Phase 3: win-back 30 days, lifecycle 6 months)                                                                                                                                                                                                                                                                                                                  |
| `settings`      | Response escalation 15 minutes; daily agenda 07:00 on business days; business days Mon-Sat; business hours 07:00-18:00; booking window 2 hours; invoice trigger "deal won" (client may switch to "job completed"); lead score bands Hot/Warm/Cold and weekly owner report on Monday (Phase 2)                                                                                                                                                                         |

Install answers for the first client (country values, P7): currency AUD; one
tax rate labelled "GST" at 10%, prices shown with tax; one identifier
labelled "ABN"; locale `en-AU`; the client's local timezone. Numbering
patterns use the client-supplied format, entered at install or in the
numbering section.

## Request / data flow

```mermaid
sequenceDiagram
  participant D as Deploy (devops)
  participant U as crm:upgrade
  participant V as Version store
  participant M as Migrator
  participant S as Upgrade steps
  participant P as ApplyPack
  D->>U: php artisan crm:upgrade --force
  U->>V: installed vs config('crm.version'), packs, extensions
  alt a check fails
    U-->>D: exit 1, names the blocker (no changes)
  else checks pass
    U->>V: crm_releases running
    U->>M: migrate --force
    U->>S: pending steps (recorded once each)
    U->>P: core + installed pack (new items only)
    U->>V: completed
    U-->>D: summary + upgrade notes pointer
  end
```

## Authorization & tenancy

- Single-brand install (ADR-0004); exactly one industry pack per install in
  Phase 1.
- The commands run as the server's deploy user; there is no web trigger.
- Changes made by the commands are audited with `actor_type = system` and
  `actor_label` `crm:install` / `crm:upgrade` (DES-0003).
- The first Owner is created only here (REQ-0001 A3, DES-0003).
- The admin "System" page is read-only (`platform.settings.update`).

## Performance & scale

- Pack application is a few hundred inserts at most, one transaction per
  section.
- Upgrade steps that touch large tables (S2/S3) must batch and queue their
  work; the command only dispatches them and reports.
- `--dry-run` lets the deploy check pending work before maintenance mode.

## Open questions

- Should `crm:install` offer country presets (for example "Australia" fills
  currency, GST, ABN, locale) instead of separate answers? Not needed for
  the first client; proposed as a later minor release.
