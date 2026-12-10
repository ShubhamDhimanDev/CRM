---
id: ADR-0004
title: Deployment model - single-brand installs, no multi-tenancy
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-10
related: [ADR-0003, ADR-0005, ADR-0006, ADR-0007]
superseded_by:
amended_by: [ADR-0008, ADR-0009]
tags: [architecture, deployment, tenancy, white-label, scalability]
---

# ADR-0004: Deployment model - single-brand installs, no multi-tenancy

> **Amended 2026-12-10 by [ADR-0008](ADR-0008-release-versioning-support-policy.md):**
> the support window is decided (current major plus the two previous
> majors, one major at a time) and `crm:upgrade` checks pack and extension
> compatibility before migrating (section 5 "we should agree a support
> window" is resolved).

> **Amended 2026-12-10 by [ADR-0009](ADR-0009-authorization-roles-permissions-visibility.md):**
> roles, permissions and the own/team/all scopes (section 2.2) are
> implemented with `spatie/laravel-permission` (teams feature off); teams,
> branches and regions are now decided as Platform data (section 1); all
> settings, module on/off switches, roles and teams are edited in the admin
> panel by Owner/Admin.

## Context

[ADR-0003](ADR-0003-application-architecture-style.md) chose a modular
monolith and asked six open questions. On 2026-12-10 the user answered three
of them in a way that shapes the whole system:

- **Delivery model (Q1):** one running instance serves exactly **one
  business/brand**. Another brand gets its own separate install. Any type of
  business can buy an install.
- **Scale (Q5):** this is **not SaaS**. Scale means one brand's instance
  growing (more users, leads and data), not more tenants.
- **White-labelling (Q6):** each install is a custom CRM for one client, but
  the same product must work for any type of brand. Branding is done by
  configuration: name, logo, colours, email-sending domain, PDFs, business
  identifiers, tax, currency and locale.

ADR-0003 seam 1 ("tenant key everywhere") and its L2-L4 scale levels assumed
many tenants in one deployment. That assumption is now false. The product
must still stay product-agnostic: nothing brand- or industry-specific may be
hard-coded.

## Options considered

1. **Multi-tenant-ready anyway** (ADR-0003's proposal: `tenant_id` on every
   row, global scope, tenant-keyed cache/jobs/files).
    - Pros: keeps a SaaS door open.
    - Cons: pays the cost and the main security risk of tenancy (a missed
      scope leaks data) for a delivery model the user has ruled out. Every
      query, index, cache key and test carries a column that always holds the
      same value.
2. **Database-per-tenant in one deployment** (a tenancy package switching
   connections).
    - Pros: strong isolation.
    - Cons: a new dependency, connection switching in jobs and tests, and it
      still solves a problem we do not have.
3. **Single-brand install: one codebase release, one install per brand, no
   tenancy layer.** (chosen)
    - Pros: simplest code (no tenant scoping anywhere), physical isolation
      between brands (separate database, domain, secrets, storage), each
      client can be hosted in its own region, and per-install scaling.
    - Cons: N installs to deploy, upgrade, back up and monitor. Fleet
      operations become the cost instead of code complexity.

## Decision

**Accepted by the user on 2026-12-10** (answers to ADR-0003 Q1, Q5, Q6). We
will ship the CRM as **single-brand installs**. One install is one brand with
its own code checkout (of a shared core release), its own MySQL database
([ADR-0007](ADR-0007-mysql-production-vps-hosting.md)), domain, `.env`
secrets, file storage, queue workers, mail-sending domain and backups.

### 1. No tenancy layer

- No `tenant_id`/`organization_id` columns, no tenant global scopes, no
  tenant-keyed cache keys, job payloads, file paths, broadcast channels or
  logs. No tenancy package.
- Do not introduce the word "tenant" in code. "Team" or "branch" may exist
  later as ordinary data inside one brand (see 3), never as an isolation
  boundary.
- If several installs share one server, isolation is at the infrastructure
  level: separate OS user and directory, separate database and DB user,
  separate PHP-FPM pool and supervisor programs, and a distinct
  `CACHE_PREFIX` / Redis database and session cookie name per install.

### 2. What replaces ADR-0003 seam 1: "the install is the boundary"

Seam 1 becomes three rules:

1. **Instance settings and brand configuration are data.**
    - A Platform-owned settings store (database table plus typed settings
      classes, details in a DES) holds: brand identity, locale and formats,
      currency, tax rules, numbering, business identifiers, compliance
      options, module enablement and integration enablement.
    - Read through one settings service, cached with explicit invalidation
      on write. Never read brand values from `config()` or constants.
      `APP_NAME` stays a technical fallback only.
2. **Authorization is by role and by record ownership.**
    - Roles and permissions are editable data, seeded from role templates.
    - Row-level visibility uses ownership columns such as `owner_id` /
      `assigned_to_id`. Each permission carries a scope: `own`, `team` or
      `all`. Example: an agent with `leads.view:own` sees only leads assigned
      to them; a manager with `leads.view:all` sees every lead.
    - Policies enforce single-record access. List queries apply an explicit
      local scope (for example `visibleTo(User $user)`), never a global scope,
      so it is visible in code review. Every list endpoint has a test proving
      that a restricted user cannot see other users' records.
    - Cache entries whose content depends on visibility are keyed per user or
      per role scope.
3. **Integration credentials are per install.**
    - Infrastructure secrets (`APP_KEY`, database, mail transport, Redis)
      live in `.env`.
    - Business integration credentials that the client's admin connects in
      the UI (Meta, WhatsApp, SMS, payments, accounting) are stored in the
      database with Laravel's `encrypted` cast, so admins can connect them
      without server access.

### 3. Branding and white-label by configuration

| Concern                | Mechanism                                                                                                                                                  |
| ---------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Name, logo, favicon    | Brand settings; files on the configured storage disk; shared to every Inertia page through `HandleInertiaRequests`                                         |
| Colours                | Brand settings rendered as CSS variables that the Tailwind v4 theme tokens read; no rebuild needed per brand                                               |
| Email sending          | From-name/address per install; sending domain verified (SPF, DKIM, DMARC) with the mail provider per install; templates use brand settings                 |
| PDFs (quotes/invoices) | Templates read brand settings (logo, colours, identifiers, footer text); overridable per install ([ADR-0006](ADR-0006-customisation-and-extensibility.md)) |
| Business identifiers   | Labelled identifier list (for example "ABN", "VAT number", "Company no.") rather than fixed columns                                                        |
| Tax, currency, locale  | Settings: currency code, tax rates/rules, prices tax-inclusive or not, locale, timezone, date/number formats, numbering patterns                           |
| Domain                 | One domain per install (`APP_URL`), HTTPS per install                                                                                                      |

Internal sub-divisions of one brand (branches, regions, sales teams) are
plain data used for assignment and `team` visibility, not tenancy.

### 4. Setting up an install

- A Platform-owned Artisan setup command (working name `crm:install`),
  interactive or with flags for scripting:
    1. verify environment (PHP extensions, DB connection, `APP_KEY`, storage
       link, queue and scheduler hints);
    2. run migrations;
    3. create the first owner/admin user;
    4. set brand settings (name, locale, timezone, currency, tax);
    5. apply an **industry pack** (`--pack=<key>`), which seeds pipelines,
       stages, custom fields, role templates, message/PDF templates and
       automation rules.
- The command is idempotent. Pack seeding is keyed by stable slugs and only
  creates what is missing; it never overwrites data an admin has edited.
- Packs are core code and data, shipped to every install; client-specific
  code is not (see [ADR-0006](ADR-0006-customisation-and-extensibility.md)).

### 5. Shipping core updates to every install

- **One core repository, versioned releases.** Releases are semantic-version
  tags on `main` (`vMAJOR.MINOR.PATCH`), following
  [ADR-0002](ADR-0002-dev-main-branching-workflow.md). Every install runs a
  tagged release, never a branch.
- **Upgrade notes per release** (changelog plus manual steps) are kept in
  `docs/` (format decided with the devops guide).
- **Migrations are forward-only in practice.** Minor and patch releases only
  make additive or backward-compatible schema changes. Destructive changes
  use expand/contract over two releases. `down()` methods are still written,
  but rollback means "restore the pre-deploy backup and check out the
  previous tag".
- **Upgrade command** (working name `crm:upgrade`): runs `migrate --force`,
  then pending versioned upgrade steps (new default settings, new pack
  records, data back-fills), and records the installed version in the
  database. Upgrade steps add defaults; they never overwrite admin-edited
  settings or pack data.
- **What stays per install:** everything in the database (settings, pack
  data, custom fields, templates), `.env`, `storage/`, and client extensions
  (ADR-0006). None of it lives in the core repository, so a core update is a
  clean checkout of a new tag.
- **Fleet record:** the owner keeps a list of installs with their version,
  host, region, pack and extensions (outside the app; format is a devops
  follow-up).

### 6. Scale redefined per install

Levels describe **one brand's install**. They replace L1-L4 in ADR-0003.

| Level | Shape (one install)                                 | Add at this level                                                                                                                                                                                                                                                                                                               |
| ----- | --------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| S1    | Up to about 10 users, tens of thousands of leads    | One VPS: web, MySQL, scheduler cron, 1-2 queue workers under supervisor/systemd. Database queue and cache are fine. Daily off-server backups.                                                                                                                                                                                   |
| S2    | About 50-100 users, hundreds of thousands of leads  | Redis for cache, queue, session and locks (server plus `phpredis` PHP extension; no Composer package). Dedicated workers per named queue. MySQL on its own server or managed. MySQL FULLTEXT search. Rollup tables for dashboards. Object storage for files\*. Optional Horizon\* for queue monitoring, Reverb\* for real-time. |
| S3    | Several hundred users, millions of leads/activities | 2+ web nodes behind a load balancer. Separate worker servers. MySQL read replica (Laravel read/write connections, no package) for reports and exports. External search engine via Scout\* (Meilisearch or Typesense). Archival of old activities. Zero-downtime release directories.                                            |

\* New package or service: needs the user's approval when the level is
reached (for example `laravel/horizon`, `laravel/reverb`, `laravel/scout`,
`league/flysystem-aws-s3-v3`).

Rules from day one so that moving up a level is configuration, not a
rewrite: files only through `Storage` disks; no state on local disk or in
process memory between requests; named queues from the start (`default`,
`webhooks`, `notifications`, `integrations`, `automation`, `imports`,
`reports`) even on the database driver; cursor pagination for large lists;
chunked/lazy processing for imports and exports; reports through dedicated
query classes (ADR-0003 seam 7).

### 7. What this changes in ADR-0003

Changed (ADR-0003 stays `accepted`, amended by this ADR):

- **Seam 1 "Tenant key everywhere"** is withdrawn and replaced by section 2.
- **Seam 3:** event payloads hold IDs only; no tenant id.
- **Seam 4:** credentials and enablement are **per install**, not per tenant.
- **Seam 6:** configuration is **instance data**, seeded by packs per
  install.
- **Scale levels L1-L4**, the "multi-tenant" rows in each option, the L2
  "per-tenant rate limits / noisy tenants", the L3 "indexes start with
  `tenant_id` / move tenants to their own DB", and **L4 cells** no longer
  apply. Each install is already its own isolated stack; running many
  installs is a fleet-operations concern, not an application one.
- Wording such as "multi-tenant-ready", "per tenant", "switched on per
  tenant" reads as "per install".
- The planned follow-up "Tenancy model" ADR is dropped; this ADR closes it.

Unchanged: the modular monolith, seams 2, 5 and 7, domain events with queued
side effects, capability contracts with adapters, the inbound webhook
pipeline, packs, and the evolution path's steps 1-3 (now read as S1-S3).

## Consequences

- **Positive:**
    - No tenancy code, so the top CRM security risk (cross-tenant leaks)
      disappears; isolation between brands is physical.
    - Simpler queries, indexes, caches and tests.
    - Each client gets its own region, domain, backups and upgrade timing.
- **Negative / trade-offs:**
    - Operational cost grows with the number of installs (deploys, upgrades,
      monitoring, backups). Mitigated by scripted deploys and the upgrade
      command; still manual per [ADR-0007](ADR-0007-mysql-production-vps-hosting.md).
    - Installs can drift in version. Supporting old versions costs time;
      we should agree a support window.
    - Moving to SaaS later would require adding tenancy - a significant
      change, accepted as unlikely.
- **Follow-up work:**
    - DES: Platform settings store, branding delivery to the frontend, role,
      permission and visibility model.
    - DES/TASK: `crm:install` and `crm:upgrade` commands and the pack format.
    - GUIDE (devops): release tagging, upgrade notes format, fleet record.
