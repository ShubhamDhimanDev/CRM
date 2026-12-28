---
id: ADR-0003
title: Application architecture style - modular monolith
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0001]
superseded_by:
amended_by: [ADR-0004, ADR-0005, ADR-0006, ADR-0007, ADR-0010]
tags: [architecture, scalability, multi-tenancy, product-agnostic]
---

# ADR-0003: Application architecture style - modular monolith

> **Amended 2026-12-10 by [ADR-0004](ADR-0004-single-brand-install-deployment.md):**
> single-brand installs, no multi-tenancy (open questions 1, 5 and 6
> answered). Seam 1 is replaced by instance settings, role- and
> ownership-based authorization and per-install credentials; tenant ids
> leave seams 3, 4 and 6; scale levels L1-L4, cells and "multi-tenant-ready"
> / "per tenant" wording no longer apply (per-install levels S1-S3 instead);
> the tenancy follow-up ADR is dropped.

> **Amended 2026-12-10 by [ADR-0005](ADR-0005-module-structure-app-modules.md):**
> modules live in `app/Modules/<Name>` (open question 3 answered). This
> replaces the "area namespaces inside standard Laravel folders" mapping
> under Rank 1.

> **Amended 2026-12-10 by [ADR-0006](ADR-0006-customisation-and-extensibility.md):**
> open question 2 answered: universal core plus packs, with per-client code
> as extensions (drop-in folder or private Composer package) outside the
> core repository. Optional modules are switched on or off per install in
> the admin panel; the "possibly Pennant" follow-up is dropped.

> **Amended 2026-12-10 by [ADR-0007](ADR-0007-mysql-production-vps-hosting.md):**
> production database is MySQL 8 on any VPS with manual deploys; SQLite for
> local development first (open question 4 answered).

> **Amended 2026-12-26 by [ADR-0010](ADR-0010-php-83-and-mariadb-support.md):**
> PHP 8.3 is supported beside 8.4, and MariaDB beside MySQL.

## Context

We are building a CRM that has to be **reusable for any business, product or
brand**. The first client (mobile service business, SOW 2026-11-14) is the
first deployment and a source of requirements. It is not the product
definition. Anything specific to a brand or industry must be configuration,
data or a pluggable module, never hard-coded.

**What the first SOW needs (12 modules, 70 features, 3 phases):** lead
capture from web forms, Meta Lead Ads, WhatsApp, phone and CSV, with
attribution; dedupe, assignment and scoring; Kanban pipelines; notifications
and escalation; tasks and timed reminders; won/lost; catalogue, promotions and
quotes; tax invoices, payments, and accounting sync; two-way email,
sequences and campaigns; scheduling and dispatch with a field mobile view;
dashboards and reports; roles, audit log, 2FA, PWA and backups.

**Load profile:**

- Many inbound webhooks (forms, Meta, WhatsApp, telephony, Stripe) and many
  outbound calls (Meta CAPI, SMS, email, Xero/MYOB, Maps).
- A lot of time-based automation (15-minute escalation, day 1/3/7 follow-ups,
  24h/2h reminders, 30-day win-back, 6-month lifecycle reminders, 7am agenda),
  all with admin-configurable timings.
- Side effects driven by events on stage changes, file uploads (photos, PDFs,
  signatures), and reporting aggregation.
- Few users per tenant (10 at launch), but possibly many tenants if the
  product is sold as SaaS.

**Things that look industry-specific in the SOW and must become generic:**

| In the SOW                                    | Generic form                                                        |
| --------------------------------------------- | ------------------------------------------------------------------- |
| Tyre size, vehicle, rego fields               | Custom fields and record layouts per tenant (or per industry pack)  |
| Fleet accounts with several vehicles          | Company/account with related "assets" (asset type is configurable)  |
| Rotation / tyre-age reminders                 | Lifecycle reminders on assets or deals, driven by automation rules  |
| Retail and Fleet pipelines, the 8 stages      | Pipelines and stages are data; defaults are seeded by a pack        |
| "Fitter" role, the 5 roles                    | Roles and permissions are editable data; seeded role templates      |
| AUD, 10% GST, ABN, invoice number format      | Per-tenant currency, tax rules, business identifiers, numbering     |
| Postcode service area, 2-hour booking windows | Per-tenant service areas and booking-slot settings                  |
| Meta, WhatsApp, Twilio/Aircall, Stripe, Xero  | Capability contracts with pluggable adapters and per-tenant secrets |
| Australian Spam Act unsubscribe, AU data host | Per-tenant compliance settings; hosting region decided at deploy    |

