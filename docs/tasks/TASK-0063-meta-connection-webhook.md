---
id: TASK-0063
title: Connect the client's own Meta app and receive lead webhooks
type: task
status: in-review
owner: backend-developer
priority: high
plan: PLAN-0001
plan_rows: [62]
depends_on: [TASK-0031, TASK-0032, TASK-0059]
created: 2026-12-22
updated: 2026-12-23
related: [REQ-0001, DES-0007, DES-0004]
tags: [m1, integrations, meta, webhooks]
---

# TASK-0063: Connect the client's own Meta app and receive lead webhooks

## Description

Part 1 of 2 of plan row #62 (size L). Each client uses its own Meta app. Connect it, subscribe a page to lead webhooks and receive them through the M0 webhook pipeline. See [DES-0004](../designs/DES-0004-integration-adapters-webhooks.md) (OAuth flow, webhook steps, `AdLeadSource`).

Plan: [PLAN-0001](../plans/PLAN-0001-phase-1-delivery.md) milestone M1, plan row #62. Requirement: [REQ-0001](../requirements/REQ-0001-universal-crm-baseline.md). SOW refs: #8.

## Acceptance criteria

- [x] An admin saves the client's Meta app id, app secret and webhook verify token (encrypted) and connects through the OAuth code flow; the CRM stores a page token that does not expire.
- [x] The admin picks a page; the CRM subscribes it to the `leadgen` webhook; disconnecting removes the subscription.
- [x] `GET /webhooks/meta` answers Meta's verification challenge only with the right verify token.
- [x] `POST /webhooks/meta` checks `X-Hub-Signature-256` over the raw body, stores the payload and answers within 2 s; a batch with several leads becomes one stored event per lead.
- [ ] No real network calls in tests (`Http::preventStrayRequests()`).

## Implementation notes

- Files/areas: `app/Modules/Integrations/` (Meta adapter), `app/Modules/Leads/Contracts/AdLeadSource.php`.
- Before this first integration, widen the audit secret-name list (REV-0004 finding 3).
- Depends on: [TASK-0031](TASK-0031-integration-connections-credentials.md), [TASK-0032](TASK-0032-webhook-pipeline-outbound-http.md), [TASK-0059](TASK-0059-form-capture-endpoint-spam.md).

## Checklist

- [x] Code implemented
- [ ] Tests added and passing (`php artisan test --compact <paths>`)
- [x] `vendor/bin/pint --dirty --format agent` / `composer types:check` clean (PHP)
- [x] `npm run check` / `npm run types:check` clean (frontend)
- [ ] Reviewed (link REV)

## Activity log

<!-- Append-only. Newest at the bottom. Format: - YYYY-MM-DD - <agent> - <what happened> -->

- 2026-12-22 - main session - created for project-manager from PLAN-0001 when M1 started; status `backlog`.
- 2026-12-23 - main session - moved to `todo`: its dependencies are built (in review or done).
- 2026-12-23 - main session - started (chosen by the user); read Meta's current documentation (Graph API v27.0). Built the storage of the client's Meta app, the sign-in, the choice of a page with its `leadgen` subscription, the health check, the release of the page on disconnecting, the webhook challenge and one stored event per lead. Widened the audit secret-name list first (REV-0004 finding 3). DES-0003 and DES-0004 amended.
- 2026-12-23 - main session - 15 throwaway tests passed against a faked Meta and were deleted: the app details and who may save them, connecting, changing the page, disconnecting, each way a sign-in fails, the health check, the challenge, signatures, repeated and foreign leads, a batch of 1,000 leads (0.4 s on SQLite), and the redacted names. All 1583 existing tests passed, PHPStan, Pint, `tsc`, `vp check` and the build clean. Never run against the real Meta. No kept tests and no QA (postponed by the user; listed on TASK-0043), so the last criterion stays open. Moved to `in-review`.

## Outcome

- **The client's app:** `integration_apps` holds one app per provider: app id and optional login configuration id as plain values, app secret and verify token encrypted. The provider's definition names the fields (`appFields`). While Meta is connected the app id cannot change; a new secret queues a health check.
- **Connecting:** `GET /integrations/meta/connect` sends the admin to Meta, `/integrations/meta/callback` brings them back, and `/admin/integrations/meta/accounts` lists their pages. Until a page is chosen the tokens stay in the admin's session, encrypted, for 30 minutes; nothing is stored. After that only the page's own token is stored, which does not expire.
- **Another page or a new sign-in** renews the same connection; a page that was replaced stops sending its leads.
- **Disconnecting** removes the subscription first. When Meta refuses, the connection is still removed, and the audit log says so.
- **Health:** the check finds a token that no longer works (`revoked`), a permission that was taken away, Meta's 90-day limit on data access, and a page that no longer sends leads.
- **Webhook:** one stored event per lead, known by Meta's lead id and holding ids only. Changes other than new leads are not stored. Leads of another page are stored as `ignored`.
- **Until TASK-0064** every lead event is stored as `ignored` with the reason "The CRM does not read leads from Meta yet."; such events can be replayed.
- **For other providers:** `OAuthProvider`, `AnswersWebhookChallenge`, `WebhookIgnored` and `WebhookEvent` are not about Meta; Google and others use the same flow.
- **No pages yet:** the form for the app details, the connect button and the page list come with TASK-0080; their routes and props exist.
- **By hand in the client's Meta app:** the redirect address, the webhook address with the verify token, and the `leadgen` field. The CRM does not set them, because that could overwrite the client's other webhook settings.
- **`AdLeadSource`** was left to TASK-0064, where it is first used.
- **Open points for the live check:** Meta's documentation does not say whether pages owned by a business portfolio are listed without `business_management` (the CRM asks for it), nor whether the 90-day limit applies to page tokens. A Meta app used by people outside it may need Meta's app review for these permissions.
