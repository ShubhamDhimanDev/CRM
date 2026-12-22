---
id: TASK-0063
title: Connect the client's own Meta app and receive lead webhooks
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [62]
depends_on: [TASK-0031, TASK-0032, TASK-0059]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0004]
tags: [m1, integrations, meta, webhooks]
---

# TASK-0063: Connect the client's own Meta app and receive lead webhooks

## Description

Part 1 of 2 of plan row #62 (size L). Each client uses its own Meta app. Connect it, subscribe a page to lead webhooks and receive them through the M0 webhook pipeline. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (OAuth flow, webhook steps, `AdLeadSource`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #62. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #8.

## Acceptance criteria

- [ ] An admin saves the client's Meta app id, app secret and webhook verify token (encrypted) and connects through the OAuth code flow; the CRM stores a page token that does not expire.
- [ ] The admin picks a page; the CRM subscribes it to the `leadgen` webhook; disconnecting removes the subscription.
- [ ] `GET /webhooks/meta` answers Meta's verification challenge only with the right verify token.
- [ ] `POST /webhooks/meta` checks `X-Hub-Signature-256` over the raw body, stores the payload and answers within 2 s; a batch with several leads becomes one stored event per lead.
- [ ] No real network calls in tests (`Http::preventStrayRequests()`).

## Implementation notes

- Files/areas: `app/Modules/Integrations/` (Meta adapter), `app/Modules/Leads/Contracts/AdLeadSource.php`.
- Before this first integration, widen the audit secret-name list (REV-0004 finding 3).
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md), [TASK-0059](TASK-0059-form-capture-endpoint-spam.md).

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
