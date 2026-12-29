---
id: DES-0002
title: Platform settings, branding delivery, admin panel and registries
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-25
related:
    [
        TASK-0002,
        TASK-0016,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        ADR-0004,
        ADR-0005,
        ADR-0006,
        ADR-0007,
        ADR-0009,
    ]
amended_by:
    [DES-0009, DES-0011, TASK-0014, TASK-0016, TASK-0070, TASK-0085, TASK-0113]
superseded_by:
tags: [platform, settings, branding, admin-panel, registries, pwa]
---

# DES-0002: Platform settings, branding delivery, admin panel and registries

> **Amended 2026-12-11 by [TASK-0014](../tasks/TASK-0014-platform-foundation-migrations.md)
> ([REV-0002](../reviews/REV-0002-task-0014-platform-foundation-migrations.md)):**
> `settings.updated_by` uses `restrictOnDelete`, not `nullOnDelete`, matching
> DES-0003's rule that every foreign key to `users` outside `team_user` is
> restrict. The column stays nullable for values written by `crm:install` /
> `crm:upgrade`.

> **Amended 2026-12-11 by [DES-0009](DES-0009-money-tax-catalogue-quotes-numbering.md):**
> `platform.regional.currency` is locked once any money value is stored;
> new settings groups `platform.documents` (paper size, footer text) and
> `quotes.defaults` (validity days, intro, terms).
>
> **Amended 2026-12-11 by [DES-0011](DES-0011-invoices-payments-gateways.md):**
> new settings groups `billing.invoicing` (`trigger`, `auto_mode`) and
> `payments.online` (`allow_partial`, `minimum_partial_amount`).