**Current stack (checked in the repository):**

- Laravel 13 on PHP 8.4, Inertia v3 with React 19 and TypeScript, Tailwind v4,
  shadcn/ui, Wayfinder, Fortify (2FA, passkeys), Pest 5, Larastan level 7.
- `app/` has only the starter skeleton. Development uses SQLite with the
  database queue, cache and session drivers.
- No Horizon, Reverb, Scout, Pennant or Redis client yet. Each of these is a
  new dependency and needs the user's approval.

**Team:** a few AI role agents and one human owner, who merges `dev` into
`main` and deploys ([ADR-0002](ADR-0002-dev-main-branching-workflow.md)). So
the architecture must be easy to follow from local context. It should have one
obvious place for each kind of code, few moving parts in operations, and one
deploy pipeline.

**Scalability levels used below:**

| Level | Shape                                                                      |
| ----- | -------------------------------------------------------------------------- |
| L1    | One business, up to about 10 users, thousands of leads                     |
| L2    | Tens of tenants, hundreds of users, hundreds of thousands of leads         |
| L3    | Hundreds to thousands of tenants, 10k+ users, millions of leads/activities |
| L4    | Very large SaaS: tens of thousands of tenants, multi-region, 100M+ rows    |

**Combinable styles:**

- **Hexagonal / ports-and-adapters** is a style for the inside of a codebase,
  not a deployment shape. We use it only at the integration boundaries: one
  contract per capability (send SMS, take payment, sync accounting, receive
  leads) with an adapter per provider. We do not use it for the whole
  codebase, because generic repositories over Eloquent would be speculative
  abstraction.
- **Event-driven architecture** is a communication style:
    - In-process events with queued listeners belong in option 1.
    - An external broker (Kafka, RabbitMQ, SNS/SQS) belongs in options 4 and 5,
      and in step 4 of the evolution path.
- **Serverless / FaaS** is a hosting model. It is not ranked on its own:
    - Laravel can run on autoscaling or serverless hosting without any change to
      the architecture.
    - Splitting the app into functions does not fit Inertia's server-driven
      pages, long PDF and import jobs, or the scheduler.
    - It is a good fit later for one piece: a thin webhook-ingestion endpoint
      (see option 4).

## Options considered

Ranked from 1 (best for this product) to 5 (worst). Product-agnostic reuse
is a hard constraint. So an option that meets it at a higher cost ranks above
an option that is cheaper but tends to break it over time.

### Rank 1 - Modular monolith (domain modules, in-process events, adapters at the edges)

**How it works:**

- One Laravel application, one deployable, one primary database.
- The code is split into **domain modules** with explicit boundaries:
    - **Platform:** tenancy, identity and access, settings, audit.
    - **Business modules:** Contacts and Accounts, Lead Capture, Pipelines and
      Deals, Activities and Tasks, Communications, Automation, Catalogue and
      Quotes, Billing, Scheduling and Field Service, Reporting.
    - **Integrations.**
- Each module exposes a small public surface: its Action classes, its domain
  events, and its contracts. Other modules do not write to its tables or call
  its internals.
- Side effects run through Laravel events and queued listeners/jobs. For
  example, `DealStageChanged` leads to the CAPI event, notifications,
  follow-up tasks and the audit entry.
- External providers sit behind capability contracts with per-tenant
  credentials.
- Industry-specific behaviour arrives as **packs**. A pack is mostly seed data
  and configuration: pipelines, stages, custom fields, roles, templates,
  automation rules. A pack only contains code when data cannot express the
  behaviour.

**Mapping onto this codebase:**

- Modules are area namespaces inside the standard Laravel folders, following
  the existing `Http/Controllers/Settings` and `Http/Requests/Settings`
  grouping. Examples: `app/Http/Controllers/Leads`, `app/Actions/Leads`,
  `app/Models/Leads`, `app/Events/Leads`, `app/Policies/Leads`.
