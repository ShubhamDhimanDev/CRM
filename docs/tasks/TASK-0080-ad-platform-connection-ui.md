---
id: TASK-0080
title: Build the ad-platform connection and form-mapping pages
type: task
status: backlog
owner: frontend-developer
priority: medium
plan: PLAN-0001
plan_rows: [63]
depends_on: [TASK-0064]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007]
tags: [m1, integrations, meta, ui]
---

# TASK-0080: Build the ad-platform connection and form-mapping pages

## Description

Plan row #63. Pages to connect Meta and map its lead forms.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #63. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #8, #9.

## Acceptance criteria

- [ ] Admins enter the Meta app details, connect, pick the page and see the connection status (connected, needs attention, disconnected).
- [ ] Each Meta lead form appears with its questions; admins map them to CRM fields and switch the form on.
- [ ] Setup steps explain what the client must do in their own Meta app (webhook address and verify token to copy).

## Implementation notes

- Files/areas: `resources/js/pages/admin/integrations/`.
- Depends on: [TASK-0064](TASK-0064-meta-lead-fetch-mapping.md).

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.

## Outcome
