---
id: TASK-0004
title: Design integration adapters, connections and webhook ingestion
type: task
status: done
owner: software-architect
priority: high
plan: PLAN-0001
plan_rows: [5]
depends_on: [TASK-0001]
created: 2026-12-10
updated: 2026-12-10
related: [REQ-0001, ADR-0003, ADR-0004, ADR-0005, ADR-0006, DES-0004]
tags: [m0, design, integrations, webhooks, oauth]
---

# TASK-0004: Design integration adapters, connections and webhook ingestion

## Description

Design the capability-contract and adapter pattern, per-install encrypted connections, the inbound webhook pipeline and outbound HTTP behaviour (ADR-0003 seams 4 and 5, ADR-0004 section 2.3). Covers the client-owned OAuth apps decided on 2026-12-10 (one Meta app and one Google app per client), the `PaymentGateway` contract open for Stripe and PayPal, and the SMS `MessageChannel` contract with email fallback.

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M0, plan row #5. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #8, #46, #52.

## Acceptance criteria

- [x] A DES document is created in `docs/designs/` from `docs/templates/design.md` with the next free DES ID, linked to PLAN-0001 and REQ-0001, and listed in `docs/designs/README.md`.
- [x] Defines where contracts (consuming module) and adapters (Integrations module) live, how adapters are registered and faked in tests.
- [x] Defines connection storage with the `encrypted` cast, connection status/health, and the OAuth connect/refresh/revoke flow for client-owned apps.
- [x] Defines the inbound webhook pipeline: per-provider route, signature verification, raw payload storage, acknowledgement within 2 s, processing on the `webhooks` queue, idempotency by provider event ID, replay.
- [x] Defines outbound HTTP rules: timeouts, retries with backoff, rate limiting, the `integrations` queue, and logging without secrets.
- [x] Names the Phase 1 contracts and adapters: lead source (website forms, Meta), mailbox (Google; Microsoft later), `PaymentGateway` (Stripe; PayPal conditional), `MessageChannel` (SMS contract, no Phase 1 provider).
- [x] The user approves the DES (status `approved` in its front matter and in `docs/designs/README.md`); this task is not `done` before that.

## Implementation notes

- Files/areas: `docs/designs/DES-xxxx-*.md` only.
- Depends on: [TASK-0001](TASK-0001-design-module-map-phase-1.md).
- Only Laravel's HTTP client by default; SDKs only where approved (`stripe/stripe-php`).

## Checklist

- [x] DES created from `docs/templates/design.md` and indexed in `docs/designs/README.md`
- [ ] Schema section by `database-engineer` (when the description says so) - not required by this task; DES-0004 has draft tables for `database-engineer` to confirm in plan row 27 (TASK-0031/0032)
- [x] `npm run check:fix` / `npm run check` clean
- [x] User approval recorded (DES `approved`)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-10 - main session - unblocked: TASK-0001 done (DES-0001 approved); moved to `todo`.
- 2026-12-10 - software-architect - started.
- 2026-12-10 - software-architect - draft complete: [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (status `draft`), indexed in `docs/designs/README.md`. Covers contracts in consuming modules with adapters in Integrations (container tags, fakes and fixtures for tests), integration_apps and integration_connections with encrypted credentials, health checks and the client-owned OAuth connect/refresh/revoke flow, the webhook pipeline (verify, store encrypted raw payload, 200 ack, webhooks queue, idempotency by provider event id plus business keys, replay, pruning), outbound HTTP rules and the Phase 1 contracts and adapters. Moved to `in-review`; `done` requires the user to approve DES-0004.
- 2026-12-10 - main session - the user approved DES-0004 ("Approve all three"); DES `approved`; task `done`.

## Outcome

Delivered [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md), approved by the user on 2026-12-10. Draft tables are confirmed by `database-engineer` in TASK-0031/TASK-0032.