- Pages follow the same areas: `resources/js/pages/leads/*`.
- Boundaries are enforced with Pest architecture tests, not with folders. For
  example: "`App\Actions\Billing` may use `App\Actions\Quotes` and
  `App\Events\Quotes`, but not write to `App\Models\Quotes`".
- Thin controllers, Form Requests and Policies stay exactly as they are in the
  starter kit.
- A vertical `app/Modules/<Name>` layout is the alternative. It would be a new
  base folder (needs approval) and works against `php artisan make:`.

```mermaid
flowchart LR
  subgraph App["Laravel app (one deployable)"]
    direction LR
    Web["Inertia controllers + Form Requests + Policies"]
    subgraph Modules
      LC[Lead Capture] --> EV((Domain events))
      PD[Pipelines/Deals] --> EV
      QB[Quotes/Billing] --> EV
      SC[Scheduling] --> EV
    end
    EV --> Q[Queued listeners/jobs]
    Q --> AUTO[Automation engine<br/>configurable timings]
    Q --> PORTS[Capability contracts]
    Web --> Modules
  end
  PORTS --> ADP[Adapters: Meta, WhatsApp,<br/>Twilio, Stripe, Xero, Mail]
  IN[Inbound webhooks] --> ING[Verify, store raw, ack,<br/>queue] --> LC
  App --> DB[(Primary DB, tenant_id<br/>on every tenant row)]
```

**Why it is good:**

- It has the low cost, speed and single-deploy simplicity of a monolith, and
  it still keeps domain boundaries. That matters when 12 SOW modules share
  data, such as deal, quote, invoice and job.
- Transactions are local. "Mark Won → create invoice from accepted quote" is
  one database transaction, not a saga.
- Reports can join across modules in SQL.
- The extraction seams (events, contracts, tenant-keyed data) are built in
  from day one. Any module can later become a service without a rewrite.
- A module fits in an agent's context, so agents can work on it safely.
- Pest architecture tests turn boundary rules into CI failures.
- Packs, per-tenant settings and adapters have an obvious home. This directly
  serves product-agnostic reuse.

**Why it is bad:**

- Boundaries are only as strong as the discipline and the architecture tests.
  Shared Eloquent models make it tempting to "just join" across modules.
- One deployable means one failure domain. A runaway import or a webhook storm
  can starve web requests unless queues are separated.
- Every module scales together. Hot spots, such as bulk campaigns, need
  separate worker pools rather than separate services.
- Module design takes a little time up front, compared with a flat MVC app.

**Where it shines:** B2B SaaS and line-of-business apps with rich, related
domains, small to medium teams, many tenants with modest per-tenant load, and
products that grow feature by feature. CRMs, ERPs and helpdesks are typical.

**Where it fails:**

- Organisations with many independent teams that need independent release
  trains.
- Workloads where one component needs a very different runtime or language,
  such as real-time media or ML inference at scale.

**Cost and complexity for this team:** low. There is one repository, one CI
run, one deploy and one database. The only extra cost over a classic monolith
is writing the module map and the architecture tests once.

**Product-agnostic and multi-tenant reuse:** strong.

- A shared-schema `tenant_id` and a global scope (separate ADR) work for both
  SaaS and single-tenant installs. A single-tenant install is just one
  organisation.
- Configuration-as-data covers pipelines, custom fields, roles, templates,
  timings, tax and numbering.
- Optional pack code is switched on per tenant.

**Scalability profile:**

