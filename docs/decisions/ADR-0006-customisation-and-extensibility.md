---
id: ADR-0006
title: Customisation and extensibility - universal core, packs, per-client extensions
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0003, ADR-0004, ADR-0005, ADR-0007, ADR-0008, ADR-0009]
superseded_by:
tags: [architecture, extensibility, packs, customisation, white-label]
---

# ADR-0006: Customisation and extensibility - universal core, packs, per-client extensions

## Context

ADR-0003 Q2 asked whether clients get bespoke code. On 2026-12-10 the user
answered: **start universal (configuration and packs), but leave room for
per-client custom code.** With single-brand installs
([ADR-0004](ADR-0004-single-brand-install-deployment.md)) the requirements
are:

1. Every client runs the same core release; the core stays product-agnostic.
2. A client can get custom code **without forking the core**.
3. One client's custom code is **never shipped to other clients' installs**.
4. Core updates still apply cleanly to every install.
5. Works on a manually deployed VPS
   ([ADR-0007](ADR-0007-mysql-production-vps-hosting.md)).

The order of preference for any client need is: **configuration** (settings,
custom fields, pipelines, templates, automation rules) -> **industry pack**
-> **client extension** -> **core change** (when the need is generic).

## Options considered

1. **Per-client git branch or fork of the core.**
    - Pros: unlimited freedom, no extension API needed.
    - Cons: every core release is a merge per client; edits to core files
      cause conflicts and silent drift; N codebases to test. Fails
      requirement 4 over time.
2. **Client modules inside the core repository, switched on by config.**
    - Pros: simplest; one CI.
    - Cons: every install receives every client's code (fails requirement 3);
      invites `if ($client)` leaks into the product.
3. **Core as a Composer package plus a thin per-client Laravel app.**
    - Pros: textbook isolation.
    - Cons: the core is an Inertia/React application, not a library. Vite
      build, pages, layouts, Wayfinder, Fortify and config would all have to
      be published from a package. Large restructuring before the first
      client ships; N app repositories.
4. **Core stays the deployable; per-client extensions plug in through
   declared extension points** (chosen). An extension is a self-contained
   module owned by one client, delivered either as a drop-in folder or as a
   private Composer package.

| Criterion                         | 1 Fork | 2 In-repo | 3 Core package | 4 Extensions |
| --------------------------------- | ------ | --------- | -------------- | ------------ |
| No fork of core                   | no     | yes       | yes            | yes          |
| Client code not shipped to others | yes    | no        | yes            | yes          |
| Core updates apply cleanly        | no     | yes       | yes            | yes\*        |
| Effort before first client        | low    | low       | high           | low-medium   |
| Ops on a manual VPS               | medium | low       | medium         | low-medium   |

\* As long as extensions use only the declared extension points below.

## Decision

**Accepted by the user on 2026-12-10.** We will keep **one universal core**
and add per-client behaviour as **extensions** (option 4). Extensions are
built only when configuration and packs cannot express the need.

### 1. Two delivery forms, one mechanism

Both forms are supported; neither is mandatory. They differ only in where
the source comes from:

| Form                         | Source                                                                                              | Typical use                                              |
| ---------------------------- | --------------------------------------------------------------------------------------------------- | -------------------------------------------------------- |
| **Drop-in folder**           | Extension repository checked out at a pinned tag into `extensions/<Client>/`                        | Quick, client-only customisation                         |
| **Private Composer package** | Installed by Composer from the vendor's private Git repository (VCS repository) at a pinned version | Shared by several installs of one client, or larger code |

Every extension, in either form, has its own `composer.json`:

