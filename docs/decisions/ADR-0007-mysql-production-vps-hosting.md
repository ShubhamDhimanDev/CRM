---
id: ADR-0007
title: Database and hosting - MySQL in production, any VPS, manual deploys
type: decision
status: accepted
owner: software-architect
deciders: [user, software-architect]
created: 2026-12-10
updated: 2026-12-26
related: [ADR-0002, ADR-0003, ADR-0004, ADR-0006]
superseded_by:
amended_by: [ADR-0006, ADR-0010]
tags: [database, mysql, sqlite, hosting, deployment, backups]
---

# ADR-0007: Database and hosting - MySQL in production, any VPS, manual deploys

> **Amended 2026-12-10 by [ADR-0006](ADR-0006-customisation-and-extensibility.md):**
> installs with client extensions add a compose step to the deploy checklist
> (generate `composer.install.json`, then run Composer with
> `COMPOSER=composer.install.json`) and build extension pages in the
> install's frontend build.

> **Note 2026-12-10 (user decision, no new ADR):** the MySQL CI job
> (section 2) and the choice of backup tool (section 5) are deferred to
> Phase 2 and stay open until then. Daily backups are still required from
> the first production install.

> **Note 2026-12-26 (user decision, no new ADR):** the test server (staging)
> is deployed automatically from `main` by GitHub Actions; see
> [the guide](../guides/automatic-deploy-to-test-server.md). Client installs stay
> manual, from release tags.

> **Amended 2026-12-26 by [ADR-0010](ADR-0010-php-83-and-mariadb-support.md):**
> MariaDB 10.11 or newer is supported beside MySQL 8, and PHP 8.3 beside 8.4.

## Context

ADR-0003 Q4 asked for the hosting target and production database. On
2026-12-10 the user answered: **any VPS or server, deployed manually. Local
development uses SQLite first, later MySQL in Docker. Production is always
MySQL.** Each install is one brand ([ADR-0004](ADR-0004-single-brand-install-deployment.md)),
so each install has its own server (or isolated slice of one), database,
backups and data region.

Checked in the repository on 2026-12-10: `.env.example` uses SQLite with the
database queue, cache and session drivers; `phpunit.xml` runs tests on
in-memory SQLite; `config/database.php` sets MySQL to `utf8mb4`,
`utf8mb4_unicode_ci` and `strict => true`; `laravel/sail` is already a dev
dependency; CI (`.github/workflows/tests.yml`) runs only on SQLite.

## Options considered

1. **SQLite in dev and tests, MySQL 8 in production, portable code with a
   MySQL CI job** (chosen). Fast local setup now; production parity is
   checked in CI and later in Docker.
2. **MySQL everywhere from day one.** Best parity, but slows the current
   setup the user asked to keep simple.
3. **PostgreSQL in production.** Ruled out by the user.

## Decision

**Accepted by the user on 2026-12-10.** Production always runs **MySQL 8**
(8.4 LTS recommended, 8.0 minimum) with InnoDB and `utf8mb4`. Development
starts on SQLite; a MySQL container follows (via the already-installed
Laravel Sail, so no new package). Hosting is **any Linux VPS**, deployed
manually from release tags.

### 1. Portability rules (code must run on SQLite and MySQL)

- **SQL:** use the schema builder and query builder. Raw SQL or
  driver-specific functions only behind a check of
  `DB::connection()->getDriverName()`, with both branches tested.
- **Enums:** never DB `enum` columns. Use `string` columns with a PHP backed
  enum cast and validation.
- **Case and collation:** MySQL `utf8mb4_unicode_ci` compares
  case-insensitively; SQLite `=` is case-sensitive. Never rely on either.
  Values used for matching, uniqueness or dedupe (email, phone) are stored
  normalised (lower-case email, E.164 phone) in their own indexed columns.
- **Strict mode:** stays on. Validation limits in Form Requests match column
  lengths; no zero dates; no implicit truncation.
- **Foreign keys:** always `foreignId()->constrained()` with an explicit
  `cascadeOnDelete`/`nullOnDelete`/`restrictOnDelete`. FK enforcement stays
  on in SQLite.