| Level | Copes?          | What to add                                                                                                                                                                                                                                                                                                                                                                | Where it breaks                                                                                            |
| ----- | --------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------- |
| L1    | Yes, easily     | One app server, MySQL/PostgreSQL, scheduler, 1-2 queue workers (the database queue is fine), object storage for files, daily backups                                                                                                                                                                                                                                       | Nothing                                                                                                    |
| L2    | Yes             | Redis for queue, cache, session and locks; Horizon\* with named queues per workload (`webhooks`, `notifications`, `integrations`, `automation`, `reports`, `imports`); 2+ web nodes behind a load balancer; Reverb\* for real-time; Scout\* database engine; per-tenant rate limits                                                                                        | Noisy tenants on shared queues if fair-queuing is not added                                                |
| L3    | Yes, with work  | Read replica for reports and exports; rollup/summary tables; external search (Meilisearch/Typesense via Scout\*); indexes that start with `tenant_id`; autoscaled worker pools; transactional outbox for external events; webhook ingestion possibly moved out (option 4 style); larger tenants moved to their own DB (tenant-keyed data makes this a move, not a rewrite) | One primary DB for writes becomes the bottleneck; deploys get heavier                                      |
| L4    | Only with cells | **Cell-based deployment:** several identical stacks, each serving a set of tenants or a region (also covers data residency), routed by tenant; extract the hottest modules (ingestion, communications, analytics to a warehouse) as services with a broker                                                                                                                 | One codebase with 50+ engineers, unless module ownership is strict; cross-cell reporting needs a warehouse |

\* New first-party package. Needs approval when the level is reached.

- **Team scaling:** comfortable up to about 20-40 engineers or equivalent
  agents when each module has an owner.
- **Ops scaling:** one pipeline throughout. Adding cells multiplies stacks but
  not the kinds of stack.

### Rank 2 - Microkernel / plugin platform (minimal core, features as installable plugins)

**How it works:**

- A small **core** provides tenancy, identity, records, custom fields, the
  pipeline engine, the timeline, the automation engine and the plugin API.
- Almost every feature is a **plugin**: quotes, invoicing, dispatch, WhatsApp,
  Meta, Xero, and each industry pack. A plugin is a separately versioned
  Composer package that registers through its service provider. It adds:
    - routes, migrations and policies;
    - settings schemas;
    - automation triggers and actions;
    - Inertia pages.
- Tenants or installs choose which plugins to enable.

**Mapping onto this codebase:**

- A `packages/` folder with Composer path repositories. This is a new base
  folder and changes `composer.json`, so it needs approval.
- Vite has to resolve Inertia pages from packages.
- Each plugin needs its own tests and a compatibility matrix against core.

**Why it is good:**

- It gives the strongest structural answer to "reusable for any business".
  Industry and brand logic cannot leak into core, because core cannot see it.
- Per-client installs can ship different plugin sets.
- Third parties or partners could build plugins.
- Runtime scaling is the same as option 1, because it is still one process.

**Why it is bad:**

- A stable plugin API has to be designed before a second client exists. The
  API will be wrong in places, and breaking it means bumping every plugin.
- Plugins for the Inertia/React frontend must be bundled at build time. You
  cannot install a plugin at runtime without rebuilding.
- Tests multiply across plugin combinations.
- Phase 1 is delivered much more slowly.
- A small agent team pays version-management overhead on every cross-cutting
  change.

**Where it shines:** mature products with many known variants, such as
WordPress, Odoo and Shopify apps, or with partner ecosystems and marketplaces.

**Where it fails:** first versions where the domain is still being
discovered, and small teams.

**Cost and complexity:** medium-high to build, low-medium to run.

**Product-agnostic and multi-tenant reuse:** the best of the five. Tenancy
is the same as in option 1.

**Scalability profile:**

| Level | Behaviour                                                                                                               |
| ----- | ----------------------------------------------------------------------------------------------------------------------- |
| L1    | Copes. Heavy for the size.                                                                                              |
| L2    | Copes. Same additions as option 1. Plugin migrations across many tenants need tooling.                                  |
| L3    | Copes. Same additions as option 1. Plugin combinations make query tuning and incidents harder to reason about.          |
| L4    | Needs cells, as in option 1. Plugins in hot paths have to be extracted. A marketplace adds review and sandboxing needs. |

- **Team scaling:** good for distributed or third-party teams.
- **Ops scaling:** the same single deployable, but release management becomes
  more complex.

**Verdict:** too much platform too early. **Option 1 borrows its one useful
idea**: a registry of packs and adapters that can be switched on per tenant.

### Rank 3 - Classic layered MVC monolith (organised by technical type)

**How it works:**

- The default Laravel shape scaled up: `Models`, `Http/Controllers`,
  `Actions`, `Jobs`, `Listeners` and so on, organised by technical type with no
  module boundaries.
- Features call each other directly, and models carry relationships to
  everything.

**Mapping onto this codebase:** exactly the starter-kit layout as it is
today.

