---
id: ADR-0005
title: Module structure - app/Modules/{Name}
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0003, ADR-0004, ADR-0006]
superseded_by:
amended_by: [ADR-0006, ADR-0009]
tags: [architecture, modules, conventions, testing]
---

# ADR-0005: Module structure - app/Modules/{Name}

> **Amended 2026-12-10 by [ADR-0006](ADR-0006-customisation-and-extensibility.md):**
> client extensions (`extensions/<Client>`, namespace `Extensions\<Client>`)
> use the same internal layout but register differently: their providers are
> found by Laravel package discovery (not `bootstrap/providers.php`), they
> register listeners explicitly, their pages live in
> `extensions/*/resources/js/pages` under the name prefix `ext-<client-slug>/`
> (the Inertia resolver gets a second glob), and their tests live in the
> extension. Core modules are unchanged.

> **Amended 2026-12-10 by [ADR-0009](ADR-0009-authorization-roles-permissions-visibility.md):**
> each module provider also declares its permissions in the permission
> registry and registers the module (key, dependencies, navigation) for
> install-wide enablement; module route groups carry a `module:<key>`
> middleware so disabled modules return 404.

## Context

[ADR-0003](ADR-0003-application-architecture-style.md) asked (Q3) whether
modules should be area namespaces inside the standard Laravel folders or a
vertical `app/Modules/<Name>` layout. On 2026-12-10 the user chose
`app/Modules/{Name}` and approved it as a new base folder. The internals are
left to the architect.

Checked in the repository on 2026-12-10:

- `composer.json` maps `App\` to `app/`, so `App\Modules\...` autoloads with
  no change. `phpstan.neon` analyses `app/` at level 7, so modules are
  covered with no change.
- `tests/Pest.php` binds `TestCase` and `RefreshDatabase` to `Feature`;
  `phpunit.xml` runs `tests/Unit` and `tests/Feature`.
- `resources/js/app.tsx` has no `pages`/`resolve` option; the
  `@inertiajs/vite` plugin injects the default resolver for
  `resources/js/pages`, and `config/inertia.php` checks pages exist in
  `resources/js/pages`. Layouts are chosen by page-name prefix.
- Laravel 13.46 `Gate::guessPolicyName()` finds
  `App\Modules\Leads\Policies\LeadPolicy` for `App\Modules\Leads\Models\Lead`.
- Generator commands (`make:*`) keep any class name starting with `App\` as
  given, so fully-qualified names land inside `app/Modules`.

## Options considered

1. **Pages per module** (`app/Modules/<Name>/resources/js/...`).
    - Pros: fully vertical.
    - Cons: custom Vite globs, Inertia resolver, `config/inertia.php` paths
      and layout rules; breaks starter-kit conventions and shadcn/ui imports.
2. **Pages stay in `resources/js/pages/<module-kebab>/`** (chosen).
    - Pros: zero config changes; the default resolver, page-exists checks,
      layout-by-prefix and Wayfinder all keep working.
    - Cons: a module's PHP and React code live in two trees.
3. **Tests inside modules** (`app/Modules/<Name>/Tests`).
    - Cons: tests would ship in the production autoloader, be analysed by
      Larastan, and need `phpunit.xml` and `Pest.php` changes.
4. **Tests in `tests/Feature/Modules/<Name>`** (chosen): already covered by
   `Pest.php` and `phpunit.xml`.

## Decision

**Layout accepted by the user on 2026-12-10** (ADR-0003 Q3). The internals
below are the architect's design under that acceptance; the user may ask to
change them.

### 1. Layout and namespace

Namespace `App\Modules\<Name>`. Create a folder only when the module needs it.

```
app/Modules/<Name>/
├── Actions/                 Public: single-purpose business operations
├── Contracts/               Public: interfaces other modules/adapters implement or call
├── Events/                  Public: domain events (IDs only, dispatched after commit)
├── Enums/                   Public: backed enums for statuses/types
├── Queries/                 Public: read/report query classes
├── Models/                  Shared read-only to other modules (see 4)
├── Http/Controllers/        Internal
├── Http/Requests/           Internal
├── Http/Resources/          Internal (only if an API exists)
├── Policies/                Internal
├── Listeners/               Internal
├── Jobs/                    Internal
├── Notifications/           Internal
├── Database/Migrations/     Internal
├── Database/Factories/      Internal (tests only)
├── Database/Seeders/        Internal (defaults, pack data; no Faker)
├── routes/web.php           Internal (api.php only when an API exists)
└── Providers/<Name>ServiceProvider.php
```

The existing starter code stays where it is and forms the **shared kernel**:
`App\Models\User`, `App\Actions\Fortify`, `App\Concerns`,
`App\Http\Middleware`, `App\Http\Controllers\Settings` (user profile
settings) and the base `Controller`. Modules may use the shared kernel. The
shared kernel may use only the Platform module's public surface (for example
`HandleInertiaRequests` reading brand settings).

### 2. Registration

- **Providers:** each module provider is listed explicitly in
  `bootstrap/providers.php`, Platform first. Explicit beats discovery here:
  it is greppable and gives a fixed boot order. (`make:provider` with a
  fully-qualified name adds the entry automatically; check the order.)
- **Routes:** the provider calls `loadRoutesFrom()` inside
  `Route::middleware('web')->group(...)`; the module's routes file adds
  `auth`/`verified` groups and names routes `<module-kebab>.<resource>.<action>`.
  Route caching and Wayfinder work unchanged (Wayfinder output appears under
  `resources/js/actions/App/Modules/<Name>/...`).
- **Migrations:** `loadMigrationsFrom(__DIR__.'/../Database/Migrations')`.
  Timestamps order migrations globally; a migration that references another
  module's table must be newer than it.
- **Listeners:** event discovery. `bootstrap/app.php` gets
  `->withEvents(discover: [app_path('Listeners'), app_path('Modules/*/Listeners')])`
  (path form to be checked against `search-docs` when implemented).
  `php artisan event:list` shows the result; `optimize` caches it.
- **Policies:** auto-discovered by naming convention (`Models/Lead` ->
  `Policies/LeadPolicy`). No manual `Gate::policy()` calls.
- **Factories:** models use `#[UseFactory(LeadFactory::class)]`; factories
  declare their model. Factories are for tests and local seeding only,
  because Faker is a dev dependency. Production seeders (defaults, packs)
  never use factories.
