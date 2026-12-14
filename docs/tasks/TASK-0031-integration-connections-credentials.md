---
id: TASK-0031
title: Build integration connections with encrypted credentials
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [27]
depends_on: [TASK-0004, TASK-0018]
created: 2026-12-10
updated: 2026-12-14
related: [REQ-0001, ADR-0003, ADR-0004, ADR-0006]
tags: [m0, integrations, credentials]
---

# TASK-0031: Build integration connections with encrypted credentials

## Description

First half of plan row #27 (split because the row is size L). Implement per-install integration connections from the TASK-0004 DES: adapter registration, encrypted credentials, connection status and the admin connections page.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #27. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #8, #46, #52.

## Acceptance criteria

- [ ] Connections store credentials with the `encrypted` cast; credentials never appear in logs, audit diffs, Inertia props or exceptions (tests).
- [ ] Adapters register with the Integrations module by capability; a fake adapter is available for tests.
- [ ] An admin page lists connections with status (connected, error, disconnected) and last check time; connect, update and disconnect are audited.
- [ ] The Integrations module can be switched off like any optional module.

## Implementation notes

- Files/areas: `app/Modules/Integrations/`, `resources/js/pages/integrations/`, `tests/Feature/Modules/Integrations/`.
- Depends on: [TASK-0004](TASK-0004-design-integration-adapters-webhooks.md), [TASK-0018](TASK-0018-module-registry-navigation.md).
- Plan row #27 is split into this task and TASK-0032.
- The status page is a simple Inertia page using the admin shell components from TASK-0021.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-14 - main session - unblocked: all dependencies `done` (TASK-0018 done); moved to `todo`.

## Outcome

_Filled in when done or cancelled._
