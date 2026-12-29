---
id: TASK-0148
title: Install the first client
type: task
status: backlog
owner: devops-engineer
priority: high
plan: PLAN-0001
plan_rows: [111]
depends_on: [TASK-0041, TASK-0147]
created: 2026-12-26
updated: 2026-12-29
related: [REQ-0001, ADR-0007]
tags: [m4, devops, release]
---

# TASK-0148: Install the first client

## Description

Plan row #111. The production install of the first client from the tagged release; the user deploys. See [ADR-0007](../decisions/ADR-0007-mysql-production-vps-hosting.md).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M4, plan row #111. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md).

## Acceptance criteria

- [ ] The server is in the region of ADR-0007 and passes the checklist of the release guide.
- [ ] Mail, payments, Meta and the scheduler work with the accounts of the client.
- [ ] The client agreed to a way of making backups until Phase 2.

## Implementation notes

- Depends on: [TASK-0041](TASK-0041-release-flow-guide.md), [TASK-0147](TASK-0147-acceptance-on-staging.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-26 - main session - created for project-manager from PLAN-0001 when M4 was planned; status `backlog`.
- 2026-12-29 - user - to try here, because it was postponed on the test site: a real mail account, Stripe, a Google mailbox and copies of the backups off the server.

## Outcome

_Filled in when done or cancelled._