- **Contracts:** bound in the owning module's provider (adapters are bound by
  the Integrations module).
- **Schedules:** registered by the provider via
  `callAfterResolving(Schedule::class, ...)`; frequencies come from settings
  where the business configures them.

### 3. Frontend and tests

- Pages: `resources/js/pages/<module-kebab>/<page>.tsx`, rendered as
  `Inertia::render('<module-kebab>/<page>')`. Module-specific components:
  `resources/js/components/<module-kebab>/`. Module types:
  `resources/js/types/<module-kebab>.ts`. Shared table, filter and form
  components stay in `resources/js/components`. Nothing non-page goes in
  `pages/` (every file there becomes a resolvable page chunk).
- Tests: `tests/Feature/Modules/<Name>/` and `tests/Unit/Modules/<Name>/`.
  Architecture tests: `tests/Unit/Architecture/`. No `Pest.php` or
  `phpunit.xml` change is needed.

### 4. Creating files with `make:*`

Pass fully-qualified class names, for example
`php artisan make:controller "App\Modules\Leads\Http\Controllers\LeadController" --no-interaction`.
This works for model, controller, request, policy, event, listener, job,
enum, notification, class, provider and resource. Exceptions:

| Command          | How                                                                                   |
| ---------------- | ------------------------------------------------------------------------------------- |
| `make:model`     | FQN, **without** `-m`/`-f`/`-s` (those write to `database/`)                          |
| `make:migration` | `--path=app/Modules/<Name>/Database/Migrations`                                       |
| `make:factory`   | Generated in `database/factories`; move to `Database/Factories` and fix the namespace |
| `make:seeder`    | Same as `make:factory`, into `Database/Seeders`                                       |
| `make:test`      | `php artisan make:test --pest Modules/<Name>/<Thing>Test` (add `--unit` for unit)     |