> **Amended 2026-12-23 by [TASK-0070](../tasks/TASK-0070-deals-list-ui.md):**
> a `NavigationItem` label may be a closure, for a label that comes from a
> setting, such as the `pipelines.labels` word for deals. It is read for each
> request.
>
> **Amended 2026-12-14 by [TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md)
> (user decision 2026-12-14, option (a): Platform owns tax, payment terms
> and numbering):** `catalogue.tax` becomes the Platform group
> `platform.tax`, which now also holds the tax rates (no `tax_rates`
> table); `billing.payment_terms` becomes `platform.payment_terms`;
> numbering stays in the Platform `number_sequences` table, built in M2.
> New: the optional contract `Contracts\GuardsSettingsChanges`, the
> permission `platform.commerce_settings.update`, and a password-confirmation
> flag on settings sections. This replaces the `catalogue.tax`,
> `platform.numbering` and `billing.payment_terms` rows of "Phase 1
> settings groups", the `billing.payment_terms` example in S2, the tax-rate
> sentences under "Out of scope" and "Database schema", and the tax-rates
> example in the `settingsClass` row. Details:
> [Amendment 2026-12-14](#amendment-2026-12-14-platform-tax-payment-terms-and-numbering).
>
> **Approved 2026-12-14 by the user:** the amendment above as designed,
> plus the recommended answers to its open questions 1 and 2:
> `platform.tax.prices_include_tax` locks once money values are stored,
> and every active Owner gets an email when the bank details change. See
> [User decisions 2026-12-14](#user-decisions-2026-12-14-locks-and-bank-details-alert).
>
> **Amended 2026-12-25 by [TASK-0113](../tasks/TASK-0113-commerce-settings-pages.md)
> (settings pages of M2 built):** `platform.numbering` is at
> `/admin/platform/numbering`, with one form per sequence of the modules that are
> on. `platform.documents` is in the group `general`, because it needs
> `platform.settings.update`; its sample PDF is made with the saved settings. The
> group `commerce` also has `quotes.defaults`, `billing.invoicing` and
> `payments.online`, registered by their own modules.

## Context & goals

Designs the Platform module pieces that every other module builds on
([TASK-0002](../tasks/TASK-0002-design-platform-settings-admin-panel.md),
plan row #2):

- the **settings store**: install-wide configuration as data
  ([ADR-0004](../decisions/ADR-0004-single-brand-install-deployment.md)
  sections 2.1 and 3);
- **branding delivery** to every Inertia page, email and the PWA manifest
  (REQ-0001 #67);
- the **admin panel** where Owner/Admin edit settings and switch modules
  ([ADR-0006](../decisions/ADR-0006-customisation-and-extensibility.md)
  section 7, [ADR-0009](../decisions/ADR-0009-authorization-roles-permissions-visibility.md)
  section 5);
- the **module, navigation and settings-section registries** that core modules
  and extensions use the same way ([DES-0001](DES-0001-module-map-phase-1.md)
  D8, D10).

Checked in the repository on 2026-12-10: `HandleInertiaRequests` shares
`name` (from `config('app.name')`), `auth.user` and `sidebarOpen`;
`resources/css/app.css` defines shadcn tokens (`--primary`,
`--primary-foreground`, `--ring`, `--sidebar-primary`, ...) mapped to
Tailwind v4 colours in `@theme`; `resources/views/app.blade.php` hard-codes
`/favicon.ico`, `/favicon.svg`, `/apple-touch-icon.png` and the title from
`config('app.name')`; the `public` disk serves `/storage`; navigation items
are hard-coded in `app-sidebar.tsx` and `app-header.tsx`.

Out of scope: permission registry, teams, audit (DES-0003); integration
credentials (DES-0004); tax-rate and number-sequence tables (TASK-0008); list
column/filter registry (TASK-0006); pack contents (TASK-0005).

## Decisions

| #   | Decision                                                                                                                                                                                                                                | Why                                                                                        |
| --- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------ |
| S1  | **One `settings` row per settings group**, holding a JSON payload, read through **typed settings classes** with defaults and validation rules. No settings package.                                                                     | A section saves atomically, gets one audit diff, and maps to one class; no new dependency. |
| S2  | **Group key `<module-key>.<group>`** (snake_case), for example `platform.brand`, `billing.payment_terms`. The owning module defines the class.                                                                                          | Same naming root as permissions and routes (DES-0001).                                     |
| S3  | **Defaults live in code; stored payloads are merged over them on read.** A setting added by an upgrade gets its default automatically and admin-edited values are never overwritten (ADR-0004 section 5).                               | Upgrades stay additive without data migrations for new keys.                               |
| S4  | **All groups are loaded in one query, cached under one key, memoised per request/job**, and the cache is forgotten after commit on every write.                                                                                         | One cache read per request; explicit invalidation; correct in long-running workers.        |
| S5  | **Settings never hold secrets.** Business integration credentials live in Integrations connections ([DES-0004](DES-0004-integration-adapters-webhooks.md)).                                                                             | One place for encrypted data; audit diffs of settings need no redaction rules.             |
| S6  | **Brand values reach Laravel through runtime config overrides** (`app.name`, `mail.from.name`, locale) applied in a web middleware and before every queued job. All mail and notifications are queued. `APP_NAME` is only the fallback. | Framework mail templates read `config('app.name')`; this covers web and queue paths.       |
| S7  | **Brand colours are emitted as server-rendered CSS variables** that override the existing shadcn tokens; foreground colours are computed for contrast.                                                                                  | No rebuild per brand, no colour flash on load, WCAG contrast always met.                   |
| S8  | **Brand images are raster only (PNG, WebP, JPEG); no SVG uploads.** Icons are generated with PHP GD (already required by ADR-0007) at upload time.                                                                                      | Avoids SVG script injection; no image package needed.                                      |
| S9  | **Admin settings pages: one generic controller, one React page per section.** The section registry maps a key to its settings class, page component and permission.                                                                     | Shared validation, audit and authorization; sections still get purpose-built forms.        |
| S10 | **Registries are Platform contracts** (`ModuleRegistry`, `NavigationRegistry`, `SettingsSectionRegistry`) bound as singletons; modules and extensions register from their provider's `boot()` with Data objects.                        | Only Platform public namespaces are used across modules (DES-0001 rules 1-3).              |
| S11 | **Module states are a settings group** (`platform.modules`); each module definition declares whether it is enabled by default.                                                                                                          | Same storage, cache and audit path as all other settings.                                  |

## Domain model

```mermaid
erDiagram
    SETTINGS {
        string group PK "platform.brand, billing.payment_terms, ..."
        json payload
    }
    USER ||--o{ SETTINGS : "last updated by"
    SETTINGS_GROUP_CLASS ||--|| SETTINGS : "reads/writes (typed)"
    SETTINGS_SECTION ||--|| SETTINGS_GROUP_CLASS : "edits"
    MODULE_DEFINITION ||--o{ SETTINGS_SECTION : "owns"
    MODULE_DEFINITION ||--o{ NAVIGATION_ITEM : "registers"
```

`SETTINGS_GROUP_CLASS`, `SETTINGS_SECTION`, `MODULE_DEFINITION` and
`NAVIGATION_ITEM` are code (registries), not tables.

## Database schema

Draft by `software-architect`; `database-engineer` confirms in TASK-0014.
Portable to SQLite and MySQL 8 (ADR-0007).

| Table      | Column                     | Type                       | Null | Index / FK        | Notes                                              |
| ---------- | -------------------------- | -------------------------- | ---- | ----------------- | -------------------------------------------------- |
| `settings` | `id`                       | bigint unsigned, increment | no   | PK                |                                                    |
| `settings` | `group`                    | string(100)                | no   | unique            | `<module-key>.<group>`                             |
| `settings` | `payload`                  | json                       | no   |                   | Only keys the class knows; validated before save   |
| `settings` | `updated_by`               | foreignId -> `users.id`    | yes  | FK `nullOnDelete` | Null when written by `crm:install` / `crm:upgrade` |
| `settings` | `created_at`, `updated_at` | timestamp                  | yes  |                   |                                                    |

Tax rates and number sequences are tables owned by Catalogue and Platform
respectively and are designed in TASK-0008; their admin sections are listed
below.

## Application structure

### Settings classes and service

| Piece                                | Location                                                      | Contract                                                                                                                                                                                                                         |
| ------------------------------------ | ------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Settings group class (one per group) | owning module `Data/Settings/<Name>Settings.php`              | Implements Platform `Contracts\SettingsGroup`: `static group(): string`, `static defaults(): array`, `static rules(): array`, `static fromArray(array): static`, `toArray(): array`. Final class with readonly typed properties. |
| Settings reader                      | Platform `Contracts\Settings`                                 | `get(class-string<T>): T` (template-typed). Merges stored payload over `defaults()`; unknown stored keys are ignored.                                                                                                            |
| Settings writer                      | Platform `Actions\UpdateSettings`                             | `handle(?User $actor, class-string<SettingsGroup> $group, array $validated): void`. Transaction: save row, record audit diff (DES-0003), then after commit forget the cache and dispatch `SettingsUpdated($group)`.              |
| Cache                                | key `platform:settings` (install cache prefix applies)        | `rememberForever` of all rows; scoped (per request / per job) memo on top. Forgotten after commit on write.                                                                                                                      |
| Config overrides                     | Platform `Http/Middleware/ApplyBrandConfig` + `Queue::before` | Sets `app.name`, `mail.from.name`, mail reply-to and `App::setLocale()` from settings. Falls back to `.env` values if the `settings` table does not exist yet (fresh install).                                                   |

Rules:

- Brand, regional and business values are read only through `Settings`.
  `config('app.name')` is used only by the fallback inside Platform; a
  `qa-lead` review item and a grep check enforce it.
- `MAIL_FROM_ADDRESS` stays in `.env` (it must match the verified sending
  domain, ADR-0004 section 3); the from-name and reply-to come from settings.
- Every outgoing mail and notification is queued, so the `Queue::before`
  override covers them.

### Phase 1 settings groups

Defaults below are generic; the pack and `crm:install` set the client's
values (TASK-0005).

| Group                               | Owner     | Fields (type)                                                                                                                                                                                                             | Default                                       |
| ----------------------------------- | --------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------- |
| `platform.brand`                    | Platform  | `display_name` (string 60), `logo_path`, `logo_dark_path`, `icon_path` (square source), `favicon_path`, `pwa_icon_paths` (generated), `primary_colour`, `primary_colour_dark` (nullable), `accent_colour` (hex `#RRGGBB`) | name from `APP_NAME`; neutral starter colours |
| `platform.business`                 | Platform  | `legal_name`, `trading_name`, `address` (lines, locality, region, postcode, country ISO-2), `phone`, `email`, `website`, `identifiers` (list of `{label, value, show_on_documents}`)                                      | empty                                         |
| `platform.regional`                 | Platform  | `locale` (BCP 47, for example `en-AU`), `timezone` (IANA), `currency` (ISO 4217), `date_format`, `time_format` (12h/24h), `week_starts_on` (0-6), `business_days` (list 1-7)                                              | `en`, `UTC`, required at install, ...         |
| `platform.email`                    | Platform  | `from_name` (defaults to display name), `reply_to` (nullable email), `footer_text`                                                                                                                                        | display name, null, empty                     |
| `platform.modules`                  | Platform  | `states` (map module key -> bool)                                                                                                                                                                                         | each module's `enabledByDefault()`            |
| `catalogue.tax`                     | Catalogue | `prices_include_tax` (bool), `rounding` (`per_line` / `per_document`), `default_tax_rate_id`; the rates themselves are rows in the tax-rate table (TASK-0008)                                                             | false, `per_line`, null                       |
| `platform.numbering` (section only) | Platform  | Patterns and next numbers of the registered sequences (quote, invoice, ...) stored in the number-sequence table (TASK-0008); this section edits them                                                                      | per sequence                                  |
| `billing.payment_terms`             | Billing   | `due_days` (int), `terms_text`, `bank_details` (list of `{label, value}`), `document_title` (for example "Tax invoice"), `invoice_footer`                                                                                 | 14, empty, empty, "Invoice", empty            |

Labelled lists (`identifiers`, `bank_details`) keep the core free of
country-specific columns such as ABN or BSB (ADR-0004 section 3).

### Branding delivery to the frontend

**Shared props** (`HandleInertiaRequests::share`):

| Prop          | Shape                                                                                                                                     | When                         |
| ------------- | ----------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------- |
| `brand`       | `{ name, logoUrl, logoDarkUrl, iconUrl, faviconUrl }` (URLs nullable; frontend falls back to the starter logo)                            | every page, including guests |
| `regional`    | `{ locale, timezone, currency, dateFormat, timeFormat, weekStartsOn }`                                                                    | every page                   |
| `navigation`  | `{ main: NavigationGroup[], user: NavigationItem[], hasAdmin: boolean }` built on the server, filtered by enabled modules and permissions | signed-in pages              |
| `modules`     | `string[]` of enabled module keys                                                                                                         | signed-in pages              |
| `auth`        | unchanged here; permission names are added by DES-0003                                                                                    | signed-in pages              |
| `sidebarOpen` | unchanged                                                                                                                                 | every page                   |

The existing `name` prop is replaced by `brand.name` (TASK-0022 updates its
uses and `resources/js/types/global.d.ts`). Types live in
`resources/js/types/platform.ts` (DES-0001 folder rule).

**CSS variables.** The root view renders a `<style id="brand-tokens">` block
after the Vite CSS tags, so it overrides `app.css` without a rebuild:

| Brand setting                               | CSS variables set                                                    |
| ------------------------------------------- | -------------------------------------------------------------------- |
| `primary_colour`                            | `--primary`, `--ring`, `--sidebar-primary`, `--chart-1` (in `:root`) |
| `primary_colour_dark` (or `primary_colour`) | same variables inside `.dark`                                        |
| computed foreground of primary              | `--primary-foreground`, `--sidebar-primary-foreground`               |
| `accent_colour`                             | new `--brand-accent` and computed `--brand-accent-foreground`        |

`app.css` gains `--color-brand-accent` and `--color-brand-accent-foreground`
in `@theme` (Tailwind classes `bg-brand-accent`, `text-brand-accent-foreground`).
Foregrounds are black or white, whichever has the higher WCAG contrast; this
always reaches at least 4.5:1, which meets the REQ-0001 accessibility rule.
Colours are validated as `#RRGGBB` and output as hex.

**Images.** Stored on the disk named by `config('filesystems.brand_disk')`
(default `public`; object storage from S2) under `brand/<content-hash>.<ext>`,
so URLs change when the file changes and can be cached as immutable.
Uploads: PNG/WebP/JPEG, at most 2 MB; the square icon at least 512 x 512 px.
Platform `Actions\StoreBrandImage` saves the file and, for the icon,
generates `favicon` 48 px, `apple-touch` 180 px and PWA 192/512 px PNGs with
GD, then calls `UpdateSettings`. Old files are deleted after commit.

**Root view** (`resources/views/app.blade.php`): `<html lang>` from
`regional.locale`; `<title>` fallback from `brand.name`; favicon,
apple-touch-icon and manifest links from brand settings (falling back to the
existing `public/` files); `<meta name="theme-color">` from the primary
colour.

**PWA manifest.** Platform route `GET /manifest.webmanifest` (public, no
auth, `Cache-Control` with ETag from the settings `updated_at`) returns:
`name` and `short_name` (display name, short name truncated to 12
characters), `icons` (192 and 512 px generated PNGs, `purpose: any
maskable`), `theme_color` (primary), `background_color` (white),
`display: standalone`, `start_url: /dashboard`, `scope: /`. The service
worker is TASK-0035.

### Registries

All three are Platform contracts, bound as singletons and filled in each
module provider's `boot()`. Extensions call the same methods. Registries
live in memory per process (no cache needed; they are cheap to build).

**Module registry** (`Contracts\ModuleRegistry`):

| Method                                              | Purpose                                                                                   |
| --------------------------------------------------- | ----------------------------------------------------------------------------------------- |
| `register(class-string<ModuleDefinition>)`          | Called by each module provider                                                            |
| `all()`, `get(key)`                                 | Definitions                                                                               |
| `isEnabled(key)`, `enabled()`                       | Core modules always enabled; others from `platform.modules` or `enabledByDefault()`       |
| `blockersForDisable(key)`, `blockersForEnable(key)` | Enabled modules with an H edge to it / its H dependencies that are disabled (DES-0001 D6) |

`ModuleDefinition` (static methods, readable without booting, as the
architecture tests need): `key()`, `label()`, `description()`, `icon()`,
`isCore()`, `enabledByDefault()`, `dependencies()` returning
`array<string, DependencyKind>` (`Hard`, `Guarded`, `Event`).

**Navigation registry** (`Contracts\NavigationRegistry`):
`add(NavigationItem)`, `forUser(User): NavigationTree`.

| `NavigationItem` field | Meaning                                                                                                              |
| ---------------------- | -------------------------------------------------------------------------------------------------------------------- |
| `key`                  | Unique, `<module-key>.<name>`                                                                                        |
| `label`                | Display text (packs may relabel later through settings; Phase 1 uses the code label)                                 |
| `route`                | Route name; the URL is built with `route()` on the server                                                            |
| `icon`                 | Lucide icon name from the frontend icon map (`resources/js/lib/icons.ts`); unknown names fall back to a default icon |
| `area`                 | `main`, `user` (user menu) or `admin`                                                                                |
| `group`, `order`       | Grouping and sort order                                                                                              |
| `module`               | Owning module key; hidden when the module is disabled                                                                |
| `permission`           | Permission name required (nullable = any signed-in user)                                                             |

`forUser()` filters by module enabled and `$user->can($permission)`.
Hard-coded items in `app-sidebar.tsx`/`app-header.tsx` are replaced by the
shared `navigation` prop (TASK-0018, TASK-0021).

**Settings-section registry** (`Contracts\SettingsSectionRegistry`):
`add(SettingsSection)`, `forUser(User)`, `get(key)`.

| `SettingsSection` field   | Meaning                                                                                     |
| ------------------------- | ------------------------------------------------------------------------------------------- |
| `key`                     | Same as the group key it edits, for example `platform.brand`                                |
| `module`                  | Owning module key                                                                           |
| `label`, `group`, `order` | Admin menu placement (groups below)                                                         |
| `settingsClass`           | `class-string<SettingsGroup>`, or null for sections backed by tables (numbering, tax rates) |
| `page`                    | Inertia page, for example `platform/admin/settings/brand`                                   |
| `permission`              | `<module-key>.settings.update`                                                              |

Every section also appears in the admin navigation automatically.

### Admin panel

| Aspect     | Design                                                                                                                                                                                                                                                                                                                                                                                                               |
| ---------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| URLs       | `/admin` (redirects to the first section the user may open), settings at `/admin/<module-key>/settings/<group>` (for example `/admin/platform/settings/brand`), other admin pages at `/admin/<module-key>/<page>` registered by the owning module                                                                                                                                                                    |
| Routes     | Platform registers `admin.settings.edit` / `admin.settings.update` generically; the controller resolves the section from the registry, returns 404 if its module is disabled, and authorises its permission                                                                                                                                                                                                          |
| Middleware | `web`, `auth`, `verified`, plus an `admin` group middleware that shares `adminNavigation` (sections and admin items the user may open)                                                                                                                                                                                                                                                                               |
| Pages      | `resources/js/pages/<module-key>/admin/...`; `app.tsx` maps names containing `/admin/` to `[AppLayout, AdminLayout]` (admin side menu from `adminNavigation`: a search field and groups of which one is open at a time)                                                                                                                                                                                              |
| Groups     | `general` (brand, business, regional, email), `access` (users, invitations, roles, teams - DES-0003), `modules`, `sales` (pipelines, lost reasons, task types), `leads` (sources, channels, assignment, scoring), `scheduling` (technicians, vehicles, hours), `commerce` (tax, numbering, payment terms), `communications` (templates), `integrations` (connections - DES-0004), `system` (audit log), `extensions` |
| Save flow  | Generic `UpdateSettingsSectionRequest` takes its rules from the section's settings class; controller calls `UpdateSettings`; redirect back with `Inertia::flash('toast', ...)`                                                                                                                                                                                                                                       |
| Who        | Owner and Admin by default (role templates in DES-0003); Accounts may get `billing.settings.update` through the matrix                                                                                                                                                                                                                                                                                               |

**Modules page** (`/admin/platform/modules`): lists every registered module
with label, description, core badge and dependencies. Platform
`Actions\SetModuleEnabled`:

1. refuses for core modules;
2. on disable, refuses while `blockersForDisable()` is not empty, naming the
   modules to switch off first; on enable, refuses while
   `blockersForEnable()` is not empty;
3. updates `platform.modules` through `UpdateSettings` (audited);
4. dispatches `ModuleEnabled` / `ModuleDisabled`.

Effect of a disabled module (ADR-0009 section 5): its routes return 404 via
`module:<key>`, its navigation items and settings sections disappear, its
abilities are denied (DES-0003), its queued listeners do not queue
(`shouldQueue()` checks `ModuleRegistry::isEnabled`), and its scheduled tasks
skip (`->when(...)`). Data is kept.

## Request / data flow

```mermaid
sequenceDiagram
  participant B as Browser
  participant MW as ApplyBrandConfig + HandleInertiaRequests
  participant S as Settings (memo -> cache -> DB)
  participant C as SettingsController
  participant U as UpdateSettings
  B->>MW: GET any page
  MW->>S: get(Brand/Regional/Email settings)
  MW-->>B: page + shared brand, regional, navigation; brand-tokens style
  B->>C: PUT /admin/platform/settings/brand
  C->>C: authorize platform.settings.update, validate rules()
  C->>U: handle(actor, BrandSettings, validated)
  U->>U: save row, audit diff (transaction)
  U-->>S: after commit: forget platform:settings
  C-->>B: redirect back + toast
```

## Authorization & tenancy

- No tenancy (ADR-0004); settings are install-wide.
- Permissions registered by Platform (full list in DES-0003):
  `platform.settings.update`, `platform.module.update`; other modules
  register `<module-key>.settings.update` for their sections.
- Settings reads need no permission (brand and regional values are public on
  every page); settings pages and writes need the section permission.
- The manifest route and brand images are public by design.
- Every write is audited with before/after values (DES-0003); settings carry
  no secrets (S5), so no redaction is needed.

## Performance & scale

- One cache read per request or job for all settings (S4); DB query only on a
  cache miss. Payload is small (a few KB).
- Navigation is built per request from in-memory registries plus permission
  checks (spatie's permission cache), with no extra queries.
- Brand images are immutable, content-hashed URLs; object storage from S2
  (ADR-0004 section 6) needs only a disk change.
- The manifest is cached by the browser and revalidated by ETag.

## Open questions

- None blocking. Pack-specific defaults (locale, currency, business days)
  are decided in TASK-0005.

## Amendment 2026-12-14: Platform tax, payment terms and numbering

Added by `software-architect` on 2026-12-14 after the user's decision on
[TASK-0016](../tasks/TASK-0016-settings-service-brand-settings.md). The
sections above are kept as written; where they disagree with this section,
this section applies.

**Why.** TASK-0016 (M0) must provide tax rates with the inclusive flag,
payment terms with bank details, and numbering patterns. The approved
owners, Catalogue and Billing, are built in M2, and Billing hard-depends on
about ten other modules, so neither can be scaffolded early. The old
placement also broke a module boundary: DES-0009 M9 makes deal values
(Pipelines, core) follow `catalogue.tax.prices_include_tax`, but the
DES-0001 matrix forbids Pipelines -> Catalogue (D7: no core-to-optional
H edge). Every module that reads these values already has an H edge to
Platform.

### Decisions

| #   | Decision                                                                                                                                                                                                                                                                        | Why                                                                                                                                                                                                                                                                                                                                                                      |
| --- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| P1  | **Platform owns the groups `platform.tax` and `platform.payment_terms`** (`Data\Settings\TaxSettings`, `Data\Settings\PaymentTermsSettings`), built in TASK-0016.                                                                                                               | User decision 2026-12-14; needed from M0; deal values (core) need the tax basis.                                                                                                                                                                                                                                                                                         |
| P2  | **Tax rates are a keyed list inside `platform.tax`**, not rows of a `tax_rates` table. Catalogue items and document lines store the rate's `key` plus the existing name and percent snapshots (DES-0009 T2).                                                                    | A handful of rates per install; one atomic, audited save; no M0 migration; Platform needs no knowledge of the tables that reference rates.                                                                                                                                                                                                                               |
| P3  | **Rate keys are permanent and a rate's percent never changes.** A rate is archived, never removed; a new percent is a new key. Names and order may change (documents hold snapshots).                                                                                           | Replaces DES-0009's "a rate used by any document line cannot be edited", which Platform could only check by reading Catalogue, Quotes and Billing tables.                                                                                                                                                                                                                |
| P4  | **New optional contract `Contracts\GuardsSettingsChanges`**: `static guardChanges(array $before, array $after): void`, throwing `ValidationException` keyed by field path. `Actions\UpdateSettings` calls it after `rules()` passes, inside the transaction that locks the row. | Rules that compare stored and new values (P3, and later the DES-0009 M1 currency lock) without a per-group controller or Action.                                                                                                                                                                                                                                         |
| P5  | **Bank details are not secrets: they are stored unencrypted** in `platform.payment_terms`, and S5 stays true. Their integrity is protected instead: own permission (P7), password confirmation (P8), full before/after audit.                                                   | They are printed on every invoice and copied into every issued invoice's `seller` snapshot (DES-0011), so encrypting the settings copy protects nothing. The real risk is a changed account number that redirects customer payments (invoice fraud).                                                                                                                     |
| P6  | **Numbering patterns stay in the `number_sequences` table** (DES-0009, owner Platform as before), not in a settings group. The table, `NumberSequenceRegistry`, `NextNumber` and the numbering section stay in M2 (plan rows 70 and 75); no numbering table is built in M0.     | Pattern, counter and reset period form one row, locked per document for gap-free numbers (T5). As a settings group, every issued number would rewrite and lock the one settings row and flush the install-wide settings cache. Nothing issues numbers before Quotes (M2), and sequences are registered by Quotes and Billing, so an M0 table would have nothing to show. |
| P7  | **New Platform permission `platform.commerce_settings.update`** ("Edit commerce settings": tax, payment terms and bank details, numbering), default roles `admin` and `accounts`. `platform.settings.update` keeps brand, business, regional, email, documents and modules.     | Keeps DES-0011's default that Accounts may edit payment terms (it held `billing.settings.update`) without giving Accounts the brand settings.                                                                                                                                                                                                                            |
| P8  | **`SettingsSection` gains `confirmsPassword`** (bool, default false). When true, the generic settings controller sends `edit` and `update` to Fortify's `password.confirm` unless the password was confirmed within `auth.password_timeout`. True for `platform.payment_terms`. | A stolen or unattended session cannot change the bank details without the password.                                                                                                                                                                                                                                                                                      |

### `platform.tax` (`Data\Settings\TaxSettings`)

Implements `SettingsGroup` and `GuardsSettingsChanges`. The rounding enum is
`Enums\TaxRounding` (`PerLine` = `per_line`, `PerDocument` =
`per_document`).

| Field                | Type and validation                                                                                                                                                     | Default                                              | Used for                                                                                                                               |
| -------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------- |
| `prices_include_tax` | boolean, required                                                                                                                                                       | `false`                                              | DES-0009 M9 basis (catalogue prices, deal values, entered totals); snapshot on quotes and invoices (T2)                                |
| `rounding`           | `TaxRounding`, required                                                                                                                                                 | `per_line`                                           | Calculator step 4 (DES-0009); snapshot `tax_rounding`                                                                                  |
| `tax_label`          | string, required, 1-30 characters                                                                                                                                       | `Tax`                                                | The tax's generic name on screens and documents: column heading, "Total {label}", "Prices include {label}" (`GST`, `VAT`, `Sales tax`) |
| `rates`              | list, required, 1-30 entries (archived ones included), in display order                                                                                                 | one rate: `exempt`, "No tax", `0.0000`, not archived | Rates offered for catalogue items and document lines                                                                                   |
| `rates.*.key`        | string, required, `^[a-z][a-z0-9_]*$`, at most 64, distinct                                                                                                             | -                                                    | Stored in `catalogue_items` and document lines (`tax_rate_key`, string(64))                                                            |
| `rates.*.name`       | string, required, at most 100                                                                                                                                           | -                                                    | Printed per line and per rate group; snapshot `tax_name` (string(100))                                                                 |
| `rates.*.percent`    | string, required, `^\d{1,3}(\.\d{1,4})?$`, 0 to 100; saved normalised to four decimals (`"10.0000"`) with `BcMath\Number`; never a JSON number (no floats, DES-0009 M4) | -                                                    | Calculator; snapshot `tax_percent` (`decimal(7, 4)`)                                                                                   |
| `rates.*.archived`   | boolean, required                                                                                                                                                       | `false`                                              | Archived rates are not offered for new items or lines; existing references keep working                                                |
| `default_rate_key`   | string, required, at most 64                                                                                                                                            | `exempt`                                             | Rate for new lines, and for catalogue items whose `tax_rate_key` is null (replaces `default_tax_rate_id`)                              |

`guardChanges()` refuses the save when:

1. a key present before is missing after (error on `rates`: "archive the
   rate instead of removing it");
2. an existing key's `percent` changed (error on `rates.<index>.percent`:
   "archive this rate and add a new one");
3. `default_rate_key` does not name a rate that exists and is not archived
   (so at least one active rate always exists).

Helpers on the class: `activeRates()`, `rate(string $key): ?array`,
`defaultRate(): array`. Worst-case payload is about 7 KB, well inside the
one cached settings entry (S4).

### `platform.payment_terms` (`Data\Settings\PaymentTermsSettings`)

| Field            | Type and validation                                                                                | Default   | Used for                                               |
| ---------------- | -------------------------------------------------------------------------------------------------- | --------- | ------------------------------------------------------ |
| `due_days`       | integer, required, 0-365 (0 = due on receipt)                                                      | `14`      | `invoices.due_date = issue_date + due_days` (DES-0011) |
| `terms_text`     | nullable string, at most 2,000, plain text (line breaks kept)                                      | null      | Printed on invoices                                    |
| `bank_details`   | list, 0-8 entries of `{label, value}`; `label` required, at most 50; `value` required, at most 100 | `[]`      | Printed on invoices (below)                            |
| `document_title` | string, required, at most 100 (fits `invoices.title`, string(100))                                 | `Invoice` | Invoice title, for example "Tax invoice"               |
| `invoice_footer` | nullable string, at most 1,000                                                                     | null      | Printed at the foot of invoices                        |

How they print: at issue, Billing copies the title, terms text and bank
details into the invoice's snapshot columns (`invoices.title`,
`invoices.seller`, DES-0011), and the core `billing.invoice` view prints
the snapshot on the PDF and the public invoice page, so later edits never
change an issued invoice. Bank details print only when the list is not
empty, one `label: value` line per entry in list order, in the payment
block next to the terms text. Core quote and receipt views do not print
them; the document data passes the payment terms to every view, so a pack
or extension view (DES-0009 view order) may add them to quotes. The
labelled list keeps country-specific names (BSB, IBAN, sort code, SWIFT)
out of the core (ADR-0006).

Sensitivity (P5): not a secret, stored unencrypted; the audit entry keeps
the full before and after values, which an investigation of a changed
account needs; editing needs `platform.commerce_settings.update` and a
recent password confirmation (P8).

### Numbering (P6)

- `number_sequences` keeps the DES-0009 schema, conventions and locking
  notes unchanged. Owner: Platform (as in DES-0001 D10 and DES-0009). Its
  migration lives in `app/Modules/Platform/Database/Migrations/` and is
  built with plan row 70 (M2, database-engineer).
- Plan row 75 (M2) builds `NumberSequenceRegistry`, `NextNumber`, the
  admin Action `UpdateNumberSequence` (pattern, reset period, raise
  `next_number` only, rendered-length check, audited) and registers the
  table-backed section `platform.numbering` (`settingsClass` null,
  permission `platform.commerce_settings.update`). Its admin page comes
  with the M2 commerce UI; `project-manager` places it.
- TASK-0016 no longer covers numbering, and TASK-0021 builds only the tax
  and payment-terms sections of the `commerce` group in M0.

### Admin sections (`commerce` group)

| Section key              | Settings class         | Page                                    | Permission                          | `confirmsPassword` | Built in         |
| ------------------------ | ---------------------- | --------------------------------------- | ----------------------------------- | ------------------ | ---------------- |
| `platform.tax`           | `TaxSettings`          | `platform/admin/settings/tax`           | `platform.commerce_settings.update` | no                 | TASK-0021 (M0)   |
| `platform.payment_terms` | `PaymentTermsSettings` | `platform/admin/settings/payment-terms` | `platform.commerce_settings.update` | yes                | TASK-0021 (M0)   |
| `platform.numbering`     | null (table-backed)    | `platform/admin/numbering`              | `platform.commerce_settings.update` | no                 | plan row 75 (M2) |

All three belong to module `platform`, so they show even when Catalogue,
Quotes or Billing are switched off; the tax settings still matter then,
because deal values follow `prices_include_tax`.

### Install and packs

- `crm:install --tax-label=<label> --tax-rate=<percent>
  [--prices-include-tax]` writes `platform.tax`: `tax_label` = label; rates
  `standard` (name = label, percent = rate) and `exempt` (0%, name from the
  pack, core default "No tax"); `default_rate_key` = `standard`;
  `prices_include_tax` from the flag. Without the flags the core defaults
  apply.
- The pack `tax_rates` section (DES-0006) is dropped; packs set tax values
  through `settings` items for `platform.tax.*`, seeded with the settings
  group (TASK-0027, M0). The pack `sequences` section is unchanged (plan
  row 75).

### Readers and module boundaries

Catalogue (default rate, import by rate key or name, calculator input),
Quotes and Billing (line rates and snapshots, due date, invoice content)
and Pipelines (M9 basis of deal values) read
`Contracts\Settings::get(TaxSettings::class)` and
`get(PaymentTermsSettings::class)`. The classes are in Platform's public
`Data` folder. The DES-0001 matrix already gives all four an H edge to
Platform, so no edge is added, and the Pipelines -> Catalogue read that the
old placement implied disappears. Writers are only `UpdateSettings` (admin
sections, `crm:install`, pack seeding).

### Knock-on changes (amending notes added 2026-12-14)

| Design   | Change                                                                                                                                                                                                                             |
| -------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| DES-0001 | D11: Catalogue keeps the money/tax calculator; tax rates are Platform settings. Platform's public surface gains `TaxSettings`, `PaymentTermsSettings`, `TaxRounding`, `GuardsSettingsChanges`; Catalogue's "tax rates" query goes. |
| DES-0003 | Platform permission `platform.commerce_settings.update` (default `admin`, `accounts`).                                                                                                                                             |
| DES-0006 | Install tax flags write `platform.tax`; the pack `tax_rates` section is replaced by `settings` items.                                                                                                                              |
| DES-0009 | No `tax_rates` table; `tax_rate_id` columns become `tax_rate_key`; `catalogue.tax` is `platform.tax`; tax and numbering use `platform.commerce_settings.update`; Catalogue's tax permissions and morph alias go.                   |
| DES-0011 | `billing.payment_terms` is `platform.payment_terms`; `invoice_lines.tax_rate_key`; Accounts edit payment terms through `platform.commerce_settings.update`.                                                                        |

### Implementation guidance

- **TASK-0016 (backend-developer):** `Data\Settings\TaxSettings`,
  `Data\Settings\PaymentTermsSettings`, `Enums\TaxRounding`,
  `Contracts\GuardsSettingsChanges` and the call in `UpdateSettings`;
  register `platform.commerce_settings.update` in
  `PlatformServiceProvider::platformPermissions()` (TASK-0017's list) with
  default roles `admin` and `accounts`. Tests: defaults on a fresh install,
  validation limits, guard rules 1-3, percent normalisation (string in,
  `"10.0000"` stored, floats rejected), audit entry with full bank details.
- **TASK-0021 (frontend-developer):** the two M0 sections and the
  `confirmsPassword` redirect in the generic settings controller.
- **TASK-0027:** the install flags and pack `settings` items above.
- **M2 rows 70, 73, 77, 81:** `tax_rate_key` columns per the DES-0009 and
  DES-0011 amending notes; row 75: numbering per P6.

### Open questions (amendment)

1. **Lock `prices_include_tax` once money values exist**, like the currency
   (DES-0009 M1)? Recommended: yes, because flipping it silently re-reads
   every stored catalogue price and deal value in the other basis. With P4
   it is a small guard. Needs the user's decision.
2. **Email all Owners when `bank_details` changes?** Recommended: yes, as a
   queued security mail sent by Platform itself (like Fortify's account
   mails), since Notifications sits above Platform. Needs the user's
   approval; not part of TASK-0016.
3. **`database-engineer`** confirms the `tax_rate_key` columns (string(64),
   no foreign key, no index; lines are always read through their document)
   before plan row 70.
   **Answered 2026-12-23 ([TASK-0085](../tasks/TASK-0085-communications-catalogue-schema.md)):**
   confirmed. No page looks items or lines up by rate, and a rate is never
   deleted, so neither an index nor a foreign key would be used.

### User decisions 2026-12-14: locks and bank details alert

Recorded by `software-architect` on 2026-12-14. The user approved this
amendment as designed and chose the recommended answer to open questions
1 and 2 above, which are now resolved as follows. Question 3 was answered on
2026-12-23, see above.

#### P9: money locks on `currency` and `prices_include_tax`

One mechanism serves both locks (and replaces the unspecified "settings
guard" of DES-0009 M1):

| Piece                                      | Design                                                                                                                                                                                                                                                                                                                    |
| ------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `Contracts\StoresMoneyValues`              | Implemented by one Query class in each module that stores money: `hasStoredMoneyValues(): bool`. The module runs its own query (one `exists()` per table), so Platform never reads another module's tables.                                                                                                               |
| `Contracts\MoneyValueRegistry` (singleton) | `register(class-string<StoresMoneyValues>)`, `anyStored(): bool` (stops at the first `true`). Modules register from their provider's `boot()` whether or not they are enabled, because a disabled module keeps its data.                                                                                                  |
| Registrations                              | Pipelines: `deals.value` not null (plan row 42, M1). Catalogue: any item (plan row 73). Quotes: any quote (row 77). Billing: any invoice (row 81). Payments: any payment (M2). A module that later stores money registers in the same way.                                                                                |
| Guards (`GuardsSettingsChanges`, P4)       | `RegionalSettings`: when `currency` was not null and changes, and `anyStored()` is true, refuse with an error on `currency`. `TaxSettings`: when `prices_include_tax` changes and `anyStored()` is true, refuse with an error on `prices_include_tax`. The registry is asked only when the locked field actually changes. |
| Message                                    | "This can no longer be changed because amounts have already been recorded." The field names the reason; there is no override in Phase 1. Changing either value later needs a designed data migration.                                                                                                                     |
| Admin pages                                | The `platform.regional` and `platform.tax` edit pages get a `moneyValuesStored` prop (computed only on those pages) and show the locked field read-only with the same explanation. The server guard stays the authority.                                                                                                  |
| Concurrency                                | The guard runs inside the settings transaction but does not lock other modules' tables, so a first amount saved in the same instant could slip past it. Accepted: both values are set at install and changed only rarely, by an admin.                                                                                    |

**What M0 enforces:** M0 builds the contract, the registry, both guards
and the read-only display, with tests that register a fake
`StoresMoneyValues`. No module registers a money store in M0 (no money
tables exist yet), so `anyStored()` is false and both fields stay
editable, which is correct because nothing can be mis-labelled yet. The
lock first takes effect in M1, when Pipelines registers deal values.
`project-manager` decides whether this goes into TASK-0016 or a follow-up
M0 task.

#### P10: Owners' email when bank details change

| Aspect     | Design                                                                                                                                                                                                                                                                                                                                                                                                                                                                                                             |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Trigger    | `Events\SettingsUpdated` for group `platform.payment_terms` with `bank_details` among the changed keys, whoever made the change (a user, `crm:upgrade` or a pack).                                                                                                                                                                                                                                                                                                                                                 |
| Event data | `SettingsUpdated` gains two optional fields, `?int $actorId` and `?int $auditLogId` (the id of the `AuditLog` that `RecordAudit` returned), both defaulting to null so existing dispatches stay valid. The queued job therefore carries ids only, never bank details.                                                                                                                                                                                                                                              |
| Sender     | Platform queued listener `Listeners\SendBankDetailsChangedAlert` (queue `notifications`, 3 tries, backoff 60 s and 300 s), sending the mail-only Laravel notification `Notifications\BankDetailsChanged`. It does not use the Notifications module, which sits above Platform. Brand values apply through S6.                                                                                                                                                                                                      |
| Recipients | Every **active Owner**: users holding the `owner` role (DES-0003) whose `deactivated_at` is null, including the person who made the change if they are an Owner. Other roles do not get it. If there is no active Owner, the listener logs a warning and sends nothing.                                                                                                                                                                                                                                            |
| Content    | Subject "Bank details changed - {brand name}". Body: who changed them (name and email, or "System (upgrade or pack)"), when (install timezone and formats), the IP address from the audit entry when there is one, and one line per entry marked added, removed or changed, with its label in full and its values masked. A button opens the payment-terms section, a link opens the audit entry, and a closing line says: "If you did not expect this change, check the bank details before any invoice is sent." |
| Masking    | Each value is shown as `…` followed by its last 4 characters (values of 4 characters or fewer are shown as `…` only); a changed entry shows the old and new masked values. Why: email is stored and forwarded outside the install, and anyone reading a mailbox should not learn a full new account. The last 4 characters are enough to recognise the change, and the full values stay in the audit log and on the admin page, both behind permissions.                                                           |
| Failure    | The listener runs from the queue after the settings transaction has committed (the event is dispatched after commit), so a mail or queue failure can never block or roll back the save. Failed attempts retry, then go to `failed_jobs` with an error log entry. The audit entry stays the record of the change. A test asserts that the save succeeds when the mail transport throws.                                                                                                                             |
| Audit      | Unchanged: the `platform.setting.updated` entry keeps full before and after values. `bank_details` must stay off the audit secret-name list (`RecordAudit::SECRET_NAME_WORDS`), including when REV-0004 finding 3 widens that list.                                                                                                                                                                                                                                                                                |

The listener, notification and event fields are Platform code in M0.
Like P9, `project-manager` places them in TASK-0016 or a follow-up task.
