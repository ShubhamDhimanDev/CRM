---
id: TASK-0040
title: Set up the single shared staging environment
type: task
status: in-progress
owner: devops-engineer
priority: high
plan: PLAN-0001
plan_rows: [34]
depends_on: [TASK-0027, TASK-0039]
created: 2026-12-10
updated: 2026-12-28
related: [REQ-0001, ADR-0002, ADR-0004, ADR-0007]
tags: [m0, devops, staging]
---

# TASK-0040: Set up the single shared staging environment

## Description

Set up exactly one staging environment on the vendor's own server (user decision 2026-12-10). Every feature is verified there before release; it holds test data only.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #34. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: -.

## Acceptance criteria

- [ ] Staging runs on the vendor's server with HTTPS, queue workers for all named queues, the scheduler cron and outbound mail to a test inbox.
- [ ] It is installed with `crm:install` and the first pack, using test data only (no real customer data).
- [ ] A server-setup GUIDE and a deploy checklist (ADR-0007 section 4) exist in `docs/guides/` and are indexed.
- [ ] A public HTTPS URL is available for webhook testing (Meta, Stripe).

## Implementation notes

- Files/areas: `docs/guides/`, server configuration outside the repository.
- Depends on: [TASK-0027](TASK-0027-crm-install-upgrade-pack-loader.md), [TASK-0039](TASK-0039-queues-scheduler-operations.md).
- Secrets stay in the server `.env`; nothing secret goes into `docs/`.

## Checklist

- [ ] Configuration or GUIDE written
- [ ] Verified on the staging server (where it applies)
- [ ] `npm run check` clean for `docs/` changes
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-23 - main session - from TASK-0090: the web server's access log must not store the token of public links; mask the path of `/p/...` in the log format of the site.
- 2026-12-26 - main session - started: `.github/workflows/deploy.yml` and `.github/scripts/activate-release.sh` deploy `main` to staging, with a [setup guide](../guides/automatic-deploy-to-test-server.md) for HestiaCP. Tried in containers with PHP 8.4 against MySQL 8.4 and MariaDB 11.4: first deploy, `crm:install`, upgrade, a failing migration and the resumed upgrade after it. Not run on the real server yet.
- 2026-12-26 - main session - PHP 8.3 and MariaDB 10.11 supported ([ADR-0010](../decisions/ADR-0010-php-83-and-mariadb-support.md)), because the server has MariaDB. The deploy, `crm:install` and an upgrade were tried on PHP 8.3 with MariaDB 10.11.20.
- 2026-12-28 - main session - by the user's decision the CRM stays in `public_html`: the deploy replaces the code there and keeps `.env` and `storage/`, instead of release folders in `private/crm`.

## Outcome

_Filled in when done or cancelled._