**Why it is good:**

- Fastest start, with zero ceremony.
- Every Laravel developer and agent already knows the shape.
- `make:` commands put files in the right place.
- Runtime scaling is the same as option 1 at L1-L2.

**Why it is bad:**

- With 12 modules and 70 features it drifts into "god models" (a `Lead` or
  `Deal` with dozens of methods) and cross-feature coupling.
- There is no structural home for packs or optional modules. Client-specific
  `if` branches and constants creep in, which directly breaks the
  product-agnostic constraint.
- Extracting a service later means untangling the code first.
- Agents editing one feature can break another without noticing.

**Where it shines:** small apps, prototypes, single-purpose internal tools,
and products that will not grow much.

**Where it fails:** multi-module products that are meant to be reused or to
grow, like this one.

**Cost and complexity:** the lowest at first. It rises steeply after about
Phase 2.

**Product-agnostic and multi-tenant reuse:** weak. Tenancy works through the
same `tenant_id` and global scope, but reuse depends on discipline alone.

**Scalability profile:**

| Level | Behaviour                                                                                                                           |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------- |
| L1    | Copes.                                                                                                                              |
| L2    | Copes. Same infrastructure additions as option 1.                                                                                   |
| L3    | Runtime copes with the same additions. Codebase change-scalability breaks: slow, risky changes, and extraction blocked by coupling. |
| L4    | Not reachable without first refactoring into option 1.                                                                              |

- **Team scaling:** painful beyond about 5-8 developers.
- **Ops scaling:** simple.

**Verdict:** it is the path of least resistance, and it erodes reuse. Moving
from here to option 1 is possible but costs a refactor. Starting with option 1
costs almost nothing extra.

### Rank 4 - Service-based architecture / "macroservices" (core app plus a few coarse services)

**How it works:**

- The Laravel/Inertia app stays the core: CRM records, pipelines, quotes,
  billing and UI.
- 2-4 **coarse services** are split out where the load profile differs:
    - **Ingestion gateway:** all inbound webhooks and forms. It verifies,
      deduplicates, stores the raw payload, acknowledges, and forwards. It could
      be serverless.
    - **Communications service:** email, SMS and WhatsApp sending, templates,
      tracking, campaigns.
    - **Analytics service:** a read store or warehouse for reports and ROI.
- The services talk through queues or a broker plus authenticated HTTP. Each
  service owns its datastore, or uses a separate schema.

**Mapping onto this codebase:**

- Additional repositories or deployables, with tenant context carried in
  every message.
- The Inertia app calls the services through adapters.
- Separate CI/CD, secrets and monitoring per service. Hosting and
  infrastructure need approval.

**Why it is good:**

- Bursts of webhooks or campaigns cannot slow down the interactive app.
- Each hot path scales on its own.
- An outage in one provider is contained.
- Different runtimes are possible where it pays off.
- It is a realistic destination for selective extraction from option 1.

**Why it is bad:**

- Tenant isolation has to be enforced again in every service.
- Auth and tenant context must be propagated, and data is duplicated.
- Workflows that span services need eventual consistency. Lead to deal to
  invoice, plus the reports across them, cannot be one transaction.
- Local development, tests and incident debugging need distributed tracing.
- Hosting and ops cost roughly 2-4 times as much at L1.
- Phase 1 is late, for benefits that only matter at L3.

**Where it shines:** mid-size products with a few clearly different
workloads, and teams of about 10-50 split into 3-6 groups.

**Where it fails:** small teams, early products, and domains with heavy
cross-entity transactions.

**Cost and complexity:** medium-high to build and run.

**Product-agnostic and multi-tenant reuse:** neutral. Configuration lives
mostly in the core. Each service must read tenant settings, which means
caching or replicating them.

**Scalability profile:**

| Level | Behaviour                                              |
| ----- | ------------------------------------------------------ |
| L1    | Over-built. Costs more and is slower to change.        |
| L2    | Copes, but still unnecessary.                          |
| L3    | Good fit. Each service scales on its own.              |
| L4    | Good. Add a broker, cells per region, and a warehouse. |

- **Team scaling:** good for 3-6 teams.
- **Ops scaling:** needs a devops function, which this team does not have at
  launch.

