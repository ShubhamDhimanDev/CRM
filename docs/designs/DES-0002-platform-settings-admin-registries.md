---
id: DES-0002
title: Platform settings, branding delivery, admin panel and registries
type: design
status: approved
owner: software-architect
area: cross-cutting
created: 2026-12-10
updated: 2026-12-11
related:
    [
        TASK-0002,
        REQ-0001,
        PLAN-0001,
        DES-0001,
        ADR-0004,
        ADR-0005,
        ADR-0006,
        ADR-0007,
        ADR-0009,
    ]
amended_by: [DES-0009, DES-0011, TASK-0014]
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

| Aspect     | Design                                                                                                                                                                                                                                                                                                                         |
| ---------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| URLs       | `/admin` (redirects to the first section the user may open), settings at `/admin/<module-key>/settings/<group>` (for example `/admin/platform/settings/brand`), other admin pages at `/admin/<module-key>/<page>` registered by the owning module                                                                              |
| Routes     | Platform registers `admin.settings.edit` / `admin.settings.update` generically; the controller resolves the section from the registry, returns 404 if its module is disabled, and authorises its permission                                                                                                                    |
| Middleware | `web`, `auth`, `verified`, plus an `admin` group middleware that shares `adminNavigation` (sections and admin items the user may open)                                                                                                                                                                                         |
| Pages      | `resources/js/pages/<module-key>/admin/...`; `app.tsx` maps names containing `/admin/` to `[AppLayout, AdminLayout]` (admin side menu from `adminNavigation`)                                                                                                                                                                  |
| Groups     | `general` (brand, business, regional, email), `access` (users, invitations, roles, teams - DES-0003), `modules`, `sales` (pipelines, lost reasons, sources, assignment), `commerce` (tax, numbering, payment terms), `communications` (templates), `integrations` (connections - DES-0004), `system` (audit log), `extensions` |
| Save flow  | Generic `UpdateSettingsSectionRequest` takes its rules from the section's settings class; controller calls `UpdateSettings`; redirect back with `Inertia::flash('toast', ...)`                                                                                                                                                 |
| Who        | Owner and Admin by default (role templates in DES-0003); Accounts may get `billing.settings.update` through the matrix                                                                                                                                                                                                         |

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