### 5. Boundaries and their enforcement

- **Public surface:** `Actions`, `Contracts`, `Events`, `Enums`, `Queries`.
  Other modules call these only.
- **Models across modules:** may be read and used in relationships and type
  hints. **Writes** (create, update, delete, save, raw `DB::table` writes)
  to another module's tables are forbidden; call the owning module's Action.
- **Internals** (`Http`, `Policies`, `Listeners`, `Jobs`, `Notifications`,
  `Database`, `Providers`) are used only inside their module.
- **Dependency direction:** follows the module map below; no cycles.
  Cross-module reactions go through events.

Pest arch tests in `tests/Unit/Architecture/` enforce what is statically
checkable: internals only used inside their module, the allowed
dependency list per module, no module depending on another module's `Http`,
shared kernel depending only on Platform, and no `dd`/`dump`/`ray` calls.
"No cross-module writes" cannot be fully proved statically; it is a review
checklist item for `qa-lead`, and a custom PHPStan rule can be added later
without a new dependency.

### 6. Initial module map

Generic names, derived from the first client's SOW (mobile service business,
SOW 2026-11-14). A DES will refine contents and phases.

| Module           | Owns                                                                                                       | May depend on                               |
| ---------------- | ---------------------------------------------------------------------------------------------------------- | ------------------------------------------- |
| `Platform`       | Settings, branding, roles/permissions, audit log, custom fields, tags, numbering, packs, module enablement | shared kernel                               |
| `Contacts`       | People, companies/accounts, configurable assets, addresses, consent                                        | Platform                                    |
| `Leads`          | Lead sources, capture, attribution, dedupe, assignment, scoring                                            | Platform, Contacts                          |
| `Pipelines`      | Pipelines, stages, deals, won/lost reasons                                                                 | Platform, Contacts, Leads                   |
| `Activities`     | Tasks, reminders, notes, calls, timeline                                                                   | Platform, Contacts                          |
| `Catalogue`      | Products/services, price lists, promotions                                                                 | Platform                                    |
| `Quotes`         | Quotes, line items, acceptance, quote PDFs                                                                 | Platform, Contacts, Catalogue, Pipelines    |
| `Billing`        | Invoices, credit notes, tax calculation, invoice PDFs                                                      | Platform, Contacts, Catalogue, Quotes       |
| `Payments`       | Payment gateway use, payments, refunds, deposits                                                           | Platform, Billing                           |
| `Scheduling`     | Bookings, service areas, slots, dispatch, jobs, field view, photos/signatures                              | Platform, Contacts, Pipelines               |
| `Communications` | Customer email/SMS/WhatsApp, templates, sequences, campaigns, unsubscribe                                  | Platform, Contacts                          |
| `Notifications`  | Staff notifications, escalation delivery, preferences                                                      | Platform (reacts to others' events)         |
| `Automation`     | Rules engine (triggers, conditions, actions, timings)                                                      | Public surface of any module                |
| `Reporting`      | Dashboards, rollups, exports                                                                               | `Queries` and `Models` (read) of any module |
| `Integrations`   | Provider adapters, webhook ingestion, connection status                                                    | `Contracts` of any module                   |

Contracts are owned by the consuming module (for example `MessageChannel` in
Communications, `PaymentGateway` in Payments); adapters implementing them
live in Integrations.

## Consequences

- **Positive:** one obvious home per module that fits in an agent's context;
  no Composer, Larastan, Pest, Vite or Inertia config changes; Laravel
  conventions (`make:*`, policy discovery, Wayfinder) keep working.
- **Negative / trade-offs:** `make:factory`/`make:seeder` output must be
  moved by hand; frontend and backend of a module live in two trees; the
  write rule partly relies on review.
- **Follow-up work:** `bootstrap/app.php` `withEvents` change and the first
  architecture tests with the Platform module; a GUIDE "module conventions";
  a DES for the module map and phases.
