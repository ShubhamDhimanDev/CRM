---
id: TASK-0059
title: Build the public form capture endpoint with spam protection
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [56]
depends_on: [TASK-0031, TASK-0032, TASK-0058]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0004]
tags: [m1, leads, capture, public, security]
---

# TASK-0059: Build the public form capture endpoint with spam protection

## Description

Part 1 of 2 of plan row #56 (size L). The public endpoint websites post leads to. See [DES-0007](../designs/DES-0007-crm-core-domain-schema.md#lead-capture-k8-k9) (sequence and inactive sources) and [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (`CaptchaVerifier`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #56. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #1, #2, #5, #7.

## Acceptance criteria

- [x] `POST /capture/{publicKey}` runs outside the session and CSRF stack, with CORS for the source's allowed origins and rate limits per IP and per form.
- [x] An unknown, inactive or archived key answers 404 "Form not found." and stores nothing.
- [x] A filled honeypot, a missing or failed captcha (when enabled) or a rate-limit hit creates no lead, and the attempt is stored as `rejected_spam` (rate limit: logged only).
- [x] A valid submission stores a `pending` row, answers 202 (or redirects to the success URL) and queues `ProcessLeadSubmission`, which maps the fields with the source's field map and calls `CaptureLead`.
- [x] Captcha tokens are removed from the stored payload; a failed processing run leaves the submission `failed` and can be retried.
- [x] Leads owns the `CaptchaVerifier` contract; the Turnstile and reCAPTCHA adapters live in Integrations (DES-0001 D7).

## Implementation notes

- Files/areas: `app/Modules/Leads/Http/`, `app/Modules/Leads/Jobs/`, `app/Modules/Integrations/` (captcha adapters).
- While Integrations is switched off, no captcha adapter is available: decide whether a form with captcha on then refuses or accepts submissions, and note it in DES-0007.
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md), [TASK-0058](TASK-0058-attribution-channels-service-areas.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (TASK-0058 in review). It fills `LeadData::$attribution` (`AttributionData`).
- 2026-12-23 - main session - started (chosen by the user); built the capture address, the spam checks, the field mapping, the background job with retries, and the Turnstile and reCAPTCHA adapters.
- 2026-12-23 - main session - 14 throwaway tests (unknown and switched-off forms, a post turned into a deal, websites, honeypot, size, rate limit, captcha answers, failure and retry) passed and were deleted; the other 1583 tests passed. One existing test expected the fake provider to be the first in the list and now looks it up by key. PHPStan, Pint, `tsc`, `vp check` and `npm run build` clean. The captcha providers were faked, never called; not tried from a real website or on MySQL; no kept tests and no QA (postponed by the user; listed on TASK-0043). Moved to `in-review`; TASK-0060 moved to `todo`.

## Outcome

- `POST /capture/{publicKey}` (`FormCaptureController`, `routes/capture.php`) takes form posts and JSON up to 64 KB. Answers: 202 (or 303 to the success page for a form without a script), 403 website not allowed, 404 unknown form, 413 too large, 422 no contact details or captcha, 429 rate limit.
- `ReceiveFormSubmission` checks the website, the honeypot, the contact details and the captcha in that order, and stores every attempt. `RejectionReason` holds the reasons and their labels for the inbound log. A filled honeypot gets the same answer as a good post.
- Options (`FormOptions`): `captcha`, `honeypot` (default `crm_website_url`), `allowed_origins`, `success_url`; `default_tags` and `default_channel` were already read elsewhere.
- Rate limits: 20 posts a minute per address over all forms, 200 per form (`LeadsServiceProvider`).
- `MapFormFields` applies the field map; `FieldTargets` lists the targets for TASK-0060. UTM values, click ids, referrer and landing page need no mapping. A detail that does not fit goes into the message instead of refusing the lead.
- `ProcessLeadSubmission` runs on the `default` queue with five tries. What the CRM's rules refuse, such as a missing pipeline, fails at once with the reason.
- Retry: `RetryLeadSubmission`, `php artisan leads:submissions:retry` for the failed ones, and every 15 minutes with `--waiting` for posts whose job was lost. Old submissions are now pruned daily.
- **Decision, captcha without a provider:** a form with captcha on accepts posts while no provider is connected, Integrations is off, or the provider cannot answer; a warning is logged. The honeypot and rate limits still apply. A refused secret key puts the connection in error, which alerts its managers.
- **Open points:** a form can only be mapped and switched on with TASK-0060 and TASK-0077. Nobody is alerted when a submission fails. Behind a proxy or CDN the server must pass on the visitor's address, or all visitors share one rate limit.
