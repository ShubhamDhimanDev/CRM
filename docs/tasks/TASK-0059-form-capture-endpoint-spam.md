---
id: TASK-0059
title: Build the public form capture endpoint with spam protection
type: task
status: backlog
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [56]
depends_on: [TASK-0031, TASK-0032, TASK-0058]
created: 2026-12-22
updated: 2026-12-22
related: [REQ-0001, DES-0007, DES-0004]
tags: [m1, leads, capture, public, security]
---

# TASK-0059: Build the public form capture endpoint with spam protection

## Description

Part 1 of 2 of plan row #56 (size L). The public endpoint websites post leads to. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) (sequence and inactive sources) and [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (`CaptchaVerifier`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #56. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #5, #7.

## Acceptance criteria

- [ ] `POST /capture/{publicKey}` runs outside the session and CSRF stack, with CORS for the source's allowed origins and rate limits per IP and per form.
- [ ] An unknown, inactive or archived key answers 404 "Form not found." and stores nothing.
- [ ] A filled honeypot, a missing or failed captcha (when enabled) or a rate-limit hit creates no lead, and the attempt is stored as `rejected_spam` (rate limit: logged only).
- [ ] A valid submission stores a `pending` row, answers 202 (or redirects to the success URL) and queues `ProcessLeadSubmission`, which maps the fields with the source's field map and calls `CaptureLead`.
- [ ] Captcha tokens are removed from the stored payload; a failed processing run leaves the submission `failed` and can be retried.
- [ ] Leads owns the `CaptchaVerifier` contract; the Turnstile and reCAPTCHA adapters live in Integrations (DES-0001 D7).

## Implementation notes

- Files/areas: `app/Modules/Leads/Http/`, `app/Modules/Leads/Jobs/`, `app/Modules/Integrations/` (captcha adapters).
- While Integrations is switched off, no captcha adapter is available: decide whether a form with captcha on then refuses or accepts submissions, and note it in DES-0007.
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md), [TASK-0058](TASK-0058-attribution-channels-service-areas.md).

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