- `name`: `<vendor>/crm-ext-<client-slug>`; `type`: `crm-extension`.
- PSR-4 autoload `Extensions\<Client>\` -> `src/`.
- `extra.laravel.providers`: its service provider (Laravel package
  discovery registers it; no edit to `bootstrap/providers.php`).
- `extra.crm.core-majors`: the core majors it supports, for example
  `[5, 6]` ([ADR-0008](ADR-0008-release-versioning-support-policy.md)).
- `require`: its own Composer dependencies, if any.

Optional `package.json` (own npm dependencies) and
`resources/js/pages/` (own Inertia pages).

### 2. Per-install composition (native Composer, no plugin)

The core repository's `composer.json`, `composer.lock`, `package.json` and
`package-lock.json` are **never edited on an install**, so a core update
stays a clean checkout. Instead:

- `extensions/extensions.json` (git-ignored, per install) lists the
  install's extensions: package name, form (`path` or `vcs`), repository URL
  and pinned version/tag.
- A core command (working name `crm:extensions:compose`, a small
  dependency-free PHP script so it runs before `vendor/` exists) generates
  the git-ignored `composer.install.json` = core `composer.json` + the
  extensions' repositories (`path` for drop-in folders, `vcs` for packages)
    - their `require` entries. It also links each package-form extension into
      `extensions/<Client>/`, so every extension is reachable at the same path.
- Composer runs with Composer's native `COMPOSER` environment variable:
  `COMPOSER=composer.install.json composer install --no-dev`. Composer then
  uses the git-ignored `composer.install.lock`, seeded from the core
  `composer.lock`; extension packages are added with
  `composer update <extension packages> --with-dependencies`, which keeps
  every core-locked package at the core's version.
- Installs without extensions use plain `composer install`.
- The mechanism is confirmed by a short spike in the extension DES. Only if
  the spike fails do we fall back to `wikimedia/composer-merge-plugin`, which
  would be a new core dependency needing approval.

### 3. npm dependencies and frontend pages

- The core `package.json` declares npm workspaces `extensions/*` (native
  npm). An extension's `package.json` pins exact versions.
- The core Inertia resolver in `resources/js/app.tsx` gets a second glob for
  `extensions/*/resources/js/pages/**`. Extension pages are named
  `ext-<client-slug>/<page>`, so they never collide with core pages.
- The install builds its own frontend on deploy (`npm run build`), so
  extension pages and dependencies are bundled only into that install. The
  DES spike also confirms how `package-lock.json` stays clean per install
  (for example installing extension workspaces without writing the core
  lock).

### 4. Dependency conflict rules

- **Core wins.** An extension may add packages, but may not change the
  version of any package the core locks. If it needs a newer version of a
  core dependency, that is a core change (normal approval), not an
  extension change.
- Extensions must support the core's platform: PHP 8.4, Laravel 13 (for
  the core majors they declare).
- `crm:upgrade` refuses to upgrade when an installed extension does not list
  the target core major in `core-majors`
  ([ADR-0008](ADR-0008-release-versioning-support-policy.md)).
- A Composer resolution failure during deploy stops the deploy before
  migrations run.

### 5. Where extension repositories live and who owns them

- One private Git repository **per client extension**, in the vendor's
  (the user's) Git organisation, named `crm-ext-<client-slug>`. The
  Composer package name matches. Access is limited to the vendor's team.
- The **vendor owns the code** and licenses its use to the client (to be
  reflected in client contracts). Extensions never live in the core
  repository.
- Releases are semver tags on the extension repository; each install pins
  one tag in `extensions/extensions.json`. Deploy keys (read-only) give a
  server access to its client's extension repository only.
- Extension CI: check out a supported core tag, compose the extension, run
  core and extension tests plus Larastan.

### 6. Rules for extensions

- Same internal layout as a core module
  ([ADR-0005](ADR-0005-module-structure-app-modules.md)) under `src/`,
  tests under `tests/`.
- The provider registers routes, migrations, views and listeners itself
  (`loadRoutesFrom`, `loadMigrationsFrom`, explicit `Event::listen`), and
  registers the extension as a module with the Platform module registry so
  it can be switched off in the admin panel (section 7).
- Uses only the extension points and other modules' public surface. Never
  edits core files, never writes to core tables directly (calls core
  Actions), never alters core table schemas. It may add its own tables,
  prefixed `ext_<client_slug>_`.
- Permissions follow [ADR-0009](ADR-0009-authorization-roles-permissions-visibility.md),
  with the module key `ext-<client-slug>`.
- When an extension proves useful to other clients, promote it: generic code
  into core, industry defaults into a pack.

### 7. Extension points the core must expose

The core grows these deliberately, starting with what the first client
needs. Each is documented and tested, so it is a stable contract under
[ADR-0008](ADR-0008-release-versioning-support-policy.md).

| Extension point                   | What it allows                                                                                                                                                                                                            |
| --------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Configuration as data**         | Settings, custom fields (per entity, typed, validated, with layout), pipelines and stages, roles and permissions, teams, numbering, tax, service areas, lead sources and assignment rules - all edited in the admin panel |
| **Templates as data**             | Email, SMS/WhatsApp and PDF templates stored per install, seeded by packs, editable by admins, rendered with brand settings                                                                                               |
| **Automation rules**              | Trigger -> conditions -> actions with configurable timings; a **registry** where modules, packs and extensions add triggers, conditions and actions                                                                       |
| **Domain events**                 | Documented, versioned events (`LeadCaptured`, `DealStageChanged`, `QuoteAccepted`, `InvoicePaid`, `JobCompleted`, ...); extensions listen with queued listeners                                                           |
| **Contracts and adapters**        | Capability contracts (`LeadSource`, `MessageChannel`, `PaymentGateway`, `AccountingSync`, ...); an extension may add an adapter                                                                                           |
| **Registries**                    | Modules, permissions, custom field types, dashboard widgets/reports, navigation items, settings sections, record-page panels (frontend slots), PDF templates                                                              |
| **Module enablement**             | Install-wide on/off switch per optional module (core or extension) in the admin panel, stored as a Platform setting. No per-user or per-role feature flags and no Laravel Pennant                                         |
| **Overridable views**             | PDF and email views resolved by key with precedence extension -> pack -> core. Inertia pages are extended through slots and registries, not replaced                                                                      |
| **Replaceable Actions (limited)** | Only Actions marked as extension points may be swapped or decorated via container binding; all others are internal and may change                                                                                         |

The admin panel (Platform module, Owner and Admin roles per
[ADR-0009](ADR-0009-authorization-roles-permissions-visibility.md)) is where
all settings, module switches, roles, permissions and teams are edited. All
changes there are audited.

### 8. Industry packs vs client extensions

|              | Industry pack                                                                                           | Client extension                                              |
| ------------ | ------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------- |
| Purpose      | Sensible defaults for an industry (for example "mobile service")                                        | Behaviour only one client needs                               |
| Content      | Mostly data: pipelines, stages, custom fields, role templates, templates, automation rules, asset types | Code: listeners, adapters, automation actions, pages, reports |
| Location     | Core repository (Platform module, `Packs/<PackKey>`)                                                    | `crm-ext-<client-slug>` repository, composed into the install |
| Shipped to   | Every install; chosen at install time                                                                   | Only that client's install(s)                                 |
| Versioning   | With core releases; declares `core-majors`; upgrade steps add new defaults, never overwrite edits       | Own semver tags, pinned per install; declares `core-majors`   |
| Dependencies | None of its own                                                                                         | May declare Composer and npm dependencies (section 4 rules)   |

## Consequences

- **Positive:**
    - No forks; one core release line for all installs.
    - Client code stays private to that client and off other installs.
    - Core updates remain a clean checkout; compatibility is checked before
      migrating.
    - Extensions can use any library they need, within the "core wins" rule.
- **Negative / trade-offs:**
    - Extension points are API: changing them follows the deprecation rules
      in [ADR-0008](ADR-0008-release-versioning-support-policy.md).
    - Installs with extensions have per-install lock files and a per-install
      frontend build; deploys take longer and need the extension steps in
      the checklist.
    - The composition script is core tooling that must be maintained.
- **Follow-up work:**
    - Config changes approved by the user on 2026-12-10: new base folder
      `extensions/` (git-ignored except a README); `.gitignore` entries for
      `extensions/*`, `composer.install.json` and `composer.install.lock`;
      npm workspaces in `package.json`; the Inertia resolver glob;
      `phpstan.neon`, `phpunit.xml` and `Pest.php` entries for extension code
      and tests. The core `composer.json` needs no `Extensions\` autoload
      entry because each extension autoloads itself.
    - DES: extension composition (with the Composer/npm spike), manifest,
      module registry and module enablement, registries, automation
      registry.
    - Deploy checklist (ADR-0007) gains the compose step.