### Rank 5 - Microservices (one service per bounded context, each with its own database, broker-driven)

**How it works:**

- 10-15 small services (Leads, Contacts, Pipelines, Tasks, Notifications,
  Quotes, Invoicing, Payments, Scheduling, Reporting, Integrations, Identity),
  each with its own database.
- Communication through a message broker plus an API gateway.
- Usually on Kubernetes.
- The UI is a separate SPA or a BFF that composes service APIs.

**Mapping onto this codebase:**

- It conflicts with Inertia's server-driven model. The Laravel app would
  become a backend-for-frontend calling a dozen APIs, or we would move to a
  SPA plus API.
- Either way it is a stack and architecture change that needs approval.
- It needs a broker, gateway, service mesh or discovery, central logging and
  tracing, and one CI/CD pipeline per service.

**Why it is good:**

- Maximum independent scaling, deployment and fault isolation.
- Teams are fully autonomous and can each choose a stack.
- It is proven at L4 with hundreds of engineers.

**Why it is bad:**

- Distributed transactions become sagas. "Won → invoice → payment → Xero"
  turns into a choreography.
- Reports need a separate data platform.
- Tenant isolation must be enforced in N databases.
- Very high cost and operational load.
- The slowest time-to-value: Phase 1 would take months longer.
- AI agents work poorly across many repositories and contracts.
- Domain boundaries fixed too early are expensive to move.

**Where it shines:** very large organisations with many teams, very
different scaling needs per capability, and mature platform engineering.

**Where it fails:** everything about this project's current shape: a small
team, an early product, transactional cross-entity workflows, and one human
operator.

**Cost and complexity:** very high.

**Product-agnostic and multi-tenant reuse:** possible, but configuration is
spread across services. A per-client install means deploying a whole
platform.

**Scalability profile:**

| Level | Behaviour                                             |
| ----- | ----------------------------------------------------- |
| L1    | Badly over-engineered. Infrastructure cost dominates. |
| L2    | Same as L1.                                           |
| L3    | Copes, if the team can operate it.                    |
| L4    | Its home ground.                                      |

- **Team scaling:** the best of the five at 100+ engineers, and the worst at
  1-5.
- **Ops scaling:** needs a dedicated platform team.

### Comparison

Scores are 1-5 and **higher is always better**. For example, 5 for
complexity means the least complex, and 5 for ops burden means the lightest.

| Rank | Style                         | Fit now | Product-agnostic | Scalability ceiling | Complexity | Cost | Time to Phase 1 | Ops burden |
| ---- | ----------------------------- | ------- | ---------------- | ------------------- | ---------- | ---- | --------------- | ---------- |
| 1    | Modular monolith              | 5       | 4                | 4 (5 with cells)    | 4          | 5    | 4               | 5          |
| 2    | Microkernel / plugin platform | 3       | 5                | 4                   | 2          | 4    | 2               | 4          |
| 3    | Classic layered monolith      | 3       | 2                | 3                   | 5          | 5    | 5               | 5          |
| 4    | Service-based / macroservices | 2       | 3                | 5                   | 2          | 2    | 2               | 2          |
| 5    | Microservices                 | 1       | 3                | 5                   | 1          | 1    | 1               | 1          |

## Decision

**Accepted by the user on 2026-12-10.** We will build the CRM as a
**modular monolith** (option 1) in
the existing Laravel 13 + Inertia v3 + React application. It will have
explicit domain modules, in-process domain events with queued side effects,
and capability contracts with adapters at every external integration. We will
keep the seams below from day one, so that any module can be moved to a
replica, a separate worker pool, a separate database or a separate service
later, without a rewrite.

**Seams to keep from the first commit:**

1. **Tenant key everywhere.**
    - Every tenant-owned row carries the tenant id. So do cache keys, job
      payloads (via `Context`), file paths, broadcast channels and logs.
    - This applies even while there is only one client.
    - It is what makes sharding, cells and per-tenant moves possible.
2. **Module public surface.**
    - Modules call each other only through Actions, contracts and events.
    - No module writes to another module's tables.
    - Pest architecture tests enforce this.