- **JSON:** `json` columns are fine for settings and opaque payloads (SQLite
  stores text). Values that are filtered, sorted or reported on get real
  indexed columns (or a typed custom-field value table, decided in a DES),
  not JSON paths.
- **Full-text search:** MySQL `FULLTEXT` indexes with `whereFullText()` in
  production. SQLite does not support it, so search goes through one query
  class with a `LIKE` fallback for SQLite; search behaviour is tested on the
  MySQL job.
- **Money and numbers:** no floats for money (integer minor units or
  `decimal`, decided in the billing DES).
- **Dates:** stored in UTC; displayed in the install's timezone setting.
- **Upserts and locks:** every `upsert()` is backed by a unique index;
  `lockForUpdate()` is a no-op on SQLite, so concurrency-sensitive code
  (numbering, assignment round-robin) is tested on MySQL.
- **Migrations:** every migration runs on both engines from `migrate:fresh`.
  Large-table changes at S2/S3 consider MySQL online DDL.

### 2. CI

Add a second CI job that runs migrations and the full test suite against a
MySQL 8 service container. This is a `devops-engineer` follow-up and needs
the user's approval because it changes `.github/workflows/tests.yml`.

### 3. Server requirements (per install)

- Linux VPS (current Ubuntu LTS or similar), non-root deploy user, firewall,
  automatic security updates.
- PHP 8.4 (FPM and CLI) with: `bcmath`, `ctype`, `curl`, `dom`, `fileinfo`,
  `gd` or `imagick`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `tokenizer`,
  `xml`, `zip`; `redis` from S2.
- Composer 2; Node 22 for the frontend build.
- Nginx (or Caddy/Apache) with HTTPS (Let's Encrypt), HTTP to HTTPS redirect.
- MySQL 8 (local or separate server), one database and one least-privilege
  user per install.
- Queue workers for each named queue under supervisor or systemd, restarted
  on deploy.
- Scheduler: cron `* * * * * php artisan schedule:run`.
- `php artisan storage:link`; `storage/` and `bootstrap/cache` writable.
- Server timezone UTC; outbound mail through a transactional provider with
  the install's SPF/DKIM/DMARC records.

### 4. Manual deploy checklist (outline only)

The full checklist is a devops GUIDE.

1. Take a database and files backup.
2. `php artisan down` (optional for patch releases).
3. `git fetch --tags` and check out the release tag (plus pinned extensions,
   if [ADR-0006](ADR-0006-customisation-and-extensibility.md) is accepted).
4. `composer install --no-dev --optimize-autoloader`.
5. `npm ci` and `npm run build`.
6. `php artisan migrate --force` (later `crm:upgrade`, ADR-0004).
7. `php artisan optimize`.
8. `php artisan queue:restart`; reload PHP-FPM.
9. `php artisan up`; smoke-test `/up` and log in.

Zero-downtime release directories are added at S3.

### 5. Backups and data region

- Daily database backup (`mysqldump --single-transaction` or a provider
  snapshot) and daily backup of uploaded files, stored off the server, in
  the same region as the install, encrypted, with a defined retention
  (per the SOW). A restore is tested on a schedule. Server-level scripts by
  default; a backup package (for example `spatie/laravel-backup`) needs
  approval.
- The **data region is chosen per client** when the install is provisioned:
  server, database, file storage and backups all in that region. For the
  first client (mobile service business, SOW 2026-11-14) this is
  **Australia**, to support the Australian Privacy Principles (including
  APP 8 on cross-border disclosure). Third-party processors (email, SMS,
  Meta, payments, accounting) may process data elsewhere; they are listed in
  the client's privacy disclosure, since hosting alone cannot keep them
  onshore.

## Consequences

- **Positive:** fast local setup now; one production engine to tune and
  support; no hosting lock-in; per-client data region.
- **Negative / trade-offs:** SQLite/MySQL differences can hide bugs until
  the MySQL CI job exists; manual deploys across many installs cost time
  and need a strict checklist.
- **Follow-up work:** MySQL CI job (approval); Sail/Docker MySQL setup for
  local dev; devops GUIDEs for server setup, deploy checklist and backups.
