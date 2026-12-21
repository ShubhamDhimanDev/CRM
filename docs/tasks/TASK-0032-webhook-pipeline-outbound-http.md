---
id: TASK-0032
title: Build the inbound webhook pipeline and outbound HTTP handling
type: task
status: in-review
owner: backend-developer
priority: medium
plan: PLAN-0001
plan_rows: [27]
depends_on: [TASK-0031]
created: 2026-12-10
updated: 2026-12-21
related: [REQ-0001, ADR-0003, ADR-0004, DES-0001, DES-0004]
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

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-10 - project-manager - created.
- 2026-12-21 - main session - unblocked: all dependencies `done`; moved to `todo`.
- 2026-12-21 - main session - the user decided that clients can switch Integrations off (REV-0017 "Core or optional module"); recorded as DES-0001 D12.
- 2026-12-21 - main session - built the webhook pipeline, the outbound HTTP rules and the two alerts. Checked once with a throwaway script on the database queue (not kept): signature, repeated delivery, module off and replay, five tries then one alert, outbound retries, `Retry-After`, a refused key, and no secrets or payload in the log, `last_error` or `failed_jobs`. Three existing notification tests now expect the new alert types. Existing checks pass: 1563 tests, Larastan, Pint, `vp check`, `tsc` and the build. No tests of its own yet: postponed by the user, so this waits `in-review` for TASK-0043 and TASK-0045.

## Outcome

**Built**

- **Inbound:** `POST /webhooks/{provider}` -> `ReceiveWebhook` -> `ProcessWebhookCall`. A provider takes part by naming a `WebhookHandler` in its `ProviderDefinition`. Replay with `php artisan integrations:webhooks:replay`.
- **Outbound:** adapters call providers through `CallProvider` and do background work in a `ProviderJob`. Log channel `integrations` (`storage/logs/integrations-*.log`).
- **Status and alerts:** a refused key (401), or an outage that outlasts all tries, puts the connection in `error`. `integrations.connection_failed` and `integrations.webhook_failed` go to the connection managers, at most once per connection or provider and hour.

**Deviations from DES-0004**

- The rate limit of 600 a minute is per provider **and sender**, so forged calls cannot use up a provider's share.
- Five tries leave room for four waits, so the listed fifth wait (1 h) is never used.
- `ProviderJob` counts five failures instead of five tries, for at most six hours; waiting for a rate limit doesn't count.
- A repeated delivery is queued again while the first is still `received`, in case its job never reached the queue.
- `ThrottlesExceptions` (pausing a provider after repeated failures) is left out: it replaces the waits between tries. Decide with the first adapter that sends many calls.
- A provider without a health checker keeps its status after a failed call, since nothing would set it back. Give every provider that makes calls a checker.

**Left for the first adapter:** Meta's `GET` handshake; the webhook address, recent calls and "Replay" on the connections page; the OAuth flow.