3. **Domain events as the integration language.**
    - Examples: `LeadCaptured`, `DealStageChanged`, `QuoteAccepted`,
      `DealWon`, `InvoicePaid`, `JobCompleted`.
    - Payloads are serialisable, hold IDs and the tenant id, and are
      dispatched after commit.
    - A transactional outbox is added when events first leave the process.
4. **Capability contracts with adapters.**
    - Examples: `LeadSource`, `MessageChannel` (SMS, WhatsApp, email),
      `PaymentGateway`, `AccountingSync`, `TelephonyProvider`, `AdConversions`.
    - Credentials and enablement are stored per tenant.
5. **Inbound webhook pipeline.**
    - Verify the signature, store the raw payload, acknowledge quickly,
      process on a queue, and stay idempotent by provider event id.
    - This makes the pipeline easy to lift into a separate ingestion service
      later.
6. **Configuration as data, plus packs.**
    - Pipelines, stages, custom fields, roles and permissions, templates,
      automation rules and timings, tax, currency, numbering, business
      identifiers, service areas and booking windows are all tenant data.
    - An industry pack (for example "mobile automotive service") seeds them.
7. **Reporting through dedicated query/read classes and rollups.** This lets
   them move to a read replica or warehouse without touching the modules.

**Evolution path:**

```mermaid
flowchart LR
  S1["Step 1 (L1, Phase 1-3)<br/>Modular monolith<br/>DB queue/cache, 1 server"] --> S2["Step 2 (L2)<br/>Redis + Horizon, named queues,<br/>2+ web nodes, Reverb, S3"]
  S2 --> S3["Step 3 (L3)<br/>Read replica + rollups, search engine,<br/>outbox, ingestion extracted if needed"]
  S3 --> S4["Step 4 (L4)<br/>Cells per tenant group/region,<br/>extract comms + analytics, broker"]
```

The **tenancy model** and **product-agnostic configuration** are only
outlined here. They will be decided in separate ADRs:

- Tenancy model (proposed direction: one shared database with a tenant
  foreign key and global scope, usable for SaaS and single-tenant installs).
- Configuration and extensibility (custom fields, settings, packs, feature
  enablement).
- Module map and boundary enforcement (module list, layout, architecture
  tests).
- Integration adapters and webhook ingestion.
- Production database engine and hosting (PostgreSQL or MySQL, Redis,
  Australian region).

## Consequences

**Positive:**

- The fastest route to Phase 1 that still meets the product-agnostic
  constraint.
- One deployable for one human operator.
- Local transactions and SQL reports.
- A code shape that agents can follow.
- A documented path to L3/L4 without a rewrite.

**Negative / trade-offs:**

- Boundaries depend on architecture tests and review discipline.
- One failure domain until queues and worker pools are separated (L2).
- We accept that options 2, 4 and 5 would scale teams better later, and we
  defer that cost until it is justified.

**Follow-up work:**

- The follow-up ADRs listed under Decision.
- A DES for the module map.
- A guide for module conventions.
- Approvals for new packages as each scale step is reached (Horizon, Reverb,
  Scout, a Redis client, and possibly Pennant for per-tenant feature
  enablement).

**Open questions for the user** (still open after acceptance; each is settled
in the follow-up ADR it belongs to):

1. **Delivery model.** Will the CRM run as **multi-tenant SaaS** (one
   deployment for many businesses), as **single-tenant installs per client**,
   or both?
    - Proposed: build it multi-tenant-ready in every case.
    - The first client could still get a dedicated deployment if they or the
      data-residency rules require it.
2. **Custom code per client.** Will future clients ever get bespoke code, or
   only configuration and packs? If it is bespoke code, we move further toward
   option 2 for packs.
3. **Module layout.** Should modules be area namespaces inside the standard
   Laravel folders (proposed: no new base folder, works with `make:`), or a
   vertical `app/Modules/<Name>` layout (new base folder, needs approval)?
4. **Hosting.** What is the hosting target and its Australian region (Laravel
   Cloud, Forge with a VPS, AWS)? Which production database engine?
5. **Growth.** What scale do we expect in the next 2-3 years (L2 or L3)? This
   sets how early we spend on Redis, Horizon, search and replicas.
6. **White-labelling.** Will tenants need white-labelling (custom domains,
   their own email-sending domains, branded PDFs and portal)?
