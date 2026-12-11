---
id: TASK-0015
title: Build the append-only audit log writer
type: task
status: todo
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [17]
depends_on: [TASK-0014]
created: 2026-12-10
updated: 2026-12-11
related: [REQ-0001, ADR-0006, ADR-0009]
tags: [m0, platform, audit]
---

# TASK-0015: Build the append-only audit log writer

## Description

Build the audit log writer first, so every later Platform Action (settings, roles, teams, modules, invitations) is audited from the start (dependency refined on 2026-12-10). Includes a model trait for record changes and a query for the viewer UI (TASK-0026).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #17. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #65.

## Acceptance criteria

- [ ] A Platform Action records actor, subject, event, before/after diff, request metadata and time; there is no update or delete path for entries.
- [ ] A model trait records create, update and delete with diffs; hidden and encrypted attributes are redacted.
- [ ] A query class filters entries by user, subject type and date range with pagination.
- [ ] Feature tests cover a create, an update diff, redaction of a secret attribute, and that entries cannot be changed through the application.

## Implementation notes

- Files/areas: `app/Modules/Platform/Actions/`, `app/Modules/Platform/Models/`, `app/Modules/Platform/Queries/`, `tests/Feature/Modules/Platform/`.
- Depends on: [TASK-0014](TASK-0014-platform-foundation-migrations.md).
- Follow the audit section of the TASK-0003 DES.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-11 - main session - unblocked: TASK-0013 and TASK-0014 done; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
