---
id: TASK-0032
title: Build the inbound webhook pipeline and outbound HTTP handling
type: task
status: todo
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [27]
depends_on: [TASK-0031]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0003, ADR-0004]
tags: [m0, integrations, webhooks]
---

# TASK-0032: Build the inbound webhook pipeline and outbound HTTP handling

## Description

Second half of plan row #27. Implement the inbound webhook pipeline and the shared outbound HTTP behaviour from the TASK-0004 DES.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #27. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #8, #46.

## Acceptance criteria

- [ ] A webhook route per provider verifies the signature through the adapter, stores the raw payload, and responds within 2 s; processing runs on the `webhooks` queue (tests).
- [ ] A repeated delivery with the same provider event ID is processed once (test).
- [ ] Invalid signatures are rejected and logged without the payload secrets.
- [ ] Outbound calls use timeouts, retries with backoff and the `integrations` queue; failures update the connection status (tests with `Http::fake`).

## Implementation notes

- Files/areas: `app/Modules/Integrations/`, `tests/Feature/Modules/Integrations/`.
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md).
- Plan row #27 is split into TASK-0031 and this task.
- Webhook routes are excluded from CSRF and rate limited.

## Checklist

- [ ] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [ ] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [ ] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.

## Outcome

_Filled in when done or cancelled._
